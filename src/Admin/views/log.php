<?php
/**
 * Log view.
 *
 * @package AutoBlog
 * @var array $args
 * @var array $result
 * @var array $feeds
 */

use AutoBlog\Logger;

defined( 'ABSPATH' ) || exit;

$autoblog_pages = (int) ceil( $result['total'] / $args['per_page'] );
?>
<div class="wrap autoblog">
	<h1><?php esc_html_e( 'Processing log', 'autoblog' ); ?></h1>

	<form method="get" class="autoblog-log-filters">
		<input type="hidden" name="page" value="autoblog-log">
		<select name="feed">
			<option value="0"><?php esc_html_e( 'All feeds', 'autoblog' ); ?></option>
			<?php foreach ( $feeds as $autoblog_feed ) : ?>
				<option value="<?php echo esc_attr( $autoblog_feed['feed_id'] ); ?>" <?php selected( $args['feed_id'], $autoblog_feed['feed_id'] ); ?>><?php echo esc_html( $autoblog_feed['meta']['title'] ? $autoblog_feed['meta']['title'] : $autoblog_feed['meta']['url'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="type">
			<option value=""><?php esc_html_e( 'All events', 'autoblog' ); ?></option>
			<option value="success" <?php selected( $args['type'], 'success' ); ?>><?php esc_html_e( 'Imported posts', 'autoblog' ); ?></option>
			<option value="error" <?php selected( $args['type'], 'error' ); ?>><?php esc_html_e( 'Errors', 'autoblog' ); ?></option>
		</select>
		<?php submit_button( __( 'Filter', 'autoblog' ), 'secondary', '', false ); ?>
	</form>

	<table class="wp-list-table widefat striped autoblog-log">
		<thead>
			<tr>
				<th style="width:150px"><?php esc_html_e( 'Date', 'autoblog' ); ?></th>
				<th style="width:200px"><?php esc_html_e( 'Feed', 'autoblog' ); ?></th>
				<th style="width:200px"><?php esc_html_e( 'Event', 'autoblog' ); ?></th>
				<th><?php esc_html_e( 'Details', 'autoblog' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( ! $result['rows'] ) : ?>
			<tr><td colspan="4"><?php esc_html_e( 'No entries.', 'autoblog' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $result['rows'] as $autoblog_row ) : ?>
			<?php
			$autoblog_type  = (int) $autoblog_row['log_type'];
			$autoblog_class = in_array( $autoblog_type, Logger::error_types(), true ) ? 'autoblog-error' : ( in_array( $autoblog_type, array( Logger::POST_INSERT_SUCCESS, Logger::POST_UPDATE_SUCCESS ), true ) ? 'autoblog-ok' : '' );
			$autoblog_info  = $autoblog_row['info'];
			?>
			<tr>
				<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' H:i:s', (int) $autoblog_row['log_at'] ) ); ?></td>
				<td><?php echo esc_html( $autoblog_row['feed_title'] ); ?></td>
				<td class="<?php echo esc_attr( $autoblog_class ); ?>"><?php echo esc_html( Logger::label( $autoblog_type ) ); ?></td>
				<td>
					<?php
					if ( is_array( $autoblog_info ) && ! empty( $autoblog_info['post_id'] ) && get_post( (int) $autoblog_info['post_id'] ) ) {
						printf( '<a href="%s">%s</a>', esc_url( get_edit_post_link( (int) $autoblog_info['post_id'] ) ), esc_html( isset( $autoblog_info['title'] ) ? $autoblog_info['title'] : '#' . $autoblog_info['post_id'] ) );
						if ( ! empty( $autoblog_info['message'] ) ) {
							echo ' — ' . esc_html( $autoblog_info['message'] );
						}
					} elseif ( in_array( $autoblog_type, array( Logger::FEED_SKIPPED_TOO_EARLY, Logger::FEED_SKIPPED_TOO_LATE ), true ) && is_numeric( $autoblog_info ) ) {
						echo esc_html( wp_date( get_option( 'date_format' ), (int) $autoblog_info ) );
					} else {
						echo esc_html( Logger::describe( $autoblog_info ) );
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $autoblog_pages > 1 ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $args['page'],
						'total'   => $autoblog_pages,
					)
				)
			);
			?>
		</div></div>
	<?php endif; ?>
</div>
