<?php
/**
 * Accès aux questions : LogiPoly n'a plus de banque à lui, il lit celle de l'extension LogiBanque
 * (banque commune à tous les jeux de LogiProf : classement, questions propres, statistiques).
 *
 * Tout passe par l'interface PHP de LogiBanque (lb_pool, lb_modules, lb_row, lb_question, lb_record).
 * Seul le nombre de questions par module est lu directement dans sa table, pour éviter 70 requêtes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Bank {

	/** Identifiant de LogiPoly dans les statistiques communes. */
	const JEU = 'logipoly';

	/** LogiBanque est-elle active ? */
	public static function available() {
		return function_exists( 'lb_pool' ) && function_exists( 'lb_question' ) && class_exists( 'LB_DB' );
	}

	/** Dernière version de LogiBanque sur GitHub. */
	const TELECHARGER = 'https://github.com/logiprof/logibanque/releases/latest';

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
	 * LogiBanque écarte les questions exclues, les doublons, celles qui demandent un document de contexte
	 * et celles des modules désactivés.
	 */
	public static function pool( $modules ) {
		if ( ! self::available() ) {
			return array();
		}
		$modules = array_values( array_filter( array_map( 'sanitize_text_field', (array) $modules ) ) );
		return self::published( lb_pool( $modules ? array( 'modules' => $modules ) : array() ) );
	}

	/**
	 * Sécurité : seulement les questions encore publiées (jamais une question à la corbeille ou en brouillon
	 * dans Sensei), quelle que soit la version de LogiBanque.
	 */
	private static function published( $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', (array) $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$ok = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$ok = array_merge( $ok, array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND ID IN (" . implode( ',', $chunk ) . ')' ) ) ); // phpcs:ignore
		}
		return array_values( array_intersect( $ids, $ok ) );
	}

	/**
	 * Modules actifs de la banque avec leur nombre de questions jouables (code, titre, annee, orientation, n).
	 */
	public static function modules() {
		global $wpdb;
		if ( ! self::available() ) {
			return array();
		}
		$counts = array();
		$tq     = LB_DB::t( 'questions' );
		foreach ( (array) $wpdb->get_results( "SELECT q.module, COUNT(*) AS n FROM $tq q WHERE q.statut <> 'exclu' AND q.doublon_de = 0 AND q.contexte = 0 AND EXISTS (SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = q.question_id AND p.post_status = 'publish') GROUP BY q.module", ARRAY_A ) as $r ) { // phpcs:ignore
			$counts[ $r['module'] ] = (int) $r['n'];
		}
		$out = array();
		foreach ( lb_modules( array() ) as $m ) {
			$out[] = array(
				'code'        => $m['code'],
				'titre'       => $m['titre'],
				'annee'       => $m['annee'],
				'orientation' => $m['orientation'],
				'n'           => $counts[ $m['code'] ] ?? 0,
			);
		}
		return $out;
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
	 * préparé par LogiBanque.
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
