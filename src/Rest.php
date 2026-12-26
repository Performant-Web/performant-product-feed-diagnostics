<?php
/**
 * The REST routes of the screen (SPEC §8 F5, §9).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use Performant\ProductFeedDiagnostics\Core\Routes;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Starts, cancels and reports the check. Registration runs no query.
 */
final class Rest {

	/**
	 * Register the routes (on rest_api_init).
	 */
	public static function register(): void {
		Routes::add( '/check', 'POST', array( self::class, 'check' ) );
		Routes::add( '/check/cancel', 'POST', array( self::class, 'cancel' ) );
		Routes::add( '/status', 'GET', array( self::class, 'status' ) );
		Routes::add(
			'/settings',
			'POST',
			array( self::class, 'settings' ),
			array(
				'brand_source'      => array( 'type' => 'string' ),
				'gtin_source'       => array( 'type' => 'string' ),
				'warn_missing_gtin' => array( 'type' => 'boolean' ),
				'keep_data'         => array( 'type' => 'boolean' ),
				'schedule'          => array( 'type' => 'string' ),
			)
		);
	}

	/**
	 * POST /check.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function check() {
		if ( is_multisite() && get_site_option( 'perffeed_cleaned' ) ) {
			return Routes::error( 'perffeed_removed', __( 'This plugin\'s data was removed from the network.', 'performant-product-feed-diagnostics' ), 409 );
		}
		$started = CheckJob::start();
		if ( 202 !== $started['status'] ) {
			return Routes::error( 'perffeed_busy', __( 'A check is already running.', 'performant-product-feed-diagnostics' ), 409 );
		}
		return new WP_REST_Response( self::body(), 202 );
	}

	/**
	 * POST /check/cancel.
	 */
	public static function cancel(): WP_REST_Response {
		CheckJob::cancel();
		return new WP_REST_Response( self::body(), 200 );
	}

	/**
	 * GET /status: runs the dead-run test first.
	 */
	public static function status(): WP_REST_Response {
		CheckJob::revive();
		return new WP_REST_Response( self::body(), 200 );
	}

	/**
	 * POST /settings: any subset of the five settings.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$given = array_intersect_key( $request->get_params(), array_flip( array( 'brand_source', 'gtin_source', 'warn_missing_gtin', 'keep_data', 'schedule' ) ) );
		if ( ! $given ) {
			return Routes::error( 'rest_missing_callback_param', __( 'Send at least one setting.', 'performant-product-feed-diagnostics' ), 400 );
		}
		$saved = Sources::save( $given );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved['schedule_line'] = Schedule::line();
		return new WP_REST_Response( $saved, 200 );
	}

	/**
	 * The status body.
	 *
	 * @return array<string, mixed>
	 */
	private static function body(): array {
		$run   = Run::read();
		$total = (int) ( $run['total'] ?? 0 );
		return array(
			'running' => null !== $run,
			'waiting' => CheckJob::waiting(),
			'done'    => min( (int) ( $run['done'] ?? 0 ), $total ),
			'total'   => $total,
			'items'   => (int) ( $run['items'] ?? 0 ),
			'header'  => Status::header(),
		);
	}
}
