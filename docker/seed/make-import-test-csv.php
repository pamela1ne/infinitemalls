<?php
/**
 * Generates a large, valid test file for the product importer (local testing only).
 *
 * Usage: php docker/seed/make-import-test-csv.php OUT.csv [SIMPLE=400] [VARIABLE=50]
 * Every product is fictional ("Test …"), a draft, and tagged with batch "test-load".
 *
 * @package Supermall
 */

declare( strict_types=1 );

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.WP.AlternativeFunctions -- Command-line script; runs outside WordPress.

require __DIR__ . '/../../plugins/supermall-core/vendor/autoload.php';

use Supermall\Import\ImportReference;
use Supermall\Import\ProductCsvChecker;

$out      = $argv[1] ?? 'import-test.csv';
$simple   = (int) ( $argv[2] ?? 400 );
$variable = (int) ( $argv[3] ?? 50 );

$headers = array( 'Type', 'SKU', 'Name', 'Published', 'Short description', 'Description', 'Categories', 'Brands', 'Regular price', 'Sale price', 'In stock?', 'Stock', 'Weight (kg)', 'Images', 'Parent', 'Attribute 1 name', 'Attribute 1 value(s)', 'Attribute 1 visible', 'Attribute 1 global', 'Attribute 2 name', 'Attribute 2 value(s)', 'Attribute 2 visible', 'Attribute 2 global', 'Attribute 3 name', 'Attribute 3 value(s)', 'Attribute 3 visible', 'Attribute 3 global', ProductCsvChecker::BATCH_COLUMN );
$paths   = ImportReference::category_paths()['subcategories'];
$stages  = ImportReference::fixed_attributes()['Bird Stage'];
$forms   = ImportReference::fixed_attributes()['Feed Form'];
$brands  = array( '', 'B-MEG', 'Test Brand Alpha', 'Test Brand Beta' );
$sizes   = array( '1 kg', '5 kg', '25 kg', '50 kg' );
$batch   = 'test-load';

$handle = fopen( $out, 'w' );
fputcsv( $handle, $headers, ',', '"', '' );
$write = static function ( array $row ) use ( $handle, $headers ) {
	$line = array();
	foreach ( $headers as $h ) {
		$line[] = $row[ $h ] ?? '';
	}
	fputcsv( $handle, $line, ',', '"', '' );
};

mt_srand( 20261209 );
for ( $i = 1; $i <= $simple; $i++ ) {
	$price = mt_rand( 49, 25000 );
	$write(
		array(
			'Type'                           => 'simple',
			'SKU'                            => sprintf( 'TST-S%04d', $i ),
			'Name'                           => sprintf( 'Test product %d', $i ),
			'Published'                      => '-1',
			'Short description'              => 'Fictional product for import testing.',
			'Description'                    => "<p>Test description with <strong>formatting</strong>, a comma, and \"quotes\".</p>\n<ul><li>Line two</li></ul>",
			'Categories'                     => ProductCsvChecker::escape_commas( $paths[ $i % count( $paths ) ] ),
			'Brands'                         => $brands[ $i % count( $brands ) ],
			'Regular price'                  => (string) $price,
			'Sale price'                     => 0 === $i % 5 ? (string) intdiv( $price * 8, 10 ) : '',
			'In stock?'                      => '1',
			'Stock'                          => 0 === $i % 7 ? '' : (string) mt_rand( 0, 200 ),
			'Weight (kg)'                    => (string) ( mt_rand( 5, 5000 ) / 100 ),
			ProductCsvChecker::BATCH_COLUMN => $batch,
		)
	);
}
for ( $i = 1; $i <= $variable; $i++ ) {
	$sku = sprintf( 'TST-V%03d', $i );
	$write(
		array(
			'Type'                           => 'variable',
			'SKU'                            => $sku,
			'Name'                           => sprintf( 'Test feed %d', $i ),
			'Published'                      => '-1',
			'Short description'              => 'Fictional feed for import testing.',
			'Categories'                     => 'Poultry & Farm Supplies > ' . ( 0 === $i % 2 ? 'Gamefowl Feeds' : 'Broiler & Layer Feeds' ),
			'Brands'                         => 'B-MEG',
			'Attribute 1 name'               => 'Bag Size',
			'Attribute 1 value(s)'           => implode( ', ', $sizes ),
			'Attribute 1 visible'            => '1',
			'Attribute 1 global'             => '1',
			'Attribute 2 name'               => 'Bird Stage',
			'Attribute 2 value(s)'           => $stages[ $i % count( $stages ) ],
			'Attribute 2 visible'            => '1',
			'Attribute 2 global'             => '1',
			'Attribute 3 name'               => 'Feed Form',
			'Attribute 3 value(s)'           => $forms[ $i % count( $forms ) ],
			'Attribute 3 visible'            => '1',
			'Attribute 3 global'             => '1',
			ProductCsvChecker::BATCH_COLUMN => $batch,
		)
	);
	foreach ( $sizes as $n => $size ) {
		$write(
			array(
				'Type'                           => 'variation',
				'SKU'                            => $sku . '-' . str_replace( ' ', '', strtoupper( $size ) ),
				'Published'                      => '-1',
				'Parent'                         => $sku,
				'Regular price'                  => (string) ( 90 + $n * 450 + $i ),
				'In stock?'                      => '1',
				'Stock'                          => (string) mt_rand( 0, 80 ),
				'Weight (kg)'                    => (string) (float) $size,
				'Attribute 1 name'               => 'Bag Size',
				'Attribute 1 value(s)'           => $size,
				'Attribute 1 global'             => '1',
				ProductCsvChecker::BATCH_COLUMN => $batch,
			)
		);
	}
}
fclose( $handle );
echo "Wrote $out\n";
