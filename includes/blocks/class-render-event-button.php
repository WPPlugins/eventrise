<?php
/**
 * Server renderer for the eventrise/event-button block.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Blocks;

use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Button_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the modal-trigger button block on the frontend.
 */
class Render_Event_Button {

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

		$slug  = Sanitizer::slug( $attributes['eventSlug'] ?? '' );
		$label = wp_strip_all_tags( (string) ( $attributes['label'] ?? '' ) );
		if ( '' === $label ) {
			$label = __( 'Get Tickets', 'eventrise' );
		}
		$height = Sanitizer::height( $attributes['height'] ?? 0, $default_height );
		$style  = Sanitizer::enum(
			$attributes['style'] ?? 'primary',
			array( 'primary', 'secondary', 'link' ),
			'primary'
		);

		return Button_Renderer::render(
			$slug,
			$label,
			$height,
			$style,
			array(
				'promo'    => Sanitizer::promo_code( $attributes['promoCode'] ?? '' ),
				'ticket'   => Sanitizer::ticket_id( $attributes['ticketId'] ?? '' ),
				'quantity' => Sanitizer::quantity( $attributes['quantity'] ?? 0 ),
			)
		);
	}
}
