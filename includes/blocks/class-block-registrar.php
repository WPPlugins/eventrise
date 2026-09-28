<?php
/**
 * Block registrar.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Eventrise Gutenberg blocks, the Eventrise block category, and core block patterns.
 */
class Block_Registrar {

	/**
	 * Map of block slugs (matching block.json `name` minus the `eventrise/` prefix) to their render classes.
	 *
	 * @var array<string, string>
	 */
	private const BLOCKS = array(
		'event-embed'  => Render_Event_Embed::class,
		'event-button' => Render_Event_Button::class,
		'events-grid'  => Render_Events_Grid::class,
		'events'       => Render_Events::class,
	);

	/**
	 * Wire the registrar into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'register_block_patterns' ) );
		add_filter( 'block_categories_all', array( $this, 'register_block_category' ) );
	}

	/**
	 * Register every Eventrise block from its compiled `block.json` and bind the shared server renderer.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		foreach ( self::BLOCKS as $name => $render_class ) {
			register_block_type(
				EVENTRISE_PLUGIN_DIR . 'build/blocks/' . $name,
				array(
					'render_callback' => array( $render_class, 'render' ),
				)
			);
		}
	}

	/**
	 * Inject the Eventrise category at the top of the block inserter category list.
	 *
	 * @param mixed $categories Existing block categories. Typed `mixed` because
	 *                          this is a filter callback: another plugin higher
	 *                          up the chain can hand back anything, which is what
	 *                          the `is_array()` guard below defends against.
	 * @return array Categories with Eventrise prepended.
	 */
	public function register_block_category( $categories ) {
		if ( ! is_array( $categories ) ) {
			$categories = array();
		}

		array_unshift(
			$categories,
			array(
				'slug'  => 'eventrise',
				'title' => __( 'Eventrise', 'eventrise' ),
				'icon'  => 'tickets-alt',
			)
		);

		return $categories;
	}

	/**
	 * Register the Eventrise pattern category and ship a couple of sensible starter patterns.
	 *
	 * @return void
	 */
	public function register_block_patterns(): void {
		if ( ! function_exists( 'register_block_pattern_category' ) || ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		register_block_pattern_category(
			'eventrise',
			array( 'label' => __( 'Eventrise', 'eventrise' ) )
		);

		$hero_heading = esc_html( __( 'Get your tickets', 'eventrise' ) );
		$hero_content = implode(
			"\n",
			array(
				'<!-- wp:cover {"dimRatio":50,"minHeight":420,"align":"full","layout":{"type":"constrained"}} -->',
				'<div class="wp-block-cover alignfull" style="min-height:420px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-50 has-background-dim"></span><div class="wp-block-cover__inner-container">',
				'<!-- wp:heading {"textAlign":"center","level":1,"textColor":"white"} -->',
				'<h1 class="wp-block-heading has-text-align-center has-white-color has-text-color">' . $hero_heading . '</h1>',
				'<!-- /wp:heading -->',
				'',
				'<!-- wp:eventrise/event-button {"eventSlug":"","label":"Get Tickets","style":"primary","align":"center"} /-->',
				'</div></div>',
				'<!-- /wp:cover -->',
			)
		);

		register_block_pattern(
			'eventrise/hero-with-button',
			array(
				'title'       => __( 'Hero with Get Tickets button', 'eventrise' ),
				'description' => _x( 'A full-width cover hero with a heading and an Eventrise Get Tickets button.', 'Block pattern description', 'eventrise' ),
				'categories'  => array( 'eventrise' ),
				'keywords'    => array(
					__( 'eventrise', 'eventrise' ),
					__( 'tickets', 'eventrise' ),
					__( 'hero', 'eventrise' ),
					__( 'cover', 'eventrise' ),
				),
				'content'     => $hero_content,
			)
		);

		$grid_heading = esc_html( __( 'Upcoming events', 'eventrise' ) );
		$grid_content = implode(
			"\n",
			array(
				'<!-- wp:heading {"textAlign":"center","level":2} -->',
				'<h2 class="wp-block-heading has-text-align-center">' . $grid_heading . '</h2>',
				'<!-- /wp:heading -->',
				'',
				'<!-- wp:eventrise/events-grid {"columns":3,"limit":6} /-->',
			)
		);

		register_block_pattern(
			'eventrise/three-event-grid-section',
			array(
				'title'       => __( 'Three-event grid section', 'eventrise' ),
				'description' => _x( 'A heading followed by a three-column grid of upcoming Eventrise events.', 'Block pattern description', 'eventrise' ),
				'categories'  => array( 'eventrise' ),
				'keywords'    => array(
					__( 'eventrise', 'eventrise' ),
					__( 'events', 'eventrise' ),
					__( 'grid', 'eventrise' ),
					__( 'tickets', 'eventrise' ),
				),
				'content'     => $grid_content,
			)
		);

		$events_heading = esc_html( __( 'Our events', 'eventrise' ) );
		$events_content = implode(
			"\n",
			array(
				'<!-- wp:heading {"textAlign":"center","level":1} -->',
				'<h1 class="wp-block-heading has-text-align-center">' . $events_heading . '</h1>',
				'<!-- /wp:heading -->',
				'',
				'<!-- wp:eventrise/events {"align":"wide"} /-->',
			)
		);

		register_block_pattern(
			'eventrise/organizer-events',
			array(
				'title'       => __( 'Organizer events page', 'eventrise' ),
				'description' => _x( 'A page heading followed by the full Eventrise events block: featured strip, upcoming list and calendar.', 'Block pattern description', 'eventrise' ),
				'categories'  => array( 'eventrise' ),
				'keywords'    => array(
					__( 'eventrise', 'eventrise' ),
					__( 'events', 'eventrise' ),
					__( 'calendar', 'eventrise' ),
					__( 'organizer', 'eventrise' ),
				),
				'content'     => $events_content,
			)
		);
	}
}
