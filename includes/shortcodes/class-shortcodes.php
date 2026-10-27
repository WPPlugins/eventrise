<?php
/**
 * Shortcode handlers.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Shortcodes;

use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Button_Renderer;
use Eventrise\Plugin\Rendering\Events_Renderer;
use Eventrise\Plugin\Rendering\Grid_Renderer;
use Eventrise\Plugin\Rendering\Iframe_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles the Eventrise shortcodes.
 *
 * Each handler delegates to the same `Rendering\*` class used by the matching
 * Gutenberg block so the two surfaces produce identical output.
 *
 * One thing the shortcode surface has to do that the block surface gets for
 * free: enqueue the block's stylesheet. `register_block_type()` registers a
 * `style` handle from `block.json` and WordPress enqueues it only when the
 * matching *block* renders — a shortcode in a classic post, a widget or a theme
 * template never trips that, so the markup would ship unstyled. Every handler
 * therefore calls {@see self::enqueue_block_style()} for its own block.
 */
class Shortcodes {

	/**
	 * Wire the shortcodes into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'eventrise_embed', array( $this, 'embed' ) );
		add_shortcode( 'eventrise_button', array( $this, 'button' ) );
		add_shortcode( 'eventrise_grid', array( $this, 'grid' ) );
		add_shortcode( 'eventrise_events', array( $this, 'events' ) );
	}

	/**
	 * Enqueue the stylesheet WordPress auto-registered for one of our blocks.
	 *
	 * `register_block_type()` derives the handle `eventrise-{block}-style` from
	 * `block.json`'s `style: file:./style.css`. The guard matters: on a request
	 * where `init` has not registered the blocks (or a theme has deregistered
	 * the handle) `wp_enqueue_style()` would emit a `_doing_it_wrong()` notice
	 * for an unknown handle.
	 *
	 * @param string $block Block slug, i.e. `block.json` name minus the `eventrise/` prefix.
	 * @return void
	 */
	private function enqueue_block_style( string $block ): void {
		$handle = 'eventrise-' . $block . '-style';

		if ( wp_style_is( $handle, 'registered' ) ) {
			wp_enqueue_style( $handle );
		}
	}

	/**
	 * Resolve a `yes`/`no`-style shortcode attribute to a boolean.
	 *
	 * Shortcode authors write `show_list="no"`, which `Sanitizer::bool()` does
	 * not recognise as a keyword (it speaks `1`/`true`/`on`). Translate the
	 * `yes` spelling here and defer everything else — including every falsey
	 * spelling — to the shared sanitizer.
	 *
	 * @param mixed $value Raw attribute value.
	 * @return bool
	 */
	private function bool_att( $value ): bool {
		if ( is_string( $value ) && 'yes' === strtolower( trim( $value ) ) ) {
			return true;
		}

		return Sanitizer::bool( $value );
	}

	/**
	 * Resolve the configured default iframe height in pixels.
	 *
	 * @return int Default height.
	 */
	private function default_height(): int {
		$settings = get_option( 'eventrise_settings', array() );

		if ( ! is_array( $settings ) ) {
			return 900;
		}

		return (int) ( $settings['default_height'] ?? 900 );
	}

	/**
	 * `[eventrise_embed]` handler — inline iframe.
	 *
	 * `promo` applies a promo code; `autoheight="yes"` fits the iframe to
	 * checkout's content instead of a fixed height.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function embed( $atts ): string {
		$atts = shortcode_atts(
			array(
				'event'      => '',
				'height'     => 0,
				'promo'      => '',
				'autoheight' => 'no',
			),
			$atts,
			'eventrise_embed'
		);

		$this->enqueue_block_style( 'event-embed' );

		$slug   = Sanitizer::slug( $atts['event'] );
		$height = Sanitizer::height( $atts['height'], $this->default_height() );

		return Iframe_Renderer::render(
			$slug,
			$height,
			array(
				'promo'      => Sanitizer::promo_code( $atts['promo'] ),
				'autoheight' => $this->bool_att( $atts['autoheight'] ),
			)
		);
	}

	/**
	 * `[eventrise_button]` handler — modal-trigger button.
	 *
	 * `promo` applies a promo code; `ticket` (a ticket id) and `quantity`
	 * (1-20) preselect tickets, which the buyer still confirms in checkout.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function button( $atts ): string {
		$atts = shortcode_atts(
			array(
				'event'    => '',
				'label'    => __( 'Get Tickets', 'eventrise' ),
				'height'   => 0,
				'style'    => 'primary',
				'promo'    => '',
				'ticket'   => '',
				'quantity' => 0,
			),
			$atts,
			'eventrise_button'
		);

		$this->enqueue_block_style( 'event-button' );

		$slug   = Sanitizer::slug( $atts['event'] );
		$label  = wp_strip_all_tags( $atts['label'] );
		$height = Sanitizer::height( $atts['height'], $this->default_height() );
		$style  = Sanitizer::enum( $atts['style'], array( 'primary', 'secondary', 'link' ), 'primary' );

		return Button_Renderer::render(
			$slug,
			$label,
			$height,
			$style,
			array(
				'promo'    => Sanitizer::promo_code( $atts['promo'] ),
				'ticket'   => Sanitizer::ticket_id( $atts['ticket'] ),
				'quantity' => Sanitizer::quantity( $atts['quantity'] ),
			)
		);
	}

	/**
	 * `[eventrise_grid]` handler — multi-event grid.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function grid( $atts ): string {
		$atts = shortcode_atts(
			array(
				'limit'      => 6,
				'columns'    => 3,
				'sort_by'    => 'start_at',
				'sort_dir'   => 'asc',
				'card_style' => 'compact',
			),
			$atts,
			'eventrise_grid'
		);

		$this->enqueue_block_style( 'events-grid' );

		return Grid_Renderer::render(
			array(
				'limit'      => Sanitizer::positive_int( $atts['limit'], 50, 6 ),
				'columns'    => Sanitizer::positive_int( $atts['columns'], 4, 3 ),
				'sort_by'    => Sanitizer::enum(
					$atts['sort_by'],
					array( 'start_at', 'name', 'created_at' ),
					'start_at'
				),
				'sort_dir'   => Sanitizer::enum(
					$atts['sort_dir'],
					array( 'asc', 'desc' ),
					'asc'
				),
				'card_style' => Sanitizer::enum(
					$atts['card_style'],
					array( 'compact', 'detailed' ),
					'compact'
				),
			)
		);
	}

	/**
	 * `[eventrise_events]` handler — featured strip, upcoming list and calendar.
	 *
	 * Mirrors the `eventrise/events` block one-for-one; the block's camelCase
	 * attributes are spelled snake_case here, which is also the shape
	 * {@see Events_Renderer::render()} consumes.
	 *
	 * Unlike the other three handlers this one does not call
	 * {@see self::enqueue_block_style()} — `Events_Renderer` enqueues
	 * `eventrise-events-style` (plus its script and the modal bundle) itself, on
	 * both surfaces, because the block also has runtime JS to pull in.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function events( $atts ): string {
		$atts = shortcode_atts(
			array(
				'organization'     => '',
				'show_featured'    => 'yes',
				'show_list'        => 'yes',
				'show_calendar'    => 'yes',
				'default_view'     => 'list',
				'limit'            => '0',
				'heading'          => '',
				'featured_heading' => '',
			),
			$atts,
			'eventrise_events'
		);

		return Events_Renderer::render(
			array(
				'organization'     => Sanitizer::slug( $atts['organization'] ),
				'show_featured'    => $this->bool_att( $atts['show_featured'] ),
				'show_list'        => $this->bool_att( $atts['show_list'] ),
				'show_calendar'    => $this->bool_att( $atts['show_calendar'] ),
				'default_view'     => Sanitizer::enum(
					$atts['default_view'],
					array( 'list', 'calendar' ),
					'list'
				),
				// 0 means "no cap", so `positive_int()` (which floors at 1) is
				// the wrong helper — clamp by hand, exactly as the block does.
				'limit'            => min( 100, absint( $atts['limit'] ) ),
				'heading'          => wp_strip_all_tags( (string) $atts['heading'] ),
				'featured_heading' => wp_strip_all_tags( (string) $atts['featured_heading'] ),
			)
		);
	}
}
