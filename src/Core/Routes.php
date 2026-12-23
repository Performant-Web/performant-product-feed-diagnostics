<?php
/**
 * REST route registration with a mandatory capability check and one error shape (CORE C4).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Core;

use Performant\ProductFeedDiagnostics\Plugin;
use WP_Error;

/**
 * Every route goes through add(), so none can be registered without a permission check.
 */
final class Routes {

	const NAMESPACE = 'performant-feed/v1';

	/**
	 * Register a route. Cookie auth with the wp_rest nonce is WordPress's own; without a nonce the request is
	 * not logged in, so it gets 401, and a logged-in user without the capability gets 403.
	 *
	 * @param non-falsy-string     $path     Path under the namespace, e.g. '/status'.
	 * @param string               $method   HTTP method.
	 * @param callable             $callback The handler.
	 * @param array<string, mixed> $args     The args schema.
	 */
	public static function add( string $path, string $method, callable $callback, array $args = array() ): void {
		register_rest_route(
			self::NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => $callback,
				'permission_callback' => static function (): bool {
					return current_user_can( Plugin::capability() );
				},
				'args'                => $args,
			)
		);
	}

	/**
	 * An error in the one shape: code, message and data.status.
	 *
	 * @param string $code    Machine code.
	 * @param string $message Translated message.
	 * @param int    $status  HTTP status.
	 */
	public static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
