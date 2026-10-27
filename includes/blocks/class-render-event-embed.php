<?php
/**
 * Server renderer for the eventrise/event-embed block.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Blocks;

use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Iframe_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the inline iframe embed block on the frontend.
 */
class Render_Event_Embed {

	/**
	 * Block render callback.
	 *
	 * @param array     $attributes Block attributes.
	 * @param string    $content    Inner block HTML (unused).
	 * @param \WP_Block $block      Parsed block instance (unused).
	 * @return string Rendered HTML.
	 */
	public static function render( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content, $block );

		$settings       = get_option( 'eventrise_settings', array() );
		$default_height = is_array( $settings ) ? (int) ( $settings['default_height'] ?? 900 ) : 900;

		$slug   = Sanitizer::slug( $attributes['eventSlug'] ?? '' );
		$height = Sanitizer::height( $attributes['height'] ?? 0, $default_height );

		return Iframe_Renderer::render(
			$slug,
			$height,
			array(
				'promo'      => Sanitizer::promo_code( $attributes['promoCode'] ?? '' ),
				'autoheight' => ! empty( $attributes['autoHeight'] ),
			)
		);
	}
}
