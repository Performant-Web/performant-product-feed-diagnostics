<?php
/**
 * The status header's ten lines (SPEC §8 F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, Generic.Formatting.MultipleStatementAlignment.NotSameWarning -- Compact test fixtures.

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Rules;
use Performant\ProductFeedDiagnostics\Sources;
use Performant\ProductFeedDiagnostics\Status;
use WP_UnitTestCase;

/**
 * Covers SPEC §8 F5 (Status).
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		delete_option( Run::LAST );
		delete_site_option( 'perffeed_cleaned' );
		Lifecycle::install();
		$this->settings( array( 'brand_source' => 'none' ) );
	}

	public function tear_down(): void {
		remove_all_filters( 'query' );
		$this->wipe();
		delete_site_option( 'perffeed_cleaned' );
		delete_option( Sources::OPTION );
		delete_option( Run::LAST );
		delete_option( 'perffeed_table_error' );
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
		delete_option( 'perffeed_db_version' );
		delete_option( Run::OPTION );
	}

	private function settings( array $settings ): void {
		update_option( Sources::OPTION, wp_json_encode( $settings ) );
	}

	private function last( array $over = array() ): void {
		update_option(
			Run::LAST,
			array_merge(
				array(
					'finished'     => '2026-03-01 10:00:00',
					'started'      => '2026-03-01 09:59:00',
					'done'         => 8,
					'total'        => 8,
					'items'        => 8,
					'stopped'      => 'none',
					'message'      => '',
					'failed_count' => 0,
					'failed_ids'   => array(),
				),
				$over
			),
			false
		);
	}

	private function waiting_run(): void {
		$old = gmdate( 'Y-m-d H:i:s', time() - 700 );
		Run::create(
			array(
				'id'      => 'abc',
				'started' => $old,
				'beat'    => $old,
				'done'    => 3,
				'total'   => 9,
			)
		);
		Jobs::queue( CheckJob::HOOK, array( 'abc' ), 60 );
	}

	private function line(): string {
		return Status::header()['line'];
	}

	private function changed_after_start(): void {
		$this->settings( array( 'brand_source' => 'none', 'sources_changed' => '2026-03-02 00:00:00' ) );
	}

	private function unavailable_brands(): void {
		$this->settings( array( 'brand_source' => 'brands' ) );
		unregister_taxonomy( 'product_brand' );
	}

	public function test_empty(): void {
		$h = Status::header();
		$this->assertSame( array( 'grey', 'empty' ), array( $h['colour'], $h['line'] ) );
		$this->assertStringStartsWith( 'Nothing checked yet. Check now reads every published product', $h['text'] );
	}

	public function test_finished_counts(): void {
		$this->last( array( 'done' => 40 ) );
		$checked = '2026-03-01 10:00:00';
		$error = array( 'rule' => 'title-length', 'level' => 'error', 'detail' => '' );
		$warn  = array( 'rule' => 'title-caps', 'level' => 'warning', 'detail' => '' );
		Items::write( 1, 1, 'simple', array( $error, $warn ), $checked );
		Items::write( 2, 2, 'simple', array( $error ), $checked );
		Items::write( 3, 3, 'simple', array( $error ), $checked );
		Items::write( 4, 4, 'simple', array( $warn ), $checked );
		Items::write( 5, 5, 'simple', array( $warn ), $checked );
		$h = Status::header();
		$this->assertSame( 'green', $h['colour'] );
		$this->assertSame( 'finished', $h['line'] );
		$this->assertStringContainsString( ': 40 products checked.', $h['text'] );
		$this->assertStringStartsWith( 'Last check ', $h['text'] );
		$this->assertStringEndsWith( ' 3 have errors, 3 have warnings.', $h['text'] );
	}

	public function test_zero_products(): void {
		$this->last( array( 'done' => 0, 'total' => 0 ) );
		$this->assertStringEndsWith( ': 0 products checked. 0 have errors, 0 have warnings.', Status::header()['text'] );
	}

	public function test_date_uses_site_settings(): void {
		update_option( 'timezone_string', 'Europe/Paris' );
		update_option( 'date_format', 'j/n/Y' );
		update_option( 'time_format', 'H:i' );
		$this->last();
		$this->assertSame( 'Last check 1/3/2026 11:00: 8 products checked. 0 have errors, 0 have warnings.', Status::header()['text'] );
	}

	public function test_cleaned(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'perffeed_cleaned', 1 );
		$h = Status::header();
		$this->assertSame( array( 'red', 'cleaned' ), array( $h['colour'], $h['line'] ) );
	}

	public function test_tables(): void {
		delete_option( 'perffeed_db_version' );
		update_option( 'perffeed_table_error', 'Disk full' );
		$h = Status::header();
		$this->assertSame( array( 'red', 'tables' ), array( $h['colour'], $h['line'] ) );
		$this->assertSame( 'The plugin\'s tables could not be created: Disk full', $h['text'] );
	}

	public function test_waiting(): void {
		$this->waiting_run();
		$h = Status::header();
		$this->assertSame( array( 'amber', 'waiting' ), array( $h['colour'], $h['line'] ) );
		$this->assertStringStartsWith( 'The check is waiting for WordPress to start its next step (3 of 9 products so far).', $h['text'] );
	}

	public function test_run_in_progress_is_ignored(): void {
		$now = gmdate( 'Y-m-d H:i:s' );
		Run::create( array( 'id' => 'x', 'started' => $now, 'beat' => $now, 'done' => 1, 'total' => 5 ) );
		$this->assertSame( 'empty', $this->line() );
	}

	public function test_unfinished(): void {
		$this->last( array( 'stopped' => 'cancelled', 'done' => 3 ) );
		$h = Status::header();
		$this->assertSame( 'unfinished', $h['line'] );
		$this->assertSame( 'The last check did not finish (3 of 8 products). Check now to run it again.', $h['text'] );
		$this->last( array( 'stopped' => 'error', 'done' => 3, 'message' => 'A database write failed.' ) );
		$this->assertSame( 'The last check did not finish (3 of 8 products). Check now to run it again. A database write failed.', Status::header()['text'] );
	}

	public function test_cap(): void {
		add_filter( 'perffeed_max_items', static fn() => 5 );
		$this->last( array( 'stopped' => 'cap', 'done' => 5 ) );
		$h = Status::header();
		$this->assertSame( array( 'amber', 'cap' ), array( $h['colour'], $h['line'] ) );
		$this->assertSame( '5 of 8 products were checked: the check stops at 5 items', $h['text'] );
		$this->assertSame( 'Raise the cap with the `perffeed_max_items` filter.', $h['fix'] );
	}

	public function test_failed(): void {
		$this->last( array( 'failed_count' => 1, 'failed_ids' => array( 77 ) ) );
		$h = Status::header();
		$this->assertSame( array( 'amber', 'failed' ), array( $h['colour'], $h['line'] ) );
		$this->assertSame( '1 product could not be checked: #77', $h['text'] );
		$this->assertStringStartsWith( 'Open the product and save it.', $h['fix'] );
		$this->last( array( 'failed_count' => 25, 'failed_ids' => range( 1, 25 ) ) );
		$this->assertStringContainsString( '#20', Status::header()['text'] );
		$this->assertStringNotContainsString( '#21', Status::header()['text'] );
	}

	public function test_sources_changed(): void {
		$this->last();
		$this->changed_after_start();
		$h = Status::header();
		$this->assertSame( 'sources-changed', $h['line'] );
		$this->assertStringStartsWith( 'The sources changed on ', $h['text'] );
		$this->assertStringEndsWith( '. The results below are from before that. Check now.', $h['text'] );
	}

	public function test_sources_changed_before_start_is_ignored(): void {
		$this->last();
		$this->settings( array( 'brand_source' => 'none', 'sources_changed' => '2026-03-01 09:00:00' ) );
		$this->assertSame( 'finished', $this->line() );
	}

	public function test_source_unavailable(): void {
		$this->unavailable_brands();
		$h = Status::header();
		$this->assertSame( array( 'amber', 'source-unavailable' ), array( $h['colour'], $h['line'] ) );
		$this->assertSame( 'WooCommerce\'s Brands are switched off, so brand was not checked', $h['text'] );
		$this->assertSame( 'Choose another source on the Sources tab.', $h['fix'] );
	}

	public function test_attribute_unavailable(): void {
		$this->settings( array( 'brand_source' => 'attribute:pa_maker' ) );
		$this->assertSame( 'The attribute maker no longer exists, so brand was not checked', Status::header()['text'] );
	}

	public function test_higher_line_wins_for_each_adjacent_pair(): void {
		$this->unavailable_brands();
		$this->last();
		$this->assertSame( 'source-unavailable', $this->line(), 'unavailable over finished' );

		$this->changed_after_start();
		$this->settings( array( 'brand_source' => 'brands', 'sources_changed' => '2026-03-02 00:00:00' ) );
		$this->assertSame( 'sources-changed', $this->line(), 'changed over unavailable' );

		$this->last( array( 'failed_count' => 1, 'failed_ids' => array( 5 ) ) );
		$this->assertSame( 'failed', $this->line(), 'failed over changed' );

		$this->last( array( 'failed_count' => 1, 'failed_ids' => array( 5 ), 'stopped' => 'cap' ) );
		$this->assertSame( 'cap', $this->line(), 'cap over failed' );

		$this->last( array( 'failed_count' => 1, 'failed_ids' => array( 5 ), 'stopped' => 'error' ) );
		$this->assertSame( 'unfinished', $this->line(), 'unfinished over cap' );

		$this->waiting_run();
		$this->assertSame( 'waiting', $this->line(), 'waiting over unfinished' );

		delete_option( 'perffeed_db_version' );
		update_option( 'perffeed_table_error', 'x' );
		$this->assertSame( 'tables', $this->line(), 'tables over waiting' );
	}

	public function test_cleaned_wins_over_tables(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		delete_option( 'perffeed_db_version' );
		update_option( 'perffeed_table_error', 'x' );
		update_site_option( 'perffeed_cleaned', 1 );
		$this->assertSame( 'cleaned', $this->line() );
	}

	public function test_finished_over_empty(): void {
		$this->assertSame( 'empty', $this->line() );
		$this->last();
		$this->assertSame( 'finished', $this->line() );
	}

	public function test_note_is_rules_note(): void {
		$this->assertSame( Rules::note(), Status::note() );
	}

	public function test_reads_only(): void {
		global $wpdb;
		$this->last( array( 'failed_count' => 1, 'failed_ids' => array( 5 ) ) );
		$before  = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} ORDER BY option_name", ARRAY_A ); // phpcs:ignore WordPress.DB
		$queries = 0;
		$count   = static function ( $sql ) use ( &$queries ) {
			++$queries;
			return $sql;
		};
		wp_cache_flush();
		add_filter( 'query', $count );
		Status::header();
		remove_filter( 'query', $count );
		$after = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} ORDER BY option_name", ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertSame( $before, $after );
		$this->assertLessThanOrEqual( 6, $queries );
	}
}
