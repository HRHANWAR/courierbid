<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin dashboard view for CourierBid Marketplace.
 *
 * Expects $counts array.
 *
 * @since 0.1.0
 */
?>
<div class="wrap">
	<h1><?php echo esc_html( 'CourierBid Dashboard' ); ?></h1>
	<p><?php echo esc_html( 'Operational overview for the CourierBid marketplace. Counts are derived from custom tables and WordPress roles where available.' ); ?></p>
	<p>
		<a class="button button-primary" href="<?php echo esc_url( home_url( '/admin-dashboard/' ) ); ?>"><?php echo esc_html( 'Open Figma-style Admin Backend' ); ?></a>
		<a class="button" href="<?php echo esc_url( rest_url( 'courierbid/v1/admin/summary' ) ); ?>"><?php echo esc_html( 'View admin summary REST route' ); ?></a>
	</p>

	<div class="cbm-cards" aria-label="<?php echo esc_attr( 'Marketplace overview cards' ); ?>">
		<?php
		$cards = array(
			'jobs'            => 'Jobs',
			'bids'            => 'Bids',
			'customers'      => 'Customers',
			'couriers'        => 'Couriers',
			'verification'  => 'Verification',
			'payments'       => 'Payments',
			'payouts'        => 'Payouts',
			'disputes'       => 'Disputes',
			'support_tickets'=> 'Support Tickets',
			'audit_logs'     => 'Audit Logs',
		);

		foreach ( $cards as $key => $label ) :
			$value = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
			?>
			<div class="cbm-card">
				<h3><?php echo esc_html( $label ); ?></h3>
				<div class="cbm-card-value"><?php echo esc_html( (string) $value ); ?></div>
				<?php if ( in_array( $key, array( 'jobs', 'bids', 'customers', 'couriers', 'payments', 'disputes' ), true ) ) : ?>
					<a href="<?php echo esc_url( home_url( '/admin/' . ( 'jobs' === $key ? 'jobs' : $key ) . '/' ) ); ?>"><?php echo esc_html( 'Open section' ); ?></a>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
</div>

