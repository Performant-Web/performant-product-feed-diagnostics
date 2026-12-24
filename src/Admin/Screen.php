<?php
/**
 * The screen: WooCommerce → Product Feed Diagnostics (SPEC §8 F5, §9).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Admin;

use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Plugin;
use Performant\ProductFeedDiagnostics\Status;
use Performant\ProductFeedDiagnostics\Status\Diagnostics;

/**
 * The shell: the menu entry, the status header, the note, Check now with progress, and Cancel.
 */
final class Screen {

	const SLUG = 'perffeed';

	/**
	 * The page's hook suffix, or '' before the menu is added.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hook the screen up (wp-admin only).
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add the one submenu page.
	 */
	public static function add_menu(): void {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'Product Feed Diagnostics', 'performant-product-feed-diagnostics' ),
			__( 'Product Feed Diagnostics', 'performant-product-feed-diagnostics' ),
			Plugin::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( is_string( $hook ) && '' !== $hook ) {
			self::$hook = $hook;
			add_action( 'load-' . $hook, array( self::class, 'load' ) );
		}
	}

	/**
	 * On load: tables (§11), then the dead-run test (F1 step 8).
	 */
	public static function load(): void {
		Lifecycle::ensure();
		CheckJob::revive();
	}

	/**
	 * Load the script on our screen only.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script(
			'perffeed-screen',
			plugins_url( 'assets/js/screen.js', PERFFEED_FILE ),
			array( 'wp-api-fetch' ),
			PERFFEED_VERSION,
			true
		);
	}

	/**
	 * Render the page.
	 */
	public static function render(): void {
		$header  = Status::header();
		$run     = Run::read(); // Read once here and shared with the controls and the diagnostics block (SPEC §10 budget).
		$classes = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'green' => 'notice-success',
			'grey'  => 'notice-info',
		);
		$class   = $classes[ $header['colour'] ] ?? 'notice-info';

		echo '<div class="wrap perffeed-screen" data-perffeed-screen="1">';
		echo '<h1>' . esc_html__( 'Product Feed Diagnostics', 'performant-product-feed-diagnostics' ) . '</h1>';
		echo '<div id="perffeed-header" class="notice inline ' . esc_attr( $class ) . '" data-line="' . esc_attr( $header['line'] ) . '"><p class="perffeed-header-text">' . esc_html( $header['text'] ) . '</p>';
		if ( '' !== $header['fix'] ) {
			echo '<p class="perffeed-header-fix">' . esc_html( $header['fix'] ) . '</p>';
		}
		echo '</div>';

		if ( 'cleaned' !== $header['line'] ) {
			$note = Status::note();
			if ( '' !== $note ) {
				echo '<p class="perffeed-note">' . esc_html( $note ) . '</p>';
			}
			self::controls( $run );
			self::tabs();
			SourcesTab::foot();
			self::diagnostics( $header, $run );
		}
		echo '</div>';
	}

	/**
	 * The tab bar and the active tab. An unknown tab is the Problems tab.
	 */
	private static function tabs(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only arguments of a list.
		$request = (array) wp_unslash( $_GET );
		$active  = isset( $request['tab'] ) && in_array( $request['tab'], array( 'rules', 'sources' ), true ) ? $request['tab'] : 'problems';
		$labels  = array(
			'problems' => __( 'Problems', 'performant-product-feed-diagnostics' ),
			'rules'    => __( 'Rules', 'performant-product-feed-diagnostics' ),
			'sources'  => __( 'Sources', 'performant-product-feed-diagnostics' ),
		);
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $labels as $tab => $label ) {
			$url = add_query_arg(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				admin_url( 'admin.php' )
			);
			printf(
				'<a class="nav-tab%1$s"%2$s href="%3$s">%4$s</a>',
				$tab === $active ? ' nav-tab-active' : '',
				$tab === $active ? ' aria-current="page"' : '',
				esc_url( $url ),
				esc_html( $label )
			);
		}
		echo '</nav>';
		if ( 'rules' === $active ) {
			RulesTab::render();
			return;
		}
		if ( 'sources' === $active ) {
			SourcesTab::render();
			return;
		}
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		ProblemsTab::render( $request );
	}

	/**
	 * The progress line and the buttons; one of Check now and Cancel is hidden.
	 *
	 * @param array<string, mixed>|null $run The run, read once by render().
	 */
	private static function controls( ?array $run ): void {
		$running = null !== $run;
		$total   = (int) ( $run['total'] ?? 0 );
		$done    = min( (int) ( $run['done'] ?? 0 ), $total );
		$hidden  = ' hidden';

		/* translators: 1: products done, 2: products in total. */
		$line = _n( '%1$d of %2$d product checked', '%1$d of %2$d products checked', $total, 'performant-product-feed-diagnostics' );
		printf(
			'<p id="perffeed-progress" role="status" data-one="%1$s" data-many="%2$s"%3$s>%4$s</p>',
			/* translators: 1: products done, 2: products in total. */
			esc_attr__( '%1$d of %2$d product checked', 'performant-product-feed-diagnostics' ),
			/* translators: 1: products done, 2: products in total. */
			esc_attr__( '%1$d of %2$d products checked', 'performant-product-feed-diagnostics' ),
			$running ? '' : esc_attr( $hidden ),
			$running ? esc_html( sprintf( $line, $done, $total ) ) : ''
		);
		echo '<p>';
		printf(
			'<button type="button" id="perffeed-check" class="button button-primary"%1$s>%2$s</button> ',
			$running ? esc_attr( $hidden ) : '',
			esc_html__( 'Check now', 'performant-product-feed-diagnostics' )
		);
		printf(
			'<button type="button" id="perffeed-cancel" class="button"%1$s>%2$s</button>',
			$running ? '' : esc_attr( $hidden ),
			esc_html__( 'Cancel', 'performant-product-feed-diagnostics' )
		);
		echo '</p>';
	}

	/**
	 * The Copy diagnostics block: a textarea to select all, no script.
	 *
	 * @param array{colour:string,line:string,text:string,fix:string} $header The status header already read.
	 * @param array<string, mixed>|null                               $run    The run already read.
	 */
	private static function diagnostics( array $header, ?array $run ): void {
		echo '<h2>' . esc_html__( 'Copy diagnostics', 'performant-product-feed-diagnostics' ) . '</h2>';
		echo '<p><label for="perffeed-diagnostics">' . esc_html__( 'Diagnostics for support requests', 'performant-product-feed-diagnostics' ) . '</label></p>';
		$known = array(
			'header' => $header,
			'run'    => $run,
		);
		echo '<textarea id="perffeed-diagnostics" class="large-text code" rows="20" readonly>' . esc_textarea( Diagnostics::text( $known ) ) . '</textarea>';
		echo '<p>' . esc_html__( 'Select all the text in the box, copy it, and paste it into your support request.', 'performant-product-feed-diagnostics' ) . '</p>';
	}
}
