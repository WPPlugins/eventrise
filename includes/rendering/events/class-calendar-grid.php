<?php
/**
 * Month-calendar grid model.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the data model behind the "Eventrise Events" block's month view.
 *
 * This class is pure model: it computes cells, weeks, navigation targets and
 * bounds, and it never emits markup or escapes anything — that is the
 * renderer's job.
 *
 * Two timezones are deliberately kept apart:
 *
 * - **The event's own timezone** decides which calendar day an event belongs
 *   to. That decision has already been made upstream: every view-model row
 *   arrives with a `date_key` (`Y-m-d`) computed in the event's timezone, and
 *   this class only ever compares those strings.
 * - **UTC** is used for the grid arithmetic itself. The grid is a wall of
 *   calendar dates with no time-of-day component, so building it in a
 *   DST-free zone keeps every day exactly 86400 seconds long and guarantees
 *   that no cell can be skipped or duplicated by a clock change.
 */
final class Calendar_Grid {

	/**
	 * Lowest year the grid will build.
	 *
	 * Below this the Unix epoch starts producing negative timestamps on
	 * 32-bit builds, and no real event lives there.
	 */
	private const MIN_YEAR = 1970;

	/**
	 * Highest year the grid will build.
	 */
	private const MAX_YEAR = 2100;

	/**
	 * Seconds in a UTC day.
	 *
	 * UTC never observes DST, so this is exact for the date arithmetic below.
	 */
	private const SECONDS_PER_DAY = 86400;

	/**
	 * Decide which month the calendar should open on.
	 *
	 * Preference order: the first upcoming event's month, then the most recent
	 * past event's month, then the month "now" falls in for the supplied
	 * timezone. Rows whose `date_key` is missing or unparseable are skipped, so
	 * a single malformed row cannot decide the view.
	 *
	 * @param array        $upcoming Upcoming event view models, sorted ascending by start.
	 * @param array        $past     Past event view models, sorted descending (most recent first).
	 * @param int          $now      Current Unix timestamp.
	 * @param DateTimeZone $tz       Timezone that decides what "this month" means.
	 * @return array{year:int, month:int} Year and month (1-12).
	 */
	public static function initial_month( array $upcoming, array $past, int $now, DateTimeZone $tz ): array {
		$from_upcoming = self::first_month_in( $upcoming );
		if ( null !== $from_upcoming ) {
			return $from_upcoming;
		}

		$from_past = self::first_month_in( $past );
		if ( null !== $from_past ) {
			return $from_past;
		}

		return self::month_of( $now, $tz );
	}

	/**
	 * Build a Sunday-first grid of whole weeks for one month.
	 *
	 * The result always covers 4, 5 or 6 whole weeks (28, 35 or 42 cells): the
	 * month is padded at the front with the trailing days of the previous month
	 * and at the back with the leading days of the next one, so the caller can
	 * chunk it into rows of seven without a remainder.
	 *
	 * @param int $year  Four-digit year.
	 * @param int $month Month, 1-12.
	 * @return list<array{date_key:string, day:int, in_month:bool}> Cells in calendar order.
	 * @throws InvalidArgumentException When the year or month is out of range.
	 */
	public static function cells( int $year, int $month ): array {
		self::assert_month( $year, $month );

		$first  = new DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ), new DateTimeZone( 'UTC' ) );
		$offset = (int) $first->format( 'w' );
		$days   = (int) $first->format( 't' );
		$count  = (int) ceil( ( $offset + $days ) / 7 ) * 7;

		// Timestamp of the first cell — `$offset` days before the 1st.
		//
		// `setTimestamp()` is used rather than `modify( '+N days' )` because
		// `modify()` returns `false` on failure prior to PHP 8.3, which would
		// force a branch here that can never be taken on newer runtimes. In
		// UTC the two are equivalent: there is no DST to skip over.
		$start = $first->getTimestamp() - ( $offset * self::SECONDS_PER_DAY );

		$cells = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$date = $first->setTimestamp( $start + ( $i * self::SECONDS_PER_DAY ) );

			$cells[] = array(
				'date_key' => $date->format( 'Y-m-d' ),
				'day'      => (int) $date->format( 'j' ),
				'in_month' => ( (int) $date->format( 'n' ) === $month && (int) $date->format( 'Y' ) === $year ),
			);
		}

		return $cells;
	}

	/**
	 * Group event view models by their `date_key`.
	 *
	 * Input order is preserved both between keys and within each key, so a
	 * caller that sorted by start time gets day buckets that are still sorted.
	 * Rows that are not arrays, or that carry no usable `date_key`, are
	 * dropped — they have no day to belong to.
	 *
	 * @param array $events Event view models.
	 * @return array<string, list<array>> Events keyed by `Y-m-d`.
	 */
	public static function index_by_date_key( array $events ): array {
		$index = array();

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['date_key'] ) || ! is_string( $event['date_key'] ) ) {
				continue;
			}

			$key = $event['date_key'];
			if ( '' === $key ) {
				continue;
			}

			if ( ! isset( $index[ $key ] ) ) {
				$index[ $key ] = array();
			}

			$index[ $key ][] = $event;
		}

		return $index;
	}

	/**
	 * Build the full view model for one month.
	 *
	 * @param int    $year      Four-digit year.
	 * @param int    $month     Month, 1-12.
	 * @param array  $events    Event view models to place on the grid.
	 * @param string $today_key Today's `Y-m-d` in the viewer's timezone, or '' to mark no cell.
	 * @return array{year:int, month:int, key:string, label:string, weekdays:list<string>, weeks:list<list<array{date_key:string, day:int, in_month:bool, is_today:bool, events:list<array>}>>} The month, its label, weekday headings and its weeks.
	 * @throws InvalidArgumentException When the year or month is out of range.
	 */
	public static function view_model( int $year, int $month, array $events, string $today_key = '' ): array {
		self::assert_month( $year, $month );

		$index = self::index_by_date_key( $events );

		$cells = array();
		foreach ( self::cells( $year, $month ) as $cell ) {
			$key = $cell['date_key'];

			$cells[] = array(
				'date_key' => $key,
				'day'      => $cell['day'],
				'in_month' => $cell['in_month'],
				'is_today' => ( $key === $today_key ),
				'events'   => isset( $index[ $key ] ) ? $index[ $key ] : array(),
			);
		}

		return array(
			'year'     => $year,
			'month'    => $month,
			'key'      => self::month_key( $year, $month ),
			'label'    => Date_Formatter::month_label( $year, $month ),
			'weekdays' => Date_Formatter::weekday_labels(),
			'weeks'    => array_chunk( $cells, 7 ),
		);
	}

	/**
	 * The month before the given one, rolling back across January.
	 *
	 * The result is arithmetic only — stepping back from January 1970 yields
	 * December 1969, which {@see self::cells()} will refuse. Callers keep
	 * navigation inside {@see self::bounds()}.
	 *
	 * @param int $year  Four-digit year.
	 * @param int $month Month, 1-12.
	 * @return array{year:int, month:int} The previous month.
	 * @throws InvalidArgumentException When the year or month is out of range.
	 */
	public static function previous_month( int $year, int $month ): array {
		self::assert_month( $year, $month );

		if ( 1 === $month ) {
			return array(
				'year'  => $year - 1,
				'month' => 12,
			);
		}

		return array(
			'year'  => $year,
			'month' => $month - 1,
		);
	}

	/**
	 * The month after the given one, rolling forward across December.
	 *
	 * @param int $year  Four-digit year.
	 * @param int $month Month, 1-12.
	 * @return array{year:int, month:int} The next month.
	 * @throws InvalidArgumentException When the year or month is out of range.
	 */
	public static function next_month( int $year, int $month ): array {
		self::assert_month( $year, $month );

		if ( 12 === $month ) {
			return array(
				'year'  => $year + 1,
				'month' => 1,
			);
		}

		return array(
			'year'  => $year,
			'month' => $month + 1,
		);
	}

	/**
	 * The range of months navigation may reach.
	 *
	 * Spans from the earliest of (first event month, today's month) to the
	 * latest of (last event month, today's month), so the viewer can always
	 * walk back to today and can never walk past the data. With no events the
	 * range collapses to today's month; with neither events nor a today key
	 * both ends are empty strings and the caller should hide navigation.
	 *
	 * @param array  $events    Event view models.
	 * @param string $today_key Today's `Y-m-d`, or '' when unknown.
	 * @return array{min:string, max:string} Inclusive `Y-m` bounds.
	 */
	public static function bounds( array $events, string $today_key ): array {
		$months = array();

		$today_month = self::month_prefix( $today_key );
		if ( '' !== $today_month ) {
			$months[] = $today_month;
		}

		foreach ( self::index_by_date_key( $events ) as $date_key => $unused ) {
			$month = self::month_prefix( $date_key );
			if ( '' !== $month ) {
				$months[] = $month;
			}
		}

		if ( array() === $months ) {
			return array(
				'min' => '',
				'max' => '',
			);
		}

		// `Y-m` keys are fixed-width and zero-padded, so lexical order is
		// chronological order.
		return array(
			'min' => (string) min( $months ),
			'max' => (string) max( $months ),
		);
	}

	/**
	 * Format a year and month as the canonical `Y-m` key.
	 *
	 * Deliberately unvalidated: it is a formatter, and it has to be able to
	 * render the out-of-range results {@see self::previous_month()} and
	 * {@see self::next_month()} can produce at the ends of the range.
	 *
	 * @param int $year  Four-digit year.
	 * @param int $month Month, 1-12.
	 * @return string Zero-padded `Y-m` key.
	 */
	public static function month_key( int $year, int $month ): string {
		return sprintf( '%04d-%02d', $year, $month );
	}

	/**
	 * First parseable month among a list of event view models.
	 *
	 * @param array $events Event view models.
	 * @return array{year:int, month:int}|null The month, or null when no row carries a usable `date_key`.
	 */
	private static function first_month_in( array $events ): ?array {
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['date_key'] ) || ! is_string( $event['date_key'] ) ) {
				continue;
			}

			$parsed = sscanf( $event['date_key'], '%4d-%2d' );
			if ( ! is_array( $parsed ) || ! isset( $parsed[0], $parsed[1] ) ) {
				continue;
			}

			$year  = (int) $parsed[0];
			$month = (int) $parsed[1];

			if ( self::is_valid_month( $year, $month ) ) {
				return array(
					'year'  => $year,
					'month' => $month,
				);
			}
		}

		return null;
	}

	/**
	 * The year and month a timestamp falls in for a given timezone.
	 *
	 * @param int          $timestamp Unix timestamp.
	 * @param DateTimeZone $tz        Timezone to resolve the timestamp in.
	 * @return array{year:int, month:int} Year and month (1-12).
	 */
	private static function month_of( int $timestamp, DateTimeZone $tz ): array {
		$stamp = wp_date( 'Y-n', $timestamp, $tz );

		if ( is_string( $stamp ) ) {
			$parsed = sscanf( $stamp, '%4d-%2d' );
			if ( is_array( $parsed ) && isset( $parsed[0], $parsed[1] ) ) {
				return array(
					'year'  => (int) $parsed[0],
					'month' => (int) $parsed[1],
				);
			}
		}

		// `wp_date()` only fails when it cannot build a date at all; fall back
		// to the same conversion done locally so the calendar always opens.
		$local = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $tz );

		return array(
			'year'  => (int) $local->format( 'Y' ),
			'month' => (int) $local->format( 'n' ),
		);
	}

	/**
	 * Extract the `Y-m` prefix of a `Y-m-d` key.
	 *
	 * @param string $date_key Date key to read.
	 * @return string The `Y-m` prefix, or '' when the key is not a date key.
	 */
	private static function month_prefix( string $date_key ): string {
		$matches = array();
		if ( 1 !== preg_match( '/^(\d{4}-\d{2})-\d{2}$/', $date_key, $matches ) ) {
			return '';
		}

		return $matches[1];
	}

	/**
	 * Whether a year/month pair is inside the supported range.
	 *
	 * @param int $year  Four-digit year.
	 * @param int $month Month, 1-12.
	 * @return bool True when the pair can be rendered.
	 */
	private static function is_valid_month( int $year, int $month ): bool {
		return $month >= 1 && $month <= 12 && $year >= self::MIN_YEAR && $year <= self::MAX_YEAR;
	}

	/**
	 * Reject a year/month pair outside the supported range.
	 *
	 * @param int $year  Four-digit year.
	 * @param int $month Month, 1-12.
	 * @return void
	 * @throws InvalidArgumentException When the pair cannot be rendered.
	 */
	private static function assert_month( int $year, int $month ): void {
		if ( self::is_valid_month( $year, $month ) ) {
			return;
		}

		$message = sprintf(
			'Calendar_Grid: month %1$d of year %2$d is out of range (month 1-12, year %3$d-%4$d).',
			$month,
			$year,
			self::MIN_YEAR,
			self::MAX_YEAR
		);

		throw new InvalidArgumentException( esc_html( $message ) );
	}
}
