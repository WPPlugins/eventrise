<?php
/**
 * List-view markup for the Events block.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Events block's list ("agenda") view.
 *
 * The list is a stack of day sections: a heading with the day's label, then a
 * single white card holding one row per event. The card is emitted by
 * {@see self::day_card()} rather than inlined, because the calendar view reuses
 * exactly the same card for the day a viewer selects — the two views must never
 * drift into two different rows.
 *
 * Everything the row itself shows (image, name, chip, description, meta line,
 * actions) comes from {@see Markup_Helpers}, so this class only owns the
 * skeleton: the wrappers, their BEM classes, the `data-eventrise-*` hooks the
 * frontend script reads, and the order things appear in.
 *
 * The rows inside a card are emitted with no separator between them. The hair
 * rule a viewer sees is CSS (`.eventrise-events__row + .eventrise-events__row`),
 * not markup, so nothing here draws a divider and nothing here special-cases
 * the last row.
 */
final class List_Markup {

	/**
	 * Line clamp applied to a row's description.
	 *
	 * A row is one line tall by design — the full summary lives on the event
	 * page, and a two-line row breaks the rhythm of the stack.
	 *
	 * @var int
	 */
	private const ROW_DESC_CLAMP = 1;

	/**
	 * Render the whole list view.
	 *
	 * Groups are emitted in the order given — the caller has already decided
	 * what "first" means (soonest day for upcoming, most recent for past), and
	 * re-sorting here would silently override it.
	 *
	 * A group that renders no rows produces no section: an empty day heading
	 * over an empty card reads as a bug to a viewer. When nothing at all
	 * renders, the wrapper is dropped too and the result is an empty string, so
	 * a caller can test it and swap in an empty state.
	 *
	 * @param list<array{date_key: string, date_label: string, events: list<array>}> $groups Day groups in display order.
	 * @return string List markup, or an empty string when no group has a renderable event.
	 */
	public static function render( array $groups ): string {
		$sections = '';

		foreach ( $groups as $group ) {
			$card = self::day_card( $group['events'] );
			if ( '' === $card ) {
				continue;
			}

			$sections .= '<section class="eventrise-events__day" data-eventrise-day="' . esc_attr( $group['date_key'] ) . '">'
				. '<h3 class="eventrise-events__day-title">' . esc_html( $group['date_label'] ) . '</h3>'
				. $card
				. '</section>';
		}

		if ( '' === $sections ) {
			return '';
		}

		return '<div class="eventrise-events__list">' . $sections . '</div>';
	}

	/**
	 * Render one day's white card.
	 *
	 * Shared with the calendar view, which drops this card under the month grid
	 * for the selected day. Rows keep their input order, and a row that is not
	 * an array is skipped rather than fatalling the page — the view models are
	 * built from a remote, versionless payload.
	 *
	 * @param array $events Event view models for a single day, in display order.
	 * @return string Card markup, or an empty string when no row rendered.
	 */
	public static function day_card( array $events ): string {
		$rows = '';

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$rows .= self::row( $event );
		}

		if ( '' === $rows ) {
			return '';
		}

		return '<div class="eventrise-events__day-card">' . $rows . '</div>';
	}

	/**
	 * Render a single event row.
	 *
	 * `data-eventrise-event` carries the event's id so the frontend script can
	 * find a row without parsing its contents. The attribute is always present,
	 * even when the id is missing, so a selector never has to cope with two
	 * shapes of row.
	 *
	 * @param array $event Event view model.
	 * @return string Row markup.
	 */
	public static function row( array $event ): string {
		$id = isset( $event['id'] ) && is_scalar( $event['id'] ) ? (string) $event['id'] : '';

		return '<article class="eventrise-events__row" data-eventrise-event="' . esc_attr( $id ) . '">'
			. Markup_Helpers::image( $event, 'eventrise-events__row-image' )
			. '<div class="eventrise-events__row-body">'
			. Markup_Helpers::name_row( $event, 'h4' )
			. Markup_Helpers::desc( $event, self::ROW_DESC_CLAMP )
			. Markup_Helpers::meta_row( $event )
			. '</div>'
			. Markup_Helpers::actions( $event, 'row' )
			. '</article>';
	}
}
