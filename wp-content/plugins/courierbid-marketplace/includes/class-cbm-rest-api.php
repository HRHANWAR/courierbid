<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API registration for CourierBid Marketplace (foundation only).
 *
 * @since 0.1.0
 */
class CBM_REST_API {
	/**
	 * Register all REST routes.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			'courierbid/v1',
			'/health',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'health' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/me',
			array(
				'methods'              => 'GET',
				'permission_callback'  => array( __CLASS__, 'permission_logged_in' ),
				'callback'             => array( __CLASS__, 'me' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/summary',
			array(
				'methods'              => 'GET',
				'permission_callback'  => array( __CLASS__, 'permission_admin_summary' ),
				'callback'             => array( __CLASS__, 'admin_summary' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/payout-readiness',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_payouts' ),
				'callback'            => array( __CLASS__, 'admin_payout_readiness' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/disputes',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_disputes' ),
				'callback'            => array( __CLASS__, 'admin_disputes' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/refunds/(?P<id>\d+)/process',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_refunds' ),
				'callback'            => array( __CLASS__, 'process_refund' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/jobs/(?P<id>\d+)/approve-completion',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_jobs' ),
				'callback'            => array( __CLASS__, 'approve_completion' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/jobs/(?P<id>\d+)/release-payout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_payouts' ),
				'callback'            => array( __CLASS__, 'release_payout_gate' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/public/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'public_stats' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/public/faqs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'public_faqs' ),
				'args'                => array(
					'page' => array(
						'type'              => 'string',
						'default'           => 'home',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/public/testimonials',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'public_testimonials' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/public/verification-requirements',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'public_verification_requirements' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/public/live-bids',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'public_live_bids' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/public/quote',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'public_quote' ),
				'args'                => array(
					'pickup_postcode' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'delivery_postcode' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
					'callback'            => array( __CLASS__, 'list_jobs' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'permission_customer' ),
					'callback'            => array( __CLASS__, 'create_job' ),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/feed',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'job_feed' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
					'callback'            => array( __CLASS__, 'get_job' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
					'callback'            => array( __CLASS__, 'update_job' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
					'callback'            => array( __CLASS__, 'cancel_job' ),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/bids',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
					'callback'            => array( __CLASS__, 'list_bids' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'permission_courier' ),
					'callback'            => array( __CLASS__, 'create_bid' ),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/bids/(?P<bid_id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'permission_callback' => array( __CLASS__, 'permission_courier' ),
					'callback'            => array( __CLASS__, 'update_bid' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'permission_callback' => array( __CLASS__, 'permission_courier' ),
					'callback'            => array( __CLASS__, 'withdraw_bid' ),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/bids/(?P<bid_id>\d+)/accept',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_customer' ),
				'callback'            => array( __CLASS__, 'accept_job_bid' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'bid_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/accept-bid',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_customer' ),
				'callback'            => array( __CLASS__, 'accept_bid' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/payment-intent',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_customer' ),
				'callback'            => array( __CLASS__, 'create_payment_intent' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/checkout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_customer' ),
				'callback'            => array( __CLASS__, 'create_payment_intent' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/confirm-pickup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'confirm_pickup' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/confirm-delivery',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'confirm_delivery' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/proof/pickup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'upload_pickup_proof' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/proof/delivery',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'upload_delivery_proof' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/proofs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
				'callback'            => array( __CLASS__, 'list_job_proofs' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/proofs/(?P<proof_id>\d+)/file',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
				'callback'            => array( __CLASS__, 'get_job_proof_file' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'proof_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_customer' ),
				'callback'            => array( __CLASS__, 'complete_job' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/dispute',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_customer' ),
				'callback'            => array( __CLASS__, 'create_dispute' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/jobs/(?P<id>\d+)/disputes',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_logged_in' ),
				'callback'            => array( __CLASS__, 'create_dispute' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'reason' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/couriers/(?P<id>\d+)/verification',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_verification' ),
				'callback'            => array( __CLASS__, 'update_courier_verification' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/courier/profile',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'courier_profile' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/courier/payouts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'courier_payouts' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/courier/deliveries',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'courier_deliveries' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/courier/documents',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'permission_courier' ),
				'callback'            => array( __CLASS__, 'add_courier_document' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/admin/disputes/(?P<id>\d+)/resolve',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_disputes' ),
				'callback'            => array( __CLASS__, 'resolve_dispute' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/integrations/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( __CLASS__, 'permission_manage_integrations' ),
				'callback'            => array( __CLASS__, 'integrations_status' ),
			)
		);

		register_rest_route(
			'courierbid/v1',
			'/webhooks/stripe',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'stripe_webhook' ),
			)
		);
	}

	/**
	 * Public health endpoint.
	 *
	 * @since 0.1.0
	 *
	 * @param WP_REST_Request $request Unused.
	 * @return WP_REST_Response
	 */
	public static function health( $request ) {
		$timestamp = current_time( 'timestamp' );

		return rest_ensure_response(
			array(
				'success' => true,
				'plugin'  => 'CourierBid Marketplace',
				'version' => CBM_VERSION,
				'timestamp' => (int) $timestamp,
			)
		);
	}

	/**
	 * Permission: logged in.
	 *
	 * @since 0.1.0
	 * @return bool
	 */
	public static function permission_logged_in() {
		return is_user_logged_in();
	}

	/**
	 * Permission: customer.
	 *
	 * @return bool
	 */
	public static function permission_customer() {
		return is_user_logged_in() && CBM_Permissions::can_access_customer_portal();
	}

	/**
	 * Permission: courier.
	 *
	 * @return bool
	 */
	public static function permission_courier() {
		return is_user_logged_in() && CBM_Permissions::can_access_courier_portal();
	}

	/**
	 * Logged-in endpoint: return user + CBM capabilities.
	 *
	 * @since 0.1.0
	 * @param WP_REST_Request $request Unused.
	 * @return WP_REST_Response
	 */
	public static function me( $request ) {
		$user = wp_get_current_user();
		if ( ! $user || 0 === (int) $user->ID ) {
			return rest_ensure_response(
				array(
					'success' => false,
					'error'   => 'not_logged_in',
				)
			);
		}

		$roles = isset( $user->roles ) && is_array( $user->roles ) ? array_values( $user->roles ) : array();

		$caps = CBM_Helpers::current_user_cbm_capabilities();

		return rest_ensure_response(
			array(
				'success'     => true,
				'user_id'     => (int) $user->ID,
				'display_name'=> sanitize_text_field( $user->display_name ),
				'roles'       => array_map( 'sanitize_text_field', $roles ),
				'capabilities'=> array_map( 'sanitize_text_field', $caps ),
			)
		);
	}

	/**
	 * Public Figma handoff stats.
	 *
	 * @return WP_REST_Response
	 */
	public static function public_stats() {
		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Public_Data::stats() ) );
	}

	/**
	 * Public FAQ data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function public_faqs( $request ) {
		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Public_Data::faqs( $request->get_param( 'page' ) ) ) );
	}

	/**
	 * Public testimonials.
	 *
	 * @return WP_REST_Response
	 */
	public static function public_testimonials() {
		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Public_Data::testimonials() ) );
	}

	/**
	 * Public courier verification requirements.
	 *
	 * @return WP_REST_Response
	 */
	public static function public_verification_requirements() {
		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Public_Data::verification_requirements() ) );
	}

	/**
	 * Public recent bid ticker.
	 *
	 * @return WP_REST_Response
	 */
	public static function public_live_bids() {
		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Public_Data::live_bids() ) );
	}

	/**
	 * Public quote estimate.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function public_quote( $request ) {
		$quote = CBM_Public_Data::quote( self::request_data( $request ) );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}

		return rest_ensure_response( array( 'success' => true, 'data' => $quote ) );
	}

	/**
	 * Permission: admin summary.
	 *
	 * @since 0.1.0
	 * @return bool
	 */
	public static function permission_admin_summary() {
		return current_user_can( 'cbm_access_admin' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Permission: verification admin.
	 *
	 * @return bool
	 */
	public static function permission_manage_verification() {
		return CBM_Permissions::can_admin( 'cbm_manage_verification' );
	}

	/**
	 * Permission: dispute admin.
	 *
	 * @return bool
	 */
	public static function permission_manage_disputes() {
		return CBM_Permissions::can_admin( 'cbm_manage_disputes' );
	}

	/**
	 * Permission: refund/payment admin.
	 *
	 * @return bool
	 */
	public static function permission_manage_refunds() {
		return CBM_Permissions::can_admin( 'cbm_manage_payments' ) || CBM_Permissions::can_admin( 'cbm_manage_disputes' );
	}

	/**
	 * Permission: job admin.
	 *
	 * @return bool
	 */
	public static function permission_manage_jobs() {
		return CBM_Permissions::can_admin( 'cbm_manage_jobs' );
	}

	/**
	 * Permission: integration/finance admin.
	 *
	 * @return bool
	 */
	public static function permission_manage_integrations() {
		return CBM_Permissions::can_admin( 'cbm_manage_settings' ) || CBM_Permissions::can_admin( 'cbm_manage_payments' );
	}

	/**
	 * Permission: payout admin.
	 *
	 * @return bool
	 */
	public static function permission_manage_payouts() {
		return CBM_Permissions::can_admin( 'cbm_manage_payouts' );
	}

	/**
	 * Admin-only endpoint: placeholder counts from database tables.
	 *
	 * @since 0.1.0
	 * @param WP_REST_Request $request Unused.
	 * @return WP_REST_Response
	 */
	public static function admin_summary( $request ) {
		global $wpdb;

		$tables = array(
			'jobs'      => $wpdb->prefix . 'cbm_jobs',
			'bids'      => $wpdb->prefix . 'cbm_bids',
			'couriers'  => null, // Not a DB table in Phase 1; derived from user role in later phases.
			'payments'  => $wpdb->prefix . 'cbm_payments',
			'payouts'   => $wpdb->prefix . 'cbm_payouts',
			'disputes'  => $wpdb->prefix . 'cbm_disputes',
		);

		$counts = array(
			'jobs' => 0,
			'bids' => 0,
			'couriers' => 0,
			'payments' => 0,
			'payouts' => 0,
			'disputes' => 0,
		);

		$counts['couriers'] = CBM_Helpers::count_users_by_role( 'cbm_courier' );

		// If schema isn't installed yet, these queries may fail; we treat failures as zero.
		foreach ( $tables as $key => $table ) {
			if ( null === $table ) {
				continue;
			}
			$suffix = str_replace( $wpdb->prefix, '', $table );
			$counts[ $key ] = CBM_Database::count_table_rows( $suffix );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'     => $counts,
			)
		);
	}

	public static function admin_payout_readiness( $request ) {
		$result = CBM_Payouts::admin_payout_readiness_list();
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function admin_disputes( $request ) {
		$result = CBM_Disputes::admin_list();
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function approve_completion( $request ) {
		$result = CBM_Delivery::approve_completion_by_admin( absint( $request['id'] ), self::request_data( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function process_refund( $request ) {
		$result = CBM_Refunds::process_test_refund( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function release_payout_gate( $request ) {
		$result = CBM_Payouts::release_payout_gate( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/**
	 * List jobs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_jobs( $request ) {
		$jobs = CBM_Jobs::list( $request->get_params() );
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array_map( array( 'CBM_Jobs', 'prepare_for_response' ), $jobs ),
			)
		);
	}

	/**
	 * Create job.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_job( $request ) {
		$job_id = CBM_Jobs::create( self::request_data( $request ) );
		if ( is_wp_error( $job_id ) ) {
			return $job_id;
		}

		return rest_ensure_response( array( 'success' => true, 'job_id' => (int) $job_id ) );
	}

	/**
	 * Get job.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_job( $request ) {
		$job = CBM_Jobs::get( absint( $request['id'] ) );
		if ( ! $job ) {
			return new WP_Error( 'cbm_not_found', __( 'Job not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}
		$courier_can_view_open_job = CBM_Permissions::courier_can_bid() && in_array( $job->status, CBM_State_Machine::bid_accept_ready_job_statuses(), true );
		if ( ! CBM_Permissions::can_read_job( $job ) && ! $courier_can_view_open_job ) {
			return new WP_Error( 'cbm_forbidden', __( 'You cannot view this job.', 'courierbid-marketplace' ), array( 'status' => 403 ) );
		}

		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Jobs::prepare_for_response( $job ) ) );
	}

	public static function update_job( $request ) {
		$result = CBM_Jobs::update( absint( $request['id'] ), self::request_data( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true ) );
	}

	public static function cancel_job( $request ) {
		$result = CBM_Jobs::cancel( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true ) );
	}

	public static function job_feed( $request ) {
		$jobs = CBM_Bids::job_feed( $request->get_params() );
		if ( is_wp_error( $jobs ) ) {
			return $jobs;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => array_map( array( 'CBM_Jobs', 'prepare_for_response' ), $jobs ) ) );
	}

	public static function list_bids( $request ) {
		$bids = CBM_Bids::list_for_job( absint( $request['id'] ) );
		if ( is_wp_error( $bids ) ) {
			return $bids;
		}
		return rest_ensure_response( array( 'success' => true, 'data' => array_map( array( 'CBM_Bids', 'prepare_for_response' ), $bids ) ) );
	}

	public static function create_bid( $request ) {
		$bid_id = CBM_Bids::create( absint( $request['id'] ), self::request_data( $request ) );
		return is_wp_error( $bid_id ) ? $bid_id : rest_ensure_response( array( 'success' => true, 'bid_id' => (int) $bid_id ) );
	}

	public static function update_bid( $request ) {
		$result = CBM_Bids::update( absint( $request['bid_id'] ), self::request_data( $request ), absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true ) );
	}

	public static function withdraw_bid( $request ) {
		$result = CBM_Bids::withdraw( absint( $request['bid_id'] ), absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true ) );
	}

	public static function accept_bid( $request ) {
		$params = self::request_data( $request );
		$result = CBM_Jobs::accept_bid( absint( $request['id'] ), absint( $params['bid_id'] ?? 0 ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function accept_job_bid( $request ) {
		$result = CBM_Jobs::accept_bid( absint( $request['id'] ), absint( $request['bid_id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function create_payment_intent( $request ) {
		$result = CBM_Payments::create_checkout_intent( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function confirm_pickup( $request ) {
		$result = CBM_Delivery::confirm_pickup( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true ) );
	}

	public static function confirm_delivery( $request ) {
		$result = CBM_Delivery::confirm_delivery( absint( $request['id'] ), self::request_data( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true ) );
	}

	public static function upload_pickup_proof( $request ) {
		$result = CBM_Delivery::upload_pickup_proof( absint( $request['id'] ), self::request_data( $request ), self::proof_file_from_request( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function upload_delivery_proof( $request ) {
		$result = CBM_Delivery::upload_delivery_proof( absint( $request['id'] ), self::request_data( $request ), self::proof_file_from_request( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function list_job_proofs( $request ) {
		$result = CBM_Delivery::list_proofs_for_job( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function get_job_proof_file( $request ) {
		$result = CBM_Delivery::get_proof_file( absint( $request['id'] ), absint( $request['proof_id'] ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function complete_job( $request ) {
		$result = CBM_Delivery::complete_by_customer( absint( $request['id'] ), self::request_data( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function create_dispute( $request ) {
		$dispute_id = CBM_Disputes::create( absint( $request['id'] ), self::request_data( $request ) );
		return is_wp_error( $dispute_id ) ? $dispute_id : rest_ensure_response( array( 'success' => true, 'dispute_id' => (int) $dispute_id ) );
	}

	public static function update_courier_verification( $request ) {
		$params = self::request_data( $request );
		$result = CBM_Couriers::update_verification_status( absint( $request['id'] ), sanitize_key( $params['status'] ?? '' ), sanitize_textarea_field( wp_unslash( $params['reason'] ?? '' ) ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true ) );
	}

	public static function courier_profile( $request ) {
		CBM_Couriers::ensure_profile( get_current_user_id() );
		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Couriers::prepare_profile_response( CBM_Couriers::get_profile( get_current_user_id() ) ) ) );
	}

	public static function courier_deliveries( $request ) {
		$result = CBM_Delivery::list_for_current_courier();
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function courier_payouts( $request ) {
		$result = CBM_Payouts::courier_payouts_for_current_user();
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function add_courier_document( $request ) {
		$document_id = CBM_Couriers::add_document_reference( get_current_user_id(), self::request_data( $request ) );
		return is_wp_error( $document_id ) ? $document_id : rest_ensure_response( array( 'success' => true, 'document_id' => (int) $document_id ) );
	}

	public static function resolve_dispute( $request ) {
		$params = self::request_data( $request );
		$notes = $params['reason'] ?? $params['notes'] ?? $params['note'] ?? '';
		$result = CBM_Disputes::resolve( absint( $request['id'] ), sanitize_key( $params['outcome'] ?? '' ), sanitize_textarea_field( wp_unslash( $notes ) ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	public static function integrations_status( $request ) {
		return rest_ensure_response( array( 'success' => true, 'data' => CBM_Integrations::status() ) );
	}

	public static function stripe_webhook( $request ) {
		$payload = $request->get_body();
		$signature = $request->get_header( 'stripe-signature' );
		$secret = CBM_Stripe::webhook_secret();

		if ( '' === $secret ) {
			return new WP_Error( 'cbm_stripe_not_configured', __( 'Stripe webhook secret is not configured.', 'courierbid-marketplace' ), array( 'status' => 501 ) );
		}

		if ( ! CBM_Stripe::verify_webhook_signature( $payload, $signature, $secret ) ) {
			return new WP_Error( 'cbm_invalid_signature', __( 'Invalid Stripe webhook signature.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$result = CBM_Payments::process_stripe_webhook_payload( $payload );
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'success' => true, 'data' => $result ) );
	}

	/**
	 * Read REST request data from JSON or normal body params.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private static function request_data( $request ) {
		$json = $request->get_json_params();
		if ( is_array( $json ) && ! empty( $json ) ) {
			return $json;
		}

		$body = $request->get_body_params();
		if ( is_array( $body ) && ! empty( $body ) ) {
			return $body;
		}

		$params = $request->get_params();
		return is_array( $params ) ? $params : array();
	}

	/**
	 * Get the proof upload file from a multipart REST request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private static function proof_file_from_request( $request ) {
		$files = $request->get_file_params();
		if ( isset( $files['proof_file'] ) && is_array( $files['proof_file'] ) ) {
			return $files['proof_file'];
		}
		if ( isset( $files['file'] ) && is_array( $files['file'] ) ) {
			return $files['file'];
		}
		return array();
	}
}

