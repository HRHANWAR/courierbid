<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stripe Connect service placeholder.
 *
 * Real Stripe API calls must be added behind this service in test mode first.
 *
 * @since 0.1.0
 */
class CBM_Stripe {
	/**
	 * Check whether Stripe test mode is configured.
	 *
	 * @return bool
	 */
	public static function is_test_mode_configured() {
		$secret = defined( 'CBM_STRIPE_SECRET_KEY' ) ? CBM_STRIPE_SECRET_KEY : getenv( 'CBM_STRIPE_SECRET_KEY' );
		return is_string( $secret ) && 0 === strpos( $secret, 'sk_test_' );
	}

	/**
	 * Get Stripe test publishable key.
	 *
	 * @return string
	 */
	public static function publishable_key() {
		$key = defined( 'CBM_STRIPE_PUBLISHABLE_KEY' ) ? CBM_STRIPE_PUBLISHABLE_KEY : getenv( 'CBM_STRIPE_PUBLISHABLE_KEY' );
		return is_string( $key ) && 0 === strpos( $key, 'pk_test_' ) ? $key : '';
	}

	/**
	 * Placeholder for customer SetupIntent.
	 *
	 * @return WP_Error
	 */
	public static function create_setup_intent_placeholder() {
		return new WP_Error(
			'cbm_stripe_not_enabled',
			__( 'Stripe test-mode integration is not enabled yet.', 'courierbid-marketplace' ),
			array( 'status' => 501 )
		);
	}

	/**
	 * Create a Stripe PaymentIntent in test mode only.
	 *
	 * @param int                 $amount_pence Amount in GBP pence.
	 * @param array<string,mixed> $metadata Metadata.
	 * @param string              $idempotency_key Idempotency key.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function create_test_payment_intent( $amount_pence, $metadata = array(), $idempotency_key = '', $currency = 'gbp' ) {
		$secret = defined( 'CBM_STRIPE_SECRET_KEY' ) ? CBM_STRIPE_SECRET_KEY : getenv( 'CBM_STRIPE_SECRET_KEY' );
		if ( ! is_string( $secret ) || 0 !== strpos( $secret, 'sk_test_' ) ) {
			return new WP_Error( 'cbm_stripe_test_key_required', __( 'Stripe test secret key is required before creating PaymentIntents.', 'courierbid-marketplace' ), array( 'status' => 501 ) );
		}

		$amount_pence = absint( $amount_pence );
		if ( $amount_pence < 50 ) {
			return new WP_Error( 'cbm_invalid_amount', __( 'Payment amount is too low.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$idempotency_key = sanitize_text_field( $idempotency_key ? $idempotency_key : wp_generate_uuid4() );
		$currency        = 'gbp' === strtolower( (string) $currency ) ? 'gbp' : 'gbp';
		$response = wp_remote_post(
			'https://api.stripe.com/v1/payment_intents',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization'   => 'Bearer ' . $secret,
					'Idempotency-Key' => $idempotency_key,
				),
				'body'    => array(
					'amount'               => $amount_pence,
					'currency'             => $currency,
					'capture_method'       => 'automatic',
					'automatic_payment_methods[enabled]' => 'true',
					'metadata[marketplace]' => 'courierbid',
					'metadata[source]'      => 'wordpress-test-mode',
				) + self::flatten_metadata( $metadata ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error( 'cbm_stripe_request_failed', __( 'Stripe test-mode request failed.', 'courierbid-marketplace' ), array( 'status' => 502, 'stripe' => $body ) );
		}

		CBM_Audit_Log::log( 'stripe_test_payment_intent_created', 'payment', null, 'Created Stripe test-mode PaymentIntent.', get_current_user_id() );

		return is_array( $body ) ? $body : array();
	}

	/**
	 * Retrieve a Stripe PaymentIntent in test mode.
	 *
	 * @param string $payment_intent_id Stripe PaymentIntent ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function retrieve_test_payment_intent( $payment_intent_id ) {
		$secret = defined( 'CBM_STRIPE_SECRET_KEY' ) ? CBM_STRIPE_SECRET_KEY : getenv( 'CBM_STRIPE_SECRET_KEY' );
		if ( ! is_string( $secret ) || 0 !== strpos( $secret, 'sk_test_' ) ) {
			return new WP_Error( 'cbm_stripe_test_key_required', __( 'Stripe test secret key is required before retrieving PaymentIntents.', 'courierbid-marketplace' ), array( 'status' => 501 ) );
		}

		$payment_intent_id = sanitize_text_field( (string) $payment_intent_id );
		if ( '' === $payment_intent_id || 0 !== strpos( $payment_intent_id, 'pi_' ) ) {
			return new WP_Error( 'cbm_invalid_payment_intent', __( 'Invalid Stripe PaymentIntent ID.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$response = wp_remote_get(
			'https://api.stripe.com/v1/payment_intents/' . rawurlencode( $payment_intent_id ),
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $secret,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error( 'cbm_stripe_request_failed', __( 'Stripe test-mode retrieve failed.', 'courierbid-marketplace' ), array( 'status' => 502 ) );
		}

		return is_array( $body ) ? $body : array();
	}

	/**
	 * Create a Stripe refund in test mode only.
	 *
	 * @param array<string,mixed> $args Refund args.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function create_test_refund( $args ) {
		$secret = defined( 'CBM_STRIPE_SECRET_KEY' ) ? CBM_STRIPE_SECRET_KEY : getenv( 'CBM_STRIPE_SECRET_KEY' );
		if ( ! is_string( $secret ) || 0 !== strpos( $secret, 'sk_test_' ) ) {
			return new WP_Error( 'cbm_stripe_test_key_required', __( 'Stripe test secret key is required before creating refunds.', 'courierbid-marketplace' ), array( 'status' => 501 ) );
		}

		$amount_pence = absint( $args['amount_pence'] ?? 0 );
		if ( $amount_pence < 50 ) {
			return new WP_Error( 'cbm_invalid_refund_amount', __( 'Refund amount is too low.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$payment_intent_id = sanitize_text_field( (string) ( $args['payment_intent_id'] ?? '' ) );
		$charge_id         = sanitize_text_field( (string) ( $args['charge_id'] ?? '' ) );
		if ( '' === $payment_intent_id && '' === $charge_id ) {
			return new WP_Error( 'cbm_missing_stripe_payment_reference', __( 'A Stripe PaymentIntent or charge ID is required before refunding.', 'courierbid-marketplace' ), array( 'status' => 409 ) );
		}
		if ( '' !== $payment_intent_id && 0 !== strpos( $payment_intent_id, 'pi_' ) ) {
			return new WP_Error( 'cbm_invalid_payment_intent', __( 'Invalid Stripe PaymentIntent ID.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}
		if ( '' !== $charge_id && 0 !== strpos( $charge_id, 'ch_' ) ) {
			return new WP_Error( 'cbm_invalid_charge', __( 'Invalid Stripe charge ID.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$idempotency_key = sanitize_text_field( (string) ( $args['idempotency_key'] ?? wp_generate_uuid4() ) );
		$metadata        = is_array( $args['metadata'] ?? null ) ? $args['metadata'] : array();
		$body            = array(
			'amount' => $amount_pence,
			'metadata[marketplace]' => 'courierbid',
			'metadata[source]'      => 'wordpress-test-mode-refund',
		) + self::flatten_metadata( $metadata );
		if ( '' !== $payment_intent_id ) {
			$body['payment_intent'] = $payment_intent_id;
		} else {
			$body['charge'] = $charge_id;
		}

		$response = wp_remote_post(
			'https://api.stripe.com/v1/refunds',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization'   => 'Bearer ' . $secret,
					'Idempotency-Key' => $idempotency_key,
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error( 'cbm_stripe_refund_failed', __( 'Stripe test-mode refund request failed.', 'courierbid-marketplace' ), array( 'status' => 502, 'stripe' => $response_body ) );
		}

		return is_array( $response_body ) ? $response_body : array();
	}

	/**
	 * Record a webhook event shell for future idempotency handling.
	 *
	 * @param string $event_id Event ID.
	 * @param string $event_type Event type.
	 * @param string $payload Raw payload.
	 * @return bool
	 */
	public static function record_webhook_event( $event_id, $event_type, $payload ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_webhook_events';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return false;
		}

		$exists = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE provider = %s AND event_id = %s",
				'stripe',
				sanitize_text_field( $event_id )
			)
		);
		if ( $exists > 0 ) {
			return false;
		}

		$inserted = $wpdb->insert(
			$table,
			array(
				'provider'   => 'stripe',
				'event_id'   => sanitize_text_field( $event_id ),
				'event_type' => sanitize_text_field( $event_type ),
				'payload'    => wp_kses_post( $payload ),
				'created_at' => current_time( 'mysql' ),
			)
		);

		return false !== $inserted;
	}

	/**
	 * Mark a stored webhook event as processed.
	 *
	 * @param string $event_id Event ID.
	 * @return void
	 */
	public static function mark_webhook_event_processed( $event_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'cbm_webhook_events';
		if ( ! CBM_Database::table_exists( $table ) ) {
			return;
		}

		$wpdb->update(
			$table,
			array( 'processed_at' => current_time( 'mysql' ) ),
			array( 'provider' => 'stripe', 'event_id' => sanitize_text_field( $event_id ) ),
			array( '%s' ),
			array( '%s', '%s' )
		);
	}

	/**
	 * Verify Stripe webhook signature using HMAC-SHA256.
	 *
	 * @param string $payload Raw request body.
	 * @param string $signature_header Stripe-Signature header.
	 * @param string $secret Webhook signing secret.
	 * @return bool
	 */
	public static function verify_webhook_signature( $payload, $signature_header, $secret ) {
		$timestamp = '';
		$signatures = array();

		foreach ( explode( ',', (string) $signature_header ) as $part ) {
			$kv = explode( '=', $part, 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$timestamp = $kv[1];
			}
			if ( 'v1' === $kv[0] ) {
				$signatures[] = $kv[1];
			}
		}

		if ( '' === $timestamp || empty( $signatures ) || '' === $secret ) {
			return false;
		}

		$signed_payload = $timestamp . '.' . $payload;
		$expected = hash_hmac( 'sha256', $signed_payload, $secret );

		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get configured webhook secret.
	 *
	 * @return string
	 */
	public static function webhook_secret() {
		$secret = defined( 'CBM_STRIPE_WEBHOOK_SECRET' ) ? CBM_STRIPE_WEBHOOK_SECRET : getenv( 'CBM_STRIPE_WEBHOOK_SECRET' );
		return is_string( $secret ) ? $secret : '';
	}

	/**
	 * Flatten metadata for Stripe form encoding.
	 *
	 * @param array<string,mixed> $metadata Metadata.
	 * @return array<string,string>
	 */
	private static function flatten_metadata( $metadata ) {
		$flattened = array();
		foreach ( $metadata as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' !== $key ) {
				$flattened[ 'metadata[' . $key . ']' ] = sanitize_text_field( (string) $value );
			}
		}
		return $flattened;
	}
}

