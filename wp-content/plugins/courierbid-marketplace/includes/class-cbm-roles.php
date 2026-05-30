<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom role registration.
 *
 * @since 0.1.0
 */
class CBM_Roles {
	/**
	 * Roles to create.
	 *
	 * @since 0.1.0
	 * @var array<string,string>
	 */
	private static $roles = array(
		'cbm_customer' => 'CourierBid Customer',
		'cbm_courier' => 'CourierBid Courier',
		'cbm_support_agent' => 'CourierBid Support Agent',
		'cbm_finance_admin' => 'CourierBid Finance Admin',
		'cbm_verification_admin' => 'CourierBid Verification Admin',
		'cbm_seo_admin' => 'CourierBid SEO Admin',
	);

	/**
	 * Create custom roles (placeholders).
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function create_custom_roles() {
		foreach ( self::$roles as $role_slug => $role_name ) {
			// If already exists, keep it (do not replace roles).
			if ( get_role( $role_slug ) ) {
				continue;
			}

			add_role(
				$role_slug,
				$role_name,
				array()
			);
		}
	}

	/**
	 * Register post-install capabilities.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function register_post_install_capabilities() {
		// Ensures capabilities exist even if activation ran before an update.
		CBM_Capabilities::grant_caps_to_roles();
	}
}

