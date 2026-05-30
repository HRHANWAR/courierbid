<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helper utilities.
 *
 * @since 0.1.0
 */
class CBM_Helpers {
	/**
	 * Include and register public shortcodes.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function include_shortcodes() {
		$shortcodes_file = CBM_PLUGIN_DIR . 'public/shortcodes/class-cbm-shortcodes.php';
		if ( file_exists( $shortcodes_file ) ) {
			require_once $shortcodes_file;
		}

		if ( class_exists( 'CBM_Shortcodes' ) ) {
			CBM_Shortcodes::register();
		}
	}

	/**
	 * Returns a list of CBM capabilities the current user has.
	 *
	 * @since 0.1.0
	 * @return array<int,string>
	 */
	public static function current_user_cbm_capabilities() {
		$user = wp_get_current_user();
		if ( ! $user || empty( $user->roles ) ) {
			return array();
		}

		$all_caps = CBM_Capabilities::all_cbm_caps();
		$allowed  = array();
		foreach ( $all_caps as $cap ) {
			if ( user_can( $user, $cap ) ) {
				$allowed[] = $cap;
			}
		}

		return $allowed;
	}

	/**
	 * Count WordPress users assigned to a specific role.
	 *
	 * @since 0.1.0
	 *
	 * @param string $role Role slug.
	 * @return int
	 */
	public static function count_users_by_role( $role ) {
		$role = sanitize_key( (string) $role );
		if ( '' === $role ) {
			return 0;
		}

		$users = get_users(
			array(
				'role'   => $role,
				'fields' => 'ID',
				'number' => 999999,
			)
		);

		return is_array( $users ) ? count( $users ) : 0;
	}

	/**
	 * Sanitize a request string value.
	 *
	 * @since 0.1.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_string( $value ) {
		return sanitize_text_field( wp_unslash( (string) $value ) );
	}
}

