<?php
/**
 * The diagnostics block (SPEC §8 F5, CORE C8).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\Screen;
use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Rules;
use Performant\ProductFeedDiagnostics\Sources;
use Performant\ProductFeedDiagnostics\Status\Diagnostics;
use WP_UnitTestCase;

/**
 * Covers Status\Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		delete_option( Run::LAST );
		delete_option( Events::OPTION );
		delete_site_option( 'perffeed_cleaned' );
		Lifecycle::install();
	}

	public function tear_down(): void {
		remove_all_filters( 'perffeed_max_items' );
		delete_option( Sources::OPTION );
		delete_option( Run::LAST );
		delete_option( Events::OPTION );
		delete_site_option( 'perffeed_cleaned' );
		parent::tear_down();
	}

	private function value( string $label ): string {
		foreach ( Diagnostics::fields() as $field ) {
			if ( $label === $field['label'] ) {
				return $field['value'];
			}
		}
		$this->fail( 'No field ' . $label );
	}

	public function test_labels_in_order(): void {
		$labels = array_column( Diagnostics::fields(), 'label' );
		$this->assertSame(
			array( 'Plugin version', 'WordPress', 'PHP', 'Database', 'Web server', 'Site', 'Multisite', 'Active theme', 'Active plugins', 'WooCommerce', 'Brands taxonomy', 'Job runner', 'Check running', 'Last run', 'Items by kind', 'Items', 'Problems by rule', 'Brand source', 'GTIN source', 'Warn about missing GTIN', 'Keep data', 'Status', 'Log' ),
			$labels
		);
	}

	public function test_items_cap_and_every_rule(): void {
		$this->assertSame( 'of 50000', substr( $this->value( 'Items' ), -8 ) );
		add_filter(
			'perffeed_max_items',
			static function () {
				return 10;
			}
		);
		$this->assertSame( '0 of 10', $this->value( 'Items' ) );
		$this->assertCount( count( Rules::slugs() ), explode( "\n", $this->value( 'Problems by rule' ) ) );
	}

	public function test_sources_show_the_kind_only(): void {
		update_option(
			Sources::OPTION,
			wp_json_encode(
				array(
					'brand_source' => 'attribute:pa_maker',
					'gtin_source'  => 'meta:_my_gtin',
				)
			)
		);
		$this->assertSame( 'attribute', $this->value( 'Brand source' ) );
		$this->assertSame( 'meta', $this->value( 'GTIN source' ) );
		$this->assertStringNotContainsString( 'pa_maker', Diagnostics::text() );
		$this->assertStringNotContainsString( '_my_gtin', Diagnostics::text() );
	}

	public function test_error_message_quotes_are_masked_and_log_has_ids_only(): void {
		update_option(
			Run::LAST,
			array(
				'started'      => '2026-03-01 09:59:00',
				'finished'     => '2026-03-01 10:00:00',
				'done'         => 1,
				'total'        => 2,
				'items'        => 1,
				'stopped'      => 'error',
				'message'      => "Duplicate entry 'Acme 4006381333931' for key",
				'failed_count' => 0,
				'failed_ids'   => array(),
			),
			false
		);
		Events::failure( 'product', 'Brand "Acme" failed', 12 );
		$text = Diagnostics::text();
		$this->assertStringContainsString( "'…'", $this->value( 'Last run' ) );
		$this->assertStringNotContainsString( 'Acme', $text );
		$this->assertStringNotContainsString( '4006381333931', $text );
		$this->assertStringContainsString( 'product failed #12', $this->value( 'Log' ) );
	}

	public function test_log_shows_the_newest_20(): void {
		for ( $i = 1; $i <= 25; $i++ ) {
			Events::record( 'product', 'failed', $i );
		}
		$lines = explode( "\n", $this->value( 'Log' ) );
		$this->assertCount( 20, $lines );
		$this->assertStringEndsWith( '#25', $lines[0] );
		$this->assertStringEndsWith( '#6', $lines[19] );
	}

	public function test_empty_log_and_never_run(): void {
		$this->assertSame( 'none', $this->value( 'Log' ) );
		$this->assertSame( 'never', $this->value( 'Last run' ) );
	}

	public function test_missing_tables(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
		delete_option( 'perffeed_db_version' );
		$this->assertSame( 'not created', $this->value( 'Items' ) );
		Lifecycle::install();
	}

	public function test_site_health_matches_fields(): void {
		$info    = Diagnostics::site_health( array() );
		$section = $info[ Diagnostics::SECTION ];
		$this->assertSame( 'Product Feed Diagnostics', $section['label'] );
		$this->assertArrayNotHasKey( 'private', $section );
		$this->assertCount( count( Diagnostics::fields() ), $section['fields'] );
		$this->assertSame( $this->value( 'Items' ), $section['fields']['items']['value'] );
	}

	public function test_screen_shows_a_readonly_textarea(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'problems', 'rules', 'sources' ) as $tab ) {
			$_GET['tab'] = $tab;
			ob_start();
			Screen::render();
			$html = (string) ob_get_clean();
			$this->assertMatchesRegularExpression( '/<textarea id="perffeed-diagnostics"[^>]* readonly>/', $html );
		}
		unset( $_GET['tab'] );
		if ( is_multisite() ) {
			update_site_option( 'perffeed_cleaned', 1 );
			ob_start();
			Screen::render();
			$this->assertStringNotContainsString( 'perffeed-diagnostics', (string) ob_get_clean() );
		}
	}
}
