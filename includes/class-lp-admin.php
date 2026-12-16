<?php
/**
 * Administration : parties et fiches des plateaux, résultats, cartes Chance, titres de propriété, réglages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice_logitour' ) );
		add_action( 'admin_init', array( 'LP_DB', 'link_media_logos' ) );
		add_action(
			'add_attachment',
			function () {
				LP_DB::link_media_logos( true );
			}
		);
		$posts = array( 'create_partie', 'end_partie', 'fiches', 'export_bilan', 'save_card', 'delete_card', 'import_cards', 'export_cards', 'reset_cards', 'save_title', 'flou', 'delete_title', 'import_titles', 'export_titles', 'import_logos', 'save_settings', 'pdf', 'update_partie', 'delete_partie', 'set_banquier' );
		foreach ( $posts as $a ) {
			add_action( 'admin_post_lp_' . $a, array( __CLASS__, $a ) );
		}
	}

	private static function cap() {
		return lp_settings()['capability'];
	}

	/** Adresse de la page qui porte [logipoly_enseignant] ; vide dans l'administration. */
	public static $front = '';

	const VIEWS = array( 'logipoly' => 'parties', 'logipoly-nouvelle' => 'nouvelle', 'logipoly-guide' => 'guide' );

	/** Lien vers une page de LogiPoly (administration ou espace enseignant). */
	public static function page_url( $page, $args = array() ) {
		// 1.15.1 : e-logiPOLY affiche les mêmes pages dans son menu (Cartes Chance, Banque, Titres, Réglages) et garde ses adresses.
		$page = (string) apply_filters( 'logipoly_admin_page', $page );
		if ( self::$front ) {
			return add_query_arg( array_merge( array( 'lp' => self::VIEWS[ $page ] ?? 'parties' ), $args ), self::$front );
		}
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/** Cible des formulaires. */
	public static function post_url() {
		return self::$front ? self::$front : admin_url( 'admin-post.php' );
	}

	/** Lien d'action signé (fiches, pdf, export_bilan). */
	public static function action_url( $action, $args = array() ) {
		if ( self::$front ) {
			return wp_nonce_url( add_query_arg( array_merge( array( 'lp' => $action ), $args ), self::$front ), 'lp_' . $action );
		}
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'lp_' . $action ), $args ), admin_url( 'admin-post.php' ) ), 'lp_' . $action );
	}

	/** L'utilisateur peut-il gérer cette partie ? (son auteur, ou un administrateur) */
	public static function can_manage( $groupe ) {
		global $wpdb;
		if ( lp_is_admin() ) {
			return true;
		}
		$auteur = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(auteur) FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s', $groupe ) ); // phpcs:ignore
		return $auteur && get_current_user_id() === $auteur;
	}

	private static function guard( $groupe ) {
		if ( ! self::can_manage( $groupe ) ) {
			wp_die( 'Cette partie appartient à un autre enseignant.', 'LogiPoly', array( 'response' => 403 ) );
		}
	}

	public static function menu() {
		$cap = self::cap();
		add_menu_page( 'LogiPoly', 'LogiPoly', $cap, 'logipoly', array( __CLASS__, 'page_list' ), 'dashicons-money-alt', 32 );
		add_submenu_page( 'logipoly', 'Mes parties', 'Mes parties', $cap, 'logipoly', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'logipoly', 'Nouvelle partie', 'Nouvelle partie', $cap, 'logipoly-nouvelle', array( __CLASS__, 'page_new' ) );
		add_submenu_page( 'logipoly', 'Cartes Chance', 'Cartes Chance', $cap, 'logipoly-cartes', array( __CLASS__, 'page_cards' ) );
		add_submenu_page( 'logipoly', 'Banque de questions', 'Banque de questions', $cap, 'logipoly-banque', array( __CLASS__, 'page_bank' ) );
		add_submenu_page( 'logipoly', 'Titres de propriété', 'Titres de propriété', $cap, 'logipoly-titres', array( __CLASS__, 'page_titles' ) );
		add_submenu_page( 'logipoly', 'Guide de l’enseignant', 'Guide de l’enseignant', $cap, 'logipoly-guide', array( __CLASS__, 'page_guide' ) );
		add_submenu_page( 'logipoly', 'Réglages', 'Réglages', 'manage_options', 'logipoly-reglages', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'logipoly' ) ) {
			return;
		}
		wp_enqueue_style( 'lp-admin', LP_URL . 'assets/admin.css', array(), LP_VERSION );
	}

	public static function notice_logitour() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'logipoly' ) || lp_bank_ok() || false !== strpos( (string) $screen->id, 'logipoly-banque' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>LogiPoly :</strong> ' . ( LP_Bank::available() ? 'la banque LogiQ ne contient aucune question jouable. <a href="' . esc_url( LP_Bank::admin_url() ) . '">Ouvrir LogiQ</a>' : 'l’extension <strong>LogiQ</strong> (banque de questions commune) n’est pas active : les cartes Question en ont besoin. <a href="' . esc_url( LP_Bank::TELECHARGER ) . '" target="_blank" rel="noopener">Télécharger LogiQ</a> puis installez-la dans Extensions › Ajouter › Téléverser.' ) . '</p></div>';
	}

	private static function check( $action ) {
		if ( ! current_user_can( self::$front ? 'logipoly_teacher' : self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( $action );
	}

	private static function back( $page, $msg, $args = array() ) {
		wp_safe_redirect( self::page_url( $page, array_merge( array( 'lp_msg' => rawurlencode( $msg ) ), $args ) ) );
		exit;
	}

	/** Polices de la charte (assets/fonts) pour les pages imprimables. */
	public static function font_faces() {
		$u = LP_URL . 'assets/fonts/';
		$f = '';
		foreach ( array( 'Light' => 300, 'SemiBold' => 600, 'ExtraBold' => 800 ) as $n => $w ) {
			$f .= '@font-face{font-family:"Archivo Expanded";src:url(' . esc_url( $u . 'ArchivoExpanded-' . $n . '.woff2' ) . ') format("woff2");font-weight:' . $w . '}';
		}
		return $f . '@font-face{font-family:Inter;src:url(' . esc_url( $u . 'Inter-Variable.woff2' ) . ') format("woff2");font-weight:100 900}';
	}

	private static function header( $title, $sub = '' ) {
		echo '<div class="wrap lp-wrap' . ( self::$front ? ' lp-front' : '' ) . '">';
		if ( self::$front ) {
			$cur = sanitize_key( $_GET['lp'] ?? 'parties' ); // phpcs:ignore
			$cur = isset( $_GET['edit'] ) ? 'nouvelle' : $cur; // phpcs:ignore
			echo '<nav class="lp-nav" aria-label="Espace enseignant LogiPoly">';
			foreach ( array( 'logipoly' => 'Mes parties', 'logipoly-nouvelle' => 'Nouvelle partie', 'logipoly-guide' => 'Guide' ) as $pg => $lab ) {
				$v = self::VIEWS[ $pg ];
				echo '<a href="' . esc_url( self::page_url( $pg ) ) . '"' . ( $v === $cur ? ' aria-current="page"' : '' ) . '>' . esc_html( $lab ) . '</a>';
			}
			echo '<a href="' . esc_url( LP_URL . 'assets/logipoly-regles-du-jeu.pdf' ) . '" target="_blank" rel="noopener">Livret de règles</a>';
			echo '<a href="' . esc_url( LP_URL . 'assets/logipoly-manuel-enseignant.pdf' ) . '" target="_blank" rel="noopener">Manuel de l’enseignant</a></nav>';
		}
		echo '<div class="lp-head"><div class="lp-logo"><img src="' . esc_url( LP_URL . 'assets/logo-sombre.svg' ) . '" alt="logiPOLY" width="157" height="35"></div><div><h1>' . esc_html( $title ) . '</h1>';
		if ( $sub ) {
			echo '<p class="lp-sub">' . esc_html( $sub ) . '</p>';
		}
		echo '</div></div><hr class="wp-header-end">';
		if ( ! empty( $_GET['lp_msg'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( wp_unslash( $_GET['lp_msg'] ) ) . '</p></div>'; // phpcs:ignore
		}
	}

	/* =============================================================== Parties */

	public static function page_list() {
		global $wpdb;
		if ( ! empty( $_GET['groupe'] ) ) { // phpcs:ignore
			self::page_groupe( sanitize_key( wp_unslash( $_GET['groupe'] ) ) ); // phpcs:ignore
			return;
		}
		self::header( 'Mes parties', 'Chaque partie a un plateau par table, avec son code de 4 lettres et sa fiche A4 à QR code.' );
		$tp   = LP_DB::t( 'parties' );
		$tt   = LP_DB::t( 'tirages' );
		$tj   = LP_DB::t( 'joueurs' );
		// Les parties sans enseignant (auteur 0, ex. parties en ligne d'e-logiPOLY) ne sont pas listées ici.
		$mine = lp_is_admin() ? ' WHERE auteur > 0' : $wpdb->prepare( ' WHERE auteur = %d', get_current_user_id() );
		$rows = (array) $wpdb->get_results( "SELECT groupe, MIN(nom) AS nom, MIN(modules) AS modules, MIN(created) AS created, MAX(expires) AS expires, COUNT(*) AS tables, MIN(statut) AS statut, MAX(auteur) AS auteur FROM $tp$mine GROUP BY groupe ORDER BY created DESC LIMIT 200", ARRAY_A ); // phpcs:ignore
		echo '<div class="lp-card"><div class="lp-card-head"><h2>Parties</h2><a class="button button-primary lp-yellow" href="' . esc_url( self::page_url( 'logipoly-nouvelle' ) ) . '">Nouvelle partie</a></div>';
		if ( ! $rows ) {
			echo '<p class="lp-muted">Aucune partie pour le moment : créez-en une avec « Nouvelle partie ».</p></div></div>';
			return;
		}
		$in    = "'" . implode( "','", array_map( 'esc_sql', wp_list_pluck( $rows, 'groupe' ) ) ) . "'";
		$stats = $wpdb->get_results( "SELECT p.groupe, SUM(t.verdict='juste') AS j, SUM(t.verdict IN ('juste','faux')) AS q FROM $tp p JOIN $tt t ON t.partie_id = p.id AND t.type = 'question' WHERE p.groupe IN ($in) GROUP BY p.groupe", OBJECT_K ); // phpcs:ignore
		$nbj   = $wpdb->get_results( "SELECT p.groupe, COUNT(j.id) AS n FROM $tp p JOIN $tj j ON j.partie_id = p.id WHERE p.groupe IN ($in) GROUP BY p.groupe", OBJECT_K ); // phpcs:ignore
		echo '<table class="widefat striped lp-table"><thead><tr><th>Partie</th><th>Modules</th><th>Plateaux</th><th>Résultats</th><th>État</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $rows as $g ) {
			$active = 'active' === $g['statut'] && strtotime( $g['expires'] . ' UTC' ) > time();
			$link   = self::page_url( 'logipoly', array( 'groupe' => $g['groupe'] ) );
			$print  = self::action_url( 'fiches', array( 'groupe' => $g['groupe'] ) );
			$mods   = LP_Draw::modules_of( $g );
			$st     = $stats[ $g['groupe'] ] ?? null;
			$q      = (int) ( $st->q ?? 0 );
			$j      = (int) ( $st->j ?? 0 );
			$who = ( lp_is_admin() && (int) $g['auteur'] !== get_current_user_id() ) ? get_userdata( (int) $g['auteur'] ) : null;
			echo '<tr><td><a href="' . esc_url( $link ) . '"><strong>' . esc_html( $g['nom'] ) . '</strong></a>' . apply_filters( 'logipoly_partie_badge', '', $g['groupe'] ) . '<br><span class="lp-muted">' . esc_html( get_date_from_gmt( $g['created'], 'd.m.Y H:i' ) ) . ( $who ? ' · ' . esc_html( $who->display_name ) : '' ) . '</span></td>';
			echo '<td>' . esc_html( $mods ? implode( ', ', array_slice( $mods, 0, 8 ) ) . ( count( $mods ) > 8 ? '…' : '' ) : 'Tous les modules' ) . '</td>';
			echo '<td>' . (int) $g['tables'] . '<br><span class="lp-muted">' . (int) ( $nbj[ $g['groupe'] ]->n ?? 0 ) . ' joueurs</span></td>';
			echo '<td>' . ( $q ? '<strong>' . round( 100 * $j / $q ) . ' %</strong><br><span class="lp-muted">' . $j . ' / ' . $q . ' questions</span>' : '<span class="lp-muted">Pas encore jouée</span>' ) . '</td>';
			echo '<td>' . ( $active ? '<span class="lp-pill lp-ok">En cours</span><br><span class="lp-muted">' . ( lp_sans_fin( $g['expires'] ) ? 'Sans limite' : 'Jusqu’au ' . esc_html( get_date_from_gmt( $g['expires'], 'd.m.Y H:i' ) ) ) . '</span>' : '<span class="lp-pill">Terminée</span>' ) . '</td>';
			echo '<td class="lp-row-actions"><a class="button" href="' . esc_url( $link ) . '">Résultats</a> <a class="button" target="_blank" rel="noopener" href="' . esc_url( $print ) . '">Fiches A4</a> <a class="button" href="' . esc_url( self::page_url( 'logipoly-nouvelle', array( 'edit' => $g['groupe'] ) ) ) . '">Modifier</a> ' . apply_filters( 'logipoly_partie_row_actions', '', $g['groupe'], $active ) . self::delete_button( $g['groupe'], $g['nom'] ) . '</td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	private static function page_groupe( $groupe ) {
		global $wpdb;
		$tp     = LP_DB::t( 'parties' );
		$tt     = LP_DB::t( 'tirages' );
		$tables = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tp WHERE groupe = %s ORDER BY table_no", $groupe ), ARRAY_A ); // phpcs:ignore
		if ( ! $tables || ! self::can_manage( $groupe ) ) {
			self::header( 'Partie introuvable' );
			echo '</div>';
			return;
		}
		$g      = $tables[0];
		$active = 'active' === $g['statut'] && strtotime( $g['expires'] . ' UTC' ) > time();
		self::header( $g['nom'], 'Créée le ' . get_date_from_gmt( $g['created'], 'd.m.Y à H:i' ) . ( $active ? ( lp_sans_fin( $g['expires'] ) ? ' · ouverte, sans limite de durée' : ' · ouverte jusqu’au ' . get_date_from_gmt( $g['expires'], 'd.m.Y à H:i' ) ) : ' · terminée' ) );
		$print = self::action_url( 'fiches', array( 'groupe' => $groupe ) );
		$csv   = self::action_url( 'export_bilan', array( 'groupe' => $groupe ) );
		echo '<div class="lp-actions"><a class="button button-primary lp-yellow" target="_blank" rel="noopener" href="' . esc_url( $print ) . '">Imprimer les fiches A4</a> <a class="button" href="' . esc_url( $csv ) . '">Exporter le bilan (CSV)</a> ';
		if ( $active ) {
			echo '<form method="post" action="' . esc_url( self::post_url() ) . '" style="display:inline">';
			wp_nonce_field( 'lp_end_partie' );
			echo '<input type="hidden" name="action" value="lp_end_partie"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '"><button class="button" name="mode" value="tour" onclick="return confirm(\'Terminer la partie à la fin du tour de table ? Chaque plateau finit son tour de table (même nombre de tours pour chacun), puis reçoit son PDF des questions.\')">Terminer à la fin du tour de table</button> <button class="button" name="mode" value="now" onclick="return confirm(\'Terminer tout de suite ? Les joueurs n’auront peut-être pas joué le même nombre de tours.\') &amp;&amp; confirm(\'Vraiment terminer ? Cette action ne peut pas être annulée.\')">Terminer tout de suite</button></form>';
		}
		echo ' <a class="button" target="_blank" rel="noopener" href="' . esc_url( self::action_url( 'pdf', array( 'groupe' => $groupe ) ) ) . '">PDF des questions (tous les plateaux)</a>';
		echo ' <a class="button" href="' . esc_url( self::page_url( 'logipoly-nouvelle', array( 'edit' => $groupe ) ) ) . '">Modifier</a> ' . self::delete_button( $groupe, $g['nom'] );
		/** Boutons ajoutés par une extension (ex. e-logiPOLY : vue beamer). */
		do_action( 'logipoly_partie_actions', $groupe, $active );
		echo ' <a class="button-link" href="' . esc_url( self::page_url( 'logipoly' ) ) . '">← Toutes les parties</a></div>';

		$mods = LP_Draw::modules_of( $g );
		echo '<p class="lp-muted"><strong>Modules :</strong> ' . esc_html( $mods ? implode( ', ', $mods ) : 'tous les modules de la banque' ) . ' · <strong>Propositions de réponse :</strong> ' . ( isset( $g['qcm'] ) && ! (int) $g['qcm'] ? 'masquées (réponse orale)' : 'affichées, à toucher' ) . '</p>';

		echo '<div class="lp-card"><h2>Plateaux</h2><table class="widefat striped lp-table"><thead><tr><th>Plateau</th><th>Code</th><th>Joueurs</th><th>Banquier</th><th>Questions</th><th>Cartes Chance</th><th>Titres achetés</th><th>PDF</th></tr></thead><tbody>';
		foreach ( $tables as $p ) {
			$st  = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(type='question' AND verdict='juste') AS j, SUM(type='question' AND verdict IN ('juste','faux')) AS q, SUM(type='chance') AS c FROM $tt WHERE partie_id = %d", $p['id'] ), ARRAY_A ); // phpcs:ignore
			$js  = LP_Game::joueurs( $p['id'] );
			$pos = count( LP_Game::possessions( $p ) );
			$names = array();
			$opts  = '';
			$has   = false;
			foreach ( $js as $jj ) {
				$hex     = lp_couleurs()[ $jj['couleur'] ]['hex'] ?? '#888';
				$names[] = '<span class="lp-dot" style="background:' . esc_attr( $hex ) . '"></span>' . esc_html( $jj['prenom'] );
				$has     = $has || (int) $jj['banquier'];
				$opts   .= '<option value="' . (int) $jj['id'] . '"' . selected( (int) $jj['banquier'], 1, false ) . '>' . esc_html( $jj['prenom'] ) . '</option>';
			}
			$bank = '<span class="lp-muted">—</span>';
			$virtual = class_exists( 'ELP_DB' ) && method_exists( 'ELP_DB', 'is_virtual' ) && ELP_DB::is_virtual( (int) $p['id'] );
			if ( $virtual ) {
				$bank = '<span class="lp-muted">l’appli</span>';
			} elseif ( $js && $active && 'active' === $p['statut'] ) {
				$bank = '<form method="post" action="' . esc_url( self::post_url() ) . '" class="lp-bank-form" style="display:flex;gap:4px;align-items:center">' . wp_nonce_field( 'lp_set_banquier', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="lp_set_banquier"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '"><input type="hidden" name="partie" value="' . (int) $p['id'] . '"><select name="joueur" aria-label="Banquier du plateau ' . (int) $p['table_no'] . '">' . ( $has ? '' : '<option value="">Aucun</option>' ) . $opts . '</select><button class="button button-small">Changer</button></form>';
			} elseif ( $has ) {
				foreach ( $js as $jj ) {
					if ( (int) $jj['banquier'] ) {
						$bank = esc_html( $jj['prenom'] );
					}
				}
			}
			echo '<tr><td><strong>Plateau ' . (int) $p['table_no'] . '</strong></td><td><code>' . esc_html( $p['code'] ) . '</code></td><td>' . ( $names ? implode( ' ', $names ) : '<span class="lp-muted">—</span>' ) . '</td><td>' . $bank . '</td><td>' . (int) $st['j'] . ' / ' . (int) $st['q'] . ' justes</td><td>' . (int) $st['c'] . '</td><td>' . (int) $pos . '</td><td><a target="_blank" rel="noopener" href="' . esc_url( self::action_url( 'pdf', array( 'groupe' => $groupe, 'table' => (int) $p['table_no'] ) ) ) . '">Questions</a></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';

		// Questions ratées.
		$ids  = implode( ',', array_map( 'intval', wp_list_pluck( $tables, 'id' ) ) );
		$miss = (array) $wpdb->get_results( "SELECT item_id, SUM(verdict='faux') AS f, COUNT(*) AS n FROM $tt WHERE partie_id IN ($ids) AND type = 'question' AND verdict IN ('juste','faux') GROUP BY item_id HAVING f > 0 ORDER BY f DESC, n DESC LIMIT 20", ARRAY_A ); // phpcs:ignore
		echo '<div class="lp-card"><h2>Questions ratées</h2>';
		if ( ! $miss ) {
			echo '<p class="lp-muted">Aucune mauvaise réponse pour l’instant.</p>';
		} else {
			echo '<table class="widefat striped lp-table"><thead><tr><th>Module</th><th>Question</th><th>Ratée</th></tr></thead><tbody>';
			foreach ( $miss as $m ) {
				$row = LP_Bank::row( (int) $m['item_id'] );
				echo '<tr><td>' . esc_html( $row['module'] ?? '' ) . '</td><td>' . esc_html( $row['titre'] ?? ( '#' . $m['item_id'] ) ) . '</td><td>' . (int) $m['f'] . ' sur ' . (int) $m['n'] . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></div>';
	}

	/**
	 * Bouton « Supprimer » avec double confirmation.
	 */
	private static function delete_button( $groupe, $nom ) {
		$q1 = 'Supprimer la partie « ' . $nom . ' » ? Les plateaux, les joueurs, les résultats et les PDF des questions seront effacés.';
		$q2 = 'Vraiment supprimer ? Cette action ne peut pas être annulée.';
		return '<form method="post" action="' . esc_url( self::post_url() ) . '" style="display:inline">' . wp_nonce_field( 'lp_delete_partie', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="lp_delete_partie"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '"><button class="button lp-danger" onclick="return confirm(' . esc_attr( wp_json_encode( $q1 ) ) . ') &amp;&amp; confirm(' . esc_attr( wp_json_encode( $q2 ) ) . ')">Supprimer</button></form>';
	}

	/** Clé d'orientation d'un module : tc (tronc commun), stockage, distribution… */
	private static function ori_key( $o ) {
		$o = sanitize_title( (string) $o );
		if ( in_array( $o, array( 'tc', 'tronc-commun', 'tronc', 'commun' ), true ) ) {
			return 'tc';
		}
		return $o;
	}

	private static function ori_label( $o ) {
		return 'tc' === $o ? 'Tronc commun' : 'Orientation ' . str_replace( '-', ' ', $o );
	}

	public static function page_new() {
		global $wpdb;
		$edit   = sanitize_key( wp_unslash( $_GET['edit'] ?? '' ) ); // phpcs:ignore
		$tables = $edit ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s ORDER BY table_no', $edit ), ARRAY_A ) : array(); // phpcs:ignore
		$g      = $tables ? $tables[0] : null;
		if ( $edit && ( ! $g || ! self::can_manage( $edit ) ) ) {
			self::header( 'Partie introuvable' );
			echo '</div>';
			return;
		}
		if ( $g ) {
			self::header( 'Modifier la partie', 'Les codes et les fiches A4 restent les mêmes ; les changements valent pour les prochaines cartes tirées.' );
		} else {
			self::header( 'Nouvelle partie', 'Choisissez les modules : les cartes Question sont tirées au hasard dans leurs questions, toutes charges mélangées.' );
		}
		$chosen = $g ? LP_Draw::modules_of( $g ) : array();
		// Seuls les modules qui ont des questions à tirer sont proposés (un module déjà choisi reste visible pour pouvoir le décocher).
		$all    = LP_Bank::modules();
		$mods   = array();
		$vides  = 0;
		foreach ( $all as $m ) {
			if ( (int) $m['n'] || in_array( $m['code'], $chosen, true ) ) {
				$mods[] = $m;
			} else {
				++$vides;
			}
		}
		$qcm    = $g ? ( isset( $g['qcm'] ) ? (int) $g['qcm'] : 1 ) : 1;
		echo '<form method="post" action="' . esc_url( self::post_url() ) . '" class="lp-card lp-form">';
		wp_nonce_field( $g ? 'lp_update_partie' : 'lp_create_partie' );
		echo '<input type="hidden" name="action" value="' . ( $g ? 'lp_update_partie' : 'lp_create_partie' ) . '">';
		if ( $g ) {
			echo '<input type="hidden" name="groupe" value="' . esc_attr( $edit ) . '">';
		}
		echo '<p><label><strong>Nom de la partie</strong><br><input type="text" name="nom" class="regular-text" required placeholder="Ex. 2e année – révision M4" value="' . esc_attr( $g ? $g['nom'] : '' ) . '"></label></p>';
		if ( $g ) {
			$n = count( $tables );
			echo '<p><label><strong>Nombre de plateaux</strong><br><input type="number" name="tables" min="' . (int) $n . '" max="12" value="' . (int) $n . '"></label> <span class="lp-muted">Vous pouvez ajouter des plateaux (nouveaux codes, à imprimer) ; les plateaux existants restent tels quels.</span></p>';
		} else {
			echo '<p><label><strong>Nombre de plateaux</strong><br><input type="number" name="tables" min="1" max="12" value="3"></label> <span class="lp-muted">Un code et une fiche A4 par plateau, 6 joueurs au maximum chacun.</span></p>';
		}
		$langue = $g ? LP_I18N::of( $g ) : 'fr';
		echo '<fieldset style="margin:0 0 1em"><legend><strong>Langue de la partie</strong></legend><p style="margin:.4em 0">';
		foreach ( LP_I18N::LANGS as $k => $l ) {
			echo '<label style="margin-right:1.2em"><input type="radio" name="langue" value="' . esc_attr( $k ) . '"' . checked( $langue, $k, false ) . '> <span lang="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</span></label>';
		}
		echo '</p><p class="lp-muted" style="margin:.4em 0 0">Appli des joueurs, cartes Chance, cartes Question et PDF de fin de partie dans cette langue. Une question pas encore traduite s’affiche en français. Le plateau et le livret imprimés restent en français.</p></fieldset>';
		// 1.11.0 : les joueurs choisissent les dés au début de la partie, une seule fois.
		echo '<fieldset class="lp-des" style="margin:0 0 1em"><legend><strong>Dés</strong></legend>';
		echo '<p style="margin:.4em 0">Au début de la partie, le joueur qui commence (ou le banquier) choisit sur son téléphone : <strong>dés de l’appli</strong> (l’appli sait où est chaque pion, dit quoi faire sur la case et calcule les frais ; le propriétaire répond sur son propre téléphone) ou <strong>vrais dés</strong> (sur la table). Ce choix vaut pour toute la partie.</p>';
		if ( $g ) {
			$choix = array_count_values( array_map( function ( $t ) { return (string) $t['des']; }, $tables ?? array() ) );
			echo '<p class="lp-muted" style="margin:.4em 0 0">Plateaux : ' . esc_html( ( $choix['appli'] ?? 0 ) . ' avec les dés de l’appli, ' . ( $choix['physiques'] ?? 0 ) . ' avec les vrais dés, ' . ( $choix[''] ?? 0 ) . ' pas encore choisi' ) . '.</p>';
		}
		echo '</fieldset>';
		echo '<fieldset style="margin:0 0 1em"><legend><strong>Propositions de réponse (QCM et vrai/faux)</strong></legend>';
		echo '<p style="margin:.4em 0"><label><input type="radio" name="qcm" value="1"' . checked( $qcm, 1, false ) . '> <strong>Afficher</strong> : l’élève touche la proposition de son choix et l’appli dit tout de suite si c’est juste ou faux.</label></p>';
		echo '<p style="margin:.4em 0"><label><input type="radio" name="qcm" value="0"' . checked( $qcm, 0, false ) . '> <strong>Masquer</strong> : l’élève répond de vive voix, sans voir les propositions, puis touche « Voir la réponse » ; la table valide Juste ou Faux.</label></p>';
		echo '<p class="lp-muted" style="margin:.4em 0 0">Les autres questions (réponse courte, texte à trous, remise en ordre) se corrigent toujours avec « Voir la réponse ».</p></fieldset>';
		$def = (int) lp_settings()['expire_h'];
		if ( $g ) {
			$def = 0;
			if ( ! lp_sans_fin( $g['expires'] ) ) {
				$cur = (int) round( ( strtotime( $g['expires'] . ' UTC' ) - strtotime( $g['created'] . ' UTC' ) ) / 3600 );
				$def = 2;
				foreach ( array_keys( lp_durees() ) as $h ) {
					if ( $h && abs( $h - $cur ) < abs( $def - $cur ) ) {
						$def = $h;
					}
				}
			}
		}
		echo '<p><label><strong>Durée de la partie</strong>' . ( $g ? ' <span class="lp-muted">(comptée depuis la création, le ' . esc_html( get_date_from_gmt( $g['created'], 'd.m.Y à H:i' ) ) . ')</span>' : '' ) . '<br><select name="duree">';
		foreach ( lp_durees() as $h => $l ) {
			$label = $h ? ( $g ? $l . ' : jusqu’au ' . get_date_from_gmt( lp_expires_at( strtotime( $g['created'] . ' UTC' ), $h ), 'd.m.Y à H:i' ) : $l ) : 'Illimitée : jusqu’à ce que le banquier ou vous la terminiez';
			echo '<option value="' . (int) $h . '"' . selected( $def, $h, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <span class="lp-muted">Illimitée : la partie reste ouverte d’un cours à l’autre jusqu’à ce que le banquier la termine (ou vous, depuis Mes parties). Avec une durée (6 jours au maximum), elle se termine seule à l’heure prévue. Dans les deux cas, le PDF des questions est créé pour chaque plateau.</span></p>';
		/** Champs ajoutés par une extension (ex. e-logiPOLY : plateau physique ou virtuel). $g : premier plateau de la partie modifiée, ou null. */
		do_action( 'logipoly_partie_form', $g );
		echo '<h2>Modules</h2>';
		if ( ! $mods ) {
			echo '<p class="lp-warn">' . ( LP_Bank::available() ? 'La banque de questions LogiQ est vide' : 'L’extension LogiQ (banque de questions) n’est pas active' ) . ' : ' . ( self::$front || ! current_user_can( 'manage_options' ) ? 'prévenez l’administrateur du site.' : '<a href="' . esc_url( LP_Bank::available() ? LP_Bank::admin_url() : admin_url( 'plugins.php' ) ) . '">voir ici</a>.' ) . '</p>';
		} else {
			echo '<p class="lp-muted">Aucun module coché : toute la banque est utilisée.' . ( $vides ? ' ' . sprintf( '%d module(s) sans question dans LogiQ ne sont pas proposés.', (int) $vides ) : '' ) . '</p>';
			$by   = array();
			$oris = array();
			foreach ( $mods as $m ) {
				$by[ (string) $m['annee'] ][] = $m;
				$o = self::ori_key( $m['orientation'] );
				if ( $o && (int) $m['n'] ) {
					$oris[ $o ] = true;
				}
			}
			ksort( $by );
			uksort(
				$oris,
				function ( $a, $b ) {
					return 'tc' === $a ? -1 : ( 'tc' === $b ? 1 : strcmp( $a, $b ) );
				}
			);
			echo '<div class="lp-quick"><strong>Sélection rapide</strong> ';
			foreach ( array_keys( $oris ) as $o ) {
				echo '<button type="button" class="button lp-sel" data-ori="' . esc_attr( $o ) . '" data-year="">' . esc_html( self::ori_label( $o ) ) . '</button> ';
			}
			echo '<button type="button" class="button lp-sel-none">Tout décocher</button> <span class="lp-muted">Un clic coche le groupe, un second clic le décoche. Les mêmes boutons existent pour chaque année.</span></div>';
			foreach ( $by as $annee => $list ) {
				$label = LP_Bank::year_label( $annee );
				$here  = array();
				foreach ( $list as $m ) {
					$o = self::ori_key( $m['orientation'] );
					if ( $o && (int) $m['n'] ) {
						$here[ $o ] = true;
					}
				}
				$btns = '';
				if ( count( $here ) > 1 ) {
					foreach ( array_keys( $oris ) as $o ) {
						if ( isset( $here[ $o ] ) ) {
							$btns .= ' <button type="button" class="button button-small lp-sel" data-ori="' . esc_attr( $o ) . '" data-year="' . esc_attr( $annee ) . '">' . esc_html( self::ori_label( $o ) ) . '</button>';
						}
					}
				}
				echo '<fieldset class="lp-mods" data-year="' . esc_attr( $annee ) . '"><legend><label><input type="checkbox" class="lp-all"> <strong>' . esc_html( $label ) . '</strong></label>' . $btns . '</legend><div class="lp-mod-grid">'; // phpcs:ignore
				foreach ( $list as $m ) {
					$o   = self::ori_key( $m['orientation'] );
					$tag = ( $o && 'tc' !== $o ) ? ' <span class="lp-ori lp-ori-' . esc_attr( $o ) . '">' . esc_html( ucfirst( $o ) ) . '</span>' : '';
					echo '<label class="lp-mod"><input type="checkbox" name="modules[]" data-ori="' . esc_attr( $o ) . '" value="' . esc_attr( $m['code'] ) . '"' . ( in_array( $m['code'], $chosen, true ) ? ' checked' : '' ) . '> <strong>' . esc_html( $m['code'] ) . '</strong> ' . esc_html( $m['titre'] ) . ' <span class="lp-muted">(' . ( (int) $m['n'] ? (int) $m['n'] : 'plus de question : à décocher' ) . ')</span>' . $tag . '</label>';
				}
				echo '</div></fieldset>';
			}
			echo '<script>(function(){var Q="input[name=\'modules[]\']:not(:disabled)";'
				. 'document.querySelectorAll(".lp-all").forEach(function(c){c.addEventListener("change",function(){c.closest("fieldset").querySelectorAll(Q).forEach(function(x){x.checked=c.checked;});});});'
				. 'document.querySelectorAll(".lp-sel").forEach(function(b){b.addEventListener("click",function(){var y=b.getAttribute("data-year"),o=b.getAttribute("data-ori");var scope=y?document.querySelectorAll(".lp-mods[data-year=\""+y+"\"]"):document.querySelectorAll(".lp-mods");var list=[];scope.forEach(function(f){f.querySelectorAll(Q).forEach(function(x){if(x.getAttribute("data-ori")===o)list.push(x);});});var all=list.length&&list.every(function(x){return x.checked;});list.forEach(function(x){x.checked=!all;});});});'
				. 'var n=document.querySelector(".lp-sel-none");if(n)n.addEventListener("click",function(){document.querySelectorAll(Q).forEach(function(x){x.checked=false;});});'
				. '})();</script>';
		}
		if ( $g && 'terminee' === $g['statut'] ) {
			echo '<p><label><input type="checkbox" name="rouvrir" value="1"> <strong>Rouvrir la partie</strong> <span class="lp-muted">(elle a été terminée ; les joueurs reprennent là où ils en étaient, jusqu’à la fin de la durée choisie)</span></label></p>';
		}
		if ( $g ) {
			echo '<p><button class="button button-primary button-hero lp-yellow">Enregistrer les modifications</button> <a class="button-link" href="' . esc_url( self::page_url( 'logipoly', array( 'groupe' => $edit ) ) ) . '">Annuler</a></p></form></div>';
		} else {
			echo '<p><button class="button button-primary button-hero lp-yellow">Créer la partie</button></p></form></div>';
		}
	}

	private static function new_code() {
		global $wpdb;
		$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
		for ( $k = 0; $k < 50; $k++ ) {
			$code = '';
			for ( $i = 0; $i < 4; $i++ ) {
				$code .= $letters[ random_int( 0, strlen( $letters ) - 1 ) ];
			}
			$used = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'parties' ) . " WHERE code = %s AND statut = 'active' AND expires > %s", $code, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore
			if ( ! $used ) {
				return $code;
			}
		}
		return $code;
	}

	public static function create_partie() {
		global $wpdb;
		self::check( 'lp_create_partie' );
		$nom    = sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) );
		$nom    = $nom ? $nom : 'Partie du ' . wp_date( 'd.m.Y' );
		$tables = max( 1, min( 12, (int) ( $_POST['tables'] ?? 1 ) ) );
		$mods   = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['modules'] ?? array() ) ) ) ) );
		$groupe = strtolower( wp_generate_password( 12, false, false ) );
		$now    = time();
		$hours  = lp_duree_h( $_POST['duree'] ?? lp_settings()['expire_h'] );
		$qcm    = isset( $_POST['qcm'] ) ? ( '0' === (string) $_POST['qcm'] ? 0 : 1 ) : 1;
		$langue = LP_I18N::clean( wp_unslash( $_POST['langue'] ?? 'fr' ) ); // phpcs:ignore
		$des    = ''; // choisi par les joueurs au début de la partie
		for ( $i = 1; $i <= $tables; $i++ ) {
			$wpdb->insert(
				LP_DB::t( 'parties' ),
				array(
					'groupe'   => $groupe,
					'code'     => self::new_code(),
					'nom'      => mb_substr( $nom, 0, 190 ),
					'modules'  => implode( ',', $mods ),
					'table_no' => $i,
					'auteur'   => get_current_user_id(),
					'created'  => gmdate( 'Y-m-d H:i:s', $now ),
					'expires'  => lp_expires_at( $now, $hours ),
					'qcm'      => $qcm,
					'langue'   => $langue,
					'des'      => $des,
					'statut'   => 'active',
				)
			);
		}
		/** Partie créée ou modifiée : ses plateaux sont dans la table parties (groupe). */
		do_action( 'logipoly_partie_saved', $groupe, true );
		self::back( 'logipoly', 'Partie créée : imprimez les fiches A4 et posez-en une sur chaque plateau.', array( 'groupe' => $groupe ) );
	}

	public static function update_partie() {
		global $wpdb;
		self::check( 'lp_update_partie' );
		$g      = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		self::guard( $g );
		$tp     = LP_DB::t( 'parties' );
		$tables = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tp WHERE groupe = %s ORDER BY table_no", $g ), ARRAY_A ); // phpcs:ignore
		if ( ! $tables ) {
			wp_die( 'Partie introuvable.' );
		}
		$first   = $tables[0];
		$nom     = sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) );
		$nom     = mb_substr( $nom ? $nom : $first['nom'], 0, 190 );
		$mods    = implode( ',', array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['modules'] ?? array() ) ) ) ) ) );
		$qcm     = '0' === (string) ( $_POST['qcm'] ?? '1' ) ? 0 : 1;
		$langue  = LP_I18N::clean( wp_unslash( $_POST['langue'] ?? LP_I18N::of( $first ) ) ); // phpcs:ignore
		$hours   = lp_duree_h( $_POST['duree'] ?? 0 );
		$des     = ''; // les nouveaux plateaux : choisi par les joueurs au début
		$created = strtotime( $first['created'] . ' UTC' );
		$expires = lp_expires_at( $created, $hours );
		$reopen  = ! empty( $_POST['rouvrir'] );
		foreach ( $tables as $p ) {
			$data = array( 'nom' => $nom, 'modules' => $mods, 'qcm' => $qcm, 'langue' => $langue );
			if ( 'active' === $p['statut'] ) {
				$data['expires'] = $expires;
			} elseif ( $reopen ) {
				$data['statut']  = 'active';
				$data['expires'] = $expires;
				$data['pdf']     = ''; // Le PDF sera refait avec les nouvelles questions.
			}
			$wpdb->update( $tp, $data, array( 'id' => (int) $p['id'] ) );
		}
		$want = max( count( $tables ), min( 12, (int) ( $_POST['tables'] ?? 0 ) ) );
		for ( $i = count( $tables ) + 1; $i <= $want; $i++ ) {
			$wpdb->insert(
				$tp,
				array(
					'groupe'   => $g,
					'code'     => self::new_code(),
					'nom'      => $nom,
					'modules'  => $mods,
					'table_no' => (int) $tables[ count( $tables ) - 1 ]['table_no'] + ( $i - count( $tables ) ),
					'auteur'   => get_current_user_id(),
					'created'  => $first['created'],
					'expires'  => $expires,
					'qcm'      => $qcm,
					'langue'   => $langue,
					'des'      => $des,
					'statut'   => ( 'active' === $first['statut'] || $reopen ) ? 'active' : 'terminee',
				)
			);
		}
		$msg = 'Partie modifiée.';
		if ( $want > count( $tables ) ) {
			$msg .= ' ' . ( $want - count( $tables ) ) . ' plateau(x) ajouté(s) : imprimez leurs fiches A4.';
		}
		if ( $created + 3600 * $hours < time() ) {
			$msg .= ' Attention : avec cette durée, la partie est déjà fermée.';
		}
		do_action( 'logipoly_partie_saved', $g, false );
		self::back( 'logipoly', $msg, array( 'groupe' => $g ) );
	}

	/**
	 * Supprime une partie : plateaux, joueurs, tirages, cartes en main, titres, journal et PDF.
	 */
	public static function delete_partie() {
		global $wpdb;
		self::check( 'lp_delete_partie' );
		$g    = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		self::guard( $g );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, pdf, nom FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s', $g ), ARRAY_A ); // phpcs:ignore
		if ( ! $rows ) {
			self::back( 'logipoly', 'Partie introuvable.' );
		}
		$ids = implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );
		do_action( 'logipoly_partie_deleted', $g, array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );
		foreach ( array( 'joueurs', 'tirages', 'main', 'possessions', 'journal', 'compte', 'annuler' ) as $t ) {
			$wpdb->query( 'DELETE FROM ' . LP_DB::t( $t ) . " WHERE partie_id IN ($ids)" ); // phpcs:ignore
		}
		$wpdb->query( 'DELETE FROM ' . LP_DB::t( 'parties' ) . " WHERE id IN ($ids)" ); // phpcs:ignore
		$up = wp_upload_dir();
		foreach ( $rows as $r ) {
			$f = trailingslashit( $up['basedir'] ) . LP_Pdf::DIR . '/' . basename( (string) $r['pdf'] );
			if ( $r['pdf'] && file_exists( $f ) ) {
				wp_delete_file( $f );
			}
		}
		self::back( 'logipoly', 'Partie « ' . $rows[0]['nom'] . ' » supprimée.' );
	}

	public static function end_partie() {
		global $wpdb;
		self::check( 'lp_end_partie' );
		$g = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		self::guard( $g );
		if ( 'tour' === ( $_POST['mode'] ?? '' ) ) {
			$wait = 0;
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'parties' ) . " WHERE groupe = %s AND statut = 'active'", $g ) ) as $pid ) { // phpcs:ignore
				$p = LP_DB::partie( (int) $pid );
				if ( $p && ! LP_Game::request_end( $p, 0, 'La partie est terminée par l’enseignant.' ) ) {
					++$wait;
				}
			}
			self::back( 'logipoly', $wait ? $wait . ' plateau(x) finissent leur tour de table ; les autres sont terminés. Chaque plateau reçoit son PDF des questions à la fin.' : 'Partie terminée : le PDF des questions est prêt pour chaque plateau.', array( 'groupe' => $g ) );
		}
		$wpdb->update( LP_DB::t( 'parties' ), array( 'statut' => 'terminee', 'fin_tour' => 0, 'expires' => gmdate( 'Y-m-d H:i:s' ) ), array( 'groupe' => $g, 'statut' => 'active' ) );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s', $g ) ) as $pid ) { // phpcs:ignore
			$p = LP_DB::partie( (int) $pid );
			if ( $p ) {
				LP_Pdf::file_url( $p );
			}
		}
		self::back( 'logipoly', 'Partie terminée : le PDF des questions est prêt pour chaque plateau.', array( 'groupe' => $g ) );
	}

	/** L'enseignant change le banquier d'un plateau en cours de partie. */
	public static function set_banquier() {
		self::check( 'lp_set_banquier' );
		$g = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		self::guard( $g );
		$p = LP_DB::partie( (int) ( $_POST['partie'] ?? 0 ) );
		if ( ! $p || $p['groupe'] !== $g ) {
			self::back( 'logipoly', 'Plateau introuvable.', array( 'groupe' => $g ) );
		}
		$to = LP_Game::set_banquier( $p, null, (int) ( $_POST['joueur'] ?? 0 ) );
		LP_Rev::bump( (int) $p['id'] );
		self::back( 'logipoly', is_wp_error( $to ) ? $to->get_error_message() : 'Plateau ' . (int) $p['table_no'] . ' : ' . $to['prenom'] . ' est maintenant le banquier.', array( 'groupe' => $g ) );
	}

	/**
	 * PDF des questions vues : un plateau, ou tous les plateaux d'une partie.
	 */
	public static function pdf() {
		global $wpdb;
		self::check( 'lp_pdf' );
		$g     = sanitize_key( wp_unslash( $_GET['groupe'] ?? '' ) );
		self::guard( $g );
		$table = (int) ( $_GET['table'] ?? 0 );
		$ids   = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s ORDER BY table_no', $g ) ); // phpcs:ignore
		$list  = array();
		foreach ( $ids as $pid ) {
			$p = LP_DB::partie( (int) $pid );
			if ( $p && ( ! $table || (int) $p['table_no'] === $table ) ) {
				$list[] = $p;
			}
		}
		if ( ! $list ) {
			wp_die( 'Partie introuvable.' );
		}
		LP_Pdf::stream( $list, 'logipoly-questions-' . sanitize_file_name( $list[0]['nom'] ) . ( $table ? '-plateau-' . $table : '' ) . '.pdf' );
	}

	/**
	 * Fiches A4 imprimables : une par plateau, avec QR code et code.
	 */
	public static function fiches() {
		global $wpdb;
		self::check( 'lp_fiches' );
		$g      = sanitize_key( wp_unslash( $_GET['groupe'] ?? '' ) );
		self::guard( $g );
		$tables = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s ORDER BY table_no', $g ), ARRAY_A ); // phpcs:ignore
		if ( ! $tables ) {
			wp_die( 'Partie introuvable.' );
		}
		$mods   = LP_Draw::modules_of( $tables[0] );
		$titles = array();
		foreach ( LP_Bank::modules() as $m ) {
			$titles[ $m['code'] ] = $m['titre'];
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		$n    = count( $mods );
		$mode = ! $n ? 'none' : ( $n <= 24 ? 'm2' : ( $n <= 40 ? 'm3' : 'codes' ) );
		echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>LogiPoly – fiches des plateaux</title>';
		echo '<style>' . self::font_faces() . '@page{size:A4 portrait;margin:0}*{box-sizing:border-box}body{margin:0;background:#ddd;-webkit-print-color-adjust:exact;print-color-adjust:exact;font-family:Inter,"Segoe UI",system-ui,sans-serif;color:#1B1E22}'
			. '.sheet{width:210mm;height:297mm;margin:8mm auto;background:#fff;display:flex;flex-direction:column;overflow:hidden;page-break-after:always;break-after:page}'
			. '.top{padding:14mm 16mm 0;display:flex;justify-content:center}.logo{height:26mm;width:auto;max-width:150mm}'
			. '.body{flex:1;min-height:0;padding:7mm 16mm 6mm;display:flex;flex-direction:column;align-items:center;gap:5mm;text-align:center}'
			. '.nom{font-size:15pt;font-weight:600;color:#4A4F57;max-width:170mm}.plateau{font-family:"Archivo Expanded",Inter,sans-serif;font-size:40pt;font-weight:800;line-height:1}'
			. '.qr{width:' . ( $n <= 8 ? 92 : 80 ) . 'mm;height:' . ( $n <= 8 ? 92 : 80 ) . 'mm}.qr svg{width:100%;height:100%}'
			. '.code{font-size:15pt}.code b{display:inline-block;margin-left:3mm;padding:1.5mm 5mm;border-radius:2.5mm;background:#FFE500;border:.6mm solid #23272D;font-family:"Archivo Expanded",Inter,sans-serif;font-size:28pt;letter-spacing:3pt;font-weight:800;vertical-align:middle}'
			. '.how{margin:0;font-size:12pt;color:#2B3036;line-height:1.45;max-width:165mm}.how span{color:#5A606A}'
			. '.mods{margin-top:auto;width:100%;border-top:.3mm solid #D7D4CC;padding-top:4mm;text-align:left}'
			. '.mods h3{margin:0 0 2.5mm;font:800 10.5pt/1.2 "Archivo Expanded",Inter,sans-serif;text-align:center}'
			. '.mods ul{list-style:none;margin:0;padding:0;display:grid;gap:1.2mm 6mm;color:#2B3036}'
			. '.mods li{break-inside:avoid}.mods li b{color:#1B1E22;margin-right:1.5mm}'
			. '.m2 ul{grid-template-columns:repeat(2,minmax(0,1fr));font-size:9.5pt;line-height:1.3}'
			. '.m3 ul{grid-template-columns:repeat(3,minmax(0,1fr));font-size:8.5pt;line-height:1.28}'
			. '.codes ul{display:flex;flex-wrap:wrap;justify-content:center;gap:1.5mm 3mm;font-size:9pt}.codes li b{margin:0}'
			. '.none p{margin:0;text-align:center;font-size:10pt;color:#4A4F57}'
			. '.bar{padding:0 16mm 10mm}.bar svg{display:block;width:100%;height:4mm}'
			. '@media print{body{background:#fff}.sheet{margin:0}.noprint{display:none}}.noprint{text-align:center;padding:10px;font-family:Inter,sans-serif}</style></head><body>';
		echo '<div class="noprint"><button onclick="window.print()" style="font-size:16px;padding:8px 18px">Imprimer les fiches (A4)</button><p style="margin:6px 0 0;color:#555;font-size:13px">Une page A4 par plateau. Dans la fenêtre d’impression : format A4, marges « Aucune », échelle 100 %.</p></div>';
		$list = '';
		if ( 'none' === $mode ) {
			$list = '<p>Tous les modules de la banque de questions.</p>';
		} else {
			$list = '<h3>' . ( 1 === $n ? 'Module de la partie' : $n . ' modules dans la partie' ) . '</h3><ul>';
			foreach ( $mods as $c ) {
				$list .= 'codes' === $mode ? '<li><b>' . esc_html( $c ) . '</b></li>' : '<li><b>' . esc_html( $c ) . '</b>' . esc_html( $titles[ $c ] ?? '' ) . '</li>';
			}
			$list .= '</ul>';
		}
		$cols = array( '#591139', '#24BAED', '#E93B7A', '#F17F27', '#E73C2A', '#FEE906', '#08A45A' );
		$bar  = '<div class="bar"><svg viewBox="0 0 178 4" preserveAspectRatio="none" aria-hidden="true">';
		$w    = ( 178 - 6 * 1.6 ) / 7;
		foreach ( $cols as $i => $c ) {
			$bar .= sprintf( '<rect x="%.2f" y="0" width="%.2f" height="4" rx="1" fill="%s"/>', $i * ( $w + 1.6 ), $w, $c );
		}
		$bar .= '</svg></div>';
		foreach ( $tables as $p ) {
			$url = LP_Front::url( $p['code'] );
			echo '<section class="sheet"><div class="top"><img class="logo" src="' . esc_url( LP_URL . 'assets/logo-clair.svg' ) . '" alt="logiPOLY"></div><div class="body">';
			echo '<div class="nom">' . esc_html( $p['nom'] ) . '</div><div class="plateau">Plateau ' . (int) $p['table_no'] . '</div>';
			echo '<div class="qr" data-qr="' . esc_attr( $url ) . '"></div>';
			echo '<div class="code">Code du plateau <b>' . esc_html( $p['code'] ) . '</b></div>';
			echo '<p class="how">Scannez le QR code avec votre téléphone, entrez votre prénom et choisissez la couleur de votre pion. 6 joueurs au maximum par plateau.<br><span>Sans QR code : ' . esc_html( LP_Front::url() ) . ' puis le code.</span></p>';
			echo '<div class="mods ' . esc_attr( $mode ) . '">' . $list . '</div></div>' . $bar . '</section>'; // phpcs:ignore
		}
		echo '<script src="' . esc_url( LP_URL . 'assets/qrcode.js?v=' . LP_VERSION ) . '"></script>'; // phpcs:ignore
		echo '<script>document.querySelectorAll(".qr").forEach(function(el){var q=qrcode(0,"M");q.addData(el.getAttribute("data-qr"));q.make();el.innerHTML=q.createSvgTag({cellSize:4,margin:0,scalable:true});});'
			. 'function lpFit(){document.querySelectorAll(".sheet .body").forEach(function(b){var qr=b.querySelector(".qr"),mm=parseFloat(getComputedStyle(qr).width)/3.7795,k=0;while(b.scrollHeight>b.clientHeight+1&&mm>50&&k<40){mm-=3;qr.style.width=qr.style.height=mm+"mm";k++;}});}'
			. 'if(document.fonts&&document.fonts.ready){document.fonts.ready.then(lpFit);}else{window.addEventListener("load",lpFit);}window.addEventListener("beforeprint",lpFit);</script>';
		echo '</body></html>';
		exit;
	}

	private static function csv( $name, $head, $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, $head, ';' );
		foreach ( $rows as $r ) {
			fputcsv( $out, $r, ';' );
		}
		fclose( $out );
		exit;
	}

	public static function export_bilan() {
		global $wpdb;
		self::check( 'lp_export_bilan' );
		$g    = sanitize_key( wp_unslash( $_GET['groupe'] ?? '' ) );
		self::guard( $g );
		$data = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT p.table_no, j.prenom, t.type, t.item_id, t.contexte, t.verdict, t.drawn_at FROM ' . LP_DB::t( 'tirages' ) . ' t JOIN ' . LP_DB::t( 'parties' ) . ' p ON p.id = t.partie_id LEFT JOIN ' . LP_DB::t( 'joueurs' ) . " j ON j.id = t.joueur_id WHERE p.groupe = %s AND t.verdict <> 'annule' ORDER BY p.table_no, t.id", $g ), ARRAY_A ); // phpcs:ignore
		$cards = array_column( LP_DB::cards(), 'titre', 'id' );
		$rows  = array();
		foreach ( $data as $d ) {
			$row    = 'question' === $d['type'] ? LP_Bank::row( (int) $d['item_id'] ) : null;
			$rows[] = array(
				'Plateau ' . $d['table_no'],
				$d['prenom'],
				'question' === $d['type'] ? 'Question' : 'Chance',
				$row ? $row['module'] : '',
				$row ? $row['titre'] : ( $cards[ (int) $d['item_id'] ] ?? '' ),
				$d['contexte'],
				$d['verdict'],
				get_date_from_gmt( $d['drawn_at'], 'd.m.Y H:i' ),
			);
		}
		self::csv( 'logipoly-bilan-' . $g . '.csv', array( 'Plateau', 'Joueur', 'Carte', 'Module', 'Question ou carte', 'Contexte', 'Verdict', 'Date' ), $rows );
	}

	/* ========================================================= Cartes Chance */

	public static function page_cards() {
		global $wpdb;
		self::header( 'Cartes Chance', 'Le paquet de chaque plateau : une carte ne revient qu’une fois le paquet épuisé, au maximum 2 fois par partie.' );
		$edit = (int) ( $_GET['edit'] ?? 0 ); // phpcs:ignore
		$card = $edit ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'cartes' ) . ' WHERE id = %d', $edit ), ARRAY_A ) : null; // phpcs:ignore
		$c    = $card ? $card : array( 'id' => 0, 'titre' => '', 'texte' => '', 'action' => '', 'exemplaires' => 1, 'actif' => 1 );

		echo '<div class="lp-grid"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lp-card lp-form" id="lp-edit">';
		wp_nonce_field( 'lp_save_card' );
		echo '<input type="hidden" name="action" value="lp_save_card"><input type="hidden" name="id" value="' . (int) $c['id'] . '">';
		echo '<h2>' . ( $c['id'] ? 'Modifier la carte' : 'Ajouter une carte' ) . '</h2>';
		echo '<p><label>Titre<br><input type="text" name="titre" class="widefat" required value="' . esc_attr( $c['titre'] ) . '"></label></p>';
		echo '<p><label>Texte<br><textarea name="texte" class="widefat" rows="4" required>' . esc_textarea( $c['texte'] ) . '</textarea></label></p>';
		echo '<details' . ( $c['id'] ? ' open' : '' ) . '><summary>Allemand et italien (parties dans ces langues)</summary>';
		foreach ( array( 'de' => 'Allemand', 'it' => 'Italien' ) as $l => $lab ) {
			echo '<p><label>Titre · ' . $lab . '<br><input type="text" name="titre_' . $l . '" class="widefat" value="' . esc_attr( $c[ 'titre_' . $l ] ?? '' ) . '"></label></p>';
			echo '<p><label>Texte · ' . $lab . '<br><textarea name="texte_' . $l . '" class="widefat" rows="3">' . esc_textarea( $c[ 'texte_' . $l ] ?? '' ) . '</textarea></label></p>';
		}
		echo '<p class="lp-muted">Vide : la carte s’affiche en français.</p></details>';
		echo '<p><label>Ce que fait l’appli<br><select name="carte_action" class="widefat">';
		foreach ( lp_actions() as $k => $a ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['action'], $k, false ) . '>' . esc_html( $a['label'] ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label>Exemplaires dans le paquet <input type="number" name="exemplaires" min="1" max="9" value="' . (int) $c['exemplaires'] . '"></label> <label><input type="checkbox" name="actif" value="1"' . checked( (int) $c['actif'], 1, false ) . '> Carte active</label></p>';
		echo '<p><button class="button button-primary lp-yellow">' . ( $c['id'] ? 'Enregistrer' : 'Ajouter la carte' ) . '</button>';
		if ( $c['id'] ) {
			echo ' <a class="button" href="' . esc_url( self::page_url( 'logipoly-cartes' ) ) . '">Annuler</a>';
		}
		echo '</p></form>';

		echo '<div class="lp-card lp-form"><h2>Importer ou exporter</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'lp_import_cards' );
		echo '<input type="hidden" name="action" value="lp_import_cards"><p class="lp-muted">Fichier CSV (séparateur point-virgule) avec les colonnes <code>titre;texte;action;exemplaires;actif</code>, comme l’export.</p><p><input type="file" name="fichier" accept=".csv,text/csv" required></p><p><label><input type="checkbox" name="remplacer" value="1"> Remplacer tout le paquet</label></p><p><button class="button">Importer</button> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lp_export_cards' ), 'lp_export_cards' ) ) . '">Exporter le paquet (CSV)</a></p></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'lp_reset_cards' );
		echo '<input type="hidden" name="action" value="lp_reset_cards"><p><button class="button-link lp-danger" onclick="return confirm(\'Remplacer toutes les cartes par le paquet d’origine (61 cartes) ?\')">Revenir au paquet d’origine</button></p></form></div></div>';

		$cards = LP_DB::cards();
		$types = array( 'immediate' => 'Effet immédiat', 'question' => 'Questions', 'quarantaine' => 'Quarantaine', 'code' => 'Code à activer' );
		$nb    = array_sum( array_map( function ( $x ) {
			return $x['actif'] ? (int) $x['exemplaires'] : 0;
		}, $cards ) );
		echo '<div class="lp-card"><h2>Le paquet · ' . (int) $nb . ' cartes actives</h2><table class="widefat striped lp-table"><thead><tr><th>Carte</th><th>Type</th><th>Ex.</th><th>Active</th><th></th></tr></thead><tbody>';
		foreach ( $cards as $k => $x ) {
			$t = lp_card_type( $x['action'] );
			echo '<tr' . ( $x['actif'] ? '' : ' class="lp-off"' ) . '><td><strong>' . esc_html( $x['titre'] ) . '</strong><br><span class="lp-muted">' . esc_html( $x['texte'] ) . '</span></td><td><span class="lp-pill lp-' . esc_attr( $t ) . '">' . esc_html( $types[ $t ] ) . '</span>' . ( $x['action'] ? '<br><span class="lp-muted" style="font-size:12px">' . esc_html( lp_actions()[ $x['action'] ]['label'] ?? '' ) . '</span>' : '' ) . '</td><td>' . (int) $x['exemplaires'] . '</td><td>' . ( $x['actif'] ? 'Oui' : 'Non' ) . '</td>';
			echo '<td class="lp-nowrap"><a class="button" href="' . esc_url( self::page_url( 'logipoly-cartes', array( 'edit' => (int) $x['id'] ) ) . '#lp-edit' ) . '">Modifier</a> <a class="button-link lp-danger" onclick="return confirm(\'Supprimer cette carte ?\')" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lp_delete_card&id=' . (int) $x['id'] ), 'lp_delete_card' ) ) . '">Supprimer</a></td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	public static function save_card() {
		global $wpdb;
		self::check( 'lp_save_card' );
		$id     = (int) ( $_POST['id'] ?? 0 );
		$action = sanitize_key( wp_unslash( $_POST['carte_action'] ?? '' ) );
		$data   = array(
			'titre'       => sanitize_text_field( wp_unslash( $_POST['titre'] ?? '' ) ),
			'texte'       => sanitize_textarea_field( wp_unslash( $_POST['texte'] ?? '' ) ),
			'titre_de'    => sanitize_text_field( wp_unslash( $_POST['titre_de'] ?? '' ) ),
			'texte_de'    => sanitize_textarea_field( wp_unslash( $_POST['texte_de'] ?? '' ) ),
			'titre_it'    => sanitize_text_field( wp_unslash( $_POST['titre_it'] ?? '' ) ),
			'texte_it'    => sanitize_textarea_field( wp_unslash( $_POST['texte_it'] ?? '' ) ),
			'action'      => isset( lp_actions()[ $action ] ) ? $action : '',
			'exemplaires' => max( 1, min( 9, (int) ( $_POST['exemplaires'] ?? 1 ) ) ),
			'actif'       => empty( $_POST['actif'] ) ? 0 : 1,
		);
		if ( $id ) {
			$wpdb->update( LP_DB::t( 'cartes' ), $data, array( 'id' => $id ) );
		} else {
			$data['actif'] = 1;
			LP_DB::import_cards( array( $data ) );
		}
		self::back( 'logipoly-cartes', $id ? 'Carte enregistrée.' : 'Carte ajoutée au paquet.' );
	}

	public static function delete_card() {
		global $wpdb;
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'lp_delete_card' );
		$wpdb->delete( LP_DB::t( 'cartes' ), array( 'id' => (int) ( $_GET['id'] ?? 0 ) ) );
		self::back( 'logipoly-cartes', 'Carte supprimée.' );
	}

	/**
	 * Lit un CSV téléversé (point-virgule ou virgule) et renvoie des lignes associatives.
	 */
	private static function read_csv() {
		if ( empty( $_FILES['fichier']['tmp_name'] ) || ! is_uploaded_file( $_FILES['fichier']['tmp_name'] ) ) { // phpcs:ignore
			return array();
		}
		$raw = file_get_contents( $_FILES['fichier']['tmp_name'] ); // phpcs:ignore
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $raw );
		if ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
		}
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$first = (string) array_shift( $lines );
		$sep   = substr_count( $first, ';' ) >= substr_count( $first, ',' ) ? ';' : ',';
		$head  = array_map( function ( $h ) {
			return sanitize_key( remove_accents( trim( $h ) ) );
		}, str_getcsv( $first, $sep ) );
		$rows  = array();
		$buf   = '';
		foreach ( $lines as $l ) {
			$buf .= ( '' === $buf ? '' : "\n" ) . $l;
			if ( substr_count( $buf, '"' ) % 2 ) {
				continue; // champ entre guillemets sur plusieurs lignes.
			}
			if ( '' !== trim( $buf ) ) {
				$vals = str_getcsv( $buf, $sep );
				$r    = array();
				foreach ( $head as $i => $h ) {
					$r[ $h ] = $vals[ $i ] ?? '';
				}
				$rows[] = $r;
			}
			$buf = '';
		}
		return $rows;
	}

	public static function import_cards() {
		global $wpdb;
		self::check( 'lp_import_cards' );
		$rows = self::read_csv();
		if ( ! $rows ) {
			self::back( 'logipoly-cartes', 'Fichier vide ou illisible : rien n’a été importé.' );
		}
		if ( ! empty( $_POST['remplacer'] ) ) {
			$wpdb->query( 'DELETE FROM ' . LP_DB::t( 'cartes' ) ); // phpcs:ignore
		}
		foreach ( $rows as &$r ) {
			if ( ! isset( $r['actif'] ) || '' === $r['actif'] ) {
				$r['actif'] = 1;
			}
		}
		$n = LP_DB::import_cards( $rows );
		self::back( 'logipoly-cartes', $n . ' carte(s) importée(s).' );
	}

	public static function export_cards() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'lp_export_cards' );
		$rows = array();
		foreach ( LP_DB::cards() as $c ) {
			$rows[] = array( $c['titre'], $c['texte'], $c['action'], $c['exemplaires'], $c['actif'] );
		}
		self::csv( 'logipoly-cartes-chance.csv', array( 'titre', 'texte', 'action', 'exemplaires', 'actif' ), $rows );
	}

	public static function reset_cards() {
		global $wpdb;
		self::check( 'lp_reset_cards' );
		$wpdb->query( 'DELETE FROM ' . LP_DB::t( 'cartes' ) ); // phpcs:ignore
		$n = LP_DB::import_cards( LP_DB::default_cards() );
		LP_I18N::seed_cards(); // traductions allemandes et italiennes du paquet d'origine
		self::back( 'logipoly-cartes', 'Paquet d’origine rétabli : ' . $n . ' cartes.' );
	}

	/* ===================================================== Titres de propriété */

	public static function page_titles() {
		global $wpdb;
		self::header( 'Titres de propriété', 'Les entreprises et services du plateau : les joueurs les retrouvent dans l’appli après les avoir achetés.' );
		$all     = LP_DB::titles( false, true );
		$missing = array_filter( $all, function ( $t ) {
			return $t['actif'] && ( ! (int) $t['prix'] || ( 'entreprise' === $t['type'] && '' === $t['groupe'] ) );
		} );
		if ( $missing ) {
			echo '<div class="notice notice-warning"><p><strong>' . count( $missing ) . ' titre(s) à compléter</strong> : prix, frais, valeur hypothécaire et groupe de couleur. Copiez-les depuis vos titres de propriété physiques, ou importez un CSV.</p></div>';
		}
		$edit = (int) ( $_GET['edit'] ?? 0 ); // phpcs:ignore
		$row  = $edit ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'titres' ) . ' WHERE id = %d', $edit ), ARRAY_A ) : null; // phpcs:ignore
		$t    = $row ? $row : array( 'id' => 0, 'nom' => '', 'groupe' => '', 'couleur' => '#2F6FD6', 'type' => 'entreprise', 'prix' => '', 'frais' => '', 'hypotheque' => '', 'bareme' => '', 'actif' => 1 );
		$grps = array_values( array_unique( array_filter( array_column( $all, 'groupe' ) ) ) );

		echo '<div class="lp-grid"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lp-card lp-form" id="lp-edit">';
		wp_nonce_field( 'lp_save_title' );
		echo '<input type="hidden" name="action" value="lp_save_title"><input type="hidden" name="id" value="' . (int) $t['id'] . '">';
		echo '<h2>' . ( $t['id'] ? 'Modifier le titre' : 'Ajouter un titre' ) . '</h2>';
		echo '<p><label>Nom<br><input type="text" name="nom" class="widefat" required value="' . esc_attr( $t['nom'] ) . '"></label></p>';
		echo '<p class="lp-row"><label>Type<br><select name="type"><option value="entreprise"' . selected( $t['type'], 'entreprise', false ) . '>Entreprise logistique</option><option value="service"' . selected( $t['type'], 'service', false ) . '>Service complémentaire</option></select></label>';
		echo '<label>Groupe<br><input type="text" name="groupe" list="lp-grps" value="' . esc_attr( $t['groupe'] ) . '" placeholder="Ex. Groupe bleu"></label><datalist id="lp-grps">';
		foreach ( $grps as $g ) {
			echo '<option value="' . esc_attr( $g ) . '">';
		}
		echo '</datalist><label>Couleur<br><input type="color" name="couleur" value="' . esc_attr( $t['couleur'] ) . '"></label></p>';
		echo '<p class="lp-row"><label>Prix d’achat ($)<br><input type="number" min="0" name="prix" value="' . esc_attr( $t['prix'] ) . '"></label><label>Frais logistiques ($)<br><input type="number" min="0" name="frais" value="' . esc_attr( $t['frais'] ) . '"></label><label>Valeur hypothécaire ($)<br><input type="number" min="0" name="hypotheque" value="' . esc_attr( $t['hypotheque'] ) . '"></label></p>';
		echo '<p><label>Barème des services (1 à 5 services possédés)<br><input type="text" name="bareme" class="widefat" value="' . esc_attr( $t['bareme'] ) . '" placeholder="Ex. 25,50,100,200,400"></label><span class="lp-muted">Seulement pour les services complémentaires : frais selon le nombre de services du propriétaire.</span></p>';
		$lu = LP_DB::logo_url( $t['logo'] ?? '' );
		echo '<p><label>Logo (adresse de l’image)<br><input type="text" name="logo" class="widefat" value="' . esc_attr( $t['logo'] ?? '' ) . '" placeholder="https://…/logo.png"></label><span class="lp-muted">Copiez l’adresse d’une image de la Médiathèque, ou importez tous les logos d’un coup avec un fichier zip.</span>' . ( $lu ? '<br><img src="' . esc_url( $lu ) . '" alt="" class="lp-logo-prev' . ( 'service' === $t['type'] ? ' dark' : '' ) . '">' : '' ) . '</p>';
		// 1.15.0 (alpEDIA 0.11.0) : lieu, logo choisi dans la Médiathèque, affichage normal, flouté ou nom neutre.
		echo '<p><label>Lieu (facultatif)<br><input type="text" name="lieu" class="widefat" value="' . esc_attr( $t['lieu'] ?? '' ) . '" placeholder="Ex. Aclens"></label></p>';
		echo '<p><button type="button" class="button" id="lp-media">Choisir dans la Médiathèque</button> <button type="button" class="button-link" id="lp-media-x">Retirer le logo</button></p>';
		$af = (string) ( $t['affichage'] ?? 'normal' );
		echo '<p><label>Affichage pour les joueurs<br><select name="affichage"><option value="normal"' . selected( $af, 'normal', false ) . '>Normal : nom et logo</option><option value="flou"' . selected( $af, 'flou', false ) . '>Flouté : faux nom flou, sans logo</option><option value="neutre"' . selected( $af, 'neutre', false ) . '>Nom neutre : « Entreprise A · Groupe bleu »</option></select></label><span class="lp-muted">Pour une entreprise qui n’a pas (encore) donné son accord. Le vrai nom n’est envoyé ni aux téléphones ni au beamer. Les services restent toujours visibles.</span></p>';
		echo '<p><label><input type="checkbox" name="actif" value="1"' . checked( (int) $t['actif'], 1, false ) . '> Titre actif</label></p>';
		echo '<p><button class="button button-primary lp-yellow">' . ( $t['id'] ? 'Enregistrer' : 'Ajouter le titre' ) . '</button>';
		if ( $t['id'] ) {
			echo ' <a class="button" href="' . esc_url( self::page_url( 'logipoly-titres' ) ) . '">Annuler</a>';
		}
		echo '</p></form>';

		echo '<div class="lp-card lp-form"><h2>Importer ou exporter</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'lp_import_titles' );
		echo '<input type="hidden" name="action" value="lp_import_titles"><p class="lp-muted">CSV (point-virgule) avec les colonnes <code>nom;groupe;couleur;type;prix;frais;hypotheque;bareme;logo;actif</code>. Type : <code>entreprise</code> ou <code>service</code>. Couleur : code hexadécimal, ex. <code>#2F6FD6</code>.</p><p><input type="file" name="fichier" accept=".csv,text/csv" required></p><p><label><input type="checkbox" name="remplacer" value="1"> Remplacer tous les titres</label></p><p><button class="button">Importer</button> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lp_export_titles' ), 'lp_export_titles' ) ) . '">Exporter (CSV)</a></p></form>';
		echo '<h2 style="margin-top:18px">Logos des entreprises</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'lp_import_logos' );
		echo '<input type="hidden" name="action" value="lp_import_logos"><p class="lp-muted">Fichier zip d’images PNG, JPG ou WebP nommées comme les entreprises (ex. <code>la-poste.png</code>, <code>getaz-miauton.png</code>). Chaque logo est rangé dans le dossier des téléversements et associé à son titre. Une image téléversée dans la Médiathèque avec le nom de l’entreprise (ex. <code>migros.png</code>) devient aussi le logo du titre qui n’en a pas.</p><p><input type="file" name="fichier" accept=".zip,application/zip" required></p><p><button class="button">Importer les logos</button></p></form></div></div>';

		// 1.15.0 : flouter toutes les entreprises d'un coup, ou mettre toutes les cases sur Flouté ou sur Normal.
		$tout = LP_DB::flou_tout();
		echo '<div class="lp-card"><h2>Entreprises partenaires</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">';
		wp_nonce_field( 'lp_flou' );
		echo '<input type="hidden" name="action" value="lp_flou"><label style="margin-right:12px"><input type="checkbox" name="tout" value="1"' . checked( $tout, true, false ) . ' onchange="this.form.submit()"> <strong>Flouter toutes les entreprises du plateau</strong></label>';
		echo '<button class="button" name="toutes" value="flou">Toutes sur Flouté</button> <button class="button" name="toutes" value="normal">Toutes sur Normal</button></form>';
		echo '<p class="lp-muted" style="margin:8px 0 0">Une entreprise floutée apparaît avec un faux nom flou, sans logo, sur le plateau et les cartes de titre ; ailleurs (journal, messages), avec son nom neutre. Elle n’apparaît pas dans l’animation Logi3D.</p></div>';
		echo '<div class="lp-card"><h2>' . count( $all ) . ' titres</h2><table class="widefat striped lp-table"><thead><tr><th>Titre</th><th>Groupe</th><th>Prix</th><th>Frais</th><th>Hypothèque</th><th>Affichage</th><th></th></tr></thead><tbody>';
		foreach ( $all as $x ) {
			echo '<tr' . ( $x['actif'] ? '' : ' class="lp-off"' ) . '><td><span class="lp-swatch" style="background:' . esc_attr( $x['couleur'] ) . '"></span>' . ( $x['logo'] ? '<img class="lp-logo-mini' . ( 'service' === $x['type'] ? ' dark' : '' ) . '" src="' . esc_url( LP_DB::logo_url( $x['logo'] ) ) . '" alt="">' : '' ) . '<strong>' . esc_html( $x['nom'] ) . '</strong>' . ( 'service' === $x['type'] ? ' <span class="lp-muted">(service)</span>' : '' ) . '</td><td>' . esc_html( $x['groupe'] ? $x['groupe'] : '—' ) . '</td><td>' . ( (int) $x['prix'] ? (int) $x['prix'] . ' $' : '<span class="lp-warn">à compléter</span>' ) . '</td><td>' . ( 'service' === $x['type'] && $x['bareme'] ? esc_html( str_replace( ',', ' / ', $x['bareme'] ) ) . ' $' : (int) $x['frais'] . ' $' ) . '</td><td>' . (int) $x['hypotheque'] . ' $</td><td>' . esc_html( array( 'normal' => 'Normal', 'flou' => 'Flouté', 'neutre' => 'Nom neutre' )[ LP_DB::affichage( $x ) ] ) . ( ! empty( $x['lieu'] ) ? '<br><span class="lp-muted">' . esc_html( $x['lieu'] ) . '</span>' : '' ) . '</td>';
			echo '<td class="lp-nowrap"><a class="button" href="' . esc_url( self::page_url( 'logipoly-titres', array( 'edit' => (int) $x['id'] ) ) . '#lp-edit' ) . '">Modifier</a> <a class="button-link lp-danger" onclick="return confirm(\'Supprimer ce titre ?\')" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lp_delete_title&id=' . (int) $x['id'] ), 'lp_delete_title' ) ) . '">Supprimer</a></td></tr>';
		}
		echo '</tbody></table></div></div>';
		wp_enqueue_media();
		// Logo choisi dans la Médiathèque : l'adresse de l'image va dans le champ Logo.
		echo '<script>(function(){var b=document.getElementById("lp-media"),x=document.getElementById("lp-media-x"),f=document.querySelector("#lp-edit input[name=logo]");if(!b||!f)return;var fr=null;b.addEventListener("click",function(){if(!window.wp||!wp.media){return;}if(!fr){fr=wp.media({title:"Logo de l’entreprise",button:{text:"Choisir ce logo"},library:{type:"image"},multiple:false});fr.on("select",function(){var a=fr.state().get("selection").first().toJSON();f.value=a.url;});}fr.open();});if(x)x.addEventListener("click",function(){f.value="";});})();</script>';
	}

	/** 1.15.0 : flouter toutes les entreprises, ou mettre toutes les entreprises sur Flouté ou sur Normal. */
	public static function flou() {
		global $wpdb;
		self::check( 'lp_flou' );
		$all = sanitize_key( (string) ( $_POST['toutes'] ?? '' ) ); // phpcs:ignore
		if ( in_array( $all, array( 'flou', 'normal' ), true ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . LP_DB::t( 'titres' ) . " SET affichage = %s WHERE type = 'entreprise'", $all ) ); // phpcs:ignore
			if ( 'normal' === $all ) {
				update_option( 'lp_flou_tout', false );
			}
			self::back( 'logipoly-titres', 'flou' === $all ? 'Toutes les entreprises sont floutées.' : 'Toutes les entreprises sont affichées normalement.' );
		}
		update_option( 'lp_flou_tout', ! empty( $_POST['tout'] ) ); // phpcs:ignore
		self::back( 'logipoly-titres', ! empty( $_POST['tout'] ) ? 'Toutes les entreprises du plateau sont floutées.' : 'Chaque entreprise suit son propre réglage d’affichage.' ); // phpcs:ignore
	}

	public static function save_title() {
		global $wpdb;
		self::check( 'lp_save_title' );
		$id   = (int) ( $_POST['id'] ?? 0 );
		$data = LP_DB::clean_title( wp_unslash( $_POST ) );
		$data['actif'] = empty( $_POST['actif'] ) ? 0 : 1;
		if ( '' === $data['nom'] ) {
			self::back( 'logipoly-titres', 'Le nom est obligatoire.' );
		}
		if ( $id ) {
			$wpdb->update( LP_DB::t( 'titres' ), $data, array( 'id' => $id ) );
		} else {
			$data['actif'] = 1;
			LP_DB::import_titles( array( $data ) );
		}
		self::back( 'logipoly-titres', $id ? 'Titre enregistré.' : 'Titre ajouté.' );
	}

	public static function delete_title() {
		global $wpdb;
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'lp_delete_title' );
		$wpdb->delete( LP_DB::t( 'titres' ), array( 'id' => (int) ( $_GET['id'] ?? 0 ) ) );
		self::back( 'logipoly-titres', 'Titre supprimé.' );
	}

	public static function import_titles() {
		global $wpdb;
		self::check( 'lp_import_titles' );
		$rows = self::read_csv();
		if ( ! $rows ) {
			self::back( 'logipoly-titres', 'Fichier vide ou illisible : rien n’a été importé.' );
		}
		if ( ! empty( $_POST['remplacer'] ) ) {
			$wpdb->query( 'DELETE FROM ' . LP_DB::t( 'titres' ) ); // phpcs:ignore
		}
		$n = LP_DB::import_titles( $rows );
		self::back( 'logipoly-titres', $n . ' titre(s) importé(s).' );
	}

	/**
	 * Importe un zip de logos : chaque image est associée au titre dont le nom correspond au nom du fichier.
	 */
	public static function import_logos() {
		global $wpdb;
		self::check( 'lp_import_logos' );
		if ( empty( $_FILES['fichier']['tmp_name'] ) || ! is_uploaded_file( $_FILES['fichier']['tmp_name'] ) ) { // phpcs:ignore
			self::back( 'logipoly-titres', 'Fichier zip introuvable ou illisible.' );
		}
		$titles = array();
		foreach ( LP_DB::titles( false, true ) as $t ) {
			$titles[ sanitize_title( $t['nom'] ) ] = $t;
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'logipoly-logos/';
		$url = trailingslashit( $up['baseurl'] ) . 'logipoly-logos/';
		wp_mkdir_p( $dir );
		$entries = self::zip_entries( $_FILES['fichier']['tmp_name'] ); // phpcs:ignore
		if ( null === $entries ) {
			self::back( 'logipoly-titres', 'Le fichier n’est pas un zip valide.' );
		}
		$ok = array();
		$no = array();
		foreach ( $entries as $name => $data ) {
			$name = (string) $name;
			if ( false !== strpos( $name, '__MACOSX' ) || ! preg_match( '/\.(png|jpe?g|webp)$/i', $name, $m ) ) {
				continue;
			}
			$base = sanitize_title( remove_accents( pathinfo( $name, PATHINFO_FILENAME ) ) );
			if ( ! isset( $titles[ $base ] ) ) {
				$no[] = basename( $name );
				continue;
			}
			$info = is_string( $data ) && '' !== $data ? @getimagesizefromstring( $data ) : false; // phpcs:ignore
			if ( ! $info || strlen( $data ) > 3 * MB_IN_BYTES || ! in_array( $info['mime'] ?? '', array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ) {
				$no[] = basename( $name );
				continue;
			}
			$file = $base . '.' . strtolower( 'jpeg' === strtolower( $m[1] ) ? 'jpg' : $m[1] );
			file_put_contents( $dir . $file, $data ); // phpcs:ignore
			$wpdb->update( LP_DB::t( 'titres' ), array( 'logo' => esc_url_raw( $url . $file . '?v=' . time() ) ), array( 'id' => (int) $titles[ $base ]['id'] ) );
			$ok[] = $titles[ $base ]['nom'];
		}
		$msg = count( $ok ) . ' logo(s) importé(s).' . ( $no ? ' Sans titre correspondant : ' . implode( ', ', array_slice( $no, 0, 8 ) ) . '.' : '' );
		self::back( 'logipoly-titres', $msg );
	}

	/**
	 * Contenu d'un zip (nom => octets), avec ZipArchive ou, sans elle, PclZip (fourni par WordPress).
	 */
	private static function zip_entries( $path ) {
		$out = array();
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( true !== $zip->open( $path ) ) {
				return null;
			}
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$out[ (string) $zip->getNameIndex( $i ) ] = $zip->getFromIndex( $i );
			}
			$zip->close();
			return $out;
		}
		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$z    = new PclZip( $path );
		$list = $z->extract( PCLZIP_OPT_EXTRACT_AS_STRING );
		if ( ! is_array( $list ) ) {
			return null;
		}
		foreach ( $list as $f ) {
			if ( empty( $f['folder'] ) ) {
				$out[ (string) $f['filename'] ] = (string) $f['content'];
			}
		}
		return $out;
	}

	public static function export_titles() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'lp_export_titles' );
		$rows = array();
		foreach ( LP_DB::titles( false, true ) as $t ) {
			$rows[] = array( $t['nom'], $t['groupe'], $t['couleur'], $t['type'], $t['prix'], $t['frais'], $t['hypotheque'], $t['bareme'], $t['logo'], $t['actif'] );
		}
		self::csv( 'logipoly-titres.csv', array( 'nom', 'groupe', 'couleur', 'type', 'prix', 'frais', 'hypotheque', 'bareme', 'logo', 'actif' ), $rows );
	}

	/* ================================================== Banque de questions */

	/**
	 * Banque de questions : LogiPoly lit la banque commune LogiQ (anciennement LogiBanque).
	 */
	public static function page_bank() {
		self::header( 'Banque de questions', 'Les cartes Question sont tirées dans LogiQ, la banque commune à tous les jeux de LogiProf.' );
		echo '<div class="lp-card">';
		if ( ! LP_Bank::available() ) {
			echo '<p class="lp-warn"><strong>LogiQ n’est pas active.</strong> Installez et activez l’extension LogiQ : sans elle, les cartes Question ne fonctionnent pas.</p>';
			echo '<p><a class="button button-primary lp-yellow" href="' . esc_url( LP_Bank::TELECHARGER ) . '" target="_blank" rel="noopener">Télécharger LogiQ</a> <a class="button" href="' . esc_url( admin_url( 'plugin-install.php?tab=upload' ) ) . '">Téléverser une extension</a></p></div></div>';
			return;
		}
		$mods  = LP_Bank::modules();
		$total = array_sum( wp_list_pluck( $mods, 'n' ) );
		echo '<p><strong>' . number_format_i18n( LP_Bank::count() ) . '</strong> questions jouables dans <strong>' . count( $mods ) . '</strong> modules actifs.</p>';
		echo '<p>Pour ajouter, corriger, reclasser ou exclure des questions, ou activer un module, passez par LogiQ (administrateurs ; anciennement LogiBanque). Une modification faite dans LogiQ est vue aussitôt par LogiPoly et par les autres jeux.</p>';
		echo '<p>LogiQ garde sa propre copie des questions : pendant une partie, Sensei n’est jamais lu. La copie est comparée avec Sensei chaque semaine (nuit du samedi au dimanche) ; une question corrigée dans Sensei arrive donc dans les jeux après cette comparaison, ou tout de suite avec le bouton « Comparer avec Sensei maintenant » de LogiQ.</p>';
		echo '<p class="lp-muted">LogiPoly tire les questions des modules choisis pour la partie, sans les questions exclues, les doublons et celles qui demandent un document de contexte. Chaque tirage et chaque réponse juste ou fausse est compté dans les statistiques communes de LogiQ.</p>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a class="button button-primary lp-yellow" href="' . esc_url( LP_Bank::admin_url() ) . '">Ouvrir LogiQ</a> <a class="button" href="' . esc_url( LP_Bank::admin_url( 'lb-modules' ) ) . '">Modules</a> <a class="button" href="' . esc_url( LP_Bank::admin_url( 'lb-stats' ) ) . '">Statistiques</a></p>';
		}
		echo '</div>';
		if ( $mods ) {
			echo '<div class="lp-card"><h2>Modules</h2><table class="widefat striped lp-table"><thead><tr><th>Module</th><th>Titre</th><th>Année</th><th>Orientation</th><th>Questions jouables</th></tr></thead><tbody>';
			foreach ( $mods as $m ) {
				echo '<tr><td><strong>' . esc_html( $m['code'] ) . '</strong></td><td>' . esc_html( $m['titre'] ) . '</td><td>' . esc_html( LP_Bank::year_label( $m['annee'] ) ) . '</td><td>' . esc_html( 'stockage' === $m['orientation'] ? 'Stockage' : ( 'tc' === $m['orientation'] ? 'Tronc commun' : $m['orientation'] ) ) . '</td><td>' . (int) $m['n'] . '</td></tr>';
			}
			echo '</tbody></table><p class="lp-muted">' . number_format_i18n( $total ) . ' questions au total dans ces modules.</p></div>';
		}
		echo '</div>';
	}

	public static function page_settings() {
		self::header( 'Réglages' );
		$s = lp_settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lp-card lp-form">';
		wp_nonce_field( 'lp_save_settings' );
		echo '<input type="hidden" name="action" value="lp_save_settings">';
		$fields = array(
			'chrono'           => array( 'Chrono d’une question (secondes)', 10, 600 ),
			'chrono_long'      => array( 'Chrono d’une question de Maths ou de charge 3 (secondes)', 10, 900 ),
			'quarantaine_max'  => array( 'Durée maximale de la quarantaine (tours)', 1, 9 ),
			'quarantaine_prix' => array( 'Prix pour sortir de quarantaine ($)', 0, 5000 ),
			'frais_dossier'    => array( 'Frais de dossier pour lever une hypothèque ($)', 0, 5000 ),
			'rate_per_min'     => array( 'Requêtes par minute et par téléphone', 30, 1000 ),
		);
		foreach ( $fields as $k => $f ) {
			echo '<p><label>' . esc_html( $f[0] ) . '<br><input type="number" name="' . esc_attr( $k ) . '" min="' . (int) $f[1] . '" max="' . (int) $f[2] . '" value="' . (int) $s[ $k ] . '"></label></p>';
		}
		echo '<p><label>Durée proposée pour une nouvelle partie<br><select name="expire_h">';
		foreach ( lp_durees() as $h => $l ) {
			echo '<option value="' . (int) $h . '"' . selected( (int) $s['expire_h'], $h, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label>Rôle minimum pour gérer LogiPoly<br><select name="capability">';
		$caps = array( 'manage_options' => 'Administrateur', 'edit_others_posts' => 'Éditeur', 'edit_posts' => 'Contributeur' );
		foreach ( $caps as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['capability'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label></p>';
		$roles = wp_roles()->get_names();
		echo '<fieldset style="margin:0 0 1em"><legend><strong>Espace enseignant</strong> (page avec le code court <code>[logipoly_enseignant]</code>) : rôles qui y ont accès</legend><p class="lp-muted" style="margin:.3em 0">Les administrateurs y ont toujours accès. Chaque enseignant ne voit que ses parties ; les administrateurs voient toutes les parties.</p>';
		foreach ( $roles as $k => $l ) {
			if ( 'administrator' === $k ) {
				continue;
			}
			echo '<label style="display:inline-block;margin:0 14px 6px 0"><input type="checkbox" name="roles[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) $s['roles'], true ), true, false ) . '> ' . esc_html( translate_user_role( $l ) ) . ' <span class="lp-muted">(' . esc_html( $k ) . ')</span></label>';
		}
		echo '</fieldset><p><button class="button button-primary lp-yellow">Enregistrer</button></p></form>';
		echo '<div class="lp-card"><h2>Espace enseignant</h2><p>Créez une page avec le code court <code>[logipoly_enseignant]</code> : les enseignants connectés y créent, modifient, impriment et terminent leurs parties, sans passer par l’administration.</p></div>';
		echo '<div class="lp-card"><h2>Appli des joueurs</h2><p>Adresse : <a href="' . esc_url( LP_Front::url() ) . '" target="_blank" rel="noopener">' . esc_html( LP_Front::url() ) . '</a></p><p class="lp-muted">Si l’adresse affiche une page introuvable, allez dans Réglages › Permaliens et cliquez une fois sur Enregistrer.</p></div></div>';
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'lp_save_settings' );
		$s = lp_settings();
		foreach ( array( 'chrono', 'chrono_long', 'quarantaine_max', 'quarantaine_prix', 'frais_dossier', 'expire_h', 'rate_per_min' ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				$s[ $k ] = max( 0, (int) $_POST[ $k ] );
			}
		}
		$s['expire_h'] = lp_duree_h( $s['expire_h'] );
		$s['roles'] = array_values( array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['roles'] ?? array() ) ) ) );
		$cap = sanitize_key( wp_unslash( $_POST['capability'] ?? '' ) );
		if ( in_array( $cap, array( 'manage_options', 'edit_others_posts', 'edit_posts' ), true ) ) {
			$s['capability'] = $cap;
		}
		update_option( 'lp_settings', $s );
		self::back( 'logipoly-reglages', 'Réglages enregistrés.' );
	}

	/* =============================================================== Guide */

	public static function page_guide() {
		self::header( 'Guide de l’enseignant', 'LogiPoly remplace les paquets de cartes : le plateau, les pions, les dés, les billets et les titres restent sur la table.' );
		echo '<p><a class="button button-primary lp-yellow" target="_blank" rel="noopener" href="' . esc_url( LP_URL . 'assets/logipoly-regles-du-jeu.pdf' ) . '">Livret de règles (PDF A4, à imprimer)</a> <a class="button" target="_blank" rel="noopener" href="' . esc_url( LP_URL . 'assets/logipoly-manuel-enseignant.pdf' ) . '">Manuel de l’enseignant (PDF A4)</a></p>';
		$steps = array(
			'Préparer' => array(
				'<strong>Banque de questions</strong> : les questions viennent de LogiQ, la banque commune à tous les jeux de LogiProf (copie des questions des cours Sensei, comparée chaque semaine, et questions propres). Les administrateurs y ajoutent, corrigent ou excluent les questions ; LogiPoly le voit aussitôt.',
				'<strong>Titres de propriété</strong> : les 27 titres du plateau sont prêts. Importez une fois le zip des logos.',
				'<strong>Cartes Chance</strong> : le paquet de 61 cartes est prêt. Modifiez, désactivez ou ajoutez des cartes ; « Ce que fait l’appli » choisit l’effet automatique.',
				'<strong>Nouvelle partie</strong> : un nom, le nombre de plateaux et les modules. Imprimez les fiches A4 et posez-en une sur chaque plateau.',
			),
			'En classe' => array(
				'Chaque joueur scanne le QR code de son plateau, tape son prénom et choisit la couleur de son pion (6 joueurs au maximum).',
				'Tous les téléphones affichent à qui c’est le tour. Le joueur termine son tour avec « Fin de mon tour ».',
				'<strong>Case d’un concurrent</strong> : « Carte Question ». La question est tirée au hasard dans les modules de la partie, jamais deux fois sur le même plateau tant que la banque n’est pas épuisée. Chrono : 60 s, ou 120 s pour les Maths et les questions de charge 3.',
				'<strong>Le propriétaire veut répondre</strong> : le joueur touche « Le propriétaire répond » et lui passe son téléphone.',
				'<strong>Case Chance</strong> : « Carte Chance ». Une carte ne ressort qu’une fois le paquet épuisé, au maximum 2 fois par partie. Les cartes à activer restent dans le téléphone du joueur, qui peut les céder.',
				'<strong>Zone quarantaine</strong> : le bouton Quarantaine met le joueur en quarantaine ; à son tour suivant, une question lui permet de sortir.',
				'<strong>Banquier</strong> : à l’inscription, un joueur coche « Je suis le banquier ». On peut le changer en cours de partie : le banquier touche « Passer la banque à un autre joueur » (écran Banque), ou vous choisissez le banquier de chaque plateau dans les résultats de la partie (colonne Banquier). Il joue aussi. Son bouton « Banque » lui sert à vendre les titres (au prix ou après enchères), hypothéquer, lever une hypothèque (valeur + frais de dossier, voir Réglages) et reprendre un titre en cas de faillite.',
				'<strong>Achat d’une entreprise</strong> (1.13) : le joueur touche « J’achète » (ou « Acheter une entreprise » avec les vrais dés) et répond à une question. Juste : moitié prix ; faux : prix plein. L’appli lui ajoute le titre ; il donne l’argent au banquier. S’il n’achète pas, le banquier fait les enchères (sans question) et vend au gagnant pour le montant de son enchère. Les services s’achètent au banquier, au prix plein. Les joueurs se cèdent eux-mêmes leurs titres.',
				'<strong>Joueurs et titres</strong> (1.13) : chaque joueur voit les titres de tous les joueurs. Le banquier voit en plus l’argent estimé de chacun (ce que l’appli voit passer : achats, frais, Battle, hypothèques, cartes Chance simples ; GO et taxes avec les dés de l’appli) et le corrige après avoir compté les billets. En fin de partie, cette estimation préremplit la saisie de l’argent.',
			),
			'Après la partie' => array(
				'Mes parties › Résultats : réussite par plateau, questions ratées et export CSV.',
				'Par défaut, une partie est illimitée : elle reste ouverte d’un cours à l’autre jusqu’à ce que le banquier ou vous la terminiez. Vous pouvez aussi choisir une durée (6 jours au maximum) : elle se termine alors seule à l’heure prévue. Dans les deux cas, le PDF des questions est créé pour chaque plateau.',
			),
		);
		foreach ( $steps as $h => $list ) {
			echo '<div class="lp-card"><h2>' . esc_html( $h ) . '</h2><ul class="lp-list">';
			foreach ( $list as $li ) {
				echo '<li>' . wp_kses_post( $li ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '</div>';
	}
}
