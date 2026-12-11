<?php
/**
 * Global settings.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's global settings.
 */
class Settings {

	const OPTION = 'autoblog_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'default_provider'  => 'openai',
			'openai_key'        => '',
			'openai_model'      => 'gpt-5.4-mini',
			'anthropic_key'     => '',
			'anthropic_model'   => 'claude-opus-5-5',
			'anthropic_effort'  => 'medium',
			'gemini_key'        => '',
			'gemini_model'      => 'gemini-3.5-flash',
			'ai_timeout'        => 180,
			'default_language'  => 'Português (Brasil)',
			'max_input_chars'   => 60000,
			'items_per_run'     => 1,
			'pause'             => 60,
			// Facebook / Instagram.
			'meta_token'        => '',
			'fb_page_id'        => '',
			'fb_page_name'      => '',
			'ig_user_id'        => '',
			'ig_username'       => '',
			'graph_version'     => 'v26.0',
			'facebook_mode'     => 'photo',
			'facebook_format'   => 'landscape',
			'instagram_format'  => 'portrait',
			'social_overlay'    => 1,
			'social_auto_facebook'  => 0,
			'social_auto_instagram' => 0,
			'social_post_types' => array( 'post' ),
			'social_color'      => '#1e66f5',
			'social_link_text'  => '',
			'social_hashtags'   => '',
			'social_instructions' => '',
			'log_days'          => 14,
			'cron_key'          => '',
			'github_token'      => '',
		);
	}

	/**
	 * Returns every setting.
	 *
	 * @return array
	 */
	public static function all() {
		$saved    = get_option( self::OPTION, array() );
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );

		if ( empty( $settings['cron_key'] ) ) {
			$settings['cron_key'] = wp_generate_password( 24, false );
			$saved                = is_array( $saved ) ? $saved : array();
			$saved['cron_key']    = $settings['cron_key'];
			update_option( self::OPTION, $saved, false );
		}

		return $settings;
	}

	/**
	 * Returns one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Saves settings (merging with the stored ones).
	 *
	 * @param array $values Values.
	 */
	public static function update( array $values ) {
		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		update_option( self::OPTION, array_merge( $current, $values ), false );
	}

	/**
	 * Returns the API key of a provider. A constant defined in wp-config.php
	 * (AUTOBLOG_OPENAI_API_KEY, AUTOBLOG_ANTHROPIC_API_KEY, AUTOBLOG_GEMINI_API_KEY)
	 * takes precedence over the value saved in the database.
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function api_key( $provider ) {
		$constant = 'AUTOBLOG_' . strtoupper( $provider ) . '_API_KEY';
		if ( defined( $constant ) && constant( $constant ) ) {
			return (string) constant( $constant );
		}
		return (string) self::get( $provider . '_key', '' );
	}

	/**
	 * Whether the provider key comes from a constant.
	 *
	 * @param string $provider Provider id.
	 * @return bool
	 */
	public static function key_from_constant( $provider ) {
		$constant = 'AUTOBLOG_' . strtoupper( $provider ) . '_API_KEY';
		return defined( $constant ) && constant( $constant );
	}
}
