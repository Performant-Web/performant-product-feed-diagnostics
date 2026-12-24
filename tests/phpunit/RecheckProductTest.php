<?php
/**
 * Recheck::product(), the link and its admin-post handler (SPEC §8 F4).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Recheck;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * The by-hand check of one product: Recheck::product() and the link's handler. The delete hooks are in RecheckTest.
 */
class RecheckProductTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		$this->wipe();
	}

	public function tear_down(): void {
		remove_all_filters( 'perffeed_max_items' );
		remove_all_filters( 'wp_die_handler' );
		remove_all_filters( 'wp_redirect' );
		remove_all_filters( 'pre_http_request' );
		$_GET = array();
		unset( $_SERVER['HTTP_REFERER'] );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
	}

	private function count_rows(): int {
		return Items::count();
	}

	private function simple( string $price = '' ): int {
		$p = new WC_Product_Simple();
		$p->set_name( 'Simple ' . wp_generate_password( 6, false ) );
		if ( '' !== $price ) {
			$p->set_regular_price( $price );
		}
		$p->set_status( 'publish' );
		return $p->save();
	}

	/**
	 * A published variable product with enabled variations.
	 *
	 * @param int $enabled How many.
	 * @return array{int, int[]}
	 */
	private function variable( int $enabled ): array {
		$p = new WC_Product_Variable();
		$p->set_name( 'Variable ' . wp_generate_password( 6, false ) );
		$p->set_status( 'publish' );
		$pid = $p->save();
		$ids = array();
		for ( $i = 0; $i < $enabled; $i++ ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $pid );
			$v->set_regular_price( '5' );
			$v->set_status( 'publish' );
			$ids[] = $v->save();
		}
		return array( $pid, $ids );
	}

	private function has_row( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . Lifecycle::items_table() . ' WHERE item_id = %d', $id ) ); // phpcs:ignore WordPress.DB
	}

	public function test_simple_product_without_price_is_checked_then_removed_in_draft(): void {
		$pid = $this->simple();
		$this->assertSame( 'checked', Recheck::product( $pid )['result'] );
		$this->assertContains( 'price-missing', wp_list_pluck( Items::problems_of( array( $pid ) )[ $pid ], 'rule' ) );
		wp_update_post(
			array(
				'ID'          => $pid,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( 'removed', Recheck::product( $pid )['result'] );
		$this->assertFalse( $this->has_row( $pid ) );
	}

	public function test_grouped_product_is_removed(): void {
		$g = new \WC_Product_Grouped();
		$g->set_name( 'Group' );
		$g->set_status( 'publish' );
		$gid = $g->save();
		$this->assertSame( 'removed', Recheck::product( $gid )['result'] );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_450_variations_write_200_and_the_named_one(): void {
		list( $pid, $ids ) = $this->variable( 450 );
		$out               = Recheck::product( $pid );
		$this->assertTrue( $out['more'] );
		$this->assertSame( 201, $this->count_rows() );
		$this->assertFalse( $this->has_row( $ids[349] ) );

		$this->wipe();
		Recheck::product( $pid, $ids[349] );
		$this->assertSame( 202, $this->count_rows() );
		$this->assertTrue( $this->has_row( $ids[349] ) );
		$this->assertTrue( $this->has_row( $ids[199] ) );
		$this->assertFalse( $this->has_row( $ids[200] ) );
	}

	public function test_205_variations_write_201_rows_and_206_without_the_limit(): void {
		list( $pid ) = $this->variable( 205 );
		Recheck::product( $pid );
		$this->assertSame( 201, $this->count_rows() );
		$this->wipe();
		$out = Recheck::product( $pid, 0, 0 );
		$this->assertSame( 206, $this->count_rows() );
		$this->assertFalse( $out['more'] );
	}

	public function test_disabled_variation_row_is_deleted(): void {
		list( $pid, $ids ) = $this->variable( 2 );
		Recheck::product( $pid );
		$this->assertTrue( $this->has_row( $ids[0] ) );
		wp_update_post(
			array(
				'ID'          => $ids[0],
				'post_status' => 'private',
			)
		);
		Recheck::product( $pid );
		$this->assertFalse( $this->has_row( $ids[0] ) );
		$this->assertTrue( $this->has_row( $ids[1] ) );
	}

	public function test_cap(): void {
		$checked = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$checked[] = $this->simple( '1' );
			Items::write( $checked[ $i ], $checked[ $i ], 'simple', array(), '2026-01-01 00:00:00' );
		}
		add_filter(
			'perffeed_max_items',
			static function () {
				return 5;
			}
		);
		$new = $this->simple();
		$this->assertSame( 'cap', Recheck::product( $new )['result'] );
		$this->assertSame( 5, $this->count_rows() );
		$this->assertSame( 'checked', Recheck::product( $checked[0] )['result'] );
		$this->assertSame( 5, $this->count_rows() );
	}

	public function test_without_tables_nothing_is_done(): void {
		$pid = $this->simple();
		delete_option( Lifecycle::VERSION_OPT );
		$this->assertSame(
			array(
				'result' => 'removed',
				'more'   => false,
			),
			Recheck::product( $pid )
		);
		update_option( Lifecycle::VERSION_OPT, Lifecycle::DB_VERSION );
		$this->assertSame( 0, $this->count_rows() );
	}

	/**
	 * The link must write rows and nothing else: no HTTP request and no queued check.
	 * Logs in as an administrator so the handler reaches Recheck::product().
	 */
	public function test_no_http_and_no_queue(): void {
		$this->user( 'administrator' );
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				++$requests;
				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'body'     => '',
					'headers'  => array(),
				);
			}
		);
		list( $pid ) = $this->variable( 3 );
		$r           = $this->run_handler( $pid, 0, true );
		$this->assertSame( 'redirect', $r[0] );
		$this->assertSame( 4, $this->count_rows() );
		$this->assertSame( 0, $requests );
		$this->assertSame(
			array(),
			as_get_scheduled_actions( array( 'hook' => CheckJob::HOOK, 'status' => 'pending' ), 'ids' ) // phpcs:ignore
		);
	}

	// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test doubles.
	/**
	 * Run the handler as the current user; return the redirect URL, or the die response code.
	 *
	 * @param int  $pid   The product.
	 * @param int  $item  A variation, or 0.
	 * @param bool $valid Whether the nonce is the right one.
	 * @return array{string, string|int} kind (redirect|die) and value.
	 */
	private function run_handler( int $pid, int $item = 0, bool $valid = true ): array {
		$_GET['product']  = (string) $pid; // phpcs:ignore WordPress.Security.NonceVerification
		$_GET['_wpnonce'] = wp_create_nonce( Recheck::ACTION . '_' . ( $valid ? $pid : 0 ) );
		if ( $item ) {
			$_GET['item'] = (string) $item;
		}
		$_REQUEST = $_GET; // phpcs:ignore WordPress.Security.NonceVerification
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title, $args ) {
					throw new \RuntimeException( 'die:' . ( $args['response'] ?? 0 ) . ':' . wp_strip_all_tags( is_string( $message ) ? $message : '' ) );
				};
			}
		);
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . $location );
			}
		);
		try {
			Recheck::handle();
		} catch ( \RuntimeException $e ) {
			$parts = explode( ':', $e->getMessage(), 2 );
			if ( 'die' === $parts[0] ) {
				$rest = explode( ':', $parts[1], 2 );
				return array( 'die', (int) $rest[0], $rest[1] ?? '' );
			}
			return array( 'redirect', $parts[1] );
		}
		return array( 'none', '' );
	}

	// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

	/**
	 * Log in as a role.
	 *
	 * @param string $role The role.
	 */
	private function user( string $role ): void {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		if ( 'subscriber' !== $role ) {
			foreach ( array( 'edit_products', 'edit_others_products', 'edit_published_products' ) as $cap ) {
				wp_get_current_user()->add_cap( $cap );
			}
		}
	}

	public function test_wrong_nonce_is_403_and_writes_nothing(): void {
		$this->user( 'administrator' );
		$pid = $this->simple();
		$r   = $this->run_handler( $pid, 0, false );
		$this->assertSame( array( 'die', 403 ), array( $r[0], $r[1] ) );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_subscriber_is_403(): void {
		$this->user( 'subscriber' );
		$pid = $this->simple();
		$r   = $this->run_handler( $pid );
		$this->assertSame( array( 'die', 403 ), array( $r[0], $r[1] ) );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_deleted_product_is_404(): void {
		$this->user( 'administrator' );
		$pid = $this->simple();
		wp_delete_post( $pid, true );
		$r = $this->run_handler( $pid );
		$this->assertSame( 'die', $r[0] );
		$this->assertSame( 404, $r[1] );
		$this->assertStringContainsString( "Product #$pid was not found.", $r[2] );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_valid_request_redirects_inside_admin_with_flags(): void {
		$this->user( 'administrator' );
		$made                    = $this->variable( 201 );
		$_SERVER['HTTP_REFERER'] = admin_url( 'admin.php?page=perffeed' );
		$r                       = $this->run_handler( $made[0] );
		$this->assertSame( 'redirect', $r[0] );
		$this->assertStringStartsWith( admin_url( 'admin.php?page=perffeed' ), $r[1] );
		$this->assertStringContainsString( 'perffeed_more=1', $r[1] );
		$this->assertStringNotContainsString( 'perffeed_cap', $r[1] );
	}

	public function test_cap_flag_and_outside_referer_falls_back_to_edit_screen(): void {
		$this->user( 'administrator' );
		Items::write( 999991, 999991, 'simple', array(), '2026-01-01 00:00:00' );
		add_filter(
			'perffeed_max_items',
			static function () {
				return 1;
			}
		);
		$pid                     = $this->simple();
		$_SERVER['HTTP_REFERER'] = 'https://elsewhere.example/page';
		$r                       = $this->run_handler( $pid );
		$this->assertSame( 'redirect', $r[0] );
		$this->assertStringContainsString( 'post=' . $pid, $r[1] );
		$this->assertStringContainsString( 'perffeed_cap=1', $r[1] );
		$this->assertStringStartsWith( admin_url(), $r[1] );
	}
}
