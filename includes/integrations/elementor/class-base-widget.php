<?php
/**
 * Shared base of the Eventrise Elementor widgets.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Integrations\Elementor;

use Eventrise\Plugin\Helpers\Admin_Notice;
use Eventrise\Plugin\Shortcodes\Shortcodes;

defined( 'ABSPATH' ) || exit;

/**
 * What every Eventrise widget shares: the panel category and keywords, the
 * shortcode handlers it renders through, and the editor-only placeholder.
 *
 * Loaded only after Elementor fires `elementor/widgets/register` (see
 * {@see Elementor::register_widgets()}), never on a site without Elementor.
 *
 * A widget never builds markup itself. `render()` maps the panel settings onto
 * the matching shortcode's attributes and prints what the shortcode handler
 * returns, so the sanitizers, the stylesheet enqueue and the renderer are the
 * shortcode's and the block's, and the three surfaces cannot drift apart.
 * There is no `content_template()`: Elementor renders the editor preview on
 * the server, through the same `render()`.
 */
abstract class Base_Widget extends \Elementor\Widget_Base {

	/**
	 * Panel categories.
	 *
	 * @return array<int, string>
	 */
	public function get_categories(): array {
		return array( Elementor::CATEGORY );
	}

	/**
	 * Panel search keywords: the shared three plus the widget's own.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords(): array {
		return array_merge( array( 'eventrise', 'tickets', 'checkout' ), $this->widget_keywords() );
	}

	/**
	 * Keywords specific to one widget.
	 *
	 * @return array<int, string>
	 */
	abstract protected function widget_keywords(): array;

	/**
	 * Never let Elementor's element cache keep a copy of the output.
	 *
	 * The events widgets show live event data, and every widget follows the
	 * plugin's settings (environment, default height). Elementor already treats
	 * a widget as dynamic by default; this says so on purpose.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * The shortcode handlers each widget renders through.
	 *
	 * @return Shortcodes
	 */
	protected function shortcodes(): Shortcodes {
		return new Shortcodes();
	}

	/**
	 * A text setting as a string, whatever Elementor stored.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 * @param string               $key      Setting key.
	 * @return string
	 */
	protected static function text( array $settings, string $key ): string {
		$value = $settings[ $key ] ?? '';

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A switcher setting in the shortcode's `yes` / `no` spelling.
	 *
	 * Elementor stores a switcher that is on as its `return_value` (`yes`) and
	 * one that is off as an empty string.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 * @param string               $key      Setting key.
	 * @return string
	 */
	protected static function yes_no( array $settings, string $key ): string {
		return 'yes' === self::text( $settings, $key ) ? 'yes' : 'no';
	}

	/**
	 * Whether this render is for Elementor's editor (the panel's live preview).
	 *
	 * @return bool
	 */
	protected function is_editor(): bool {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}

		$elementor = \Elementor\Plugin::$instance;
		if ( ! is_object( $elementor ) ) {
			return false;
		}

		if ( isset( $elementor->editor ) && $elementor->editor->is_edit_mode() ) {
			return true;
		}

		return isset( $elementor->preview ) && $elementor->preview->is_preview_mode();
	}

	/**
	 * Print the "enter your event" placeholder, in the editor only.
	 *
	 * A widget with no event prints nothing on the public page. In the editor
	 * the organizer, who can edit posts, sees what is missing.
	 *
	 * @param string $message Translated message.
	 * @return void
	 */
	protected function print_missing_event( string $message ): void {
		if ( $this->is_editor() ) {
			$this->print_html( Admin_Notice::render( $message ) );
		}
	}

	/**
	 * Print markup a shared renderer built.
	 *
	 * @param string $html Markup escaped by the renderer that built it.
	 * @return void
	 */
	protected function print_html( string $html ): void {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the shared Rendering\* classes, the same markup the shortcodes return.
	}
}
