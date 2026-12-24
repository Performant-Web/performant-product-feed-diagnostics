<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use Performant\ProductFeedDiagnostics\Admin\ProductBox;
use Performant\ProductFeedDiagnostics\Admin\Screen;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Status\Diagnostics;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// Deactivation and a new site's tables must work whatever else is loaded.
		Lifecycle::register();

		self::wire( class_exists( 'WooCommerce', false ) );
	}

	/**
	 * Everything else, when WooCommerce is loaded. Without it the site has no menu, no tables and no hooks
	 * beyond the requirement check (SPEC §11).
	 *
	 * @param bool $woocommerce Whether WooCommerce is loaded on this site.
	 */
	public static function wire( bool $woocommerce ): void {
		if ( ! $woocommerce ) {
			return;
		}

		// Only wp-admin and WP-CLI change products in a way that leaves rows behind (SPEC §9, F1).
		if ( Recheck::applies() ) {
			Recheck::register();
		}

		Jobs::register(
			'check',
			array(
				'products' => 50,
				'items'    => 200,
				'seconds'  => 20,
			)
		);
		add_action( CheckJob::HOOK, array( CheckJob::class, 'batch' ) );

		if ( is_admin() ) {
			Screen::register();
			add_filter( 'debug_information', array( Diagnostics::class, 'site_health' ) );
			add_action( 'add_meta_boxes_product', array( ProductBox::class, 'add' ) );
			add_action( 'admin_post_' . Recheck::ACTION, array( Recheck::class, 'handle' ) );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-feed', Cli::class );
		}

		add_action( 'rest_api_init', array( Rest::class, 'register' ) );

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perffeed_loaded' );
	}

	/**
	 * The capability every surface requires.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'perffeed_capability', 'manage_woocommerce' );
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFFEED_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFFEED_FILE, true );
		}
	}
}
