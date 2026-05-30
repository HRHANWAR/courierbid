<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer payment intent and webhook state handling.
 *
 * @since 0.1.0
 */
class CBM_Payments {
	/**
	 * Safe checkout availability for REST job responses.
	 *
	 * @param object $job Job row.
	 * @return array<string,mixed>
	 */
	public static function checkout_status_for_job( $job ) {
		$available = $job
			&& CBM_Permissions::can_manage_customer_job( $job )
			&& CBM_State_Machine::JOB_AWAITING_PAYMENT === sanitize_key( (string) $job->status )
			&& (int) ( $job->accepted_bid_id ?? 0 ) > 0;

		$payment = $available ? self::get_latest_payment_for_job_bid( (int) $job->id, (int) $job->accepted_bid_id ) : null;

		return array(
			'checkout_available' => (bool) $available,
			'payment_status'     => $payment ? sanitize_key( (string) $payment->status ) : null,
		);
	}

	/**
	 * Create or reuse a Stripe test-mode PaymentIntent for an accepted bid.
	 *
	 * @param int $job_id Job ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function create_checkout_intent( $job_id ) {
		global $wpdb;

		$job = CBM_Jobs::get( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		if ( ! CBM_Permissions::can_manage_customer_job( $job ) ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot create payment for this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		if ( CBM_State_Machine::JOB_AWAITING_PAYMENT !== sanitize_key( (string) $job->status ) ) {
			return new WP_Error( 'cbm_invalid_payment_state', __( 'This job is not awaiting payment.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$bid = CBM_Bids::get( (int) ( $job->accepted_bid_id ?? 0 ) );
		if ( ! $bid || (int) $bid->job_id !== (int) $job->id || CBM_State_Machine::BID_ACCEPTED !== sanitize_key( (string) $bid->status ) ) {
			return new WP_Error( 'cbm_invalid_accepted_bid', __( 'Accepted bid is not valid for checkout.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		$snapshot = CBM_Money::checkout_snapshot_for_accepted_bid( $bid );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}

		$publishable_key = CBM_Stripe::publishable_key();
		if ( '' === $publishable_key ) {
			return new WP_Error( 'cbm_stripe_publishable_key_required', __( 'Stripe test publishable key is required before checkout.', 'courierbid-marketplace' ), array( 'status' => 501 ) );
		}

		$payments_table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $payments_table ) ) {
			return new WP_Error( 'cbm_missing_table', __( 'Payments table is not ready.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		$payment = self::get_latest_payment_for_job_bid( (int) $job->id, (int) $bid->id );
		if ( $payment && self::is_paid_status( $payment->status ) ) {
			return new WP_Error( 'cbm_payment_already_complete', __( 'This job has already been paid.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}

		if ( $payment && ! empty( $payment->stripe_payment_intent_id ) && self::is_active_checkout_status( $payment->status ) ) {
			$intent = CBM_Stripe::retrieve_test_payment_intent( $payment->stripe_payment_intent_id );
			if ( is_wp_error( $intent ) ) {
				return $intent;
			}

			return self::safe_checkout_response( $job, $bid, $payment, $intent, $snapshot, $publishable_key );
		}

		$now             = current_time( 'mysql' );
		$idempotency_key = $payment && ! empty( $payment->idempotency_key ) && self::is_active_checkout_status( $payment->status )
			? sanitize_text_field( $payment->idempotency_key )
			: 'cbm-checkout-' . (int) $job->id . '-' . (int) $bid->id . '-' . wp_generate_uuid4();

		if ( ! $payment ) {
			$inserted = $wpdb->insert(
				$payments_table,
				array(
					'job_id'                => (int) $job->id,
					'customer_id'           => (int) $job->customer_id,
					'courier_id'            => (int) $bid->courier_id,
					'bid_id'                => (int) $bid->id,
					'amount'                => CBM_Money::from_pence( $snapshot['total_pence'] ),
					'amount_pence'          => (int) $snapshot['total_pence'],
					'platform_fee'          => CBM_Money::from_pence( $snapshot['platform_fee_pence'] ),
					'platform_fee_pence'    => (int) $snapshot['platform_fee_pence'],
					'courier_payout_amount' => CBM_Money::from_pence( $snapshot['courier_payout_pence'] ),
					'courier_payout_pence'  => (int) $snapshot['courier_payout_pence'],
					'currency'              => 'GBP',
					'status'                => 'requires_payment',
					'idempotency_key'       => $idempotency_key,
					'created_at'            => $now,
					'updated_at'            => $now,
				)
			);

			if ( false === $inserted ) {
				return new WP_Error( 'cbm_payment_create_failed', __( 'Could not create payment row.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
			}

			$payment = self::get_payment( (int) $wpdb->insert_id );
		} else {
			$wpdb->update(
				$payments_table,
				array(
					'amount'                => CBM_Money::from_pence( $snapshot['total_pence'] ),
					'amount_pence'          => (int) $snapshot['total_pence'],
					'platform_fee'          => CBM_Money::from_pence( $snapshot['platform_fee_pence'] ),
					'platform_fee_pence'    => (int) $snapshot['platform_fee_pence'],
					'courier_payout_amount' => CBM_Money::from_pence( $snapshot['courier_payout_pence'] ),
					'courier_payout_pence'  => (int) $snapshot['courier_payout_pence'],
					'currency'              => 'GBP',
					'status'                => 'requires_payment',
					'idempotency_key'       => $idempotency_key,
					'updated_at'            => $now,
				),
				array( 'id' => (int) $payment->id )
			);
			$payment = self::get_payment( (int) $payment->id );
		}

		$metadata = array(
			'job_id'      => (int) $job->id,
			'bid_id'      => (int) $bid->id,
			'customer_id' => (int) $job->customer_id,
			'courier_id'  => (int) $bid->courier_id,
			'payment_id'  => (int) $payment->id,
		);

		$intent = CBM_Stripe::create_test_payment_intent( (int) $snapshot['total_pence'], $metadata, $idempotency_key, 'gbp' );
		if ( is_wp_error( $intent ) ) {
			return $intent;
		}

		$stripe_payment_intent_id = sanitize_text_field( $intent['id'] ?? '' );
		if ( '' === $stripe_payment_intent_id || 0 !== strpos( $stripe_payment_intent_id, 'pi_' ) ) {
			return new WP_Error( 'cbm_invalid_stripe_response', __( 'Stripe did not return a valid PaymentIntent.', 'courierbid-marketplace' ), array( 'status' => 502 ) );
		}

		$status = sanitize_key( $intent['status'] ?? 'requires_payment' );
		$wpdb->update(
			$payments_table,
			array(
				'stripe_payment_intent_id' => $stripe_payment_intent_id,
				'status'                   => $status,
				'updated_at'               => current_time( 'mysql' ),
			),
			array( 'id' => (int) $payment->id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		$payment = self::get_payment( (int) $payment->id );
		CBM_Audit_Log::log( 'payment_intent_created', 'payment', (int) $payment->id, self::audit_message( 'PaymentIntent created for accepted bid.', $job, $bid, $payment, $snapshot, array( 'stripe_payment_intent_id' => $stripe_payment_intent_id ) ), get_current_user_id() );

		return self::safe_checkout_response( $job, $bid, $payment, $intent, $snapshot, $publishable_key );
	}

	/**
	 * Process a verified Stripe webhook event.
	 *
	 * @param string $payload Raw webhook JSON.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function process_stripe_webhook_payload( $payload ) {
		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) ) {
			return new WP_Error( 'cbm_invalid_webhook_payload', __( 'Invalid Stripe webhook payload.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$event_id   = sanitize_text_field( $event['id'] ?? '' );
		$event_type = sanitize_text_field( $event['type'] ?? '' );
		if ( '' === $event_id || '' === $event_type ) {
			return new WP_Error( 'cbm_invalid_webhook_event', __( 'Stripe webhook event is missing required fields.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$inserted = CBM_Stripe::record_webhook_event( $event_id, $event_type, $payload );
		if ( ! $inserted ) {
			return array( 'processed' => false, 'duplicate' => true, 'event_id' => $event_id );
		}

		if ( ! in_array( $event_type, array( 'payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled' ), true ) ) {
			CBM_Stripe::mark_webhook_event_processed( $event_id );
			return array( 'processed' => false, 'ignored' => true, 'event_id' => $event_id, 'event_type' => $event_type );
		}

		$intent = $event['data']['object'] ?? null;
		if ( ! is_array( $intent ) || empty( $intent['id'] ) ) {
			return new WP_Error( 'cbm_invalid_webhook_intent', __( 'Stripe webhook did not include a PaymentIntent.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$payment = self::get_payment_by_intent_id( sanitize_text_field( $intent['id'] ) );
		if ( ! $payment ) {
			return new WP_Error( 'cbm_payment_not_found', __( 'Local payment row was not found for this PaymentIntent.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$job = CBM_Jobs::get( (int) $payment->job_id );
		$bid = CBM_Bids::get( (int) $payment->bid_id );
		if ( ! $job || ! $bid ) {
			return new WP_Error( 'cbm_payment_object_missing', __( 'Payment job or bid is missing.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$metadata = isset( $intent['metadata'] ) && is_array( $intent['metadata'] ) ? $intent['metadata'] : array();
		if ( ! self::metadata_matches_payment( $metadata, $payment ) ) {
			return new WP_Error( 'cbm_payment_metadata_mismatch', __( 'Stripe metadata does not match the local payment.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		if ( 'payment_intent.succeeded' === $event_type ) {
			$amount_received = isset( $intent['amount_received'] ) ? absint( $intent['amount_received'] ) : 0;
			if ( $amount_received !== absint( $payment->amount_pence ) ) {
				return new WP_Error( 'cbm_payment_amount_mismatch', __( 'Stripe payment amount does not match the local checkout amount.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
			}
		}

		if ( 'payment_intent.succeeded' === $event_type ) {
			self::mark_payment_succeeded( $payment, $job, $bid, $intent, $event_id );
		} elseif ( 'payment_intent.payment_failed' === $event_type ) {
			self::mark_payment_failed( $payment, $job, $bid, $intent, $event_id, 'failed' );
		} else {
			self::mark_payment_failed( $payment, $job, $bid, $intent, $event_id, 'cancelled' );
		}

		CBM_Stripe::mark_webhook_event_processed( $event_id );

		return array( 'processed' => true, 'event_id' => $event_id, 'event_type' => $event_type );
	}

	private static function safe_checkout_response( $job, $bid, $payment, $intent, $snapshot, $publishable_key ) {
		return array(
			'client_secret'        => sanitize_text_field( $intent['client_secret'] ?? '' ),
			'publishable_key'      => $publishable_key,
			'amount_display'       => 'GBP ' . CBM_Money::from_pence( $snapshot['total_pence'] ),
			'amount_pence'         => (int) $snapshot['total_pence'],
			'currency'             => 'gbp',
			'job_id'               => (int) $job->id,
			'bid_id'               => (int) $bid->id,
			'payment_id'           => (int) $payment->id,
			'payment_status'       => sanitize_key( $payment->status ),
			'payment_required'     => true,
			'contact_unlocked'     => false,
			'pickup_enabled'       => false,
		);
	}

	private static function get_latest_payment_for_job_bid( $job_id, $bid_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE job_id = %d AND bid_id = %d ORDER BY id DESC LIMIT 1",
				absint( $job_id ),
				absint( $bid_id )
			)
		);
	}

	private static function get_payment( $payment_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", absint( $payment_id ) ) );
	}

	private static function get_payment_by_intent_id( $payment_intent_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cbm_payments';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE stripe_payment_intent_id = %s LIMIT 1", sanitize_text_field( $payment_intent_id ) ) );
	}

	private static function is_active_checkout_status( $status ) {
		return in_array( sanitize_key( (string) $status ), array( 'requires_payment', 'requires_payment_method', 'requires_confirmation', 'requires_action', 'processing' ), true );
	}

	private static function is_paid_status( $status ) {
		return in_array( sanitize_key( (string) $status ), array( 'paid', 'succeeded' ), true );
	}

	private static function metadata_matches_payment( $metadata, $payment ) {
		$checks = array(
			'job_id'      => (int) $payment->job_id,
			'bid_id'      => (int) $payment->bid_id,
			'customer_id' => (int) $payment->customer_id,
			'courier_id'  => (int) $payment->courier_id,
		);

		foreach ( $checks as $key => $expected ) {
			if ( ! isset( $metadata[ $key ] ) || (int) $metadata[ $key ] !== $expected ) {
				return false;
			}
		}

		return true;
	}

	private static function mark_payment_succeeded( $payment, $job, $bid, $intent, $event_id ) {
		global $wpdb;

		if ( self::is_paid_status( $payment->status ) && CBM_State_Machine::JOB_PAID === sanitize_key( (string) $job->status ) ) {
			return;
		}

		$old_job_status = sanitize_key( (string) $job->status );
		$new_job_status = CBM_State_Machine::JOB_PAID;
		$now            = current_time( 'mysql' );
		$amount_pence   = isset( $intent['amount_received'] ) ? absint( $intent['amount_received'] ) : absint( $payment->amount_pence );

		$wpdb->query( 'START TRANSACTION' );
		$wpdb->update(
			$wpdb->prefix . 'cbm_payments',
			array(
				'status'      => 'paid',
				'amount_pence'=> $amount_pence,
				'amount'      => CBM_Money::from_pence( $amount_pence ),
				'captured_at' => $now,
				'updated_at'  => $now,
			),
			array( 'id' => (int) $payment->id )
		);

		if ( CBM_State_Machine::JOB_AWAITING_PAYMENT === $old_job_status ) {
			$wpdb->update(
				$wpdb->prefix . 'cbm_jobs',
				array( 'status' => $new_job_status, 'updated_at' => $now ),
				array( 'id' => (int) $job->id )
			);
		} else {
			$new_job_status = $old_job_status;
		}
		$wpdb->query( 'COMMIT' );

		CBM_Audit_Log::log( 'payment_succeeded', 'payment', (int) $payment->id, self::audit_message( 'Stripe PaymentIntent succeeded.', $job, $bid, $payment, array( 'total_pence' => $amount_pence, 'currency' => 'gbp' ), array( 'stripe_payment_intent_id' => $payment->stripe_payment_intent_id, 'webhook_event_id' => $event_id, 'old_job_status' => $old_job_status, 'new_job_status' => $new_job_status ) ), 0 );
	}

	private static function mark_payment_failed( $payment, $job, $bid, $intent, $event_id, $status ) {
		global $wpdb;

		$status = 'cancelled' === $status ? 'cancelled' : 'failed';
		$wpdb->update(
			$wpdb->prefix . 'cbm_payments',
			array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $payment->id )
		);

		$action = 'cancelled' === $status ? 'payment_cancelled' : 'payment_failed';
		CBM_Audit_Log::log( $action, 'payment', (int) $payment->id, self::audit_message( 'Stripe PaymentIntent ' . $status . '; job remains awaiting payment.', $job, $bid, $payment, array( 'total_pence' => absint( $payment->amount_pence ), 'currency' => 'gbp' ), array( 'stripe_payment_intent_id' => $payment->stripe_payment_intent_id, 'webhook_event_id' => $event_id, 'old_job_status' => sanitize_key( (string) $job->status ), 'new_job_status' => sanitize_key( (string) $job->status ) ) ), 0 );
	}

	private static function audit_message( $prefix, $job, $bid, $payment, $snapshot, $extra = array() ) {
		$context = array_merge(
			array(
				'job_id'       => (int) $job->id,
				'bid_id'       => (int) $bid->id,
				'customer_id'  => (int) $job->customer_id,
				'courier_id'   => (int) $bid->courier_id,
				'payment_id'   => (int) $payment->id,
				'amount_pence' => (int) ( $snapshot['total_pence'] ?? $payment->amount_pence ),
				'currency'     => sanitize_text_field( $snapshot['currency'] ?? $payment->currency ?? 'gbp' ),
				'timestamp'    => current_time( 'mysql' ),
				'user_agent'   => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			),
			$extra
		);

		return $prefix . ' Context: ' . wp_json_encode( $context );
	}
}
