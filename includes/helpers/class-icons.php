<?php
/**
 * Inline SVG icon markup.
 *
 * @package Eventrise\Plugin\Helpers
 */

namespace Eventrise\Plugin\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's inline SVG icon set.
 *
 * The markup lives in class constants rather than being read from disk: the
 * matching files under `assets/icons/` are provenance only, so rendering costs
 * no filesystem I/O and the output is a compile-time constant that no host-side
 * file edit can turn into untrusted HTML.
 *
 * Every glyph is stroked with `currentColor` and ships without intrinsic
 * `width`/`height`, so the tab colour and the icon size both come from CSS
 * (`.eventrise-events__icon` is expected to set `width`/`height`, typically
 * `1em`).
 *
 * @see assets/icons/README.md For provenance and the normalization rules.
 */
final class Icons {

	/**
	 * Every icon name {@see self::svg()} can render.
	 *
	 * @var string[]
	 */
	public const NAMES = array( 'agenda', 'calendar', 'chevron-left', 'chevron-right' );

	/**
	 * Base BEM class applied to every icon.
	 *
	 * @var string
	 */
	private const BASE_CLASS = 'eventrise-events__icon';

	/**
	 * Characters allowed in a caller-supplied extra class list.
	 *
	 * @var string
	 */
	private const CLASS_ALLOWED = '/[^A-Za-z0-9_\- ]/';

	/**
	 * The `viewBox` of each icon, verbatim from its source export.
	 *
	 * @var array<string,string>
	 */
	private const VIEW_BOXES = array(
		'agenda'        => '0 0 11.5469 11.5469',
		'calendar'      => '0 0 10.7998 10.7998',
		'chevron-left'  => '-0.5 -0.5 16 16',
		'chevron-right' => '-0.5 -0.5 16 16',
	);

	/**
	 * Agenda / list glyph - Figma "Icons / 12px / Agenda". Three rules with
	 * three checkbox squares; the LIST tab icon.
	 *
	 * @var string
	 */
	private const BODY_AGENDA = '<path d="M4.01562 1.55469H11.0469" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M4.01562 5.77344H11.0469" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M4.01562 9.99219H11.0469" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M0.851562 0.5H2.25781C2.25781 0.5 2.60938 0.5 2.60938 0.851562V2.25781C2.60938 2.25781 2.60938 2.60938 2.25781 2.60938H0.851562C0.851562 2.60938 0.5 2.60938 0.5 2.25781V0.851562C0.5 0.851562 0.5 0.5 0.851562 0.5Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M0.851562 4.71875H2.25781C2.25781 4.71875 2.60938 4.71875 2.60938 5.07031V6.47656C2.60938 6.47656 2.60938 6.82812 2.25781 6.82812H0.851562C0.851562 6.82812 0.5 6.82812 0.5 6.47656V5.07031C0.5 5.07031 0.5 4.71875 0.851562 4.71875Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M0.851562 8.9375H2.25781C2.25781 8.9375 2.60938 8.9375 2.60938 9.28906V10.6953C2.60938 10.6953 2.60938 11.0469 2.25781 11.0469H0.851562C0.851562 11.0469 0.5 11.0469 0.5 10.6953V9.28906C0.5 9.28906 0.5 8.9375 0.851562 8.9375Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/>';

	/**
	 * Calendar glyph - Figma "Icons / 12px / Calendar". Bordered month grid with
	 * four day marks; the CALENDAR tab icon.
	 *
	 * @var string
	 */
	private const BODY_CALENDAR = '<path d="M2.95582 5.19625C2.84334 5.19625 2.75215 5.10506 2.75215 4.99257C2.75215 4.88009 2.84334 4.7889 2.95582 4.7889" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M2.95587 5.19625C3.06835 5.19625 3.15954 5.10506 3.15954 4.99258C3.15954 4.88009 3.06835 4.7889 2.95587 4.7889" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M5.3999 5.19625C5.28741 5.19625 5.19622 5.10506 5.19622 4.99257C5.19622 4.88009 5.28741 4.7889 5.3999 4.7889" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M5.39993 5.19625C5.51241 5.19625 5.6036 5.10506 5.6036 4.99258C5.6036 4.88009 5.51241 4.7889 5.39993 4.7889" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M2.95582 8.04771C2.84334 8.04771 2.75215 7.95655 2.75215 7.84404C2.75215 7.73155 2.84334 7.64036 2.95582 7.64036" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M2.95587 8.04771C3.06835 8.04771 3.15954 7.95654 3.15954 7.84403C3.15954 7.73155 3.06835 7.64036 2.95587 7.64036" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M5.3999 8.04771C5.28741 8.04771 5.19622 7.95655 5.19622 7.84404C5.19622 7.73155 5.28741 7.64036 5.3999 7.64036" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M5.39993 8.04771C5.51241 8.04771 5.6036 7.95654 5.6036 7.84403C5.6036 7.73155 5.51241 7.64036 5.39993 7.64036" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M7.84404 5.19625C7.73155 5.19625 7.64036 5.10506 7.64036 4.99257C7.64036 4.88009 7.73155 4.7889 7.84404 4.7889" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M7.84405 5.19625C7.95656 5.19625 8.04773 5.10506 8.04773 4.99258C8.04773 4.88009 7.95656 4.7889 7.84405 4.7889" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M1.3264 1.73377C1.11033 1.73377 0.903109 1.81961 0.75032 1.97239C0.597539 2.12518 0.511702 2.3324 0.511702 2.54847V9.47344C0.511702 9.6895 0.597539 9.89676 0.75032 10.0495C0.903109 10.2023 1.11033 10.2881 1.3264 10.2881H9.47343C9.68949 10.2881 9.89675 10.2023 10.0495 10.0495C10.2023 9.89676 10.2881 9.6895 10.2881 9.47344V2.54847C10.2881 2.3324 10.2023 2.12518 10.0495 1.97239C9.89675 1.81961 9.68949 1.73377 9.47343 1.73377H1.3264Z" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M2.54845 0.511702V2.95581" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M8.25138 0.511702V2.95581" stroke="currentColor" stroke-width="1.0234" stroke-linecap="round" stroke-linejoin="round"/>';

	/**
	 * Left chevron - the Eventrise design-system chevron, transcribed from
	 * `web/packages/ui/src/icons/chevron-left.tsx`. Pagination "previous".
	 *
	 * @var string
	 */
	private const BODY_CHEVRON_LEFT = '<path d="M10.15625 14.53125 3.4562500000000003 7.83125a0.468125 0.468125 0 0 1 0 -0.6625000000000001L10.15625 0.46875" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round"/>';

	/**
	 * Right chevron - the Eventrise design-system chevron, transcribed from
	 * `web/packages/ui/src/icons/chevron-right.tsx`. Pagination "next".
	 *
	 * @var string
	 */
	private const BODY_CHEVRON_RIGHT = '<path d="m3.4375 0.46875 6.7 6.7a0.468125 0.468125 0 0 1 0 0.6625000000000001L3.4375 14.53125" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round"/>';

	/**
	 * Inner markup of each icon, keyed by name.
	 *
	 * @var array<string,string>
	 */
	private const BODIES = array(
		'agenda'        => self::BODY_AGENDA,
		'calendar'      => self::BODY_CALENDAR,
		'chevron-left'  => self::BODY_CHEVRON_LEFT,
		'chevron-right' => self::BODY_CHEVRON_RIGHT,
	);

	/**
	 * Inline SVG markup for a plugin icon.
	 *
	 * @param string $name  One of self::NAMES.
	 * @param string $class Extra CSS classes (space separated); always prefixed
	 *                      by `eventrise-events__icon`. Sanitized to
	 *                      `[A-Za-z0-9_- ]` and escaped.
	 * @return string `'<svg ...>'`, or `''` for an unknown name. The markup is a
	 *                static constant with only the class attribute injected via
	 *                {@see esc_attr()}. Callers echo it through
	 *                `wp_kses( …, Escaper::allowed_html() )`.
	 */
	public static function svg( string $name, string $class = '' ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound -- `$class` names the HTML attribute it fills and is this helper's agreed signature; renaming it would only make call sites read worse.
		if ( ! isset( self::BODIES[ $name ], self::VIEW_BOXES[ $name ] ) ) {
			return '';
		}

		$extra   = (string) preg_replace( self::CLASS_ALLOWED, '', $class );
		$classes = self::BASE_CLASS . ' ' . self::BASE_CLASS . '--' . $name . ' ' . $extra;
		$classes = trim( (string) preg_replace( '/\s+/', ' ', $classes ) );

		return '<svg class="' . esc_attr( $classes ) . '"'
			. ' viewBox="' . self::VIEW_BOXES[ $name ] . '"'
			. ' xmlns="http://www.w3.org/2000/svg"'
			. ' aria-hidden="true" focusable="false" fill="none">'
			. self::BODIES[ $name ]
			. '</svg>';
	}
}
