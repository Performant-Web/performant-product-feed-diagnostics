<?php
/**
 * The Rules tab (SPEC §8 F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Admin;

use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Rules;
use Performant\ProductFeedDiagnostics\Sources;

/**
 * The 15 rules by group with their counts, "Not checked" with the reason, and what the check can't see.
 */
final class RulesTab {

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$counts   = Items::rule_counts();
		$settings = Sources::settings();
		$by_group = array();
		foreach ( Rules::all() as $rule ) {
			$by_group[ $rule['group'] ][] = $rule;
		}
		foreach ( Rules::groups() as $group ) {
			echo '<h2>' . esc_html( self::group_title( $group ) ) . '</h2>';
			echo '<table class="widefat striped perffeed-rules"><thead><tr>';
			foreach ( array( __( 'Rule', 'performant-product-feed-diagnostics' ), __( 'Level', 'performant-product-feed-diagnostics' ), __( 'What it tests', 'performant-product-feed-diagnostics' ), __( 'Google\'s rule', 'performant-product-feed-diagnostics' ), __( 'Items', 'performant-product-feed-diagnostics' ) ) as $head ) {
				echo '<th scope="col">' . esc_html( $head ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $by_group[ $group ] ?? array() as $rule ) {
				self::row( $rule, (int) ( $counts[ $rule['rule'] ] ?? 0 ), self::reason( $rule, $settings ) );
			}
			echo '</tbody></table>';
		}
		self::blind_spots();
	}

	/**
	 * One rule's row.
	 *
	 * @param array<string, mixed> $rule   The rule.
	 * @param int                  $count  Stored items failing it.
	 * @param string               $reason Why it is not checked, or ''.
	 */
	private static function row( array $rule, int $count, string $reason ): void {
		$slug  = (string) $rule['rule'];
		$level = 'error' === $rule['level'] ? __( 'Error', 'performant-product-feed-diagnostics' ) : __( 'Warning', 'performant-product-feed-diagnostics' );
		echo '<tr class="perffeed-rule" data-rule="' . esc_attr( $slug ) . '">';
		echo '<td>' . esc_html( (string) $rule['label'] ) . '</td>';
		echo '<td>' . esc_html( $level ) . '</td>';
		echo '<td>' . esc_html( (string) $rule['cause'] ) . '</td>';
		echo '<td><a href="' . esc_url( (string) $rule['google'] ) . '" rel="noopener" target="_blank">' . esc_html__( 'Google\'s rule', 'performant-product-feed-diagnostics' ) . '</a>';
		if ( '' !== $rule['guide'] ) {
			echo ' <a href="' . esc_url( (string) $rule['guide'] ) . '">' . esc_html__( 'Learn more', 'performant-product-feed-diagnostics' ) . '</a>';
		}
		echo '</td><td>';
		if ( '' === $reason ) {
			echo wp_kses_post( self::count_link( $slug, $count ) );
		} else {
			echo '<strong>' . esc_html__( 'Not checked', 'performant-product-feed-diagnostics' ) . '</strong><br>' . esc_html( $reason );
			if ( $count > 0 ) {
				/* translators: %s: the number of items, as a link. */
				$text = _n( 'Not checked from now on; %s item failed it in the last check', 'Not checked from now on; %s items failed it in the last check', $count, 'performant-product-feed-diagnostics' );
				echo '<br>' . wp_kses_post( sprintf( esc_html( $text ), self::count_link( $slug, $count ) ) );
			}
		}
		echo '</td></tr>';
	}

	/**
	 * The count, linked to the Problems tab's All view for the rule when above 0.
	 *
	 * @param string $slug  The rule.
	 * @param int    $count The count.
	 */
	private static function count_link( string $slug, int $count ): string {
		if ( $count < 1 ) {
			return '0';
		}
		$url = add_query_arg(
			array(
				'page' => Screen::SLUG,
				'tab'  => 'problems',
				'view' => 'all',
				'rule' => $slug,
			),
			admin_url( 'admin.php' )
		);
		return '<a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $count ) ) . '</a>';
	}

	/**
	 * Why a rule is not checked now, or '' when it is. Read live from the settings.
	 *
	 * @param array<string, mixed> $rule     The rule.
	 * @param array<string, mixed> $settings The settings.
	 */
	private static function reason( array $rule, array $settings ): string {
		if ( 'brand' === $rule['group'] ) {
			if ( 'none' === $settings['brand_source'] ) {
				return __( 'The brand source is set to "None" on the Sources tab.', 'performant-product-feed-diagnostics' );
			}
			$unavailable = Sources::unavailable( 'brand' );
			if ( null === $unavailable ) {
				return '';
			}
			if ( 'brands' === $unavailable['source'] ) {
				return __( 'WooCommerce\'s Brands are switched off, so brand was not checked', 'performant-product-feed-diagnostics' );
			}
			/* translators: %s: the attribute's name. */
			return sprintf( __( 'The attribute %s no longer exists, so brand was not checked', 'performant-product-feed-diagnostics' ), $unavailable['label'] ?? '' );
		}
		if ( 'gtin' === $rule['group'] && 'none' === $settings['gtin_source'] ) {
			return __( 'The GTIN source is set to "None" on the Sources tab.', 'performant-product-feed-diagnostics' );
		}
		if ( 'gtin-missing' === $rule['rule'] && empty( $settings['warn_missing_gtin'] ) ) {
			return __( 'Switched off on the Sources tab.', 'performant-product-feed-diagnostics' );
		}
		return '';
	}

	/**
	 * A group's heading.
	 *
	 * @param string $group The group.
	 */
	private static function group_title( string $group ): string {
		$titles = array(
			'title'       => __( 'Title', 'performant-product-feed-diagnostics' ),
			'description' => __( 'Description', 'performant-product-feed-diagnostics' ),
			'image'       => __( 'Image', 'performant-product-feed-diagnostics' ),
			'price'       => __( 'Price', 'performant-product-feed-diagnostics' ),
			'brand'       => __( 'Brand', 'performant-product-feed-diagnostics' ),
			'gtin'        => __( 'GTIN', 'performant-product-feed-diagnostics' ),
		);
		return $titles[ $group ] ?? $group;
	}

	/**
	 * The fixed list of what the check cannot see.
	 */
	private static function blind_spots(): void {
		$entries = array(
			__( 'Google\'s decisions and policy reviews', 'performant-product-feed-diagnostics' ),
			__( 'What a feed plugin adds or changes on the way out', 'performant-product-feed-diagnostics' ),
			__( 'Whether the price and stock in the feed match the page', 'performant-product-feed-diagnostics' ),
			__( 'Shipping and tax settings', 'performant-product-feed-diagnostics' ),
			__( 'The Google product category and the attributes that depend on it', 'performant-product-feed-diagnostics' ),
			__( 'What an image shows', 'performant-product-feed-diagnostics' ),
			__( 'The size of an image whose dimensions or file size WordPress did not store (for example a file another plugin keeps off the site): its size rules are skipped', 'performant-product-feed-diagnostics' ),
		);
		echo '<h2>' . esc_html__( 'What this check can\'t see', 'performant-product-feed-diagnostics' ) . '</h2><ul class="perffeed-blind-spots">';
		foreach ( $entries as $entry ) {
			echo '<li>' . esc_html( $entry ) . '</li>';
		}
		echo '</ul>';
	}
}
