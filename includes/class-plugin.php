<?php
/**
 * Main plugin class.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Singleton that wires every subsystem of the plugin together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Wires every subsystem's hooks. Called once on `plugins_loaded`.
	 *
	 * Each subsystem owns a `register(): void` method; this class is the wiring
	 * harness, not a validator — if a subsystem isn't ready yet, that's a bug
	 * in that subsystem, not here.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->maybe_run_upgrade();

		( new \Eventrise\Plugin\Admin\Settings() )->register();

		$api_client      = new \Eventrise\Plugin\Api\Api_Client();
		$rest_controller = new \Eventrise\Plugin\Rest\Rest_Controller(
			new \Eventrise\Plugin\Rest\Rest_Org( $api_client ),
			new \Eventrise\Plugin\Rest\Rest_Events( $api_client )
		);
		$rest_controller->register();

		( new \Eventrise\Plugin\Blocks\Block_Registrar() )->register();
		( new \Eventrise\Plugin\Shortcodes\Shortcodes() )->register();
		( new \Eventrise\Plugin\Frontend\Assets() )->register();

		// Hooks Elementor's own registration actions only; without Elementor
		// they never fire and no widget class is loaded.
		( new \Eventrise\Plugin\Integrations\Elementor\Elementor() )->register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\Eventrise\Plugin\Cli\Commands::register();
		}
	}

	/**
	 * One-shot upgrade hook: detect a version bump and flush the cache so
	 * stale envelope-shaped payloads written by older plugin builds don't
	 * survive across upgrades. Activation already covers fresh installs;
	 * this catches in-place updates where `register_activation_hook` may
	 * not fire (e.g. WP-CLI auto-update).
	 *
	 * @return void
	 */
	private function maybe_run_upgrade(): void {
		$stored = get_option( 'eventrise_db_version' );
		if ( EVENTRISE_VERSION === $stored ) {
			return;
		}

		// Backfill missing `environment` setting on installs that predate it.
		$settings = get_option( 'eventrise_settings' );
		if ( is_array( $settings ) && ! array_key_exists( 'environment', $settings ) ) {
			$settings['environment'] = \Eventrise\Plugin\Helpers\Environment::default_environment();
			update_option( 'eventrise_settings', $settings );
		}

		\Eventrise\Plugin\Api\Cache::flush_all();
		update_option( 'eventrise_db_version', EVENTRISE_VERSION );
	}

	/**
	 * Private constructor — use {@see Plugin::instance()}.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning the singleton.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Prevent unserializing the singleton.
	 *
	 * Throwing here defends against unserialize() instantiating a second copy
	 * of the singleton. PHP 8 emits E_WARNING for a private __wakeup, so we
	 * use a public method that throws instead — works on PHP 7.4 through 8.x.
	 *
	 * @throws \Exception Always — singletons must not be unserialized.
	 * @return void
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton' );
	}
}
