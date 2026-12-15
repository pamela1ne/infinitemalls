<?php
/**
 * Product import checker.
 *
 * @package Supermall
 */

declare( strict_types=1 );

namespace Supermall\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Supermall\Import\CsvFile;
use Supermall\Import\ImportReference;
use Supermall\Import\Issue;
use Supermall\Import\ProductCsvChecker;

/**
 * Checks what the CSV checker accepts and refuses.
 */
final class ImportCheckerTest extends TestCase {

	private const HEADERS = array( 'Type', 'SKU', 'Name', 'Published', 'Description', 'Categories', 'Brands', 'Regular price', 'Sale price', 'Stock', 'Weight (kg)', 'Images', 'Parent', 'Attribute 1 name', 'Attribute 1 value(s)', 'Attribute 1 global', 'Attribute 2 name', 'Attribute 2 value(s)', 'Attribute 2 global', 'Meta: _sm_import_batch' );

	/**
	 * A valid row of the given type.
	 *
	 * @param string               $type      Type.
	 * @param array<string,string> $overrides Values to change.
	 * @return array<string,string>
	 */
	private function row( string $type, array $overrides = array() ): array {
		$base = array_fill_keys( self::HEADERS, '' );
		$base = array_merge(
			$base,
			array(
				'Type'                   => $type,
				'Published'              => '-1',
				'Meta: _sm_import_batch' => '2026-12-test',
			)
		);
		if ( 'simple' === $type ) {
			$base = array_merge(
				$base,
				array(
					'SKU'           => 'CASE-1',
					'Name'          => 'Clear case',
					'Categories'    => 'Mobiles & Gadgets > Phone Cases & Accessories',
					'Regular price' => '199',
				)
			);
		} elseif ( 'variable' === $type ) {
			$base = array_merge(
				$base,
				array(
					'SKU'                  => 'FEED',
					'Name'                 => 'Integra 2000',
					'Categories'           => 'Poultry & Farm Supplies > Gamefowl Feeds',
					'Brands'               => 'B-MEG',
					'Attribute 1 name'     => 'Bag Size',
					'Attribute 1 value(s)' => '1 kg, 25 kg',
					'Attribute 1 global'   => '1',
					'Attribute 2 name'     => 'Bird Stage',
					'Attribute 2 value(s)' => 'Grower',
					'Attribute 2 global'   => '1',
				)
			);
		} else {
			$base = array_merge(
				$base,
				array(
					'SKU'                  => 'FEED-1KG',
					'Parent'               => 'FEED',
					'Regular price'        => '95',
					'Attribute 1 name'     => 'Bag Size',
					'Attribute 1 value(s)' => '1 kg',
					'Attribute 1 global'   => '1',
				)
			);
		}
		return array_merge( $base, $overrides );
	}

	/**
	 * A complete valid file: simple + variable with two variations.
	 *
	 * @return list<array<string,string>>
	 */
	private function valid_rows(): array {
		return array(
			$this->row( 'simple' ),
			$this->row( 'variable' ),
			$this->row( 'variation' ),
			$this->row(
				'variation',
				array(
					'SKU'                  => 'FEED-25KG',
					'Attribute 1 value(s)' => '25 kg',
					'Regular price'        => '1850',
				)
			),
		);
	}

	/**
	 * Build CSV text.
	 *
	 * @param array<int, array<string, string>> $rows    Rows.
	 * @param string[]|null                     $headers Headers (default: keys of the first row).
	 */
	private function csv( array $rows, ?array $headers = null ): string {
		$headers = $headers ?? array_keys( $rows[0] );
		$handle  = fopen( 'php://memory', 'r+' );
		fputcsv( $handle, $headers, ',', '"', '' );
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( $headers as $header ) {
				$line[] = $row[ $header ] ?? '';
			}
			fputcsv( $handle, $line, ',', '"', '' );
		}
		rewind( $handle );
		return (string) stream_get_contents( $handle );
	}

	/**
	 * Run the checker.
	 *
	 * @param string $text CSV.
	 * @param string $mode Mode.
	 * @return list<Issue>
	 */
	private function check( string $text, string $mode = ProductCsvChecker::MODE_NEW ): array {
		return ( new ProductCsvChecker() )->check( CsvFile::from_string( $text ), $mode );
	}

	/**
	 * Issues as "severity|row|column" plus message, for assertions.
	 *
	 * @param Issue[] $issues Issues.
	 * @return list<string>
	 */
	private function summary( array $issues ): array {
		return array_map( static fn( Issue $i ) => $i->severity . '|' . $i->row . '|' . $i->column . '|' . $i->message, $issues );
	}

	/**
	 * Assert exactly one issue matches.
	 *
	 * @param Issue[] $issues   Issues.
	 * @param string  $severity Severity.
	 * @param int     $row      Row.
	 * @param string  $column   Column.
	 * @param string  $contains Message fragment.
	 */
	private function assertIssue( array $issues, string $severity, int $row, string $column, string $contains ): void {
		foreach ( $issues as $issue ) {
			if ( $issue->severity === $severity && $issue->row === $row && $issue->column === $column && str_contains( $issue->message, $contains ) ) {
				$this->addToAssertionCount( 1 );
				return;
			}
		}
		$this->fail( "No $severity at row $row, $column containing \"$contains\". Got:\n" . implode( "\n", $this->summary( $issues ) ) );
	}

	public function test_valid_file_has_no_issues(): void {
		$this->assertSame( array(), $this->summary( $this->check( $this->csv( $this->valid_rows() ) ) ) );
	}

	public function test_every_allowed_category_path_is_accepted_when_written_as_documented(): void {
		$rows  = array();
		$paths = ImportReference::category_paths()['subcategories'];
		foreach ( $paths as $i => $path ) {
			$rows[] = $this->row(
				'simple',
				array(
					'SKU'        => 'P-' . $i,
					'Categories' => ProductCsvChecker::escape_commas( $path ),
				)
			);
		}
		$this->assertGreaterThan( 100, count( $paths ) );
		$this->assertSame( array(), $this->summary( $this->check( $this->csv( $rows ) ) ) );
	}

	public function test_missing_required_column_stops_the_check(): void {
		$rows = array( $this->row( 'simple' ) );
		unset( $rows[0]['Published'] );
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertCount( 1, $issues );
		$this->assertIssue( $issues, Issue::ERROR, 1, 'Published', 'Required column' );
	}

	public function test_category_mistakes(): void {
		$rows   = array(
			$this->row( 'simple', array( 'Categories' => 'Poultry & Farm Supplies > Gamefowl Feed' ) ),
			$this->row(
				'simple',
				array(
					'SKU'        => 'A2',
					'Categories' => 'poultry & farm supplies > gamefowl feeds',
				)
			),
			$this->row(
				'simple',
				array(
					'SKU'        => 'A3',
					'Categories' => 'Poultry & Farm Supplies',
				)
			),
			$this->row(
				'simple',
				array(
					'SKU'        => 'A4',
					'Categories' => 'Books, Office & School > Books',
				)
			),
			$this->row(
				'simple',
				array(
					'SKU'        => 'A5',
					'Categories' => 'Poultry&Farm Supplies>Gamefowl Feeds, Computers & Laptops > Keyboards\\, Mice & Accessories',
				)
			),
			$this->row(
				'simple',
				array(
					'SKU'        => 'A6',
					'Categories' => '',
				)
			),
			$this->row(
				'simple',
				array(
					'SKU'        => 'A7',
					'Categories' => 'Garden Furniture',
				)
			),
		);
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Categories', 'Did you mean "Poultry & Farm Supplies > Gamefowl Feeds"' );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'Categories', 'spelled exactly' );
		$this->assertIssue( $issues, Issue::WARNING, 4, 'Categories', 'whole department' );
		$this->assertIssue( $issues, Issue::ERROR, 5, 'Categories', 'Books\\, Office & School' );
		$this->assertIssue( $issues, Issue::ERROR, 6, 'Categories', 'Poultry & Farm Supplies > Gamefowl Feeds' );
		$this->assertIssue( $issues, Issue::ERROR, 7, 'Categories', 'Category is empty' );
		$this->assertIssue( $issues, Issue::ERROR, 8, 'Categories', 'Use a path from the allowed list' );
		$this->assertCount( 7, $issues, implode( "\n", $this->summary( $issues ) ) );
	}

	public function test_brands(): void {
		$rows   = array(
			$this->row( 'simple', array( 'Brands' => 'b-meg' ) ),
			$this->row(
				'simple',
				array(
					'SKU'    => 'A2',
					'Brands' => 'BMEG',
				)
			),
			$this->row(
				'simple',
				array(
					'SKU'    => 'A3',
					'Brands' => 'Samsung',
				)
			),
		);
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Brands', 'spelled exactly "B-MEG"' );
		$this->assertIssue( $issues, Issue::WARNING, 3, 'Brands', 'Existing brand: "B-MEG"' );
		$this->assertIssue( $issues, Issue::WARNING, 4, 'Brands', 'New brand "Samsung"' );
		$this->assertCount( 3, $issues );

		// One warning per new brand, however many rows use it.
		$rows[] = $this->row(
			'simple',
			array(
				'SKU'    => 'A4',
				'Brands' => 'Samsung',
			)
		);
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::WARNING, 4, 'Brands', 'New brand "Samsung" will be created (2 rows)' );
		$this->assertCount( 3, $issues );
	}

	public function test_prices(): void {
		$rows                     = $this->valid_rows();
		$rows[]                   = $this->row(
			'simple',
			array(
				'SKU'           => 'A2',
				'Regular price' => '₱1,250',
			)
		);
		$rows[]                   = $this->row(
			'simple',
			array(
				'SKU'           => 'A3',
				'Regular price' => '100',
				'Sale price'    => '100',
			)
		);
		$rows[]                   = $this->row(
			'simple',
			array(
				'SKU'           => 'A4',
				'Regular price' => '0',
			)
		);
		$rows[]                   = $this->row(
			'simple',
			array(
				'SKU'           => 'A5',
				'Regular price' => '',
			)
		);
		$rows[]                   = $this->row(
			'simple',
			array(
				'SKU'           => 'A6',
				'Regular price' => '2500000',
			)
		);
		$rows[1]['Regular price'] = '100';
		$issues                   = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::WARNING, 3, 'Regular price', 'put a price on each variation' );
		$this->assertIssue( $issues, Issue::ERROR, 6, 'Regular price', 'no ₱, no commas' );
		$this->assertIssue( $issues, Issue::ERROR, 7, 'Sale price', 'lower than the regular price' );
		$this->assertIssue( $issues, Issue::ERROR, 8, 'Regular price', 'given away free' );
		$this->assertIssue( $issues, Issue::ERROR, 9, 'Regular price', 'Price is empty' );
		$this->assertIssue( $issues, Issue::WARNING, 10, 'Regular price', 'over one million' );
		$this->assertCount( 6, $issues );
	}

	public function test_new_products_must_be_drafts_with_one_batch_tag(): void {
		$rows                              = $this->valid_rows();
		$rows[0]['Published']              = '1';
		$rows[1]['Meta: _sm_import_batch'] = 'Other Batch';
		$issues                            = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Published', 'Must be -1' );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'Meta: _sm_import_batch', 'lower-case' );
		$this->assertIssue( $issues, Issue::ERROR, 0, 'Meta: _sm_import_batch', 'same batch tag' );
	}

	public function test_skus(): void {
		$rows   = array(
			$this->row( 'simple' ),
			$this->row( 'simple', array( 'SKU' => 'case-1' ) ),
			$this->row( 'simple', array( 'SKU' => 'BAD SKU' ) ),
			$this->row( 'simple', array( 'SKU' => '' ) ),
			$this->row( 'simple', array( 'SKU' => 'EXAMPLE-1' ) ),
		);
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'SKU', 'already used on row 2' );
		$this->assertIssue( $issues, Issue::ERROR, 4, 'SKU', 'not a valid SKU' );
		$this->assertIssue( $issues, Issue::ERROR, 5, 'SKU', 'SKU is empty' );
		$this->assertIssue( $issues, Issue::ERROR, 6, 'SKU', 'example row' );
		$this->assertCount( 4, $issues );
	}

	public function test_variation_structure(): void {
		$rows   = array(
			$this->row( 'variation', array( 'SKU' => 'ORPHAN' ) ),
			$this->row( 'variable' ),
			$this->row( 'variation' ),
			$this->row( 'variation', array( 'SKU' => 'FEED-1KG-AGAIN' ) ),
			$this->row(
				'variation',
				array(
					'SKU'                  => 'FEED-50KG',
					'Attribute 1 value(s)' => '50 kg',
				)
			),
			$this->row( 'variable', array( 'SKU' => 'LONELY' ) ),
			$this->row( 'simple', array( 'Parent' => 'FEED' ) ),
		);
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Parent', 'Put the main product row first' );
		$this->assertIssue( $issues, Issue::ERROR, 5, 'Parent', 'Same option as row 4' );
		$this->assertIssue( $issues, Issue::ERROR, 6, 'Parent', '"50 kg" is not one of the main product\'s options' );
		$this->assertIssue( $issues, Issue::ERROR, 7, 'Type', 'no variation rows' );
		$this->assertIssue( $issues, Issue::ERROR, 8, 'Parent', 'Only "variation" rows' );
		$this->assertCount( 5, $issues, implode( "\n", $this->summary( $issues ) ) );
	}

	public function test_attributes(): void {
		$rows                            = $this->valid_rows();
		$rows[1]['Attribute 2 value(s)'] = 'grower, Teen';
		$rows[1]['Attribute 1 value(s)'] = '1 kg, 25kg';
		$rows[2]['Attribute 1 global']   = '0';
		$rows[0]['Attribute 1 name']     = 'Colour';
		$rows[0]['Attribute 1 value(s)'] = 'Clear';
		$rows[0]['Attribute 2 name']     = 'Material';
		$rows[0]['Attribute 2 value(s)'] = 'TPU';
		$rows[0]['Attribute 2 global']   = '1';
		$rows[3]['Attribute 1 value(s)'] = '25 kg, 1 kg';
		$issues                          = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::WARNING, 2, 'Attribute 1 name', 'this product only' );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Attribute 2 name', 'not a shop-wide attribute' );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'Attribute 2 value(s)', 'Did you mean "Grower"' );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'Attribute 2 value(s)', '"Teen" is not an allowed Bird Stage' );
		$this->assertIssue( $issues, Issue::WARNING, 3, 'Attribute 1 value(s)', '"25kg"' );
		$this->assertIssue( $issues, Issue::ERROR, 4, 'Attribute 1 global', 'set its "global" column to 1' );
		$this->assertIssue( $issues, Issue::ERROR, 5, 'Attribute 1 value(s)', 'one Bag Size, not several' );
	}

	public function test_unsafe_text_and_bad_images(): void {
		$rows   = array(
			$this->row(
				'simple',
				array(
					'Description' => 'Nice <strong>case</strong><script>alert(1)</script>',
					'Images'      => 'http://example.com/a.jpg, https://example.com/product/page',
				)
			),
			$this->row(
				'simple',
				array(
					'SKU'         => 'A2',
					'Description' => '<img src=x onerror="alert(1)">',
					'Images'      => 'https://cdn.example.com/a.webp',
				)
			),
		);
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Description', 'not allowed' );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'Description', 'not allowed' );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Images', 'not a full https:// link' );
		$this->assertIssue( $issues, Issue::WARNING, 2, 'Images', 'opens the picture itself' );
		$this->assertCount( 4, $issues );
	}

	public function test_update_mode(): void {
		$text = "SKU,Regular price,Stock\nCASE-1,210,35\nFEED-1KG,99,4\n";
		$this->assertSame( array(), $this->summary( $this->check( $text, ProductCsvChecker::MODE_UPDATE ) ) );

		// Empty cells erase values in an update.
		$issues = $this->check( "SKU,Regular price,Sale price,Stock,Categories\nCASE-1,210,,35,\nFEED-1KG,,89,,\n", ProductCsvChecker::MODE_UPDATE );
		$this->assertIssue( $issues, Issue::WARNING, 2, 'Sale price', 'ends the sale' );
		$this->assertIssue( $issues, Issue::WARNING, 3, 'Stock', 'turns stock tracking off' );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'Regular price', 'would break' );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Categories', 'row(s) 2, 3' );
		$this->assertCount( 4, $issues, implode( "\n", $this->summary( $issues ) ) );

		$issues = $this->check( "SKU,Published,Type,Parent,Regular price,Attribute 1 name,Attribute 1 value(s),Attribute 1 global\nX-1,1,variation,FEED,99,Bag Size,1 kg,1\n", ProductCsvChecker::MODE_UPDATE );
		$this->assertIssue( $issues, Issue::ERROR, 1, 'Published', 'Remove the Published column' );
		$this->assertIssue( $issues, Issue::WARNING, 2, 'Parent', 'must already exist on the site' );

		$issues = $this->check( "Name,Regular price\nCase,1\n", ProductCsvChecker::MODE_UPDATE );
		$this->assertIssue( $issues, Issue::ERROR, 1, 'SKU', 'needs a SKU (or ID) column' );

		$issues = $this->check( "ID,SKU,Name\n29,,B-MEG Integra 1000\n", ProductCsvChecker::MODE_NEW );
		$this->assertIssue( $issues, Issue::ERROR, 1, 'ID', 'must not have an ID column' );
	}

	public function test_supplier_columns(): void {
		$rows = $this->valid_rows();
		foreach ( $rows as $n => $row ) {
			$rows[ $n ] += array(
				'Supplier'      => '',
				'Supplier cost' => '',
			);
		}
		$rows[0]['Supplier']      = 'test-supplier-alpha';
		$rows[0]['Supplier cost'] = '120.50';
		$rows[1]['Supplier']      = 'test-supplier-beta';
		$rows[2]['Supplier cost'] = '80';
		$this->assertSame( array(), $this->summary( $this->check( $this->csv( $rows ) ) ), 'valid supplier columns' );

		$bad                     = $rows;
		$bad[0]['Supplier']      = 'alpha<script>';
		$bad[0]['Supplier cost'] = '1,200';
		$bad[1]['Supplier cost'] = '500';
		$bad[2]['Supplier']      = 'test-supplier-alpha';
		$bad[3]['Supplier cost'] = '0';
		$issues                  = $this->check( $this->csv( $bad ) );
		$this->assertIssue( $issues, Issue::ERROR, 2, 'Supplier', 'username' );
		$this->assertIssue( $issues, Issue::ERROR, 3, 'Supplier cost', 'each variation row' );
		$this->assertIssue( $issues, Issue::ERROR, 4, 'Supplier', 'main product row' );
		$this->assertIssue( $issues, Issue::ERROR, 5, 'Supplier cost', 'is 0' );

		$money                     = $rows;
		$money[0]['Supplier cost'] = '1,200';
		$this->assertIssue( $this->check( $this->csv( $money ) ), Issue::ERROR, 2, 'Supplier cost', 'not a plain amount' );
	}

	public function test_hidden_price_cost_and_supplier_fields_are_refused(): void {
		foreach ( array( 'Meta: _supermall_cost', 'Meta: _supermall_cost_pending', 'Meta: _price', 'Meta: _regular_price', 'Meta: _sale_price', 'Meta: _dokan_vendor_id', 'Meta: _sm_supplier_cost' ) as $header ) {
			$rows = $this->valid_rows();
			foreach ( $rows as $n => $row ) {
				$rows[ $n ][ $header ] = '';
			}
			$this->assertIssue( $this->check( $this->csv( $rows ) ), Issue::ERROR, 1, $header, 'must not be imported directly' );
		}
		// The batch tag stays allowed.
		$this->assertSame( array(), $this->summary( $this->check( $this->csv( $this->valid_rows() ) ) ) );
	}

	public function test_file_reading(): void {
		$this->assertIssue( $this->check( '' ), Issue::ERROR, 0, '', 'empty' );
		$this->assertIssue( $this->check( "SKU,Name\n" ), Issue::ERROR, 0, '', 'no product rows' );
		$this->assertIssue( $this->check( "SKU,Name\nA,\xE9t\xE9\n", ProductCsvChecker::MODE_UPDATE ), Issue::ERROR, 0, '', 'UTF-8' );
		$this->assertIssue( $this->check( "SKU,sku\nA,B\n", ProductCsvChecker::MODE_UPDATE ), Issue::ERROR, 1, 'sku', 'appears twice' );
		$this->assertIssue( $this->check( "SKU,Stock\nA,1,extra\n", ProductCsvChecker::MODE_UPDATE ), Issue::ERROR, 2, '', 'more cells' );
		$this->assertIssue( $this->check( "SKU,Colour\nA,red\n", ProductCsvChecker::MODE_UPDATE ), Issue::WARNING, 1, 'Colour', 'does not recognise' );

		// BOM is stripped, short rows are padded, blank lines skipped, quoted multi-line text kept.
		$file = CsvFile::from_string( "\xEF\xBB\xBFSKU,Description,Stock\nA,\"line one\nline two\"\n\n,,\nB,x,3\n" );
		$this->assertSame( array( 'SKU', 'Description', 'Stock' ), $file->headers );
		$this->assertSame( array( 2, 5 ), array_keys( $file->rows ) );
		$this->assertSame( "line one\nline two", $file->rows[2]['Description'] );
		$this->assertSame( '', $file->rows[2]['Stock'] );
		$this->assertSame( array(), $file->issues );
	}

	public function test_template_only_fails_on_its_example_rows(): void {
		$text   = (string) file_get_contents( __DIR__ . '/../../../../docs/import/products-template.csv' );
		$issues = $this->check( $text );
		$this->assertNotEmpty( $issues );
		foreach ( $issues as $issue ) {
			$this->assertStringContainsString( 'example row', $issue->message );
		}

		// With the EXAMPLE prefix removed the template is a valid file.
		$issues = $this->check( str_replace( 'EXAMPLE-', 'DEMO-', $text ) );
		$this->assertSame( array(), $this->summary( $issues ) );
	}

	public function test_allowed_values_doc_is_up_to_date(): void {
		$doc = (string) file_get_contents( __DIR__ . '/../../../../docs/import/allowed-values.md' );
		foreach ( ImportReference::category_paths()['subcategories'] as $path ) {
			$this->assertStringContainsString( '`' . ProductCsvChecker::escape_commas( $path ) . '`', $doc, 'Run php scripts/import-reference.php' );
		}
	}

	public function test_batch_filter_accepts_only_checker_format(): void {
		$this->assertSame( '2026-12-feeds-1', \Supermall\Admin\ImportBatchFilter::normalize( ' 2026-12-Feeds-1 ' ) );
		foreach ( array( '', 'ab', 'a b c', "x' OR 1=1", '<script>', str_repeat( 'a', 41 ), array( 'x' ), null ) as $bad ) {
			$this->assertNull( \Supermall\Admin\ImportBatchFilter::normalize( $bad ) );
		}
	}

	/**
	 * Camera, phone and chat-app file names are spotted; descriptive names are not (Phase 8 step 1).
	 */
	public function test_camera_file_names(): void {
		$camera = array( 'IMG_1234.jpg', 'img-20261215-wa0003.jpeg', 'DSC0001.JPG', 'DSCN0412.jpg', 'PXL_20261215_102233123.jpg', 'WhatsApp%20Image%202026-12-15%20at%2010.22.31.jpeg', 'Screenshot%202026-12-15%20at%2010.22.31.png', 'image%20(1).png', 'photo.webp', '20261215_102233.jpg', '1.jpg' );
		foreach ( $camera as $name ) {
			$this->assertTrue( ProductCsvChecker::camera_file_name( 'https://cdn.example.com/up/' . $name ), $name );
		}
		$good = array( 'layer-feed-50kg.jpg', 'integra-3000-starter.webp', 'photo-frame-wood.jpg', 'image-stabilizer-tripod.png', 'img-holder-2.jpg', 'dsc-camera-strap.jpg' );
		foreach ( $good as $name ) {
			$this->assertFalse( ProductCsvChecker::camera_file_name( 'https://cdn.example.com/up/' . $name . '?v=2' ), $name );
		}
	}

	/**
	 * The checker reports a camera file name as a warning only (the row still imports).
	 */
	public function test_camera_file_name_is_a_warning(): void {
		$rows   = array(
			$this->row( 'simple', array( 'Images' => 'https://cdn.example.com/IMG_1234.jpg, https://cdn.example.com/layer-feed-50kg.jpg' ) ),
		);
		$issues = $this->check( $this->csv( $rows ) );
		$this->assertIssue( $issues, Issue::WARNING, 2, 'Images', 'camera or chat-app file name' );
		$this->assertCount( 1, $issues );
	}
}
