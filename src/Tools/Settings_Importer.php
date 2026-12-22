<?php
/**
 * Settings CSV importer.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Tools;

defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Display_Page;
use Intercessor\Admin\Settings\Sanitizer;

/**
 * Merge portable CSV settings with the currently saved configuration.
 */
final class Settings_Importer extends Abstract_Importer {

	private array $pending = array();
	private ?array $known_keys = null;
	private ?Sanitizer $sanitizer = null;

	protected function import_key(): string {
		return 'settings';
	}

	protected function required_columns(): array {
		return array( 'Setting Key', 'Value' );
	}

	protected function normalise_header( string $header ): string {
		$header = parent::normalise_header( $header );
		$legacy = array(
			__( 'Setting Key', 'intercessor' ) => 'Setting Key',
			__( 'Value', 'intercessor' )       => 'Value',
			__( 'Section', 'intercessor' )     => 'Section',
		);
		return $legacy[ $header ] ?? $header;
	}

	protected function process_row( array $row, int $line ): void {
		$key = sanitize_key( $row['Setting Key'] ?? '' );
		if ( '' === $key ) {
			++$this->skipped;
			return;
		}

		if ( null === $this->known_keys ) {
			$registry         = ( new Display_Page() )->get_registry();
			$this->known_keys = $registry->get_field_types();
			$this->sanitizer  = new Sanitizer( $registry );
		}

		$type = $this->known_keys[ $key ] ?? 'password';
		if ( 'password' === $type ) {
			++$this->skipped;
			$this->errors[] = sprintf(
				/* translators: 1: CSV line number, 2: setting key */
				__( 'Line %1$d: Setting "%2$s" cannot be imported from CSV.', 'intercessor' ),
				$line,
				esc_html( $key )
			);
			return;
		}

		$value = $this->decode_value( $row['Value'] ?? '', $type );
		if ( null === $value ) {
			++$this->skipped;
			$this->errors[] = sprintf(
				/* translators: 1: CSV line number, 2: setting key */
				__( 'Line %1$d: Invalid CSV value for setting "%2$s".', 'intercessor' ),
				$line,
				esc_html( $key )
			);
			return;
		}

		$sanitized = $this->sanitizer->sanitize( array( $key => $value ) );
		$this->pending[ $key ] = $sanitized[ $key ];
		++$this->imported;
	}

	protected function after_run( array $result ): void {
		if ( ! empty( $this->pending ) ) {
			$current = (array) get_option( 'intercessor_settings', array() );
			update_option( 'intercessor_settings', array_merge( $current, $this->pending ) );
		}
	}

	private function decode_value( string $value, string $type ): string|array|null {
		if ( 'checkbox' === $type ) {
			$value = strtolower( trim( $value ) );
			if ( in_array( $value, array( '1', 'yes', 'true', strtolower( __( 'Yes', 'intercessor' ) ) ), true ) ) {
				return '1';
			}

			return in_array( $value, array( '0', '', 'no', 'false', strtolower( __( 'No', 'intercessor' ) ) ), true ) ? '0' : null;
		}

		if ( 'multicheck' === $type ) {
			$decoded = json_decode( $value );
			if ( ! is_array( $decoded ) || count( $decoded ) !== count( array_filter( $decoded, 'is_string' ) ) ) {
				return null;
			}
			return $decoded;
		}

		if ( 'number' === $type && ! is_numeric( $value ) ) {
			return null;
		}

		return $value;
	}
}
