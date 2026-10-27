<?php
/**
 * Environment resolution for the API, checkout and web host trios.
 *
 * @package Eventrise\Plugin\Helpers
 */

namespace Eventrise\Plugin\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for which host trio the plugin talks to.
 *
 * Reads `eventrise_settings.environment` and maps it to the API, checkout and
 * web base URLs. Centralizing this here means swapping environments only
 * requires a settings change — and prevents the API base from drifting from the
 * checkout origin (which would silently desync iframe markup from the outbound
 * API call and produce hard-to-trace empty embeds).
 *
 * ## Developer overrides
 *
 * Each of the three bases can be replaced by an optional constant —
 * `EVENTRISE_API_BASE_OVERRIDE`, `EVENTRISE_CHECKOUT_BASE_OVERRIDE`,
 * `EVENTRISE_WEB_BASE_OVERRIDE` — so a contributor can point the plugin at a
 * locally running Eventrise stack. The rules are deliberately narrow:
 *
 * - The override is honoured ONLY while `WP_DEBUG` is true. A production site
 *   (where `WP_DEBUG` is false) resolves the shipped constants no matter what
 *   is defined.
 * - The value must be a non-empty string beginning with `http://` or
 *   `https://`. Anything else is ignored, which keeps a typo or a stray
 *   `javascript:` value from ever reaching a request or an iframe `src`.
 * - A trailing slash is stripped so callers can keep concatenating paths.
 *
 * These constants are *code-level configuration, not user input*: there is no
 * settings field, no option, and no filter that can define them. Only somebody
 * who can already edit `wp-config.php` (or the container's config, i.e. already
 * has code execution) can set one. That is what preserves the SSRF posture
 * described in `CLAUDE.md` — the outbound host is still not reachable from any
 * request-scoped input.
 */
final class Environment {

	const PRODUCTION = 'production';
	const STAGING    = 'staging';

	/**
	 * Allowed values for the `environment` setting.
	 *
	 * @return array<int, string>
	 */
	public static function allowed(): array {
		return array( self::PRODUCTION, self::STAGING );
	}

	/**
	 * Default environment when the setting is missing or invalid.
	 */
	public static function default_environment(): string {
		return self::PRODUCTION;
	}

	/**
	 * Resolve the configured environment, falling back to production.
	 */
	public static function current(): string {
		$settings = get_option( 'eventrise_settings', array() );
		if ( ! is_array( $settings ) ) {
			return self::default_environment();
		}

		$value = isset( $settings['environment'] ) ? (string) $settings['environment'] : '';

		return in_array( $value, self::allowed(), true ) ? $value : self::default_environment();
	}

	/**
	 * API base URL for the current environment, without trailing slash.
	 */
	public static function api_base(): string {
		return self::api_base_for( self::current() );
	}

	/**
	 * Checkout origin for the current environment, without trailing slash.
	 */
	public static function checkout_base(): string {
		return self::checkout_base_for( self::current() );
	}

	/**
	 * Public web origin for the current environment, without trailing slash.
	 *
	 * This is the Eventrise web app, on the apex (`https://eventrise.com`,
	 * Staging `https://dev.eventrise.com`) since it merged with the marketing
	 * site. It serves event pages at `/{org-slug}/{event-slug}` and
	 * organization pages at `/{org-slug}` — NOT the checkout origin. The old
	 * `app.eventrise.com` host and the old `/events/{slug}` and
	 * `/organizers/{slug}` paths answer with a 301, which is what keeps the
	 * links of older plugin versions working.
	 */
	public static function web_base(): string {
		return self::web_base_for( self::current() );
	}

	/**
	 * Checkout URL for one event in the current environment.
	 *
	 * `{checkout_base}/checkout/{slug}`, plus a query built from the non-empty
	 * entries of `$query`, encoded here (RFC 3986), so callers pass raw values.
	 * The result still goes through `esc_url()` wherever it is printed.
	 *
	 * @param string                    $slug  Sanitized event slug.
	 * @param array<string, string|int> $query Query parameters, in order; empty values are left out.
	 * @return string Unescaped URL.
	 */
	public static function checkout_url( string $slug, array $query = array() ): string {
		$url   = self::checkout_base() . '/checkout/' . rawurlencode( $slug );
		$query = array_filter(
			$query,
			static function ( $value ) {
				return '' !== (string) $value && 0 !== $value;
			}
		);

		if ( empty( $query ) ) {
			return $url;
		}

		return $url . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * API base URL for a specific environment, without trailing slash.
	 *
	 * Resolution order: a valid `EVENTRISE_API_BASE_OVERRIDE` (debug builds
	 * only, see the class docblock) wins; otherwise the staging constant when
	 * `$environment` is exactly `staging`, and the production constant for
	 * everything else — an unrecognized string resolves as production, matching
	 * `current()`'s own fallback.
	 *
	 * @param string $environment One of {@see self::allowed()}; anything else is treated as production.
	 */
	public static function api_base_for( string $environment ): string {
		$override = self::override( 'EVENTRISE_API_BASE_OVERRIDE' );
		if ( '' !== $override ) {
			return $override;
		}

		return self::STAGING === $environment
			? EVENTRISE_API_BASE_STAGING
			: EVENTRISE_API_BASE;
	}

	/**
	 * Checkout origin for a specific environment, without trailing slash.
	 *
	 * Same resolution order as {@see self::api_base_for()}, via
	 * `EVENTRISE_CHECKOUT_BASE_OVERRIDE`.
	 *
	 * @param string $environment One of {@see self::allowed()}; anything else is treated as production.
	 */
	public static function checkout_base_for( string $environment ): string {
		$override = self::override( 'EVENTRISE_CHECKOUT_BASE_OVERRIDE' );
		if ( '' !== $override ) {
			return $override;
		}

		return self::STAGING === $environment
			? EVENTRISE_CHECKOUT_BASE_STAGING
			: EVENTRISE_CHECKOUT_BASE;
	}

	/**
	 * Public web origin for a specific environment, without trailing slash.
	 *
	 * Same resolution order as {@see self::api_base_for()}, via
	 * `EVENTRISE_WEB_BASE_OVERRIDE`.
	 *
	 * @param string $environment One of {@see self::allowed()}; anything else is treated as production.
	 */
	public static function web_base_for( string $environment ): string {
		$override = self::override( 'EVENTRISE_WEB_BASE_OVERRIDE' );
		if ( '' !== $override ) {
			return $override;
		}

		return self::STAGING === $environment
			? EVENTRISE_WEB_BASE_STAGING
			: EVENTRISE_WEB_BASE;
	}

	/**
	 * Read a developer override constant, or an empty string when it does not apply.
	 *
	 * Thin wrapper that supplies the live `WP_DEBUG` state to
	 * {@see self::resolve_override()}; all of the actual rules live there so
	 * they stay unit-testable without having to define (and then be unable to
	 * undefine) a real constant.
	 *
	 * @param string $constant Constant name, e.g. `EVENTRISE_API_BASE_OVERRIDE`.
	 * @return string Normalized override URL, or `''` when there is none to honour.
	 */
	private static function override( string $constant ): string {
		$debug = defined( 'WP_DEBUG' ) && (bool) constant( 'WP_DEBUG' );

		return self::resolve_override( $constant, $debug );
	}

	/**
	 * Apply the override rules to a named constant.
	 *
	 * Returns `''` — meaning "no override, use the shipped constant" — unless
	 * every one of these holds:
	 *
	 * 1. `$debug` is true (i.e. `WP_DEBUG`). Overrides are a development
	 *    affordance and must never engage on a production install.
	 * 2. The constant is defined and holds a string.
	 * 3. That string is non-empty once trimmed.
	 * 4. It begins with `http://` or `https://`. Rejecting every other scheme
	 *    is what stops a mistyped or hostile value (`javascript:`, `file://`,
	 *    a bare host) from being concatenated into an outbound request URL or
	 *    an iframe `src`.
	 *
	 * The accepted value is returned with any trailing slash removed, so
	 * callers can append `/api/v1/...` unconditionally.
	 *
	 * Split out from {@see self::override()} purely as a test seam: PHP cannot
	 * undefine a constant, so a test that flipped the real `WP_DEBUG` would
	 * poison every case after it. Passing `$debug` in keeps both branches
	 * reachable from a plain unit test.
	 *
	 * @param string $constant Constant name, e.g. `EVENTRISE_API_BASE_OVERRIDE`.
	 * @param bool   $debug    Whether debug mode is active (`WP_DEBUG`).
	 * @return string Normalized override URL, or `''` when there is none to honour.
	 */
	private static function resolve_override( string $constant, bool $debug ): string {
		if ( ! $debug || ! defined( $constant ) ) {
			return '';
		}

		$value = constant( $constant );
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );
		if ( '' === $value || 1 !== preg_match( '~^https?://~i', $value ) ) {
			return '';
		}

		return rtrim( $value, '/' );
	}
}
