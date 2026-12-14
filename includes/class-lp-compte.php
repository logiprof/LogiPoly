<?php
/**
 * 1.13.0 : argent estimé de chaque joueur (vue du banquier).
 *
 * Dans LogiPOLY, l'argent est en billets sur la table : l'appli ne voit pas tout. Elle note ici ce qu'elle
 * voit passer (achats, frais, services, Battle, hypothèques, quarantaine, cartes Chance simples ; passages
 * par GO et taxes avec les dés de l'appli). Estimation = 1 500 $ + ces mouvements. Le banquier corrige
 * un montant quand il ne correspond pas aux billets : la différence est notée comme « correction ».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Compte {

	const DEPART = 1500;

	public static function table() {
		return LP_DB::t( 'compte' );
	}

	/** Mouvement d'argent. $from ou $to = 0 : la banque. */
	public static function pay( $pid, $from, $to, $m, $motif ) {
		$m = (int) $m;
		if ( $m <= 0 || (int) $from === (int) $to ) {
			return;
		}
		if ( $from ) {
			self::add( $pid, $from, -$m, $motif );
		}
		if ( $to ) {
			self::add( $pid, $to, $m, $motif );
		}
	}

	public static function add( $pid, $jid, $m, $motif ) {
		global $wpdb;
		if ( ! $jid || ! (int) $m ) {
			return;
		}
		$wpdb->insert(
			self::table(),
			array(
				'partie_id' => (int) $pid,
				'joueur_id' => (int) $jid,
				'montant'   => (int) $m,
				'motif'     => mb_substr( (string) $motif, 0, 190 ),
				'created'   => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/** Argent estimé : joueur => montant. */
	public static function soldes( $pid ) {
		global $wpdb;
		$out = array();
		foreach ( LP_Game::joueurs( $pid ) as $j ) {
			$out[ (int) $j['id'] ] = self::DEPART;
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT joueur_id, SUM(montant) AS s FROM ' . self::table() . ' WHERE partie_id = %d GROUP BY joueur_id', (int) $pid ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $r ) {
			if ( isset( $out[ (int) $r['joueur_id'] ] ) ) {
				$out[ (int) $r['joueur_id'] ] += (int) $r['s'];
			}
		}
		return $out;
	}

	/** Derniers mouvements d'un joueur (les plus récents d'abord). */
	public static function lignes( $pid, $jid, $n = 15 ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT montant, motif, created FROM ' . self::table() . ' WHERE partie_id = %d AND joueur_id = %d ORDER BY id DESC LIMIT %d', (int) $pid, (int) $jid, (int) $n ), ARRAY_A ); // phpcs:ignore
		return array_map(
			function ( $r ) {
				return array(
					'm'      => (int) $r['montant'],
					'motif'  => $r['motif'],
					'il_y_a' => max( 0, time() - strtotime( $r['created'] . ' UTC' ) ),
				);
			},
			$rows
		);
	}

	/** Le banquier corrige l'argent d'un joueur : la différence est notée. */
	public static function corriger( $p, $banker, $jid, $montant ) {
		if ( ! (int) $banker['banquier'] ) {
			return new WP_Error( 'lp_banquier', LP_I18N::t( 'Seul le banquier corrige l\'argent des joueurs.' ), array( 'status' => 403 ) );
		}
		$j = LP_Game::joueur( (int) $jid );
		if ( ! $j || (int) $j['partie_id'] !== (int) $p['id'] ) {
			return new WP_Error( 'lp_joueur', LP_I18N::t( 'Joueur introuvable.' ), array( 'status' => 404 ) );
		}
		$now  = self::soldes( $p['id'] )[ (int) $j['id'] ] ?? self::DEPART;
		$diff = max( -999999, min( 999999, (int) $montant ) ) - $now;
		if ( $diff ) {
			self::add( $p['id'], $j['id'], $diff, LP_I18N::t( 'Correction du banquier' ) );
			LP_DB::log( $p['id'], $banker['id'], LP_I18N::f( 'Le banquier corrige l\'argent de %1$s : %2$s $.', $j['prenom'], number_format( (int) $montant, 0, '.', '’' ) ) );
		}
		return true;
	}

	/** Cartes Chance dont l'appli connaît le montant (titre de la carte en français, sans accents). */
	public static function chance( $p, $j, $card ) {
		$t   = LP_Board::norm( $card['titre'] ?? '' );
		$nom = (string) ( $card['titre'] ?? '' );
		$map = array(
			'joyeux anniversaire'       => array( 'banque', 150 ),
			'audit qualite rate'        => array( 'banque', -100 ),
			'note de credit'            => array( 'banque', 150 ),
			'impot sur les benefices'   => array( 'banque', -250 ),
			'zero reclamation'          => array( 'banque', 100 ),
			'logisticien de l annee'    => array( 'banque', 250 ),
			'apero de fin d inventaire' => array( 'chacun', -50 ),
			'livraisons en retard'      => array( 'chacun', -100 ),
			'cadeau client'             => array( 'chacun', 50 ),
			'frais d exploitation'      => array( 'par_entreprise', -50 ),
			'prime de rendement'        => array( 'par_entreprise', 50 ),
		);
		if ( ! isset( $map[ $t ] ) ) {
			return;
		}
		list( $k, $m ) = $map[ $t ];
		$pid           = (int) $p['id'];
		$id            = (int) $j['id'];
		if ( 'banque' === $k ) {
			$m > 0 ? self::pay( $pid, 0, $id, $m, $nom ) : self::pay( $pid, $id, 0, -$m, $nom );
		} elseif ( 'chacun' === $k ) {
			foreach ( LP_Game::joueurs( $pid ) as $o ) {
				if ( (int) $o['id'] !== $id ) {
					$m > 0 ? self::pay( $pid, (int) $o['id'], $id, $m, $nom ) : self::pay( $pid, $id, (int) $o['id'], -$m, $nom );
				}
			}
		} else {
			$n = 0;
			foreach ( LP_Game::titles_of( $p, $id ) as $tt ) {
				$n += 'service' === ( $tt['type'] ?? '' ) ? 0 : 1;
			}
			$m > 0 ? self::pay( $pid, 0, $id, $m * $n, $nom ) : self::pay( $pid, $id, 0, -$m * $n, $nom );
		}
	}
}
