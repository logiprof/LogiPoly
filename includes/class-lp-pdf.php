<?php
/**
 * PDF des questions vues pendant une partie (fin de partie).
 *
 * Un fichier par plateau, créé d'office quand la partie se termine, rangé dans
 * uploads/logipoly-bilans/ sous un nom imprévisible. L'enseignant peut aussi le
 * produire à la demande depuis l'administration, pour un plateau ou pour tous.
 * Mise en page selon la charte logiPOLY : Archivo Expanded pour les titres,
 * Inter pour le texte, bande des sept groupes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Pdf {

	const DIR = 'logipoly-bilans';

	private static $groups = array( '#591139', '#24BAED', '#E93B7A', '#F17F27', '#E73C2A', '#FEE906', '#08A45A' );

	/* ------------------------------------------------------------ Données */

	/**
	 * Questions tirées sur un plateau (sans les tirages annulés), dans l'ordre
	 * de leur première apparition.
	 */
	public static function questions( $partie_id ) {
		global $wpdb;
		$tt   = LP_DB::t( 'tirages' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT item_id, MIN(id) AS first, COUNT(*) AS vues, SUM(verdict = 'faux') AS ratees FROM $tt WHERE partie_id = %d AND type = 'question' AND verdict <> 'annule' GROUP BY item_id ORDER BY first", $partie_id ), ARRAY_A ); // phpcs:ignore
		return $rows;
	}

	/**
	 * Classement d'un plateau : fortune = argent + prix d'achat des titres.
	 * logiPOLY : l'argent (billets) est saisi par le banquier à la fin ; tant qu'il manque, pas de rang.
	 * e-logiPOLY fournit son propre classement (filtre logipoly_classement).
	 *
	 * @return array { complet: bool, joueurs: [ { id, prenom, couleur, argent|null, titres, fortune|null, justes, vues, rang } ] }
	 */
	public static function ranking( $p ) {
		global $wpdb;
		$pid  = (int) $p['id'];
		$js   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'joueurs' ) . ' WHERE partie_id = %d ORDER BY ordre, id', $pid ), ARRAY_A ); // phpcs:ignore
		$tit  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT o.joueur_id, SUM(t.prix) AS v, COUNT(*) AS n FROM ' . LP_DB::t( 'possessions' ) . ' o JOIN ' . LP_DB::t( 'titres' ) . ' t ON t.id = o.titre_id WHERE o.partie_id = %d GROUP BY o.joueur_id', $pid ), OBJECT_K ); // phpcs:ignore
		$qs   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT joueur_id, SUM(verdict = 'juste') AS j, COUNT(*) AS n FROM " . LP_DB::t( 'tirages' ) . " WHERE partie_id = %d AND type = 'question' AND verdict IN ('juste','faux') GROUP BY joueur_id", $pid ), OBJECT_K ); // phpcs:ignore
		$cols = function_exists( 'lp_couleurs' ) ? lp_couleurs() : array();
		$est  = class_exists( 'LP_Compte' ) ? LP_Compte::soldes( $pid ) : array();
		$out  = array();
		$full = (bool) $js;
		foreach ( $js as $j ) {
			$id    = (int) $j['id'];
			$titres = isset( $tit[ $id ] ) ? (int) $tit[ $id ]->v : 0;
			$argent = null === $j['argent'] || '' === $j['argent'] ? null : (int) $j['argent'];
			if ( null === $argent ) {
				$full = false;
			}
			$out[] = array(
				'id'      => $id,
				'prenom'  => $j['prenom'],
				'couleur' => $cols[ $j['couleur'] ]['hex'] ?? '#8A8F98',
				'argent'  => $argent,
				'titres'  => $titres,
				'nb_titres' => isset( $tit[ $id ] ) ? (int) $tit[ $id ]->n : 0,
				'fortune' => null === $argent ? null : $argent + $titres,
				'estime'  => class_exists( 'LP_Compte' ) ? ( $est[ $id ] ?? null ) : null,
				'justes'  => isset( $qs[ $id ] ) ? (int) $qs[ $id ]->j : 0,
				'vues'    => isset( $qs[ $id ] ) ? (int) $qs[ $id ]->n : 0,
			);
		}
		$r = apply_filters( 'logipoly_classement', array( 'complet' => $full, 'joueurs' => $out ), $p );
		if ( ! empty( $r['complet'] ) ) {
			usort(
				$r['joueurs'],
				function ( $a, $b ) {
					return array( ! empty( $a['elim'] ), -(int) $a['fortune'], -(int) $a['justes'] ) <=> array( ! empty( $b['elim'] ), -(int) $b['fortune'], -(int) $b['justes'] );
				}
			);
			$prev = null;
			foreach ( $r['joueurs'] as $k => &$x ) {
				$key      = ( ! empty( $x['elim'] ) ? 'e' : '' ) . (int) $x['fortune'] . '/' . (int) $x['justes'];
				$x['rang'] = ( null !== $prev && $prev[0] === $key ) ? $prev[1] : $k + 1;
				$prev     = array( $key, $x['rang'] );
			}
			unset( $x );
		}
		return $r;
	}

	/**
	 * Oublie le PDF d'un plateau : il sera recréé (avec le nouveau classement) à la prochaine demande.
	 */
	public static function reset( $p ) {
		global $wpdb;
		list( $dir ) = self::upload_dir();
		$name        = (string) ( $p['pdf'] ?? '' );
		if ( $name && file_exists( $dir . '/' . $name ) ) {
			wp_delete_file( $dir . '/' . $name );
		}
		$wpdb->update( LP_DB::t( 'parties' ), array( 'pdf' => '' ), array( 'id' => (int) $p['id'] ) );
	}

	/* ------------------------------------------------------------ Fichier */

	private static function upload_dir() {
		$u = wp_upload_dir();
		return array( trailingslashit( $u['basedir'] ) . self::DIR, trailingslashit( $u['baseurl'] ) . self::DIR );
	}

	/**
	 * URL du PDF d'un plateau ; le crée s'il n'existe pas encore.
	 */
	public static function file_url( $p ) {
		global $wpdb;
		list( $dir, $url ) = self::upload_dir();
		$name = (string) ( $p['pdf'] ?? '' );
		if ( $name && file_exists( $dir . '/' . $name ) ) {
			return $url . '/' . $name;
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
		}
		$name = sanitize_file_name( 'logipoly-' . $p['code'] . '-plateau-' . (int) $p['table_no'] . '-' . wp_generate_password( 12, false, false ) . '.pdf' );
		$pdf  = self::build( array( $p ) );
		if ( ! $pdf ) {
			return '';
		}
		$pdf->Output( 'F', $dir . '/' . $name );
		$wpdb->update( LP_DB::t( 'parties' ), array( 'pdf' => $name ), array( 'id' => (int) $p['id'] ) );
		return $url . '/' . $name;
	}

	/**
	 * Envoie un PDF au navigateur (administration).
	 */
	public static function stream( $parties, $filename ) {
		$pdf = self::build( $parties );
		if ( ! $pdf ) {
			wp_die( 'Impossible de créer le PDF sur ce serveur.' );
		}
		nocache_headers();
		$pdf->Output( 'I', $filename );
		exit;
	}

	/* ------------------------------------------------------ Mise en page */

	private static function load_lib() {
		list( $dir ) = self::upload_dir();
		$cache       = $dir . '/fonts/';
		wp_mkdir_p( $cache . 'unifont' );
		if ( ! defined( 'FPDF_FONTPATH' ) ) {
			define( 'FPDF_FONTPATH', $cache );
		}
		if ( ! defined( '_SYSTEM_TTFONTS' ) ) {
			define( '_SYSTEM_TTFONTS', LP_DIR . 'assets/fonts/pdf/' );
		}
		require_once LP_DIR . 'includes/lib/tfpdf/tfpdf.php';
		require_once LP_DIR . 'includes/lib/tfpdf/ttfonts.php';
		require_once LP_DIR . 'includes/class-lp-pdf-doc.php';
	}

	/**
	 * @param array $parties Plateaux (lignes de wp_lp_parties) à mettre dans le même PDF.
	 */
	public static function build( $parties ) {
		if ( ! function_exists( 'gzcompress' ) ) {
			return null;
		}
		self::load_lib();
		$doc = new LP_Pdf_Doc( 'P', 'mm', 'A4' );
		$doc->setup();
		foreach ( $parties as $p ) {
			self::section( $doc, $p );
		}
		return $doc;
	}

	private static function section( LP_Pdf_Doc $doc, $p ) {
		$rows = self::questions( (int) $p['id'] );
		$mods = array_filter( array_map( 'trim', explode( ',', (string) $p['modules'] ) ) );
		$lang          = LP_I18N::of( $p );
		LP_I18N::$lang = $lang; // libellés du PDF dans la langue de la partie
		$doc->footer_text = 'logiPOLY · ' . $p['nom'] . LP_I18N::t( ' · plateau ', $lang ) . (int) $p['table_no'];
		$doc->AddPage();
		$doc->cover(
			LP_I18N::t( 'Questions de la partie', $lang ),
			$p['nom'] . LP_I18N::t( ' · plateau ', $lang ) . (int) $p['table_no'] . ' · code ' . $p['code'],
			self::date_fr( $p['created'] ) . ' · ' . ( $mods ? LP_I18N::t( 'modules ', $lang ) . implode( ', ', $mods ) : LP_I18N::t( 'tous les modules', $lang ) ),
			count( $rows )
		);
		$rk = self::ranking( $p );
		if ( ! empty( $rk['joueurs'] ) ) {
			$doc->ranking( $rk );
			$top = array_values( array_filter( $rk['joueurs'], function ( $x ) { return 1 === (int) ( $x['rang'] ?? 0 ); } ) );
			if ( ! empty( $rk['complet'] ) && $top ) {
				$doc->diploma( $top, $rk, $p['nom'] . LP_I18N::t( ' · plateau ', $lang ) . (int) $p['table_no'], self::date_fr( ! empty( $p['expired'] ) && ! empty( $p['expires'] ) && strtotime( $p['expires'] . ' UTC' ) < time() ? $p['expires'] : gmdate( 'Y-m-d H:i:s' ) ) );
			}
			$doc->AddPage();
		}
		if ( ! $rows ) {
			$doc->para( LP_I18N::t( 'Aucune question n\'a été tirée sur ce plateau.', $lang ), 11, '5A606A' );
			return;
		}
		$n = 0;
		foreach ( $rows as $r ) {
			++$n;
			$id   = (int) $r['item_id'];
			$data = LP_Bank::payload( $id, true, $id, $lang );
			$doc->question( $n, $data, (int) $r['vues'], (int) $r['ratees'], self::local_image( $data['image'] ?? '' ) );
		}
	}

	/**
	 * Chemin local d'une image de la médiathèque (PNG ou JPEG), sinon ''.
	 */
	private static function local_image( $url ) {
		if ( ! $url ) {
			return '';
		}
		$u    = wp_upload_dir();
		$base = trailingslashit( $u['baseurl'] );
		if ( 0 !== strpos( $url, $base ) && 0 !== strpos( set_url_scheme( $url, 'https' ), set_url_scheme( $base, 'https' ) ) ) {
			return '';
		}
		$rel  = substr( set_url_scheme( $url, 'https' ), strlen( set_url_scheme( $base, 'https' ) ) );
		$path = trailingslashit( $u['basedir'] ) . rawurldecode( $rel );
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return ( file_exists( $path ) && in_array( $ext, array( 'png', 'jpg', 'jpeg' ), true ) ) ? $path : '';
	}

	/**
	 * Remplace les caractères absents des polices embarquées.
	 */
	public static function clean( $s ) {
		$s = html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
		$s = strtr(
			$s,
			array(
				'≥' => '>=', '≤' => '<=', '≠' => '≠', '→' => '->', '←' => '<-', '⇒' => '=>', '✓' => 'v', '✔' => 'v', '✗' => 'x', '✘' => 'x',
				'√' => 'racine de ', '∞' => 'infini', '≈' => '~', '∑' => 'somme', '∆' => 'delta', 'Δ' => 'delta', 'π' => 'pi', '²' => '²', '³' => '³',
				"\t" => ' ', "\r" => '',
			)
		);
		$s = str_replace( '≠', '!=', $s );
		$s = preg_replace( '/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $s );
		$s = preg_replace( "/\n{3,}/", "\n\n", $s );
		return trim( preg_replace( '/[ \x{00A0}]{2,}/u', ' ', $s ) );
	}

	public static function date_fr( $gmt ) {
		$m = array( 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' );
		$t = strtotime( get_date_from_gmt( $gmt ) );
		return gmdate( 'j', $t ) . ' ' . $m[ (int) gmdate( 'n', $t ) - 1 ] . ' ' . gmdate( 'Y', $t );
	}

	public static function groups() {
		return self::$groups;
	}
}
