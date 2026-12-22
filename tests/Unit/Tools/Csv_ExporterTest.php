<?php
/**
 * Unit tests for spreadsheet-safe CSV field handling.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Unit\Tools;

use Intercessor\Tools\Abstract_Exporter;
use PHPUnit\Framework\TestCase;

final class Csv_ExporterTest extends TestCase {

	/** @dataProvider csv_fields */
	public function test_neutralises_spreadsheet_formula_prefixes( mixed $input, mixed $output ): void {
		$this->assertSame( $output, Abstract_Exporter::neutralise_formula( $input ) );
	}

	public function csv_fields(): array {
		return array(
			array( '=1+1', "'=1+1" ),
			array( ' +123', "' +123" ),
			array( "\t-123", "'\t-123" ),
			array( "\r@sample", "'\r@sample" ),
			array( "\n=1", "'\n=1" ),
			array( ' ＠sample', "' ＠sample" ),
			array( "\u{FEFF}=1", "'\u{FEFF}=1" ),
			array( 'ordinary text', 'ordinary text' ),
			array( 'Line one' . "\n" . 'Line two', 'Line one' . "\n" . 'Line two' ),
			array( '', '' ),
			array( -3, -3 ),
		);
	}
}
