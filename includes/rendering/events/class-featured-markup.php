<?php
/**
 * Featured-events strip markup for the Events block.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the featured strip that sits above the Events block's list.
 *
 * The organizer's landing page decides which events are featured; this class
 * only decides how one, two or three of them are laid out. One or two get the
 * wide horizontal card — image left, text and actions right — because there is
 * room for it. Three or more collapse into a three-up grid of vertical cards,
 * and anything past the third is dropped: the strip is a highlight, not a
 * second list.
 *
 * The class names are a contract with `src/frontend/events.scss`; the element
 * ORDER inside each card is a contract too, since the horizontal card floats
 * its actions inside the top row while the vertical card pins them to the
 * bottom of the card.
 */
final class Featured_Markup {

	/**
	 * Most cards the strip will ever render.
	 */
	private const MAX_CARDS = 3;

	/**
	 * Card count at which the layout switches from stacked to a grid.
	 */
	private const GRID_THRESHOLD = 3;

	/**
	 * Builds the featured section.
	 *
	 * @param array  $featured View models from {@see Normalizer::normalize()}, in display order.
	 * @param string $heading  Already-sanitized plain-text heading; an empty
	 *                         string picks the built-in singular/plural copy.
	 * @return string Section markup, or an empty string when nothing is featured.
	 */
	public static function render( array $featured, string $heading = '' ): string {
		$cards = array();

		foreach ( $featured as $event ) {
			if ( is_array( $event ) ) {
				$cards[] = $event;
			}
		}

		if ( array() === $cards ) {
			return '';
		}

		$is_grid = count( $cards ) >= self::GRID_THRESHOLD;
		$cards   = array_slice( $cards, 0, self::MAX_CARDS );
		$count   = count( $cards );

		$title = '' !== $heading
			? $heading
			: _n( 'Featured Event', 'Featured Events', $count, 'eventrise' );

		$layout = $is_grid ? 'eventrise-events__featured--grid' : 'eventrise-events__featured--stack';

		$html = '';

		foreach ( $cards as $event ) {
			$html .= $is_grid ? self::vertical_card( $event ) : self::horizontal_card( $event );
		}

		return '<section class="eventrise-events__section eventrise-events__section--featured">'
			. '<h2 class="eventrise-events__title">' . esc_html( $title ) . '</h2>'
			. '<div class="' . esc_attr( 'eventrise-events__featured ' . $layout ) . '">'
			. $html
			. '</div>'
			. '</section>';
	}

	/**
	 * Renders the wide card used when one or two events are featured.
	 *
	 * Actions live inside `__featured-top`, beside the text, so they sit on the
	 * same baseline as the name; the meta line runs full width underneath.
	 *
	 * @param array $event View model from {@see Normalizer::normalize()}.
	 * @return string Article markup.
	 */
	private static function horizontal_card( array $event ): string {
		return '<article class="eventrise-events__featured-card eventrise-events__featured-card--horizontal"'
			. ' data-eventrise-event="' . esc_attr( self::identifier( $event ) ) . '">'
			. Markup_Helpers::image( $event, 'eventrise-events__featured-image' )
			. '<div class="eventrise-events__featured-body">'
			. '<div class="eventrise-events__featured-top">'
			. '<div class="eventrise-events__featured-text">'
			. Markup_Helpers::name_row( $event, 'h3' )
			. Markup_Helpers::desc( $event, 2 )
			. '</div>'
			. Markup_Helpers::actions( $event, 'featured-horizontal' )
			. '</div>'
			. Markup_Helpers::meta_row( $event )
			. '</div>'
			. '</article>';
	}

	/**
	 * Renders the narrow card used in the three-up grid.
	 *
	 * Actions sit AFTER `__featured-body`, which is what lets the CSS push them
	 * to the bottom edge of every card regardless of how tall its text runs.
	 *
	 * @param array $event View model from {@see Normalizer::normalize()}.
	 * @return string Article markup.
	 */
	private static function vertical_card( array $event ): string {
		return '<article class="eventrise-events__featured-card eventrise-events__featured-card--vertical"'
			. ' data-eventrise-event="' . esc_attr( self::identifier( $event ) ) . '">'
			. Markup_Helpers::image( $event, 'eventrise-events__featured-image' )
			. '<div class="eventrise-events__featured-body">'
			. '<div class="eventrise-events__featured-text">'
			. Markup_Helpers::name_row( $event, 'h3' )
			. Markup_Helpers::desc( $event, 3 )
			. '</div>'
			. Markup_Helpers::meta_row( $event )
			. '</div>'
			. Markup_Helpers::actions( $event, 'featured-vertical' )
			. '</article>';
	}

	/**
	 * Reads the event id used for the `data-eventrise-event` hook.
	 *
	 * @param array $event View model.
	 * @return string Event id, or an empty string when it is missing.
	 */
	private static function identifier( array $event ): string {
		if ( ! isset( $event['id'] ) || ! is_scalar( $event['id'] ) ) {
			return '';
		}

		return (string) $event['id'];
	}
}
