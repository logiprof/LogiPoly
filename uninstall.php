<?php
/**
 * Désinstallation : les tables (cartes Chance, titres, parties, bilans) sont gardées,
 * sauf si l'option « lp_delete_data » vaut 1. La banque de questions est dans LogiQ : elle n'est jamais touchée
 * (lp_questions et lp_modules sont les anciennes tables d'avant la 1.7.0).
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( '1' === (string) get_option( 'lp_delete_data' ) ) {
	global $wpdb;
	foreach ( array( 'parties', 'joueurs', 'tirages', 'main', 'possessions', 'journal', 'cartes', 'titres', 'questions', 'modules', 'annuler', 'compte' ) as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'lp_' . $t ); // phpcs:ignore
	}
	foreach ( array( 'lp_db_version', 'lp_settings', 'lp_titres_seeded', 'lp_delete_data' ) as $o ) {
		delete_option( $o );
	}
}
delete_site_transient( 'logipoly_github_release' );
