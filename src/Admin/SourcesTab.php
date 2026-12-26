<?php
/**
 * The Sources tab and the Keep data box in the screen's foot (SPEC §8 F3, F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Admin;

use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Schedule;
use Performant\ProductFeedDiagnostics\Sources;

/**
 * Renders the three controls and the foot. A part of the Admin\Screen component (SPEC §9). The forms are sent by screen.js.
 */
final class SourcesTab {

	/**
	 * Render the Sources tab.
	 */
	public static function render(): void {
		$settings = Sources::settings();
		$locked   = null !== Run::read();
		$disabled = $locked ? ' disabled' : '';

		echo '<div id="perffeed-settings-notice"></div>';
		if ( $locked ) {
			echo '<p class="perffeed-locked">' . esc_html__( 'The sources can\'t be changed while a check runs.', 'performant-product-feed-diagnostics' ) . '</p>';
		}
		echo '<form id="perffeed-sources" data-perffeed-form="sources"><table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Brand', 'performant-product-feed-diagnostics' ) . '</th><td><fieldset>';
		self::radio( 'brand_source', 'brands', __( 'WooCommerce Brands', 'performant-product-feed-diagnostics' ), 'brands' === $settings['brand_source'], $disabled );
		self::radio( 'brand_source', 'attribute', __( 'A product attribute', 'performant-product-feed-diagnostics' ), 0 === strpos( $settings['brand_source'], 'attribute:' ), $disabled, self::attribute_select( $settings['brand_source'], $disabled ) );
		self::radio( 'brand_source', 'meta', __( 'A custom field', 'performant-product-feed-diagnostics' ), 0 === strpos( $settings['brand_source'], 'meta:' ), $disabled, self::key_input( 'brand_meta', $settings['brand_source'], $disabled ) );
		self::radio( 'brand_source', 'none', __( 'None: my feed sets the brand another way, or my products have no brand', 'performant-product-feed-diagnostics' ), 'none' === $settings['brand_source'], $disabled );
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'GTIN', 'performant-product-feed-diagnostics' ) . '</th><td><fieldset>';
		self::radio( 'gtin_source', 'core', __( 'WooCommerce\'s "GTIN, UPC, EAN, or ISBN" field', 'performant-product-feed-diagnostics' ), 'core' === $settings['gtin_source'], $disabled );
		self::radio( 'gtin_source', 'meta', __( 'A custom field', 'performant-product-feed-diagnostics' ), 0 === strpos( $settings['gtin_source'], 'meta:' ), $disabled, self::key_input( 'gtin_meta', $settings['gtin_source'], $disabled ) );
		self::radio( 'gtin_source', 'none', __( 'None', 'performant-product-feed-diagnostics' ), 'none' === $settings['gtin_source'], $disabled );
		echo '<p><label><input type="checkbox" name="warn_missing_gtin" value="1"' . checked( $settings['warn_missing_gtin'], true, false ) . $disabled . '> '; // phpcs:ignore WordPress.Security.EscapeOutput -- $disabled is a literal; checked() returns a literal.
		echo esc_html__( 'Warn about products without a GTIN', 'performant-product-feed-diagnostics' ) . '</label></p>';
		echo '</fieldset></td></tr></tbody></table>';

		echo '<p><button type="submit" class="button button-primary"' . $disabled . '>' . esc_html__( 'Save changes', 'performant-product-feed-diagnostics' ) . '</button></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $disabled is a literal.
		self::schedule( $settings['schedule'] );
	}

	/**
	 * The Check automatically control: its own form, so it stays savable while a check runs (SPEC §8 F8).
	 *
	 * @param string $stored The stored schedule: off, daily or weekly.
	 */
	private static function schedule( string $stored ): void {
		echo '<form id="perffeed-schedule" data-perffeed-form="schedule" data-saved="' . esc_attr__( 'Changes saved.', 'performant-product-feed-diagnostics' ) . '"><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Check automatically', 'performant-product-feed-diagnostics' ) . '</th><td><fieldset>';
		self::radio( 'schedule', 'off', __( 'Off', 'performant-product-feed-diagnostics' ), 'off' === $stored, '' );
		self::radio( 'schedule', 'daily', __( 'Daily', 'performant-product-feed-diagnostics' ), 'daily' === $stored, '' );
		self::radio( 'schedule', 'weekly', __( 'Weekly', 'performant-product-feed-diagnostics' ), 'weekly' === $stored, '' );
		echo '<p id="perffeed-schedule-line">' . esc_html( Schedule::line() ) . '</p>';
		echo '</fieldset></td></tr></tbody></table>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'performant-product-feed-diagnostics' ) . '</button></p></form>';
	}

	/**
	 * The Keep data box, under every tab.
	 */
	public static function foot(): void {
		$keep = Sources::settings()['keep_data'];
		echo '<form id="perffeed-foot" class="perffeed-foot" data-perffeed-form="foot"><p><label><input type="checkbox" name="keep_data" value="1"' . checked( $keep, true, false ) . '> '; // phpcs:ignore WordPress.Security.EscapeOutput -- checked() returns a literal.
		echo esc_html__( 'Keep data when the plugin is deleted', 'performant-product-feed-diagnostics' ) . '</label> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Save', 'performant-product-feed-diagnostics' ) . '</button></p></form>';
	}

	/**
	 * One radio, with an optional inline control (already escaped).
	 *
	 * @param string $name     The field name.
	 * @param string $value    The radio's value.
	 * @param string $label    Its label.
	 * @param bool   $checked  Whether it is chosen.
	 * @param string $disabled ' disabled' or ''.
	 * @param string $extra    HTML of the inline control.
	 */
	private static function radio( string $name, string $value, string $label, bool $checked, string $disabled, string $extra = '' ): void {
		echo '<p><label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . $disabled . '> ' . esc_html( $label ) . '</label> ' . $extra . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $extra is built here, escaped.
	}

	/**
	 * The select of the store's global attributes. A stored one that no longer exists stays selected.
	 *
	 * @param string $source   The stored brand source.
	 * @param string $disabled ' disabled' or ''.
	 */
	private static function attribute_select( string $source, string $disabled ): string {
		$stored  = 0 === strpos( $source, 'attribute:' ) ? substr( $source, 10 ) : '';
		$options = array();
		foreach ( function_exists( 'wc_get_attribute_taxonomies' ) ? wc_get_attribute_taxonomies() : array() as $attribute ) {
			$options[ 'pa_' . $attribute->attribute_name ] = $attribute->attribute_label;
		}
		if ( '' !== $stored && ! isset( $options[ $stored ] ) ) {
			/* translators: %s: the name of an attribute that was deleted. */
			$options[ $stored ] = sprintf( __( '%s (no longer exists)', 'performant-product-feed-diagnostics' ), 0 === strpos( $stored, 'pa_' ) ? substr( $stored, 3 ) : $stored );
		}
		$html = '<select name="brand_attribute" aria-label="' . esc_attr__( 'Attribute', 'performant-product-feed-diagnostics' ) . '"' . $disabled . '>';
		foreach ( $options as $taxonomy => $label ) {
			$html .= '<option value="' . esc_attr( $taxonomy ) . '"' . selected( $taxonomy, $stored, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * The text input for a custom field's key.
	 *
	 * @param string $name     The field name.
	 * @param string $source   The stored source.
	 * @param string $disabled ' disabled' or ''.
	 */
	private static function key_input( string $name, string $source, string $disabled ): string {
		$key = 0 === strpos( $source, 'meta:' ) ? substr( $source, 5 ) : '';
		return '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $key ) . '" aria-label="' . esc_attr__( 'Custom field key', 'performant-product-feed-diagnostics' ) . '"' . $disabled . '>';
	}
}
