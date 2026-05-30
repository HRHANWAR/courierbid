<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notification records and future email/provider abstraction.
 *
 * @since 0.1.0
 */
class CBM_Notifications {
	/**
	 * Store a notification record without sending external email yet.
	 *
	 * @param int    $user_id Recipient user ID.
	 * @param string $type Notification type.
	 * @param string $title Title.
	 * @param string $message Message.
	 * @return int
	 */
	public static function create( $user_id, $type, $title, $message ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_notifications';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return 0;
		}

		$wpdb->insert(
			$table,
			array(
				'user_id'           => absint( $user_id ),
				'notification_type' => sanitize_key( $type ),
				'title'             => sanitize_text_field( $title ),
				'message'           => wp_kses_post( $message ),
				'created_at'        => current_time( 'mysql' ),
			)
		);

		return (int) $wpdb->insert_id;
	}
}

