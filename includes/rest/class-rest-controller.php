<?php
/**
 * REST controller — registers the eventrise/v1 namespace and routes.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rest;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Helpers\Sanitizer;
use WP_REST_Request;

/**
 * Wires the eventrise/v1 REST namespace.
 *
 * Routes are capability-gated. None are public. The proxy exists so the
 * editor (and admin tools) can fetch org/event data through a cached, sanitized
 * pipeline without exposing the upstream API directly.
 */
class Rest_Controller {

	/**
	 * REST namespace for all plugin routes.
	 *
	 * @var string
	 */
	const NAMESPACE_V1 = 'eventrise/v1';

	/**
	 * Org route handler.
	 *
	 * @var Rest_Org
	 */
	private $org;

	/**
	 * Events route handler.
	 *
	 * @var Rest_Events
	 */
	private $events;

	/**
	 * Constructor.
	 *
	 * @param Rest_Org    $org    Org route handler.
	 * @param Rest_Events $events Events route handler.
	 */
	public function __construct( Rest_Org $org, Rest_Events $events ) {
		$this->org    = $org;
		$this->events = $events;
	}

	/**
	 * Hook the registrar onto rest_api_init.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register all routes for the eventrise/v1 namespace.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE_V1,
			'/org',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this->org, 'get_org' ),
				'permission_callback' => array( $this, 'can_read' ),
				'args'                => array(),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/validate-org',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this->org, 'validate_slug' ),
				'permission_callback' => array( $this, 'can_admin' ),
				'args'                => array(
					'slug' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => array( $this, 'sanitize_slug_arg' ),
						'validate_callback' => array( $this, 'validate_slug_arg' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this->events, 'list_events' ),
				'permission_callback' => array( $this, 'can_read' ),
				'args'                => array(
					'limit'    => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 10,
						'minimum'           => 1,
						'maximum'           => 100,
						'sanitize_callback' => 'absint',
						'validate_callback' => array( $this, 'validate_limit_arg' ),
					),
					'offset'   => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
						'validate_callback' => array( $this, 'validate_offset_arg' ),
					),
					'sort_by'  => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'start_at',
						'enum'              => array( 'name', 'start_at', 'created_at' ),
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( $this, 'validate_sort_by_arg' ),
					),
					'sort_dir' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'asc',
						'enum'              => array( 'asc', 'desc' ),
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( $this, 'validate_sort_dir_arg' ),
					),
					'search'   => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'upcoming' => array(
						'required'          => false,
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/events/(?P<id>[a-zA-Z0-9-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this->events, 'get_event' ),
				'permission_callback' => array( $this, 'can_read' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'type'              => 'string',
						'pattern'           => '^[a-zA-Z0-9-]{1,64}$',
						'minLength'         => 1,
						'maxLength'         => 64,
						'sanitize_callback' => array( $this, 'sanitize_event_id_arg' ),
						'validate_callback' => array( $this, 'validate_event_id_arg' ),
					),
				),
			)
		);
	}

	/**
	 * Permission callback: read access (editors and above).
	 *
	 * @return bool
	 */
	public function can_read(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission callback: admin access.
	 *
	 * @return bool
	 */
	public function can_admin(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Sanitize the slug body param.
	 *
	 * @param mixed $value Incoming value.
	 * @return string
	 */
	public function sanitize_slug_arg( $value ): string {
		return Sanitizer::slug( (string) $value );
	}

	/**
	 * Validate the slug body param.
	 *
	 * @param mixed $value Incoming value.
	 * @return bool
	 */
	public function validate_slug_arg( $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}

		$sanitized = Sanitizer::slug( $value );

		return '' !== $sanitized;
	}

	/**
	 * Sanitize the event id route param.
	 *
	 * @param mixed $value Incoming value.
	 * @return string
	 */
	public function sanitize_event_id_arg( $value ): string {
		return Sanitizer::event_id( (string) $value );
	}

	/**
	 * Validate the event id route param.
	 *
	 * @param mixed $value Incoming value.
	 * @return bool
	 */
	public function validate_event_id_arg( $value ): bool {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}

		return (bool) preg_match( '/^[a-zA-Z0-9-]{1,64}$/', $value );
	}

	/**
	 * Validate the limit query param.
	 *
	 * @param mixed           $value   Incoming value.
	 * @param WP_REST_Request $request Request instance.
	 * @param string          $key     Param key.
	 * @return bool
	 */
	public function validate_limit_arg( $value, $request = null, $key = '' ): bool {
		unset( $request, $key );

		if ( ! is_numeric( $value ) ) {
			return false;
		}

		$int = (int) $value;

		return $int >= 1 && $int <= 100;
	}

	/**
	 * Validate the offset query param.
	 *
	 * @param mixed           $value   Incoming value.
	 * @param WP_REST_Request $request Request instance.
	 * @param string          $key     Param key.
	 * @return bool
	 */
	public function validate_offset_arg( $value, $request = null, $key = '' ): bool {
		unset( $request, $key );

		if ( ! is_numeric( $value ) ) {
			return false;
		}

		return (int) $value >= 0;
	}

	/**
	 * Validate the sort_by query param.
	 *
	 * @param mixed           $value   Incoming value.
	 * @param WP_REST_Request $request Request instance.
	 * @param string          $key     Param key.
	 * @return bool
	 */
	public function validate_sort_by_arg( $value, $request = null, $key = '' ): bool {
		unset( $request, $key );

		return in_array( $value, array( 'name', 'start_at', 'created_at' ), true );
	}

	/**
	 * Validate the sort_dir query param.
	 *
	 * @param mixed           $value   Incoming value.
	 * @param WP_REST_Request $request Request instance.
	 * @param string          $key     Param key.
	 * @return bool
	 */
	public function validate_sort_dir_arg( $value, $request = null, $key = '' ): bool {
		unset( $request, $key );

		return in_array( $value, array( 'asc', 'desc' ), true );
	}
}
