<?php
/**
 * Feed list view.
 *
 * @package AutoBlog
 * @var array $feeds
 * @var array $stats
 */

use AutoBlog\Admin\Admin;
use AutoBlog\AI\Provider;
use AutoBlog\AI\Rewriter;

defined( 'ABSPATH' ) || exit;

$autoblog_modes     = Rewriter::modes();
$autoblog_providers = Provider::providers();
$autoblog_cron_off  = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
?>
<div class="wrap autoblog">
	<h1 class="wp-heading-inline">AutoBlog</h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog-feed' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add feed', 'autoblog' ); ?></a>
	<hr class="wp-header-end">

	<div class="autoblog-stats">
		<div><strong><?php echo esc_html( number_format_i18n( $stats['imported'] ) ); ?></strong><span><?php esc_html_e( 'posts imported (7 days)', 'autoblog' ); ?></span></div>
		<div><strong><?php echo esc_html( number_format_i18n( $stats['ai'] ) ); ?></strong><span><?php esc_html_e( 'processed by AI', 'autoblog' ); ?></span></div>
		<div><strong><?php echo esc_html( number_format_i18n( $stats['duplicates'] ) ); ?></strong><span><?php esc_html_e( 'duplicates skipped', 'autoblog' ); ?></span></div>
		<div class="<?php echo $stats['errors'] ? 'has-errors' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $stats['errors'] ) ); ?></strong><span><a href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog-log&type=error' ) ); ?>"><?php esc_html_e( 'errors', 'autoblog' ); ?></a></span></div>
	</div>

	<?php if ( $autoblog_cron_off ) : ?>
		<div class="notice notice-info inline"><p>
			<?php esc_html_e( 'WP-Cron is disabled on this site (DISABLE_WP_CRON). Make sure a real cron job calls wp-cron.php, or use the AutoBlog cron URL shown in Settings.', 'autoblog' ); ?>
		</p></div>
	<?php endif; ?>

	<?php if ( ! $feeds ) : ?>
		<div class="autoblog-empty">
			<span class="dashicons dashicons-rss"></span>
			<h2><?php esc_html_e( 'No feeds yet', 'autoblog' ); ?></h2>
			<p><?php esc_html_e( 'Add an RSS or Atom feed and AutoBlog will turn its items into posts, optionally rewritten or translated by AI.', 'autoblog' ); ?></p>
			<a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog-feed' ) ); ?>"><?php esc_html_e( 'Add your first feed', 'autoblog' ); ?></a>
		</div>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped autoblog-feeds">
			<thead>
				<tr>
					<th class="column-primary"><?php esc_html_e( 'Feed', 'autoblog' ); ?></th>
					<th><?php esc_html_e( 'AI', 'autoblog' ); ?></th>
					<th><?php esc_html_e( 'Schedule', 'autoblog' ); ?></th>
					<th><?php esc_html_e( 'Last run', 'autoblog' ); ?></th>
					<th><?php esc_html_e( 'Next run', 'autoblog' ); ?></th>
					<th><?php esc_html_e( 'Posts', 'autoblog' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $feeds as $autoblog_feed ) :
				$autoblog_meta = $autoblog_feed['meta'];
				$autoblog_id   = $autoblog_feed['feed_id'];
				$autoblog_edit = admin_url( 'admin.php?page=autoblog-feed&feed=' . $autoblog_id );
				$autoblog_run  = wp_nonce_url( admin_url( 'admin-post.php?action=autoblog_run_feed&feed=' . $autoblog_id ), 'autoblog_run_feed_' . $autoblog_id );
				$autoblog_del  = wp_nonce_url( admin_url( 'admin-post.php?action=autoblog_delete_feed&feed=' . $autoblog_id ), 'autoblog_delete_feed_' . $autoblog_id );
				$autoblog_dup  = wp_nonce_url( admin_url( 'admin-post.php?action=autoblog_duplicate_feed&feed=' . $autoblog_id ), 'autoblog_duplicate_feed_' . $autoblog_id );
				$autoblog_prev = admin_url( 'admin.php?page=autoblog-preview&feed=' . $autoblog_id );
				$autoblog_log  = admin_url( 'admin.php?page=autoblog-log&feed=' . $autoblog_id );
				$autoblog_cnt  = (int) ( new WP_Query(
					array(
						'post_type'      => 'any',
						'post_status'    => 'any',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_key'       => 'original_feed_id', // phpcs:ignore WordPress.DB.SlowDBQuery
						'meta_value'     => $autoblog_id, // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				) )->found_posts;
				?>
				<tr>
					<td class="column-primary">
						<strong><a class="row-title" href="<?php echo esc_url( $autoblog_edit ); ?>"><?php echo esc_html( $autoblog_meta['title'] ? $autoblog_meta['title'] : __( '(no title)', 'autoblog' ) ); ?></a></strong>
						<?php $autoblog_badge = \AutoBlog\Sources::label( $autoblog_meta['source_resolved'] ); ?>
						<?php if ( $autoblog_badge ) : ?>
							<span class="autoblog-source-badge"><?php echo esc_html( $autoblog_badge ); ?></span>
						<?php endif; ?>
						<div class="autoblog-url"><?php echo esc_html( $autoblog_meta['url'] ); ?></div>
						<div class="row-actions">
							<span><a href="<?php echo esc_url( $autoblog_edit ); ?>"><?php esc_html_e( 'Edit', 'autoblog' ); ?></a> | </span>
							<span><a href="<?php echo esc_url( $autoblog_run ); ?>" class="autoblog-run"><?php esc_html_e( 'Run now', 'autoblog' ); ?></a> | </span>
							<span><a href="<?php echo esc_url( $autoblog_prev ); ?>"><?php esc_html_e( 'Preview / test AI', 'autoblog' ); ?></a> | </span>
							<span><a href="<?php echo esc_url( $autoblog_log ); ?>"><?php esc_html_e( 'Log', 'autoblog' ); ?></a> | </span>
							<span><a href="<?php echo esc_url( $autoblog_dup ); ?>"><?php esc_html_e( 'Duplicate', 'autoblog' ); ?></a> | </span>
							<span class="trash"><a href="<?php echo esc_url( $autoblog_del ); ?>" class="autoblog-delete"><?php esc_html_e( 'Delete', 'autoblog' ); ?></a></span>
						</div>
					</td>
					<td>
						<?php if ( $autoblog_meta['ai_mode'] ) : ?>
							<span class="autoblog-badge"><?php echo esc_html( $autoblog_modes[ $autoblog_meta['ai_mode'] ] ); ?></span>
							<div class="description">
								<?php
								$autoblog_pid = $autoblog_meta['ai_provider'] ? $autoblog_meta['ai_provider'] : AutoBlog\Settings::get( 'default_provider' );
								echo esc_html( isset( $autoblog_providers[ $autoblog_pid ] ) ? $autoblog_providers[ $autoblog_pid ]['label'] : $autoblog_pid );
								if ( in_array( $autoblog_meta['ai_mode'], array( 'translate', 'rewrite_translate' ), true ) ) {
									echo ' → ' . esc_html( $autoblog_meta['ai_language'] ? $autoblog_meta['ai_language'] : AutoBlog\Settings::get( 'default_language' ) );
								}
								?>
							</div>
						<?php else : ?>
							<span class="description">—</span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( Admin::interval_label( (int) $autoblog_meta['processfeed'] ) ); ?></td>
					<td><?php echo $autoblog_feed['lastupdated'] ? esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'autoblog' ), human_time_diff( $autoblog_feed['lastupdated'] ) ) ) : '—'; ?></td>
					<td>
						<?php
						if ( ! (int) $autoblog_meta['processfeed'] ) {
							echo '—';
						} elseif ( $autoblog_feed['nextcheck'] <= time() ) {
							esc_html_e( 'Pending', 'autoblog' );
						} else {
							/* translators: %s: time */
							echo esc_html( sprintf( __( 'in %s', 'autoblog' ), human_time_diff( $autoblog_feed['nextcheck'] ) ) );
						}
						?>
					</td>
					<td><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $autoblog_meta['posttype'] . '&autoblog_feed=' . $autoblog_id ) ); ?>"><?php echo esc_html( number_format_i18n( $autoblog_cnt ) ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
