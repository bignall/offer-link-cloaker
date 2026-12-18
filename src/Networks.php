<?php
/**
 * Networks: who a link earns from (Amazon, JVZoo, ...). Each network has a list of affiliate
 * domains, and a link gets its network from its affiliate URL unless one was chosen by hand.
 *
 * A network is a term, so links can be filtered by it; a link has one network at most.
 *
 * @package AffLinkCloaker
 */

declare(strict_types=1);

namespace AffLinkCloaker;

final class Networks {

	public const TAXONOMY     = 'alc_network';
	public const DOMAINS_META = '_alc_domains'; // Term meta: domains separated by spaces.
	public const MANUAL_META  = '_alc_network_manual'; // Post meta: "1" when the network was chosen by hand.

	/** Set once the starter networks were added, so ones the user deletes don't come back. */
	public const SEEDED_OPTION = 'alc_networks_seeded';

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'init', array( self::class, 'seed' ), 20 );

		// Every way of making or changing a link (editor, import, sync, REST, other plugins) ends
		// with its affiliate URL being saved, so set the network there.
		add_action( 'added_post_meta', array( self::class, 'onUrlSaved' ), 10, 3 );
		add_action( 'updated_post_meta', array( self::class, 'onUrlSaved' ), 10, 3 );

		add_action( 'pre_delete_term', array( self::class, 'beforeDelete' ), 10, 2 );
		add_action( 'delete_' . self::TAXONOMY, array( self::class, 'assignAll' ), 10, 0 );
	}

	/** @return array<string, string> Starter networks: name => affiliate domains. */
	public static function defaults(): array {
		return array(
			'Amazon'      => 'amazon.com amazon.ca amazon.com.mx amazon.com.br amazon.co.uk amazon.ie amazon.de amazon.fr amazon.it amazon.es amazon.nl amazon.com.be amazon.se amazon.pl amazon.com.tr amazon.ae amazon.sa amazon.eg amazon.in amazon.co.jp amazon.sg amazon.com.au amzn.to amzn.eu amzn.asia a.co',
			'Best Buy'    => 'bestbuy.com bestbuy.ca',
			'ClickBank'   => 'clickbank.net clickbank.com',
			'Digistore24' => 'digistore24.com',
			'eBay'        => 'ebay.com ebay.ca ebay.co.uk ebay.ie ebay.de ebay.fr ebay.it ebay.es ebay.nl ebay.pl ebay.ch ebay.at ebay.com.au ebay.us',
			'Etsy'        => 'etsy.com etsy.me',
			'JVZoo'       => 'jvzoo.com jvz1.com jvz2.com jvz3.com jvz4.com jvz5.com jvz6.com jvz7.com jvz8.com jvz9.com',
			'Target'      => 'target.com',
			'Walmart'     => 'walmart.com walmart.ca',
			'WarriorPlus' => 'warriorplus.com',
		);
	}

	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			Links::POST_TYPE,
			array(
				'labels'                => array(
					'name'                       => __( 'Networks', 'offer-link-cloaker' ),
					'singular_name'              => __( 'Network', 'offer-link-cloaker' ),
					'menu_name'                  => __( 'Networks', 'offer-link-cloaker' ),
					'search_items'               => __( 'Search Networks', 'offer-link-cloaker' ),
					'all_items'                  => __( 'All Networks', 'offer-link-cloaker' ),
					'edit_item'                  => __( 'Edit Network', 'offer-link-cloaker' ),
					'view_item'                  => __( 'View Network', 'offer-link-cloaker' ),
					'update_item'                => __( 'Update Network', 'offer-link-cloaker' ),
					'add_new_item'               => __( 'Add Network', 'offer-link-cloaker' ),
					'new_item_name'              => __( 'New Network Name', 'offer-link-cloaker' ),
					'not_found'                  => __( 'No networks found.', 'offer-link-cloaker' ),
					'back_to_items'              => __( '&larr; Go to Networks', 'offer-link-cloaker' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_tagcloud'         => false,
				'show_in_quick_edit'    => false, // LinkEditor adds its own one-network choice.
				'meta_box_cb'           => false,
				'hierarchical'          => false,
				'rewrite'               => false,
				'query_var'             => false,
				// Count drafts too, so the list filter offers every network that's in use.
				'update_count_callback' => '_update_generic_term_count',
			)
		);
	}

	/** Add the starter networks and give existing links their network. Runs once per site. */
	public static function seed(): void {
		// add_option() fails if the option exists, so only one of several simultaneous requests gets through.
		if ( get_option( self::SEEDED_OPTION ) || ! add_option( self::SEEDED_OPTION, '1' ) ) {
			return;
		}
		foreach ( self::defaults() as $name => $domains ) {
			$term = wp_insert_term( $name, self::TAXONOMY );
			if ( ! is_wp_error( $term ) ) {
				update_term_meta( (int) $term['term_id'], self::DOMAINS_META, $domains );
			}
		}
		self::assignAll();
	}

	/** @return array<int, \WP_Term> Every network by ID, in name order. */
	public static function all(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		);
		return is_array( $terms ) ? array_column( $terms, null, 'term_id' ) : array();
	}

	/** @return list<string> */
	public static function domains( int $term_id ): array {
		return self::parseDomains( (string) get_term_meta( $term_id, self::DOMAINS_META, true ) );
	}

	/**
	 * Domains from what someone typed: separated by spaces, commas or new lines; whole addresses
	 * are cut down to their domain.
	 *
	 * @return list<string>
	 */
	public static function parseDomains( string $text ): array {
		$domains = array();
		foreach ( preg_split( '/[\s,;]+/', strtolower( $text ) ) ?: array() as $entry ) {
			$entry = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $entry );
			$entry = (string) preg_replace( '#[/?\#:].*$#', '', $entry );
			$entry = (string) preg_replace( '/^(?:\*\.|www\.|\.)/', '', rtrim( $entry, '.' ) );
			if ( preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $entry ) ) {
				$domains[] = $entry;
			}
		}
		return array_values( array_unique( $domains ) );
	}

	/**
	 * The network a URL belongs to, by its domain or a parent of it. The most specific domain wins.
	 *
	 * @param array<int, list<string>> $networks Network ID => domains.
	 * @return int Network ID, or 0.
	 */
	public static function match( string $url, array $networks ): int {
		$host = rtrim( strtolower( (string) parse_url( $url, PHP_URL_HOST ) ), '.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$best = 0;
		$len  = 0;
		foreach ( $networks as $id => $domains ) {
			foreach ( $domains as $domain ) {
				if ( strlen( $domain ) > $len && ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) ) {
					$best = $id;
					$len  = strlen( $domain );
				}
			}
		}
		return $best;
	}

	/** @return array<int, list<string>> Network ID => domains. */
	private static function map(): array {
		$map = array();
		foreach ( self::all() as $id => $term ) {
			$map[ $id ] = self::domains( $id );
		}
		return $map;
	}

	/** A link's network, or null. */
	public static function of( int $post_id ): ?\WP_Term {
		$terms = get_the_terms( $post_id, self::TAXONOMY );
		return is_array( $terms ) && $terms ? reset( $terms ) : null;
	}

	public static function isManual( int $post_id ): bool {
		return '1' === get_post_meta( $post_id, self::MANUAL_META, true );
	}

	/** Choose a link's network by hand, or pass 0 to go back to setting it from the affiliate URL. */
	public static function choose( int $post_id, int $term_id ): void {
		if ( $term_id > 0 && term_exists( $term_id, self::TAXONOMY ) ) {
			update_post_meta( $post_id, self::MANUAL_META, '1' );
			wp_set_object_terms( $post_id, $term_id, self::TAXONOMY );
			return;
		}
		delete_post_meta( $post_id, self::MANUAL_META );
		self::assign( $post_id );
	}

	/**
	 * Set a link's network from its affiliate URL, unless it was chosen by hand.
	 *
	 * @param array<int, list<string>>|null $networks Network ID => domains, when already loaded.
	 */
	public static function assign( int $post_id, ?array $networks = null ): void {
		if ( self::isManual( $post_id ) ) {
			return;
		}
		$id      = self::match( Links::meta( $post_id, 'target_url' ), $networks ?? self::map() );
		$current = self::of( $post_id );
		if ( $id !== ( $current ? $current->term_id : 0 ) ) {
			wp_set_object_terms( $post_id, $id ? array( $id ) : array(), self::TAXONOMY );
		}
	}

	/** Go over every link again, after the networks or their domains changed. */
	public static function assignAll(): void {
		$map  = self::map();
		$page = 1;
		do {
			$posts = get_posts(
				array(
					'post_type'   => Links::POST_TYPE,
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
					'numberposts' => 200,
					'paged'       => $page++,
					'orderby'     => 'ID',
					'order'       => 'ASC',
				)
			);
			foreach ( $posts as $post ) {
				self::assign( $post->ID, $map );
			}
		} while ( 200 === count( $posts ) );
	}

	/**
	 * @param int|list<int> $meta_id Meta ID.
	 */
	public static function onUrlSaved( $meta_id, int $post_id, string $key ): void {
		if ( Links::META['target_url'] === $key && Links::POST_TYPE === get_post_type( $post_id ) ) {
			self::assign( $post_id );
		}
	}

	/** Links put in a network by hand go back to automatic when that network is deleted. */
	public static function beforeDelete( int $term_id, string $taxonomy ): void {
		if ( self::TAXONOMY !== $taxonomy ) {
			return;
		}
		$ids = get_objects_in_term( $term_id, self::TAXONOMY );
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			delete_post_meta( (int) $id, self::MANUAL_META );
		}
	}
}
