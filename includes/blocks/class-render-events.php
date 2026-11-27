<?php
/**
 * Server renderer for the eventrise/events block.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Blocks;

use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Events_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Events block (featured strip + upcoming list + calendar) on the frontend.
 *
 * This adapter owns exactly two jobs: translating the block's camelCase
 * attributes into the snake_case argument array {@see Events_Renderer::render()}
 * expects, and wrapping the result in the block wrapper element so `align`,
 * `anchor` and spacing supports declared in `block.json` actually land on the
 * markup. Everything else — data loading, caching, asset enqueueing — belongs
 * to the renderer, which the `[eventrise_events]` shortcode shares verbatim.
 */
class Render_Events {

	/**
	 * Block render callback.
	 *
	 * @param array     $attributes Block attributes.
	 * @param string    $content    Inner block HTML (unused).
	 * @param \WP_Block $block      Parsed block instance (unused).
	 * @return string Rendered HTML, or an empty string when the renderer produced nothing.
	 */
	public static function render( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content, $block );

		$args = array(
			'organization'     => is_scalar( $attributes['organization'] ?? '' ) ? trim( (string) ( $attributes['organization'] ?? '' ) ) : '',
			'show_featured'    => Sanitizer::bool( $attributes['showFeatured'] ?? true ),
			'show_list'        => Sanitizer::bool( $attributes['showList'] ?? true ),
			'show_calendar'    => Sanitizer::bool( $attributes['showCalendar'] ?? true ),
			'default_view'     => Sanitizer::enum(
				$attributes['defaultView'] ?? 'list',
				array( 'list', 'calendar' ),
				'list'
			),
			// 0 means "no cap" for this block, so `positive_int()` (which floors
			// at 1) is the wrong helper here — clamp by hand instead.
			'limit'            => min( 100, absint( $attributes['limit'] ?? 0 ) ),
			'heading'          => wp_strip_all_tags( (string) ( $attributes['heading'] ?? '' ) ),
			'featured_heading' => wp_strip_all_tags( (string) ( $attributes['featuredHeading'] ?? '' ) ),
		);

		$html = Events_Renderer::render( $args );

		if ( '' === $html ) {
			// Nothing to show (unconfigured org, or every section switched off).
			// Emitting an empty wrapper would still paint block-supports spacing.
			return '';
		}

		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}
}
