<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\ProductFeedDiagnostics
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perffeed_like  = '%' . $wpdb->esc_like( 'perffeed' ) . '%';
$perffeed_found = array();
$perffeed_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perffeed_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perffeed_found[] = $where . ':' . $name;
	}
};

$perffeed_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perffeed_sites as $perffeed_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perffeed_site );
	}
	$perffeed_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perffeed_like ) );
	$perffeed_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perffeed_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perffeed_hooks ) {
		foreach ( array_keys( (array) $perffeed_hooks ) as $perffeed_hook ) {
			if ( false !== strpos( (string) $perffeed_hook, 'perffeed' ) ) {
				$perffeed_found[] = 'cron:' . $perffeed_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perffeed_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perffeed' ) . '%' ) );
	$perffeed_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perffeed_groups ) ) ) ) {
		$perffeed_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perffeed_groups} WHERE slug LIKE %s", $perffeed_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perffeed_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perffeed_like ) );
}
$perffeed_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perffeed_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perffeed*' ) as $perffeed_path ) {
	$perffeed_found[] = 'uploads:' . basename( (string) $perffeed_path );
}

$perffeed_found = array_values( array_unique( $perffeed_found ) );
sort( $perffeed_found );
echo wp_json_encode( $perffeed_found );
