<?php
/**
 * Prayer categories (healing, family, salvation, thanksgiving ...).
 *
 * Requests store a stable category ID independently of its display label.
 *
 * @package Intercessor
 * @since   1.3.0
 */
declare(strict_types=1);

namespace Intercessor\Util;

use Intercessor\Admin\Settings;

defined( 'ABSPATH' ) || exit;

final class Prayer_Categories {

	public const MAX_LENGTH = 40;

	/** Starter list, one label per line, used until an admin edits it. */
	public static function default_labels(): array {
		return array(
			'healing' => __( 'Healing', 'intercessor' ),
			'family' => __( 'Family', 'intercessor' ),
			'salvation' => __( 'Salvation', 'intercessor' ),
			'thanksgiving' => __( 'Thanksgiving', 'intercessor' ),
			'guidance' => __( 'Guidance', 'intercessor' ),
			'other' => __( 'Other', 'intercessor' ),
		);
	}

	public static function enabled(): bool {
		return in_array( Settings::get( 'enable_categories', false ), array( true, '1', 1 ), true );
	}

	/**
	 * Slug => label for every category.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$raw = trim( (string) Settings::get( 'categories_list', '' ) );
		$out = array();
		foreach ( preg_split( '/\R/', $raw ) ?: array() as $line ) {
			[ $id, $label ] = array_pad( explode( '|', $line, 2 ), 2, '' );
			$id = self::stored_id( trim( $id ) );
			$label = trim( sanitize_text_field( $label ) );
			if ( '' !== $id && '' !== $label && ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $label;
			}
		}
		return $out ?: self::default_labels();
	}

	/** Display label for a stored slug ('' when none). */
	public static function label( string $slug ): string {
		if ( '' === $slug ) {
			return '';
		}
		$all = self::all();
		return $all[ $slug ] ?? ucfirst( str_replace( '-', ' ', $slug ) );
	}

	/** A submitted value, or '' when categories are off or the value is not on the list. */
	public static function sanitize( string $value ): string {
		$slug = self::stored_id( $value );
		if ( '' === $slug || ! self::enabled() ) {
			return '';
		}
		return array_key_exists( $slug, self::all() ) ? $slug : '';
	}

	/** Accept a valid archived ID in a data import, even if it is retired. */
	public static function stored_id( string $value ): string {
		return strlen( $value ) <= self::MAX_LENGTH && 1 === preg_match( '/\A[a-z][a-z0-9_-]*\z/', $value ) ? $value : '';
	}

	/**
	 * Settings section for the General tab. Add in Display_Page:
	 *   'categories' => \Intercessor\Util\Prayer_Categories::schema_section(),
	 */
	public static function schema_section(): array {
		return array(
			'title'  => esc_html__( 'Prayer Categories', 'intercessor' ),
			'fields' => array(
				array(
					'id'      => 'enable_categories',
					'label'   => esc_html__( 'Enable Categories', 'intercessor' ),
					'desc'    => esc_html__( 'Let people choose a category (such as Healing or Family) on the request form. Categories show on the Prayer Wall and in the admin list.', 'intercessor' ),
					'type'    => 'checkbox',
					'default' => false,
				),
				array(
					'id'      => 'categories_list',
					'label'   => esc_html__( 'Category List', 'intercessor' ),
					'desc'    => esc_html__( 'Enter one category per line as ID | Label, for example healing | Healing. Start IDs with a lowercase letter. Keep the ID when renaming a label. Requests retain the ID if a category is retired. Leave blank to use the starter categories.', 'intercessor' ),
					'type'    => 'textarea',
					'default' => '',
				),
			),
		);
	}
}
