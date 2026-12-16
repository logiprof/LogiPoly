<?php
/**
 * Joueurs d'un plateau : ordre de jeu, tours sautés, quarantaine, effets en cours,
 * cartes en main et titres de propriété.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Game {

	const MAX_JOUEURS = 6;

	/* ------------------------------------------------------------ Joueurs */

	public static function joueurs( $partie_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'joueurs' ) . ' WHERE partie_id = %d ORDER BY ordre, id', $partie_id ), ARRAY_A ); // phpcs:ignore
	}

	public static function joueur( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'joueurs' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
	}

	public static function by_jeton( $jeton ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'joueurs' ) . ' WHERE jeton = %s LIMIT 1', $jeton ), ARRAY_A ); // phpcs:ignore
	}

	private static function new_jeton() {
		return bin2hex( random_bytes( 24 ) );
	}

	/**
	 * Inscrit un joueur sur le plateau.
	 *
	 * @return array|WP_Error
	 */
	public static function add( $p, $prenom, $couleur, $banquier = false ) {
		global $wpdb;
		$prenom = trim( mb_substr( sanitize_text_field( $prenom ), 0, 30 ) );
		if ( '' === $prenom ) {
			return new WP_Error( 'lp_prenom', LP_I18N::t( 'Écris ton prénom.' ), array( 'status' => 400 ) );
		}
		if ( ! isset( lp_couleurs()[ $couleur ] ) ) {
			return new WP_Error( 'lp_couleur', LP_I18N::t( 'Choisis la couleur de ton pion.' ), array( 'status' => 400 ) );
		}
		$all = self::joueurs( $p['id'] );
		if ( count( $all ) >= self::MAX_JOUEURS ) {
			return new WP_Error( 'lp_complet', LP_I18N::t( 'Ce plateau a déjà 6 joueurs.' ), array( 'status' => 409 ) );
		}
		foreach ( $all as $j ) {
			if ( $j['couleur'] === $couleur ) {
				return new WP_Error( 'lp_couleur', LP_I18N::t( 'Cette couleur est déjà prise : choisis-en une autre.' ), array( 'status' => 409 ) );
			}
			if ( mb_strtolower( $j['prenom'] ) === mb_strtolower( $prenom ) ) {
				return new WP_Error( 'lp_prenom', LP_I18N::t( 'Ce prénom est déjà inscrit : touche-le dans la liste pour reprendre ta place, ou ajoute l\'initiale de ton nom.' ), array( 'status' => 409 ) );
			}
			if ( $banquier && (int) $j['banquier'] ) {
				return new WP_Error( 'lp_banquier', LP_I18N::f( '%s est déjà banquier sur ce plateau.', $j['prenom'] ), array( 'status' => 409 ) );
			}
		}
		$ordre = $all ? max( array_map( 'intval', array_column( $all, 'ordre' ) ) ) + 1 : 1;
		$wpdb->insert(
			LP_DB::t( 'joueurs' ),
			array(
				'partie_id' => (int) $p['id'],
				'ordre'     => $ordre,
				'prenom'    => $prenom,
				'couleur'   => $couleur,
				'jeton'     => self::new_jeton(),
				'banquier'  => $banquier ? 1 : 0,
				// Un joueur qui arrive en cours de partie démarre au niveau du joueur le plus en retard.
				'tours'     => $all ? min( array_map( 'intval', array_column( $all, 'tours' ) ) ) : 0,
				'created'   => gmdate( 'Y-m-d H:i:s' ),
				'vu'        => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! (int) $p['tour'] ) {
			$wpdb->update( LP_DB::t( 'parties' ), array( 'tour' => $id ), array( 'id' => $p['id'] ) );
		}
		LP_DB::log( $p['id'], $id, LP_I18N::f( $banquier ? '%s rejoint le plateau comme banquier.' : '%s rejoint le plateau.', $prenom ) );
		return self::joueur( $id );
	}

	/**
	 * Reprendre sa place depuis un autre téléphone : nouveau jeton.
	 */
	public static function reclaim( $p, $joueur_id ) {
		global $wpdb;
		$j = self::joueur( $joueur_id );
		if ( ! $j || (int) $j['partie_id'] !== (int) $p['id'] ) {
			return new WP_Error( 'lp_joueur', LP_I18N::t( 'Joueur introuvable.' ), array( 'status' => 404 ) );
		}
		$jeton = self::new_jeton();
		$wpdb->update( LP_DB::t( 'joueurs' ), array( 'jeton' => $jeton, 'vu' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $j['id'] ) );
		$j['jeton'] = $jeton;
		return $j;
	}

	/**
	 * Change l'ordre de jeu (liste d'identifiants dans l'ordre voulu).
	 */
	public static function reorder( $p, $ids ) {
		global $wpdb;
		$all = array_column( self::joueurs( $p['id'] ), null, 'id' );
		$i   = 0;
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( isset( $all[ $id ] ) ) {
				$wpdb->update( LP_DB::t( 'joueurs' ), array( 'ordre' => ++$i ), array( 'id' => $id ) );
				unset( $all[ $id ] );
			}
		}
		foreach ( $all as $id => $j ) {
			$wpdb->update( LP_DB::t( 'joueurs' ), array( 'ordre' => ++$i ), array( 'id' => $id ) );
		}
	}

	public static function remove( $p, $joueur_id ) {
		global $wpdb;
		$j = self::joueur( $joueur_id );
		if ( ! $j || (int) $j['partie_id'] !== (int) $p['id'] ) {
			return;
		}
		if ( (int) $p['tour'] === (int) $joueur_id ) {
			self::next_turn( $p, $joueur_id );
		}
		$wpdb->delete( LP_DB::t( 'joueurs' ), array( 'id' => $j['id'] ) );
		$wpdb->delete( LP_DB::t( 'possessions' ), array( 'joueur_id' => $j['id'] ) );
		$wpdb->update( LP_DB::t( 'main' ), array( 'statut' => 'retiree' ), array( 'joueur_id' => $j['id'], 'statut' => 'main' ) );
		LP_DB::log( $p['id'], 0, LP_I18N::f( '%s a quitté le plateau.', $j['prenom'] ) . ( (int) $j['banquier'] ? LP_I18N::t( ' Désignez un nouveau banquier dans « Ordre de jeu ».' ) : '' ) );
	}

	/* ------------------------------------------------------------ Banquier */

	public static function banquier( $partie_id ) {
		foreach ( self::joueurs( $partie_id ) as $j ) {
			if ( (int) $j['banquier'] ) {
				return $j;
			}
		}
		return null;
	}

	/**
	 * Change le banquier en cours de partie. Depuis un téléphone : le banquier passe la banque, ou n'importe quel
	 * joueur s'il n'y a pas de banquier ou si son téléphone ne répond plus depuis 2 minutes. $actor null = enseignant.
	 */
	public static function set_banquier( $p, $actor, $to_id ) {
		global $wpdb;
		$to = self::joueur( (int) $to_id );
		if ( ! $to || (int) $to['partie_id'] !== (int) $p['id'] ) {
			return new WP_Error( 'lp_joueur', LP_I18N::t( 'Choisis un joueur du plateau.' ), array( 'status' => 400 ) );
		}
		$bq = self::banquier( (int) $p['id'] );
		if ( $actor && $bq && (int) $bq['id'] !== (int) $actor['id'] && $bq['vu'] && strtotime( $bq['vu'] . ' UTC' ) > time() - 120 ) {
			return new WP_Error( 'lp_banquier', LP_I18N::f( 'Demande à %s (banquier) de te passer la banque, ou à ton enseignant.', $bq['prenom'] ), array( 'status' => 403 ) );
		}
		if ( $bq && (int) $bq['id'] === (int) $to['id'] ) {
			return $to;
		}
		$wpdb->update( LP_DB::t( 'joueurs' ), array( 'banquier' => 0 ), array( 'partie_id' => (int) $p['id'] ) );
		$wpdb->update( LP_DB::t( 'joueurs' ), array( 'banquier' => 1 ), array( 'id' => (int) $to['id'] ) );
		LP_DB::log( $p['id'], $actor ? (int) $actor['id'] : 0, $actor ? LP_I18N::f( '%s devient le banquier.', $to['prenom'] ) : LP_I18N::f( '%s devient le banquier (choix de l’enseignant).', $to['prenom'] ) );
		return $to;
	}

	/* --------------------------------------------------------------- Tours */

	public static function current( $p ) {
		$all = self::joueurs( $p['id'] );
		foreach ( $all as $j ) {
			if ( (int) $j['id'] === (int) $p['tour'] ) {
				return $j;
			}
		}
		return $all ? $all[0] : null;
	}

	/**
	 * Passe au joueur suivant. Un joueur qui doit passer son tour est sauté (une fois).
	 */
	public static function next_turn( $p, $from_id ) {
		global $wpdb;
		$all = self::joueurs( $p['id'] );
		$n   = count( $all );
		if ( ! $n ) {
			return null;
		}
		$i = 0;
		foreach ( $all as $k => $j ) {
			if ( (int) $j['id'] === (int) $from_id ) {
				$i = $k;
			}
		}
		$next = null;
		// 1.11.0 : chaque fin de tour compte ; un tour passé (Stockage temporaire) compte aussi.
		$from = $all[ $i ] ?? null;
		if ( $from && (int) $from['id'] === (int) $from_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'joueurs' ) . ' SET tours = tours + 1 WHERE id = %d', (int) $from_id ) ); // phpcs:ignore
		}
		for ( $step = 1; $step <= $n * 2; $step++ ) {
			$j = $all[ ( $i + $step ) % $n ];
			if ( (int) $j['sauter'] > 0 && $n > 1 ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'joueurs' ) . ' SET tours = tours + 1 WHERE id = %d', (int) $j['id'] ) ); // phpcs:ignore
				$wpdb->update( LP_DB::t( 'joueurs' ), array( 'sauter' => (int) $j['sauter'] - 1 ), array( 'id' => $j['id'] ) );
				$all[ ( $i + $step ) % $n ]['sauter'] = (int) $j['sauter'] - 1;
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s passe son tour.', $j['prenom'] ) );
				continue;
			}
			$next = $j;
			break;
		}
		if ( ! $next ) {
			$next = $all[ ( $i + 1 ) % $n ];
		}
		$wpdb->update( LP_DB::t( 'parties' ), array( 'tour' => (int) $next['id'], 'lancer' => '', 'prec' => (int) $from_id ), array( 'id' => $p['id'] ) );
		// Fin de partie demandée : elle se termine quand le tour de table est complet.
		$fresh = LP_DB::partie( (int) $p['id'] );
		if ( $fresh && ( (int) $fresh['fin_tour'] || ! empty( $fresh['dernier_tour'] ) ) && self::round_done( (int) $p['id'] ) ) {
			self::finish( $fresh, LP_I18N::t( 'Le tour de table est terminé : la partie est finie.' ) );
			return $next;
		}
		if ( (int) $next['q_attente'] ) {
			$wpdb->update( LP_DB::t( 'joueurs' ), array( 'q_attente' => 0 ), array( 'id' => $next['id'] ) );
		}
		// Les effets « jusqu'au prochain tour » du joueur qui reprend la main s'arrêtent.
		$effets = self::effets( $p );
		$keep   = array_values(
			array_filter(
				$effets,
				function ( $e ) use ( $next ) {
					return ! ( 'black_friday' === $e['type'] && (int) $e['joueur'] === (int) $next['id'] );
				}
			)
		);
		if ( count( $keep ) !== count( $effets ) ) {
			self::save_effets( $p['id'], $keep );
			LP_DB::log( $p['id'], $next['id'], LP_I18N::f( 'Fin du Black Friday de %s.', $next['prenom'] ) );
		}
		return $next;
	}

	/** Tous les joueurs ont-ils joué le même nombre de tours ? */
	public static function round_done( $pid ) {
		$t = array_map( 'intval', array_column( self::joueurs( $pid ), 'tours' ) );
		/** e-logiPOLY répond pour ses plateaux virtuels. */
		return (bool) apply_filters( 'logipoly_round_done', ! $t || max( $t ) === min( $t ), (int) $pid );
	}

	/** Nombre de tours de table complets (le plus petit nombre de tours joués). */
	public static function rounds( $pid ) {
		$t = array_map( 'intval', array_column( self::joueurs( $pid ), 'tours' ) );
		return $t ? min( $t ) : 0;
	}

	/**
	 * Terminer : tout de suite si le tour de table est complet, sinon à la fin du tour de table.
	 *
	 * @return bool true si la partie est terminée maintenant.
	 */
	public static function request_end( $p, $who_id, $label ) {
		global $wpdb;
		if ( self::round_done( (int) $p['id'] ) ) {
			self::finish( $p, $label );
			return true;
		}
		$wpdb->update( LP_DB::t( 'parties' ), array( 'fin_tour' => 1 ), array( 'id' => (int) $p['id'] ) );
		LP_DB::log( $p['id'], $who_id, LP_I18N::t( 'Dernier tour de table : la partie se termine quand chacun a joué le même nombre de tours.' ) );
		return false;
	}

	public static function finish( $p, $label ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'parties' ), array( 'statut' => 'terminee', 'fin_tour' => 0, 'expires' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $p['id'] ) );
		LP_DB::log( $p['id'], 0, $label );
		$p = LP_DB::partie( (int) $p['id'] );
		if ( $p && class_exists( 'LP_Pdf' ) ) {
			LP_Pdf::file_url( $p );
		}
	}

	/* -------------------------------------------------------------- Effets */

	public static function effets( $p ) {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT effets FROM ' . LP_DB::t( 'parties' ) . ' WHERE id = %d', $p['id'] ) ); // phpcs:ignore
		$e   = $raw ? json_decode( $raw, true ) : array();
		return is_array( $e ) ? $e : array();
	}

	public static function save_effets( $partie_id, $effets ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'parties' ), array( 'effets' => wp_json_encode( array_values( $effets ) ) ), array( 'id' => (int) $partie_id ) );
	}

	public static function add_effet( $p, $type, $joueur ) {
		$effets = self::effets( $p );
		$effets = array_values(
			array_filter(
				$effets,
				function ( $e ) use ( $type, $joueur ) {
					return ! ( $e['type'] === $type && (int) $e['joueur'] === (int) $joueur['id'] );
				}
			)
		);
		$effets[] = array( 'type' => $type, 'joueur' => (int) $joueur['id'], 'prenom' => $joueur['prenom'] );
		self::save_effets( $p['id'], $effets );
	}

	/**
	 * Retire et renvoie un effet personnel (ex. Flux tendu sur la prochaine question).
	 */
	public static function take_effet( $p, $type, $joueur_id ) {
		$effets = self::effets( $p );
		$found  = false;
		$keep   = array();
		foreach ( $effets as $e ) {
			if ( ! $found && $e['type'] === $type && (int) $e['joueur'] === (int) $joueur_id ) {
				$found = true;
				continue;
			}
			$keep[] = $e;
		}
		if ( $found ) {
			self::save_effets( $p['id'], $keep );
		}
		return $found;
	}

	/**
	 * Voisins de gauche et de droite dans l'ordre de jeu.
	 */
	public static function voisins( $p, $joueur_id ) {
		$all = self::joueurs( $p['id'] );
		$n   = count( $all );
		if ( $n < 2 ) {
			return array();
		}
		foreach ( $all as $k => $j ) {
			if ( (int) $j['id'] === (int) $joueur_id ) {
				$a = $all[ ( $k + $n - 1 ) % $n ];
				$b = $all[ ( $k + 1 ) % $n ];
				return (int) $a['id'] === (int) $b['id'] ? array( $a ) : array( $a, $b );
			}
		}
		return array();
	}

	/* --------------------------------------------------------- Quarantaine */

	public static function enter_quarantine( $p, $j ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'joueurs' ), array( 'quarantaine' => 1, 'q_attente' => 1 ), array( 'id' => $j['id'] ) );
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s part en Zone quarantaine.', $j['prenom'] ) );
	}

	/**
	 * Résultat d'une tentative de sortie.
	 *
	 * @return array état après la tentative : libre, essai, peut_payer, message.
	 */
	public static function quarantine_result( $p, $j, $juste ) {
		global $wpdb;
		$s   = lp_settings();
		$max = max( 1, (int) $s['quarantaine_max'] );
		$t   = LP_DB::t( 'joueurs' );
		if ( $juste ) {
			$wpdb->update( $t, array( 'quarantaine' => 0, 'q_attente' => 0 ), array( 'id' => $j['id'] ) );
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s sort de quarantaine.', $j['prenom'] ) );
			return array( 'libre' => true, 'message' => LP_I18N::t( 'Bonne réponse : tu sors de quarantaine. Lance les dés et reprends la partie !' ) );
		}
		$essai = (int) $j['quarantaine'];
		if ( $essai >= $max ) {
			$wpdb->update( $t, array( 'quarantaine' => 0, 'q_attente' => 0 ), array( 'id' => $j['id'] ) );
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s sort de quarantaine après %d tours.', $j['prenom'], $max ) );
			return array( 'libre' => true, 'message' => LP_I18N::f( 'Mauvaise réponse, mais la quarantaine dure au maximum %d tours : tu sors au prochain tour.', $max ) );
		}
		$wpdb->update( $t, array( 'quarantaine' => $essai + 1, 'q_attente' => 1 ), array( 'id' => $j['id'] ) );
		$payer = $essai + 1 >= 3 || $essai + 1 >= $max;
		return array(
			'libre'   => false,
			'message' => LP_I18N::t( 'Mauvaise réponse : tu restes en quarantaine et tu retentes au prochain tour.' ) . ( $payer ? LP_I18N::f( ' Tu peux aussi payer %d $ à la banque pour sortir tout de suite.', (int) $s['quarantaine_prix'] ) : '' ),
		);
	}

	public static function quarantine_pay( $p, $j ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'joueurs' ), array( 'quarantaine' => 0, 'q_attente' => 0 ), array( 'id' => $j['id'] ) );
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s paie %d $ et sort de quarantaine.', $j['prenom'], (int) lp_settings()['quarantaine_prix'] ) );
		LP_Compte::pay( $p['id'], $j['id'], 0, (int) lp_settings()['quarantaine_prix'], LP_I18N::t( 'Sortie de quarantaine' ) );
	}

	/* --------------------------------------------------------------- Main */

	public static function main( $joueur_id ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT m.id AS main_id, m.statut, c.* FROM ' . LP_DB::t( 'main' ) . ' m JOIN ' . LP_DB::t( 'cartes' ) . " c ON c.id = m.carte_id WHERE m.joueur_id = %d AND m.statut IN ('main','active') ORDER BY m.id", $joueur_id ), ARRAY_A ); // phpcs:ignore
		return array_map( array( __CLASS__, 'card_public' ), $rows );
	}

	public static function card_public( $c ) {
		$c   = LP_I18N::card( $c ); // dans la langue de la partie
		$out = array(
			'id'     => (int) $c['id'],
			'titre'  => $c['titre'],
			'texte'  => $c['texte'],
			'action' => $c['action'],
			'type'   => lp_card_type( $c['action'] ),
		);
		if ( isset( $c['main_id'] ) ) {
			$out['main_id'] = (int) $c['main_id'];
			$out['active']  = 'active' === $c['statut'];
		}
		return $out;
	}

	public static function hand_row( $main_id, $joueur_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT m.*, c.titre, c.titre_de, c.titre_it, c.action FROM ' . LP_DB::t( 'main' ) . ' m JOIN ' . LP_DB::t( 'cartes' ) . ' c ON c.id = m.carte_id WHERE m.id = %d AND m.joueur_id = %d', $main_id, $joueur_id ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Code actif en attente de la prochaine question (heures sup., code promo) : le consomme.
	 */
	public static function consume_active( $joueur_id, $action ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT m.id FROM ' . LP_DB::t( 'main' ) . ' m JOIN ' . LP_DB::t( 'cartes' ) . " c ON c.id = m.carte_id WHERE m.joueur_id = %d AND m.statut = 'active' AND c.action = %s ORDER BY m.id LIMIT 1", $joueur_id, $action ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return false;
		}
		$wpdb->update( LP_DB::t( 'main' ), array( 'statut' => 'utilisee' ), array( 'id' => $row['id'] ) );
		return true;
	}

	/**
	 * Utilise une carte en main sans effet automatique : elle quitte la main.
	 */
	public static function use_card( $main_id, $statut = 'utilisee' ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'main' ), array( 'statut' => $statut ), array( 'id' => (int) $main_id ) );
	}

	public static function give_card( $p, $from, $main_id, $to_id ) {
		global $wpdb;
		$row = self::hand_row( $main_id, $from['id'] );
		$to  = self::joueur( $to_id );
		if ( ! $row || 'main' !== $row['statut'] || ! $to || (int) $to['partie_id'] !== (int) $p['id'] || (int) $to['id'] === (int) $from['id'] ) {
			return new WP_Error( 'lp_carte', LP_I18N::t( 'Impossible de céder cette carte.' ), array( 'status' => 400 ) );
		}
		$wpdb->update( LP_DB::t( 'main' ), array( 'joueur_id' => (int) $to['id'] ), array( 'id' => $row['id'] ) );
		LP_DB::log( $p['id'], $from['id'], LP_I18N::f( '%1$s cède « %2$s » à %3$s.', $from['prenom'], LP_I18N::card( $row )['titre'], $to['prenom'] ) );
		return true;
	}

	/* -------------------------------------------------------------- Titres */

	public static function possessions( $p ) {
		global $wpdb;
		return array_map( array( 'LP_DB', 'mask' ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT t.*, o.id AS possession_id, o.joueur_id, o.hypotheque AS hypotheque_flag FROM ' . LP_DB::t( 'possessions' ) . ' o JOIN ' . LP_DB::t( 'titres' ) . ' t ON t.id = o.titre_id WHERE o.partie_id = %d ORDER BY t.ordre, t.id', $p['id'] ), ARRAY_A ) ); // phpcs:ignore
	}

	/**
	 * Titres du joueur avec les frais à encaisser (doublés si le groupe est complet, barème pour les services).
	 */
	public static function titles_of( $p, $joueur_id, $all_pos = null ) {
		$all_pos = null === $all_pos ? self::possessions( $p ) : $all_pos;
		$catalog = LP_DB::titles( true );
		$by_grp  = array();
		foreach ( $catalog as $t ) {
			if ( 'entreprise' === $t['type'] && '' !== $t['groupe'] ) {
				$by_grp[ $t['groupe'] ] = ( $by_grp[ $t['groupe'] ] ?? 0 ) + 1;
			}
		}
		$mine     = array_values(
			array_filter(
				$all_pos,
				function ( $o ) use ( $joueur_id ) {
					return (int) $o['joueur_id'] === (int) $joueur_id;
				}
			)
		);
		$own_grp  = array();
		$services = 0;
		foreach ( $mine as $o ) {
			if ( 'service' === $o['type'] ) {
				++$services;
			} elseif ( '' !== $o['groupe'] ) {
				$own_grp[ $o['groupe'] ] = ( $own_grp[ $o['groupe'] ] ?? 0 ) + 1;
			}
		}
		$out = array();
		foreach ( $mine as $o ) {
			$total   = 'service' === $o['type'] ? 0 : (int) ( $by_grp[ $o['groupe'] ] ?? 0 );
			$owned   = 'service' === $o['type'] ? $services : (int) ( $own_grp[ $o['groupe'] ] ?? 0 );
			$complet = $total > 0 && $owned >= $total;
			$frais   = (int) $o['frais'];
			if ( 'service' === $o['type'] ) {
				$bareme = array_values( array_filter( array_map( 'intval', explode( ',', (string) $o['bareme'] ) ) ) );
				if ( $bareme ) {
					$frais = $bareme[ min( $services, count( $bareme ) ) - 1 ];
				}
			} elseif ( $complet ) {
				$frais *= 2;
			}
			$out[] = array(
				'possession' => (int) $o['possession_id'],
				'id'         => (int) $o['id'],
				'nom'        => $o['nom'],
				'groupe'     => LP_I18N::t( $o['groupe'] ),
				'couleur'    => $o['couleur'],
				'type'       => $o['type'],
				'prix'       => (int) $o['prix'],
				'frais_base' => (int) $o['frais'],
				'frais'      => $frais,
				'hypotheque' => (int) $o['hypotheque'],
				'bareme'     => $o['bareme'],
				'logo'       => LP_DB::logo_url( $o['logo'] ?? '' ),
				'flou'     => ! empty( $o['flou'] ),
				'flou_nom' => (string) ( $o['flou_nom'] ?? '' ),
				'hypothequee' => (bool) (int) $o['hypotheque_flag'],
				'groupe_total' => $total,
				'groupe_possedes' => $owned,
				'complet'    => $complet,
			);
		}
		return $out;
	}

	/**
	 * Le banquier vend (ou attribue après enchères) un titre libre à un joueur.
	 */
	/**
	 * @param int|null $prix Prix payé : null = prix du titre ; montant de l'enchère sinon.
	 */
	public static function sell( $p, $banker, $titre_id, $to_id, $prix = null ) {
		global $wpdb;
		if ( ! (int) $banker['banquier'] ) {
			return new WP_Error( 'lp_banquier', LP_I18N::t( 'Seul le banquier vend les titres.' ), array( 'status' => 403 ) );
		}
		$titre_id = (int) $titre_id;
		$t        = LP_DB::mask( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'titres' ) . ' WHERE id = %d AND actif = 1', $titre_id ), ARRAY_A ) ); // phpcs:ignore
		if ( ! $t ) {
			return new WP_Error( 'lp_titre', LP_I18N::t( 'Titre introuvable.' ), array( 'status' => 404 ) );
		}
		$to = self::joueur( (int) $to_id );
		if ( ! $to || (int) $to['partie_id'] !== (int) $p['id'] ) {
			return new WP_Error( 'lp_joueur', LP_I18N::t( 'Choisis un joueur du plateau.' ), array( 'status' => 400 ) );
		}
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT joueur_id FROM ' . LP_DB::t( 'possessions' ) . ' WHERE partie_id = %d AND titre_id = %d', $p['id'], $titre_id ) ); // phpcs:ignore
		if ( $owner ) {
			$o = self::joueur( $owner );
			return new WP_Error( 'lp_titre', LP_I18N::f( '%1$s appartient déjà à %2$s.', $t['nom'], $o ? $o['prenom'] : LP_I18N::t( 'un autre joueur' ) ), array( 'status' => 409 ) );
		}
		$wpdb->insert(
			LP_DB::t( 'possessions' ),
			array(
				'partie_id' => (int) $p['id'],
				'joueur_id' => (int) $to['id'],
				'titre_id'  => $titre_id,
				'created'   => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$self = (int) $to['id'] === (int) $banker['id'];
		$prix = null === $prix ? (int) $t['prix'] : max( 0, (int) $prix );
		$ench = $prix !== (int) $t['prix'];
		LP_Compte::pay( $p['id'], $to['id'], 0, $prix, $ench ? LP_I18N::f( 'Enchère : %s', $t['nom'] ) : LP_I18N::f( 'Achat : %s', $t['nom'] ) );
		LP_DB::log( $p['id'], $banker['id'], ( $self ? LP_I18N::f( '%1$s (banquier) achète %2$s.', $to['prenom'], $t['nom'] ) : LP_I18N::f( 'La banque vend %1$s à %2$s.', $t['nom'], $to['prenom'] ) ) . ' ' . LP_I18N::f( '(%d $)', $prix ) );
		return $self ? LP_I18N::f( 'Titre ajouté à tes titres : paie %d $ avec ton argent à toi et mets-le dans la caisse de la banque.', $prix ) : LP_I18N::f( '%1$s est maintenant chez %2$s : donne-lui son titre et encaisse %3$d $.', $t['nom'], $to['prenom'], $prix );
	}

	/**
	 * 1.13.0 : achat d'une entreprise libre après une question. Juste : moitié prix ; faux : prix plein.
	 * La vente se fait toute seule (le banquier encaisse les billets). Renvoie le message, ou WP_Error.
	 */
	public static function buy_after_question( $p, $j, $titre_id, $juste ) {
		global $wpdb;
		$t = LP_DB::mask( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'titres' ) . ' WHERE id = %d AND actif = 1', (int) $titre_id ), ARRAY_A ) ); // phpcs:ignore
		if ( ! $t ) {
			return new WP_Error( 'lp_titre', LP_I18N::t( 'Titre introuvable.' ), array( 'status' => 404 ) );
		}
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT joueur_id FROM ' . LP_DB::t( 'possessions' ) . ' WHERE partie_id = %d AND titre_id = %d', $p['id'], (int) $titre_id ) ); // phpcs:ignore
		if ( $owner ) {
			return new WP_Error( 'lp_titre', LP_I18N::f( '%s a déjà été vendue.', $t['nom'] ), array( 'status' => 409 ) );
		}
		$prix = $juste ? (int) floor( (int) $t['prix'] / 2 ) : (int) $t['prix'];
		$wpdb->insert(
			LP_DB::t( 'possessions' ),
			array(
				'partie_id' => (int) $p['id'],
				'joueur_id' => (int) $j['id'],
				'titre_id'  => (int) $titre_id,
				'created'   => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		LP_Compte::pay( $p['id'], $j['id'], 0, $prix, LP_I18N::f( 'Achat : %s', $t['nom'] ) . ( $juste ? ' (' . LP_I18N::t( 'moitié prix' ) . ')' : '' ) );
		LP_DB::log( $p['id'], $j['id'], $juste ? LP_I18N::f( '%1$s répond juste et achète %2$s à moitié prix : %3$d $ au banquier.', $j['prenom'], $t['nom'], $prix ) : LP_I18N::f( '%1$s se trompe et achète %2$s au prix plein : %3$d $ au banquier.', $j['prenom'], $t['nom'], $prix ) );
		return array(
			'prix'    => $prix,
			'message' => $juste ? LP_I18N::f( 'Réponse juste : tu achètes %1$s à moitié prix. Donne %2$d $ au banquier.', $t['nom'], $prix ) : LP_I18N::f( 'Réponse fausse : tu achètes %1$s au prix plein. Donne %2$d $ au banquier.', $t['nom'], $prix ),
		);
	}

	private static function possession_row( $p, $possession_id ) {
		global $wpdb;
		return LP_DB::mask( $wpdb->get_row( $wpdb->prepare( 'SELECT o.*, t.nom, t.type, t.groupe, t.affichage, t.hypotheque AS valeur FROM ' . LP_DB::t( 'possessions' ) . ' o JOIN ' . LP_DB::t( 'titres' ) . ' t ON t.id = o.titre_id WHERE o.id = %d AND o.partie_id = %d', $possession_id, $p['id'] ), ARRAY_A ) ); // phpcs:ignore
	}

	/**
	 * Céder : le propriétaire. Hypothéquer, lever, reprendre : le banquier.
	 * Renvoie le message à afficher.
	 */
	public static function title_action( $p, $j, $possession_id, $what, $to_id = 0 ) {
		global $wpdb;
		$o = self::possession_row( $p, (int) $possession_id );
		if ( ! $o ) {
			return new WP_Error( 'lp_titre', LP_I18N::t( 'Titre introuvable sur ce plateau.' ), array( 'status' => 404 ) );
		}
		$owner = self::joueur( (int) $o['joueur_id'] );
		$oname = $owner ? $owner['prenom'] : 'le joueur';
		if ( 'ceder' === $what ) {
			if ( (int) $o['joueur_id'] !== (int) $j['id'] ) {
				return new WP_Error( 'lp_titre', LP_I18N::t( 'Ce titre ne t\'appartient pas.' ), array( 'status' => 403 ) );
			}
		} elseif ( ! (int) $j['banquier'] ) {
			return new WP_Error( 'lp_banquier', LP_I18N::t( 'Va voir le banquier : c\'est lui qui s\'en occupe.' ), array( 'status' => 403 ) );
		}
		$t     = LP_DB::t( 'possessions' );
		$val   = (int) $o['valeur'];
		$frais = (int) lp_settings()['frais_dossier'];
		switch ( $what ) {
			case 'hypothequer':
				if ( 'service' === $o['type'] ) {
					return new WP_Error( 'lp_titre', LP_I18N::t( 'Les services complémentaires ne sont pas hypothécables.' ), array( 'status' => 400 ) );
				}
				if ( (int) $o['hypotheque'] ) {
					return new WP_Error( 'lp_titre', LP_I18N::f( '%s est déjà hypothéquée.', $o['nom'] ), array( 'status' => 409 ) );
				}
				$wpdb->update( $t, array( 'hypotheque' => 1 ), array( 'id' => $o['id'] ) );
				LP_Compte::pay( $p['id'], 0, (int) $o['joueur_id'], $val, LP_I18N::f( 'Hypothèque : %s', $o['nom'] ) );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%1$s hypothèque %2$s auprès de la banque.', $oname, $o['nom'] ) );
				return 'Verse ' . $val . ' $ de la banque à ' . $oname . '.';
			case 'lever':
				if ( ! (int) $o['hypotheque'] ) {
					return new WP_Error( 'lp_titre', LP_I18N::f( '%s n\'est pas hypothéquée.', $o['nom'] ), array( 'status' => 409 ) );
				}
				$wpdb->update( $t, array( 'hypotheque' => 0 ), array( 'id' => $o['id'] ) );
				LP_Compte::pay( $p['id'], (int) $o['joueur_id'], 0, $val + $frais, LP_I18N::f( 'Levée d\'hypothèque : %s', $o['nom'] ) );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%1$s lève l\'hypothèque de %2$s.', $oname, $o['nom'] ) );
				return 'Encaisse ' . ( $val + $frais ) . ' $ de ' . $oname . ' (' . $val . ' $ + ' . $frais . ' $ de frais de dossier).';
			case 'ceder':
				$to = self::joueur( (int) $to_id );
				if ( ! $to || (int) $to['partie_id'] !== (int) $p['id'] || (int) $to['id'] === (int) $j['id'] ) {
					return new WP_Error( 'lp_joueur', LP_I18N::t( 'Choisis un autre joueur du plateau.' ), array( 'status' => 400 ) );
				}
				$wpdb->update( $t, array( 'joueur_id' => (int) $to['id'] ), array( 'id' => $o['id'] ) );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%1$s cède %2$s à %3$s.', $j['prenom'], $o['nom'], $to['prenom'] ) );
				return 'Titre cédé à ' . $to['prenom'] . ' : donne-lui la carte.';
			case 'reprendre':
				$wpdb->delete( $t, array( 'id' => $o['id'] ) );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( 'La banque reprend %1$s à %2$s.', $o['nom'], $oname ) );
				return $o['nom'] . ' revient à la banque : récupère la carte.';
		}
		return new WP_Error( 'lp_param', LP_I18N::t( 'Action inconnue.' ), array( 'status' => 400 ) );
	}
}
