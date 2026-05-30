<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin activation tasks.
 *
 * @since 0.1.0
 */
class CBM_Activator {
	/**
	 * Run activation.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function activate() {
		// Roles + capabilities.
		CBM_Roles::create_custom_roles();
		CBM_Capabilities::grant_caps_to_roles();

		// Database schema.
		CBM_Database::migrate();
		CBM_Settings::install_defaults();

		// Rewrite rules (safe + requested by spec).
		flush_rewrite_rules();

		// Version option.
		update_option( 'cbm_version', CBM_VERSION, false );

		// Audit log entry.
		CBM_Audit_Log::log(
			'plugin_activated',
			'plugin',
			null,
			sprintf(
				/* translators: %s is plugin version. */
				__( 'CourierBid Marketplace plugin activated (v%s).', 'courierbid-marketplace' ),
				esc_html( CBM_VERSION )
			),
			get_current_user_id()
		);
	}
}

