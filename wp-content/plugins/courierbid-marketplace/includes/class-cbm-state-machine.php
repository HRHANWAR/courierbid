<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical marketplace state transitions.
 *
 * @since 0.1.0
 */
class CBM_State_Machine {
	const JOB_DRAFT            = 'draft';
	const JOB_PUBLISHED        = 'published';
	const JOB_OPEN             = 'open'; // Legacy published status from earlier MVP batches.
	const JOB_BIDDING          = 'bidding';
	const JOB_BID_ACCEPTED     = 'bid_accepted';
	const JOB_ACCEPTED         = 'accepted'; // Legacy accepted status; new acceptance uses awaiting_payment.
	const JOB_AWAITING_PAYMENT = 'awaiting_payment';
	const JOB_PAID             = 'paid';
	const JOB_ASSIGNED         = 'assigned';
	const JOB_PICKUP_PENDING   = 'pickup_pending';
	const JOB_PICKED_UP        = 'picked_up';
	const JOB_IN_TRANSIT       = 'in_transit';
	const JOB_DELIVERED        = 'delivered';
	const JOB_COMPLETED        = 'completed';
	const JOB_DISPUTED         = 'disputed';
	const JOB_CANCELLED        = 'cancelled';
	const JOB_EXPIRED          = 'expired';
	const JOB_REFUNDED         = 'refunded';
	const JOB_PARTIAL_REFUND   = 'partial_refund';

	const BID_PENDING   = 'pending';
	const BID_ACCEPTED  = 'accepted';
	const BID_REJECTED  = 'rejected';
	const BID_WITHDRAWN = 'withdrawn';
	const BID_EXPIRED   = 'expired';

	/**
	 * Allowed job transitions.
	 *
	 * @since 0.1.0
	 * @var array<string,array<int,string>>
	 */
	private static $job_transitions = array(
		self::JOB_DRAFT            => array( self::JOB_PUBLISHED, self::JOB_OPEN, self::JOB_CANCELLED ),
		self::JOB_PUBLISHED        => array( self::JOB_BIDDING, self::JOB_BID_ACCEPTED, self::JOB_AWAITING_PAYMENT, self::JOB_EXPIRED, self::JOB_CANCELLED ),
		self::JOB_OPEN             => array( self::JOB_BIDDING, self::JOB_BID_ACCEPTED, self::JOB_AWAITING_PAYMENT, self::JOB_EXPIRED, self::JOB_CANCELLED ),
		self::JOB_BIDDING          => array( self::JOB_BID_ACCEPTED, self::JOB_AWAITING_PAYMENT, self::JOB_EXPIRED, self::JOB_CANCELLED ),
		self::JOB_BID_ACCEPTED     => array( self::JOB_AWAITING_PAYMENT, self::JOB_CANCELLED ),
		self::JOB_ACCEPTED         => array( self::JOB_AWAITING_PAYMENT, self::JOB_IN_TRANSIT, self::JOB_CANCELLED ),
		self::JOB_AWAITING_PAYMENT => array( self::JOB_PAID, self::JOB_CANCELLED ),
		self::JOB_PAID             => array( self::JOB_ASSIGNED, self::JOB_PICKUP_PENDING, self::JOB_CANCELLED ),
		self::JOB_ASSIGNED         => array( self::JOB_PICKUP_PENDING, self::JOB_CANCELLED ),
		self::JOB_PICKUP_PENDING   => array( self::JOB_PICKED_UP, self::JOB_IN_TRANSIT, self::JOB_CANCELLED ),
		self::JOB_PICKED_UP        => array( self::JOB_IN_TRANSIT ),
		self::JOB_IN_TRANSIT       => array( self::JOB_DELIVERED, self::JOB_DISPUTED ),
		self::JOB_DELIVERED        => array( self::JOB_COMPLETED, self::JOB_DISPUTED ),
		self::JOB_DISPUTED         => array( self::JOB_COMPLETED, self::JOB_REFUNDED, self::JOB_PARTIAL_REFUND ),
	);

	/**
	 * Allowed bid transitions.
	 *
	 * @since 0.1.0
	 * @var array<string,array<int,string>>
	 */
	private static $bid_transitions = array(
		self::BID_PENDING => array( self::BID_ACCEPTED, self::BID_REJECTED, self::BID_WITHDRAWN, self::BID_EXPIRED ),
	);

	/**
	 * Check job transition.
	 *
	 * @param string $from Current status.
	 * @param string $to Target status.
	 * @return bool
	 */
	public static function can_transition_job( $from, $to ) {
		$from = sanitize_key( (string) $from );
		$to   = sanitize_key( (string) $to );

		return isset( self::$job_transitions[ $from ] ) && in_array( $to, self::$job_transitions[ $from ], true );
	}

	/**
	 * Check bid transition.
	 *
	 * @param string $from Current status.
	 * @param string $to Target status.
	 * @return bool
	 */
	public static function can_transition_bid( $from, $to ) {
		$from = sanitize_key( (string) $from );
		$to   = sanitize_key( (string) $to );

		return isset( self::$bid_transitions[ $from ] ) && in_array( $to, self::$bid_transitions[ $from ], true );
	}

	/**
	 * Valid job statuses.
	 *
	 * @return array<int,string>
	 */
	public static function job_statuses() {
		return array(
			self::JOB_DRAFT,
			self::JOB_PUBLISHED,
			self::JOB_OPEN,
			self::JOB_BIDDING,
			self::JOB_BID_ACCEPTED,
			self::JOB_ACCEPTED,
			self::JOB_AWAITING_PAYMENT,
			self::JOB_PAID,
			self::JOB_ASSIGNED,
			self::JOB_PICKUP_PENDING,
			self::JOB_PICKED_UP,
			self::JOB_IN_TRANSIT,
			self::JOB_DELIVERED,
			self::JOB_COMPLETED,
			self::JOB_DISPUTED,
			self::JOB_CANCELLED,
			self::JOB_EXPIRED,
			self::JOB_REFUNDED,
			self::JOB_PARTIAL_REFUND,
		);
	}

	/**
	 * Job statuses that may accept a pending courier bid.
	 *
	 * @return array<int,string>
	 */
	public static function bid_accept_ready_job_statuses() {
		return array(
			self::JOB_PUBLISHED,
			self::JOB_OPEN,
			self::JOB_BIDDING,
		);
	}

	/**
	 * Valid bid statuses.
	 *
	 * @return array<int,string>
	 */
	public static function bid_statuses() {
		return array(
			self::BID_PENDING,
			self::BID_ACCEPTED,
			self::BID_REJECTED,
			self::BID_WITHDRAWN,
			self::BID_EXPIRED,
		);
	}
}

