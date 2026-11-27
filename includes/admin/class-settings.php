<?php
/**
 * Settings registration for the Eventrise admin screen.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Admin;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Api\Cache;

/**
 * Wires the Settings API: menu entry, registered option, sections, fields, and
 * the manual cache-clear handler.
 */
class Settings {

	/**
	 * The option name that stores the plugin settings array.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'eventrise_settings';

	/**
	 * The settings group/page slug used by the Settings API.
	 *
	 * @var string
	 */
	const OPTION_GROUP = 'eventrise';

	/**
	 * Default values for the settings array, as a new install gets them.
	 *
	 * Two keys read differently when they are missing, which is how an install
	 * that predates them keeps its behaviour on update: a missing `event_links`
	 * is off ({@see self::event_links_enabled()}) and a missing `data_layer`
	 * is on ({@see self::data_layer_enabled()}).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'org_slug'       => '',
			'default_height' => 900,
			'auto_link'      => true,
			'event_links'    => true,
			'data_layer'     => true,
			'api_key'        => '',
		);
	}

	/**
	 * Remove the retired `environment` setting from the saved settings.
	 *
	 * The plugin reads Eventrise production only. A site that was pointed at
	 * the old Staging option also loses its cached organization, which
	 * described a staging organization.
	 *
	 * @return bool Whether the saved settings changed.
	 */
	public static function remove_environment_setting(): bool {
		$settings = get_option( 'eventrise_settings' );

		if ( ! is_array( $settings ) || ! array_key_exists( 'environment', $settings ) ) {
			return false;
		}

		$was_staging = 'staging' === $settings['environment'];
		unset( $settings['environment'] );
		update_option( 'eventrise_settings', $settings );

		if ( $was_staging ) {
			delete_option( 'eventrise_org_cache' );
		}

		return true;
	}

	/**
	 * Whether links to an event page open in the checkout popup.
	 *
	 * Off when the key is missing: an install from before 1.5.0 kept its links
	 * navigating, and only a new install (or the admin) turns this on.
	 *
	 * @param mixed $settings The `eventrise_settings` option.
	 * @return bool
	 */
	public static function event_links_enabled( $settings ): bool {
		return is_array( $settings ) && ! empty( $settings['event_links'] );
	}

	/**
	 * Whether checkout events go to Google Tag Manager's dataLayer.
	 *
	 * On when the key is missing, so an updated install sends them too. The
	 * plugin never creates the dataLayer: a site without GTM gets nothing.
	 *
	 * @param mixed $settings The `eventrise_settings` option.
	 * @return bool
	 */
	public static function data_layer_enabled( $settings ): bool {
		if ( ! is_array( $settings ) || ! array_key_exists( 'data_layer', $settings ) ) {
			return true;
		}

		return ! empty( $settings['data_layer'] );
	}

	/**
	 * Register all hooks owned by this class.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_eventrise_clear_cache', array( $this, 'handle_clear_cache' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueue admin JS for the Eventrise settings page only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ): void {
		if ( 'settings_page_eventrise' !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'eventrise-admin',
			EVENTRISE_PLUGIN_URL . 'assets/admin.js',
			array(),
			EVENTRISE_VERSION,
			true
		);
	}

	/**
	 * Add the Settings → Eventrise submenu page.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_options_page(
			__( 'Eventrise', 'eventrise' ),
			__( 'Eventrise', 'eventrise' ),
			'manage_options',
			'eventrise',
			array( new Settings_Page(), 'render' )
		);
	}

	/**
	 * Register the option, sections, and fields with the Settings API.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings_Validator::class, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'eventrise_connection',
			__( 'Connection', 'eventrise' ),
			array( $this, 'render_connection_intro' ),
			'eventrise'
		);

		add_settings_section(
			'eventrise_embed',
			__( 'Embed', 'eventrise' ),
			array( $this, 'render_embed_intro' ),
			'eventrise'
		);

		add_settings_section(
			'eventrise_advanced',
			__( 'Advanced', 'eventrise' ),
			array( $this, 'render_advanced_intro' ),
			'eventrise'
		);

		add_settings_field(
			'eventrise_org_slug',
			__( 'Organization slug or ID', 'eventrise' ),
			'__return_empty_string',
			'eventrise',
			'eventrise_connection',
			array( 'label_for' => 'eventrise_org_slug' )
		);

		add_settings_field(
			'eventrise_default_height',
			__( 'Default embed height (px)', 'eventrise' ),
			'__return_empty_string',
			'eventrise',
			'eventrise_embed',
			array( 'label_for' => 'eventrise_default_height' )
		);

		add_settings_field(
			'eventrise_auto_link',
			__( 'Auto-link conversion', 'eventrise' ),
			'__return_empty_string',
			'eventrise',
			'eventrise_embed'
		);

		add_settings_field(
			'eventrise_event_links',
			__( 'Event page links', 'eventrise' ),
			'__return_empty_string',
			'eventrise',
			'eventrise_embed'
		);

		add_settings_field(
			'eventrise_data_layer',
			__( 'Google Tag Manager', 'eventrise' ),
			'__return_empty_string',
			'eventrise',
			'eventrise_embed'
		);

		add_settings_field(
			'eventrise_api_key',
			__( 'API key (optional)', 'eventrise' ),
			'__return_empty_string',
			'eventrise',
			'eventrise_advanced',
			array( 'label_for' => 'eventrise_api_key' )
		);

		add_settings_field(
			'eventrise_embed_origin',
			__( 'Embed origin', 'eventrise' ),
			'__return_empty_string',
			'eventrise',
			'eventrise_advanced',
			array( 'label_for' => 'eventrise_embed_origin' )
		);
	}

	/**
	 * Render copy for the Connection section.
	 *
	 * @return void
	 */
	public function render_connection_intro(): void {
		echo '<p>' . esc_html__( 'Choose which Eventrise organization to show events for.', 'eventrise' ) . '</p>';
	}

	/**
	 * Render copy for the Embed section.
	 *
	 * @return void
	 */
	public function render_embed_intro(): void {
		echo '<p>' . esc_html__( 'Defaults for embedded checkouts and checkout popups.', 'eventrise' ) . '</p>';
	}

	/**
	 * Render copy for the Advanced section.
	 *
	 * @return void
	 */
	public function render_advanced_intro(): void {
		echo '<p>' . esc_html__( 'Your optional API key and your site\'s embed origin.', 'eventrise' ) . '</p>';
	}

	/**
	 * Handle the manual "Clear cache" button submission.
	 *
	 * @return void
	 */
	public function handle_clear_cache(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You don\'t have permission to clear the Eventrise cache.', 'eventrise' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( 'eventrise_clear_cache' );

		Cache::flush_all();

		add_settings_error(
			'eventrise',
			'cache_cleared',
			__( 'Cache cleared.', 'eventrise' ),
			'success'
		);

		// Persist the notice across the redirect.
		set_transient( 'settings_errors', get_settings_errors(), 30 );

		$referer = wp_get_referer();
		if ( ! $referer ) {
			$referer = admin_url( 'options-general.php?page=eventrise' );
		}

		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', $referer ) );
		exit;
	}
}
