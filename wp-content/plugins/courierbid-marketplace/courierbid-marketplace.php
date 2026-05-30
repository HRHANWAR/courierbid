<?php
/**
 * Plugin Name: CourierBid Marketplace
 * Description: Foundation for a WordPress-based courier bidding marketplace (jobs, bids, payments, payouts, proofs, disputes).
 * Version: 0.1.0
 * Author: CourierBid
 * Text Domain: courierbid-marketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version.
 *
 * @since 0.1.0
 */
define( 'CBM_VERSION', '0.1.0' );

/**
 * Main plugin file path.
 *
 * @since 0.1.0
 */
define( 'CBM_PLUGIN_FILE', __FILE__ );

/**
 * Main plugin directory path.
 *
 * @since 0.1.0
 */
define( 'CBM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Main plugin directory URL.
 *
 * @since 0.1.0
 */
define( 'CBM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin basename.
 *
 * @since 0.1.0
 */
define( 'CBM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Core plugin classes.
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-plugin.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-activator.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-deactivator.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-roles.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-capabilities.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-database.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-settings.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-state-machine.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-permissions.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-money.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-private-files.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-public-data.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-couriers.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-jobs.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-bids.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-delivery.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-disputes.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-stripe.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-payments.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-refunds.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-payouts.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-notifications.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-integrations.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-admin.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-rest-api.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-audit-log.php';
require_once CBM_PLUGIN_DIR . 'includes/class-cbm-helpers.php';

register_activation_hook( CBM_PLUGIN_FILE, array( 'CBM_Activator', 'activate' ) );
register_deactivation_hook( CBM_PLUGIN_FILE, array( 'CBM_Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	function () {
		CBM_Plugin::instance()->init();
	}
);

