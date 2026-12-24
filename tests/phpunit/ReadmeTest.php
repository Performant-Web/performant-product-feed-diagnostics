<?php
/**
 * The readme's Description and FAQ (SPEC §1, §5, §6.1, §9; design-guidance 15).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Rules;
use WP_UnitTestCase;

/**
 * Ties readme.txt to the code: the F5 note and the developer hooks it names.
 */
class ReadmeTest extends WP_UnitTestCase {

	private function readme(): string {
		return (string) file_get_contents( PERFFEED_DIR . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * The text between a "== Heading ==" line and the next one.
	 *
	 * @param string $heading The heading's text, without the equals signs.
	 */
	private function section( string $heading ): string {
		$readme = $this->readme();
		$start  = strpos( $readme, "== {$heading} ==" );
		$this->assertNotFalse( $start, "The readme has no '{$heading}' section." );
		$body = substr( $readme, $start + strlen( $heading ) + 6 );
		$end  = strpos( $body, "\n== " );
		return false === $end ? $body : substr( $body, 0, $end );
	}

	public function test_description_carries_the_f5_note_verbatim() {
		$this->assertStringContainsString( Rules::note(), $this->section( 'Description' ) );
	}

	public function test_faq_names_the_developer_hooks() {
		$faq = $this->section( 'Frequently Asked Questions' );
		foreach ( array( 'perffeed_skip_product', 'perffeed_capability', 'perffeed_item_values', 'perffeed_item_checked', 'perffeed_max_items' ) as $hook ) {
			$this->assertStringContainsString( '`' . $hook, $faq, "The FAQ does not name {$hook}." );
		}
	}

	public function test_faq_has_the_waiting_line_text() {
		$this->assertStringContainsString( 'The check is waiting for WordPress to start its next step', $this->section( 'Frequently Asked Questions' ) );
	}

	public function test_no_sentence_says_the_plugin_reports_approval() {
		$text = wp_strip_all_tags( $this->readme() );
		$this->assertDoesNotMatchRegularExpression( '/\b(this plugin|it) (reports|shows|tells you) [^.]*(approved|eligible|accepted)/i', $text );
	}
}
