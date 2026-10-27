<?php
/**
 * Elementor integration loader.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Integrations\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Adds an "Eventrise" category and four Eventrise widgets to Elementor's panel.
 *
 * Elementor is never required. This class only hooks Elementor's own
 * registration actions, which never fire without it, and checks again inside
 * each callback before it touches a widget class: the widget files extend
 * `\Elementor\Widget_Base`, so the autoloader must not reach them on a site
 * without Elementor.
 *
 * Each widget renders through the matching shortcode handler, so a widget, a
 * shortcode and a block with the same settings print the same markup.
 */
final class Elementor {

	/**
	 * Panel category every Eventrise widget sits in.
	 */
	public const CATEGORY = 'eventrise';

	/**
	 * Wire the Elementor hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
	}

	/**
	 * Whether Elementor has loaded and its widget base class exists.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return did_action( 'elementor/loaded' ) > 0 && class_exists( '\Elementor\Widget_Base' );
	}

	/**
	 * Widget classes, in panel order.
	 *
	 * @return array<int, class-string<Base_Widget>>
	 */
	public static function widget_classes(): array {
		return array(
			Buy_Button_Widget::class,
			Checkout_Embed_Widget::class,
			Events_Widget::class,
			Events_Grid_Widget::class,
		);
	}

	/**
	 * Add the "Eventrise" category to the widget panel.
	 *
	 * @param mixed $elements_manager Elementor's `\Elementor\Elements_Manager`.
	 * @return void
	 */
	public function register_category( $elements_manager ): void {
		if ( ! self::is_available() || ! is_object( $elements_manager ) || ! method_exists( $elements_manager, 'add_category' ) ) {
			return;
		}

		$elements_manager->add_category(
			self::CATEGORY,
			array(
				'title' => __( 'Eventrise', 'eventrise' ),
				'icon'  => 'eicon-calendar',
			)
		);
	}

	/**
	 * Register the Eventrise widgets.
	 *
	 * @param mixed $widgets_manager Elementor's `\Elementor\Widgets_Manager`.
	 * @return void
	 */
	public function register_widgets( $widgets_manager ): void {
		if ( ! self::is_available() || ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) ) {
			return;
		}

		foreach ( self::widget_classes() as $widget_class ) {
			$widgets_manager->register( new $widget_class() );
		}
	}
}
