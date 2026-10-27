<?php
/**
 * Iframe renderer.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rendering;

use Eventrise\Plugin\Helpers\Admin_Notice;
use Eventrise\Plugin\Helpers\Environment;
use Eventrise\Plugin\Helpers\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the inline checkout iframe markup shared by the block and shortcode surfaces.
 */
final class Iframe_Renderer {

	/**
	 * Build an inline checkout iframe.
	 *
	 * With `autoheight`, the iframe asks checkout for its content height
	 * (`autoheight=1` on the `src`) and carries `data-eventrise-autoheight`,
	 * which tells `embed.js` to apply the heights checkout posts back; the
	 * `$height` given here is the starting height until the first one arrives.
	 *
	 * @param string $event_slug Event slug from block/shortcode input.
	 * @param int    $height     Iframe height in pixels.
	 * @param array  $options    {
	 *     Optional settings.
	 *
	 *     @type string $promo      Promo code to apply.
	 *     @type bool   $autoheight Fit the iframe to checkout's content.
	 * }
	 *
	 * @return string Rendered HTML or empty string for visitors when configuration is invalid.
	 */
	public static function render( $event_slug, $height, array $options = array() ) {
		$slug = Sanitizer::slug( $event_slug );

		if ( '' === $slug ) {
			return Admin_Notice::render( __( 'Eventrise: add an event slug to show checkout here.', 'eventrise' ) );
		}

		// Adds the visitor's campaign tags to the iframe's src in the browser
		// (`src/frontend/embed.js`): never here, where a page cache would keep them.
		wp_enqueue_script( 'eventrise-embed' );

		$height     = Sanitizer::height( $height );
		$promo      = Sanitizer::promo_code( $options['promo'] ?? '' );
		$autoheight = ! empty( $options['autoheight'] );

		// The no-script link opens checkout as a page, so it never asks for heights.
		$link = Environment::checkout_url( $slug, array( 'promo-code' => $promo ) );
		$src  = Environment::checkout_url(
			$slug,
			array(
				'promo-code' => $promo,
				'autoheight' => $autoheight ? '1' : '',
			)
		);

		$attrs = array(
			'class'          => 'eventrise-embed__iframe',
			'src'            => $src,
			'title'          => __( 'Eventrise checkout', 'eventrise' ),
			'allow'          => 'payment',
			'sandbox'        => 'allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox',
			'referrerpolicy' => 'strict-origin-when-cross-origin',
			'loading'        => 'lazy',
			'style'          => 'border:0;width:100%;height:' . absint( $height ) . 'px;',
		);
		if ( $autoheight ) {
			$attrs['data-eventrise-autoheight'] = '1';
		}

		/**
		 * Filter the attributes applied to the inline checkout iframe.
		 *
		 * @param array  $attrs      Iframe attribute map.
		 * @param string $event_slug Sanitized event slug.
		 */
		$attrs = apply_filters( 'eventrise_iframe_attributes', $attrs, $slug );

		// `null`, `false` and `''` mean "omit this attribute"; non-scalars can't be rendered.
		$attrs = array_filter(
			$attrs,
			static function ( $value ) {
				return null !== $value && false !== $value && '' !== $value && is_scalar( $value );
			}
		);

		// Checkout is always https in production. Plain http is accepted only when
		// the plugin's own checkout URL is http, which only the WP_DEBUG-gated
		// EVENTRISE_CHECKOUT_BASE_OVERRIDE can produce — so a filter that swaps in
		// an http `src` on a live site still gets it stripped.
		$protocols = 'http' === wp_parse_url( $src, PHP_URL_SCHEME ) ? array( 'https', 'http' ) : array( 'https' );

		ob_start();
		?>
		<div class="eventrise-embed">
			<?php
			echo '<iframe';
			foreach ( $attrs as $name => $value ) {
				if ( 'src' === $name ) {
					echo ' src="' . esc_url( (string) $value, $protocols ) . '"';
					continue;
				}
				echo ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
			}
			echo '></iframe>';
			?>
			<noscript>
				<a href="<?php echo esc_url( $link, $protocols ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Get tickets', 'eventrise' ); ?></a>
			</noscript>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
