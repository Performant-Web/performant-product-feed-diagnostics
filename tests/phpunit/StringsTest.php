<?php
/**
 * Must never 1 (SPEC §6.1): no string of ours says what Google has decided.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use WP_UnitTestCase;

/**
 * Scans the translatable strings of every file in src/.
 */
class StringsTest extends WP_UnitTestCase {

	private const FUNCTIONS = array( '__', '_e', '_x', '_n', 'esc_html__', 'esc_html_e', 'esc_attr__', 'esc_attr_e', 'esc_html_x', '_nx' );
	private const BANNED    = array( 'approved', 'eligible', 'accepted' );

	/**
	 * The words that appear in translatable strings of the given PHP code.
	 *
	 * @param string $code PHP source.
	 * @return string[] The offending strings.
	 */
	private function offending_strings( string $code ): array {
		$found  = array();
		$tokens = array_values(
			array_filter(
				token_get_all( $code ),
				static fn( $t ) => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
			)
		);
		foreach ( $tokens as $i => $token ) {
			if ( ! is_array( $token ) || T_STRING !== $token[0] || ! in_array( $token[1], self::FUNCTIONS, true ) ) {
				continue;
			}
			if ( '(' !== ( $tokens[ $i + 1 ] ?? null ) ) {
				continue;
			}
			// _n and _nx take two strings (singular, plural); the others one.
			$limit   = in_array( $token[1], array( '_n', '_nx' ), true ) ? 2 : 1;
			$strings = array();
			for ( $j = $i + 2; isset( $tokens[ $j ] ) && ')' !== $tokens[ $j ]; $j++ ) {
				if ( is_array( $tokens[ $j ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $j ][0] ) {
					$strings[] = substr( $tokens[ $j ][1], 1, -1 );
				}
				if ( count( $strings ) >= $limit ) {
					break;
				}
			}
			foreach ( $strings as $string ) {
				foreach ( self::BANNED as $word ) {
					if ( false !== stripos( $string, $word ) ) {
						$found[] = $string;
					}
				}
			}
		}
		return $found;
	}

	public function test_no_string_in_src_says_what_google_decided(): void {
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src' ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local source file.
				$code = (string) file_get_contents( $file->getPathname() );
				$this->assertSame( array(), $this->offending_strings( $code ), $file->getFilename() );
			}
		}
	}

	public function test_the_scanner_catches_a_fixture(): void {
		$this->assertSame(
			array( 'Your product is approved' ),
			$this->offending_strings( "<?php echo __( 'Your product is approved', 'x' );" )
		);
		$this->assertSame( array(), $this->offending_strings( "<?php echo __( 'Fine', 'x' ); \$a = 'approved';" ) );
	}
}
