<?php
/**
 * Removes plugin data on uninstall, only when the owner chose so in the settings.
 *
 * @package MG_Multilang
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$mg_multilang_settings = json_decode( (string) get_option( 'mg_multilang_settings', '' ), true );
if ( ! is_array( $mg_multilang_settings ) || empty( $mg_multilang_settings['delete_data'] ) ) {
	return;
}

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table names.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mlang_groups" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mlang_strings" );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_mg_multilang_' ) . '%' ) );
// The language taxonomy is not registered while uninstalling, so remove it in SQL.
$mg_multilang_tt = $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'mlang_language' ) );
foreach ( (array) $mg_multilang_tt as $mg_multilang_row ) {
	$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $mg_multilang_row->term_taxonomy_id ) );
	$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $mg_multilang_row->term_taxonomy_id ) );
	if ( ! (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", (int) $mg_multilang_row->term_id ) ) ) {
		$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $mg_multilang_row->term_id ) );
	}
}
// phpcs:enable

foreach ( array( 'mg_multilang_languages', 'mg_multilang_settings', 'mg_multilang_db_version', 'mg_multilang_flush_rewrite', 'mg_multilang_deepl_billed' ) as $mg_multilang_option ) {
	delete_option( $mg_multilang_option );
}
delete_transient( 'mg_multilang_deepl_usage' );
