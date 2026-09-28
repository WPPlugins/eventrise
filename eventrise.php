<?php
/**
 * Plugin Name:       Eventrise
 * Plugin URI:        https://eventrise.com/developers
 * Description:       Embed your Eventrise events on your WordPress site as inline iframes, modal popups, a card grid, or a full events page, using blocks or shortcodes.
 * Version:           1.3.8
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Eventrise
 * Author URI:        https://eventrise.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eventrise
 * Domain Path:       /languages
 *
 * @package Eventrise\Plugin
 */

defined( 'ABSPATH' ) || exit;

define( 'EVENTRISE_VERSION', '1.3.8' );
define( 'EVENTRISE_PLUGIN_FILE', __FILE__ );
define( 'EVENTRISE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EVENTRISE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'EVENTRISE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'EVENTRISE_API_BASE', 'https://api.eventrise.com' );
define( 'EVENTRISE_CHECKOUT_BASE', 'https://checkout.eventrise.com' );
define( 'EVENTRISE_WEB_BASE', 'https://app.eventrise.com' );
define( 'EVENTRISE_API_BASE_STAGING', 'https://api.dev.eventrise.com' );
define( 'EVENTRISE_CHECKOUT_BASE_STAGING', 'https://checkout.dev.eventrise.com' );
define( 'EVENTRISE_WEB_BASE_STAGING', 'https://app.dev.eventrise.com' );
define( 'EVENTRISE_MIN_PHP', '7.4' );
define( 'EVENTRISE_MIN_WP', '6.4' );

/*
 * Optional developer overrides — NOT defined here.
 *
 * `EVENTRISE_API_BASE_OVERRIDE`, `EVENTRISE_CHECKOUT_BASE_OVERRIDE` and
 * `EVENTRISE_WEB_BASE_OVERRIDE` let a contributor point the plugin at a local
 * Eventrise stack. They are read by `Helpers\Environment` and are honoured ONLY
 * while `WP_DEBUG` is true, so a production site can never pick one up by
 * accident.
 *
 * Define them in `wp-config.php` or, for this repo's containerized WordPress,
 * in a git-ignored `.wp-env.override.json` (see CONTRIBUTING.md). They are
 * code-level configuration, never user input: there is no settings field, no
 * option and no filter behind them, which is what keeps the SSRF posture of a
 * compile-time host allowlist intact.
 */

if ( version_compare( PHP_VERSION, EVENTRISE_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			// Hard-coded English: the plugin bails out here before bootstrapping, so nothing it ships is loaded yet.
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					'Eventrise requires PHP %1$s or higher. You are running PHP %2$s.',
					EVENTRISE_MIN_PHP,
					PHP_VERSION
				)
			) . '</p></div>';
		}
	);
	return;
}

if ( version_compare( get_bloginfo( 'version' ), EVENTRISE_MIN_WP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			// Hard-coded English: the plugin bails out here before bootstrapping, so nothing it ships is loaded yet.
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					'Eventrise requires WordPress %1$s or higher. You are running WordPress %2$s.',
					EVENTRISE_MIN_WP,
					get_bloginfo( 'version' )
				)
			) . '</p></div>';
		}
	);
	return;
}

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Eventrise\\Plugin\\';
		if ( strpos( $class_name, $prefix ) !== 0 ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$file     = array_pop( $parts );

		$dir = '';
		foreach ( $parts as $segment ) {
			$dir .= strtolower( str_replace( '_', '-', $segment ) ) . '/';
		}

		$file_kebab = strtolower( str_replace( '_', '-', $file ) );
		$base       = EVENTRISE_PLUGIN_DIR . 'includes/' . $dir;

		// Trait convention: a trait named `Foo_Bar_Trait` lives in
		// `trait-foo-bar.php` (the `_Trait` suffix is descriptive, not part of
		// the file name). Compute that variant alongside the class-prefixed one
		// so traits load through the same autoloader as classes.
		$trait_kebab = preg_replace( '/-trait$/', '', $file_kebab );

		$candidates = array(
			$base . 'class-' . $file_kebab . '.php',
			$base . 'trait-' . $file_kebab . '.php',
			$base . 'trait-' . $trait_kebab . '.php',
		);

		foreach ( $candidates as $path ) {
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
);

register_activation_hook( __FILE__, array( \Eventrise\Plugin\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Eventrise\Plugin\Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\Eventrise\Plugin\Plugin::instance()->run();
	}
);
