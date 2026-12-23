<?php
/**
 * The "Product feed check" box on the product edit screen (SPEC §8 F4).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Admin;

use Performant\ProductFeedDiagnostics\Catalogue;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Plugin;
use Performant\ProductFeedDiagnostics\Recheck;
use Performant\ProductFeedDiagnostics\Rules;
use Performant\ProductFeedDiagnostics\Sources;

/**
 * Plain server-rendered HTML with WordPress's own styles: no script and no stylesheet of ours.
 */
final class ProductBox {

	const MAX_SHOWN = 20;

	/**
	 * Add the box for a user who can edit the product.
	 *
	 * @param \WP_Post $post The product.
	 */
	public static function add( $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) || ( is_multisite() && get_site_option( 'perffeed_cleaned' ) ) ) {
			return;
		}
		if ( false === get_option( Lifecycle::VERSION_OPT, false ) ) {
			Lifecycle::ensure();
		}
		add_meta_box( 'perffeed-product-box', __( 'Product feed check', 'performant-product-feed-diagnostics' ), array( self::class, 'render' ), 'product', 'normal', 'low' );
	}

	/**
	 * Print the box.
	 *
	 * @param \WP_Post $post The product.
	 */
	public static function render( $post ): void {
		$id = (int) $post->ID;
		echo wp_kses_post( self::body( $id ) );
		echo '<p class="description">' . esc_html( Rules::note() ) . '</p>';
	}

	/**
	 * The box's content for the first matching state, before the note. Escaped here.
	 *
	 * @param int $id Product ID.
	 */
	private static function body( int $id ): string {
		if ( ! Items::ready() ) {
			return '<p>' . esc_html__( 'The plugin\'s tables could not be created, so this product can\'t be checked. WooCommerce → Product Feed Diagnostics shows the error.', 'performant-product-feed-diagnostics' ) . '</p>';
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		if ( ! $product || ! Catalogue::is_product( $product ) ) {
			return '<p>' . esc_html__( 'Only published products without a password are checked.', 'performant-product-feed-diagnostics' ) . '</p>';
		}
		$kind = Catalogue::kind( $product );
		if ( null === $kind ) {
			return '<p>' . esc_html__( 'Grouped products are not checked; the products in the group are.', 'performant-product-feed-diagnostics' ) . '</p>';
		}
		$rows = Items::box( $id );
		$own  = null;
		foreach ( $rows as $row ) {
			if ( $row['kind'] === $kind ) {
				$own = $row;
				break;
			}
		}
		$link = '<p><a class="button" href="' . esc_url( Recheck::link( $id ) ) . '">' . esc_html__( 'Check this product', 'performant-product-feed-diagnostics' ) . '</a></p>';
		if ( null === $own ) {
			return '<p>' . esc_html__( 'Not checked yet.', 'performant-product-feed-diagnostics' ) . '</p>' . $link . self::notices();
		}
		$unchecked = Catalogue::VARIABLE === $kind ? Items::unchecked_variations( $id ) : 0;
		$when      = self::date( (string) $own['checked'] );
		$problems  = array_values( array_filter( $rows, static fn( $row ) => null !== $row['rule'] ) );
		/* translators: %s: a date */
		$checked = '<p>' . esc_html( sprintf( __( 'Checked %s', 'performant-product-feed-diagnostics' ), $when ) ) . '</p>';
		if ( $problems ) {
			return self::problems( $id, $problems ) . self::unchecked_line( $unchecked ) . $checked . $link . self::notices();
		}
		if ( 0 === $unchecked ) {
			/* translators: %s: a date */
			$clear = '<p>' . esc_html( sprintf( __( 'No problems found. Checked %s.', 'performant-product-feed-diagnostics' ), $when ) ) . '</p>';
			return $clear . $link . self::notices();
		}
		return '<p>' . esc_html__( 'No problems found in the checked items.', 'performant-product-feed-diagnostics' ) . '</p>' . self::unchecked_line( $unchecked ) . $checked . $link . self::notices();
	}

	/**
	 * The problems, errors first, at most 20, then "and <n> more".
	 *
	 * @param int                              $id       Product ID.
	 * @param array<int, array<string, mixed>> $problems One row each.
	 */
	private static function problems( int $id, array $problems ): string {
		$total  = count( $problems );
		$source = Sources::settings()['brand_source'];
		$order  = array_flip( Rules::slugs() );
		usort(
			$problems,
			static fn( $a, $b ) => array( 'error' === $a['level'] ? 0 : 1, (int) $a['item_id'], $order[ $a['rule'] ] ?? 0 )
				<=> array( 'error' === $b['level'] ? 0 : 1, (int) $b['item_id'], $order[ $b['rule'] ] ?? 0 )
		);
		$out  = '';
		$last = '';
		foreach ( array_slice( $problems, 0, self::MAX_SHOWN ) as $row ) {
			$rule = Rules::get( (string) $row['rule'] );
			if ( null === $rule ) {
				continue;
			}
			if ( $row['level'] !== $last ) {
				$last = (string) $row['level'];
				$out .= '<h4>' . esc_html( 'error' === $last ? __( 'Errors', 'performant-product-feed-diagnostics' ) : __( 'Warnings', 'performant-product-feed-diagnostics' ) ) . '</h4>';
			}
			$out .= self::problem( $rule, $row, $source );
		}
		if ( $total > self::MAX_SHOWN ) {
			/* translators: %d: the number of problems not listed */
			$more = esc_html( sprintf( __( 'and %d more', 'performant-product-feed-diagnostics' ), $total - self::MAX_SHOWN ) );
			if ( current_user_can( Plugin::capability() ) ) {
				$url  = add_query_arg(
					array(
						'page'    => Screen::SLUG,
						'tab'     => 'problems',
						'view'    => 'all',
						'product' => $id,
					),
					admin_url( 'admin.php' )
				);
				$more = '<a href="' . esc_url( $url ) . '">' . $more . '</a>';
			}
			$out .= '<p>' . $more . '</p>';
		}
		return $out;
	}

	/**
	 * One problem, under its variation's name when it belongs to one.
	 *
	 * @param array<string, mixed> $rule   The rule.
	 * @param array<string, mixed> $row    The problem's row.
	 * @param string               $source The brand source setting.
	 */
	private static function problem( array $rule, array $row, string $source ): string {
		$out = '<p>';
		if ( 'variation' === $row['kind'] ) {
			/* translators: %d: a variation ID */
			$name = sprintf( __( 'Variation #%d', 'performant-product-feed-diagnostics' ), (int) $row['item_id'] );
			if ( '' !== (string) $row['excerpt'] ) {
				/* translators: 1: "Variation #<id>", 2: its attributes */
				$name = sprintf( __( '%1$s: %2$s', 'performant-product-feed-diagnostics' ), $name, $row['excerpt'] );
			}
			$out .= '<em>' . esc_html( $name ) . '</em><br>';
		}
		$out .= '<strong>' . esc_html( $rule['label'] ) . '</strong>';
		if ( '' !== (string) $row['detail'] ) {
			$out .= ' ' . esc_html( $row['detail'] );
		}
		$out .= '<br>' . esc_html( Rules::fix( $rule['rule'], $source ) );
		$out .= ' <a href="' . esc_url( $rule['google'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google\'s rule', 'performant-product-feed-diagnostics' ) . '</a>';
		return $out . '</p>';
	}

	/**
	 * "<n> variations have not been checked yet.", or nothing.
	 *
	 * @param int $n The count.
	 */
	private static function unchecked_line( int $n ): string {
		if ( $n < 1 ) {
			return '';
		}
		/* translators: %d: a number of variations */
		return '<p>' . esc_html( sprintf( _n( '%d variation has not been checked yet.', '%d variations have not been checked yet.', $n, 'performant-product-feed-diagnostics' ), $n ) ) . '</p>';
	}

	/**
	 * The lines the redirect of the link asks for.
	 */
	private static function notices(): string {
		$out = '';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks which line to print; nothing is changed.
		if ( 1 === absint( $_GET['perffeed_more'] ?? 0 ) ) {
			$out .= '<p>' . esc_html( sprintf( /* translators: %d: a number of variations */ __( 'This product has more than %d variations. Check now checks them all.', 'performant-product-feed-diagnostics' ), Recheck::MAX_ITEMS ) ) . '</p>';
		}
		if ( 1 === absint( $_GET['perffeed_cap'] ?? 0 ) ) {
			/* translators: %s: a number of items */
			$out .= '<p>' . esc_html( sprintf( __( 'This store has more than %s items, so this product was not checked. The cap can be raised with the `perffeed_max_items` filter.', 'performant-product-feed-diagnostics' ), number_format_i18n( Items::cap() ) ) ) . '</p>';
		}
        // phpcs:enable
		return $out;
	}

	/**
	 * A stored UTC time in the site's date format.
	 *
	 * @param string $utc UTC Y-m-d H:i:s.
	 */
	private static function date( string $utc ): string {
		$time = strtotime( $utc . ' UTC' );
		return false === $time ? '' : (string) wp_date( get_option( 'date_format' ), $time );
	}
}
