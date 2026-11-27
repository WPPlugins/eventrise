<?php
/**
 * Grid renderer.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rendering;

use Eventrise\Plugin\Api\Api_Client;
use Eventrise\Plugin\Helpers\Admin_Notice;
use Eventrise\Plugin\Helpers\Environment;
use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Events\Date_Formatter;
use Eventrise\Plugin\Rendering\Events\On_Sale;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a server-rendered card grid of an organization's events.
 *
 * Each card is one link to the event's checkout: `modal.js` opens it in the
 * popup, and without the script the link still reaches checkout. The card
 * holds only text and an image, never a second link or a button, so the
 * markup stays valid.
 *
 * Only events a visitor can buy are shown: the public catalog lists every
 * published event, past ones included, so the grid reads a full page and
 * drops past, closed, cancelled and sales-ended rows before it applies the
 * limit and the order.
 */
final class Grid_Renderer {

	/**
	 * Rows read from the public catalog in one call (the API's ceiling).
	 */
	const FETCH_LIMIT = 100;

	/**
	 * Build the events grid markup.
	 *
	 * @param array $args {
	 *     Block/shortcode attributes.
	 *
	 *     @type int    $limit      Max events to display.
	 *     @type int    $columns    Grid columns (1-4).
	 *     @type string $sort_by    Sort field.
	 *     @type string $sort_dir   Sort direction.
	 *     @type string $card_style Card style: compact or detailed.
	 * }
	 *
	 * @return string Rendered HTML or empty string for visitors when configuration is invalid.
	 */
	public static function render( array $args ) {
		wp_enqueue_script( 'eventrise-modal' );
		wp_enqueue_style( 'eventrise-modal' );

		$limit      = Sanitizer::positive_int( isset( $args['limit'] ) ? $args['limit'] : 6, 50, 6 );
		$columns    = Sanitizer::positive_int( isset( $args['columns'] ) ? $args['columns'] : 3, 4, 3 );
		$sort_by    = Sanitizer::enum( isset( $args['sort_by'] ) ? $args['sort_by'] : 'start_at', array( 'start_at', 'created_at', 'name' ), 'start_at' );
		$sort_dir   = Sanitizer::enum( isset( $args['sort_dir'] ) ? $args['sort_dir'] : 'asc', array( 'asc', 'desc' ), 'asc' );
		$card_style = Sanitizer::enum( isset( $args['card_style'] ) ? $args['card_style'] : 'compact', array( 'compact', 'detailed' ), 'compact' );

		$settings = get_option( 'eventrise_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$org_slug = isset( $settings['org_slug'] ) ? Sanitizer::slug( $settings['org_slug'] ) : '';
		if ( '' === $org_slug ) {
			return Admin_Notice::render( __( 'Connect your Eventrise organization in Settings → Eventrise.', 'eventrise' ) );
		}

		$default_height = isset( $settings['default_height'] ) ? Sanitizer::height( $settings['default_height'] ) : Sanitizer::height( 900 );

		/**
		 * Filter the query arguments sent to the events list endpoint.
		 *
		 * The grid reads one full page and picks the events to show itself,
		 * so `limit` here is the page size, not the number of cards.
		 *
		 * @param array $query Query parameters: limit, offset, sort_by, sort_dir.
		 * @param array $args  Original block/shortcode arguments.
		 */
		$query = apply_filters(
			'eventrise_grid_query_args',
			array(
				'limit'    => self::FETCH_LIMIT,
				'offset'   => 0,
				'sort_by'  => 'created_at' === $sort_by ? 'created_at' : 'start_date',
				'sort_dir' => 'desc',
			),
			$args
		);

		$client = new Api_Client();
		$result = $client->get_public_events( $org_slug, (array) $query );

		if ( is_wp_error( $result ) ) {
			return Admin_Notice::render(
				sprintf(
					/* translators: %s: API error message. */
					__( 'Eventrise couldn\'t load events. %s', 'eventrise' ),
					$result->get_error_message()
				)
			);
		}

		$events = self::select( (array) $result, time(), $sort_by, $sort_dir, $limit );

		if ( empty( $events ) ) {
			return '<p class="eventrise-grid__empty">' . esc_html__( 'No upcoming events.', 'eventrise' ) . '</p>';
		}

		$grid_class  = sprintf(
			'eventrise-grid eventrise-grid--cols-%d eventrise-grid--%s',
			(int) $columns,
			$card_style
		);
		$date_format = (string) get_option( 'date_format' );
		// Read once, not per card: it reads the settings option.
		$checkout_base = Environment::checkout_base();

		ob_start();
		?>
		<div class="<?php echo esc_attr( $grid_class ); ?>">
			<?php foreach ( $events as $event ) : ?>
				<?php
				$event_slug = isset( $event['slug'] ) ? Sanitizer::slug( $event['slug'] ) : '';
				if ( '' === $event_slug ) {
					continue;
				}
				$name              = isset( $event['name'] ) ? (string) $event['name'] : '';
				$image_url         = isset( $event['image_url'] ) ? (string) $event['image_url'] : '';
				$start_date        = isset( $event['start_date'] ) ? (string) $event['start_date'] : '';
				$short_description = isset( $event['short_description'] ) ? (string) $event['short_description'] : '';
				$start_timestamp   = '' !== $start_date ? strtotime( $start_date . ' UTC' ) : false;
				$event_timezone    = Date_Formatter::timezone( isset( $event['timezone'] ) && is_string( $event['timezone'] ) ? $event['timezone'] : null );
				$card_aria_label   = sprintf(
					/* translators: %s: event name */
					__( 'Get tickets for %s', 'eventrise' ),
					$name
				);
				?>
				<a href="<?php echo esc_url( $checkout_base . '/checkout/' . rawurlencode( $event_slug ) ); ?>"
					class="eventrise-grid__card"
					aria-label="<?php echo esc_attr( $card_aria_label ); ?>"
					data-eventrise-checkout="<?php echo esc_attr( $event_slug ); ?>"
					data-eventrise-height="<?php echo esc_attr( (string) $default_height ); ?>">
					<?php if ( '' !== $image_url ) : ?>
						<img class="eventrise-grid__img" src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy" />
					<?php endif; ?>
					<h3 class="eventrise-grid__title"><?php echo esc_html( $name ); ?></h3>
					<?php if ( '' !== $start_date ) : ?>
						<?php if ( false !== $start_timestamp ) : ?>
							<time class="eventrise-grid__date" datetime="<?php echo esc_attr( gmdate( 'c', $start_timestamp ) ); ?>">
								<?php
								echo esc_html(
									'' !== $date_format
										? (string) wp_date( $date_format, $start_timestamp, $event_timezone )
										: $start_date
								);
								?>
							</time>
						<?php else : ?>
							<time class="eventrise-grid__date"><?php echo esc_html( $start_date ); ?></time>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( 'detailed' === $card_style && '' !== $short_description ) : ?>
						<p class="eventrise-grid__desc"><?php echo esc_html( $short_description ); ?></p>
					<?php endif; ?>
					<span class="eventrise-grid__cta"><?php echo esc_html__( 'Get Tickets', 'eventrise' ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Pick the events a visitor can buy, in the requested order, up to the limit.
	 *
	 * @param array  $rows     Raw rows from the public catalog.
	 * @param int    $now      Unix timestamp treated as "now".
	 * @param string $sort_by  `start_at`, `created_at` (catalog order) or `name`.
	 * @param string $sort_dir `asc` or `desc`.
	 * @param int    $limit    Maximum number of events.
	 * @return list<array>
	 */
	public static function select( array $rows, int $now, string $sort_by, string $sort_dir, int $limit ): array {
		$events = On_Sale::filter( $rows, $now );

		if ( 'created_at' === $sort_by ) {
			// The catalog already returned these newest first.
			if ( 'asc' === $sort_dir ) {
				$events = array_reverse( $events );
			}
		} elseif ( 'name' === $sort_by ) {
			$direction = 'desc' === $sort_dir ? -1 : 1;
			usort(
				$events,
				static function ( array $left, array $right ) use ( $direction ): int {
					return $direction * strnatcasecmp( (string) ( $left['name'] ?? '' ), (string) ( $right['name'] ?? '' ) );
				}
			);
		} else {
			$events = On_Sale::sort_by_start( $events, $sort_dir );
		}

		return array_slice( $events, 0, max( 1, $limit ) );
	}
}
