<?php
/**
 * Shared markup fragments for the Events block.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

use Eventrise\Plugin\Helpers\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * The Events block's shared HTML fragments.
 *
 * Every list row, calendar entry and featured card is assembled from the same
 * handful of pieces — an image, a meta line, a name, a description and an
 * action pair — so they live here once instead of being re-typed per view. The
 * class names are a contract with `src/frontend/events.scss` and
 * `src/frontend/events.js`: renaming one here silently unstyles or unwires the
 * matching surface, so treat them as fixed.
 *
 * Input is always a view model produced by {@see Normalizer}, i.e. plain text
 * fields that came from a remote, versionless public API. Nothing here trusts a
 * key to exist or to hold the type it held yesterday, and every value is
 * escaped for the context it lands in on the way out.
 */
final class Markup_Helpers {

	/**
	 * Heading tags {@see self::name_row()} will emit.
	 *
	 * @var string[]
	 */
	private const NAME_TAGS = array( 'h3', 'h4' );

	/**
	 * Action-row variants {@see self::actions()} understands.
	 *
	 * @var string[]
	 */
	private const ACTION_VARIANTS = array( 'row', 'featured-horizontal', 'featured-vertical' );

	/**
	 * Renders an event's cover image, or a placeholder when it has none.
	 *
	 * The image is decorative in this context — the event name sits beside it
	 * as real text — so `alt` is deliberately empty and the placeholder is
	 * `aria-hidden`.
	 *
	 * The placeholder also covers a URL `esc_url()` rejects — a disallowed
	 * scheme would otherwise leave `src=""`, which browsers render as a broken
	 * image and some re-request the current page for.
	 *
	 * @param array  $event View model from {@see Normalizer::normalize()}.
	 * @param string $class Extra class for the wrapper, e.g. `eventrise-events__featured-image`.
	 * @return string Image markup.
	 */
	public static function image( array $event, string $class ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound -- `$class` names the HTML attribute it fills, matching `Icons::svg()`.
		$src   = esc_url( self::field( $event, 'image_url' ) );
		$extra = trim( $class );

		if ( '' !== $src ) {
			$classes = '' === $extra ? 'eventrise-events__image' : 'eventrise-events__image ' . $extra;

			return '<div class="' . esc_attr( $classes ) . '">'
				. '<img class="eventrise-events__img" src="' . $src . '" alt="" loading="lazy" decoding="async" />'
				. '</div>';
		}

		$classes = 'eventrise-events__image eventrise-events__image--placeholder';
		$classes = '' === $extra ? $classes : $classes . ' ' . $extra;

		return '<div class="' . esc_attr( $classes ) . '" aria-hidden="true">'
			. self::icon( 'calendar', 'eventrise-events__image-icon' )
			. '</div>';
	}

	/**
	 * Renders the date / time / location line.
	 *
	 * The location segment is dropped entirely when the event has no usable
	 * venue, separator included — a dangling bullet reads as a rendering bug.
	 *
	 * @param array $event View model from {@see Normalizer::normalize()}.
	 * @return string Meta paragraph markup.
	 */
	public static function meta_row( array $event ): string {
		$location = self::field( $event, 'location' );

		$html = '<p class="eventrise-events__meta">'
			. '<time class="eventrise-events__meta-item" datetime="' . esc_attr( self::field( $event, 'datetime_attr' ) ) . '">'
			. esc_html( self::field( $event, 'date_label' ) )
			. '</time>'
			. self::separator()
			. '<span class="eventrise-events__meta-item">' . esc_html( self::field( $event, 'time_label' ) ) . '</span>';

		if ( '' !== $location ) {
			$html .= self::separator()
				. '<span class="eventrise-events__meta-item">' . esc_html( $location ) . '</span>';
		}

		return $html . '</p>';
	}

	/**
	 * Renders the "Sales have ended" chip, when it applies.
	 *
	 * @param array $event View model from {@see Normalizer::normalize()}.
	 * @return string Chip markup, or an empty string while sales are open.
	 */
	public static function sales_chip( array $event ): string {
		if ( ! self::flag( $event, 'sales_ended' ) ) {
			return '';
		}

		return '<span class="eventrise-events__chip">' . esc_html__( 'Sales have ended', 'eventrise' ) . '</span>';
	}

	/**
	 * Renders the event name plus its status chip.
	 *
	 * @param array  $event View model from {@see Normalizer::normalize()}.
	 * @param string $tag   Heading tag, `h3` or `h4`; anything else falls back to `h3`.
	 * @return string Name row markup.
	 */
	public static function name_row( array $event, string $tag ): string {
		$heading = in_array( $tag, self::NAME_TAGS, true ) ? $tag : 'h3';

		return '<div class="eventrise-events__name-row">'
			. '<' . $heading . ' class="eventrise-events__name">' . esc_html( self::field( $event, 'name' ) ) . '</' . $heading . '>'
			. self::sales_chip( $event )
			. '</div>';
	}

	/**
	 * Renders the primary "Buy Tickets" action.
	 *
	 * The `data-eventrise-*` attributes are what `src/frontend/modal.js` reads
	 * to open checkout in the modal instead of navigating away.
	 *
	 * @param array $event View model from {@see Normalizer::normalize()}.
	 * @return string Anchor markup.
	 */
	public static function buy_button( array $event ): string {
		$name = self::field( $event, 'name' );

		$label = sprintf(
			/* translators: %s: event name. */
			__( 'Buy tickets for %s', 'eventrise' ),
			$name
		);

		return '<a class="eventrise-events__button eventrise-events__button--primary"'
			. ' href="' . esc_url( self::field( $event, 'checkout_url' ) ) . '"'
			. ' data-eventrise-checkout="' . esc_attr( self::field( $event, 'slug' ) ) . '"'
			. ' data-eventrise-height="' . esc_attr( (string) self::height( $event ) ) . '"'
			. ' aria-label="' . esc_attr( $label ) . '">'
			. esc_html__( 'Buy Tickets', 'eventrise' )
			. '</a>';
	}

	/**
	 * Renders the secondary "View Event" action.
	 *
	 * This one deliberately opts out of the modal (`data-eventrise-no-modal`)
	 * and opens the public event page in a new tab — it is a link to Eventrise,
	 * not a checkout session.
	 *
	 * @param array $event View model from {@see Normalizer::normalize()}.
	 * @return string Anchor markup.
	 */
	public static function view_button( array $event ): string {
		$name = self::field( $event, 'name' );

		$label = sprintf(
			/* translators: %s: event name. */
			__( 'View %s', 'eventrise' ),
			$name
		);

		return '<a class="eventrise-events__button eventrise-events__button--outline"'
			. ' href="' . esc_url( self::field( $event, 'event_url' ) ) . '"'
			. ' target="_blank" rel="noopener" data-eventrise-no-modal=""'
			. ' aria-label="' . esc_attr( $label ) . '">'
			. esc_html__( 'View Event', 'eventrise' )
			. '</a>';
	}

	/**
	 * Renders the action row for one event.
	 *
	 * Button order is variant-specific because the visual hierarchy differs:
	 * the horizontal featured card puts the primary action last (right-most,
	 * against the card edge), the vertical card puts it first (top of a stack),
	 * and a plain list row shows only the one action that matters.
	 *
	 * @param array  $event   View model from {@see Normalizer::normalize()}.
	 * @param string $variant `row`, `featured-horizontal` or `featured-vertical`;
	 *                        anything else is treated as `row`.
	 * @return string Actions wrapper markup.
	 */
	public static function actions( array $event, string $variant ): string {
		$mode = in_array( $variant, self::ACTION_VARIANTS, true ) ? $variant : 'row';
		$buy  = self::flag( $event, 'buy' );

		if ( ! $buy ) {
			$buttons = self::view_button( $event );
		} elseif ( 'featured-horizontal' === $mode ) {
			$buttons = self::view_button( $event ) . self::buy_button( $event );
		} elseif ( 'featured-vertical' === $mode ) {
			$buttons = self::buy_button( $event ) . self::view_button( $event );
		} else {
			$buttons = self::buy_button( $event );
		}

		return '<div class="' . esc_attr( 'eventrise-events__actions eventrise-events__actions--' . $mode ) . '">'
			. $buttons
			. '</div>';
	}

	/**
	 * Renders the summary line, line-clamped to `$clamp` lines.
	 *
	 * @param array $event View model from {@see Normalizer::normalize()}.
	 * @param int   $clamp Number of lines the CSS clamp allows.
	 * @return string Description markup, or an empty string when there is none.
	 */
	public static function desc( array $event, int $clamp ): string {
		$text = self::field( $event, 'short_description' );

		if ( '' === $text ) {
			return '';
		}

		return '<p class="' . esc_attr( 'eventrise-events__desc eventrise-events__desc--clamp-' . (int) $clamp ) . '">'
			. esc_html( $text )
			. '</p>';
	}

	/**
	 * Renders one of the plugin's inline SVG icons.
	 *
	 * A thin pass-through so the markup classes never have to import
	 * {@see Icons} themselves.
	 *
	 * @param string $name  Icon name; see `Icons::NAMES`.
	 * @param string $class Extra CSS classes for the `<svg>`.
	 * @return string SVG markup, or an empty string for an unknown name.
	 */
	public static function icon( string $name, string $class = '' ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound -- `$class` names the HTML attribute it fills, matching `Icons::svg()`.
		return Icons::svg( $name, $class );
	}

	/**
	 * The decorative bullet between two meta items.
	 *
	 * @return string Separator markup.
	 */
	private static function separator(): string {
		return '<span class="eventrise-events__meta-sep" aria-hidden="true"></span>';
	}

	/**
	 * Reads a view-model field as a string.
	 *
	 * @param array  $event View model.
	 * @param string $key   Field name.
	 * @return string Field value, or an empty string when it is missing or non-scalar.
	 */
	private static function field( array $event, string $key ): string {
		if ( ! isset( $event[ $key ] ) || ! is_scalar( $event[ $key ] ) ) {
			return '';
		}

		return (string) $event[ $key ];
	}

	/**
	 * Reads a strictly-boolean view-model flag.
	 *
	 * @param array  $event View model.
	 * @param string $key   Field name.
	 * @return bool True only when the field is boolean `true`.
	 */
	private static function flag( array $event, string $key ): bool {
		return isset( $event[ $key ] ) && true === $event[ $key ];
	}

	/**
	 * Reads the modal iframe height.
	 *
	 * @param array $event View model.
	 * @return int Height in pixels, or 0 when the field is missing or non-numeric.
	 */
	private static function height( array $event ): int {
		if ( ! isset( $event['height'] ) || ! is_numeric( $event['height'] ) ) {
			return 0;
		}

		return (int) $event['height'];
	}
}
