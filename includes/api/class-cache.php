<?php
/**
 * Cache helper for the Eventrise API client.
 *
 * Wraps the WordPress Transients API and adds a per-slug index that allows
 * `flush_org()` to invalidate every cache entry created for a given slug
 * without resorting to fragile LIKE queries against `wp_options`.
 *
 * Concurrency note: the per-slug index maintained by `index_key()` is
 * best-effort. Two simultaneous writers performing read-modify-write on the
 * same index option can clobber one another and drop a key. We intentionally
 * avoid an explicit lock to keep the hot path cheap; orphaned transients are
 * harmless because each one expires under its own TTL, and `flush_all()`
 * provides a DB-level fallback sweep for anything the index missed.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Cache helpers for Eventrise API responses.
 */
class Cache {

	/**
	 * Build a deterministic transient key for a logical cache section.
	 *
	 * Bits may be strings or arrays. Arrays are JSON-encoded before being
	 * combined so that two argument arrays with identical contents produce
	 * the same key.
	 *
	 * @param string       $section Logical section name (e.g. `org`, `events`, `event`).
	 * @param string|array ...$bits    Additional inputs that uniquely identify the cached value.
	 * @return string Transient key.
	 */
	public static function key( string $section, ...$bits ): string {
		$normalized = array();

		foreach ( $bits as $bit ) {
			if ( is_array( $bit ) ) {
				$normalized[] = (string) wp_json_encode( $bit );
			} else {
				$normalized[] = (string) $bit;
			}
		}

		return 'eventrise_' . $section . '_' . md5( implode( '|', $normalized ) );
	}

	/**
	 * Read a cached value.
	 *
	 * @param string $key Transient key.
	 * @return mixed Cached value, or false on miss.
	 */
	public static function get( string $key ) {
		return get_transient( $key );
	}

	/**
	 * Store a value in the cache.
	 *
	 * When `$slug_for_index` is provided, the key is appended to a per-slug
	 * index option so that `flush_org()` can invalidate every entry created
	 * for that slug.
	 *
	 * @param string $key            Transient key.
	 * @param mixed  $value          Value to cache.
	 * @param int    $ttl            Time-to-live in seconds.
	 * @param string $slug_for_index Optional slug to associate this key with for later flushing.
	 * @return bool True on success, false on failure.
	 */
	public static function set( string $key, $value, int $ttl, string $slug_for_index = '' ): bool {
		$stored = set_transient( $key, $value, $ttl );

		if ( $stored && '' !== $slug_for_index ) {
			self::index_key( $slug_for_index, $key );
		}

		return (bool) $stored;
	}

	/**
	 * Delete a cached value.
	 *
	 * @param string $key Transient key.
	 * @return bool True on success, false on failure.
	 */
	public static function delete( string $key ): bool {
		return (bool) delete_transient( $key );
	}

	/**
	 * Flush every transient that has been associated with a given slug.
	 *
	 * @param string $slug Organization slug whose cache should be invalidated.
	 * @return void
	 */
	public static function flush_org( string $slug ): void {
		$index_option = self::index_option_name( $slug );
		$keys         = get_option( $index_option, array() );

		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				if ( is_string( $key ) && '' !== $key ) {
					delete_transient( $key );
				}
			}
		}

		delete_option( $index_option );
	}

	/**
	 * Flush every Eventrise transient.
	 *
	 * Removes all rows in `wp_options` whose `option_name` matches the
	 * `_transient_eventrise_*` or `_transient_timeout_eventrise_*` patterns,
	 * including any per-slug index options.
	 *
	 * @return void
	 */
	public static function flush_all(): void {
		global $wpdb;

		// First pass: walk the per-slug indexes and call delete_transient() for
		// each recorded key so external object caches (Redis/Memcached) get a
		// proper invalidation. The bulk SQL DELETE below would otherwise leave
		// those entries dangling on object-cache hosts.
		//
		// We pull just the option NAMES via direct query, then re-read each
		// through `get_option()` so WP handles unserialization safely. Calling
		// `maybe_unserialize()` on the raw `option_value` blob would expose us
		// to PHP Object Injection if the row were ever tampered with.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$index_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'eventrise_cache_index_' ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( is_array( $index_names ) ) {
			foreach ( $index_names as $option_name ) {
				$keys = get_option( (string) $option_name, array() );

				if ( is_array( $keys ) ) {
					foreach ( $keys as $indexed_key ) {
						if ( is_string( $indexed_key ) && '' !== $indexed_key ) {
							delete_transient( $indexed_key );
						}
					}
				}

				delete_option( (string) $option_name );
			}
		}

		// Second pass: bulk DELETE catches orphan transients the index pass missed.
		// Direct query is required: there is no API to enumerate transients by prefix.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_eventrise_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_eventrise_' ) . '%',
				$wpdb->esc_like( 'eventrise_cache_index_' ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'options' );
		}
	}

	/**
	 * Append a key to the per-slug index option.
	 *
	 * Best-effort under concurrency — see the class docblock. We append only
	 * when the key is not already present and store the option with
	 * autoload=false so it does not bloat the alloptions cache. Orphaned
	 * transients caused by a lost update are reaped by their own TTL.
	 *
	 * @param string $slug Organization slug.
	 * @param string $key  Transient key to record.
	 * @return void
	 */
	private static function index_key( string $slug, string $key ): void {
		$index_option = self::index_option_name( $slug );
		$keys         = get_option( $index_option, array() );

		if ( ! is_array( $keys ) ) {
			$keys = array();
		}

		if ( in_array( $key, $keys, true ) ) {
			return;
		}

		$keys[] = $key;
		update_option( $index_option, $keys, false );
	}

	/**
	 * Build the per-slug index option name.
	 *
	 * @param string $slug Organization slug.
	 * @return string Option name, hashed to keep length sane.
	 */
	private static function index_option_name( string $slug ): string {
		return 'eventrise_cache_index_' . md5( $slug );
	}
}
