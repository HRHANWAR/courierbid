<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pickup, delivery proof, and payout gate helpers.
 *
 * @since 0.1.0
 */
class CBM_Delivery {
	/**
	 * Confirm pickup for accepted courier.
	 *
	 * @param int $job_id Job ID.
	 * @return bool|WP_Error
	 */
	public static function confirm_pickup( $job_id ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job || (int) $job->accepted_bid_id <= 0 ) {
			return new WP_Error( 'cbm_not_found', __( 'Accepted job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$bid = CBM_Bids::get( $job->accepted_bid_id );
		if ( ! $bid || (int) $bid->courier_id !== get_current_user_id() ) {
			return new WP_Error( 'cbm_forbidden', __( 'Only the assigned courier can confirm pickup.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( CBM_State_Machine::JOB_AWAITING_PAYMENT === $job->status ) {
			CBM_Audit_Log::log( 'pickup_blocked_payment_required', 'job', (int) $job->id, 'Pickup was blocked because the accepted bid is still awaiting customer payment.', get_current_user_id() );
			return new WP_Error( 'cbm_payment_required', __( 'Customer payment must be confirmed before pickup can start.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( CBM_State_Machine::JOB_ACCEPTED !== $job->status ) {
			return new WP_Error( 'cbm_invalid_state', __( 'Pickup cannot be confirmed for this job state.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! self::job_payment_confirmed( (int) $job->id ) ) {
			CBM_Audit_Log::log( 'pickup_blocked_payment_required', 'job', (int) $job->id, 'Pickup was blocked because customer payment is not confirmed.', get_current_user_id() );
			return new WP_Error( 'cbm_payment_required', __( 'Customer payment must be confirmed before pickup can start.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$wpdb->update(
			$wpdb->prefix . 'cbm_jobs',
			array(
				'status'              => CBM_State_Machine::JOB_IN_TRANSIT,
				'pickup_confirmed_at' => current_time( 'mysql' ),
				'updated_at'          => current_time( 'mysql' ),
			),
			array( 'id' => (int) $job->id )
		);

		self::track_event( (int) $job->id, (int) $bid->courier_id, 'pickup_confirmed', CBM_State_Machine::JOB_IN_TRANSIT, 'Pickup confirmed.' );
		CBM_Audit_Log::log( 'pickup_confirmed', 'job', (int) $job->id, 'Courier confirmed pickup.', get_current_user_id() );

		return true;
	}

	/**
	 * Confirm delivery with proof reference.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Proof data.
	 * @return bool|WP_Error
	 */
	public static function confirm_delivery( $job_id, $data ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job || (int) $job->accepted_bid_id <= 0 ) {
			return new WP_Error( 'cbm_not_found', __( 'Accepted job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$bid = CBM_Bids::get( $job->accepted_bid_id );
		if ( ! $bid || (int) $bid->courier_id !== get_current_user_id() ) {
			return new WP_Error( 'cbm_forbidden', __( 'Only the assigned courier can confirm delivery.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( CBM_State_Machine::JOB_IN_TRANSIT !== $job->status ) {
			return new WP_Error( 'cbm_invalid_state', __( 'Delivery cannot be confirmed for this job state.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$file_reference = isset( $data['file_reference'] ) ? sanitize_text_field( wp_unslash( $data['file_reference'] ) ) : '';
		if ( '' === $file_reference && ! empty( $data['storage_key'] ) ) {
			$reference = CBM_Private_Files::create_reference( 'delivery-proof', (int) $bid->courier_id, $data['storage_key'] );
			if ( is_wp_error( $reference ) ) {
				return $reference;
			}
			$file_reference = $reference;
		}

		if ( ! CBM_Private_Files::is_private_reference( $file_reference ) ) {
			return new WP_Error( 'cbm_missing_proof', __( 'Private proof of delivery reference is required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$hours = max( 1, absint( CBM_Settings::get( 'dispute_window_hours', 4 ) ) );
		$delivered_at = current_time( 'mysql' );
		$window_closes = gmdate( 'Y-m-d H:i:s', strtotime( $delivered_at ) + ( $hours * HOUR_IN_SECONDS ) );

		$wpdb->insert(
			$wpdb->prefix . 'cbm_proofs',
			array(
				'job_id'     => (int) $job->id,
				'courier_id' => (int) $bid->courier_id,
				'proof_type' => 'delivery',
				'file_url'   => $file_reference,
				'notes'      => isset( $data['notes'] ) ? sanitize_textarea_field( wp_unslash( $data['notes'] ) ) : null,
				'created_at' => current_time( 'mysql' ),
			)
		);

		$wpdb->update(
			$wpdb->prefix . 'cbm_jobs',
			array(
				'status'                    => CBM_State_Machine::JOB_DELIVERED,
				'delivered_at'              => $delivered_at,
				'dispute_window_closes_at'  => $window_closes,
				'updated_at'                => current_time( 'mysql' ),
			),
			array( 'id' => (int) $job->id )
		);

		self::track_event( (int) $job->id, (int) $bid->courier_id, 'delivery_confirmed', CBM_State_Machine::JOB_DELIVERED, 'Delivery proof uploaded.' );
		CBM_Audit_Log::log( 'delivery_confirmed', 'job', (int) $job->id, 'Courier uploaded delivery proof. Payout remains gated.', get_current_user_id() );

		return true;
	}

	/**
	 * Upload proof of pickup and move the paid job into picked_up.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Request data.
	 * @param array<string,mixed> $file Uploaded proof file.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function upload_pickup_proof( $job_id, $data, $file ) {
		return self::upload_proof_and_transition( $job_id, 'pickup', $data, $file );
	}

	/**
	 * Upload proof of delivery and move the job into delivered.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Request data.
	 * @param array<string,mixed> $file Uploaded proof file.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function upload_delivery_proof( $job_id, $data, $file ) {
		return self::upload_proof_and_transition( $job_id, 'delivery', $data, $file );
	}

	/**
	 * List assigned delivery jobs for the current courier.
	 *
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function list_for_current_courier() {
		global $wpdb;

		if ( ! CBM_Permissions::can_access_courier_portal() ) {
			return new WP_Error( 'cbm_forbidden', __( 'Courier access is required.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$jobs_table = $wpdb->prefix . 'cbm_jobs';
		$bids_table = $wpdb->prefix . 'cbm_bids';
		if ( ! CBM_Database::table_exists( $jobs_table ) || ! CBM_Database::table_exists( $bids_table ) ) {
			return array();
		}

		$statuses = array(
			CBM_State_Machine::JOB_PAID,
			CBM_State_Machine::JOB_PICKUP_PENDING,
			CBM_State_Machine::JOB_PICKED_UP,
			CBM_State_Machine::JOB_IN_TRANSIT,
			CBM_State_Machine::JOB_DELIVERED,
		);
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$params       = array_merge( array( get_current_user_id() ), $statuses );

		$jobs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT j.* FROM {$jobs_table} j INNER JOIN {$bids_table} b ON j.accepted_bid_id = b.id WHERE b.courier_id = %d AND j.status IN ({$placeholders}) ORDER BY j.updated_at DESC LIMIT 25", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names checked and placeholders fixed.
				$params
			)
		);

		return array_map( array( __CLASS__, 'prepare_delivery_job_response' ), $jobs );
	}

	/**
	 * List safe proof metadata for a permission-checked job.
	 *
	 * @param int $job_id Job ID.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function list_proofs_for_job( $job_id ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( ! self::current_user_can_access_proofs( $job ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot view proofs for this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$table = $wpdb->prefix . 'cbm_proofs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, job_id, courier_id, proof_type, created_at FROM {$table} WHERE job_id = %d ORDER BY created_at ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id )
			)
		);

		return array_map( array( __CLASS__, 'prepare_proof_response' ), $rows );
	}

	/**
	 * Return private proof file content for a permission-checked route.
	 *
	 * @param int $job_id Job ID.
	 * @param int $proof_id Proof ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function get_proof_file( $job_id, $proof_id ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( ! self::current_user_can_access_proofs( $job ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot access this proof file.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$table = $wpdb->prefix . 'cbm_proofs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return new WP_Error( 'cbm_not_found', __( 'Proof not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$proof = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d AND job_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $proof_id ),
				absint( $job_id )
			)
		);

		if ( ! $proof || ! CBM_Private_Files::is_private_reference( $proof->file_url ) ) {
			return new WP_Error( 'cbm_not_found', __( 'Proof not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$file = CBM_Private_Files::read_private_file( $proof->file_url );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		return array(
			'proof' => self::prepare_proof_response( $proof ),
			'file'  => $file,
		);
	}

	/**
	 * Get delivery capability/status flags for REST job responses.
	 *
	 * @param object $job Job row.
	 * @return array<string,mixed>
	 */
	public static function get_delivery_status_for_job( $job ) {
		$bid = $job && ! empty( $job->accepted_bid_id ) ? CBM_Bids::get( (int) $job->accepted_bid_id ) : null;

		return array(
			'delivery_status' => array(
				'assigned_courier_id'       => $bid ? (int) $bid->courier_id : null,
				'payment_confirmed'         => $job ? self::job_payment_confirmed( (int) $job->id ) : false,
				'pickup_proof_uploaded'     => $job ? self::proof_exists( (int) $job->id, 'pickup' ) : false,
				'delivery_proof_uploaded'   => $job ? self::proof_exists( (int) $job->id, 'delivery' ) : false,
				'can_upload_pickup_proof'   => $job ? self::can_upload_pickup_proof( $job ) : false,
				'can_upload_delivery_proof' => $job ? self::can_upload_delivery_proof( $job ) : false,
				'payout_release_enabled'    => false,
				'contact_unlocked'          => false,
			),
		);
	}

	/**
	 * Check whether current courier can start pickup.
	 *
	 * @param object $job Job row.
	 * @return bool
	 */
	public static function can_courier_start_pickup( $job ) {
		return self::can_upload_pickup_proof( $job );
	}

	/**
	 * Check pickup proof capability for current user.
	 *
	 * @param object $job Job row.
	 * @return bool
	 */
	public static function can_upload_pickup_proof( $job ) {
		return self::can_upload_proof_type( $job, 'pickup' );
	}

	/**
	 * Check delivery proof capability for current user.
	 *
	 * @param object $job Job row.
	 * @return bool
	 */
	public static function can_upload_delivery_proof( $job ) {
		return self::can_upload_proof_type( $job, 'delivery' );
	}

	/**
	 * Get completion/dispute status for a job response.
	 *
	 * @param object $job Job row.
	 * @return array<string,mixed>
	 */
	public static function get_completion_status_for_job( $job ) {
		$dispute = $job ? CBM_Disputes::get_dispute_status_for_job( (int) $job->id ) : array();
		return array(
			'completion_status' => array(
				'payment_confirmed'          => $job ? self::job_payment_confirmed( (int) $job->id ) : false,
				'delivery_proof_uploaded'    => $job ? self::proof_exists( (int) $job->id, 'delivery' ) : false,
				'completion_approved'        => $job ? CBM_State_Machine::JOB_COMPLETED === sanitize_key( (string) $job->status ) : false,
				'active_dispute'             => ! empty( $dispute['active_dispute'] ),
				'dispute_status'             => $dispute['dispute_status'] ?? 'none',
				'can_confirm_completion'     => $job ? self::can_complete_job( (int) $job->id, get_current_user_id(), false ) : false,
				'can_admin_approve_completion'=> $job ? self::can_complete_job( (int) $job->id, get_current_user_id(), true ) : false,
				'can_open_dispute'           => $job ? CBM_Disputes::can_open_dispute( (int) $job->id, get_current_user_id() ) : false,
				'payout_release_enabled'     => false,
			),
		);
	}

	/**
	 * Check whether a user can complete a job.
	 *
	 * @param int  $job_id Job ID.
	 * @param int  $user_id User ID.
	 * @param bool $admin Whether this is admin approval.
	 * @return bool
	 */
	public static function can_complete_job( $job_id, $user_id = 0, $admin = false ) {
		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return false;
		}

		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
		if ( $admin ) {
			if ( ! CBM_Permissions::can_admin( 'cbm_manage_jobs' ) ) {
				return false;
			}
		} elseif ( ! CBM_Permissions::can_manage_customer_job( $job, $user_id ) ) {
			return false;
		}

		return CBM_State_Machine::JOB_DELIVERED === sanitize_key( (string) $job->status )
			&& self::job_payment_confirmed( (int) $job->id )
			&& self::proof_exists( (int) $job->id, 'delivery' )
			&& ! CBM_Disputes::has_active_dispute( (int) $job->id );
	}

	/**
	 * Customer confirmation of delivered job completion.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Request data.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function complete_by_customer( $job_id, $data = array() ) {
		return self::complete_job( $job_id, false, $data );
	}

	/**
	 * Admin approval of delivered job completion.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Request data.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function approve_completion_by_admin( $job_id, $data = array() ) {
		return self::complete_job( $job_id, true, $data );
	}

	/**
	 * Keep delivered jobs awaiting explicit completion approval.
	 *
	 * @return int Jobs marked complete.
	 */
	public static function process_dispute_windows() {
		return 0;
	}

	/**
	 * Complete a delivered job through customer or admin approval.
	 *
	 * @param int                 $job_id Job ID.
	 * @param bool                $admin Whether admin is approving.
	 * @param array<string,mixed> $data Request data.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function complete_job( $job_id, $admin, $data ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job || (int) ( $job->accepted_bid_id ?? 0 ) <= 0 ) {
			return new WP_Error( 'cbm_not_found', __( 'Delivered job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$bid = CBM_Bids::get( (int) $job->accepted_bid_id );
		if ( ! $bid ) {
			return new WP_Error( 'cbm_invalid_accepted_bid', __( 'Accepted bid is required before completion.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( $admin ) {
			if ( ! CBM_Permissions::can_admin( 'cbm_manage_jobs' ) ) {
				return new WP_Error( 'cbm_forbidden', __( 'You cannot approve completion for this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
			}
			$reason = trim( sanitize_textarea_field( wp_unslash( $data['reason'] ?? $data['note'] ?? '' ) ) );
			if ( strlen( $reason ) < 5 ) {
				return new WP_Error( 'cbm_completion_reason_required', __( 'An admin completion reason is required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
			}
		} elseif ( ! CBM_Permissions::can_manage_customer_job( $job ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot confirm completion for this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		} else {
			$reason = isset( $data['note'] ) ? trim( sanitize_textarea_field( wp_unslash( $data['note'] ) ) ) : '';
		}

		if ( CBM_Disputes::has_active_dispute( (int) $job->id ) ) {
			CBM_Audit_Log::log( 'completion_blocked_by_dispute', 'job', (int) $job->id, self::completion_audit_message( 'Completion blocked by active dispute.', $job, $bid, sanitize_key( (string) $job->status ), sanitize_key( (string) $job->status ), $admin ? 'admin' : 'customer', $reason ), get_current_user_id() );
			return new WP_Error( 'cbm_completion_blocked_by_dispute', __( 'Completion is blocked while this job has an active dispute.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( CBM_State_Machine::JOB_DELIVERED !== sanitize_key( (string) $job->status ) ) {
			return new WP_Error( 'cbm_invalid_state', __( 'Only delivered jobs can be completed.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! self::job_payment_confirmed( (int) $job->id ) ) {
			return new WP_Error( 'cbm_payment_required', __( 'Payment must be confirmed before completion.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! self::proof_exists( (int) $job->id, 'delivery' ) ) {
			return new WP_Error( 'cbm_delivery_proof_required', __( 'Proof of delivery is required before completion.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$old_status = sanitize_key( (string) $job->status );
		$new_status = CBM_State_Machine::JOB_COMPLETED;
		$now        = current_time( 'mysql' );
		$updated    = $wpdb->update(
			$wpdb->prefix . 'cbm_jobs',
			array(
				'status'       => $new_status,
				'completed_at' => $now,
				'updated_at'   => $now,
			),
			array( 'id' => (int) $job->id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'cbm_completion_failed', __( 'Could not complete this job.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$action = $admin ? 'job_completion_approved_by_admin' : 'job_completed_by_customer';
		CBM_Audit_Log::log( $action, 'job', (int) $job->id, self::completion_audit_message( 'Job completion approved. Payout remains gated.', $job, $bid, $old_status, $new_status, $admin ? 'admin' : 'customer', $reason ), get_current_user_id() );
		self::track_event( (int) $job->id, (int) $bid->courier_id, $action, $new_status, 'Completion approved; payout release remains disabled.' );

		$readiness = class_exists( 'CBM_Payouts' ) ? CBM_Payouts::get_payout_readiness_for_job( (int) $job->id, true ) : null;

		return array(
			'job_id'                 => (int) $job->id,
			'old_job_status'         => $old_status,
			'new_job_status'         => $new_status,
			'completed_at'           => $now,
			'completion_actor'       => $admin ? 'admin' : 'customer',
			'payout_release_enabled' => false,
			'payout_readiness'       => is_wp_error( $readiness ) ? null : $readiness,
		);
	}

	private static function track_event( $job_id, $courier_id, $event_type, $status, $notes ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_tracking_events';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return;
		}

		$wpdb->insert(
			$table,
			array(
				'job_id'     => $job_id,
				'courier_id' => $courier_id,
				'event_type' => sanitize_key( $event_type ),
				'status'     => sanitize_key( $status ),
				'notes'      => sanitize_text_field( $notes ),
				'created_by' => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Store proof and transition the job safely.
	 *
	 * @param int                 $job_id Job ID.
	 * @param string              $proof_type pickup|delivery.
	 * @param array<string,mixed> $data Request data.
	 * @param array<string,mixed> $file Uploaded file.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function upload_proof_and_transition( $job_id, $proof_type, $data, $file ) {
		global $wpdb;

		$proof_type = sanitize_key( $proof_type );
		$job        = CBM_Jobs::get( $job_id );
		if ( ! $job || (int) ( $job->accepted_bid_id ?? 0 ) <= 0 ) {
			return new WP_Error( 'cbm_not_found', __( 'Accepted job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$bid = CBM_Bids::get( (int) $job->accepted_bid_id );
		if ( ! $bid || (int) $bid->courier_id !== get_current_user_id() ) {
			return new WP_Error( 'cbm_forbidden', __( 'Only the assigned courier can upload proof for this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( CBM_Disputes::job_has_open_dispute( (int) $job->id ) ) {
			return new WP_Error( 'cbm_dispute_blocks_delivery', __( 'Delivery actions are blocked while this job has an open dispute.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! self::job_payment_confirmed( (int) $job->id ) ) {
			CBM_Audit_Log::log( 'proof_upload_blocked_payment_required', 'job', (int) $job->id, self::audit_message( 'Proof upload blocked because payment is not confirmed.', $job, $bid, $proof_type, null, sanitize_key( (string) $job->status ), sanitize_key( (string) $job->status ) ), get_current_user_id() );
			return new WP_Error( 'cbm_payment_required', __( 'Customer payment must be confirmed before proof upload.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( self::proof_exists( (int) $job->id, $proof_type ) ) {
			return new WP_Error( 'cbm_duplicate_proof', __( 'Proof has already been uploaded for this stage.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! self::can_upload_proof_type( $job, $proof_type ) ) {
			return new WP_Error( 'cbm_invalid_state', __( 'Proof cannot be uploaded for this job state.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$reference = CBM_Private_Files::store_proof_upload( $proof_type . '-proof', (int) $bid->courier_id, $file, (int) $job->id, $proof_type );
		if ( is_wp_error( $reference ) ) {
			return $reference;
		}

		$old_status = sanitize_key( (string) $job->status );
		$new_status = 'pickup' === $proof_type ? CBM_State_Machine::JOB_PICKED_UP : CBM_State_Machine::JOB_DELIVERED;
		$now        = current_time( 'mysql' );
		$notes      = isset( $data['notes'] ) ? sanitize_textarea_field( wp_unslash( $data['notes'] ) ) : null;

		$wpdb->query( 'START TRANSACTION' );
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'cbm_proofs',
			array(
				'job_id'     => (int) $job->id,
				'courier_id' => (int) $bid->courier_id,
				'proof_type' => $proof_type,
				'file_url'   => $reference,
				'notes'      => $notes,
				'created_at' => $now,
			)
		);

		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cbm_proof_create_failed', __( 'Could not store proof metadata.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$proof_id = (int) $wpdb->insert_id;
		if ( 'pickup' === $proof_type ) {
			$transitioned = self::mark_picked_up( $job, $new_status, $now );
		} else {
			$transitioned = self::mark_delivered( $job, $new_status, $now );
		}

		if ( is_wp_error( $transitioned ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $transitioned;
		}

		$wpdb->query( 'COMMIT' );

		$proof_action = 'pickup' === $proof_type ? 'proof_pickup_uploaded' : 'proof_delivery_uploaded';
		$job_action   = 'pickup' === $proof_type ? 'job_picked_up' : 'job_delivered';
		$message      = self::audit_message( 'Proof uploaded and delivery state advanced.', $job, $bid, $proof_type, $proof_id, $old_status, $new_status );
		CBM_Audit_Log::log( $proof_action, 'proof', $proof_id, $message, get_current_user_id() );
		CBM_Audit_Log::log( $job_action, 'job', (int) $job->id, $message, get_current_user_id() );
		self::track_event( (int) $job->id, (int) $bid->courier_id, $proof_action, $new_status, 'Proof uploaded; payout remains disabled.' );

		return array(
			'job_id'                 => (int) $job->id,
			'proof_id'               => $proof_id,
			'proof_type'             => $proof_type,
			'old_job_status'         => $old_status,
			'new_job_status'         => $new_status,
			'payout_release_enabled' => false,
			'contact_unlocked'       => false,
		);
	}

	/**
	 * Mark a job picked up.
	 *
	 * @param object $job Job row.
	 * @param string $new_status New status.
	 * @param string $now Current mysql timestamp.
	 * @return true|WP_Error
	 */
	private static function mark_picked_up( $job, $new_status, $now ) {
		global $wpdb;

		$updated = $wpdb->update(
			$wpdb->prefix . 'cbm_jobs',
			array(
				'status'              => sanitize_key( $new_status ),
				'pickup_confirmed_at' => $now,
				'updated_at'          => $now,
			),
			array( 'id' => (int) $job->id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		return false === $updated ? new WP_Error( 'cbm_job_transition_failed', __( 'Could not mark job as picked up.', 'courierbid-marketplace' ), array( 'status' => 500 ) ) : true;
	}

	/**
	 * Mark a job delivered.
	 *
	 * @param object $job Job row.
	 * @param string $new_status New status.
	 * @param string $now Current mysql timestamp.
	 * @return true|WP_Error
	 */
	private static function mark_delivered( $job, $new_status, $now ) {
		global $wpdb;

		$hours         = max( 1, absint( CBM_Settings::get( 'dispute_window_hours', 4 ) ) );
		$window_closes = gmdate( 'Y-m-d H:i:s', strtotime( $now ) + ( $hours * HOUR_IN_SECONDS ) );
		$updated       = $wpdb->update(
			$wpdb->prefix . 'cbm_jobs',
			array(
				'status'                   => sanitize_key( $new_status ),
				'delivered_at'             => $now,
				'dispute_window_closes_at' => $window_closes,
				'updated_at'               => $now,
			),
			array( 'id' => (int) $job->id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		return false === $updated ? new WP_Error( 'cbm_job_transition_failed', __( 'Could not mark job as delivered.', 'courierbid-marketplace' ), array( 'status' => 500 ) ) : true;
	}

	/**
	 * Shared proof capability check.
	 *
	 * @param object $job Job row.
	 * @param string $proof_type pickup|delivery.
	 * @return bool
	 */
	private static function can_upload_proof_type( $job, $proof_type ) {
		$proof_type = sanitize_key( $proof_type );
		$status     = sanitize_key( (string) ( $job->status ?? '' ) );
		$bid        = $job && ! empty( $job->accepted_bid_id ) ? CBM_Bids::get( (int) $job->accepted_bid_id ) : null;

		if ( ! $bid || (int) $bid->courier_id !== get_current_user_id() || ! self::job_payment_confirmed( (int) $job->id ) || CBM_Disputes::job_has_open_dispute( (int) $job->id ) ) {
			return false;
		}

		if ( 'pickup' === $proof_type ) {
			return in_array( $status, array( CBM_State_Machine::JOB_PAID, CBM_State_Machine::JOB_PICKUP_PENDING ), true ) && ! self::proof_exists( (int) $job->id, 'pickup' );
		}

		if ( 'delivery' === $proof_type ) {
			return in_array( $status, array( CBM_State_Machine::JOB_PICKED_UP, CBM_State_Machine::JOB_IN_TRANSIT ), true ) && self::proof_exists( (int) $job->id, 'pickup' ) && ! self::proof_exists( (int) $job->id, 'delivery' );
		}

		return false;
	}

	/**
	 * Check whether proof exists for a job/type.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $proof_type Proof type.
	 * @return bool
	 */
	private static function proof_exists( $job_id, $proof_type ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_proofs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return false;
		}

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE job_id = %d AND proof_type = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id ),
				sanitize_key( $proof_type )
			)
		);

		return $count > 0;
	}

	/**
	 * Check proof read access for current user.
	 *
	 * @param object $job Job row.
	 * @return bool
	 */
	private static function current_user_can_access_proofs( $job ) {
		return CBM_Permissions::can_read_job( $job );
	}

	/**
	 * Prepare assigned delivery job for REST without private contact details.
	 *
	 * @param object $job Job row.
	 * @return array<string,mixed>
	 */
	private static function prepare_delivery_job_response( $job ) {
		$response = CBM_Jobs::prepare_for_response( $job );
		$response['public_id'] = 'Job ' . (int) $job->id;
		return $response;
	}

	/**
	 * Prepare proof metadata without file paths/references.
	 *
	 * @param object $proof Proof row.
	 * @return array<string,mixed>
	 */
	private static function prepare_proof_response( $proof ) {
		return array(
			'id'         => (int) $proof->id,
			'job_id'     => (int) $proof->job_id,
			'courier_id' => (int) $proof->courier_id,
			'proof_type' => sanitize_key( (string) $proof->proof_type ),
			'created_at' => $proof->created_at,
			'access_url' => rest_url( 'courierbid/v1/jobs/' . (int) $proof->job_id . '/proofs/' . (int) $proof->id . '/file' ),
		);
	}

	/**
	 * Build proof audit context without raw file paths.
	 *
	 * @param string      $prefix Prefix.
	 * @param object      $job Job row.
	 * @param object      $bid Bid row.
	 * @param string      $proof_type Proof type.
	 * @param int|null    $proof_id Proof ID.
	 * @param string      $old_status Old job status.
	 * @param string      $new_status New job status.
	 * @return string
	 */
	private static function audit_message( $prefix, $job, $bid, $proof_type, $proof_id, $old_status, $new_status ) {
		$context = array(
			'actor_role'     => 'courier',
			'job_id'         => (int) $job->id,
			'bid_id'         => (int) $bid->id,
			'customer_id'    => (int) $job->customer_id,
			'courier_id'     => (int) $bid->courier_id,
			'proof_id'       => is_null( $proof_id ) ? null : (int) $proof_id,
			'proof_type'     => sanitize_key( $proof_type ),
			'old_job_status' => sanitize_key( $old_status ),
			'new_job_status' => sanitize_key( $new_status ),
			'timestamp'      => current_time( 'mysql' ),
			'user_agent'     => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'payout_status'  => 'disabled',
		);

		return $prefix . ' Context: ' . wp_json_encode( $context );
	}

	/**
	 * Build completion audit context without private file/contact data.
	 *
	 * @param string $prefix Prefix.
	 * @param object $job Job row.
	 * @param object $bid Bid row.
	 * @param string $old_status Old status.
	 * @param string $new_status New status.
	 * @param string $actor_role Actor role.
	 * @param string $reason Reason/note.
	 * @return string
	 */
	private static function completion_audit_message( $prefix, $job, $bid, $old_status, $new_status, $actor_role, $reason ) {
		$context = array(
			'actor_role'     => sanitize_key( $actor_role ),
			'job_id'         => (int) $job->id,
			'bid_id'         => (int) $bid->id,
			'courier_id'     => (int) $bid->courier_id,
			'customer_id'    => (int) $job->customer_id,
			'payment_id'     => self::latest_payment_id_for_job( (int) $job->id ),
			'payout_id'      => self::latest_payout_id_for_job( (int) $job->id ),
			'old_job_status' => sanitize_key( $old_status ),
			'new_job_status' => sanitize_key( $new_status ),
			'dispute_status' => CBM_Disputes::has_active_dispute( (int) $job->id ) ? 'open' : 'none',
			'reason'         => sanitize_text_field( $reason ),
			'timestamp'      => current_time( 'mysql' ),
			'user_agent'     => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'payout_status'  => 'disabled',
		);

		return $prefix . ' Context: ' . wp_json_encode( $context );
	}

	/**
	 * Latest payment ID for audit context.
	 *
	 * @param int $job_id Job ID.
	 * @return int
	 */
	private static function latest_payment_id_for_job( $job_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE job_id = %d ORDER BY id DESC LIMIT 1", absint( $job_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Latest payout ID for audit context.
	 *
	 * @param int $job_id Job ID.
	 * @return int
	 */
	private static function latest_payout_id_for_job( $job_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payouts';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE job_id = %d ORDER BY id DESC LIMIT 1", absint( $job_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Check whether a job has a server-confirmed payment state.
	 *
	 * Placeholder authorization records are intentionally not accepted here.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	private static function job_payment_confirmed( $job_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return false;
		}

		$confirmed_statuses = array( 'authorized', 'requires_capture', 'captured', 'paid', 'succeeded' );
		$placeholders       = implode( ',', array_fill( 0, count( $confirmed_statuses ), '%s' ) );
		$params             = array_merge( array( absint( $job_id ) ), $confirmed_statuses );

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE job_id = %d AND status IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked and placeholders fixed.
				$params
			)
		);

		return $count > 0;
	}
}

