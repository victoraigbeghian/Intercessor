<?php
/**
 * Template: Prayer Team Dashboard block.
 *
 * Variables from Prayer_Team_Block::render():
 *
 * @var \Intercessor\Database\Row\Prayer_Request[] $items
 * @var array<int, string> $names           Requester ID => display name (non-anonymous only).
 * @var array<int, int>    $totals          Request ID => total prayers.
 * @var array<int, string> $last_prayed     Request ID => GMT datetime this member last prayed.
 * @var array{total:int, requests:int, today:int} $summary
 * @var int    $active, $total, $paged, $max_page
 * @var string $status_filter, $category_filter, $base_path, $since_gmt
 * @var bool   $categories_on
 * @var array  $base_query
 *
 * @package Intercessor
 * @since   1.3.0
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables.

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$team_id = wp_unique_id( 'intercessor-team-' );
$ic_page_url = static function ( int $page ) use ( $base_path, $base_query, $status_filter, $category_filter ): string {
	$args = array_filter(
		array(
			'ic_status' => $status_filter,
			'ic_cat'    => $category_filter,
			'ic_page'   => $page > 1 ? $page : '',
		)
	);
	return add_query_arg( array_merge( $base_query, $args ), $base_path );
};
?>
<div class="intercessor-team">

	<h2 class="intercessor-team__title"><?php esc_html_e( 'Prayer Team', 'intercessor' ); ?></h2>

	<ul class="intercessor-team__stats" aria-label="<?php esc_attr_e( 'Your prayer activity', 'intercessor' ); ?>">
		<li><strong><?php echo esc_html( number_format_i18n( $summary['today'] ) ); ?></strong> <?php esc_html_e( 'requests you prayed for today', 'intercessor' ); ?></li>
		<li><strong><?php echo esc_html( number_format_i18n( $summary['total'] ) ); ?></strong> <?php esc_html_e( 'prayers recorded by you', 'intercessor' ); ?></li>
		<li><strong><?php echo esc_html( number_format_i18n( $active ) ); ?></strong> <?php esc_html_e( 'requests to pray for', 'intercessor' ); ?></li>
	</ul>

	<form class="intercessor-team__filters" method="get" action="<?php echo esc_url( $base_path ); ?>">
		<?php foreach ( $base_query as $ic_key => $ic_val ) : ?>
			<input type="hidden" name="<?php echo esc_attr( (string) $ic_key ); ?>" value="<?php echo esc_attr( (string) $ic_val ); ?>">
		<?php endforeach; ?>

		<label for="<?php echo esc_attr( $team_id . '-status' ); ?>"><?php esc_html_e( 'Show', 'intercessor' ); ?></label>
		<select id="<?php echo esc_attr( $team_id . '-status' ); ?>" name="ic_status">
			<option value=""><?php esc_html_e( 'All requests', 'intercessor' ); ?></option>
			<option value="approved" <?php selected( $status_filter, 'approved' ); ?>><?php esc_html_e( 'Shared on the Prayer Wall', 'intercessor' ); ?></option>
			<option value="private" <?php selected( $status_filter, 'private' ); ?>><?php esc_html_e( 'Prayer team only', 'intercessor' ); ?></option>
		</select>

		<?php if ( $categories_on ) : ?>
			<label for="<?php echo esc_attr( $team_id . '-category' ); ?>"><?php esc_html_e( 'Category', 'intercessor' ); ?></label>
			<select id="<?php echo esc_attr( $team_id . '-category' ); ?>" name="ic_cat">
				<option value=""><?php esc_html_e( 'All categories', 'intercessor' ); ?></option>
				<?php foreach ( \Intercessor\Util\Prayer_Categories::all() as $ic_slug => $ic_label ) : ?>
					<option value="<?php echo esc_attr( $ic_slug ); ?>" <?php selected( $category_filter, $ic_slug ); ?>><?php echo esc_html( $ic_label ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>

		<button type="submit" class="intercessor-btn"><?php esc_html_e( 'Filter', 'intercessor' ); ?></button>
	</form>

	<p class="intercessor-team__live screen-reader-text" role="status" aria-live="polite"></p>
	<noscript><p><?php esc_html_e( 'Enable JavaScript to record a prayer from this page.', 'intercessor' ); ?></p></noscript>

	<?php if ( empty( $items ) ) : ?>
		<p class="intercessor-team__empty"><?php esc_html_e( 'No requests match these filters.', 'intercessor' ); ?></p>
	<?php else : ?>
		<ul class="intercessor-team__list">
			<?php foreach ( $items as $ic_item ) : ?>
				<?php
				$ic_id       = (int) $ic_item->id;
				$ic_total    = $totals[ $ic_id ] ?? 0;
				$ic_mine     = $last_prayed[ $ic_id ] ?? '';
				$ic_today    = '' !== $ic_mine && $ic_mine >= $since_gmt;
				$ic_content  = trim( (string) $ic_item->content );
				$ic_words    = count( preg_split( '/\s+/u', $ic_content, -1, PREG_SPLIT_NO_EMPTY ) ?: array() );
				$ic_by       = $ic_item->is_anonymous()
					? __( '[Anonymous]', 'intercessor' )
					: ( $names[ (int) $ic_item->requester_id ] ?? '' );
				?>
				<li class="intercessor-team__item">
					<h3 class="intercessor-team__subject"><?php echo esc_html( '' !== (string) $ic_item->subject ? $ic_item->subject : __( '(no subject)', 'intercessor' ) ); ?></h3>

					<p class="intercessor-team__meta">
						<?php if ( $ic_item->is_private() ) : ?>
							<span class="intercessor-request-category"><?php esc_html_e( 'Prayer team only', 'intercessor' ); ?></span>
						<?php endif; ?>
						<?php if ( $categories_on && '' !== $ic_item->category ) : ?>
							<span class="intercessor-request-category"><?php echo esc_html( \Intercessor\Util\Prayer_Categories::label( $ic_item->category ) ); ?></span>
						<?php endif; ?>
						<?php if ( $ic_item->is_answered() ) : ?>
							<span class="intercessor-request-category"><?php esc_html_e( 'Answered', 'intercessor' ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $ic_by ) : ?>
							<span><?php echo esc_html( $ic_by ); ?></span>
						<?php endif; ?>
						<?php if ( $ic_item->date_created ) : ?>
							<span>
								<?php
								/* translators: %s: time since the request was made, e.g. "2 days" */
								echo esc_html( sprintf( __( '%s ago', 'intercessor' ), human_time_diff( (int) strtotime( $ic_item->date_created . ' UTC' ) ) ) );
								?>
							</span>
						<?php endif; ?>
					</p>

					<?php if ( '' !== $ic_content ) : ?>
						<?php if ( $ic_words > 100 ) : ?>
							<details class="intercessor-team__details">
								<summary><?php echo esc_html( wp_trim_words( $ic_content, 25, '…' ) ); ?> <span><?php esc_html_e( 'Read full request', 'intercessor' ); ?></span></summary>
								<?php echo wp_kses_post( wpautop( esc_html( $ic_content ) ) ); ?>
							</details>
						<?php else : ?>
							<div class="intercessor-team__content"><?php echo wp_kses_post( wpautop( esc_html( $ic_content ) ) ); ?></div>
						<?php endif; ?>
					<?php endif; ?>

					<p class="intercessor-team__actions">
						<button type="button" class="intercessor-btn intercessor-team-pray<?php echo $ic_today ? ' is-prayed' : ''; ?>" data-request-id="<?php echo esc_attr( (string) $ic_id ); ?>" disabled>
							<span class="intercessor-team-pray__label"><?php echo esc_html( $ic_today ? __( 'Pray again', 'intercessor' ) : __( 'I prayed for this', 'intercessor' ) ); ?></span>
						</button>
						<span class="intercessor-team__count">
							<?php
							/* translators: %s: number of prayers recorded */
							echo esc_html( sprintf( _n( 'Prayed for %s time', 'Prayed for %s times', $ic_total, 'intercessor' ), number_format_i18n( $ic_total ) ) );
							?>
						</span>
						<?php if ( $ic_today ) : ?>
							<span class="intercessor-team__you"><?php esc_html_e( 'You prayed today', 'intercessor' ); ?></span>
						<?php endif; ?>
					</p>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php if ( $max_page > 1 ) : ?>
			<nav class="intercessor-team__paging" aria-label="<?php esc_attr_e( 'Pages', 'intercessor' ); ?>">
				<?php if ( $paged > 1 ) : ?>
					<a href="<?php echo esc_url( $ic_page_url( $paged - 1 ) ); ?>"><?php esc_html_e( '‹ Newer', 'intercessor' ); ?></a>
				<?php endif; ?>
				<span>
					<?php
					/* translators: 1: current page, 2: total pages */
					echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'intercessor' ), $paged, $max_page ) );
					?>
				</span>
				<?php if ( $paged < $max_page ) : ?>
					<a href="<?php echo esc_url( $ic_page_url( $paged + 1 ) ); ?>"><?php esc_html_e( 'Older ›', 'intercessor' ); ?></a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php endif; ?>
</div>
