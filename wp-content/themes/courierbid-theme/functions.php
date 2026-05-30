<?php
/**
 * CourierBid Theme functions.
 *
 * @package CourierBid_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue the theme stylesheet for the public homepage.
 *
 * @return void
 */
function courierbid_theme_enqueue_styles() {
	$stylesheet_path = get_stylesheet_directory() . '/style.css';
	$version         = file_exists( $stylesheet_path ) ? (string) filemtime( $stylesheet_path ) : wp_get_theme()->get( 'Version' );
	$script_path     = get_stylesheet_directory() . '/assets/js/portal-live.js';
	$tailwind_path   = get_stylesheet_directory() . '/assets/css/tailwind.min.css';
	$tailwind_uri    = get_stylesheet_directory_uri() . '/assets/css/tailwind.min.css';

	if ( ! file_exists( $tailwind_path ) ) {
		$tailwind_path = get_stylesheet_directory() . '/assets/css/tailwind.css';
		$tailwind_uri  = get_stylesheet_directory_uri() . '/assets/css/tailwind.css';
	}

	if ( file_exists( $tailwind_path ) ) {
		wp_enqueue_style(
			'courierbid-tailwind',
			$tailwind_uri,
			array(),
			(string) filemtime( $tailwind_path )
		);
	}

	wp_enqueue_style(
		'courierbid-theme',
		get_stylesheet_uri(),
		file_exists( $tailwind_path ) ? array( 'courierbid-tailwind' ) : array(),
		$version
	);

	if ( file_exists( $script_path ) ) {
		wp_enqueue_script(
			'courierbid-portal-live',
			get_stylesheet_directory_uri() . '/assets/js/portal-live.js',
			array(),
			(string) filemtime( $script_path ),
			true
		);
		wp_localize_script(
			'courierbid-portal-live',
			'courierbidPortal',
			array(
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'restUrl' => esc_url_raw( rest_url() ),
				'images'  => courierbid_theme_image_config(),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'courierbid_theme_enqueue_styles' );

/**
 * Theme-managed image URLs for Figma placeholder slots.
 *
 * @return array<string,string>
 */
function courierbid_theme_image_config() {
	$keys   = array( 'home_hero', 'home_courier' );
	$images = array();
	foreach ( $keys as $key ) {
		$value = get_theme_mod( 'courierbid_image_' . $key, '' );
		if ( $value ) {
			$images[ $key ] = esc_url_raw( $value );
		}
	}

	return $images;
}

require_once get_stylesheet_directory() . '/inc/internal-pages.php';
require_once get_stylesheet_directory() . '/inc/customer-portal.php';
require_once get_stylesheet_directory() . '/inc/courier-portal.php';
require_once get_stylesheet_directory() . '/inc/admin-portal.php';
