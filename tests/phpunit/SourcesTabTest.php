<?php
/**
 * The Sources tab and the Keep data box (SPEC §8 F3, F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\Screen;
use Performant\ProductFeedDiagnostics\Admin\SourcesTab;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Schedule;
use Performant\ProductFeedDiagnostics\Sources;
use WP_UnitTestCase;

/**
 * What the tab shows for the stored settings, and when it is locked.
 */
class SourcesTabTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		Lifecycle::install();
		delete_option( Sources::OPTION );
		delete_option( Run::LAST );
	}

	public function tear_down(): void {
		unset( $_GET['tab'] );
		delete_option( Sources::OPTION );
		delete_option( Run::LAST );
		parent::tear_down();
	}

	private function store( array $settings ): void {
		update_option( Sources::OPTION, wp_json_encode( $settings ), false );
	}

	private function tab(): string {
		ob_start();
		SourcesTab::render();
		return (string) ob_get_clean();
	}

	private function screen( string $tab ): string {
		$_GET['tab'] = $tab;
		update_option( Run::LAST, array( 'finished' => time() ) );
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_defaults_are_checked(): void {
		$html = $this->tab();
		$this->assertMatchesRegularExpression( '/name="brand_source" value="brands" checked/', $html );
		$this->assertMatchesRegularExpression( '/name="gtin_source" value="core" checked/', $html );
		$this->assertMatchesRegularExpression( '/name="warn_missing_gtin" value="1" checked/', $html );
		$this->assertStringNotContainsString( ' disabled', $html );
		$this->assertStringNotContainsString( 'can\'t be changed', $html );
	}

	public function test_stored_choices_are_checked(): void {
		$this->store(
			array(
				'brand_source'      => 'meta:_brand',
				'gtin_source'       => 'meta:_my_gtin',
				'warn_missing_gtin' => false,
			)
		);
		$html = $this->tab();
		$this->assertMatchesRegularExpression( '/name="brand_source" value="meta" checked/', $html );
		$this->assertStringContainsString( 'value="_brand"', $html );
		$this->assertMatchesRegularExpression( '/name="gtin_source" value="meta" checked/', $html );
		$this->assertStringContainsString( 'value="_my_gtin"', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="warn_missing_gtin" value="1" checked/', $html );
	}

	public function test_an_attribute_is_selected(): void {
		$created = wc_create_attribute(
			array(
				'name' => 'Maker',
				'slug' => 'maker',
			)
		);
		$this->assertNotWPError( $created );
		$this->store( array( 'brand_source' => 'attribute:pa_maker' ) );
		$html = $this->tab();
		$this->assertMatchesRegularExpression( '/name="brand_source" value="attribute" checked/', $html );
		$this->assertMatchesRegularExpression( '/<option value="pa_maker" selected=\'selected\'>Maker<\/option>/', $html );
		wc_delete_attribute( $created );
	}

	public function test_a_deleted_attribute_says_so(): void {
		$this->store( array( 'brand_source' => 'attribute:pa_gone' ) );
		$html = $this->tab();
		$this->assertMatchesRegularExpression( '/<option value="pa_gone" selected=\'selected\'>gone \(no longer exists\)<\/option>/', $html );
	}

	public function test_a_running_check_disables_everything(): void {
		CheckJob::start( false );
		$html = $this->tab();
		$this->assertStringContainsString( esc_html( 'The sources can\'t be changed while a check runs.' ), $html );
		$html = substr( $html, 0, (int) strpos( $html, 'id="perffeed-schedule"' ) );
		$this->assertSame( 0, preg_match( '/<(input|select|button)(?![^>]*disabled)[^>]*>/', $html ) );
	}

	public function test_the_schedule_defaults_to_off(): void {
		$html = $this->tab();
		$this->assertMatchesRegularExpression( '/name="schedule" value="off" checked/', $html );
		$this->assertStringContainsString( 'Not scheduled. Press Check now on the Problems tab to check.', $html );
	}

	public function test_a_pending_start_shows_its_time(): void {
		$this->store( array( 'schedule' => 'daily' ) );
		Schedule::apply( 'daily' );
		$html = $this->tab();
		$this->assertMatchesRegularExpression( '/name="schedule" value="daily" checked/', $html );
		$this->assertStringContainsString( 'Next check: ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), Schedule::next() ), $html );
		Schedule::apply( 'off' );
	}

	public function test_a_missing_start_says_so(): void {
		$this->store( array( 'schedule' => 'daily' ) );
		Schedule::apply( 'off' );
		$this->assertStringContainsString( 'No check is scheduled. Save this setting to schedule it.', $this->tab() );
	}

	public function test_a_running_check_leaves_the_schedule_enabled(): void {
		CheckJob::start( false );
		$html = $this->tab();
		$form = substr( $html, (int) strpos( $html, 'id="perffeed-schedule"' ) );
		$this->assertStringContainsString( 'name="schedule"', $form );
		$this->assertStringNotContainsString( 'disabled', $form );
		$this->assertStringContainsString( 'disabled', substr( $html, 0, (int) strpos( $html, 'id="perffeed-schedule"' ) ) );
	}

	public function test_only_the_sources_tab_looks_up_the_next_start(): void {
		$this->store( array( 'schedule' => 'daily' ) );
		$count = static function (): int {
			global $wpdb;
			return $wpdb->num_queries;
		};
		$this->screen( 'problems' );
		$problems = $count();
		$this->screen( 'rules' );
		$rules_before = $count();
		$this->screen( 'rules' );
		$rules = $count() - $rules_before;
		$this->screen( 'sources' );
		$this->assertGreaterThan( 0, $problems );
		$this->assertStringNotContainsString( 'perffeed-schedule-line', $this->screen( 'problems' ) );
		$this->assertStringNotContainsString( 'perffeed-schedule-line', $this->screen( 'rules' ) );
		$this->assertGreaterThan( 0, $rules );
	}

	public function test_the_foot_is_on_the_problems_and_sources_tabs(): void {
		foreach ( array( 'problems', 'rules', 'sources' ) as $tab ) {
			$html = $this->screen( $tab );
			$this->assertStringContainsString( 'Keep data when the plugin is deleted', $html, $tab );
			$this->assertDoesNotMatchRegularExpression( '/name="keep_data" value="1" checked/', $html );
		}
		$this->assertStringContainsString( 'name="brand_source"', $this->screen( 'sources' ) );
		$this->assertStringNotContainsString( 'name="brand_source"', $this->screen( 'problems' ) );
	}

	public function test_keep_data_is_checked_when_stored(): void {
		$this->store( array( 'keep_data' => true ) );
		$this->assertMatchesRegularExpression( '/name="keep_data" value="1" checked/', $this->screen( 'problems' ) );
	}

	public function test_no_foot_in_the_cleaned_state(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The cleaned line is for multisite.' );
		}
		update_site_option( 'perffeed_cleaned', 1 );
		$html = $this->screen( 'sources' );
		delete_site_option( 'perffeed_cleaned' );
		// The red line must be there, so a render that shows nothing at all cannot pass this test.
		$this->assertStringContainsString( 'data-line="cleaned"', $html );
		$this->assertStringContainsString( 'removed from the network', $html );
		$this->assertStringNotContainsString( 'id="perffeed-foot"', $html );
		$this->assertStringNotContainsString( 'Keep data when', $html );
		$this->assertStringNotContainsString( 'name="brand_source"', $html );
	}
}
