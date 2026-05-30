<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu registration and admin page rendering.
 *
 * @since 0.1.0
 */
class CBM_Admin {
	/**
	 * Register the CourierBid admin menu and submenu pages.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function register_admin_menu() {
		// Top-level.
		add_menu_page(
			'CourierBid',
			'CourierBid',
			'cbm_access_admin',
			'courierbid',
			array( __CLASS__, 'render_dashboard_page' ),
			'dashicons-location-alt',
			2
		);

		// Submenus.
		$submenus = array(
			'courierbid_dashboard'       => array( 'Dashboard', array( __CLASS__, 'render_dashboard_page' ) ),
			'courierbid_jobs'            => array( 'Jobs', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_bids'            => array( 'Bids', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_customers'      => array( 'Customers', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_couriers'       => array( 'Couriers', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_verification'  => array( 'Verification', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_payments'      => array( 'Payments', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_payouts'       => array( 'Payouts', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_disputes'      => array( 'Disputes', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_support'       => array( 'Support', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_reports'       => array( 'Reports', array( __CLASS__, 'render_placeholder_page' ) ),
			'courierbid_settings'      => array( 'Settings', array( __CLASS__, 'render_settings_page' ) ),
		);

		foreach ( $submenus as $slug => $meta ) {
			$title    = $meta[0];
			$callback = $meta[1];
			$cap      = 'cbm_access_admin';

			if ( 'courierbid_settings' === $slug ) {
				$callback = array( __CLASS__, 'render_settings_page' );
			}
			if ( 'courierbid_dashboard' === $slug ) {
				$callback = array( __CLASS__, 'render_dashboard_page' );
			}

			add_submenu_page(
				'courierbid',
				$title,
				$title,
				$cap,
				$slug,
				$callback
			);
		}
	}

	/**
	 * Enqueue admin CSS/JS for CBM admin pages.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function enqueue_admin_assets() {
		// Only load on our admin pages.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$base = isset( $screen->base ) ? (string) $screen->base : '';
		if ( 'toplevel_page_courierbid' !== $base && 0 !== strpos( (string) $base, 'courierbid_' ) ) {
			return;
		}

		$css_url = CBM_PLUGIN_URL . 'admin/css/admin.css';
		$js_url  = CBM_PLUGIN_URL . 'admin/js/admin.js';

		wp_enqueue_style( 'cbm-admin', $css_url, array(), CBM_VERSION );
		wp_enqueue_script( 'cbm-admin', $js_url, array(), CBM_VERSION, true );
	}

	/**
	 * Capability check for admin pages.
	 *
	 * @since 0.1.0
	 * @return bool
	 */
	private static function can_access_admin_page() {
		return current_user_can( 'cbm_access_admin' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Render the admin dashboard page.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function render_dashboard_page() {
		if ( ! self::can_access_admin_page() ) {
			wp_die( esc_html__( 'Permission denied.', 'courierbid-marketplace' ) );
		}

		global $wpdb;
		$prefix = $wpdb->prefix;

		$counts = array(
			'jobs'          => CBM_Database::count_table_rows( 'cbm_jobs' ),
			'bids'          => CBM_Database::count_table_rows( 'cbm_bids' ),
			'payments'      => CBM_Database::count_table_rows( 'cbm_payments' ),
			'payouts'       => CBM_Database::count_table_rows( 'cbm_payouts' ),
			'disputes'      => CBM_Database::count_table_rows( 'cbm_disputes' ),
			'audit_logs'    => CBM_Database::count_table_rows( 'cbm_audit_logs' ),
			'verification'  => CBM_Database::count_table_rows( 'cbm_courier_documents' ),
		);

		// User role counts via WP users (not marketplace tables).
		$customers  = CBM_Helpers::count_users_by_role( 'cbm_customer' );
		$couriers   = CBM_Helpers::count_users_by_role( 'cbm_courier' );
		$support_tix = 0; // Not implemented in Phase 1.

		$counts['customers'] = $customers;
		$counts['couriers']  = $couriers;
		$counts['support_tickets'] = $support_tix;

		// Dashboard view.
		$view = CBM_PLUGIN_DIR . 'admin/views/dashboard.php';
		if ( file_exists( $view ) ) {
			require $view;
		} else {
			echo '<div class="wrap"><h1>' . esc_html( 'CourierBid Dashboard' ) . '</h1></div>';
		}
	}

	/**
	 * Render placeholder pages for submenus not implemented yet.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function render_placeholder_page() {
		if ( ! self::can_access_admin_page() ) {
			wp_die( esc_html__( 'Permission denied.', 'courierbid-marketplace' ) );
		}

		$slug = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		$title = ucwords( str_replace( array( 'courierbid_', '-' ), array( ' ', ' ' ), $slug ) );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html( $title ? $title : 'Coming Soon' ) . '</h1>';
		echo '<p>' . esc_html__( 'This admin section is coming soon. No marketplace functionality is built in Phase 1.', 'courierbid-marketplace' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Render the settings page (placeholder).
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! self::can_access_admin_page() ) {
			wp_die( esc_html__( 'Permission denied.', 'courierbid-marketplace' ) );
		}

		$view = CBM_PLUGIN_DIR . 'admin/views/settings.php';
		if ( file_exists( $view ) ) {
			require $view;
		} else {
			echo '<div class="wrap"><h1>' . esc_html( 'CourierBid Settings' ) . '</h1></div>';
		}
	}
}

