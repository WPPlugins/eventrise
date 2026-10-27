<?php
/**
 * Settings page template.
 *
 * Required variables:
 *   - $settings  array  Current value of `eventrise_settings`.
 *   - $org_cache array  Current value of `eventrise_org_cache`.
 *
 * @package Eventrise\Plugin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View context: variables are locals defined in Settings_Page::render() and inherited via require, not true plugin globals.

defined( 'ABSPATH' ) || exit;

// Defensive defaults so the template never warns on missing keys.
$settings  = isset( $settings ) && is_array( $settings ) ? $settings : array();
$org_cache = isset( $org_cache ) && is_array( $org_cache ) ? $org_cache : array();

$org_slug       = isset( $settings['org_slug'] ) ? (string) $settings['org_slug'] : '';
$default_height = isset( $settings['default_height'] ) ? (int) $settings['default_height'] : 900;
$auto_link      = ! empty( $settings['auto_link'] );
$event_links    = \Eventrise\Plugin\Admin\Settings::event_links_enabled( $settings );
$data_layer     = \Eventrise\Plugin\Admin\Settings::data_layer_enabled( $settings );
$saved_api_key  = isset( $settings['api_key'] ) ? (string) $settings['api_key'] : '';
$has_api_key    = '' !== $saved_api_key;
$environment    = isset( $settings['environment'] ) && in_array(
	(string) $settings['environment'],
	\Eventrise\Plugin\Helpers\Environment::allowed(),
	true
) ? (string) $settings['environment'] : \Eventrise\Plugin\Helpers\Environment::default_environment();
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Eventrise', 'eventrise' ); ?></h1>

	<?php settings_errors(); ?>

	<?php if ( ! empty( $org_cache['name'] ) ) : ?>
		<div class="notice notice-success">
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: organization name (already escaped, wrapped in <strong>) */
						esc_html__( 'Connected to %s', 'eventrise' ),
						'<strong>' . esc_html( (string) $org_cache['name'] ) . '</strong>'
					),
					array( 'strong' => array() )
				);
				if ( ! empty( $org_cache['is_verified'] ) ) {
					echo ' <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>';
					echo '<span class="screen-reader-text">' . esc_html__( 'Verified organization', 'eventrise' ) . '</span>';
				}
				?>
			</p>
		</div>
	<?php endif; ?>

	<form method="post" action="options.php">
		<?php settings_fields( 'eventrise' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="eventrise_environment"><?php esc_html_e( 'Environment', 'eventrise' ); ?></label>
				</th>
				<td>
					<select
						id="eventrise_environment"
						name="eventrise_settings[environment]"
					>
						<option value="<?php echo esc_attr( \Eventrise\Plugin\Helpers\Environment::PRODUCTION ); ?>" <?php selected( $environment, \Eventrise\Plugin\Helpers\Environment::PRODUCTION ); ?>>
							<?php esc_html_e( 'Production', 'eventrise' ); ?>
						</option>
						<option value="<?php echo esc_attr( \Eventrise\Plugin\Helpers\Environment::STAGING ); ?>" <?php selected( $environment, \Eventrise\Plugin\Helpers\Environment::STAGING ); ?>>
							<?php esc_html_e( 'Staging', 'eventrise' ); ?>
						</option>
					</select>
					<p class="description">
						<?php
						esc_html_e(
							'Production points at api.eventrise.com / checkout.eventrise.com. Staging points at api.dev.eventrise.com / checkout.dev.eventrise.com. Changing this clears the cache and checks your organization slug again.',
							'eventrise'
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="eventrise_org_slug"><?php esc_html_e( 'Organization slug or ID', 'eventrise' ); ?></label>
				</th>
				<td>
					<input
						type="text"
						id="eventrise_org_slug"
						name="eventrise_settings[org_slug]"
						value="<?php echo esc_attr( $org_slug ); ?>"
						class="regular-text"
						autocomplete="off"
						spellcheck="false"
					/>
					<p class="description"><?php esc_html_e( 'Your Eventrise organization slug or UUID.', 'eventrise' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="eventrise_default_height"><?php esc_html_e( 'Default embed height (px)', 'eventrise' ); ?></label>
				</th>
				<td>
					<input
						type="number"
						id="eventrise_default_height"
						name="eventrise_settings[default_height]"
						value="<?php echo esc_attr( (string) $default_height ); ?>"
						min="400"
						max="2000"
						step="50"
					/>
					<p class="description"><?php esc_html_e( 'Used when a block or shortcode doesn\'t set its own height.', 'eventrise' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-link conversion', 'eventrise' ); ?></th>
				<td>
					<label for="eventrise_auto_link">
						<input
							type="checkbox"
							id="eventrise_auto_link"
							name="eventrise_settings[auto_link]"
							value="1"
							<?php checked( $auto_link ); ?>
						/>
						<?php
						$checkout_host = wp_parse_url( \Eventrise\Plugin\Helpers\Environment::checkout_base(), PHP_URL_HOST );
						echo wp_kses(
							sprintf(
								/* translators: %s: checkout host (e.g. checkout.eventrise.com). */
								esc_html__( 'Automatically open links to %s in a popup.', 'eventrise' ),
								'<code>' . esc_html( (string) $checkout_host ) . '</code>'
							),
							array( 'code' => array() )
						);
						?>
					</label>
					<p class="description">
						<?php
						esc_html_e(
							'Links still open normally when a visitor holds a modifier key or middle-clicks, or when the link has data-eventrise-no-modal.',
							'eventrise'
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Event page links', 'eventrise' ); ?></th>
				<td>
					<label for="eventrise_event_links">
						<input
							type="checkbox"
							id="eventrise_event_links"
							name="eventrise_settings[event_links]"
							value="1"
							<?php checked( $event_links ); ?>
						/>
						<?php
						$web_host = wp_parse_url( \Eventrise\Plugin\Helpers\Environment::web_base(), PHP_URL_HOST );
						echo wp_kses(
							sprintf(
								/* translators: %s: Eventrise web host (e.g. eventrise.com). */
								esc_html__( 'Open event page links in the checkout popup. This covers links to your events on %s, including buttons made with a page builder.', 'eventrise' ),
								'<code>' . esc_html( (string) $web_host ) . '</code>'
							),
							array( 'code' => array() )
						);
						?>
					</label>
					<p class="description">
						<?php
						esc_html_e(
							'Visitors buy tickets without leaving your site. A link set to open in a new window, or with data-eventrise-no-modal, still opens the event page.',
							'eventrise'
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Google Tag Manager', 'eventrise' ); ?></th>
				<td>
					<label for="eventrise_data_layer">
						<input
							type="checkbox"
							id="eventrise_data_layer"
							name="eventrise_settings[data_layer]"
							value="1"
							<?php checked( $data_layer ); ?>
						/>
						<?php esc_html_e( 'Send checkout events to Google Tag Manager', 'eventrise' ); ?>
					</label>
					<p class="description">
						<?php
						esc_html_e(
							'When your site runs Google Tag Manager, each sale adds an eventrise_purchase event to the dataLayer, with the order ID, total and currency, and each opened popup adds eventrise_checkout_open. Use them as conversion triggers. Without Google Tag Manager nothing is sent.',
							'eventrise'
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="eventrise_api_key"><?php esc_html_e( 'API key (optional)', 'eventrise' ); ?></label>
				</th>
				<td>
					<input
						type="password"
						id="eventrise_api_key"
						name="eventrise_settings[api_key]"
						value=""
						class="regular-text"
						autocomplete="off"
						spellcheck="false"
					/>
					<?php if ( $has_api_key ) : ?>
						<?php
						$key_prefix = ( 0 === strpos( $saved_api_key, 'er_test_' ) ) ? 'er_test_' : 'er_live_';
						$key_tail   = substr( $saved_api_key, -4 );
						?>
						<p class="description">
							<?php esc_html_e( 'Saved key:', 'eventrise' ); ?>
							<code><?php echo esc_html( $key_prefix ); ?>&bull;&bull;&bull;&bull;<?php echo esc_html( $key_tail ); ?></code>.
							<?php esc_html_e( 'Leave blank to keep your current key, or enter a new one to replace it.', 'eventrise' ); ?>
						</p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Optional. Starts with er_live_ or er_test_.', 'eventrise' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="eventrise_embed_origin"><?php esc_html_e( 'Embed origin', 'eventrise' ); ?></label>
				</th>
				<td>
					<input
						type="text"
						id="eventrise_embed_origin"
						value="<?php echo esc_attr( home_url() ); ?>"
						class="regular-text code"
						readonly
					/>
					<button
						type="button"
						class="button button-secondary"
						data-eventrise-copy-target="#eventrise_embed_origin"
						data-original-text="<?php echo esc_attr__( 'Copy', 'eventrise' ); ?>"
					>
						<?php esc_html_e( 'Copy', 'eventrise' ); ?>
					</button>
					<p class="description">
						<?php
						esc_html_e(
							"If embeds appear blank, paste this origin into your Eventrise dashboard's allowed embed origins.",
							'eventrise'
						);
						?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button(); ?>
	</form>

	<h2><?php esc_html_e( 'Maintenance', 'eventrise' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="eventrise_clear_cache" />
		<?php wp_nonce_field( 'eventrise_clear_cache' ); ?>
		<p>
			<?php submit_button( __( 'Clear cache', 'eventrise' ), 'secondary', 'submit', false ); ?>
			<span class="description">
				<?php esc_html_e( 'Clears all cached organization and event data.', 'eventrise' ); ?>
			</span>
		</p>
	</form>
</div>
