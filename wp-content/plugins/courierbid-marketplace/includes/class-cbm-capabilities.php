<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CourierBid capabilities registration.
 *
 * @since 0.1.0
 */
class CBM_Capabilities {
	/**
	 * Full set of CourierBid capabilities (placeholders).
	 *
	 * Administrator receives all of these.
	 *
	 * @since 0.1.0
	 * @var array<int,string>
	 */
	private static $all_caps = array(
		'cbm_access_customer_portal',
		'cbm_access_courier_portal',
		'cbm_access_admin',
		'cbm_manage_jobs',
		'cbm_manage_bids',
		'cbm_manage_customers',
		'cbm_manage_couriers',
		'cbm_manage_verification',
		'cbm_manage_payments',
		'cbm_manage_payouts',
		'cbm_manage_disputes',
		'cbm_manage_support',
		'cbm_manage_reviews',
		'cbm_manage_seo',
		'cbm_view_reports',
		'cbm_view_audit_logs',
		'cbm_manage_settings',
	);

	/**
	 * Role capability mapping.
	 *
	 * @since 0.1.0
	 * @var array<string,array<int,string>>
	 */
	private static $role_caps = array(
		'cbm_customer' => array(
			'cbm_access_customer_portal',
		),
		'cbm_courier' => array(
			'cbm_access_courier_portal',
		),
		'cbm_support_agent' => array(
			'cbm_access_admin',
			'cbm_manage_support',
			'cbm_manage_disputes',
			'cbm_manage_jobs',
		),
		'cbm_finance_admin' => array(
			'cbm_access_admin',
			'cbm_manage_payments',
			'cbm_manage_payouts',
			'cbm_view_reports',
		),
		'cbm_verification_admin' => array(
			'cbm_access_admin',
			'cbm_manage_verification',
			'cbm_manage_couriers',
		),
		'cbm_seo_admin' => array(
			'cbm_access_admin',
			'cbm_manage_seo',
		),
	);

	/**
	 * Full set of CourierBid capabilities.
	 *
	 * @since 0.1.0
	 * @return array<int,string>
	 */
	public static function all_cbm_caps() {
		return array_values( self::$all_caps );
	}

	/**
	 * Grant caps to roles.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function grant_caps_to_roles() {
		foreach ( self::$role_caps as $role_slug => $caps ) {
			$role = get_role( $role_slug );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}

		// Administrator retains full access.
		$admin_role = get_role( 'administrator' );
		if ( $admin_role ) {
			foreach ( self::all_cbm_caps() as $cap ) {
				$admin_role->add_cap( $cap );
			}
		}
	}

	/**
	 * Collect a map of all capabilities used by the plugin.
	 *
	 * @since 0.1.0
	 * @return array<string,array<int,string>>
	 */
	public static function role_capability_map() {
		return self::$role_caps;
	}
}

