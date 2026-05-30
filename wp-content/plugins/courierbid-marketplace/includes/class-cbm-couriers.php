<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Courier profile and readiness helpers.
 *
 * @since 0.1.0
 */
class CBM_Couriers {
	/**
	 * Ensure a courier profile exists.
	 *
	 * @param int $courier_id Courier user ID.
	 * @return int Profile ID or 0.
	 */
	public static function ensure_profile( $courier_id ) {
		global $wpdb;

		$courier_id = absint( $courier_id );
		if ( $courier_id <= 0 ) {
			return 0;
		}

		$table = $wpdb->prefix . 'cbm_courier_profiles';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return 0;
		}

		$profile_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE courier_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				$courier_id
			)
		);

		if ( $profile_id > 0 ) {
			return $profile_id;
		}

		$wpdb->insert(
			$table,
			array(
				'courier_id'          => $courier_id,
				'verification_status' => 'pending',
				'created_at'          => current_time( 'mysql' ),
				'updated_at'          => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get courier profile.
	 *
	 * @param int $courier_id Courier user ID.
	 * @return object|null
	 */
	public static function get_profile( $courier_id ) {
		global $wpdb;

		$courier_id = absint( $courier_id );
		$table = $wpdb->prefix . 'cbm_courier_profiles';
		if ( $courier_id <= 0 || ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE courier_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				$courier_id
			)
		);
	}

	/**
	 * Check if courier is admin-approved.
	 *
	 * @param int $courier_id Courier user ID.
	 * @return bool
	 */
	public static function is_approved( $courier_id ) {
		$profile = self::get_profile( $courier_id );
		return $profile && 'approved' === $profile->verification_status;
	}

	/**
	 * Update courier verification status.
	 *
	 * @param int    $courier_id Courier user ID.
	 * @param string $status New status.
	 * @param string $reason Reason for audit log.
	 * @return bool|WP_Error
	 */
	public static function update_verification_status( $courier_id, $status, $reason = '' ) {
		global $wpdb;

		$courier_id = absint( $courier_id );
		$status = sanitize_key( $status );
		$allowed = array( 'pending', 'approved', 'rejected', 'suspended' );

		if ( ! in_array( $status, $allowed, true ) ) {
			return new WP_Error( 'cbm_invalid_status', __( 'Invalid courier status.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		self::ensure_profile( $courier_id );
		$table = $wpdb->prefix . 'cbm_courier_profiles';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return new WP_Error( 'cbm_missing_table', __( 'Courier profile table is not ready.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$updated = $wpdb->update(
			$table,
			array(
				'verification_status' => $status,
				'updated_at'          => current_time( 'mysql' ),
			),
			array( 'courier_id' => $courier_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'cbm_update_failed', __( 'Could not update courier status.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		CBM_Audit_Log::log(
			'courier_verification_' . $status,
			'courier',
			$courier_id,
			$reason ? $reason : sprintf( 'Courier verification status changed to %s.', $status ),
			get_current_user_id()
		);

		return true;
	}

	/**
	 * Add a private courier document reference.
	 *
	 * @param int                 $courier_id Courier user ID.
	 * @param array<string,mixed> $data Document data.
	 * @return int|WP_Error
	 */
	public static function add_document_reference( $courier_id, $data ) {
		global $wpdb;

		$courier_id = absint( $courier_id );
		if ( $courier_id <= 0 ) {
			return new WP_Error( 'cbm_invalid_courier', __( 'Invalid courier.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		if ( get_current_user_id() !== $courier_id && ! CBM_Permissions::can_access_admin() ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot add documents for this courier.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$document_type = sanitize_key( $data['document_type'] ?? '' );
		$file_reference = isset( $data['file_reference'] ) ? sanitize_text_field( wp_unslash( $data['file_reference'] ) ) : '';
		if ( '' === $file_reference && ! empty( $data['storage_key'] ) ) {
			$reference = CBM_Private_Files::create_reference( 'courier-document', $courier_id, $data['storage_key'] );
			if ( is_wp_error( $reference ) ) {
				return $reference;
			}
			$file_reference = $reference;
		}

		if ( '' === $document_type || ! CBM_Private_Files::is_private_reference( $file_reference ) ) {
			return new WP_Error( 'cbm_missing_document', __( 'Document type and private file reference are required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$table = $wpdb->prefix . 'cbm_courier_documents';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return new WP_Error( 'cbm_missing_table', __( 'Courier document table is not ready.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$wpdb->insert(
			$table,
			array(
				'courier_id'    => $courier_id,
				'document_type' => $document_type,
				'file_url'      => $file_reference,
				'status'        => 'pending',
				'created_at'    => current_time( 'mysql' ),
				'updated_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		$document_id = (int) $wpdb->insert_id;
		CBM_Audit_Log::log( 'courier_document_reference_added', 'courier_document', $document_id, 'Courier document reference added. File access must remain private.', get_current_user_id() );

		return $document_id;
	}

	/**
	 * Prepare profile for REST.
	 *
	 * @param object|null $profile Profile row.
	 * @return array<string,mixed>
	 */
	public static function prepare_profile_response( $profile ) {
		if ( ! $profile ) {
			return array(
				'verification_status'       => 'pending',
				'stripe_onboarding_complete'=> false,
				'stripe_charges_enabled'    => false,
				'stripe_payouts_enabled'    => false,
			);
		}

		return array(
			'courier_id'                   => (int) $profile->courier_id,
			'verification_status'          => sanitize_key( $profile->verification_status ),
			'stripe_onboarding_complete'   => (bool) $profile->stripe_onboarding_complete,
			'stripe_charges_enabled'       => (bool) $profile->stripe_charges_enabled,
			'stripe_payouts_enabled'       => (bool) $profile->stripe_payouts_enabled,
			'payout_schedule'              => sanitize_key( $profile->payout_schedule ),
			'avg_rating'                   => null === $profile->avg_rating ? null : (float) $profile->avg_rating,
			'jobs_completed'               => (int) $profile->jobs_completed,
		);
	}
}

