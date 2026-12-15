<?php
/**
 * Accès aux questions : LogiPoly n'a pas de banque à lui, il lit celle de l'extension LogiQ
 * (anciennement LogiBanque ; banque commune à tous les jeux de LogiProf : classement, questions propres,
 * copie des questions Sensei comparée chaque semaine, traductions, statistiques).
 *
 * Tout passe par l'interface PHP de LogiQ (lb_pool, lb_modules, lb_row, lb_question, lb_record) :
 * Sensei n'est jamais lu pendant une partie. Seuls le nombre de questions par module et le type
 * des questions (pour les parties « questions à choix seulement ») sont lus directement dans ses tables.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Bank {

	/** Identifiant de LogiPoly dans les statistiques communes. */
	const JEU = 'logipoly';

	/** Nom de la banque de questions affiché dans LogiPoly. */
	const NOM = 'LogiQ';

	/** Types de questions à propositions (corrigées par l'appli). */
	const CHOIX = array( 'multiple-choice', 'boolean' );

	/** LogiQ est-elle active ? */
	public static function available() {
		return function_exists( 'lb_pool' ) && function_exists( 'lb_question' ) && class_exists( 'LB_DB' );
	}

	/** Dernière version de LogiQ sur GitHub (dépôt logiprof/LogiBanque, identifiant « logibanque » inchangé). */
	const TELECHARGER = 'https://github.com/logiprof/LogiBanque/releases/latest';

	/** Adresse de la banque dans l'administration. */
	public static function admin_url( $page = 'logibanque' ) {
		return admin_url( 'admin.php?page=' . $page );
	}

	/** Nombre de questions jouables dans toute la banque. */
	public static function count() {
		static $n = null;
		if ( null === $n ) {
			$n = self::available() && logibanque_ready() ? count( self::pool( array() ) ) : 0;
		}
		return $n;
	}

	/**
	 * Identifiants des questions jouables pour une liste de modules (vide : toute la banque).
	 * LogiQ écarte les questions exclues, les doublons, celles qui demandent un document de contexte,
	 * celles des modules désactivés et celles retirées de Sensei à la dernière comparaison.
	 *
	 * @param array $modules Codes des modules.
	 * @param bool  $choix   Seulement les questions à propositions (QCM, vrai/faux).
	 */
	public static function pool( $modules, $choix = false ) {
		if ( ! self::available() ) {
			return array();
		}
		$modules = array_values( array_filter( array_map( 'sanitize_text_field', (array) $modules ) ) );
		$ids     = array_map( 'intval', (array) lb_pool( $modules ? array( 'modules' => $modules ) : array() ) );
		return $choix ? self::with_choices( $ids ) : $ids;
	}

	/**
	 * Garde les questions à propositions, d'après la copie française gardée par LogiQ (1.2.0 ou plus récent).
	 * Avec une version plus ancienne (pas de copie), la liste est rendue telle quelle.
	 */
	public static function with_choices( $ids ) {
		global $wpdb;
		if ( ! $ids || ! class_exists( 'LB_DB' ) ) {
			return $ids;
		}
		$t = LB_DB::t( 'contenus' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
			return $ids;
		}
		$types = "'" . implode( "','", self::CHOIX ) . "'";
		$ok    = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$ok = array_merge( $ok, array_map( 'intval', (array) $wpdb->get_col( "SELECT question_id FROM $t WHERE langue = 'fr' AND type IN ($types) AND question_id IN (" . implode( ',', $chunk ) . ')' ) ) ); // phpcs:ignore
		}
		return array_values( array_intersect( $ids, $ok ) );
	}


	/**
	 * Modules actifs de la banque avec leur nombre de questions jouables (code, titre, annee, orientation, n)
	 * et de questions à propositions (choix). Les nombres viennent du même tirage que la partie (lb_pool) :
	 * un module affiché avec des questions en a vraiment à tirer.
	 */
	public static function modules() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		global $wpdb;
		if ( ! self::available() ) {
			return array();
		}
		$tq     = LB_DB::t( 'questions' );
		$ids    = self::pool( array() );
		$choix  = array_flip( self::with_choices( $ids ) );
		$counts = array();
		$nch    = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			foreach ( (array) $wpdb->get_results( "SELECT question_id, module FROM $tq WHERE question_id IN (" . implode( ',', $chunk ) . ')', ARRAY_A ) as $r ) { // phpcs:ignore
				$m            = (string) $r['module'];
				$counts[ $m ] = ( $counts[ $m ] ?? 0 ) + 1;
				if ( isset( $choix[ (int) $r['question_id'] ] ) ) {
					$nch[ $m ] = ( $nch[ $m ] ?? 0 ) + 1;
				}
			}
		}
		$out = array();
		foreach ( lb_modules( array() ) as $m ) {
			$out[] = array(
				'code'        => $m['code'],
				'titre'       => $m['titre'],
				'annee'       => $m['annee'],
				'orientation' => $m['orientation'],
				'n'           => $counts[ $m['code'] ] ?? 0,
				'choix'       => $nch[ $m['code'] ] ?? 0,
			);
		}
		$cache = $out;
		return $out;
	}

	/** Modules qui ont au moins une question à tirer (seulement à propositions si $choix). */
	public static function modules_jouables( $choix = false ) {
		return array_values(
			array_filter(
				self::modules(),
				function ( $m ) use ( $choix ) {
					return (int) $m[ $choix ? 'choix' : 'n' ] > 0;
				}
			)
		);
	}

	/**
	 * Classement d'une question (module, titre du module, domaine, charge, titre…) ou null.
	 */
	public static function row( $id ) {
		if ( ! self::available() ) {
			return null;
		}
		$row = lb_row( (int) $id );
		if ( ! $row ) {
			return null;
		}
		$mod                 = function_exists( 'lb_modules' ) ? LB_API::module( $row['module'] ) : null;
		$row['module_titre'] = $mod['titre'] ?? '';
		return $row;
	}

	/**
	 * Question à « 120 s » : domaine Maths ou charge 3 (calcul, procédure).
	 */
	public static function is_long( $row ) {
		return $row && ( 'maths' === ( $row['domaine'] ?? '' ) || 3 === (int) ( $row['charge'] ?? 0 ) );
	}

	public static function year_label( $annee ) {
		$labels = array(
			'1'   => '1re année',
			'2'   => '2e année',
			'3'   => '3e année',
			'all' => 'Toutes les années',
		);
		return $labels[ (string) $annee ] ?? 'Autres modules';
	}

	/**
	 * Contenu d'une question pour l'appli (texte, image, propositions, réponse, explication, repère, thème),
	 * préparé par LogiQ à partir de sa propre copie (jamais lu dans Sensei).
	 */
	public static function payload( $id, $with_answer, $seed, $lang = null ) {
		if ( ! self::available() ) {
			$out = array( 'id' => (int) $id, 'type' => 'single-line', 'texte' => LP_I18N::t( 'LogiQ n’est pas active sur le site.' ), 'contenu' => '', 'image' => '', 'choix' => array(), 'module' => '', 'module_titre' => '', 'repere' => '', 'theme' => '', 'niveau' => 0 );
			if ( $with_answer ) {
				$out['reponse']     = array();
				$out['explication'] = '';
			}
			return $out;
		}
		$lang = null === $lang ? LP_I18N::$lang : LP_I18N::clean( $lang );
		return lb_question( (int) $id, (bool) $with_answer, (int) $seed, $lang ); // dans la langue de la partie (le français si la traduction manque)
	}

	/**
	 * Statistiques communes : $juste null au tirage, true ou false au verdict.
	 */
	public static function record( $id, $juste = null ) {
		if ( self::available() && function_exists( 'lb_record' ) && $id ) {
			lb_record( (int) $id, self::JEU, $juste );
		}
	}
}
