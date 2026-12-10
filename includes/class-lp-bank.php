<?php
/**
 * Banque de questions propre à LogiPoly (tables lp_questions et lp_modules).
 *
 * Les questions elles-mêmes restent dans Sensei LMS : la banque ne garde que leur classement
 * (module, charge, thème, exclusions). Elle se remplit de trois façons, sans jamais rien modifier ailleurs :
 *  - copie unique du classement de LogiTour, s'il est installé ;
 *  - lecture des questions de Sensei, rangées par module grâce à leur catégorie (ex. « M102.4 ») ;
 *  - import d'un fichier CSV (même format que l'export de LogiTour ou de LogiPoly).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Bank {

	public static function tq() {
		return LP_DB::t( 'questions' );
	}

	public static function tm() {
		return LP_DB::t( 'modules' );
	}

	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::tq() ); // phpcs:ignore
	}

	/**
	 * Questions jouables : ni exclues, ni dépendantes d'un contexte (étude de cas).
	 */
	private static function quality_where() {
		return array( "q.statut <> 'exclu'", 'q.contexte = 0' );
	}

	/**
	 * Identifiants des questions jouables pour une liste de modules (vide : toute la banque).
	 */
	public static function pool( $modules ) {
		global $wpdb;
		$where   = self::quality_where();
		$modules = array_filter( array_map( 'sanitize_text_field', (array) $modules ) );
		if ( $modules ) {
			$where[] = "q.module IN ('" . implode( "','", array_map( 'esc_sql', $modules ) ) . "')";
		}
		return array_map( 'intval', (array) $wpdb->get_col( 'SELECT q.question_id FROM ' . self::tq() . ' q WHERE ' . implode( ' AND ', $where ) ) ); // phpcs:ignore
	}

	/**
	 * Modules avec leur nombre de questions jouables.
	 */
	public static function modules() {
		global $wpdb;
		$where = self::quality_where();
		return (array) $wpdb->get_results( 'SELECT m.code, m.titre, m.annee, m.orientation, COUNT(q.question_id) AS n FROM ' . self::tm() . ' m LEFT JOIN ' . self::tq() . ' q ON q.module = m.code AND ' . implode( ' AND ', $where ) . ' GROUP BY m.code, m.titre, m.annee, m.orientation ORDER BY m.code', ARRAY_A ); // phpcs:ignore
	}

	public static function row( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT q.*, m.titre AS module_titre FROM ' . self::tq() . ' q LEFT JOIN ' . self::tm() . ' m ON m.code = q.module WHERE q.question_id = %d', $id ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Question à « 120 s » : classée Maths ou de charge 3 (calcul, procédure).
	 */
	public static function is_long( $row ) {
		return $row && ( 'maths' === $row['zone'] || 3 === (int) $row['niveau'] );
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

	/* ------------------------------------------------------ Remplissage */

	/**
	 * La banque de LogiTour est-elle présente sur le site (même si LogiTour est désactivé) ?
	 */
	public static function logitour_available() {
		global $wpdb;
		$t = $wpdb->prefix . 'cm_questions';
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) && (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); // phpcs:ignore
	}

	/**
	 * Copie le classement de LogiTour. Les questions déjà présentes sont mises à jour seulement si $replace.
	 *
	 * @return int nombre de questions copiées.
	 */
	public static function copy_from_logitour( $replace = false ) {
		global $wpdb;
		if ( ! self::logitour_available() ) {
			return 0;
		}
		$cq   = $wpdb->prefix . 'cm_questions';
		$cm   = $wpdb->prefix . 'cm_modules';
		$mods = (array) $wpdb->get_results( "SELECT code, titre, annee, orientation, zone FROM $cm", ARRAY_A ); // phpcs:ignore
		foreach ( $mods as $m ) {
			self::upsert_module( $m, $replace );
		}
		$have = $replace ? array() : array_flip( array_map( 'intval', (array) $wpdb->get_col( 'SELECT question_id FROM ' . self::tq() ) ) ); // phpcs:ignore
		$n    = 0;
		$off  = 0;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT question_id, module, niveau, zone, statut, contexte, titre, categorie FROM $cq ORDER BY question_id LIMIT 500 OFFSET %d", $off ), ARRAY_A ); // phpcs:ignore
			$off += 500;
			$batch = array();
			foreach ( $rows as $r ) {
				if ( isset( $have[ (int) $r['question_id'] ] ) ) {
					continue;
				}
				$batch[] = $r;
			}
			$n += self::insert_questions( $batch, $replace );
		} while ( count( $rows ) === 500 );
		return $n;
	}

	/**
	 * Ajoute les questions publiées de Sensei qui ne sont pas encore dans la banque.
	 * Le module vient de la catégorie de la question (« M102.4 », « M311 Evaluation »…).
	 *
	 * @return array [ ajoutées, sans module ]
	 */
	public static function import_from_sensei() {
		global $wpdb;
		if ( ! post_type_exists( 'question' ) ) {
			return array( 0, 0 );
		}
		$have   = array_flip( array_map( 'intval', (array) $wpdb->get_col( 'SELECT question_id FROM ' . self::tq() ) ) ); // phpcs:ignore
		$ids    = array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'question' AND post_status = 'publish'" ) ); // phpcs:ignore
		$added  = 0;
		$nomod  = 0;
		$batch  = array();
		$titles = array();
		foreach ( $ids as $id ) {
			if ( isset( $have[ $id ] ) ) {
				continue;
			}
			$terms = wp_get_post_terms( $id, 'question-category', array( 'fields' => 'names' ) );
			$terms = is_wp_error( $terms ) ? array() : (array) $terms;
			$cat   = '';
			$mod   = '';
			foreach ( $terms as $t ) {
				if ( preg_match( '/\bM\d{3}\b/u', $t, $m ) ) {
					$mod = $m[0];
					$cat = $t;
					break;
				}
			}
			if ( ! $mod ) {
				++$nomod;
				continue;
			}
			$maths   = (bool) preg_match( '/math/i', $cat );
			$batch[] = array(
				'question_id' => $id,
				'module'      => $mod,
				'niveau'      => 0,
				'zone'        => $maths ? 'maths' : '',
				'statut'      => 'propose',
				'contexte'    => 0,
				'titre'       => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
				'categorie'   => $cat,
			);
			$titles[ $mod ] = true;
			if ( count( $batch ) >= 200 ) {
				$added += self::insert_questions( $batch );
				$batch  = array();
			}
		}
		$added += self::insert_questions( $batch );
		// Modules inconnus : titre repris d'un cours Sensei dont le nom commence par le code.
		foreach ( array_keys( $titles ) as $code ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT code FROM ' . self::tm() . ' WHERE code = %s', $code ) ); // phpcs:ignore
			if ( $exists ) {
				continue;
			}
			$course = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE post_type = 'course' AND post_status IN ('publish','private','draft') AND post_title LIKE %s ORDER BY ID LIMIT 1", $wpdb->esc_like( $code ) . '%' ) ); // phpcs:ignore
			$titre  = trim( preg_replace( '/^' . $code . '\s*[–\-:|]*\s*/u', '', html_entity_decode( $course, ENT_QUOTES, 'UTF-8' ) ) );
			self::upsert_module( array( 'code' => $code, 'titre' => $titre, 'annee' => self::guess_year( $code ) ), false );
		}
		return array( $added, $nomod );
	}

	/**
	 * Année probable d'un module d'après son numéro (M1xx à M3xx : 1re, M4xx-M5xx : 2e, M6xx et plus : 3e).
	 */
	private static function guess_year( $code ) {
		$n = (int) substr( $code, 1, 1 );
		return $n <= 3 ? '1' : ( $n <= 5 ? '2' : '3' );
	}

	private static function upsert_module( $m, $replace ) {
		global $wpdb;
		$code = sanitize_text_field( $m['code'] ?? '' );
		if ( '' === $code ) {
			return;
		}
		$data   = array(
			'code'        => $code,
			'titre'       => sanitize_text_field( $m['titre'] ?? '' ),
			'annee'       => sanitize_text_field( $m['annee'] ?? '' ),
			'orientation' => sanitize_text_field( $m['orientation'] ?? '' ),
		);
		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT code FROM ' . self::tm() . ' WHERE code = %s', $code ) ); // phpcs:ignore
		if ( ! $exists ) {
			$wpdb->insert( self::tm(), $data );
		} elseif ( $replace ) {
			$wpdb->update( self::tm(), $data, array( 'code' => $code ) );
		}
	}

	/**
	 * Insère (ou remplace) des questions classées.
	 */
	private static function insert_questions( $rows, $replace = false ) {
		global $wpdb;
		if ( ! $rows ) {
			return 0;
		}
		$vals = array();
		foreach ( $rows as $r ) {
			$vals[] = $wpdb->prepare(
				'(%d,%s,%d,%s,%s,%d,%s,%s)',
				(int) $r['question_id'],
				mb_substr( (string) $r['module'], 0, 20 ),
				(int) $r['niveau'],
				mb_substr( (string) $r['zone'], 0, 20 ),
				in_array( $r['statut'], array( 'propose', 'valide', 'a_revoir', 'exclu' ), true ) ? $r['statut'] : 'propose',
				(int) $r['contexte'] ? 1 : 0,
				(string) $r['titre'],
				mb_substr( (string) $r['categorie'], 0, 190 )
			);
		}
		$verb = $replace ? 'REPLACE' : 'INSERT IGNORE';
		$wpdb->query( "$verb INTO " . self::tq() . ' (question_id,module,niveau,zone,statut,contexte,titre,categorie) VALUES ' . implode( ',', $vals ) ); // phpcs:ignore
		return count( $rows );
	}

	/**
	 * Import CSV : colonnes id_sensei (ou question_id), module, niveau, zone, statut, contexte_requis (ou contexte),
	 * categorie, question (ou titre), et pour les modules annee, orientation, titre_module.
	 */
	public static function import_rows( $rows ) {
		$batch = array();
		$mods  = array();
		foreach ( $rows as $r ) {
			$id  = (int) ( $r['id_sensei'] ?? $r['question_id'] ?? 0 );
			$mod = sanitize_text_field( $r['module'] ?? '' );
			if ( ! $id || '' === $mod ) {
				continue;
			}
			$batch[] = array(
				'question_id' => $id,
				'module'      => $mod,
				'niveau'      => (int) ( $r['niveau'] ?? 0 ),
				'zone'        => sanitize_key( $r['zone'] ?? '' ),
				'statut'      => sanitize_key( $r['statut'] ?? 'propose' ),
				'contexte'    => (int) ( $r['contexte_requis'] ?? $r['contexte'] ?? 0 ),
				'titre'       => sanitize_text_field( $r['question'] ?? $r['titre'] ?? '' ),
				'categorie'   => sanitize_text_field( $r['categorie'] ?? '' ),
			);
			if ( ! isset( $mods[ $mod ] ) ) {
				$mods[ $mod ] = array(
					'code'        => $mod,
					'titre'       => sanitize_text_field( $r['titre_module'] ?? '' ),
					'annee'       => sanitize_text_field( $r['annee'] ?? '' ),
					'orientation' => sanitize_text_field( $r['orientation'] ?? '' ),
				);
			}
		}
		foreach ( $mods as $m ) {
			if ( '' === $m['annee'] ) {
				$m['annee'] = self::guess_year( $m['code'] );
			}
			self::upsert_module( $m, '' !== $m['titre'] );
		}
		$n = 0;
		foreach ( array_chunk( $batch, 300 ) as $chunk ) {
			$n += self::insert_questions( $chunk, true );
		}
		return $n;
	}

	/* -------------------------------------------------- Contenu affiché */

	/**
	 * Contenu d'une question pour l'appli : texte, image et propositions lus dans Sensei.
	 */
	public static function payload( $id, $with_answer, $seed ) {
		$row = self::row( $id );
		$out = LP_Sensei::payload( (int) $id, $with_answer, (int) $seed, $row ? $row : array() );

		$out['module']       = $row['module'] ?? '';
		$out['module_titre'] = $row['module_titre'] ?? '';
		// Repère (ex. « M102.4 ») et thème : texte de la catégorie Sensei, sinon titre du module.
		$out['repere'] = $out['module'];
		$out['theme']  = $out['module_titre'];
		$cat           = $row ? trim( (string) $row['categorie'] ) : '';
		if ( preg_match( '/^(M\d{3}(?:\.\d+)+)\s*(.*)$/u', $cat, $m ) ) {
			$out['repere'] = $m[1];
			$cat           = $m[2];
		} else {
			$cat = preg_replace( '/^(?:MES-)?M?\d+(?:\.\d+)*\s*/u', '', $cat );
		}
		$cat = trim( (string) $cat, " .–-" );
		if ( preg_match_all( '/\p{L}/u', $cat ) >= 4 ) {
			$out['theme'] = $cat;
		}
		$out['niveau'] = $row ? (int) $row['niveau'] : 0;
		return $out;
	}
}
