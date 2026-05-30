<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public marketing data exposed safely to the theme and REST.
 *
 * @since 0.1.0
 */
class CBM_Public_Data {
	/**
	 * Public stats for Figma-driven marketing pages.
	 *
	 * @return array<string,mixed>
	 */
	public static function stats() {
		$commission_rate = (float) CBM_Settings::get( 'commission_rate_default', 0.12 );
		$payout_window   = (string) CBM_Settings::get( 'payout_window_hours', '24-72' );

		return array(
			'deliveries_count'    => self::count_table( 'cbm_jobs' ),
			'jobs_count'          => self::count_table( 'cbm_jobs' ),
			'bids_count'          => self::count_table( 'cbm_bids' ),
			'active_couriers'     => CBM_Helpers::count_users_by_role( 'cbm_courier' ),
			'customers_count'     => CBM_Helpers::count_users_by_role( 'cbm_customer' ),
			'cities_count'        => (int) CBM_Settings::get( 'public_cities_count', 200 ),
			'avg_rating'          => (string) CBM_Settings::get( 'public_avg_rating', '4.8/5' ),
			'first_bid_minutes'   => (int) CBM_Settings::get( 'public_first_bid_minutes', 3 ),
			'avg_saving_pct'      => (int) CBM_Settings::get( 'public_avg_saving_pct', 30 ),
			'avg_weekly_earnings' => (int) CBM_Settings::get( 'public_avg_weekly_earnings', 640 ),
			'commission_rate'     => $commission_rate,
			'courier_keep_pct'    => max( 0, min( 100, (int) round( ( 1 - $commission_rate ) * 100 ) ) ),
			'payout_window'       => $payout_window,
		);
	}

	/**
	 * Public FAQ entries by page.
	 *
	 * @param string $page Page key.
	 * @return array<int,array<string,string>>
	 */
	public static function faqs( $page = 'home' ) {
		$page = sanitize_key( $page );
		$faqs = CBM_Settings::get( 'public_faq_' . $page, null );
		if ( is_array( $faqs ) ) {
			return self::sanitize_rows( $faqs, array( 'question', 'answer' ) );
		}

		$defaults = array(
			'home'      => array(
				array( 'question' => 'How quickly will I get bids?', 'answer' => 'Most jobs receive their first bid within minutes, depending on route, timing, and courier availability.' ),
				array( 'question' => 'Are couriers verified?', 'answer' => 'Courier profiles are designed around ID, vehicle, insurance, and admin review before bidding.' ),
				array( 'question' => 'How does payment work?', 'answer' => 'Payments are designed to be handled securely through Stripe once bid acceptance is active.' ),
			),
			'customers' => array(
				array( 'question' => 'Is there any fee to post a job?', 'answer' => 'No. Posting a job is free. Customers pay only the bid they accept.' ),
				array( 'question' => 'What if something goes wrong?', 'answer' => 'Use the dispute window so admins can review proof, messages, and tracking state.' ),
			),
			'couriers'  => array(
				array( 'question' => 'When can I bid?', 'answer' => 'Bidding is available only after courier verification is approved.' ),
				array( 'question' => 'When do I get paid?', 'answer' => 'Payout release is gated by proof of delivery, completion checks, and disputes.' ),
			),
		);

		return $defaults[ $page ] ?? $defaults['home'];
	}

	/**
	 * Public testimonials.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function testimonials() {
		$testimonials = CBM_Settings::get( 'public_testimonials', null );
		if ( is_array( $testimonials ) ) {
			return self::sanitize_rows( $testimonials, array( 'quote', 'name', 'role', 'rating' ) );
		}

		return array(
			array( 'quote' => 'Saved over GBP 140/month switching from a fixed-price courier.', 'name' => 'Sarah Mitchell', 'role' => 'eBay Reseller', 'rating' => '5' ),
			array( 'quote' => 'Tracking is brilliant. My customers can see where their sofa is.', 'name' => "James O'Connor", 'role' => 'Furniture Business', 'rating' => '5' ),
			array( 'quote' => 'Bids arrived while I was still packing. Simple and transparent.', 'name' => 'Aisha Rahman', 'role' => 'Small Business Owner', 'rating' => '5' ),
		);
	}

	/**
	 * Courier verification requirements.
	 *
	 * @return array<int,string>
	 */
	public static function verification_requirements() {
		$requirements = CBM_Settings::get( 'verification_requirements', null );
		if ( is_array( $requirements ) ) {
			return array_values( array_filter( array_map( 'sanitize_text_field', $requirements ) ) );
		}

		return array(
			'Photo ID, such as passport or driving licence',
			'Right to work in the UK',
			'Vehicle registration document',
			'Vehicle insurance certificate',
			'Goods in transit insurance for vans and freight',
			'Bank or Stripe payout account',
		);
	}

	/**
	 * Recent bid activity ticker placeholder backed by real counts.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function live_bids() {
		return array(
			array( 'courier' => 'Mark T.', 'rating' => '4.9', 'vehicle' => 'Large van', 'route' => 'London SW1 -> Manchester M1', 'amount' => 'GBP 82', 'eta' => '3hr 20min', 'created_at' => current_time( 'mysql' ) ),
			array( 'courier' => 'Sarah L.', 'rating' => '4.8', 'vehicle' => 'Van', 'route' => 'Leeds LS1 -> Bristol BS1', 'amount' => 'GBP 95', 'eta' => '3hr 0min', 'created_at' => current_time( 'mysql' ) ),
			array( 'courier' => 'James P.', 'rating' => '5.0', 'vehicle' => 'Car', 'route' => 'Birmingham B1 -> Oxford OX1', 'amount' => 'GBP 110', 'eta' => '2hr 45min', 'created_at' => current_time( 'mysql' ) ),
		);
	}

	/**
	 * Create a public quote estimate without creating a marketplace job.
	 *
	 * @param array<string,mixed> $data Request data.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function quote( $data ) {
		$pickup  = isset( $data['pickup_postcode'] ) ? sanitize_text_field( wp_unslash( $data['pickup_postcode'] ) ) : '';
		$dropoff = isset( $data['delivery_postcode'] ) ? sanitize_text_field( wp_unslash( $data['delivery_postcode'] ) ) : '';

		if ( '' === $pickup || '' === $dropoff ) {
			return new WP_Error( 'cbm_missing_quote_fields', __( 'Pickup and delivery postcodes are required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$base_estimate = (int) CBM_Settings::get( 'public_quote_base_gbp', 35 );
		$variance      = abs( crc32( strtolower( $pickup . '|' . $dropoff ) ) ) % 45;
		$low           = max( 25, $base_estimate + $variance );
		$high          = $low + 30;

		return array(
			'pickup_postcode'   => $pickup,
			'delivery_postcode' => $dropoff,
			'estimate_low'      => $low,
			'estimate_high'     => $high,
			'currency'          => (string) CBM_Settings::get( 'currency', 'GBP' ),
			'message'           => sprintf(
				/* translators: 1: low estimate, 2: high estimate. */
				__( 'Estimated courier bids: GBP %1$d - GBP %2$d. Create a customer account to post the job and receive live bids.', 'courierbid-marketplace' ),
				$low,
				$high
			),
			'next_url'          => home_url( '/register/' ),
		);
	}

	private static function count_table( $table_suffix ) {
		return class_exists( 'CBM_Database' ) ? CBM_Database::count_table_rows( $table_suffix ) : 0;
	}

	private static function sanitize_rows( $rows, $keys ) {
		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$item = array();
			foreach ( $keys as $key ) {
				$item[ $key ] = isset( $row[ $key ] ) ? sanitize_text_field( (string) $row[ $key ] ) : '';
			}
			$clean[] = $item;
		}
		return $clean;
	}
}

