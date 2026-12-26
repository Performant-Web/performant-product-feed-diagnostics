<?php
/**
 * Creates, versions and removes the plugin's two tables per site (SPEC §9, §11, §14).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;

/**
 * Activation, schema version, multisite site hooks and uninstall.
 */
final class Lifecycle {

	const DB_VERSION   = 1;
	const VERSION_OPT  = 'perffeed_db_version';
	const ERROR_OPT    = 'perffeed_table_error';
	const SETTINGS_OPT = 'perffeed_settings';
	const CLEANED_OPT  = 'perffeed_cleaned';

	/**
	 * Hook the multisite site events.
	 */
	public static function register(): void {
		add_action( 'wp_initialize_site', array( self::class, 'on_initialize_site' ), 20 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_uninitialize_site' ) );
	}

	/**
	 * Name of the items table on the current site.
	 */
	public static function items_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perffeed_items';
	}

	/**
	 * Name of the problems table on the current site.
	 */
	public static function problems_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perffeed_problems';
	}

	/**
	 * Activation: install on a single site. Network activation installs nothing (SPEC §11).
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() ) {
			delete_site_option( self::CLEANED_OPT );
		}
		if ( $network_wide ) {
			return;
		}
		self::install();
	}

	/**
	 * Deactivation: stop a running check as Cancel does. Keeps the tables, the settings and the log.
	 * On a network, walks the sites in chunks of 100 until 20 seconds have passed (SPEC §14).
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			CheckJob::cancel();
			Schedule::remove();
			return;
		}
		$began  = time();
		$offset = 0;
		$more   = true;
		while ( $more ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 100,
					'offset' => $offset,
				)
			);
			foreach ( $sites as $site_id ) {
				if ( time() - $began >= 20 ) {
					return;
				}
				switch_to_blog( (int) $site_id );
				CheckJob::cancel();
				Schedule::remove();
				restore_current_blog();
			}
			$offset += 100;
			$more    = 100 === count( $sites );
		}
	}

	/**
	 * Create or migrate both tables on the current site; record the version only when both exist.
	 *
	 * @return string Empty on success, otherwise the error.
	 */
	public static function install(): string {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$suppressed = $wpdb->suppress_errors( true );

		dbDelta( self::schema() );
		$error = (string) $wpdb->last_error;

		foreach ( array( self::items_table(), self::problems_table() ) as $table ) {
			if ( ! self::table_exists( $table ) ) {
				if ( '' === $error ) {
					/* translators: %s: table name. */
					$error = sprintf( 'The table %s was not created.', $table );
				}
				break;
			}
		}
		$wpdb->suppress_errors( $suppressed );

		if ( '' !== $error ) {
			update_option( self::ERROR_OPT, $error, false );
			return $error;
		}

		self::migrate( (int) get_option( self::VERSION_OPT, 0 ) );
		update_option( self::VERSION_OPT, self::DB_VERSION, true );
		delete_option( self::ERROR_OPT );
		return '';
	}

	/**
	 * Install when this site's tables are missing or old. A current site costs no query.
	 *
	 * @return string Empty on success or when nothing was needed, otherwise the error.
	 */
	public static function ensure(): string {
		if ( self::cleaned() ) {
			return __( "This plugin's data was removed from the network.", 'performant-product-feed-diagnostics' );
		}
		if ( (int) get_option( self::VERSION_OPT, 0 ) >= self::DB_VERSION ) {
			return '';
		}
		return self::install();
	}

	/**
	 * A new site on a network where both plugins are network-active gets its tables.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function on_initialize_site( $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( self::cleaned() ) {
			return;
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PERFFEED_FILE ) ) || ! is_plugin_active_for_network( 'woocommerce/woocommerce.php' ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * A deleted site loses its tables.
	 *
	 * @param \WP_Site $site The site being deleted.
	 */
	public static function on_uninitialize_site( $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::drop_tables();
		restore_current_blog();
	}

	/**
	 * Whether `wp performant-feed cleanup --network` removed the network's data (SPEC §14). One query once per request.
	 */
	public static function cleaned(): bool {
		return is_multisite() && (bool) get_site_option( self::CLEANED_OPT );
	}

	/**
	 * Remove the data from every site, 100 at a time, as uninstall does, then set perffeed_cleaned (SPEC §14).
	 *
	 * @param callable|null $tick Called once per site.
	 * @return array{sites: int, kept: int} The sites walked, and those that kept their data.
	 */
	public static function cleanup_network( ?callable $tick = null ): array {
		$sites  = 0;
		$kept   = 0;
		$offset = 0;
		$more   = true;
		while ( $more ) {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => 100,
					'offset'  => $offset,
					'orderby' => 'id',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				CheckJob::cancel();
				$raw      = get_option( self::SETTINGS_OPT, '' );
				$settings = is_string( $raw ) ? json_decode( $raw, true ) : null;
				$kept    += is_array( $settings ) && ! empty( $settings['keep_data'] ) ? 1 : 0;
				self::uninstall();
				restore_current_blog();
				++$sites;
				if ( null !== $tick ) {
					call_user_func( $tick );
				}
			}
			$offset += 100;
			$more    = 100 === count( $ids );
		}
		update_site_option( self::CLEANED_OPT, time() );
		return array(
			'sites' => $sites,
			'kept'  => $kept,
		);
	}

	/**
	 * Uninstall for the current site, honouring "Keep data" (SPEC §14).
	 */
	public static function uninstall(): void {
		$raw      = get_option( self::SETTINGS_OPT, '' );
		$settings = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$keep     = is_array( $settings ) && ! empty( $settings['keep_data'] );

		delete_option( 'perffeed_run' );
		delete_option( self::ERROR_OPT );
		Jobs::uninstall( 'perffeed_check_batch', 'check' );
		if ( $keep ) {
			return;
		}
		self::drop_tables();
		delete_option( self::SETTINGS_OPT );
		delete_option( self::VERSION_OPT );
		delete_option( 'perffeed_last_run' );
		delete_option( Events::OPTION );
	}

	/**
	 * Drop both tables of the current site.
	 */
	private static function drop_tables(): void {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		foreach ( array( self::items_table(), self::problems_table() ) as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name.
		}
		$wpdb->suppress_errors( $suppressed );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
		return $found === $table;
	}

	/**
	 * Migrations: version => callable, run in order for sites below that version. None yet: v0.1 is version 1.
	 *
	 * @return array<int, callable>
	 */
	private static function migrations(): array {
		return apply_filters( 'perffeed_migrations', array() );
	}

	/**
	 * Run the migrations above the stored version.
	 *
	 * @param int $from Stored version.
	 */
	private static function migrate( int $from ): void {
		foreach ( self::migrations() as $version => $callback ) {
			if ( $version > $from ) {
				call_user_func( $callback );
			}
		}
	}

	/**
	 * The CREATE TABLE statements, SPEC §9.
	 */
	private static function schema(): string {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$items   = self::items_table();
		$probs   = self::problems_table();

		return "CREATE TABLE {$items} (
  item_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  kind varchar(10) NOT NULL,
  errors tinyint(3) unsigned NOT NULL DEFAULT 0,
  warnings tinyint(3) unsigned NOT NULL DEFAULT 0,
  checked datetime NOT NULL,
  PRIMARY KEY  (item_id),
  KEY product_item (product_id,item_id),
  KEY errors_product (errors,product_id),
  KEY warnings_product (warnings,product_id),
  KEY checked (checked)
) {$charset};
CREATE TABLE {$probs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  item_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  rule varchar(24) NOT NULL,
  level varchar(8) NOT NULL,
  detail varchar(190) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY item_rule (item_id,rule),
  KEY rule_product (rule,product_id),
  KEY product_id (product_id)
) {$charset};";
	}
}
