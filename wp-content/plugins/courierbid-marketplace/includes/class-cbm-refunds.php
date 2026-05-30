<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Refund preparation records.
 *
 * This service never calls Stripe. It prepares audited refund decisions only.
 *
 * @since 0.1.0
 */
class CBM_Refunds {
	const STATUS_NONE                 = 'none';
	const STATUS_REFUND_REQUIRED      = 'refund_required';
	const STATUS_REFUND_REVIEW        = 'refund_review';
	const STATUS_REFUND_READY         = 'refund_ready';
	const STATUS_REFUND_BLOCKED       = 'refund_blocked';
	const STATUS_REFUND_PROCESSED_MANUAL = 'refund_processed_manual';
	const STATUS_REFUND_FAILED        = 'refund_failed';

	/**
	 * Create or update a refund preparation record from server-side payment data.
	 *
	 * @param object $dispute Dispute row.
	 * @param object $job Job row.
	 * @param object $bid Bid row.
	 * @param object $payment Payment row.
	 * @param string $status Refund status.
	 * @param string $reason Admin reason.
	 * @return object|WP_Error
	 */
	public static function prepare_for_dispute( $dispute, $job, $bid, $payment, $status, $reason ) {
		global $wpdb;

		if ( ! CBM_Permissions::can_admin( 'cbm_manage_disputes' ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot prepare refunds.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$table = $wpdb->prefix . 'cbm_refunds';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return new WP_Error( 'cbm_missing_table', __( 'Refund preparation table is not ready.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$status = sanitize_key( $status );
		if ( ! in_array( $status, self::refund_statuses(), true ) || self::STATUS_NONE === $status ) {
			return new WP_Error( 'cbm_invalid_refund_status', __( 'Invalid refund preparation status.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$amount_pence = isset( $payment->amount_pence ) && (int) $payment->amount_pence > 0 ? (int) $payment->amount_pence : CBM_Money::to_pence( $payment->amount ?? 0 );
		if ( $amount_pence < 50 ) {
			return new WP_Error( 'cbm_invalid_refund_amount', __( 'Refund preparation amount is too low.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$now = current_time( 'mysql' );
		$data = array(
			'job_id'           => (int) $job->id,
			'payment_id'       => (int) $payment->id,
			'dispute_id'       => (int) $dispute->id,
			'customer_id'      => (int) $job->customer_id,
			'courier_id'       => $bid ? (int) $bid->courier_id : 0,
			'stripe_refund_id' => '',
			'amount'           => CBM_Money::from_pence( $amount_pence ),
			'amount_pence'     => $amount_pence,
			'currency'         => 'GBP',
			'status'           => $status,
			'reason'           => sanitize_textarea_field( wp_unslash( $reason ) ),
			'created_by'       => get_current_user_id(),
			'updated_at'       => $now,
		);

		$existing = self::get_latest_for_dispute( (int) $dispute->id );
		if ( $existing ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $existing->id ) );
			$refund = self::get( (int) $existing->id );
		} else {
			$data['created_at'] = $now;
			$inserted = $wpdb->insert( $table, $data );
			if ( false === $inserted ) {
				return new WP_Error( 'cbm_refund_prepare_failed', __( 'Could not prepare refund record.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
			}
			$refund = self::get( (int) $wpdb->insert_id );
		}

		if ( ! $refund ) {
			return new WP_Error( 'cbm_refund_prepare_failed', __( 'Could not load refund preparation record.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$wpdb->update(
			$wpdb->prefix . 'cbm_payments',
			array(
				'refund_status' => $status,
				'updated_at'    => $now,
			),
			array( 'id' => (int) $payment->id )
		);

		CBM_Audit_Log::log( 'refund_prepared', 'refund', (int) $refund->id, self::audit_message( 'Refund preparation record created or updated. No Stripe refund was executed.', $refund, $dispute, $job, $bid, $payment, $reason ), get_current_user_id() );

		return $refund;
	}

	/**
	 * Safe refund status for a job.
	 *
	 * @param int $job_id Job ID.
	 * @return array<string,mixed>
	 */
	public static function refund_status_for_job( $job_id ) {
		$refund = self::get_latest_for_job( $job_id );
		if ( ! $refund ) {
			return array(
				'refund_status'         => self::STATUS_NONE,
				'refund_id'             => null,
				'refund_amount_display' => '',
				'refund_prepared'       => false,
			);
		}

		return array(
			'refund_status'         => sanitize_key( (string) $refund->status ),
			'refund_id'             => (int) $refund->id,
			'refund_amount_display' => 'GBP ' . CBM_Money::from_pence( (int) $refund->amount_pence ),
			'refund_prepared'       => true,
			'stripe_refund_id'      => sanitize_text_field( (string) $refund->stripe_refund_id ),
			'stripe_refund_executed'=> ! empty( $refund->stripe_refund_id ),
			'can_process_refund'    => self::can_process_refund_row( $refund ),
		);
	}

	/**
	 * Check whether refund preparation blocks payout.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	public static function payout_blocked_by_refund( $job_id ) {
		$refund = self::get_latest_for_job( $job_id );
		return $refund && in_array( sanitize_key( (string) $refund->status ), array( self::STATUS_REFUND_REQUIRED, self::STATUS_REFUND_REVIEW, self::STATUS_REFUND_READY, self::STATUS_REFUND_BLOCKED, self::STATUS_REFUND_PROCESSED_MANUAL, self::STATUS_REFUND_FAILED ), true );
	}

	/**
	 * Process a prepared refund through Stripe test mode.
	 *
	 * @param int $refund_id Refund ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function process_test_refund( $refund_id ) {
		global $wpdb;

		if ( ! CBM_Permissions::can_admin( 'cbm_manage_payments' ) && ! CBM_Permissions::can_admin( 'cbm_manage_disputes' ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot process refunds.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$refund = self::get( $refund_id );
		if ( ! $refund ) {
			return new WP_Error( 'cbm_not_found', __( 'Refund preparation record not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$old_status = sanitize_key( (string) $refund->status );
		if ( self::STATUS_REFUND_PROCESSED_MANUAL === $old_status || ! empty( $refund->stripe_refund_id ) ) {
			return new WP_Error( 'cbm_refund_already_processed', __( 'This refund has already been processed.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! in_array( $old_status, array( self::STATUS_REFUND_REQUIRED, self::STATUS_REFUND_REVIEW, self::STATUS_REFUND_READY ), true ) ) {
			return new WP_Error( 'cbm_refund_not_processable', __( 'This refund is not ready for processing.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$payment = self::get_payment( (int) $refund->payment_id );
		if ( ! $payment || ! self::is_paid_payment_status( $payment->status ) ) {
			return new WP_Error( 'cbm_payment_not_paid', __( 'A paid payment row is required before processing a refund.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$paid_amount_pence   = isset( $payment->amount_pence ) && (int) $payment->amount_pence > 0 ? (int) $payment->amount_pence : CBM_Money::to_pence( $payment->amount ?? 0 );
		$refund_amount_pence = (int) $refund->amount_pence;
		if ( $refund_amount_pence < 50 || $refund_amount_pence > $paid_amount_pence ) {
			return new WP_Error( 'cbm_invalid_refund_amount', __( 'Refund amount must be positive and cannot exceed the paid amount.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		if ( '' === (string) $refund->reason && empty( $refund->dispute_id ) ) {
			return new WP_Error( 'cbm_refund_reason_required', __( 'A dispute or refund reason is required before processing.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$job     = CBM_Jobs::get( (int) $refund->job_id );
		$bid     = $job && ! empty( $job->accepted_bid_id ) ? CBM_Bids::get( (int) $job->accepted_bid_id ) : null;
		$dispute = self::get_dispute( (int) $refund->dispute_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Linked job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$idempotency_key = ! empty( $refund->idempotency_key ) ? sanitize_text_field( $refund->idempotency_key ) : 'cbm-refund-' . (int) $refund->id . '-payment-' . (int) $payment->id;
		CBM_Audit_Log::log( 'refund_process_requested', 'refund', (int) $refund->id, self::process_audit_message( 'Refund processing requested.', $refund, $payment, $job, $bid, $dispute, '', $old_status, self::STATUS_REFUND_REVIEW, $idempotency_key, '' ), get_current_user_id() );

		$wpdb->update(
			$wpdb->prefix . 'cbm_refunds',
			array(
				'status'          => self::STATUS_REFUND_REVIEW,
				'idempotency_key' => $idempotency_key,
				'updated_at'      => current_time( 'mysql' ),
			),
			array( 'id' => (int) $refund->id )
		);

		$stripe_refund = CBM_Stripe::create_test_refund(
			array(
				'amount_pence'      => $refund_amount_pence,
				'payment_intent_id' => sanitize_text_field( (string) $payment->stripe_payment_intent_id ),
				'charge_id'         => sanitize_text_field( (string) $payment->stripe_charge_id ),
				'idempotency_key'   => $idempotency_key,
				'metadata'          => array(
					'refund_id'  => (int) $refund->id,
					'payment_id' => (int) $payment->id,
					'job_id'     => (int) $job->id,
					'dispute_id' => (int) $refund->dispute_id,
				),
			)
		);

		if ( is_wp_error( $stripe_refund ) ) {
			self::mark_failed( $refund, $payment, $job, $bid, $dispute, $stripe_refund->get_error_message(), $idempotency_key );
			return $stripe_refund;
		}

		$stripe_refund_id = sanitize_text_field( (string) ( $stripe_refund['id'] ?? '' ) );
		if ( '' === $stripe_refund_id || 0 !== strpos( $stripe_refund_id, 're_' ) ) {
			self::mark_failed( $refund, $payment, $job, $bid, $dispute, 'Stripe did not return a valid refund ID.', $idempotency_key );
			return new WP_Error( 'cbm_invalid_stripe_refund_response', __( 'Stripe did not return a valid refund.', 'courierbid-marketplace' ), array( 'status' => 502 ) );
		}

		$stripe_status = sanitize_key( (string) ( $stripe_refund['status'] ?? 'pending' ) );
		$new_status    = 'succeeded' === $stripe_status ? self::STATUS_REFUND_PROCESSED_MANUAL : self::STATUS_REFUND_REVIEW;
		$now           = current_time( 'mysql' );
		$wpdb->update(
			$wpdb->prefix . 'cbm_refunds',
			array(
				'stripe_refund_id' => $stripe_refund_id,
				'idempotency_key'  => $idempotency_key,
				'status'           => $new_status,
				'processed_at'     => self::STATUS_REFUND_PROCESSED_MANUAL === $new_status ? $now : null,
				'failure_reason'   => null,
				'updated_at'       => $now,
			),
			array( 'id' => (int) $refund->id )
		);

		$payment_refund_status = $refund_amount_pence >= $paid_amount_pence ? 'refunded' : 'partially_refunded';
		$wpdb->update(
			$wpdb->prefix . 'cbm_payments',
			array(
				'status'        => $payment_refund_status,
				'refund_status' => $payment_refund_status,
				'stripe_refund_id' => $stripe_refund_id,
				'updated_at'    => $now,
			),
			array( 'id' => (int) $payment->id )
		);

		self::block_payout_after_refund( (int) $job->id, self::STATUS_REFUND_PROCESSED_MANUAL === $new_status ? 'refund_processed' : 'refund_processing' );
		$updated_refund = self::get( (int) $refund->id );
		CBM_Audit_Log::log( 'stripe_refund_created', 'refund', (int) $refund->id, self::process_audit_message( 'Stripe test-mode refund created.', $updated_refund, $payment, $job, $bid, $dispute, $stripe_refund_id, $old_status, $new_status, $idempotency_key, $stripe_status ), get_current_user_id() );
		CBM_Audit_Log::log( 'refund_status_updated', 'refund', (int) $refund->id, self::process_audit_message( 'Refund status updated from Stripe response.', $updated_refund, $payment, $job, $bid, $dispute, $stripe_refund_id, $old_status, $new_status, $idempotency_key, $stripe_status ), get_current_user_id() );
		if ( self::STATUS_REFUND_PROCESSED_MANUAL === $new_status ) {
			CBM_Audit_Log::log( 'stripe_refund_succeeded', 'refund', (int) $refund->id, self::process_audit_message( 'Stripe test-mode refund succeeded. Payout remains blocked.', $updated_refund, $payment, $job, $bid, $dispute, $stripe_refund_id, $old_status, $new_status, $idempotency_key, $stripe_status ), get_current_user_id() );
			CBM_Audit_Log::log( 'payout_blocked_by_refund', 'job', (int) $job->id, self::process_audit_message( 'Payout remains blocked after refund.', $updated_refund, $payment, $job, $bid, $dispute, $stripe_refund_id, $old_status, $new_status, $idempotency_key, $stripe_status ), get_current_user_id() );
		}

		return array(
			'refund' => self::prepare_response( $updated_refund ),
			'payment_status' => $payment_refund_status,
			'stripe_refund_status' => $stripe_status,
			'payout_release_enabled' => false,
		);
	}

	/**
	 * Safe refund response.
	 *
	 * @param object|null $refund Refund row.
	 * @return array<string,mixed>|null
	 */
	public static function prepare_response( $refund ) {
		if ( ! $refund ) {
			return null;
		}

		return array(
			'id'             => (int) $refund->id,
			'public_id'      => 'Refund prep ' . (int) $refund->id,
			'job_id'         => (int) $refund->job_id,
			'payment_id'     => (int) $refund->payment_id,
			'dispute_id'     => (int) $refund->dispute_id,
			'customer_id'    => (int) $refund->customer_id,
			'courier_id'     => (int) $refund->courier_id,
			'amount_display' => 'GBP ' . CBM_Money::from_pence( (int) $refund->amount_pence ),
			'amount_pence'   => (int) $refund->amount_pence,
			'currency'       => 'gbp',
			'status'         => sanitize_key( (string) $refund->status ),
			'stripe_refund_id' => sanitize_text_field( (string) $refund->stripe_refund_id ),
			'stripe_refund_executed' => ! empty( $refund->stripe_refund_id ),
			'can_process_refund' => self::can_process_refund_row( $refund ),
			'created_at'     => $refund->created_at,
			'updated_at'     => $refund->updated_at,
		);
	}

	/**
	 * Check whether a refund row can be processed.
	 *
	 * @param object $refund Refund row.
	 * @return bool
	 */
	private static function can_process_refund_row( $refund ) {
		return empty( $refund->stripe_refund_id ) && in_array( sanitize_key( (string) $refund->status ), array( self::STATUS_REFUND_REQUIRED, self::STATUS_REFUND_REVIEW, self::STATUS_REFUND_READY ), true );
	}

	/**
	 * Mark a refund as failed safely.
	 *
	 * @param object      $refund Refund row.
	 * @param object      $payment Payment row.
	 * @param object      $job Job row.
	 * @param object|null $bid Bid row.
	 * @param object|null $dispute Dispute row.
	 * @param string      $reason Failure reason.
	 * @param string      $idempotency_key Idempotency key.
	 * @return void
	 */
	private static function mark_failed( $refund, $payment, $job, $bid, $dispute, $reason, $idempotency_key ) {
		global $wpdb;

		$old_status = sanitize_key( (string) $refund->status );
		$wpdb->update(
			$wpdb->prefix . 'cbm_refunds',
			array(
				'status'          => self::STATUS_REFUND_FAILED,
				'idempotency_key' => sanitize_text_field( $idempotency_key ),
				'failure_reason'  => sanitize_text_field( $reason ),
				'updated_at'      => current_time( 'mysql' ),
			),
			array( 'id' => (int) $refund->id )
		);
		$wpdb->update(
			$wpdb->prefix . 'cbm_payments',
			array( 'refund_status' => self::STATUS_REFUND_FAILED, 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $payment->id )
		);
		self::block_payout_after_refund( (int) $job->id, 'refund_failed' );
		$failed = self::get( (int) $refund->id );
		CBM_Audit_Log::log( 'stripe_refund_failed', 'refund', (int) $refund->id, self::process_audit_message( 'Stripe test-mode refund failed safely. Payout remains blocked.', $failed, $payment, $job, $bid, $dispute, '', $old_status, self::STATUS_REFUND_FAILED, $idempotency_key, $reason ), get_current_user_id() );
		CBM_Audit_Log::log( 'refund_status_updated', 'refund', (int) $refund->id, self::process_audit_message( 'Refund status updated after failed Stripe response.', $failed, $payment, $job, $bid, $dispute, '', $old_status, self::STATUS_REFUND_FAILED, $idempotency_key, $reason ), get_current_user_id() );
		CBM_Audit_Log::log( 'payout_blocked_by_refund', 'job', (int) $job->id, self::process_audit_message( 'Payout remains blocked after refund failure.', $failed, $payment, $job, $bid, $dispute, '', $old_status, self::STATUS_REFUND_FAILED, $idempotency_key, $reason ), get_current_user_id() );
	}

	/**
	 * Block payout row after refund processing/failed status.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $reason Block reason.
	 * @return void
	 */
	private static function block_payout_after_refund( $job_id, $reason ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payouts';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return;
		}
		$wpdb->update(
			$table,
			array(
				'status'         => 'blocked',
				'failure_reason' => sanitize_key( $reason ),
				'updated_at'     => current_time( 'mysql' ),
			),
			array( 'job_id' => absint( $job_id ) )
		);
	}

	/**
	 * Check if payment is paid enough to refund.
	 *
	 * @param string $status Payment status.
	 * @return bool
	 */
	private static function is_paid_payment_status( $status ) {
		return in_array( sanitize_key( (string) $status ), array( 'paid', 'succeeded', 'captured' ), true );
	}

	/**
	 * Get payment.
	 *
	 * @param int $payment_id Payment ID.
	 * @return object|null
	 */
	private static function get_payment( $payment_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", absint( $payment_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Get dispute.
	 *
	 * @param int $dispute_id Dispute ID.
	 * @return object|null
	 */
	private static function get_dispute( $dispute_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_disputes';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", absint( $dispute_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Valid refund preparation statuses.
	 *
	 * @return array<int,string>
	 */
	public static function refund_statuses() {
		return array(
			self::STATUS_NONE,
			self::STATUS_REFUND_REQUIRED,
			self::STATUS_REFUND_REVIEW,
			self::STATUS_REFUND_READY,
			self::STATUS_REFUND_BLOCKED,
			self::STATUS_REFUND_PROCESSED_MANUAL,
			self::STATUS_REFUND_FAILED,
		);
	}

	/**
	 * Get refund by ID.
	 *
	 * @param int $refund_id Refund ID.
	 * @return object|null
	 */
	private static function get( $refund_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_refunds';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", absint( $refund_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Get latest refund for a dispute.
	 *
	 * @param int $dispute_id Dispute ID.
	 * @return object|null
	 */
	private static function get_latest_for_dispute( $dispute_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_refunds';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE dispute_id = %d ORDER BY id DESC LIMIT 1", absint( $dispute_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Get latest refund for a job.
	 *
	 * @param int $job_id Job ID.
	 * @return object|null
	 */
	private static function get_latest_for_job( $job_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_refunds';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE job_id = %d ORDER BY id DESC LIMIT 1", absint( $job_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Build refund audit message.
	 *
	 * @param string $prefix Prefix.
	 * @param object $refund Refund row.
	 * @param object $dispute Dispute row.
	 * @param object $job Job row.
	 * @param object $bid Bid row.
	 * @param object $payment Payment row.
	 * @param string $reason Reason.
	 * @return string
	 */
	private static function audit_message( $prefix, $refund, $dispute, $job, $bid, $payment, $reason ) {
		$context = array(
			'actor_role'        => 'admin',
			'refund_id'         => (int) $refund->id,
			'dispute_id'        => (int) $dispute->id,
			'job_id'            => (int) $job->id,
			'bid_id'            => $bid ? (int) $bid->id : 0,
			'payment_id'        => (int) $payment->id,
			'customer_id'       => (int) $job->customer_id,
			'courier_id'        => $bid ? (int) $bid->courier_id : 0,
			'amount_pence'      => (int) $refund->amount_pence,
			'currency'          => 'gbp',
			'refund_status'     => sanitize_key( (string) $refund->status ),
			'reason'            => sanitize_text_field( $reason ),
			'stripe_refund_id'  => '',
			'stripe_executed'   => false,
			'timestamp'         => current_time( 'mysql' ),
			'user_agent'        => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
		);

		return $prefix . ' Context: ' . wp_json_encode( $context );
	}

	/**
	 * Build refund processing audit message.
	 *
	 * @param string      $prefix Prefix.
	 * @param object      $refund Refund row.
	 * @param object      $payment Payment row.
	 * @param object      $job Job row.
	 * @param object|null $bid Bid row.
	 * @param object|null $dispute Dispute row.
	 * @param string      $stripe_refund_id Stripe refund ID.
	 * @param string      $old_status Old refund status.
	 * @param string      $new_status New refund status.
	 * @param string      $idempotency_key Idempotency key.
	 * @param string      $stripe_status Stripe status/failure.
	 * @return string
	 */
	private static function process_audit_message( $prefix, $refund, $payment, $job, $bid, $dispute, $stripe_refund_id, $old_status, $new_status, $idempotency_key, $stripe_status ) {
		$payout_id = self::latest_payout_id_for_job( (int) $job->id );
		$context = array(
			'actor_role'              => CBM_Permissions::can_access_admin() ? 'admin' : 'system',
			'refund_id'               => (int) $refund->id,
			'dispute_id'              => $dispute ? (int) $dispute->id : (int) $refund->dispute_id,
			'job_id'                  => (int) $job->id,
			'payment_id'              => (int) $payment->id,
			'payout_id'               => $payout_id,
			'customer_id'             => (int) $job->customer_id,
			'courier_id'              => $bid ? (int) $bid->courier_id : (int) $refund->courier_id,
			'stripe_refund_id'        => sanitize_text_field( $stripe_refund_id ),
			'stripe_payment_intent_id'=> sanitize_text_field( (string) $payment->stripe_payment_intent_id ),
			'stripe_charge_id'        => sanitize_text_field( (string) $payment->stripe_charge_id ),
			'amount_pence'            => (int) $refund->amount_pence,
			'currency'                => 'gbp',
			'old_refund_status'       => sanitize_key( $old_status ),
			'new_refund_status'       => sanitize_key( $new_status ),
			'payout_blocked_reason'   => in_array( sanitize_key( $new_status ), array( self::STATUS_REFUND_PROCESSED_MANUAL, self::STATUS_REFUND_FAILED, self::STATUS_REFUND_REVIEW ), true ) ? sanitize_key( $new_status ) : '',
			'idempotency_key'         => sanitize_text_field( $idempotency_key ),
			'stripe_status'           => sanitize_text_field( $stripe_status ),
			'timestamp'               => current_time( 'mysql' ),
			'user_agent'              => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
		);
		return $prefix . ' Context: ' . wp_json_encode( $context );
	}

	/**
	 * Latest payout ID for job.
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
}
