<?php
/**
 * Feed preview view.
 *
 * @package AutoBlog
 * @var array                 $feed
 * @var array                 $meta
 * @var object|WP_Error       $simplepie
 * @var object|null           $ai_item
 * @var array|WP_Error|null   $ai_result
 * @var array|null            $ai_source
 */

use AutoBlog\Importer;

defined( 'ABSPATH' ) || exit;

$autoblog_feed_id = $feed['feed_id'];
?>
<div class="wrap autoblog">
	<h1>
		<?php
		/* translators: %s: feed name */
		echo esc_html( sprintf( __( 'Preview: %s', 'autoblog' ), $meta['title'] ? $meta['title'] : $meta['url'] ) );
		?>
	</h1>
	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog' ) ); ?>">&larr; <?php esc_html_e( 'Back to feeds', 'autoblog' ); ?></a> |
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog-feed&feed=' . $autoblog_feed_id ) ); ?>"><?php esc_html_e( 'Edit feed', 'autoblog' ); ?></a>
	</p>

	<?php if ( isset( $ai_result ) && null !== $ai_result ) : ?>
		<div class="autoblog-card">
			<h2><?php esc_html_e( 'AI test result', 'autoblog' ); ?></h2>
			<?php if ( is_wp_error( $ai_result ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $ai_result->get_error_message() ); ?></p></div>
			<?php else : ?>
				<p class="description"><?php echo esc_html( $ai_result['provider'] . ' / ' . $ai_result['model'] ); ?> — <?php esc_html_e( 'nothing was saved.', 'autoblog' ); ?></p>
				<div class="autoblog-compare">
					<div>
						<h3><?php esc_html_e( 'Original', 'autoblog' ); ?></h3>
						<h4><?php echo esc_html( $ai_source['title'] ); ?></h4>
						<div class="autoblog-content"><?php echo wp_kses_post( $ai_source['content'] ); ?></div>
					</div>
					<div>
						<h3><?php esc_html_e( 'AI version', 'autoblog' ); ?></h3>
						<h4><?php echo esc_html( $ai_result['title'] ); ?></h4>
						<?php if ( $ai_result['excerpt'] ) : ?>
							<p><em><?php echo esc_html( $ai_result['excerpt'] ); ?></em></p>
						<?php endif; ?>
						<div class="autoblog-content"><?php echo wp_kses_post( $ai_result['content'] ); ?></div>
						<?php if ( $ai_result['tags'] ) : ?>
							<p><strong><?php esc_html_e( 'Tags:', 'autoblog' ); ?></strong> <?php echo esc_html( implode( ', ', $ai_result['tags'] ) ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( is_wp_error( $simplepie ) ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $simplepie->get_error_message() ); ?></p></div>
	<?php else : ?>
		<p>
			<?php
			/* translators: 1: feed title, 2: number of items */
			echo esc_html( sprintf( __( '%1$s — %2$d items in the feed.', 'autoblog' ), wp_strip_all_tags( (string) $simplepie->get_title() ), $simplepie->get_item_quantity() ) );
			?>
		</p>
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Item', 'autoblog' ); ?></th>
					<th style="width:140px"><?php esc_html_e( 'Date', 'autoblog' ); ?></th>
					<th style="width:160px"><?php esc_html_e( 'Status', 'autoblog' ); ?></th>
					<th style="width:160px"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $simplepie->get_items( 0, 20 ) as $autoblog_index => $autoblog_item ) : ?>
				<?php
				$autoblog_dup     = Importer::find_duplicate( $autoblog_item );
				$autoblog_lazy    = $autoblog_item instanceof \AutoBlog\Source\Item && $autoblog_item->is_lazy();
				$autoblog_matches = $autoblog_lazy ? null : Importer::matches_filters( $autoblog_item, $meta );
				$autoblog_ai_url  = wp_nonce_url( admin_url( 'admin.php?page=autoblog-preview&feed=' . $autoblog_feed_id . '&ai_item=' . $autoblog_index ), 'autoblog_ai_preview_' . $autoblog_feed_id );
				?>
				<tr>
					<td>
						<strong><a href="<?php echo esc_url( $autoblog_item->get_permalink() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( html_entity_decode( $autoblog_lazy ? $autoblog_item->get_list_title() : (string) $autoblog_item->get_title(), ENT_QUOTES, 'UTF-8' ) ); ?></a></strong>
						<?php if ( ! $autoblog_lazy ) : ?>
							<div class="description"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( (string) $autoblog_item->get_content() ), 30 ) ); ?></div>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( ! $autoblog_lazy && $autoblog_item->get_date( 'U' ) ? wp_date( get_option( 'date_format' ) . ' H:i', (int) $autoblog_item->get_date( 'U' ) ) : '—' ); ?></td>
					<td>
						<?php if ( $autoblog_dup ) : ?>
							<a href="<?php echo esc_url( get_edit_post_link( $autoblog_dup ) ); ?>"><?php esc_html_e( 'Already imported', 'autoblog' ); ?></a>
						<?php elseif ( null === $autoblog_matches ) : ?>
							<span class="autoblog-ok"><?php esc_html_e( 'New (filters are checked on import)', 'autoblog' ); ?></span>
						<?php elseif ( ! $autoblog_matches ) : ?>
							<span class="autoblog-muted"><?php esc_html_e( 'Filtered out', 'autoblog' ); ?></span>
						<?php else : ?>
							<span class="autoblog-ok"><?php esc_html_e( 'Will be imported', 'autoblog' ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $meta['ai_mode'] ) : ?>
							<a class="button button-small autoblog-ai-test" href="<?php echo esc_url( $autoblog_ai_url ); ?>"><?php esc_html_e( 'Test AI on this item', 'autoblog' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
