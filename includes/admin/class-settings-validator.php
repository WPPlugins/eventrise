<?php
/**
 * Settings sanitization and validation.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Admin;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Api\Api_Client;
use Eventrise\Plugin\Api\Cache;
use Eventrise\Plugin\Helpers\Environment;
use Eventrise\Plugin\Helpers\Sanitizer;
use WP_Error;

/**
 * Sanitize callback for the `eventrise_settings` option.
 *
 * Validates the org slug against the Eventrise API on change. On failure, the
 * existing valid configuration is preserved and an admin notice is surfaced.
 */
class Settings_Validator {

	/**
	 * Sanitize an incoming `eventrise_settings` payload.
	 *
	 * @param mixed $input Raw value from the Settings API.
	 * @return array<string, mixed> Sanitized settings.
	 */
	public static function sanitize( $input ): array {
		$current = get_option( 'eventrise_settings', array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}

		// Defensive: a non-array submission can't be merged. Preserve current.
		if ( ! is_array( $input ) ) {
			return $current;
		}

		$submitted_api_key = isset( $input['api_key'] ) ? (string) $input['api_key'] : '';
		$existing_api_key  = isset( $current['api_key'] ) ? (string) $current['api_key'] : '';

		// Preserve the existing API key when the field is submitted empty AND a
		// key already exists. This supports the masked-preview UX in the view:
		// the input is rendered with an empty value when a key is saved, so an
		// empty submission means "keep existing" rather than "clear".
		if ( '' === $submitted_api_key && '' !== $existing_api_key ) {
			$resolved_api_key = $existing_api_key;
		} else {
			$resolved_api_key = Sanitizer::api_key( $submitted_api_key );
		}

		$clean = array(
			'org_slug'       => Sanitizer::slug( $input['org_slug'] ?? '' ),
			'default_height' => Sanitizer::height( $input['default_height'] ?? 900, 900 ),
			'auto_link'      => Sanitizer::bool( $input['auto_link'] ?? false ),
			'event_links'    => Sanitizer::bool( $input['event_links'] ?? false ),
			'data_layer'     => Sanitizer::bool( $input['data_layer'] ?? false ),
			'api_key'        => $resolved_api_key,
			'environment'    => Sanitizer::enum(
				$input['environment'] ?? Environment::default_environment(),
				Environment::allowed(),
				Environment::default_environment()
			),
		);

		$previous_environment = isset( $current['environment'] ) && is_string( $current['environment'] )
			? $current['environment']
			: Environment::default_environment();
		$environment_changed  = $clean['environment'] !== $previous_environment;

		// Switching environments invalidates every cached payload — staging and
		// production are different hosts, different orgs, different events. Flush
		// before any subsequent get_org call so re-validation hits the new host.
		if ( $environment_changed ) {
			Cache::flush_all();
			delete_option( 'eventrise_org_cache' );
		}

		$previous_slug = isset( $current['org_slug'] ) ? (string) $current['org_slug'] : '';
		$slug_changed  = $clean['org_slug'] !== $previous_slug;

		// If the slug was cleared, drop the cached org info too.
		if ( '' === $clean['org_slug'] ) {
			if ( '' !== $previous_slug ) {
				Cache::flush_org( $previous_slug );
			}
			delete_option( 'eventrise_org_cache' );
			return $clean;
		}

		// Re-validate against the upstream API when either the slug or the
		// environment changed — switching environments invalidates the
		// previously-known org payload (it lived on a different host).
		if ( $slug_changed || $environment_changed ) {
			// The option hasn't been persisted yet; pin the client to the
			// SUBMITTED environment so the validation request actually hits
			// the host the user just chose, not the host that's still
			// stored in `eventrise_settings`.
			$client = new Api_Client( $clean['environment'] );
			$result = $client->get_org( $clean['org_slug'] );

			if ( is_wp_error( $result ) ) {
				// $result is a WP_Error instance here.
				$code = $result->get_error_code();

				$rejected_slug = esc_html( $clean['org_slug'] );

				if ( 'eventrise_org_not_found' === $code ) {
					add_settings_error(
						'eventrise_settings',
						'org_not_found',
						sprintf(
							/* translators: %s: rejected organization slug */
							__( 'We couldn\'t find the organization "%s". Check the slug at eventrise.com.', 'eventrise' ),
							$rejected_slug
						)
					);
				} else {
					add_settings_error(
						'eventrise_settings',
						'org_error',
						sprintf(
							/* translators: 1: rejected organization slug, 2: error message returned from the Eventrise API */
							__( 'We couldn\'t check the organization "%1$s". %2$s', 'eventrise' ),
							$rejected_slug,
							$result->get_error_message()
						)
					);
				}//end if

				// Don't overwrite valid config with broken — but keep the
				// non-slug fields the user just submitted.
				$preserved                   = $current;
				$preserved['default_height'] = $clean['default_height'];
				$preserved['auto_link']      = $clean['auto_link'];
				$preserved['event_links']    = $clean['event_links'];
				$preserved['data_layer']     = $clean['data_layer'];
				$preserved['api_key']        = $clean['api_key'];
				return $preserved;
			}//end if

			// Success: cache org details and flush the previous slug's transients.
			update_option( 'eventrise_org_cache', $result, false );
			if ( '' !== $previous_slug ) {
				Cache::flush_org( $previous_slug );
			}

			$display_name = '';
			if ( ! empty( $result['name'] ) ) {
				$display_name = (string) $result['name'];
			}
			if ( '' === $display_name ) {
				$display_name = $clean['org_slug'];
			}

			add_settings_error(
				'eventrise_settings',
				'org_validated',
				sprintf(
					/* translators: %s: organization display name */
					__( 'Connected to %s.', 'eventrise' ),
					$display_name
				),
				'success'
			);
		}//end if

		return $clean;
	}
}
