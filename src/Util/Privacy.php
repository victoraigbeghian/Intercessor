<?php
/**
 * Privacy tools: personal data exporters and erasers, suggested privacy
 * policy text, deleted WordPress users and the "I prayed" visitor key.
 *
 * @since   1.2.0
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Note_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Note_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Row\Prayer_Request;
use Intercessor\Database\Row\Requester;

/**
 * Connects Intercessor to the WordPress privacy tools (Tools → Export
 * Personal Data / Erase Personal Data, Settings → Privacy).
 *
 * A person is found by email address and, when a WordPress account has that
 * address, by the account too. Nothing else is ever matched: no fallback to
 * another requester or user.
 *
 * @since 1.2.0
 */
final class Privacy {

	/** Requests exported or erased per page of a privacy request. */
	public const PAGE_SIZE = 50;

	/** Option holding the current day's salt for the "I prayed" visitor key. */
	public const SALT_OPTION = 'intercessor_prayed_key_salt';

	/**
	 * Register hooks.
	 *
	 * @since 1.2.0
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_erasers' ) );
		add_action( 'admin_init', array( self::class, 'add_policy_content' ) );
		add_action( 'deleted_user', array( self::class, 'on_deleted_user' ), 10, 1 );
	}

	// ── Registration ─────────────────────────────────────────────────────────

	/**
	 * Add Intercessor's exporters.
	 *
	 * @since  1.2.0
	 * @param  array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporters( array $exporters ): array {
		$exporters['intercessor-requester'] = array(
			'exporter_friendly_name' => __( 'Intercessor requester and consent records', 'intercessor' ),
			'callback'               => array( self::class, 'export_requester' ),
		);
		$exporters['intercessor-requests']  = array(
			'exporter_friendly_name' => __( 'Intercessor prayer requests', 'intercessor' ),
			'callback'               => array( self::class, 'export_requests' ),
		);
		$exporters['intercessor-prayers']   = array(
			'exporter_friendly_name' => __( 'Intercessor prayers recorded', 'intercessor' ),
			'callback'               => array( self::class, 'export_prayers' ),
		);

		return $exporters;
	}

	/**
	 * Add Intercessor's eraser.
	 *
	 * @since  1.2.0
	 * @param  array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_erasers( array $erasers ): array {
		$erasers['intercessor'] = array(
			'eraser_friendly_name' => __( 'Intercessor prayer requests and requester records', 'intercessor' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	// ── Lookup ───────────────────────────────────────────────────────────────

	/**
	 * Requester rows that belong to an email address: the row with that
	 * address, and the row linked to the WordPress account with it.
	 *
	 * @since  1.2.0
	 * @param  string $email Email address from the privacy request.
	 * @return Requester[]   Keyed by requester ID.
	 */
	public static function requesters_for_email( string $email ): array {
		$email = sanitize_email( $email );

		if ( $email === '' ) {
			return array();
		}

		return ( new Requester_Query() )->get_contact_identities( $email );
	}

	/**
	 * One page of request IDs for the given requesters, all statuses.
	 *
	 * @since  1.2.0
	 * @param  int[] $requester_ids Requester IDs.
	 * @param  int   $page          1-based page.
	 * @return int[]
	 */
	private static function request_ids( array $requester_ids, int $page ): array {
		if ( empty( $requester_ids ) ) {
			return array();
		}

		$rows = ( new Prayer_Request_Query() )->get_items(
			array(
				'requester_id' => array_values( $requester_ids ),
				'number'       => self::PAGE_SIZE,
				'offset'       => max( 0, $page - 1 ) * self::PAGE_SIZE,
				'orderby'      => 'id',
				'order'        => 'ASC',
			)
		);

		return array_map( static fn( $row ) => (int) $row->id, $rows );
	}

	// ── Exporters ────────────────────────────────────────────────────────────

	/**
	 * Export the requester record, consent history and any individually reviewed staff notes.
	 *
	 * @since  1.2.0
	 * @param  string $email Email address.
	 * @param  int    $page  Page (single page).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_requester( string $email, int $page = 1 ): array {
		$data = array();

		foreach ( self::requesters_for_email( $email ) as $requester ) {
			$data[] = array(
				'group_id'    => 'intercessor-requester',
				'group_label' => __( 'Prayer requester', 'intercessor' ),
				'item_id'     => 'intercessor-requester-' . $requester->id,
				'data'        => array(
					array( 'name' => __( 'Name', 'intercessor' ), 'value' => $requester->get_display_name() ),
					array( 'name' => __( 'First name', 'intercessor' ), 'value' => $requester->first_name ),
					array( 'name' => __( 'Last name', 'intercessor' ), 'value' => $requester->last_name ),
					array( 'name' => __( 'Email', 'intercessor' ), 'value' => $requester->email ),
					array( 'name' => __( 'Status', 'intercessor' ), 'value' => $requester->status ),
					array( 'name' => __( 'Linked WordPress account', 'intercessor' ), 'value' => $requester->wp_user_id > 0 ? (string) $requester->wp_user_id : __( 'None', 'intercessor' ) ),
					array( 'name' => __( 'First request', 'intercessor' ), 'value' => $requester->date_created ),
				),
			);

			foreach ( Consent::history( (int) $requester->id ) as $record ) {
				$text = (string) $record['text'];

				if ( $record['url'] !== '' ) {
					$text .= ' (' . $record['url'] . ')';
				}

				$data[] = array(
					'group_id'    => 'intercessor-consent',
					'group_label' => __( 'Prayer request consents', 'intercessor' ),
					'item_id'     => 'intercessor-consent-' . $record['id'],
					'data'        => array(
						array( 'name' => __( 'Type', 'intercessor' ), 'value' => Consent::type_label( (string) $record['type'] ) ),
						array( 'name' => __( 'Wording shown', 'intercessor' ), 'value' => $text ),
						array( 'name' => __( 'Prayer request', 'intercessor' ), 'value' => $record['prayer_request_id'] > 0 ? '#' . $record['prayer_request_id'] : '' ),
						array( 'name' => __( 'Given via', 'intercessor' ), 'value' => (string) $record['source'] ),
						array( 'name' => __( 'Date (UTC)', 'intercessor' ), 'value' => (string) $record['date'] ),
					),
				);
			}

			$notes = has_filter( 'intercessor_reviewed_privacy_note' )
				? ( new Requester_Note_Query() )->get_for_requester( (int) $requester->id )
				: array();
			foreach ( $notes as $note ) {
				$text = self::reviewed_note( $note->content, 'requester', (int) $note->id, $email );
				if ( '' === $text ) {
					continue;
				}
				$data[] = array(
					'group_id'    => 'intercessor-requester-notes',
					'group_label' => __( 'Notes about the prayer requester', 'intercessor' ),
					'item_id'     => 'intercessor-requester-note-' . $note->id,
					'data'        => array(
						array( 'name' => __( 'Note', 'intercessor' ), 'value' => $text ),
						array( 'name' => __( 'Date (UTC)', 'intercessor' ), 'value' => $note->date_created ),
					),
				);
			}
		}

		return array( 'data' => $data, 'done' => true );
	}

	/**
	 * Export the person's prayer requests and any individually reviewed staff notes.
	 *
	 * @since  1.2.0
	 * @param  string $email Email address.
	 * @param  int    $page  1-based page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_requests( string $email, int $page = 1 ): array {
		$requester_ids = array_keys( self::requesters_for_email( $email ) );
		$ids           = self::request_ids( $requester_ids, $page );
		$query         = new Prayer_Request_Query();
		$notes         = new Prayer_Note_Query();
		$counts        = new Prayed_Count_Query();
		$data          = array();

		foreach ( $ids as $id ) {
			$request = $query->get_item( $id );

			if ( ! $request instanceof Prayer_Request ) {
				continue;
			}

			$fields = array(
				array( 'name' => __( 'Subject', 'intercessor' ), 'value' => $request->subject ),
				array( 'name' => __( 'Request', 'intercessor' ), 'value' => $request->content ),
				array( 'name' => __( 'Status', 'intercessor' ), 'value' => $request->status ),
				array( 'name' => __( 'Sharing', 'intercessor' ), 'value' => Consent::share_label( Consent::share_from_flags( $request->is_anonymous(), $request->is_private() ) ) ),
				array( 'name' => __( 'Times prayed for', 'intercessor' ), 'value' => (string) $counts->get_total_for_request( $id ) ),
				array( 'name' => __( 'Submitted (UTC)', 'intercessor' ), 'value' => $request->date_created ),
				array( 'name' => __( 'Last changed (UTC)', 'intercessor' ), 'value' => $request->date_modified ),
			);

			if ( '' !== $request->category ) {
				$fields[] = array( 'name' => __( 'Category', 'intercessor' ), 'value' => Prayer_Categories::label( $request->category ) );
			}

			if ( $request->is_answered() ) {
				$fields[] = array( 'name' => __( 'Marked answered (UTC)', 'intercessor' ), 'value' => gmdate( 'Y-m-d H:i:s', $request->answered_at ) );
			}

			if ( $request->praise_report !== '' ) {
				$fields[] = array( 'name' => __( 'Praise report', 'intercessor' ), 'value' => $request->praise_report );
			}

			$moderator_note = self::reviewed_note( $request->moderator_note, 'moderator', $id, $email );
			if ( '' !== $moderator_note ) {
				$fields[] = array( 'name' => __( 'Moderator note', 'intercessor' ), 'value' => $moderator_note );
			}

			$request_notes = has_filter( 'intercessor_reviewed_privacy_note' ) ? $notes->get_for_request( $id ) : array();
			$note_number   = 0;
			foreach ( $request_notes as $note ) {
				$text = self::reviewed_note( $note->content, 'prayer', (int) $note->id, $email );
				if ( '' === $text ) {
					continue;
				}
				$fields[] = array(
					/* translators: %d: note number */
					'name'  => sprintf( __( 'Note %d', 'intercessor' ), ++$note_number ),
					'value' => $text . ' (' . $note->date_created . ')',
				);
			}

			$data[] = array(
				'group_id'    => 'intercessor-requests',
				'group_label' => __( 'Prayer requests', 'intercessor' ),
				'item_id'     => 'intercessor-request-' . $id,
				'data'        => $fields,
			);
		}

		return array( 'data' => $data, 'done' => count( $ids ) < self::PAGE_SIZE );
	}

	/**
	 * Allow a site to supply a reviewed excerpt for this subject and record.
	 * Staff notes can contain third-party information and are withheld by default.
	 */
	private static function reviewed_note( string $text, string $kind, int $id, string $email ): string {
		if ( '' === $text ) {
			return '';
		}

		$reviewed = apply_filters( 'intercessor_reviewed_privacy_note', '', $text, $kind, $id, $email );
		return is_string( $reviewed ) ? trim( $reviewed ) : '';
	}

	/**
	 * Export the "I prayed" records of the WordPress account with this email.
	 *
	 * Guests' prayers are kept under a key that cannot be traced back to a
	 * person, so only account holders have any to export.
	 *
	 * @since  1.2.0
	 * @param  string $email Email address.
	 * @param  int    $page  1-based page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_prayers( string $email, int $page = 1 ): array {
		$user = get_user_by( 'email', sanitize_email( $email ) );

		if ( ! $user ) {
			return array( 'data' => array(), 'done' => true );
		}

		$rows = ( new Prayed_Count_Query() )->get_items(
			array(
				'user_id' => (int) $user->ID,
				'number'  => self::PAGE_SIZE,
				'offset'  => max( 0, $page - 1 ) * self::PAGE_SIZE,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);

		$data = array();

		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'intercessor-prayers',
				'group_label' => __( 'Prayers recorded', 'intercessor' ),
				'item_id'     => 'intercessor-prayed-' . $row->id,
				'data'        => array(
					array( 'name' => __( 'Prayer request', 'intercessor' ), 'value' => '#' . $row->prayer_request_id ),
					array( 'name' => __( 'Times', 'intercessor' ), 'value' => (string) $row->count ),
					array( 'name' => __( 'First (UTC)', 'intercessor' ), 'value' => $row->date_created ),
					array( 'name' => __( 'Last (UTC)', 'intercessor' ), 'value' => $row->date_modified ),
				),
			);
		}

		return array( 'data' => $data, 'done' => count( $rows ) < self::PAGE_SIZE );
	}

	// ── Eraser ───────────────────────────────────────────────────────────────

	/**
	 * Erase the person's data.
	 *
	 * Their prayer requests are deleted, in every status, with their notes,
	 * history and prayer counts. A site can keep a request instead with the
	 * `intercessor_privacy_erase_request` filter; it is then reported as
	 * retained. Once no requests are left the requester's notes, consent
	 * records and row are deleted, and the account's "I prayed" records are
	 * detached from the account (the totals stay).
	 *
	 * @since  1.2.0
	 * @param  string $email Email address.
	 * @param  int    $page  1-based page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email, int $page = 1 ): array {
		$requesters = self::requesters_for_email( $email );
		$query      = new Prayer_Request_Query();
		$removed    = false;
		$retained   = false;
		$messages   = array();
		$address    = sanitize_email( $email );
		$user       = get_user_by( 'email', $address );
		if ( ( new Requester_Query() )->needs_identity_review( $address, $user ? (int) $user->ID : 0 ) ) {
			$retained   = true;
			$messages[] = __( 'An ambiguous legacy requester identity requires manual review before erasure.', 'intercessor' );
		}

		// Retained requests stay in the table and always sort before the
		// rows not yet looked at, so skipping that many reaches the rest.
		// Everything is handled in this call unless there are very many.
		$kept   = array();
		$rounds = 0;

		do {
			$ids     = self::request_ids_from( array_keys( $requesters ), count( $kept ) );
			$to_drop = array();

			foreach ( $ids as $id ) {
				$request = $query->get_item( $id );

				/**
				 * Filters whether a prayer request is deleted by a personal data
				 * erasure request.
				 *
				 * Return false to keep the request. It is reported as retained,
				 * with a message, and its requester is kept too.
				 *
				 * @since 1.2.0
				 * @param bool                $erase   Whether to delete it. Default true.
				 * @param Prayer_Request|null $request The request.
				 * @param string              $email   Email address of the erasure request.
				 */
				if ( apply_filters( 'intercessor_privacy_erase_request', true, $request, $email ) ) {
					$to_drop[] = $id;
				} else {
					$kept[] = $id;
				}
			}

			if ( ! empty( $to_drop ) ) {
				$count = $query->bulk_delete( $to_drop );

				if ( $count > 0 ) {
					$removed = true;
				}

				if ( $count < count( $to_drop ) ) {
					foreach ( $to_drop as $id ) {
						if ( $query->get_item( $id ) ) {
							$kept[] = $id;
						}
					}
				}
			}

			$rounds++;
		} while ( count( $ids ) === self::PAGE_SIZE && $rounds < 100 );

		$done = count( $ids ) < self::PAGE_SIZE;

		if ( ! empty( $kept ) ) {
			$retained   = true;
			$messages[] = sprintf(
				/* translators: %d: number of prayer requests kept */
				_n(
					'%d prayer request was kept by the site and not erased.',
					'%d prayer requests were kept by the site and not erased.',
					count( $kept ),
					'intercessor'
				),
				count( $kept )
			);
		}

		if ( $done ) {
			$rq_query = new Requester_Query();
			foreach ( array_keys( $requesters ) as $requester_id ) {
				$has_requests = ! empty( $query->get_items( array( 'requester_id' => $requester_id, 'number' => 1 ) ) );

				if ( $has_requests ) {
					// A retained request still needs its requester.
					$retained = true;
					continue;
				}

				if ( $rq_query->delete_with_related( $requester_id ) ) {
					$removed = true;
				} else {
					$retained   = true;
					$messages[] = __( 'A requester record could not be erased. Please retry.', 'intercessor' );
				}
			}

			if ( $user && self::detach_prayers( (int) $user->ID ) > 0 ) {
				$removed = true;
			}
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * Up to one page of request IDs for the requesters, from an offset.
	 *
	 * @since  1.2.0
	 * @param  int[] $requester_ids Requester IDs.
	 * @param  int   $offset        Rows to skip.
	 * @return int[]
	 */
	private static function request_ids_from( array $requester_ids, int $offset ): array {
		if ( empty( $requester_ids ) ) {
			return array();
		}

		$rows = ( new Prayer_Request_Query() )->get_items(
			array(
				'requester_id' => array_values( $requester_ids ),
				'number'       => self::PAGE_SIZE,
				'offset'       => $offset,
				'orderby'      => 'id',
				'order'        => 'ASC',
			)
		);

		return array_map( static fn( $row ) => (int) $row->id, $rows );
	}

	// ── Deleted WordPress users ──────────────────────────────────────────────

	/**
	 * A WordPress user was deleted: unlink their requester row and detach
	 * their "I prayed" records.
	 *
	 * The requester row and its requests stay — they may still be needed
	 * and can be erased with the privacy tools — but they no longer point to
	 * an account ID that could be reused. Prayer totals are kept.
	 *
	 * @since  1.2.0
	 * @param  int $user_id Deleted user ID.
	 * @return void
	 */
	public static function on_deleted_user( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		( new Requester_Query() )->detach_user( $user_id );
		self::detach_prayers( $user_id );
	}

	/**
	 * Move a user's "I prayed" rows to anonymous random keys.
	 *
	 * @since  1.2.0
	 * @param  int $user_id WordPress user ID.
	 * @return int          Rows changed.
	 */
	public static function detach_prayers( int $user_id ): int {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return 0;
		}

		$table = $wpdb->prefix . 'intercessor_prayed_counts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET user_id = 0, anonymous_key = SHA2( CONCAT( id, %s, RAND() ), 256 ) WHERE user_id = %d',
				$table,
				wp_generate_password( 32, false ),
				$user_id
			)
		);

		return (int) $changed;
	}

	// ── "I prayed" visitor key ───────────────────────────────────────────────

	/**
	 * Key that groups a guest's "I prayed" clicks on one day.
	 *
	 * An HMAC of IP address and browser with a secret salt that is replaced
	 * every day (site time) and then forgotten, so a stored key can't be
	 * traced back to an IP address, nor linked to the same visitor's keys
	 * from other days.
	 *
	 * @since  1.2.0
	 * @param  string $ip         Visitor IP address.
	 * @param  string $user_agent Visitor user agent.
	 * @return string             64 hex characters.
	 */
	public static function visitor_key( string $ip, string $user_agent ): string {
		return hash_hmac( 'sha256', $ip . '|' . $user_agent, self::daily_salt() );
	}

	/**
	 * Today's salt, created on first use each day.
	 *
	 * @since  1.2.0
	 * @return string
	 */
	private static function daily_salt(): string {
		$today  = wp_date( 'Y-m-d' );
		$stored = get_option( self::SALT_OPTION, array() );

		if ( is_array( $stored ) && ( $stored['date'] ?? '' ) === $today && ! empty( $stored['salt'] ) ) {
			return (string) $stored['salt'];
		}

		$salt = wp_generate_password( 64, true, true );
		update_option( self::SALT_OPTION, array( 'date' => $today, 'salt' => $salt ), false );

		return $salt;
	}

	/**
	 * Replace "I prayed" keys stored before 1.2.0 with random ones.
	 *
	 * Earlier keys were a permanent hash of IP address and browser. Their
	 * counts are kept; only the key that could tie them to a visitor goes.
	 *
	 * @since  1.2.0
	 * @return int Rows changed.
	 */
	public static function randomise_legacy_visitor_keys(): int {
		global $wpdb;

		$table = $wpdb->prefix . 'intercessor_prayed_counts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET anonymous_key = SHA2( CONCAT( id, %s, RAND() ), 256 ) WHERE user_id = 0 AND anonymous_key <> ''",
				$table,
				wp_generate_password( 32, false )
			)
		);

		return (int) $changed;
	}

	// ── Privacy policy text ──────────────────────────────────────────────────

	/**
	 * Suggest privacy policy text under Settings → Privacy.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( 'Intercessor', wp_kses_post( wpautop( self::policy_text(), false ) ) );
	}

	/**
	 * The suggested text, reflecting the current settings.
	 *
	 * @since  1.2.0
	 * @return string
	 */
	public static function policy_text(): string {
		$parts = array();

		$parts[] = '<strong>' . __( 'Suggested text:', 'intercessor' ) . '</strong> '
			. __( 'When you submit a prayer request we collect your name, email address, the subject and text of your request, and how you chose to share it. A prayer request may reveal your religious beliefs or information about your health or that of others; we process it only with your explicit consent, which you give when you submit the form, and you can withdraw it at any time by asking us to delete your request.', 'intercessor' );

		$parts[] = (bool) Settings::get( 'auto_approve', false )
			? __( 'Requests are published without being reviewed first, unless our word filter holds them for review.', 'intercessor' )
			: __( 'Every request is read by our moderators before anything is published.', 'intercessor' );

		$parts[] = __( 'If you choose to share your request publicly, its subject and text are shown on this website with your name. If you share it without your name, your name is not shown publicly, but staff who review requests can still see who sent it. Requests for the prayer team only are never published; our prayer team can read them.', 'intercessor' );

		$parts[] = __( 'You can mark your request as answered and write a praise report. A praise report is shown with your request, under the same sharing choice, once a moderator has approved it.', 'intercessor' );

		$parts[] = __( 'We record when you accepted our terms and this policy, together with the wording you agreed to, so we can show that you gave consent.', 'intercessor' );

		$parts[] = __( 'We send you emails about your request: a confirmation with a code you can use to view, change or withdraw it, and messages when it is approved or updated. If you choose to create an account, we email you a link to confirm it.', 'intercessor' );

		$parts[] = __( 'When visitors click "I prayed", we count it. For visitors who are not logged in, we store a pseudonymous key made from their IP address and browser with a secret that changes daily.', 'intercessor' );

		if ( Recaptcha::is_enabled_for_form() || Recaptcha::is_enabled_for_history() ) {
			$parts[] = __( 'We use Google reCAPTCHA on enabled prayer form or history pages. The visitor’s browser connects to Google and Google receives device and usage information. For verification, our server sends Google a response token, the site secret and the visitor’s IP address when available.', 'intercessor' );
		}

		if ( Retention_Cleaner::is_enabled() ) {
			$statuses = Retention_Cleaner::statuses();
			$months   = Retention_Cleaner::months();

			$parts[] = in_array( 'approved', $statuses, true )
				? sprintf(
					/* translators: %d: number of months */
					_n( 'The scheduled cleanup can delete eligible prayer requests %d month after their last change.', 'The scheduled cleanup can delete eligible prayer requests %d months after their last change.', $months, 'intercessor' ),
					$months
				)
				: sprintf(
					/* translators: %d: number of months */
					_n( 'The scheduled cleanup can delete eligible requests, such as rejected or archived requests, %d month after their last change.', 'The scheduled cleanup can delete eligible requests, such as rejected or archived requests, %d months after their last change.', $months, 'intercessor' ),
					$months
				);
		} else {
			$parts[] = __( 'We keep prayer requests until you or we delete them.', 'intercessor' );
		}

		$parts[] = __( 'You can ask us for a copy of the data we hold about you, or ask us to erase it. Erasing it deletes your prayer requests.', 'intercessor' );

		return implode( "\n\n", $parts );
	}
}
