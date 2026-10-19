<?php
/**
 * Data loading and shaping for the Events block.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

use Eventrise\Plugin\Api\Api_Client;
use Eventrise\Plugin\Helpers\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches everything the Events block renders and shapes it into buckets.
 *
 * One organization slug in, four lists out — `all`, `upcoming`, `past` and
 * `featured` — each already normalized by {@see Normalizer} so the markup
 * classes never touch a raw API row.
 *
 * Two failure policies, deliberately different:
 *
 * 1. **The event list is load-bearing.** A `WP_Error` from
 *    `Api_Client::get_public_events()` is returned untouched: without it there
 *    is no block to draw, and the caller decides whether to show an admin
 *    notice or nothing at all.
 * 2. **The featured strip is decoration.** ANY `WP_Error` from
 *    `Api_Client::get_featured_events()` — a disabled landing page (404), a
 *    key that is not allow-listed (403), an outage — degrades to an empty
 *    `featured` list. A missing strip is a normal state, not an error.
 *
 * Time is injected as `$now` rather than read from the clock so the whole
 * render agrees on one instant and tests are deterministic. "Past" is decided
 * on the event's END when it has one, so a multi-day conference stays in
 * `upcoming` while it is running.
 */
final class Data_Loader {

	/**
	 * Number of events requested from the public list endpoint in one call.
	 *
	 * Matches the API's documented `limit` ceiling — the block renders one
	 * page of results and never paginates, so asking for the maximum is the
	 * only way to see a full catalog.
	 */
	const LIST_LIMIT = 100;

	/**
	 * Hard cap on how many featured events the strip renders.
	 *
	 * The endpoint is already asked for three; this is the belt to that
	 * braces, so a future server-side change can never blow out the layout.
	 */
	private const FEATURED_LIMIT = 3;

	/**
	 * Fetches and normalizes everything the Events block needs.
	 *
	 * @param string     $org_slug      Organization slug (or UUID — the API accepts either).
	 * @param Api_Client $client        Client used for both reads.
	 * @param int        $now           Unix timestamp treated as "now" for the past/upcoming split.
	 * @param bool       $with_featured Whether to request the featured strip at all.
	 * @param string     $web_base      Web app base URL, no trailing slash.
	 * @param string     $checkout_base Checkout app base URL, no trailing slash.
	 * @param int        $height        Modal iframe height, already sanitized.
	 * @return array{all: list<array>, upcoming: list<array>, past: list<array>, featured: list<array>}|\WP_Error
	 *         Four lists — `all` ascending by start, `upcoming` ascending,
	 *         `past` descending (most recent first), `featured` in API order —
	 *         or the list endpoint's WP_Error.
	 */
	public static function load(
		string $org_slug,
		Api_Client $client,
		int $now,
		bool $with_featured,
		string $web_base,
		string $checkout_base,
		int $height
	) {
		$slug = Sanitizer::slug( $org_slug );

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'The Eventrise organization slug is missing or not valid.', 'eventrise' )
			);
		}

		$rows = $client->get_public_events(
			$slug,
			array(
				'limit'    => self::LIST_LIMIT,
				'offset'   => 0,
				'sort_by'  => 'start_date',
				'sort_dir' => 'desc',
			)
		);

		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$all       = self::sort_by_start( self::normalize_rows( $rows, $now, $web_base, $checkout_base, $height, $slug ), 'asc' );
		$partition = self::partition( $all, $now );
		$featured  = array();

		if ( $with_featured ) {
			$featured_rows = $client->get_featured_events( $slug );

			// Deliberately swallowed: a disabled landing page, an unlisted API
			// key and an upstream outage are all "no featured strip", never a
			// reason to fail the block.
			if ( ! is_wp_error( $featured_rows ) ) {
				$featured = self::merge_featured(
					$featured_rows,
					self::index_by_id( $all ),
					$now,
					$web_base,
					$checkout_base,
					$height,
					$slug
				);
			}
		}

		return array(
			'all'      => $all,
			'upcoming' => $partition['upcoming'],
			'past'     => $partition['past'],
			'featured' => $featured,
		);
	}

	/**
	 * Normalizes a list of raw API rows, dropping everything unusable.
	 *
	 * Non-array entries are skipped and rows {@see Normalizer::normalize()}
	 * rejects are dropped, so the result is always a clean list — the block
	 * renders one event fewer rather than a broken card.
	 *
	 * @param array  $rows          Raw event rows from the public API.
	 * @param int    $now           Unix timestamp treated as "now".
	 * @param string $web_base      Web app base URL, no trailing slash.
	 * @param string $checkout_base Checkout app base URL, no trailing slash.
	 * @param int    $height        Modal iframe height, already sanitized.
	 * @param string $org_slug      Organization the rows were read for; names the event page path.
	 * @return list<array> Normalized view models, input order preserved, each with `is_past` resolved.
	 */
	public static function normalize_rows( array $rows, int $now, string $web_base, string $checkout_base, int $height, string $org_slug = '' ): array {
		$events = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$event = Normalizer::normalize( $row, $web_base, $checkout_base, $height, $org_slug );

			if ( null === $event ) {
				continue;
			}

			$event['is_past'] = self::is_past( $event, $now );
			$events[]         = $event;
		}

		return $events;
	}

	/**
	 * Splits normalized events into what is still to come and what is over.
	 *
	 * The boundary is exclusive: an event whose effective end lands exactly on
	 * `$now` is still `upcoming`, because it is happening right now.
	 *
	 * @param array $events Normalized view models.
	 * @param int   $now    Unix timestamp treated as "now".
	 * @return array{upcoming: list<array>, past: list<array>} Upcoming ascending, past descending.
	 */
	public static function partition( array $events, int $now ): array {
		$upcoming = array();
		$past     = array();

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			if ( self::is_past( $event, $now ) ) {
				$past[] = $event;
				continue;
			}

			$upcoming[] = $event;
		}

		return array(
			'upcoming' => self::sort_by_start( $upcoming, 'asc' ),
			'past'     => self::sort_by_start( $past, 'desc' ),
		);
	}

	/**
	 * Groups normalized events under their local calendar day.
	 *
	 * The key is the event's OWN day (`date_key`, produced in the event's
	 * timezone), so a Tokyo morning and a New York evening that share a UTC
	 * instant still head up different sections. Order inside a group is the
	 * order the caller passed in — sort before grouping, not after.
	 *
	 * @param array  $events Normalized view models.
	 * @param string $order  `asc` (default) or `desc` — the order of the GROUPS.
	 * @return list<array{date_key: string, date_label: string, events: list<array>}> Day groups.
	 */
	public static function group_by_day( array $events, string $order = 'asc' ): array {
		$groups = array();

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$key = isset( $event['date_key'] ) && is_string( $event['date_key'] ) ? $event['date_key'] : '';

			if ( '' === $key ) {
				continue;
			}

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'date_key'   => $key,
					'date_label' => isset( $event['date_label'] ) && is_string( $event['date_label'] ) ? $event['date_label'] : '',
					'events'     => array(),
				);
			}

			$groups[ $key ]['events'][] = $event;
		}//end foreach

		// `date_key` is `Y-m-d`, so lexical order IS chronological order.
		if ( 'desc' === $order ) {
			krsort( $groups, SORT_STRING );
		} else {
			ksort( $groups, SORT_STRING );
		}

		return array_values( $groups );
	}

	/**
	 * Turns featured rows into view models, borrowing what the nested payload lacks.
	 *
	 * A featured row nests its own `event` object, and that object carries no
	 * `venues` — the landing-page endpoint does not expand them. The plain
	 * events list does, so when the same event id appears in both we lift its
	 * location (and its image, when the featured copy has none) across. An
	 * event that is featured but absent from the list still renders; it just
	 * shows no location line.
	 *
	 * @param array  $featured_rows Rows from `Api_Client::get_featured_events()`.
	 * @param array  $all_by_id     Normalized list events keyed by id, from {@see index_by_id()}.
	 * @param int    $now           Unix timestamp treated as "now".
	 * @param string $web_base      Web app base URL, no trailing slash.
	 * @param string $checkout_base Checkout app base URL, no trailing slash.
	 * @param int    $height        Modal iframe height, already sanitized.
	 * @param string $org_slug      Organization the rows were read for; names the event page path.
	 * @return list<array> At most three view models, in the order the API returned them.
	 */
	public static function merge_featured(
		array $featured_rows,
		array $all_by_id,
		int $now,
		string $web_base,
		string $checkout_base,
		int $height,
		string $org_slug = ''
	): array {
		$featured = array();

		foreach ( $featured_rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['event'] ) || ! is_array( $row['event'] ) ) {
				continue;
			}

			$event = Normalizer::normalize( $row['event'], $web_base, $checkout_base, $height, $org_slug );

			if ( null === $event ) {
				continue;
			}

			$event['is_past'] = self::is_past( $event, $now );
			$id               = isset( $event['id'] ) && is_scalar( $event['id'] ) ? (string) $event['id'] : '';
			$source           = '' !== $id && isset( $all_by_id[ $id ] ) && is_array( $all_by_id[ $id ] ) ? $all_by_id[ $id ] : null;

			if ( null !== $source ) {
				$location = isset( $source['location'] ) && is_string( $source['location'] ) ? $source['location'] : '';

				if ( '' !== $location ) {
					$event['location'] = $location;
				}

				$image = isset( $source['image_url'] ) && is_string( $source['image_url'] ) ? $source['image_url'] : '';

				if ( '' !== $image && ( ! isset( $event['image_url'] ) || '' === $event['image_url'] ) ) {
					$event['image_url'] = $image;
				}
			}

			$featured[] = $event;

			if ( count( $featured ) >= self::FEATURED_LIMIT ) {
				break;
			}
		}//end foreach

		return $featured;
	}

	/**
	 * Indexes normalized events by their id for O(1) lookups.
	 *
	 * Later duplicates win, which is what a caller merging a re-fetch expects.
	 * Rows without a usable id are skipped rather than bucketed under `''`.
	 *
	 * @param array $events Normalized view models.
	 * @return array<string, array> Events keyed by id.
	 */
	public static function index_by_id( array $events ): array {
		$indexed = array();

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$id = isset( $event['id'] ) && is_scalar( $event['id'] ) ? (string) $event['id'] : '';

			if ( '' === $id ) {
				continue;
			}

			$indexed[ $id ] = $event;
		}

		return $indexed;
	}

	/**
	 * Whether an event is over as of `$now`.
	 *
	 * Uses the end timestamp when the row has one and the start otherwise, so
	 * an in-progress multi-day event is not filed under "past" on day two.
	 *
	 * @param array $event Normalized view model.
	 * @param int   $now   Unix timestamp treated as "now".
	 * @return bool True when the event's effective end is strictly before `$now`.
	 */
	private static function is_past( array $event, int $now ): bool {
		return self::effective_end( $event ) < $now;
	}

	/**
	 * Reads the timestamp an event is judged "over" by: `end_ts` if present, else `start_ts`.
	 *
	 * @param array $event Normalized view model.
	 * @return int Unix timestamp, or 0 when the row carries neither.
	 */
	private static function effective_end( array $event ): int {
		if ( isset( $event['end_ts'] ) && is_numeric( $event['end_ts'] ) ) {
			return (int) $event['end_ts'];
		}

		return self::start_ts( $event );
	}

	/**
	 * Reads an event's start timestamp defensively.
	 *
	 * @param array $event Normalized view model.
	 * @return int Unix timestamp, or 0 when absent or non-numeric.
	 */
	private static function start_ts( array $event ): int {
		return isset( $event['start_ts'] ) && is_numeric( $event['start_ts'] ) ? (int) $event['start_ts'] : 0;
	}

	/**
	 * Reads an event's name defensively, for use as a sort tiebreaker.
	 *
	 * @param array $event Normalized view model.
	 * @return string Name, or an empty string when absent or non-scalar.
	 */
	private static function name( array $event ): string {
		return isset( $event['name'] ) && is_scalar( $event['name'] ) ? (string) $event['name'] : '';
	}

	/**
	 * Sorts events by start timestamp, breaking ties on name.
	 *
	 * The name tiebreak is always ascending, in both directions, so two events
	 * starting on the same instant keep a stable, reproducible order instead of
	 * depending on PHP's unstable-sort implementation details.
	 *
	 * @param array  $events Normalized view models.
	 * @param string $order  `asc` or `desc`.
	 * @return list<array> Sorted list.
	 */
	private static function sort_by_start( array $events, string $order ): array {
		$events    = array_values( $events );
		$direction = 'desc' === $order ? -1 : 1;

		usort(
			$events,
			static function ( $left, $right ) use ( $direction ) {
				$left  = is_array( $left ) ? $left : array();
				$right = is_array( $right ) ? $right : array();

				$compared = self::start_ts( $left ) <=> self::start_ts( $right );

				if ( 0 !== $compared ) {
					return $direction * $compared;
				}

				return strcmp( self::name( $left ), self::name( $right ) );
			}
		);

		return $events;
	}
}
