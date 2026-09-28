<?php
/**
 * Settings page renderer.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the settings page template.
 *
 * Capability-checks, then exposes the current option values to the template
 * before requiring it.
 */
class Settings_Page {

	/**
	 * Render the settings screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You don\'t have permission to view Eventrise settings.', 'eventrise' ),
				'',
				array( 'response' => 403 )
			);
		}

		// Variables consumed by the view.
		$settings  = get_option( 'eventrise_settings', array() );
		$org_cache = get_option( 'eventrise_org_cache', array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		if ( ! is_array( $org_cache ) ) {
			$org_cache = array();
		}

		require EVENTRISE_PLUGIN_DIR . 'includes/admin/views/settings-page.php';
	}
}
