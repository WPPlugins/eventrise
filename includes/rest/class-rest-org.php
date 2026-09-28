<?php
/**
 * REST handlers for the /org and /validate-org routes.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rest;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Api\Api_Client;
use Eventrise\Plugin\Helpers\Sanitizer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Org-scoped REST handlers.
 *
 * Reads the configured org slug from `eventrise_settings` and proxies through
 * `Api_Client`. Errors from the API layer are returned as-is (already WP_Error)
 * so WP_REST_Server maps them to the right status code.
 */
class Rest_Org {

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
	 * GET /eventrise/v1/org — return the configured org's payload.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_org( WP_REST_Request $request ) {
		unset( $request );

		$slug = $this->get_configured_slug();

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_no_org',
				__( 'Set up your organization in Settings → Eventrise first.', 'eventrise' ),
				array( 'status' => 404 )
			);
		}

		$org = $this->api->get_org( $slug );

		if ( is_wp_error( $org ) ) {
			return $org;
		}

		$response = new WP_REST_Response( $this->project_org( (array) $org ), 200 );
		$response->header( 'Cache-Control', 'max-age=' . self::CACHE_MAX_AGE );

		return $response;
	}

	/**
	 * POST /eventrise/v1/validate-org — confirm a slug resolves to an org.
	 *
	 * No shipped UI calls this. The settings screen validates the slug in its
	 * sanitize callback on save (see `Admin\Settings_Validator`); this route is
	 * the `manage_options`-gated equivalent for external callers. Returns the
	 * org name, verified flag, and (when discoverable) an event count.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response|WP_Error
	 */
	public function validate_slug( WP_REST_Request $request ) {
		$raw_slug = $request->get_param( 'slug' );

		if ( null === $raw_slug || '' === $raw_slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'Enter a slug.', 'eventrise' ),
				array( 'status' => 400 )
			);
		}

		$slug = Sanitizer::slug( (string) $raw_slug );

		if ( '' === $slug ) {
			return new WP_Error(
				'eventrise_invalid_slug',
				__( 'That slug isn\'t valid.', 'eventrise' ),
				array( 'status' => 400 )
			);
		}

		$org = $this->api->get_org( $slug );

		if ( is_wp_error( $org ) ) {
			return $this->wrap_org_error( $org );
		}

		$org = $this->project_org( (array) $org );

		$payload = array(
			'valid'       => true,
			'name'        => isset( $org['name'] ) ? (string) $org['name'] : '',
			'is_verified' => ! empty( $org['is_verified'] ),
			'event_count' => null,
		);

		$count = $this->derive_event_count( $slug );
		if ( null !== $count ) {
			$payload['event_count'] = $count;
		} else {
			unset( $payload['event_count'] );
		}

		$response = new WP_REST_Response( $payload, 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Whitelist the org payload to fields the editor + admin UI consume.
	 *
	 * Prevents accidental leakage of upstream-internal fields (owner_id, billing
	 * metadata, raw provider IDs, etc.) if/when they show up in the API.
	 *
	 * @param array $org Raw org payload.
	 * @return array Projected payload with only the allow-listed keys.
	 */
	private function project_org( array $org ): array {
		$allow = array(
			'id',
			'slug',
			'name',
			'description',
			'is_verified',
			'image_url',
			'header_image_url',
			'currency',
			'website',
			'organizer_name',
		);

		return array_intersect_key( $org, array_flip( $allow ) );
	}

	/**
	 * Best-effort event-count derivation. Degrades gracefully on any failure.
	 *
	 * @param string $slug Org slug.
	 * @return int|null Event count, or null when not derivable.
	 */
	private function derive_event_count( string $slug ): ?int {
		$events = $this->api->get_events( $slug, array( 'limit' => 1 ) );

		if ( is_wp_error( $events ) ) {
			return null;
		}

		// `Api_Client::get_events()` returns the unwrapped events array
		// (envelope `meta.total_items` is dropped during unwrap). For now
		// we report "events on this page" rather than the upstream total —
		// the validate-slug UI uses this only as a sanity-check signal.
		return count( $events );
	}

	/**
	 * Wrap API client WP_Errors with safe, user-friendly messaging.
	 *
	 * Preserves the upstream status code when present so REST clients can
	 * still distinguish 404 (slug not found) from other failures.
	 *
	 * @param WP_Error $error API error.
	 * @return WP_Error
	 */
	private function wrap_org_error( WP_Error $error ): WP_Error {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

		if ( 404 === $status ) {
			return new WP_Error(
				'eventrise_org_not_found',
				__( 'We couldn\'t find an organization with that slug.', 'eventrise' ),
				array( 'status' => 404 )
			);
		}

		if ( $status >= 500 || 0 === $status ) {
			return new WP_Error(
				'eventrise_api_unavailable',
				__( 'We can\'t reach Eventrise right now. Try again in a moment.', 'eventrise' ),
				array( 'status' => 502 )
			);
		}

		return new WP_Error(
			'eventrise_api_error',
			__( 'We couldn\'t check that organization.', 'eventrise' ),
			array( 'status' => $status )
		);
	}
}
