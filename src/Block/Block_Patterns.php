<?php
/**
 * Gutenberg patterns and page content for the setup wizard.
 *
 * @package Intercessor
 */
declare(strict_types=1);

namespace Intercessor\Block;

defined( 'ABSPATH' ) || exit;

final class Block_Patterns {

	public const CATEGORY = 'intercessor';

	public function register(): void {
		add_action( 'init', array( $this, 'register_patterns' ), 20 );
	}

	public function register_patterns(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		register_block_pattern_category(
			self::CATEGORY,
			array( 'label' => __( 'Intercessor: Prayer Ministry', 'intercessor' ) )
		);

		foreach ( self::definitions() as $key => $def ) {
			register_block_pattern(
				'intercessor/page-' . $key,
				array(
					'title'         => $def['title'],
					'description'   => $def['description'],
					'categories'    => array( self::CATEGORY ),
					'keywords'      => array( 'prayer', 'intercessor', 'church' ),
					'viewportWidth' => 1200,
					'content'       => self::page_content( $key ),
				)
			);
		}
	}

	/** Serialized content shared by the pattern inserter and the setup wizard. */
	public static function page_content( string $key ): string {
		switch ( $key ) {
			case 'submit':
				return self::paragraph( __( 'Share what is on your heart. Choose how your request may be shared using the options on the form.', 'intercessor' ) )
					. '<!-- wp:intercessor/prayer-form /-->';

			case 'wall':
				return self::paragraph( __( 'Join us in praying for these requests. Tap "I prayed for this" so people know they are not alone.', 'intercessor' ) )
					. '<!-- wp:intercessor/prayer-wall {"limit":10} /-->';

			case 'history':
				return self::paragraph( __( 'Sign in to see your prayer history, or use a receipt code to manage a guest request.', 'intercessor' ) )
					. '<!-- wp:intercessor/prayer-history /-->';

			case 'landing':
				return self::landing();

			case 'team':
				return '<!-- wp:intercessor/prayer-team /-->';
		}

		return '';
	}

	private static function definitions(): array {
		return array(
			'landing' => array(
				'title'       => __( 'Prayer Ministry: Complete Page', 'intercessor' ),
				'description' => __( 'Welcome, how it works, request form and a short prayer wall on one page.', 'intercessor' ),
			),
			'submit'  => array(
				'title'       => __( 'Prayer Ministry: Submit a Request', 'intercessor' ),
				'description' => __( 'Heading, welcome text and the prayer request form.', 'intercessor' ),
			),
			'wall'    => array(
				'title'       => __( 'Prayer Ministry: Prayer Wall', 'intercessor' ),
				'description' => __( 'Heading, intro text and the prayer wall.', 'intercessor' ),
			),
			'team' => array(
				'title' => __( 'Prayer Ministry: Prayer Team', 'intercessor' ),
				'description' => __( 'A separate page with a request queue for signed-in prayer team members.', 'intercessor' ),
			),
			'history' => array(
				'title'       => __( 'Prayer Ministry: My Prayer Requests', 'intercessor' ),
				'description' => __( 'Account history for signed-in members and receipt-code access for guest requests.', 'intercessor' ),
			),
		);
	}

	private static function landing(): string {
		$steps = array(
			array( __( '1. Share', 'intercessor' ), __( 'Use the form to share a request and choose who may see it.', 'intercessor' ) ),
			array( __( '2. We pray', 'intercessor' ), __( 'Our prayer team reviews and prays over each request.', 'intercessor' ) ),
			array( __( '3. Celebrate', 'intercessor' ), __( 'Let us know when God answers, so we can give thanks together.', 'intercessor' ) ),
		);

		$columns = '';
		foreach ( $steps as $step ) {
			$columns .= '<!-- wp:column -->' . '<div class="wp-block-column">'
				. self::heading( $step[0], 3 )
				. self::paragraph( $step[1] )
				. '</div>' . '<!-- /wp:column -->';
		}

		return '<!-- wp:group {"layout":{"type":"constrained"}} -->'
			. '<div class="wp-block-group">'
			. self::heading( __( 'We would love to pray for you', 'intercessor' ), 2 )
			. self::paragraph( __( 'No request is too big or too small. Tell us how we can pray.', 'intercessor' ) )
			. '<!-- wp:columns -->' . '<div class="wp-block-columns">' . $columns . '</div>' . '<!-- /wp:columns -->'
			. self::heading( __( 'Submit a Prayer Request', 'intercessor' ), 2 )
			. '<!-- wp:intercessor/prayer-form /-->'
			. self::heading( __( 'Recent Prayer Requests', 'intercessor' ), 2 )
			. '<!-- wp:intercessor/prayer-wall {"limit":5} /-->'
			. '</div>'
			. '<!-- /wp:group -->';
	}

	// ── Core block serializers (keep exact markup so the editor does not flag it invalid) ──

	private static function heading( string $text, int $level ): string {
		$attrs = 2 === $level ? '' : ' ' . wp_json_encode( array( 'level' => $level ) );
		return '<!-- wp:heading' . $attrs . ' -->'
			. '<h' . $level . ' class="wp-block-heading">' . esc_html( $text ) . '</h' . $level . '>'
			. '<!-- /wp:heading -->';
	}

	private static function paragraph( string $text ): string {
		return '<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->';
	}
}
