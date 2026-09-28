<?php
/**
 * Server renderer for the eventrise/events-grid block.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Blocks;

use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Grid_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the multi-event grid block on the frontend.
 */
class Render_Events_Grid {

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

		$args = array(
			'limit'      => Sanitizer::positive_int( $attributes['limit'] ?? 6, 50, 6 ),
			'columns'    => Sanitizer::positive_int( $attributes['columns'] ?? 3, 4, 3 ),
			'sort_by'    => Sanitizer::enum(
				$attributes['sortBy'] ?? 'start_at',
				array( 'start_at', 'name', 'created_at' ),
				'start_at'
			),
			'sort_dir'   => Sanitizer::enum(
				$attributes['sortDir'] ?? 'asc',
				array( 'asc', 'desc' ),
				'asc'
			),
			'card_style' => Sanitizer::enum(
				$attributes['cardStyle'] ?? 'compact',
				array( 'compact', 'detailed' ),
				'compact'
			),
		);

		return Grid_Renderer::render( $args );
	}
}
