<?php
/**
 * The running check: the option perffeed_run and the ending of a run (SPEC §8 F1, "The run").
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Jobs;

use Performant\ProductFeedDiagnostics\Core\Events;

/**
 * Every read is a direct SELECT and every write compares the string last read or written, so no object
 * cache can hide another process and a deleted run is never re-created.
 */
final class Run {

	const OPTION = 'perffeed_run';
	const LAST   = 'perffeed_last_run';

	/**
	 * The exact string last read or written, which the next write compares.
	 *
	 * @var string|null
	 */
	private static $last = null;

	/**
	 * The stored string, read directly.
	 */
	public static function raw(): ?string {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$value      = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A run must bypass the object cache.
		$wpdb->suppress_errors( $suppressed );
		self::$last = is_string( $value ) ? $value : null;
		return self::$last;
	}

	/**
	 * The run, or null when none is in progress.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function read(): ?array {
		$raw = self::raw();
		if ( null === $raw ) {
			return null;
		}
		$run = json_decode( $raw, true );
		return is_array( $run ) ? $run : null;
	}

	/**
	 * Create the run; fails when one exists.
	 *
	 * @param array<string, mixed> $run The run.
	 */
	public static function create( array $run ): bool {
		global $wpdb;
		$json = wp_json_encode( $run );
		if ( ! is_string( $json ) ) {
			return false;
		}
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::OPTION, $json ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A run must bypass the object cache.
		$wpdb->suppress_errors( $suppressed );
		if ( 1 !== $rows ) {
			return false;
		}
		self::$last = $json;
		return true;
	}

	/**
	 * Write the run, raising seq by one, only when the stored string is still the one last read or written.
	 *
	 * @param array<string, mixed> $run The run; its seq is raised when the write succeeds.
	 * @return bool|null True when written, null when the run is gone, false on a database error.
	 */
	public static function write( array &$run ): ?bool {
		global $wpdb;
		if ( null === self::$last ) {
			return null;
		}
		$next        = $run;
		$next['seq'] = (int) ( $run['seq'] ?? 0 ) + 1;
		$json        = wp_json_encode( $next );
		if ( ! is_string( $json ) ) {
			return false;
		}
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $json, self::OPTION, self::$last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A run must bypass the object cache.
		$wpdb->suppress_errors( $suppressed );
		if ( false === $rows ) {
			return false;
		}
		if ( 0 === $rows ) {
			self::$last = null;
			return null;
		}
		self::$last = $json;
		$run        = $next;
		return true;
	}

	/**
	 * End the run: the conditional DELETE, then, only if it removed the row, the last-run record and
	 * the one summary entry.
	 *
	 * @param string $stopped none, cap, error or cancelled.
	 * @param string $message The database's message when stopped is error.
	 */
	public static function end( string $stopped, string $message = '' ): bool {
		global $wpdb;
		$run = is_string( self::$last ) ? json_decode( self::$last, true ) : null;
		if ( ! is_array( $run ) ) {
			return false;
		}
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::OPTION, self::$last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A run must bypass the object cache.
		$wpdb->suppress_errors( $suppressed );
		self::$last = null;
		if ( 1 !== $rows ) {
			return false;
		}
		self::record( $run, $stopped, $message );
		return true;
	}

	/**
	 * Cancel: a plain DELETE without the lock; only when it removed a row, the last-run record and the summary entry.
	 *
	 * @return string|null The cancelled run's id, or null when this call removed nothing.
	 */
	public static function cancel(): ?string {
		global $wpdb;
		$run = self::read();
		if ( null === $run ) {
			return null;
		}
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A run must bypass the object cache.
		$wpdb->suppress_errors( $suppressed );
		self::$last = null;
		if ( 1 !== $rows ) {
			return null;
		}
		self::record( $run, 'cancelled', '' );
		return (string) ( $run['id'] ?? '' );
	}

	/**
	 * The last-run record and the summary entry of a run that was just removed.
	 *
	 * @param array<string, mixed> $run     The run.
	 * @param string               $stopped none, cap, error or cancelled.
	 * @param string               $message The database's message when stopped is error.
	 */
	private static function record( array $run, string $stopped, string $message ): void {
		$failed = is_array( $run['failed'] ?? null ) ? $run['failed'] : array();
		$counts = array(
			'done'  => (int) ( $run['done'] ?? 0 ),
			'total' => (int) ( $run['total'] ?? 0 ),
			'items' => (int) ( $run['items'] ?? 0 ),
		);
		update_option(
			self::LAST,
			array_merge(
				array(
					'finished' => gmdate( 'Y-m-d H:i:s' ),
					'started'  => (string) ( $run['started'] ?? '' ),
				),
				$counts,
				array(
					'stopped'      => $stopped,
					'message'      => 'error' === $stopped ? $message : '',
					'failed_count' => (int) ( $failed['count'] ?? 0 ),
					'failed_ids'   => array_map( 'intval', (array) ( $failed['ids'] ?? array() ) ),
				)
			),
			false
		);
		Events::record(
			'run',
			'none' === $stopped ? 'ok' : $stopped,
			null,
			array_merge( $counts, array( 'failed' => (int) ( $failed['count'] ?? 0 ) ) )
		);
	}
}
