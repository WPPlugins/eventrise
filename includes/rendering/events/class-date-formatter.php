<?php
/**
 * Timezone-aware date formatting helpers for the Events block.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Formats Eventrise event timestamps in the event's own timezone.
 *
 * Every value the Events block renders — the grouping key for a day, the human
 * label above a list section, the `datetime` attribute on a `<time>` element,
 * the calendar's month and weekday headers — is produced here, so the whole
 * block agrees on one interpretation of "what day is this event on".
 *
 * Two hard rules, both deliberate:
 *
 * 1. **Never** `strtotime()`, `date()` or `current_time()`. Those read PHP's
 *    or the site's timezone, and an event in Tokyo must render on its own
 *    calendar day no matter where the WordPress install thinks it lives.
 *    Only `DateTimeImmutable` and `wp_date()` with an explicit `DateTimeZone`.
 * 2. Bad input never fatals. An unknown IANA name degrades to UTC and an
 *    unparseable timestamp becomes `null`, because the payload comes from a
 *    remote API and a single malformed row must not take the page down.
 */
final class Date_Formatter {

	/**
	 * Resolves an IANA timezone name to a `DateTimeZone`.
	 *
	 * The API sends `timezone` as an IANA identifier, but it may be null,
	 * empty, or (for a legacy row) something PHP does not recognise. All three
	 * fall back to UTC rather than throwing.
	 *
	 * @param string|null $tz IANA timezone name, e.g. `America/New_York`.
	 * @return \DateTimeZone Resolved timezone, or UTC when the name is empty or invalid.
	 */
	public static function timezone( ?string $tz ): DateTimeZone {
		$name = null === $tz ? '' : trim( $tz );

		if ( '' === $name ) {
			return self::utc();
		}

		try {
			return new DateTimeZone( $name );
		} catch ( Exception $e ) {
			return self::utc();
		}
	}

	/**
	 * Parses an ISO-8601 timestamp into a Unix timestamp.
	 *
	 * Handles every shape the API emits — `2026-06-09T02:00:00.000Z`,
	 * `2026-06-09T02:00:00Z` and `2026-06-09T02:00:00+00:00`. A value with no
	 * offset at all is read as UTC so the result never depends on the server's
	 * default timezone.
	 *
	 * @param string|null $iso ISO-8601 timestamp, or null.
	 * @return int|null Unix timestamp, or null when the value is empty or unparseable.
	 */
	public static function parse_ts( ?string $iso ): ?int {
		$value = null === $iso ? '' : trim( $iso );

		if ( '' === $value ) {
			return null;
		}

		try {
			$date = new DateTimeImmutable( $value, self::utc() );
		} catch ( Exception $e ) {
			return null;
		}

		return $date->getTimestamp();
	}

	/**
	 * Builds the sortable day key an event is grouped under.
	 *
	 * @param int           $ts Unix timestamp.
	 * @param \DateTimeZone $tz Timezone to render in.
	 * @return string Day key, e.g. `2026-06-08`.
	 */
	public static function date_key( int $ts, DateTimeZone $tz ): string {
		return (string) wp_date( 'Y-m-d', $ts, $tz );
	}

	/**
	 * Builds the human-readable day label.
	 *
	 * @param int           $ts Unix timestamp.
	 * @param \DateTimeZone $tz Timezone to render in.
	 * @return string Day label, e.g. `June 8, 2026`.
	 */
	public static function date_label( int $ts, DateTimeZone $tz ): string {
		return (string) wp_date( 'F j, Y', $ts, $tz );
	}

	/**
	 * Builds the human-readable time-of-day label.
	 *
	 * @param int           $ts Unix timestamp.
	 * @param \DateTimeZone $tz Timezone to render in.
	 * @return string Time label, e.g. `8:00 AM`.
	 */
	public static function time_label( int $ts, DateTimeZone $tz ): string {
		return (string) wp_date( 'g:i A', $ts, $tz );
	}

	/**
	 * Builds the machine-readable value for a `<time datetime="…">` attribute.
	 *
	 * @param int           $ts Unix timestamp.
	 * @param \DateTimeZone $tz Timezone to render in.
	 * @return string ISO-8601 timestamp including the offset, e.g. `2026-06-08T22:00:00-04:00`.
	 */
	public static function datetime_attr( int $ts, DateTimeZone $tz ): string {
		return (string) wp_date( 'c', $ts, $tz );
	}

	/**
	 * Builds the month key an event is grouped under in calendar view.
	 *
	 * @param int           $ts Unix timestamp.
	 * @param \DateTimeZone $tz Timezone to render in.
	 * @return string Month key, e.g. `2026-06`.
	 */
	public static function month_key( int $ts, DateTimeZone $tz ): string {
		return (string) wp_date( 'Y-m', $ts, $tz );
	}

	/**
	 * Builds the calendar header label for a given year and month.
	 *
	 * Rendered in UTC from a synthetic first-of-month timestamp: the label
	 * names a calendar month, not an instant, so no event timezone applies.
	 *
	 * @param int $year  Four-digit year.
	 * @param int $month Month number, 1-12.
	 * @return string Month label, e.g. `June 2026`.
	 */
	public static function month_label( int $year, int $month ): string {
		return (string) wp_date( 'F Y', (int) gmmktime( 0, 0, 0, $month, 1, $year ), self::utc() );
	}

	/**
	 * Returns the twelve month names, January first.
	 *
	 * Localised through `wp_date()` so a translated site gets translated month
	 * names in the calendar's month picker.
	 *
	 * @return array<int, string> Twelve month names, index 0 = January.
	 */
	public static function month_labels(): array {
		$utc    = self::utc();
		$labels = array();

		for ( $month = 1; $month <= 12; $month++ ) {
			$labels[] = (string) wp_date( 'F', (int) gmmktime( 0, 0, 0, $month, 1, 2026 ), $utc );
		}

		return $labels;
	}

	/**
	 * Returns the seven abbreviated weekday names, Sunday first.
	 *
	 * Anchored on 2026-01-04, which is a Sunday, so the sequence is stable
	 * regardless of the site's `start_of_week` option — the calendar grid
	 * itself is Sunday-first.
	 *
	 * @return array<int, string> Seven weekday abbreviations, index 0 = Sunday.
	 */
	public static function weekday_labels(): array {
		$utc    = self::utc();
		$labels = array();

		for ( $offset = 0; $offset < 7; $offset++ ) {
			$labels[] = (string) wp_date( 'D', (int) gmmktime( 0, 0, 0, 1, 4 + $offset, 2026 ), $utc );
		}

		return $labels;
	}

	/**
	 * Returns the UTC timezone.
	 *
	 * @return \DateTimeZone
	 */
	private static function utc(): DateTimeZone {
		return new DateTimeZone( 'UTC' );
	}
}
