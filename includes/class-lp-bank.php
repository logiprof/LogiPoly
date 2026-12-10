<?php
/**
 * Lecture de la banque de questions de LogiTour (tables cm_questions et cm_modules),
 * sans jamais la modifier. Les questions elles-mêmes restent dans Sensei LMS.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Bank {

	private static function tq() {
		global $wpdb;
		return $wpdb->prefix . 'cm_questions';
	}

	private static function tm() {
		global $wpdb;
		return $wpdb->prefix . 'cm_modules';
	}

	/**
	 * Filtres de qualité repris des réglages de LogiTour.
	 */
	private static function quality_where() {
		$where = array( "q.statut <> 'exclu'" );
		$s     = function_exists( 'cm_settings' ) ? cm_settings() : array( 'include_context' => 0, 'include_review' => 1 );
		if ( empty( $s['include_context'] ) ) {
			$where[] = 'q.contexte = 0';
		}
		if ( empty( $s['include_review'] ) ) {
			$where[] = "q.statut <> 'a_revoir'";
		}
		return $where;
	}

	/**
	 * Identifiants des questions jouables pour une liste de modules (vide : toute la banque).
	 */
	public static function pool( $modules ) {
		global $wpdb;
		if ( ! lp_logitour_ok() ) {
			return array();
		}
		$where   = self::quality_where();
		$modules = array_filter( array_map( 'sanitize_text_field', (array) $modules ) );
		if ( $modules ) {
			$where[] = "q.module IN ('" . implode( "','", array_map( 'esc_sql', $modules ) ) . "')";
		}
		return array_map( 'intval', (array) $wpdb->get_col( 'SELECT q.question_id FROM ' . self::tq() . ' q WHERE ' . implode( ' AND ', $where ) ) ); // phpcs:ignore
	}

	/**
	 * Modules de la banque avec leur nombre de questions jouables, groupés par année.
	 */
	public static function modules() {
		global $wpdb;
		if ( ! lp_logitour_ok() ) {
			return array();
		}
		$where = self::quality_where();
		$rows  = (array) $wpdb->get_results( 'SELECT m.code, m.titre, m.annee, m.orientation, COUNT(q.question_id) AS n FROM ' . self::tm() . ' m LEFT JOIN ' . self::tq() . ' q ON q.module = m.code AND ' . implode( ' AND ', $where ) . ' GROUP BY m.code, m.titre, m.annee, m.orientation ORDER BY m.code', ARRAY_A ); // phpcs:ignore
		return $rows;
	}

	public static function row( $id ) {
		global $wpdb;
		if ( ! lp_logitour_ok() ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT q.*, m.titre AS module_titre FROM ' . self::tq() . ' q LEFT JOIN ' . self::tm() . ' m ON m.code = q.module WHERE q.question_id = %d', $id ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Question à « 120 s » : classée Maths ou de charge 3 (calcul, procédure).
	 */
	public static function is_long( $row ) {
		return $row && ( 'maths' === $row['zone'] || 3 === (int) $row['niveau'] );
	}

	/**
	 * Contenu d'une question pour l'appli (même affichage que LogiTour).
	 */
	public static function payload( $id, $with_answer, $seed ) {
		$row = self::row( $id );
		if ( class_exists( 'CM_Sensei' ) ) {
			$out = CM_Sensei::payload( (int) $id, $with_answer, (int) $seed, $row ? $row : array() );
		} else {
			$out = array(
				'id'      => (int) $id,
				'type'    => 'single-line',
				'texte'   => $row['titre'] ?? '',
				'contenu' => '',
				'image'   => '',
				'choix'   => array(),
			);
			if ( $with_answer ) {
				$out['reponse']     = array();
				$out['explication'] = '';
			}
		}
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
