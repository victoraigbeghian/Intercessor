<?php
/**
 * Email notification utility.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Row\Prayer_Request;
use Intercessor\Database\Row\Requester;

/**
 * Sends email notifications for prayer request lifecycle events.
 *
 * All methods are static and check the relevant notification toggle in
 * Settings before dispatching any email. Uses WordPress wp_mail() so
 * the site's configured mailer (SMTP, SES, etc.) is automatically used.
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Notifier {

	/**
	 * Notify the site administrator that a new prayer request was submitted.
	 *
	 * Respects the 'notify_admin_new_request' setting. The recipient address
	 * falls back to the WordPress admin email when 'admin_email' is empty.
	 *
	 * @since  1.0.0
	 * @param  int $prayerRequestId  Primary key of the newly created prayer request.
	 * @return void
	 */
	public static function notify_admin_new_request( int $prayerRequestId ): void {
		if ( ! Settings::get( 'notify_admin_new_request', true ) ) {
			return;
		}

		$query = new Prayer_Request_Query();
		$item  = $query->get_item( $prayerRequestId );

		if ( ! $item ) {
			return;
		}

		$to = Settings::get( 'admin_email' ) ?: get_option( 'admin_email' );

		if ( self::should_redact( $item ) ) {
			$subject = sprintf(
				/* translators: %d: prayer request ID */
				__( 'New private prayer request #%d', 'intercessor' ),
				(int) $item->id
			);
			$message = sprintf(
				/* translators: %d: prayer request ID */
				__( "A new private prayer request (#%d) has been submitted.\n\nIts content is not included in this email. Please log in to review it.", 'intercessor' ),
				(int) $item->id
			);
		} else {
			$subject = sprintf(
				/* translators: %s: prayer request subject line */
				__( 'New Prayer Request: %s', 'intercessor' ),
				$item->subject
			);
			$message = sprintf(
				/* translators: %s: prayer request subject line */
				__( "A new prayer request has been submitted.\n\nSubject: %s\n\nPlease log in to review it.", 'intercessor' ),
				$item->subject
			);
		}

		[ $subject, $message ] = Email_Templates::customize( 'admin_new_request', $subject, $message, (int) $item->id );
		wp_mail( sanitize_email( $to ), $subject, $message );
	}

	/**
	 * Tell the admin that a praise report is waiting for review (1.2.0).
	 *
	 * Uses the same setting and recipient as the new-request email. The
	 * report itself is not included, and a private request is referred to
	 * by its ID only.
	 *
	 * @since  1.2.0
	 * @param  int $prayerRequestId Request with the praise report.
	 * @return void
	 */
	public static function notify_admin_praise_report( int $prayerRequestId ): void {
		if ( ! Settings::get( 'notify_admin_new_request', true ) ) {
			return;
		}

		$item = ( new Prayer_Request_Query() )->get_item( $prayerRequestId );

		if ( ! $item ) {
			return;
		}

		$to = Settings::get( 'admin_email' ) ?: get_option( 'admin_email' );

		$subject = self::should_redact( $item )
			? sprintf(
				/* translators: %d: prayer request ID */
				__( 'Praise report to review on private prayer request #%d', 'intercessor' ),
				(int) $item->id
			)
			: sprintf(
				/* translators: %s: prayer request subject line */
				__( 'Praise report to review: %s', 'intercessor' ),
				$item->subject
			);

		$message = sprintf(
			/* translators: %d: prayer request ID */
			__( "A requester marked prayer request #%d as answered and wrote a praise report.\n\nPlease log in to review it before it is shown:", 'intercessor' ),
			(int) $item->id
		);

		[ $subject, $message ] = Email_Templates::customize( 'admin_praise_report', $subject, $message, (int) $item->id );
		$message .= "\n" . admin_url( 'admin.php?page=intercessor-requests&view=' . (int) $item->id );
		wp_mail( sanitize_email( $to ), $subject, $message );
	}

	/**
	 * Send a confirmation email to the requester after their request is received.
	 *
	 * Respects the 'notify_requester_received' setting. Silently returns when
	 * the requester record is missing or has no email address.
	 *
	 * @since  1.0.0
	 * @since  1.2.0 Includes the guest's receipt code and management link.
	 * @param  int    $prayerRequestId Primary key of the submitted prayer request.
	 * @param  string $receipt_code    Receipt code for a guest submission; '' for none.
	 * @return void
	 */
	public static function notify_requester_received( int $prayerRequestId, string $receipt_code = '' ): void {
		if ( ! Settings::get( 'notify_requester_received', true ) ) {
			return;
		}

		list( $item, $requester ) = self::fetch_pair( $prayerRequestId );

		if ( ! $item || ! $requester || ! $requester->email ) {
			return;
		}

		$subject = __( 'We received your prayer request', 'intercessor' );

		if ( self::should_redact( $item ) ) {
			$message = sprintf(
				/* translators: 1: requester display name 2: prayer request ID */
				__( "Dear %1\$s,\n\nThank you for submitting your private prayer request (#%2\$d). It will only be seen by our prayer team.\n\nWe will review it shortly.", 'intercessor' ),
				$requester->get_display_name(),
				(int) $item->id
			);
		} else {
			$message = sprintf(
				/* translators: 1: requester display name 2: prayer request subject line */
				__( "Dear %1\$s,\n\nThank you for submitting your prayer request: \"%2\$s\".\n\nWe will review it shortly.", 'intercessor' ),
				$requester->get_display_name(),
				$item->subject
			);
		}

		[ $subject, $message ] = Email_Templates::customize( 'requester_received', $subject, $message, (int) $item->id );
		if ( $receipt_code !== '' ) {
			$message .= "\n\n" . self::receipt_paragraph( $receipt_code );
		}

		wp_mail( sanitize_email( $requester->email ), $subject, $message );
	}

	/**
	 * Email a requester a replacement receipt code sent by a moderator.
	 *
	 * Sent whatever the notification settings say: a moderator asked for it.
	 * The request is referred to by ID only, as it may be private.
	 *
	 * @since  1.2.0
	 * @param  int    $prayerRequestId Request the code belongs to.
	 * @param  string $receipt_code    New receipt code.
	 * @return bool                    True when wp_mail() accepted the message.
	 */
	public static function send_new_receipt_code( int $prayerRequestId, string $receipt_code ): bool {
		list( $item, $requester ) = self::fetch_pair( $prayerRequestId );

		if ( ! $item || ! $requester || ! $requester->email ) {
			return false;
		}

		$subject = sprintf(
			/* translators: %d: prayer request ID */
			__( 'A new receipt code for your prayer request #%d', 'intercessor' ),
			(int) $item->id
		);

		$message = sprintf(
			/* translators: 1: requester display name 2: prayer request ID */
			__( "Dear %1\$s,\n\nWe have issued a new receipt code for your prayer request #%2\$d. Your previous code no longer works.", 'intercessor' ),
			$requester->get_display_name(),
			(int) $item->id
		);
		[ $subject, $message ] = Email_Templates::customize( 'requester_new_code', $subject, $message, (int) $item->id );
		$message .= "\n\n" . self::receipt_paragraph( $receipt_code );

		return (bool) wp_mail( sanitize_email( $requester->email ), $subject, $message );
	}

	/**
	 * Email text that hands a guest their receipt code.
	 *
	 * The link carries the code after '#', so it never reaches the server's
	 * logs or a Referer header. Without a management page only the code is
	 * given.
	 *
	 * @since  1.2.0
	 * @param  string $receipt_code Receipt code.
	 * @return string               Plain-text paragraph(s).
	 */
	private static function receipt_paragraph( string $receipt_code ): string {
		$text = sprintf(
			/* translators: %s: receipt code */
			__( "Your receipt code is: %s\nKeep it to view, change or withdraw your request, or to tell us when it has been answered. Anyone with this code can do the same, so do not share it.", 'intercessor' ),
			$receipt_code
		);

		$url = Receipt_Code::manage_url( $receipt_code );

		if ( $url !== '' ) {
			$text .= "\n\n" . sprintf(
				/* translators: %s: link to the Manage My Request page */
				__( "Manage your request here:\n%s", 'intercessor' ),
				$url
			);
		}

		return $text;
	}

	/**
	 * Notify the requester that the status of their request has changed.
	 *
	 * Respects the 'notify_requester_status_change' setting. Called by
	 * ModerationHandler and Prayer_Request_Query::update_status() after a
	 * successful status update.
	 *
	 * @since  1.0.0
	 * @param  int    $prayerRequestId  Primary key of the affected prayer request.
	 * @param  string $newStatus        The status string that was just applied (e.g. 'approved').
	 * @return void
	 */
	public static function notify_status_change( int $prayerRequestId, string $newStatus ): void {
		if ( ! Settings::get( 'notify_requester_status_change', true ) ) {
			return;
		}

		list( $item, $requester ) = self::fetch_pair( $prayerRequestId );

		if ( ! $item || ! $requester || ! $requester->email ) {
			return;
		}

		$subject = self::should_redact( $item )
			? sprintf(
				/* translators: %d: prayer request ID */
				__( 'Update on your private prayer request #%d', 'intercessor' ),
				(int) $item->id
			)
			: sprintf(
				/* translators: %s: prayer request subject line */
				__( 'Update on your prayer request: %s', 'intercessor' ),
				$item->subject
			);

		$message = sprintf(
			/* translators: 1: requester display name 2: new status label */
			__( "Dear %1\$s,\n\nYour prayer request has been updated.\n\nNew status: %2\$s\n\nThank you.", 'intercessor' ),
			$requester->get_display_name(),
			$newStatus
		);

		[ $subject, $message ] = Email_Templates::customize(
			'requester_status_change',
			$subject,
			$message,
			(int) $item->id,
			Request_Self_Service::status_label( $newStatus )
		);
		wp_mail( sanitize_email( $requester->email ), $subject, $message );
	}

	/**
	 * Whether an email about this request must leave out its subject and content.
	 *
	 * Email passes through mail servers, shared inboxes and phone lock
	 * screens, so a request the requester asked to keep private is referred
	 * to by its ID only. A request counts as private when its status is
	 * 'private' or it is not public.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $item Prayer request the email is about.
	 * @return bool                 True when subject and content must be left out.
	 */
	public static function should_redact( Prayer_Request $item ): bool {
		$redact = $item->is_private();

		/**
		 * Filter whether an email leaves out a prayer request's subject and content.
		 *
		 * @since 1.2.0
		 * @param bool           $redact True for private or non-public requests.
		 * @param Prayer_Request $item   Prayer request the email is about.
		 */
		return (bool) apply_filters( 'intercessor_redact_email_content', $redact, $item );
	}

	/**
	 * Fetch a prayer request and its associated requester row in a single method call.
	 *
	 * Used internally to avoid duplicating the two-query lookup across
	 * notification methods. Returns false for the request when the ID does
	 * not exist; returns null for the requester when the request has no
	 * requester_id or the requester row is missing.
	 *
	 * @since  1.0.0
	 * @param  int $prayerRequestId  Primary key of the prayer request.
	 * @return array{0: Prayer_Request|false, 1: Requester|false|null}
	 *     Index 0: prayer request row or false.
	 *     Index 1: requester row, false on DB failure, or null when not linked.
	 */
	private static function fetch_pair( int $prayerRequestId ): array {
		$pqQuery   = new Prayer_Request_Query();
		$item      = $pqQuery->get_item( $prayerRequestId );
		$requester = null;

		if ( $item && $item->requester_id > 0 ) {
			$rQuery    = new Requester_Query();
			$requester = $rQuery->get_item( $item->requester_id );
			if ( $requester && $requester->identity_conflict ) {
				$requester = null;
			}
		}

		return array( $item, $requester );
	}
}
