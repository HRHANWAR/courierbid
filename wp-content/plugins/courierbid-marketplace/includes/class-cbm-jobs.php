<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job service.
 *
 * @since 0.1.0
 */
class CBM_Jobs {
	/**
	 * Get a job row.
	 *
	 * @param int $job_id Job ID.
	 * @return object|null
	 */
	public static function get( $job_id ) {
		global $wpdb;

		$job_id = absint( $job_id );
		if ( $job_id <= 0 ) {
			return null;
		}

		$table = $wpdb->prefix . 'cbm_jobs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				$job_id
			)
		);
	}

	/**
	 * List jobs visible to current user.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,object>
	 */
	public static function list( $args = array() ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_jobs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array();
		}

		$status = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : '';
		$page = max( 1, absint( $args['page'] ?? 1 ) );
		$per_page = min( 50, max( 1, absint( $args['per_page'] ?? 12 ) ) );
		$offset = ( $page - 1 ) * $per_page;

		$where = array( '1=1' );
		$params = array();

		if ( $status && in_array( $status, CBM_State_Machine::job_statuses(), true ) ) {
			$where[] = 'status = %s';
			$params[] = $status;
		}

		if ( ! CBM_Permissions::can_access_admin() ) {
			$where[] = 'customer_id = %d';
			$params[] = get_current_user_id();
		}

		$params[] = $per_page;
		$params[] = $offset;

		$sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY created_at DESC LIMIT %d OFFSET %d'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked and where clauses fixed.
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Create a job.
	 *
	 * @param array<string,mixed> $data Job data.
	 * @return int|WP_Error
	 */
	public static function create( $data ) {
		global $wpdb;

		if ( ! CBM_Permissions::can_access_customer_portal() && ! CBM_Permissions::can_access_admin() ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot create jobs.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$validation = self::validate_job_payload( $data, true );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$table = $wpdb->prefix . 'cbm_jobs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return new WP_Error( 'cbm_missing_table', __( 'Jobs table is not ready.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$status = ! empty( $data['submit'] ) ? CBM_State_Machine::JOB_PUBLISHED : CBM_State_Machine::JOB_DRAFT;
		$duration = max( 15, min( 60, absint( $data['bidding_duration_minutes'] ?? CBM_Settings::get( 'bidding_window_minutes', 30 ) ) ) );
		$bidding_closes_at = CBM_State_Machine::JOB_PUBLISHED === $status ? gmdate( 'Y-m-d H:i:s', time() + ( $duration * MINUTE_IN_SECONDS ) ) : null;

		$inserted = $wpdb->insert(
			$table,
			array(
				'customer_id'        => get_current_user_id(),
				'job_type'           => sanitize_key( $data['job_type'] ?? 'standard' ),
				'pickup_address'     => CBM_Helpers::sanitize_string( $data['pickup_address'] ),
				'delivery_address'   => CBM_Helpers::sanitize_string( $data['delivery_address'] ),
				'pickup_lat'         => self::nullable_decimal( $data['pickup_lat'] ?? null ),
				'pickup_lng'         => self::nullable_decimal( $data['pickup_lng'] ?? null ),
				'delivery_lat'       => self::nullable_decimal( $data['delivery_lat'] ?? null ),
				'delivery_lng'       => self::nullable_decimal( $data['delivery_lng'] ?? null ),
				'budget_min'         => self::nullable_money( $data['budget_min'] ?? null ),
				'budget_max'         => self::nullable_money( $data['budget_max'] ?? null ),
				'currency'           => sanitize_text_field( $data['currency'] ?? 'GBP' ),
				'pickup_window_start'=> self::nullable_datetime( $data['pickup_window_start'] ?? null ),
				'pickup_window_end'  => self::nullable_datetime( $data['pickup_window_end'] ?? null ),
				'delivery_deadline'  => self::nullable_datetime( $data['delivery_deadline'] ?? null ),
				'bidding_closes_at'  => $bidding_closes_at,
				'status'             => $status,
				'created_at'         => current_time( 'mysql' ),
				'updated_at'         => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%f', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'cbm_create_failed', __( 'Could not create job.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$job_id = (int) $wpdb->insert_id;
		self::maybe_create_item( $job_id, $data );

		CBM_Audit_Log::log( 'job_created', 'job', $job_id, 'Customer created a delivery job.', get_current_user_id() );

		return $job_id;
	}

	/**
	 * Update a draft/open job.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Job data.
	 * @return bool|WP_Error
	 */
	public static function update( $job_id, $data ) {
		global $wpdb;

		$job = self::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( ! CBM_Permissions::can_manage_customer_job( $job ) && ! CBM_Permissions::can_access_admin() ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot update this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( ! in_array( $job->status, array( CBM_State_Machine::JOB_DRAFT, CBM_State_Machine::JOB_OPEN ), true ) ) {
			return new WP_Error( 'cbm_invalid_state', __( 'This job can no longer be edited.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$validation = self::validate_job_payload( $data, false );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$table = $wpdb->prefix . 'cbm_jobs';
		$fields = array( 'updated_at' => current_time( 'mysql' ) );

		foreach ( array( 'job_type', 'pickup_address', 'delivery_address', 'currency' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$fields[ $key ] = 'job_type' === $key ? sanitize_key( $data[ $key ] ) : CBM_Helpers::sanitize_string( $data[ $key ] );
			}
		}

		$updated = $wpdb->update( $table, $fields, array( 'id' => absint( $job_id ) ) );
		if ( false === $updated ) {
			return new WP_Error( 'cbm_update_failed', __( 'Could not update job.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		CBM_Audit_Log::log( 'job_updated', 'job', absint( $job_id ), 'Customer updated a delivery job.', get_current_user_id() );
		return true;
	}

	/**
	 * Cancel a job non-destructively.
	 *
	 * @param int $job_id Job ID.
	 * @return bool|WP_Error
	 */
	public static function cancel( $job_id ) {
		global $wpdb;

		$job = self::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( ! CBM_Permissions::can_manage_customer_job( $job ) && ! CBM_Permissions::can_access_admin() ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot cancel this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( in_array( $job->status, array( CBM_State_Machine::JOB_COMPLETED, CBM_State_Machine::JOB_REFUNDED ), true ) ) {
			return new WP_Error( 'cbm_invalid_state', __( 'This job cannot be cancelled.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$table = $wpdb->prefix . 'cbm_jobs';
		$wpdb->update(
			$table,
			array(
				'status'       => CBM_State_Machine::JOB_CANCELLED,
				'cancelled_at' => current_time( 'mysql' ),
				'updated_at'   => current_time( 'mysql' ),
			),
			array( 'id' => absint( $job_id ) ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		CBM_Audit_Log::log( 'job_cancelled', 'job', absint( $job_id ), 'Delivery job cancelled.', get_current_user_id() );
		return true;
	}

	/**
	 * Accept a bid and move the job into awaiting payment.
	 *
	 * @param int $job_id Job ID.
	 * @param int $bid_id Bid ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function accept_bid( $job_id, $bid_id ) {
		global $wpdb;

		$job = self::get( $job_id );
		$bid = CBM_Bids::get( $bid_id );

		if ( ! $job || ! $bid || (int) $bid->job_id !== absint( $job_id ) ) {
			return new WP_Error( 'cbm_not_found', __( 'Job or bid not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( ! CBM_Permissions::can_manage_customer_job( $job ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot accept bids for this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( ! CBM_Bids::can_be_accepted_for_job( $bid, $job ) ) {
			return new WP_Error( 'cbm_invalid_state', __( 'This bid cannot be accepted.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( self::job_has_accepted_bid( (int) $job->id ) ) {
			return new WP_Error( 'cbm_bid_already_accepted', __( 'This job already has an accepted bid.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$snapshot = CBM_Money::calculate_fee_snapshot( (int) ( $bid->bid_amount_pence ?: CBM_Money::to_pence( $bid->bid_amount ) ) );
		$jobs_table = $wpdb->prefix . 'cbm_jobs';
		$bids_table = $wpdb->prefix . 'cbm_bids';
		$payments_table = $wpdb->prefix . 'cbm_payments';
		$old_status = sanitize_key( (string) $job->status );
		$new_status = CBM_State_Machine::JOB_AWAITING_PAYMENT;
		$now        = current_time( 'mysql' );
		$rejected_bid_ids = self::pending_bid_ids_for_job( (int) $job->id, (int) $bid->id );
		$ready_statuses   = CBM_State_Machine::bid_accept_ready_job_statuses();
		$status_placeholders = implode( ',', array_fill( 0, count( $ready_statuses ), '%s' ) );

		$wpdb->query( 'START TRANSACTION' );

		$job_updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$jobs_table}
				SET status = %s,
					accepted_bid_id = %d,
					accepted_bid_amount_pence = %d,
					platform_fee_pence = %d,
					courier_payout_pence = %d,
					commission_rate_applied = %f,
					updated_at = %s
				WHERE id = %d
					AND customer_id = %d
					AND accepted_bid_id IS NULL
					AND status IN ({$status_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked and placeholders fixed.
				array_merge(
					array(
						$new_status,
						(int) $bid->id,
						(int) $snapshot['gross_pence'],
						(int) $snapshot['platform_fee_pence'],
						(int) $snapshot['courier_payout_pence'],
						(float) $snapshot['commission_rate'],
						$now,
						(int) $job->id,
						(int) $job->customer_id,
					),
					$ready_statuses
				)
			)
		);

		if ( 1 !== (int) $job_updated ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cbm_bid_already_accepted', __( 'This job already has an accepted bid or is no longer accepting bids.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$bid_updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$bids_table} SET status = %s, updated_at = %s WHERE id = %d AND job_id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				CBM_State_Machine::BID_ACCEPTED,
				$now,
				(int) $bid->id,
				(int) $job->id,
				CBM_State_Machine::BID_PENDING
			)
		);

		if ( 1 !== (int) $bid_updated ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cbm_invalid_state', __( 'This bid is no longer available to accept.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$wpdb->update(
			$bids_table,
			array( 'status' => CBM_State_Machine::BID_REJECTED, 'updated_at' => $now ),
			array( 'job_id' => (int) $job->id, 'status' => CBM_State_Machine::BID_PENDING ),
			array( '%s', '%s' ),
			array( '%d', '%s' )
		);

		if ( CBM_Database::table_exists( $payments_table ) ) {
			$payment_inserted = $wpdb->insert(
				$payments_table,
				array(
					'job_id'                => (int) $job->id,
					'customer_id'           => (int) $job->customer_id,
					'courier_id'            => (int) $bid->courier_id,
					'bid_id'                => (int) $bid->id,
					'amount'                => CBM_Money::from_pence( $snapshot['gross_pence'] ),
					'amount_pence'          => $snapshot['gross_pence'],
					'platform_fee'          => CBM_Money::from_pence( $snapshot['platform_fee_pence'] ),
					'platform_fee_pence'    => $snapshot['platform_fee_pence'],
					'courier_payout_amount' => CBM_Money::from_pence( $snapshot['courier_payout_pence'] ),
					'courier_payout_pence'  => $snapshot['courier_payout_pence'],
					'currency'              => sanitize_text_field( $bid->currency ),
					'status'                => 'requires_payment',
					'created_at'            => $now,
					'updated_at'            => $now,
				)
			);

			if ( false === $payment_inserted ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'cbm_payment_placeholder_failed', __( 'Could not create the payment-required record for this accepted bid.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
			}
		}

		$accepted_count = self::accepted_bid_count_for_job( (int) $job->id );
		if ( 1 !== $accepted_count ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cbm_acceptance_conflict', __( 'Bid acceptance could not be completed safely.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$wpdb->query( 'COMMIT' );

		$context = array(
			'actor_role'          => 'customer',
			'job_id'              => (int) $job->id,
			'accepted_bid_id'     => (int) $bid->id,
			'accepted_courier_id' => (int) $bid->courier_id,
			'old_job_status'      => $old_status,
			'new_job_status'      => $new_status,
			'rejected_bid_ids'    => $rejected_bid_ids,
			'payment_state'       => 'requires_payment',
			'context'             => 'customer accepted courier bid; payment required before courier can start',
		);
		CBM_Audit_Log::log( 'bid_accepted', 'job', (int) $job->id, 'Customer accepted a courier bid; job is awaiting payment. Context: ' . wp_json_encode( $context ), get_current_user_id() );

		return array(
			'job_id'           => (int) $job->id,
			'job_status'       => $new_status,
			'accepted_bid_id'  => (int) $bid->id,
			'payment_required' => true,
			'message'          => __( 'Bid accepted. Payment is required before the courier can start.', 'courierbid-marketplace' ),
		);
	}

	/**
	 * Convert job row for REST output.
	 *
	 * @param object $job Job row.
	 * @return array<string,mixed>
	 */
	public static function prepare_for_response( $job ) {
		$response = array(
			'id'                      => (int) $job->id,
			'customer_id'             => (int) $job->customer_id,
			'job_type'                => sanitize_text_field( $job->job_type ),
			'pickup_address'          => sanitize_text_field( $job->pickup_address ),
			'delivery_address'        => sanitize_text_field( $job->delivery_address ),
			'currency'                => sanitize_text_field( $job->currency ),
			'status'                  => sanitize_key( $job->status ),
			'bidding_closes_at'       => $job->bidding_closes_at ?? null,
			'accepted_bid_id'         => isset( $job->accepted_bid_id ) ? (int) $job->accepted_bid_id : null,
			'dispute_window_closes_at'=> $job->dispute_window_closes_at ?? null,
			'created_at'              => $job->created_at,
			'updated_at'              => $job->updated_at,
		);

		if ( class_exists( 'CBM_Payments' ) ) {
			$response = array_merge( $response, CBM_Payments::checkout_status_for_job( $job ) );
		}
		if ( class_exists( 'CBM_Delivery' ) ) {
			$response = array_merge( $response, CBM_Delivery::get_delivery_status_for_job( $job ) );
			$response = array_merge( $response, CBM_Delivery::get_completion_status_for_job( $job ) );
		}
		if ( class_exists( 'CBM_Refunds' ) ) {
			$response['refund_status'] = CBM_Refunds::refund_status_for_job( (int) $job->id );
		}

		return $response;
	}

	/**
	 * Check whether a job already has an accepted bid.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	private static function job_has_accepted_bid( $job_id ) {
		return self::accepted_bid_count_for_job( $job_id ) > 0;
	}

	/**
	 * Count accepted bids for a job.
	 *
	 * @param int $job_id Job ID.
	 * @return int
	 */
	private static function accepted_bid_count_for_job( $job_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_bids';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return 0;
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE job_id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id ),
				CBM_State_Machine::BID_ACCEPTED
			)
		);
	}

	/**
	 * Capture pending bid IDs that will be rejected when one bid is accepted.
	 *
	 * @param int $job_id Job ID.
	 * @param int $accepted_bid_id Accepted bid ID to exclude.
	 * @return array<int,int>
	 */
	private static function pending_bid_ids_for_job( $job_id, $accepted_bid_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_bids';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array();
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE job_id = %d AND id <> %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id ),
				absint( $accepted_bid_id ),
				CBM_State_Machine::BID_PENDING
			)
		);

		return array_map( 'absint', $ids );
	}

	/**
	 * Validate required job payload.
	 *
	 * @param array<string,mixed> $data Payload.
	 * @param bool                $require_required Require fields.
	 * @return true|WP_Error
	 */
	private static function validate_job_payload( $data, $require_required ) {
		foreach ( array( 'pickup_address', 'delivery_address' ) as $field ) {
			if ( $require_required && empty( $data[ $field ] ) ) {
				return new WP_Error( 'cbm_missing_field', sprintf( '%s is required.', $field ), array( 'status' => 400 ) );
			}
		}

		return true;
	}

	/**
	 * Create item details if supplied.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Payload.
	 * @return void
	 */
	private static function maybe_create_item( $job_id, $data ) {
		global $wpdb;

		if ( empty( $data['item_description'] ) && empty( $data['description'] ) ) {
			return;
		}

		$table = $wpdb->prefix . 'cbm_job_items';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return;
		}

		$wpdb->insert(
			$table,
			array(
				'job_id'      => absint( $job_id ),
				'item_type'   => sanitize_key( $data['item_type'] ?? 'parcel' ),
				'description' => CBM_Helpers::sanitize_string( $data['item_description'] ?? $data['description'] ),
				'quantity'    => max( 1, absint( $data['quantity'] ?? 1 ) ),
				'weight'      => self::nullable_money( $data['weight'] ?? null ),
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%f', '%s' )
		);
	}

	private static function nullable_decimal( $value ) {
		return null === $value || '' === $value ? null : (float) $value;
	}

	private static function nullable_money( $value ) {
		return null === $value || '' === $value ? null : (float) $value;
	}

	private static function nullable_datetime( $value ) {
		return empty( $value ) ? null : gmdate( 'Y-m-d H:i:s', strtotime( (string) $value ) );
	}
}

