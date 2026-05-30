<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integration boundary notes for maps and storage providers.
 *
 * @since 0.1.0
 */
class CBM_Integrations {
	/**
	 * Feature flags for external integrations.
	 *
	 * @return array<string,bool>
	 */
	public static function status() {
		return array(
			'stripe_test_mode' => CBM_Stripe::is_test_mode_configured(),
			'maps_provider'    => false,
			'private_storage'  => false,
			'email_provider'   => false,
		);
	}
}

