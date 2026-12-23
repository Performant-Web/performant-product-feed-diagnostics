<?php
/**
 * A per-job lock, atomic and visible to every process (CORE C5, SPEC §8 F1 G1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Core;

/**
 * The lock is the option row perffeed_lock_<job>, value "<token>|<expiry>". It is read and written with
 * direct statements only: an object cache must never hide another process's lock.
 */
final class Lock {

	const PREFIX = 'perffeed_lock_';

	/**
	 * Take the lock.
	 *
	 * @param string $job Job name.
	 * @param int    $ttl Seconds the lock lives.
	 * @return string|null The token, or null when someone else holds it.
	 */
	public static function take( string $job, int $ttl = 120 ): ?string {
		global $wpdb;
		$name  = self::PREFIX . $job;
		$token = wp_generate_uuid4();
		$value = self::value( $token, $ttl );

		$suppressed = $wpdb->suppress_errors( true );
		$taken      = null;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A lock must bypass the object cache.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $value ) );
		if ( 1 === $inserted ) {
			$taken = $token;
		} else {
			$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( is_string( $current ) && self::expiry( $current ) <= time() ) {
				$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $current ) );
				if ( 1 === $updated ) {
					$taken = $token;
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppressed );

		return $taken;
	}

	/**
	 * Extend a lock the caller holds.
	 *
	 * @param string $job   Job name.
	 * @param string $token Token from take().
	 * @param int    $ttl   Seconds from now.
	 */
	public static function renew( string $job, string $token, int $ttl = 120 ): bool {
		global $wpdb;
		$name       = self::PREFIX . $job;
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must bypass the object cache.
		$rows = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s", self::value( $token, $ttl ), $name, $wpdb->esc_like( $token . '|' ) . '%' ) );
		$wpdb->suppress_errors( $suppressed );
		// MySQL reports 0 rows when the value is unchanged (same second), so a match on the token counts.
		return 1 === $rows || ( 0 === $rows && self::holds( $job, $token ) );
	}

	/**
	 * Whether the row still carries this token.
	 *
	 * @param string $job   Job name.
	 * @param string $token Token.
	 */
	private static function holds( string $job, string $token ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must bypass the object cache.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PREFIX . $job ) );
		$wpdb->suppress_errors( $suppressed );
		return is_string( $value ) && str_starts_with( $value, $token . '|' );
	}

	/**
	 * Give up a lock the caller holds.
	 *
	 * @param string $job   Job name.
	 * @param string $token Token from take().
	 */
	public static function release( string $job, string $token ): bool {
		global $wpdb;
		$name       = self::PREFIX . $job;
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must bypass the object cache.
		$rows = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", $name, $wpdb->esc_like( $token . '|' ) . '%' ) );
		$wpdb->suppress_errors( $suppressed );
		return 1 === $rows;
	}

	/**
	 * Whether the lock exists and has not run out.
	 *
	 * @param string $job Job name.
	 */
	public static function held( string $job ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must bypass the object cache.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PREFIX . $job ) );
		$wpdb->suppress_errors( $suppressed );
		return is_string( $value ) && self::expiry( $value ) > time();
	}

	/**
	 * Delete the lock row whoever holds it (uninstall).
	 *
	 * @param string $job Job name.
	 */
	public static function clear( string $job ): void {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must bypass the object cache.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::PREFIX . $job ) );
		$wpdb->suppress_errors( $suppressed );
		wp_cache_delete( self::PREFIX . $job, 'options' );
	}

	/**
	 * The stored value.
	 *
	 * @param string $token Token.
	 * @param int    $ttl   Seconds.
	 */
	private static function value( string $token, int $ttl ): string {
		return $token . '|' . ( time() + $ttl );
	}

	/**
	 * The expiry in a stored value.
	 *
	 * @param string $value Stored value.
	 */
	private static function expiry( string $value ): int {
		$parts = explode( '|', $value );
		return (int) end( $parts );
	}
}
