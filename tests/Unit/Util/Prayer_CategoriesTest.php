<?php
/**
 * Unit tests for category settings introduced in Intercessor 1.3.0.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);
namespace Intercessor\Tests\Unit\Util;

use Intercessor\Util\Prayer_Categories;
use PHPUnit\Framework\TestCase;

final class Prayer_CategoriesTest extends TestCase {
	private ?array $previous_options;

	protected function setUp(): void {
		parent::setUp();

		$this->previous_options = $GLOBALS['intercessor_test_options'] ?? null;
		$GLOBALS['intercessor_test_options'] = array();
	}

	protected function tearDown(): void {
		$GLOBALS['intercessor_test_options'] = $this->previous_options;
		parent::tearDown();
	}

	public function test_sites_without_category_settings_keep_submissions_uncategorized(): void {
		$this->assertFalse( Prayer_Categories::enabled() );
		$this->assertSame( '', Prayer_Categories::sanitize( 'healing' ) );

		update_option( 'intercessor_settings', array( 'enable_categories' => '1' ) );

		$this->assertTrue( Prayer_Categories::enabled() );
		$this->assertSame( 'Healing', Prayer_Categories::label( 'healing' ) );
		$this->assertSame( 'healing', Prayer_Categories::sanitize( 'healing' ) );
	}

	public function test_category_labels_can_change_without_rewriting_ids_in_existing_requests(): void {
		update_option(
			'intercessor_settings',
			array(
				'enable_categories' => true,
				'categories_list' => "family | Households\r\nfamily | Duplicate\r\nFamily | Invalid ID\r\nempty | ",
			)
		);

		$this->assertSame( array( 'family' => 'Households' ), Prayer_Categories::all() );
		$this->assertSame( 'family', Prayer_Categories::sanitize( 'family' ) );

		update_option( 'intercessor_settings', array( 'enable_categories' => true, 'categories_list' => 'healing | Healing' ) );

		$this->assertSame( '', Prayer_Categories::sanitize( 'family' ) );
		$this->assertSame( 'family', Prayer_Categories::stored_id( 'family' ) );
		$this->assertSame( 'Family', Prayer_Categories::label( 'family' ) );
	}

	public function test_imported_category_ids_have_a_bounded_and_stable_format(): void {
		$max_length = str_repeat( 'a', Prayer_Categories::MAX_LENGTH );

		$this->assertSame( $max_length, Prayer_Categories::stored_id( $max_length ) );
		$this->assertSame( 'family-care_2026', Prayer_Categories::stored_id( 'family-care_2026' ) );
		$this->assertSame( '', Prayer_Categories::stored_id( $max_length . 'a' ) );
		$this->assertSame( '', Prayer_Categories::stored_id( '2026-family' ) );
		$this->assertSame( '', Prayer_Categories::stored_id( 'family care' ) );
	}
}
