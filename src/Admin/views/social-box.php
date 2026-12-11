<?php
/**
 * Facebook & Instagram box on the post editor.
 *
 * @package AutoBlog
 *
 * @var \WP_Post $post
 * @var array    $data
 * @var bool     $has
 * @var string   $generate
 */

use AutoBlog\Social\Social;

defined( 'ABSPATH' ) || exit;

$autoblog_states = array(
	'queued' => __( 'In the queue to be published', 'autoblog' ),
	'done'   => __( 'Published', 'autoblog' ),
	'error'  => __( 'Error', 'autoblog' ),
);
?>
<div class="autoblog-social">
	<?php wp_nonce_field( 'autoblog_social_box_' . $post->ID, 'autoblog_social_nonce' ); ?>

	<?php
	$autoblog_global = array_filter( Social::global_auto( $post->post_type ) );
	$autoblog_done   = false;
	foreach ( (array) $data['status'] as $autoblog_s ) {
		$autoblog_done = $autoblog_done || ( isset( $autoblog_s['state'] ) && 'done' === $autoblog_s['state'] );
	}
	?>
	<?php if ( $autoblog_global && ! $autoblog_done ) : ?>
		<p>
			<label><input type="checkbox" name="autoblog_social[skip]" value="1" <?php checked( (bool) get_post_meta( $post->ID, Social::SKIP, true ) ); ?>> <?php esc_html_e( 'Do not publish this post on the networks', 'autoblog' ); ?></label>
		</p>
	<?php endif; ?>
	<?php if ( ! empty( $data['needs_prepare'] ) ) : ?>
		<p><strong><?php esc_html_e( 'In the queue: the summary and the images are being created and the post will be published on the networks in a moment.', 'autoblog' ); ?></strong></p>
	<?php elseif ( ! $has ) : ?>
		<?php if ( $autoblog_global && 'publish' !== $post->post_status ) : ?>
			<p><?php echo esc_html( sprintf( /* translators: %s: networks */ __( 'This post will be published automatically on %s when you publish it.', 'autoblog' ), implode( ' / ', array_intersect_key( Social::labels(), $autoblog_global ) ) ) ); ?></p>
		<?php endif; ?>
		<p><?php esc_html_e( 'Create a Facebook and an Instagram version of this post: a short summary with hashtags and the featured image adapted to each network.', 'autoblog' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( $generate ); ?>"><?php esc_html_e( 'Generate social posts', 'autoblog' ); ?></a></p>
		<p class="description"><?php esc_html_e( 'Save the post first if you changed the title, text or featured image.', 'autoblog' ); ?></p>
	<?php else : ?>
		<?php if ( $data['note'] ) : ?>
			<p class="autoblog-social-note"><?php echo esc_html( $data['note'] ); ?></p>
		<?php endif; ?>
		<div class="autoblog-social-grid">
			<?php foreach ( Social::labels() as $autoblog_network => $autoblog_label ) : ?>
				<?php
				$autoblog_image  = isset( $data['images'][ $autoblog_network ]['url'] ) ? $data['images'][ $autoblog_network ]['url'] : '';
				$autoblog_status = isset( $data['status'][ $autoblog_network ] ) ? $data['status'][ $autoblog_network ] : array();
				$autoblog_state  = isset( $autoblog_status['state'] ) ? $autoblog_status['state'] : '';
				?>
				<div class="autoblog-social-col autoblog-social-<?php echo esc_attr( $autoblog_network ); ?>">
					<h4><?php echo esc_html( $autoblog_label ); ?>
						<?php if ( $autoblog_state ) : ?>
							<span class="autoblog-social-state is-<?php echo esc_attr( $autoblog_state ); ?>"><?php echo esc_html( $autoblog_states[ $autoblog_state ] ); ?></span>
						<?php endif; ?>
					</h4>
					<?php if ( $autoblog_image ) : ?>
						<a href="<?php echo esc_url( $autoblog_image ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $autoblog_image ); ?>" alt=""></a>
						<p><a href="<?php echo esc_url( $autoblog_image ); ?>" download><?php esc_html_e( 'Download image', 'autoblog' ); ?></a></p>
					<?php endif; ?>
					<textarea name="autoblog_social[<?php echo esc_attr( $autoblog_network ); ?>]" rows="9" class="widefat"><?php echo esc_textarea( $data[ $autoblog_network ] ); ?></textarea>
					<p class="description"><?php esc_html_e( '{link} is replaced by the post address.', 'autoblog' ); ?></p>

					<?php if ( 'done' === $autoblog_state && ! empty( $autoblog_status['url'] ) ) : ?>
						<p><a href="<?php echo esc_url( $autoblog_status['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the published post', 'autoblog' ); ?></a></p>
					<?php elseif ( ! empty( $autoblog_status['message'] ) ) : ?>
						<p class="autoblog-social-error"><?php echo esc_html( $autoblog_status['message'] ); ?></p>
					<?php endif; ?>

					<p>
						<label><input type="checkbox" name="autoblog_social[auto_<?php echo esc_attr( $autoblog_network ); ?>]" value="1" <?php checked( ! empty( $data['auto'][ $autoblog_network ] ) ); ?>>
						<?php esc_html_e( 'Publish automatically when the post is published', 'autoblog' ); ?></label>
					</p>
					<p class="autoblog-social-actions">
						<button type="button" class="button autoblog-social-copy"><?php esc_html_e( 'Copy text', 'autoblog' ); ?></button>
						<?php if ( Social::connected( $autoblog_network ) ) : ?>
							<button type="button" class="button button-primary autoblog-social-publish"
								data-network="<?php echo esc_attr( $autoblog_network ); ?>"
								data-post="<?php echo esc_attr( $post->ID ); ?>"
								data-nonce="<?php echo esc_attr( wp_create_nonce( 'autoblog_social_publish_' . $post->ID ) ); ?>"
								data-confirm="<?php echo esc_attr( 'done' === $autoblog_state ? __( 'This was already published. Publish again?', 'autoblog' ) : '' ); ?>">
								<?php
								/* translators: %s: network */
								echo esc_html( sprintf( __( 'Publish on %s now', 'autoblog' ), $autoblog_label ) );
								?>
							</button>
						<?php else : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog-settings#autoblog-social' ) ); ?>"><?php esc_html_e( 'Connect to publish automatically', 'autoblog' ); ?></a>
						<?php endif; ?>
					</p>
				</div>
			<?php endforeach; ?>
		</div>
		<p>
			<a class="button" href="<?php echo esc_url( $generate ); ?>"><?php esc_html_e( 'Generate again', 'autoblog' ); ?></a>
			<span class="description"><?php echo esc_html( 'template' === $data['source'] ? __( 'Texts made from the excerpt (no AI key).', 'autoblog' ) : __( 'Texts written by AI.', 'autoblog' ) ); ?></span>
		</p>
	<?php endif; ?>
</div>
