<?php
/**
 * API REST de l'appli : logipoly/v1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_REST {

	const NS = 'logipoly/v1';

	public static function routes() {
		$open   = '__return_true';
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'before' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'after' ), 10, 3 );
		$routes = array( 'join', 'register', 'reclaim', 'state', 'question', 'answer', 'verdict', 'owner', 'chance', 'apply', 'code', 'tour', 'quarantaine', 'titre', 'quitter', 'terminer', 'choisir', 'battle', 'des', 'proprio', 'annuler', 'argent', 'compte', 'journal', 'langue' );
		foreach ( $routes as $r ) {
			register_rest_route(
				self::NS,
				'/' . $r,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'r_' . $r ),
					'permission_callback' => $open,
				)
			);
		}
		// Logos des entreprises (publics, comme sur le plateau imprimé) : animation Logi3D « Jouer à logiPOLY ».
		register_rest_route(
			self::NS,
			'/logos',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'r_logos' ),
				'permission_callback' => $open,
			)
		);
	}

	public static function r_logos() {
		LP_DB::link_media_logos();
		$out = array();
		foreach ( LP_DB::titles( true, true ) as $t ) {
			$u = LP_DB::logo_url( $t['logo'] ?? '' );
			if ( $u && 'service' !== $t['type'] && 'normal' === LP_DB::affichage( $t ) ) {
				$out[ $t['nom'] ] = $u;
			}
		}
		$r = new WP_REST_Response( $out );
		$r->header( 'Cache-Control', 'public, max-age=3600' );
		return $r;
	}

	/** Plateau de la requête en cours (pour le fichier de révision) et état enregistré avant l'action. */
	public static $pid  = 0;
	public static $snap = 0;

	/**
	 * Avant l'action : on enregistre l'état du plateau pour « Annuler » (actions qui changent le jeu).
	 */
	public static function before( $response, $handler, $request ) {
		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/' . self::NS . '/' ) || null !== $response ) {
			return $response;
		}
		$r     = substr( $route, strlen( '/' . self::NS . '/' ) );
		$jeton = preg_replace( '/[^a-f0-9]/', '', (string) $request->get_param( 'jeton' ) );
		if ( strlen( $jeton ) < 32 ) {
			return $response;
		}
		$j = LP_Game::by_jeton( $jeton );
		$p = $j ? LP_DB::partie( (int) $j['partie_id'] ) : null;
		if ( ! $p || ! empty( $p['expired'] ) ) {
			return $response;
		}
		self::$pid     = (int) $p['id'];
		LP_I18N::$lang = ! empty( $j['langue'] ) ? LP_I18N::clean( $j['langue'] ) : LP_I18N::of( $p ); // 1.15.0 : langue du joueur
		$label         = self::undo_label( $r, $request, $p, $j );
		if ( '' !== $label ) {
			global $wpdb;
			$op   = sanitize_key( (string) $request->get_param( 'op' ) );
			$kind = in_array( $r, array( 'answer', 'verdict', 'choisir', 'owner' ), true ) || ( 'des' === $r && ! in_array( $op, array( 'case', 'position' ), true ) ) ? 'banquier' : 'joueur';
			LP_Undo::save( $p, $j, $label, $kind );
			self::$snap = (int) $wpdb->insert_id;
		}
		return $response;
	}

	/** Après l'action : une erreur n'est pas une action (on oublie l'état enregistré) ; sinon le fichier de révision change. */
	public static function after( $response, $handler, $request ) {
		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/' . self::NS . '/' ) ) {
			return $response;
		}
		if ( self::$snap && is_wp_error( $response ) ) {
			global $wpdb;
			$wpdb->delete( LP_Undo::table(), array( 'id' => self::$snap ) );
		}
		$r = substr( $route, strlen( '/' . self::NS . '/' ) );
		if ( self::$pid && ! in_array( $r, array( 'state', 'join' ), true ) && ! is_wp_error( $response ) ) {
			LP_Rev::bump( self::$pid );
		}
		self::$snap = 0;
		return $response;
	}

	/** Nom de l'action, tel qu'il s'affiche sur « Annuler » ; vide = l'action ne s'annule pas. */
	private static function undo_label( $r, $req, $p, $j ) {
		$op  = sanitize_key( (string) $req->get_param( 'op' ) );
		$nom = $j['prenom'];
		switch ( $r ) {
			case 'answer':
			case 'verdict':
			case 'choisir':
			case 'owner':
				return LP_I18N::f( 'réponse de %s', $nom );
			case 'apply':
				return LP_I18N::f( 'carte Chance de %s', $nom );
			case 'code':
				return LP_I18N::f( 'carte de %s', $nom );
			case 'quarantaine':
				return LP_I18N::f( 'quarantaine de %s', $nom );
			case 'des':
				if ( 'mode' === $op ) {
					return '';
				}
				if ( 'position' === $op ) {
					$x = LP_Game::joueur( (int) $req->get_param( 'joueur' ) );
					return LP_I18N::f( 'position de %s', $x ? $x['prenom'] : $nom );
				}
				return 'case' === $op ? LP_I18N::f( 'case choisie par %s', $nom ) : LP_I18N::f( 'lancer de dés de %s', $nom );
			case 'tour':
				if ( 'ordre' === $op ) {
					return LP_I18N::t( 'ordre de jeu' );
				}
				if ( 'banquier' === $op ) {
					return LP_I18N::t( 'changement de banquier' );
				}
				$cur = LP_Game::current( $p );
				if ( 'choisir' === $op ) {
					return LP_I18N::t( 'changement de tour' );
				}
				return LP_I18N::f( 'fin du tour de %s', $cur ? $cur['prenom'] : $nom );
			case 'titre':
				if ( 'vendre' === $op ) {
					$t  = LP_DB::title( (int) $req->get_param( 'titre' ) );
					$to = LP_Game::joueur( (int) $req->get_param( 'to' ) );
					return LP_I18N::f( 'vente de %1$s à %2$s', $t ? $t['nom'] : '?', $to ? $to['prenom'] : '?' );
				}
				return LP_I18N::f( 'opération sur un titre (%s)', $nom );
		}
		return '';
	}

	/** Annuler la dernière action (le joueur qui l'a faite ou le banquier). */
	public static function r_annuler( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		LP_Undo::$off = true;
		$r = LP_Undo::restore( $p, $j, (int) $req->get_param( 'id' ) );
		LP_Undo::$off = false;
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return self::out( array( 'ok' => true, 'message' => LP_I18N::f( 'Annulé : %s.', $r['label'] ) . ( LP_Moves::on( $p ) ? '' : ' ' . LP_I18N::t( 'Si des billets ont été échangés, rendez-les.' ) ) ) );
	}

	private static function out( $data ) {
		$r = rest_ensure_response( $data );
		if ( $r instanceof WP_REST_Response ) {
			$r->header( 'Cache-Control', 'no-store' );
			$r->header( 'X-Robots-Tag', 'noindex' );
		}
		return $r;
	}

	private static function rate( $key, $factor = 1 ) {
		$k = 'lp_rl_' . substr( md5( $key ), 0, 16 ) . '_' . gmdate( 'YmdHi' );
		$n = (int) get_transient( $k );
		if ( $n >= (int) lp_settings()['rate_per_min'] * $factor ) {
			return new WP_Error( 'lp_rate', LP_I18N::t( 'Trop de demandes : patiente quelques secondes.' ), array( 'status' => 429 ) );
		}
		set_transient( $k, $n + 1, 120 );
		return true;
	}

	/**
	 * Plateau par code (rejoindre).
	 */
	private static function by_code( WP_REST_Request $req ) {
		LP_I18N::$lang = LP_I18N::clean( $req->get_param( 'lang' ) );
		$code          = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $req->get_param( 'code' ) ) );
		if ( strlen( $code ) !== 4 ) {
			return new WP_Error( 'lp_code', LP_I18N::t( 'Le code compte 4 lettres.' ), array( 'status' => 400 ) );
		}
		$ok = self::rate( 'ip' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) . $code ); // phpcs:ignore
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$p = LP_DB::partie_by_code( $code );
		if ( ! $p ) {
			return new WP_Error( 'lp_code', LP_I18N::t( 'Code inconnu : vérifie-le sur la fiche du plateau.' ), array( 'status' => 404 ) );
		}
		if ( ! empty( $p['expired'] ) ) {
			return new WP_Error( 'lp_fin', LP_I18N::t( 'Cette partie est terminée.' ), array( 'status' => 410 ) );
		}
		LP_I18N::$lang = LP_I18N::of( $p );
		return $p;
	}

	/**
	 * Joueur et plateau par jeton.
	 *
	 * @return array|WP_Error [ partie, joueur ]
	 */
	private static function me( WP_REST_Request $req, $polling = false, $allow_end = false ) {
		global $wpdb;
		$jeton = preg_replace( '/[^a-f0-9]/', '', (string) $req->get_param( 'jeton' ) );
		if ( strlen( $jeton ) < 32 ) {
			return new WP_Error( 'lp_jeton', LP_I18N::t( 'Session perdue : rejoins le plateau à nouveau.' ), array( 'status' => 401 ) );
		}
		$ok = self::rate( $jeton . ( $polling ? 's' : '' ), $polling ? 2 : 1 );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$j = LP_Game::by_jeton( $jeton );
		if ( ! $j ) {
			return new WP_Error( 'lp_jeton', LP_I18N::t( 'Session perdue : rejoins le plateau à nouveau.' ), array( 'status' => 401 ) );
		}
		$p = LP_DB::partie( $j['partie_id'] );
		if ( $p ) {
			// 1.15.0 (alpEDIA 0.11.5) : chaque joueur joue dans sa langue (appli, questions, correction).
			LP_I18N::$lang = ! empty( $j['langue'] ) ? LP_I18N::clean( $j['langue'] ) : LP_I18N::of( $p );
		}
		if ( ! $p ) {
			return new WP_Error( 'lp_fin', LP_I18N::t( 'Cette partie est terminée.' ), array( 'status' => 410 ) );
		}
		if ( ! empty( $p['expired'] ) ) {
			// Une partie terminée reste visible 14 jours, pour télécharger le PDF des questions.
			if ( ! $allow_end || strtotime( $p['expires'] . ' UTC' ) < time() - 14 * DAY_IN_SECONDS ) {
				return new WP_Error( 'lp_fin', LP_I18N::t( 'Cette partie est terminée.' ), array( 'status' => 410 ) );
			}
		}
		if ( ! $j['vu'] || strtotime( $j['vu'] . ' UTC' ) < time() - 20 ) {
			$wpdb->update( LP_DB::t( 'joueurs' ), array( 'vu' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $j['id'] ) );
		}
		return array( $p, $j );
	}

	private static function public_partie( $p ) {
		$mods  = LP_Draw::modules_of( $p );
		return array(
			'nom'     => $p['nom'],
			'code'    => $p['code'],
			'langue'  => LP_I18N::of( $p ),
			'table'   => (int) $p['table_no'],
			'modules' => $mods,
			'des'     => in_array( (string) ( $p['des'] ?? '' ), array( 'appli', 'physiques' ), true ) ? $p['des'] : '',
			'v'       => LP_VERSION,
		);
	}

	private static function joueurs_public( $p, $me_id = 0, $pos = array() ) {
		global $wpdb;
		$codes = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT joueur_id, COUNT(*) AS n FROM ' . LP_DB::t( 'main' ) . " WHERE partie_id = %d AND statut IN ('main','active') GROUP BY joueur_id", $p['id'] ), ARRAY_A ) as $r ) { // phpcs:ignore
			$codes[ (int) $r['joueur_id'] ] = (int) $r['n'];
		}
		$nt = array();
		foreach ( $pos as $o ) {
			$nt[ (int) $o['joueur_id'] ] = ( $nt[ (int) $o['joueur_id'] ] ?? 0 ) + 1;
		}
		$cols = lp_couleurs();
		$out  = array();
		foreach ( LP_Game::joueurs( $p['id'] ) as $j ) {
			$out[] = array(
				'id'          => (int) $j['id'],
				'prenom'      => $j['prenom'],
				'couleur'     => $j['couleur'],
				'hex'         => $cols[ $j['couleur'] ]['hex'] ?? '#888',
				'ordre'       => (int) $j['ordre'],
				'quarantaine' => (int) $j['quarantaine'],
				'sauter'      => (int) $j['sauter'],
				'titres'      => $nt[ (int) $j['id'] ] ?? 0,
				'codes'       => $codes[ (int) $j['id'] ] ?? 0,
				'banquier'    => (bool) (int) $j['banquier'],
				'moi'         => (int) $j['id'] === (int) $me_id,
				'actif'       => $j['vu'] && strtotime( $j['vu'] . ' UTC' ) > time() - 90,
				'pos'         => (int) $j['pos'],
				'tours'       => (int) $j['tours'],
				'case'        => LP_Moves::on( $p ) ? LP_Board::get( (int) $j['pos'] )['nom'] : '',
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------ Entrée */

	public static function r_join( WP_REST_Request $req ) {
		$p = self::by_code( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$couleurs = array();
		foreach ( lp_couleurs() as $k => $c ) {
			$couleurs[] = array( 'key' => $k, 'label' => LP_I18N::t( $c['label'] ), 'hex' => $c['hex'] );
		}
		return self::out(
			array(
				'partie'   => self::public_partie( $p ),
				'joueurs'  => self::joueurs_public( $p ),
				'couleurs' => $couleurs,
				'max'      => LP_Game::MAX_JOUEURS,
				'redirect' => (string) apply_filters( 'logipoly_app_redirect', '', $p['code'] ),
			)
		);
	}

	public static function r_register( WP_REST_Request $req ) {
		$p = self::by_code( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$j = LP_Game::add( $p, (string) $req->get_param( 'prenom' ), sanitize_key( (string) $req->get_param( 'couleur' ) ), (bool) $req->get_param( 'banquier' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		self::set_lang( $j, $req->get_param( 'lang' ) );
		LP_Rev::bump( (int) $p['id'] ); // les autres téléphones voient tout de suite le nouveau joueur
		return self::out( array( 'jeton' => $j['jeton'] ) );
	}

	public static function r_reclaim( WP_REST_Request $req ) {
		$p = self::by_code( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$j = LP_Game::reclaim( $p, (int) $req->get_param( 'joueur' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		self::set_lang( $j, $req->get_param( 'lang' ) );
		LP_Rev::bump( (int) $p['id'] ); // les autres téléphones voient tout de suite le nouveau joueur
		return self::out( array( 'jeton' => $j['jeton'] ) );
	}

	/** 1.15.0 : langue choisie sur ce téléphone (fr, de, it). */
	private static function set_lang( $j, $l ) {
		global $wpdb;
		if ( null === $l || '' === (string) $l ) {
			return;
		}
		$wpdb->update( LP_DB::t( 'joueurs' ), array( 'langue' => LP_I18N::clean( $l ) ), array( 'id' => (int) $j['id'] ) );
	}

	/** Changer la langue de son appli en cours de partie. */
	public static function r_langue( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( , $j ) = $m;
		$l = sanitize_key( (string) $req->get_param( 'l' ) );
		if ( ! isset( LP_I18N::LANGS[ $l ] ) ) {
			return new WP_Error( 'lp_langue', LP_I18N::t( 'Langue inconnue.' ), array( 'status' => 400 ) );
		}
		self::set_lang( $j, $l );
		return self::out( array( 'ok' => true, 'langue' => $l ) );
	}

	/**
	 * 1.15.0 (alpEDIA 0.11.4) · Tout le journal du plateau, avec l'heure, du plus récent au plus ancien,
	 * par pages de 300 lignes (« avant » = id de la dernière ligne reçue).
	 */
	public static function r_journal( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req, true, true );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p ) = $m;
		$avant = (int) $req->get_param( 'avant' );
		$t     = LP_DB::t( 'journal' );
		$rows  = (array) ( $avant
			? $wpdb->get_results( $wpdb->prepare( "SELECT id, texte, created FROM $t WHERE partie_id = %d AND id < %d ORDER BY id DESC LIMIT 301", $p['id'], $avant ), ARRAY_A ) // phpcs:ignore
			: $wpdb->get_results( $wpdb->prepare( "SELECT id, texte, created FROM $t WHERE partie_id = %d ORDER BY id DESC LIMIT 301", $p['id'] ), ARRAY_A ) ); // phpcs:ignore
		$out = array();
		foreach ( array_slice( $rows, 0, 300 ) as $r ) {
			$out[] = array(
				'id'    => (int) $r['id'],
				't'     => strtotime( $r['created'] . ' UTC' ),
				'texte' => $r['texte'],
			);
		}
		return self::out( array( 'lignes' => $out, 'plus' => count( $rows ) > 300, 'maintenant' => time() ) );
	}

	/**
	 * 1.15.0 (alpEDIA 0.11.1, 0.11.6) · La question à choix d'un autre joueur du plateau : tout le monde la voit
	 * et peut répondre pour s'entraîner (sans effet sur la partie). Après le verdict (2 minutes) : la correction.
	 * La question est dans la langue de celui qui regarde, avec les mêmes lettres.
	 */
	private static function table_q( $p, $j ) {
		global $wpdb;
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . " WHERE partie_id = %d AND type = 'question' AND joueur_id <> %d AND verdict <> 'annule' AND contexte <> 'battle' AND drawn_at > %s ORDER BY id DESC LIMIT 1", $p['id'], $j['id'], gmdate( 'Y-m-d H:i:s', time() - 600 ) ), ARRAY_A ); // phpcs:ignore
		if ( ! $t ) {
			return null;
		}
		$meta = json_decode( (string) $t['meta'], true );
		$meta = is_array( $meta ) ? $meta : array();
		if ( ! empty( $meta['proprio_offre'] ) && strtotime( $t['drawn_at'] . ' UTC' ) > time() ) {
			return null; // fenêtre du propriétaire : la question n'est pas encore montrée
		}
		$done = in_array( $t['verdict'], array( 'juste', 'faux' ), true );
		if ( $done && time() - (int) ( $meta['verdict_at'] ?? 0 ) > 120 ) {
			return null;
		}
		$r = LP_Draw::result( $t, $done );
		$q = $r['question'];
		if ( empty( $q['cliquable'] ) || 'ordering' === ( $q['type'] ?? '' ) ) {
			return null;
		}
		$who = LP_Game::joueur( (int) $t['joueur_id'] );
		$out = array(
			'tirage'     => (int) $t['id'],
			'joueur'     => (int) $t['joueur_id'],
			'prenom'     => $who ? $who['prenom'] : '?',
			'contexte'   => $t['contexte'],
			'chrono'     => (int) $t['chrono'],
			'debut'      => $r['debut'],
			'maintenant' => time(),
			'verdict'    => $done ? $t['verdict'] : '',
			'visiteur'   => (int) ( $meta['visiteur'] ?? 0 ),
		);
		if ( $done ) {
			$out['bonnes']      = LP_Draw::good_letters( $q );
			$out['choisis']     = array_values( (array) ( $meta['choisis'] ?? array() ) );
			$out['explication'] = (string) ( $q['explication'] ?? '' );
			unset( $q['reponse'] );
		}
		unset( $q['explication'] );
		$out['question'] = $q;
		return $out;
	}

	/* ------------------------------------------------------------- État */

	public static function r_state( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req, true, true );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		if ( ! empty( $p['expired'] ) ) {
			return self::out( self::end_state( $p, $j ) );
		}
		$s       = lp_settings();
		$pos     = LP_Game::possessions( $p );
		$joueurs = self::joueurs_public( $p, $j['id'], $pos );
		$names   = array_column( $joueurs, 'prenom', 'id' );
		$owned   = array();
		foreach ( $pos as $o ) {
			$owned[ (int) $o['id'] ] = true;
		}
		$catalogue = array();
		foreach ( LP_DB::titles( true ) as $t ) {
			$catalogue[] = array(
				'id'      => (int) $t['id'],
				'nom'     => $t['nom'],
				'groupe'  => LP_I18N::t( $t['groupe'] ),
				'couleur' => $t['couleur'],
				'type'    => $t['type'],
				'prix'    => (int) $t['prix'],
				'logo'    => LP_DB::logo_url( $t['logo'] ?? '' ),
				'flou'     => ! empty( $t['flou'] ),
				'flou_nom' => (string) ( $t['flou_nom'] ?? '' ),
				'libre'   => empty( $owned[ (int) $t['id'] ] ),
			);
		}
		$plateau = array();
		foreach ( $pos as $o ) {
			$plateau[] = array(
				'possession'  => (int) $o['possession_id'],
				'titre'       => (int) $o['id'],
				'prix'        => (int) $o['prix'],
				'valeur'      => (int) $o['hypotheque'],
				'groupe'      => LP_I18N::t( $o['groupe'] ),
				'nom'         => $o['nom'],
				'couleur'     => $o['couleur'],
				'logo'        => LP_DB::logo_url( $o['logo'] ?? '' ),
				'flou'     => ! empty( $o['flou'] ),
				'flou_nom' => (string) ( $o['flou_nom'] ?? '' ),
				'type'        => $o['type'],
				'joueur'      => (int) $o['joueur_id'],
				'prenom'      => $names[ (int) $o['joueur_id'] ] ?? '',
				'hypothequee' => (bool) (int) $o['hypotheque_flag'],
			);
		}
		$journal = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT texte, created FROM ' . LP_DB::t( 'journal' ) . ' WHERE partie_id = %d ORDER BY id DESC LIMIT 8', $p['id'] ), ARRAY_A ) as $r ) { // phpcs:ignore
			$journal[] = array( 'texte' => $r['texte'], 'il_y_a' => max( 0, time() - strtotime( $r['created'] . ' UTC' ) ) );
		}
		$pending = LP_Draw::pending( $j );
		$q       = (int) $j['quarantaine'];
		return self::out(
			array(
				'partie'    => self::public_partie( $p ),
				'joueurs'   => $joueurs,
				'tour'      => (int) ( LP_Game::current( $p )['id'] ?? 0 ),
				'effets'    => LP_Game::effets( $p ),
				'moi'       => array(
					'id'          => (int) $j['id'],
					'prenom'      => $j['prenom'],
					'couleur'     => $j['couleur'],
					'banquier'    => (bool) (int) $j['banquier'],
					'quarantaine' => $q,
					'q_attente'   => (bool) (int) $j['q_attente'],
					'peut_payer'  => $q >= 3 || ( $q > 1 && $q >= (int) $s['quarantaine_max'] ),
					'prix_sortie' => (int) $s['quarantaine_prix'],
					'frais_dossier' => (int) $s['frais_dossier'],
					'q_max'       => (int) $s['quarantaine_max'],
					'sauter'      => (int) $j['sauter'],
					'langue'      => (string) ( $j['langue'] ?? '' ),
					'main'        => LP_Game::main( $j['id'] ),
					'titres'      => LP_Game::titles_of( $p, $j['id'], $pos ),
				),
				'en_cours'  => $pending && 'battle' !== $pending['contexte'] ? LP_Draw::result( $pending, false ) : null,
				'table_q'   => self::table_q( $p, $j ),
				'lancer'    => LP_Moves::on( $p ) ? LP_Moves::public_state( $p, (int) ( LP_Game::current( $p )['id'] ?? 0 ) ) : null,
				'cases'     => LP_Moves::on( $p ) ? LP_Board::names() : array(),
				'offre_proprio' => self::offre_for( $p, $j ),
				'pour_moi'  => self::pour_moi( $p, $j ),
				'battle'    => self::battle_for( $p, $j ),
				'annuler'   => LP_Undo::public_info( $p, $j ),
				'rev'       => LP_Rev::url( (int) $p['id'] ),
				'manche'    => LP_Game::rounds( (int) $p['id'] ) + 1,
				'fin_tour'  => (bool) (int) $p['fin_tour'] || ! empty( $p['dernier_tour'] ),
				'peut_des'  => '' === (string) $p['des'] && ( (int) $j['banquier'] || (int) ( LP_Game::current( $p )['id'] ?? 0 ) === (int) $j['id'] ),
				'catalogue' => $catalogue,
				'plateau'   => $plateau,
				'journal'   => $journal,
				'comptes'   => (int) $j['banquier'] ? self::comptes( $p ) : null,
			)
		);
	}

	/** Vue du banquier : argent estimé et derniers mouvements de chaque joueur. */
	private static function comptes( $p ) {
		$out = array();
		foreach ( LP_Compte::soldes( (int) $p['id'] ) as $jid => $m ) {
			$out[ (string) $jid ] = array(
				'argent' => $m,
				'lignes' => LP_Compte::lignes( (int) $p['id'], $jid, 12 ),
			);
		}
		return $out;
	}

	/** Le banquier corrige l'argent estimé d'un joueur (billets comptés). */
	public static function r_compte( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$r = LP_Compte::corriger( $p, $j, (int) $req->get_param( 'joueur' ), (int) preg_replace( '/[^0-9-]/', '', (string) $req->get_param( 'montant' ) ) );
		return is_wp_error( $r ) ? $r : self::out( array( 'ok' => true, 'message' => LP_I18N::t( 'Argent corrigé.' ) ) );
	}

	/* --------------------------------------------------------- Questions */

	public static function r_question( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$ctx = sanitize_key( (string) $req->get_param( 'contexte' ) );
		if ( ! in_array( $ctx, array( 'normal', 'quarantaine', 'chance', 'achat' ), true ) ) {
			$ctx = 'normal';
		}
		$achat = null;
		if ( 'achat' === $ctx ) {
			// 1.13.0 : entreprise libre : question avant l'achat (juste = moitié prix, faux = prix plein).
			$cur = LP_Game::current( $p );
			if ( ! $cur || (int) $cur['id'] !== (int) $j['id'] ) {
				return new WP_Error( 'lp_tour', LP_I18N::t( 'Tu achètes une entreprise libre pendant ton tour.' ), array( 'status' => 409 ) );
			}
			$achat = LP_DB::title( (int) $req->get_param( 'titre' ) );
			if ( ! $achat ) { // 1.15.0 (alpEDIA 0.9.1) : un service libre s'achète aussi avec une question.
				return new WP_Error( 'lp_titre', LP_I18N::t( 'Choisis une entreprise libre.' ), array( 'status' => 400 ) );
			}
			foreach ( LP_Game::possessions( $p ) as $o ) {
				if ( (int) $o['id'] === (int) $achat['id'] ) {
					return new WP_Error( 'lp_titre', LP_I18N::f( '%s a déjà été vendue.', $achat['nom'] ), array( 'status' => 409 ) );
				}
			}
		}
		if ( 'quarantaine' === $ctx ) {
			if ( ! (int) $j['quarantaine'] ) {
				return new WP_Error( 'lp_q', LP_I18N::t( 'Tu n\'es pas en quarantaine.' ), array( 'status' => 400 ) );
			}
			if ( (int) $j['q_attente'] ) {
				return new WP_Error( 'lp_q', LP_I18N::t( 'Attends ton prochain tour pour tenter de sortir de quarantaine.' ), array( 'status' => 400 ) );
			}
		}
		$extra = array();
		if ( $achat ) {
			$extra['achat']     = (int) $achat['id'];
			$extra['titre_nom'] = $achat['nom'];
			$extra['prix']      = (int) $achat['prix'];
		}
		$label = sanitize_text_field( (string) $req->get_param( 'label' ) );
		if ( '' !== $label ) {
			$extra['label'] = mb_substr( $label, 0, 80 );
		}
		$case = null;
		if ( 'normal' === $ctx && LP_Moves::on( $p ) ) {
			$e    = LP_Moves::public_state( $p, (int) $j['id'] );
			$case = $e['case'] ?? null;
			if ( $case && 'question' === ( $case['action'] ?? '' ) && ! empty( $case['owner'] ) ) {
				$extra['owner']     = (int) $case['owner']['id'];
				$extra['owner_nom'] = $case['owner']['prenom'];
				$extra['frais']     = (int) ( $case['frais'] ?? 0 );
				$extra['titre_nom'] = $case['nom'];
			} else {
				$case = null;
			}
		}
		$r = LP_Draw::question( $p, $j, $ctx, $extra );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( $case ) {
			// Le propriétaire a 10 secondes (+ le temps du polling) pour prendre la question sur son téléphone.
			global $wpdb;
			$t    = LP_Draw::tirage( $p, (int) $r['tirage'] );
			$meta = json_decode( (string) $t['meta'], true );
			$meta = is_array( $meta ) ? $meta : array();
			$meta['proprio_offre'] = (int) $case['owner']['id'];
			$wpdb->update(
				LP_DB::t( 'tirages' ),
				array(
					'meta'     => wp_json_encode( $meta ),
					'drawn_at' => gmdate( 'Y-m-d H:i:s', time() + self::OFFRE_S ),
				),
				array( 'id' => $t['id'] )
			);
			$r          = LP_Draw::result( LP_Draw::tirage( $p, (int) $r['tirage'] ), false );
			$r['offre'] = array(
				'prenom' => $case['owner']['prenom'],
				'fin'    => time() + self::OFFRE_S,
			);
		}
		return self::out( $r );
	}

	/** Fenêtre du propriétaire pour prendre la question (secondes ; 1.15.0 : 10 s, comme alpEDIA 0.11.2). */
	const OFFRE_S = 10;

	/** Pour le propriétaire : une question qu'il peut prendre à la place du joueur de passage. */
	private static function offre_for( $p, $j ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . " WHERE partie_id = %d AND type = 'question' AND verdict = '' AND drawn_at > %s ORDER BY id DESC LIMIT 5", $p['id'], gmdate( 'Y-m-d H:i:s' ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $t ) {
			$meta = json_decode( (string) $t['meta'], true );
			if ( is_array( $meta ) && (int) ( $meta['proprio_offre'] ?? 0 ) === (int) $j['id'] ) {
				$v = LP_Game::joueur( (int) $t['joueur_id'] );
				return array(
					'tirage'  => (int) $t['id'],
					'prenom'  => $v ? $v['prenom'] : '?',
					'titre'   => $meta['titre_nom'] ?? '',
					'frais'   => (int) ( $meta['frais'] ?? 0 ),
					'fin'     => strtotime( $t['drawn_at'] . ' UTC' ),
					'maintenant' => time(),
				);
			}
		}
		return null;
	}

	/** Pour le joueur de passage : la question que le propriétaire a prise (en cours ou corrigée il y a peu). */
	private static function pour_moi( $p, $j ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . " WHERE partie_id = %d AND type = 'question' AND joueur_id <> %d AND drawn_at > %s ORDER BY id DESC LIMIT 6", $p['id'], $j['id'], gmdate( 'Y-m-d H:i:s', time() - 240 ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $t ) {
			$meta = json_decode( (string) $t['meta'], true );
			if ( is_array( $meta ) && (int) ( $meta['visiteur'] ?? 0 ) === (int) $j['id'] ) {
				$o = LP_Game::joueur( (int) $t['joueur_id'] );
				return array(
					'tirage'   => (int) $t['id'],
					'prenom'   => $o ? $o['prenom'] : '?',
					'verdict'  => $t['verdict'],
					'message'  => $meta['resultat'] ?? '',
				);
			}
		}
		return null;
	}

	/**
	 * Propriétaire : « prendre » la question du joueur de passage (elle passe sur son téléphone) ou « laisser ».
	 */
	public static function r_proprio( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$t = LP_Draw::tirage( $p, (int) $req->get_param( 'tirage' ) );
		$meta = $t ? json_decode( (string) $t['meta'], true ) : null;
		if ( ! $t || ! is_array( $meta ) || (int) ( $meta['proprio_offre'] ?? 0 ) !== (int) $j['id'] || '' !== $t['verdict'] ) {
			return new WP_Error( 'lp_offre', LP_I18N::t( 'Cette question n\'est plus disponible.' ), array( 'status' => 409 ) );
		}
		$visiteur = (int) $t['joueur_id'];
		unset( $meta['proprio_offre'] );
		if ( 'prendre' !== sanitize_key( (string) $req->get_param( 'op' ) ) ) {
			$wpdb->update( LP_DB::t( 'tirages' ), array( 'meta' => wp_json_encode( $meta ), 'drawn_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $t['id'] ) );
			return self::out( array( 'ok' => true ) );
		}
		if ( strtotime( $t['drawn_at'] . ' UTC' ) < time() - 1 ) {
			return new WP_Error( 'lp_offre', LP_I18N::t( 'Trop tard : le joueur a déjà sa question.' ), array( 'status' => 409 ) );
		}
		$meta['proprietaire'] = 1;
		$meta['visiteur']     = $visiteur;
		$wpdb->update(
			LP_DB::t( 'tirages' ),
			array(
				'joueur_id' => (int) $j['id'],
				'meta'      => wp_json_encode( $meta ),
				'drawn_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $t['id'] )
		);
		$v = LP_Game::joueur( $visiteur );
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%1$s répond à la place de %2$s.', $j['prenom'], $v ? $v['prenom'] : '?' ) );
		return self::out( LP_Draw::result( LP_Draw::tirage( $p, (int) $t['id'] ), false ) );
	}

	private static function own_question( $p, $j, $id ) {
		$t = LP_Draw::tirage( $p, (int) $id );
		if ( ! $t || 'question' !== $t['type'] || (int) $t['joueur_id'] !== (int) $j['id'] ) {
			return new WP_Error( 'lp_tirage', LP_I18N::t( 'Question introuvable.' ), array( 'status' => 404 ) );
		}
		return $t;
	}

	public static function r_answer( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$t = self::own_question( $p, $j, $req->get_param( 'tirage' ) );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$r = LP_Draw::result( $t, true );
		if ( ! empty( $r['question']['cliquable'] ) && '' === $t['verdict'] ) {
			return new WP_Error( 'lp_param', LP_I18N::t( 'Touche une proposition de réponse.' ), array( 'status' => 400 ) );
		}
		return self::out(
			array(
				'tirage'      => $r['tirage'],
				'reponse'     => $r['question']['reponse'] ?? array(),
				'explication' => $r['question']['explication'] ?? '',
			)
		);
	}

	public static function r_owner( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$t = self::own_question( $p, $j, $req->get_param( 'tirage' ) );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		LP_Draw::set_meta( $t, array( 'proprietaire' => true ) );
		return self::out( array( 'ok' => true ) );
	}

	public static function r_verdict( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$t = self::own_question( $p, $j, $req->get_param( 'tirage' ) );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		if ( 'battle' === $t['contexte'] ) {
			return new WP_Error( 'lp_param', LP_I18N::t( 'Battle : indique qui a répondu le premier.' ), array( 'status' => 400 ) );
		}
		$v = (string) $req->get_param( 'verdict' );
		if ( ! in_array( $v, array( 'juste', 'faux' ), true ) ) {
			return new WP_Error( 'lp_param', LP_I18N::t( 'Verdict invalide.' ), array( 'status' => 400 ) );
		}
		if ( '' !== $t['verdict'] ) {
			return new WP_Error( 'lp_deja', LP_I18N::t( 'Le verdict a déjà été donné.' ), array( 'status' => 409 ) );
		}
		return self::out( self::apply_verdict( $p, $j, $t, $v ) );
	}

	private static function apply_verdict( $p, $j, $t, $v ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'tirages' ), array( 'verdict' => $v ), array( 'id' => $t['id'] ) );
		$meta  = json_decode( (string) $t['meta'], true );
		$meta  = is_array( $meta ) ? $meta : array();
		$juste = 'juste' === $v;
		$out   = array( 'ok' => true, 'verdict' => $v );
		if ( in_array( $v, array( 'juste', 'faux' ), true ) ) {
			LP_Bank::record( (int) $t['item_id'], $juste ); // Statistiques communes de LogiQ.
		}

		switch ( $t['contexte'] ) {
			case 'quarantaine':
				$r              = LP_Game::quarantine_result( $p, $j, $juste );
				$out['message'] = $r['message'];
				$out['libre']   = $r['libre'];
				break;
			case 'chance':
				$out['message'] = LP_I18N::t( $juste ? 'Réponse juste !' : 'Réponse fausse.' );
				break;
			case 'achat':
				$r              = LP_Game::buy_after_question( $p, $j, (int) ( $meta['achat'] ?? 0 ), $juste );
				$out['message'] = is_wp_error( $r ) ? $r->get_error_message() : $r['message'];
				$out['achat']   = is_wp_error( $r ) ? null : array( 'titre' => (int) $meta['achat'], 'prix' => $r['prix'] );
				break;
			default:
				// Dés dans l'appli : l'appli connaît le propriétaire et les frais exacts.
				$frais = (int) ( $meta['frais'] ?? 0 );
				$onom  = (string) ( $meta['owner_nom'] ?? '' );
				$vis   = ! empty( $meta['visiteur'] ) ? LP_Game::joueur( (int) $meta['visiteur'] ) : null;
				$owner_id = (int) ( $meta['owner'] ?? 0 );
				if ( ! empty( $meta['proprietaire'] ) && $vis ) {
					$juste ? LP_Compte::pay( $p['id'], $vis['id'], $j['id'], $frais, LP_I18N::f( 'Frais logistiques : %s', $meta['titre_nom'] ?? '' ) ) : LP_Compte::pay( $p['id'], $j['id'], $vis['id'], (int) round( $frais / 2 ), LP_I18N::t( 'Le propriétaire s\'est trompé' ) ); // 1.15.0 : la moitié des frais
				} elseif ( $owner_id && $frais && ! $juste ) {
					LP_Compte::pay( $p['id'], $j['id'], $owner_id, $frais, LP_I18N::f( 'Frais logistiques : %s', $meta['titre_nom'] ?? '' ) );
				} elseif ( $owner_id && $frais && $juste && ! empty( $meta['promo'] ) ) {
					LP_Compte::pay( $p['id'], $owner_id, $j['id'], 2 * $frais, LP_I18N::t( 'Code promo' ) );
				}
				if ( ! empty( $meta['proprietaire'] ) && $vis && $frais ) {
					$out['message'] = $juste ? LP_I18N::f( '%1$s a répondu juste : %2$s lui verse %3$d $ de frais logistiques.', $j['prenom'], $vis['prenom'], $frais ) : LP_I18N::f( '%1$s s\'est trompé : il verse %3$d $ à %2$s (la moitié des frais).', $j['prenom'], $vis['prenom'], (int) round( $frais / 2 ) );
				} elseif ( ! empty( $meta['proprietaire'] ) ) {
					$out['message'] = LP_I18N::t( $juste ? 'Le propriétaire a répondu juste : le joueur de passage paie les frais logistiques du titre.' : 'Le propriétaire s\'est trompé : il verse au joueur de passage la moitié des frais logistiques de son titre.' );
				} elseif ( $juste && ! empty( $meta['promo'] ) ) {
					$out['message'] = $frais && $onom ? LP_I18N::f( 'Bravo ! Code promo : %1$s te verse %2$d $ (le double des frais).', $onom, 2 * $frais ) : LP_I18N::t( 'Bravo ! Code promo : le propriétaire te verse le double des frais logistiques indiqués sur son titre.' );
				} elseif ( $juste ) {
					$out['message'] = LP_I18N::t( 'seconde' === $t['contexte'] ? 'Rattrapage réussi : ta première erreur est effacée, tu ne paies aucun frais.' : 'Bonne réponse : tu ne paies aucun frais.' );
				} else {
					$out['message'] = $frais && $onom ? LP_I18N::f( 'Mauvaise réponse : tu verses %1$d $ de frais logistiques à %2$s.', $frais, $onom ) : LP_I18N::t( 'Mauvaise réponse : tu paies les frais logistiques indiqués sur le titre.' );
				}
				if ( $vis ) {
					$meta['resultat'] = $out['message'];
					$wpdb->update( LP_DB::t( 'tirages' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => $t['id'] ) );
				}
		}
		if ( $juste && ! empty( $meta['flux_tendu'] ) ) {
			LP_Compte::pay( $p['id'], 0, $j['id'], 100, LP_I18N::t( 'Flux tendu' ) );
			$out['message'] .= ' ' . LP_I18N::t( 'Flux tendu réussi : la banque te verse 100 $ en plus.' );
		}

		// 1.15.0 : heure du verdict (correction montrée aux autres joueurs du plateau pendant 2 minutes).
		LP_Draw::set_meta( LP_Draw::tirage( $p, (int) $t['id'] ), array( 'verdict_at' => time() ) );

		// Bonne réponse à une Carte Question pendant son tour : la partie le note et passe au joueur suivant.
		if ( $juste && in_array( $t['contexte'], array( 'normal', 'seconde' ), true ) ) {
			$cur = LP_Game::current( $p );
			$ej  = LP_Moves::on( $p ) ? LP_Moves::public_state( $p, (int) $j['id'] ) : null;
			if ( $cur && (int) $cur['id'] === (int) $j['id'] && empty( $ej['rejouer'] ) && empty( $meta['visiteur'] ) ) {
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s répond juste à la Carte Question.', $j['prenom'] ) );
				$next = LP_Game::next_turn( $p, $j['id'] );
				if ( $next && (int) $next['id'] !== (int) $j['id'] ) {
					LP_DB::log( $p['id'], $next['id'], LP_I18N::f( 'C\'est au tour de %s.', $next['prenom'] ) );
					$out['tour_suivant'] = array(
						'id'     => (int) $next['id'],
						'prenom' => $next['prenom'],
					);
				}
			}
		}
		return $out;
	}

	/**
	 * QCM cliquable : le joueur touche une proposition (ou plusieurs, puis Valider) ;
	 * l'appli compare avec la bonne réponse et donne le verdict tout de suite.
	 */
	public static function r_choisir( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$t = self::own_question( $p, $j, $req->get_param( 'tirage' ) );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		if ( '' !== $t['verdict'] ) {
			return new WP_Error( 'lp_deja', LP_I18N::t( 'Le verdict a déjà été donné.' ), array( 'status' => 409 ) );
		}
		$r = LP_Draw::result( $t, true );
		$q = $r['question'];
		if ( empty( $q['cliquable'] ) ) {
			return new WP_Error( 'lp_param', LP_I18N::t( 'Cette question se corrige avec « Voir la réponse ».' ), array( 'status' => 400 ) );
		}
		$letters = array_map( 'strval', (array) ( $req->get_param( 'choix' ) ?? array() ) );
		$letters = array_values( array_unique( array_intersect( $letters, wp_list_pluck( $q['choix'], 'lettre' ) ) ) );
		$good    = LP_Draw::good_letters( $q );
		sort( $letters );
		sort( $good );
		$timeout = ! $letters;
		$v       = ( ! $timeout && $letters === $good ) ? 'juste' : 'faux';
		$out     = self::apply_verdict( $p, $j, $t, $v );
		if ( $timeout ) {
			$out['message'] = LP_I18N::t( 'Temps écoulé.' ) . ' ' . $out['message'];
		}
		$out['choisis']     = $letters;
		$out['bonnes']      = $good;
		LP_Draw::set_meta( LP_Draw::tirage( $p, (int) $t['id'] ), array( 'choisis' => $letters ) );
		$out['reponse']     = $q['reponse'] ?? array();
		$out['explication'] = $q['explication'] ?? '';
		return self::out( $out );
	}


	/* ------------------------------------------------------------ Dés dans l'appli */

	/** « lancer » les dés ; « case » : case choisie (carte Livraison sur mesure) ; « position » : correction. */
	public static function r_des( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$op = sanitize_key( (string) $req->get_param( 'op' ) );
		if ( 'mode' === $op ) {
			global $wpdb;
			$mode = 'appli' === $req->get_param( 'mode' ) ? 'appli' : 'physiques';
			if ( '' !== (string) $p['des'] ) {
				return new WP_Error( 'lp_des', LP_I18N::t( 'Le choix des dés est déjà fait pour toute la partie.' ), array( 'status' => 409 ) );
			}
			$cur = LP_Game::current( $p );
			if ( ! (int) $j['banquier'] && (int) ( $cur['id'] ?? 0 ) !== (int) $j['id'] ) {
				return new WP_Error( 'lp_des', LP_I18N::t( 'C\'est le joueur qui commence ou le banquier qui choisit les dés.' ), array( 'status' => 403 ) );
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'parties' ) . " SET des = %s WHERE id = %d AND des = ''", $mode, (int) $p['id'] ) ); // phpcs:ignore
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'appli' === $mode ? '%s choisit les dés de l\'appli pour toute la partie.' : '%s choisit les vrais dés pour toute la partie.', $j['prenom'] ) );
			return self::out( array( 'ok' => true ) );
		}
		if ( '' === (string) $p['des'] ) {
			return new WP_Error( 'lp_des', LP_I18N::t( 'Choisissez d\'abord les dés : dés de l\'appli ou vrais dés.' ), array( 'status' => 409 ) );
		}
		if ( 'case' === $op ) {
			$r = LP_Moves::choose( $p, $j, (int) $req->get_param( 'case' ) );
			return is_wp_error( $r ) ? $r : self::out( $r );
		}
		if ( 'position' === $op ) {
			$r = LP_Moves::correct( $p, $j, (int) $req->get_param( 'joueur' ), (int) $req->get_param( 'case' ) );
			return is_wp_error( $r ) ? $r : self::out( array( 'ok' => true ) );
		}
		$r = LP_Moves::roll( $p, $j );
		return is_wp_error( $r ) ? $r : self::out( array( 'lancer' => $r ) );
	}

	/* ------------------------------------------------------------ Battle */

	/** Délai avant l'apparition de la question (compte à rebours 3-2-1) et durée du duel (s). */
	const BATTLE_DELAI = 6;
	const BATTLE_DUREE = 30;

	/**
	 * Battle sur les deux téléphones. « lancer » : le joueur défie un concurrent ; la même question à choix
	 * apparaît au même moment chez les deux (compte à rebours 3-2-1). « repondre » : le premier qui touche
	 * la bonne réponse gagne ; une mauvaise réponse bloque ce joueur ; personne : chacun verse 100 $ à la banque.
	 */
	public static function r_battle( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$op = sanitize_key( (string) $req->get_param( 'op' ) );

		if ( 'lancer' === $op ) {
			$montant = (int) $req->get_param( 'montant' );
			$adv_id  = (int) $req->get_param( 'adversaire' );
			$e       = LP_Moves::on( $p ) ? LP_Moves::public_state( $p, (int) $j['id'] ) : null;
			if ( $e && 'battle' === ( $e['case']['action'] ?? '' ) ) {
				$montant = (int) $e['case']['mise'];
				if ( ! empty( $e['case']['adversaire'] ) ) {
					$adv_id = (int) $e['case']['adversaire']['id'];
				}
			}
			if ( ! in_array( $montant, array( 100, 150, 250 ), true ) ) {
				return new WP_Error( 'lp_param', LP_I18N::t( 'Montant du Battle : 100, 150 ou 250 $.' ), array( 'status' => 400 ) );
			}
			$adv = LP_Game::joueur( $adv_id );
			if ( ! $adv || (int) $adv['partie_id'] !== (int) $p['id'] || (int) $adv['id'] === (int) $j['id'] ) {
				return new WP_Error( 'lp_joueur', LP_I18N::t( 'Choisis le joueur que tu défies.' ), array( 'status' => 400 ) );
			}
			foreach ( array( $j, $adv ) as $who ) {
				if ( self::battle_open( $p, (int) $who['id'] ) ) {
					return new WP_Error( 'lp_occupe', LP_I18N::f( '%s est déjà dans un Battle.', $who['prenom'] ), array( 'status' => 409 ) );
				}
			}
			LP_Undo::clear( (int) $p['id'] ); // un Battle (deux joueurs) ne s'annule pas, ni ce qui le précède
			$start = time() + self::BATTLE_DELAI;
			$r     = LP_Draw::question(
				$p,
				$j,
				'battle',
				array(
					'choix'  => true,
					'battle' => array(
						'a'       => (int) $j['id'],
						'b'       => (int) $adv['id'],
						'montant' => $montant,
						'start'   => $start,
						'fin'     => $start + self::BATTLE_DUREE,
						'rep'     => array(),
						'gagnant' => 0,
						'fini'    => false,
					),
				)
			);
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'Battle (%d $) : %s défie %s.', $montant, $j['prenom'], $adv['prenom'] ) );
			return self::out( array( 'battle' => self::battle_public( $p, LP_Draw::tirage( $p, (int) $r['tirage'] ), $j ) ) );
		}

		if ( 'repondre' === $op ) {
			for ( $try = 0; $try < 4; $try++ ) {
				$t = LP_Draw::tirage( $p, (int) $req->get_param( 'tirage' ) );
				if ( ! $t || 'battle' !== $t['contexte'] ) {
					return new WP_Error( 'lp_tirage', LP_I18N::t( 'Battle introuvable.' ), array( 'status' => 404 ) );
				}
				$meta = json_decode( (string) $t['meta'], true );
				$b    = (array) ( $meta['battle'] ?? array() );
				$me   = (int) $j['id'];
				if ( ! in_array( $me, array( (int) ( $b['a'] ?? 0 ), (int) ( $b['b'] ?? 0 ) ), true ) ) {
					return new WP_Error( 'lp_battle', LP_I18N::t( 'Tu ne participes pas à ce Battle.' ), array( 'status' => 403 ) );
				}
				if ( ! empty( $b['fini'] ) ) {
					return self::out( array( 'battle' => self::battle_public( $p, $t, $j ) ) );
				}
				if ( time() < (int) $b['start'] - 1 ) {
					return new WP_Error( 'lp_battle', LP_I18N::t( 'Attends la fin du compte à rebours.' ), array( 'status' => 409 ) );
				}
				if ( isset( $b['rep'][ (string) $me ] ) ) {
					return self::out( array( 'battle' => self::battle_public( $p, $t, $j ) ) );
				}
				$q       = LP_Draw::result( $t, true )['question'];
				$letters = array_map( 'strval', (array) ( $req->get_param( 'choix' ) ?? array() ) );
				$letters = array_values( array_unique( array_intersect( $letters, wp_list_pluck( (array) $q['choix'], 'lettre' ) ) ) );
				$good    = LP_Draw::good_letters( $q );
				sort( $letters );
				sort( $good );
				$ok                          = $letters && $letters === $good;
				$b['rep'][ (string) $me ]    = array(
					'ok' => $ok,
					't'  => round( microtime( true ) - (int) $b['start'], 2 ),
				);
				if ( $ok ) {
					$b['gagnant'] = $me;
				}
				$meta['battle'] = $b;
				$meta           = self::battle_close( $p, $t, $meta );
				$n              = $wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'tirages' ) . ' SET meta = %s, verdict = %s WHERE id = %d AND meta = %s', wp_json_encode( $meta ), $meta['battle']['fini'] ? ( $meta['battle']['gagnant'] ? 'juste' : 'faux' ) : '', $t['id'], $t['meta'] ) ); // phpcs:ignore
				if ( $n ) {
					if ( $meta['battle']['fini'] ) {
						self::battle_done( $p, $t, $meta );
					}
					return self::out( array( 'battle' => self::battle_public( $p, LP_Draw::tirage( $p, (int) $t['id'] ), $j ) ) );
				}
				usleep( 60000 ); // L'autre joueur a répondu au même moment : on relit.
			}
			return new WP_Error( 'lp_battle', LP_I18N::t( 'Réessaie.' ), array( 'status' => 409 ) );
		}
		return new WP_Error( 'lp_param', LP_I18N::t( 'Action inconnue.' ), array( 'status' => 400 ) );
	}

	/** Battle encore ouvert pour ce joueur ? */
	private static function battle_open( $p, $joueur_id ) {
		$t = self::battle_row( $p, $joueur_id );
		if ( ! $t ) {
			return false;
		}
		$b = json_decode( (string) $t['meta'], true )['battle'] ?? array();
		return empty( $b['fini'] ) && time() <= (int) ( $b['fin'] ?? 0 ) + 5;
	}

	/** Dernier Battle (moins de 3 minutes) où ce joueur est engagé. */
	private static function battle_row( $p, $joueur_id ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . " WHERE partie_id = %d AND type = 'question' AND contexte = 'battle' AND drawn_at > %s ORDER BY id DESC LIMIT 6", $p['id'], gmdate( 'Y-m-d H:i:s', time() - 180 ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $t ) {
			$b = json_decode( (string) $t['meta'], true )['battle'] ?? array();
			if ( in_array( (int) $joueur_id, array( (int) ( $b['a'] ?? 0 ), (int) ( $b['b'] ?? 0 ) ), true ) && isset( $b['start'] ) ) {
				return $t;
			}
		}
		return null;
	}

	/** Fin du Battle : un gagnant, ou les deux se sont trompés, ou le temps est écoulé. */
	private static function battle_close( $p, $t, $meta ) {
		$b = $meta['battle'];
		if ( ! empty( $b['fini'] ) ) {
			return $meta;
		}
		$a    = (int) $b['a'];
		$bb   = (int) $b['b'];
		$both = isset( $b['rep'][ (string) $a ], $b['rep'][ (string) $bb ] );
		if ( ! $b['gagnant'] && ! $both && time() <= (int) $b['fin'] ) {
			return $meta;
		}
		$ja = LP_Game::joueur( $a );
		$jb = LP_Game::joueur( $bb );
		$na = $ja ? $ja['prenom'] : '?';
		$nb = $jb ? $jb['prenom'] : '?';
		if ( $b['gagnant'] ) {
			$w            = (int) $b['gagnant'] === $a;
			LP_Compte::pay( $p['id'], $w ? $bb : $a, $w ? $a : $bb, (int) $b['montant'], 'Battle' );
			$b['message'] = LP_I18N::f( '%1$s gagne le Battle : %2$s lui verse %3$d $.', $w ? $na : $nb, $w ? $nb : $na, (int) $b['montant'] );
		} else {
			$b['message'] = LP_I18N::f( 'Personne n\'a répondu juste : %1$s et %2$s versent chacun 100 $ à la banque.', $na, $nb );
			LP_Compte::pay( $p['id'], $a, 0, 100, 'Battle' );
			LP_Compte::pay( $p['id'], $bb, 0, 100, 'Battle' );
		}
		$b['fini']      = true;
		$meta['battle'] = $b;
		return $meta;
	}

	/** Après la fin : journal et statistiques de LogiQ. */
	private static function battle_done( $p, $t, $meta ) {
		LP_Bank::record( (int) $t['item_id'], (bool) $meta['battle']['gagnant'] );
		LP_DB::log( $p['id'], (int) $meta['battle']['a'], $meta['battle']['message'] );
	}

	/** Le Battle vu par un des deux joueurs (ou null). Termine un Battle dont le temps est écoulé. */
	private static function battle_for( $p, $j ) {
		global $wpdb;
		$t = self::battle_row( $p, (int) $j['id'] );
		if ( ! $t ) {
			return null;
		}
		$meta = json_decode( (string) $t['meta'], true );
		if ( empty( $meta['battle']['fini'] ) && time() > (int) $meta['battle']['fin'] ) {
			$meta2 = self::battle_close( $p, $t, $meta );
			$n     = $wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'tirages' ) . ' SET meta = %s, verdict = %s WHERE id = %d AND meta = %s', wp_json_encode( $meta2 ), $meta2['battle']['gagnant'] ? 'juste' : 'faux', $t['id'], $t['meta'] ) ); // phpcs:ignore
			if ( $n ) {
				self::battle_done( $p, $t, $meta2 );
			}
			$t = LP_Draw::tirage( $p, (int) $t['id'] );
		}
		$pub = self::battle_public( $p, $t, $j );
		// Un Battle fini depuis plus de 2 minutes n'intéresse plus personne.
		if ( $pub['fini'] && time() > (int) $pub['fin'] + 120 ) {
			return null;
		}
		return $pub;
	}

	private static function battle_public( $p, $t, $j ) {
		$meta = json_decode( (string) $t['meta'], true );
		$b    = (array) $meta['battle'];
		$fini = ! empty( $b['fini'] );
		$r    = LP_Draw::result( $t, $fini );
		$q    = $r['question'];
		$ja   = LP_Game::joueur( (int) $b['a'] );
		$jb   = LP_Game::joueur( (int) $b['b'] );
		$rep  = array();
		foreach ( (array) $b['rep'] as $k => $v ) {
			$rep[ $k ] = $fini ? $v : array( 'ok' => (bool) $v['ok'] );
		}
		$out = array(
			'tirage'     => (int) $t['id'],
			'a'          => (int) $b['a'],
			'b'          => (int) $b['b'],
			'noms'       => array(
				(string) $b['a'] => $ja ? $ja['prenom'] : '?',
				(string) $b['b'] => $jb ? $jb['prenom'] : '?',
			),
			'montant'    => (int) $b['montant'],
			'start'      => (int) $b['start'],
			'fin'        => (int) $b['fin'],
			'maintenant' => time(),
			'rep'        => (object) $rep,
			'fini'       => $fini,
			'gagnant'    => (int) $b['gagnant'],
			'message'    => $b['message'] ?? '',
			'question'   => $q,
		);
		if ( $fini ) {
			$out['bonnes'] = LP_Draw::good_letters( $q );
		}
		return $out;
	}

	/* ------------------------------------------------------------ Chance */

	public static function r_chance( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$r = LP_Draw::chance( $p, $j );
		return is_wp_error( $r ) ? $r : self::out( $r );
	}

	public static function r_apply( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$r = LP_Draw::apply_chance( $p, $j, (int) $req->get_param( 'tirage' ) );
		return is_wp_error( $r ) ? $r : self::out( $r );
	}

	/**
	 * Cartes en main : activer, utiliser, céder.
	 */
	public static function r_code( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$op  = sanitize_key( (string) $req->get_param( 'op' ) );
		$mid = (int) $req->get_param( 'main' );
		if ( 'ceder' === $op ) {
			$r = LP_Game::give_card( $p, $j, $mid, (int) $req->get_param( 'to' ) );
			return is_wp_error( $r ) ? $r : self::out( array( 'ok' => true, 'message' => LP_I18N::t( 'Carte cédée.' ) ) );
		}
		$row = LP_Game::hand_row( $mid, $j['id'] );
		if ( ! $row || ! in_array( $row['statut'], array( 'main', 'active' ), true ) ) {
			return new WP_Error( 'lp_carte', LP_I18N::t( 'Cette carte n\'est plus dans ta main.' ), array( 'status' => 404 ) );
		}
		if ( 'annuler' === $op ) {
			if ( 'active' === $row['statut'] ) {
				LP_Game::use_card( $mid, 'main' );
			}
			return self::out( array( 'ok' => true ) );
		}
		$out = array( 'ok' => true, 'message' => '' );
		switch ( $row['action'] ) {
			case 'code_promo':
			case 'code_heures_sup':
				LP_Game::use_card( $mid, 'active' );
				$out['message'] = 'code_promo' === $row['action'] ? 'Code promo activé : il s\'applique à ta prochaine Carte Question.' : 'Heures supplémentaires activées : ta prochaine question aura le chrono doublé.';
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s active « %s ».', $j['prenom'], LP_I18N::card( $row )['titre'] ) );
				break;
			case 'code_autre_question':
				$t = LP_Draw::pending( $j );
				if ( ! $t ) {
					return new WP_Error( 'lp_carte', LP_I18N::t( 'Utilise cette carte pendant une Carte Question, avant de répondre.' ), array( 'status' => 400 ) );
				}
				LP_Game::use_card( $mid );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s utilise « %s » et change de question.', $j['prenom'], LP_I18N::card( $row )['titre'] ) );
				$q = LP_Draw::question( $p, $j, 'autre' === $t['contexte'] ? 'autre' : $t['contexte'] );
				if ( is_wp_error( $q ) ) {
					return $q;
				}
				$out['question'] = $q;
				break;
			case 'code_seconde_chance':
				$last = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . " WHERE joueur_id = %d AND type = 'question' AND verdict IN ('juste','faux') ORDER BY id DESC LIMIT 1", $j['id'] ), ARRAY_A ); // phpcs:ignore
				if ( ! $last || 'faux' !== $last['verdict'] ) {
					return new WP_Error( 'lp_carte', LP_I18N::t( 'Utilise cette carte juste après une mauvaise réponse.' ), array( 'status' => 400 ) );
				}
				LP_Game::use_card( $mid );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s utilise « %s ».', $j['prenom'], LP_I18N::card( $row )['titre'] ) );
				$q = LP_Draw::question( $p, $j, 'seconde' );
				if ( is_wp_error( $q ) ) {
					return $q;
				}
				$out['question'] = $q;
				break;
			case 'code_sortie_quarantaine':
				if ( ! (int) $j['quarantaine'] ) {
					return new WP_Error( 'lp_carte', LP_I18N::t( 'Garde cette carte : tu n\'es pas en quarantaine.' ), array( 'status' => 400 ) );
				}
				LP_Game::use_card( $mid );
				$wpdb->update( LP_DB::t( 'joueurs' ), array( 'quarantaine' => 0, 'q_attente' => 0 ), array( 'id' => $j['id'] ) );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s sort de quarantaine grâce à sa carte.', $j['prenom'] ) );
				$out['message'] = 'Tu sors de quarantaine. Lance les dés !';
				break;
			default:
				LP_Game::use_card( $mid );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s utilise « %s ».', $j['prenom'], LP_I18N::card( $row )['titre'] ) );
				$out['message'] = 'Carte utilisée : montre-la aux autres joueurs et appliquez la consigne.';
		}
		return self::out( $out );
	}

	/* --------------------------------------------------- Tours et titres */

	public static function r_tour( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$op = sanitize_key( (string) $req->get_param( 'op' ) );
		if ( 'ordre' === $op ) {
			// 1.11.0 : l'ordre de jeu ne change plus une fois la partie commencée.
			$t = array_map( 'intval', array_column( LP_Game::joueurs( $p['id'] ), 'tours' ) );
			if ( $t && max( $t ) > 0 ) {
				return new WP_Error( 'lp_ordre', LP_I18N::t( 'L\'ordre de jeu ne change plus une fois la partie commencée : chacun joue à son tour, le même nombre de tours.' ), array( 'status' => 409 ) );
			}
			LP_Game::reorder( $p, array_map( 'intval', (array) $req->get_param( 'ids' ) ) );
			return self::out( array( 'ok' => true ) );
		}
		$cur = LP_Game::current( $p );
		if ( ! $cur ) {
			return new WP_Error( 'lp_tour', LP_I18N::t( 'Aucun joueur sur le plateau.' ), array( 'status' => 400 ) );
		}
		if ( 'banquier' === $op ) {
			$to = LP_Game::set_banquier( $p, $j, (int) $req->get_param( 'joueur' ) );
			return is_wp_error( $to ) ? $to : self::out( array( 'ok' => true, 'message' => LP_I18N::f( '%s est le banquier.', $to['prenom'] ) ) );
		}
		if ( 'choisir' === $op ) {
			$to = LP_Game::joueur( (int) $req->get_param( 'joueur' ) );
			if ( ! $to || (int) $to['partie_id'] !== (int) $p['id'] ) {
				return new WP_Error( 'lp_joueur', LP_I18N::t( 'Joueur introuvable.' ), array( 'status' => 404 ) );
			}
			global $wpdb;
			// 1.11.0 : seul le banquier donne la main à un autre joueur. Un joueur peut reprendre la main
			// juste après sa fin de tour (double 6) : son tour ne compte alors pas deux fois.
			$retake = (int) $to['id'] === (int) $j['id'] && (int) $p['prec'] === (int) $j['id'];
			if ( ! (int) $j['banquier'] && ! $retake ) {
				return new WP_Error( 'lp_ordre', LP_I18N::t( 'Seul le banquier peut donner la main à un autre joueur.' ), array( 'status' => 403 ) );
			}
			if ( $retake && (int) $cur['id'] !== (int) $j['id'] ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'joueurs' ) . ' SET tours = GREATEST(tours - 1, 0) WHERE id = %d', (int) $j['id'] ) ); // phpcs:ignore
				$wpdb->update( LP_DB::t( 'parties' ), array( 'prec' => 0 ), array( 'id' => $p['id'] ) );
			}
			$chg = (int) $to['id'] !== (int) $cur['id'];
			$wpdb->update( LP_DB::t( 'parties' ), $chg ? array( 'tour' => (int) $to['id'], 'lancer' => '' ) : array( 'tour' => (int) $to['id'] ), array( 'id' => $p['id'] ) );
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'C\'est au tour de %s.', $to['prenom'] ) );
			return self::out( array( 'ok' => true ) );
		}
		// 1.11.0 : « Fin de mon tour » envoyé deux fois (bouton + fin automatique) ne saute plus un joueur.
		$de = (int) $req->get_param( 'de' );
		if ( $de && $de !== (int) $cur['id'] ) {
			return self::out( array( 'ok' => true, 'tour' => (int) $cur['id'] ) );
		}
		if ( (int) $cur['id'] !== (int) $j['id'] && ! (int) $j['banquier'] ) {
			return new WP_Error( 'lp_tour', LP_I18N::t( 'Ce n\'est pas ton tour.' ), array( 'status' => 403 ) );
		}
		$next = LP_Game::next_turn( $p, $cur['id'] );
		return self::out( array( 'ok' => true, 'tour' => (int) ( $next['id'] ?? 0 ) ) );
	}

	public static function r_quarantaine( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$op = sanitize_key( (string) $req->get_param( 'op' ) );
		if ( 'entrer' === $op ) {
			if ( ! (int) $j['quarantaine'] ) {
				LP_Game::enter_quarantine( $p, $j );
			}
			return self::out( array( 'ok' => true, 'message' => LP_I18N::t( 'Tu es en Zone quarantaine. À ton prochain tour, réponds juste à une question pour sortir.' ) ) );
		}
		if ( 'payer' === $op ) {
			if ( ! (int) $j['quarantaine'] ) {
				return new WP_Error( 'lp_q', LP_I18N::t( 'Tu n\'es pas en quarantaine.' ), array( 'status' => 400 ) );
			}
			LP_Game::quarantine_pay( $p, $j );
			return self::out( array( 'ok' => true, 'message' => LP_I18N::t( 'Tu sors de quarantaine. Lance les dés !' ) ) );
		}
		return new WP_Error( 'lp_param', LP_I18N::t( 'Action inconnue.' ), array( 'status' => 400 ) );
	}

	public static function r_titre( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$op = sanitize_key( (string) $req->get_param( 'op' ) );
		if ( 'vendre' === $op ) {
			$px = $req->get_param( 'prix' );
			$r  = LP_Game::sell( $p, $j, (int) $req->get_param( 'titre' ), (int) $req->get_param( 'to' ), null === $px || '' === $px ? null : (int) $px );
		} else {
			$r = LP_Game::title_action( $p, $j, (int) $req->get_param( 'possession' ), $op, (int) $req->get_param( 'to' ) );
		}
		return is_wp_error( $r ) ? $r : self::out( array( 'ok' => true, 'message' => $r ) );
	}

	/**
	 * État d'une partie terminée : le PDF des questions, créé d'office.
	 */
	private static function end_state( $p, $j ) {
		return array(
			'fin'     => true,
			'partie'  => self::public_partie( $p ),
			'pdf'     => LP_Pdf::file_url( $p ),
			'nb'      => count( LP_Pdf::questions( (int) $p['id'] ) ),
			'moi'     => array( 'id' => (int) $j['id'], 'prenom' => $j['prenom'], 'banquier' => (int) $j['banquier'] ),
			'classement' => LP_Pdf::ranking( $p ),
			'journal' => array(),
		);
	}

	/**
	 * Fin de partie : le banquier saisit l'argent (billets) de chaque joueur, pour le classement du PDF.
	 * Possible pendant les 14 jours où la partie reste visible.
	 */
	public static function r_argent( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req, false, true );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		if ( empty( $p['expired'] ) ) {
			return new WP_Error( 'lp_argent', LP_I18N::t( 'L\'argent se saisit à la fin de la partie.' ), array( 'status' => 400 ) );
		}
		if ( ! (int) $j['banquier'] ) {
			return new WP_Error( 'lp_argent', LP_I18N::t( 'Seul le banquier saisit l\'argent de chacun.' ), array( 'status' => 403 ) );
		}
		$vals = (array) $req->get_param( 'argent' );
		$ids  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'joueurs' ) . ' WHERE partie_id = %d', (int) $p['id'] ) ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			if ( ! isset( $vals[ (string) $id ] ) || '' === trim( (string) $vals[ (string) $id ] ) ) {
				return new WP_Error( 'lp_argent', LP_I18N::t( 'Saisis l\'argent de chaque joueur.' ), array( 'status' => 400 ) );
			}
			$v = (int) preg_replace( '/[^0-9]/', '', (string) $vals[ (string) $id ] );
			$wpdb->update( LP_DB::t( 'joueurs' ), array( 'argent' => min( $v, 999999 ) ), array( 'id' => $id ) );
		}
		LP_Pdf::reset( $p );
		$p = LP_DB::partie( (int) $p['id'] );
		return self::out( self::end_state( $p, $j ) );
	}

	/**
	 * Le banquier termine la partie de son plateau (double confirmation dans l'appli).
	 */
	public static function r_terminer( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		if ( ! (int) $j['banquier'] ) {
			return new WP_Error( 'lp_banquier', LP_I18N::t( 'Seul le banquier peut terminer la partie.' ), array( 'status' => 403 ) );
		}
		if ( 'TERMINER' !== strtoupper( (string) $req->get_param( 'confirmation' ) ) ) {
			return new WP_Error( 'lp_confirm', LP_I18N::t( 'Confirme deux fois pour terminer la partie.' ), array( 'status' => 400 ) );
		}
		if ( LP_Game::request_end( $p, $j['id'], LP_I18N::f( 'La partie est terminée par %s (banquier).', $j['prenom'] ) ) ) {
			return self::out( array( 'ok' => true, 'message' => LP_I18N::t( 'Partie terminée : le PDF des questions est prêt.' ) ) );
		}
		return self::out( array( 'ok' => true, 'message' => LP_I18N::t( 'Dernier tour de table : la partie se termine quand chacun a joué le même nombre de tours.' ) ) );
	}

	public static function r_quitter( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		LP_Game::remove( $p, $j['id'] );
		return self::out( array( 'ok' => true ) );
	}
}
