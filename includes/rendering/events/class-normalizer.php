<?php
/**
 * Event row normalization for the Events block.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

use Eventrise\Plugin\Helpers\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a raw Eventrise API event row into the view model the block renders.
 *
 * The API payload is remote, public, and versionless (see invariant 5 in the
 * workspace CLAUDE.md), so nothing here trusts a key to exist or to hold the
 * type it held yesterday. Every field is read defensively and every row that
 * cannot produce a linkable, dateable event is dropped by returning `null` —
 * the block renders one event fewer rather than a broken card.
 *
 * The returned array is a contract: `Data_Loader` and the markup classes read
 * these exact keys, so add keys freely but never rename or drop one without
 * updating every consumer.
 */
final class Normalizer {

	/**
	 * Default character budget for a card's summary line.
	 */
	private const SUMMARY_LENGTH = 160;

	/**
	 * Normalizes one API event row into the block's view model.
	 *
	 * @param array  $raw           One event row from the public API. Expected keys:
	 *                              `id`, `name`, `slug`, `status`, `sales_ended`,
	 *                              `start_date`, `end_date`, `short_description`,
	 *                              `timezone`, `image_url`, and optionally `venues`.
	 * @param string $web_base      Eventrise web app base URL, no trailing slash, e.g. `https://eventrise.com`.
	 * @param string $checkout_base Checkout app base URL, no trailing slash, e.g. `https://checkout.eventrise.com`.
	 * @param int    $height        Modal iframe height for `data-eventrise-height`, already sanitized.
	 * @param string $org_slug      Slug of the organization the rows were read for. The rows carry
	 *                              none of their own, and the event page lives under it. Empty
	 *                              (or a UUID) links the old `/events/{slug}` URL instead.
	 * @return array<string, mixed>|null View model, or null when the row has no usable slug, name or start date.
	 */
	public static function normalize( array $raw, string $web_base, string $checkout_base, int $height, string $org_slug = '' ): ?array {
		$slug = Sanitizer::slug( isset( $raw['slug'] ) ? $raw['slug'] : '' );

		if ( '' === $slug ) {
			return null;
		}

		$name = self::text( $raw, 'name' );

		if ( '' === $name ) {
			return null;
		}

		$start_ts = Date_Formatter::parse_ts( self::raw_string( $raw, 'start_date' ) );

		if ( null === $start_ts ) {
			return null;
		}

		$timezone = Date_Formatter::timezone( self::raw_string( $raw, 'timezone' ) );
		$status   = self::raw_string( $raw, 'status' ) ?? '';
		$venues   = isset( $raw['venues'] ) && is_array( $raw['venues'] ) ? $raw['venues'] : array();

		$sales_ended = isset( $raw['sales_ended'] ) && true === $raw['sales_ended'];
		$row_org     = Sanitizer::slug( self::raw_string( $raw, 'organization_slug' ) ?? '' );

		return array(
			'id'                => self::identifier( $raw, $slug ),
			'slug'              => $slug,
			'name'              => $name,
			'short_description' => self::truncate( self::raw_string( $raw, 'short_description' ) ?? '', self::SUMMARY_LENGTH ),
			'image_url'         => self::image_url( $raw ),
			'start_ts'          => $start_ts,
			'end_ts'            => Date_Formatter::parse_ts( self::raw_string( $raw, 'end_date' ) ),
			'timezone'          => $timezone->getName(),
			'date_key'          => Date_Formatter::date_key( $start_ts, $timezone ),
			'date_label'        => Date_Formatter::date_label( $start_ts, $timezone ),
			'time_label'        => Date_Formatter::time_label( $start_ts, $timezone ),
			'datetime_attr'     => Date_Formatter::datetime_attr( $start_ts, $timezone ),
			'month_key'         => Date_Formatter::month_key( $start_ts, $timezone ),
			'location'          => self::location( $venues ),
			'status'            => $status,
			'sales_ended'       => $sales_ended,
			// `is_past` is derived from the loader's "now", not from the row —
			// it stays false here so the key is always present in the shape.
			'is_past'           => false,
			'event_url'         => rtrim( $web_base, '/' ) . self::event_path( '' !== $row_org ? $row_org : $org_slug, $slug ),
			'checkout_url'      => rtrim( $checkout_base, '/' ) . '/checkout/' . rawurlencode( $slug ),
			'buy'               => ! $sales_ended && 'PUBLISHED' === $status,
			'height'            => $height,
		);
	}

	/**
	 * The public event page's path: `/{org-slug}/{event-slug}`.
	 *
	 * Rows carry their organization's slug (`organization_slug`), which wins:
	 * the block may name the organization by UUID, which the API takes but no
	 * page is named by. Without a slug the path is the old
	 * `/events/{event-slug}`, which the web answers with a 301 to the same page.
	 *
	 * @param string $org_slug Organization slug, UUID or empty string.
	 * @param string $slug     Event slug, already sanitized.
	 * @return string Path beginning with `/`.
	 */
	public static function event_path( string $org_slug, string $slug ): string {
		$org = Sanitizer::slug( $org_slug );

		if ( '' === $org || 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $org ) ) {
			return '/events/' . rawurlencode( $slug );
		}

		return '/' . rawurlencode( $org ) . '/' . rawurlencode( $slug );
	}

	/**
	 * Derives a single-line location string from an event's venues.
	 *
	 * An event may carry several venues; the one with the lowest `position` is
	 * the primary. When positions are absent we fall back to the order the API
	 * returned. `City, State` is preferred because it is what a visitor scans
	 * for; the venue name is the fallback for online-ish or address-less rows.
	 *
	 * @param array $venues Venue rows, each optionally holding `position`, `city`, `state` and `name`.
	 * @return string Location line, or an empty string when nothing usable is present.
	 */
	public static function location( array $venues ): string {
		$primary  = null;
		$position = null;

		foreach ( $venues as $venue ) {
			if ( ! is_array( $venue ) ) {
				continue;
			}

			$candidate = isset( $venue['position'] ) && is_numeric( $venue['position'] ) ? (int) $venue['position'] : null;

			if ( null === $primary ) {
				$primary  = $venue;
				$position = $candidate;
				continue;
			}

			if ( null === $candidate ) {
				continue;
			}

			if ( null === $position || $candidate < $position ) {
				$primary  = $venue;
				$position = $candidate;
			}
		}//end foreach

		if ( null === $primary ) {
			return '';
		}

		$parts = array();

		foreach ( array( 'city', 'state' ) as $key ) {
			$value = self::text( $primary, $key );

			if ( '' !== $value ) {
				$parts[] = $value;
			}
		}

		if ( array() !== $parts ) {
			return implode( ', ', $parts );
		}

		return self::text( $primary, 'name' );
	}

	/**
	 * Collapses a description to a single plain-text line of at most `$max` characters.
	 *
	 * Multibyte-safe: the cut is measured in characters, and the search for a
	 * word boundary runs on the ASCII space, which can never land inside a
	 * UTF-8 sequence.
	 *
	 * @param string $text Raw description, possibly containing markup and newlines.
	 * @param int    $max  Maximum length in characters.
	 * @return string Truncated plain text, suffixed with a horizontal ellipsis when it was cut.
	 */
	public static function truncate( string $text, int $max = self::SUMMARY_LENGTH ): string {
		$clean = (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) );
		$clean = trim( $clean );

		if ( '' === $clean || $max < 1 ) {
			return '';
		}

		if ( mb_strlen( $clean ) <= $max ) {
			return $clean;
		}

		$cut      = mb_substr( $clean, 0, $max );
		$boundary = strrpos( $cut, ' ' );

		if ( false !== $boundary && $boundary > 0 ) {
			$cut = substr( $cut, 0, $boundary );
		}

		return rtrim( $cut, " \t\n\r\0\x0B,;:-" ) . '…';
	}

	/**
	 * Reads the event id, falling back to the slug when the API omits it.
	 *
	 * @param array  $raw  Raw event row.
	 * @param string $slug Already-sanitized slug.
	 * @return string
	 */
	private static function identifier( array $raw, string $slug ): string {
		if ( isset( $raw['id'] ) && is_scalar( $raw['id'] ) && '' !== (string) $raw['id'] ) {
			return (string) $raw['id'];
		}

		return $slug;
	}

	/**
	 * Reads an image URL, dropping anything that is not an absolute http(s) URL.
	 *
	 * Protocol-relative and `javascript:` values are rejected outright rather
	 * than handed to `esc_url_raw()`, so the block can never emit an `<img>`
	 * pointing at a scheme we did not intend.
	 *
	 * @param array $raw Raw event row.
	 * @return string Absolute http(s) URL, or an empty string.
	 */
	private static function image_url( array $raw ): string {
		$value = self::raw_string( $raw, 'image_url' );

		if ( null === $value ) {
			return '';
		}

		$value = trim( $value );

		if ( 1 !== preg_match( '#^https?://#i', $value ) ) {
			return '';
		}

		return (string) esc_url_raw( $value );
	}

	/**
	 * Reads a key as plain text: tags stripped, whitespace trimmed.
	 *
	 * @param array  $row Source row.
	 * @param string $key Key to read.
	 * @return string Plain text, or an empty string when absent or non-scalar.
	 */
	private static function text( array $row, string $key ): string {
		$value = self::raw_string( $row, $key );

		if ( null === $value ) {
			return '';
		}

		return trim( wp_strip_all_tags( $value ) );
	}

	/**
	 * Reads a key as a raw string without touching its contents.
	 *
	 * @param array  $row Source row.
	 * @param string $key Key to read.
	 * @return string|null Raw string, or null when the key is absent, null, or non-scalar.
	 */
	private static function raw_string( array $row, string $key ): ?string {
		if ( ! isset( $row[ $key ] ) || ! is_scalar( $row[ $key ] ) ) {
			return null;
		}

		return (string) $row[ $key ];
	}
}
