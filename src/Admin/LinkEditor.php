<?php
/**
 * The Offer Link edit screen and list table.
 *
 * @package AffLinkCloaker
 */

declare(strict_types=1);

namespace AffLinkCloaker\Admin;

use AffLinkCloaker\App;
use AffLinkCloaker\Clicks;
use AffLinkCloaker\Links;
use AffLinkCloaker\Settings;
use AffLinkCloaker\Networks;
use WP_Post;

final class LinkEditor {

	private const NONCE  = 'alc_save_link';
	private const FILTER = 'alc_network_filter';

	public static function init(): void {
		add_action( 'add_meta_boxes_' . Links::POST_TYPE, array( self::class, 'metaBoxes' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'filterSlug' ), 10, 2 );
		add_action( 'save_post_' . Links::POST_TYPE, array( self::class, 'save' ) );
		add_filter( 'manage_' . Links::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Links::POST_TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'quick_edit_custom_box', array( self::class, 'quickNetwork' ), 10, 2 );
		add_action( 'bulk_edit_custom_box', array( self::class, 'quickNetwork' ), 10, 2 );
		add_action( 'bulk_edit_posts', array( self::class, 'bulkSave' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'networkFilter' ) );
		add_action( 'pre_get_posts', array( self::class, 'applyNetworkFilter' ) );
		add_filter( 'views_edit-' . Links::POST_TYPE, array( self::class, 'intro' ) );
	}

	/**
	 * A line under the Offer Links title saying what the links are for, with a link to Import
	 * Offers until there are some. Printed from the views filter, which runs just below the title.
	 *
	 * @param array<string, string> $views Status links above the list.
	 * @return array<string, string>
	 */
	public static function intro( array $views ): array {
		echo '<p class="alc-intro">' . esc_html__( 'Short, cloaked links to your affiliate offers from WarriorPlus, JVZoo and any other network.', 'offer-link-cloaker' );
		$counts = (array) wp_count_posts( Links::POST_TYPE );
		if ( 0 === array_sum( array_map( 'intval', $counts ) ) && current_user_can( 'edit_posts' ) ) {
			printf(
				' <a href="%1$s">%2$s</a>',
				esc_url( add_query_arg( array( 'post_type' => Links::POST_TYPE, 'page' => ImportPage::SLUG ), admin_url( 'edit.php' ) ) ),
				esc_html__( 'Import your affiliate offers', 'offer-link-cloaker' )
			);
		}
		echo '</p>';
		return $views;
	}

	public static function assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || Links::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script( 'alc-admin', App::url( 'assets/admin.js' ), array(), App::version(), true );
		wp_localize_script( 'alc-admin', 'alcAdmin', array( 'copied' => __( 'Copied!', 'offer-link-cloaker' ) ) );
		wp_enqueue_style( 'alc-admin', App::url( 'assets/admin.css' ), array(), App::version() );
	}

	/** The shortcode that renders a link on this site. */
	public static function shortcode( WP_Post $post ): string {
		return sprintf( '[alc_link slug="%s"]', $post->post_name );
	}

	/** A read-only field with a Copy button, for a URL or a shortcode. */
	public static function copyField( string $url ): string {
		return sprintf(
			'<span class="alc-copy"><input type="text" readonly value="%1$s" onfocus="this.select()" /> <button type="button" class="button button-small alc-copy-btn" data-url="%1$s">%2$s</button></span>',
			esc_attr( $url ),
			esc_html__( 'Copy', 'offer-link-cloaker' )
		);
	}

	public static function statusBadge( int $post_id ): string {
		$request = Links::meta( $post_id, 'request_status' );
		$offer   = Links::meta( $post_id, 'offer_status' );
		if ( '' === $request && '' === $offer ) {
			return '';
		}
		$dead  = Links::isDead( $post_id );
		$label = 'inactive' === $offer ? __( 'Offer ended', 'offer-link-cloaker' ) : ( '' !== $request ? $request : __( 'Active', 'offer-link-cloaker' ) );
		return sprintf( '<span class="alc-badge %s">%s</span>', $dead ? 'alc-badge-dead' : 'alc-badge-ok', esc_html( $label ) );
	}

	/* -------------------------------------------------------------- */

	public static function metaBoxes(): void {
		add_meta_box( 'alc_link_details', __( 'Link Details', 'offer-link-cloaker' ), array( self::class, 'renderDetails' ), null, 'normal', 'high' );
		add_meta_box( 'alc_link_stats', __( 'Clicks', 'offer-link-cloaker' ), array( self::class, 'renderStats' ), null, 'side' );

		// The post type supports excerpts so the text has somewhere to live; show it as a
		// short description instead of WordPress's Excerpt box and its help text about themes.
		remove_meta_box( 'postexcerpt', Links::POST_TYPE, 'normal' );
		add_meta_box( 'alc_description', __( 'Short description', 'offer-link-cloaker' ), array( self::class, 'renderDescription' ), null, 'normal', 'default' );
	}

	public static function renderDescription( WP_Post $post ): void {
		printf(
			'<label class="screen-reader-text" for="excerpt">%s</label><textarea rows="3" cols="40" name="excerpt" id="excerpt" class="large-text">%s</textarea><p class="description">%s</p>',
			esc_html__( 'Short description', 'offer-link-cloaker' ),
			esc_textarea( $post->post_excerpt ),
			esc_html__( 'A sentence or two about the product, for your own reference. It isn’t shown on the site yet.', 'offer-link-cloaker' )
		);
	}

	public static function renderDetails( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, 'alc_nonce' );
		$cloaked = 'publish' === $post->post_status ? Links::cloakedUrl( $post->ID ) : '';
		$dest    = Links::destination( $post->ID );
		$source  = App::instance()->sources->get( Links::meta( $post->ID, 'source' ) );
		$synced  = (int) Links::meta( $post->ID, 'synced_at' );
		?>
		<table class="form-table alc-form">
			<tr>
				<th><?php esc_html_e( 'Cloaked link', 'offer-link-cloaker' ); ?></th>
				<td>
					<?php
					if ( $cloaked ) {
						echo self::copyField( $cloaked ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in copyField().
					} else {
						echo '<em>' . esc_html__( 'Publish this link to activate its cloaked URL.', 'offer-link-cloaker' ) . '</em>';
					}
					?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Shortcode', 'offer-link-cloaker' ); ?></th>
				<td>
					<?php
					if ( $cloaked ) {
						echo self::copyField( self::shortcode( $post ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in copyField().
						echo '<p class="description">' . esc_html__( 'Paste into a post or page to show this link. Add text between [alc_link …] and [/alc_link] to change the link text.', 'offer-link-cloaker' ) . '</p>';
					} else {
						echo '<em>' . esc_html__( 'Available once the link is published.', 'offer-link-cloaker' ) . '</em>';
					}
					?>
				</td>
			</tr>
			<tr>
				<th><label for="alc_slug"><?php esc_html_e( 'Slug', 'offer-link-cloaker' ); ?></label></th>
				<td>
					<code><?php echo esc_html( trailingslashit( home_url( (string) Settings::get( 'prefix' ) ) ) ); ?></code>
					<input type="text" id="alc_slug" name="alc_slug" value="<?php echo esc_attr( $post->post_name ); ?>" class="regular-text" />
				</td>
			</tr>
			<tr>
				<th><label for="alc_target_url"><?php esc_html_e( 'Affiliate URL', 'offer-link-cloaker' ); ?></label></th>
				<td>
					<input type="url" id="alc_target_url" name="alc_target_url" value="<?php echo esc_attr( Links::meta( $post->ID, 'target_url' ) ); ?>" class="large-text" placeholder="https://" />
					<?php if ( $source && $source->hasOfferApi() ) : ?>
						<p class="description"><?php echo esc_html( sprintf( /* translators: %s: network name */ __( 'Kept up to date by the %s sync.', 'offer-link-cloaker' ), $source->label() ) ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="alc_network"><?php esc_html_e( 'Network', 'offer-link-cloaker' ); ?></label></th>
				<td>
					<?php
					$network  = Networks::of( $post->ID );
					$manual = $network && Networks::isManual( $post->ID );
					?>
					<select id="alc_network" name="alc_network">
						<option value="0">
							<?php
							echo $network && ! $manual
								/* translators: %s: network name */
								? esc_html( sprintf( __( 'Automatic (%s)', 'offer-link-cloaker' ), $network->name ) )
								: esc_html__( 'Automatic', 'offer-link-cloaker' );
							?>
						</option>
						<?php self::networkOptions( $manual ? $network->term_id : 0 ); ?>
					</select>
					<p class="description">
						<?php
						esc_html_e( 'Automatic sets the network from the affiliate URL when you save.', 'offer-link-cloaker' );
						if ( current_user_can( 'manage_categories' ) ) {
							printf( ' <a href="%s">%s</a>', esc_url( NetworksPage::url() ), esc_html__( 'Networks and their domains', 'offer-link-cloaker' ) );
						}
						?>
					</p>
				</td>
			</tr>
			<?php if ( $source ) : ?>
			<tr>
				<th><?php esc_html_e( 'Offer', 'offer-link-cloaker' ); ?></th>
				<td>
					<?php
					echo esc_html( $source->label() );
					foreach ( array( 'vendor', 'offer_id' ) as $key ) {
						$value = Links::meta( $post->ID, $key );
						if ( '' !== $value ) {
							echo ' · ' . esc_html( $value );
						}
					}
					echo ' ' . self::statusBadge( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in statusBadge().
					if ( $synced ) {
						/* translators: %s: time ago */
						echo '<p class="description">' . esc_html( sprintf( __( 'Last synced %s ago.', 'offer-link-cloaker' ), human_time_diff( $synced ) ) ) . '</p>';
					}
					?>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<th><?php esc_html_e( 'Clicks go to', 'offer-link-cloaker' ); ?></th>
				<td>
					<?php if ( $dest ) : ?>
						<a href="<?php echo esc_url( $dest ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $dest ); ?></a>
					<?php else : ?>
						<span class="alc-warn"><?php esc_html_e( 'No valid destination: this link shows a 404.', 'offer-link-cloaker' ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="alc_redirect_type"><?php esc_html_e( 'Redirect type', 'offer-link-cloaker' ); ?></label></th>
				<td>
					<select id="alc_redirect_type" name="alc_redirect_type">
						<option value=""><?php esc_html_e( 'Site default', 'offer-link-cloaker' ); ?></option>
						<?php foreach ( Settings::redirectTypes() as $code => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) Links::meta( $post->ID, 'redirect_type' ), $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
		</table>
		<?php
	}

	private static function networkOptions( int $selected ): void {
		foreach ( Networks::all() as $id => $term ) {
			printf( '<option value="%d" %s>%s</option>', (int) $id, selected( $selected, $id, false ), esc_html( $term->name ) );
		}
	}

	/** The links list, showing one network ("none" for links without a network). */
	private static function listUrl( string $network ): string {
		return add_query_arg( array( 'post_type' => Links::POST_TYPE, self::FILTER => $network ), admin_url( 'edit.php' ) );
	}

	/** The network the list is showing: a network ID, "none" or "". */
	private static function currentFilter(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only filters a list.
		if ( isset( $_GET[ self::FILTER ] ) ) {
			return sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) );
		}
		// The Count links on the Networks screen.
		if ( isset( $_GET['term'] ) && Networks::TAXONOMY === sanitize_key( wp_unslash( $_GET['taxonomy'] ?? '' ) ) ) {
			$term = get_term_by( 'slug', sanitize_title( wp_unslash( $_GET['term'] ) ), Networks::TAXONOMY );
			return $term ? (string) $term->term_id : '';
		}
		// phpcs:enable
		return '';
	}

	/** The network filter above the links list. */
	public static function networkFilter( string $post_type ): void {
		if ( Links::POST_TYPE !== $post_type ) {
			return;
		}
		$current = self::currentFilter();
		printf(
			'<label class="screen-reader-text" for="alc-network-filter">%s</label><select name="%s" id="alc-network-filter"><option value="">%s</option>',
			esc_html__( 'Filter by network', 'offer-link-cloaker' ),
			esc_attr( self::FILTER ),
			esc_html__( 'All networks', 'offer-link-cloaker' )
		);
		foreach ( Networks::all() as $id => $term ) {
			if ( $term->count > 0 || (string) $id === $current ) {
				printf( '<option value="%d" %s>%s</option>', (int) $id, selected( $current, (string) $id, false ), esc_html( $term->name ) );
			}
		}
		printf( '<option value="none" %s>%s</option></select>', selected( $current, 'none', false ), esc_html__( 'No network', 'offer-link-cloaker' ) );
	}

	public static function applyNetworkFilter( \WP_Query $query ): void {
		global $pagenow;
		if ( 'edit.php' !== $pagenow || ! $query->is_main_query() || Links::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		$network = self::currentFilter();
		if ( '' === $network ) {
			return;
		}
		$tax_query   = (array) ( $query->get( 'tax_query' ) ?: array() );
		$tax_query[] = 'none' === $network
			? array( 'taxonomy' => Networks::TAXONOMY, 'operator' => 'NOT EXISTS' )
			: array( 'taxonomy' => Networks::TAXONOMY, 'terms' => absint( $network ) );
		$query->set( 'tax_query', $tax_query );
	}

	/** Network choice in Quick Edit and Bulk Edit. Starts on "No change" in both. */
	public static function quickNetwork( string $col, string $post_type ): void {
		if ( 'alc_network' !== $col || Links::POST_TYPE !== $post_type ) {
			return;
		}
		?>
		<fieldset class="inline-edit-col-right">
			<div class="inline-edit-col">
				<label class="alignleft">
					<span class="title"><?php esc_html_e( 'Network', 'offer-link-cloaker' ); ?></span>
					<select name="alc_quick_network">
						<option value=""><?php esc_html_e( '&mdash; No Change &mdash;', 'offer-link-cloaker' ); ?></option>
						<option value="0"><?php esc_html_e( 'Automatic', 'offer-link-cloaker' ); ?></option>
						<?php self::networkOptions( 0 ); ?>
					</select>
				</label>
			</div>
		</fieldset>
		<?php
	}

	/** Quick Edit. */
	private static function quickSave( int $post_id ): void {
		if ( ! isset( $_POST['alc_quick_network'], $_POST['_inline_edit'] )
			|| ! is_numeric( $_POST['alc_quick_network'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_inline_edit'] ) ), 'inlineeditnonce' )
			|| ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		Networks::choose( $post_id, absint( $_POST['alc_quick_network'] ) );
	}

	/**
	 * Bulk Edit. WordPress has checked the nonce and that the user may edit each of these posts.
	 *
	 * @param list<int>            $updated Posts that were updated.
	 * @param array<string, mixed> $data    Submitted form.
	 */
	public static function bulkSave( array $updated, array $data ): void {
		$network = $data['alc_quick_network'] ?? '';
		if ( ! is_numeric( $network ) ) {
			return;
		}
		foreach ( $updated as $post_id ) {
			if ( Links::POST_TYPE === get_post_type( $post_id ) ) {
				Networks::choose( (int) $post_id, absint( $network ) );
			}
		}
	}

	public static function renderStats( WP_Post $post ): void {
		printf(
			'<p>%s <strong>%s</strong><br>%s <strong>%s</strong><br>%s <strong>%s</strong></p>',
			esc_html__( 'Total:', 'offer-link-cloaker' ),
			esc_html( number_format_i18n( Clicks::count( $post->ID ) ) ),
			esc_html__( 'Last 30 days:', 'offer-link-cloaker' ),
			esc_html( number_format_i18n( Clicks::count( $post->ID, 30 ) ) ),
			esc_html__( 'Last 7 days:', 'offer-link-cloaker' ),
			esc_html( number_format_i18n( Clicks::count( $post->ID, 7 ) ) )
		);
	}

	private static function nonceOk(): bool {
		return isset( $_POST['alc_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['alc_nonce'] ) ), self::NONCE );
	}

	/**
	 * The post type isn't public, so WordPress shows no permalink editor; take the slug field.
	 *
	 * @param array<string, mixed> $data    Post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function filterSlug( array $data, array $postarr ): array {
		if ( Links::POST_TYPE !== $data['post_type'] || ! isset( $_POST['alc_slug'] ) || ! self::nonceOk() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
			return $data;
		}
		$slug = sanitize_title( wp_unslash( $_POST['alc_slug'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
		if ( '' !== $slug ) {
			$data['post_name'] = wp_unique_post_slug( $slug, (int) ( $postarr['ID'] ?? 0 ), (string) $data['post_status'], Links::POST_TYPE, 0 );
		}
		return $data;
	}

	public static function save( int $post_id ): void {
		self::quickSave( $post_id );
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! self::nonceOk() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$url = esc_url_raw( wp_unslash( $_POST['alc_target_url'] ?? '' ), array( 'http', 'https' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
		Links::setMeta( $post_id, 'target_url', $url );
		Networks::choose( $post_id, absint( $_POST['alc_network'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().

		$type = absint( $_POST['alc_redirect_type'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
		Links::setMeta( $post_id, 'redirect_type', array_key_exists( $type, Settings::redirectTypes() ) ? $type : '' );
	}

	/* -------------------------------------------------------------- */

	/**
	 * @param array<string, string> $cols Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $cols ): array {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['alc_url']       = __( 'Cloaked URL', 'offer-link-cloaker' );
				$new['alc_shortcode'] = __( 'Shortcode', 'offer-link-cloaker' );
				$new['alc_network']   = __( 'Network', 'offer-link-cloaker' );
				$new['alc_clicks']    = __( 'Clicks (30d / total)', 'offer-link-cloaker' );
			}
		}
		return $new;
	}

	public static function column( string $col, int $post_id ): void {
		switch ( $col ) {
			case 'alc_url':
				echo 'publish' === get_post_status( $post_id ) ? self::copyField( Links::cloakedUrl( $post_id ) ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'alc_shortcode':
				$post = get_post( $post_id );
				echo $post && 'publish' === $post->post_status ? self::copyField( self::shortcode( $post ) ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'alc_network':
				$network = Networks::of( $post_id );
				if ( $network ) {
					printf( '<a href="%s">%s</a>', esc_url( self::listUrl( (string) $network->term_id ) ), esc_html( $network->name ) );
				} else {
					echo '&mdash;';
				}
				$vendor = Links::meta( $post_id, 'vendor' );
				if ( '' !== $vendor ) {
					echo '<br><small>' . esc_html( $vendor ) . '</small>';
				}
				echo ' ' . self::statusBadge( $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'alc_clicks':
				echo (int) Clicks::count( $post_id, 30 ) . ' / ' . (int) Clicks::count( $post_id );
				break;
		}
	}
}
