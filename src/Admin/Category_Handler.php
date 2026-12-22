<?php
/**
 * Handler for changing a prayer request's category from the admin detail screen.
 *
 * Hooked to admin_post_intercessor_set_category. Category is a label, not a
 * moderation decision, so it is saved without a status change, notification or
 * history entry.
 *
 * @package Intercessor
 * @since   1.3.0
 */

declare(strict_types=1);

namespace Intercessor\Admin;

defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Http\Request;
use Intercessor\Util\Prayer_Categories;

final class Category_Handler {

	public const ACTION = 'intercessor_set_category';

	public static function handle(): void {
		$input = Request::capture();
		if ( ! $input->is_post() || ! current_user_can( 'edit_prayers' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'intercessor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$id = $input->get_int( 'request_id' );
		$back   = admin_url( 'admin.php?page=intercessor-requests&view=' . $id );
		$failed = add_query_arg( 'error', '1', $id ? $back : admin_url( 'admin.php?page=intercessor-requests' ) );

		// With categories off, sanitize() would return '' and wipe the stored value.
		if ( ! $id || ! Prayer_Categories::enabled() ) {
			wp_safe_redirect( $failed );
			exit;
		}

		$raw = $input->post( 'category' );
		$slug = is_string( $raw ) ? Prayer_Categories::sanitize( $raw ) : '';
		$query = new Prayer_Request_Query();
		$item = $query->get_item( $id );
		if ( ! $item || ! is_string( $raw )
			|| ( '' !== $raw && '' === $slug && $raw !== $item->category )
			|| ( $raw !== $item->category && ! $query->update_item( $id, array( 'category' => $slug ) ) ) ) {
			wp_safe_redirect( $failed );
			exit;
		}

		wp_safe_redirect( add_query_arg( 'updated', '1', $back ) );
		exit;
	}
}
