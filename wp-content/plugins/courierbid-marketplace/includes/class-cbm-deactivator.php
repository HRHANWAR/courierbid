<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin deactivation tasks.
 *
 * @since 0.1.0
 */
class CBM_Deactivator {
	/**
	 * Run deactivation.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function deactivate() {
		// Do not delete database tables or roles (spec).
		wp_clear_scheduled_hook( 'cbm_process_dispute_windows' );
		flush_rewrite_rules();

		// Audit log entry.
		CBM_Audit_Log::log(
			'plugin_deactivated',
			'plugin',
			null,
			__( 'CourierBid Marketplace plugin deactivated.', 'courierbid-marketplace' ),
			get_current_user_id()
		);
	}
}

