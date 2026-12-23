<?php
/**
 * The event log: record, read, retention and cap (CORE C6, SPEC §9).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Core\Events;
use WP_UnitTestCase;

/**
 * Covers the option-backed log: one JSON list, autoload off, 30 days and 500 entries.
 */
class EventsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Events::OPTION );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		delete_option( Events::OPTION );
		parent::tear_down();
	}

	/**
	 * Write a log directly, with entries dated as given (seconds before now).
	 *
	 * @param int[] $ages_in_seconds One entry per age, oldest first.
	 */
	private function seed( array $ages_in_seconds ): void {
		$entries = array();
		foreach ( $ages_in_seconds as $i => $age ) {
			$entries[] = array(
				'time'       => gmdate( 'Y-m-d H:i:s', time() - $age ),
				'kind'       => 'run',
				'result'     => 'ok',
				'product_id' => null,
				'data'       => array( 'n' => $i ),
			);
		}
		update_option( Events::OPTION, wp_json_encode( $entries ), false );
	}

	public function test_record_adds_one_entry_with_the_given_fields() {
		Events::record( 'product', 'error', 42, array( 'source' => 'meta' ) );

		$this->assertSame( 1, Events::count() );
		$entry = Events::recent( 1 )[0];
		$this->assertSame( 'product', $entry['kind'] );
		$this->assertSame( 'error', $entry['result'] );
		$this->assertSame( 42, $entry['product_id'] );
		$this->assertSame( array( 'source' => 'meta' ), $entry['data'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $entry['time'] );
	}

	public function test_recent_returns_the_newest_first() {
		Events::record( 'run', 'ok' );
		Events::record( 'run', 'cancelled' );
		Events::record( 'settings', 'saved' );

		$results = array_column( Events::recent( 2 ), 'result' );
		$this->assertSame( array( 'saved', 'cancelled' ), $results );
	}

	public function test_failure_records_a_failed_entry_with_the_message() {
		Events::failure( 'product', 'Boom', 7 );

		$entry = Events::recent( 1 )[0];
		$this->assertSame( 'failed', $entry['result'] );
		$this->assertSame( 7, $entry['product_id'] );
		$this->assertSame( 'Boom', $entry['data']['message'] );
	}

	public function test_long_messages_are_cut_to_190_characters() {
		Events::failure( 'product', str_repeat( 'a', 300 ), 1 );

		$this->assertSame( 190, strlen( Events::recent( 1 )[0]['data']['message'] ) );
	}

	public function test_the_cap_keeps_the_newest_500_and_drops_the_oldest() {
		$this->seed( array_fill( 0, 500, 60 ) );
		for ( $i = 0; $i < 5; $i++ ) {
			Events::record( 'run', 'ok', null, array( 'n' => 'new' . $i ) );
		}

		$this->assertSame( 500, Events::count() );
		$data = array_column( Events::recent( 500 ), 'data' );
		$this->assertSame( 'new4', $data[0]['n'] );
		$this->assertSame( 'new0', $data[4]['n'] );
		$this->assertSame( 5, $data[499]['n'] ); // Entries 0 to 4 were the oldest and are gone.
	}

	public function test_entries_older_than_30_days_are_dropped_on_the_next_record() {
		$this->seed( array( 31 * DAY_IN_SECONDS, 29 * DAY_IN_SECONDS ) );

		Events::record( 'run', 'ok' );

		$this->assertSame( 2, Events::count() );
		$kept = Events::recent( 10 );
		$this->assertSame( 'ok', $kept[0]['result'] );
		$this->assertSame( 1, $kept[1]['data']['n'] );
	}

	public function test_the_option_is_not_autoloaded() {
		global $wpdb;
		Events::record( 'run', 'ok' );

		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Events::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, array( 'no', 'off' ), 'WordPress stores autoload off as "no" or "off" by version.' );
	}

	public function test_one_record_makes_at_most_two_queries_on_the_option() {
		$queries = 0;
		add_filter(
			'query',
			function ( $sql ) use ( &$queries ) {
				if ( false !== strpos( $sql, Events::OPTION ) ) {
					++$queries;
				}
				return $sql;
			}
		);

		Events::record( 'run', 'ok' );

		$this->assertLessThanOrEqual( 2, $queries );
	}

	public function test_an_unreadable_log_is_treated_as_empty() {
		update_option( Events::OPTION, 'not json', false );

		Events::record( 'run', 'ok' );

		$this->assertSame( 1, Events::count() );
	}
}
