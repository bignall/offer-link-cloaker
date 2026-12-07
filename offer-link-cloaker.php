<?php
/**
 * Plugin Name:       Offer Link Cloaker
 * Plugin URI:        https://bignall.github.io/offer-link-cloaker/
 * Description:       Import your affiliate offers from WarriorPlus and JVZoo and turn them into short, cloaked, trackable redirect links you can use on this site or anywhere else.
 * Version:           0.5.3
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            RB Creative Solutions
 * Author URI:        https://rbcreativesolutions.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       offer-link-cloaker
 *
 * @package AffLinkCloaker
 */

defined( 'ABSPATH' ) || exit;

// Keep this file PHP 5.6-compatible so old hosts get a notice instead of a parse error.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Offer Link Cloaker requires PHP 8.1 or newer.', 'offer-link-cloaker' ) . '</p></div>';
		}
	);
	return;
}

// Another copy is already loaded, such as the old "aff-link-cloaker" folder from before the
// rename. Both use the same links and settings, so the old one can simply be deleted.
if ( defined( 'ALC_FILE' ) ) {
	add_action(
		'admin_notices',
		function () {
			$settings = get_option( 'alc_settings' );
			$text     = __( 'Two copies of Offer Link Cloaker (formerly Affiliate Link Cloaker) are active. Deactivate the older one, then delete it. Your links, clicks and settings are kept.', 'offer-link-cloaker' );
			if ( is_array( $settings ) && ! empty( $settings['remove_data'] ) ) {
				$text .= ' ' . __( 'First untick "Delete all links, click history and settings when the plugin is deleted" in Offer Links → Settings (Affiliate Links → Settings in the old copy), or deleting the old copy removes them.', 'offer-link-cloaker' );
			}
			echo '<div class="notice notice-warning"><p>' . esc_html( $text ) . '</p></div>';
		}
	);
	return;
}

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Offer Link Cloaker is missing its dependencies. Run "composer install" in the plugin folder, or install a release zip.', 'offer-link-cloaker' ) . '</p></div>';
		}
	);
	return;
}

if ( file_exists( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
require_once __DIR__ . '/vendor/autoload.php';

define( 'ALC_FILE', __FILE__ );

AffLinkCloaker\Bootstrap::plugin( __FILE__ )->boot();
