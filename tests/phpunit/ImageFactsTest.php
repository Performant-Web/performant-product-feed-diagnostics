<?php
/**
 * The image cases of SPEC §8 F2 (P6): an attachment's stored facts, never a request for the image.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\ImageFacts;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers ImageFacts::for(). Every test also asserts that no HTTP request was made.
 */
class ImageFactsTest extends WP_UnitTestCase {

	/**
	 * Every HTTP request the test run tried to make. Must never 2: it must stay empty.
	 *
	 * @var string[]
	 */
	private array $requests = array();

	/** Folder under the uploads directory where the test writes its files. */
	private const FOLDER = 'perffeed-image-facts';

	/**
	 * Records any HTTP request and refuses it.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'refuse_request' ), 10, 3 );
	}

	/**
	 * Removes the filter, deletes the files the test wrote, and asserts no request was made.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'refuse_request' ), 10 );
		$dir   = $this->folder_path();
		$files = glob( $dir . '/*' );
		foreach ( false === $files ? array() : $files as $file ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		if ( is_dir( $dir ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		parent::tear_down();
		$this->assertSame( array(), $this->requests, 'ImageFacts must not make an HTTP request.' );
	}

	/**
	 * Refuses a request and remembers its address.
	 *
	 * @param mixed  $pre  Value from earlier filters.
	 * @param array  $args The request arguments.
	 * @param string $url  The address requested.
	 * @return WP_Error
	 */
	public function refuse_request( $pre, $args, $url ): WP_Error {
		unset( $pre, $args );
		$this->requests[] = (string) $url;
		return new WP_Error( 'perffeed_refused', 'Refused by the test.' );
	}

	/**
	 * Creates an attachment with the given MIME type and stored metadata.
	 *
	 * @param string     $mime     The MIME type stored on the attachment.
	 * @param array|null $metadata The attachment metadata, or null for none.
	 * @param string     $file     The file the attachment points to, relative to uploads.
	 * @return int The attachment ID.
	 */
	private function make_attachment( string $mime, ?array $metadata, string $file = 'perffeed-image-facts/missing.jpg' ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => $mime,
			)
		);
		if ( null !== $metadata ) {
			update_post_meta( $id, '_wp_attachment_metadata', $metadata );
		}
		return $id;
	}

	/**
	 * Absolute path of the test folder under uploads.
	 *
	 * @return string
	 */
	private function folder_path(): string {
		$uploads = wp_upload_dir();
		return $uploads['basedir'] . '/' . self::FOLDER;
	}

	/**
	 * Writes a real file of the given size into the test folder.
	 *
	 * @param string $name The file name.
	 * @param int    $size The size in bytes.
	 * @return string The file path relative to uploads.
	 */
	private function write_file( string $name, int $size ): string {
		wp_mkdir_p( $this->folder_path() );
		file_put_contents( $this->folder_path() . '/' . $name, str_repeat( 'x', $size ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return self::FOLDER . '/' . $name;
	}

	/**
	 * Metadata from a large image gives its size and file size.
	 */
	public function test_large_image_gives_pixels_and_bytes(): void {
		$id = $this->make_attachment(
			'image/jpeg',
			array(
				'width'    => 9000,
				'height'   => 8000,
				'filesize' => 19084083,
			)
		);

		$facts = ImageFacts::for( $id );

		$this->assertSame(
			array(
				'id'     => $id,
				'mime'   => 'image/jpeg',
				'width'  => 9000,
				'height' => 8000,
				'bytes'  => 19084083,
			),
			$facts
		);
	}

	/**
	 * The MIME type is the stored one, whatever the metadata says.
	 */
	public function test_mime_type_is_the_stored_one(): void {
		$id = $this->make_attachment(
			'image/avif',
			array(
				'width'  => 300,
				'height' => 300,
			)
		);

		$this->assertSame( 'image/avif', ImageFacts::for( $id )['mime'] );
	}

	/**
	 * An empty stored MIME type gives null.
	 */
	public function test_empty_mime_type_gives_null(): void {
		$id = $this->make_attachment(
			'',
			array(
				'width'  => 300,
				'height' => 300,
			)
		);

		$this->assertNull( ImageFacts::for( $id )['mime'] );
	}

	/**
	 * Metadata without width and height gives null for both.
	 */
	public function test_missing_dimensions_give_null(): void {
		$id = $this->make_attachment( 'image/png', array( 'filesize' => 1200 ) );

		$facts = ImageFacts::for( $id );

		$this->assertNull( $facts['width'] );
		$this->assertNull( $facts['height'] );
		$this->assertSame( 1200, $facts['bytes'] );
	}

	/**
	 * Dimensions stored as numeric strings are read; zero and junk are unknown.
	 */
	public function test_dimensions_must_be_positive_integers(): void {
		$id = $this->make_attachment(
			'image/png',
			array(
				'width'  => '640',
				'height' => 0,
			)
		);

		$facts = ImageFacts::for( $id );

		$this->assertSame( 640, $facts['width'] );
		$this->assertNull( $facts['height'] );
	}

	/**
	 * With no filesize in the metadata, the size of the file on disk is used.
	 */
	public function test_bytes_come_from_the_file_when_metadata_has_no_filesize(): void {
		$file = $this->write_file( 'local.jpg', 4321 );
		$id   = $this->make_attachment(
			'image/jpeg',
			array(
				'width'  => 100,
				'height' => 100,
			),
			$file
		);

		$this->assertSame( 4321, ImageFacts::for( $id )['bytes'] );
	}

	/**
	 * The metadata's filesize wins over the file on disk.
	 */
	public function test_metadata_filesize_wins_over_the_file(): void {
		$file = $this->write_file( 'both.jpg', 4321 );
		$id   = $this->make_attachment( 'image/jpeg', array( 'filesize' => 999 ), $file );

		$this->assertSame( 999, ImageFacts::for( $id )['bytes'] );
	}

	/**
	 * An offloaded image: dimensions in the metadata, no local file. Bytes are unknown.
	 */
	public function test_offloaded_image_has_pixels_but_no_bytes(): void {
		$id = $this->make_attachment(
			'image/jpeg',
			array(
				'width'  => 500,
				'height' => 500,
			),
			self::FOLDER . '/not-on-this-disk.jpg'
		);

		$facts = ImageFacts::for( $id );

		$this->assertSame( 500, $facts['width'] );
		$this->assertSame( 500, $facts['height'] );
		$this->assertNull( $facts['bytes'] );
	}

	/**
	 * An ID of 0, a deleted attachment and a non-attachment post each give null.
	 */
	public function test_missing_or_non_attachment_ids_give_null(): void {
		$deleted = $this->make_attachment(
			'image/jpeg',
			array(
				'width'  => 10,
				'height' => 10,
			)
		);
		wp_delete_attachment( $deleted, true );
		$post = self::factory()->post->create();

		$this->assertNull( ImageFacts::for( 0 ) );
		$this->assertNull( ImageFacts::for( $deleted ) );
		$this->assertNull( ImageFacts::for( $post ) );
	}
}
