<?php
/**
 * Le plateau logiPOLY : les 40 cases dans l'ordre du jeu, depuis GO (même ordre que le plateau imprimé
 * et qu'e-logiPOLY). Sert aux dés dans l'appli (1.10.0) : l'appli sait où est chaque pion.
 * Les entreprises et les services sont les titres de LogiPOLY, retrouvés par leur nom.
 *
 * @package LogiPoly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Board {

	const N           = 40;
	const GO          = 0;
	const QUARANTAINE = 10;
	const STOCKAGE    = 20;
	const EXPRESS     = 30;
	const SALAIRE     = 200;

	private static function raw() {
		return array(
			array( 'go' ),
			array( 'titre', 'CFF Cargo' ),
			array( 'battle', 100, 'droite' ),
			array( 'titre', 'Planzer' ),
			array( 'taxe', 'Écotaxe', 50 ),
			array( 'titre', 'Port maritime' ),
			array( 'titre', 'Gétaz Miauton' ),
			array( 'chance' ),
			array( 'titre', 'Debrunner' ),
			array( 'titre', 'Hornbach' ),
			array( 'quarantaine' ),
			array( 'titre', 'Firmenich' ),
			array( 'titre', 'Dédouanement' ),
			array( 'titre', 'B. Braun Medical' ),
			array( 'titre', 'Brenntag' ),
			array( 'titre', 'Terminal conteneurs' ),
			array( 'titre', 'IKEA' ),
			array( 'battle', 150, 'choix' ),
			array( 'titre', 'Pfister' ),
			array( 'titre', 'Conforama' ),
			array( 'stockage' ),
			array( 'titre', 'La Poste' ),
			array( 'chance' ),
			array( 'titre', 'DHL' ),
			array( 'titre', 'TNT' ),
			array( 'titre', 'Centre courrier' ),
			array( 'titre', 'COOP' ),
			array( 'titre', 'Lidl' ),
			array( 'taxe', 'Taxe RPLP', 150 ),
			array( 'titre', 'Migros' ),
			array( 'express' ),
			array( 'titre', 'Amazon' ),
			array( 'titre', 'Digitec' ),
			array( 'battle', 250, 'choix' ),
			array( 'titre', 'Microspot' ),
			array( 'titre', 'Transbordement' ),
			array( 'chance' ),
			array( 'titre', 'Zalando' ),
			array( 'taxe', 'Taxe de transit', 50 ),
			array( 'titre', 'Zumwald' ),
		);
	}

	public static function norm( $s ) {
		$s = remove_accents( mb_strtolower( trim( (string) $s ) ) );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
	}

	/** Les 40 cases, avec les titres de LogiPOLY (id, type, prix). Noms dans la langue de la partie. */
	public static function cases() {
		static $cases = null;
		if ( null !== $cases ) {
			return $cases;
		}
		$by = array();
		foreach ( LP_DB::titles( true, true ) as $t ) {
			$by[ self::norm( $t['nom'] ) ] = $t;
		}
		$labels = array(
			'go'          => 'GO',
			'chance'      => 'Carte Chance',
			'quarantaine' => 'Zone quarantaine',
			'stockage'    => 'Stockage temporaire',
			'express'     => 'Livraison express',
		);
		$cases = array();
		foreach ( self::raw() as $i => $r ) {
			$c = array(
				'i'    => $i,
				'type' => $r[0],
			);
			if ( 'titre' === $r[0] ) {
				$t = $by[ self::norm( $r[1] ) ] ?? null;
				if ( $t ) {
					$c['titre'] = (int) $t['id'];
					$c['nom']   = LP_DB::mask( $t )['nom']; // 1.15.0 : nom neutre d'une entreprise floutée
					$c['kind']  = $t['type'];
					$c['prix']  = (int) $t['prix'];
				} else {
					$c['type'] = 'vide';
					$c['nom']  = $r[1];
				}
			} elseif ( 'taxe' === $r[0] ) {
				$c['nom']     = LP_I18N::t( $r[1] );
				$c['montant'] = (int) $r[2];
			} elseif ( 'battle' === $r[0] ) {
				$c['nom']    = 'Battle';
				$c['mise']   = (int) $r[1];
				$c['defi']   = $r[2];
			} else {
				$c['nom'] = LP_I18N::t( $labels[ $r[0] ] );
			}
			$cases[] = $c;
		}
		return $cases;
	}

	public static function get( $i ) {
		$c = self::cases();
		return $c[ ( (int) $i % self::N + self::N ) % self::N ];
	}

	/** Case d'un nom d'entreprise (carte « Livraison urgente : direction COOP ! »), ou -1. */
	public static function case_of_name( $nom ) {
		$n = self::norm( $nom );
		foreach ( self::cases() as $c ) {
			if ( isset( $c['titre'] ) && self::norm( $c['nom'] ) === $n ) {
				return (int) $c['i'];
			}
		}
		return -1;
	}

	/** Liste courte pour l'appli : numéro et nom de chaque case. */
	public static function names() {
		return array_map(
			function ( $c ) {
				return array(
					'i'    => $c['i'],
					'nom'  => $c['nom'],
					'type' => $c['type'],
				);
			},
			self::cases()
		);
	}
}
