<?php
/**
 * Tables, installation et données de départ (cartes Chance, titres de propriété).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_DB {

	const DB_VERSION = '13'; // 13 : langue de chaque joueur, lieu et affichage des titres (1.15.0)

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'lp_' . $name;
	}

	public static function activate() {
		self::create_tables();
		self::seed();
		LP_Front::rewrite();
		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'lp_db_version' ) !== self::DB_VERSION ) {
			// 1.6.2 : nouvelle durée par défaut « Illimitée » (l'ancien défaut était 6 jours).
			if ( version_compare( (string) get_option( 'lp_db_version' ), '7', '<' ) ) {
				$s = get_option( 'lp_settings', array() );
				if ( is_array( $s ) && isset( $s['expire_h'] ) && LP_MAX_H === (int) $s['expire_h'] ) {
					$s['expire_h'] = 0;
					update_option( 'lp_settings', $s );
				}
			}
			self::create_tables();
			self::seed();
		}
		if ( get_option( 'lp_cartes_langues' ) !== LP_VERSION ) {
			LP_I18N::seed_cards(); // cartes Chance en allemand et en italien
			update_option( 'lp_cartes_langues', LP_VERSION, false );
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . self::t( 'parties' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			groupe varchar(32) NOT NULL DEFAULT '',
			code varchar(8) NOT NULL DEFAULT '',
			nom varchar(190) NOT NULL DEFAULT '',
			modules text,
			table_no int(11) NOT NULL DEFAULT 1,
			tour bigint(20) unsigned NOT NULL DEFAULT 0,
			effets text,
			auteur bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			expires datetime NOT NULL,
			statut varchar(20) NOT NULL DEFAULT 'active',
			pdf varchar(190) NOT NULL DEFAULT '',
			qcm tinyint(1) NOT NULL DEFAULT 1,
			langue char(2) NOT NULL DEFAULT 'fr',
			des varchar(10) NOT NULL DEFAULT '',
			lancer text,
			fin_tour tinyint(1) NOT NULL DEFAULT 0,
			prec bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY code (code),
			KEY groupe (groupe)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'joueurs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			ordre int(11) NOT NULL DEFAULT 1,
			prenom varchar(60) NOT NULL DEFAULT '',
			couleur varchar(20) NOT NULL DEFAULT '',
			jeton varchar(64) NOT NULL DEFAULT '',
			sauter tinyint(3) unsigned NOT NULL DEFAULT 0,
			quarantaine tinyint(3) unsigned NOT NULL DEFAULT 0,
			q_attente tinyint(1) NOT NULL DEFAULT 0,
			banquier tinyint(1) NOT NULL DEFAULT 0,
			pos smallint(6) NOT NULL DEFAULT 0,
			tours int(11) NOT NULL DEFAULT 0,
			argent int(11) DEFAULT NULL,
			langue varchar(5) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			vu datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY partie (partie_id),
			KEY jeton (jeton)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'tirages' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			joueur_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(10) NOT NULL DEFAULT 'question',
			item_id bigint(20) NOT NULL DEFAULT 0,
			contexte varchar(20) NOT NULL DEFAULT '',
			chrono int(11) NOT NULL DEFAULT 0,
			meta text,
			drawn_at datetime NOT NULL,
			verdict varchar(10) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY partie (partie_id),
			KEY joueur (joueur_id)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'main' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			joueur_id bigint(20) unsigned NOT NULL,
			carte_id bigint(20) unsigned NOT NULL,
			statut varchar(10) NOT NULL DEFAULT 'main',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY partie (partie_id),
			KEY joueur (joueur_id)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'possessions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			joueur_id bigint(20) unsigned NOT NULL,
			titre_id bigint(20) unsigned NOT NULL,
			hypotheque tinyint(1) NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY partie (partie_id)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'journal' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			joueur_id bigint(20) unsigned NOT NULL DEFAULT 0,
			texte varchar(255) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY partie (partie_id)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'cartes' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			titre varchar(190) NOT NULL DEFAULT '',
			texte text,
			titre_de varchar(190) NOT NULL DEFAULT '',
			texte_de text,
			titre_it varchar(190) NOT NULL DEFAULT '',
			texte_it text,
			action varchar(40) NOT NULL DEFAULT '',
			exemplaires int(11) NOT NULL DEFAULT 1,
			actif tinyint(1) NOT NULL DEFAULT 1,
			ordre int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'titres' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nom varchar(190) NOT NULL DEFAULT '',
			groupe varchar(100) NOT NULL DEFAULT '',
			couleur varchar(20) NOT NULL DEFAULT '#8A8F98',
			type varchar(20) NOT NULL DEFAULT 'entreprise',
			prix int(11) NOT NULL DEFAULT 0,
			frais int(11) NOT NULL DEFAULT 0,
			hypotheque int(11) NOT NULL DEFAULT 0,
			bareme varchar(190) NOT NULL DEFAULT '',
			logo varchar(255) NOT NULL DEFAULT '',
			lieu varchar(190) NOT NULL DEFAULT '',
			affichage varchar(10) NOT NULL DEFAULT 'normal',
			actif tinyint(1) NOT NULL DEFAULT 1,
			ordre int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id)
			) $c;"
		);
		// 1.11.0 : « Annuler la dernière action » (états enregistrés avant chaque action).
		dbDelta(
			'CREATE TABLE ' . self::t( 'annuler' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			joueur_id bigint(20) unsigned NOT NULL DEFAULT 0,
			label varchar(190) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			data longtext,
			PRIMARY KEY  (id),
			KEY partie (partie_id)
			) $c;"
		);
		// 1.13.0 : argent estimé (vue du banquier).
		dbDelta(
			'CREATE TABLE ' . self::t( 'compte' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			joueur_id bigint(20) unsigned NOT NULL,
			montant int(11) NOT NULL DEFAULT 0,
			motif varchar(190) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY partie (partie_id)
			) $c;"
		);
		// 1.7.0 : plus de banque de questions dans LogiPoly (tables lp_questions et lp_modules) : tout vient de LogiBanque.
		// Les anciennes tables restent sur les sites existants : LogiBanque les reprend à son installation (fusion avec LogiTour).
		update_option( 'lp_db_version', self::DB_VERSION );
	}

	/**
	 * Données de départ, seulement si les tables sont vides.
	 */
	public static function seed() {
		global $wpdb;
		if ( ! (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'cartes' ) ) ) { // phpcs:ignore
			self::import_cards( self::default_cards() );
		}
		$tt    = self::t( 'titres' );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tt" ); // phpcs:ignore
		// Version 1.0.0 : 13 titres provisoires à 0 $. On les remplace par les vrais titres du plateau, s'ils n'ont pas été modifiés.
		$v1          = array( 'Amazon', 'Brenntag', 'Conforama', 'COOP', 'Hornbach', 'La Poste', 'Planzer', 'TNT', 'Port maritime', 'Dédouanement', 'Terminal pour conteneur', 'Centre courrier', 'Transbordement' );
		$names       = (array) $wpdb->get_col( "SELECT nom FROM $tt" ); // phpcs:ignore
		$placeholder = $count && ! array_diff( $names, $v1 );
		if ( (int) get_option( 'lp_titres_seeded' ) < 2 && ( ! $count || $placeholder ) ) {
			if ( $placeholder ) {
				$wpdb->query( "DELETE FROM $tt" ); // phpcs:ignore
			}
			self::import_titles( self::default_titles() );
		}
		update_option( 'lp_titres_seeded', 2 );
	}

	public static function default_titles() {
		$file = LP_DIR . 'data/titres.json';
		$rows = file_exists( $file ) ? json_decode( file_get_contents( $file ), true ) : array();
		return is_array( $rows ) ? $rows : array();
	}

	public static function default_cards() {
		$file = LP_DIR . 'data/cartes.json';
		$rows = file_exists( $file ) ? json_decode( file_get_contents( $file ), true ) : array();
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Ajoute des cartes Chance (tableaux titre, texte, action, exemplaires).
	 */
	public static function import_cards( $rows ) {
		global $wpdb;
		$t     = self::t( 'cartes' );
		$ordre = (int) $wpdb->get_var( "SELECT MAX(ordre) FROM $t" ); // phpcs:ignore
		$n     = 0;
		foreach ( $rows as $r ) {
			$titre = sanitize_text_field( $r['titre'] ?? '' );
			$texte = sanitize_textarea_field( $r['texte'] ?? '' );
			if ( '' === $titre && '' === $texte ) {
				continue;
			}
			$action = (string) ( $r['action'] ?? '' );
			if ( ! isset( lp_actions()[ $action ] ) ) {
				$action = '';
			}
			$wpdb->insert(
				$t,
				array(
					'titre'       => $titre,
					'texte'       => $texte,
					'titre_de'    => sanitize_text_field( $r['titre_de'] ?? '' ),
					'texte_de'    => sanitize_textarea_field( $r['texte_de'] ?? '' ),
					'titre_it'    => sanitize_text_field( $r['titre_it'] ?? '' ),
					'texte_it'    => sanitize_textarea_field( $r['texte_it'] ?? '' ),
					'action'      => $action,
					'exemplaires' => max( 1, min( 9, (int) ( $r['exemplaires'] ?? 1 ) ) ),
					'actif'       => isset( $r['actif'] ) ? ( (int) $r['actif'] ? 1 : 0 ) : 1,
					'ordre'       => ++$ordre,
				)
			);
			++$n;
		}
		return $n;
	}

	public static function import_titles( $rows ) {
		global $wpdb;
		$t     = self::t( 'titres' );
		$ordre = (int) $wpdb->get_var( "SELECT MAX(ordre) FROM $t" ); // phpcs:ignore
		$n     = 0;
		foreach ( $rows as $r ) {
			$nom = sanitize_text_field( $r['nom'] ?? '' );
			if ( '' === $nom ) {
				continue;
			}
			$wpdb->insert( $t, array_merge( self::clean_title( $r ), array( 'ordre' => ++$ordre ) ) );
			++$n;
		}
		return $n;
	}

	public static function clean_title( $r ) {
		$couleur = sanitize_hex_color( (string) ( $r['couleur'] ?? '' ) );
		$extra   = array();
		// 1.15.0 : lieu et affichage (normal, flou, neutre), seulement s'ils sont donnés (un import CSV ancien les garde).
		if ( isset( $r['lieu'] ) ) {
			$extra['lieu'] = sanitize_text_field( (string) $r['lieu'] );
		}
		if ( isset( $r['affichage'] ) ) {
			$extra['affichage'] = in_array( $r['affichage'], array( 'flou', 'neutre' ), true ) ? $r['affichage'] : 'normal';
		}
		return $extra + array(
			'nom'        => sanitize_text_field( $r['nom'] ?? '' ),
			'groupe'     => sanitize_text_field( $r['groupe'] ?? '' ),
			'couleur'    => $couleur ? $couleur : '#8A8F98',
			'type'       => 'service' === ( $r['type'] ?? '' ) ? 'service' : 'entreprise',
			'prix'       => max( 0, (int) ( $r['prix'] ?? 0 ) ),
			'frais'      => max( 0, (int) ( $r['frais'] ?? 0 ) ),
			'hypotheque' => max( 0, (int) ( $r['hypotheque'] ?? 0 ) ),
			'bareme'     => preg_replace( '/[^0-9,]/', '', str_replace( ';', ',', (string) ( $r['bareme'] ?? '' ) ) ),
			'logo'       => self::clean_logo( (string) ( $r['logo'] ?? '' ) ),
			'actif'      => isset( $r['actif'] ) ? ( (int) $r['actif'] ? 1 : 0 ) : 1,
		);
	}

	/**
	 * Logo d'un titre : icône livrée avec l'extension (services/…png) ou adresse d'une image.
	 */
	public static function clean_logo( $v ) {
		$v = trim( $v );
		if ( preg_match( '#^services/[a-z0-9-]+\.png$#', $v ) ) {
			return $v;
		}
		return preg_match( '#^https?://#i', $v ) ? esc_url_raw( $v ) : '';
	}

	/**
	 * Logos téléversés dans la Médiathèque : une image nommée comme l'entreprise (migros.png, getaz-miauton.jpg…)
	 * devient le logo du titre qui n'en a pas encore. Appelé à chaque téléversement d'image et, au plus toutes
	 * les 10 minutes, dans l'administration et par la route logos.
	 *
	 * @return int Nombre de logos associés.
	 */
	public static function link_media_logos( $force = false ) {
		global $wpdb;
		if ( ! $force && get_transient( 'lp_media_logos' ) ) {
			return 0;
		}
		set_transient( 'lp_media_logos', 1, 10 * MINUTE_IN_SECONDS );
		$need = array();
		foreach ( self::titles( false, true ) as $t ) {
			if ( 'service' !== $t['type'] && '' === (string) $t['logo'] ) {
				$need[ sanitize_title( $t['nom'] ) ] = (int) $t['id'];
			}
		}
		if ( ! $need ) {
			return 0;
		}
		$rows = (array) $wpdb->get_results( "SELECT p.ID, m.meta_value AS f FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment' AND p.post_mime_type IN ('image/png','image/jpeg','image/webp','image/svg+xml') ORDER BY p.ID", ARRAY_A ); // phpcs:ignore
		$map  = array();
		foreach ( $rows as $r ) {
			$base = sanitize_title( remove_accents( pathinfo( (string) $r['f'], PATHINFO_FILENAME ) ) );
			$base = preg_replace( '/-(scaled|logo|\d{1,2})$/', '', $base );
			$base = preg_replace( '/^logo-/', '', $base );
			$map[ $base ] = (int) $r['ID']; // le plus récent l'emporte
		}
		$n = 0;
		foreach ( $need as $slug => $id ) {
			if ( isset( $map[ $slug ] ) ) {
				$url = wp_get_attachment_url( $map[ $slug ] );
				if ( $url ) {
					$wpdb->update( self::t( 'titres' ), array( 'logo' => esc_url_raw( $url ) ), array( 'id' => $id ) );
					++$n;
				}
			}
		}
		return $n;
	}

	public static function logo_url( $v ) {
		if ( '' === (string) $v ) {
			return '';
		}
		return 0 === strpos( $v, 'services/' ) ? LP_URL . 'assets/' . $v : $v;
	}

	public static function cards( $active_only = false ) {
		global $wpdb;
		$where = $active_only ? 'WHERE actif = 1' : '';
		return (array) $wpdb->get_results( 'SELECT * FROM ' . self::t( 'cartes' ) . " $where ORDER BY ordre, id", ARRAY_A ); // phpcs:ignore
	}

	public static function titles( $active_only = false, $raw = false ) {
		global $wpdb;
		$where = $active_only ? 'WHERE actif = 1' : '';
		$rows  = (array) $wpdb->get_results( 'SELECT * FROM ' . self::t( 'titres' ) . " $where ORDER BY ordre, id", ARRAY_A ); // phpcs:ignore
		return $raw ? $rows : array_map( array( __CLASS__, 'mask' ), $rows );
	}

	/* ---------- 1.15.0 (alpEDIA 0.11.0) · Entreprises partenaires : nom, lieu, logo, affichage normal, flouté ou nom neutre ---------- */

	/** Toutes les entreprises floutées d'un coup (Titres de propriété › « Flouter toutes les entreprises »). */
	public static function flou_tout() {
		return (bool) get_option( 'lp_flou_tout', false );
	}

	/** Affichage d'un titre : normal, flou ou neutre. Les services restent toujours visibles. */
	public static function affichage( $t ) {
		if ( 'service' === ( $t['type'] ?? '' ) ) {
			return 'normal';
		}
		if ( self::flou_tout() ) {
			return 'flou';
		}
		$a = (string) ( $t['affichage'] ?? 'normal' );
		return in_array( $a, array( 'flou', 'neutre' ), true ) ? $a : 'normal';
	}

	/** On cache les vrais noms partout sauf dans l'administration de WordPress (appli, beamer, PDF, pages publiques). */
	public static function masking() {
		return ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! is_admin() || wp_doing_ajax();
	}

	/** « Entreprise A · Groupe bleu » : lettre d'après l'ordre des entreprises du groupe. */
	public static function neutral_name( $t ) {
		static $idx = null;
		if ( null === $idx ) {
			$idx = array();
			$n   = array();
			foreach ( self::titles( false, true ) as $x ) {
				if ( 'service' === $x['type'] ) {
					continue;
				}
				$g                   = (string) $x['groupe'];
				$n[ $g ]             = ( $n[ $g ] ?? 0 ) + 1;
				$idx[ $x['nom'] ] = chr( 64 + min( 26, $n[ $g ] ) );
			}
		}
		$l = $idx[ $t['nom'] ?? '' ] ?? '';
		return trim( LP_I18N::t( 'Entreprise' ) . ' ' . $l ) . ( ! empty( $t['groupe'] ) ? ' · ' . LP_I18N::t( (string) $t['groupe'] ) : '' );
	}

	/**
	 * Faux nom de même longueur (lettres tirées au hasard, toujours les mêmes pour une entreprise), affiché flou.
	 * Le vrai nom ne quitte jamais le serveur : un flou en CSS sur le vrai nom se lirait dans le code de la page.
	 */
	public static function brouille( $txt ) {
		$txt = (string) $txt;
		if ( '' === $txt ) {
			return '';
		}
		mt_srand( crc32( 'lp' . $txt ) );
		$voy = 'aeiou';
		$con = 'bcdfghklmnprstvz';
		$out = '';
		$n   = 0;
		foreach ( preg_split( '//u', $txt, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
			if ( preg_match( '/\p{L}|\d/u', $ch ) ) {
				$l    = ( $n % 2 ) ? $voy[ mt_rand( 0, 4 ) ] : $con[ mt_rand( 0, 15 ) ];
				$out .= ( mb_strtoupper( $ch ) === $ch && mb_strtolower( $ch ) !== $ch ) ? strtoupper( $l ) : $l;
				++$n;
			} else {
				$out .= $ch;
				$n    = 0;
			}
		}
		mt_srand();
		return $out;
	}

	/** Titre tel que les joueurs le voient (nom neutre et pas de logo pour une entreprise floutée ou masquée). */
	public static function mask( $t ) {
		if ( ! is_array( $t ) || ! isset( $t['nom'] ) ) {
			return $t;
		}
		$a = self::affichage( $t );
		if ( 'normal' === $a || ! self::masking() ) {
			return $t;
		}
		$real         = (string) $t['nom'];
		$t['nom']     = self::neutral_name( $t );
		$t['logo']    = '';
		$t['lieu']    = '';
		$t['neutre']  = true;
		$t['flou']    = 'flou' === $a;
		$t['flou_nom'] = 'flou' === $a ? self::brouille( $real ) : '';
		return $t;
	}

	/**
	 * Plateau actif par code.
	 */
	public static function title( $id, $raw = false ) {
		global $wpdb;
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'titres' ) . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore
		return $raw ? $t : self::mask( $t );
	}

	public static function partie_by_code( $code ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'parties' ) . ' WHERE code = %s ORDER BY id DESC LIMIT 1', $code ), ARRAY_A ); // phpcs:ignore
		return self::check( $row );
	}

	public static function partie( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'parties' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return self::check( $row );
	}

	private static function check( $row ) {
		if ( ! $row ) {
			return null;
		}
		if ( 'active' !== $row['statut'] ) {
			$row['expired'] = true;
		} elseif ( strtotime( $row['expires'] . ' UTC' ) < time() ) {
			// 1.11.0 : à la fin du temps, on finit le tour de table en cours (au plus 2 h de plus).
			if ( ! lp_sans_fin( $row['expires'] ) && strtotime( $row['expires'] . ' UTC' ) > time() - 2 * HOUR_IN_SECONDS && ! LP_Game::round_done( (int) $row['id'] ) ) {
				$row['dernier_tour'] = true;
			} else {
				$row['expired'] = true;
			}
		}
		return $row;
	}

	public static function log( $partie_id, $joueur_id, $texte ) {
		global $wpdb;
		$wpdb->insert(
			self::t( 'journal' ),
			array(
				'partie_id' => (int) $partie_id,
				'joueur_id' => (int) $joueur_id,
				'texte'     => mb_substr( $texte, 0, 255 ),
				'created'   => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}
}
