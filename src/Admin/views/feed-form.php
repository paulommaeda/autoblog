<?php
/**
 * Feed form view.
 *
 * @package AutoBlog
 * @var array      $meta
 * @var array|null $feed
 * @var int        $feed_id
 */

use AutoBlog\Admin\Admin;
use AutoBlog\AI\Provider;
use AutoBlog\AI\Rewriter;
use AutoBlog\Images;
use AutoBlog\Settings;

defined( 'ABSPATH' ) || exit;

$autoblog_name = static function ( $key ) {
	return 'abtble[' . $key . ']';
};
$autoblog_date = static function ( $timestamp ) {
	return $timestamp ? wp_date( 'Y-m-d', (int) $timestamp ) : '';
};
$autoblog_providers = Provider::providers();
$autoblog_default   = Settings::get( 'default_provider' );
$autoblog_intervals = Admin::intervals();
if ( ! isset( $autoblog_intervals[ (int) $meta['processfeed'] ] ) ) {
	$autoblog_intervals[ (int) $meta['processfeed'] ] = Admin::interval_label( (int) $meta['processfeed'] );
	ksort( $autoblog_intervals );
}
$autoblog_users = get_users(
	array(
		'capability' => array( 'edit_posts' ),
		'fields'     => array( 'ID', 'display_name' ),
		'orderby'    => 'display_name',
	)
);
$autoblog_languages = array( 'Português (Brasil)', 'Português (Portugal)', 'English', 'Español', 'Français', 'Deutsch', 'Italiano', '日本語', '中文 (简体)' );
?>
<div class="wrap autoblog">
	<h1><?php echo $feed ? esc_html__( 'Edit feed', 'autoblog' ) : esc_html__( 'Add feed', 'autoblog' ); ?></h1>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="autoblog-form">
		<input type="hidden" name="action" value="autoblog_save_feed">
		<input type="hidden" name="feed_id" value="<?php echo esc_attr( $feed_id ); ?>">
		<?php wp_nonce_field( 'autoblog_save_feed' ); ?>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-rss"></span> <?php esc_html_e( 'Source', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ab-title"><?php esc_html_e( 'Name', 'autoblog' ); ?></label></th>
					<td><input type="text" id="ab-title" class="regular-text" name="<?php echo esc_attr( $autoblog_name( 'title' ) ); ?>" value="<?php echo esc_attr( $meta['title'] ); ?>" placeholder="<?php esc_attr_e( 'Filled in from the site name if left empty', 'autoblog' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-url"><?php esc_html_e( 'Feed or site URL', 'autoblog' ); ?></label></th>
					<td>
						<input type="url" id="ab-url" class="large-text" name="<?php echo esc_attr( $autoblog_name( 'url' ) ); ?>" value="<?php echo esc_attr( $meta['url'] ); ?>" placeholder="https://example.com/blog/" required>
						<p class="description"><?php esc_html_e( 'Paste the address of an RSS feed, or simply of the blog (home page, post list or category page). AutoBlog finds the hidden feed, uses the WordPress API when the site runs WordPress, or reads the article links of the page.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-source-type"><?php esc_html_e( 'How to read the posts', 'autoblog' ); ?></label></th>
					<td>
						<select id="ab-source-type" name="<?php echo esc_attr( $autoblog_name( 'source_type' ) ); ?>">
							<?php foreach ( \AutoBlog\Sources::types() as $autoblog_type => $autoblog_label ) : ?>
								<option value="<?php echo esc_attr( $autoblog_type ); ?>" <?php selected( $meta['source_type'], $autoblog_type ); ?>><?php echo esc_html( $autoblog_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button autoblog-detect"><?php esc_html_e( 'Find posts', 'autoblog' ); ?></button>
						<div class="autoblog-detect-result">
							<?php if ( ! empty( $meta['source_resolved'] ) && is_array( $meta['source_resolved'] ) ) : ?>
								<p class="description">
									<?php
									/* translators: 1: source type, 2: URL */
									echo esc_html( sprintf( __( 'In use: %1$s — %2$s', 'autoblog' ), \AutoBlog\Sources::label( $meta['source_resolved'] ), $meta['source_resolved']['url'] ) );
									?>
								</p>
							<?php endif; ?>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Full article', 'autoblog' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'fullcontent' ) ); ?>" value="1" <?php checked( $meta['fullcontent'] ); ?>> <?php esc_html_e( 'Fetch the full article from the original page when the feed only has a summary', 'autoblog' ); ?></label>
						<p class="description"><?php esc_html_e( 'Not needed for WordPress sites and blog pages: they always bring the full article.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'SSL', 'autoblog' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'forcessl' ) ); ?>" value="yes" <?php checked( 'no' !== $meta['forcessl'] ); ?>> <?php esc_html_e( 'Verify the SSL certificate of the feed (uncheck only for sites with broken certificates)', 'autoblog' ); ?></label>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card autoblog-ai">
			<h2><span class="dashicons dashicons-superhero-alt"></span> <?php esc_html_e( 'Artificial intelligence', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ab-ai-mode"><?php esc_html_e( 'Mode', 'autoblog' ); ?></label></th>
					<td>
						<select id="ab-ai-mode" name="<?php echo esc_attr( $autoblog_name( 'ai_mode' ) ); ?>">
							<?php foreach ( Rewriter::modes() as $autoblog_value => $autoblog_label ) : ?>
								<option value="<?php echo esc_attr( $autoblog_value ); ?>" <?php selected( $meta['ai_mode'], $autoblog_value ); ?>><?php echo esc_html( $autoblog_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr class="autoblog-ai-option">
					<th scope="row"><label for="ab-ai-provider"><?php esc_html_e( 'Provider', 'autoblog' ); ?></label></th>
					<td>
						<select id="ab-ai-provider" name="<?php echo esc_attr( $autoblog_name( 'ai_provider' ) ); ?>">
							<option value=""><?php echo esc_html( sprintf( /* translators: %s: provider */ __( 'Default (%s)', 'autoblog' ), isset( $autoblog_providers[ $autoblog_default ] ) ? $autoblog_providers[ $autoblog_default ]['label'] : $autoblog_default ) ); ?></option>
							<?php foreach ( $autoblog_providers as $autoblog_value => $autoblog_provider ) : ?>
								<option value="<?php echo esc_attr( $autoblog_value ); ?>" <?php selected( $meta['ai_provider'], $autoblog_value ); ?>>
									<?php echo esc_html( $autoblog_provider['label'] ); ?><?php echo Settings::api_key( $autoblog_value ) ? '' : ' — ' . esc_html__( 'no API key', 'autoblog' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<input type="text" class="regular-text" name="<?php echo esc_attr( $autoblog_name( 'ai_model' ) ); ?>" value="<?php echo esc_attr( $meta['ai_model'] ); ?>" placeholder="<?php esc_attr_e( 'Model (empty = default from Settings)', 'autoblog' ); ?>">
						<p class="description"><?php printf( wp_kses_post( /* translators: %s: settings URL */ __( 'API keys and default models are configured in <a href="%s">Settings</a>.', 'autoblog' ) ), esc_url( admin_url( 'admin.php?page=autoblog-settings' ) ) ); ?></p>
					</td>
				</tr>
				<tr class="autoblog-ai-option autoblog-ai-language">
					<th scope="row"><label for="ab-ai-language"><?php esc_html_e( 'Target language', 'autoblog' ); ?></label></th>
					<td>
						<input type="text" id="ab-ai-language" list="ab-languages" class="regular-text" name="<?php echo esc_attr( $autoblog_name( 'ai_language' ) ); ?>" value="<?php echo esc_attr( $meta['ai_language'] ); ?>" placeholder="<?php echo esc_attr( Settings::get( 'default_language' ) ); ?>">
						<datalist id="ab-languages">
							<?php foreach ( $autoblog_languages as $autoblog_language ) : ?>
								<option value="<?php echo esc_attr( $autoblog_language ); ?>"></option>
							<?php endforeach; ?>
						</datalist>
					</td>
				</tr>
				<tr class="autoblog-ai-option">
					<th scope="row"><?php esc_html_e( 'Generate', 'autoblog' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'ai_title' ) ); ?>" value="1" <?php checked( $meta['ai_title'] ); ?>> <?php esc_html_e( 'New title', 'autoblog' ); ?></label><br>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'ai_excerpt' ) ); ?>" value="1" <?php checked( $meta['ai_excerpt'] ); ?>> <?php esc_html_e( 'Excerpt / meta description', 'autoblog' ); ?></label><br>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'ai_tags' ) ); ?>" value="1" <?php checked( $meta['ai_tags'] ); ?>> <?php esc_html_e( 'Tags', 'autoblog' ); ?></label>
					</td>
				</tr>
				<tr class="autoblog-ai-option">
					<th scope="row"><label for="ab-ai-instructions"><?php esc_html_e( 'Extra instructions', 'autoblog' ); ?></label></th>
					<td>
						<textarea id="ab-ai-instructions" class="large-text" rows="4" name="<?php echo esc_attr( $autoblog_name( 'ai_instructions' ) ); ?>" placeholder="<?php esc_attr_e( 'E.g.: Informal tone, short paragraphs, write for beginners, end with a short conclusion.', 'autoblog' ); ?>"><?php echo esc_textarea( $meta['ai_instructions'] ); ?></textarea>
					</td>
				</tr>
				<tr class="autoblog-ai-option">
					<th scope="row"><label for="ab-ai-failure"><?php esc_html_e( 'If the AI fails', 'autoblog' ); ?></label></th>
					<td>
						<select id="ab-ai-failure" name="<?php echo esc_attr( $autoblog_name( 'ai_on_failure' ) ); ?>">
							<option value="skip" <?php selected( $meta['ai_on_failure'], 'skip' ); ?>><?php esc_html_e( 'Skip the item and retry on the next run', 'autoblog' ); ?></option>
							<option value="draft" <?php selected( $meta['ai_on_failure'], 'draft' ); ?>><?php esc_html_e( 'Import the original as a draft', 'autoblog' ); ?></option>
							<option value="original" <?php selected( $meta['ai_on_failure'], 'original' ); ?>><?php esc_html_e( 'Import the original with the normal status', 'autoblog' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-share"></span> <?php esc_html_e( 'Social networks', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Facebook & Instagram', 'autoblog' ); ?></th>
					<td>
						<label><input type="checkbox" id="ab-social" name="<?php echo esc_attr( $autoblog_name( 'social' ) ); ?>" value="1" <?php checked( $meta['social'] ); ?>> <?php esc_html_e( 'Create a Facebook and an Instagram post for each imported post (summary, hashtags and adapted image)', 'autoblog' ); ?></label>
						<div class="autoblog-social-option">
							<?php foreach ( \AutoBlog\Social\Social::labels() as $autoblog_network => $autoblog_label ) : ?>
								<p>
									<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'social_' . $autoblog_network ) ); ?>" value="1" <?php checked( $meta[ 'social_' . $autoblog_network ] ); ?>>
									<?php
									/* translators: %s: network */
									echo esc_html( sprintf( __( 'Publish automatically on %s when the post is published', 'autoblog' ), $autoblog_label ) );
									?>
									</label>
									<?php if ( ! \AutoBlog\Social\Social::connected( $autoblog_network ) ) : ?>
										— <a href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog-settings#autoblog-social' ) ); ?>"><?php esc_html_e( 'not connected yet', 'autoblog' ); ?></a>
									<?php endif; ?>
								</p>
							<?php endforeach; ?>
							<p><textarea class="large-text" rows="2" name="<?php echo esc_attr( $autoblog_name( 'social_instructions' ) ); ?>" placeholder="<?php esc_attr_e( 'Extra instructions for the social summaries of this feed (optional)', 'autoblog' ); ?>"><?php echo esc_textarea( $meta['social_instructions'] ); ?></textarea></p>
							<p class="description"><?php esc_html_e( 'Without automatic publishing, the texts and images are ready in the "Facebook & Instagram" box of each post, to copy and download. Posts imported as drafts are published on the networks when you publish them on the site.', 'autoblog' ); ?></p>
						</div>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-admin-post"></span> <?php esc_html_e( 'Publishing', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Post type / status', 'autoblog' ); ?></th>
					<td>
						<select name="<?php echo esc_attr( $autoblog_name( 'posttype' ) ); ?>">
							<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $autoblog_type ) : ?>
								<?php
								if ( 'attachment' === $autoblog_type->name ) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr( $autoblog_type->name ); ?>" <?php selected( $meta['posttype'], $autoblog_type->name ); ?>><?php echo esc_html( $autoblog_type->labels->singular_name ); ?></option>
							<?php endforeach; ?>
						</select>
						<select name="<?php echo esc_attr( $autoblog_name( 'poststatus' ) ); ?>">
							<?php
							foreach ( array(
								'publish' => __( 'Published', 'autoblog' ),
								'draft'   => __( 'Draft', 'autoblog' ),
								'pending' => __( 'Pending review', 'autoblog' ),
								'private' => __( 'Private', 'autoblog' ),
							) as $autoblog_value => $autoblog_label ) :
								?>
								<option value="<?php echo esc_attr( $autoblog_value ); ?>" <?php selected( $meta['poststatus'], $autoblog_value ); ?>><?php echo esc_html( $autoblog_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Author', 'autoblog' ); ?></th>
					<td>
						<select name="<?php echo esc_attr( $autoblog_name( 'author' ) ); ?>">
							<option value="0"><?php esc_html_e( 'Feed author (if a matching user exists)', 'autoblog' ); ?></option>
							<?php foreach ( $autoblog_users as $autoblog_user ) : ?>
								<option value="<?php echo esc_attr( $autoblog_user->ID ); ?>" <?php selected( (int) $meta['author'], (int) $autoblog_user->ID ); ?>><?php echo esc_html( $autoblog_user->display_name ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php esc_html_e( 'otherwise', 'autoblog' ); ?>
						<select name="<?php echo esc_attr( $autoblog_name( 'altauthor' ) ); ?>">
							<?php foreach ( $autoblog_users as $autoblog_user ) : ?>
								<option value="<?php echo esc_attr( $autoblog_user->ID ); ?>" <?php selected( (int) $meta['altauthor'], (int) $autoblog_user->ID ); ?>><?php echo esc_html( $autoblog_user->display_name ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Category', 'autoblog' ); ?></th>
					<td>
						<?php
						wp_dropdown_categories(
							array(
								'name'             => $autoblog_name( 'category' ),
								'selected'         => (int) $meta['category'],
								'show_option_none' => __( '— None —', 'autoblog' ),
								'option_none_value' => -1,
								'hide_empty'       => false,
								'hierarchical'     => true,
							)
						);
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-tags"><?php esc_html_e( 'Tags', 'autoblog' ); ?></label></th>
					<td><input type="text" id="ab-tags" class="regular-text" name="<?php echo esc_attr( $autoblog_name( 'tag' ) ); ?>" value="<?php echo esc_attr( $meta['tag'] ); ?>" placeholder="<?php esc_attr_e( 'Comma separated', 'autoblog' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Feed categories', 'autoblog' ); ?></th>
					<td>
						<?php esc_html_e( 'Use the categories of the feed items as', 'autoblog' ); ?>
						<select name="<?php echo esc_attr( $autoblog_name( 'feedcatsare' ) ); ?>">
							<option value=""><?php esc_html_e( '(ignore them)', 'autoblog' ); ?></option>
							<?php foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $autoblog_tax ) : ?>
								<option value="<?php echo esc_attr( $autoblog_tax->name ); ?>" <?php selected( 'tag' === $meta['feedcatsare'] ? 'post_tag' : $meta['feedcatsare'], $autoblog_tax->name ); ?>><?php echo esc_html( $autoblog_tax->labels->name ); ?></option>
							<?php endforeach; ?>
						</select><br>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'originalcategories' ) ); ?>" value="1" <?php checked( $meta['originalcategories'] ); ?>> <?php esc_html_e( 'Create the terms that do not exist yet', 'autoblog' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Post date', 'autoblog' ); ?></th>
					<td>
						<label><input type="radio" name="<?php echo esc_attr( $autoblog_name( 'postdate' ) ); ?>" value="existing" <?php checked( $meta['postdate'], 'existing' ); ?>> <?php esc_html_e( 'Original date of the item', 'autoblog' ); ?></label>
						&nbsp; <label><input type="radio" name="<?php echo esc_attr( $autoblog_name( 'postdate' ) ); ?>" value="current" <?php checked( $meta['postdate'], 'current' ); ?>> <?php esc_html_e( 'Import date', 'autoblog' ); ?></label>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-media-text"></span> <?php esc_html_e( 'Content', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Text', 'autoblog' ); ?></th>
					<td>
						<label><input type="radio" name="<?php echo esc_attr( $autoblog_name( 'useexcerpt' ) ); ?>" value="1" <?php checked( (string) $meta['useexcerpt'], '1' ); ?>> <?php esc_html_e( 'Full text', 'autoblog' ); ?></label><br>
						<label><input type="radio" name="<?php echo esc_attr( $autoblog_name( 'useexcerpt' ) ); ?>" value="2" <?php checked( (string) $meta['useexcerpt'], '2' ); ?>> <?php esc_html_e( 'Only the first', 'autoblog' ); ?></label>
						<input type="number" min="1" class="small-text" name="<?php echo esc_attr( $autoblog_name( 'excerptnumber' ) ); ?>" value="<?php echo esc_attr( $meta['excerptnumber'] ? $meta['excerptnumber'] : 50 ); ?>">
						<select name="<?php echo esc_attr( $autoblog_name( 'excerptnumberof' ) ); ?>">
							<option value="words" <?php selected( $meta['excerptnumberof'], 'words' ); ?>><?php esc_html_e( 'words', 'autoblog' ); ?></option>
							<option value="sentences" <?php selected( $meta['excerptnumberof'], 'sentences' ); ?>><?php esc_html_e( 'sentences', 'autoblog' ); ?></option>
							<option value="paragraphs" <?php selected( $meta['excerptnumberof'], 'paragraphs' ); ?>><?php esc_html_e( 'paragraphs', 'autoblog' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-source"><?php esc_html_e( 'Source link', 'autoblog' ); ?></label></th>
					<td>
						<input type="text" id="ab-source" class="large-text" name="<?php echo esc_attr( $autoblog_name( 'source' ) ); ?>" value="<?php echo esc_attr( $meta['source'] ); ?>" placeholder="<?php esc_attr_e( 'Source: %FEEDTITLE%', 'autoblog' ); ?>">
						<p class="description"><?php esc_html_e( 'Text of the link to the original article added at the end of the post. Placeholders: %ORIGINALTITLE%, %FEEDTITLE%, %POSTURL%, %FEEDURL%. Leave empty for no link.', 'autoblog' ); ?></p>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'nofollow' ) ); ?>" value="1" <?php checked( $meta['nofollow'] ); ?>> nofollow</label>
						&nbsp; <label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'newwindow' ) ); ?>" value="1" <?php checked( $meta['newwindow'] ); ?>> <?php esc_html_e( 'Open in a new tab', 'autoblog' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'SEO', 'autoblog' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'canonical' ) ); ?>" value="1" <?php checked( $meta['canonical'] ); ?>> <?php esc_html_e( 'Point the canonical URL to the original article', 'autoblog' ); ?></label>
						<p class="description"><?php esc_html_e( 'Recommended when the content is not rewritten, to avoid duplicate-content penalties.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Updates', 'autoblog' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'overridedups' ) ); ?>" value="1" <?php checked( $meta['overridedups'] ); ?>> <?php esc_html_e( 'Update posts already imported when the original item changes', 'autoblog' ); ?></label>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-format-image"></span> <?php esc_html_e( 'Images', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ab-featured"><?php esc_html_e( 'Featured image', 'autoblog' ); ?></label></th>
					<td>
						<select id="ab-featured" name="<?php echo esc_attr( $autoblog_name( 'featuredimage' ) ); ?>">
							<?php foreach ( Images::sources() as $autoblog_value => $autoblog_label ) : ?>
								<option value="<?php echo esc_attr( $autoblog_value ); ?>" <?php selected( $meta['featuredimage'], $autoblog_value ); ?>><?php echo esc_html( $autoblog_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Images in the text', 'autoblog' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'cacheimages' ) ); ?>" value="1" <?php checked( $meta['cacheimages'] ); ?>> <?php esc_html_e( 'Download them to the media library (no hotlinking)', 'autoblog' ); ?></label><br>
						<label><input type="checkbox" name="<?php echo esc_attr( $autoblog_name( 'stripimages' ) ); ?>" value="1" <?php checked( $meta['stripimages'] ); ?>> <?php esc_html_e( 'Remove them from the text', 'autoblog' ); ?></label>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-filter"></span> <?php esc_html_e( 'Filters', 'autoblog' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Only import items that match. Separate words with commas. Leave empty to import everything.', 'autoblog' ); ?></p>
			<table class="form-table" role="presentation">
				<?php
				$autoblog_filters = array(
					'allwords'  => __( 'All of these words', 'autoblog' ),
					'anywords'  => __( 'Any of these words', 'autoblog' ),
					'phrase'    => __( 'This exact phrase', 'autoblog' ),
					'nonewords' => __( 'None of these words', 'autoblog' ),
					'anytags'   => __( 'Any of these feed categories', 'autoblog' ),
					'regex'     => __( 'Regular expression', 'autoblog' ),
				);
				foreach ( $autoblog_filters as $autoblog_key => $autoblog_label ) :
					?>
					<tr>
						<th scope="row"><label for="ab-<?php echo esc_attr( $autoblog_key ); ?>"><?php echo esc_html( $autoblog_label ); ?></label></th>
						<td><input type="text" id="ab-<?php echo esc_attr( $autoblog_key ); ?>" class="regular-text" name="<?php echo esc_attr( $autoblog_name( $autoblog_key ) ); ?>" value="<?php echo esc_attr( $meta[ $autoblog_key ] ); ?>" <?php echo 'regex' === $autoblog_key ? 'placeholder="/(wordpress|php)/i"' : ''; ?>></td>
					</tr>
				<?php endforeach; ?>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-clock"></span> <?php esc_html_e( 'Schedule', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ab-interval"><?php esc_html_e( 'Check the feed', 'autoblog' ); ?></label></th>
					<td>
						<select id="ab-interval" name="<?php echo esc_attr( $autoblog_name( 'processfeed' ) ); ?>">
							<?php foreach ( $autoblog_intervals as $autoblog_value => $autoblog_label ) : ?>
								<option value="<?php echo esc_attr( $autoblog_value ); ?>" <?php selected( (int) $meta['processfeed'], (int) $autoblog_value ); ?>><?php echo esc_html( $autoblog_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-max"><?php esc_html_e( 'Items to check', 'autoblog' ); ?></label></th>
					<td>
						<input type="number" min="0" id="ab-max" class="small-text" name="<?php echo esc_attr( $autoblog_name( 'poststoimport' ) ); ?>" value="<?php echo esc_attr( $meta['poststoimport'] ); ?>">
						<p class="description"><?php esc_html_e( 'How many of the newest feed items are considered on each run (0 = all).', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Active period', 'autoblog' ); ?></th>
					<td>
						<label><?php esc_html_e( 'From', 'autoblog' ); ?> <input type="date" name="<?php echo esc_attr( $autoblog_name( 'startfrom' ) ); ?>" value="<?php echo esc_attr( $autoblog_date( $meta['startfrom'] ) ); ?>"></label>
						<label><?php esc_html_e( 'until', 'autoblog' ); ?> <input type="date" name="<?php echo esc_attr( $autoblog_name( 'endon' ) ); ?>" value="<?php echo esc_attr( $autoblog_date( $meta['endon'] ) ); ?>"></label>
						<p class="description"><?php esc_html_e( 'Optional.', 'autoblog' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<p class="submit">
			<?php submit_button( __( 'Save feed', 'autoblog' ), 'primary', 'save', false ); ?>
			<?php submit_button( __( 'Save and run now', 'autoblog' ), 'secondary', 'save_and_run', false ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=autoblog' ) ); ?>" class="button-link"><?php esc_html_e( 'Cancel', 'autoblog' ); ?></a>
		</p>
	</form>
</div>
