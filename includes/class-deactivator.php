<?php
/**
 * Plugin deactivation hook handler.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once on plugin deactivation.
 *
 * Intentionally a no-op for v1: deactivation should be reversible without data
 * loss, so we don't drop options or transients here. Permanent cleanup
 * (options, transients) lives in `uninstall.php`, which only runs when the
 * user explicitly deletes the plugin.
 */
final class Deactivator {

	/**
	 * Deactivation entry point. Registered via `register_deactivation_hook`.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		// No-op for v1. See class docblock.
	}
}
