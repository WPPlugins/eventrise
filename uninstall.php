<?php
/**
 * Uninstall handler for the Eventrise plugin.
 *
 * Fired when the user deletes the plugin from the admin UI. Removes every
 * option and transient the plugin may have written. On multisite installs we
 * iterate every site so per-site options are removed too, plus any network
 * transients.
 *
 * @package Eventrise\Plugin
 */

// Hard guard — refuse to run unless WordPress is performing the uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete every Eventrise option and transient on the current site.
 *
 * @return void
 */
function eventrise_uninstall_clean_site() {
	/**
	 * WordPress database abstraction.
	 *
	 * @var \wpdb $wpdb
	 */
	global $wpdb;

	delete_option( 'eventrise_settings' );
	delete_option( 'eventrise_org_cache' );
	delete_option( 'eventrise_db_version' );

	// Cache index options (per-org `eventrise_cache_index_{md5(slug)}` and the
	// legacy bare `eventrise_cache_index`) and any
	// straggler transients (regular + site transients on single-site). WordPress
	// has no API to enumerate options by prefix, so only the NAMES come from a
	// direct query; each row is then removed through delete_option(), which keeps
	// the options object cache (alloptions / notoptions) consistent — a raw SQL
	// DELETE would leave it serving the deleted values.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'eventrise_cache_index' ) . '%',
			$wpdb->esc_like( '_transient_eventrise_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_eventrise_' ) . '%',
			$wpdb->esc_like( '_site_transient_eventrise_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_eventrise_' ) . '%'
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	// On a persistent object cache (Redis/Memcached) transient values live only in
	// the `transient` cache group and never reach wp_options, so the LIKE lookup
	// above cannot see them. Each per-org cache index records the transient keys
	// written for that org — delete those through delete_transient() first, the
	// same first pass Cache::flush_all() makes. The index options are read with
	// get_option() (never unserialized from the raw row).
	foreach ( (array) $option_names as $option_name ) {
		$option_name = (string) $option_name;
		if ( 0 !== strpos( $option_name, 'eventrise_cache_index' ) ) {
			continue;
		}

		$keys = get_option( $option_name, array() );
		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				if ( is_string( $key ) && '' !== $key ) {
					delete_transient( $key );
				}
			}
		}
	}

	foreach ( (array) $option_names as $option_name ) {
		delete_option( (string) $option_name );
	}
}

/**
 * Delete network-level transients on multisite (sitemeta table).
 *
 * @return void
 */
function eventrise_uninstall_clean_network() {
	/**
	 * WordPress database abstraction.
	 *
	 * @var \wpdb $wpdb
	 */
	global $wpdb;

	if ( empty( $wpdb->sitemeta ) ) {
		return;
	}

	// Same approach as the per-site sweep: names from a direct query (there is no
	// API to enumerate network options by prefix), deletion through
	// delete_network_option() so the network options cache stays consistent.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT site_id, meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
			$wpdb->esc_like( '_site_transient_eventrise_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_eventrise_' ) . '%'
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	foreach ( (array) $rows as $row ) {
		// `sitemeta.site_id` holds the NETWORK id (a WP 3.0 naming holdover), which
		// is exactly what delete_network_option() takes first.
		delete_network_option( (int) $row->site_id, (string) $row->meta_key );
	}
}

if ( is_multisite() ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local procedural var, not a global.
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	if ( ! empty( $site_ids ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local procedural var, not a global.
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			eventrise_uninstall_clean_site();
			restore_current_blog();
		}
	}

	eventrise_uninstall_clean_network();
} else {
	eventrise_uninstall_clean_site();
}//end if
