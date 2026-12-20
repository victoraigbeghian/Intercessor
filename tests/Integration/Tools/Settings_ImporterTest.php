<?php
/**
 * Regression coverage for settings CSV processing.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Tools;

use Intercessor\Tools\Abstract_Importer;
use Intercessor\Tools\Settings_Exporter;
use Intercessor\Tools\Settings_Importer;
use ReflectionMethod;
use WP_UnitTestCase;

class Settings_ImporterTest extends WP_UnitTestCase {

	public function test_csv_restores_a_known_setting_and_skips_an_unknown_key(): void {
		update_option( 'intercessor_settings', array( 'admin_email' => 'keeper@example.test' ) );
		$result = $this->import( "Setting Key,Value\nauto_approve,Yes\nunknown_setting,ignored\n" );

		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertSame(
			array( 'admin_email' => 'keeper@example.test', 'auto_approve' => '1' ),
			get_option( 'intercessor_settings' )
		);
	}

	public function test_settings_round_trip_does_not_export_or_overwrite_secrets(): void {
		update_option( 'intercessor_settings', array(
			'auto_approve'           => '1',
			'show_date'              => false,
			'recaptcha_v3_threshold' => 0.6,
			'retention_statuses'     => 'rejected_archived',
			'recaptcha_secret_key'   => 'synthetic secret',
			'unregistered_key'      => 'synthetic unknown',
		) );

		$changed_locale = static fn( string $translation, string $text ): string => 'translated-' . $text;
		add_filter( 'gettext_intercessor', $changed_locale, 10, 2 );
		$exporter = new Settings_Exporter();
		$headers  = new ReflectionMethod( $exporter, 'get_headers' );
		$rows     = new ReflectionMethod( $exporter, 'get_rows_stream' );
		try {
			$headers->setAccessible( true );
			$rows->setAccessible( true );
			$columns = $headers->invoke( $exporter );
			$values = array_column( iterator_to_array( $rows->invoke( $exporter ), false ), 1, 0 );
		} finally {
			remove_filter( 'gettext_intercessor', $changed_locale, 10 );
		}

		$this->assertSame( array( 'Setting Key', 'Value', 'Section' ), $columns );
		$this->assertArrayNotHasKey( 'recaptcha_secret_key', $values );
		$this->assertArrayNotHasKey( 'unregistered_key', $values );
		$this->assertSame( '1', $values['auto_approve'] );
		$this->assertSame( '0', $values['show_date'] );

		update_option( 'intercessor_settings', array( 'recaptcha_secret_key' => 'destination secret' ) );
		$stream = fopen( 'php://memory', 'w+' );
		fputcsv( $stream, $columns, ',', '"', '' );
		foreach ( $values as $key => $value ) {
			fputcsv( $stream, array( $key, $value, '' ), ',', '"', '' );
		}
		rewind( $stream );
		$csv = stream_get_contents( $stream ) . "recaptcha_secret_key,ignored,\nauto_approve,invalid,\n";
		fclose( $stream );
		$result = $this->import( $csv );
		$saved = get_option( 'intercessor_settings' );
		$this->assertSame( 4, $result['imported'] );
		$this->assertSame( 2, $result['skipped'] );
		$this->assertSame( 'destination secret', $saved['recaptcha_secret_key'] );
		$this->assertSame( '1', $saved['auto_approve'] );
		$this->assertSame( '0', $saved['show_date'] );
		$this->assertSame( 0.6, $saved['recaptcha_v3_threshold'] );
		$this->assertSame( 'rejected_archived', $saved['retention_statuses'] );
	}

	private function import( string $csv ): array {
		$path = wp_tempnam( 'intercessor-settings.csv' );
		file_put_contents( $path, $csv );
		$importer = new Settings_Importer();

		try {
			$parse = new ReflectionMethod( Abstract_Importer::class, 'parse_csv' );
			$run   = new ReflectionMethod( Abstract_Importer::class, 'run' );
			$save  = new ReflectionMethod( Settings_Importer::class, 'after_run' );
			foreach ( array( $parse, $run, $save ) as $method ) {
				$method->setAccessible( true );
			}
			$result = $run->invoke( $importer, $parse->invoke( $importer, $path ) );
			$save->invoke( $importer, $result );
		} finally {
			unlink( $path );
		}

		return $result;
	}
}
