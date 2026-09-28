<?php
/**
 * Month-calendar markup for the Events block.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the "Eventrise Events" block's month view.
 *
 * This is the markup half of the calendar: {@see Calendar_Grid} decides which
 * dates land in which week and which events land on which date, and this class
 * turns that model into HTML. It never fetches, never sorts and never parses an
 * API payload — everything it needs is already on the view model it is handed.
 *
 * Two constraints shape the output and neither is cosmetic:
 *
 * 1. **`src/frontend/events.js` re-renders `<tbody>` client-side** when the
 *    viewer changes month, using the same attribute names, classes and order
 *    emitted here. The two implementations are one contract in two languages:
 *    a class renamed on this side silently stops matching on that side, and the
 *    only symptom is a calendar that stops responding after the first click.
 *    Change them together.
 * 2. **Every dynamic value is escaped at the point it enters the string.** The
 *    event name, URL and time label all originate in a remote API payload, so
 *    the chip title attribute and the chip text are escaped separately even
 *    though they carry the same value.
 *
 * All four public methods return markup rather than echoing it, so a caller
 * composes them into a larger buffer without output buffering.
 */
final class Calendar_Markup {

	/**
	 * How many event chips a day cell shows before it collapses the rest.
	 *
	 * Chips past this index stay in the DOM — they are marked `--overflow` and
	 * hidden by CSS, so the "+N more" button only has to toggle a class and the
	 * markup stays complete for a viewer with JS disabled.
	 *
	 * @var int
	 */
	public const MAX_VISIBLE_CHIPS = 3;

	/**
	 * Render a whole month: header, navigation, weekday row, grid and detail panel.
	 *
	 * Navigation buttons are disabled at the ends of the range rather than
	 * hidden, so the header keeps its width and the focus order never changes
	 * as the viewer walks through months. Bounds are inclusive `Y-m` keys and
	 * are compared as strings, which is chronological for a zero-padded key; an
	 * empty bound disables nothing, because "unknown" is not "at the end".
	 *
	 * @param array  $vm          View model from {@see Calendar_Grid::view_model()}.
	 * @param string $instance_id Block wrapper id, e.g. `eventrise-events-1`; namespaces the month heading id.
	 * @param array  $bounds      Inclusive `Y-m` navigation bounds: `array{min:string, max:string}`.
	 * @return string Calendar markup.
	 */
	public static function render( array $vm, string $instance_id, array $bounds ): string {
		$month_key = self::str( $vm, 'key' );
		$label     = self::str( $vm, 'label' );
		$min       = self::str( $bounds, 'min' );
		$max       = self::str( $bounds, 'max' );
		$heading   = $instance_id . '-calendar-month';

		$weekdays = isset( $vm['weekdays'] ) && is_array( $vm['weekdays'] ) ? $vm['weekdays'] : array();
		$weeks    = isset( $vm['weeks'] ) && is_array( $vm['weeks'] ) ? $vm['weeks'] : array();

		$html = '<div class="eventrise-events__calendar"'
			. ' data-eventrise-cal-month="' . esc_attr( $month_key ) . '"'
			. ' data-eventrise-cal-min="' . esc_attr( $min ) . '"'
			. ' data-eventrise-cal-max="' . esc_attr( $max ) . '">' . "\n";

		$html .= "\t" . '<div class="eventrise-events__calendar-header">' . "\n";
		$html .= "\t\t" . self::nav_button( 'prev', self::is_at_or_before( $month_key, $min ) ) . "\n";
		$html .= "\t\t" . '<h3 class="eventrise-events__calendar-month" id="' . esc_attr( $heading ) . '" aria-live="polite">'
			. esc_html( $label ) . '</h3>' . "\n";
		$html .= "\t\t" . self::nav_button( 'next', self::is_at_or_after( $month_key, $max ) ) . "\n";
		$html .= "\t" . '</div>' . "\n";

		$html .= "\t" . '<table class="eventrise-events__calendar-grid" role="grid" aria-labelledby="' . esc_attr( $heading ) . '">' . "\n";
		$html .= "\t\t" . '<caption class="eventrise-events__sr-only">' . esc_html( $label ) . '</caption>' . "\n";

		$html .= "\t\t" . '<thead><tr class="eventrise-events__calendar-weekdays">';
		foreach ( $weekdays as $weekday ) {
			$html .= '<th class="eventrise-events__calendar-weekday" scope="col">'
				. esc_html( is_scalar( $weekday ) ? (string) $weekday : '' ) . '</th>';
		}
		$html .= '</tr></thead>' . "\n";

		$html .= "\t\t" . '<tbody class="eventrise-events__calendar-body">' . "\n";
		foreach ( $weeks as $week ) {
			if ( ! is_array( $week ) ) {
				continue;
			}

			$html .= "\t\t\t" . '<tr class="eventrise-events__calendar-week">';
			foreach ( $week as $cell ) {
				if ( ! is_array( $cell ) ) {
					continue;
				}

				$html .= self::cell( $cell );
			}
			$html .= '</tr>' . "\n";
		}
		$html .= "\t\t" . '</tbody>' . "\n";
		$html .= "\t" . '</table>' . "\n";

		// Filled in by `events.js` when a day is opened; empty and hidden on
		// first paint so a no-JS viewer never sees a stray empty panel.
		$html .= "\t" . '<div class="eventrise-events__calendar-detail" hidden></div>' . "\n";
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render one day cell.
	 *
	 * The cell carries its own accessible name (`aria-label`) rather than
	 * relying on the day number alone, because "8" tells a screen-reader user
	 * neither which month they are in nor that the day has events on it.
	 *
	 * @param array $cell One cell from a view-model week: `date_key`, `day`, `in_month`, `is_today`, `events`.
	 * @return string A single `<td>`.
	 */
	public static function cell( array $cell ): string {
		$date_key = self::str( $cell, 'date_key' );
		$day      = isset( $cell['day'] ) && is_scalar( $cell['day'] ) ? (int) $cell['day'] : 0;
		$in_month = ! empty( $cell['in_month'] );
		$is_today = ! empty( $cell['is_today'] );
		$events   = isset( $cell['events'] ) && is_array( $cell['events'] ) ? array_values( $cell['events'] ) : array();
		$count    = count( $events );

		$classes = array( 'eventrise-events__calendar-cell' );
		if ( ! $in_month ) {
			$classes[] = 'eventrise-events__calendar-cell--outside';
		}
		if ( $is_today ) {
			$classes[] = 'eventrise-events__calendar-cell--today';
		}
		if ( $count > 0 ) {
			$classes[] = 'eventrise-events__calendar-cell--has-events';
		}

		$html = '<td class="' . esc_attr( implode( ' ', $classes ) ) . '"'
			. ' data-eventrise-date-key="' . esc_attr( $date_key ) . '"'
			. ' aria-label="' . esc_attr( self::cell_label( self::date_label_for( $date_key ), $count ) ) . '">';

		$html .= '<span class="eventrise-events__calendar-day">' . esc_html( (string) $day ) . '</span>';

		if ( 0 === $count ) {
			return $html . '</td>';
		}

		$html .= '<ul class="eventrise-events__calendar-chips">';
		foreach ( $events as $index => $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$item_class = 'eventrise-events__calendar-chip-item';
			if ( $index >= self::MAX_VISIBLE_CHIPS ) {
				$item_class .= ' eventrise-events__calendar-chip-item--overflow';
			}

			$html .= '<li class="' . esc_attr( $item_class ) . '">' . self::chip( $event ) . '</li>';
		}
		$html .= '</ul>';

		if ( $count > self::MAX_VISIBLE_CHIPS ) {
			$html .= '<button type="button" class="eventrise-events__calendar-more" data-eventrise-more="" aria-expanded="false">'
				. esc_html(
					sprintf(
						/* translators: %d: number of additional events on this day that are hidden behind the toggle. */
						__( '+%d more', 'eventrise' ),
						$count - self::MAX_VISIBLE_CHIPS
					)
				)
				. '</button>';
		}

		// The dot strip is the narrow-viewport stand-in for the chips: at small
		// widths CSS hides the chip list and shows these instead. It is purely
		// decorative — the cell's `aria-label` already carries the count — so it
		// is hidden from the accessibility tree.
		$html .= '<div class="eventrise-events__calendar-dots" aria-hidden="true">';
		$dots  = min( self::MAX_VISIBLE_CHIPS, $count );
		for ( $i = 0; $i < $dots; $i++ ) {
			$html .= '<span class="eventrise-events__calendar-dot"></span>';
		}
		if ( $count > self::MAX_VISIBLE_CHIPS ) {
			$html .= '<span class="eventrise-events__calendar-count">' . esc_html( (string) $count ) . '</span>';
		}
		$html .= '</div>';

		return $html . '</td>';
	}

	/**
	 * Render one event chip.
	 *
	 * Chips open the public event page in a new tab and carry
	 * `data-eventrise-no-modal` so the auto-link handler in `modal.js` leaves
	 * them alone — a calendar chip is a navigation affordance, not a checkout
	 * trigger. `rel="noopener"` is mandatory alongside `target="_blank"`.
	 *
	 * @param array $event Event view model: `name`, `time_label`, `event_url`.
	 * @return string A single `<a>`.
	 */
	public static function chip( array $event ): string {
		$name       = self::str( $event, 'name' );
		$time_label = self::str( $event, 'time_label' );
		$url        = self::str( $event, 'event_url' );

		return '<a class="eventrise-events__calendar-chip"'
			. ' href="' . esc_url( $url ) . '"'
			. ' target="_blank" rel="noopener" data-eventrise-no-modal=""'
			. ' title="' . esc_attr( $name ) . '">'
			. '<span class="eventrise-events__calendar-chip-title">' . esc_html( $name ) . '</span>'
			. '<span class="eventrise-events__calendar-chip-time">' . esc_html( $time_label ) . '</span>'
			. '</a>';
	}

	/**
	 * Build a day cell's accessible name.
	 *
	 * Returns raw text — the caller escapes it for the attribute it lands in.
	 *
	 * @param string $date_label Human date label, e.g. `June 8, 2026`.
	 * @param int    $count      Number of events on that date.
	 * @return string `June 8, 2026`, `June 8, 2026, 1 event` or `June 8, 2026, 2 events`.
	 */
	public static function cell_label( string $date_label, int $count ): string {
		if ( $count < 1 ) {
			return $date_label;
		}

		return sprintf(
			/* translators: 1: date label, e.g. "June 8, 2026". 2: number of events on that date. */
			_n( '%1$s, %2$d event', '%1$s, %2$d events', $count, 'eventrise' ),
			$date_label,
			$count
		);
	}

	/**
	 * Render one month-navigation button.
	 *
	 * @param string $direction `prev` or `next`.
	 * @param bool   $disabled  Whether the button sits at the end of the range.
	 * @return string A single `<button>`.
	 */
	private static function nav_button( string $direction, bool $disabled ): string {
		if ( 'prev' === $direction ) {
			$icon  = 'chevron-left';
			$label = esc_attr__( 'Previous month', 'eventrise' );
		} else {
			$icon  = 'chevron-right';
			$label = esc_attr__( 'Next month', 'eventrise' );
		}

		return '<button type="button"'
			. ' class="eventrise-events__calendar-nav eventrise-events__calendar-nav--' . esc_attr( $direction ) . '"'
			. ' data-eventrise-cal-nav="' . esc_attr( $direction ) . '"'
			. ' aria-label="' . $label . '"'
			. ( $disabled ? ' disabled' : '' ) . '>'
			. Markup_Helpers::icon( $icon )
			. '</button>';
	}

	/**
	 * The human date label for a cell's `Y-m-d` key.
	 *
	 * The view model deliberately carries no `date_label` on a cell — a cell is
	 * a calendar date, not an instant, and most cells hold no event to borrow a
	 * timezone from. The label is therefore built from a synthetic UTC midnight,
	 * which names the date without asserting anything about a time of day.
	 *
	 * @param string $date_key Date key in `Y-m-d` form.
	 * @return string Date label, e.g. `June 8, 2026`, or '' when the key is unparseable.
	 */
	private static function date_label_for( string $date_key ): string {
		$matches = array();
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date_key, $matches ) ) {
			return '';
		}

		$timestamp = gmmktime( 0, 0, 0, (int) $matches[2], (int) $matches[3], (int) $matches[1] );

		return Date_Formatter::date_label( (int) $timestamp, new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Whether a month key sits at or before an inclusive lower bound.
	 *
	 * An empty bound means "unknown", which disables nothing.
	 *
	 * @param string $key   Month key, `Y-m`.
	 * @param string $bound Inclusive lower bound, `Y-m`, or ''.
	 * @return bool True when navigation should stop here.
	 */
	private static function is_at_or_before( string $key, string $bound ): bool {
		return '' !== $bound && strcmp( $key, $bound ) < 1;
	}

	/**
	 * Whether a month key sits at or after an inclusive upper bound.
	 *
	 * @param string $key   Month key, `Y-m`.
	 * @param string $bound Inclusive upper bound, `Y-m`, or ''.
	 * @return bool True when navigation should stop here.
	 */
	private static function is_at_or_after( string $key, string $bound ): bool {
		return '' !== $bound && strcmp( $key, $bound ) > -1;
	}

	/**
	 * Read a string off an array, tolerating a missing or non-scalar value.
	 *
	 * @param array  $source Array to read from.
	 * @param string $key    Key to read.
	 * @return string The value as a string, or '' when it is absent or not scalar.
	 */
	private static function str( array $source, string $key ): string {
		return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? (string) $source[ $key ] : '';
	}
}
