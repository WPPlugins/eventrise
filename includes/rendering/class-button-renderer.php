<?php
/**
 * Button renderer.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rendering;

use Eventrise\Plugin\Helpers\Admin_Notice;
use Eventrise\Plugin\Helpers\Environment;
use Eventrise\Plugin\Helpers\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the modal-trigger button shared by the block and shortcode surfaces.
 *
 * The button is a real link to checkout, styled as a button: `modal.js` opens
 * it in the popup, and a page whose script never runs (blocked, delayed by an
 * optimization plugin, or not loaded at all) still takes the visitor to
 * checkout. The preset promo code, ticket and quantity ride both on the link's
 * query and on `data-eventrise-*` attributes, so either path carries them.
 */
final class Button_Renderer {

	/**
	 * Build the modal-trigger button markup.
	 *
	 * @param string $event_slug Event slug.
	 * @param string $label      Visible button label.
	 * @param int    $height     Modal iframe height in pixels.
	 * @param string $style      Button style: primary, secondary, link.
	 * @param array  $options    {
	 *     Optional checkout presets.
	 *
	 *     @type string $promo    Promo code to apply.
	 *     @type string $ticket   Ticket id (UUID) to preselect.
	 *     @type int    $quantity Quantity for that ticket, 1-20 (ignored without a ticket).
	 * }
	 *
	 * @return string Rendered HTML or empty string for visitors when configuration is invalid.
	 */
	public static function render( $event_slug, $label, $height, $style, array $options = array() ) {
		wp_enqueue_script( 'eventrise-modal' );
		wp_enqueue_style( 'eventrise-modal' );

		$slug = Sanitizer::slug( $event_slug );

		if ( '' === $slug ) {
			return Admin_Notice::render( __( 'Eventrise: add an event slug to show the button here.', 'eventrise' ) );
		}

		$height = Sanitizer::height( $height );
		$style  = Sanitizer::enum( $style, array( 'primary', 'secondary', 'link' ), 'primary' );

		$label_text = wp_strip_all_tags( (string) $label );
		if ( '' === trim( $label_text ) ) {
			$label_text = __( 'Get Tickets', 'eventrise' );
		}

		$promo    = Sanitizer::promo_code( $options['promo'] ?? '' );
		$ticket   = Sanitizer::ticket_id( $options['ticket'] ?? '' );
		$quantity = '' !== $ticket ? Sanitizer::quantity( $options['quantity'] ?? 0 ) : 0;

		$class        = 'eventrise-button eventrise-button--' . $style;
		$checkout_url = Environment::checkout_url(
			$slug,
			array(
				'promo-code' => $promo,
				'ticket'     => $ticket,
				'qty'        => $quantity,
			)
		);

		$attrs = array(
			'href'                    => esc_url( $checkout_url ),
			'class'                   => esc_attr( $class ),
			'role'                    => 'button',
			'data-eventrise-checkout' => esc_attr( $slug ),
			'data-eventrise-height'   => esc_attr( (string) $height ),
		);
		if ( '' !== $promo ) {
			$attrs['data-eventrise-promo'] = esc_attr( $promo );
		}
		if ( '' !== $ticket ) {
			$attrs['data-eventrise-ticket'] = esc_attr( $ticket );
		}
		if ( $quantity > 0 ) {
			$attrs['data-eventrise-quantity'] = esc_attr( (string) $quantity );
		}

		$html = '<span class="eventrise-button-wrap"><a';
		foreach ( $attrs as $name => $value ) {
			// Every value above is escaped where it is built.
			$html .= ' ' . $name . '="' . $value . '"';
		}

		return $html . '>' . esc_html( $label_text ) . '</a></span>';
	}
}
