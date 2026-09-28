<?php
/**
 * Shared REST configuration helpers.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rest;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Helpers\Sanitizer;

/**
 * Shared configuration accessors for REST handlers.
 *
 * Both `Rest_Org` and `Rest_Events` need to resolve the configured org slug from
 * the plugin's settings option. This trait centralizes that lookup so the two
 * handlers stay in sync.
 */
trait Rest_Config_Trait {

	/**
	 * Read the configured org slug from settings.
	 *
	 * Returns an empty string when the option is missing, malformed, or has no
	 * `org_slug` entry. The slug is run through `Sanitizer::slug` before being
	 * returned so callers always receive a normalized value.
	 *
	 * @return string Sanitized slug, or empty string when not configured.
	 */
	private function get_configured_slug(): string {
		$settings = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $settings ) || empty( $settings['org_slug'] ) ) {
			return '';
		}

		return Sanitizer::slug( (string) $settings['org_slug'] );
	}
}
