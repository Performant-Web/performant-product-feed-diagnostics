<?php
/**
 * The stored facts of one image attachment (SPEC §8 F2, P6).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

/**
 * Reads what WordPress stores about an attachment. No rule is applied here (Checker), and the
 * image itself is never opened or requested: only metadata and a stat of a local file.
 */
final class ImageFacts {

	/**
	 * The facts of an attachment, or null when there is no attachment with that ID.
	 *
	 * Unfiltered reads are used so that a filter from an offloading plugin cannot change what is
	 * reported as stored.
	 *
	 * @param int $attachment_id The attachment's post ID.
	 * @return array{id: int, mime: ?string, width: ?int, height: ?int, bytes: ?int}|null
	 */
	public static function for( int $attachment_id ): ?array {
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return null;
		}

		$metadata = wp_get_attachment_metadata( $attachment_id, true );
		$metadata = is_array( $metadata ) ? $metadata : array();

		return array(
			'id'     => $attachment_id,
			'mime'   => self::mime( $attachment_id ),
			'width'  => self::positive_int( $metadata['width'] ?? null ),
			'height' => self::positive_int( $metadata['height'] ?? null ),
			'bytes'  => self::bytes( $attachment_id, $metadata ),
		);
	}

	/**
	 * The stored MIME type, or null when it is empty.
	 *
	 * @param int $attachment_id The attachment's post ID.
	 * @return string|null
	 */
	private static function mime( int $attachment_id ): ?string {
		$mime = get_post_mime_type( $attachment_id );
		return is_string( $mime ) && '' !== $mime ? $mime : null;
	}

	/**
	 * The file size: the metadata's filesize, otherwise the size of the local file when it exists.
	 *
	 * The file is only stat'ed (is_file, filesize), never opened. A path with a scheme (a remote
	 * or stream address) is never touched, so nothing outside the disk is reached.
	 *
	 * @param int                  $attachment_id The attachment's post ID.
	 * @param array<string, mixed> $metadata      The unfiltered attachment metadata.
	 * @return int|null
	 */
	private static function bytes( int $attachment_id, array $metadata ): ?int {
		$stored = self::positive_int( $metadata['filesize'] ?? null );
		if ( null !== $stored ) {
			return $stored;
		}

		$path = get_attached_file( $attachment_id, true );
		if ( ! is_string( $path ) || '' === $path || false !== strpos( $path, '://' ) || ! is_file( $path ) ) {
			return null;
		}

		$size = filesize( $path );
		return is_int( $size ) ? $size : null;
	}

	/**
	 * An integer above 0, or a string of digits that is one; anything else is unknown.
	 *
	 * @param mixed $value A stored value.
	 * @return int|null
	 */
	private static function positive_int( $value ): ?int {
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value > 0 ? $value : null;
	}
}
