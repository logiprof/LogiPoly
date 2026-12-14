<?php
/**
 * 1.11.0 : « Annuler la dernière action » et fichier de révision du plateau.
 *
 * Avant chaque action qui change le jeu, l'état du plateau est enregistré (tour, lancer, effets,
 * joueurs, titres, cartes en main, tirages récents, fin du journal). Annuler remet cet état.
 * Le joueur peut annuler sa propre dernière action (sauf un lancer de dés ou une réponse) ; le banquier peut annuler
 * la dernière action du plateau.
 *
 * Fichier de révision : un petit fichier texte par plateau dans uploads/logipoly-rev/, changé à chaque action.
 * Les téléphones le lisent (fichier statique, sans démarrer WordPress) et ne demandent l'état complet
 * que quand il change : beaucoup moins de charge sur le serveur quand toute une classe joue.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Undo {

	const KEEP = 12;

	/** Colonnes de la partie et des joueurs que l'on remet. */
	const P_COLS = array( 'tour', 'effets', 'lancer', 'des', 'fin_tour', 'prec' );
	const J_COLS = array( 'ordre', 'sauter', 'quarantaine', 'q_attente', 'banquier', 'pos', 'tours' );

	/** Pendant une annulation, on n'enregistre rien. */
	public static $off = false;

	/**
	 * @param string $kind 'joueur' : le joueur peut l'annuler ; 'banquier' : seul le banquier (lancer de dés,
	 *                     réponses : sinon on pourrait relancer ou répondre une deuxième fois en connaissant la réponse).
	 */
	public static function save( $p, $j, $label, $kind = 'joueur' ) {
		global $wpdb;
		if ( self::$off || ! $p ) {
			return;
		}
		$pid  = (int) $p['id'];
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'parties' ) . ' WHERE id = %d', $pid ), ARRAY_A ); // phpcs:ignore
		$data = array(
			'partie'   => array_intersect_key( (array) $row, array_flip( self::P_COLS ) ),
			'joueurs'  => array(),
			'pos'      => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'possessions' ) . ' WHERE partie_id = %d', $pid ), ARRAY_A ), // phpcs:ignore
			'main'     => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'main' ) . ' WHERE partie_id = %d', $pid ), ARRAY_A ), // phpcs:ignore
			'tirages'  => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . ' WHERE partie_id = %d ORDER BY id DESC LIMIT 25', $pid ), ARRAY_A ), // phpcs:ignore
			'max_t'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM ' . LP_DB::t( 'tirages' ) . ' WHERE partie_id = %d', $pid ) ), // phpcs:ignore
			'max_j'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM ' . LP_DB::t( 'journal' ) . ' WHERE partie_id = %d', $pid ) ), // phpcs:ignore
			'kind'     => $kind,
			'max_main' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM ' . LP_DB::t( 'main' ) . ' WHERE partie_id = %d', $pid ) ), // phpcs:ignore
			'max_c'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM ' . LP_DB::t( 'compte' ) . ' WHERE partie_id = %d', $pid ) ), // phpcs:ignore
		);
		foreach ( LP_Game::joueurs( $pid ) as $x ) {
			$data['joueurs'][ (int) $x['id'] ] = array_intersect_key( $x, array_flip( self::J_COLS ) );
		}
		$wpdb->insert(
			self::table(),
			array(
				'partie_id' => $pid,
				'joueur_id' => (int) ( $j['id'] ?? 0 ),
				'label'     => mb_substr( (string) $label, 0, 190 ),
				'created'   => gmdate( 'Y-m-d H:i:s' ),
				'data'      => wp_json_encode( $data ),
			)
		);
		$old = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE partie_id = %d ORDER BY id DESC LIMIT 100 OFFSET %d', $pid, self::KEEP ) ); // phpcs:ignore
		if ( $old ) {
			$wpdb->query( 'DELETE FROM ' . self::table() . ' WHERE id IN (' . implode( ',', array_map( 'intval', $old ) ) . ')' ); // phpcs:ignore
		}
	}

	public static function table() {
		return LP_DB::t( 'annuler' );
	}

	public static function clear( $pid ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'partie_id' => (int) $pid ) );
	}

	public static function last( $pid ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT id, joueur_id, label, created FROM ' . self::table() . ' WHERE partie_id = %d ORDER BY id DESC LIMIT 1', (int) $pid ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Le joueur peut-il annuler cette action ? Le banquier : toujours la dernière action.
	 * Le joueur : sa propre dernière action, tant que c'est son tour (ou si c'était sa fin de tour)
	 * et s'il n'a pas tiré de question depuis (sinon il pourrait éviter une question difficile).
	 */
	public static function can( $p, $j, $s ) {
		global $wpdb;
		if ( ! $s ) {
			return false;
		}
		if ( (int) $j['banquier'] ) {
			return true;
		}
		if ( (int) $s['joueur_id'] !== (int) $j['id'] ) {
			return false;
		}
		$full = $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM ' . self::table() . ' WHERE id = %d', (int) $s['id'] ) ); // phpcs:ignore
		$d    = json_decode( (string) $full, true );
		if ( 'banquier' === ( $d['kind'] ?? 'joueur' ) ) {
			return false;
		}
		$tour = (int) ( $d['partie']['tour'] ?? 0 );
		if ( $tour !== (int) $j['id'] && (int) $p['tour'] !== (int) $j['id'] ) {
			return false;
		}
		$drawn = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . LP_DB::t( 'tirages' ) . " WHERE partie_id = %d AND id > %d AND joueur_id = %d AND type = 'question'", (int) $p['id'], (int) ( $d['max_t'] ?? 0 ), (int) $j['id'] ) ); // phpcs:ignore
		return 0 === $drawn;
	}

	public static function public_info( $p, $j ) {
		$s = self::last( $p['id'] );
		if ( ! $s ) {
			return null;
		}
		$by = LP_Game::joueur( (int) $s['joueur_id'] );
		return array(
			'id'     => (int) $s['id'],
			'label'  => $s['label'],
			'par'    => $by ? $by['prenom'] : '',
			'peut'   => self::can( $p, $j, $s ),
			'il_y_a' => max( 0, time() - strtotime( $s['created'] . ' UTC' ) ),
		);
	}

	/** Remet l'état enregistré. */
	public static function restore( $p, $j, $id ) {
		global $wpdb;
		$s = self::last( $p['id'] );
		if ( ! $s || (int) $s['id'] !== (int) $id ) {
			return new WP_Error( 'lp_annuler', LP_I18N::t( 'Cette action ne peut plus être annulée : une autre action a été faite entre-temps.' ), array( 'status' => 409 ) );
		}
		if ( ! self::can( $p, $j, $s ) ) {
			return new WP_Error( 'lp_annuler', LP_I18N::t( 'Seul le joueur qui a fait l\'action (pendant son tour) ou le banquier peut l\'annuler.' ), array( 'status' => 403 ) );
		}
		$d   = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM ' . self::table() . ' WHERE id = %d', (int) $id ) ), true ); // phpcs:ignore
		$pid = (int) $p['id'];
		if ( ! is_array( $d ) ) {
			return new WP_Error( 'lp_annuler', LP_I18N::t( 'Action introuvable.' ), array( 'status' => 404 ) );
		}
		$wpdb->update( LP_DB::t( 'parties' ), (array) $d['partie'], array( 'id' => $pid ) );
		foreach ( (array) $d['joueurs'] as $jid => $cols ) {
			$wpdb->update( LP_DB::t( 'joueurs' ), (array) $cols, array( 'id' => (int) $jid, 'partie_id' => $pid ) );
		}
		foreach ( array( 'possessions' => 'pos', 'main' => 'main' ) as $table => $k ) {
			$wpdb->delete( LP_DB::t( $table ), array( 'partie_id' => $pid ) );
			foreach ( (array) $d[ $k ] as $r ) {
				$wpdb->insert( LP_DB::t( $table ), $r );
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . LP_DB::t( 'tirages' ) . ' WHERE partie_id = %d AND id > %d', $pid, (int) $d['max_t'] ) ); // phpcs:ignore
		foreach ( (array) $d['tirages'] as $r ) {
			$wpdb->update( LP_DB::t( 'tirages' ), $r, array( 'id' => (int) $r['id'] ) );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . LP_DB::t( 'journal' ) . ' WHERE partie_id = %d AND id > %d', $pid, (int) $d['max_j'] ) ); // phpcs:ignore
		if ( isset( $d['max_c'] ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . LP_DB::t( 'compte' ) . ' WHERE partie_id = %d AND id > %d', $pid, (int) $d['max_c'] ) ); // phpcs:ignore
		}
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) );
		LP_DB::log( $pid, $j['id'], LP_I18N::f( '%1$s a annulé : %2$s.', $j['prenom'], $s['label'] ) );
		return array( 'label' => $s['label'] );
	}
}

/** Fichier de révision d'un plateau (uploads/logipoly-rev/). */
class LP_Rev {

	private static function dir() {
		$u = wp_upload_dir( null, false );
		return array( trailingslashit( $u['basedir'] ) . 'logipoly-rev', trailingslashit( $u['baseurl'] ) . 'logipoly-rev' );
	}

	private static function name( $pid ) {
		return 'p' . (int) $pid . '-' . substr( md5( (int) $pid . wp_salt( 'auth' ) ), 0, 12 ) . '.txt';
	}

	public static function bump( $pid ) {
		list( $dir ) = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			@file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore
		}
		@file_put_contents( $dir . '/' . self::name( $pid ), microtime( true ) . '-' . wp_rand( 1000, 9999 ) ); // phpcs:ignore
	}

	public static function url( $pid ) {
		list( $dir, $url ) = self::dir();
		if ( ! file_exists( $dir . '/' . self::name( $pid ) ) ) {
			self::bump( $pid );
		}
		return file_exists( $dir . '/' . self::name( $pid ) ) ? $url . '/' . self::name( $pid ) : '';
	}
}
