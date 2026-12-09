<?php
/**
 * Checks a product CSV before it is imported with WooCommerce (Products → Import).
 *
 * Usage: php scripts/check-import.php FILE.csv [--mode=new|update]
 * Exit code: 0 = no errors (warnings may remain), 1 = errors found, 2 = usage problem.
 *
 * @package Supermall
 */

declare( strict_types=1 );

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.WP.GlobalVariablesOverride, WordPress.WP.AlternativeFunctions -- Command-line script; runs outside WordPress.

require __DIR__ . '/../plugins/supermall-core/vendor/autoload.php';

use Supermall\Import\CsvFile;
use Supermall\Import\ProductCsvChecker;

$args     = array_slice( $argv, 1 );
$mode     = ProductCsvChecker::MODE_NEW;
$csv_path = null;
foreach ( $args as $arg ) {
	if ( preg_match( '/^--mode=(new|update)$/', $arg, $m ) ) {
		$mode = $m[1];
	} elseif ( null === $csv_path && ! str_starts_with( $arg, '--' ) ) {
		$csv_path = $arg;
	} else {
		fwrite( STDERR, "Unknown argument: $arg\n" );
		exit( 2 );
	}
}
if ( null === $csv_path || ! is_readable( $csv_path ) ) {
	fwrite( STDERR, "Usage: php scripts/check-import.php FILE.csv [--mode=new|update]\n" );
	exit( 2 );
}

$file    = CsvFile::from_string( (string) file_get_contents( $csv_path ) );
$checker = new ProductCsvChecker();
$issues  = $checker->check( $file, $mode );

$errors   = array_filter( $issues, static fn( $i ) => $i->is_error() );
$warnings = count( $issues ) - count( $errors );
$types    = array_count_values( array_map( static fn( $r ) => strtolower( $r['Type'] ?? '' ), $file->rows ) );

printf( '%s (%s mode): %d rows', basename( $csv_path ), $mode, count( $file->rows ) );
if ( $types ) {
	$parts = array();
	foreach ( $types as $type => $count ) {
		$parts[] = $count . ' ' . ( '' === $type ? 'type not given' : $type );
	}
	echo ' (' . implode( ', ', $parts ) . ')';
}
printf( "\n%d error(s), %d warning(s)\n", count( $errors ), $warnings );
foreach ( $issues as $issue ) {
	echo '  ' . $issue->to_string() . "\n";
}
echo $errors ? "\nNOT READY: fix the errors above and check again.\n" : "\nREADY to import" . ( $warnings ? ' (read the warnings first)' : '' ) . ".\n";
exit( $errors ? 1 : 0 );
