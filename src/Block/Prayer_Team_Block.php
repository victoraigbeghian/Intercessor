<?php
/**
 * Prayer Team Dashboard block.
 *
 * A front-end page for prayer warriors (and managers): their own prayer
 * activity, the requests the team prays for, category and status filters, and
 * the "I prayed for this" action.
 *
 * Privacy follows the wp-admin prayer warrior list exactly:
 *  - only approved and private requests, never pending, rejected or archived;
 *  - no email or contact details; anonymous requesters show as [Anonymous];
 *  - the page is sent with no-cache headers (Private_Response), because it
 *    shows team-only requests;
 *  - viewing needs the read_private_prayers or edit_prayers capability.
 * "I prayed for this" reuses the existing intercessor_admin_record_prayer
 * AJAX action, which checks the same capabilities and its own nonce.
 *
 * @package Intercessor
 * @since   1.3.0
 */
declare(strict_types=1);

namespace Intercessor\Block;

defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Table_Registry;
use Intercessor\Http\Private_Response;
use Intercessor\Http\Request;
use Intercessor\Util\Prayer_Categories;

final class Prayer_Team_Block {

	/** @return array<string, mixed> */
	public static function default_attributes(): array {
		return array();
	}

	public function render( array $attributes = array(), string $content = '' ): string {
		if ( ! is_user_logged_in() ) {
			return $this->notice(
				sprintf(
					/* translators: %s: link to the login page */
					__( 'This page is for the prayer team. Please %s to continue.', 'intercessor' ),
					'<a href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">' . esc_html__( 'log in', 'intercessor' ) . '</a>'
				)
			);
		}

		if ( ! current_user_can( 'read_private_prayers' ) && ! current_user_can( 'edit_prayers' ) ) {
			return $this->notice( esc_html__( 'This page is for members of the prayer team.', 'intercessor' ) );
		}

		// Only render team content in a full page whose response is private.
		if ( is_feed() || is_embed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! Private_Response::protect_page() ) {
			return $this->notice( esc_html__( 'Open the Prayer Team page directly to view this dashboard.', 'intercessor' ) );
		}

		if ( ! Table_Registry::is_audience_ready() ) {
			return $this->notice( esc_html__( 'The prayer database is being updated. Please try again in a few minutes.', 'intercessor' ) );
		}

		$input = Request::capture();
		$status_filter = $input->get_key( 'ic_status' );
		$paged = max( 1, $input->get_int( 'ic_page' ) );
		$statuses = Prayer_Request_Query::WARRIOR_STATUSES;
		$status_filter   = in_array( $status_filter, $statuses, true ) ? $status_filter : '';
		$categories_on   = Prayer_Categories::enabled();
		$category_filter = Prayer_Categories::sanitize( $input->get_key( 'ic_cat' ) );

		$per_page = min( 50, max( 1, (int) apply_filters( 'intercessor_team_per_page', 10 ) ) );
		$filters  = array( 'status' => '' !== $status_filter ? $status_filter : $statuses );
		if ( '' !== $category_filter ) {
			$filters['category'] = $category_filter;
		}

		$query    = new Prayer_Request_Query();
		$total    = (int) $query->count_items( $filters );
		$max_page = max( 1, (int) ceil( $total / $per_page ) );
		$paged    = min( $paged, $max_page );

		$items = $query->get_items(
			array_merge(
				$filters,
				array(
					'number'  => $per_page,
					'offset'  => ( $paged - 1 ) * $per_page,
					'orderby' => 'id',
					'order'   => 'DESC',
				)
			)
		);

		// Requester names, only for non-anonymous requests (same rule as the admin warrior list).
		$name_ids = array();
		foreach ( $items as $item ) {
			if ( ! $item->is_anonymous() && $item->requester_id > 0 ) {
				$name_ids[ $item->requester_id ] = $item->requester_id;
			}
		}
		$names = array();
		if ( $name_ids ) {
			foreach ( ( new Requester_Query() )->get_items( array( 'id' => array_values( $name_ids ), 'number' => 0 ) ) as $requester ) {
				$names[ $requester->id ] = $requester->get_display_name();
			}
		}

		$user_id     = get_current_user_id();
		$prayed      = new Prayed_Count_Query();
		$ids         = array_map( 'intval', array_column( $items, 'id' ) );
		$totals      = $prayed->get_totals_for_requests( $ids );
		$last_prayed = $prayed->get_user_last_prayed( $user_id, $ids );
		$since_gmt   = get_gmt_from_date( wp_date( 'Y-m-d 00:00:00' ) );
		$summary     = $prayed->get_user_summary( $user_id, $since_gmt );
		$active      = '' === $status_filter && '' === $category_filter
			? $total : (int) $query->count_items( array( 'status' => $statuses ) );

		// Where the filter form and paging links point, keeping plain-permalink query vars.
		$base_url   = (string) get_permalink();
		$base_url   = '' !== $base_url ? $base_url : home_url( '/' );
		$base_query = array();
		parse_str( (string) wp_parse_url( $base_url, PHP_URL_QUERY ), $base_query );
		$base_path  = remove_query_arg( array_keys( $base_query ), $base_url );

		$this->enqueue();

		ob_start();
		require INTERCESSOR_DIR . 'templates/blocks/prayer-team.php';
		return ob_get_clean() ?: '';
	}

	private function notice( string $html ): string {
		wp_enqueue_style( 'intercessor-public' );
		return '<div class="intercessor-team intercessor-team--notice"><p>' . wp_kses( $html, array( 'a' => array( 'href' => array() ) ) ) . '</p></div>';
	}

	private function enqueue(): void {
		if ( ! wp_script_is( 'intercessor-public', 'registered' ) ) {
			wp_register_script( 'intercessor-public', '', array(), INTERCESSOR_VERSION, true );
		}
		if ( ! wp_script_is( 'intercessor-prayer-team', 'registered' ) ) {
			wp_register_script(
				'intercessor-prayer-team',
				INTERCESSOR_URL . 'assets/js/public/prayer-team.js',
				array( 'intercessor-public' ),
				(string) ( filemtime( INTERCESSOR_DIR . 'assets/js/public/prayer-team.js' ) ?: INTERCESSOR_VERSION ),
				true
			);
			wp_add_inline_script(
				'intercessor-prayer-team',
				'window.intercessorTeam = ' . wp_json_encode(
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'action'  => 'intercessor_admin_record_prayer',
						'nonce'   => wp_create_nonce( 'intercessor_admin_record_prayer' ),
						'i18n'    => array(
							'praying' => __( 'Recording…', 'intercessor' ),
							'prayed'  => __( 'You prayed for this', 'intercessor' ),
							'again'   => __( 'Pray again', 'intercessor' ),
							'thanks'  => __( 'Your prayer has been recorded. Thank you!', 'intercessor' ),
							'error'   => __( 'Could not record your prayer. Please try again.', 'intercessor' ),
							'today'   => __( 'You prayed today', 'intercessor' ),
							'one'     => __( 'Prayed for 1 time', 'intercessor' ),
							/* translators: %d: number of prayers recorded */
							'many'    => __( 'Prayed for %d times', 'intercessor' ),
						),
					)
				) . ';',
				'before'
			);
		}

		wp_enqueue_style( 'intercessor-public' );
		wp_enqueue_script( 'intercessor-public' );
		wp_enqueue_script( 'intercessor-prayer-team' );
	}
}
