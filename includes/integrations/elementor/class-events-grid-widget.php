<?php
/**
 * Elementor widget: Eventrise Events Grid.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Integrations\Elementor;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * A card grid of the organization's events, each card opening checkout in the popup.
 *
 * Renders through `[eventrise_grid]`, so its markup is the Events Grid
 * block's (`Grid_Renderer`).
 */
class Events_Grid_Widget extends Base_Widget {

	/**
	 * Widget id, also the `widgetType` Elementor stores.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'eventrise-events-grid';
	}

	/**
	 * Panel title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Eventrise Events Grid', 'eventrise' );
	}

	/**
	 * Panel icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-posts-grid';
	}

	/**
	 * Keywords specific to this widget.
	 *
	 * @return array<int, string>
	 */
	protected function widget_keywords(): array {
		return array( 'events', 'grid', 'cards', 'list' );
	}

	/**
	 * Scripts Elementor loads for this widget (the editor preview loads them up front).
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( 'eventrise-modal' );
	}

	/**
	 * Styles Elementor loads for this widget.
	 *
	 * @return array<int, string>
	 */
	public function get_style_depends(): array {
		return array( 'eventrise-modal', 'eventrise-events-grid-style' );
	}

	/**
	 * Panel controls, one per `[eventrise_grid]` attribute.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'section_grid',
			array(
				'label' => __( 'Events grid', 'eventrise' ),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Number of events', 'eventrise' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 50,
				'step'    => 1,
				'default' => 6,
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'   => __( 'Columns', 'eventrise' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '3',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
			)
		);

		$this->add_control(
			'card_style',
			array(
				'label'   => __( 'Card style', 'eventrise' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'compact',
				'options' => array(
					'compact'  => __( 'Compact', 'eventrise' ),
					'detailed' => __( 'Detailed', 'eventrise' ),
				),
			)
		);

		$this->add_control(
			'sort_by',
			array(
				'label'   => __( 'Sort by', 'eventrise' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'start_at',
				'options' => array(
					'start_at'   => __( 'Event start date', 'eventrise' ),
					'name'       => __( 'Name', 'eventrise' ),
					'created_at' => __( 'Created date', 'eventrise' ),
				),
			)
		);

		$this->add_control(
			'sort_dir',
			array(
				'label'   => __( 'Direction', 'eventrise' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'asc',
				'options' => array(
					'asc'  => __( 'Ascending', 'eventrise' ),
					'desc' => __( 'Descending', 'eventrise' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Print the grid through `[eventrise_grid]`.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();

		$this->print_html(
			$this->shortcodes()->grid(
				array(
					'limit'      => self::text( $settings, 'limit' ),
					'columns'    => self::text( $settings, 'columns' ),
					'sort_by'    => self::text( $settings, 'sort_by' ),
					'sort_dir'   => self::text( $settings, 'sort_dir' ),
					'card_style' => self::text( $settings, 'card_style' ),
				)
			)
		);
	}
}
