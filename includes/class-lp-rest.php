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
		$routes = array( 'join', 'register', 'reclaim', 'state', 'question', 'answer', 'verdict', 'owner', 'chance', 'apply', 'code', 'tour', 'quarantaine', 'titre', 'quitter', 'terminer', 'choisir', 'battle' );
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
			LP_I18N::$lang = LP_I18N::of( $p );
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
		return self::out( array( 'jeton' => $j['jeton'] ) );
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
					'main'        => LP_Game::main( $j['id'] ),
					'titres'      => LP_Game::titles_of( $p, $j['id'], $pos ),
				),
				'en_cours'  => $pending ? LP_Draw::result( $pending, false ) : null,
				'catalogue' => $catalogue,
				'plateau'   => $plateau,
				'journal'   => $journal,
			)
		);
	}

	/* --------------------------------------------------------- Questions */

	public static function r_question( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		$ctx = sanitize_key( (string) $req->get_param( 'contexte' ) );
		if ( ! in_array( $ctx, array( 'normal', 'quarantaine', 'chance' ), true ) ) {
			$ctx = 'normal';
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
		$label = sanitize_text_field( (string) $req->get_param( 'label' ) );
		if ( '' !== $label ) {
			$extra['label'] = mb_substr( $label, 0, 80 );
		}
		$r = LP_Draw::question( $p, $j, $ctx, $extra );
		return is_wp_error( $r ) ? $r : self::out( $r );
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
			default:
				if ( ! empty( $meta['proprietaire'] ) ) {
					$out['message'] = LP_I18N::t( $juste ? 'Le propriétaire a répondu juste : le joueur de passage paie les frais logistiques du titre.' : 'Le propriétaire s\'est trompé : il verse 100 $ au joueur de passage.' );
				} elseif ( $juste ) {
					$out['message'] = LP_I18N::t( ! empty( $meta['promo'] ) ? 'Bravo ! Code promo : le propriétaire te verse le double des frais logistiques indiqués sur son titre.' : ( 'seconde' === $t['contexte'] ? 'Rattrapage réussi : ta première erreur est effacée, tu ne paies aucun frais.' : 'Bonne réponse : tu ne paies aucun frais.' ) );
				} else {
					$out['message'] = LP_I18N::t( 'Mauvaise réponse : tu paies les frais logistiques indiqués sur le titre.' );
				}
		}
		if ( $juste && ! empty( $meta['flux_tendu'] ) ) {
			$out['message'] .= ' ' . LP_I18N::t( 'Flux tendu réussi : la banque te verse 100 $ en plus.' );
		}

		// Bonne réponse à une Carte Question pendant son tour : la partie le note et passe au joueur suivant.
		if ( $juste && in_array( $t['contexte'], array( 'normal', 'seconde' ), true ) ) {
			$cur = LP_Game::current( $p );
			if ( $cur && (int) $cur['id'] === (int) $j['id'] ) {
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
		$out['reponse']     = $q['reponse'] ?? array();
		$out['explication'] = $q['explication'] ?? '';
		return self::out( $out );
	}


	/* ------------------------------------------------------------ Battle */

	/**
	 * Case Battle. « lancer » : le joueur défie un concurrent ; un troisième joueur (ou ce téléphone, s'ils ne sont
	 * que deux) reçoit la Carte Question et la lit à voix haute. « resultat » : le lecteur indique qui a répondu
	 * le premier et si c'est juste ; si c'est faux, l'autre tente la même question.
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
			if ( ! in_array( $montant, array( 100, 150, 250 ), true ) ) {
				return new WP_Error( 'lp_param', LP_I18N::t( 'Montant du Battle : 100, 150 ou 250 $.' ), array( 'status' => 400 ) );
			}
			$adv = LP_Game::joueur( (int) $req->get_param( 'adversaire' ) );
			if ( ! $adv || (int) $adv['partie_id'] !== (int) $p['id'] || (int) $adv['id'] === (int) $j['id'] ) {
				return new WP_Error( 'lp_joueur', LP_I18N::t( 'Choisis le joueur que tu défies.' ), array( 'status' => 400 ) );
			}
			$nb   = count( LP_Game::joueurs( $p['id'] ) );
			$lect = $j;
			if ( $nb >= 3 ) {
				$lect = LP_Game::joueur( (int) $req->get_param( 'lecteur' ) );
				if ( ! $lect || (int) $lect['partie_id'] !== (int) $p['id'] || in_array( (int) $lect['id'], array( (int) $j['id'], (int) $adv['id'] ), true ) ) {
					return new WP_Error( 'lp_joueur', LP_I18N::t( 'Choisis un troisième joueur pour lire la question.' ), array( 'status' => 400 ) );
				}
				$open = LP_Draw::pending( $lect );
				if ( $open && strtotime( $open['drawn_at'] . ' UTC' ) > time() - 120 ) {
					return new WP_Error( 'lp_occupe', LP_I18N::f( '%s a une question en cours : attends qu\'il ait fini, ou choisis un autre lecteur.', $lect['prenom'] ), array( 'status' => 409 ) );
				}
			}
			$r = LP_Draw::question(
				$p,
				$lect,
				'battle',
				array(
					'battle' => array(
						'a'       => (int) $j['id'],
						'b'       => (int) $adv['id'],
						'montant' => $montant,
					),
				)
			);
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'Battle (%d $) : %s défie %s.', $montant, $j['prenom'], $adv['prenom'] ) . ( (int) $lect['id'] !== (int) $j['id'] ? ' ' . LP_I18N::f( '%s lit la question.', $lect['prenom'] ) : '' ) );
			$out = array(
				'ok'      => true,
				'lecteur' => (int) $lect['id'],
			);
			if ( (int) $lect['id'] === (int) $j['id'] ) {
				$out['question'] = $r;
			} else {
				$out['message'] = LP_I18N::f( '%s lit la question sur son téléphone.', $lect['prenom'] );
			}
			return self::out( $out );
		}

		if ( 'resultat' === $op ) {
			$t = self::own_question( $p, $j, $req->get_param( 'tirage' ) );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			if ( 'battle' !== $t['contexte'] ) {
				return new WP_Error( 'lp_param', LP_I18N::t( 'Cette question n\'est pas un Battle.' ), array( 'status' => 400 ) );
			}
			if ( '' !== $t['verdict'] ) {
				return new WP_Error( 'lp_deja', LP_I18N::t( 'Le verdict a déjà été donné.' ), array( 'status' => 409 ) );
			}
			$meta = json_decode( (string) $t['meta'], true );
			$b    = is_array( $meta ) && isset( $meta['battle'] ) ? (array) $meta['battle'] : array();
			$ids  = array( (int) ( $b['a'] ?? 0 ), (int) ( $b['b'] ?? 0 ) );
			$prem = (int) $req->get_param( 'premier' );
			if ( ! in_array( $prem, $ids, true ) ) {
				return new WP_Error( 'lp_param', LP_I18N::t( 'Battle : indique qui a répondu le premier.' ), array( 'status' => 400 ) );
			}
			$autre = $ids[0] === $prem ? $ids[1] : $ids[0];
			$v1    = 'juste' === (string) $req->get_param( 'v1' );
			$v2    = 'juste' === (string) $req->get_param( 'v2' );
			$jp    = LP_Game::joueur( $prem );
			$ja    = LP_Game::joueur( $autre );
			$np    = $jp ? $jp['prenom'] : '?';
			$na    = $ja ? $ja['prenom'] : '?';
			$mt    = (int) ( $b['montant'] ?? 100 );
			if ( $v1 ) {
				$gagnant = $prem;
				$msg     = LP_I18N::f( '%1$s gagne le Battle : %2$s lui verse %3$d $.', $np, $na, $mt );
			} elseif ( $v2 ) {
				$gagnant = $autre;
				$msg     = LP_I18N::f( '%1$s gagne le Battle : %2$s lui verse %3$d $.', $na, $np, $mt );
			} else {
				$gagnant = 0;
				$msg     = LP_I18N::f( 'Personne n\'a répondu juste : %1$s et %2$s versent chacun 100 $ à la banque.', $np, $na );
			}
			$v                 = $gagnant ? 'juste' : 'faux';
			$meta['battle']    = array_merge( $b, array( 'premier' => $prem, 'gagnant' => $gagnant ) );
			$wpdb->update(
				LP_DB::t( 'tirages' ),
				array(
					'verdict' => $v,
					'meta'    => wp_json_encode( $meta ),
				),
				array( 'id' => $t['id'] )
			);
			LP_Bank::record( (int) $t['item_id'], (bool) $gagnant ); // Statistiques communes de LogiQ.
			LP_DB::log( $p['id'], $j['id'], $msg );
			return self::out(
				array(
					'ok'      => true,
					'verdict' => $v,
					'gagnant' => $gagnant,
					'message' => $msg,
				)
			);
		}
		return new WP_Error( 'lp_param', LP_I18N::t( 'Action inconnue.' ), array( 'status' => 400 ) );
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
			$wpdb->update( LP_DB::t( 'parties' ), array( 'tour' => (int) $to['id'] ), array( 'id' => $p['id'] ) );
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'C\'est au tour de %s.', $to['prenom'] ) );
			return self::out( array( 'ok' => true ) );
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
			$r = LP_Game::sell( $p, $j, (int) $req->get_param( 'titre' ), (int) $req->get_param( 'to' ) );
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
			'moi'     => array( 'id' => (int) $j['id'], 'prenom' => $j['prenom'] ),
			'journal' => array(),
		);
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
		$wpdb->update( LP_DB::t( 'parties' ), array( 'statut' => 'terminee', 'expires' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $p['id'] ) );
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'La partie est terminée par %s (banquier).', $j['prenom'] ) );
		$p = LP_DB::partie( (int) $p['id'] );
		LP_Pdf::file_url( $p );
		return self::out( array( 'ok' => true, 'message' => LP_I18N::t( 'Partie terminée : le PDF des questions est prêt.' ) ) );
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
