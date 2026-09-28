<?php
/**
 * Page scanner for detecting Eventrise blocks/shortcodes on a post.
 *
 * @package Eventrise\Plugin
 */

namespace Eventrise\Plugin\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Utility for detecting whether a given post needs the Eventrise modal bundle.
 *
 * The v1 architecture leaves the actual enqueueing to per-surface renderers
 * (which know they need the bundle the moment they emit a trigger button) and
 * to {@see Assets::maybe_enqueue_for_auto_link()} (which loads site-wide when
 * auto-link is on). This scanner is a clean utility for any code that wants
 * to answer the same question without enqueueing — debug routes, future
 * cache-warming, Site Health checks, etc.
 */
class Page_Scanner {

	/**
	 * Block names that always require the modal bundle when present in a post.
	 *
	 * `event-embed` is included even though an inline iframe doesn't strictly
	 * need the modal — its 5s "open in new tab" fallback link lives in the
	 * same bundle, so we keep behaviour uniform.
	 */
	private const MODAL_BLOCK_NAMES = array(
		'eventrise/event-embed',
		'eventrise/event-button',
		'eventrise/events-grid',
		'eventrise/events',
	);

	/**
	 * Shortcode tags that always require the modal bundle when present in a post.
	 */
	private const MODAL_SHORTCODE_TAGS = array(
		'eventrise_embed',
		'eventrise_button',
		'eventrise_grid',
		'eventrise_events',
	);

	/**
	 * Determine whether the given (or current) post needs the modal asset bundle.
	 *
	 * Returns true if any of the following hold:
	 *   - The auto-link toggle is on (the bundle is required globally on the front-end).
	 *   - The post contains any registered Eventrise block.
	 *   - The post contains any Eventrise shortcode in its raw content.
	 *
	 * @param \WP_Post|int|null $post Post, post ID, or null to use the current global post.
	 */
	public static function needs_modal_assets( $post = null ): bool {
		$settings = get_option( 'eventrise_settings', array() );
		if ( ! empty( $settings['auto_link'] ) ) {
			return true;
		}

		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		foreach ( self::MODAL_BLOCK_NAMES as $block_name ) {
			if ( has_block( $block_name, $post ) ) {
				return true;
			}
		}

		foreach ( self::MODAL_SHORTCODE_TAGS as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				return true;
			}
		}

		return false;
	}
}
