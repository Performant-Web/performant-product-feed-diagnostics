<?php
/**
 * A stand-in for WP-CLI so Cli can run in PHPUnit and be read by PHPStan.
 *
 * @package Performant\ProductFeedDiagnostics
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile, Squiz.Commenting, WordPress, Universal.Files.SeparateFunctionsFromOO

namespace {
	if ( ! class_exists( 'WP_CLI_Exit' ) ) {
		class WP_CLI_Exit extends \RuntimeException {
		}
	}

	if ( ! class_exists( 'WP_CLI' ) ) {
		class WP_CLI {
			/** @var string[] */
			public static array $lines = array();
			/** @var string[] */
			public static array $errors = array();
			/** @var string[] */
			public static array $warnings = array();
			/** @var string[] */
			public static array $successes = array();

			public static function reset(): void {
				self::$lines     = array();
				self::$errors    = array();
				self::$warnings  = array();
				self::$successes = array();
			}
			public static function add_command( $name, $callable ): bool {
				return (bool) ( $name . '' . ( is_string( $callable ) ? $callable : '' ) );
			}
			public static function line( $message = '' ): void {
				self::$lines[] = (string) $message;
			}
			public static function warning( $message ): void {
				self::$warnings[] = (string) $message;
			}
			public static function success( $message ): void {
				self::$successes[] = (string) $message;
			}
			public static function error( $message, $exit = true ): void {
				self::$errors[] = (string) $message;
				if ( $exit ) {
					throw new WP_CLI_Exit( (string) $message, is_int( $exit ) ? $exit : 1 );
				}
			}
			public static function halt( $code ): void {
				throw new WP_CLI_Exit( 'halt', (int) $code );
			}
		}
	}
}

namespace WP_CLI\Utils {
	class Stub_Progress_Bar {
		public int $ticks = 0;
		public function tick( $increment = 1 ): void {
			$this->ticks += (int) $increment;
		}
		public function finish(): void {
		}
	}

	function make_progress_bar( $message, $count ) {
		return new Stub_Progress_Bar();
	}

	/**
	 * @param string                           $format table, json or csv.
	 * @param array<int, array<string, mixed>> $items  Rows.
	 * @param string[]                         $fields Columns.
	 */
	function format_items( $format, $items, $fields ): void {
		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( array_values( $items ) ) );
			return;
		}
		if ( 'csv' === $format ) {
			$out = fopen( 'php://memory', 'w+' );
			fputcsv( $out, $fields, ',', '"', '' );
			foreach ( $items as $item ) {
				fputcsv( $out, array_map( static fn( $f ) => (string) ( $item[ $f ] ?? '' ), $fields ), ',', '"', '' );
			}
			rewind( $out );
			foreach ( explode( "\n", rtrim( (string) stream_get_contents( $out ), "\n" ) ) as $line ) {
				\WP_CLI::line( $line );
			}
			fclose( $out );
			return;
		}
		\WP_CLI::line( implode( "\t", $fields ) );
		foreach ( $items as $item ) {
			\WP_CLI::line( implode( "\t", array_map( static fn( $f ) => (string) ( $item[ $f ] ?? '' ), $fields ) ) );
		}
	}
}
