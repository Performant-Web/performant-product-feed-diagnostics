<?php
/**
 * The diagnostics block: the Copy diagnostics text and our section in Site Health → Info (SPEC §8 F5, CORE C8).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Status;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Rules;
use Performant\ProductFeedDiagnostics\Sources;
use Performant\ProductFeedDiagnostics\Status;

/**
 * Part of the Status component. Reads stored state only. Nothing personal: no product name, address,
 * GTIN, brand, source key or attribute name, and no quoted text from a database message.
 */
final class Diagnostics {

	const SECTION = 'performant-product-feed-diagnostics';

	/**
	 * The fields, in order.
	 *
	 * @param array<string, mixed> $known What the caller has read already (the screen reads the status and the run once: keys header and run); anything missing is read here.
	 * @return list<array{label:string,value:string}>
	 */
	public static function fields( array $known = array() ): array {
		$settings = Sources::settings();
		$run      = array_key_exists( 'run', $known ) ? $known['run'] : Run::read();
		$fields   = array_merge( self::common(), self::woocommerce(), self::job( $run ) );

		$fields[] = self::field( 'Last run', self::last_run() );
		$counts   = Items::kind_and_rule_counts();
		$kinds    = array_merge( array_fill_keys( array( 'simple', 'variable', 'variation' ), 0 ), $counts['kinds'] );
		$fields[] = self::field( 'Items by kind', self::pairs( $kinds ) );
		// The rows are the sum of the kinds, so no fourth query is spent on a count.
		$fields[] = self::field( 'Items', Items::ready() ? array_sum( $kinds ) . ' of ' . Items::cap() : 'not created' );
		$fields[] = self::field( 'Problems by rule', self::pairs( array_merge( array_fill_keys( Rules::slugs(), 0 ), $counts['rules'] ) ) );
		$fields[] = self::field( 'Brand source', self::kind_of( $settings['brand_source'] ) );
		$fields[] = self::field( 'GTIN source', self::kind_of( $settings['gtin_source'] ) );
		$fields[] = self::field( 'Warn about missing GTIN', $settings['warn_missing_gtin'] ? 'yes' : 'no' );
		$fields[] = self::field( 'Keep data', $settings['keep_data'] ? 'yes' : 'no' );

		$header   = $known['header'] ?? Status::header();
		$fields[] = self::field( 'Status', self::mask( trim( $header['colour'] . ': ' . $header['text'] . ' ' . $header['fix'] ) ) );
		$fields[] = self::field( 'Log', self::log() );
		return $fields;
	}

	/**
	 * The text to copy: one "Label: value" line per field, a multi-line value indented two spaces.
	 *
	 * @param array<string, mixed> $known What the caller has read already; see fields().
	 */
	public static function text( array $known = array() ): string {
		$lines = array();
		foreach ( self::fields( $known ) as $field ) {
			$value = $field['value'];
			if ( false !== strpos( $value, "\n" ) ) {
				$value = "\n  " . str_replace( "\n", "\n  ", $value );
			}
			$lines[] = $field['label'] . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Our section for Site Health → Info (the debug_information filter).
	 *
	 * @param mixed $info The sections so far.
	 * @return array<string, mixed>
	 */
	public static function site_health( $info ): array {
		$info   = is_array( $info ) ? $info : array();
		$fields = array();
		foreach ( self::fields() as $field ) {
			$fields[ sanitize_key( str_replace( ' ', '-', $field['label'] ) ) ] = array(
				'label' => $field['label'],
				'value' => $field['value'],
			);
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Product Feed Diagnostics', 'performant-product-feed-diagnostics' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The common lines (CORE C8).
	 *
	 * @return list<array{label:string,value:string}>
	 */
	private static function common(): array {
		global $wpdb;
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$home   = wp_parse_url( home_url() );
		$theme  = wp_get_theme();
		return array(
			self::field( 'Plugin version', PERFFEED_VERSION ),
			self::field( 'WordPress', get_bloginfo( 'version' ) ),
			self::field( 'PHP', PHP_VERSION ),
			self::field( 'Database', (string) $wpdb->db_server_info() ),
			self::field( 'Web server', '' === $server ? 'unknown' : $server ),
			self::field( 'Site', ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ) ),
			self::field( 'Multisite', is_multisite() ? 'yes' : 'no' ),
			self::field( 'Active theme', $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ),
			self::field( 'Active plugins', implode( "\n", self::plugins() ) ),
		);
	}

	/**
	 * Active plugins, names and versions, sorted; network-active included.
	 *
	 * @return list<string>
	 */
	private static function plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all   = get_plugins();
		$lines = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$lines[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		sort( $lines );
		return $lines;
	}

	/**
	 * WooCommerce and the Brands taxonomy.
	 *
	 * @return list<array{label:string,value:string}>
	 */
	private static function woocommerce(): array {
		$version = function_exists( 'WC' ) ? (string) WC()->version : 'not active';
		return array(
			self::field( 'WooCommerce', $version ),
			self::field( 'Brands taxonomy', taxonomy_exists( Sources::BRAND_TAXONOMY ) ? 'yes' : 'no' ),
		);
	}

	/**
	 * The runner and whether a check is running.
	 *
	 * @param array<string, mixed>|null $run The run in progress.
	 * @return list<array{label:string,value:string}>
	 */
	private static function job( ?array $run ): array {
		$running = null === $run ? 'no' : 'yes (' . (int) ( $run['done'] ?? 0 ) . ' of ' . (int) ( $run['total'] ?? 0 ) . ')';
		return array(
			self::field( 'Job runner', Jobs::runner() ),
			self::field( 'Check running', $running ),
		);
	}

	/**
	 * The last run, or "never".
	 */
	private static function last_run(): string {
		$last = get_option( Run::LAST, array() );
		if ( ! is_array( $last ) || empty( $last ) ) {
			return 'never';
		}
		$lines   = array(
			'started ' . self::scalar( $last['started'] ?? '' ),
			'finished ' . self::scalar( $last['finished'] ?? '' ),
			'products ' . (int) ( $last['done'] ?? 0 ) . ' of ' . (int) ( $last['total'] ?? 0 ),
			'items ' . (int) ( $last['items'] ?? 0 ),
			'stopped ' . self::scalar( $last['stopped'] ?? '' ),
		);
		$message = self::scalar( $last['message'] ?? '' );
		if ( '' !== $message ) {
			$lines[] = 'message ' . self::mask( $message );
		}
		$ids     = array_map(
			static function ( $id ) {
				return '#' . (int) $id;
			},
			(array) ( $last['failed_ids'] ?? array() )
		);
		$lines[] = trim( 'failed ' . (int) ( $last['failed_count'] ?? 0 ) . ' ' . implode( ' ', $ids ) );
		return implode( "\n", $lines );
	}

	/**
	 * The newest 20 log lines: time, kind, result and product ID; counts only, never the message.
	 */
	private static function log(): string {
		$lines = array();
		foreach ( Events::recent( 20 ) as $entry ) {
			$line = self::scalar( $entry['time'] ?? '' ) . ' ' . self::scalar( $entry['kind'] ?? '' ) . ' ' . self::scalar( $entry['result'] ?? '' );
			if ( ! empty( $entry['product_id'] ) ) {
				$line .= ' #' . (int) $entry['product_id'];
			}
			$data = is_array( $entry['data'] ?? null ) ? $entry['data'] : array();
			foreach ( array( 'done', 'total', 'items', 'failed' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ) {
					$line .= ' ' . $key . '=' . (int) $data[ $key ];
				}
			}
			$lines[] = $line;
		}
		return array() === $lines ? 'none' : implode( "\n", $lines );
	}

	/**
	 * The part of a source before the colon.
	 *
	 * @param string $source For example "meta:_my_gtin".
	 */
	private static function kind_of( string $source ): string {
		return explode( ':', $source, 2 )[0];
	}

	/**
	 * "name count" lines.
	 *
	 * @param array<string, int> $counts Counts by name.
	 */
	private static function pairs( array $counts ): string {
		$lines = array();
		foreach ( $counts as $name => $count ) {
			$lines[] = $name . ' ' . (int) $count;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Replace every quoted span with '…': a database message can quote stored text.
	 *
	 * @param string $text The text.
	 */
	private static function mask( string $text ): string {
		return (string) preg_replace( '/\'[^\']*\'|"[^"]*"|`[^`]*`/', "'…'", $text );
	}

	/**
	 * A stored value as a short string.
	 *
	 * @param mixed $value A stored value.
	 */
	private static function scalar( $value ): string {
		return is_scalar( $value ) ? (string) preg_replace( '/\s+/', ' ', (string) $value ) : '';
	}

	/**
	 * One field.
	 *
	 * @param string     $label The label.
	 * @param string|int $value The value.
	 * @return array{label:string,value:string}
	 */
	private static function field( string $label, $value ): array {
		return array(
			'label' => $label,
			'value' => (string) $value,
		);
	}
}
