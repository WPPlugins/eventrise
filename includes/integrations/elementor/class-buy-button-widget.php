<?php
/**
 * Elementor widget: Eventrise Buy Tickets.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Integrations\Elementor;

use Elementor\Controls_Manager;
use Eventrise\Plugin\Helpers\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * A Get Tickets button that opens checkout in the popup.
 *
 * Renders through `[eventrise_button]`, so its markup is the Get Tickets
 * Button block's: `<a href="{checkout url}" role="button" data-eventrise-checkout="{event}" …>`.
 *
 * The style controls set the plugin's own custom properties
 * (`--eventrise-accent`, `--eventrise-accent-hover`, `--eventrise-button-label`,
 * `--eventrise-radius-button`) on the widget wrapper. The button's stylesheet is
 * built `!important`, so a plain colour rule on the link would lose; the
 * custom properties are how its colours are meant to be changed.
 */
class Buy_Button_Widget extends Base_Widget {

	/**
	 * Widget id, also the `widgetType` Elementor stores.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'eventrise-buy-button';
	}

	/**
	 * Panel title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Eventrise Buy Tickets', 'eventrise' );
	}

	/**
	 * Panel icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-button';
	}

	/**
	 * Keywords specific to this widget.
	 *
	 * @return array<int, string>
	 */
	protected function widget_keywords(): array {
		return array( 'button', 'buy', 'popup', 'modal' );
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
		return array( 'eventrise-modal', 'eventrise-event-button-style' );
	}

	/**
	 * Panel controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'section_event',
			array(
				'label' => __( 'Event', 'eventrise' ),
			)
		);

		$this->add_control(
			'event_slug',
			array(
				'label'       => __( 'Event slug', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'summer-fest',
				'description' => __( 'The last part of your event page address, as in eventrise.com/your-organization/summer-fest.', 'eventrise' ),
				'label_block' => true,
				'default'     => '',
			)
		);

		$this->add_control(
			'label',
			array(
				'label'       => __( 'Button label', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Get Tickets', 'eventrise' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'button_style',
			array(
				'label'   => __( 'Button style', 'eventrise' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'primary',
				'options' => array(
					'primary'   => __( 'Primary', 'eventrise' ),
					'secondary' => __( 'Secondary', 'eventrise' ),
					'link'      => __( 'Link', 'eventrise' ),
				),
			)
		);

		$this->add_control(
			'height',
			array(
				'label'       => __( 'Popup height (px)', 'eventrise' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 400,
				'max'         => 2000,
				'step'        => 10,
				'default'     => '',
				'description' => __( 'Leave empty to use the default height from Settings → Eventrise.', 'eventrise' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_presets',
			array(
				'label' => __( 'Checkout presets', 'eventrise' ),
			)
		);

		$this->add_control(
			'promo_code',
			array(
				'label'       => __( 'Promo code', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'description' => __( 'Checkout opens with this code applied.', 'eventrise' ),
				'default'     => '',
			)
		);

		$this->add_control(
			'ticket_id',
			array(
				'label'       => __( 'Ticket ID', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'description' => __( 'Copy it from the ticket in your Eventrise dashboard. Checkout opens with this ticket selected, and the buyer still confirms it.', 'eventrise' ),
				'label_block' => true,
				'default'     => '',
			)
		);

		$this->add_control(
			'quantity',
			array(
				'label'     => __( 'Quantity', 'eventrise' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 20,
				'step'      => 1,
				'default'   => 1,
				'condition' => array(
					'ticket_id!' => '',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_button_style',
			array(
				'label' => __( 'Button', 'eventrise' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'align',
			array(
				'label'     => __( 'Alignment', 'eventrise' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => __( 'Left', 'eventrise' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'eventrise' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => __( 'Right', 'eventrise' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					'{{WRAPPER}}' => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_color',
			array(
				'label'     => __( 'Button color', 'eventrise' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}}' => '--eventrise-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_hover_color',
			array(
				'label'     => __( 'Hover color', 'eventrise' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}}' => '--eventrise-accent-hover: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => __( 'Label color', 'eventrise' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}}' => '--eventrise-button-label: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'border_radius',
			array(
				'label'      => __( 'Corner radius', 'eventrise' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}}' => '--eventrise-radius-button: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Print the button through `[eventrise_button]`.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();

		if ( '' === Sanitizer::slug( self::text( $settings, 'event_slug' ) ) ) {
			$this->print_missing_event( __( 'Enter your event slug in the widget settings to show the button.', 'eventrise' ) );
			return;
		}

		$ticket = self::text( $settings, 'ticket_id' );

		$this->print_html(
			$this->shortcodes()->button(
				array(
					'event'    => self::text( $settings, 'event_slug' ),
					'label'    => self::text( $settings, 'label' ),
					'height'   => self::text( $settings, 'height' ),
					'style'    => self::text( $settings, 'button_style' ),
					'promo'    => self::text( $settings, 'promo_code' ),
					'ticket'   => $ticket,
					// The panel hides the quantity without a ticket; its stored value can linger.
					'quantity' => '' !== trim( $ticket ) ? self::text( $settings, 'quantity' ) : '',
				)
			)
		);
	}
}
