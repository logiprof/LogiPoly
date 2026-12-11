<?php
/**
 * Espace enseignant sur une page du site : [logipoly_enseignant].
 * Comme pour LogiTour : réservé aux enseignants (rôles choisis dans les réglages) et aux
 * administrateurs ; chaque enseignant ne voit et ne gère que ses parties.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Shortcode {

	const TAG = 'logipoly_enseignant';

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'actions' ), 5 );
	}

	private static function on_page() {
		$post = get_post();
		return is_singular() && $post && has_shortcode( (string) $post->post_content, self::TAG );
	}

	/** Adresse de la page, sans les paramètres de l'espace enseignant. */
	private static function base() {
		return remove_query_arg( array( 'lp', 'groupe', 'edit', 'table', 'lp_msg', '_wpnonce' ), get_permalink() );
	}

	public static function assets() {
		if ( ! self::on_page() || ! current_user_can( 'logipoly_teacher' ) ) {
			return;
		}
		wp_enqueue_style( 'lp-admin', LP_URL . 'assets/admin.css', array(), LP_VERSION );
		wp_enqueue_style( 'lp-teacher-front', LP_URL . 'assets/teacher-front.css', array( 'lp-admin' ), LP_VERSION );
	}

	/**
	 * Formulaires et liens d'action envoyés depuis la page : mêmes traitements que dans l'administration.
	 */
	public static function actions() {
		if ( ! self::on_page() || ! is_user_logged_in() || ! current_user_can( 'logipoly_teacher' ) ) {
			return;
		}
		LP_Admin::$front = self::base();
		$lp = sanitize_key( $_GET['lp'] ?? '' ); // phpcs:ignore
		$get = array(
			'fiches'       => 'fiches',
			'pdf'          => 'pdf',
			'export_bilan' => 'export_bilan',
		);
		if ( isset( $get[ $lp ] ) && ! empty( $_GET['_wpnonce'] ) ) { // phpcs:ignore
			call_user_func( array( 'LP_Admin', $get[ $lp ] ) );
			exit;
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['action'] ) ) { // phpcs:ignore
			return;
		}
		$map = array(
			'lp_create_partie' => 'create_partie',
			'lp_update_partie' => 'update_partie',
			'lp_delete_partie' => 'delete_partie',
			'lp_end_partie'    => 'end_partie',
		);
		$a = sanitize_key( wp_unslash( $_POST['action'] ) ); // phpcs:ignore
		if ( isset( $map[ $a ] ) ) {
			call_user_func( array( 'LP_Admin', $map[ $a ] ) );
			exit;
		}
	}

	public static function render() {
		$logo = '<img src="' . esc_url( LP_URL . 'assets/logo-clair.svg' ) . '" alt="logiPOLY" width="180" height="40" style="height:40px;width:auto;display:block;margin:0 0 10px">';
		if ( ! is_user_logged_in() ) {
			return '<div class="lp-gate">' . $logo . '<p><strong>Espace enseignant LogiPoly</strong></p><p>Connectez-vous avec votre compte enseignant pour créer et gérer vos parties.</p><p><a class="lp-gate-btn" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Se connecter</a></p></div>';
		}
		if ( ! current_user_can( 'logipoly_teacher' ) ) {
			return '<div class="lp-gate">' . $logo . '<p><strong>Accès réservé</strong></p><p>Cet espace est réservé aux enseignants de logistique et aux administrateurs.</p></div>';
		}
		LP_Admin::$front = self::base();
		$lp = sanitize_key( $_GET['lp'] ?? 'parties' ); // phpcs:ignore
		ob_start();
		if ( 'nouvelle' === $lp ) {
			LP_Admin::page_new();
		} elseif ( 'guide' === $lp ) {
			LP_Admin::page_guide();
		} else {
			LP_Admin::page_list();
		}
		return ob_get_clean();
	}
}
