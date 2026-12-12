<?php
/**
 * Langue d'une partie (français, allemand, italien) : appli des joueurs, messages du serveur, journal du plateau,
 * cartes Chance, groupes de titres et questions (LogiQ). L'espace enseignant et les PDF restent en français.
 *
 * - data/i18n-app.json : textes de assets/app.js (clé = texte français) → { de, it }.
 * - data/i18n-srv.php  : messages du serveur (clé = texte ou modèle sprintf français) → array( de, it ).
 * - data/cartes.{de,it}.json : cartes Chance livrées, traduites (reprises dans la table des cartes).
 *
 * @package LogiPoly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_I18N {

	const LANGS = array(
		'fr' => 'Français',
		'de' => 'Deutsch',
		'it' => 'Italiano',
	);

	/** Langue de la requête en cours (partie résolue par l'API). */
	public static $lang = 'fr';

	private static $srv = null;

	public static function clean( $l ) {
		$l = sanitize_key( (string) $l );
		return isset( self::LANGS[ $l ] ) ? $l : 'fr';
	}

	public static function of( $partie ) {
		return self::clean( $partie['langue'] ?? 'fr' );
	}

	/** Texte du serveur dans la langue de la partie en cours (ou $lang). */
	public static function t( $fr, $lang = null ) {
		$lang = null === $lang ? self::$lang : $lang;
		if ( 'fr' === $lang ) {
			return $fr;
		}
		if ( null === self::$srv ) {
			$f         = LP_DIR . 'data/i18n-srv.php';
			self::$srv = file_exists( $f ) ? (array) include $f : array();
		}
		$i = 'de' === $lang ? 0 : 1;
		return isset( self::$srv[ $fr ][ $i ] ) && '' !== self::$srv[ $fr ][ $i ] ? self::$srv[ $fr ][ $i ] : $fr;
	}

	/** Modèle sprintf traduit puis rempli : f( '%s tire la carte « %s ».', $prenom, $titre ). */
	public static function f( $fmt, ...$args ) {
		return vsprintf( self::t( $fmt ), $args );
	}

	/** « Léa et Marc », « Léa und Marc », « Léa e Marc ». */
	public static function join( $names ) {
		return implode( self::t( ' et ' ), (array) $names );
	}

	/** Dictionnaire de l'appli pour une langue : texte français → traduction. */
	public static function app( $lang ) {
		if ( 'fr' === $lang ) {
			return array();
		}
		$all = json_decode( (string) @file_get_contents( LP_DIR . 'data/i18n-app.json' ), true ); // phpcs:ignore
		$out = array();
		foreach ( (array) $all as $fr => $tr ) {
			if ( ! empty( $tr[ $lang ] ) ) {
				$out[ $fr ] = array( $lang => $tr[ $lang ] );
			}
		}
		return $out;
	}

	/** Carte Chance dans la langue de la partie en cours (titre et texte traduits enregistrés avec la carte). */
	public static function card( $c, $lang = null ) {
		$lang = null === $lang ? self::$lang : $lang;
		if ( is_array( $c ) && 'fr' !== $lang ) {
			foreach ( array( 'titre', 'texte' ) as $k ) {
				if ( ! empty( $c[ $k . '_' . $lang ] ) ) {
					$c[ $k ] = $c[ $k . '_' . $lang ];
				}
			}
		}
		return $c;
	}

	/**
	 * Traductions des cartes Chance livrées : ajoutées aux cartes du site dont le titre et le texte français
	 * n'ont pas été modifiés (et seulement si elles n'en ont pas déjà).
	 */
	public static function seed_cards() {
		global $wpdb;
		$t  = LP_DB::t( 'cartes' );
		$tr = array();
		foreach ( array( 'de', 'it' ) as $l ) {
			foreach ( (array) json_decode( (string) @file_get_contents( LP_DIR . 'data/cartes.' . $l . '.json' ), true ) as $c ) { // phpcs:ignore
				if ( ! empty( $c['fr'] ) ) {
					$tr[ $c['fr'] . '|' . $c['fr_texte'] ][ $l ] = $c;
				}
			}
		}
		foreach ( (array) $wpdb->get_results( "SELECT id, titre, texte, titre_de, titre_it FROM $t", ARRAY_A ) as $c ) { // phpcs:ignore
			$k   = $c['titre'] . '|' . $c['texte'];
			$set = array();
			foreach ( array( 'de', 'it' ) as $l ) {
				if ( isset( $tr[ $k ][ $l ] ) && '' === (string) $c[ 'titre_' . $l ] ) {
					$set[ 'titre_' . $l ] = $tr[ $k ][ $l ]['titre'];
					$set[ 'texte_' . $l ] = $tr[ $k ][ $l ]['texte'];
				}
			}
			if ( $set ) {
				$wpdb->update( $t, $set, array( 'id' => (int) $c['id'] ) );
			}
		}
	}
}
