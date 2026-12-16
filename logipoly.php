<?php
/**
 * Plugin Name: LogiPoly – cartes numériques
 * Description: Les cartes du jeu de plateau LogiPOLY sur smartphone : cartes Question tirées de la banque commune LogiQ selon les modules de la partie, en français, allemand ou italien, cartes Chance modifiables, codes à activer, quarantaine et titres de propriété. Jusqu'à 6 joueurs par plateau, un QR code par plateau.
 * Version: 1.15.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: LogiProf – Fontes Carlos
 * Text Domain: logipoly
 * Plugin URI: https://github.com/logiprof/LogiPoly
 * Update URI: https://github.com/logiprof/LogiPoly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LP_VERSION', '1.15.0' );
define( 'LP_FILE', __FILE__ );
define( 'LP_DIR', plugin_dir_path( __FILE__ ) );
define( 'LP_URL', plugin_dir_url( __FILE__ ) );

require_once LP_DIR . 'includes/class-lp-updater.php';
require_once LP_DIR . 'includes/class-lp-db.php';
require_once LP_DIR . 'includes/class-lp-i18n.php';
require_once LP_DIR . 'includes/class-lp-bank.php';
require_once LP_DIR . 'includes/class-lp-game.php';
require_once LP_DIR . 'includes/class-lp-draw.php';
require_once LP_DIR . 'includes/class-lp-board.php';
require_once LP_DIR . 'includes/class-lp-moves.php';
require_once LP_DIR . 'includes/class-lp-undo.php';
require_once LP_DIR . 'includes/class-lp-compte.php';
require_once LP_DIR . 'includes/class-lp-pdf.php';
require_once LP_DIR . 'includes/class-lp-rest.php';
require_once LP_DIR . 'includes/class-lp-front.php';
require_once LP_DIR . 'includes/class-lp-admin.php';
require_once LP_DIR . 'includes/class-lp-shortcode.php';

new LP_Updater( LP_FILE, LP_VERSION );

register_activation_hook( __FILE__, array( 'LP_DB', 'activate' ) );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

add_action( 'plugins_loaded', array( 'LP_DB', 'maybe_upgrade' ) );
add_action( 'rest_api_init', array( 'LP_REST', 'routes' ) );
LP_Front::init();
LP_Shortcode::init();
if ( is_admin() ) {
	LP_Admin::init();
}

/**
 * Réglages avec valeurs par défaut.
 */
/**
 * Administrateur du site : voit toutes les parties.
 */
function lp_is_admin( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	return $user && $user->exists() && ( in_array( 'administrator', (array) $user->roles, true ) || is_super_admin( $user->ID ) );
}

/**
 * Enseignant (rôle choisi dans les réglages, comme pour LogiTour), ou personne qui gère LogiPoly dans l'administration.
 */
function lp_is_teacher( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	return lp_is_admin( $user ) || user_can( $user, lp_settings()['capability'] ) || (bool) array_intersect( (array) $user->roles, (array) lp_settings()['roles'] );
}

add_filter(
	'user_has_cap',
	function ( $allcaps, $caps, $args, $user ) {
		if ( in_array( 'logipoly_teacher', (array) $caps, true ) ) {
			static $busy = false;
			if ( ! $busy ) {
				$busy                        = true;
				$allcaps['logipoly_teacher'] = lp_is_teacher( $user );
				$busy                        = false;
			}
		}
		return $allcaps;
	},
	10,
	4
);

/** Durée maximale d'une partie limitée : 6 jours. */
define( 'LP_MAX_H', 144 );

/** Date de fin d'une partie sans limite de durée (0 heure = illimitée). */
define( 'LP_SANS_FIN', '2099-12-31 23:59:59' );

/**
 * Durées proposées à la création d'une partie (heures => libellé). 0 = illimitée.
 */
function lp_durees() {
	return array( 0 => 'Illimitée', 2 => '2 heures', 4 => '4 heures', 24 => '1 jour', 48 => '2 jours', 72 => '3 jours', 96 => '4 jours', 120 => '5 jours', 144 => '6 jours (maximum)' );
}

/** Borne une durée en heures : 0 (illimitée) ou de 1 à 144. */
function lp_duree_h( $h ) {
	$h = (int) $h;
	return $h <= 0 ? 0 : min( LP_MAX_H, $h );
}

/** Date de fin (GMT) d'une partie créée à $created (timestamp) pour $h heures. */
function lp_expires_at( $created, $h ) {
	$h = lp_duree_h( $h );
	return $h ? gmdate( 'Y-m-d H:i:s', $created + 3600 * $h ) : LP_SANS_FIN;
}

/** Vrai si la partie n'a pas de limite de durée. */
function lp_sans_fin( $expires ) {
	return (int) substr( (string) $expires, 0, 4 ) >= 2099;
}

function lp_settings() {
	$defaults = array(
		'chrono'          => 60,
		'chrono_long'     => 120,
		'expire_h'        => 0,
		'quarantaine_max' => 3,
		'quarantaine_prix' => 200,
		'frais_dossier'   => 50,
		'rate_per_min'    => 150,
		'capability'      => 'edit_others_posts',
		// Rôles qui ont accès à l'espace enseignant [logipoly_enseignant] (les administrateurs y ont toujours accès).
		'roles'           => array( 'um_enseignant-logistique' ),
	);
	$saved = get_option( 'lp_settings', array() );
	$s     = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	$s['expire_h'] = lp_duree_h( $s['expire_h'] );
	return $s;
}

/**
 * Couleurs des 6 pions.
 */
function lp_couleurs() {
	return array(
		'rouge'  => array( 'label' => 'Rouge', 'hex' => '#D64545' ),
		'bleu'   => array( 'label' => 'Bleu', 'hex' => '#2F6FD6' ),
		'vert'   => array( 'label' => 'Vert', 'hex' => '#2E9E5B' ),
		'jaune'  => array( 'label' => 'Jaune', 'hex' => '#E0B000' ),
		'violet' => array( 'label' => 'Violet', 'hex' => '#8A4DD0' ),
		'noir'   => array( 'label' => 'Noir', 'hex' => '#3A3F47' ),
	);
}

/**
 * Actions automatiques possibles d'une carte Chance.
 * Les actions « code… » gardent la carte dans la main du joueur.
 */
function lp_actions() {
	return array(
		''                        => array( 'label' => 'Aucune : on applique la consigne à la table', 'type' => 'immediate' ),
		'sauter_voisins'          => array( 'label' => 'Les deux voisins passent leur prochain tour', 'type' => 'immediate' ),
		'black_friday'            => array( 'label' => 'Bandeau Black Friday jusqu\'au prochain tour du joueur', 'type' => 'immediate' ),
		'flux_tendu'              => array( 'label' => 'Prochaine question du joueur : chrono de 30 s', 'type' => 'immediate' ),
		'quarantaine'             => array( 'label' => 'Le joueur va en quarantaine', 'type' => 'quarantaine' ),
		'questions_1'             => array( 'label' => 'Tire 1 question', 'type' => 'question' ),
		'questions_2'             => array( 'label' => 'Tire 2 questions', 'type' => 'question' ),
		'questions_tous'          => array( 'label' => 'Tire 1 question pour chaque joueur', 'type' => 'question' ),
		'code'                    => array( 'label' => 'Code à activer (rappel de la consigne)', 'type' => 'code' ),
		'code_promo'              => array( 'label' => 'Code à activer : code promo sur la prochaine question', 'type' => 'code' ),
		'code_heures_sup'         => array( 'label' => 'Code à activer : chrono doublé sur la prochaine question', 'type' => 'code' ),
		'code_autre_question'     => array( 'label' => 'Code à activer : remplacer la question en cours', 'type' => 'code' ),
		'code_seconde_chance'     => array( 'label' => 'Code à activer : nouvelle question après une erreur', 'type' => 'code' ),
		'code_sortie_quarantaine' => array( 'label' => 'Code à activer : sortir de quarantaine', 'type' => 'code' ),
	);
}

function lp_card_type( $action ) {
	$a = lp_actions();
	return $a[ (string) $action ]['type'] ?? 'immediate';
}

/**
 * La banque de questions (LogiQ) est-elle active et contient-elle des questions ?
 */
function lp_bank_ok() {
	return LP_Bank::count() > 0;
}
