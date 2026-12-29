<?php
/**
 * Query class for the requesters table.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Database\Query;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Query;
use Intercessor\Database\Advisory_Lock;
use Intercessor\Database\Transaction;
use Intercessor\Database\Row\Requester;
use Intercessor\Database\Schema\Requesters_Schema;
use Intercessor\Database\Query\Prayer_Request_Query;

/**
 * Provides CRUD and domain-specific query methods for the requesters table.
 *
 * @since   1.0.0
 * @package Intercessor
 *
 * @method Requester|false get_item( int $id )
 * @method Requester[]     get_items( array $args = [] )
 * @method int|false       add_item( array $data )
 * @method bool            update_item( int $id, array $data )
 * @method bool            delete_item( int $id )
 * @method int             count_items( array $args = [] )
 */
final class Requester_Query extends Query {

	/**
	 * Shared prefix for all Intercessor table names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $prefix = 'intercessor';

	/**
	 * Table name segment (appended to prefix + $wpdb->prefix).
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_name = 'requesters';

	/**
	 * Short SQL alias used in query fragments.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_alias = 'rq';

	/**
	 * Fully-qualified Schema subclass name.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_schema = Requesters_Schema::class;

	/**
	 * Singular item label used for cache keys and hook names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_name = 'requester';

	/**
	 * Plural item label used for cache keys and hook names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_name_plural = 'requesters';

	/**
	 * Fully-qualified Row subclass instantiated for each result.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_shape = Requester::class;

	/**
	 * Find an existing requester by email, or create one if none exists.
	 *
	 * Used by Public_Loader and Rest_Api to ensure each form submission is
	 * associated with exactly one requester record per email address. When a
	 * match is found, returns its ID without modifying the existing row.
	 *
	 * The combined name is written to the legacy name column for backward
	 * compatibility with any code that reads it directly.
	 *
	 * @since  1.0.0
	 * @since  1.1.3 Links an existing guest row to the logged-in user when
	 *               the email is that user's own.
	 * @param  string $email      Sanitized email address of the submitter.
	 * @param  string $first_name First name provided at submission time.
	 * @param  string $last_name  Last name provided at submission time.
	 * @return int|false          Requester primary key on success; false on DB error.
	 */
	public function find_or_create( string $email, string $first_name, string $last_name = '', bool $link_registered_user = false ): int|false {
		$email = trim( $email, ' ' );
		if ( ! is_email( $email ) ) {
			return false;
		}
		return self::with_email_lock(
			$email,
			fn() => $this->find_or_create_locked( $email, $first_name, $last_name, $link_registered_user )
		);
	}

	/**
	 * Hold the identity lock until the caller's transaction has committed.
	 *
	 * @template T
	 * @param string        $email     Requester email address.
	 * @param callable(): T $operation Requester work, including any commit.
	 * @return T|false
	 */
	public static function with_email_lock( string $email, callable $operation ): mixed {
		return Advisory_Lock::run( 'requester:' . strtolower( trim( $email ) ), 5, $operation ) ?? false;
	}

	private function find_or_create_locked( string $email, string $first_name, string $last_name, bool $link_registered_user ): int|false {
		$user = wp_get_current_user();
		$is_owner = $user->exists() && 0 === strcasecmp( (string) $user->user_email, $email );
		$user_id  = $is_owner ? (int) $user->ID : 0;
		if ( ! $is_owner && $link_registered_user ) {
			$registered = get_user_by( 'email', $email );
			$user_id = $registered && 0 === strcasecmp( $registered->user_email, $email ) ? (int) $registered->ID : 0;
		}

		$linked = $user_id > 0 ? $this->find_by_wp_user( $user_id ) : null;
		if ( $linked ) {
			// Keep new requests on the existing account identity and use its
			// current, matched WordPress contact address.
			if ( 0 !== strcasecmp( $linked->email, $email ) && ! $this->update_item( $linked->id, array( 'email' => $email ) ) ) {
				return false;
			}
			return $linked->id;
		}

		$guest = $this->find_guest_by_email( $email );
		if ( $guest ) {
			if ( $is_owner && ! $this->link_to_user_locked( $email, $user_id ) ) {
				return false;
			}
			return $guest->id;
		}

		$full_name = trim( $first_name . ' ' . $last_name );
		return $this->add_item(
			array(
				'email'      => $email,
				'first_name' => $first_name,
				'last_name'  => $last_name,
				'name'       => $full_name ?: $email,
				'wp_user_id' => $user_id,
			)
		);
	}

	public function find_guest_by_email( string $email ): ?Requester {
		global $wpdb;
		$key = hash( 'sha256', 'g:' . strtolower( trim( $email, ' ' ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE requester_identity = UNHEX(%s)', $this->fq_table_name, $key )
		);
		return $row ? new Requester( $row ) : null;
	}

	/**
	 * Find the guest mailbox identity and the account currently using that address.
	 *
	 * @return array<int, Requester> Records keyed by their IDs.
	 */
	public function get_contact_identities( string $email ): array {
		$email = trim( $email, ' ' );
		if ( ! is_email( $email ) ) {
			return array();
		}

		$guest = $this->find_guest_by_email( $email );
		$rows = $guest ? array( $guest->id => $guest ) : array();
		$user = get_user_by( 'email', $email );
		if ( $user && 0 === strcasecmp( $user->user_email, $email ) ) {
			$linked = $this->find_by_wp_user( (int) $user->ID );
			if ( $linked ) {
				$rows[ $linked->id ] = $linked;
			}
		}
		return $rows;
	}

	/** Check for legacy rows a privacy operator needs to review individually. */
	public function needs_identity_review( string $email, int $user_id ): bool {
		global $wpdb;
		$address = strtolower( trim( $email, ' ' ) );
		if ( ! is_email( $address ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE identity_conflict = 1
				 AND (BINARY LOWER(TRIM(email)) = %s OR (wp_user_id = %d AND wp_user_id > 0)) LIMIT 1',
				$this->fq_table_name, $address, $user_id
			)
		);
	}

	/**
	 * Release deleted accounts without combining their records with a guest.
	 */
	public function detach_user( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		foreach ( $this->get_items( array( 'wp_user_id' => $user_id, 'number' => 0 ) ) as $row ) {
			self::with_email_lock(
				$row->email,
				function () use ( $row, $user_id ): bool {
					global $wpdb;
					$conflict = $row->identity_conflict || $this->find_guest_by_email( $row->email );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
					return 1 === $wpdb->update(
						$this->fq_table_name,
						array( 'wp_user_id' => 0, 'identity_conflict' => (int) $conflict, 'date_modified' => gmdate( 'Y-m-d H:i:s' ) ),
						array( 'id' => $row->id, 'wp_user_id' => $user_id ),
						array( '%d', '%d', '%s' ),
						array( '%d', '%d' )
					);
				}
			);
		}
	}

	/**
	 * Link the unlinked requester row for an email address to a WordPress user.
	 *
	 * Does nothing when the user already has a requester row, so one account
	 * never ends up with two, and never re-points a row that is already
	 * linked to somebody. Callers are responsible for only passing an email
	 * address that belongs to the given user.
	 *
	 * @since  1.1.3
	 * @param  string $email   Email address stored on the requester row.
	 * @param  int    $user_id WordPress user ID to link the row to.
	 * @return bool            True when a row was linked; false otherwise.
	 */
	public function link_to_user( string $email, int $user_id ): bool {
		return self::with_email_lock( $email, fn(): bool => $this->link_to_user_locked( $email, $user_id ) );
	}

	private function link_to_user_locked( string $email, int $user_id ): bool {
		global $wpdb;

		if ( '' === $email || $user_id <= 0 ) {
			return false;
		}

		$user = get_user_by( 'id', $user_id );
		if ( ! $user || 0 !== strcasecmp( $user->user_email, $email ) ) {
			return false;
		}

		if ( $this->find_by_wp_user( $user_id ) !== null ) {
			return false;
		}

		$unlinked = $this->find_guest_by_email( $email );
		if ( ! $unlinked ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		return 1 === $wpdb->update(
			$this->fq_table_name,
			array( 'wp_user_id' => $user_id, 'date_modified' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'id' => $unlinked->id, 'wp_user_id' => 0, 'identity_conflict' => 0 ),
			array( '%d', '%s' ),
			array( '%d', '%d', '%d' )
		);
	}

	/**
	 * Link every unlinked requester row whose email matches a WordPress account.
	 *
	 * One-time repair for installs upgraded from a release before 1.1.3, where
	 * accounts created through the prayer form were never linked to the
	 * requester row created by the same submission.
	 *
	 * @since  1.1.3
	 * @return int Number of requester rows linked.
	 */
	public function link_unlinked_to_matching_users(): int {
		$unlinked = $this->get_items(
			array(
				'wp_user_id' => 0,
				'identity_conflict' => 0,
				'number'     => 0,
				'orderby'    => 'id',
				'order'      => 'ASC',
			)
		);

		$linked = 0;

		foreach ( $unlinked as $requester ) {
			$user = get_user_by( 'email', $requester->email );

			if ( $user && $this->link_to_user( $requester->email, (int) $user->ID ) ) {
				$linked++;
			}
		}

		return $linked;
	}

	/**
	 * Find a requester row linked to a specific WordPress user account.
	 *
	 * Returns the first match ordered by the default sort (date_created ASC).
	 * Returns null when no row has the given wp_user_id.
	 *
	 * @since  1.0.0
	 * @param  int           $userId WordPress user ID to search for.
	 * @return Requester|null        Matching requester row, or null if not found.
	 */
	public function find_by_wp_user( int $userId ): ?Requester {
		if ( $userId <= 0 ) {
			return null;
		}
		$results = $this->get_items(
			array(
				'wp_user_id' => $userId,
				'identity_conflict' => 0,
				'number'     => 1,
			)
		);

		return $results[0] ?? null;
	}

	/**
	 * Check whether a requester (identified by email) has already submitted
	 * a prayer request with the same subject line.
	 *
	 * Used by Submission_Pipeline to block duplicate submissions when the
	 * "Prevent Duplicate Requests" setting is enabled.
	 *
	 * Returns false immediately when no requester record exists for the given
	 * email — a first-time submitter can never have a duplicate.
	 *
	 * @since  1.0.1
	 * @since  1.1.3 Reads the requester ID from the returned row. The query
	 *               previously passed a 'fields' argument that this query
	 *               class does not support and cast the returned row object
	 *               to int, which always produced 1, so every submitter was
	 *               compared against requester #1.
	 * @param  string $email   Sanitized email address of the submitter.
	 * @param  string $subject Sanitized subject line of the new request.
	 * @return bool            True when a duplicate exists; false otherwise.
	 */
	public function has_duplicate_subject( string $email, string $subject ): bool {
		if ( '' === $email || '' === $subject ) {
			return false;
		}

		$existing = $this->get_contact_identities( $email );

		if ( empty( $existing ) ) {
			return false;
		}

		$prayer_query = new Prayer_Request_Query();
		$matches      = $prayer_query->get_items(
			array(
				'requester_id' => array_keys( $existing ),
				'subject'      => $subject,
				'number'       => 1,
			)
		);

		return ! empty( $matches );
	}

	/**
	 * IDs of guest requesters left with no prayer requests.
	 *
	 * Used by the retention cleanup. A guest is a requester with no linked
	 * WordPress account; account holders are never returned, since their
	 * row is how the Prayer History block finds them. Only rows not changed
	 * since the cutoff are returned, so a requester whose request was
	 * deleted a moment ago by a moderator is not removed with it.
	 *
	 * @since  1.2.0
	 * @param  string $cutoff_utc 'Y-m-d H:i:s' in UTC; rows modified before it are returned.
	 * @param  int    $limit      Maximum number of IDs.
	 * @return int[]              Requester IDs.
	 */
	public function get_orphaned_guest_ids( string $cutoff_utc, int $limit ): array {
		global $wpdb;

		if ( $limit < 1 ) {
			return array();
		}

		$requests_table = $wpdb->prefix . $this->prefix . '_prayer_requests';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT rq.id FROM %i rq
				LEFT JOIN %i pr ON pr.requester_id = rq.id
				WHERE pr.id IS NULL
				AND rq.wp_user_id = 0
				AND rq.identity_conflict = 0
				AND rq.date_modified < %s
				ORDER BY rq.id ASC
				LIMIT %d',
				$this->fq_table_name,
				$requests_table,
				$cutoff_utc,
				$limit
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Lock an existing identity while creating or removing its dependents.
	 * Call inside a transaction.
	 */
	public function lock_for_write( int $id ): ?Requester {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->fq_table_name, $id )
		);
		return $row ? new Requester( $row ) : null;
	}

	/**
	 * Erase an identity and its notes and consent. Privacy erasure requires
	 * an orphaned requester. Staff may explicitly delete or detach requests.
	 */
	public function delete_with_related( int $id, string $requests = 'require_empty', ?string $guest_cutoff = null ): bool {
		if ( ! in_array( $requests, array( 'require_empty', 'delete', 'detach' ), true ) ) {
			return false;
		}

		return Transaction::run(
			array( 'requesters', 'prayer_requests', 'requester_notes', 'requester_meta' ),
			function () use ( $id, $requests, $guest_cutoff ): bool {
				global $wpdb;

				$requester = $this->lock_for_write( $id );
				if ( ! $requester || ( null !== $guest_cutoff
					&& ( $requester->wp_user_id > 0 || $requester->identity_conflict > 0 || $requester->date_modified >= $guest_cutoff ) ) ) {
					return false;
				}

				$table = $wpdb->prefix . 'intercessor_prayer_requests';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
				$ids = $wpdb->get_col(
					$wpdb->prepare( 'SELECT id FROM %i WHERE requester_id = %d ORDER BY id FOR UPDATE', $table, $id )
				);
				if ( $wpdb->last_error || ( $ids && 'require_empty' === $requests ) ) {
					return false;
				}

				if ( $ids && 'delete' === $requests && count( $ids ) !== ( new Prayer_Request_Query() )->bulk_delete( $ids ) ) {
					return false;
				}
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
				if ( $ids && 'detach' === $requests
					&& false === $wpdb->update( $table, array( 'requester_id' => 0 ), array( 'requester_id' => $id ), array( '%d' ), array( '%d' ) ) ) {
					return false;
				}
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

				return ( new Requester_Note_Query() )->delete_all_for_requester( $id )
					&& ( new Requester_Meta_Query() )->delete_all_for_requester( $id )
					&& $this->delete_item( $id );
			}
		);
	}
}
