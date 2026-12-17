<?php
/**
 * Cache policy for responses that contain personal data or credentials.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Http;

defined( 'ABSPATH' ) || exit;

final class Private_Response {

	public const CACHE_CONTROL = 'private, no-store, max-age=0';

	private static bool $page_headers_set = false;

	public static function protect_page(): bool {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: ' . self::CACHE_CONTROL );
			header( 'Referrer-Policy: no-referrer' );
			self::$page_headers_set = true;
		}
		return self::$page_headers_set;
	}
}
