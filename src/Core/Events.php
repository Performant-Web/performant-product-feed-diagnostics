<?php
/**
 * The event log: run summaries, products that could not be checked, saved settings (CORE C6, SPEC §9).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Core;

/**
 * One option, perffeed_log, holding a JSON list with the newest entry last. It is read with a direct
 * statement because another process may have written it, and written once per record.
 */
final class Events {

	const OPTION      = 'perffeed_log';
	const MAX_ENTRIES = 500;
	const MAX_DAYS    = 30;
	const MAX_MESSAGE = 190;

	/**
	 * Record one entry. A failed write is ignored: the log must never stop a run.
	 *
	 * @param string                     $kind       run, product or settings.
	 * @param string                     $result     ok, cancelled, cap, error, failed, died or saved.
	 * @param int|null                   $product_id Product ID only, never a name, address or GTIN.
	 * @param array<string, scalar|null> $data       Flat scalars: counts, a source kind, a short message.
	 */
	public static function record( string $kind, string $result, ?int $product_id = null, array $data = array() ): void {
		$now     = time();
		$entries = self::kept( self::read(), $now );

		$entries[] = array(
			'time'       => gmdate( 'Y-m-d H:i:s', $now ),
			'kind'       => $kind,
			'result'     => $result,
			'product_id' => $product_id,
			'data'       => array_map( array( self::class, 'short' ), $data ),
		);

		$json = wp_json_encode( array_slice( $entries, -self::MAX_ENTRIES ) );
		if ( is_string( $json ) ) {
			self::write( $json );
		}
	}

	/**
	 * Store the list in one statement, so a record costs two queries at most. Autoload stays off.
	 *
	 * @param string $json The whole list.
	 */
	private static function write( string $json ): void {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- One upsert; update_option would read the row again first.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off') ON DUPLICATE KEY UPDATE option_value = %s", self::OPTION, $json, $json ) );
		$wpdb->suppress_errors( $suppressed );
		wp_cache_delete( self::OPTION, 'options' );
	}

	/**
	 * Record a failed product or run, with its message cut to 190 characters.
	 *
	 * @param string   $kind       run or product.
	 * @param string   $message    What went wrong.
	 * @param int|null $product_id The product, if any.
	 */
	public static function failure( string $kind, string $message, ?int $product_id = null ): void {
		self::record( $kind, 'failed', $product_id, array( 'message' => $message ) );
	}

	/**
	 * The newest entries, newest first.
	 *
	 * @param int $limit How many to return.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 20 ): array {
		return array_slice( array_reverse( self::read() ), 0, max( 0, $limit ) );
	}

	/**
	 * How many entries the log holds.
	 */
	public static function count(): int {
		return count( self::read() );
	}

	/**
	 * Entries newer than the retention window, in their stored order.
	 *
	 * @param array<int, mixed> $entries Stored entries, checked one by one.
	 * @param int               $now     Unix time.
	 * @return array<int, mixed>
	 */
	private static function kept( array $entries, int $now ): array {
		$cutoff = $now - self::MAX_DAYS * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				$entries,
				static function ( $entry ) use ( $cutoff ) {
					return is_array( $entry ) && isset( $entry['time'] ) && strtotime( $entry['time'] . ' UTC' ) >= $cutoff;
				}
			)
		);
	}

	/**
	 * The stored list, read straight from the options table. An unreadable value is an empty log.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function read(): array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bypasses the object cache, as the lock does.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
		$wpdb->suppress_errors( $suppressed );

		$list = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Cut a string value to the message length; other scalars pass through.
	 *
	 * @param mixed $value A value from the caller's data.
	 * @return mixed
	 */
	private static function short( $value ) {
		return is_string( $value ) ? mb_substr( $value, 0, self::MAX_MESSAGE ) : $value;
	}
}
