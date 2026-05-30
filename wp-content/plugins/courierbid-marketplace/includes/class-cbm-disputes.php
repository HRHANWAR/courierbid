<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispute service.
 *
 * @since 0.1.0
 */
class CBM_Disputes {
	/**
	 * Check if job has an open dispute.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	public static function job_has_open_dispute( $job_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_disputes';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return false;
		}

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE job_id = %d AND status IN (%s,%s,%s,%s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id ),
				'open',
				'under_review',
				'awaiting_evidence',
				'escalated'
			)
		);

		return $count > 0;
	}

	/**
	 * Alias for active dispute checks.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	public static function has_active_dispute( $job_id ) {
		return self::job_has_open_dispute( $job_id );
	}

	/**
	 * Get safe dispute status for a job.
	 *
	 * @param int $job_id Job ID.
	 * @return array<string,mixed>
	 */
	public static function get_dispute_status_for_job( $job_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_disputes';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array(
				'active_dispute'   => false,
				'dispute_status'   => 'none',
				'dispute_id'       => null,
				'can_open_dispute' => false,
			);
		}

		$dispute = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, job_id, customer_id, courier_id, raised_by, reason, status, created_at FROM {$table} WHERE job_id = %d ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id )
			)
		);

		$active = $dispute && in_array( sanitize_key( (string) $dispute->status ), self::active_statuses(), true );
		$refund = class_exists( 'CBM_Refunds' ) ? CBM_Refunds::refund_status_for_job( $job_id ) : array( 'refund_status' => 'none' );

		return array(
			'active_dispute'   => (bool) $active,
			'dispute_status'   => $dispute ? sanitize_key( (string) $dispute->status ) : 'none',
			'dispute_id'       => $dispute ? (int) $dispute->id : null,
			'dispute_reason'   => $dispute ? sanitize_key( (string) $dispute->reason ) : '',
			'refund_status'    => sanitize_key( (string) ( $refund['refund_status'] ?? 'none' ) ),
			'refund_prepared'  => ! empty( $refund['refund_prepared'] ),
			'can_open_dispute' => ! $active && self::can_open_dispute( $job_id, get_current_user_id() ),
		);
	}

	/**
	 * Check whether a user can open a dispute for a job.
	 *
	 * @param int $job_id Job ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_open_dispute( $job_id, $user_id ) {
		$job = CBM_Jobs::get( $job_id );
		if ( ! $job || $user_id <= 0 ) {
			return false;
		}

		$status = sanitize_key( (string) $job->status );
		$allowed_statuses = array(
			CBM_State_Machine::JOB_PAID,
			CBM_State_Machine::JOB_PICKUP_PENDING,
			CBM_State_Machine::JOB_PICKED_UP,
			CBM_State_Machine::JOB_IN_TRANSIT,
			CBM_State_Machine::JOB_DELIVERED,
			CBM_State_Machine::JOB_COMPLETED,
		);
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			return false;
		}

		if ( CBM_Permissions::can_admin( 'cbm_manage_disputes' ) ) {
			return true;
		}

		if ( (int) $job->customer_id === (int) $user_id ) {
			return true;
		}

		$bid = ! empty( $job->accepted_bid_id ) ? CBM_Bids::get( (int) $job->accepted_bid_id ) : null;
		return $bid && (int) $bid->courier_id === (int) $user_id;
	}

	/**
	 * Check payout block by dispute and audit when requested.
	 *
	 * @param int  $job_id Job ID.
	 * @param bool $audit Whether to audit.
	 * @return bool
	 */
	public static function payout_blocked_by_dispute( $job_id, $audit = false ) {
		$blocked = self::job_has_open_dispute( $job_id ) || ( class_exists( 'CBM_Refunds' ) && CBM_Refunds::payout_blocked_by_refund( $job_id ) );
		if ( $blocked && $audit ) {
			CBM_Audit_Log::log( 'payout_blocked_by_dispute', 'job', absint( $job_id ), self::audit_message( 'Payout blocked by active dispute.', CBM_Jobs::get( $job_id ), null, null, 'open' ), get_current_user_id() );
		}
		return $blocked;
	}

	/**
	 * File a customer dispute.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Payload.
	 * @return int|WP_Error
	 */
	public static function create( $job_id, $data ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( self::job_has_open_dispute( (int) $job->id ) ) {
			return new WP_Error( 'cbm_duplicate_dispute', __( 'This job already has an active dispute.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! self::can_open_dispute( (int) $job->id, get_current_user_id() ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot dispute this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$reason = sanitize_key( $data['reason'] ?? '' );
		if ( '' === $reason ) {
			return new WP_Error( 'cbm_dispute_reason_required', __( 'A dispute reason is required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$bid = ! empty( $job->accepted_bid_id ) ? CBM_Bids::get( (int) $job->accepted_bid_id ) : null;
		$old_status = sanitize_key( (string) $job->status );
		$new_status = CBM_State_Machine::JOB_DISPUTED;
		$table = $wpdb->prefix . 'cbm_disputes';
		$inserted = $wpdb->insert(
			$table,
			array(
				'job_id'      => (int) $job->id,
				'customer_id' => (int) $job->customer_id,
				'courier_id'  => $bid ? (int) $bid->courier_id : 0,
				'raised_by'   => get_current_user_id(),
				'reason'      => $reason,
				'description' => isset( $data['description'] ) ? sanitize_textarea_field( wp_unslash( $data['description'] ) ) : '',
				'status'      => 'open',
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			)
		);

		if ( false === $inserted ) {
			return new WP_Error( 'cbm_dispute_failed', __( 'Could not create dispute.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$dispute_id = (int) $wpdb->insert_id;
		$wpdb->update(
			$wpdb->prefix . 'cbm_jobs',
			array( 'status' => $new_status, 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $job->id )
		);

		CBM_Audit_Log::log( 'dispute_opened', 'dispute', $dispute_id, self::audit_message( 'Dispute opened; payout remains blocked.', $job, $bid, $dispute_id, 'open', $old_status, $new_status, $reason ), get_current_user_id() );
		CBM_Audit_Log::log( 'payout_blocked_by_dispute', 'job', (int) $job->id, self::audit_message( 'Payout blocked by newly opened dispute.', $job, $bid, $dispute_id, 'open', $old_status, $new_status, $reason ), get_current_user_id() );
		return $dispute_id;
	}

	/**
	 * List disputes for read-only admin UI.
	 *
	 * @param int $limit Limit.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function admin_list( $limit = 25 ) {
		global $wpdb;

		if ( ! CBM_Permissions::can_admin( 'cbm_manage_disputes' ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot view disputes.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$table = $wpdb->prefix . 'cbm_disputes';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, job_id, customer_id, courier_id, raised_by, reason, status, resolution, created_at, updated_at FROM {$table} ORDER BY created_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				min( 50, max( 1, absint( $limit ) ) )
			)
		);

		return array_map( array( __CLASS__, 'prepare_dispute_response' ), $rows );
	}

	/**
	 * Resolve dispute. Stripe actions are intentionally not executed here yet.
	 *
	 * @param int    $dispute_id Dispute ID.
	 * @param string $outcome Resolution outcome.
	 * @param string $notes Resolution notes.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function resolve( $dispute_id, $outcome, $notes ) {
		global $wpdb;

		if ( ! CBM_Permissions::can_admin( 'cbm_manage_disputes' ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot resolve disputes.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$outcome = sanitize_key( $outcome );
		if ( ! in_array( $outcome, self::resolution_outcomes(), true ) ) {
			return new WP_Error( 'cbm_invalid_outcome', __( 'Invalid dispute outcome.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$notes = trim( sanitize_textarea_field( wp_unslash( $notes ) ) );
		if ( strlen( $notes ) < 10 ) {
			return new WP_Error( 'cbm_notes_required', __( 'Resolution notes are required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$table = $wpdb->prefix . 'cbm_disputes';
		$dispute = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $dispute_id )
			)
		);

		if ( ! $dispute ) {
			return new WP_Error( 'cbm_not_found', __( 'Dispute not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$old_dispute_status = sanitize_key( (string) $dispute->status );
		if ( ! in_array( $old_dispute_status, self::active_statuses(), true ) ) {
			return new WP_Error( 'cbm_invalid_state', __( 'This dispute cannot be resolved.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$job = CBM_Jobs::get( (int) $dispute->job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Linked job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$bid = ! empty( $job->accepted_bid_id ) ? CBM_Bids::get( (int) $job->accepted_bid_id ) : null;
		$payment = self::latest_payment_for_job( (int) $job->id );
		if ( ! $payment ) {
			return new WP_Error( 'cbm_payment_not_found', __( 'Linked payment row is required before dispute resolution.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$old_job_status = sanitize_key( (string) $job->status );
		$new_dispute_status = self::new_status_for_outcome( $outcome );
		$new_job_status = self::new_job_status_for_outcome( $outcome, $old_job_status );
		$refund = null;

		CBM_Audit_Log::log( 'dispute_resolution_started', 'dispute', (int) $dispute->id, self::resolution_audit_message( 'Dispute resolution started.', $dispute, $job, $bid, $payment, null, $outcome, $notes, $old_dispute_status, $new_dispute_status, $old_job_status, $new_job_status ), get_current_user_id() );

		if ( 'customer_refund_required' === $outcome ) {
			$refund = CBM_Refunds::prepare_for_dispute( $dispute, $job, $bid, $payment, CBM_Refunds::STATUS_REFUND_REQUIRED, $notes );
			if ( is_wp_error( $refund ) ) {
				return $refund;
			}
		}

		$wpdb->update(
			$table,
			array(
				'status'            => $new_dispute_status,
				'resolution'        => $notes,
				'assigned_admin_id' => get_current_user_id(),
				'updated_at'        => current_time( 'mysql' ),
			),
			array( 'id' => (int) $dispute->id )
		);

		$wpdb->update(
			$wpdb->prefix . 'cbm_jobs',
			array(
				'status'       => $new_job_status,
				'completed_at' => CBM_State_Machine::JOB_COMPLETED === $new_job_status ? current_time( 'mysql' ) : ( $job->completed_at ?? null ),
				'updated_at'   => current_time( 'mysql' ),
			),
			array( 'id' => (int) $dispute->job_id )
		);

		if ( in_array( $outcome, array( 'customer_refund_required', 'needs_more_evidence', 'escalated' ), true ) ) {
			$payout = self::latest_payout_for_job( (int) $job->id );
			if ( $payout ) {
				$wpdb->update(
					$wpdb->prefix . 'cbm_payouts',
					array(
						'status'         => 'blocked',
						'failure_reason' => 'customer_refund_required' === $outcome ? 'refund_required' : $new_dispute_status,
						'updated_at'     => current_time( 'mysql' ),
					),
					array( 'id' => (int) $payout->id )
				);
			}
		}

		$action = self::audit_action_for_outcome( $outcome );
		CBM_Audit_Log::log( $action, 'dispute', (int) $dispute->id, self::resolution_audit_message( 'Dispute outcome recorded. No Stripe refund, transfer, or payout release was executed.', $dispute, $job, $bid, $payment, $refund, $outcome, $notes, $old_dispute_status, $new_dispute_status, $old_job_status, $new_job_status ), get_current_user_id() );
		CBM_Audit_Log::log( 'payout_block_updated_after_dispute', 'job', (int) $job->id, self::resolution_audit_message( 'Payout block state updated after dispute outcome.', $dispute, $job, $bid, $payment, $refund, $outcome, $notes, $old_dispute_status, $new_dispute_status, $old_job_status, $new_job_status ), get_current_user_id() );

		return array(
			'dispute' => self::prepare_dispute_response( (object) array_merge( (array) $dispute, array( 'status' => $new_dispute_status, 'resolution' => $notes, 'updated_at' => current_time( 'mysql' ) ) ) ),
			'refund'  => class_exists( 'CBM_Refunds' ) ? CBM_Refunds::prepare_response( $refund ) : null,
			'job_status' => $new_job_status,
			'payout_release_enabled' => false,
			'stripe_refund_executed' => false,
		);
	}

	/**
	 * Safe dispute response.
	 *
	 * @param object $dispute Dispute row.
	 * @return array<string,mixed>
	 */
	private static function prepare_dispute_response( $dispute ) {
		return array(
			'id'             => (int) $dispute->id,
			'public_id'      => 'Dispute ' . (int) $dispute->id,
			'job_id'         => (int) $dispute->job_id,
			'customer_id'    => (int) $dispute->customer_id,
			'courier_id'     => (int) $dispute->courier_id,
			'raised_by'      => (int) $dispute->raised_by,
			'reason'         => sanitize_key( (string) $dispute->reason ),
			'status'         => sanitize_key( (string) $dispute->status ),
			'payout_blocked' => in_array( sanitize_key( (string) $dispute->status ), self::active_statuses(), true ) || ( class_exists( 'CBM_Refunds' ) && CBM_Refunds::payout_blocked_by_refund( (int) $dispute->job_id ) ),
			'refund_status'  => class_exists( 'CBM_Refunds' ) ? CBM_Refunds::refund_status_for_job( (int) $dispute->job_id ) : array( 'refund_status' => 'none' ),
			'can_resolve'    => in_array( sanitize_key( (string) $dispute->status ), self::active_statuses(), true ),
			'resolution'     => isset( $dispute->resolution ) ? sanitize_text_field( (string) $dispute->resolution ) : '',
			'created_at'     => $dispute->created_at,
			'updated_at'     => $dispute->updated_at,
		);
	}

	/**
	 * Active statuses that block completion/payout.
	 *
	 * @return array<int,string>
	 */
	private static function active_statuses() {
		return array( 'open', 'under_review', 'awaiting_evidence', 'escalated' );
	}

	/**
	 * Valid Stage 6 outcomes.
	 *
	 * @return array<int,string>
	 */
	private static function resolution_outcomes() {
		return array( 'customer_refund_required', 'courier_completion_approved', 'no_refund_close', 'needs_more_evidence', 'escalated' );
	}

	/**
	 * New dispute status for outcome.
	 *
	 * @param string $outcome Outcome.
	 * @return string
	 */
	private static function new_status_for_outcome( $outcome ) {
		if ( 'needs_more_evidence' === $outcome ) {
			return 'awaiting_evidence';
		}
		if ( 'escalated' === $outcome ) {
			return 'escalated';
		}
		if ( 'no_refund_close' === $outcome ) {
			return 'closed';
		}
		return 'resolved';
	}

	/**
	 * New job status for outcome.
	 *
	 * @param string $outcome Outcome.
	 * @param string $old_status Old job status.
	 * @return string
	 */
	private static function new_job_status_for_outcome( $outcome, $old_status ) {
		if ( in_array( $outcome, array( 'courier_completion_approved', 'no_refund_close' ), true ) ) {
			return CBM_State_Machine::JOB_COMPLETED;
		}
		return CBM_State_Machine::JOB_DISPUTED === $old_status ? CBM_State_Machine::JOB_DISPUTED : sanitize_key( $old_status );
	}

	/**
	 * Audit action for outcome.
	 *
	 * @param string $outcome Outcome.
	 * @return string
	 */
	private static function audit_action_for_outcome( $outcome ) {
		$map = array(
			'customer_refund_required'     => 'dispute_resolved_customer_refund_required',
			'courier_completion_approved' => 'dispute_resolved_courier_completion_approved',
			'no_refund_close'             => 'dispute_closed_no_refund',
			'needs_more_evidence'         => 'dispute_needs_more_evidence',
			'escalated'                   => 'dispute_escalated',
		);
		return $map[ $outcome ] ?? 'dispute_resolution_recorded';
	}

	/**
	 * Latest payment for job.
	 *
	 * @param int $job_id Job ID.
	 * @return object|null
	 */
	private static function latest_payment_for_job( $job_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE job_id = %d ORDER BY id DESC LIMIT 1", absint( $job_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Latest payout for job.
	 *
	 * @param int $job_id Job ID.
	 * @return object|null
	 */
	private static function latest_payout_for_job( $job_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payouts';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE job_id = %d ORDER BY id DESC LIMIT 1", absint( $job_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Build resolution audit message.
	 *
	 * @param string      $prefix Prefix.
	 * @param object      $dispute Dispute row.
	 * @param object      $job Job row.
	 * @param object|null $bid Bid row.
	 * @param object|null $payment Payment row.
	 * @param object|null $refund Refund row.
	 * @param string      $outcome Outcome.
	 * @param string      $reason Reason.
	 * @param string      $old_dispute_status Old dispute status.
	 * @param string      $new_dispute_status New dispute status.
	 * @param string      $old_job_status Old job status.
	 * @param string      $new_job_status New job status.
	 * @return string
	 */
	private static function resolution_audit_message( $prefix, $dispute, $job, $bid, $payment, $refund, $outcome, $reason, $old_dispute_status, $new_dispute_status, $old_job_status, $new_job_status ) {
		$payout = self::latest_payout_for_job( (int) $job->id );
		$context = array(
			'actor_role'          => 'admin',
			'dispute_id'          => (int) $dispute->id,
			'job_id'              => (int) $job->id,
			'bid_id'              => $bid ? (int) $bid->id : 0,
			'payment_id'          => $payment ? (int) $payment->id : 0,
			'payout_id'           => $payout ? (int) $payout->id : 0,
			'refund_id'           => $refund ? (int) $refund->id : 0,
			'customer_id'         => (int) $job->customer_id,
			'courier_id'          => $bid ? (int) $bid->courier_id : 0,
			'outcome'             => sanitize_key( $outcome ),
			'reason'              => sanitize_text_field( $reason ),
			'old_dispute_status'  => sanitize_key( $old_dispute_status ),
			'new_dispute_status'  => sanitize_key( $new_dispute_status ),
			'old_job_status'      => sanitize_key( $old_job_status ),
			'new_job_status'      => sanitize_key( $new_job_status ),
			'refund_status'       => $refund ? sanitize_key( (string) $refund->status ) : 'none',
			'payout_blocked_reason'=> in_array( $new_dispute_status, self::active_statuses(), true ) ? $new_dispute_status : ( $refund ? sanitize_key( (string) $refund->status ) : '' ),
			'timestamp'           => current_time( 'mysql' ),
			'user_agent'          => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'stripe_refund_executed' => false,
		);
		return $prefix . ' Context: ' . wp_json_encode( $context );
	}

	/**
	 * Build dispute audit message.
	 *
	 * @param string      $prefix Prefix.
	 * @param object|null $job Job row.
	 * @param object|null $bid Bid row.
	 * @param int|null    $dispute_id Dispute ID.
	 * @param string      $dispute_status Dispute status.
	 * @param string      $old_status Old job status.
	 * @param string      $new_status New job status.
	 * @param string      $reason Reason.
	 * @return string
	 */
	private static function audit_message( $prefix, $job, $bid = null, $dispute_id = null, $dispute_status = '', $old_status = '', $new_status = '', $reason = '' ) {
		$context = array(
			'actor_role'      => CBM_Permissions::can_access_admin() ? 'admin' : ( CBM_Permissions::can_access_courier_portal() ? 'courier' : 'customer' ),
			'job_id'          => $job ? (int) $job->id : 0,
			'bid_id'          => $bid ? (int) $bid->id : (int) ( $job->accepted_bid_id ?? 0 ),
			'courier_id'      => $bid ? (int) $bid->courier_id : 0,
			'customer_id'     => $job ? (int) $job->customer_id : 0,
			'dispute_id'      => is_null( $dispute_id ) ? null : (int) $dispute_id,
			'old_job_status'  => sanitize_key( $old_status ),
			'new_job_status'  => sanitize_key( $new_status ),
			'dispute_status'  => sanitize_key( $dispute_status ),
			'reason'          => sanitize_key( $reason ),
			'timestamp'       => current_time( 'mysql' ),
			'user_agent'      => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
		);

		return $prefix . ' Context: ' . wp_json_encode( $context );
	}
}

