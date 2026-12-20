<?php
/**
 * Sharing choice and consent records.
 *
 * @package Intercessor
 * @since   1.2.0
 */
declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Requester_Meta_Query;

/**
 * How a request may be shared, and proof of what the requester agreed to.
 *
 * Prayer requests often reveal religious belief or health, which the GDPR
 * treats as special categories of data (Art. 9). Publishing one on the
 * Prayer Wall puts it outside the church, so it needs the requester's
 * explicit consent (Art. 9(2)(a)), and the church must be able to show that
 * consent was given (Art. 7(1)). This class therefore:
 *
 *  - offers a sharing choice with no default ("share" field): on the Prayer
 *    Wall with the name, on the Prayer Wall without it, or prayer team only.
 *    The options follow the "Allow Anonymous Requests" and "Allow Private
 *    Requests" settings; publishing is never assumed;
 *  - checks on the server that the choice was made and that the terms and
 *    privacy policy were accepted when the settings require it (the
 *    browser's `required` attribute alone can be bypassed);
 *  - records each consent in intercessor_requester_meta: what was chosen or
 *    accepted, the exact wording shown, a fingerprint of that wording, the
 *    request it belongs to, and when.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Consent {

	/** @var string Meta key of consent rows. */
	public const META_KEY = 'consent';

	/** @var string Publish on the Prayer Wall with the requester's name. */
	public const SHARE_PUBLIC = 'public';

	/** @var string Publish on the Prayer Wall without the name. */
	public const SHARE_ANONYMOUS = 'anonymous';

	/** @var string Prayer team only; never published. */
	public const SHARE_PRIVATE = 'private';

	// ── Sharing choice ───────────────────────────────────────────────────────

	/**
	 * Sharing options this site offers, value => label, in display order.
	 *
	 * @since  1.2.0
	 * @return array<string, string>
	 */
	public static function share_options(): array {
		$names_shown = (bool) Settings::get( 'show_requester_name', true );

		$options = array(
			self::SHARE_PUBLIC => $names_shown
				? __( 'Share on the Prayer Wall with my name', 'intercessor' )
				: __( 'Share on the Prayer Wall', 'intercessor' ),
		);

		if ( $names_shown && (bool) Settings::get( 'allow_anonymous', true ) ) {
			$options[ self::SHARE_ANONYMOUS ] = __( 'Share on the Prayer Wall without my name', 'intercessor' );
		}

		if ( (bool) Settings::get( 'allow_private_requests', false ) ) {
			$options[ self::SHARE_PRIVATE ] = __( 'Prayer team only: do not publish my request', 'intercessor' );
		}

		/**
		 * Filter the sharing options offered on the prayer form.
		 *
		 * Keys must be 'public', 'anonymous' or 'private'; other keys are dropped.
		 *
		 * @since 1.2.0
		 * @param array<string, string> $options Value => label.
		 */
		$options = (array) apply_filters( 'intercessor_share_options', $options );

		return array_intersect_key( $options, array_flip( array( self::SHARE_PUBLIC, self::SHARE_ANONYMOUS, self::SHARE_PRIVATE ) ) );
	}

	/**
	 * The anonymous and private flags a sharing choice stands for.
	 *
	 * @since  1.2.0
	 * @param  string $share One of the SHARE_* values.
	 * @return array{0: bool, 1: bool} [ is_anonymous, is_private ].
	 */
	public static function share_flags( string $share ): array {
		return array( self::SHARE_ANONYMOUS === $share, self::SHARE_PRIVATE === $share );
	}

	/**
	 * The sharing choice a pair of flags stands for.
	 *
	 * @since  1.2.0
	 * @param  bool $is_anonymous Anonymous flag.
	 * @param  bool $is_private   Private flag.
	 * @return string
	 */
	public static function share_from_flags( bool $is_anonymous, bool $is_private ): string {
		if ( $is_private ) {
			return self::SHARE_PRIVATE;
		}

		return $is_anonymous ? self::SHARE_ANONYMOUS : self::SHARE_PUBLIC;
	}

	// ── Agreements ───────────────────────────────────────────────────────────

	/**
	 * Whether the terms checkbox is shown.
	 *
	 * @since  1.2.0
	 * @return bool
	 */
	public static function terms_shown(): bool {
		return (bool) Settings::get( 'show_site_terms', false );
	}

	/**
	 * Whether the privacy policy checkbox is shown.
	 *
	 * @since  1.2.0
	 * @return bool
	 */
	public static function privacy_shown(): bool {
		return (bool) Settings::get( 'show_privacy_policy', false );
	}

	/**
	 * Whether shown agreements must be ticked ("Require Acceptance of Terms").
	 *
	 * @since  1.2.0
	 * @return bool
	 */
	public static function agreements_required(): bool {
		return (bool) Settings::get( 'require_terms_acceptance', true );
	}

	/**
	 * Wording and link of the terms agreement, as shown on the form.
	 *
	 * @since  1.2.0
	 * @return array{text: string, url: string}
	 */
	public static function terms_text(): array {
		$label = (string) Settings::get( 'terms_label', '' );

		return array(
			'text' => $label !== '' ? $label : __( 'I agree to the Terms of Service.', 'intercessor' ),
			'url'  => (string) Settings::get( 'terms_url', '' ),
		);
	}

	/**
	 * Wording and link of the privacy agreement, as shown on the form.
	 *
	 * @since  1.2.0
	 * @return array{text: string, url: string}
	 */
	public static function privacy_text(): array {
		$label = (string) Settings::get( 'privacy_label', '' );

		return array(
			'text' => $label !== '' ? $label : __( 'I have read and accept the Privacy Policy.', 'intercessor' ),
			'url'  => (string) Settings::get( 'privacy_url', '' ),
		);
	}

	// ── Validation ───────────────────────────────────────────────────────────

	/**
	 * Read and check the sharing choice and agreements of a submission.
	 *
	 * @since  1.2.0
	 * @param  callable(string): mixed $input   Returns the raw submitted value for a key, or null.
	 * @param  string                  $source  'form' or 'rest', stored with the record.
	 * @return array{share: string, records: array<int, array<string, string>>}|\WP_Error
	 *         The choice and the consent records to store, or an error listing what is missing.
	 */
	public static function collect( callable $input, string $source ): array|\WP_Error {
		$errors  = array();
		$options = self::share_options();
		$share   = sanitize_key( (string) ( $input( 'share' ) ?? '' ) );

		if ( ! isset( $options[ $share ] ) ) {
			$errors[] = __( 'Please choose how your prayer request may be shared.', 'intercessor' );
		}

		$records = array();

		if ( isset( $options[ $share ] ) ) {
			$records[] = self::record_entry( 'share', $options[ $share ], '', $source, $share );
		}

		foreach ( array( 'terms' => 'accept_terms', 'privacy' => 'accept_privacy' ) as $type => $field ) {
			$shown = 'terms' === $type ? self::terms_shown() : self::privacy_shown();

			if ( ! $shown ) {
				continue;
			}

			$accepted = ! empty( $input( $field ) );
			$wording  = 'terms' === $type ? self::terms_text() : self::privacy_text();

			if ( $accepted ) {
				$records[] = self::record_entry( $type, $wording['text'], $wording['url'], $source );
			} elseif ( self::agreements_required() ) {
				$errors[] = 'terms' === $type
					? __( 'Please accept the Terms of Service.', 'intercessor' )
					: __( 'Please accept the Privacy Policy.', 'intercessor' );
			}
		}

		if ( ! empty( $errors ) ) {
			return new \WP_Error( 'intercessor_consent_missing', implode( ' ', $errors ), array( 'status' => 422 ) );
		}

		return array(
			'share'   => $share,
			'records' => $records,
		);
	}

	// ── Records ──────────────────────────────────────────────────────────────

	/**
	 * Store consent records for a requester and request.
	 *
	 * @since  1.2.0
	 * @param  int                              $requester_id Requester ID.
	 * @param  int                              $request_id   Prayer request ID.
	 * @param  array<int, array<string, string>> $records     From collect().
	 * @return bool Whether all consent records were stored.
	 */
	public static function record( int $requester_id, int $request_id, array $records ): bool {
		if ( empty( $records ) ) {
			return true;
		}

		$query = new Requester_Meta_Query();

		foreach ( $records as $record ) {
			if ( ! $query->add_meta( $requester_id, self::META_KEY, $record, $request_id ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A requester's consent history, oldest first.
	 *
	 * @since  1.2.0
	 * @param  int $requester_id Requester ID.
	 * @return array<int, array<string, mixed>> Each: id, type, choice, text, url, text_hash, source, prayer_request_id, date (UTC).
	 */
	public static function history( int $requester_id ): array {
		$rows = ( new Requester_Meta_Query() )->get_for_requester( $requester_id, self::META_KEY );

		return array_map(
			static function ( $row ): array {
				return array_merge(
					array(
						'type'      => '',
						'choice'    => '',
						'text'      => '',
						'url'       => '',
						'text_hash' => '',
						'source'    => '',
					),
					$row->value(),
					array(
						'id'                => (int) $row->id,
						'prayer_request_id' => (int) $row->prayer_request_id,
						'date'              => $row->date_created,
					)
				);
			},
			$rows
		);
	}

	/**
	 * Short label of a sharing choice, for admin screens and exports.
	 *
	 * @since  1.2.0
	 * @param  string $share One of the SHARE_* values.
	 * @return string
	 */
	public static function share_label( string $share ): string {
		$labels = array(
			self::SHARE_PUBLIC    => __( 'Public, with name', 'intercessor' ),
			self::SHARE_ANONYMOUS => __( 'Public, without name', 'intercessor' ),
			self::SHARE_PRIVATE   => __( 'Prayer team only', 'intercessor' ),
		);

		return $labels[ $share ] ?? $share;
	}

	/**
	 * Human-readable label of a consent record's type.
	 *
	 * @since  1.2.0
	 * @param  string $type share | terms | privacy.
	 * @return string
	 */
	public static function type_label( string $type ): string {
		$labels = array(
			'share'   => __( 'Sharing choice', 'intercessor' ),
			'terms'   => __( 'Terms of Service', 'intercessor' ),
			'privacy' => __( 'Privacy Policy', 'intercessor' ),
		);

		return $labels[ $type ] ?? $type;
	}

	/**
	 * Build one consent record.
	 *
	 * The fingerprint (SHA-256 of wording and link) shows later which
	 * version of a text was agreed to, even after the setting changes.
	 *
	 * @since  1.2.0
	 * @param  string $type   share | terms | privacy.
	 * @param  string $text   Wording shown to the requester.
	 * @param  string $url    Link shown with it, or ''.
	 * @param  string $source form | rest.
	 * @param  string $choice Sharing choice, for type share.
	 * @return array<string, string>
	 */
	private static function record_entry( string $type, string $text, string $url, string $source, string $choice = '' ): array {
		$text = wp_strip_all_tags( $text );

		return array(
			'type'      => $type,
			'choice'    => $choice,
			'text'      => $text,
			'url'       => $url,
			'text_hash' => hash( 'sha256', $text . '|' . $url ),
			'source'    => $source,
		);
	}
}
