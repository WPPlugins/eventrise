<?php
/**
 * Events renderer.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Rendering;

use Eventrise\Plugin\Api\Api_Client;
use Eventrise\Plugin\Helpers\Admin_Notice;
use Eventrise\Plugin\Helpers\Environment;
use Eventrise\Plugin\Helpers\Escaper;
use Eventrise\Plugin\Helpers\Icons;
use Eventrise\Plugin\Helpers\Sanitizer;
use Eventrise\Plugin\Rendering\Events\Calendar_Grid;
use Eventrise\Plugin\Rendering\Events\Calendar_Markup;
use Eventrise\Plugin\Rendering\Events\Data_Loader;
use Eventrise\Plugin\Rendering\Events\Date_Formatter;
use Eventrise\Plugin\Rendering\Events\Featured_Markup;
use Eventrise\Plugin\Rendering\Events\List_Markup;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the "Eventrise Events" surface: a featured strip, a grouped
 * upcoming list and a month calendar, wrapped in one tabbed panel.
 *
 * This class is the single shared renderer behind both the `eventrise/events`
 * block's `render_callback` and the `[eventrise_events]` shortcode — the two
 * surfaces must never fork their output (see `CLAUDE.md`, "Rendering rules").
 *
 * It owns only composition and escaping. Fetching and shaping the data is
 * {@see Data_Loader}'s job, the month model is {@see Calendar_Grid}'s, and each
 * section's inner markup belongs to a `Rendering\Events\*_Markup` builder. What
 * lives here is the wrapper, the JSON island the frontend runtime reads, the
 * tablist, and the panel plumbing that ties an `aria-controls` to an id.
 */
final class Events_Renderer {

	/**
	 * Maximum number of events the list section will ever request.
	 */
	private const MAX_LIMIT = 100;

	/**
	 * Character budget for the two operator-supplied headings.
	 */
	private const MAX_HEADING = 80;

	/**
	 * Height used when the settings screen has never stored one.
	 */
	private const DEFAULT_HEIGHT = 900;

	/**
	 * Build the events markup.
	 *
	 * @param array $args {
	 *     Block attributes / shortcode atts, in snake_case.
	 *
	 *     @type string $organization     Organization slug. Empty falls back to the saved setting.
	 *     @type bool   $show_featured    Render the featured strip. Default true.
	 *     @type bool   $show_list        Render the upcoming list. Default true.
	 *     @type bool   $show_calendar    Render the month calendar. Default true.
	 *     @type string $default_view     Panel shown first: `list` or `calendar`. Default `list`.
	 *     @type int    $limit            Max rows in the list; 0 means every upcoming event. Default 0.
	 *     @type string $heading          Events section heading. Default `Events`.
	 *     @type string $featured_heading Featured section heading.
	 * }
	 *
	 * @return string Rendered HTML, or an empty string for visitors when the block is misconfigured.
	 */
	public static function render( array $args ): string {
		$args = self::sanitize_args( $args );

		$settings = get_option( 'eventrise_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings_slug = isset( $settings['org_slug'] ) ? Sanitizer::slug( $settings['org_slug'] ) : '';
		$org_slug      = Sanitizer::organization( $args['organization'] );

		// A typed organization that names nothing must not quietly show the
		// site's own organization in its place.
		if ( '' === $org_slug && '' !== $args['organization'] ) {
			return Admin_Notice::render(
				sprintf(
					/* translators: %s: the organization the block was given. */
					__( '"%s" isn\'t an Eventrise organization. Use the part of your organization link after eventrise.com/.', 'eventrise' ),
					substr( $args['organization'], 0, 100 )
				)
			);
		}

		if ( '' === $org_slug ) {
			$org_slug = $settings_slug;
		}

		if ( '' === $org_slug ) {
			return Admin_Notice::render( __( 'Connect your Eventrise organization in Settings → Eventrise.', 'eventrise' ) );
		}

		$views = array();
		if ( $args['show_list'] ) {
			$views[] = 'list';
		}
		if ( $args['show_calendar'] ) {
			$views[] = 'calendar';
		}

		if ( array() === $views && ! $args['show_featured'] ) {
			return Admin_Notice::render( __( 'Turn on at least one section (featured, list or calendar) in the Eventrise Events block.', 'eventrise' ) );
		}

		$view = in_array( $args['default_view'], $views, true )
			? $args['default_view']
			: ( isset( $views[0] ) ? $views[0] : 'list' );

		// Registered by the block/shortcode bootstrap; a no-op in the editor's
		// REST render, where WordPress discards the enqueue queue anyway.
		wp_enqueue_style( 'eventrise-events-style' );
		wp_enqueue_script( 'eventrise-events' );
		wp_enqueue_script( 'eventrise-modal' );
		wp_enqueue_style( 'eventrise-modal' );

		$height = Sanitizer::height(
			isset( $settings['default_height'] ) ? $settings['default_height'] : self::DEFAULT_HEIGHT
		);

		$now       = time();
		$timezone  = wp_timezone();
		$today_key = Date_Formatter::date_key( $now, $timezone );

		$data = Data_Loader::load(
			$org_slug,
			new Api_Client(),
			$now,
			(bool) $args['show_featured'],
			Environment::web_base(),
			Environment::checkout_base(),
			$height
		);

		if ( is_wp_error( $data ) ) {
			return Admin_Notice::render(
				sprintf(
					/* translators: %s: API error message. */
					__( 'Eventrise couldn\'t load events. %s', 'eventrise' ),
					$data->get_error_message()
				)
			);
		}

		$all      = self::rows( $data, 'all' );
		$upcoming = self::rows( $data, 'upcoming' );
		$past     = self::rows( $data, 'past' );
		$featured = self::rows( $data, 'featured' );

		$instance_id = wp_unique_id( 'eventrise-events-' );

		$month  = Calendar_Grid::initial_month( $upcoming, $past, $now, $timezone );
		$bounds = Calendar_Grid::bounds( $all, $today_key );
		$json   = self::payload( $instance_id, $view, $views, $month, $bounds, $today_key, $all );

		$title = '' !== $args['heading'] ? $args['heading'] : __( 'Events', 'eventrise' );

		if ( array() === $all && array() === $featured ) {
			return self::render_empty( $instance_id, $view, $json, $title, self::organizer_name( $org_slug, $settings_slug ) );
		}

		$rows   = $args['limit'] > 0 ? array_slice( $upcoming, 0, $args['limit'] ) : $upcoming;
		$groups = Data_Loader::group_by_day( $rows );

		$calendar = in_array( 'calendar', $views, true )
			? Calendar_Markup::render(
				Calendar_Grid::view_model( $month['year'], $month['month'], $all, $today_key ),
				$instance_id,
				$bounds
			)
			: '';

		$tabbed = ( 2 === count( $views ) );

		ob_start();
		?>
		<div id="<?php echo esc_attr( $instance_id ); ?>" class="<?php echo esc_attr( 'eventrise-events eventrise-events--view-' . $view ); ?>" data-eventrise-events="">
			<?php
			wp_print_inline_script_tag(
				$json,
				array(
					'type'  => 'application/json',
					'class' => 'eventrise-events__data',
				)
			);
			?>
			<?php if ( $args['show_featured'] ) : ?>
				<?php echo wp_kses( Featured_Markup::render( $featured, $args['featured_heading'] ), Escaper::allowed_html() ); ?>
			<?php endif; ?>
			<?php if ( array() !== $views ) : ?>
				<section class="eventrise-events__section eventrise-events__section--events">
					<div class="eventrise-events__header">
						<h2 class="eventrise-events__title"><?php echo esc_html( $title ); ?></h2>
						<?php if ( $tabbed ) : ?>
							<div class="eventrise-events__tabs" role="tablist" aria-label="<?php echo esc_attr__( 'Events view', 'eventrise' ); ?>">
								<?php foreach ( $views as $tab ) : ?>
									<?php
									$active = ( $tab === $view );
									$label  = 'calendar' === $tab
										? __( 'Calendar view', 'eventrise' )
										: __( 'List view', 'eventrise' );
									?>
									<button type="button"
										class="<?php echo esc_attr( 'eventrise-events__tab' . ( $active ? ' eventrise-events__tab--active' : '' ) ); ?>"
										role="tab"
										id="<?php echo esc_attr( $instance_id . '-tab-' . $tab ); ?>"
										aria-controls="<?php echo esc_attr( $instance_id . '-panel-' . $tab ); ?>"
										aria-selected="<?php echo esc_attr( $active ? 'true' : 'false' ); ?>"
										tabindex="<?php echo esc_attr( $active ? '0' : '-1' ); ?>"
										data-eventrise-view="<?php echo esc_attr( $tab ); ?>">
										<?php echo wp_kses( Icons::svg( 'calendar' === $tab ? 'calendar' : 'agenda', 'eventrise-events__tab-icon' ), Escaper::allowed_html() ); ?>
										<span class="eventrise-events__sr-only"><?php echo esc_html( $label ); ?></span>
									</button>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
					<?php if ( in_array( 'list', $views, true ) ) : ?>
						<div id="<?php echo esc_attr( $instance_id . '-panel-list' ); ?>" class="eventrise-events__panel eventrise-events__panel--list"
							<?php if ( $tabbed ) : ?>
								role="tabpanel" aria-labelledby="<?php echo esc_attr( $instance_id . '-tab-list' ); ?>" tabindex="0"
							<?php endif; ?>
							<?php if ( 'list' !== $view ) : ?>
								hidden
							<?php endif; ?>
						>
							<?php if ( array() === $groups ) : ?>
								<p class="eventrise-events__empty-inline"><?php echo esc_html__( 'No upcoming events.', 'eventrise' ); ?></p>
							<?php else : ?>
								<?php echo wp_kses( List_Markup::render( $groups ), Escaper::allowed_html() ); ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( in_array( 'calendar', $views, true ) ) : ?>
						<div id="<?php echo esc_attr( $instance_id . '-panel-calendar' ); ?>" class="eventrise-events__panel eventrise-events__panel--calendar"
							<?php if ( $tabbed ) : ?>
								role="tabpanel" aria-labelledby="<?php echo esc_attr( $instance_id . '-tab-calendar' ); ?>" tabindex="0"
							<?php endif; ?>
							<?php if ( 'calendar' !== $view ) : ?>
								hidden
							<?php endif; ?>
						>
							<?php echo wp_kses( $calendar, Escaper::allowed_html() ); ?>
						</div>
					<?php endif; ?>
				</section>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Normalize and validate the block/shortcode arguments.
	 *
	 * Every key is always present in the result, so `render()` never has to
	 * test for one. Missing keys take the block.json defaults: an empty
	 * organization (fall back to the saved setting), all three sections on,
	 * the list view first, no limit and no custom headings.
	 *
	 * @param array $args Raw arguments.
	 * @return array{organization:string, show_featured:bool, show_list:bool, show_calendar:bool, default_view:string, limit:int, heading:string, featured_heading:string}
	 */
	public static function sanitize_args( array $args ): array {
		return array(
			'organization'     => isset( $args['organization'] ) && is_scalar( $args['organization'] )
				? trim( (string) $args['organization'] )
				: '',
			'show_featured'    => ! isset( $args['show_featured'] ) || Sanitizer::bool( $args['show_featured'] ),
			'show_list'        => ! isset( $args['show_list'] ) || Sanitizer::bool( $args['show_list'] ),
			'show_calendar'    => ! isset( $args['show_calendar'] ) || Sanitizer::bool( $args['show_calendar'] ),
			'default_view'     => Sanitizer::enum(
				isset( $args['default_view'] ) ? $args['default_view'] : 'list',
				array( 'list', 'calendar' ),
				'list'
			),
			'limit'            => isset( $args['limit'] ) ? min( self::MAX_LIMIT, absint( $args['limit'] ) ) : 0,
			'heading'          => self::heading( isset( $args['heading'] ) ? $args['heading'] : '' ),
			'featured_heading' => self::heading( isset( $args['featured_heading'] ) ? $args['featured_heading'] : '' ),
		);
	}

	/**
	 * Render the "this organizer has nothing on" state.
	 *
	 * The wrapper and its JSON island are still emitted so the frontend runtime
	 * sees a well-formed instance, but the section carries no tablist and no
	 * panels — there is nothing to switch between.
	 *
	 * @param string $instance_id Wrapper DOM id.
	 * @param string $view        Active view, for the wrapper modifier class.
	 * @param string $json        Encoded JSON payload.
	 * @param string $title       Events section heading.
	 * @param string $org_name    Organizer display name for the empty copy.
	 * @return string Rendered HTML.
	 */
	private static function render_empty( string $instance_id, string $view, string $json, string $title, string $org_name ): string {
		$text = sprintf(
			/* translators: %s: organization name. */
			__( "%s hasn't posted any events yet. Check back soon.", 'eventrise' ),
			$org_name
		);

		ob_start();
		?>
		<div id="<?php echo esc_attr( $instance_id ); ?>" class="<?php echo esc_attr( 'eventrise-events eventrise-events--view-' . $view ); ?>" data-eventrise-events="">
			<?php
			wp_print_inline_script_tag(
				$json,
				array(
					'type'  => 'application/json',
					'class' => 'eventrise-events__data',
				)
			);
			?>
			<section class="eventrise-events__section eventrise-events__section--events">
				<div class="eventrise-events__header">
					<h2 class="eventrise-events__title"><?php echo esc_html( $title ); ?></h2>
				</div>
				<div class="eventrise-events__empty">
					<h3 class="eventrise-events__empty-title"><?php echo esc_html__( 'No upcoming events', 'eventrise' ); ?></h3>
					<p class="eventrise-events__empty-text"><?php echo esc_html( $text ); ?></p>
				</div>
			</section>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Build the JSON island the frontend runtime reads.
	 *
	 * It carries EVERY event ascending — not the limited list — because the
	 * calendar navigates months client-side and must be able to paint a month
	 * the server never rendered.
	 *
	 * @param string                       $instance_id Wrapper DOM id.
	 * @param string                       $view        Active view.
	 * @param array<int, string>           $views       Views that were rendered, in tab order.
	 * @param array{year:int,month:int}    $month       Month the calendar opens on.
	 * @param array{min:string,max:string} $bounds   Inclusive `Y-m` navigation bounds.
	 * @param string                       $today_key   Today's `Y-m-d` in the site timezone.
	 * @param array                        $all         Every event view model, ascending.
	 * @return string Encoded JSON, or `{}` when encoding fails.
	 */
	private static function payload( string $instance_id, string $view, array $views, array $month, array $bounds, string $today_key, array $all ): string {
		$events = array();

		foreach ( $all as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$events[] = array(
				'id'       => self::field( $event, 'id' ),
				'slug'     => self::field( $event, 'slug' ),
				'name'     => self::field( $event, 'name' ),
				'date_key' => self::field( $event, 'date_key' ),
				'time'     => self::field( $event, 'time_label' ),
				'url'      => self::field( $event, 'event_url' ),
			);
		}

		$json = wp_json_encode(
			array(
				'v'         => 1,
				'id'        => $instance_id,
				'view'      => $view,
				'views'     => array_values( $views ),
				'month'     => array(
					'year'  => (int) $month['year'],
					'month' => (int) $month['month'],
				),
				'min_month' => (string) $bounds['min'],
				'max_month' => (string) $bounds['max'],
				'today'     => $today_key,
				'events'    => $events,
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * The organizer's display name for the empty state.
	 *
	 * The cached name only describes the organization the settings screen is
	 * connected to, so a block pointed at a different slug gets the generic
	 * fallback rather than someone else's name.
	 *
	 * @param string $org_slug      Slug actually being rendered.
	 * @param string $settings_slug Slug saved in the plugin settings.
	 * @return string Display name.
	 */
	private static function organizer_name( string $org_slug, string $settings_slug ): string {
		if ( $org_slug === $settings_slug ) {
			$cache = get_option( 'eventrise_org_cache', array() );

			if ( is_array( $cache ) && isset( $cache['name'] ) && is_scalar( $cache['name'] ) ) {
				$name = trim( (string) $cache['name'] );

				if ( '' !== $name ) {
					return $name;
				}
			}
		}

		return __( 'This organizer', 'eventrise' );
	}

	/**
	 * Read one list off the loader result.
	 *
	 * @param array  $data Loader result.
	 * @param string $key  One of `all`, `upcoming`, `past`, `featured`.
	 * @return array List of event view models.
	 */
	private static function rows( array $data, string $key ): array {
		return isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
	}

	/**
	 * Read one scalar field off an event view model.
	 *
	 * @param array  $event View model.
	 * @param string $key   Field name.
	 * @return string Field value, or an empty string when missing or non-scalar.
	 */
	private static function field( array $event, string $key ): string {
		return isset( $event[ $key ] ) && is_scalar( $event[ $key ] ) ? (string) $event[ $key ] : '';
	}

	/**
	 * Clean an operator-supplied heading.
	 *
	 * Markup is stripped rather than escaped so the value is plain text
	 * everywhere it is used, including inside an attribute.
	 *
	 * @param mixed $value Raw heading.
	 * @return string Plain-text heading, at most self::MAX_HEADING characters.
	 */
	private static function heading( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$text = trim( wp_strip_all_tags( (string) $value ) );

		if ( '' === $text ) {
			return '';
		}

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, self::MAX_HEADING );
		}

		return substr( $text, 0, self::MAX_HEADING );
	}
}
