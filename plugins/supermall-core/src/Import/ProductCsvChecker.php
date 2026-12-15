<?php
/**
 * Checks a product CSV before it is given to WooCommerce's importer.
 *
 * WooCommerce silently creates any category, brand or attribute value it does not recognise, so a typo
 * becomes a new, empty-looking category in the shop. This checker catches that and other mistakes first.
 *
 * Two modes:
 * - "new":    adds products. Every row must be a draft (Published = -1) and carry an import batch tag.
 * - "update": changes existing products, matched by SKU (or ID). Must not touch the Published column.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Import;

use Supermall\Admin\ReviewRules;

/**
 * Pure validation: no WordPress calls, so it runs in tests and from the command line.
 */
final class ProductCsvChecker {

	public const MODE_NEW    = 'new';
	public const MODE_UPDATE = 'update';

	public const BATCH_COLUMN = 'Meta: _sm_import_batch';

	private const TYPES = array( 'simple', 'variable', 'variation' );

	private const KNOWN_COLUMNS = array(
		'ID',
		'Type',
		'SKU',
		'GTIN, UPC, EAN, or ISBN',
		'Name',
		'Published',
		'Is featured?',
		'Visibility in catalog',
		'Short description',
		'Description',
		'Date sale price starts',
		'Date sale price ends',
		'Tax status',
		'Tax class',
		'In stock?',
		'Stock',
		'Low stock amount',
		'Backorders allowed?',
		'Sold individually?',
		'Weight (kg)',
		'Length (cm)',
		'Width (cm)',
		'Height (cm)',
		'Allow customer reviews?',
		'Purchase note',
		'Sale price',
		'Regular price',
		'Categories',
		'Tags',
		'Shipping class',
		'Images',
		'Parent',
		'Position',
		'Brands',
		'Supplier',
		'Supplier cost',
		self::BATCH_COLUMN,
	);

	/**
	 * Hidden fields an import must never write directly: prices and costs go through their own columns (costs are
	 * logged), supplier links through the Supplier column.
	 */
	private const PROTECTED_META = '/^Meta: _(supermall_|sm_supplier|price$|regular_price$|sale_price$|dokan)/i';

	private const MONEY = '/^\d+(\.\d{1,2})?$/';

	/**
	 * Issues found so far.
	 *
	 * @var list<Issue>
	 */
	private array $issues = array();

	/**
	 * Brands not created by code: name => rows using it.
	 *
	 * @var array<string, list<int>>
	 */
	private array $new_brands = array();

	/**
	 * Check a parsed file.
	 *
	 * @param CsvFile $file Parsed CSV.
	 * @param string  $mode self::MODE_NEW or self::MODE_UPDATE.
	 * @return list<Issue>
	 */
	public function check( CsvFile $file, string $mode ): array {
		$this->issues     = $file->issues;
		$this->new_brands = array();
		if ( array() === $file->rows ) {
			return $this->issues;
		}

		$headers    = $file->headers;
		$attributes = $this->attribute_indexes( $headers );
		$this->check_headers( $headers, $attributes, $mode );
		if ( self::MODE_NEW === $mode && array() !== array_diff( $this->required_columns(), $headers ) ) {
			return $this->issues;
		}

		$skus     = array();
		$variable = array();
		$children = array();
		$combos   = array();
		$batches  = array();

		foreach ( $file->rows as $line => $row ) {
			$type = strtolower( $row['Type'] ?? '' );
			$sku  = $row['SKU'] ?? '';

			$this->check_identity( $line, $row, $type, $mode, $skus );
			$this->check_published( $line, $row, $mode );
			$this->check_text( $line, $row, $type, $mode );
			$this->check_categories( $line, $row, $type, $mode );
			$this->check_brands( $line, $row, $type );
			$this->check_prices( $line, $row, $type, $mode );
			$this->check_stock_and_size( $line, $row );
			$this->check_images( $line, $row, $type );
			$this->check_supplier( $line, $row, $type );
			$values = $this->check_attributes( $line, $row, $type, $attributes );

			if ( self::MODE_NEW === $mode ) {
				$batches[ $row[ self::BATCH_COLUMN ] ?? '' ][] = $line;
			}

			if ( 'variable' === $type && '' !== $sku ) {
				$variable[ strtolower( $sku ) ] = array(
					'line'   => $line,
					'values' => $values,
				);
				$children[ strtolower( $sku ) ] = 0;
			}

			if ( 'variation' === $type ) {
				$this->check_variation( $line, $row, $values, $mode, $variable, $children, $combos );
			} elseif ( '' !== ( $row['Parent'] ?? '' ) ) {
				$this->add( Issue::ERROR, $line, 'Parent', 'Only "variation" rows (bag sizes, colours…) have a Parent. Clear this cell or change Type to variation.' );
			}
		}

		foreach ( $children as $sku => $count ) {
			if ( 0 === $count && self::MODE_NEW === $mode ) {
				$this->add( Issue::ERROR, $variable[ $sku ]['line'], 'Type', 'This variable product has no variation rows below it, so nothing could be bought. Add a row for each size/option, or change Type to simple.' );
			}
		}

		$known = ImportReference::known_brands();
		foreach ( $this->new_brands as $brand => $lines ) {
			$hint = self::closest( (string) $brand, $known );
			$this->add(
				Issue::WARNING,
				$lines[0],
				'Brands',
				sprintf(
					'New brand "%s" will be created (%d row%s). Check the spelling.%s',
					$brand,
					count( $lines ),
					1 === count( $lines ) ? '' : 's',
					null === $hint ? '' : sprintf( ' (Existing brand: "%s".)', $hint )
				)
			);
		}

		if ( self::MODE_NEW === $mode ) {
			$this->check_batches( $batches );
		}

		if ( self::MODE_UPDATE === $mode ) {
			$this->check_update_blanks( $file );
		}

		if ( count( $file->rows ) > 2000 ) {
			$this->add( Issue::WARNING, 0, '', 'More than 2,000 rows. Consider splitting the file so a problem affects fewer products.' );
		}

		return $this->issues;
	}

	/**
	 * Whether any issue is an error.
	 */
	public function has_errors(): bool {
		foreach ( $this->issues as $issue ) {
			if ( $issue->is_error() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Columns a "new" file must have.
	 *
	 * @return list<string>
	 */
	public function required_columns(): array {
		return array( 'Type', 'SKU', 'Name', 'Published', 'Categories', 'Regular price', self::BATCH_COLUMN );
	}

	/**
	 * Map attribute number => its column names.
	 *
	 * @param string[] $headers Headers.
	 * @return array<int, array<string, string>>
	 */
	private function attribute_indexes( array $headers ): array {
		$out = array();
		foreach ( $headers as $header ) {
			if ( preg_match( '/^Attribute (\d+) (name|value\(s\)|visible|global|default)$/', $header, $m ) ) {
				$out[ (int) $m[1] ][ $m[2] ] = $header;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Header-level checks.
	 *
	 * @param string[]                          $headers    Headers.
	 * @param array<int, array<string, string>> $attributes Attribute columns.
	 * @param string                            $mode       Mode.
	 */
	private function check_headers( array $headers, array $attributes, string $mode ): void {
		foreach ( $headers as $header ) {
			if ( '' === $header || in_array( $header, self::KNOWN_COLUMNS, true ) || preg_match( '/^Attribute \d+ /', $header ) ) {
				continue;
			}
			if ( 1 === preg_match( self::PROTECTED_META, $header ) ) {
				$this->add( Issue::ERROR, 1, $header, 'This hidden field must not be imported directly. Use the Regular price, Sale price, Supplier and Supplier cost columns instead, so changes are checked and logged.' );
				continue;
			}
			if ( str_starts_with( $header, 'Meta: ' ) ) {
				$this->add( Issue::WARNING, 1, $header, 'Extra "Meta:" column. It will be saved as hidden product data; make sure it holds no personal or supplier-private information.' );
				continue;
			}
			$this->add( Issue::WARNING, 1, $header, 'WooCommerce does not recognise this column heading, so it will be skipped unless you map it during import. Check the spelling against the template.' );
		}

		foreach ( $attributes as $number => $columns ) {
			if ( ! isset( $columns['name'], $columns['value(s)'] ) ) {
				$this->add( Issue::ERROR, 1, 'Attribute ' . $number, 'Attribute ' . $number . ' needs both a "name" and a "value(s)" column.' );
			}
		}

		if ( self::MODE_NEW === $mode ) {
			foreach ( array_diff( $this->required_columns(), $headers ) as $missing ) {
				$this->add( Issue::ERROR, 1, $missing, 'Required column is missing. Start from the template so all columns are there.' );
			}
			if ( in_array( 'ID', $headers, true ) ) {
				$this->add( Issue::ERROR, 1, 'ID', 'New-product files must not have an ID column (IDs belong to products already on the site). Use an update file to change existing products.' );
			}
			return;
		}

		if ( ! in_array( 'SKU', $headers, true ) && ! in_array( 'ID', $headers, true ) ) {
			$this->add( Issue::ERROR, 1, 'SKU', 'An update file needs a SKU (or ID) column so WooCommerce knows which product each row changes.' );
		}
		if ( in_array( 'Published', $headers, true ) ) {
			$this->add( Issue::ERROR, 1, 'Published', 'Remove the Published column from update files: it would hide or show products. Publish and unpublish in wp-admin instead.' );
		}
	}

	/**
	 * Type and SKU.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $type Lower-case type.
	 * @param string                $mode Mode.
	 * @param array<string, int>    $skus Seen SKUs (lower-case) => row.
	 */
	private function check_identity( int $line, array $row, string $type, string $mode, array &$skus ): void {
		if ( '' === $type ) {
			if ( self::MODE_NEW === $mode ) {
				$this->add( Issue::ERROR, $line, 'Type', 'Type is empty. Use simple, variable or variation.' );
			}
		} elseif ( ! in_array( $type, self::TYPES, true ) ) {
			$this->add( Issue::ERROR, $line, 'Type', sprintf( '"%s" is not allowed. Use simple (one version), variable (has sizes/options) or variation (one size/option of the product above).', $row['Type'] ) );
		}

		$sku = $row['SKU'] ?? '';
		$id  = $row['ID'] ?? '';
		if ( '' === $sku ) {
			if ( self::MODE_NEW === $mode || '' === $id ) {
				$this->add( Issue::ERROR, $line, 'SKU', 'SKU is empty. Every row needs its own SKU; it is how later price and stock updates find the product.' );
			}
		} elseif ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $sku ) ) {
			$this->add( Issue::ERROR, $line, 'SKU', sprintf( '"%s" is not a valid SKU. Use letters, numbers, dot, dash or underscore only (no spaces), up to 64 characters.', $sku ) );
		} elseif ( str_starts_with( strtoupper( $sku ), 'EXAMPLE' ) ) {
			$this->add( Issue::ERROR, $line, 'SKU', 'This is an example row from the template. Delete it before importing.' );
		} elseif ( isset( $skus[ strtolower( $sku ) ] ) ) {
			$this->add( Issue::ERROR, $line, 'SKU', sprintf( 'SKU "%s" is already used on row %d. Every row needs a different SKU.', $sku, $skus[ strtolower( $sku ) ] ) );
		} else {
			$skus[ strtolower( $sku ) ] = $line;
		}

		if ( '' !== $id && ! preg_match( '/^\d+$/', $id ) ) {
			$this->add( Issue::ERROR, $line, 'ID', 'ID must be a whole number (the product ID shown in wp-admin).' );
		}
	}

	/**
	 * Published: new products always arrive as drafts.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $mode Mode.
	 */
	private function check_published( int $line, array $row, string $mode ): void {
		if ( self::MODE_NEW === $mode && '-1' !== ( $row['Published'] ?? '' ) ) {
			$this->add( Issue::ERROR, $line, 'Published', 'Must be -1 (draft). New products are reviewed in wp-admin before they are published.' );
		}
	}

	/**
	 * Name and descriptions.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $type Type.
	 * @param string                $mode Mode.
	 */
	private function check_text( int $line, array $row, string $type, string $mode ): void {
		$name = $row['Name'] ?? '';
		if ( '' === $name && self::MODE_NEW === $mode && 'variation' !== $type ) {
			$this->add( Issue::ERROR, $line, 'Name', 'Name is empty.' );
		} elseif ( mb_strlen( $name ) > 200 ) {
			$this->add( Issue::ERROR, $line, 'Name', 'Name is longer than 200 characters. Move the details into the description.' );
		}

		foreach ( array( 'Name', 'Short description', 'Description', 'Purchase note' ) as $column ) {
			$value = $row[ $column ] ?? '';
			if ( preg_match( '/<\s*(script|iframe|object|embed|form|style|link|meta)\b|javascript\s*:|\son[a-z]+\s*=/i', $value ) ) {
				$this->add( Issue::ERROR, $line, $column, 'Contains code that is not allowed in product text (scripts, frames, forms or event handlers). Use plain text, or simple formatting such as <strong> and <ul>.' );
			}
		}
	}

	/**
	 * Categories must already exist: WooCommerce would otherwise create a new category for every typo.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $type Type.
	 * @param string                $mode Mode.
	 */
	private function check_categories( int $line, array $row, string $type, string $mode ): void {
		$value = $row['Categories'] ?? '';
		if ( 'variation' === $type ) {
			if ( '' !== $value ) {
				$this->add( Issue::WARNING, $line, 'Categories', 'Variation rows take their category from the main product; this cell is ignored. Leave it empty.' );
			}
			return;
		}
		if ( '' === $value ) {
			if ( self::MODE_NEW === $mode ) {
				$this->add( Issue::ERROR, $line, 'Categories', 'Category is empty. Use a path from the allowed list, e.g. "Poultry & Farm Supplies > Gamefowl Feeds".' );
			}
			return;
		}

		$paths  = ImportReference::category_paths();
		$exact  = array_merge( $paths['subcategories'], $paths['departments'] );
		$lookup = array();
		foreach ( $exact as $path ) {
			$lookup[ strtolower( $path ) ] = $path;
		}

		// Names such as "Books, Office & School" contain a comma, which WooCommerce reads as "next category".
		foreach ( $exact as $path ) {
			if ( str_contains( $path, ',' ) && false !== stripos( (string) preg_replace( '/\s*>\s*/', ' > ', $value ), $path ) ) {
				$this->add( Issue::ERROR, $line, 'Categories', sprintf( 'Write the comma inside "%s" as \\, (backslash comma): "%s". Otherwise it is read as two categories.', $path, self::escape_commas( $path ) ) );
				return;
			}
		}

		foreach ( self::split_list( $value ) as $item ) {
			$path = (string) preg_replace( '/\s*>\s*/', ' > ', $item );
			if ( in_array( $path, $paths['subcategories'], true ) ) {
				continue;
			}
			if ( in_array( $path, $paths['departments'], true ) ) {
				$this->add( Issue::WARNING, $line, 'Categories', sprintf( '"%s" is a whole department. Shoppers find products more easily in a subcategory, e.g. "%s > …".', $path, $path ) );
				continue;
			}
			if ( isset( $lookup[ strtolower( $path ) ] ) ) {
				$this->add( Issue::ERROR, $line, 'Categories', sprintf( '"%s" must be spelled exactly "%s" (capital letters matter), otherwise a duplicate category is created.', $item, self::escape_commas( $lookup[ strtolower( $path ) ] ) ) );
				continue;
			}
			$hint = self::closest( $path, $exact );
			$this->add(
				Issue::ERROR,
				$line,
				'Categories',
				sprintf( '"%s" is not an existing category, so WooCommerce would create a new one.%s', $item, null === $hint ? ' Use a path from the allowed list.' : sprintf( ' Did you mean "%s"?', self::escape_commas( $hint ) ) )
			);
		}
	}

	/**
	 * Brands: a new brand is allowed but flagged, because a typo makes a second brand.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $type Type.
	 */
	private function check_brands( int $line, array $row, string $type ): void {
		$value = $row['Brands'] ?? '';
		if ( '' === $value ) {
			return;
		}
		if ( 'variation' === $type ) {
			$this->add( Issue::WARNING, $line, 'Brands', 'Variation rows take their brand from the main product; this cell is ignored. Leave it empty.' );
			return;
		}
		$known = ImportReference::known_brands();
		foreach ( self::split_list( $value ) as $brand ) {
			if ( in_array( $brand, $known, true ) ) {
				continue;
			}
			foreach ( $known as $candidate ) {
				if ( strtolower( $candidate ) === strtolower( $brand ) ) {
					$this->add( Issue::ERROR, $line, 'Brands', sprintf( '"%s" must be spelled exactly "%s", otherwise a second brand is created.', $brand, $candidate ) );
					continue 2;
				}
			}
			$this->new_brands[ $brand ][] = $line;
		}
	}

	/**
	 * Prices: plain numbers in pesos.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $type Type.
	 * @param string                $mode Mode.
	 */
	private function check_prices( int $line, array $row, string $type, string $mode ): void {
		$regular = $row['Regular price'] ?? '';
		$sale    = $row['Sale price'] ?? '';

		if ( 'variable' === $type ) {
			if ( '' !== $regular || '' !== $sale ) {
				$this->add( Issue::WARNING, $line, 'Regular price', 'A variable product\'s price is ignored; put a price on each variation row instead.' );
			}
			return;
		}

		foreach ( array(
			'Regular price' => $regular,
			'Sale price'    => $sale,
		) as $column => $value ) {
			if ( '' === $value ) {
				continue;
			}
			if ( ! preg_match( self::MONEY, $value ) ) {
				$this->add( Issue::ERROR, $line, $column, sprintf( '"%s" is not a plain amount. Write pesos as a number only, e.g. 1250 or 1250.50 (no ₱, no commas, no spaces).', $value ) );
			} elseif ( (float) $value > 1000000 ) {
				$this->add( Issue::WARNING, $line, $column, sprintf( '₱%s is over one million. Check for an extra zero.', $value ) );
			}
		}

		if ( '' === $regular && self::MODE_NEW === $mode ) {
			$this->add( Issue::ERROR, $line, 'Regular price', 'Price is empty. Products without a price cannot be bought.' );
		} elseif ( '' !== $regular && preg_match( self::MONEY, $regular ) && 0.0 === (float) $regular ) {
			$this->add( Issue::ERROR, $line, 'Regular price', 'Price is 0. Products would be given away free.' );
		}

		if ( '' !== $sale && preg_match( self::MONEY, $sale ) && preg_match( self::MONEY, $regular ) && (float) $sale >= (float) $regular ) {
			$this->add( Issue::ERROR, $line, 'Sale price', 'Sale price must be lower than the regular price.' );
		}
	}

	/**
	 * Supplier and supplier cost.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $type Type.
	 */
	private function check_supplier( int $line, array $row, string $type ): void {
		$supplier = $row['Supplier'] ?? '';
		$cost     = $row['Supplier cost'] ?? '';
		$problem  = ReviewRules::row_problem( $type, $supplier, $cost );
		if ( '' !== $problem['message'] ) {
			$this->add( Issue::ERROR, $line, $problem['column'], $problem['message'] );
		}
	}

	/**
	 * Stock and shipping weight.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 */
	private function check_stock_and_size( int $line, array $row ): void {
		$stock = $row['Stock'] ?? '';
		if ( '' !== $stock && ! preg_match( '/^\d+$/', $stock ) ) {
			$this->add( Issue::ERROR, $line, 'Stock', 'Stock must be a whole number (0 or more), or empty if you do not track stock for this item.' );
		}
		$in_stock = strtolower( $row['In stock?'] ?? '' );
		if ( '' !== $in_stock && ! in_array( $in_stock, array( '1', '0', 'backorder' ), true ) ) {
			$this->add( Issue::ERROR, $line, 'In stock?', 'Use 1 (in stock), 0 (out of stock) or backorder.' );
		}
		foreach ( array( 'Weight (kg)', 'Length (cm)', 'Width (cm)', 'Height (cm)' ) as $column ) {
			$value = $row[ $column ] ?? '';
			if ( '' === $value ) {
				continue;
			}
			if ( ! preg_match( '/^\d+(\.\d+)?$/', $value ) || 0.0 === (float) $value ) {
				$this->add( Issue::ERROR, $line, $column, 'Must be a number greater than 0, without units (the unit is in the column heading).' );
			} elseif ( 'Weight (kg)' === $column && (float) $value > 1000 ) {
				$this->add( Issue::WARNING, $line, $column, 'Over 1,000 kg. Weight is in kilograms; check it is not in grams.' );
			}
		}
	}

	/**
	 * True when an image link ends in a name a camera, phone or chat app gives (IMG_1234.jpg, DSC0001.jpg,
	 * PXL_20261215_….jpg, WhatsApp Image …, Screenshot …, image (1).png) or in digits only. Such names tell search
	 * engines nothing about the product (Phase 8 step 1).
	 *
	 * @param string $url Image link.
	 */
	public static function camera_file_name( string $url ): bool {
		$path = (string) parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper, unit tested without WordPress.
		$name = strtolower( rawurldecode( pathinfo( $path, PATHINFO_FILENAME ) ) );
		return 1 === preg_match( '/^(img|dsc|dscn|dcim|pxl|mvimg|photo|image|screenshot|whatsapp[ _-]?image|received|fb_img|signal)[\s_\-]*[\d\s_\-().atw]*$|^[\d\s_\-().]+$/', $name );
	}

	/**
	 * Image links.
	 *
	 * @param int                   $line Row.
	 * @param array<string, string> $row  Values.
	 * @param string                $type Type.
	 */
	private function check_images( int $line, array $row, string $type ): void {
		$value = $row['Images'] ?? '';
		if ( '' === $value ) {
			return;
		}
		$urls = self::split_list( $value );
		foreach ( $urls as $url ) {
			if ( ! preg_match( '#^https://[^\s/]+\.[^\s/]+/\S+$#i', $url ) ) {
				$this->add( Issue::ERROR, $line, 'Images', sprintf( '"%s" is not a full https:// link to an image.', $url ) );
			} elseif ( ! preg_match( '/\.(jpe?g|png|webp|avif)(\?\S*)?$/i', $url ) ) {
				$this->add( Issue::WARNING, $line, 'Images', sprintf( '"%s" does not end in .jpg, .png, .webp or .avif. Make sure it opens the picture itself, not a web page.', $url ) );
			} elseif ( self::camera_file_name( $url ) ) {
				$this->add( Issue::WARNING, $line, 'Images', sprintf( '"%s" has a camera or chat-app file name. Rename the photo after the product (e.g. layer-feed-50kg.jpg) so search engines can tell what it shows.', $url ) );
			}
		}
		if ( 'variation' === $type && count( $urls ) > 1 ) {
			$this->add( Issue::WARNING, $line, 'Images', 'A variation shows one picture; only the first link is used.' );
		}
	}

	/**
	 * Attribute columns.
	 *
	 * @param int                               $line       Row.
	 * @param array<string, string>             $row        Values.
	 * @param string                            $type       Type.
	 * @param array<int, array<string, string>> $attributes Attribute columns.
	 * @return array<string, list<string>> Attribute name (lower-case) => values on this row.
	 */
	private function check_attributes( int $line, array $row, string $type, array $attributes ): array {
		$fixed  = ImportReference::fixed_attributes();
		$open   = ImportReference::open_attributes();
		$result = array();

		foreach ( $attributes as $columns ) {
			if ( ! isset( $columns['name'], $columns['value(s)'] ) ) {
				continue;
			}
			$name   = $row[ $columns['name'] ] ?? '';
			$values = self::split_list( $row[ $columns['value(s)'] ] ?? '' );
			$global = isset( $columns['global'] ) ? ( $row[ $columns['global'] ] ?? '' ) : '';

			if ( '' === $name ) {
				if ( array() !== $values ) {
					$this->add( Issue::ERROR, $line, $columns['name'], 'Values are filled in but the attribute name is empty.' );
				}
				continue;
			}
			if ( array() === $values ) {
				$this->add( Issue::ERROR, $line, $columns['value(s)'], sprintf( 'Attribute "%s" has no value.', $name ) );
				continue;
			}

			$canonical = self::match_name( $name, array_merge( array_keys( $fixed ), $open ) );
			if ( null === $canonical ) {
				if ( '1' === $global ) {
					$this->add( Issue::ERROR, $line, $columns['name'], sprintf( '"%s" is not a shop-wide attribute yet. Ask for it to be added first, or set its "global" column to 0 to keep it on this product only.', $name ) );
				} else {
					$this->add( Issue::WARNING, $line, $columns['name'], sprintf( '"%s" will be saved on this product only, so it cannot be used as a shop filter.', $name ) );
				}
				$result[ strtolower( $name ) ] = $values;
				continue;
			}
			if ( $canonical !== $name ) {
				$this->add( Issue::ERROR, $line, $columns['name'], sprintf( 'Spell the attribute exactly "%s".', $canonical ) );
			}
			if ( '1' !== $global ) {
				$this->add( Issue::ERROR, $line, $columns['global'] ?? $columns['name'], sprintf( '"%s" is a shop-wide attribute: set its "global" column to 1, otherwise it is saved as a separate product-only copy that filters ignore.', $canonical ) );
			}

			if ( isset( $fixed[ $canonical ] ) ) {
				foreach ( $values as $value ) {
					if ( in_array( $value, $fixed[ $canonical ], true ) ) {
						continue;
					}
					$hint = self::match_name( $value, $fixed[ $canonical ] ) ?? self::closest( $value, $fixed[ $canonical ] );
					$this->add(
						Issue::ERROR,
						$line,
						$columns['value(s)'],
						sprintf( '"%s" is not an allowed %s.%s Allowed: %s.', $value, $canonical, null === $hint ? '' : sprintf( ' Did you mean "%s"?', $hint ), implode( '; ', $fixed[ $canonical ] ) )
					);
				}
			} else {
				foreach ( $values as $value ) {
					if ( 'Bag Size' === $canonical && ! preg_match( '/^\d+(\.\d+)? kg$/', $value ) ) {
						$this->add( Issue::WARNING, $line, $columns['value(s)'], sprintf( '"%s": write bag sizes in kilograms the same way everywhere, e.g. "1 kg", "25 kg" or "0.5 kg", so sizes sort correctly and do not appear twice.', $value ) );
					}
				}
			}

			if ( 'variation' === $type && count( $values ) > 1 ) {
				$this->add( Issue::ERROR, $line, $columns['value(s)'], sprintf( 'A variation row is one option, so give one %s, not several.', $canonical ) );
			}
			$result[ strtolower( $canonical ) ] = $values;
		}

		if ( 'variable' === $type && array() === $result ) {
			$this->add( Issue::ERROR, $line, 'Attribute 1 name', 'A variable product needs the attribute its options differ by (e.g. Bag Size) with all option values, e.g. "1 kg, 25 kg".' );
		}

		return $result;
	}

	/**
	 * Variation row: parent above it, option exists on the parent, no duplicate options.
	 *
	 * @param int                                                                  $line     Row.
	 * @param array<string, string>                                                $row      Values.
	 * @param array<string, list<string>>                                          $values   This row's attribute values.
	 * @param string                                                               $mode     Mode.
	 * @param array<string, array{line: int, values: array<string, list<string>>}> $variable Variable rows seen so far.
	 * @param array<string, int>                                                   $children Variation count per parent.
	 * @param array<string, int>                                                   $combos   Seen parent+option => row.
	 */
	private function check_variation( int $line, array $row, array $values, string $mode, array $variable, array &$children, array &$combos ): void {
		$parent = $row['Parent'] ?? '';
		if ( '' === $parent ) {
			$this->add( Issue::ERROR, $line, 'Parent', 'A variation row needs the SKU of its main (variable) product in Parent.' );
			return;
		}
		if ( array() === $values ) {
			$this->add( Issue::ERROR, $line, 'Attribute 1 value(s)', 'A variation row needs the option it is, e.g. Bag Size "25 kg".' );
		}

		$key = strtolower( $parent );
		if ( ! isset( $variable[ $key ] ) ) {
			if ( self::MODE_NEW === $mode ) {
				$this->add( Issue::ERROR, $line, 'Parent', sprintf( 'No variable product with SKU "%s" above this row. Put the main product row first, then its variations.', $parent ) );
			} else {
				$this->add( Issue::WARNING, $line, 'Parent', sprintf( '"%s" is not in this file, so it must already exist on the site with that SKU.', $parent ) );
			}
			return;
		}
		++$children[ $key ];

		foreach ( $values as $attribute => $options ) {
			$allowed = $variable[ $key ]['values'][ $attribute ] ?? null;
			if ( null === $allowed ) {
				$this->add( Issue::ERROR, $line, 'Parent', sprintf( 'The main product "%s" does not list this attribute, so this option would not be selectable.', $parent ) );
				continue;
			}
			foreach ( $options as $option ) {
				if ( ! in_array( $option, $allowed, true ) ) {
					$this->add( Issue::ERROR, $line, 'Parent', sprintf( '"%s" is not one of the main product\'s options (%s). Add it there or fix the spelling.', $option, implode( ', ', $allowed ) ) );
				}
			}
		}

		ksort( $values );
		$parts = array();
		foreach ( $values as $attribute => $options ) {
			$parts[] = $attribute . '=' . implode( '/', $options );
		}
		$combo = $key . '|' . strtolower( implode( ';', $parts ) );
		if ( isset( $combos[ $combo ] ) ) {
			$this->add( Issue::ERROR, $line, 'Parent', sprintf( 'Same option as row %d for this product. Each option needs one row.', $combos[ $combo ] ) );
		} else {
			$combos[ $combo ] = $line;
		}
	}

	/**
	 * In an update, an empty cell erases that field (verified with WooCommerce 11.3.1: an empty Sale price
	 * ended the sale; an empty Stock turned stock tracking off). Erasing these breaks the product: error.
	 */
	private const UPDATE_MUST_NOT_BLANK = array( 'Name', 'Categories' );

	/**
	 * Flag empty cells in update files, one issue per column.
	 *
	 * @param CsvFile $file File.
	 */
	private function check_update_blanks( CsvFile $file ): void {
		$effects = array(
			'Sale price'        => 'ends the sale',
			'Stock'             => 'turns stock tracking off',
			'Short description' => 'removes the short description',
			'Description'       => 'removes the description',
			'Images'            => 'removes the photos',
			'Brands'            => 'removes the brand',
			'Weight (kg)'       => 'removes the shipping weight',
		);
		foreach ( $file->headers as $column ) {
			if ( in_array( $column, array( 'SKU', 'ID', 'Type', 'Parent' ), true ) || str_starts_with( $column, 'Attribute ' ) ) {
				continue;
			}
			$blank = array();
			foreach ( $file->rows as $line => $row ) {
				$type = strtolower( $row['Type'] ?? '' );
				if ( '' === ( $row[ $column ] ?? '' ) && ! ( 'variable' === $type && in_array( $column, array( 'Regular price', 'Sale price' ), true ) ) ) {
					$blank[] = $line;
				}
			}
			if ( array() === $blank ) {
				continue;
			}
			$rows = implode( ', ', array_slice( $blank, 0, 10 ) ) . ( count( $blank ) > 10 ? ', …' : '' );
			if ( in_array( $column, self::UPDATE_MUST_NOT_BLANK, true ) || 'Regular price' === $column ) {
				$this->add( Issue::ERROR, $blank[0], $column, sprintf( 'Empty on row(s) %s. In an update an empty cell erases the value, which would break those products. Fill it in, or remove this column if you are not changing it.', $rows ) );
				continue;
			}
			$this->add(
				Issue::WARNING,
				$blank[0],
				$column,
				sprintf( 'Empty on row(s) %s. In an update an empty cell erases the value (here: %s). Fine if intended; otherwise fill it in or remove the column.', $rows, $effects[ $column ] ?? 'clears it' )
			);
		}
	}

	/**
	 * One batch tag per file, in a safe format.
	 *
	 * @param array<string, list<int>> $batches Tag => rows.
	 */
	private function check_batches( array $batches ): void {
		foreach ( $batches as $tag => $lines ) {
			if ( '' === $tag ) {
				$this->add( Issue::ERROR, $lines[0], self::BATCH_COLUMN, 'Batch tag is empty. Use one tag for the whole file, e.g. 2026-12-feeds-1, so this import can be found and undone if needed.' );
			} elseif ( ! preg_match( '/^[a-z0-9][a-z0-9-]{2,39}$/', (string) $tag ) ) {
				$this->add( Issue::ERROR, $lines[0], self::BATCH_COLUMN, sprintf( '"%s": use 3–40 lower-case letters, numbers and dashes.', $tag ) );
			}
		}
		if ( count( $batches ) > 1 ) {
			$this->add( Issue::ERROR, 0, self::BATCH_COLUMN, 'Every row of one file must have the same batch tag.' );
		}
	}

	/**
	 * Split a comma-separated cell the way WooCommerce does ("\," is a literal comma).
	 *
	 * @param string $value Cell.
	 * @return list<string>
	 */
	public static function split_list( string $value ): array {
		if ( '' === trim( $value ) ) {
			return array();
		}
		$parts = explode( ',', str_replace( '\\,', "\0", $value ) );
		$out   = array();
		foreach ( $parts as $part ) {
			$part = trim( str_replace( "\0", ',', $part ) );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return $out;
	}

	/**
	 * Write a name the way it must appear in a comma-separated cell.
	 *
	 * @param string $name Name.
	 */
	public static function escape_commas( string $name ): string {
		return str_replace( ',', '\\,', $name );
	}

	/**
	 * Case-insensitive exact match.
	 *
	 * @param string   $value      Value.
	 * @param string[] $candidates Allowed values.
	 */
	private static function match_name( string $value, array $candidates ): ?string {
		foreach ( $candidates as $candidate ) {
			if ( strtolower( $candidate ) === strtolower( $value ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Closest allowed value for a "did you mean" hint, if reasonably close.
	 *
	 * @param string   $value      Value.
	 * @param string[] $candidates Allowed values.
	 */
	private static function closest( string $value, array $candidates ): ?string {
		$best  = null;
		$score = PHP_INT_MAX;
		$value = strtolower( $value );
		foreach ( $candidates as $candidate ) {
			$distance = levenshtein( $value, strtolower( $candidate ) );
			if ( $distance < $score ) {
				$score = $distance;
				$best  = $candidate;
			}
		}
		return null !== $best && $score <= max( 3, (int) floor( strlen( $value ) / 4 ) ) ? $best : null;
	}

	/**
	 * Record an issue.
	 *
	 * @param string $severity Severity.
	 * @param int    $line     Row.
	 * @param string $column   Column.
	 * @param string $message  Message.
	 */
	private function add( string $severity, int $line, string $column, string $message ): void {
		$this->issues[] = new Issue( $severity, $line, $column, $message );
	}
}
