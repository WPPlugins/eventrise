<?php
/**
 * HTTP client for the Eventrise public API.
 *
 * Every outbound HTTP call from the plugin funnels through this class so that
 * caching, error handling, and request defaults stay in one place.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Api;

use Eventrise\Plugin\Helpers\Environment;
use Eventrise\Plugin\Helpers\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only client for `https://api.eventrise.com`.
 */
class Api_Client {

	/**
	 * Cache TTL for organization payloads, in seconds.
	 */
	const TTL_ORG = 600;

	/**
	 * Cache TTL for event list payloads, in seconds.
	 */
	const TTL_EVENTS = 300;

	/**
	 * Cache TTL for event detail payloads, in seconds.
	 */
	const TTL_EVENT = 300;

	/**
	 * Cache TTL for featured-event payloads, in seconds.
	 */
	const TTL_FEATURED = 300;

	/**
	 * Cache TTL for negative (404) responses, in seconds.
	 */
	const TTL_NEGATIVE = 60;

	/**
	 * HTTP request timeout, in seconds.
	 */
	const TIMEOUT = 5;

	/**
	 * Sentinel value cached in place of a payload to mark a 404.
	 */
	const NOT_FOUND_SENTINEL = '__404__';

	/**
	 * Environment override used in place of `Environment::current()` when set.
	 *
	 * Lets callers like `Settings_Validator::sanitize()` resolve URLs against
	 * the *incoming* environment value before the option has been written —
	 * without this, validation calls would race the option update and hit the
	 * previous host. A null override means "follow the option store".
	 *
	 * @var string|null
	 */
	private $environment_override;

	/**
	 * Construct a client, optionally pinned to a specific environment.
	 *
	 * @param string|null $environment_override Optional environment to pin this
	 *                                           client to (one of
	 *                                           {@see Environment::allowed()}).
	 *                                           Null reads the current setting.
	 */
	public function __construct( ?string $environment_override = null ) {
		if ( null !== $environment_override
			&& in_array( $environment_override, Environment::allowed(), true )
		) {
			$this->environment_override = $environment_override;
		}
	}

	/**
	 * Resolve the environment this client is pinned to.
	 */
	private function environment(): string {
		return null !== $this->environment_override
			? $this->environment_override
			: Environment::current();
	}

	/**
	 * Resolve the API base URL for the pinned environment.
	 */
	private function api_base(): string {
		// Resolved through Environment so the WP_DEBUG-only
		// EVENTRISE_API_BASE_OVERRIDE constant applies to every outbound call,
		// including the settings validator's pinned-environment client.
		return Environment::api_base_for( $this->environment() );
	}

	/**
	 * Fetch an organization by slug or FriendlyID.
	 *
	 * @param string $slug Organization slug (or UUID — the API accepts either).
	 * @return array|WP_Error Decoded payload on success, WP_Error on failure.
	 */
	public function get_org( string $slug ) {
		$slug = Sanitizer::slug( $slug );

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'The Eventrise organization slug is missing or not valid.', 'eventrise' )
			);
		}

		return $this->fetch_json(
			$this->api_base() . '/api/v1/organizations/' . rawurlencode( $slug ),
			Cache::key( 'org', $slug, $this->cache_scope() ),
			self::TTL_ORG,
			$slug,
			'eventrise_org_not_found',
			__( 'We couldn\'t find an Eventrise organization with that slug.', 'eventrise' )
		);
	}

	/**
	 * Fetch a paginated list of events for an organization.
	 *
	 * @param string $slug Organization slug.
	 * @param array  $args {
	 *     Optional. Query arguments.
	 *
	 *     @type int    $limit    Number of events to return (1–100). Default 10.
	 *     @type int    $offset   Pagination offset. Default 0.
	 *     @type string $sort_by  One of `name`, `start_date`, `created_at`
	 *                            (legacy `start_at` maps to `start_date`).
	 *                            Default `start_date`.
	 *     @type string $sort_dir One of `asc`, `desc`. Default `asc`.
	 * }
	 * @return array|WP_Error Decoded payload on success, WP_Error on failure.
	 */
	public function get_events( string $slug, array $args = array() ) {
		$slug = Sanitizer::slug( $slug );

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'The Eventrise organization slug is missing or not valid.', 'eventrise' )
			);
		}

		$args = $this->sanitize_event_query_args( $args );

		if ( $this->has_valid_api_key() ) {
			$base  = $this->api_base() . '/api/v1/organizations/' . rawurlencode( $slug ) . '/events';
			$query = array(
				'limit'    => $args['limit'],
				'offset'   => $args['offset'],
				'sort_by'  => $args['sort_by'],
				'sort_dir' => $args['sort_dir'],
			);
		} else {
			// Without an API key we hit the public flat catalog so we get only
			// publicly visible events; the org-scoped path is reserved for
			// authenticated owner reads (which can include private/draft data).
			$base  = $this->api_base() . '/api/v1/events';
			$query = array(
				'organization_id' => $slug,
				'limit'           => $args['limit'],
				'offset'          => $args['offset'],
				'sort_by'         => $args['sort_by'],
				'sort_dir'        => $args['sort_dir'],
			);
		}//end if

		return $this->fetch_json(
			add_query_arg( $query, $base ),
			Cache::key( 'events', $slug, array_merge( $args, $this->cache_scope() ) ),
			self::TTL_EVENTS,
			$slug,
			'eventrise_org_not_found',
			__( 'We couldn\'t find an Eventrise organization with that slug.', 'eventrise' )
		);
	}

	/**
	 * Fetch the public event catalog for an organization.
	 *
	 * Unlike {@see self::get_events()} this never branches on the configured
	 * API key: it always reads the unauthenticated flat catalog
	 * (`/api/v1/events?organization_id=…`) and never sends an `Authorization`
	 * header. Landing-page surfaces render for anonymous visitors, so they must
	 * see exactly what the public sees — and an `er_live_*` key that is not
	 * allow-listed for the organization would earn a 403 rather than a payload.
	 *
	 * @param string $slug Organization slug (or UUID).
	 * @param array  $args {
	 *     Optional. Query arguments.
	 *
	 *     @type int    $limit    Number of events to return (1–100). Default 100.
	 *     @type int    $offset   Pagination offset. Default 0.
	 *     @type string $sort_by  One of `name`, `start_date`, `created_at`
	 *                            (legacy `start_at` maps to `start_date`).
	 *                            Default `start_date`.
	 *     @type string $sort_dir One of `asc`, `desc`. Default `desc`.
	 * }
	 * @return array|WP_Error The unwrapped `data` list of events, or WP_Error.
	 */
	public function get_public_events( string $slug, array $args = array() ) {
		$slug = Sanitizer::slug( $slug );

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'The Eventrise organization slug is missing or not valid.', 'eventrise' )
			);
		}

		$args = $this->sanitize_event_query_args( $args, 100, 'desc' );

		$url = add_query_arg(
			array(
				'organization_id' => $slug,
				'limit'           => $args['limit'],
				'offset'          => $args['offset'],
				'sort_by'         => $args['sort_by'],
				'sort_dir'        => $args['sort_dir'],
			),
			$this->api_base() . '/api/v1/events'
		);

		// The `public` bit keeps this entry distinct from the `get_events()`
		// slot even when the two happen to resolve to the same sanitized args
		// and the same (public) auth scope.
		$cache_key = Cache::key(
			'events',
			$slug,
			array_merge( array( 'public' => 1 ), $args, $this->public_cache_scope() )
		);

		return $this->fetch_json(
			$url,
			$cache_key,
			self::TTL_EVENTS,
			$slug,
			'eventrise_org_not_found',
			__( 'We couldn\'t find an Eventrise organization with that slug.', 'eventrise' ),
			false
		);
	}

	/**
	 * Fetch the organization's curated featured events.
	 *
	 * Reads `GET /api/v1/organizations/{slug}/featured_events?limit=3&offset=0`
	 * with no `Authorization` header — the endpoint answers 403 to a key that
	 * is not allow-listed for the organization, and the plugin has no way to
	 * know whether the configured key belongs to the slug being rendered.
	 *
	 * A disabled landing page answers 404; that is a normal, expected state
	 * rather than an outage, so it is surfaced as
	 * `eventrise_featured_unavailable` and negatively cached like any other
	 * 404 so a disabled org does not generate a request per page view.
	 *
	 * @param string $slug Organization slug (or UUID).
	 * @return array|WP_Error The unwrapped `data` rows (each carrying
	 *                        `event_id`, `position` and a nested `event`), or
	 *                        WP_Error on failure.
	 */
	public function get_featured_events( string $slug ) {
		$slug = Sanitizer::slug( $slug );

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'The Eventrise organization slug is missing or not valid.', 'eventrise' )
			);
		}

		$url = add_query_arg(
			array(
				'limit'  => 3,
				'offset' => 0,
			),
			$this->api_base() . '/api/v1/organizations/' . rawurlencode( $slug ) . '/featured_events'
		);

		return $this->fetch_json(
			$url,
			Cache::key( 'featured', $slug, $this->public_cache_scope() ),
			self::TTL_FEATURED,
			$slug,
			'eventrise_featured_unavailable',
			__( 'This organization doesn\'t have any featured events.', 'eventrise' ),
			false
		);
	}

	/**
	 * Fetch a single event by ID.
	 *
	 * @param string $slug     Organization slug.
	 * @param string $event_id Event ID.
	 * @return array|WP_Error Decoded payload on success, WP_Error on failure.
	 */
	public function get_event( string $slug, string $event_id ) {
		$slug     = Sanitizer::slug( $slug );
		$event_id = Sanitizer::event_id( $event_id );

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'The Eventrise organization slug is missing or not valid.', 'eventrise' )
			);
		}

		if ( '' === $event_id ) {
			return new WP_Error(
				'eventrise_invalid_event_id',
				__( 'The event ID is missing or not valid.', 'eventrise' )
			);
		}

		$url = $this->has_valid_api_key()
			? $this->api_base() . '/api/v1/organizations/' . rawurlencode( $slug ) . '/events/' . rawurlencode( $event_id )
			: $this->api_base() . '/api/v1/events/' . rawurlencode( $event_id );

		return $this->fetch_json(
			$url,
			Cache::key( 'event', $slug, $event_id, $this->cache_scope() ),
			self::TTL_EVENT,
			$slug,
			'eventrise_event_not_found',
			__( 'We couldn\'t find that Eventrise event.', 'eventrise' )
		);
	}

	/**
	 * Run the shared cached-GET pipeline for one endpoint.
	 *
	 * Cache read (including the 404 sentinel) → HTTP → status classification →
	 * JSON decode → envelope unwrap → cache write. Every public method above
	 * differs only in URL, cache slot, TTL, not-found vocabulary and whether
	 * the call may carry an `Authorization` header.
	 *
	 * @param string $url               Fully-built request URL.
	 * @param string $cache_key         Transient key built by {@see Cache::key()}.
	 * @param int    $ttl               TTL for a successful payload, in seconds.
	 * @param string $slug              Organization slug the entry is indexed under.
	 * @param string $not_found_code    WP_Error code used for a 404 (and its sentinel).
	 * @param string $not_found_message Human-readable message for that code.
	 * @param bool   $with_auth         Whether the call may send the API key. Default true.
	 * @return array|WP_Error Unwrapped payload on success, WP_Error on failure.
	 */
	private function fetch_json(
		string $url,
		string $cache_key,
		int $ttl,
		string $slug,
		string $not_found_code,
		string $not_found_message,
		bool $with_auth = true
	) {
		$cached = Cache::get( $cache_key );

		if ( false !== $cached ) {
			if ( self::NOT_FOUND_SENTINEL === $cached ) {
				return $this->log_error(
					new WP_Error(
						$not_found_code,
						$not_found_message,
						array( 'status' => 404 )
					)
				);
			}

			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = wp_remote_get( $url, $this->request_args( $with_auth ) );

		if ( is_wp_error( $response ) ) {
			return $this->log_error(
				new WP_Error(
					'eventrise_api_unreachable',
					$response->get_error_message(),
					array( 'status' => 503 )
				)
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $status >= 500 ) {
			return $this->log_error(
				new WP_Error(
					'eventrise_api_server_error',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'Eventrise is having trouble right now (status %d). Try again in a few minutes.', 'eventrise' ),
						$status
					),
					array( 'status' => $status )
				)
			);
		}

		if ( 404 === $status ) {
			Cache::set( $cache_key, self::NOT_FOUND_SENTINEL, self::TTL_NEGATIVE, $slug );

			return $this->log_error(
				new WP_Error(
					$not_found_code,
					$not_found_message,
					array( 'status' => 404 )
				)
			);
		}

		if ( 200 !== $status ) {
			return $this->log_error(
				new WP_Error(
					'eventrise_api_unexpected_status',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'Eventrise sent an unexpected response (status %d).', 'eventrise' ),
						$status
					),
					array( 'status' => $status )
				)
			);
		}

		$body = $this->decode_body( $response );

		if ( null === $body ) {
			return $this->log_error(
				new WP_Error(
					'eventrise_api_invalid_json',
					__( 'Eventrise sent a response we couldn\'t read.', 'eventrise' ),
					array( 'status' => 502 )
				)
			);
		}

		$payload = $this->unwrap_envelope( $body );

		if ( is_wp_error( $payload ) ) {
			return $this->log_error( $payload );
		}

		Cache::set( $cache_key, $payload, $ttl, $slug );

		return $payload;
	}

	/**
	 * Build the default request arguments shared across every outbound call.
	 *
	 * Filtered through `eventrise_api_request_args` so integrators can append
	 * headers or override the timeout for their environment.
	 *
	 * @param bool $with_auth Whether to attach the configured API key as a
	 *                        bearer token. Pass false for endpoints that must
	 *                        always be read anonymously (the public catalog and
	 *                        featured events answer 403 to a key that is not
	 *                        allow-listed for the organization). Default true.
	 * @return array Arguments suitable for `wp_remote_get()`.
	 */
	private function request_args( bool $with_auth = true ): array {
		$args = array(
			'timeout'    => self::TIMEOUT,
			'user-agent' => sprintf( 'Eventrise-WP/%s; %s', EVENTRISE_VERSION, home_url() ),
			'headers'    => array(
				'Accept' => 'application/json',
			),
		);

		if ( $with_auth ) {
			$key = $this->resolve_api_key();

			if ( '' !== $key ) {
				$args['headers']['Authorization'] = 'Bearer ' . $key;
			}
		}

		/**
		 * Filter the request arguments used for every Eventrise API call.
		 *
		 * @param array $args Arguments passed to `wp_remote_get()`.
		 */
		return apply_filters( 'eventrise_api_request_args', $args );
	}

	/**
	 * Whether the configured Eventrise API key is present and well-formed.
	 *
	 * @return bool True when a key matching `er_(live|test)_…` is set.
	 */
	private function has_valid_api_key(): bool {
		return '' !== $this->resolve_api_key();
	}

	/**
	 * Read the configured API key, sanitize control characters, and validate
	 * its format. Returns an empty string when the key is missing or invalid.
	 *
	 * Stripping CR/LF (and other control whitespace) defeats header injection
	 * via a tampered option value. The format check matches the documented
	 * Eventrise key shape so we never forward garbage upstream.
	 *
	 * @return string Sanitized key, or empty string if absent/invalid.
	 */
	private function resolve_api_key(): string {
		$settings = get_option( 'eventrise_settings', array() );

		if ( ! is_array( $settings ) ) {
			return '';
		}

		$key = isset( $settings['api_key'] ) ? (string) $settings['api_key'] : '';
		$key = (string) preg_replace( '/[\r\n\t\v\f\0]+/', '', $key );

		if ( '' === $key || ! preg_match( '/^er_(live|test)_[A-Za-z0-9]+$/', $key ) ) {
			return '';
		}

		return $key;
	}

	/**
	 * Unwrap the standard `{ success, data, meta }` envelope returned by every
	 * Eventrise API endpoint and surface upstream `success: false` payloads as
	 * WP_Errors.
	 *
	 * - Bodies with `success: false` become `eventrise_api_error` even on 200,
	 *   so a soft-fail upstream doesn't sneak past our HTTP-status checks.
	 * - Bodies with a `data` key return that inner payload; callers receive
	 *   the org object / events list directly without manual unwrapping.
	 * - Bodies that don't follow the envelope are returned as-is so the client
	 *   stays compatible with any future endpoint that diverges from the
	 *   convention.
	 *
	 * @param array $body Decoded JSON body.
	 * @return array|WP_Error Unwrapped payload, or WP_Error when `success: false`.
	 */
	private function unwrap_envelope( array $body ) {
		if ( array_key_exists( 'success', $body ) && false === $body['success'] ) {
			$message = isset( $body['message'] ) && is_string( $body['message'] ) && '' !== $body['message']
				? (string) $body['message']
				: __( 'Eventrise returned an error.', 'eventrise' );

			return new WP_Error( 'eventrise_api_error', $message, array( 'status' => 502 ) );
		}

		if ( array_key_exists( 'data', $body ) && is_array( $body['data'] ) ) {
			return $body['data'];
		}

		return $body;
	}

	/**
	 * Build the cache-scope tuple appended to every cache key.
	 *
	 * Auth mode determines which payload variant the API returns (public vs.
	 * authenticated owner reads), and environment determines which host we
	 * read from at all — the two MUST be part of the cache key, otherwise a
	 * payload fetched in one combination would be served back under another
	 * (e.g. staging events leaking into a production page).
	 *
	 * @return array{auth:string, env:string}
	 */
	private function cache_scope(): array {
		return array(
			'auth' => $this->has_valid_api_key() ? 'authed' : 'public',
			'env'  => $this->environment(),
		);
	}

	/**
	 * Cache scope for endpoints that are always read anonymously.
	 *
	 * Pinning `auth` to `public` (rather than deriving it from the configured
	 * key) keeps a single cache slot for these endpoints: the payload does not
	 * change when a key is added or removed, because the request never carries
	 * one. Environment still participates so staging and production can't
	 * collide.
	 *
	 * @return array{auth:string, env:string}
	 */
	private function public_cache_scope(): array {
		return array(
			'auth' => 'public',
			'env'  => $this->environment(),
		);
	}

	/**
	 * Decode the JSON body of a successful response.
	 *
	 * @param array|\WP_Error $response Response from `wp_remote_get()`.
	 * @return array|null Decoded array, or null if decoding failed.
	 */
	private function decode_body( $response ) {
		$body    = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $body, true );

		if ( ! is_array( $decoded ) ) {
			return null;
		}

		return $decoded;
	}

	/**
	 * Sanitize the optional query arguments for the event-list endpoints.
	 *
	 * `sort_by` note: the Eventrise API accepts `name`, `start_date` and
	 * `created_at`. The plugin's own surfaces (block attribute, shortcode
	 * attribute, REST schema) expose the legacy `start_at` spelling, which the
	 * API does not recognise — it silently falls back to sorting by name. We
	 * keep accepting `start_at` as *input* and translate it to `start_date` on
	 * the way out so those surfaces keep working and actually sort by date.
	 *
	 * @param array  $args             Raw arguments.
	 * @param int    $default_limit    Limit used when absent or below 1. Default 10.
	 * @param string $default_sort_dir Direction used when absent or invalid. Default `asc`.
	 * @return array{
	 *     limit:    int,
	 *     offset:   int,
	 *     sort_by:  string,
	 *     sort_dir: string,
	 * }
	 */
	private function sanitize_event_query_args( array $args, int $default_limit = 10, string $default_sort_dir = 'asc' ): array {
		$allowed_sort_by  = array( 'name', 'start_date', 'created_at' );
		$allowed_sort_dir = array( 'asc', 'desc' );

		// Cap matches the REST `limit` schema (`maximum: 100`) declared in
		// Rest_Controller. Keep these two in sync — divergence silently truncates
		// caller results after they pass REST validation.
		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : $default_limit;
		if ( $limit < 1 ) {
			$limit = $default_limit;
		}
		if ( $limit > 100 ) {
			$limit = 100;
		}

		$offset = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;

		$sort_by = isset( $args['sort_by'] ) ? (string) $args['sort_by'] : 'start_date';
		if ( 'start_at' === $sort_by ) {
			$sort_by = 'start_date';
		}
		if ( ! in_array( $sort_by, $allowed_sort_by, true ) ) {
			$sort_by = 'start_date';
		}

		$sort_dir = isset( $args['sort_dir'] ) ? strtolower( (string) $args['sort_dir'] ) : $default_sort_dir;
		if ( ! in_array( $sort_dir, $allowed_sort_dir, true ) ) {
			$sort_dir = $default_sort_dir;
		}

		return array(
			'limit'    => $limit,
			'offset'   => $offset,
			'sort_by'  => $sort_by,
			'sort_dir' => $sort_dir,
		);
	}

	/**
	 * Log a WP_Error to the PHP error log when `WP_DEBUG` is on, then return it.
	 *
	 * @param WP_Error $error Error to log.
	 * @return WP_Error The same error, returned for convenience.
	 */
	private function log_error( WP_Error $error ): WP_Error {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[Eventrise] ' . $error->get_error_code() . ': ' . $error->get_error_message() );
		}

		return $error;
	}
}
