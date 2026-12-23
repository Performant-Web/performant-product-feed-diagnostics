<?php
/**
 * The Rules tab (SPEC §8 F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\RulesTab;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Rules;
use Performant\ProductFeedDiagnostics\Sources;
use WP_UnitTestCase;

/**
 * Counts, links, "Not checked" and the blind-spots list.
 */
class RulesTabTest extends WP_UnitTestCase {

	/**
	 * Whether the Brands taxonomy existed before the test.
	 *
	 * @var bool
	 */
	private bool $had_brands = false;

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		$this->wipe();
		delete_option( Sources::OPTION );
		$this->had_brands = taxonomy_exists( Sources::BRAND_TAXONOMY );
		if ( ! $this->had_brands ) {
			register_taxonomy( Sources::BRAND_TAXONOMY, 'product' );
		}
	}

	public function tear_down(): void {
		remove_all_filters( 'query' );
		delete_option( Sources::OPTION );
		if ( ! $this->had_brands && taxonomy_exists( Sources::BRAND_TAXONOMY ) ) {
			unregister_taxonomy( Sources::BRAND_TAXONOMY );
		} elseif ( $this->had_brands && ! taxonomy_exists( Sources::BRAND_TAXONOMY ) ) {
			register_taxonomy( Sources::BRAND_TAXONOMY, 'product' );
		}
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
	}

	private function add( int $id, string $rule ): void {
		Items::write( $id, $id, 'simple', array( array( 'rule' => $rule, 'level' => 'error', 'detail' => '' ) ), '2026-01-02 03:04:05' ); // phpcs:ignore
	}

	private function html(): string {
		ob_start();
		RulesTab::render();
		return (string) ob_get_clean();
	}

	/**
	 * The row of one rule.
	 *
	 * @param string $html The tab.
	 * @param string $rule The rule's slug.
	 */
	private function row( string $html, string $rule ): string {
		preg_match( '/<tr class="perffeed-rule" data-rule="' . preg_quote( $rule, '/' ) . '">.*?<\/tr>/s', $html, $m );
		return $m[0] ?? '';
	}

	public function test_lists_fifteen_rules_under_six_headings(): void {
		$html = $this->html();
		$this->assertSame( 15, substr_count( $html, 'class="perffeed-rule"' ) );
		$pos = array();
		foreach ( array( 'Title', 'Description', 'Image', 'Price', 'Brand', 'GTIN' ) as $heading ) {
			$pos[] = strpos( $html, '<h2>' . $heading . '</h2>' );
		}
		$sorted = $pos;
		sort( $sorted );
		$this->assertSame( $sorted, $pos );
		$this->assertNotContains( false, $pos, 'All six headings print.' );
		$row = $this->row( $html, 'title-missing' );
		$this->assertStringContainsString( 'Error', $row );
		$this->assertStringContainsString( 'https://support.google.com/merchants/answer/7052112', $row );
		$this->assertStringContainsString( 'Warning', $this->row( $html, 'title-long' ) );
	}

	public function test_count_links_to_the_all_view_and_zero_has_no_link(): void {
		foreach ( array( 1, 2, 3, 4 ) as $id ) {
			$this->add( $id, 'gtin-invalid' );
		}
		$html = $this->html();
		$row  = $this->row( $html, 'gtin-invalid' );
		$this->assertStringContainsString( '>4</a>', $row );
		$this->assertStringContainsString( 'view=all', $row );
		$this->assertStringContainsString( 'rule=gtin-invalid', $row );
		$zero = $this->row( $html, 'title-caps' );
		$this->assertStringContainsString( '>0</td>', $zero );
		$this->assertStringNotContainsString( 'view=all', $zero );
	}

	public function test_brand_source_none_reads_not_checked(): void {
		Sources::save( array( 'brand_source' => 'none' ) );
		$html = $this->html();
		foreach ( array( 'brand-missing', 'brand-placeholder', 'brand-long' ) as $rule ) {
			$row = $this->row( $html, $rule );
			$this->assertStringContainsString( 'Not checked', $row );
			$this->assertStringContainsString( 'The brand source is set to &quot;None&quot; on the Sources tab.', $row );
		}
		$this->assertStringNotContainsString( 'Not checked', $this->row( $html, 'gtin-invalid' ) );
	}

	public function test_brands_switched_off_gives_the_brands_reason(): void {
		unregister_taxonomy( Sources::BRAND_TAXONOMY );
		$this->assertStringContainsString( 'Brands are switched off, so brand was not checked', $this->row( $this->html(), 'brand-long' ) );
	}

	public function test_missing_gtin_switched_off_leaves_invalid_counted(): void {
		Sources::save( array( 'warn_missing_gtin' => false ) );
		$this->add( 1, 'gtin-invalid' );
		$html = $this->html();
		$this->assertStringContainsString( 'Not checked', $this->row( $html, 'gtin-missing' ) );
		$this->assertStringContainsString( 'Switched off on the Sources tab.', $this->row( $html, 'gtin-missing' ) );
		$this->assertStringNotContainsString( 'Not checked', $this->row( $html, 'gtin-invalid' ) );
		$this->assertStringContainsString( '>1</a>', $this->row( $html, 'gtin-invalid' ) );
	}

	public function test_not_checked_from_now_on_keeps_the_stored_count(): void {
		for ( $id = 1; $id <= 7; $id++ ) {
			$this->add( $id, 'brand-missing' );
		}
		Sources::save( array( 'brand_source' => 'none' ) );
		$row = $this->row( $this->html(), 'brand-missing' );
		$this->assertStringContainsString( 'Not checked from now on; <a href', $row );
		$this->assertStringContainsString( '>7</a> items failed it in the last check', $row );
	}

	public function test_blind_spots_and_query_budget(): void {
		global $wpdb;
		$before = $wpdb->num_queries;
		$html   = $this->html();
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );
		$this->assertSame( 7, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'What this check can&#039;t see', $html );
		$this->assertCount( 15, Rules::slugs() );
	}
}
