<?php
/**
 * Offer Links → Settings.
 *
 * @package AffLinkCloaker
 */

declare(strict_types=1);

namespace AffLinkCloaker\Admin;

use AffLinkCloaker\Links;
use AffLinkCloaker\Settings;
use AffLinkCloaker\Sources\WarriorPlus\ApiClient;
use AffLinkCloaker\Vendor\Bignall\WPFoundation\Plugin;

final class SettingsPage {

	public const SLUG = 'alc-settings';

	private static Plugin $plugin;

	public static function init( Plugin $plugin ): void {
		self::$plugin = $plugin;
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_alc_test_api', array( self::class, 'handleTest' ) );
		add_filter( 'plugin_action_links_' . $plugin->basename(), array( self::class, 'pluginLinks' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'rowMeta' ), 10, 2 );
	}

	private static function url(): string {
		return admin_url( 'edit.php?post_type=' . Links::POST_TYPE . '&page=' . self::SLUG );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Links::POST_TYPE, __( 'Offer Link Cloaker Settings', 'offer-link-cloaker' ), __( 'Settings', 'offer-link-cloaker' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * @param array<string, string> $links Action links.
	 * @return array<string, string>
	 */
	public static function pluginLinks( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'offer-link-cloaker' ) . '</a>' );
		return $links;
	}

	/**
	 * A "Recommendation Shelf Affiliate Tools" link under the description on the Plugins screen, until Affiliate Tools is active.
	 *
	 * @param array<int|string, string> $meta Row meta links.
	 * @param string                    $file Plugin file of the row.
	 * @return array<int|string, string>
	 */
	public static function rowMeta( array $meta, string $file ): array {
		if ( $file === self::$plugin->basename() && ! self::proActive() ) {
			$meta[] = self::external( self::PRO_URL, __( 'Recommendation Shelf Affiliate Tools', 'offer-link-cloaker' ) );
		}
		return $meta;
	}

	private const WTB_URL = 'https://rbcreativesolutions.net/bignall-recommendation-shelf/';
	private const PRO_URL = 'https://rbcreativesolutions.net/bignall-recommendation-shelf-affiliate-tools/';

	private static function active( string $file ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $file );
	}

	/** Pro is loaded. Checked by class, so it doesn't depend on Pro's folder name. */
	private static function proActive(): bool {
		return class_exists( 'BignallRSAffiliateTools\App', false ) || class_exists( 'WhereToBuyPro\App', false );
	}

	private static function external( string $url, string $text ): string {
		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
			esc_url( $url ),
			esc_html( $text ),
			esc_html__( '(opens in a new tab)', 'offer-link-cloaker' )
		);
	}

	/** A short note at the bottom of Settings about Recommendation Shelf and its Affiliate Tools add-on. Hidden once Affiliate Tools is active. */
	private static function companions(): void {
		if ( self::proActive() ) {
			return;
		}
		$wtb = self::active( 'bignall-recommendation-shelf/bignall-recommendation-shelf.php' ) || self::active( 'where-to-buy/where-to-buy.php' );
		?>
		<p class="alc-companions">
			<?php
			if ( ! $wtb ) {
				printf(
					/* translators: %s: link to Recommendation Shelf. */
					esc_html__( 'Recommending products? %s (free) shows a photo, a short description and a button for each store, and can use these cloaked links.', 'offer-link-cloaker' ),
					self::external( self::WTB_URL, __( 'Recommendation Shelf', 'offer-link-cloaker' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in external().
				);
				echo ' ';
			}
			printf(
				/* translators: %s: link to Recommendation Shelf Affiliate Tools. */
				esc_html__( '%s turns your WarriorPlus and JVZoo offers into Recommendation Shelf items in one step and counts clicks for each item.', 'offer-link-cloaker' ),
				self::external( self::PRO_URL, __( 'Recommendation Shelf Affiliate Tools', 'offer-link-cloaker' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in external().
			);
			?>
		</p>
		<?php
	}

	public static function handleTest(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'offer-link-cloaker' ), 403 );
		}
		check_admin_referer( 'alc_test_api' );

		$r = ( new ApiClient( Settings::warriorPlusApiKey() ) )->get( '/affiliate_requests', array( 'as' => 'affiliate', 'limit' => 1 ) );
		if ( is_wp_error( $r ) ) {
			Notices::flash( 'error', $r->get_error_message() );
		} else {
			Notices::flash( 'success', __( 'Connected to WarriorPlus. Your API key works.', 'offer-link-cloaker' ) );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render(): void {
		$s         = Settings::all();
		$name      = Settings::OPTION;
		$key_const = defined( Settings::API_KEY_CONSTANT );
		$has_key   = '' !== Settings::warriorPlusApiKey();
		$flag      = static function ( string $key, string $label ) use ( $s, $name ): void {
			printf(
				'<label><input type="checkbox" name="%s[%s]" value="1" %s /> %s</label><br>',
				esc_attr( $name ),
				esc_attr( $key ),
				checked( (int) $s[ $key ], 1, false ),
				esc_html( $label )
			);
		};
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Offer Link Cloaker Settings', 'offer-link-cloaker' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( Settings::GROUP ); ?>

				<h2>WarriorPlus</h2>
				<table class="form-table">
					<tr>
						<th><label for="alc_wp_api_key"><?php esc_html_e( 'API key', 'offer-link-cloaker' ); ?></label></th>
						<td>
							<?php if ( $key_const ) : ?>
								<p><?php echo wp_kses_post( sprintf( /* translators: %s: constant name */ __( 'Set in <code>wp-config.php</code> with <code>%s</code>.', 'offer-link-cloaker' ), Settings::API_KEY_CONSTANT ) ); ?></p>
							<?php else : ?>
								<input type="password" id="alc_wp_api_key" name="<?php echo esc_attr( $name ); ?>[wp_api_key]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( 'Saved – leave blank to keep', 'offer-link-cloaker' ) : ''; ?>" />
								<?php if ( $has_key ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[wp_api_key_clear]" value="1" /> <?php esc_html_e( 'Remove saved key', 'offer-link-cloaker' ); ?></label>
								<?php endif; ?>
								<p class="description">
									<?php
									echo wp_kses_post(
										sprintf(
											/* translators: 1: URL, 2: constant name */
											__( 'Get it from <a href="%1$s" target="_blank" rel="noopener">WarriorPlus → My Account → API Key</a>. To keep it out of the database, define <code>%2$s</code> in wp-config.php instead.', 'offer-link-cloaker' ),
											'https://warriorplus.com/account/api',
											Settings::API_KEY_CONSTANT
										)
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Sync', 'offer-link-cloaker' ); ?></th>
						<td>
							<?php
							$flag( 'auto_sync', __( 'Check my offers twice a day and update links (new affiliate URLs, renamed offers, paused or ended offers)', 'offer-link-cloaker' ) );
							$flag( 'auto_create', __( 'Also create links automatically for newly approved offers', 'offer-link-cloaker' ) );
							?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Links', 'offer-link-cloaker' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><label for="alc_prefix"><?php esc_html_e( 'Link prefix', 'offer-link-cloaker' ); ?></label></th>
						<td>
							<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><input type="text" id="alc_prefix" name="<?php echo esc_attr( $name ); ?>[prefix]" value="<?php echo esc_attr( (string) $s['prefix'] ); ?>" class="small-text" /><code>/your-slug/</code>
							<p class="description"><?php esc_html_e( 'Changing this breaks links you have already shared elsewhere.', 'offer-link-cloaker' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="alc_inactive_url"><?php esc_html_e( 'Fallback URL', 'offer-link-cloaker' ); ?></label></th>
						<td>
							<input type="url" id="alc_inactive_url" name="<?php echo esc_attr( $name ); ?>[inactive_url]" value="<?php echo esc_attr( (string) $s['inactive_url'] ); ?>" class="large-text" placeholder="https://" />
							<p class="description"><?php esc_html_e( 'Where to send clicks on links to offers you can no longer earn from (you were paused or banned, or the offer ended). Leave blank to keep sending them to the offer.', 'offer-link-cloaker' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="alc_redirect"><?php esc_html_e( 'Default redirect', 'offer-link-cloaker' ); ?></label></th>
						<td>
							<select id="alc_redirect" name="<?php echo esc_attr( $name ); ?>[redirect_type]">
								<?php foreach ( Settings::redirectTypes() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) $s['redirect_type'], $code ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Shortcode links', 'offer-link-cloaker' ); ?></th>
						<td>
							<?php
							$flag( 'nofollow', __( 'Add rel="nofollow"', 'offer-link-cloaker' ) );
							$flag( 'sponsored', __( 'Add rel="sponsored" (Google’s recommendation for affiliate links)', 'offer-link-cloaker' ) );
							$flag( 'new_tab', __( 'Open in a new tab', 'offer-link-cloaker' ) );
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Tracking', 'offer-link-cloaker' ); ?></th>
						<td>
							<?php
							$flag( 'track_clicks', __( 'Count clicks', 'offer-link-cloaker' ) );
							$flag( 'ignore_bots', __( 'Ignore bots and link previews', 'offer-link-cloaker' ) );
							$flag( 'pass_query', __( 'Pass query-string parameters through to the destination', 'offer-link-cloaker' ) );
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Uninstall', 'offer-link-cloaker' ); ?></th>
						<td><?php $flag( 'remove_data', __( 'Delete all links, click history and settings when the plugin is deleted', 'offer-link-cloaker' ) ); ?></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<?php if ( $has_key ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="alc_test_api" />
					<?php wp_nonce_field( 'alc_test_api' ); ?>
					<?php submit_button( __( 'Test WarriorPlus connection', 'offer-link-cloaker' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<?php self::companions(); ?>
		</div>
		<?php
	}
}
