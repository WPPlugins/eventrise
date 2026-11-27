<?php
/**
 * Input sanitization helpers.
 *
 * @package Eventrise\Plugin\Helpers
 */

namespace Eventrise\Plugin\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Static sanitizer helpers for every user-supplied input the plugin accepts.
 *
 * Every method is allowlist-based: invalid input returns an empty / default
 * value rather than a partially-cleaned one. Never bypass these helpers — they
 * are the single source of truth for what the plugin considers a "valid" slug,
 * event id, height, etc.
 */
final class Sanitizer {

	/**
	 * An organization slug from a slug or a pasted eventrise.com link.
	 *
	 * Accepts `linden-hall-live`, `https://eventrise.com/linden-hall-live`,
	 * `eventrise.com/linden-hall-live/some-event` and the old
	 * `app.eventrise.com/organizers/linden-hall-live`. Anything that does not
	 * reduce to a valid slug returns an empty string.
	 *
	 * @param mixed $value Raw input.
	 * @return string Slug, or '' when the value names no organization.
	 */
	public static function organization( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = strtolower( trim( (string) $value ) );

		if ( false === strpos( $value, '/' ) ) {
			return self::slug( $value );
		}

		$value = (string) preg_replace( '~^[a-z][a-z0-9+.-]*://~', '', $value );
		$value = (string) preg_replace( '~[?#].*$~', '', $value );
		$parts = array_values(
			array_filter(
				explode( '/', $value ),
				static function ( string $part ): bool {
					return '' !== $part;
				}
			)
		);

		if ( isset( $parts[0] ) && false !== strpos( $parts[0], '.' ) ) {
			$host = (string) preg_replace( '~:\d+$~', '', (string) array_shift( $parts ) );
			if ( ! in_array( $host, array( 'eventrise.com', 'www.eventrise.com', 'app.eventrise.com' ), true ) ) {
				return '';
			}
		}

		if ( isset( $parts[0] ) && 'organizers' === $parts[0] ) {
			array_shift( $parts );
		}

		return isset( $parts[0] ) ? self::slug( $parts[0] ) : '';
	}

	/**
	 * Sanitizes a slug-like value.
	 *
	 * Returns a lowercase string containing only `a-z`, `0-9`, and `-`, capped
	 * at 100 chars. Anything that doesn't match the allowlist becomes an empty
	 * string — callers should treat empty as "invalid / not provided".
	 *
	 * @param mixed $value Raw input.
	 * @return string Sanitized slug, or empty string if invalid.
	 */
	public static function slug( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );
		$value = sanitize_title( $value );

		if ( '' === $value ) {
			return '';
		}

		if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value ) ) {
			return '';
		}

		if ( strlen( $value ) > 100 ) {
			// Truncating mid-slug can leave a trailing hyphen (e.g. boundary
			// at char 100 lands inside `…-foo`). Strip any leading/trailing
			// hyphens left over so the result still satisfies the slug regex.
			$value = trim( substr( $value, 0, 100 ), '-' );
		}

		if ( '' === $value ) {
			return '';
		}

		return $value;
	}

	/**
	 * Sanitizes an event identifier.
	 *
	 * Accepts either a slug (lowercase a-z/0-9/-) or a UUID-like string of
	 * 8–100 chars matching `[a-zA-Z0-9-]`. Always returns lowercase.
	 *
	 * @param mixed $value Raw input.
	 * @return string Sanitized event id, or empty string if invalid.
	 */
	public static function event_id( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		if ( ! preg_match( '/^[a-zA-Z0-9-]{8,100}$/', $value ) ) {
			return '';
		}

		return strtolower( $value );
	}

	/**
	 * Sanitizes an iframe height value.
	 *
	 * @param mixed $value    Raw input.
	 * @param int   $fallback Fallback height when input is invalid (e.g. 0).
	 * @return int Height clamped to 400..2000.
	 */
	public static function height( $value, int $fallback = 900 ): int {
		$int = absint( $value );

		if ( 0 === $int ) {
			$int = $fallback;
		}

		if ( $int < 400 ) {
			return 400;
		}

		if ( $int > 2000 ) {
			return 2000;
		}

		return $int;
	}

	/**
	 * Sanitizes a checkbox-style boolean.
	 *
	 * Accepts `'1'`, `1`, `true`, `'true'`, `'on'` as truthy. Everything else
	 * (including `null`, `'0'`, `''`, `'off'`, etc.) becomes `false`.
	 *
	 * @param mixed $value Raw input.
	 * @return bool
	 */
	public static function bool( $value ): bool {
		if ( true === $value ) {
			return true;
		}

		if ( is_int( $value ) && 1 === $value ) {
			return true;
		}

		if ( is_string( $value ) ) {
			$lower = strtolower( trim( $value ) );
			if ( '1' === $lower || 'true' === $lower || 'on' === $lower ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sanitizes an Eventrise API key.
	 *
	 * Must match `er_(live|test)_[A-Za-z0-9]{8,200}` exactly; anything else
	 * (including the empty string) becomes empty.
	 *
	 * @param mixed $value Raw input.
	 * @return string Sanitized API key, or empty string if invalid.
	 */
	public static function api_key( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		if ( ! preg_match( '/^er_(live|test)_[A-Za-z0-9]{8,200}$/', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Sanitizes a value against an allowlist.
	 *
	 * @param mixed  $value    Raw input.
	 * @param array  $allowed  Allowed values.
	 * @param string $fallback Fallback when value isn't allowed.
	 * @return string
	 */
	public static function enum( $value, array $allowed, string $fallback = '' ): string {
		if ( ! is_scalar( $value ) ) {
			return $fallback;
		}

		$value = (string) $value;

		if ( in_array( $value, $allowed, true ) ) {
			return $value;
		}

		return $fallback;
	}

	/**
	 * Sanitizes a positive integer with a clamp.
	 *
	 * @param mixed $value    Raw input.
	 * @param int   $max      Inclusive upper bound (default 100).
	 * @param int   $fallback Fallback when input is 0 / invalid.
	 * @return int Integer in 1..$max.
	 */
	public static function positive_int( $value, int $max = 100, int $fallback = 1 ): int {
		$int = absint( $value );

		if ( 0 === $int ) {
			$int = $fallback;
		}

		if ( $int < 1 ) {
			return 1;
		}

		if ( $int > $max ) {
			return $max;
		}

		return $int;
	}

	/**
	 * Sanitizes a promo code for the checkout URL.
	 *
	 * Plain text, trimmed, at most 100 characters. Checkout checks the code
	 * itself; this only keeps markup and control characters out of the URL.
	 *
	 * @param mixed $value Raw input.
	 * @return string Sanitized code, or empty string when none.
	 */
	public static function promo_code( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( sanitize_text_field( (string) $value ) );

		if ( function_exists( 'mb_substr' ) ) {
			return trim( mb_substr( $value, 0, 100 ) );
		}

		return trim( substr( $value, 0, 100 ) );
	}

	/**
	 * Sanitizes a ticket id to preselect in checkout.
	 *
	 * Ticket ids are UUIDs; anything else becomes an empty string.
	 *
	 * @param mixed $value Raw input.
	 * @return string Lowercase UUID, or empty string if invalid.
	 */
	public static function ticket_id( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value ) ) {
			return '';
		}

		return strtolower( $value );
	}

	/**
	 * Sanitizes a ticket quantity to preselect in checkout.
	 *
	 * @param mixed $value Raw input.
	 * @return int Quantity in 1..20, or 0 when none was given.
	 */
	public static function quantity( $value ): int {
		if ( ! is_scalar( $value ) ) {
			return 0;
		}

		$int = absint( $value );

		if ( 0 === $int ) {
			return 0;
		}

		return min( 20, $int );
	}
}
