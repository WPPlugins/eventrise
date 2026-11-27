<?php
/**
 * REST handlers for the /events list and /events/{id} detail routes.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rest;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Api\Api_Client;
use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Events\On_Sale;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Events-scoped REST handlers.
 *
 * Pulls events for the configured org through `Api_Client`. The `search` arg is
 * applied client-side (case-insensitive substring match against `name`) so we
 * don't have to assume the upstream API supports it.
 */
class Rest_Events {

	use Rest_Config_Trait;

	/**
	 * Cache-Control max-age (seconds) for GET responses.
	 *
	 * @var int
	 */
	const CACHE_MAX_AGE = 60;

	/**
	 * Settings option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'eventrise_settings';

	/**
	 * API client.
	 *
	 * @var Api_Client
	 */
	private $api;

	/**
	 * Constructor.
	 *
	 * @param Api_Client $api API client.
	 */
	public function __construct( Api_Client $api ) {
		$this->api = $api;
	}

	/**
	 * GET /eventrise/v1/events — list events for the configured org.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_events( WP_REST_Request $request ) {
		$slug = $this->get_configured_slug();

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_no_org',
				__( 'Set up your organization in Settings → Eventrise first.', 'eventrise' ),
				array( 'status' => 404 )
			);
		}

		$args = array(
			'limit'    => (int) $request->get_param( 'limit' ),
			'offset'   => (int) $request->get_param( 'offset' ),
			'sort_by'  => (string) $request->get_param( 'sort_by' ),
			'sort_dir' => (string) $request->get_param( 'sort_dir' ),
		);

		$search = $request->get_param( 'search' );
		if ( null !== $search && '' !== $search ) {
			$args['search'] = sanitize_text_field( (string) $search );
		}

		$upcoming = (bool) $request->get_param( 'upcoming' );

		// `upcoming` is the event picker's read: the public catalog (never the
		// organizer endpoint, which also lists drafts), newest page first so
		// upcoming events are in it, then only what a visitor can buy,
		// soonest first.
		$result = $upcoming
			? $this->api->get_public_events(
				$slug,
				array(
					'limit'    => 100,
					'offset'   => 0,
					'sort_by'  => 'start_date',
					'sort_dir' => 'desc',
				)
			)
			: $this->api->get_events( $slug, $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Both reads hand back the unwrapped data array. The projection loop
		// below skips entries that aren't event objects.
		$events = $upcoming
			? array_slice( On_Sale::sort_by_start( On_Sale::filter( (array) $result, time() ) ), 0, max( 1, $args['limit'] ) )
			: $result;

		if ( isset( $args['search'] ) ) {
			$events = $this->filter_by_search( $events, $args['search'] );
		}

		$projected = array();
		foreach ( $events as $event ) {
			if ( is_array( $event ) ) {
				$projected[] = $this->project_event( $event );
			}
		}

		$response = new WP_REST_Response(
			array(
				'events' => $projected,
				'count'  => count( $projected ),
			),
			200
		);
		$response->header( 'Cache-Control', 'max-age=' . self::CACHE_MAX_AGE );

		return $response;
	}

	/**
	 * GET /eventrise/v1/events/{id} — single event detail.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_event( WP_REST_Request $request ) {
		$slug = $this->get_configured_slug();

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_no_org',
				__( 'Set up your organization in Settings → Eventrise first.', 'eventrise' ),
				array( 'status' => 404 )
			);
		}

		$raw_id = (string) $request->get_param( 'id' );

		$event_id = $this->sanitize_event_id( $raw_id );

		if ( '' === $event_id ) {
			return new WP_Error(
				'eventrise_invalid_event_id',
				__( 'That event ID isn\'t valid.', 'eventrise' ),
				array( 'status' => 400 )
			);
		}

		$event = $this->api->get_event( $slug, $event_id );

		if ( is_wp_error( $event ) ) {
			return $event;
		}

		$response = new WP_REST_Response( $this->project_event( (array) $event ), 200 );
		$response->header( 'Cache-Control', 'max-age=' . self::CACHE_MAX_AGE );

		return $response;
	}

	/**
	 * Whitelist the event payload to fields the editor + admin UI consume.
	 *
	 * Stops accidental leakage of upstream-internal fields if/when they show up
	 * in the API (provider-specific IDs, audit timestamps, etc.).
	 *
	 * @param array $event Raw event payload.
	 * @return array Projected payload with only the allow-listed keys.
	 */
	private function project_event( array $event ): array {
		$allow = array(
			'id',
			'slug',
			'name',
			'status',
			'kind',
			'start_date',
			'end_date',
			'short_description',
			'image_url',
			'timezone',
			'is_seatmaps_enabled',
		);

		return array_intersect_key( $event, array_flip( $allow ) );
	}

	/**
	 * Sanitize an event id, preferring `Sanitizer::event_id` if available.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function sanitize_event_id( string $value ): string {
		return Sanitizer::event_id( $value );
	}

	/**
	 * Apply a case-insensitive substring filter against each event's `name`.
	 *
	 * Uses multibyte-aware lowercasing so non-ASCII names match across case
	 * variants (e.g. "Ö" / "ö", "İ" / "i"). Falls back to `mb_strtolower` +
	 * `strpos` when `mb_stripos` isn't available.
	 *
	 * @param array  $events Events list.
	 * @param string $search Search term (already sanitized).
	 * @return array
	 */
	private function filter_by_search( array $events, string $search ): array {
		$has_mb_stripos = function_exists( 'mb_stripos' );
		$has_mb_lower   = function_exists( 'mb_strtolower' );

		$needle = $has_mb_lower ? mb_strtolower( $search, 'UTF-8' ) : strtolower( $search );

		if ( '' === $needle ) {
			return $events;
		}

		$matches = array();

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$name = isset( $event['name'] ) ? (string) $event['name'] : '';

			if ( '' === $name ) {
				continue;
			}

			if ( $has_mb_stripos ) {
				$found = false !== mb_stripos( $name, $search, 0, 'UTF-8' );
			} else {
				$haystack = $has_mb_lower ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
				$found    = false !== strpos( $haystack, $needle );
			}

			if ( $found ) {
				$matches[] = $event;
			}
		}//end foreach

		return $matches;
	}
}
