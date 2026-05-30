<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin bootstrap class.
 *
 * @since 0.1.0
 */
class CBM_Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var CBM_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @since 0.1.0
	 * @return CBM_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Init plugin hooks.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function init() {
		CBM_Roles::register_post_install_capabilities();

		// Admin.
		add_action( 'admin_menu', array( 'CBM_Admin', 'register_admin_menu' ) );

		// Admin pages assets.
		add_action( 'admin_enqueue_scripts', array( 'CBM_Admin', 'enqueue_admin_assets' ) );

		// REST API.
		add_action( 'rest_api_init', array( 'CBM_REST_API', 'register_routes' ) );

		// Shortcodes.
		CBM_Helpers::include_shortcodes();

		// Cron: payout eligibility checks. Stripe capture/transfer stays behind payment service.
		add_action( 'cbm_process_dispute_windows', array( 'CBM_Delivery', 'process_dispute_windows' ) );
		if ( ! wp_next_scheduled( 'cbm_process_dispute_windows' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'cbm_process_dispute_windows' );
		}
	}
}

