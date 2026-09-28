<?php
/**
 * Output escaping helpers.
 *
 * @package Eventrise\Plugin\Helpers
 */

namespace Eventrise\Plugin\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Allow-list for {@see wp_kses()} at the points where the Events block echoes
 * markup built by the `Rendering\Events\*` builders and {@see Icons::svg()}.
 *
 * The builders already escape every value they interpolate; running their
 * output through `wp_kses()` again at the echo keeps escaping late and visible
 * at the output site. The list names exactly the tags and attributes those
 * builders emit — a builder that starts emitting a new tag or attribute must
 * add it here, or `wp_kses()` strips it (Escaper_Test pins the builders'
 * output surviving unchanged).
 */
final class Escaper {

	/**
	 * Tags and attributes the Events block markup builders emit.
	 *
	 * @return array<string, array<string, bool>> `wp_kses()` allowed-HTML map.
	 */
	public static function allowed_html(): array {
		$common = array(
			'class'           => true,
			'id'              => true,
			'role'            => true,
			'hidden'          => true,
			'tabindex'        => true,
			'title'           => true,
			'aria-label'      => true,
			'aria-labelledby' => true,
			'aria-hidden'     => true,
			'aria-live'       => true,
			'aria-controls'   => true,
			'aria-expanded'   => true,
			'aria-selected'   => true,
			'data-*'          => true,
		);

		$tags = array( 'div', 'section', 'article', 'span', 'p', 'h2', 'h3', 'h4', 'ul', 'li', 'caption', 'thead', 'tbody', 'tr' );

		$allowed = array();
		foreach ( $tags as $tag ) {
			$allowed[ $tag ] = $common;
		}

		$allowed['a']      = $common + array(
			'href'   => true,
			'rel'    => true,
			'target' => true,
		);
		$allowed['button'] = $common + array( 'type' => true );
		$allowed['img']    = $common + array(
			'src'      => true,
			'alt'      => true,
			'loading'  => true,
			'decoding' => true,
		);
		$allowed['time']   = $common + array( 'datetime' => true );
		$allowed['table']  = $common;
		$allowed['th']     = $common + array( 'scope' => true );
		$allowed['td']     = $common;
		$allowed['svg']    = array(
			'class'       => true,
			'viewbox'     => true,
			'xmlns'       => true,
			'aria-hidden' => true,
			'focusable'   => true,
			'fill'        => true,
		);
		$allowed['path']   = array(
			'd'               => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		);

		return $allowed;
	}
}
