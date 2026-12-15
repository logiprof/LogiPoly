<?php
/**
 * Page de l'appli : /logipoly/ (ou ?lp_app=1), servie sans le thème du site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Front {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'render' ), 0 );
	}

	public static function rewrite() {
		add_rewrite_rule( '^logipoly/?$', 'index.php?lp_app=1', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'lp_app';
		return $vars;
	}

	public static function url( $code = '' ) {
		$base = get_option( 'permalink_structure' ) ? home_url( '/logipoly/' ) : add_query_arg( 'lp_app', '1', home_url( '/' ) );
		return $code ? add_query_arg( 'code', $code, $base ) : $base;
	}

	public static function render() {
		if ( ! get_query_var( 'lp_app' ) && empty( $_GET['lp_app'] ) ) { // phpcs:ignore
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // extensions de cache (FlyingPress, WP Rocket…) : ne pas garder l'appli en cache
		}
		$code = isset( $_GET['code'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', wp_unslash( $_GET['code'] ) ) ) : ''; // phpcs:ignore
		/** Un plateau joué ailleurs (ex. e-logiPOLY) : adresse de son appli, ou vide. */
		$to = $code ? (string) apply_filters( 'logipoly_app_redirect', '', $code ) : '';
		if ( $to ) {
			wp_safe_redirect( $to );
			exit;
		}
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=utf-8' );
		// Langue : choisie dans l'appli (?lang=), sinon celle de la partie du QR code, sinon le français.
		$lang = isset( $_GET['lang'] ) ? LP_I18N::clean( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore
		if ( '' === $lang ) {
			$pp   = $code ? LP_DB::partie_by_code( $code ) : null;
			$lang = $pp ? LP_I18N::of( $pp ) : 'fr';
		}
		$cfg = array(
			'rest'  => esc_url_raw( rest_url( LP_REST::NS ) ),
			'v'     => LP_VERSION,
			'lang'  => $lang,
			'code'  => isset( $_GET['code'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', wp_unslash( $_GET['code'] ) ) ) : '', // phpcs:ignore
			'logo'  => LP_URL . 'assets/logo-sombre.svg',
			'livret' => LP_URL . 'assets/logipoly-regles-du-jeu.pdf',
		);
		$v = LP_VERSION;
		?><!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#23272D">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title>LogiPoly</title>
<link rel="icon" href="<?php echo esc_url( LP_URL . 'assets/icone.png' ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( LP_URL . 'assets/icone-180.png' ); ?>">
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( LP_URL . 'assets/icone.svg' ); ?>">
<link rel="preload" href="<?php echo esc_url( LP_URL . 'assets/fonts/ArchivoExpanded-ExtraBold.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo esc_url( LP_URL . 'assets/app.css?v=' . $v ); ?>">
</head>
<body>
<div id="lp-app" aria-live="polite"><div class="lp-boot"><img src="<?php echo esc_url( LP_URL . 'assets/logo-sombre.svg' ); ?>" alt="LogiPoly" width="180"><span class="lp-spin" aria-hidden="true"></span></div></div>
<script>window.LP_CFG = <?php echo wp_json_encode( $cfg ); ?>;window.LP_I18N = <?php echo wp_json_encode( LP_I18N::app( $lang ), JSON_UNESCAPED_UNICODE ); ?>;</script>
<script src="<?php echo esc_url( LP_URL . 'assets/app.js?v=' . $v ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}
}
