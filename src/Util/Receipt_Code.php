<?php
/**
 * Receipt codes for guest prayer requests.
 *
 * @package Intercessor
 * @since   1.2.0
 */
declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Row\Prayer_Request;

/**
 * Issues and checks the receipt code that lets a guest manage their request.
 *
 * A guest (not logged in) who submits a prayer request gets a code such as
 * IR-1042-k3J9vQ2xLm8RtA0pZc7NwE: the request ID, then 22 characters of
 * base64url randomness (128 bits). Whoever holds the code can view, edit
 * and withdraw that one request on the "Manage My Request" page, without an
 * account.
 *
 * Only an HMAC-SHA256 of the random part is stored, in the request's
 * receipt_hash column, keyed with a site secret kept in its own option
 * (not wp_salt(): sites rotate salts after an incident, which would silently
 * invalidate every code). Neither the database nor a moderator can recover a
 * code.
 *
 * Guessing is limited twice: ten wrong codes against one request lock that
 * request for an hour, and thirty wrong codes from one IP address in an hour
 * block that address. Every failure answers the same way, and an HMAC is
 * computed even for unknown IDs, so a caller cannot tell which requests exist.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Receipt_Code {

	/** @var string Option holding the hex-encoded HMAC key. */
	public const KEY_OPTION = 'intercessor_receipt_key';

	/** @var string Setting holding the ID of the "Manage My Request" page. */
	public const PAGE_SETTING = 'receipt_manage_page';

	/** @var string URL fragment name that carries a code in emailed links. */
	public const FRAGMENT = 'receipt';

	/** @var int Wrong codes against one request before it locks. */
	public const MAX_FAILURES = 10;

	/** @var int Lock length in seconds after MAX_FAILURES. */
	public const LOCK_SECONDS = 3600;

	/** @var int Wrong codes from one IP address per hour before it is blocked. */
	public const MAX_IP_FAILURES = 30;

	/** @var int Random bytes in a code (22 base64url characters). */
	private const SECRET_BYTES = 16;

	/** @var string|null Key cached for the request. */
	private static ?string $key = null;

	// ── Issuing ──────────────────────────────────────────────────────────────

	/**
	 * Create a new code for a request, replacing any earlier one.
	 *
	 * The code is returned once and never stored; only its hash is saved.
	 *
	 * @since  1.2.0
	 * @param  int $request_id Prayer request ID.
	 * @return string          The code, or '' when it could not be saved.
	 */
	public static function issue( int $request_id ): string {
		if ( $request_id <= 0 ) {
			return '';
		}

		$secret = self::base64url( random_bytes( self::SECRET_BYTES ) );

		$saved = ( new Prayer_Request_Query() )->update_item(
			$request_id,
			array(
				'receipt_hash'         => self::hash( $secret ),
				'receipt_failures'     => 0,
				'receipt_locked_until' => 0,
			)
		);

		return $saved ? self::format( $request_id, $secret ) : '';
	}

	/**
	 * Remove a request's code, so no code works for it any more.
	 *
	 * @since  1.2.0
	 * @param  int $request_id Prayer request ID.
	 * @return bool            True when the row was updated.
	 */
	public static function revoke( int $request_id ): bool {
		return (bool) ( new Prayer_Request_Query() )->update_item(
			$request_id,
			array(
				'receipt_hash'         => '',
				'receipt_failures'     => 0,
				'receipt_locked_until' => 0,
			)
		);
	}

	/**
	 * Whether a request currently has a code.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $item Prayer request row.
	 * @return bool
	 */
	public static function has_code( Prayer_Request $item ): bool {
		return $item->receipt_hash !== '';
	}

	// ── Checking ─────────────────────────────────────────────────────────────

	/**
	 * Return the request a code belongs to, or null.
	 *
	 * Null covers every failure alike: malformed code, unknown request, no
	 * code on the request, wrong code, request locked, or address blocked.
	 * Callers show one message for all of them.
	 *
	 * @since  1.2.0
	 * @param  string $code Code as typed or pasted.
	 * @return Prayer_Request|null
	 */
	public static function verify( string $code ): ?Prayer_Request {
		if ( ! self::client_allowed() ) {
			return null;
		}

		$parsed = self::parse( $code );
		$item   = $parsed ? ( new Prayer_Request_Query() )->get_item( $parsed[0] ) : false;

		// Always hash and compare, even for an unknown ID, so the response
		// takes about as long whether or not the request exists.
		$given    = self::hash( $parsed ? $parsed[1] : str_repeat( 'x', 22 ) );
		$expected = ( $item instanceof Prayer_Request && $item->receipt_hash !== '' )
			? $item->receipt_hash
			: str_repeat( '0', 64 );
		$matches  = hash_equals( $expected, $given );

		if ( ! $item instanceof Prayer_Request || $item->receipt_hash === '' ) {
			self::record_client_failure();
			return null;
		}

		if ( $item->receipt_locked_until > time() ) {
			self::record_client_failure();
			return null;
		}

		$query = new Prayer_Request_Query();

		if ( ! $matches ) {
			self::record_client_failure();

			$failures = $item->receipt_failures + 1;
			$changes  = $failures >= self::MAX_FAILURES
				? array( 'receipt_failures' => 0, 'receipt_locked_until' => time() + self::LOCK_SECONDS )
				: array( 'receipt_failures' => $failures );

			// Keep date_modified: a wrong guess is not a change to the request,
			// and must not restart its retention clock.
			$changes['date_modified'] = $item->date_modified;
			$query->update_item( (int) $item->id, $changes );

			return null;
		}

		if ( $item->receipt_failures > 0 || $item->receipt_locked_until > 0 ) {
			$query->update_item(
				(int) $item->id,
				array( 'receipt_failures' => 0, 'receipt_locked_until' => 0, 'date_modified' => $item->date_modified )
			);
		}

		return $item;
	}

	/**
	 * Split a code into request ID and random part.
	 *
	 * Accepts surrounding whitespace and a lower-case prefix; the random part
	 * is case-sensitive.
	 *
	 * @since  1.2.0
	 * @param  string $code Code as typed or pasted.
	 * @return array{0: int, 1: string}|null [ request ID, random part ], or null when malformed.
	 */
	public static function parse( string $code ): ?array {
		if ( ! preg_match( '/^\s*IR-([1-9][0-9]{0,18})-([A-Za-z0-9_-]{22})\s*$/i', $code, $m ) ) {
			return null;
		}

		return array( (int) $m[1], $m[2] );
	}

	/**
	 * Assemble a code from its parts.
	 *
	 * @since  1.2.0
	 * @param  int    $request_id Prayer request ID.
	 * @param  string $secret     22-character random part.
	 * @return string
	 */
	public static function format( int $request_id, string $secret ): string {
		return sprintf( 'IR-%d-%s', $request_id, $secret );
	}

	// ── Management page ──────────────────────────────────────────────────────

	/**
	 * URL of the "Manage My Request" page, with the code in the fragment.
	 *
	 * The code goes after '#', which browsers never send to the server, in
	 * a Referer header, or to analytics. The page's script reads it there.
	 *
	 * @since  1.2.0
	 * @param  string $code Code to carry; '' for the bare page URL.
	 * @return string       Absolute URL, or '' when there is no usable page.
	 */
	public static function manage_url( string $code = '' ): string {
		$page_id = self::manage_page_id();

		if ( $page_id <= 0 ) {
			return '';
		}

		$url = (string) get_permalink( $page_id );

		if ( $url === '' ) {
			return '';
		}

		return $code === '' ? $url : $url . '#' . self::FRAGMENT . '=' . rawurlencode( $code );
	}

	/**
	 * ID of the page that links point to.
	 *
	 * The page selected under Settings → General → Receipt Codes when it is
	 * published. Otherwise the first published page that contains the
	 * Manage My Request block, so emails still carry a link when the
	 * setting was never saved or points at a draft or deleted page.
	 *
	 * @since  1.2.0
	 * @return int Page ID, or 0 when no usable page exists.
	 */
	public static function manage_page_id(): int {
		$selected = (int) Settings::get( self::PAGE_SETTING, 0 );

		if ( $selected > 0 && get_post_status( $selected ) === 'publish' ) {
			return $selected;
		}

		return self::find_block_page();
	}

	/**
	 * Why links may not work as expected, for the settings screen.
	 *
	 * @since  1.2.0
	 * @return string Translated sentence, or '' when the selected page is fine.
	 */
	public static function manage_page_problem(): string {
		$selected = (int) Settings::get( self::PAGE_SETTING, 0 );
		$fallback = self::find_block_page();

		if ( $selected <= 0 ) {
			return $fallback > 0
				? __( 'No page is selected, so links use the first published page that contains the Manage My Request block. Select it here to make that permanent.', 'intercessor' )
				: __( 'No page is selected, so emails give the receipt code without a link.', 'intercessor' );
		}

		$status = get_post_status( $selected );

		if ( $status !== 'publish' ) {
			$reason = $status === false
				? __( 'The selected page no longer exists.', 'intercessor' )
				: __( 'The selected page is not published, so visitors cannot open it.', 'intercessor' );

			return $reason . ' ' . ( $fallback > 0
				? __( 'Links use another published page with the Manage My Request block until this is fixed.', 'intercessor' )
				: __( 'Emails give the receipt code without a link until this is fixed.', 'intercessor' ) );
		}

		if ( ! has_block( 'intercessor/manage-request', $selected ) ) {
			return __( 'The selected page does not contain the Manage My Request block, so visitors who open the link cannot enter their code. Add the block to the page.', 'intercessor' );
		}

		return '';
	}

	/**
	 * First published page whose content contains the Manage My Request block.
	 *
	 * @since  1.2.0
	 * @return int Page ID, or 0.
	 */
	private static function find_block_page(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
				'%' . $wpdb->esc_like( '<!-- wp:intercessor/manage-request' ) . '%'
			)
		);
	}

	// ── Internals ────────────────────────────────────────────────────────────

	/**
	 * Keyed hash of a code's random part.
	 *
	 * @since  1.2.0
	 * @param  string $secret Random part.
	 * @return string         64 hex characters.
	 */
	public static function hash( string $secret ): string {
		return hash_hmac( 'sha256', $secret, self::key() );
	}

	/**
	 * The site's HMAC key, created on first use.
	 *
	 * add_option() only succeeds for the first writer, so two requests
	 * creating the key at once both end up using the stored one.
	 *
	 * @since  1.2.0
	 * @return string
	 */
	private static function key(): string {
		if ( self::$key !== null ) {
			return self::$key;
		}

		$key = get_option( self::KEY_OPTION, '' );

		if ( ! is_string( $key ) || strlen( $key ) < 64 ) {
			$new = bin2hex( random_bytes( 32 ) );
			$key = add_option( self::KEY_OPTION, $new, '', false ) ? $new : (string) get_option( self::KEY_OPTION, $new );
		}

		self::$key = $key;

		return $key;
	}

	/**
	 * Encode bytes as unpadded base64url.
	 *
	 * Uses sodium, which WordPress always provides (sodium_compat when the
	 * PHP extension is missing).
	 *
	 * @since  1.2.0
	 * @param  string $bytes Raw bytes, not empty.
	 * @return string
	 */
	private static function base64url( string $bytes ): string {
		return sodium_bin2base64( $bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
	}

	/**
	 * Whether the connecting IP address is still allowed to try codes.
	 *
	 * @since  1.2.0
	 * @return bool
	 */
	private static function client_allowed(): bool {
		return (int) get_transient( self::client_key() ) < self::MAX_IP_FAILURES;
	}

	/**
	 * Count a wrong code against the connecting IP address for an hour.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	private static function record_client_failure(): void {
		$key = self::client_key();
		set_transient( $key, (int) get_transient( $key ) + 1, self::LOCK_SECONDS );
	}

	/**
	 * Transient key for the connecting IP address.
	 *
	 * REMOTE_ADDR only, as Rate_Limiter does: forwarded-for headers are set
	 * by the client and would let it pick a fresh address for every try.
	 *
	 * @since  1.2.0
	 * @return string
	 */
	private static function client_key(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hashed, never output.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';

		return 'intercessor_rc_ip_' . md5( $ip );
	}
}
