<?php
/**
 * Reads a product CSV the same way WooCommerce's importer does (RFC 4180, no escape character).
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Import;

/**
 * Parsed CSV: headers, rows keyed by header, and file-level issues.
 */
final class CsvFile {

	public const MAX_BYTES = 10485760;

	/**
	 * Constructor.
	 *
	 * @param string[]                          $headers Column names, trimmed.
	 * @param array<int, array<string, string>> $rows    Spreadsheet row number => header => value.
	 * @param Issue[]                           $issues  Problems reading the file.
	 */
	public function __construct(
		public readonly array $headers,
		public readonly array $rows,
		public readonly array $issues
	) {}

	/**
	 * Parse CSV text.
	 *
	 * @param string $text File contents.
	 */
	public static function from_string( string $text ): self {
		if ( strlen( $text ) > self::MAX_BYTES ) {
			return self::fail( 'The file is larger than 10 MB. Split it into smaller files.' );
		}
		if ( str_starts_with( $text, "\xEF\xBB\xBF" ) ) {
			$text = substr( $text, 3 );
		}
		if ( '' === trim( $text ) ) {
			return self::fail( 'The file is empty.' );
		}
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return self::fail( 'The file is not UTF-8. In your spreadsheet app, save as "CSV UTF-8 (comma delimited)".' );
		}

		$handle = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $handle, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $handle );

		$issues  = array();
		$rows    = array();
		$headers = fgetcsv( $handle, 0, ',', '"', '' );
		$headers = array_map( static fn( $h ) => trim( (string) $h ), false === $headers ? array() : $headers );

		$seen = array();
		foreach ( $headers as $header ) {
			if ( '' === $header ) {
				$issues[] = new Issue( Issue::ERROR, 1, '', 'A column has no heading. Delete empty columns or give them a name.' );
			} elseif ( isset( $seen[ strtolower( $header ) ] ) ) {
				$issues[] = new Issue( Issue::ERROR, 1, $header, 'This column heading appears twice.' );
			}
			$seen[ strtolower( $header ) ] = true;
		}

		$line = 1;
		while ( true ) {
			$record = fgetcsv( $handle, 0, ',', '"', '' );
			if ( false === $record ) {
				break;
			}
			++$line;
			$values = array_map( static fn( $v ) => (string) $v, $record );
			if ( '' === implode( '', array_map( 'trim', $values ) ) ) {
				continue;
			}
			if ( count( $values ) !== count( $headers ) ) {
				// Spreadsheet apps drop trailing empty cells; pad those, refuse real extra cells.
				$extra = array_slice( $values, count( $headers ) );
				if ( count( $values ) > count( $headers ) && '' !== implode( '', array_map( 'trim', $extra ) ) ) {
					$issues[] = new Issue( Issue::ERROR, $line, '', 'This row has more cells than there are column headings. Check for a stray comma or a missing quote.' );
					continue;
				}
				$values = array_slice( array_pad( $values, count( $headers ), '' ), 0, count( $headers ) );
			}
			$rows[ $line ] = array_combine( $headers, array_map( 'trim', $values ) );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( array() === $rows && array() === $issues ) {
			$issues[] = new Issue( Issue::ERROR, 0, '', 'The file has headings but no product rows.' );
		}

		return new self( $headers, $rows, $issues );
	}

	/**
	 * File that could not be read.
	 *
	 * @param string $message Reason.
	 */
	private static function fail( string $message ): self {
		return new self( array(), array(), array( new Issue( Issue::ERROR, 0, '', $message ) ) );
	}
}
