<?php
/**
 * WP-CLI commands for the Eventrise plugin.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Cli;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Api\Cache;

/**
 * Registers and handles `wp eventrise *` WP-CLI commands.
 */
class Commands {

	/**
	 * Registers the `eventrise cache` command tree with WP-CLI.
	 *
	 * Safe to call when WP-CLI is not loaded — it short-circuits.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! \WP_CLI ) {
			return;
		}

		\WP_CLI::add_command( 'eventrise cache', self::class );
	}

	/**
	 * Clears Eventrise's cache.
	 *
	 * ## OPTIONS
	 *
	 * [--org=<slug>]
	 * : Restrict cache flush to a specific organization slug.
	 *
	 * ## EXAMPLES
	 *
	 *     # Flush all Eventrise transients.
	 *     $ wp eventrise cache flush
	 *     Success: Eventrise cache cleared.
	 *
	 *     # Flush transients for a single organization.
	 *     $ wp eventrise cache flush --org=acme-events
	 *     Success: Cache cleared for organization: acme-events
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 * @return void
	 */
	public function flush( $args, $assoc_args ): void {
		unset( $args );

		if ( ! empty( $assoc_args['org'] ) ) {
			$slug = sanitize_title( (string) $assoc_args['org'] );

			if ( '' === $slug ) {
				\WP_CLI::error( 'The --org value must be a non-empty slug.' );
				return;
			}

			Cache::flush_org( $slug );
			\WP_CLI::success( sprintf( 'Cache cleared for organization: %s', $slug ) );
			return;
		}

		Cache::flush_all();
		\WP_CLI::success( 'Eventrise cache cleared.' );
	}
}
