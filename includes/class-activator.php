<?php
/**
 * Plugin activation hook handler.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Admin\Settings;
use Eventrise\Plugin\Api\Cache;
use Eventrise\Plugin\Helpers\Environment;

/**
 * Runs once on plugin activation. Sets default options.
 */
final class Activator {

	/**
	 * Activation entry point. Registered via `register_activation_hook`.
	 *
	 * Adds the default `eventrise_settings` option only if it doesn't already
	 * exist (so reactivation doesn't clobber the user's saved settings), and
	 * stamps the current plugin version into `eventrise_db_version` for future
	 * cache-busting on upgrade.
	 *
	 * On multisite network activation we iterate every site so each one gets
	 * its own seeded options, mirroring the per-site sweep in uninstall.php.
	 *
	 * @param bool|null $network_wide True when activated network-wide on multisite
	 *                                (passed in by `register_activation_hook`). May
	 *                                be null when activated via WP-CLI without the
	 *                                `--network` flag, so we coerce to bool.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		$network_wide = (bool) $network_wide;

		if ( $network_wide && is_multisite() ) {
			// Page through `get_sites()` in batches rather than asking for every
			// site at once (`number => 0`). On a network with thousands of sites
			// the unbounded query risks PHP memory exhaustion or hitting the
			// activation request timeout.
			$batch_size = 100;
			$offset     = 0;

			do {
				$site_ids = get_sites(
					array(
						'fields' => 'ids',
						'number' => $batch_size,
						'offset' => $offset,
					)
				);

				if ( empty( $site_ids ) ) {
					break;
				}

				$count = count( $site_ids );

				foreach ( $site_ids as $site_id ) {
					switch_to_blog( (int) $site_id );
					self::seed_site_defaults();
					restore_current_blog();
				}

				$offset += $count;
			} while ( $count === $batch_size );

			return;
		}//end if

		self::seed_site_defaults();
	}

	/**
	 * Seed default options for the current site.
	 *
	 * Adds `eventrise_settings` only if missing (so we never clobber saved
	 * settings) and only writes `eventrise_db_version` when the stored value
	 * differs — avoids spurious option writes on repeat activation.
	 *
	 * @return void
	 */
	private static function seed_site_defaults(): void {
		// A new install opens event page links in the popup. An existing one
		// keeps its settings untouched: a missing `event_links` reads as off,
		// so an update never changes where a site's links go.
		$defaults = Settings::defaults();

		$existing = get_option( 'eventrise_settings' );
		if ( false === $existing ) {
			add_option( 'eventrise_settings', $defaults );
		} elseif ( is_array( $existing ) && ! array_key_exists( 'environment', $existing ) ) {
			// Pre-existing installs predate the `environment` setting; backfill
			// it to the production default so older installs keep their current
			// upstream host without a forced re-save.
			$existing['environment'] = Environment::default_environment();
			update_option( 'eventrise_settings', $existing );
		}

		// Cache transients written by older plugin versions stored the API
		// envelope verbatim (Api_Client used to return `$body` unchanged).
		// Flush on version change so the unwrap_envelope-aware code path
		// doesn't double-unwrap stale payloads.
		if ( get_option( 'eventrise_db_version' ) !== EVENTRISE_VERSION ) {
			Cache::flush_all();
			update_option( 'eventrise_db_version', EVENTRISE_VERSION );
		}
	}
}
