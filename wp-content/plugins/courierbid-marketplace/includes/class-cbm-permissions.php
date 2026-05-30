<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reusable ownership and capability checks.
 *
 * @since 0.1.0
 */
class CBM_Permissions {
	/**
	 * Check admin access.
	 *
	 * @return bool
	 */
	public static function can_access_admin() {
		return current_user_can( 'cbm_access_admin' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Check a granular admin capability with manage_options fallback.
	 *
	 * @param string $capability Capability name.
	 * @return bool
	 */
	public static function can_admin( $capability ) {
		$capability = sanitize_key( (string) $capability );
		return current_user_can( 'manage_options' ) || ( '' !== $capability && current_user_can( $capability ) );
	}

	/**
	 * Check customer portal access.
	 *
	 * @return bool
	 */
	public static function can_access_customer_portal() {
		return current_user_can( 'manage_options' ) || ( current_user_can( 'cbm_access_customer_portal' ) && self::current_user_email_verified() );
	}

	/**
	 * Check courier portal access.
	 *
	 * @return bool
	 */
	public static function can_access_courier_portal() {
		return current_user_can( 'manage_options' ) || ( current_user_can( 'cbm_access_courier_portal' ) && self::current_user_email_verified() );
	}

	/**
	 * Check whether user owns a job or can administer jobs.
	 *
	 * @param object|array|null $job Job row.
	 * @param int|null          $user_id User ID.
	 * @return bool
	 */
	public static function can_read_job( $job, $user_id = null ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( self::can_access_admin() || current_user_can( 'cbm_manage_jobs' ) ) {
			return true;
		}

		$customer_id = is_array( $job ) ? (int) ( $job['customer_id'] ?? 0 ) : (int) ( $job->customer_id ?? 0 );
		$accepted_bid_id = is_array( $job ) ? (int) ( $job['accepted_bid_id'] ?? 0 ) : (int) ( $job->accepted_bid_id ?? 0 );
		if ( $user_id > 0 && $customer_id === $user_id ) {
			return true;
		}

		if ( $user_id > 0 && $accepted_bid_id > 0 ) {
			$bid = CBM_Bids::get( $accepted_bid_id );
			return $bid && (int) $bid->courier_id === $user_id;
		}

		return false;
	}

	/**
	 * Check whether current user can manage a job as the owning customer.
	 *
	 * @param object|array|null $job Job row.
	 * @param int|null          $user_id User ID.
	 * @return bool
	 */
	public static function can_manage_customer_job( $job, $user_id = null ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$customer_id = is_array( $job ) ? (int) ( $job['customer_id'] ?? 0 ) : (int) ( $job->customer_id ?? 0 );

		return $user_id > 0 && $customer_id === $user_id;
	}

	/**
	 * Check whether courier is eligible to bid.
	 *
	 * @param int|null $courier_id Courier user ID.
	 * @return bool
	 */
	public static function courier_can_bid( $courier_id = null ) {
		$courier_id = $courier_id ? (int) $courier_id : get_current_user_id();
		if ( $courier_id <= 0 || ! user_can( $courier_id, 'cbm_access_courier_portal' ) ) {
			return false;
		}

		return CBM_Couriers::is_approved( $courier_id );
	}

	/**
	 * Check whether the current user has verified their email address.
	 *
	 * @return bool
	 */
	private static function current_user_email_verified() {
		$user_id = get_current_user_id();
		return $user_id > 0 && '1' === (string) get_user_meta( $user_id, 'cbm_email_verified', true );
	}
}

