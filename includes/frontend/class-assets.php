<?php
/**
 * Front-end and block-editor asset registration.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Frontend;

defined( 'ABSPATH' ) || exit;

use Eventrise\Plugin\Admin\Settings;
use Eventrise\Plugin\Helpers\Environment;
use Eventrise\Plugin\Rendering\Events\Date_Formatter;

/**
 * Front-end + block-editor asset registration for the Eventrise plugin.
 *
 * Owns the lifecycle of the shared modal script/style bundle:
 *   - Registers the bundle early on `wp_enqueue_scripts` (priority 5) so renderers can
 *     enqueue it lazily at the default priority.
 *   - Eagerly enqueues it on every front-end page when the auto-link or the
 *     event page links toggle is on.
 *   - Localises a small editor-side global on each block's auto-registered editor handle.
 *
 * The Events block's runtime script (`eventrise-events`) follows the same
 * pattern: registered at priority 5, enqueued on demand by `Events_Renderer`.
 *
 * The campaign memory (`eventrise-attribution`) is the one script on every
 * front-end page, whatever the settings say, unless the site turns it off
 * with the `eventrise_remember_campaign` filter.
 */
class Assets {

	/**
	 * Wire all WordPress hooks owned by this class.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_modal_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_events_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_embed_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_attribution_capture' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_for_auto_link' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'register_editor_globals' ) );
	}

	/**
	 * Register (but do not enqueue) the modal script and style bundle.
	 *
	 * Renderers and {@see self::maybe_enqueue_for_auto_link()} flip these from
	 * registered to enqueued state on demand. The asset manifest emitted by
	 * `@wordpress/scripts` (`modal.asset.php`) supplies the dependency array
	 * and a content-hashed version string for cache-busting.
	 */
	public function register_modal_assets(): void {
		$asset = $this->asset_manifest( 'modal' );

		wp_register_script(
			'eventrise-modal',
			EVENTRISE_PLUGIN_URL . 'build/frontend/modal.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_register_style(
			'eventrise-modal',
			EVENTRISE_PLUGIN_URL . 'build/frontend/modal.css',
			array(),
			$asset['version']
		);

		wp_localize_script( 'eventrise-modal', 'eventriseConfig', $this->get_frontend_config() );
	}

	/**
	 * Register (but do not enqueue) the Events block's frontend runtime script.
	 *
	 * The block's *stylesheet* is auto-registered by `register_block_type()`
	 * from `block.json` (`eventrise-events-style`); only the behaviour script
	 * needs registering by hand, because it lives outside the blocks tree in
	 * `src/frontend/events.js`. `Events_Renderer` enqueues both on the pages
	 * that actually render the block, on the block and shortcode surfaces alike.
	 *
	 * @return void
	 */
	public function register_events_assets(): void {
		$asset = $this->asset_manifest( 'events' );

		wp_register_script(
			'eventrise-events',
			EVENTRISE_PLUGIN_URL . 'build/frontend/events.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_localize_script( 'eventrise-events', 'eventriseEventsConfig', $this->get_events_config() );
	}

	/**
	 * Register (but do not enqueue) the inline embed's script.
	 *
	 * `src/frontend/embed.js` copies the campaign tags the visitor arrived on the
	 * page with (`utm_*`, `ref`, ad click ids) onto the inline checkout iframe,
	 * in the browser, so a cached page never carries one visitor's tags to the
	 * next. It also applies the heights an auto-height embed reports and turns
	 * an inline order into the same page events as the popup. `Iframe_Renderer`
	 * enqueues it on the pages that render the embed. Its config
	 * (`eventriseEmbedConfig`) is a subset of the modal's, with no strings.
	 *
	 * @return void
	 */
	public function register_embed_assets(): void {
		$asset = $this->asset_manifest( 'embed' );

		wp_register_script(
			'eventrise-embed',
			EVENTRISE_PLUGIN_URL . 'build/frontend/embed.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_localize_script( 'eventrise-embed', 'eventriseEmbedConfig', $this->get_embed_config() );
	}

	/**
	 * Enqueue the campaign memory on every front-end page.
	 *
	 * `src/frontend/capture.js` remembers the campaign tags a visitor arrived
	 * with (UTMs, `ref`, ad click ids) for 30 days in the visitor's browser, so
	 * an order placed on another page, or on a later visit, is still credited
	 * to the campaign. It has to run where visitors land, which is any page,
	 * not only the ones with an Eventrise block, hence site-wide and on its own:
	 * a few hundred bytes, deferred, in the footer. It never runs in PHP and
	 * reads nothing from the request, so a page cache cannot mix visitors up.
	 *
	 * Remembering is storage, so with the WP Consent API the script keeps
	 * nothing until the visitor allows `statistics` (and the ad click ids
	 * also need `marketing`), asked again in the browser. A site that returns
	 * false from `eventrise_remember_campaign` never loads it at all.
	 *
	 * @return void
	 */
	public function enqueue_attribution_capture(): void {
		if ( ! self::remember_campaign() ) {
			return;
		}

		$asset = $this->asset_manifest( 'capture' );

		wp_register_script(
			'eventrise-attribution',
			EVENTRISE_PLUGIN_URL . 'build/frontend/capture.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'eventrise-attribution',
			'eventriseAttributionConfig',
			array(
				'consentStatistics' => self::statistics_consent(),
				'consentAds'        => self::ads_consent(),
			)
		);

		wp_enqueue_script( 'eventrise-attribution' );
	}

	/**
	 * Build the runtime config object exposed to the inline embed script.
	 *
	 * @return array<string, mixed>
	 */
	private function get_embed_config(): array {
		$settings = get_option( 'eventrise_settings', array() );

		return array(
			'checkoutOrigin'    => Environment::checkout_base(),
			'dataLayerEnabled'  => Settings::data_layer_enabled( $settings ),
			'consentAds'        => self::ads_consent(),
			'consentStatistics' => self::statistics_consent(),
			'rememberCampaign'  => self::remember_campaign(),
		);
	}

	/**
	 * Whether the campaign memory is on for this site.
	 *
	 * Filter `eventrise_remember_campaign` (default true) to false and the
	 * plugin stores no campaign tags in visitors' browsers: `capture.js` is
	 * not loaded, and the popup and the inline embed read and send no
	 * remembered tags (and delete any kept earlier). They still copy the
	 * current page's own tags onto checkout, which stores nothing.
	 *
	 * @return bool
	 */
	private static function remember_campaign(): bool {
		return (bool) apply_filters( 'eventrise_remember_campaign', true );
	}

	/**
	 * Whether the visitor allows statistics, per the WP Consent API.
	 *
	 * Remembering campaign tags needs it. Without that API (no consent plugin)
	 * the answer is yes. With it, this is the request's own answer, which a
	 * page cache can freeze; the scripts ask the API's browser-side
	 * `wp_has_consent()` again, and that answer wins.
	 *
	 * @return bool
	 */
	private static function statistics_consent(): bool {
		if ( function_exists( 'wp_has_consent' ) ) {
			return (bool) wp_has_consent( 'statistics' );
		}

		return true;
	}

	/**
	 * Whether the visitor allows ads tracking, per the WP Consent API.
	 *
	 * Without that API (no consent plugin) the answer is yes. With it, this is
	 * the request's own answer, which a page cache can freeze; the scripts ask
	 * the API's browser-side `wp_has_consent()` again when checkout loads, and
	 * that answer wins. Only the ad click ids depend on it.
	 *
	 * @return bool
	 */
	private static function ads_consent(): bool {
		if ( function_exists( 'wp_has_consent' ) ) {
			return (bool) wp_has_consent( 'marketing' );
		}

		return true;
	}

	/**
	 * Build the runtime config object exposed to the Events block script.
	 *
	 * `events.js` is deliberately free of `@wordpress/i18n`, so every string it
	 * can render is translated here and handed over as `window.eventriseEventsConfig`.
	 * Month and weekday names come from {@see Date_Formatter}, which routes them
	 * through `wp_date()` — that is what makes the calendar's headers follow the
	 * site locale rather than PHP's C locale.
	 *
	 * The `%s` / `%d` tokens are replaced by a literal-token substitution in JS,
	 * not by `sprintf()`, so they must stay unnumbered.
	 *
	 * @return array<string, mixed>
	 */
	private function get_events_config(): array {
		return array(
			'i18n'     => array(
				'months'        => Date_Formatter::month_labels(),
				'weekdays'      => Date_Formatter::weekday_labels(),
				/* translators: {month} and {year} are replaced in JS with the calendar's current month and year. */
				'monthYear'     => __( '{month} {year}', 'eventrise' ),
				/* translators: {month}, {day} and {year} are replaced in JS with the selected calendar day. */
				'dayLabel'      => __( '{month} {day}, {year}', 'eventrise' ),
				'prevMonth'     => __( 'Previous month', 'eventrise' ),
				'nextMonth'     => __( 'Next month', 'eventrise' ),
				/* translators: %d: number of further events hidden behind the "show more" toggle. */
				'more'          => __( '+%d more', 'eventrise' ),
				'less'          => __( 'Show less', 'eventrise' ),
				'noEventsOnDay' => __( 'No events on this day.', 'eventrise' ),
				/* translators: %s: formatted calendar day, e.g. "June 9, 2026". */
				'oneEvent'      => __( '%s, 1 event', 'eventrise' ),
				/* translators: 1: formatted calendar day, e.g. "June 9, 2026". 2: number of events on that day. */
				'manyEvents'    => __( '%s, %d events', 'eventrise' ), // phpcs:ignore WordPress.WP.I18n.UnorderedPlaceholdersText -- events.js substitutes the literal %s / %d tokens; numbered placeholders would render verbatim.
				'listView'      => __( 'List view', 'eventrise' ),
				'calendarView'  => __( 'Calendar view', 'eventrise' ),
			),
			// The calendar grid is Sunday-first and `Date_Formatter::weekday_labels()`
			// is anchored to match; do not wire this to `start_of_week`.
			'firstDay' => 0,
		);
	}

	/**
	 * Build the runtime config object exposed to the modal script.
	 *
	 * Pre-translates user-facing strings so the frontend bundle can stay free of
	 * `@wordpress/i18n` (and thus tiny). Keep this shape stable — `modal.js`
	 * reads it as `window.eventriseConfig`.
	 *
	 * @return array<string, mixed>
	 */
	private function get_frontend_config(): array {
		$settings = get_option( 'eventrise_settings', array() );

		return array(
			'autoLinkEnabled'   => is_array( $settings ) && ! empty( $settings['auto_link'] ),
			'eventLinksEnabled' => Settings::event_links_enabled( $settings ),
			'dataLayerEnabled'  => Settings::data_layer_enabled( $settings ),
			'consentAds'        => self::ads_consent(),
			'consentStatistics' => self::statistics_consent(),
			'rememberCampaign'  => self::remember_campaign(),
			'defaultHeight'     => is_array( $settings ) && isset( $settings['default_height'] ) ? (int) $settings['default_height'] : 900,
			'checkoutOrigin'    => Environment::checkout_base(),
			'webOrigin'         => Environment::web_base(),
			'apiBase'           => Environment::api_base(),
			'i18n'              => array(
				'closeLabel'   => __( 'Close', 'eventrise' ),
				'loadingLabel' => __( 'Loading checkout…', 'eventrise' ),
				'fallbackLink' => __( 'Having trouble? Open in a new tab', 'eventrise' ),
			),
		);
	}

	/**
	 * Eagerly enqueue the modal bundle on every front-end page when auto-link
	 * or event page links is on.
	 *
	 * Either way the modal must be ready to intercept clicks on any `<a>` to
	 * checkout or to an event page, which a page builder or a menu can put on
	 * any page; we cannot statically detect those at render time, so we accept
	 * the cost of loading the bundle site-wide. When both are off, renderers
	 * (block + shortcode) enqueue it lazily on the pages that need it.
	 */
	public function maybe_enqueue_for_auto_link(): void {
		$settings = get_option( 'eventrise_settings', array() );
		if ( ! is_array( $settings ) ) {
			return;
		}
		if ( empty( $settings['auto_link'] ) && ! Settings::event_links_enabled( $settings ) ) {
			return;
		}

		wp_enqueue_script( 'eventrise-modal' );
		wp_enqueue_style( 'eventrise-modal' );
	}

	/**
	 * Localise the `eventriseEditor` global on each Eventrise block's editor handle.
	 *
	 * `register_block_type()` auto-registers script handles in the form
	 * `<block-name>-editor-script` based on `block.json#editorScript`. We attach a
	 * small data object so block edit components can render slug/org context, link
	 * to the settings page, and call into the REST namespace without re-fetching.
	 */
	public function register_editor_globals(): void {
		$handles = array(
			'eventrise-event-embed-editor-script',
			'eventrise-event-button-editor-script',
			'eventrise-events-grid-editor-script',
			'eventrise-events-editor-script',
		);

		$org_cache = get_option( 'eventrise_org_cache', array() );
		$settings  = get_option( 'eventrise_settings', array() );

		$data = array(
			'orgSlug'       => $settings['org_slug'] ?? '',
			'orgName'       => $org_cache['name'] ?? '',
			'isVerified'    => ! empty( $org_cache['is_verified'] ),
			'settingsUrl'   => admin_url( 'options-general.php?page=eventrise' ),
			'restNamespace' => 'eventrise/v1',
		);

		foreach ( $handles as $handle ) {
			if ( wp_script_is( $handle, 'registered' ) ) {
				wp_localize_script( $handle, 'eventriseEditor', $data );
			}
		}
	}

	/**
	 * Read the `@wordpress/scripts` asset manifest for a frontend entry.
	 *
	 * The manifest (`build/frontend/{entry}.asset.php`) supplies the dependency
	 * array and a content-hashed version string. `build/` is a build artefact
	 * (git-ignored, produced by `pnpm run build`), so it may be absent during
	 * static analysis or a source checkout; fall back to no dependencies and
	 * the plugin version rather than fataling.
	 *
	 * @param string $entry Entry name under `build/frontend/` (e.g. `modal`).
	 * @return array{dependencies: array<int, string>, version: string}
	 */
	private function asset_manifest( string $entry ): array {
		$asset_file = EVENTRISE_PLUGIN_DIR . 'build/frontend/' . $entry . '.asset.php';
		$fallback   = array(
			'dependencies' => array(),
			'version'      => EVENTRISE_VERSION,
		);

		if ( ! file_exists( $asset_file ) ) {
			return $fallback;
		}

		$asset = require $asset_file;

		if ( ! is_array( $asset ) ) {
			return $fallback;
		}

		return array(
			'dependencies' => isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? array_values( $asset['dependencies'] ) : array(),
			'version'      => isset( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : EVENTRISE_VERSION,
		);
	}
}
