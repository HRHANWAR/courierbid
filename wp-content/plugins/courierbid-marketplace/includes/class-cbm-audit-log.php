<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit logging helper for sensitive marketplace actions.
 *
 * @since 0.1.0
 */
class CBM_Audit_Log {
	/**
	 * Log a marketplace action into cbm_audit_logs.
	 *
	 * This is safe to call during activation/deactivation as well; if the table
	 * doesn't exist yet, logging is skipped.
	 *
	 * @since 0.1.0
	 *
	 * @param string      $action Action key (e.g., plugin_activated).
	 * @param string      $object_type Object type (e.g., plugin, job).
	 * @param int|null    $object_id Object ID.
	 * @param string      $message Human-readable message.
	 * @param int|null    $user_id Actor user ID.
	 * @return void
	 */
	public static function log( $action, $object_type, $object_id, $message, $user_id = null ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_audit_logs';

		// If DB tables aren't ready yet, skip without failing activation/deactivation.
		if ( ! CBM_Database::table_exists( $table ) ) {
			return;
		}

		$wpdb->insert(
			$table,
			array(
				'user_id'     => is_null( $user_id ) ? null : (int) $user_id,
				'action'      => sanitize_text_field( $action ),
				'object_type' => sanitize_text_field( $object_type ),
				'object_id'   => is_null( $object_id ) ? null : (int) $object_id,
				'message'     => wp_kses_post( $message ),
				'ip_address'  => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null,
				'created_at'  => current_time( 'mysql' ),
			),
			array(
				'%d',
				'%s',
				'%s',
				'%d',
				'%s',
				'%s',
				'%s',
			)
		);
	}
}

