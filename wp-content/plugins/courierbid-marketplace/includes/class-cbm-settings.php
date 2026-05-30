<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Platform settings wrapper backed by custom table with option fallback.
 *
 * @since 0.1.0
 */
class CBM_Settings {
	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'commission_rate_default' => 0.12,
			'dispute_window_hours'    => 4,
			'bidding_window_minutes'  => 30,
			'payout_window_hours'     => '24-72',
			'currency'                => 'GBP',
			'public_cities_count'     => 200,
			'public_avg_rating'       => '4.8/5',
			'public_first_bid_minutes'=> 3,
			'public_avg_saving_pct'   => 30,
			'public_avg_weekly_earnings' => 640,
		);
	}

	/**
	 * Get setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		global $wpdb;

		$key = sanitize_key( (string) $key );
		$defaults = self::defaults();
		$default = null === $default && array_key_exists( $key, $defaults ) ? $defaults[ $key ] : $default;
		$table = $wpdb->prefix . 'cbm_platform_settings';

		if ( ! CBM_Database::table_exists( $table ) ) {
			return get_option( 'cbm_setting_' . $key, $default );
		}

		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT setting_value FROM {$table} WHERE setting_key = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table is plugin-owned and checked.
				$key
			)
		);

		return null === $value ? $default : maybe_unserialize( $value );
	}

	/**
	 * Set setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public static function set( $key, $value ) {
		global $wpdb;

		$key = sanitize_key( (string) $key );
		$table = $wpdb->prefix . 'cbm_platform_settings';
		$serialized = maybe_serialize( $value );

		if ( ! CBM_Database::table_exists( $table ) ) {
			return update_option( 'cbm_setting_' . $key, $value, false );
		}

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE setting_key = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table is plugin-owned and checked.
				$key
			)
		);

		if ( $existing ) {
			return false !== $wpdb->update(
				$table,
				array(
					'setting_value' => $serialized,
					'updated_at'    => current_time( 'mysql' ),
				),
				array( 'setting_key' => $key ),
				array( '%s', '%s' ),
				array( '%s' )
			);
		}

		return false !== $wpdb->insert(
			$table,
			array(
				'setting_key'   => $key,
				'setting_value' => $serialized,
				'autoload'      => 'no',
				'created_at'    => current_time( 'mysql' ),
				'updated_at'    => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Install defaults if absent.
	 *
	 * @return void
	 */
	public static function install_defaults() {
		foreach ( self::defaults() as $key => $value ) {
			if ( '__cbm_missing__' === self::get( $key, '__cbm_missing__' ) ) {
				self::set( $key, $value );
			}
		}
	}
}

