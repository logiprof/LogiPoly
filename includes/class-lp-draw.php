<?php
/**
 * Tirages : questions de la banque et cartes Chance du plateau.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Draw {

	public static function modules_of( $p ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $p['modules'] ?? '' ) ) ) ) );
	}

	private static function meta( $t ) {
		$m = $t['meta'] ? json_decode( $t['meta'], true ) : array();
		return is_array( $m ) ? $m : array();
	}

	public static function tirage( $p, $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . ' WHERE id = %d AND partie_id = %d', $id, $p['id'] ), ARRAY_A ); // phpcs:ignore
	}

	public static function set_meta( $t, $add ) {
		global $wpdb;
		$m = array_merge( self::meta( $t ), $add );
		$wpdb->update( LP_DB::t( 'tirages' ), array( 'meta' => wp_json_encode( $m ) ), array( 'id' => $t['id'] ) );
	}

	/**
	 * Question en attente de verdict pour ce joueur.
	 */
	public static function pending( $j ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'tirages' ) . " WHERE joueur_id = %d AND type = 'question' AND verdict = '' ORDER BY id DESC LIMIT 1", $j['id'] ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Tire une question. Aucune question ne revient sur le plateau tant que la banque des modules n'est pas épuisée.
	 *
	 * @param string $contexte normal, quarantaine, chance, seconde, battle, autre.
	 * @param array  $extra    meta ajoutées (ex. label « Question pour Noah ») ; « choix » => true : seulement
	 *                         une question à propositions (QCM, vrai/faux), s'il y en a dans les modules.
	 * @return array|WP_Error
	 */
	public static function question( $p, $j, $contexte = 'normal', $extra = array() ) {
		global $wpdb;
		$tt = LP_DB::t( 'tirages' );
		$s  = lp_settings();

		// Un seul tirage en attente par joueur : l'ancien est annulé.
		$wpdb->query( $wpdb->prepare( "UPDATE $tt SET verdict = 'annule' WHERE joueur_id = %d AND type = 'question' AND verdict = ''", $j['id'] ) ); // phpcs:ignore

		$extra = (array) $extra;
		$choix = ! empty( $extra['choix'] );
		unset( $extra['choix'] );
		$pool = LP_Bank::pool( self::modules_of( $p ) );
		if ( $choix ) {
			$only = LP_Bank::with_choices( $pool );
			$pool = $only ? $only : $pool;
		}
		if ( ! $pool ) {
			return new WP_Error( 'lp_vide', LP_I18N::t( ! LP_Bank::available() ? 'La banque de questions LogiQ n\'est pas active sur le site : prévenez l\'enseignant.' : ( lp_bank_ok() ? 'Aucune question dans les modules de cette partie.' : 'La banque de questions LogiQ est vide : prévenez l\'enseignant.' ) ), array( 'status' => 404 ) );
		}
		$recent = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM $tt WHERE partie_id = %d AND type = 'question' AND verdict <> 'annule'", $p['id'] ) ) ); // phpcs:ignore
		$free   = array_values( array_diff( $pool, $recent ) );
		$seen   = false;
		if ( $free ) {
			$pick = $free[ random_int( 0, count( $free ) - 1 ) ];
		} else {
			$in   = implode( ',', $pool );
			$pick = (int) $wpdb->get_var( $wpdb->prepare( "SELECT item_id FROM $tt WHERE partie_id = %d AND type = 'question' AND item_id IN ($in) GROUP BY item_id ORDER BY MAX(id) ASC LIMIT 1", $p['id'] ) ); // phpcs:ignore
			$seen = true;
		}

		$row    = LP_Bank::row( $pick );
		$chrono = LP_Bank::is_long( $row ) ? (int) $s['chrono_long'] : (int) $s['chrono'];
		$meta   = array_merge( array( 'deja_vue' => $seen ), (array) $extra );
		// 1.11.0 : Battle sur une question de calcul (chrono long) : 90 s au lieu de 30 s.
		if ( 'battle' === $contexte && LP_Bank::is_long( $row ) && isset( $meta['battle']['fin'] ) ) {
			$meta['battle']['fin'] += 60;
		}

		if ( in_array( $contexte, array( 'normal', 'quarantaine', 'chance' ), true ) ) {
			if ( LP_Game::take_effet( $p, 'flux_tendu', $j['id'] ) ) {
				$chrono             = 30;
				$meta['flux_tendu'] = true;
			}
			if ( LP_Game::consume_active( $j['id'], 'code_heures_sup' ) ) {
				$chrono            *= 2;
				$meta['heures_sup'] = true;
			}
		}
		if ( 'normal' === $contexte && LP_Game::consume_active( $j['id'], 'code_promo' ) ) {
			$meta['promo'] = true;
		}

		$wpdb->insert(
			$tt,
			array(
				'partie_id' => (int) $p['id'],
				'joueur_id' => (int) $j['id'],
				'type'      => 'question',
				'item_id'   => $pick,
				'contexte'  => $contexte,
				'chrono'    => $chrono,
				'meta'      => wp_json_encode( $meta ),
				'drawn_at'  => gmdate( 'Y-m-d H:i:s' ),
				'verdict'   => '',
			)
		);
		$tid = (int) $wpdb->insert_id;
		LP_Bank::record( $pick ); // Statistiques communes de LogiQ : un tirage de plus.
		return self::result( self::tirage( $p, $tid ), false );
	}

	/**
	 * Lettres des bonnes propositions (QCM : « A · texte » ; vrai/faux : « Vrai » ou « Faux »).
	 */
	public static function good_letters( $q ) {
		$good = array();
		foreach ( (array) ( $q['reponse'] ?? array() ) as $r ) {
			foreach ( (array) $q['choix'] as $c ) {
				if ( $r === $c['texte'] || $r === $c['lettre'] . ' · ' . $c['texte'] ) {
					$good[] = $c['lettre'];
				}
			}
		}
		return array_values( array_unique( $good ) );
	}

	public static function result( $t, $with_answer = false ) {
		$q = LP_Bank::payload( (int) $t['item_id'], true, (int) $t['id'] );
		$p = LP_DB::partie( (int) $t['partie_id'] );
		$q['cliquable'] = false;
		if ( in_array( $q['type'], array( 'multiple-choice', 'boolean' ), true ) && $q['choix'] ) {
			if ( $p && isset( $p['qcm'] ) && ! (int) $p['qcm'] && 'battle' !== $t['contexte'] ) {
				$q['choix'] = array(); // Réponse orale : les propositions restent cachées.
				$q['reponse'] = array_map(
					function ( $r ) {
						return preg_replace( '/^[A-Z] · /u', '', (string) $r );
					},
					(array) ( $q['reponse'] ?? array() )
				);
			} else {
				$q['cliquable'] = true;
				$q['nb_bonnes'] = max( 1, count( self::good_letters( $q ) ) );
			}
		}
		if ( ! $with_answer ) {
			unset( $q['reponse'], $q['explication'] );
		}
		return array(
			'tirage'   => (int) $t['id'],
			'contexte' => $t['contexte'],
			'chrono'   => (int) $t['chrono'],
			'debut'    => strtotime( $t['drawn_at'] . ' UTC' ),
			'maintenant' => time(),
			'meta'     => self::meta( $t ),
			'verdict'  => $t['verdict'],
			'question' => $q,
		);
	}

	/**
	 * Tire une carte Chance du paquet du plateau.
	 * Une carte ne revient qu'une fois le paquet épuisé, au maximum 2 fois par partie ;
	 * une carte gardée en main par un joueur n'est pas tirée.
	 *
	 * @return array|WP_Error
	 */
	public static function chance( $p, $j ) {
		global $wpdb;
		$cards = LP_DB::cards( true );
		if ( ! $cards ) {
			return new WP_Error( 'lp_vide', LP_I18N::t( 'Aucune carte Chance active.' ), array( 'status' => 404 ) );
		}
		$tt     = LP_DB::t( 'tirages' );
		$counts = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT item_id, COUNT(*) AS n FROM $tt WHERE partie_id = %d AND type = 'chance' AND verdict <> 'annule' GROUP BY item_id", $p['id'] ), ARRAY_A ) as $r ) { // phpcs:ignore
			$counts[ (int) $r['item_id'] ] = (int) $r['n'];
		}
		$held = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT carte_id FROM ' . LP_DB::t( 'main' ) . " WHERE partie_id = %d AND statut IN ('main','active')", $p['id'] ) ) ); // phpcs:ignore

		$eligible = array();
		for ( $cycle = 1; $cycle <= 2 && ! $eligible; $cycle++ ) {
			foreach ( $cards as $c ) {
				if ( in_array( (int) $c['id'], $held, true ) ) {
					continue;
				}
				$left = (int) $c['exemplaires'] * $cycle - ( $counts[ (int) $c['id'] ] ?? 0 );
				for ( $k = 0; $k < $left; $k++ ) {
					$eligible[] = $c;
				}
			}
		}
		if ( ! $eligible ) {
			// Paquet tiré deux fois : on reprend les cartes les moins sorties.
			$min = PHP_INT_MAX;
			foreach ( $cards as $c ) {
				if ( ! in_array( (int) $c['id'], $held, true ) ) {
					$min = min( $min, $counts[ (int) $c['id'] ] ?? 0 );
				}
			}
			foreach ( $cards as $c ) {
				if ( ! in_array( (int) $c['id'], $held, true ) && ( $counts[ (int) $c['id'] ] ?? 0 ) === $min ) {
					$eligible[] = $c;
				}
			}
		}
		if ( ! $eligible ) {
			return new WP_Error( 'lp_vide', LP_I18N::t( 'Toutes les cartes Chance sont dans les mains des joueurs.' ), array( 'status' => 404 ) );
		}
		$c    = $eligible[ random_int( 0, count( $eligible ) - 1 ) ];
		$type = lp_card_type( $c['action'] );
		$wpdb->insert(
			$tt,
			array(
				'partie_id' => (int) $p['id'],
				'joueur_id' => (int) $j['id'],
				'type'      => 'chance',
				'item_id'   => (int) $c['id'],
				'contexte'  => $type,
				'drawn_at'  => gmdate( 'Y-m-d H:i:s' ),
				'verdict'   => 'code' === $type ? 'garde' : '',
			)
		);
		$tid = (int) $wpdb->insert_id;
		if ( 'code' === $type ) {
			$wpdb->insert(
				LP_DB::t( 'main' ),
				array(
					'partie_id' => (int) $p['id'],
					'joueur_id' => (int) $j['id'],
					'carte_id'  => (int) $c['id'],
					'statut'    => 'main',
					'created'   => gmdate( 'Y-m-d H:i:s' ),
				)
			);
		}
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s tire la carte Chance « %s ».', $j['prenom'], LP_I18N::card( $c )['titre'] ) );
		if ( 'code' !== $type ) {
			LP_Compte::chance( $p, $j, $c ); // argent estimé (vue du banquier)
		}
		$out           = LP_Game::card_public( $c );
		$out['tirage'] = $tid;
		$out['nb_questions'] = self::nb_questions( $p, $c['action'] );
		return $out;
	}

	public static function nb_questions( $p, $action ) {
		if ( 'questions_1' === $action ) {
			return 1;
		}
		if ( 'questions_2' === $action ) {
			return 2;
		}
		if ( 'questions_tous' === $action ) {
			return count( LP_Game::joueurs( $p['id'] ) );
		}
		return 0;
	}

	/**
	 * Applique l'effet automatique d'une carte Chance tirée par ce joueur (une seule fois).
	 *
	 * @return array|WP_Error message à afficher.
	 */
	public static function apply_chance( $p, $j, $tirage_id ) {
		global $wpdb;
		$t = self::tirage( $p, $tirage_id );
		if ( ! $t || 'chance' !== $t['type'] || (int) $t['joueur_id'] !== (int) $j['id'] ) {
			return new WP_Error( 'lp_tirage', LP_I18N::t( 'Carte introuvable.' ), array( 'status' => 404 ) );
		}
		if ( '' !== $t['verdict'] ) {
			return array( 'message' => '' );
		}
		$c = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'cartes' ) . ' WHERE id = %d', $t['item_id'] ), ARRAY_A ); // phpcs:ignore
		$wpdb->update( LP_DB::t( 'tirages' ), array( 'verdict' => 'applique' ), array( 'id' => $t['id'] ) );
		$msg = '';
		switch ( $c['action'] ?? '' ) {
			case 'sauter_voisins':
				$v = LP_Game::voisins( $p, $j['id'] );
				foreach ( $v as $n ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'joueurs' ) . ' SET sauter = sauter + 1 WHERE id = %d', $n['id'] ) ); // phpcs:ignore
				}
				$names = array_column( $v, 'prenom' );
				$msg   = $names ? LP_I18N::f( count( $names ) > 1 ? '%s passeront leur prochain tour : l\'appli s\'en occupe.' : '%s passera son prochain tour : l\'appli s\'en occupe.', LP_I18N::join( $names ) ) : LP_I18N::t( 'Tu es seul sur le plateau : la carte n\'a pas d\'effet.' );
				if ( $names ) {
					LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'Grève : %s passeront leur prochain tour.', LP_I18N::join( $names ) ) );
				}
				break;
			case 'black_friday':
				LP_Game::add_effet( $p, 'black_friday', $j );
				$msg = LP_I18N::t( 'Le bandeau Black Friday s\'affiche sur tous les téléphones jusqu\'à ton prochain tour.' );
				break;
			case 'flux_tendu':
				LP_Game::add_effet( $p, 'flux_tendu', $j );
				$msg = LP_I18N::t( 'Ta prochaine Carte Question n\'aura que 30 secondes de chrono.' );
				break;
			case 'quarantaine':
				LP_Game::enter_quarantine( $p, $j );
				$msg = LP_I18N::t( 'Tu es en Zone quarantaine. Au prochain tour, l\'appli te proposera une question pour sortir.' );
				break;
		}
		// Dés dans l'appli : la carte déplace le pion (avance, recule, va à…, quarantaine, relance, case au choix).
		$mv = $c ? LP_Moves::apply_card( LP_DB::partie( (int) $p['id'] ), LP_Game::joueur( (int) $j['id'] ), $c ) : null;
		if ( $mv ) {
			$msg = trim( ( 'quarantaine' === ( $c['action'] ?? '' ) ? '' : $msg . ' ' ) . $mv['msg'] );
		}
		return array(
			'message'   => $msg,
			'mouvement' => $mv,
		);
	}
}
