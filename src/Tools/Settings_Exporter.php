<?php
/**
 * Settings CSV exporter.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Tools;

defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Display_Page;

/**
 * Export saved, non-secret settings using portable CSV headers and values.
 */
final class Settings_Exporter extends Abstract_Exporter {

	protected function get_filename(): string {
		return sprintf( 'intercessor-settings-%s.csv', gmdate( 'Y-m-d' ) );
	}

	protected function get_headers(): array {
		return array( 'Setting Key', 'Value', 'Section' );
	}

	protected function get_rows_stream(): \Generator {
		$saved    = (array) get_option( 'intercessor_settings', array() );
		$registry = ( new Display_Page() )->get_registry();

		foreach ( $registry->get_tabs() as $tab ) {
			foreach ( $registry->get_sections( $tab ) as $section => $definition ) {
				foreach ( $registry->get_field_types( $tab, $section ) as $key => $type ) {
					if ( 'password' === $type || ! array_key_exists( $key, $saved ) ) {
						continue;
					}

					$value = $saved[ $key ];
					if ( 'checkbox' === $type ) {
						$value = empty( $value ) ? '0' : '1';
					} elseif ( 'multicheck' === $type ) {
						$value = wp_json_encode( array_values( (array) $value ) );
					}
					if ( ! is_scalar( $value ) && null !== $value ) {
						continue;
					}

					yield array( $key, (string) $value, $definition['title'] );
				}
			}
		}

	}
}
