<?php
/**
 * The wp performant-feed commands (SPEC §8 F6, §9).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Jobs\Batch;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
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
	 * [--search=<text>]
	 * : Only products whose name contains the text, or whose ID or a variation's ID is the text.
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
	 *     wp performant-feed list --search=mug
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
		$search = self::search_arg( $assoc );
		self::render( Items::problem_rows( $level, $rule, (int) $product, $search ), $format );
	}

	/**
	 * Checks every published product, or one product and its variations, now.
	 *
	 * Without --product it runs a whole check in this process, with a progress bar. It exits 0 when it ended
	 * (also at the item cap), and 1 when it could not start, was cancelled, stopped, or a product could not be checked.
	 * Problems found do not change the exit code. It lists what the plugin could read, not what Google decides.
	 *
	 * ## OPTIONS
	 *
	 * [--product=<id>]
	 * : Check only this product.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-feed check
	 *     wp performant-feed check --product=123
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function check( $args, $assoc ): void {
		unset( $args );
		self::prepare();
		if ( ! isset( $assoc['product'] ) ) {
			self::run();
			return;
		}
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
	 * Removes the plugin's data from every site of a network, 100 sites at a time.
	 *
	 * For a network too large for uninstall to walk. Does for each site what uninstall does (a site with
	 * Keep data on keeps its data), then marks the network as cleaned. Delete the plugin afterwards.
	 *
	 * ## OPTIONS
	 *
	 * --network
	 * : Required, so the command can't be run by accident.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-feed cleanup --network
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function cleanup( $args, $assoc ): void {
		unset( $args );
		if ( empty( $assoc['network'] ) ) {
			self::usage( __( "Add --network: this command removes the plugin's data from every site of the network.", 'performant-product-feed-diagnostics' ) );
		}
		if ( ! is_multisite() ) {
			self::usage( __( 'This site is not a network. Delete the plugin from the Plugins screen to remove its data.', 'performant-product-feed-diagnostics' ) );
		}
		$bar    = \WP_CLI\Utils\make_progress_bar( __( 'Removing data', 'performant-product-feed-diagnostics' ), (int) get_sites( array( 'count' => true ) ) );
		$result = Lifecycle::cleanup_network(
			static function () use ( $bar ): void {
				$bar->tick();
			}
		);
		$bar->finish();
		/* translators: 1: number of sites, 2: number of sites that kept their data */
		WP_CLI::success( sprintf( __( "Removed this plugin's data from %1\$d sites. %2\$d kept it because Keep data was on. Delete the plugin now, or deactivate and activate it again to use it.", 'performant-product-feed-diagnostics' ), $result['sites'], $result['kept'] ) );
	}

	/**
	 * A whole run in this process: it takes the lock, drives every batch itself and queues none (F6, F1 steps 1 and 8).
	 */
	private static function run(): void {
		$token = null;
		if ( 'resumed' === CheckJob::revive( true ) ) {
			$token = CheckJob::take_cli_token();
		} elseif ( 202 === CheckJob::start( false )['status'] ) {
			$token = CheckJob::take_cli_token();
		}
		$run = null !== $token ? Run::read() : null;
		if ( null === $token || null === $run ) {
			if ( null !== $token ) {
				Lock::release( CheckJob::JOB, $token );
			}
			WP_CLI::error( __( 'A check is already running.', 'performant-product-feed-diagnostics' ) );
			return;
		}
		$id = (string) $run['id'];
		Jobs::remove( CheckJob::HOOK, array( $id ) );
		$bar = \WP_CLI\Utils\make_progress_bar( __( 'Checking products', 'performant-product-feed-diagnostics' ), (int) $run['total'] );
		$bar->tick( (int) $run['done'] );
		$seen = (int) $run['done'];
		try {
			do {
				if ( ! Lock::renew( CheckJob::JOB, $token ) ) {
					$outcome = 'lost';
					break;
				}
				$outcome = ( new Batch() )->run( $id, $token, false );
				$done    = (int) ( Run::read()['done'] ?? $seen );
				if ( $done > $seen ) {
					$bar->tick( $done - $seen );
					$seen = $done;
				}
			} while ( 'more' === $outcome );
		} finally {
			Lock::release( CheckJob::JOB, $token );
		}
		$bar->finish();
		self::ending( $outcome );
	}

	/**
	 * Say how the run ended, with the texts the screen shows (F6 exit codes).
	 *
	 * @param string $outcome ended, gone or lost.
	 */
	private static function ending( string $outcome ): void {
		if ( 'lost' === $outcome ) {
			WP_CLI::error( __( 'The check stopped: another process took over its lock.', 'performant-product-feed-diagnostics' ) );
		}
		$last    = get_option( Run::LAST, array() );
		$last    = is_array( $last ) ? $last : array();
		$stopped = (string) ( $last['stopped'] ?? '' );
		if ( 'gone' === $outcome || 'cancelled' === $stopped ) {
			WP_CLI::error( __( 'The check was cancelled.', 'performant-product-feed-diagnostics' ) );
		}
		if ( 'error' === $stopped ) {
			/* translators: %s: the reason */
			WP_CLI::error( sprintf( __( 'The check stopped: %s', 'performant-product-feed-diagnostics' ), (string) ( $last['message'] ?? '' ) ) );
		}
		$done = (int) ( $last['done'] ?? 0 );
		if ( 'cap' === $stopped ) {
			WP_CLI::warning( Status::cap_text( $done, (int) ( $last['total'] ?? 0 ) ) );
		}
		$summary = Status::finished( $last, $done )['text'];
		$failed  = Status::failed( $last );
		if ( null !== $failed ) {
			WP_CLI::line( $summary );
			WP_CLI::error( $failed['text'] );
		}
		WP_CLI::success( $summary );
	}

	/**
	 * The tables must exist, and the network's data must not have been removed (SPEC §11, §14).
	 */
	private static function prepare(): void {
		if ( Lifecycle::cleaned() ) {
			WP_CLI::error( __( "This plugin's data was removed from the network.", 'performant-product-feed-diagnostics' ) );
		}
		$error = Lifecycle::ensure();
		if ( '' !== $error || ! Items::ready() ) {
			$stored = (string) get_option( Lifecycle::ERROR_OPT, '' );
			WP_CLI::error( '' !== $stored ? $stored : ( '' !== $error ? $error : __( 'The tables could not be created.', 'performant-product-feed-diagnostics' ) ) );
		}
	}

	/**
	 * The --search match: null for no search ('' is no search). A failed search stops with exit 1;
	 * more than 200 matching products print a warning on stderr, so csv and json stay parseable.
	 *
	 * @param array<string, mixed> $assoc Options.
	 * @return array{ids: array<int>, item: int, more: bool, failed: bool}|null
	 */
	private static function search_arg( array $assoc ): ?array {
		$text = Search::text( $assoc['search'] ?? '' );
		if ( '' === $text ) {
			return null;
		}
		$match = Search::match( $text );
		if ( $match['failed'] ) {
			WP_CLI::error( __( 'The search could not be done.', 'performant-product-feed-diagnostics' ) );
		}
		if ( $match['more'] ) {
			/* translators: %d: 200 */
			WP_CLI::warning( sprintf( __( 'Showing problems for the first %d products that match. Search for more of the name to narrow it.', 'performant-product-feed-diagnostics' ), Search::MAX_IDS ) );
		}
		return $match;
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
