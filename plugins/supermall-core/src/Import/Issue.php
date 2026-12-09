<?php
/**
 * One problem found in an import file.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Import;

/**
 * Immutable issue: where it is, how serious, and what to do.
 */
final class Issue {

	public const ERROR   = 'error';
	public const WARNING = 'warning';

	/**
	 * Constructor.
	 *
	 * @param string $severity Issue::ERROR (file must not be imported) or Issue::WARNING (check, may be fine).
	 * @param int    $row      Spreadsheet row number (the header is row 1); 0 for the whole file.
	 * @param string $column   Column name, or '' for the whole row/file.
	 * @param string $message  Plain-English explanation and fix.
	 */
	public function __construct(
		public readonly string $severity,
		public readonly int $row,
		public readonly string $column,
		public readonly string $message
	) {}

	/**
	 * Whether this issue blocks the import.
	 */
	public function is_error(): bool {
		return self::ERROR === $this->severity;
	}

	/**
	 * One-line text form, e.g. "ERROR row 4, Regular price: ...".
	 */
	public function to_string(): string {
		$where = 0 === $this->row ? 'file' : 'row ' . $this->row;
		if ( '' !== $this->column ) {
			$where .= ', ' . $this->column;
		}
		return strtoupper( $this->severity ) . ' ' . $where . ': ' . $this->message;
	}
}
