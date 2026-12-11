<?php
/**
 * Settings view.
 *
 * @package AutoBlog
 * @var array      $settings
 * @var array      $providers
 * @var array|null $release
 */

use AutoBlog\Admin\Admin;
use AutoBlog\Settings;

defined( 'ABSPATH' ) || exit;

$autoblog_links = array(
	'openai'    => 'https://platform.openai.com/api-keys',
	'anthropic' => 'https://console.anthropic.com/settings/keys',
	'gemini'    => 'https://aistudio.google.com/apikey',
);
$autoblog_hints = array(
	'openai'    => 'gpt-5.4-mini',
	'anthropic' => 'claude-opus-5-5, claude-sonnet-5-5, claude-haiku-5-5',
	'gemini'    => 'gemini-3.5-flash',
);
$autoblog_has_update = $release && version_compare( $release['version'], AUTOBLOG_VERSION, '>' );
?>
<div class="wrap autoblog">
	<h1><?php esc_html_e( 'AutoBlog settings', 'autoblog' ); ?></h1>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="autoblog-form" autocomplete="off">
		<input type="hidden" name="action" value="autoblog_save_settings">
		<?php wp_nonce_field( 'autoblog_save_settings' ); ?>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-superhero-alt"></span> <?php esc_html_e( 'AI providers', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ab-default-provider"><?php esc_html_e( 'Default provider', 'autoblog' ); ?></label></th>
					<td>
						<select id="ab-default-provider" name="autoblog[default_provider]">
							<?php foreach ( $providers as $autoblog_id => $autoblog_provider ) : ?>
								<option value="<?php echo esc_attr( $autoblog_id ); ?>" <?php selected( $settings['default_provider'], $autoblog_id ); ?>><?php echo esc_html( $autoblog_provider['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Used by feeds that do not choose a provider.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<?php foreach ( $providers as $autoblog_id => $autoblog_provider ) : ?>
					<?php
					if ( ! isset( $autoblog_links[ $autoblog_id ] ) ) {
						continue;
					}
					$autoblog_key_set   = '' !== Settings::api_key( $autoblog_id );
					$autoblog_constant  = Settings::key_from_constant( $autoblog_id );
					$autoblog_stored    = (string) $settings[ $autoblog_id . '_key' ];
					?>
					<tr class="autoblog-provider-row">
						<th scope="row"><?php echo esc_html( $autoblog_provider['label'] ); ?></th>
						<td>
							<p>
								<label>
									<?php esc_html_e( 'API key', 'autoblog' ); ?><br>
									<?php if ( $autoblog_constant ) : ?>
										<code><?php echo esc_html( 'AUTOBLOG_' . strtoupper( $autoblog_id ) . '_API_KEY' ); ?></code> — <?php esc_html_e( 'defined in wp-config.php', 'autoblog' ); ?>
									<?php else : ?>
										<input type="password" class="regular-text" name="autoblog[<?php echo esc_attr( $autoblog_id ); ?>_key]" value="" placeholder="<?php echo $autoblog_stored ? esc_attr( '••••••••' . substr( $autoblog_stored, -4 ) ) : esc_attr__( 'Paste the key', 'autoblog' ); ?>">
										<a href="<?php echo esc_url( $autoblog_links[ $autoblog_id ] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get a key', 'autoblog' ); ?></a>
										<?php if ( $autoblog_stored ) : ?>
											<br><label><input type="checkbox" name="autoblog[remove_<?php echo esc_attr( $autoblog_id ); ?>_key]" value="1"> <?php esc_html_e( 'Remove the saved key', 'autoblog' ); ?></label>
										<?php endif; ?>
									<?php endif; ?>
								</label>
							</p>
							<p>
								<label>
									<?php esc_html_e( 'Default model', 'autoblog' ); ?><br>
									<input type="text" class="regular-text autoblog-model" list="ab-models-<?php echo esc_attr( $autoblog_id ); ?>" name="autoblog[<?php echo esc_attr( $autoblog_id ); ?>_model]" value="<?php echo esc_attr( $settings[ $autoblog_id . '_model' ] ); ?>">
									<datalist id="ab-models-<?php echo esc_attr( $autoblog_id ); ?>"></datalist>
								</label>
								<button type="button" class="button autoblog-load-models" data-provider="<?php echo esc_attr( $autoblog_id ); ?>" <?php disabled( ! $autoblog_key_set ); ?>><?php esc_html_e( 'Test key and list models', 'autoblog' ); ?></button>
								<span class="autoblog-models-status"></span>
							</p>
							<p class="description">
								<?php
								/* translators: %s: example model ids */
								echo esc_html( sprintf( __( 'E.g.: %s. Save the key first, then use the button to see every model available to it.', 'autoblog' ), $autoblog_hints[ $autoblog_id ] ) );
								?>
							</p>
							<?php if ( 'anthropic' === $autoblog_id ) : ?>
								<p>
									<label>
										<?php esc_html_e( 'Effort', 'autoblog' ); ?>
										<select name="autoblog[anthropic_effort]">
											<?php foreach ( array( 'low', 'medium', 'high', 'xhigh', 'max' ) as $autoblog_effort ) : ?>
												<option value="<?php echo esc_attr( $autoblog_effort ); ?>" <?php selected( $settings['anthropic_effort'], $autoblog_effort ); ?>><?php echo esc_html( $autoblog_effort ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
									<span class="description"><?php esc_html_e( 'Higher effort = more careful text, slower and more expensive. "medium" is a good balance for articles.', 'autoblog' ); ?></span>
								</p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="ab-language"><?php esc_html_e( 'Default language', 'autoblog' ); ?></label></th>
					<td>
						<input type="text" id="ab-language" class="regular-text" name="autoblog[default_language]" value="<?php echo esc_attr( $settings['default_language'] ); ?>">
						<p class="description"><?php esc_html_e( 'Target language of translations when the feed does not set one.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Limits', 'autoblog' ); ?></th>
					<td>
						<label><?php esc_html_e( 'Request timeout (seconds)', 'autoblog' ); ?> <input type="number" min="30" class="small-text" name="autoblog[ai_timeout]" value="<?php echo esc_attr( $settings['ai_timeout'] ); ?>"></label><br>
						<label><?php esc_html_e( 'Maximum article size sent to the AI (characters)', 'autoblog' ); ?> <input type="number" min="0" step="1000" class="small-text" name="autoblog[max_input_chars]" value="<?php echo esc_attr( $settings['max_input_chars'] ); ?>"></label>
						<p class="description"><?php esc_html_e( 'Longer articles are not sent to the AI (they follow the feed\'s "if the AI fails" rule). 0 = no limit.', 'autoblog' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-clock"></span> <?php esc_html_e( 'Processing', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ab-per-run"><?php esc_html_e( 'Posts per run', 'autoblog' ); ?></label></th>
					<td>
						<input type="number" min="0" id="ab-per-run" class="small-text" name="autoblog[items_per_run]" value="<?php echo esc_attr( $settings['items_per_run'] ); ?>">
						<p class="description"><?php esc_html_e( 'How many posts are imported on each run, counting all feeds together (0 = no limit). Imports never run in parallel: the next run only starts after the previous one has finished. Use 1 on shared hosting.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-pause"><?php esc_html_e( 'Pause between posts', 'autoblog' ); ?></label></th>
					<td>
						<input type="number" min="10" id="ab-pause" class="small-text" name="autoblog[pause]" value="<?php echo esc_attr( $settings['pause'] ); ?>"> <?php esc_html_e( 'seconds', 'autoblog' ); ?>
						<p class="description"><?php esc_html_e( 'Time to wait after a post is finished before starting the next one (minimum 10). Increase it if the server is still overloaded.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-log-days"><?php esc_html_e( 'Keep the log for', 'autoblog' ); ?></label></th>
					<td><input type="number" min="1" id="ab-log-days" class="small-text" name="autoblog[log_days]" value="<?php echo esc_attr( $settings['log_days'] ); ?>"> <?php esc_html_e( 'days', 'autoblog' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Real cron (optional)', 'autoblog' ); ?></th>
					<td>
						<p><?php esc_html_e( 'AutoBlog uses WP-Cron, which only runs when the site has visits. For punctual imports, add a cron job on your server calling this URL every 5 minutes:', 'autoblog' ); ?></p>
						<p><code class="autoblog-cron-url"><?php echo esc_html( Admin::cron_url() ); ?></code></p>
						<p><code>*/5 * * * * curl -s "<?php echo esc_html( Admin::cron_url() ); ?>" &gt; /dev/null</code></p>
						<p><?php esc_html_e( 'Or with WP-CLI:', 'autoblog' ); ?> <code>wp autoblog run</code></p>
						<label><input type="checkbox" name="autoblog[regenerate_cron_key]" value="1"> <?php esc_html_e( 'Generate a new secret key (the old URL stops working)', 'autoblog' ); ?></label>
					</td>
				</tr>
			</table>
		</div>

		<div class="autoblog-card">
			<h2><span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Updates', 'autoblog' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Version', 'autoblog' ); ?></th>
					<td>
						<p>
							<?php
							/* translators: %s: version */
							echo esc_html( sprintf( __( 'Installed: %s', 'autoblog' ), AUTOBLOG_VERSION ) );
							if ( $release ) {
								/* translators: %s: version */
								echo ' — ' . esc_html( sprintf( __( 'latest on GitHub: %s', 'autoblog' ), $release['version'] ) );
							}
							?>
						</p>
						<?php if ( $autoblog_has_update ) : ?>
							<p><a class="button button-primary" href="<?php echo esc_url( self_admin_url( 'plugins.php?plugin_status=upgrade' ) ); ?>"><?php esc_html_e( 'Update now', 'autoblog' ); ?></a></p>
						<?php endif; ?>
						<p>
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=autoblog_check_update' ), 'autoblog_check_update' ) ); ?>"><?php esc_html_e( 'Check for updates now', 'autoblog' ); ?></a>
							<a href="<?php echo esc_url( 'https://github.com/' . AUTOBLOG_GITHUB_REPO . '/releases' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Release notes', 'autoblog' ); ?></a>
						</p>
						<p class="description"><?php esc_html_e( 'New versions published on GitHub appear in Dashboard → Updates like any other plugin, and automatic updates can be enabled on the Plugins screen.', 'autoblog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ab-gh-token"><?php esc_html_e( 'GitHub token (optional)', 'autoblog' ); ?></label></th>
					<td>
						<input type="password" id="ab-gh-token" class="regular-text" name="autoblog[github_token]" value="" placeholder="<?php echo $settings['github_token'] ? esc_attr( '••••••••' . substr( $settings['github_token'], -4 ) ) : ''; ?>">
						<?php if ( $settings['github_token'] ) : ?>
							<label><input type="checkbox" name="autoblog[remove_github_token]" value="1"> <?php esc_html_e( 'Remove', 'autoblog' ); ?></label>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'Only needed if the repository becomes private.', 'autoblog' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<?php submit_button( __( 'Save settings', 'autoblog' ) ); ?>
	</form>
</div>
