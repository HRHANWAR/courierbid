<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database layer: creates/updates custom tables using dbDelta.
 *
 * @since 0.1.0
 */
class CBM_Database {
	/**
	 * Option name that indicates schema version.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const DB_VERSION_OPTION = 'cbm_db_version';

	/**
	 * Current DB schema version.
	 *
	 * @since 0.1.0
	 * @var int
	 */
	const DB_VERSION = 4;

	/**
	 * Run database migrations.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function migrate() {
		global $wpdb;

		// Ensure dbDelta exists.
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$migrations = glob( CBM_PLUGIN_DIR . 'database/migrations/*.sql' );
		if ( empty( $migrations ) ) {
			return;
		}

		sort( $migrations );

		$prefix = $wpdb->prefix;

		foreach ( $migrations as $sql_file ) {
			$sql = file_get_contents( $sql_file );
			if ( false === $sql ) {
				continue;
			}

			$sql = str_replace( '%%WP_PREFIX%%', $prefix, $sql );
			$sql = preg_replace( '/^\s*--.*$/m', '', $sql );
			if ( empty( trim( $sql ) ) ) {
				continue;
			}
			dbDelta( $sql );
		}

		// Mark migration version.
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Check whether a custom table exists.
	 *
	 * @since 0.1.0
	 *
	 * @param string $table_name Full table name.
	 * @return bool
	 */
	public static function table_exists( $table_name ) {
		global $wpdb;

		$table_name = sanitize_key( str_replace( $wpdb->prefix, '', (string) $table_name ) );
		if ( '' === $table_name ) {
			return false;
		}

		$full_table = $wpdb->prefix . $table_name;
		$found      = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table ) );

		return $found === $full_table;
	}

	/**
	 * Count rows in a known CourierBid table.
	 *
	 * @since 0.1.0
	 *
	 * @param string $table_suffix Table suffix without WordPress prefix.
	 * @return int
	 */
	public static function count_table_rows( $table_suffix ) {
		global $wpdb;

		$table_suffix = sanitize_key( (string) $table_suffix );
		if ( 0 !== strpos( $table_suffix, 'cbm_' ) ) {
			return 0;
		}

		$table = $wpdb->prefix . $table_suffix;
		if ( ! self::table_exists( $table ) ) {
			return 0;
		}

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table is sanitized and whitelisted by prefix.
	}
}

