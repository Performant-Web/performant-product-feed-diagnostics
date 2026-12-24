<?php
/**
 * The feed lab (SPEC §12): a small catalogue with one product per line of the F2 table and per
 * boundary case, built in the current site. Dev and tests only: tests/ never ships (.distignore).
 * Needs no network. Every post, term and file it makes carries the marker `_feed_lab_case`.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use RuntimeException;
use WC_Product;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

// phpcs:disable -- a test-only fixture.

/**
 * Builds and removes the lab.
 */
class FeedLab {

	public const MARKER = '_feed_lab_case';
	private const GTIN  = '4006381333931';
	private const BAD   = '4006381333932';
	private const E     = 'error';
	private const W     = 'warning';

	/**
	 * Case => item reference => list of [ rule, level, detail ]; null when the product gives no item.
	 */
	public const EXPECTED = array(
		'clean'                      => array( 'product' => array() ),
		'title-missing'              => array( 'product' => array( array( 'title-missing', self::E, '' ) ) ),
		'title-150'                  => array( 'product' => array() ),
		'title-151'                  => array( 'product' => array( array( 'title-long', self::W, '151' ) ) ),
		'title-entity'               => array( 'product' => array() ),
		'title-caps'                 => array( 'product' => array( array( 'title-caps', self::W, '' ) ) ),
		'title-caps-nbsp'            => array( 'product' => array( array( 'title-caps', self::W, '' ) ) ),
		'title-usbc'                 => array( 'product' => array() ),
		'title-cjk'                  => array( 'product' => array() ),
		'title-digits'               => array( 'product' => array() ),
		'description-missing'        => array( 'product' => array( array( 'description-missing', self::E, '' ) ) ),
		'description-long'           => array( 'product' => array( array( 'description-long', self::W, '5001' ) ) ),
		'description-shortcode'      => array( 'product' => array() ),
		'description-shortcode-only' => array( 'product' => array( array( 'description-missing', self::E, '' ) ) ),
		'image-missing'              => array( 'product' => array( array( 'image-missing', self::E, '' ) ) ),
		'image-deleted'              => array( 'product' => array( array( 'image-missing', self::E, '' ) ) ),
		'image-500'                  => array( 'product' => array() ),
		'image-499'                  => array( 'product' => array( array( 'image-small', self::E, '499 × 800' ) ) ),
		'image-8000'                 => array( 'product' => array() ),
		'image-9000'                 => array( 'product' => array( array( 'image-large', self::E, '72 megapixels' ) ) ),
		'image-18mb'                 => array( 'product' => array( array( 'image-large', self::E, '18.2 MB' ) ) ),
		'image-avif'                 => array( 'product' => array( array( 'image-format', self::E, 'image/avif' ) ) ),
		'image-svg'                  => array( 'product' => array( array( 'image-format', self::E, 'image/svg+xml' ) ) ),
		'image-empty-mime'           => array( 'product' => array( array( 'image-small', self::E, '300 × 300' ) ) ),
		'image-no-dims'              => array( 'product' => array() ),
		'image-offloaded'            => array( 'product' => array() ),
		'price-empty'                => array( 'product' => array( array( 'price-missing', self::E, 'empty' ) ) ),
		'price-zero'                 => array( 'product' => array( array( 'price-missing', self::E, 'zero' ) ) ),
		'price-cent'                 => array( 'product' => array() ),
		'brand-missing'              => array( 'product' => array( array( 'brand-missing', self::E, '' ) ) ),
		'brand-placeholder'          => array( 'product' => array( array( 'brand-placeholder', self::E, 'N/A' ) ) ),
		'brand-long'                 => array( 'product' => array( array( 'brand-long', self::W, '71' ) ) ),
		'brand-two-terms'            => array( 'product' => array() ),
		'gtin-13'                    => array( 'product' => array() ),
		'gtin-12'                    => array( 'product' => array() ),
		'gtin-8'                     => array( 'product' => array() ),
		'gtin-14'                    => array( 'product' => array() ),
		'gtin-dashed'                => array( 'product' => array() ),
		'gtin-spaced'                => array( 'product' => array() ),
		'gtin-check-digit'           => array( 'product' => array( array( 'gtin-invalid', self::E, 'check-digit' ) ) ),
		'gtin-length'                => array( 'product' => array( array( 'gtin-invalid', self::E, 'length' ) ) ),
		'gtin-isbn10'                => array( 'product' => array( array( 'gtin-invalid', self::E, 'length' ) ) ),
		'gtin-format'                => array( 'product' => array( array( 'gtin-invalid', self::E, 'length' ) ) ),
		'gtin-dash'                  => array( 'product' => array( array( 'gtin-missing', self::W, '' ) ) ),
		'gtin-empty'                 => array( 'product' => array( array( 'gtin-missing', self::W, '' ) ) ),
		'everything-missing'         => array(
			'product' => array(
				array( 'title-missing', self::E, '' ),
				array( 'description-missing', self::E, '' ),
				array( 'image-missing', self::E, '' ),
				array( 'price-missing', self::E, 'empty' ),
				array( 'brand-missing', self::E, '' ),
				array( 'gtin-missing', self::W, '' ),
			),
		),
		'variable'                   => array(
			'product'     => array(),
			'variation:1' => array( array( 'price-missing', self::E, 'empty' ) ),
			'variation:2' => array( array( 'gtin-invalid', self::E, 'check-digit' ) ),
			'variation:3' => array( array( 'image-small', self::E, '300 × 300' ) ),
		),
		'variable-parent-gtin'       => array(
			'product'     => array(),
			'variation:1' => array( array( 'gtin-missing', self::W, '' ) ),
		),
		'variation-deleted-image'    => array(
			'product'     => array(),
			'variation:1' => array(),
		),
		'variable-empty'             => array( 'product' => array() ),
		'grouped'                    => null,
		'draft'                      => null,
		'password'                   => null,
		'throws'                     => array( 'product' => array() ),
	);

	/**
	 * Filters added by throw_on().
	 *
	 * @var callable[]
	 */
	private static $filters = array();

	/**
	 * Build the catalogue.
	 *
	 * @return array<string, array{product: int, variations: int[]}>
	 */
	public static function build(): array {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			throw new RuntimeException( 'Feed lab: the gd extension is needed' );
		}
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			register_taxonomy( 'product_brand', 'product' );
		}
		$map = array();
		foreach ( self::overrides() as $case => $over ) {
			$map[ $case ] = array(
				'product'    => self::simple( $case, $over ),
				'variations' => array(),
			);
		}
		$map['grouped'] = array(
			'product'    => self::grouped( $map ),
			'variations' => array(),
		);
		foreach ( array( 'variable', 'variable-parent-gtin', 'variation-deleted-image', 'variable-empty' ) as $case ) {
			$map[ $case ] = self::variable( $case );
		}
		$ordered = array();
		foreach ( array_keys( self::EXPECTED ) as $case ) {
			$ordered[ $case ] = $map[ $case ];
		}
		return $ordered;
	}

	/**
	 * Delete everything the lab made.
	 */
	public static function reset(): void {
		global $wpdb;
		foreach ( self::$filters as $f ) {
			remove_filter( 'perffeed_skip_product', $f, 1 );
		}
		self::$filters = array();
		$rows          = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_type FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = %s ORDER BY p.ID DESC", self::MARKER ) );
		foreach ( $rows as $row ) {
			if ( 'attachment' === $row->post_type ) {
				wp_delete_attachment( (int) $row->ID, true );
			} else {
				wp_delete_post( (int) $row->ID, true );
			}
		}
		if ( taxonomy_exists( 'product_brand' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_brand',
					'hide_empty' => false,
					'meta_key'   => self::MARKER,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				wp_delete_term( $term->term_id, 'product_brand' );
			}
		}
		wp_cache_flush();
	}

	/**
	 * Make the check of one product throw, in the first code of its turn.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function throw_on( int $product_id ): void {
		$f = static function ( $skip, $product = null ) use ( $product_id ) {
			if ( $product instanceof WC_Product && $product->get_id() === $product_id ) {
				throw new RuntimeException( 'Feed lab: deliberate failure' );
			}
			return $skip;
		};
		add_filter( 'perffeed_skip_product', $f, 1, 2 );
		self::$filters[] = $f;
	}

	/**
	 * What each simple-product case changes from the base product.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function overrides(): array {
		$meta = static function ( $mime, $w, $h, $size = null ) {
			return array( 'meta', $mime, $w, $h, $size );
		};
		$jpg  = 'image/jpeg';
		$o    = array(
			'clean'                      => array(),
			'title-missing'              => array( 'name' => '' ),
			'title-150'                  => array( 'name' => str_repeat( 'a', 150 ) ),
			'title-151'                  => array( 'name' => str_repeat( 'a', 151 ) ),
			'title-entity'               => array( 'name' => str_repeat( 'a', 147 ) . ' &amp;' ),
			'title-caps'                 => array( 'name' => 'BLUE COTTON SHIRT' ),
			'title-caps-nbsp'            => array( 'name' => "BLUE\u{A0}COTTON\u{A0}SHIRT" ),
			'title-usbc'                 => array( 'name' => 'USB-C' ),
			'title-cjk'                  => array( 'name' => '蓝色棉质衬衫男士长袖' ),
			'title-digits'               => array( 'name' => '1234-5678 #9' ),
			'description-missing'        => array(
				'desc'  => '',
				'short' => '',
			),
			'description-long'           => array( 'desc' => str_repeat( 'a', 5001 ) ),
			'description-shortcode'      => array(
				'desc'  => '[gallery]<p></p>',
				'short' => 'Soft cotton.',
			),
			'description-shortcode-only' => array( 'desc' => '[gallery]<p></p>' ),
			'image-missing'              => array( 'image' => null ),
			'image-deleted'              => array( 'image' => 'deleted' ),
			'image-500'                  => array( 'image' => array( 'gen', 500, 500 ) ),
			'image-499'                  => array( 'image' => array( 'gen', 499, 800 ) ),
			'image-8000'                 => array( 'image' => $meta( $jpg, 8000, 8000 ) ),
			'image-9000'                 => array( 'image' => $meta( $jpg, 9000, 8000, 19084083 ) ),
			'image-18mb'                 => array( 'image' => $meta( $jpg, 4000, 3000, 19084083 ) ),
			'image-avif'                 => array( 'image' => $meta( 'image/avif', 300, 300 ) ),
			'image-svg'                  => array( 'image' => $meta( 'image/svg+xml', null, null ) ),
			'image-empty-mime'           => array( 'image' => $meta( '', 300, 300 ) ),
			'image-no-dims'              => array( 'image' => $meta( $jpg, null, null ) ),
			'image-offloaded'            => array( 'image' => $meta( $jpg, 800, 800 ) ),
			'price-empty'                => array( 'price' => '' ),
			'price-zero'                 => array( 'price' => '0' ),
			'price-cent'                 => array( 'price' => '0.01' ),
			'brand-missing'              => array( 'brand' => array() ),
			'brand-placeholder'          => array( 'brand' => array( 'N/A' ) ),
			'brand-long'                 => array( 'brand' => array( str_repeat( 'b', 71 ) ) ),
			'brand-two-terms'            => array( 'brand' => array( 'Zeta', 'Acme' ) ),
		);
		$gtins = array(
			'gtin-13'          => self::GTIN,
			'gtin-12'          => '036000291452',
			'gtin-8'           => '73513537',
			'gtin-14'          => '10614141000415',
			'gtin-dashed'      => '4006-3813 33931',
			'gtin-spaced'      => ' 4006381333931 ',
			'gtin-check-digit' => self::BAD,
			'gtin-length'      => '40063813339',
			'gtin-isbn10'      => '0306406152',
			'gtin-format'      => 'ABC123',
			'gtin-dash'        => '-',
			'gtin-empty'       => '',
		);
		foreach ( $gtins as $case => $gtin ) {
			$o[ $case ] = array( 'gtin' => $gtin );
		}
		$o['everything-missing'] = array(
			'name'  => '',
			'desc'  => '',
			'image' => null,
			'price' => '',
			'brand' => array(),
			'gtin'  => '',
		);
		$o['draft']              = array( 'status' => 'draft' );
		$o['password']           = array( 'password' => 'secret' );
		$o['throws']             = array();
		$o['description-shortcode-only']['short'] = '';
		return $o;
	}

	/**
	 * The base product every case starts from.
	 *
	 * @return array<string, mixed>
	 */
	private static function base(): array {
		return array(
			'name'     => 'Cotton Shirt',
			'desc'     => 'Soft cotton shirt.',
			'short'    => '',
			'image'    => array( 'gen', 800, 800 ),
			'price'    => '12',
			'brand'    => array( 'Acme' ),
			'gtin'     => self::GTIN,
			'status'   => 'publish',
			'password' => '',
		);
	}

	private static function simple( string $case, array $over ): int {
		$o = array_merge( self::base(), $over );
		$p = new WC_Product_Simple();
		$p->set_name( '' === $o['name'] ? 'x' : $o['name'] );
		$p->set_description( $o['desc'] );
		$p->set_short_description( $o['short'] );
		$p->set_regular_price( $o['price'] );
		$p->set_status( $o['status'] );
		$id = $p->save();
		self::finish( $id, $case, $o );
		if ( '' !== $o['password'] ) {
			wp_update_post(
				array(
					'ID'            => $id,
					'post_password' => $o['password'],
				)
			);
		}
		wp_set_object_terms( $id, self::terms( $o['brand'], $case ), 'product_brand' );
		return $id;
	}

	/**
	 * Write what WooCommerce's setters would change or refuse (name, GTIN), and the image, directly.
	 *
	 * @param int    $id   Post ID.
	 * @param string $case Case name.
	 * @param array  $o    Values.
	 */
	private static function finish( int $id, string $case, array $o ): void {
		global $wpdb;
		update_post_meta( $id, self::MARKER, $case );
		$wpdb->update( $wpdb->posts, array( 'post_title' => $o['name'] ), array( 'ID' => $id ) );
		update_post_meta( $id, '_global_unique_id', $o['gtin'] );
		if ( null !== $o['image'] ) {
			update_post_meta( $id, '_thumbnail_id', self::image( $o['image'], $case ) );
		}
		clean_post_cache( $id );
		wc_delete_product_transients( $id );
	}

	private static function grouped( array $map ): int {
		$p = new WC_Product_Grouped();
		$p->set_name( 'Cotton Shirt' );
		$p->set_children( array( $map['clean']['product'], $map['title-caps']['product'] ) );
		$id = $p->save();
		update_post_meta( $id, self::MARKER, 'grouped' );
		return $id;
	}

	/**
	 * A variable product with its variations (SPEC §12).
	 *
	 * @param string $case Case name.
	 * @return array{product: int, variations: int[]}
	 */
	private static function variable( string $case ): array {
		$p = new WC_Product_Variable();
		$p->set_name( 'Cotton Shirt' );
		$p->set_description( 'Soft cotton shirt.' );
		$id = $p->save();
		$parent_gtin = 'variable-parent-gtin' === $case || 'variable' === $case ? self::GTIN : '';
		self::finish( $id, $case, array_merge( self::base(), array( 'gtin' => $parent_gtin ) ) );
		wp_set_object_terms( $id, self::terms( array( 'Acme' ), $case ), 'product_brand' );
		// Each row: price, GTIN, image, status.
		$rows = array(
			'variable'                => array(
				array( '', self::GTIN, null, 'publish' ),
				array( '12', self::BAD, null, 'publish' ),
				array( '12', self::GTIN, array( 'gen', 300, 300 ), 'publish' ),
				array( '', self::GTIN, null, 'private' ),
			),
			'variable-parent-gtin'    => array( array( '12', '', null, 'publish' ) ),
			'variation-deleted-image' => array( array( '12', self::GTIN, 'deleted', 'publish' ) ),
			'variable-empty'          => array(),
		);
		$ids  = array();
		foreach ( $rows[ $case ] as $r ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $id );
			$v->set_regular_price( $r[0] );
			$v->set_status( $r[3] );
			$vid = $v->save();
			self::finish(
				$vid,
				$case,
				array(
					'name'  => get_the_title( $vid ),
					'gtin'  => $r[1],
					'image' => $r[2],
				)
			);
			$ids[] = $vid;
		}
		sort( $ids );
		return array(
			'product'    => $id,
			'variations' => $ids,
		);
	}

	/**
	 * Brand terms, made if missing; ours carry the marker.
	 *
	 * @param string[] $names Term names.
	 * @param string   $case  Case name.
	 * @return int[]
	 */
	private static function terms( array $names, string $case ): array {
		$ids = array();
		foreach ( $names as $name ) {
			$t = term_exists( $name, 'product_brand' );
			if ( ! $t ) {
				$t = wp_insert_term( $name, 'product_brand' );
				add_term_meta( $t['term_id'], self::MARKER, $case );
			}
			$ids[] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
		}
		return $ids;
	}

	/**
	 * An attachment: a real JPEG ('gen'), metadata only ('meta'), or one deleted after it was set.
	 *
	 * @param array|string $spec What to make.
	 * @param string       $case Case name.
	 */
	private static function image( $spec, string $case ): int {
		if ( 'deleted' === $spec ) {
			$id = self::image( array( 'meta', 'image/jpeg', 800, 800, null ), $case );
			wp_delete_attachment( $id, true );
			return $id;
		}
		$gen  = 'gen' === $spec[0];
		$dir  = wp_upload_dir();
		$name = 'feed-lab-' . $case . '-' . wp_generate_password( 6, false ) . '.jpg';
		$mime = $gen ? 'image/jpeg' : $spec[1];
		$w    = $gen ? $spec[1] : $spec[2];
		$h    = $gen ? $spec[2] : $spec[3];
		if ( $gen ) {
			wp_mkdir_p( $dir['path'] );
			$im = imagecreatetruecolor( $w, $h );
			imagejpeg( $im, $dir['path'] . '/' . $name );
			imagedestroy( $im );
		}
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => $name,
				'post_status'    => 'inherit',
			),
			$dir['path'] . '/' . $name
		);
		add_post_meta( $id, self::MARKER, $case );
		$meta = array( 'file' => ltrim( $dir['subdir'], '/' ) . '/' . $name );
		if ( $w ) {
			$meta['width']  = $w;
			$meta['height'] = $h;
		}
		if ( ! $gen && $spec[4] ) {
			$meta['filesize'] = $spec[4];
		}
		wp_update_attachment_metadata( $id, $meta );
		return (int) $id;
	}
}
