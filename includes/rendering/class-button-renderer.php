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
 */
final class Button_Renderer {

	/**
	 * Build the modal-trigger button markup.
	 *
	 * @param string $event_slug Event slug.
	 * @param string $label      Visible button label.
	 * @param int    $height     Modal iframe height in pixels.
	 * @param string $style      Button style: primary, secondary, link.
	 *
	 * @return string Rendered HTML or empty string for visitors when configuration is invalid.
	 */
	public static function render( $event_slug, $label, $height, $style ) {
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

		$class        = 'eventrise-button eventrise-button--' . $style;
		$checkout_url = Environment::checkout_base() . '/checkout/' . rawurlencode( $slug );

		ob_start();
		?>
		<span class="eventrise-button-wrap">
			<button type="button"
				class="<?php echo esc_attr( $class ); ?>"
				data-eventrise-checkout="<?php echo esc_attr( $slug ); ?>"
				data-eventrise-height="<?php echo esc_attr( (string) $height ); ?>">
				<?php echo esc_html( $label_text ); ?>
			</button>
			<noscript>
				<a class="<?php echo esc_attr( $class ); ?>" href="<?php echo esc_url( $checkout_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label_text ); ?></a>
			</noscript>
		</span>
		<?php
		return (string) ob_get_clean();
	}
}
