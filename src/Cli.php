<?php
/**
 * The wp performant-feed commands (SPEC §8 F6, §9).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use Performant\ProductFeedDiagnostics\Core\Events;
use WP_CLI;

/**
 * Read the checked problems and check one product from the shell. The person at the shell is the owner,
 * so there is no capability check.
 */
final class Cli {

	const COLUMNS = array( 'product_id', 'item_id', 'kind', 'name', 'rule', 'level', 'detail', 'checked' );
	const FORMATS = array( 'table', 'json', 'csv' );

	/**
	 * Lists the problems found by the last checks.
	 *
	 * ## OPTIONS
	 *
	 * [--level=<level>]
	 * : Only error or warning problems.
	 *
	 * [--rule=<rule>]
	 * : Only this rule, for example gtin-format.
	 *
	 * [--product=<id>]
	 * : Only this product and its variations.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-feed list --level=error --format=csv
	 *
	 * @subcommand list
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function list_( $args, $assoc ): void {
		unset( $args );
		self::prepare();
		$level   = (string) ( $assoc['level'] ?? '' );
		$rule    = (string) ( $assoc['rule'] ?? '' );
		$format  = (string) ( $assoc['format'] ?? 'table' );
		$product = self::product_arg( $assoc );
		if ( ( '' !== $level && ! in_array( $level, array( 'error', 'warning' ), true ) ) || ( '' !== $rule && ! in_array( $rule, Rules::slugs(), true ) ) || ! in_array( $format, self::FORMATS, true ) || null === $product ) {
			self::usage( __( 'Use --level=error or warning, a known --rule, --format=table, json or csv, and a --product that is a positive number.', 'performant-product-feed-diagnostics' ) );
		}
		self::render( Items::problem_rows( $level, $rule, (int) $product ), $format );
	}

	/**
	 * Checks one product and its variations now.
	 *
	 * ## OPTIONS
	 *
	 * --product=<id>
	 * : The product to check.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-feed check --product=123
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function check( $args, $assoc ): void {
		unset( $args );
		self::prepare();
		$id = (int) self::product_arg( $assoc );
		if ( ! $id ) {
			self::usage( __( 'Use --product=<id>, a positive number.', 'performant-product-feed-diagnostics' ) );
		}
		$product = wc_get_product( $id );
		$kind    = $product && Catalogue::is_product( $product ) ? Catalogue::kind( $product ) : null;
		if ( null === $kind ) {
			/* translators: %d: a product ID */
			self::usage( sprintf( __( "Product #%d can't be checked: it is not a published product, or it is grouped.", 'performant-product-feed-diagnostics' ), $id ) );
		}
		$failed = '';
		$done   = array( 'result' => '' );
		try {
			$done = Recheck::product( $id, 0, 0 );
		} catch ( \Throwable $e ) {
			$failed = $e->getMessage();
			Events::failure( 'product', $failed, $id );
		}
		if ( '' !== $failed ) {
			WP_CLI::error( $failed );
		}
		if ( 'cap' === $done['result'] ) {
			/* translators: %d: the item cap */
			WP_CLI::warning( sprintf( __( 'The check is at its cap of %d items, so this product was not checked.', 'performant-product-feed-diagnostics' ), Items::cap() ) );
			return;
		}
		self::render( Items::problem_rows( '', '', $id ), 'table' );
		$variations = Catalogue::VARIABLE === $kind ? count( Catalogue::variation_ids( $id ) ) : 0;
		/* translators: 1: a product ID, 2: a number of variations */
		WP_CLI::success( sprintf( _n( 'Checked product #%1$d and %2$d variation.', 'Checked product #%1$d and %2$d variations.', $variations, 'performant-product-feed-diagnostics' ), $id, $variations ) );
	}

	/**
	 * The tables must exist, and the network's data must not have been removed (SPEC §11, §14).
	 */
	private static function prepare(): void {
		if ( is_multisite() && get_site_option( 'perffeed_cleaned' ) ) {
			WP_CLI::error( __( "This plugin's data was removed from the network.", 'performant-product-feed-diagnostics' ) );
		}
		$error = Lifecycle::ensure();
		if ( '' !== $error || ! Items::ready() ) {
			$stored = (string) get_option( Lifecycle::ERROR_OPT, '' );
			WP_CLI::error( '' !== $stored ? $stored : ( '' !== $error ? $error : __( 'The tables could not be created.', 'performant-product-feed-diagnostics' ) ) );
		}
	}

	/**
	 * The --product value: 0 when absent, null when it is not a positive whole number.
	 *
	 * @param array<string, mixed> $assoc Options.
	 */
	private static function product_arg( array $assoc ): ?int {
		if ( ! isset( $assoc['product'] ) ) {
			return 0;
		}
		$raw = (string) $assoc['product'];
		return ctype_digit( $raw ) && (int) $raw > 0 ? (int) $raw : null;
	}

	/**
	 * Print a wrong-argument message and stop with exit code 2.
	 *
	 * @param string $message What to tell the person.
	 */
	private static function usage( string $message ): void {
		WP_CLI::error( $message, false );
		WP_CLI::halt( 2 );
	}

	/**
	 * Print problem rows in the chosen format.
	 *
	 * @param array<int, array<string, mixed>> $rows   Rows from Items::problem_rows().
	 * @param string                           $format table, json or csv.
	 */
	private static function render( array $rows, string $format ): void {
		if ( ! $rows && 'table' === $format ) {
			WP_CLI::line( __( 'No problems found.', 'performant-product-feed-diagnostics' ) );
			return;
		}
		\WP_CLI\Utils\format_items( $format, $rows, self::COLUMNS );
	}
}
