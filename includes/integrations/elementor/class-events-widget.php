<?php
/**
 * Elementor widget: Eventrise Events.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Integrations\Elementor;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * The organizer events page: featured strip, upcoming list and calendar.
 *
 * Renders through `[eventrise_events]`, so its markup is the Eventrise Events
 * block's (`Events_Renderer`), which enqueues its own style and scripts.
 */
class Events_Widget extends Base_Widget {

	/**
	 * Widget id, also the `widgetType` Elementor stores.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'eventrise-events';
	}

	/**
	 * Panel title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Eventrise Events', 'eventrise' );
	}

	/**
	 * Panel icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-calendar';
	}

	/**
	 * Keywords specific to this widget.
	 *
	 * @return array<int, string>
	 */
	protected function widget_keywords(): array {
		return array( 'events', 'calendar', 'list', 'featured' );
	}

	/**
	 * Scripts Elementor loads for this widget (the editor preview loads them up front).
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( 'eventrise-events', 'eventrise-modal' );
	}

	/**
	 * Styles Elementor loads for this widget.
	 *
	 * @return array<int, string>
	 */
	public function get_style_depends(): array {
		return array( 'eventrise-events-style', 'eventrise-modal' );
	}

	/**
	 * Panel controls, one per `[eventrise_events]` attribute.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'section_events',
			array(
				'label' => __( 'Events', 'eventrise' ),
			)
		);

		$this->add_control(
			'organization',
			array(
				'label'       => __( 'Organization slug', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'your-organization',
				'description' => __( 'Leave empty to use the organization from Settings → Eventrise.', 'eventrise' ),
				'label_block' => true,
				'default'     => '',
			)
		);

		$this->add_control(
			'show_featured',
			array(
				'label'        => __( 'Featured events', 'eventrise' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( "Shown only when the organization's Eventrise landing page is enabled.", 'eventrise' ),
			)
		);

		$this->add_control(
			'show_list',
			array(
				'label'        => __( 'Events list', 'eventrise' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_calendar',
			array(
				'label'        => __( 'Calendar', 'eventrise' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'default_view',
			array(
				'label'   => __( 'Default view', 'eventrise' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'list',
				'options' => array(
					'list'     => __( 'List', 'eventrise' ),
					'calendar' => __( 'Calendar', 'eventrise' ),
				),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'       => __( 'Maximum events in list', 'eventrise' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 100,
				'step'        => 1,
				'default'     => 0,
				'description' => __( "Enter 0 to show all upcoming events (up to 100). This doesn't limit the calendar or featured section.", 'eventrise' ),
			)
		);

		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Events heading', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Events', 'eventrise' ),
				'default'     => '',
			)
		);

		$this->add_control(
			'featured_heading',
			array(
				'label'       => __( 'Featured heading', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Featured Events', 'eventrise' ),
				'description' => __( 'Leave empty for the default.', 'eventrise' ),
				'default'     => '',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Print the events through `[eventrise_events]`.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();

		$this->print_html(
			$this->shortcodes()->events(
				array(
					'organization'     => self::text( $settings, 'organization' ),
					'show_featured'    => self::yes_no( $settings, 'show_featured' ),
					'show_list'        => self::yes_no( $settings, 'show_list' ),
					'show_calendar'    => self::yes_no( $settings, 'show_calendar' ),
					'default_view'     => self::text( $settings, 'default_view' ),
					'limit'            => self::text( $settings, 'limit' ),
					'heading'          => self::text( $settings, 'heading' ),
					'featured_heading' => self::text( $settings, 'featured_heading' ),
				)
			)
		);
	}
}
