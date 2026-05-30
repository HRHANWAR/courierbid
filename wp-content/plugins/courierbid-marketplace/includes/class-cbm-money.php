<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-side money helpers.
 *
 * Stripe uses minor currency units (pence for GBP), so all new payment-facing
 * calculations should use integer pence and only format as decimals for display.
 *
 * @since 0.1.0
 */
class CBM_Money {
	/**
	 * Convert decimal amount string to pence.
	 *
	 * @param mixed $amount Decimal amount.
	 * @return int
	 */
	public static function to_pence( $amount ) {
		$amount = preg_replace( '/[^0-9.]/', '', (string) $amount );
		if ( '' === $amount ) {
			return 0;
		}

		return (int) round( (float) $amount * 100 );
	}

	/**
	 * Convert pence to decimal string.
	 *
	 * @param int $pence Amount in pence.
	 * @return string
	 */
	public static function from_pence( $pence ) {
		return number_format( max( 0, (int) $pence ) / 100, 2, '.', '' );
	}

	/**
	 * Calculate marketplace fee snapshot.
	 *
	 * @param int        $gross_pence Bid amount in pence.
	 * @param float|null $commission_rate Optional commission rate. Defaults to platform setting.
	 * @return array<string,int|float>
	 */
	public static function calculate_fee_snapshot( $gross_pence, $commission_rate = null ) {
		$gross_pence = max( 0, (int) $gross_pence );
		$commission_rate = null === $commission_rate ? (float) CBM_Settings::get( 'commission_rate_default', 0.12 ) : (float) $commission_rate;
		$commission_rate = max( 0.05, min( 0.25, $commission_rate ) );

		$platform_fee_pence = (int) round( $gross_pence * $commission_rate );
		$courier_payout_pence = max( 0, $gross_pence - $platform_fee_pence );

		return array(
			'gross_pence'          => $gross_pence,
			'platform_fee_pence'   => $platform_fee_pence,
			'courier_payout_pence' => $courier_payout_pence,
			'commission_rate'      => $commission_rate,
		);
	}

	/**
	 * Build a server-side checkout snapshot from an accepted bid amount.
	 *
	 * The customer charge remains the accepted bid amount. Platform fee and
	 * courier payout are derived server-side for later settlement stages.
	 *
	 * @param object $bid Accepted bid row.
	 * @return array<string,int|float|string>|WP_Error
	 */
	public static function checkout_snapshot_for_accepted_bid( $bid ) {
		if ( ! $bid || empty( $bid->id ) ) {
			return new WP_Error( 'cbm_invalid_bid', __( 'Accepted bid not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$bid_amount_pence = isset( $bid->bid_amount_pence ) && (int) $bid->bid_amount_pence > 0 ? (int) $bid->bid_amount_pence : self::to_pence( $bid->bid_amount ?? 0 );
		if ( $bid_amount_pence < 50 ) {
			return new WP_Error( 'cbm_invalid_payment_amount', __( 'Accepted bid amount is too low for payment.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$snapshot = self::calculate_fee_snapshot( $bid_amount_pence );
		$snapshot['total_pence']        = (int) $snapshot['gross_pence'];
		$snapshot['bid_amount_pence']   = (int) $snapshot['gross_pence'];
		$snapshot['currency']           = 'gbp';
		$snapshot['calculation_source'] = 'accepted_bid';
		$snapshot['version']            = 'stage2-server-v1';

		return $snapshot;
	}
}

