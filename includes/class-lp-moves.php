<?php
/**
 * Dés dans l'appli (1.10.0) : le joueur lance les dés sur son téléphone, l'appli avance son pion,
 * dit sur quelle case il arrive et ce qu'il doit faire (acheter, Carte Question, payer, Chance, Battle…).
 * L'élève déplace son vrai pion sur le plateau ; l'argent reste en billets, avec le banquier.
 *
 * État du tour dans parties.lancer (JSON) : j (joueur), n (lancers ce tour), des, de, a, go, rejouer,
 * choisir (carte « Livraison sur mesure »), case (ce qu'il y a à faire). Remis à zéro à chaque changement de tour.
 *
 * @package LogiPoly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Moves {

	/** Les dés de cette partie sont-ils dans l'appli ? */
	public static function on( $p ) {
		return 'appli' === ( $p['des'] ?? '' );
	}

	public static function etat( $p ) {
		$e = json_decode( (string) ( $p['lancer'] ?? '' ), true );
		return is_array( $e ) ? $e : array();
	}

	private static function save( $p, $e ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'parties' ), array( 'lancer' => $e ? wp_json_encode( $e ) : '' ), array( 'id' => $p['id'] ) );
	}

	/** Nouveau tour : on oublie le lancer précédent. */
	public static function reset( $partie_id ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'parties' ), array( 'lancer' => '' ), array( 'id' => (int) $partie_id ) );
	}

	private static function set_pos( $joueur_id, $i ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'joueurs' ), array( 'pos' => ( (int) $i % LP_Board::N + LP_Board::N ) % LP_Board::N ), array( 'id' => (int) $joueur_id ) );
	}

	private static function fresh( $p ) {
		return LP_DB::partie( (int) $p['id'] );
	}

	/* ------------------------------------------------------------ Lancer */

	public static function roll( $p, $j ) {
		if ( ! self::on( $p ) ) {
			return new WP_Error( 'lp_des', LP_I18N::t( 'Dans cette partie, on lance les vrais dés.' ), array( 'status' => 400 ) );
		}
		$cur = LP_Game::current( $p );
		if ( ! $cur || (int) $cur['id'] !== (int) $j['id'] ) {
			return new WP_Error( 'lp_tour', LP_I18N::t( 'Ce n\'est pas ton tour.' ), array( 'status' => 409 ) );
		}
		if ( (int) $j['quarantaine'] ) {
			return new WP_Error( 'lp_q', LP_I18N::t( 'Tu es en Zone quarantaine : réponds d\'abord juste à une question pour sortir.' ), array( 'status' => 409 ) );
		}
		$e = self::etat( $p );
		$n = ( (int) ( $e['j'] ?? 0 ) === (int) $j['id'] ) ? (int) ( $e['n'] ?? 0 ) : 0;
		if ( $n > 0 && empty( $e['rejouer'] ) ) {
			return new WP_Error( 'lp_deja', LP_I18N::t( 'Tu as déjà lancé les dés : joue ta case, puis touche « Fin de mon tour ».' ), array( 'status' => 409 ) );
		}
		$d    = array( random_int( 1, 6 ), random_int( 1, 6 ) );
		$sum  = $d[0] + $d[1];
		$from = (int) $j['pos'];
		$raw  = $from + $sum;
		$to   = $raw % LP_Board::N;
		$go   = $raw >= LP_Board::N;
		self::set_pos( $j['id'], $to );
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%1$s lance %2$d et %3$d : %4$d cases, jusqu\'à %5$s.', $j['prenom'], $d[0], $d[1], $sum, LP_Board::get( $to )['nom'] ) );
		if ( $go ) {
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s passe par GO : le banquier lui verse 200 $.', $j['prenom'] ) );
			LP_Compte::pay( $p['id'], 0, $j['id'], 200, LP_I18N::t( 'Passage par GO' ) );
		}
		$e = array(
			'j'       => (int) $j['id'],
			'n'       => $n + 1,
			'des'     => $d,
			'de'      => $from,
			'go'      => $go,
			'rejouer' => 6 === $d[0] && 6 === $d[1] && 0 === $n,
			't'       => time(),
		);
		self::save( $p, $e );
		$e['case'] = self::land( self::fresh( $p ), LP_Game::joueur( $j['id'] ), $to );
		$e['a']    = (int) $e['case']['i'];
		self::save( $p, $e );
		return $e;
	}

	/**
	 * Le pion arrive sur une case : ce qu'il y a à faire (et les effets automatiques : quarantaine,
	 * stockage temporaire, livraison express).
	 */
	public static function land( $p, $j, $i ) {
		global $wpdb;
		$c    = LP_Board::get( $i );
		$info = array(
			'i'    => (int) $c['i'],
			'nom'  => $c['nom'],
			'type' => $c['type'],
		);
		switch ( $c['type'] ) {
			case 'titre':
				$owner = null;
				foreach ( LP_Game::possessions( $p ) as $o ) {
					if ( (int) $o['id'] === (int) $c['titre'] ) {
						$owner = $o;
					}
				}
				$info['titre'] = (int) $c['titre'];
				$info['kind']  = $c['kind'];
				$info['prix']  = (int) $c['prix'];
				if ( ! $owner ) {
					$info['action'] = 'acheter';
					$info['msg']    = 'service' === $c['kind'] ? LP_I18N::f( '%1$s est libre : achète-la au banquier pour %2$d $. Sinon, elle part aux enchères.', $c['nom'], $c['prix'] ) : LP_I18N::f( '%1$s est libre. Pour l\'acheter, réponds à une question : juste, moitié prix (%2$d $) ; faux, prix plein (%3$d $). Sinon, elle part aux enchères.', $c['nom'], (int) floor( $c['prix'] / 2 ), $c['prix'] );
					break;
				}
				$oj = LP_Game::joueur( (int) $owner['joueur_id'] );
				$info['owner'] = array(
					'id'     => (int) $owner['joueur_id'],
					'prenom' => $oj ? $oj['prenom'] : '?',
				);
				if ( (int) $owner['joueur_id'] === (int) $j['id'] ) {
					$info['action'] = 'rien';
					$info['msg']    = LP_I18N::t( 'Tu es chez toi : rien à payer.' );
					break;
				}
				if ( (int) $owner['hypotheque_flag'] ) {
					$info['action'] = 'rien';
					$info['msg']    = LP_I18N::f( '%s est hypothéquée : rien à payer.', $c['nom'] );
					break;
				}
				$frais = self::frais( $p, (int) $c['titre'], (int) $owner['joueur_id'] );
				$info['frais'] = $frais;
				if ( 'service' === $c['kind'] ) {
					LP_Compte::pay( $p['id'], $j['id'], (int) $owner['joueur_id'], $frais, $c['nom'] );
					$info['action'] = 'payer';
					$info['msg']    = LP_I18N::f( 'Service de %1$s : verse-lui %2$d $.', $info['owner']['prenom'], $frais );
				} else {
					$info['action'] = 'question';
					$info['msg']    = LP_I18N::f( '%1$s appartient à %2$s : touche « Carte Question ». Si tu te trompes, tu lui verses %3$d $.', $c['nom'], $info['owner']['prenom'], $frais );
				}
				break;
			case 'chance':
				$info['action'] = 'chance';
				$info['msg']    = LP_I18N::t( 'Case Chance : touche « Carte Chance ».' );
				break;
			case 'taxe':
				$info['action']  = 'taxe';
				$info['montant'] = (int) $c['montant'];
				LP_Compte::pay( $p['id'], $j['id'], 0, (int) $c['montant'], $c['nom'] );
				$info['msg']     = LP_I18N::f( '%1$s : verse %2$d $ à la banque.', $c['nom'], $c['montant'] );
				break;
			case 'battle':
				$info['action'] = 'battle';
				$info['mise']   = (int) $c['mise'];
				if ( 'droite' === $c['defi'] ) {
					$v = LP_Game::voisins( $p, $j['id'] );
					if ( $v ) {
						$info['adversaire'] = array(
							'id'     => (int) $v[0]['id'],
							'prenom' => $v[0]['prenom'],
						);
					}
					$info['msg'] = isset( $info['adversaire'] ) ? LP_I18N::f( 'Battle %1$d $ contre %2$s (le joueur sur ta droite) : touche « Battle ».', $c['mise'], $info['adversaire']['prenom'] ) : LP_I18N::t( 'Battle : tu es seul sur le plateau.' );
				} else {
					$info['msg'] = LP_I18N::f( 'Battle %d $ : touche « Battle » et défie le joueur de ton choix.', $c['mise'] );
				}
				break;
			case 'quarantaine':
				LP_Game::enter_quarantine( $p, $j );
				$info['action'] = 'quarantaine';
				$info['msg']    = LP_I18N::t( 'Tu entres en Zone quarantaine. À ton prochain tour, réponds juste à une question pour sortir.' );
				break;
			case 'stockage':
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'joueurs' ) . ' SET sauter = sauter + 1 WHERE id = %d', $j['id'] ) ); // phpcs:ignore
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s est en Stockage temporaire : il passera son prochain tour.', $j['prenom'] ) );
				$info['action'] = 'stockage';
				$info['msg']    = LP_I18N::t( 'Stockage temporaire : tu passeras ton prochain tour.' );
				break;
			case 'express':
				self::set_pos( $j['id'], LP_Board::GO );
				LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s prend la Livraison express jusqu\'à GO (sans les 200 $).', $j['prenom'] ) );
				$info['action'] = 'express';
				$info['i']      = LP_Board::GO;
				$info['nom']    = LP_Board::get( LP_Board::GO )['nom'];
				$info['msg']    = LP_I18N::t( 'Livraison express : avance ton pion jusqu\'à GO, sans toucher les 200 $.' );
				break;
			default:
				$info['action'] = 'rien';
				$info['msg']    = LP_I18N::t( 'Rien à faire sur cette case.' );
		}
		return $info;
	}

	/** Frais logistiques du titre chez son propriétaire (groupe complet, barème des services, Black Friday). */
	public static function frais( $p, $titre_id, $owner_id ) {
		$frais = 0;
		foreach ( LP_Game::titles_of( $p, $owner_id ) as $t ) {
			if ( (int) $t['id'] === (int) $titre_id ) {
				$frais = (int) $t['frais'];
			}
		}
		foreach ( LP_Game::effets( $p ) as $e ) {
			if ( 'black_friday' === ( $e['type'] ?? '' ) && (int) $e['joueur'] === (int) $owner_id ) {
				$frais *= 2;
			}
		}
		return $frais;
	}

	/* ------------------------------------------------------------ Cartes Chance qui déplacent */

	/** Déplacement demandé par une carte Chance (titre français de la carte), ou null. */
	public static function card_move( $card ) {
		$t   = LP_Board::norm( $card['titre'] ?? '' );
		$map = array(
			'tournee bouclee'            => array( 'aller', 0, true ),
			'feu vert au quai'           => array( 'avancer', 2 ),
			'autoroute degagee'          => array( 'avancer', 4 ),
			'retour au depot'            => array( 'aller', 0, false ),
			'marche arriere'             => array( 'avancer', -2 ),
			'erreur d aiguillage'        => array( 'avancer', -4 ),
			'controle des connaissances' => array( 'quarantaine' ),
			'chariot fou'                => array( 'chariot' ),
			'fret retour'                => array( 'rejouer' ),
			'livraison sur mesure'       => array( 'choisir' ),
		);
		if ( isset( $map[ $t ] ) ) {
			return $map[ $t ];
		}
		if ( 'livraison urgente' === $t && preg_match( '/direction\s+([^!.]+?)\s*!/u', (string) ( $card['texte'] ?? '' ), $m ) ) {
			$i = LP_Board::case_of_name( trim( $m[1] ) );
			return $i >= 0 ? array( 'aller', $i, false ) : null;
		}
		if ( 'quarantaine' === ( $card['action'] ?? '' ) ) {
			return array( 'quarantaine' );
		}
		return null;
	}

	/**
	 * Applique le déplacement d'une carte Chance. Rend [ 'msg' => …, 'case' => … ] ou null.
	 */
	public static function apply_card( $p, $j, $card ) {
		if ( ! self::on( $p ) ) {
			return null;
		}
		$mv = self::card_move( $card );
		if ( ! $mv ) {
			return null;
		}
		$e    = self::etat( $p );
		$from = (int) $j['pos'];
		$msg  = '';
		switch ( $mv[0] ) {
			case 'avancer':
				$raw = $from + (int) $mv[1];
				$to  = ( $raw % LP_Board::N + LP_Board::N ) % LP_Board::N;
				if ( $raw >= LP_Board::N ) {
					LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s passe par GO : le banquier lui verse 200 $.', $j['prenom'] ) );
					LP_Compte::pay( $p['id'], 0, $j['id'], 200, LP_I18N::t( 'Passage par GO' ) );
					$msg = LP_I18N::t( 'Tu passes par GO : le banquier te verse 200 $.' ) . ' ';
				}
				break;
			case 'aller':
				$to = (int) $mv[1];
				if ( ! empty( $mv[2] ) ) {
					LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s passe par GO : le banquier lui verse 200 $.', $j['prenom'] ) );
					LP_Compte::pay( $p['id'], 0, $j['id'], 200, LP_I18N::t( 'Passage par GO' ) );
					$msg = LP_I18N::t( 'Tu passes par GO : le banquier te verse 200 $.' ) . ' ';
				}
				break;
			case 'quarantaine':
				self::set_pos( $j['id'], LP_Board::QUARANTAINE );
				$e['case'] = array(
					'i'      => LP_Board::QUARANTAINE,
					'nom'    => LP_Board::get( LP_Board::QUARANTAINE )['nom'],
					'type'   => 'quarantaine',
					'action' => 'quarantaine',
					'msg'    => LP_I18N::t( 'Place ton pion sur la Zone quarantaine. À ton prochain tour, réponds juste à une question pour sortir.' ),
				);
				$e['a'] = LP_Board::QUARANTAINE;
				self::save( $p, $e );
				return array( 'msg' => $e['case']['msg'], 'case' => $e['case'] );
			case 'rejouer':
				$e['rejouer'] = true;
				self::save( $p, $e );
				return array( 'msg' => LP_I18N::t( 'Relance les dés avec le bouton « Lancer les dés ».' ) );
			case 'choisir':
				$e['choisir'] = true;
				self::save( $p, $e );
				return array( 'msg' => LP_I18N::t( 'Choisis ta case d\'arrivée sur l\'accueil (sauf la Zone quarantaine).' ), 'choisir' => true );
			case 'chariot':
				return array( 'msg' => self::chariot( $p, $j ) );
			default:
				return null;
		}
		self::set_pos( $j['id'], $to );
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%1$s va sur %2$s.', $j['prenom'], LP_Board::get( $to )['nom'] ) );
		$e['case'] = self::land( self::fresh( $p ), LP_Game::joueur( $j['id'] ), $to );
		$e['a']    = (int) $e['case']['i'];
		self::save( $p, $e );
		return array(
			'msg'  => $msg . LP_I18N::f( 'Place ton pion sur %s.', LP_Board::get( $to )['nom'] ) . ' ' . $e['case']['msg'],
			'case' => $e['case'],
		);
	}

	/** « Chariot fou » : le pion le plus proche devant le joueur recule de 3 cases. */
	private static function chariot( $p, $j ) {
		$best = null;
		$dist = 99;
		foreach ( LP_Game::joueurs( $p['id'] ) as $o ) {
			if ( (int) $o['id'] === (int) $j['id'] ) {
				continue;
			}
			$d = ( (int) $o['pos'] - (int) $j['pos'] + LP_Board::N ) % LP_Board::N;
			if ( $d > 0 && $d < $dist ) {
				$dist = $d;
				$best = $o;
			}
		}
		if ( ! $best ) {
			return LP_I18N::t( 'Aucun pion devant toi : la carte n\'a pas d\'effet.' );
		}
		$to = ( (int) $best['pos'] - 3 + LP_Board::N ) % LP_Board::N;
		self::set_pos( $best['id'], $to );
		LP_DB::log( $p['id'], $best['id'], LP_I18N::f( 'Chariot fou : %1$s recule de 3 cases, jusqu\'à %2$s.', $best['prenom'], LP_Board::get( $to )['nom'] ) );
		return LP_I18N::f( 'Chariot fou : %1$s recule de 3 cases, jusqu\'à %2$s. Recule son pion.', $best['prenom'], LP_Board::get( $to )['nom'] );
	}

	/** Carte « Livraison sur mesure » : le joueur choisit sa case (sauf la quarantaine). */
	public static function choose( $p, $j, $i ) {
		$e = self::etat( $p );
		if ( (int) ( $e['j'] ?? 0 ) !== (int) $j['id'] || empty( $e['choisir'] ) ) {
			return new WP_Error( 'lp_case', LP_I18N::t( 'Pas de case à choisir maintenant.' ), array( 'status' => 409 ) );
		}
		$i = (int) $i;
		if ( $i < 0 || $i >= LP_Board::N || LP_Board::QUARANTAINE === $i ) {
			return new WP_Error( 'lp_case', LP_I18N::t( 'Choisis une autre case que la Zone quarantaine.' ), array( 'status' => 400 ) );
		}
		$from = (int) $j['pos'];
		$msg  = '';
		if ( $i <= $from ) {
			LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%s passe par GO : le banquier lui verse 200 $.', $j['prenom'] ) );
			LP_Compte::pay( $p['id'], 0, $j['id'], 200, LP_I18N::t( 'Passage par GO' ) );
			$msg = LP_I18N::t( 'Tu passes par GO : le banquier te verse 200 $.' ) . ' ';
		}
		self::set_pos( $j['id'], $i );
		LP_DB::log( $p['id'], $j['id'], LP_I18N::f( '%1$s va sur %2$s.', $j['prenom'], LP_Board::get( $i )['nom'] ) );
		unset( $e['choisir'] );
		$e['case'] = self::land( self::fresh( $p ), LP_Game::joueur( $j['id'] ), $i );
		$e['a']    = (int) $e['case']['i'];
		self::save( $p, $e );
		return array(
			'message' => $msg . $e['case']['msg'],
			'lancer'  => $e,
		);
	}

	/** Correction de position (le banquier, ou le joueur lui-même) si un pion a été mal placé. */
	public static function correct( $p, $actor, $joueur_id, $i ) {
		$who = LP_Game::joueur( (int) $joueur_id );
		if ( ! $who || (int) $who['partie_id'] !== (int) $p['id'] ) {
			return new WP_Error( 'lp_joueur', LP_I18N::t( 'Joueur introuvable.' ), array( 'status' => 404 ) );
		}
		if ( (int) $actor['id'] !== (int) $who['id'] && ! (int) $actor['banquier'] ) {
			return new WP_Error( 'lp_droit', LP_I18N::t( 'Seul le banquier peut corriger la position d\'un autre joueur.' ), array( 'status' => 403 ) );
		}
		$i = ( (int) $i % LP_Board::N + LP_Board::N ) % LP_Board::N;
		self::set_pos( $who['id'], $i );
		LP_DB::log( $p['id'], $who['id'], LP_I18N::f( 'Position corrigée : %1$s est sur %2$s.', $who['prenom'], LP_Board::get( $i )['nom'] ) );
		return true;
	}

	/** Pour l'appli : le lancer du tour, si c'est encore le tour de ce joueur. */
	public static function public_state( $p, $tour_id ) {
		$e = self::etat( $p );
		if ( ! $e || (int) ( $e['j'] ?? 0 ) !== (int) $tour_id ) {
			return null;
		}
		return $e;
	}
}
