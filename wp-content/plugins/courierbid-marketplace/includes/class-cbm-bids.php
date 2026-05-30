<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bid service.
 *
 * @since 0.1.0
 */
class CBM_Bids {
	/**
	 * Get bid.
	 *
	 * @param int $bid_id Bid ID.
	 * @return object|null
	 */
	public static function get( $bid_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_bids';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $bid_id )
			)
		);
	}

	/**
	 * List bids for a job.
	 *
	 * @param int $job_id Job ID.
	 * @return array<int,object>|WP_Error
	 */
	public static function list_for_job( $job_id ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( ! CBM_Permissions::can_read_job( $job ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot view bids for this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$table = $wpdb->prefix . 'cbm_bids';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array();
		}

		if ( ! CBM_Permissions::can_manage_customer_job( $job ) && ! CBM_Permissions::can_access_admin() && (int) ( $job->accepted_bid_id ?? 0 ) > 0 ) {
			$accepted_bid = self::get( (int) $job->accepted_bid_id );
			if ( $accepted_bid && (int) $accepted_bid->courier_id === get_current_user_id() ) {
				return array( $accepted_bid );
			}
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE job_id = %d ORDER BY bid_amount ASC, created_at ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id )
			)
		);
	}

	/**
	 * Courier feed of available jobs.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,object>|WP_Error
	 */
	public static function job_feed( $args = array() ) {
		global $wpdb;

		if ( ! CBM_Permissions::courier_can_bid() ) {
			return new WP_Error( 'cbm_forbidden', __( 'Courier verification is required before bidding.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$table = $wpdb->prefix . 'cbm_jobs';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return array();
		}

		$limit = min( 50, max( 1, absint( $args['per_page'] ?? 20 ) ) );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status IN (%s,%s,%s) AND (bidding_closes_at IS NULL OR bidding_closes_at > %s) ORDER BY created_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				CBM_State_Machine::JOB_PUBLISHED,
				CBM_State_Machine::JOB_OPEN,
				CBM_State_Machine::JOB_BIDDING,
				current_time( 'mysql' ),
				$limit
			)
		);
	}

	/**
	 * Place bid.
	 *
	 * @param int                 $job_id Job ID.
	 * @param array<string,mixed> $data Bid data.
	 * @return int|WP_Error
	 */
	public static function create( $job_id, $data ) {
		global $wpdb;

		if ( ! CBM_Permissions::courier_can_bid() ) {
			return new WP_Error( 'cbm_forbidden', __( 'Courier verification is required before bidding.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( (int) $job->customer_id === get_current_user_id() ) {
			return new WP_Error( 'cbm_own_job', __( 'Couriers cannot bid on their own jobs.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( ! in_array( $job->status, CBM_State_Machine::bid_accept_ready_job_statuses(), true ) ) {
			return new WP_Error( 'cbm_invalid_state', __( 'This job is not accepting bids.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( ! empty( $job->bidding_closes_at ) && strtotime( (string) $job->bidding_closes_at ) <= current_time( 'timestamp' ) ) {
			return new WP_Error( 'cbm_bidding_closed', __( 'The bidding window has closed for this job.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$amount_pence = CBM_Money::to_pence( $data['bid_amount'] ?? 0 );
		if ( $amount_pence < 500 ) {
			return new WP_Error( 'cbm_bid_too_low', __( 'Minimum bid is GBP 5.00.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		if ( self::courier_has_active_bid( $job_id, get_current_user_id() ) ) {
			return new WP_Error( 'cbm_existing_bid', __( 'You already have an active bid on this job.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$snapshot = CBM_Money::calculate_fee_snapshot( $amount_pence );
		$table = $wpdb->prefix . 'cbm_bids';

		$inserted = $wpdb->insert(
			$table,
			array(
				'job_id'                  => absint( $job_id ),
				'courier_id'              => get_current_user_id(),
				'vehicle_id'              => absint( $data['vehicle_id'] ?? 0 ) ?: null,
				'bid_amount'              => CBM_Money::from_pence( $amount_pence ),
				'bid_amount_pence'        => $amount_pence,
				'currency'                => 'GBP',
				'pickup_eta'              => self::nullable_datetime( $data['pickup_eta'] ?? null ),
				'delivery_eta'            => self::nullable_datetime( $data['delivery_eta'] ?? null ),
				'message'                 => isset( $data['message'] ) ? sanitize_textarea_field( wp_unslash( $data['message'] ) ) : null,
				'platform_fee'            => CBM_Money::from_pence( $snapshot['platform_fee_pence'] ),
				'platform_fee_pence'      => $snapshot['platform_fee_pence'],
				'estimated_payout'        => CBM_Money::from_pence( $snapshot['courier_payout_pence'] ),
				'estimated_payout_pence'  => $snapshot['courier_payout_pence'],
				'status'                  => CBM_State_Machine::BID_PENDING,
				'created_at'              => current_time( 'mysql' ),
				'updated_at'              => current_time( 'mysql' ),
			)
		);

		if ( false === $inserted ) {
			return new WP_Error( 'cbm_bid_failed', __( 'Could not place bid.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		if ( in_array( $job->status, array( CBM_State_Machine::JOB_OPEN, CBM_State_Machine::JOB_PUBLISHED ), true ) ) {
			$wpdb->update(
				$wpdb->prefix . 'cbm_jobs',
				array( 'status' => CBM_State_Machine::JOB_BIDDING, 'updated_at' => current_time( 'mysql' ) ),
				array( 'id' => absint( $job_id ) )
			);
		}

		$bid_id = (int) $wpdb->insert_id;
		CBM_Audit_Log::log( 'bid_created', 'bid', $bid_id, 'Courier placed a bid.', get_current_user_id() );

		return $bid_id;
	}

	/**
	 * Edit pending bid.
	 *
	 * @param int                 $bid_id Bid ID.
	 * @param array<string,mixed> $data Payload.
	 * @return bool|WP_Error
	 */
	public static function update( $bid_id, $data, $job_id = 0 ) {
		global $wpdb;

		$bid = self::get( $bid_id );
		if ( ! $bid ) {
			return new WP_Error( 'cbm_not_found', __( 'Bid not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( $job_id > 0 && (int) $bid->job_id !== absint( $job_id ) ) {
			return new WP_Error( 'cbm_invalid_bid_job', __( 'Bid does not belong to this job.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( (int) $bid->courier_id !== get_current_user_id() || CBM_State_Machine::BID_PENDING !== $bid->status ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot edit this bid.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$amount_pence = isset( $data['bid_amount'] ) ? CBM_Money::to_pence( $data['bid_amount'] ) : (int) $bid->bid_amount_pence;
		if ( $amount_pence < 500 ) {
			return new WP_Error( 'cbm_bid_too_low', __( 'Minimum bid is GBP 5.00.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$snapshot = CBM_Money::calculate_fee_snapshot( $amount_pence );
		$updated = $wpdb->update(
			$wpdb->prefix . 'cbm_bids',
			array(
				'bid_amount'             => CBM_Money::from_pence( $amount_pence ),
				'bid_amount_pence'       => $amount_pence,
				'platform_fee'           => CBM_Money::from_pence( $snapshot['platform_fee_pence'] ),
				'platform_fee_pence'     => $snapshot['platform_fee_pence'],
				'estimated_payout'       => CBM_Money::from_pence( $snapshot['courier_payout_pence'] ),
				'estimated_payout_pence' => $snapshot['courier_payout_pence'],
				'updated_at'             => current_time( 'mysql' ),
			),
			array( 'id' => (int) $bid->id )
		);

		if ( false === $updated ) {
			return new WP_Error( 'cbm_update_failed', __( 'Could not update bid.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		CBM_Audit_Log::log( 'bid_updated', 'bid', (int) $bid->id, 'Courier updated a pending bid.', get_current_user_id() );
		return true;
	}

	/**
	 * Withdraw pending bid.
	 *
	 * @param int $bid_id Bid ID.
	 * @return bool|WP_Error
	 */
	public static function withdraw( $bid_id, $job_id = 0 ) {
		global $wpdb;

		$bid = self::get( $bid_id );
		if ( ! $bid ) {
			return new WP_Error( 'cbm_not_found', __( 'Bid not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( $job_id > 0 && (int) $bid->job_id !== absint( $job_id ) ) {
			return new WP_Error( 'cbm_invalid_bid_job', __( 'Bid does not belong to this job.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( (int) $bid->courier_id !== get_current_user_id() || CBM_State_Machine::BID_PENDING !== $bid->status ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot withdraw this bid.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		$wpdb->update(
			$wpdb->prefix . 'cbm_bids',
			array( 'status' => CBM_State_Machine::BID_WITHDRAWN, 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $bid->id )
		);

		CBM_Audit_Log::log( 'bid_withdrawn', 'bid', (int) $bid->id, 'Courier withdrew a pending bid.', get_current_user_id() );
		return true;
	}

	/**
	 * Check if courier has a pending bid.
	 *
	 * @param int $job_id Job ID.
	 * @param int $courier_id Courier user ID.
	 * @return bool
	 */
	private static function courier_has_active_bid( $job_id, $courier_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_bids';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return false;
		}

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE job_id = %d AND courier_id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $job_id ),
				absint( $courier_id ),
				CBM_State_Machine::BID_PENDING
			)
		);

		return $count > 0;
	}

	/**
	 * Prepare bid for REST.
	 *
	 * @param object $bid Bid row.
	 * @return array<string,mixed>
	 */
	public static function prepare_for_response( $bid ) {
		$job        = CBM_Jobs::get( (int) $bid->job_id );
		$can_accept = false;
		if ( $job ) {
			$can_accept = CBM_Permissions::can_manage_customer_job( $job )
				&& self::can_be_accepted_for_job( $bid, $job );
		}

		return array(
			'id'                    => (int) $bid->id,
			'job_id'                => (int) $bid->job_id,
			'courier_id'            => (int) $bid->courier_id,
			'bid_amount'            => (string) $bid->bid_amount,
			'bid_amount_pence'      => (int) $bid->bid_amount_pence,
			'estimated_payout'      => (string) $bid->estimated_payout,
			'estimated_payout_pence'=> (int) $bid->estimated_payout_pence,
			'status'                => sanitize_key( $bid->status ),
			'can_accept'            => (bool) $can_accept,
			'created_at'            => $bid->created_at,
			'updated_at'            => $bid->updated_at,
		);
	}

	/**
	 * Check whether a bid is currently acceptable for a job.
	 *
	 * @param object $bid Bid row.
	 * @param object $job Job row.
	 * @return bool
	 */
	public static function can_be_accepted_for_job( $bid, $job ) {
		if ( ! $bid || ! $job || (int) $bid->job_id !== (int) $job->id ) {
			return false;
		}

		if ( CBM_State_Machine::BID_PENDING !== sanitize_key( (string) $bid->status ) ) {
			return false;
		}

		if ( ! in_array( sanitize_key( (string) $job->status ), CBM_State_Machine::bid_accept_ready_job_statuses(), true ) ) {
			return false;
		}

		if ( (int) ( $job->accepted_bid_id ?? 0 ) > 0 ) {
			return false;
		}

		if ( ! empty( $job->bidding_closes_at ) && strtotime( (string) $job->bidding_closes_at ) <= current_time( 'timestamp' ) ) {
			return false;
		}

		return CBM_Permissions::courier_can_bid( (int) $bid->courier_id );
	}

	private static function nullable_datetime( $value ) {
		return empty( $value ) ? null : gmdate( 'Y-m-d H:i:s', strtotime( (string) $value ) );
	}
}

