<?php
/**
 * Which catalog rows a visitor can still buy.
 *
 * @package Eventrise\Plugin\Rendering\Events
 */

namespace Eventrise\Plugin\Rendering\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Filters raw public-catalog rows down to the events on sale.
 *
 * The public catalog lists every published event, past ones included. A
 * surface that offers tickets (the Events Grid, the editor's event picker)
 * keeps only rows that are published, not sales-ended, closed or cancelled,
 * and not over. "Over" is decided on the END when there is one, so a
 * multi-day event stays on sale while it runs.
 */
final class On_Sale {

	/**
	 * Keep the rows a visitor can buy, each id once, in input order.
	 *
	 * @param array $rows Raw rows from the public catalog.
	 * @param int   $now  Unix timestamp treated as "now".
	 * @return list<array>
	 */
	public static function filter( array $rows, int $now ): array {
		$seen = array();
		$kept = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! self::is_on_sale( $row, $now ) ) {
				continue;
			}

			$id = isset( $row['id'] ) ? (string) $row['id'] : (string) ( $row['slug'] ?? '' );
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$kept[]      = $row;
		}

		return $kept;
	}

	/**
	 * Sort rows by start time.
	 *
	 * @param array  $rows Raw rows.
	 * @param string $dir  `asc` or `desc`.
	 * @return list<array>
	 */
	public static function sort_by_start( array $rows, string $dir = 'asc' ): array {
		$direction = 'desc' === $dir ? -1 : 1;

		usort(
			$rows,
			static function ( array $left, array $right ) use ( $direction ): int {
				return $direction * ( self::start_ts( $left ) <=> self::start_ts( $right ) );
			}
		);

		return $rows;
	}

	/**
	 * Whether a visitor can still buy tickets to an event.
	 *
	 * @param array $row Raw catalog row.
	 * @param int   $now Unix timestamp treated as "now".
	 */
	public static function is_on_sale( array $row, int $now ): bool {
		if ( isset( $row['status'] ) && 'PUBLISHED' !== $row['status'] ) {
			return false;
		}

		if ( ! empty( $row['sales_ended'] ) || ! empty( $row['cancelled_at'] ) || ! empty( $row['closed_at'] ) ) {
			return false;
		}

		$end = Date_Formatter::parse_ts( isset( $row['end_date'] ) && is_string( $row['end_date'] ) ? $row['end_date'] : null );
		if ( null === $end ) {
			$end = self::start_ts( $row );
		}

		return $end >= $now;
	}

	/**
	 * Start time of a raw row, or 0 when it has none.
	 *
	 * @param array $row Raw catalog row.
	 */
	public static function start_ts( array $row ): int {
		$start = Date_Formatter::parse_ts( isset( $row['start_date'] ) && is_string( $row['start_date'] ) ? $row['start_date'] : null );

		return null === $start ? 0 : $start;
	}
}
