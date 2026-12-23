<?php
/**
 * The status header: the first of ten lines that applies (SPEC §8 F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;

/**
 * Reads stored state only and never writes. Texts are plain strings; the screen escapes them.
 */
final class Status {

	/**
	 * The header: colour, line slug, text and fix ('' when SPEC gives none).
	 *
	 * @return array{colour:string,line:string,text:string,fix:string}
	 */
	public static function header(): array {
		$last = get_option( Run::LAST, array() );
		$last = is_array( $last ) ? $last : array();

		if ( is_multisite() && get_site_option( 'perffeed_cleaned' ) ) {
			return self::line( 'red', 'cleaned', __( 'This plugin\'s data was removed from the network with `wp performant-feed cleanup --network`. Delete the plugin now, or deactivate and activate it again to use it.', 'performant-product-feed-diagnostics' ) );
		}
		$error = get_option( Lifecycle::ERROR_OPT );
		if ( ! get_option( Lifecycle::VERSION_OPT ) && $error ) {
			/* translators: %s: the database error. */
			return self::line( 'red', 'tables', sprintf( __( 'The plugin\'s tables could not be created: %s', 'performant-product-feed-diagnostics' ), is_scalar( $error ) ? (string) $error : '' ) );
		}
		if ( CheckJob::waiting() ) {
			$run = Run::read() ?? array();
			/* translators: 1: products done, 2: products in total. */
			$text = __( 'The check is waiting for WordPress to start its next step (%1$d of %2$d products so far). This happens when WP-Cron is switched off or the site blocks requests to itself. You can Cancel it and run `wp performant-feed check` from the command line instead.', 'performant-product-feed-diagnostics' );
			return self::line( 'amber', 'waiting', sprintf( $text, (int) ( $run['done'] ?? 0 ), (int) ( $run['total'] ?? 0 ) ) );
		}
		$stopped = (string) ( $last['stopped'] ?? '' );
		$done    = (int) ( $last['done'] ?? 0 );
		$total   = (int) ( $last['total'] ?? 0 );
		if ( 'cancelled' === $stopped || 'error' === $stopped ) {
			/* translators: 1: products done, 2: products in total. */
			$text = sprintf( __( 'The last check did not finish (%1$d of %2$d products). Check now to run it again.', 'performant-product-feed-diagnostics' ), $done, $total );
			if ( 'error' === $stopped && '' !== (string) ( $last['message'] ?? '' ) ) {
				$text .= ' ' . $last['message'];
			}
			return self::line( 'amber', 'unfinished', $text );
		}
		if ( 'cap' === $stopped ) {
			return self::line( 'amber', 'cap', self::cap_text( $done, $total ), __( 'Raise the cap with the `perffeed_max_items` filter.', 'performant-product-feed-diagnostics' ) );
		}
		$failed = self::failed( $last );
		if ( null !== $failed ) {
			return $failed;
		}
		$changed = Sources::settings()['sources_changed'];
		if ( is_string( $changed ) && '' !== $changed && strtotime( $changed . ' UTC' ) > strtotime( (string) ( $last['started'] ?? '' ) . ' UTC' ) && ! empty( $last ) ) {
			/* translators: %s: a date and time. */
			return self::line( 'amber', 'sources-changed', sprintf( __( 'The sources changed on %s. The results below are from before that. Check now.', 'performant-product-feed-diagnostics' ), self::date( $changed ) ) );
		}
		$unavailable = Sources::unavailable( 'brand' );
		if ( null !== $unavailable ) {
			$fix = __( 'Choose another source on the Sources tab.', 'performant-product-feed-diagnostics' );
			if ( 'brands' === $unavailable['source'] ) {
				return self::line( 'amber', 'source-unavailable', __( 'WooCommerce\'s Brands are switched off, so brand was not checked', 'performant-product-feed-diagnostics' ), $fix );
			}
			/* translators: %s: the attribute's name. */
			return self::line( 'amber', 'source-unavailable', sprintf( __( 'The attribute %s no longer exists, so brand was not checked', 'performant-product-feed-diagnostics' ), $unavailable['label'] ?? '' ), $fix );
		}
		if ( ! empty( $last ) ) {
			return self::finished( $last, $done );
		}
		return self::line( 'grey', 'empty', __( 'Nothing checked yet. Check now reads every published product in this store and compares it with Google\'s product data rules. Nothing leaves this site.', 'performant-product-feed-diagnostics' ) );
	}

	/**
	 * The cap line's text.
	 *
	 * @param int $done  Products checked.
	 * @param int $total Products in total.
	 */
	public static function cap_text( int $done, int $total ): string {
		/* translators: 1: products checked, 2: products in total, 3: the item cap. */
		$text = _n( '%1$d of %2$d product was checked: the check stops at %3$d items', '%1$d of %2$d products were checked: the check stops at %3$d items', $total, 'performant-product-feed-diagnostics' );
		return sprintf( $text, $done, $total, Items::cap() );
	}

	/**
	 * The note shown under the header.
	 */
	public static function note(): string {
		return Rules::note();
	}

	/**
	 * The green line.
	 *
	 * @param array<string, mixed> $last The last run.
	 * @param int                  $done Products checked.
	 * @return array{colour:string,line:string,text:string,fix:string}
	 */
	public static function finished( array $last, int $done ): array {
		$counts = Items::product_counts();
		/* translators: 1: a date and time, 2: products checked, 3: products with errors, 4: products with warnings. */
		$text = _n( 'Last check %1$s: %2$d product checked. %3$d have errors, %4$d have warnings.', 'Last check %1$s: %2$d products checked. %3$d have errors, %4$d have warnings.', $done, 'performant-product-feed-diagnostics' );
		$when = (string) ( $last['finished'] ?? '' );
		return self::line( 'green', 'finished', sprintf( $text, self::date( $when ), $done, $counts['errors'], $counts['warnings'] ) );
	}

	/**
	 * The amber line for products that could not be checked, or null.
	 *
	 * @param array<string, mixed> $last The last run.
	 * @return array{colour:string,line:string,text:string,fix:string}|null
	 */
	public static function failed( array $last ): ?array {
		$count = (int) ( $last['failed_count'] ?? 0 );
		if ( $count < 1 ) {
			return null;
		}
		$ids = array_map(
			static function ( $id ) {
				return '#' . (int) $id;
			},
			array_slice( (array) ( $last['failed_ids'] ?? array() ), 0, 20 )
		);
		/* translators: 1: number of products, 2: their IDs. */
		$text = _n( '%1$d product could not be checked: %2$s', '%1$d products could not be checked: %2$s', $count, 'performant-product-feed-diagnostics' );
		return self::line( 'amber', 'failed', sprintf( $text, $count, implode( ', ', $ids ) ), __( 'Open the product and save it. If it still fails, use Copy diagnostics and ask for help.', 'performant-product-feed-diagnostics' ) );
	}

	/**
	 * A UTC "Y-m-d H:i:s" time in the site's time zone and formats.
	 *
	 * @param string $utc The stored time.
	 */
	private static function date( string $utc ): string {
		$time = strtotime( $utc . ' UTC' );
		return false === $time ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/**
	 * One header.
	 *
	 * @param string $colour red, amber, green or grey.
	 * @param string $line   The line's slug.
	 * @param string $text   The text.
	 * @param string $fix    The fix.
	 * @return array{colour:string,line:string,text:string,fix:string}
	 */
	private static function line( string $colour, string $line, string $text, string $fix = '' ): array {
		return array(
			'colour' => $colour,
			'line'   => $line,
			'text'   => $text,
			'fix'    => $fix,
		);
	}
}
