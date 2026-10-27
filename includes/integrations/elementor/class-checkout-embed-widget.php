<?php
/**
 * Elementor widget: Eventrise Checkout (inline).
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Integrations\Elementor;

use Elementor\Controls_Manager;
use Eventrise\Plugin\Helpers\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * The full checkout, inline on the page.
 *
 * Renders through `[eventrise_embed]`, so its markup is the Event Embed
 * block's (`Iframe_Renderer`).
 */
class Checkout_Embed_Widget extends Base_Widget {

	/**
	 * Widget id, also the `widgetType` Elementor stores.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'eventrise-checkout-embed';
	}

	/**
	 * Panel title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Eventrise Checkout (inline)', 'eventrise' );
	}

	/**
	 * Panel icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-checkout';
	}

	/**
	 * Keywords specific to this widget.
	 *
	 * @return array<int, string>
	 */
	protected function widget_keywords(): array {
		return array( 'embed', 'iframe', 'inline' );
	}

	/**
	 * Scripts Elementor loads for this widget (the editor preview loads them up front).
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( 'eventrise-embed' );
	}

	/**
	 * Styles Elementor loads for this widget.
	 *
	 * @return array<int, string>
	 */
	public function get_style_depends(): array {
		return array( 'eventrise-event-embed-style' );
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
			'auto_height',
			array(
				'label'        => __( 'Fit height to checkout', 'eventrise' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Grows and shrinks with the checkout, so visitors never scroll inside it. The height below is used until checkout loads.', 'eventrise' ),
			)
		);

		$this->add_control(
			'height',
			array(
				'label'       => __( 'Height (px)', 'eventrise' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 400,
				'max'         => 2000,
				'step'        => 10,
				'default'     => '',
				'description' => __( 'Leave empty to use the default height from Settings → Eventrise.', 'eventrise' ),
			)
		);

		$this->add_control(
			'promo_code',
			array(
				'label'       => __( 'Promo code', 'eventrise' ),
				'type'        => Controls_Manager::TEXT,
				'description' => __( 'Applied when checkout loads. Leave blank for none.', 'eventrise' ),
				'default'     => '',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Print the checkout through `[eventrise_embed]`.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();

		if ( '' === Sanitizer::slug( self::text( $settings, 'event_slug' ) ) ) {
			$this->print_missing_event( __( 'Enter your event slug in the widget settings to show checkout.', 'eventrise' ) );
			return;
		}

		$this->print_html(
			$this->shortcodes()->embed(
				array(
					'event'      => self::text( $settings, 'event_slug' ),
					'height'     => self::text( $settings, 'height' ),
					'promo'      => self::text( $settings, 'promo_code' ),
					'autoheight' => self::yes_no( $settings, 'auto_height' ),
				)
			)
		);
	}
}
