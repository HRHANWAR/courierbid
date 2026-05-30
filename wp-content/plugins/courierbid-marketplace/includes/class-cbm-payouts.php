<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payout readiness and disabled release gate service.
 *
 * This stage prepares payout checks only. It does not call Stripe transfers.
 *
 * @since 0.1.0
 */
class CBM_Payouts {
	/**
	 * Get payout readiness for a job.
	 *
	 * @param int  $job_id Job ID.
	 * @param bool $audit Whether to audit the readiness check.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function get_payout_readiness_for_job( $job_id, $audit = false ) {
		$context = self::base_context_for_job( $job_id );
		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$job     = $context['job'];
		$bid     = $context['bid'];
		$payment = $context['payment'];
		$payout  = $context['payout'];
		$profile = CBM_Couriers::get_profile( (int) $bid->courier_id );
		$snapshot = self::payout_snapshot( $job, $bid, $payment );

		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}

		$payment_confirmed       = $payment && self::is_confirmed_payment_status( $payment->status );
		$job_delivered           = in_array( sanitize_key( (string) $job->status ), array( CBM_State_Machine::JOB_DELIVERED, CBM_State_Machine::JOB_COMPLETED ), true );
		$completion_approved     = CBM_State_Machine::JOB_COMPLETED === sanitize_key( (string) $job->status );
		$proof_uploaded          = self::delivery_proof_exists( (int) $job->id );
		$active_dispute          = CBM_Disputes::payout_blocked_by_dispute( (int) $job->id, (bool) $audit );
		$refund_blocks_payout    = class_exists( 'CBM_Refunds' ) && CBM_Refunds::payout_blocked_by_refund( (int) $job->id );
		$refund_status           = class_exists( 'CBM_Refunds' ) ? CBM_Refunds::refund_status_for_job( (int) $job->id ) : array( 'refund_status' => 'none' );
		$courier_assigned        = (int) $bid->courier_id > 0;
		$connect                 = self::get_courier_payout_status( (int) $bid->courier_id, false );
		$payout_already_released = $payout && in_array( sanitize_key( (string) $payout->status ), array( 'processing', 'paid', 'released' ), true );

		$blocked = array();
		if ( ! $payment_confirmed ) {
			$blocked[] = 'payment_not_confirmed';
		}
		if ( ! $job_delivered ) {
			$blocked[] = 'job_not_delivered';
		}
		if ( ! $proof_uploaded ) {
			$blocked[] = 'delivery_proof_missing';
		}
		if ( ! $completion_approved ) {
			$blocked[] = 'completion_approval_missing';
		}
		if ( $active_dispute ) {
			$blocked[] = 'active_dispute';
		}
		if ( $refund_blocks_payout ) {
			$blocked[] = 'refund_required';
		}
		if ( ! $courier_assigned ) {
			$blocked[] = 'courier_not_assigned';
		}
		if ( empty( $connect['courier_connect_ready'] ) ) {
			$blocked[] = 'stripe_connect_not_ready';
		}
		if ( $payout_already_released ) {
			$blocked[] = 'payout_already_released';
		}

		// Stage 4 intentionally prepares gates but leaves real transfer release disabled.
		$blocked[] = 'payout_release_disabled_stage4';

		$readiness = array(
			'job_id'                       => (int) $job->id,
			'bid_id'                       => (int) $bid->id,
			'customer_id'                  => (int) $job->customer_id,
			'courier_id'                   => (int) $bid->courier_id,
			'payment_id'                   => $payment ? (int) $payment->id : null,
			'payout_id'                    => $payout ? (int) $payout->id : null,
			'payment_confirmed'            => (bool) $payment_confirmed,
			'job_delivered'                => (bool) $job_delivered,
			'proof_of_delivery_uploaded'   => (bool) $proof_uploaded,
			'completion_approved'          => (bool) $completion_approved,
			'active_dispute'               => (bool) $active_dispute,
			'refund_blocks_payout'         => (bool) $refund_blocks_payout,
			'refund_status'                => $refund_status,
			'courier_assigned'             => (bool) $courier_assigned,
			'courier_connect_ready'        => (bool) $connect['courier_connect_ready'],
			'payout_row_exists'            => (bool) $payout,
			'payout_already_released'      => (bool) $payout_already_released,
			'payout_blocked_reason'        => implode( ',', array_unique( $blocked ) ),
			'blocked_reasons'              => array_values( array_unique( $blocked ) ),
			'can_release_payout'           => false,
			'release_enabled'              => false,
			'amount_pence'                 => (int) $snapshot['courier_payout_pence'],
			'amount_display'               => 'GBP ' . CBM_Money::from_pence( $snapshot['courier_payout_pence'] ),
			'currency'                     => 'gbp',
			'stripe_connect'               => $connect,
		);

		if ( $audit ) {
			CBM_Audit_Log::log( 'payout_readiness_checked', 'job', (int) $job->id, self::audit_message( 'Payout readiness checked.', $readiness, null, null ), get_current_user_id() );
		}

		return $readiness;
	}

	/**
	 * Check whether payout can be released.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	public static function can_release_payout( $job_id ) {
		$readiness = self::get_payout_readiness_for_job( $job_id );
		return ! is_wp_error( $readiness ) && ! empty( $readiness['can_release_payout'] );
	}

	/**
	 * Safe courier payout/Connect status.
	 *
	 * @param int  $courier_id Courier user ID.
	 * @param bool $audit Whether to audit.
	 * @return array<string,mixed>
	 */
	public static function get_courier_payout_status( $courier_id, $audit = true ) {
		$profile = CBM_Couriers::get_profile( $courier_id );
		$account_id = $profile && ! empty( $profile->stripe_account_id ) ? sanitize_text_field( $profile->stripe_account_id ) : '';
		$ready = $profile
			&& '' !== $account_id
			&& 0 === strpos( $account_id, 'acct_' )
			&& ! empty( $profile->stripe_onboarding_complete )
			&& ! empty( $profile->stripe_charges_enabled )
			&& ! empty( $profile->stripe_payouts_enabled );

		$status = array(
			'courier_id'                   => absint( $courier_id ),
			'stripe_account_present'       => '' !== $account_id,
			'stripe_account_safe_label'    => '' === $account_id ? '' : substr( $account_id, 0, 8 ) . '...',
			'stripe_onboarding_complete'   => $profile ? (bool) $profile->stripe_onboarding_complete : false,
			'stripe_charges_enabled'       => $profile ? (bool) $profile->stripe_charges_enabled : false,
			'stripe_payouts_enabled'       => $profile ? (bool) $profile->stripe_payouts_enabled : false,
			'courier_connect_ready'        => (bool) $ready,
			'connect_blocked_reason'       => $ready ? '' : 'stripe_connect_not_ready',
			'onboarding_link_available'    => false,
			'onboarding_status'            => $ready ? 'ready' : 'not_ready',
		);

		if ( $audit ) {
			CBM_Audit_Log::log( 'stripe_connect_status_checked', 'courier', absint( $courier_id ), 'Stripe Connect status checked. Context: ' . wp_json_encode( $status ), get_current_user_id() );
		}

		return $status;
	}

	/**
	 * List payout readiness rows for finance/admin review.
	 *
	 * @param int $limit Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public static function admin_payout_readiness_list( $limit = 25 ) {
		global $wpdb;

		if ( ! CBM_Permissions::can_admin( 'cbm_manage_payouts' ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot view payout readiness.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$table = $wpdb->prefix . 'cbm_jobs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array();
		}

		$statuses = array( CBM_State_Machine::JOB_DELIVERED, CBM_State_Machine::JOB_COMPLETED, CBM_State_Machine::JOB_DISPUTED );
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$params = array_merge( $statuses, array( min( 50, max( 1, absint( $limit ) ) ) ) );

		$jobs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status IN ({$placeholders}) AND accepted_bid_id IS NOT NULL ORDER BY updated_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked and placeholders fixed.
				$params
			)
		);

		$rows = array();
		foreach ( $jobs as $job ) {
			$readiness = self::get_payout_readiness_for_job( (int) $job->id );
			if ( ! is_wp_error( $readiness ) ) {
				$rows[] = self::safe_readiness_row( $readiness );
			}
		}

		return $rows;
	}

	/**
	 * List current courier payout statuses.
	 *
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function courier_payouts_for_current_user() {
		global $wpdb;

		if ( ! CBM_Permissions::can_access_courier_portal() ) {
			return new WP_Error( 'cbm_forbidden', __( 'Courier access is required.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$jobs_table = $wpdb->prefix . 'cbm_jobs';
		$bids_table = $wpdb->prefix . 'cbm_bids';
		if ( ! CBM_Database::table_exists( $jobs_table ) || ! CBM_Database::table_exists( $bids_table ) ) {
			return array();
		}

		$jobs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT j.id FROM {$jobs_table} j INNER JOIN {$bids_table} b ON j.accepted_bid_id = b.id WHERE b.courier_id = %d AND j.status IN (%s,%s,%s) ORDER BY j.updated_at DESC LIMIT 25", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names checked.
				get_current_user_id(),
				CBM_State_Machine::JOB_DELIVERED,
				CBM_State_Machine::JOB_COMPLETED,
				CBM_State_Machine::JOB_DISPUTED
			)
		);

		$rows = array();
		foreach ( $jobs as $job ) {
			$readiness = self::get_payout_readiness_for_job( (int) $job->id );
			if ( ! is_wp_error( $readiness ) ) {
				$rows[] = self::safe_readiness_row( $readiness );
			}
		}

		if ( empty( $rows ) ) {
			$rows[] = array(
				'public_id'              => 'Stripe Connect',
				'status'                 => self::get_courier_payout_status( get_current_user_id(), false )['onboarding_status'],
				'amount_display'         => 'GBP 0.00',
				'payout_blocked_reason'  => 'no_delivered_jobs_ready',
				'can_release_payout'     => false,
				'stripe_connect'         => self::get_courier_payout_status( get_current_user_id(), false ),
			);
		}

		return $rows;
	}

	/**
	 * Admin-only disabled release gate.
	 *
	 * @param int $job_id Job ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function release_payout_gate( $job_id ) {
		if ( ! CBM_Permissions::can_admin( 'cbm_manage_payouts' ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot release payouts.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$readiness = self::get_payout_readiness_for_job( $job_id, true );
		if ( is_wp_error( $readiness ) ) {
			return $readiness;
		}

		$payout = self::ensure_payout_snapshot_row( $readiness );
		if ( is_wp_error( $payout ) ) {
			return $payout;
		}

		$readiness['payout_id'] = (int) $payout->id;
		$readiness['payout_row_exists'] = true;

		CBM_Audit_Log::log( 'payout_release_requested', 'payout', (int) $payout->id, self::audit_message( 'Payout release requested.', $readiness, $payout, null ), get_current_user_id() );
		CBM_Audit_Log::log( 'payout_blocked', 'payout', (int) $payout->id, self::audit_message( 'Payout release blocked; Stripe transfer remains disabled.', $readiness, $payout, 'blocked' ), get_current_user_id() );

		return array(
			'release_attempted' => false,
			'release_enabled'   => false,
			'message'           => __( 'Payout release remains disabled until completion approval, Stripe Connect release logic, idempotency, and production-safe transfer handling are implemented.', 'courierbid-marketplace' ),
			'readiness'         => self::safe_readiness_row( $readiness ),
		);
	}

	/**
	 * Build server-side payout snapshot.
	 *
	 * @param object      $job Job row.
	 * @param object      $bid Bid row.
	 * @param object|null $payment Payment row.
	 * @return array<string,int|string>|WP_Error
	 */
	private static function payout_snapshot( $job, $bid, $payment ) {
		$payout_pence = $payment && isset( $payment->courier_payout_pence ) && (int) $payment->courier_payout_pence > 0
			? (int) $payment->courier_payout_pence
			: ( isset( $job->courier_payout_pence ) && (int) $job->courier_payout_pence > 0 ? (int) $job->courier_payout_pence : 0 );

		if ( $payout_pence <= 0 ) {
			$bid_amount_pence = isset( $bid->bid_amount_pence ) && (int) $bid->bid_amount_pence > 0 ? (int) $bid->bid_amount_pence : CBM_Money::to_pence( $bid->bid_amount ?? 0 );
			$snapshot = CBM_Money::calculate_fee_snapshot( $bid_amount_pence );
			$payout_pence = (int) $snapshot['courier_payout_pence'];
		}

		if ( $payout_pence < 50 ) {
			return new WP_Error( 'cbm_invalid_payout_amount', __( 'Payout amount is too low.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		return array(
			'courier_payout_pence' => $payout_pence,
			'currency'             => 'gbp',
		);
	}

	/**
	 * Build core objects for a job.
	 *
	 * @param int $job_id Job ID.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function base_context_for_job( $job_id ) {
		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$bid = CBM_Bids::get( (int) ( $job->accepted_bid_id ?? 0 ) );
		if ( ! $bid || (int) $bid->job_id !== (int) $job->id ) {
			return new WP_Error( 'cbm_invalid_accepted_bid', __( 'Accepted bid is required for payout readiness.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		return array(
			'job'     => $job,
			'bid'     => $bid,
			'payment' => self::get_latest_payment_for_job_bid( (int) $job->id, (int) $bid->id ),
			'payout'  => self::get_latest_payout_for_job( (int) $job->id ),
		);
	}

	/**
	 * Get latest payment.
	 *
	 * @param int $job_id Job ID.
	 * @param int $bid_id Bid ID.
	 * @return object|null
	 */
	private static function get_latest_payment_for_job_bid( $job_id, $bid_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE job_id = %d AND bid_id = %d ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id ),
				absint( $bid_id )
			)
		);
	}

	/**
	 * Get latest payout.
	 *
	 * @param int $job_id Job ID.
	 * @return object|null
	 */
	private static function get_latest_payout_for_job( $job_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_payouts';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE job_id = %d ORDER BY id DESC LIMIT 1", absint( $job_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
	}

	/**
	 * Check delivery proof exists.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	private static function delivery_proof_exists( $job_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_proofs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return false;
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE job_id = %d AND proof_type = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id ),
				'delivery'
			)
		) > 0;
	}

	/**
	 * Confirm safe payment statuses.
	 *
	 * @param string $status Payment status.
	 * @return bool
	 */
	private static function is_confirmed_payment_status( $status ) {
		return in_array( sanitize_key( (string) $status ), array( 'authorized', 'requires_capture', 'captured', 'paid', 'succeeded' ), true );
	}

	/**
	 * Create/update a blocked payout snapshot row.
	 *
	 * @param array<string,mixed> $readiness Readiness.
	 * @return object|WP_Error
	 */
	private static function ensure_payout_snapshot_row( $readiness ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_payouts';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return new WP_Error( 'cbm_missing_table', __( 'Payouts table is not ready.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$payout = self::get_latest_payout_for_job( (int) $readiness['job_id'] );
		$data = array(
			'job_id'                       => (int) $readiness['job_id'],
			'courier_id'                   => (int) $readiness['courier_id'],
			'payment_id'                   => (int) $readiness['payment_id'],
			'stripe_connected_account_id'  => '',
			'amount'                       => CBM_Money::from_pence( $readiness['amount_pence'] ),
			'amount_pence'                 => (int) $readiness['amount_pence'],
			'currency'                     => 'GBP',
			'status'                       => 'blocked',
			'failure_reason'               => sanitize_text_field( $readiness['payout_blocked_reason'] ),
			'updated_at'                   => current_time( 'mysql' ),
		);

		if ( ! empty( $readiness['stripe_connect']['stripe_account_safe_label'] ) && ! empty( $readiness['stripe_connect']['stripe_account_present'] ) ) {
			$data['stripe_connected_account_id'] = sanitize_text_field( $readiness['stripe_connect']['stripe_account_safe_label'] );
		}

		if ( $payout ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $payout->id ) );
			return self::get_latest_payout_for_job( (int) $readiness['job_id'] );
		}

		$data['created_at'] = current_time( 'mysql' );
		$inserted = $wpdb->insert( $table, $data );
		if ( false === $inserted ) {
			return new WP_Error( 'cbm_payout_row_failed', __( 'Could not create payout readiness row.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		return self::get_latest_payout_for_job( (int) $readiness['job_id'] );
	}

	/**
	 * Safe row for REST/UI.
	 *
	 * @param array<string,mixed> $readiness Readiness.
	 * @return array<string,mixed>
	 */
	private static function safe_readiness_row( $readiness ) {
		return array(
			'id'                          => (int) $readiness['job_id'],
			'public_id'                   => 'Job ' . (int) $readiness['job_id'],
			'status'                      => empty( $readiness['payout_blocked_reason'] ) ? 'ready' : 'blocked',
			'job_id'                      => (int) $readiness['job_id'],
			'bid_id'                      => (int) $readiness['bid_id'],
			'courier_id'                  => (int) $readiness['courier_id'],
			'payment_status'              => $readiness['payment_confirmed'] ? 'confirmed' : 'not_confirmed',
			'delivery_status'             => $readiness['job_delivered'] ? 'delivered' : 'not_delivered',
			'proof_status'                => $readiness['proof_of_delivery_uploaded'] ? 'delivery_proof_uploaded' : 'delivery_proof_missing',
			'completion_status'           => $readiness['completion_approved'] ? 'approved' : 'approval_required',
			'dispute_status'              => $readiness['active_dispute'] ? 'blocked' : 'clear',
			'stripe_connect_status'       => $readiness['courier_connect_ready'] ? 'ready' : 'not_ready',
			'amount_display'              => sanitize_text_field( $readiness['amount_display'] ),
			'amount_pence'                => (int) $readiness['amount_pence'],
			'currency'                    => 'gbp',
			'payout_blocked_reason'       => sanitize_text_field( $readiness['payout_blocked_reason'] ),
			'blocked_reasons'             => array_map( 'sanitize_text_field', $readiness['blocked_reasons'] ),
			'refund_status'               => $readiness['refund_status'] ?? array( 'refund_status' => 'none' ),
			'can_release_payout'          => false,
			'release_enabled'             => false,
			'stripe_connect'              => $readiness['stripe_connect'],
		);
	}

	/**
	 * Build payout audit message.
	 *
	 * @param string            $prefix Prefix.
	 * @param array<string,mixed> $readiness Readiness.
	 * @param object|null       $payout Payout row.
	 * @param string|null       $new_status New status.
	 * @return string
	 */
	private static function audit_message( $prefix, $readiness, $payout = null, $new_status = null ) {
		$context = array(
			'actor_role'            => CBM_Permissions::can_access_admin() ? 'admin' : 'system',
			'job_id'                => (int) $readiness['job_id'],
			'bid_id'                => (int) $readiness['bid_id'],
			'customer_id'           => (int) $readiness['customer_id'],
			'courier_id'            => (int) $readiness['courier_id'],
			'payment_id'            => (int) $readiness['payment_id'],
			'payout_id'             => $payout ? (int) $payout->id : (int) ( $readiness['payout_id'] ?? 0 ),
			'amount_pence'          => (int) $readiness['amount_pence'],
			'currency'              => 'gbp',
			'blocked_reason'        => sanitize_text_field( $readiness['payout_blocked_reason'] ),
			'old_payout_status'     => $payout ? sanitize_key( (string) $payout->status ) : '',
			'new_payout_status'     => $new_status ? sanitize_key( $new_status ) : '',
			'timestamp'             => current_time( 'mysql' ),
			'user_agent'            => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'stripe_transfer_id'    => '',
			'transfer_attempted'    => false,
		);

		return $prefix . ' Context: ' . wp_json_encode( $context );
	}
}
