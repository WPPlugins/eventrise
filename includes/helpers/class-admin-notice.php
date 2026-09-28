<?php
/**
 * Admin notice helper.
 *
 * @package Eventrise\Plugin\Helpers
 */

namespace Eventrise\Plugin\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Shared error-rendering helper used by the iframe, button, and grid renderers.
 *
 * Editors see a visible warning notice; visitors get a silent HTML comment so
 * misconfiguration never leaks into the public-facing markup.
 */
final class Admin_Notice {

	/**
	 * Wrap an error message so only editors see it; visitors get nothing.
	 *
	 * Editors get the full notice (so misconfigurations are obvious in the
	 * editor preview). Visitors used to receive a silent HTML comment with the
	 * same message, but those comments leaked plugin internals (slugs, API
	 * states) into the public source — return an empty string instead.
	 *
	 * @param string $message Translated error message.
	 *
	 * @return string Markup to inline in renderer output.
	 */
	public static function render( string $message ): string {
		if ( current_user_can( 'edit_posts' ) ) {
			return '<div class="eventrise-error notice notice-warning"><p>' . esc_html( $message ) . '</p></div>';
		}

		return '';
	}
}
