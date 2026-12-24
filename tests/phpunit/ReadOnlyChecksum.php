<?php
/**
 * A snapshot of what the plugin must never change (SPEC §6 Must never 3 and 4, §12 ReadOnlyTest).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Test-only reads of core tables.

/**
 * One md5 per core table, the uploads file list and the rewrite rules.
 */
class ReadOnlyChecksum {

	/**
	 * Option names left out: ours, transients, cron and Action Scheduler's (SPEC §12).
	 */
	private const EXCLUDED_OPTIONS = array( 'perffeed_', '_transient_', '_site_transient_', 'action_scheduler_', 'schedule_' );

	/**
	 * Take a snapshot.
	 *
	 * @return array{tables: array<string, string>, files: string[], rewrite: mixed}
	 */
	public static function take(): array {
		global $wpdb;
		$like = array();
		foreach ( self::EXCLUDED_OPTIONS as $prefix ) {
			$like[] = $wpdb->prepare( 'option_name NOT LIKE %s', $wpdb->esc_like( $prefix ) . '%' );
		}
		$options = implode( ' AND ', $like ) . " AND option_name <> 'cron'";
		$posts   = "post_type <> 'scheduled-action'";
		$meta    = "post_id NOT IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = 'scheduled-action' )";
		return array(
			'tables'  => array(
				'posts'              => self::hash( $wpdb->posts, $posts, 'ID' ),
				'postmeta'           => self::hash( $wpdb->postmeta, $meta, 'meta_id' ),
				'terms'              => self::hash( $wpdb->terms, '1=1', 'term_id' ),
				'term_relationships' => self::hash( $wpdb->term_relationships, '1=1', 'object_id, term_taxonomy_id' ),
				'options'            => self::hash( $wpdb->options, $options, 'option_id' ),
			),
			'files'   => self::files(),
			'rewrite' => get_option( 'rewrite_rules' ),
		);
	}

	/**
	 * The md5 of a table's rows, in primary key order, as JSON.
	 *
	 * @param string $table Table name.
	 * @param string $where Condition.
	 * @param string $order Primary key columns.
	 */
	private static function hash( string $table, string $where, string $order ): string {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$order}", ARRAY_A );
		return md5( (string) wp_json_encode( $rows ) );
	}

	/**
	 * Every path under the uploads folder, sorted.
	 *
	 * @return string[]
	 */
	private static function files(): array {
		$base  = wp_upload_dir()['basedir'];
		$paths = array();
		if ( is_dir( $base ) ) {
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				$paths[] = $file->getPathname();
			}
		}
		sort( $paths );
		return $paths;
	}
}
