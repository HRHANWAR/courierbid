<?php
/**
 * Static Page 4 screens for the CourierBid theme.
 *
 * @package CourierBid_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the internal page shortcode used by WordPress page routes.
 *
 * @return void
 */
function courierbid_register_internal_page_shortcode() {
	add_shortcode( 'courierbid_internal_page', 'courierbid_render_internal_page_shortcode' );
}
add_action( 'init', 'courierbid_register_internal_page_shortcode' );
add_action( 'template_redirect', 'courierbid_process_email_verification', 0 );
add_action( 'template_redirect', 'courierbid_process_frontend_auth' );
add_action( 'template_redirect', 'courierbid_internal_maybe_render_route', 1 );
add_filter( 'redirect_canonical', 'courierbid_internal_disable_canonical_redirect', 10, 2 );
add_action( 'wp_head', 'courierbid_output_public_seo', 1 );

/**
 * Process the custom frontend login form before page output starts.
 *
 * @return void
 */
function courierbid_process_frontend_auth() {
	if ( is_admin() || wp_doing_ajax() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}

	$action = isset( $_POST['courierbid_auth_action'] ) ? sanitize_key( wp_unslash( $_POST['courierbid_auth_action'] ) ) : '';
	if ( 'login' === $action ) {
		courierbid_process_frontend_login();
	}

	if ( 'register' === $action ) {
		courierbid_process_frontend_register();
	}

	if ( 'forgot-password' === $action ) {
		courierbid_process_frontend_forgot_password();
	}

	if ( 'resend-verification' === $action ) {
		courierbid_process_frontend_resend_verification();
	}
}

/**
 * Process the custom frontend login form before page output starts.
 *
 * @return void
 */
function courierbid_process_frontend_login() {
	$redirect_base = home_url( '/login/' );
	$user_login    = isset( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : '';

	if ( courierbid_login_rate_limited( $user_login ) ) {
		courierbid_record_auth_audit( 0, 'login_rate_limited', array( 'login' => $user_login ) );
		wp_safe_redirect( add_query_arg( 'login_error', 'rate_limited', $redirect_base ) );
		exit;
	}

	$nonce         = isset( $_POST['courierbid_login_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['courierbid_login_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'courierbid_frontend_login' ) ) {
		courierbid_record_login_failure( $user_login, 'security' );
		wp_safe_redirect( add_query_arg( 'login_error', 'security', $redirect_base ) );
		exit;
	}

	$creds = array(
		'user_login'    => $user_login,
		'user_password' => isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '',
		'remember'      => ! empty( $_POST['rememberme'] ),
	);

	$user = wp_signon( $creds, is_ssl() );
	if ( is_wp_error( $user ) ) {
		courierbid_record_login_failure( $user_login, 'invalid' );
		wp_safe_redirect( add_query_arg( 'login_error', 'invalid', $redirect_base ) );
		exit;
	}

	courierbid_clear_login_rate_limit( $user_login );
	courierbid_record_auth_audit( (int) $user->ID, 'login_success', array() );

	$requested_redirect = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : '';
	$redirect_to        = $requested_redirect ? wp_validate_redirect( $requested_redirect, '' ) : '';

	wp_safe_redirect( $redirect_to ? $redirect_to : courierbid_login_redirect_for_user( $user ) );
	exit;
}

/**
 * Process frontend registration.
 *
 * @return void
 */
function courierbid_process_frontend_register() {
	$redirect_base = home_url( '/register/' );
	$nonce         = isset( $_POST['courierbid_register_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['courierbid_register_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'courierbid_frontend_register' ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'security', $redirect_base ) );
		exit;
	}

	$email            = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$full_name        = isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '';
	$password         = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
	$password_confirm = isset( $_POST['password_confirm'] ) ? (string) wp_unslash( $_POST['password_confirm'] ) : '';
	$role             = isset( $_POST['account_role'] ) ? sanitize_key( wp_unslash( $_POST['account_role'] ) ) : 'customer';
	$user_role        = 'courier' === $role ? 'cbm_courier' : 'cbm_customer';
	$redirect_base    = add_query_arg( 'role', 'courier' === $role ? 'courier' : 'customer', $redirect_base );

	if ( ! is_email( $email ) || '' === $full_name || strlen( $password ) < 8 || $password !== $password_confirm || empty( $_POST['terms'] ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'invalid_register', $redirect_base ) );
		exit;
	}

	if ( email_exists( $email ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'email_exists', $redirect_base ) );
		exit;
	}

	$email_parts = explode( '@', $email );
	$user_login  = sanitize_user( (string) $email_parts[0], true ) . '_' . wp_generate_password( 4, false, false );

	$user_id = wp_insert_user(
		array(
			'user_login'   => $user_login,
			'user_email'   => $email,
			'user_pass'    => $password,
			'display_name' => $full_name,
			'role'         => $user_role,
		)
	);

	if ( is_wp_error( $user_id ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'register_failed', $redirect_base ) );
		exit;
	}

	if ( ! empty( $_POST['phone'] ) ) {
		update_user_meta( $user_id, 'cbm_phone', sanitize_text_field( wp_unslash( $_POST['phone'] ) ) );
	}
	update_user_meta( $user_id, 'cbm_marketing_opt_in', empty( $_POST['marketing_opt_in'] ) ? '0' : '1' );
	update_user_meta( $user_id, 'cbm_email_verified', '0' );
	update_user_meta( $user_id, 'cbm_post_verify_redirect', 'cbm_courier' === $user_role ? home_url( '/courier/onboarding/' ) : home_url( '/customer-dashboard/' ) );
	courierbid_send_verification_email( (int) $user_id );

	if ( 'cbm_courier' === $user_role && class_exists( 'CBM_Couriers' ) ) {
		CBM_Couriers::ensure_profile( (int) $user_id );
	}

	courierbid_record_auth_audit( (int) $user_id, 'register_success', array( 'role' => $user_role ) );
	wp_safe_redirect( add_query_arg( array( 'auth_status' => 'registered', 'email' => rawurlencode( $email ) ), home_url( '/verify-email/' ) ) );
	exit;
}

/**
 * Process password reset request.
 *
 * @return void
 */
function courierbid_process_frontend_forgot_password() {
	$redirect_base = home_url( '/forgot-password/' );
	$nonce         = isset( $_POST['courierbid_forgot_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['courierbid_forgot_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'courierbid_frontend_forgot_password' ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'security', $redirect_base ) );
		exit;
	}

	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	if ( ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'invalid_email', $redirect_base ) );
		exit;
	}

	if ( courierbid_auth_throttle_limited( 'forgot_ip', courierbid_request_ip(), 3, HOUR_IN_SECONDS ) || courierbid_auth_throttle_limited( 'forgot_email', $email, 3, HOUR_IN_SECONDS ) ) {
		courierbid_record_auth_audit( 0, 'password_reset_rate_limited', array( 'email' => $email ) );
		wp_safe_redirect( add_query_arg( 'auth_status', 'reset_limited', $redirect_base ) );
		exit;
	}

	courierbid_auth_throttle_increment( 'forgot_ip', courierbid_request_ip(), HOUR_IN_SECONDS );
	courierbid_auth_throttle_increment( 'forgot_email', $email, HOUR_IN_SECONDS );

	$_POST['user_login'] = $email;
	$result             = retrieve_password();
	courierbid_record_auth_audit( 0, is_wp_error( $result ) ? 'password_reset_failed' : 'password_reset_requested', array( 'email' => $email ) );

	wp_safe_redirect( add_query_arg( 'auth_status', 'reset_sent', $redirect_base ) );
	exit;
}

/**
 * Process verification email resend.
 *
 * @return void
 */
function courierbid_process_frontend_resend_verification() {
	$redirect_base = home_url( '/verify-email/' );
	$nonce         = isset( $_POST['courierbid_resend_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['courierbid_resend_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'courierbid_frontend_resend_verification' ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'security', $redirect_base ) );
		exit;
	}

	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	if ( ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'auth_status', 'invalid_email', $redirect_base ) );
		exit;
	}

	$user = get_user_by( 'email', $email );
	if ( $user && '1' !== get_user_meta( $user->ID, 'cbm_email_verified', true ) ) {
		if ( courierbid_auth_throttle_limited( 'verify_resend', $email, 3, HOUR_IN_SECONDS ) || courierbid_auth_throttle_limited( 'verify_resend_day', $email, 5, DAY_IN_SECONDS ) ) {
			wp_safe_redirect( add_query_arg( 'auth_status', 'resend_limited', $redirect_base ) );
			exit;
		}
		courierbid_auth_throttle_increment( 'verify_resend', $email, HOUR_IN_SECONDS );
		courierbid_auth_throttle_increment( 'verify_resend_day', $email, DAY_IN_SECONDS );
		courierbid_send_verification_email( (int) $user->ID );
		courierbid_record_auth_audit( (int) $user->ID, 'verification_resent', array() );
	}

	wp_safe_redirect( add_query_arg( 'auth_status', 'verification_sent', $redirect_base ) );
	exit;
}

/**
 * Verify an email token from /verify-email/.
 *
 * @return void
 */
function courierbid_process_email_verification() {
	if ( is_admin() || wp_doing_ajax() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	if ( 'verify-email' !== courierbid_internal_screen_from_path( courierbid_internal_current_path() ) ) {
		return;
	}

	$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
	$token   = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
	if ( ! $user_id || '' === $token ) {
		return;
	}

	$stored = (string) get_user_meta( $user_id, 'cbm_email_verification_token', true );
	$expires = (int) get_user_meta( $user_id, 'cbm_email_verification_expires', true );
	if ( $stored && hash_equals( $stored, $token ) && $expires >= time() ) {
		update_user_meta( $user_id, 'cbm_email_verified', '1' );
		delete_user_meta( $user_id, 'cbm_email_verification_token' );
		delete_user_meta( $user_id, 'cbm_email_verification_expires' );
		courierbid_record_auth_audit( $user_id, 'email_verified', array() );
		$redirect_to = get_user_meta( $user_id, 'cbm_post_verify_redirect', true );
		$redirect_to = $redirect_to ? wp_validate_redirect( (string) $redirect_to, home_url( '/' ) ) : home_url( '/' );
		if ( get_current_user_id() === $user_id ) {
			wp_safe_redirect( $redirect_to );
		} else {
			wp_safe_redirect( add_query_arg( array( 'auth_status' => 'verified', 'redirect_to' => rawurlencode( $redirect_to ) ), home_url( '/login/' ) ) );
		}
		exit;
	}

	wp_safe_redirect( add_query_arg( 'auth_status', $expires && $expires < time() ? 'verification_expired' : 'invalid_verification', home_url( '/verify-email/' ) ) );
	exit;
}

/**
 * Resolve a safe post-login redirect based on marketplace role/capability.
 *
 * @param WP_User $user Authenticated user.
 * @return string
 */
function courierbid_login_redirect_for_user( $user ) {
	if ( user_can( $user, 'manage_options' ) || user_can( $user, 'cbm_access_admin' ) ) {
		return home_url( '/admin-dashboard/' );
	}

	if ( user_can( $user, 'cbm_access_courier_portal' ) ) {
		return home_url( '/courier-dashboard/' );
	}

	if ( user_can( $user, 'cbm_access_customer_portal' ) ) {
		return home_url( '/customer-dashboard/' );
	}

	return home_url( '/' );
}

/**
 * Build a privacy-aware rate limit key.
 *
 * @param string $login Login identifier.
 * @return string
 */
function courierbid_login_rate_key( $login ) {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	return 'cb_login_' . md5( strtolower( $login ) . '|' . $ip );
}

/**
 * Whether login attempts are temporarily blocked.
 *
 * @param string $login Login identifier.
 * @return bool
 */
function courierbid_login_rate_limited( $login ) {
	$attempts = (int) get_transient( courierbid_login_rate_key( $login ) );
	return $attempts >= 5;
}

/**
 * Record failed login and audit event.
 *
 * @param string $login Login identifier.
 * @param string $reason Reason key.
 * @return void
 */
function courierbid_record_login_failure( $login, $reason ) {
	$key      = courierbid_login_rate_key( $login );
	$attempts = (int) get_transient( $key );
	set_transient( $key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
	courierbid_record_auth_audit( 0, 'login_failed', array( 'login' => $login, 'reason' => $reason ) );
}

/**
 * Clear failed login throttle after success.
 *
 * @param string $login Login identifier.
 * @return void
 */
function courierbid_clear_login_rate_limit( $login ) {
	delete_transient( courierbid_login_rate_key( $login ) );
}

/**
 * Current request IP.
 *
 * @return string
 */
function courierbid_request_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
}

/**
 * Auth throttle transient key.
 *
 * @param string $scope Scope.
 * @param string $identifier Identifier.
 * @return string
 */
function courierbid_auth_throttle_key( $scope, $identifier ) {
	return 'cb_auth_' . sanitize_key( $scope ) . '_' . md5( strtolower( (string) $identifier ) );
}

/**
 * Whether an auth throttle is exceeded.
 *
 * @param string $scope Scope.
 * @param string $identifier Identifier.
 * @param int    $limit Limit.
 * @param int    $ttl TTL.
 * @return bool
 */
function courierbid_auth_throttle_limited( $scope, $identifier, $limit, $ttl ) {
	$key   = courierbid_auth_throttle_key( $scope, $identifier );
	$count = (int) get_transient( $key );
	if ( $count >= $limit ) {
		return true;
	}

	return false;
}

/**
 * Increment auth throttle.
 *
 * @param string $scope Scope.
 * @param string $identifier Identifier.
 * @param int    $ttl TTL.
 * @return void
 */
function courierbid_auth_throttle_increment( $scope, $identifier, $ttl ) {
	$key   = courierbid_auth_throttle_key( $scope, $identifier );
	$count = (int) get_transient( $key );
	set_transient( $key, $count + 1, $ttl );
}

/**
 * Record auth-related audit events when the plugin audit table is available.
 *
 * @param int                  $user_id User ID.
 * @param string               $action Action key.
 * @param array<string,string> $context Sanitized context.
 * @return void
 */
function courierbid_record_auth_audit( $user_id, $action, $context ) {
	if ( ! class_exists( 'CBM_Audit_Log' ) ) {
		return;
	}

	$parts = array();
	foreach ( $context as $key => $value ) {
		$parts[] = sanitize_key( $key ) . '=' . sanitize_text_field( (string) $value );
	}

	CBM_Audit_Log::log(
		'auth_' . sanitize_key( $action ),
		'auth',
		$user_id > 0 ? $user_id : null,
		trim( 'Frontend auth event. ' . implode( '; ', $parts ) ),
		$user_id > 0 ? $user_id : null
	);
}

/**
 * Send email verification link to a new user.
 *
 * @param int $user_id User ID.
 * @return void
 */
function courierbid_send_verification_email( $user_id ) {
	$user = get_user_by( 'id', $user_id );
	if ( ! $user ) {
		return;
	}

	$token = wp_generate_password( 32, false, false );
	update_user_meta( $user_id, 'cbm_email_verification_token', $token );
	update_user_meta( $user_id, 'cbm_email_verification_expires', time() + DAY_IN_SECONDS );

	$link = add_query_arg(
		array(
			'user'  => $user_id,
			'token' => rawurlencode( $token ),
		),
		home_url( '/verify-email/' )
	);

	wp_mail(
		$user->user_email,
		__( 'Verify your CourierBid email', 'courierbid-theme' ),
		sprintf(
			/* translators: %s: verification link. */
			__( "Welcome to CourierBid.\n\nVerify your email address here: %s", 'courierbid-theme' ),
			$link
		)
	);
}

/**
 * Login page status copy.
 *
 * @return array{tone:string,message:string}|null
 */
function courierbid_login_status() {
	$error = isset( $_GET['login_error'] ) ? sanitize_key( wp_unslash( $_GET['login_error'] ) ) : '';
	if ( 'security' === $error ) {
		return array( 'tone' => 'error', 'message' => 'Your session expired. Please try signing in again.' );
	}

	if ( 'invalid' === $error ) {
		return array( 'tone' => 'error', 'message' => 'Incorrect email/username or password. Please try again.' );
	}

	if ( 'rate_limited' === $error ) {
		return array( 'tone' => 'error', 'message' => 'Too many failed sign-in attempts. Please wait 15 minutes and try again.' );
	}

	$status = isset( $_GET['auth_status'] ) ? sanitize_key( wp_unslash( $_GET['auth_status'] ) ) : '';
	if ( 'verified' === $status ) {
		return array( 'tone' => 'success', 'message' => 'Email verified. You can now sign in.' );
	}

	if ( isset( $_GET['loggedout'] ) ) {
		return array( 'tone' => 'success', 'message' => 'You have been signed out.' );
	}

	return null;
}

/**
 * Auth page status copy.
 *
 * @return array{tone:string,message:string}|null
 */
function courierbid_auth_status() {
	$status = isset( $_GET['auth_status'] ) ? sanitize_key( wp_unslash( $_GET['auth_status'] ) ) : '';
	$messages = array(
		'security'             => array( 'tone' => 'error', 'message' => 'Your session expired. Please try again.' ),
		'invalid_register'     => array( 'tone' => 'error', 'message' => 'Please complete all required fields, accept the terms, and use matching passwords of at least 8 characters.' ),
		'email_exists'         => array( 'tone' => 'error', 'message' => 'An account already exists for that email address. Try signing in instead.' ),
		'register_failed'      => array( 'tone' => 'error', 'message' => 'We could not create your account. Please try again.' ),
		'registered'           => array( 'tone' => 'success', 'message' => 'Account created. Please check your email to verify your address.' ),
		'invalid_email'        => array( 'tone' => 'error', 'message' => 'Enter a valid email address.' ),
		'reset_sent'           => array( 'tone' => 'success', 'message' => 'If an account exists for that email, a reset link has been sent.' ),
		'reset_limited'        => array( 'tone' => 'error', 'message' => 'Too many password reset requests. Please wait before trying again.' ),
		'invalid_verification' => array( 'tone' => 'error', 'message' => 'That verification link is invalid or has already been used.' ),
		'verification_expired' => array( 'tone' => 'error', 'message' => 'That verification link has expired. Request a new verification email.' ),
		'verification_sent'    => array( 'tone' => 'success', 'message' => 'If an unverified account exists, a new verification email has been sent.' ),
		'resend_limited'       => array( 'tone' => 'error', 'message' => 'Too many verification email requests. Please wait before trying again.' ),
	);

	return $messages[ $status ] ?? null;
}

/**
 * SEO metadata for visible Figma public/auth pages.
 *
 * @return array<string,array<string,mixed>>
 */
function courierbid_seo_map() {
	return array(
		'home'              => array( 'title' => 'CourierBid - Courier Bidding Marketplace UK | Compare Courier Quotes', 'description' => 'Post your UK delivery job free and receive competitive bids from verified couriers. Compare prices, ratings, and ETAs. Secure Stripe payment. No subscription.', 'schema' => array( 'WebSite', 'LocalBusiness', 'AggregateRating', 'FAQPage' ) ),
		'how-it-works'      => array( 'title' => 'How CourierBid Works | Delivery Bidding Marketplace', 'description' => 'Post a delivery job, receive bids from verified couriers, pay securely, and track pickup through delivery.', 'schema' => array( 'HowTo' ) ),
		'for-customers'     => array( 'title' => 'Courier Delivery For Customers | Save On UK Courier Quotes', 'description' => 'Compare courier bids by price, ETA, courier rating, and suitability before choosing the best delivery option.', 'schema' => array( 'Service', 'FAQPage' ) ),
		'for-couriers'      => array( 'title' => 'Courier Jobs UK | Bid On Delivery Work With CourierBid', 'description' => 'Verified couriers can browse jobs, set bid prices, upload proof, and receive payouts after completion checks.', 'schema' => array( 'JobPosting', 'HowTo', 'FAQPage' ) ),
		'pricing'           => array( 'title' => 'CourierBid Pricing | No Subscription, Transparent Commission', 'description' => 'Customers post jobs free. Couriers keep the accepted bid minus the platform commission shown before payout.', 'schema' => array( 'FAQPage' ) ),
		'trust-and-safety'  => array( 'title' => 'Trust And Safety | Verified Courier Marketplace UK', 'description' => 'CourierBid protects deliveries with verified couriers, secure payments, proof workflows, and dispute review.', 'schema' => array( 'Service' ) ),
		'about'             => array( 'title' => 'About CourierBid | UK Courier Marketplace', 'description' => 'CourierBid is building a fairer marketplace for customers and verified couriers across UK delivery routes.', 'schema' => array( 'Organization' ) ),
		'contact'           => array( 'title' => 'Contact CourierBid | Customer And Courier Support', 'description' => 'Contact CourierBid for customer support, courier help, business enquiries, press, and marketplace questions.', 'schema' => array( 'ContactPage' ) ),
		'faq'               => array( 'title' => 'CourierBid FAQ | Delivery Marketplace Questions', 'description' => 'Answers about posting jobs, courier bidding, payment, tracking, proof of delivery, disputes, and payouts.', 'schema' => array( 'FAQPage' ) ),
		'blog'              => array( 'title' => 'CourierBid Blog | Courier Guides And Delivery Tips', 'description' => 'Guides for customers, couriers, and businesses using courier bidding and tracked delivery workflows.', 'schema' => array( 'Blog', 'ItemList' ) ),
		'blog-article'      => array( 'title' => 'How To Save On Courier Delivery | CourierBid', 'description' => 'Learn how competitive courier bidding can reduce delivery costs while preserving courier verification and tracking.', 'schema' => array( 'BlogPosting' ) ),
		'help'              => array( 'title' => 'CourierBid Help Centre | Delivery Support', 'description' => 'Browse help topics for posting jobs, comparing bids, payments, tracking, proof uploads, and disputes.', 'schema' => array( 'WebPage' ) ),
		'terms'             => array( 'title' => 'Terms And Conditions | CourierBid', 'description' => 'CourierBid marketplace terms for customers, couriers, payments, disputes, proof, and payouts.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'privacy'           => array( 'title' => 'Privacy Policy | CourierBid', 'description' => 'CourierBid privacy policy for account data, delivery data, payment references, documents, and support workflows.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'cookies'           => array( 'title' => 'Cookie Policy | CourierBid', 'description' => 'CourierBid cookie policy for essential cookies, preferences, analytics, and third-party payment services.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'tracking'          => array( 'title' => 'Track A Delivery | CourierBid', 'description' => 'Track CourierBid delivery status through safe, permission-aware delivery updates. Public live tracking remains disabled until secure lookup rules are complete.', 'schema' => array( 'WebPage' ) ),
		'tracking-result'   => array( 'title' => 'Delivery Tracking Status | CourierBid', 'description' => 'CourierBid delivery tracking status screen for safe demo and QA states.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'login'             => array( 'title' => 'Sign In | CourierBid', 'description' => 'Sign in to your CourierBid customer, courier, or admin account.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'register'          => array( 'title' => 'Create Account | CourierBid', 'description' => 'Create a CourierBid customer or courier account.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'forgot-password'   => array( 'title' => 'Reset Password | CourierBid', 'description' => 'Request a secure CourierBid password reset link.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'verify-email'      => array( 'title' => 'Verify Email | CourierBid', 'description' => 'Verify your email address to complete CourierBid account setup.', 'noindex' => true, 'schema' => array( 'WebPage' ) ),
		'same-day-courier'  => array( 'title' => 'Same-Day Courier Service | Compare & Book Online | CourierBid', 'description' => 'Post your delivery job and get bids from verified same-day couriers in your area. Compare prices, ratings, and ETAs. Book in minutes.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'same-day,express-delivery' ),
		'parcel-delivery'   => array( 'title' => 'Parcel Delivery Quotes From Verified Couriers | CourierBid', 'description' => 'Send parcels across the UK. Verified couriers bid for your job, you compare prices and choose. Secure payment. GPS tracking.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'parcel,small-delivery' ),
		'pallet-delivery'   => array( 'title' => 'Pallet Delivery Quotes For Business Freight | CourierBid', 'description' => 'Compare pallet delivery bids from freight-ready verified couriers with suitable vehicles, proof, and tracked handover.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'pallet,freight' ),
		'freight-delivery'  => array( 'title' => 'Freight Delivery Bids For Commercial Routes | CourierBid', 'description' => 'Post commercial freight delivery jobs and compare bids by price, vehicle, rating, and timing.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'freight,large-cargo' ),
		'multi-drop-delivery' => array( 'title' => 'Multi-Drop Delivery Service | CourierBid', 'description' => 'Plan multi-drop delivery routes and compare bids from verified couriers with suitable vehicles and route capacity.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'multi-drop,route-delivery' ),
		'business-courier-accounts' => array( 'title' => 'Business Courier Accounts | CourierBid', 'description' => 'Use CourierBid for recurring business courier work, invoice-ready jobs, and transparent delivery bid comparison.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'business-courier,commercial-delivery' ),
		'courier-jobs'      => array( 'title' => 'Courier Jobs Near You | Find Delivery Work | CourierBid', 'description' => 'Apply as a verified courier to browse delivery jobs near you and set your own bid prices.', 'schema' => array( 'JobPosting', 'FAQPage' ), 'service_type' => 'courier-jobs' ),
		'van-driver-jobs'   => array( 'title' => 'Van Driver Jobs UK | CourierBid', 'description' => 'Find van courier jobs from customers posting parcel, pallet, large item, and same-day delivery work.', 'schema' => array( 'JobPosting', 'FAQPage' ), 'service_type' => 'van-driver-jobs' ),
		'self-employed-courier' => array( 'title' => 'Self-Employed Courier Work UK | CourierBid', 'description' => 'Join CourierBid as a self-employed courier, choose jobs that fit your vehicle, and bid your own price.', 'schema' => array( 'JobPosting', 'FAQPage' ), 'service_type' => 'self-employed-courier' ),
		'london-manchester-courier' => array( 'title' => 'London To Manchester Courier Quotes | CourierBid', 'description' => 'Compare courier bids for London to Manchester deliveries, including parcels, pallets, freight, and large items.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'route-courier' ),
		'next-day-delivery' => array( 'title' => 'Next-Day Delivery Service | CourierBid', 'description' => 'Get bids from verified couriers for next-day parcel, pallet, and freight delivery across UK routes.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'next-day-delivery' ),
		'city-landing'      => array( 'title' => 'London Same-Day Courier Quotes | CourierBid', 'description' => 'Find verified local couriers bidding for same-day, parcel, furniture, pallet, and freight routes from London.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'local-courier' ),
		'manchester-parcel-delivery' => array( 'title' => 'Manchester Parcel Delivery Quotes | CourierBid', 'description' => 'Compare Manchester parcel delivery bids from verified couriers with secure payment and tracked handover.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'city-parcel-delivery' ),
		'birmingham-same-day-courier' => array( 'title' => 'Birmingham Same-Day Courier Quotes | CourierBid', 'description' => 'Post Birmingham same-day courier jobs and compare bids from verified local couriers.', 'schema' => array( 'Service', 'FAQPage' ), 'service_type' => 'city-same-day-courier' ),
	);
}

/**
 * Current SEO screen.
 *
 * @return string|null
 */
function courierbid_current_seo_screen() {
	if ( is_front_page() || is_home() ) {
		return 'home';
	}

	$screen = courierbid_internal_screen_from_path( courierbid_internal_current_path() );
	return $screen ?: null;
}

/**
 * Title for a screen.
 *
 * @param string $screen Screen key.
 * @return string
 */
function courierbid_seo_title_for_screen( $screen ) {
	$map = courierbid_seo_map();
	return isset( $map[ $screen ]['title'] ) ? (string) $map[ $screen ]['title'] : 'CourierBid';
}

/**
 * Output SEO meta and JSON-LD for Figma-visible pages.
 *
 * @return void
 */
function courierbid_output_public_seo() {
	if ( is_admin() ) {
		return;
	}

	$screen = courierbid_current_seo_screen();
	$map    = courierbid_seo_map();
	if ( ! $screen || ! isset( $map[ $screen ] ) ) {
		return;
	}

	$data        = $map[ $screen ];
	$title       = (string) $data['title'];
	$description = (string) $data['description'];
	$url         = 'home' === $screen ? home_url( '/' ) : home_url( '/' . courierbid_internal_current_path() . '/' );
	?>
	<meta name="description" content="<?php echo esc_attr( $description ); ?>">
	<meta property="og:title" content="<?php echo esc_attr( $title ); ?>">
	<meta property="og:description" content="<?php echo esc_attr( $description ); ?>">
	<meta property="og:url" content="<?php echo esc_url( $url ); ?>">
	<meta property="og:type" content="<?php echo esc_attr( 'blog-article' === $screen ? 'article' : 'website' ); ?>">
	<link rel="canonical" href="<?php echo esc_url( $url ); ?>">
	<?php if ( ! empty( $data['noindex'] ) ) : ?>
		<meta name="robots" content="noindex,follow">
	<?php endif; ?>
	<script type="application/ld+json"><?php echo wp_json_encode( courierbid_schema_for_screen( $screen, $data, $url ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); ?></script>
	<?php
}

/**
 * Build conservative JSON-LD for the current page.
 *
 * @param string              $screen Screen key.
 * @param array<string,mixed> $data SEO data.
 * @param string              $url Canonical URL.
 * @return array<string,mixed>
 */
function courierbid_schema_for_screen( $screen, $data, $url ) {
	$schema = array(
		'@context'    => 'https://schema.org',
		'@type'       => in_array( 'BlogPosting', $data['schema'] ?? array(), true ) ? 'BlogPosting' : ( in_array( 'FAQPage', $data['schema'] ?? array(), true ) ? 'FAQPage' : 'WebPage' ),
		'name'        => (string) $data['title'],
		'description' => (string) $data['description'],
		'url'         => $url,
		'isPartOf'    => array(
			'@type' => 'WebSite',
			'name'  => 'CourierBid',
			'url'   => home_url( '/' ),
		),
	);

	if ( 'home' === $screen ) {
		$schema['@type'] = 'WebSite';
		$schema['publisher'] = array( '@type' => 'Organization', 'name' => 'CourierBid' );
	}

	if ( in_array( 'Service', $data['schema'] ?? array(), true ) ) {
		$schema['@type'] = 'Service';
		$schema['serviceType'] = sanitize_text_field( (string) ( $data['service_type'] ?? $screen ) );
		$schema['provider'] = array(
			'@type' => 'Organization',
			'name'  => 'CourierBid',
			'url'   => home_url( '/' ),
		);
	}

	if ( in_array( 'JobPosting', $data['schema'] ?? array(), true ) ) {
		$schema['@type'] = 'JobPosting';
		$schema['title'] = (string) $data['title'];
		$schema['hiringOrganization'] = array(
			'@type' => 'Organization',
			'name'  => 'CourierBid',
			'url'   => home_url( '/' ),
		);
		$schema['employmentType'] = 'CONTRACTOR';
	}

	if ( in_array( 'FAQPage', $data['schema'] ?? array(), true ) && class_exists( 'CBM_Public_Data' ) ) {
		$faq_page = 'for-customers' === $screen ? 'customers' : ( 'for-couriers' === $screen ? 'couriers' : 'home' );
		$schema['mainEntity'] = array_map(
			function ( $item ) {
				return array(
					'@type'          => 'Question',
					'name'           => $item['question'],
					'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $item['answer'] ),
				);
			},
			CBM_Public_Data::faqs( $faq_page )
		);
	}

	return $schema;
}

/**
 * Render known public/auth routes even when a WordPress page record is missing.
 *
 * @return void
 */
function courierbid_internal_maybe_render_route() {
	if ( is_admin() || wp_doing_ajax() || 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}

	$screen = courierbid_internal_screen_from_path( courierbid_internal_current_path() );
	if ( null === $screen ) {
		return;
	}

	global $wp_query;
	if ( $wp_query instanceof WP_Query ) {
		$wp_query->is_404  = false;
		$wp_query->is_page = true;
	}

	status_header( 200 );
	?>
	<!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo esc_html( courierbid_seo_title_for_screen( $screen ) ); ?></title>
		<?php wp_head(); ?>
	</head>
	<body <?php body_class( 'cb-internal-route' ); ?>>
		<?php wp_body_open(); ?>
		<?php
		if ( in_array( $screen, array( 'login', 'register', 'forgot-password', 'verify-email' ), true ) ) {
			courierbid_render_auth_screen( $screen );
		} else {
			courierbid_render_public_screen( $screen );
		}
		?>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
	exit;
}

/**
 * Prevent canonical redirects from hijacking known virtual routes.
 *
 * @param string|false $redirect_url  Redirect URL.
 * @param string       $requested_url Requested URL.
 * @return string|false
 */
function courierbid_internal_disable_canonical_redirect( $redirect_url, $requested_url ) {
	$path = courierbid_internal_normalize_path( (string) wp_parse_url( $requested_url, PHP_URL_PATH ) );

	return null !== courierbid_internal_screen_from_path( $path ) ? false : $redirect_url;
}

/**
 * Get the current normalized path.
 *
 * @return string
 */
function courierbid_internal_current_path() {
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

	return courierbid_internal_normalize_path( $path );
}

/**
 * Normalize route path for matching.
 *
 * @param string $path Raw path.
 * @return string
 */
function courierbid_internal_normalize_path( $path ) {
	$path      = trim( strtolower( $path ), '/' );
	$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

	if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
		$path = substr( $path, strlen( $home_path ) + 1 );
	}

	return trim( $path, '/' );
}

/**
 * Map route paths to internal screens.
 *
 * @param string $path Normalized path.
 * @return string|null
 */
function courierbid_internal_screen_from_path( $path ) {
	$routes = array(
		'how-it-works'       => 'how-it-works',
		'for-customers'      => 'for-customers',
		'for-couriers'       => 'for-couriers',
		'pricing'            => 'pricing',
		'trust-and-safety'   => 'trust-and-safety',
		'about'              => 'about',
		'contact'            => 'contact',
		'faq'                => 'faq',
		'blog'               => 'blog',
		'blog/how-to-save-on-courier-delivery' => 'blog-article',
		'blog/how-to-save-30-on-your-next-courier-delivery' => 'blog-article',
		'help'               => 'help',
		'legal/terms'        => 'terms',
		'legal/privacy'      => 'privacy',
		'legal/cookies'      => 'cookies',
		'tracking'           => 'tracking',
		'tracking/example'   => 'tracking-result',
		'login'              => 'login',
		'register'           => 'register',
		'courier/register'   => 'register',
		'become-a-courier'   => 'register',
		'forgot-password'    => 'forgot-password',
		'verify-email'       => 'verify-email',
		'same-day-courier'   => 'same-day-courier',
		'parcel-delivery'    => 'parcel-delivery',
		'pallet-delivery'    => 'pallet-delivery',
		'freight-delivery'   => 'freight-delivery',
		'multi-drop-delivery' => 'multi-drop-delivery',
		'business-courier-accounts' => 'business-courier-accounts',
		'courier-jobs'       => 'courier-jobs',
		'van-driver-jobs'    => 'van-driver-jobs',
		'self-employed-courier' => 'self-employed-courier',
		'london-to-manchester-courier' => 'london-manchester-courier',
		'london-manchester-courier' => 'london-manchester-courier',
		'next-day-delivery'  => 'next-day-delivery',
		'couriers-in-london' => 'city-landing',
		'london-same-day-courier' => 'city-landing',
		'manchester-parcel-delivery' => 'manchester-parcel-delivery',
		'birmingham-same-day-courier' => 'birmingham-same-day-courier',
	);

	if ( isset( $routes[ $path ] ) ) {
		return $routes[ $path ];
	}

	if ( preg_match( '#^couriers-in-[a-z0-9-]+$#', $path ) ) {
		return 'city-landing';
	}

	if ( preg_match( '#^[a-z0-9-]+-parcel-delivery$#', $path ) ) {
		return 'manchester-parcel-delivery';
	}

	if ( preg_match( '#^[a-z0-9-]+-same-day-courier$#', $path ) ) {
		return 'birmingham-same-day-courier';
	}

	return null;
}

/**
 * Render a Page 4 screen.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function courierbid_render_internal_page_shortcode( $atts ) {
	$atts   = shortcode_atts( array( 'screen' => '' ), $atts, 'courierbid_internal_page' );
	$screen = sanitize_key( $atts['screen'] );

	ob_start();

	if ( in_array( $screen, array( 'login', 'register', 'forgot-password', 'verify-email' ), true ) ) {
		courierbid_render_auth_screen( $screen );
	} else {
		courierbid_render_public_screen( $screen );
	}

	return (string) ob_get_clean();
}

/**
 * Public navigation.
 *
 * @return void
 */
function courierbid_internal_nav() {
	?>
	<header class="cb-nav cb-nav--internal max-w-full" aria-label="<?php echo esc_attr( 'Primary navigation' ); ?>">
		<a class="cb-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( 'CourierBid' ); ?></a>
		<nav class="cb-nav__links" aria-label="<?php echo esc_attr( 'Internal pages' ); ?>">
			<a href="<?php echo esc_url( home_url( '/how-it-works/' ) ); ?>"><?php echo esc_html( 'How it works' ); ?></a>
			<a href="<?php echo esc_url( home_url( '/for-customers/' ) ); ?>"><?php echo esc_html( 'For Customers' ); ?></a>
			<a href="<?php echo esc_url( home_url( '/for-couriers/' ) ); ?>"><?php echo esc_html( 'For Couriers' ); ?></a>
			<a href="<?php echo esc_url( home_url( '/pricing/' ) ); ?>"><?php echo esc_html( 'Pricing' ); ?></a>
			<a href="<?php echo esc_url( home_url( '/faq/' ) ); ?>"><?php echo esc_html( 'FAQ' ); ?></a>
		</nav>
		<div class="cb-nav__actions">
			<a class="cb-button cb-link-button cb-button-text cb-button-ghost" href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php echo esc_html( 'Log in' ); ?></a>
			<a class="cb-button cb-button-contained cb-button--primary cb-button-primary max-sm:w-full" href="<?php echo esc_url( home_url( '/register/' ) ); ?>"><?php echo esc_html( 'Get started' ); ?></a>
			<details class="cb-mobile-menu">
				<summary aria-label="<?php echo esc_attr( 'Open menu' ); ?>">&#9776;</summary>
				<nav aria-label="<?php echo esc_attr( 'Mobile internal pages' ); ?>">
					<a href="<?php echo esc_url( home_url( '/how-it-works/' ) ); ?>"><?php echo esc_html( 'How it works' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/for-customers/' ) ); ?>"><?php echo esc_html( 'For Customers' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/for-couriers/' ) ); ?>"><?php echo esc_html( 'For Couriers' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/pricing/' ) ); ?>"><?php echo esc_html( 'Pricing' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/faq/' ) ); ?>"><?php echo esc_html( 'FAQ' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php echo esc_html( 'Log in' ); ?></a>
				</nav>
			</details>
		</div>
	</header>
	<?php
}

/**
 * Shared footer.
 *
 * @return void
 */
function courierbid_internal_footer() {
	$columns = array(
		'Product' => array(
			'How it works'  => '/how-it-works/',
			'Pricing'       => '/pricing/',
			'For Customers' => '/for-customers/',
			'For Couriers'  => '/for-couriers/',
		),
		'Company' => array(
			'About'   => '/about/',
			'Blog'    => '/blog/',
			'Careers' => '/about/#team',
			'Contact' => '/contact/',
		),
		'Support' => array(
			'Help Centre'    => '/help/',
			'FAQ'            => '/faq/',
			'Trust & Safety' => '/trust-and-safety/',
		),
		'Legal'   => array(
			'Terms'   => '/legal/terms/',
			'Privacy' => '/legal/privacy/',
			'Cookies' => '/legal/cookies/',
		),
	);
	?>
	<footer class="cb-footer cb-footer--internal">
		<div class="cb-container cb-footer__grid gap-8 md:gap-10">
			<div>
				<a class="cb-footer__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( 'CourierBid' ); ?></a>
				<p><?php echo esc_html( "The UK's courier bidding marketplace." ); ?></p>
			</div>
			<?php foreach ( $columns as $heading => $links ) : ?>
				<nav aria-label="<?php echo esc_attr( $heading ); ?>">
					<strong><?php echo esc_html( $heading ); ?></strong>
					<?php foreach ( $links as $label => $href ) : ?>
						<a href="<?php echo esc_url( '#' === $href ? '#' : home_url( $href ) ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endforeach; ?>
		</div>
		<div class="cb-container cb-footer__bottom gap-3">
			<span><?php echo esc_html( 'Copyright 2026 CourierBid Ltd.' ); ?></span>
		</div>
	</footer>
	<?php
}

/**
 * Public Figma handoff stats from plugin data with safe fallbacks.
 *
 * @return array<string,mixed>
 */
function courierbid_public_stats() {
	if ( class_exists( 'CBM_Public_Data' ) ) {
		return CBM_Public_Data::stats();
	}

	return array(
		'deliveries_count'    => 0,
		'active_couriers'     => 0,
		'customers_count'     => 0,
		'cities_count'        => 0,
		'avg_rating'          => '0/5',
		'first_bid_minutes'   => 0,
		'avg_saving_pct'      => 0,
		'avg_weekly_earnings' => 0,
		'courier_keep_pct'    => 88,
		'payout_window'       => '24-72',
		'commission_rate'     => 0.12,
	);
}

/**
 * Format public stat values for display.
 *
 * @param mixed  $value  Value.
 * @param string $format Format key.
 * @return string
 */
function courierbid_public_stat_value( $value, $format = 'number' ) {
	if ( 'currency' === $format ) {
		return 'GBP ' . number_format_i18n( (float) $value );
	}
	if ( 'percent' === $format ) {
		return number_format_i18n( (float) $value ) . '%';
	}
	if ( 'minutes' === $format ) {
		return number_format_i18n( (float) $value ) . ' min';
	}
	if ( 'plus' === $format ) {
		return number_format_i18n( (float) $value ) . '+';
	}

	return is_numeric( $value ) ? number_format_i18n( (float) $value ) : sanitize_text_field( (string) $value );
}

/**
 * Render public stats grid.
 *
 * @param array<int,array<string,string>> $items Stat item config.
 * @return void
 */
function courierbid_public_stats_grid( $items ) {
	$stats = courierbid_public_stats();
	?>
	<section class="cb-stats">
		<div class="cb-container cb-stats__grid">
			<?php foreach ( $items as $item ) : ?>
				<div>
					<strong><?php echo esc_html( courierbid_public_stat_value( $stats[ $item['key'] ] ?? 0, $item['format'] ?? 'number' ) ); ?></strong>
					<span><?php echo esc_html( $item['label'] ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
}

/**
 * Public FAQ rows from plugin data.
 *
 * @param string $page Page key.
 * @return array<int,array<string,string>>
 */
function courierbid_public_faqs( $page ) {
	return class_exists( 'CBM_Public_Data' ) ? CBM_Public_Data::faqs( $page ) : array();
}

/**
 * Public verification requirements from plugin data.
 *
 * @return array<int,string>
 */
function courierbid_public_verification_requirements() {
	return class_exists( 'CBM_Public_Data' ) ? CBM_Public_Data::verification_requirements() : array(
		'Photo ID, such as passport or driving licence',
		'Right to work in the UK',
		'Vehicle registration document',
		'Vehicle insurance certificate',
		'Goods in transit insurance for vans and freight',
		'Bank or Stripe payout account',
	);
}

/**
 * Screens that use the Figma SEO landing-page pattern.
 *
 * @return array<int,string>
 */
function courierbid_seo_landing_screen_keys() {
	return array_keys( courierbid_seo_landing_pages_data() );
}

/**
 * Figma node 23:10 SEO landing page content.
 *
 * @return array<string,array<string,mixed>>
 */
function courierbid_seo_landing_pages_data() {
	return array(
		'same-day-courier' => array(
			'badge'       => 'Same-day delivery',
			'title'       => 'Same-Day Courier Service - Compare & Book Online',
			'intro'       => 'Post your delivery job and get bids from verified same-day couriers in your area. Compare prices, ratings, and ETAs. Book in minutes.',
			'primary_cta' => 'Post a job now',
			'secondary_cta' => 'How it works',
			'faqs'        => array(
				array( 'question' => 'How fast can a courier collect?', 'answer' => 'Most verified couriers can collect within 30-60 minutes of your payment being confirmed.' ),
				array( 'question' => 'Is same-day delivery tracked?', 'answer' => 'Tracking remains tied to the payment-confirmed delivery workflow and courier milestone updates.' ),
				array( 'question' => 'Can I send a parcel same-day?', 'answer' => 'Yes. Parcel, document, retail, and small business deliveries can be posted for same-day bids.' ),
				array( 'question' => 'Are couriers insured?', 'answer' => 'Courier profiles are verification-gated before bidding and can include insurance readiness.' ),
				array( 'question' => 'How do I pay?', 'answer' => 'Payment is created server-side after accepting one bid and confirmed through Stripe test-mode checkout.' ),
			),
		),
		'parcel-delivery' => array(
			'badge'       => 'Parcel delivery',
			'title'       => 'Parcel Delivery - Get Quotes from Verified Couriers',
			'intro'       => 'Send parcels across the UK. Verified couriers bid for your job, you compare prices and choose. Secure payment. GPS tracking.',
			'primary_cta' => 'Send a parcel',
			'secondary_cta' => 'How it works',
		),
		'pallet-delivery' => array(
			'badge'       => 'Pallet delivery',
			'title'       => 'Pallet Delivery Quotes for Business Freight',
			'intro'       => 'Find freight-ready couriers for standard pallets, oversized items, and business stock movements.',
			'primary_cta' => 'Quote pallet delivery',
			'secondary_cta' => 'Compare services',
		),
		'freight-delivery' => array(
			'badge'       => 'Freight delivery',
			'title'       => 'Freight Delivery Bids for Commercial Routes',
			'intro'       => 'Compare freight-ready couriers for B2B shipments, multi-drop work, and longer UK routes.',
			'primary_cta' => 'Compare freight bids',
			'secondary_cta' => 'See pricing',
		),
		'multi-drop-delivery' => array(
			'badge'       => 'Multi-drop delivery',
			'title'       => 'Multi-Drop Delivery Service for Route Work',
			'intro'       => 'Post a multi-stop route and compare bids from verified couriers who can handle your timing, vehicle, and proof requirements.',
			'primary_cta' => 'Plan a multi-drop route',
			'secondary_cta' => 'How bidding works',
		),
		'business-courier-accounts' => array(
			'badge'       => 'Business courier accounts',
			'title'       => 'Business Courier Accounts with Competitive Bidding',
			'intro'       => 'Give your team a marketplace flow for repeat deliveries, transparent bids, secure payment, and proof-backed completion.',
			'primary_cta' => 'Create a business account',
			'secondary_cta' => 'Contact support',
		),
		'courier-jobs' => array(
			'badge'       => 'Courier jobs',
			'title'       => 'Courier Jobs - Find Delivery Work Near You',
			'intro'       => 'Verified couriers can browse suitable jobs, set their own bid prices, and manage delivery milestones from CourierBid.',
			'primary_cta' => 'Apply as a courier',
			'secondary_cta' => 'See requirements',
			'audience'    => 'courier',
		),
		'van-driver-jobs' => array(
			'badge'       => 'Van driver jobs',
			'title'       => 'Van Driver Jobs UK',
			'intro'       => 'Find delivery jobs for small vans, large vans, pallets, bulky items, and local same-day routes.',
			'primary_cta' => 'Apply as a van courier',
			'secondary_cta' => 'Browse courier flow',
			'audience'    => 'courier',
		),
		'self-employed-courier' => array(
			'badge'       => 'Self-employed courier',
			'title'       => 'Self-Employed Courier Work UK',
			'intro'       => 'Choose the jobs you want, bid your own price, and move through payment-confirmed delivery workflows.',
			'primary_cta' => 'Join as a courier',
			'secondary_cta' => 'How payouts work',
			'audience'    => 'courier',
		),
		'london-manchester-courier' => array(
			'badge'       => 'Route courier quotes',
			'title'       => 'London to Manchester Courier Quotes',
			'intro'       => 'Compare courier bids for London to Manchester parcel, pallet, freight, and large item deliveries.',
			'primary_cta' => 'Post this route',
			'secondary_cta' => 'Compare services',
		),
		'next-day-delivery' => array(
			'badge'       => 'Next-day delivery',
			'title'       => 'Next-Day Delivery Service',
			'intro'       => 'Post next-day delivery jobs and compare bids from verified couriers across UK routes.',
			'primary_cta' => 'Get next-day quotes',
			'secondary_cta' => 'How it works',
		),
		'city-landing' => array(
			'badge'       => 'London same-day courier',
			'title'       => 'London Same-Day Courier Quotes',
			'intro'       => 'Find verified local couriers bidding for same-day, parcel, furniture, pallet, and freight routes from London.',
			'primary_cta' => 'Post a London delivery',
			'secondary_cta' => 'See city routes',
		),
		'manchester-parcel-delivery' => array(
			'badge'       => 'Manchester parcel delivery',
			'title'       => 'Manchester Parcel Delivery Quotes',
			'intro'       => 'Compare Manchester parcel delivery bids from verified couriers with secure payment and tracked handover.',
			'primary_cta' => 'Send a Manchester parcel',
			'secondary_cta' => 'How it works',
		),
		'birmingham-same-day-courier' => array(
			'badge'       => 'Birmingham same-day courier',
			'title'       => 'Birmingham Same-Day Courier Quotes',
			'intro'       => 'Post urgent Birmingham delivery jobs and compare bids from verified local same-day couriers.',
			'primary_cta' => 'Post a Birmingham job',
			'secondary_cta' => 'Compare couriers',
		),
	);
}

/**
 * Route path for courier application CTA based on current auth state.
 *
 * @return string
 */
function courierbid_courier_apply_url_path() {
	if ( is_user_logged_in() && current_user_can( 'cbm_access_courier_portal' ) ) {
		return '/courier/onboarding/';
	}

	return '/register/?role=courier';
}

/**
 * Render a public Page 4 screen.
 *
 * @param string $screen Screen key.
 * @return void
 */
function courierbid_render_public_screen( $screen ) {
	$pages = courierbid_internal_public_pages();

	if ( ! isset( $pages[ $screen ] ) ) {
		return;
	}

	$page = $pages[ $screen ];
	?>
	<div class="cb-internal-page cb-page-<?php echo esc_attr( $screen ); ?>">
		<?php courierbid_internal_nav(); ?>
		<main>
			<?php if ( ! in_array( $screen, courierbid_seo_landing_screen_keys(), true ) ) : ?>
				<?php courierbid_internal_hero( $page ); ?>
			<?php endif; ?>
			<?php
			switch ( $screen ) {
				case 'how-it-works':
					courierbid_screen_how_it_works();
					break;
				case 'for-customers':
					courierbid_screen_for_customers();
					break;
				case 'for-couriers':
					courierbid_screen_for_couriers();
					break;
				case 'pricing':
					courierbid_screen_pricing();
					break;
				case 'trust-and-safety':
					courierbid_screen_trust_safety();
					break;
				case 'about':
					courierbid_screen_about();
					break;
				case 'contact':
					courierbid_screen_contact();
					break;
				case 'faq':
					courierbid_screen_faq();
					break;
				case 'blog':
					courierbid_screen_blog_index();
					break;
				case 'blog-article':
					courierbid_screen_blog_article();
					break;
				case 'help':
					courierbid_screen_help();
					break;
				case 'terms':
				case 'privacy':
				case 'cookies':
					courierbid_screen_legal( $screen );
					break;
				case 'tracking':
					courierbid_screen_tracking_search();
					break;
				case 'tracking-result':
					courierbid_screen_tracking_result();
					break;
				case 'same-day-courier':
				case 'parcel-delivery':
				case 'pallet-delivery':
				case 'freight-delivery':
				case 'multi-drop-delivery':
				case 'business-courier-accounts':
				case 'city-landing':
				case 'courier-jobs':
				case 'van-driver-jobs':
				case 'self-employed-courier':
				case 'london-manchester-courier':
				case 'next-day-delivery':
				case 'manchester-parcel-delivery':
				case 'birmingham-same-day-courier':
					courierbid_screen_service_landing( $screen );
					break;
			}
			?>
		</main>
		<?php courierbid_internal_footer(); ?>
	</div>
	<?php
}

/**
 * Page metadata from Figma Page 4.
 *
 * @return array
 */
function courierbid_internal_public_pages() {
	return array(
		'how-it-works'     => array( 'eyebrow' => 'How it works', 'title' => 'How CourierBid works', 'intro' => 'Post one delivery job, compare bids from verified couriers, choose the right offer, then track the work through payment, proof, and completion checks.', 'dark' => true ),
		'for-customers'    => array( 'eyebrow' => 'For Customers', 'title' => 'Post once and compare courier bids', 'intro' => 'Skip fixed courier quotes. Post a delivery job and compare verified courier bids by price, ETA, rating, vehicle type, and suitability.' ),
		'for-couriers'     => array( 'eyebrow' => 'For Couriers', 'title' => 'Bid on delivery jobs after verification', 'intro' => 'Join as an approved courier, browse suitable jobs, submit your own bids, upload proof, and receive payout after completion checks.' ),
		'pricing'          => array( 'eyebrow' => 'Pricing', 'title' => 'Clear marketplace pricing', 'intro' => 'Customers can post jobs and compare bids. Courier fees, platform commission, and payout timing are calculated server-side before any live money flow is enabled.', 'dark' => true ),
		'trust-and-safety' => array( 'eyebrow' => 'Trust & Safety', 'title' => 'Built for safer delivery decisions', 'intro' => 'Verified couriers, secure payment steps, proof workflows, and admin-reviewed disputes help keep each job accountable.', 'dark' => true ),
		'about'            => array( 'eyebrow' => 'About CourierBid', 'title' => 'A fairer way to book courier work', 'intro' => 'CourierBid gives customers choice and gives verified couriers a clearer way to win work on price, timing, and service.', 'dark' => true ),
		'contact'          => array( 'eyebrow' => 'Contact', 'title' => 'Get in touch', 'intro' => "Customer support, courier help, business enquiries, or press - we're here.", 'dark' => true ),
		'faq'              => array( 'eyebrow' => 'Help & FAQ', 'title' => 'Frequently Asked Questions', 'intro' => '', 'dark' => true, 'search' => 'Search questions...' ),
		'blog'             => array( 'eyebrow' => '', 'title' => 'CourierBid Blog', 'intro' => 'Guides for customers, couriers, and the UK delivery industry.' ),
		'blog-article'     => array( 'eyebrow' => 'For Customers', 'title' => 'How competitive courier bidding can improve delivery choices', 'intro' => 'CourierBid Team | 15 May 2026 | 5 min read' ),
		'help'             => array( 'eyebrow' => '', 'title' => 'How can we help?', 'intro' => 'Find guidance on posting jobs, comparing bids, payments, delivery proof, disputes, and courier payouts.', 'dark' => true, 'search' => 'Search help articles...' ),
		'terms'            => array( 'eyebrow' => '', 'title' => 'Terms and Conditions', 'intro' => 'Last updated: 1 January 2026' ),
		'privacy'          => array( 'eyebrow' => '', 'title' => 'Privacy Policy', 'intro' => 'Last updated: 1 January 2026' ),
		'cookies'          => array( 'eyebrow' => '', 'title' => 'Cookie Policy', 'intro' => 'Last updated: 1 January 2026' ),
		'same-day-courier' => array( 'eyebrow' => 'Same-Day Courier', 'title' => 'Same-day courier quotes from verified local drivers', 'intro' => 'Post urgent local delivery jobs and compare courier bids by price, ETA, vehicle, and rating.', 'dark' => true ),
		'parcel-delivery'  => array( 'eyebrow' => 'Parcel Delivery', 'title' => 'Parcel delivery without fixed courier pricing', 'intro' => 'Send parcels across the UK through a bidding marketplace built for transparent costs and tracked handover.' ),
		'pallet-delivery'  => array( 'eyebrow' => 'Pallet Delivery', 'title' => 'Pallet delivery quotes for business and bulky freight', 'intro' => 'Find verified van and freight couriers for standard pallets, oversized items, and business stock movements.', 'dark' => true ),
		'freight-delivery' => array( 'eyebrow' => 'Freight Delivery', 'title' => 'Freight delivery bids for commercial routes', 'intro' => 'Compare freight-ready couriers for B2B shipments, multi-drop work, and longer UK routes.' ),
		'multi-drop-delivery' => array( 'eyebrow' => 'Multi-Drop Delivery', 'title' => 'Multi-drop delivery routes from verified couriers', 'intro' => 'Post one multi-stop route and compare bids from couriers with suitable vehicles and route capacity.' ),
		'business-courier-accounts' => array( 'eyebrow' => 'Business courier accounts', 'title' => 'Courier bidding for recurring business deliveries', 'intro' => 'Manage repeat deliveries, compare courier bids, and keep payment and proof workflows in one marketplace.' ),
		'city-landing'     => array( 'eyebrow' => 'Courier quotes by city', 'title' => 'Courier services in London', 'intro' => 'Post local and national routes from London and receive competitive bids from verified couriers.', 'dark' => true ),
		'courier-jobs'     => array( 'eyebrow' => 'Courier Jobs', 'title' => 'Courier jobs you can bid on, not chase', 'intro' => 'Verified couriers can browse suitable work, set their own prices, and manage delivery milestones from the CourierBid portal.' ),
		'van-driver-jobs'  => array( 'eyebrow' => 'Van driver jobs', 'title' => 'Van driver courier jobs across the UK', 'intro' => 'Find parcel, pallet, freight, and same-day jobs that fit your van and schedule.' ),
		'self-employed-courier' => array( 'eyebrow' => 'Self-employed courier', 'title' => 'Self-employed courier work with transparent bidding', 'intro' => 'Choose suitable jobs, bid your own price, and keep work moving through a proof-gated marketplace.' ),
		'london-manchester-courier' => array( 'eyebrow' => 'Route courier quotes', 'title' => 'London to Manchester courier quotes', 'intro' => 'Compare courier bids for long-distance parcel, pallet, freight, and large item routes.' ),
		'next-day-delivery' => array( 'eyebrow' => 'Next-day delivery', 'title' => 'Next-day delivery bids from verified couriers', 'intro' => 'Plan next-day routes with transparent pricing, courier ratings, and tracked handover.' ),
		'manchester-parcel-delivery' => array( 'eyebrow' => 'Manchester parcel delivery', 'title' => 'Manchester parcel delivery quotes', 'intro' => 'Post parcel delivery jobs from Manchester and compare verified courier bids.' ),
		'birmingham-same-day-courier' => array( 'eyebrow' => 'Birmingham same-day courier', 'title' => 'Birmingham same-day courier quotes', 'intro' => 'Find verified Birmingham couriers for urgent same-day collection and delivery.' ),
	);
}

/**
 * Shared public hero.
 *
 * @param array $page Page config.
 * @return void
 */
function courierbid_internal_hero( $page ) {
	$classes = ! empty( $page['dark'] ) ? 'cb-internal-hero cb-internal-hero--dark' : 'cb-internal-hero';
	?>
	<section class="<?php echo esc_attr( $classes ); ?>">
		<div class="cb-container min-w-0">
			<?php if ( ! empty( $page['eyebrow'] ) ) : ?>
				<p class="cb-eyebrow"><?php echo esc_html( $page['eyebrow'] ); ?></p>
			<?php endif; ?>
			<h1><?php echo esc_html( $page['title'] ); ?></h1>
			<?php if ( ! empty( $page['intro'] ) ) : ?>
				<p><?php echo esc_html( $page['intro'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $page['search'] ) ) : ?>
				<div class="cb-search-box"><span>&#128269;</span><?php echo esc_html( $page['search'] ); ?></div>
			<?php endif; ?>
		</div>
	</section>
	<?php
}

/**
 * Cards helper.
 *
 * @param array $cards Cards.
 * @param string $class Extra class.
 * @return void
 */
function courierbid_card_grid( $cards, $class = '' ) {
	?>
	<div class="cb-card-grid gap-5 md:gap-6 <?php echo esc_attr( $class ); ?>">
		<?php foreach ( $cards as $card ) : ?>
			<article class="cb-info-card min-w-0">
				<?php if ( ! empty( $card['icon'] ) ) : ?><span class="cb-info-card__icon"><?php echo wp_kses_post( $card['icon'] ); ?></span><?php endif; ?>
				<h3><?php echo esc_html( $card['title'] ); ?></h3>
				<p><?php echo esc_html( $card['text'] ); ?></p>
				<?php if ( ! empty( $card['url'] ) && ! empty( $card['label'] ) ) : ?>
					<a class="cb-button cb-card-link max-sm:w-full" href="<?php echo esc_url( home_url( $card['url'] ) ); ?>"><?php echo esc_html( $card['label'] ); ?></a>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Render topic/category cards from Figma handoff data.
 *
 * @param array $topics Topic rows.
 * @return void
 */
function courierbid_topic_cards( $topics ) {
	?>
	<div class="cb-card-grid cb-card-grid--four cb-topic-grid">
		<?php foreach ( $topics as $topic ) : ?>
			<article class="cb-info-card cb-topic-card">
				<?php if ( ! empty( $topic['icon'] ) ) : ?><span class="cb-info-card__icon"><?php echo wp_kses_post( $topic['icon'] ); ?></span><?php endif; ?>
				<h3><?php echo esc_html( $topic['title'] ); ?></h3>
				<?php foreach ( $topic['items'] as $item ) : ?>
					<a href="<?php echo esc_url( home_url( $item['url'] ) ); ?>">&rarr; <?php echo esc_html( $item['label'] ); ?></a>
				<?php endforeach; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Render compact article cards.
 *
 * @param array  $items Article rows.
 * @param string $class Extra class.
 * @return void
 */
function courierbid_article_cards( $items, $class = '' ) {
	?>
	<div class="cb-article-card-grid <?php echo esc_attr( $class ); ?>">
		<?php foreach ( $items as $item ) : ?>
			<a class="cb-article-card" href="<?php echo esc_url( home_url( $item['url'] ) ); ?>">
				<span aria-hidden="true"><?php echo wp_kses_post( $item['icon'] ?? '&#128196;' ); ?></span>
				<strong><?php echo esc_html( $item['title'] ); ?></strong>
				<em><?php echo esc_html( $item['label'] ?? 'Read article' ); ?></em>
			</a>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Render a support CTA card row.
 *
 * @param array $cards CTA cards.
 * @return void
 */
function courierbid_support_cta_cards( $cards ) {
	?>
	<section class="cb-support-cta">
		<div class="cb-container cb-support-cta__grid">
			<?php foreach ( $cards as $card ) : ?>
				<article class="cb-support-card">
					<span aria-hidden="true"><?php echo wp_kses_post( $card['icon'] ); ?></span>
					<h3><?php echo esc_html( $card['title'] ); ?></h3>
					<p><?php echo esc_html( $card['text'] ); ?></p>
					<a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( home_url( $card['url'] ) ); ?>"><?php echo esc_html( $card['label'] ); ?></a>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
}

/**
 * Render a Figma-style FAQ category rail and panel.
 *
 * @param array $categories Categories.
 * @param array $questions Questions.
 * @return void
 */
function courierbid_faq_category_panel( $categories, $questions ) {
	?>
	<section class="cb-internal-section cb-internal-section--soft cb-faq-section">
		<div class="cb-container cb-faq-layout">
			<aside class="cb-sidebar cb-faq-categories" aria-label="<?php echo esc_attr( 'FAQ categories' ); ?>">
				<strong><?php echo esc_html( 'Categories' ); ?></strong>
				<?php foreach ( $categories as $index => $category ) : ?>
					<button class="<?php echo esc_attr( 0 === $index ? 'is-active' : '' ); ?>" type="button" aria-expanded="<?php echo esc_attr( 0 === $index ? 'true' : 'false' ); ?>" aria-controls="cb-faq-panel"><?php echo wp_kses_post( $category ); ?></button>
				<?php endforeach; ?>
			</aside>
			<div id="cb-faq-panel" class="cb-faq-panel">
				<p><?php echo esc_html( sprintf( '%d common marketplace questions', count( $questions ) ) ); ?></p>
				<?php foreach ( $questions as $index => $item ) : ?>
					<details <?php echo 0 === $index ? 'open' : ''; ?>>
						<summary><?php echo esc_html( $item['question'] ); ?></summary>
						<p><?php echo esc_html( $item['answer'] ); ?></p>
					</details>
				<?php endforeach; ?>
			</div>
		</div>
		<p class="cb-faq-note"><?php echo esc_html( 'Browse common questions by topic. Account-specific details stay inside the secure portals.' ); ?></p>
	</section>
	<?php
}

/**
 * Placeholder illustration.
 *
 * @param string $label Label.
 * @return void
 */
function courierbid_placeholder_art( $label ) {
	$key = 'courierbid_image_' . sanitize_key( str_replace( '-', '_', $label ) );
	$url = get_theme_mod( $key, '' );
	if ( $url ) {
		?>
		<figure class="cb-figma-placeholder cb-figma-placeholder--image" aria-label="<?php echo esc_attr( $label ); ?>">
			<img src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( $label ); ?>" loading="lazy" />
		</figure>
		<?php
		return;
	}
	?>
	<div class="cb-figma-placeholder" aria-hidden="true" data-theme-mod="<?php echo esc_attr( $key ); ?>"><span>&#128444;</span><strong><?php echo esc_html( $label ); ?></strong></div>
	<?php
}

function courierbid_screen_how_it_works() {
	$customer_steps = array(
		array( 'title' => 'Post your delivery job', 'text' => 'Add pickup and delivery addresses, item size, timing, notes, and vehicle requirements. One job opens the route to the marketplace.' ),
		array( 'title' => 'Verified couriers bid', 'text' => 'Only approved couriers can bid. Each bid includes price, ETA, rating context, vehicle type, and suitability.' ),
		array( 'title' => 'Compare and choose', 'text' => 'Review competing bids side by side and accept one courier. Other bids are not treated as accepted work.' ),
		array( 'title' => 'Pay securely', 'text' => 'Payment is handled server-side through Stripe flows before the courier starts the job.' ),
		array( 'title' => 'Track and confirm', 'text' => 'Follow pickup, transit, proof of delivery, and completion checks before payout can be released.' ),
	);
	$courier_steps = array(
		array( 'title' => 'Apply and verify', 'text' => 'Upload identity, vehicle, insurance, and payout readiness documents. Unverified couriers cannot bid.' ),
		array( 'title' => 'Browse open jobs', 'text' => 'Use the available jobs board to find work that fits your route, vehicle, schedule, and earning target.' ),
		array( 'title' => 'Submit your bid', 'text' => 'Set your own price and ETA. Customers compare value across price, rating, vehicle, and timing.' ),
		array( 'title' => 'Complete milestones', 'text' => 'After acceptance and confirmed payment, collect, deliver, and upload proof for each milestone.' ),
		array( 'title' => 'Payout after checks', 'text' => 'Payout remains gated by proof of delivery, completion confirmation, and dispute status.' ),
	);
	?>
	<section class="cb-internal-section cb-marketplace-intro">
		<div class="cb-container cb-split cb-split--wide">
			<div>
				<p class="cb-eyebrow"><?php echo esc_html( 'Marketplace flow' ); ?></p>
				<h2><?php echo esc_html( 'CourierBid is a bidding marketplace, not a single courier company' ); ?></h2>
				<p><?php echo esc_html( 'Customers post one delivery job. Verified couriers compete for that work. The customer chooses the best bid based on price, ETA, rating, vehicle type, and suitability.' ); ?></p>
				<div class="cb-flow-pills" aria-label="<?php echo esc_attr( 'Marketplace flow summary' ); ?>"><span><?php echo esc_html( 'Post' ); ?></span><span><?php echo esc_html( 'Bid' ); ?></span><span><?php echo esc_html( 'Compare' ); ?></span><span><?php echo esc_html( 'Accept one' ); ?></span><span><?php echo esc_html( 'Pay' ); ?></span><span><?php echo esc_html( 'Track' ); ?></span><span><?php echo esc_html( 'Confirm proof' ); ?></span></div>
			</div>
			<?php courierbid_placeholder_art( 'MARKETPLACE FLOW - CUSTOMER JOB TO COURIER PAYOUT' ); ?>
		</div>
	</section>
	<section class="cb-internal-section">
		<div class="cb-container cb-timeline">
			<?php foreach ( $customer_steps as $index => $step ) : ?>
				<div class="cb-timeline__row">
					<div>
						<span class="cb-pill">Step <?php echo esc_html( str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></span>
						<h2><?php echo esc_html( $step['title'] ); ?></h2>
						<p><?php echo esc_html( $step['text'] ); ?></p>
					</div>
					<?php courierbid_placeholder_art( strtoupper( $step['title'] ) ); ?>
				</div>
			<?php endforeach; ?>
		</div>
	</section>
	<section class="cb-internal-section cb-section--navy">
		<div class="cb-container">
			<div class="cb-section-heading"><p class="cb-eyebrow">For Couriers</p><h2>Five steps from verification to payout</h2><p>Set your own price, deliver on your schedule, and only start work after bid acceptance and confirmed payment.</p></div>
			<div class="cb-process-grid">
				<?php foreach ( $courier_steps as $index => $step ) : ?>
					<article><span><?php echo esc_html( (string) ( $index + 1 ) ); ?></span><h3><?php echo esc_html( $step['title'] ); ?></h3><p><?php echo esc_html( $step['text'] ); ?></p></article>
				<?php endforeach; ?>
			</div>
			<div class="cb-payout-strip">
				<?php courierbid_card_grid( array(
					array( 'icon' => '&#128179;', 'title' => 'Secure payment', 'text' => 'Customer payment must be confirmed before courier pickup can begin.' ),
					array( 'icon' => '&#128247;', 'title' => 'Proof required', 'text' => 'Upload proof of pickup and proof of delivery before payout is released.' ),
					array( 'icon' => '&#128184;', 'title' => 'Payout gated', 'text' => 'Stripe payout messaging is shown only as a gated marketplace workflow until payment setup is final.' ),
					array( 'icon' => '&#9878;', 'title' => 'Dispute protection', 'text' => 'If a dispute arises, admin reviews all evidence before releasing funds.' ),
				), 'cb-card-grid--four' ); ?>
			</div>
		</div>
	</section>
	<section class="cb-internal-section">
		<div class="cb-container"><?php courierbid_card_grid( array(
			array( 'icon' => '&#128274;', 'title' => 'Escrow payments', 'text' => 'Your payment is held securely and only released after delivery confirmation.' ),
			array( 'icon' => '&#10003;', 'title' => 'Verified couriers only', 'text' => 'Every courier passes ID, right-to-work, insurance, and vehicle checks.' ),
			array( 'icon' => '&#9878;', 'title' => '4-hour dispute window', 'text' => 'If anything goes wrong, raise a dispute and our team reviews the evidence.' ),
		) ); ?></div>
	</section>
	<?php courierbid_final_cta( 'Ready to get started?', '', array(
		array( 'label' => 'Post a delivery', 'url' => '/register/' ),
		array( 'label' => 'Become a courier', 'url' => '/for-couriers/' ),
	) ); ?>
	<?php
}

function courierbid_screen_for_customers() {
	?>
	<?php courierbid_public_stats_grid( array(
		array( 'key' => 'customers_count', 'label' => 'Happy customers', 'format' => 'plus' ),
		array( 'key' => 'avg_saving_pct', 'label' => 'Typical saving', 'format' => 'percent' ),
		array( 'key' => 'avg_rating', 'label' => 'Average rating', 'format' => 'text' ),
		array( 'key' => 'first_bid_minutes', 'label' => 'To first bid', 'format' => 'minutes' ),
	) ); ?>
	<section class="cb-internal-section"><div class="cb-container"><div class="cb-section-heading"><p class="cb-eyebrow">Customer benefits</p><h2>Post one job and let verified couriers compete</h2><p>CourierBid is built for comparison. You review bids before choosing who handles your delivery.</p></div><?php courierbid_card_grid( array(
		array( 'icon' => '&#128172;', 'title' => 'Competitive courier bids', 'text' => 'Open your delivery to approved couriers and compare bids instead of accepting one fixed quote.' ),
		array( 'icon' => '&#128200;', 'title' => 'Compare real value', 'text' => 'Review price, ETA, rating context, vehicle type, and route suitability before accepting.' ),
		array( 'icon' => '&#10003;', 'title' => 'Verified couriers', 'text' => 'Only couriers with approved marketplace profiles can bid for customer jobs.' ),
		array( 'icon' => '&#128274;', 'title' => 'Secure payment path', 'text' => 'Payment is designed to be handled server-side through Stripe before courier pickup starts.' ),
		array( 'icon' => '&#128205;', 'title' => 'Tracking and proof', 'text' => 'Follow pickup and delivery milestones with proof checks before the job is completed.' ),
		array( 'icon' => '&#9878;', 'title' => 'Support if delivery fails', 'text' => 'Dispute and refund outcomes are reviewed against job status, proof, and audit records.' ),
	) ); ?></div></section>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container cb-split"><div><p class="cb-eyebrow">Use cases</p><h2>From parcels to pallets, every job starts as a marketplace listing</h2><p>Post delivery details once, then let suitable couriers bid for the route and item type.</p><?php courierbid_number_list( array( 'Parcels and small packages for local or national delivery.', 'Same-day courier jobs when timing matters.', 'Furniture and large-item collections that need van capacity.', 'Pallet and freight movements where vehicle suitability is important.' ) ); ?></div><?php courierbid_placeholder_art( 'CUSTOMER USE CASES - PARCELS SAME DAY PALLET FREIGHT' ); ?></div></section>
	<section class="cb-internal-section"><div class="cb-container cb-split"><div><p class="cb-eyebrow">Safe comparison</p><h2>Choose the courier after bids arrive</h2><p>You do not have to accept the first quote. Review each bid and courier profile summary, then accept one bid when you are ready.</p><?php courierbid_number_list( array( 'Compare bid amount and estimated pickup time.', 'Check courier rating and completed-job context where available.', 'Match vehicle type to the item size and delivery route.', 'Keep full contact details protected until the correct job stage.' ) ); ?></div><div class="cb-quote-card"><strong><?php echo esc_html( 'Example bid comparison' ); ?></strong><span><b><?php echo esc_html( 'Best price' ); ?></b><em><?php echo esc_html( 'GBP 82' ); ?></em></span><span><b><?php echo esc_html( 'Fastest ETA' ); ?></b><em><?php echo esc_html( '2hr 45min' ); ?></em></span><span><b><?php echo esc_html( 'Vehicle match' ); ?></b><em><?php echo esc_html( 'Large van' ); ?></em></span><small><?php echo esc_html( 'Illustrative only: live jobs and private courier/customer data are not shown on public pages.' ); ?></small></div></div></section>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container cb-split"><div><p class="cb-eyebrow">After acceptance</p><h2>Track pickup, delivery, and proof</h2><p>Once payment is confirmed, the courier can start. Completion remains tied to delivery proof and customer/admin confirmation.</p><?php courierbid_number_list( array( 'Payment confirmation is required before courier pickup.', 'Proof of pickup and proof of delivery are tracked as delivery milestones.', 'Payout remains gated until completion checks pass.', 'Disputes block payout while evidence is reviewed.' ) ); ?></div><?php courierbid_placeholder_art( 'TRACKING FLOW - LIVE MAP AND PROOF PANEL' ); ?></div></section>
	<section class="cb-internal-section cb-internal-section--soft">
		<div class="cb-container">
			<div class="cb-section-heading"><p class="cb-eyebrow">Common Questions</p><h2>Everything customers ask before posting their first job</h2></div>
			<?php courierbid_faq_list( courierbid_public_faqs( 'customers' ) ); ?>
		</div>
	</section>
	<?php courierbid_final_cta( 'Get free quotes in minutes', 'No subscription. No listing fee. Pay only the bid you accept.', array(
		array( 'label' => 'Post your delivery', 'url' => '/register/' ),
	) ); ?>
	<?php
}

function courierbid_screen_for_couriers() {
	$stats = courierbid_public_stats();
	?>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container cb-split"><div><p class="cb-eyebrow">For verified couriers</p><h2>Win jobs by bidding on routes that fit your vehicle and schedule</h2><p>CourierBid gives approved couriers access to an available jobs board. You choose the jobs you want, submit your own bid, and complete proof-gated delivery milestones.</p><div class="cb-earnings-card"><span>Verification <strong>Required</strong></span><span>Bid access <strong>Approved only</strong></span><span>Payout <strong>After proof</strong></span><em><?php echo esc_html( 'Estimated weekly bid value placeholder' ); ?> <strong><?php echo esc_html( courierbid_public_stat_value( $stats['avg_weekly_earnings'] ?? 0, 'currency' ) ); ?></strong></em></div></div><?php courierbid_placeholder_art( 'COURIER JOB BOARD AND BID SUBMISSION' ); ?></div></section>
	<?php courierbid_public_stats_grid( array(
		array( 'key' => 'active_couriers', 'label' => 'Active couriers', 'format' => 'plus' ),
		array( 'key' => 'courier_keep_pct', 'label' => 'Kept from bid', 'format' => 'percent' ),
		array( 'key' => 'avg_weekly_earnings', 'label' => 'Average weekly earnings', 'format' => 'currency' ),
		array( 'key' => 'payout_window', 'label' => 'Stripe payouts', 'format' => 'text' ),
	) ); ?>
	<section class="cb-internal-section"><div class="cb-container"><div class="cb-section-heading"><p class="cb-eyebrow">How courier bidding works</p><h2>Five steps from verification to payout</h2><p>This flow does not allow unverified couriers to bid.</p></div><?php courierbid_card_grid( array(
		array( 'icon' => '1', 'title' => 'Apply free', 'text' => 'Create your courier profile and upload required identity, vehicle, insurance, and payout readiness details.' ),
		array( 'icon' => '2', 'title' => 'Get verified', 'text' => 'Admin reviews your documents. You cannot bid until the courier account is approved.' ),
		array( 'icon' => '3', 'title' => 'Browse available jobs', 'text' => 'Use the jobs board to find routes that match your vehicle type, location, and timing.' ),
		array( 'icon' => '4', 'title' => 'Submit your bid', 'text' => 'Set your own price and ETA. The customer compares your bid against other verified couriers.' ),
		array( 'icon' => '5', 'title' => 'Deliver and upload proof', 'text' => 'After acceptance and confirmed payment, complete pickup and delivery proof before payout release.' ),
	) ); ?></div></section>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container"><div class="cb-section-heading"><p class="cb-eyebrow">Vehicle types</p><h2>Common vehicle types supported</h2><p>Courier approval and job suitability still depend on documents, insurance, and marketplace review.</p></div><?php courierbid_card_grid( array(
		array( 'icon' => '&#128690;', 'title' => 'Bicycle', 'text' => 'Small city deliveries.' ),
		array( 'icon' => '&#128663;', 'title' => 'Hatchback', 'text' => 'Parcels and compact loads.' ),
		array( 'icon' => '&#128664;', 'title' => 'Car', 'text' => 'Same-day local routes.' ),
		array( 'icon' => '&#128656;', 'title' => 'Van', 'text' => 'Furniture and bulky items.' ),
		array( 'icon' => '&#128667;', 'title' => 'Large van', 'text' => 'Pallets, freight, and bigger jobs.' ),
	) ); ?></div></section>
	<section class="cb-internal-section"><div class="cb-container"><div class="cb-section-heading"><p class="cb-eyebrow">Why CourierBid</p><h2>Built around courier control</h2><p>No fixed shifts. No exclusivity. No subscription. Bid on the jobs that make sense for your business.</p></div><?php courierbid_card_grid( array(
		array( 'icon' => '&#128184;', 'title' => 'Set your own bid', 'text' => 'You price the work. Customers compare value, suitability, ETA, and trust signals.' ),
		array( 'icon' => '&#128197;', 'title' => 'Choose your own schedule', 'text' => 'Bid only on routes that fit your vehicle, location, and available time.' ),
		array( 'icon' => '&#128274;', 'title' => 'Payment before pickup', 'text' => 'Courier start is gated by confirmed customer payment, not frontend promises.' ),
		array( 'icon' => '&#128247;', 'title' => 'Proof protects everyone', 'text' => 'Pickup and delivery proof create the record needed for completion and payout review.' ),
		array( 'icon' => '&#9878;', 'title' => 'Dispute support', 'text' => 'Open disputes block payout while admin reviews evidence and job state.' ),
		array( 'icon' => '&#128241;', 'title' => 'Portal-first workflow', 'text' => 'Manage job feed, bids, delivery states, and documents from the courier portal.' ),
	) ); ?></div></section>
	<section class="cb-internal-section cb-internal-section--soft" id="verification"><div class="cb-container cb-split"><div><p class="cb-eyebrow">Verification required</p><h2>Only approved couriers can access bidding</h2><p>We verify every courier before bid access. This protects customers and prevents public pages from implying anyone can bid immediately.</p><?php courierbid_number_list( courierbid_public_verification_requirements() ); ?></div><?php courierbid_placeholder_art( 'VERIFICATION PROCESS IMAGE' ); ?></div></section>
	<section class="cb-internal-section">
		<div class="cb-container">
			<div class="cb-section-heading"><p class="cb-eyebrow">Courier FAQ</p><h2>Frequently asked questions</h2><p>Everything you need to know before applying.</p></div>
			<?php courierbid_faq_list( courierbid_public_faqs( 'couriers' ) ); ?>
		</div>
	</section>
	<?php courierbid_final_cta( 'Ready to start earning?', 'Apply in minutes. Verified in 24-48 hours. Start bidding as soon as you are approved.', array(
		array( 'label' => 'Apply to become a courier', 'url' => courierbid_courier_apply_url_path() ),
		array( 'label' => 'See verification requirements', 'url' => '/for-couriers/#verification' ),
	) ); ?>
	<?php
}

function courierbid_screen_service_landing( $screen ) {
	$all_pages = courierbid_seo_landing_pages_data();
	$data      = $all_pages[ $screen ] ?? $all_pages['same-day-courier'];
	$is_courier = 'courier' === ( $data['audience'] ?? '' );
	$primary_url = $is_courier ? courierbid_courier_apply_url_path() : '/register/';
	$secondary_url = $is_courier ? '/for-couriers/' : '/how-it-works/';
	$faq_rows = $data['faqs'] ?? array(
		array( 'question' => 'How quickly will I get bids?', 'answer' => 'Most customers receive suitable bids within minutes, depending on route, timing, item size, and courier availability.' ),
		array( 'question' => 'Are couriers verified?', 'answer' => 'Courier bidding is restricted to approved couriers, with verification and suitability checks owned by the marketplace plugin.' ),
		array( 'question' => 'How does payment work?', 'answer' => 'Customers pay only after accepting one bid. Amounts are calculated server-side and payment confirmation must come from Stripe verification.' ),
		array( 'question' => 'Can I track the delivery?', 'answer' => 'Tracking and proof workflows remain gated until payment is confirmed and courier delivery milestones are enabled.' ),
		array( 'question' => 'What happens if there is a dispute?', 'answer' => 'Disputes are reviewed by admins and block payout release while evidence is assessed.' ),
	);
	?>
	<section class="cb-seo-hero">
		<div class="cb-container">
			<p class="cb-badge"><?php echo esc_html( $data['badge'] ); ?></p>
			<h1><?php echo esc_html( $data['title'] ); ?></h1>
			<p><?php echo esc_html( $data['intro'] ); ?></p>
			<div class="cb-seo-cta-row">
				<a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( home_url( $primary_url ) ); ?>"><?php echo esc_html( $data['primary_cta'] ); ?></a>
				<a class="cb-button cb-button--secondary cb-button-secondary" href="<?php echo esc_url( home_url( $secondary_url ) ); ?>"><?php echo esc_html( $data['secondary_cta'] ); ?></a>
			</div>
			<div class="cb-seo-trust-line" aria-label="<?php echo esc_attr( 'Trust highlights' ); ?>">
				<span><?php echo esc_html( 'Verified couriers' ); ?></span>
				<span><?php echo esc_html( 'Instant bids' ); ?></span>
				<span><?php echo esc_html( 'Secure payment' ); ?></span>
				<span><?php echo esc_html( 'GPS tracking' ); ?></span>
			</div>
		</div>
	</section>
	<section class="cb-internal-section cb-seo-steps">
		<div class="cb-container">
			<div class="cb-section-heading">
				<h2><?php echo esc_html( 'How it works' ); ?></h2>
				<p><?php echo esc_html( 'Get your delivery quote in minutes' ); ?></p>
			</div>
			<?php courierbid_card_grid( array(
				array( 'icon' => '1', 'title' => $is_courier ? 'Apply and verify' : 'Post your job', 'text' => $is_courier ? 'Create your courier account and complete verification before bidding.' : 'Describe your delivery, set a budget, and publish in under 2 minutes.' ),
				array( 'icon' => '2', 'title' => $is_courier ? 'Browse suitable jobs' : 'Compare bids', 'text' => $is_courier ? 'Find delivery work by route, vehicle fit, timing, and budget.' : 'Verified couriers place bids with price, ETA, vehicle, and rating.' ),
				array( 'icon' => '3', 'title' => $is_courier ? 'Complete and get paid' : 'Book and track', 'text' => $is_courier ? 'Payment, proof, completion, and dispute checks gate payout release.' : 'Accept the best bid, pay securely, and track your delivery live.' ),
			) ); ?>
		</div>
	</section>
	<section class="cb-internal-section cb-internal-section--soft cb-seo-benefits">
		<div class="cb-container">
			<div class="cb-section-heading">
				<h2><?php echo esc_html( 'Why choose CourierBid?' ); ?></h2>
			</div>
			<?php courierbid_card_grid( array(
				array( 'icon' => '&#128176;', 'title' => 'Set your own budget', 'text' => 'Post with a budget range and let couriers compete for your job.' ),
				array( 'icon' => '&#10003;', 'title' => 'Verified couriers only', 'text' => 'Every courier must pass marketplace verification before bidding.' ),
				array( 'icon' => '&#128205;', 'title' => 'Live GPS tracking', 'text' => 'Track your delivery from pickup to drop-off once payment-gated delivery starts.' ),
				array( 'icon' => '&#128274;', 'title' => 'Escrow payment', 'text' => 'Customer payment is confirmed before pickup and payout remains gated after delivery.' ),
			), 'cb-card-grid--four' ); ?>
		</div>
	</section>
	<section class="cb-seo-trust-panel">
		<div class="cb-container cb-seo-trust-panel__grid">
			<div>
				<h2><?php echo esc_html( 'Trusted by thousands of customers and couriers' ); ?></h2>
				<p><?php echo esc_html( 'Every courier on CourierBid is verified, insured where required, and rated by real customers.' ); ?></p>
			</div>
			<div class="cb-seo-badges">
				<span><?php echo esc_html( 'ID Verified' ); ?></span>
				<span><?php echo esc_html( 'GTI Insured' ); ?></span>
				<span><?php echo esc_html( '4.8 avg rating' ); ?></span>
				<span><?php echo esc_html( 'GPS tracked' ); ?></span>
			</div>
		</div>
	</section>
	<section class="cb-internal-section cb-faq cb-seo-faq">
		<div class="cb-container">
			<div class="cb-section-heading">
				<h2><?php echo esc_html( 'Frequently asked questions' ); ?></h2>
			</div>
			<?php courierbid_faq_list( $faq_rows ); ?>
		</div>
	</section>
	<?php courierbid_final_cta( 'Ready to find a courier?', 'Post your delivery job now and get competitive bids in minutes.', array(
		array( 'label' => $data['primary_cta'], 'url' => $primary_url ),
		array( 'label' => 'Become a courier', 'url' => '/for-couriers/' ),
	) ); ?>
	<?php
}

function courierbid_screen_pricing() {
	$stats           = courierbid_public_stats();
	$commission_rate = (float) ( $stats['commission_rate'] ?? 0.12 );
	$commission_pct  = (int) round( $commission_rate * 100 );
	$keep_pct        = (int) ( $stats['courier_keep_pct'] ?? 88 );
	?>
	<section class="cb-internal-section"><div class="cb-container cb-pricing-panels"><article class="cb-paper cb-pricing-panel" aria-label="<?php echo esc_attr( 'Customer pricing' ); ?>"><span class="cb-badge"><?php echo esc_html( 'Customers' ); ?></span><h2>&#128100; <?php echo esc_html( 'Free to post and receive bids' ); ?></h2><p><?php echo esc_html( 'Customers can post a delivery job and compare courier bids. Payment should only happen after accepting one bid through the secure server-side payment flow.' ); ?></p><dl><div><dt>Post a job</dt><dd>Free</dd></div><div><dt>Receive bids</dt><dd>Free</dd></div><div><dt>Subscription</dt><dd>None</dd></div><div><dt>You pay</dt><dd>Accepted bid</dd></div><div><dt>Payment</dt><dd>Stripe-secured</dd></div></dl><a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( home_url( '/register/' ) ); ?>">Post a delivery job</a></article><article class="cb-paper cb-pricing-panel" aria-label="<?php echo esc_attr( 'Courier pricing' ); ?>"><span class="cb-badge cb-badge--success"><?php echo esc_html( 'Couriers' ); ?></span><h2>&#128656; <?php echo esc_html( 'Bid your price, keep your configured share' ); ?></h2><p><?php echo esc_html( 'Courier commission and payout timing come from marketplace settings and may change before production launch.' ); ?></p><dl><div><dt>Apply</dt><dd>Free</dd></div><div><dt>Bid access</dt><dd>After approval</dd></div><div><dt>Platform commission</dt><dd><?php echo esc_html( $commission_pct . '% placeholder' ); ?></dd></div><div><dt>Courier keeps</dt><dd><?php echo esc_html( $keep_pct . '% placeholder' ); ?></dd></div><div><dt>Payout timing</dt><dd><?php echo esc_html( (string) ( $stats['payout_window'] ?? '24-72' ) . 'h target' ); ?></dd></div></dl><a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( home_url( courierbid_courier_apply_url_path() ) ); ?>">Apply to become a courier</a></article></div></section>
	<section class="cb-internal-section"><div class="cb-container"><div class="cb-alert">&#128274; <?php echo esc_html( 'Pricing values shown here are configurable marketplace placeholders unless backed by final production settings. Courier payout must remain blocked until payment, proof of delivery, completion, and dispute checks pass.' ); ?></div></div></section>
	<section class="cb-internal-section"><div class="cb-container"><div class="cb-section-heading"><p class="cb-eyebrow">How money moves</p><h2>Clear pricing without enabling unsafe payment actions</h2></div><?php courierbid_card_grid( array(
		array( 'icon' => '&#128230;', 'title' => 'Customer accepts one bid', 'text' => 'The customer compares bids and accepts a single courier before payment is requested.' ),
		array( 'icon' => '&#128179;', 'title' => 'Stripe-secured payment', 'text' => 'Payment UI should remain tied to the safe backend payment lifecycle and webhook verification.' ),
		array( 'icon' => '&#128656;', 'title' => 'Courier completes proof', 'text' => 'Pickup and delivery proof are required before completion and payout review.' ),
		array( 'icon' => '&#9878;', 'title' => 'Dispute gate', 'text' => 'Open disputes block payout while evidence is reviewed.' ),
	), 'cb-card-grid--four' ); ?></div></section>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container"><div class="cb-section-heading"><p class="cb-eyebrow">Example fees</p><h2>Illustrative breakdowns only</h2><p>These examples use current configurable settings and are not final hardcoded business rules.</p></div><?php courierbid_card_grid( array(
		array( 'icon' => '&#128230;', 'title' => 'Small parcel example', 'text' => sprintf( 'If a bid is GBP 35.00 and commission is %d%%, the courier payout is calculated server-side.', $commission_pct ) ),
		array( 'icon' => '&#128656;', 'title' => 'Large item example', 'text' => sprintf( 'If a bid is GBP 120.00, the platform fee and courier payout use the configured %d%% placeholder rate.', $commission_pct ) ),
		array( 'icon' => '&#127981;', 'title' => 'Freight example', 'text' => 'Higher-value freight still follows the same proof, completion, and dispute payout gates.' ),
	) ); ?></div></section>
	<section class="cb-internal-section">
		<div class="cb-container">
			<div class="cb-section-heading"><h2>Common pricing questions</h2></div>
			<?php courierbid_faq_list( array(
				array( 'question' => 'Is it free for customers to post a delivery job?', 'answer' => 'The public pricing model currently presents job posting and bid comparison as free. The customer pays only after accepting one bid.' ),
				array( 'question' => 'Are platform fees final?', 'answer' => 'No. Public fee values are configurable placeholders unless confirmed by production settings and finance review.' ),
				array( 'question' => 'When is payment taken?', 'answer' => 'Payment should be requested after a customer accepts one bid and must be confirmed before courier pickup starts.' ),
				array( 'question' => 'When do couriers get paid?', 'answer' => 'Courier payout remains gated by proof of delivery, job completion confirmation, and dispute checks.' ),
			) ); ?>
		</div>
	</section>
	<?php
}

function courierbid_screen_trust_safety() {
	?>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container"><?php courierbid_card_grid( array(
		array( 'icon' => '&#128274;', 'title' => 'Escrow Payments', 'text' => 'Stripe holds your payment until delivery is confirmed and proof uploaded.' ),
		array( 'icon' => '&#10003;', 'title' => 'Verified Couriers', 'text' => 'Every courier passes ID, vehicle, and insurance checks before bidding.' ),
		array( 'icon' => '&#128205;', 'title' => 'Live Tracking', 'text' => 'GPS-verified proof of pickup and delivery. Follow every job in real time.' ),
		array( 'icon' => '&#9878;', 'title' => 'Dispute Support', 'text' => 'Admin reviews evidence and resolves disputes within 24 working hours.' ),
	), 'cb-card-grid--four' ); ?></div></section>
	<section class="cb-internal-section"><div class="cb-container cb-split"><div><p class="cb-eyebrow">Courier Verification</p><h2>Every courier verified before they can bid</h2><p>ID, right to work, vehicle documentation, and insurance checked and manually approved by our team.</p><?php courierbid_number_list( array( 'Identity verified', 'Vehicle checked', 'Insurance confirmed', 'Manual admin approval' ) ); ?></div><?php courierbid_placeholder_art( 'VERIFICATION FLOW' ); ?></div></section>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container cb-split"><?php courierbid_placeholder_art( 'PAYMENT ESCROW FLOW' ); ?><div><p class="cb-eyebrow">Payment Protection</p><h2>Funds held securely until delivery confirmed</h2><p>Customers pay through Stripe Connect. Funds are held in escrow and only released after proof of delivery is uploaded and confirmed.</p><div class="cb-flow-pills"><span>Customer pays</span><span>Stripe holds</span><span>Job confirmed</span><span>Payout released</span></div></div></div></section>
	<?php
}

function courierbid_screen_about() {
	?>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container cb-split"><div><p class="cb-eyebrow">Our Mission</p><h2>A fairer, more transparent way to hire a courier</h2><p>Traditional courier booking is opaque. Fixed prices, unknown couriers, no reviews. CourierBid changes that: customers post jobs, verified couriers compete, and you pick based on real data.</p><p>For couriers, we level the playing field. No referrals, no exclusivity, no subscriptions. Set your own price and earn on your terms.</p></div><?php courierbid_placeholder_art( 'MISSION IMAGE' ); ?></div></section>
	<?php courierbid_public_stats_grid( array(
		array( 'key' => 'jobs_count', 'label' => 'Jobs posted', 'format' => 'plus' ),
		array( 'key' => 'active_couriers', 'label' => 'Active couriers', 'format' => 'plus' ),
		array( 'key' => 'deliveries_count', 'label' => 'Deliveries', 'format' => 'plus' ),
		array( 'key' => 'cities_count', 'label' => 'UK cities', 'format' => 'plus' ),
	) ); ?>
	<section class="cb-internal-section"><div class="cb-container"><div class="cb-section-heading"><h2>Our values</h2></div><?php courierbid_card_grid( array(
		array( 'icon' => '&#128176;', 'title' => 'Transparency', 'text' => 'Every fee is visible. No hidden charges on either side.' ),
		array( 'icon' => '&#10003;', 'title' => 'Verified trust', 'text' => 'Couriers are checked before they bid. Customers are protected before they pay.' ),
		array( 'icon' => '&#9889;', 'title' => 'Speed', 'text' => 'Most jobs receive their first bid within 3 minutes.' ),
		array( 'icon' => '&#129309;', 'title' => 'Fairness', 'text' => 'Disputes are resolved by humans based on evidence.' ),
	), 'cb-card-grid--four' ); ?></div></section>
	<?php
}

function courierbid_screen_contact() {
	?>
	<section class="cb-internal-section cb-internal-section--soft">
		<div class="cb-container cb-contact-grid">
			<form class="cb-form" action="#" method="post" aria-describedby="cb-contact-status">
				<h2><?php echo esc_html( 'Send a message' ); ?></h2>
				<label for="cb-contact-name"><?php echo esc_html( 'Your name' ); ?><input id="cb-contact-name" name="contact_name" type="text" placeholder="<?php echo esc_attr( 'e.g. Sarah Jones' ); ?>" /></label>
				<label for="cb-contact-email"><?php echo esc_html( 'Email address' ); ?><input id="cb-contact-email" name="contact_email" type="email" placeholder="<?php echo esc_attr( 'e.g. sarah@example.com' ); ?>" /></label>
				<fieldset class="cb-chip-fieldset">
					<legend><?php echo esc_html( 'Enquiry type' ); ?></legend>
					<label class="cb-chip cb-chip--active"><input type="radio" name="enquiry_type" value="customer" checked /> <?php echo esc_html( 'Customer support' ); ?></label>
					<label class="cb-chip"><input type="radio" name="enquiry_type" value="courier" /> <?php echo esc_html( 'Courier support' ); ?></label>
					<label class="cb-chip"><input type="radio" name="enquiry_type" value="business" /> <?php echo esc_html( 'Business' ); ?></label>
					<label class="cb-chip"><input type="radio" name="enquiry_type" value="press" /> <?php echo esc_html( 'Press' ); ?></label>
					<label class="cb-chip"><input type="radio" name="enquiry_type" value="other" /> <?php echo esc_html( 'Other' ); ?></label>
				</fieldset>
				<label for="cb-contact-message"><?php echo esc_html( 'Message' ); ?><textarea id="cb-contact-message" name="message" placeholder="<?php echo esc_attr( 'Tell us how we can help...' ); ?>"></textarea></label>
				<button class="cb-button cb-button-contained cb-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Contact form coming soon' ); ?></button>
				<p id="cb-contact-status" class="cb-alert cb-form-status cb-form-status--warning" role="status" aria-live="polite"><?php echo esc_html( 'Contact submission is not available yet.' ); ?></p>
				<p><?php echo esc_html( 'We aim to respond within 2 working hours.' ); ?></p>
			</form>
			<aside class="cb-contact-cards">
				<?php
				courierbid_contact_card( '&#128231; General', 'hello@courierbid.com' );
				courierbid_contact_card( '&#128656; Courier support', 'couriers@courierbid.com' );
				courierbid_contact_card( '&#128188; Business', 'business@courierbid.com' );
				courierbid_contact_card( '&#128240; Press', 'press@courierbid.com' );
				?>
				<div class="cb-help-card"><h3><?php echo esc_html( 'Looking for quick answers?' ); ?></h3><p><?php echo esc_html( 'Browse our Help Centre for instant answers about deliveries, payments, and disputes.' ); ?></p><a href="<?php echo esc_url( home_url( '/help/' ) ); ?>"><?php echo esc_html( 'Visit Help Centre' ); ?></a></div>
			</aside>
		</div>
	</section>
	<?php
}

function courierbid_contact_card( $title, $email ) {
	?>
	<div class="cb-contact-card"><strong><?php echo wp_kses_post( $title ); ?></strong><a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></div>
	<?php
}

function courierbid_screen_faq() {
	$categories = array( '&#128230; Jobs & Bidding', '&#128100; Customers', '&#128656; Couriers', '&#128179; Payments', '&#128205; Tracking & Proof', '&#9878; Disputes & Refunds', '&#128274; Privacy' );
	$questions  = array(
		array( 'question' => 'How do bids work?', 'answer' => 'A customer posts one delivery job. Verified couriers can submit bids with price, ETA, vehicle type, and suitability. The customer compares the bids before choosing one.' ),
		array( 'question' => 'Who can bid on jobs?', 'answer' => 'Only verified or admin-approved couriers should be able to bid. Public pages do not grant bid access and unverified couriers must complete onboarding first.' ),
		array( 'question' => 'How do customers choose a courier?', 'answer' => 'Customers compare price, rating context, ETA, vehicle type, and job suitability. The marketplace is designed so only one bid can be accepted for a job.' ),
		array( 'question' => 'When is payment taken?', 'answer' => 'Payment should be requested after a customer accepts one bid. Payment totals and platform fees must be calculated server-side, not trusted from the frontend.' ),
		array( 'question' => 'When do couriers get paid?', 'answer' => 'Courier payout is not released until proof of delivery, completion confirmation or admin approval, and dispute checks pass.' ),
		array( 'question' => 'What happens if delivery fails?', 'answer' => 'The customer or support team can use the dispute workflow. Admin reviews job status, messages, proof records, and payment state before resolving the issue.' ),
		array( 'question' => 'Is proof of delivery required?', 'answer' => 'Yes. Delivery completion and payout gates depend on proof of pickup and proof of delivery records rather than public page claims.' ),
		array( 'question' => 'How do disputes and refunds work?', 'answer' => 'Disputes block payout while evidence is reviewed. Refunds should only be processed through server-side payment logic with audit logging.' ),
		array( 'question' => 'What verification do couriers need?', 'answer' => 'Courier verification can include photo ID, right to work, vehicle registration, insurance, goods-in-transit cover, and payout account readiness.' ),
		array( 'question' => 'When are contact details shared?', 'answer' => 'Full customer and courier contact details should stay protected until the correct accepted-and-paid job stage.' ),
		array( 'question' => 'How does insurance or vehicle suitability work?', 'answer' => 'Customers can compare vehicle type and suitability before accepting. Couriers are expected to maintain appropriate insurance and only bid for jobs they can complete safely.' ),
	);
	?>
	<?php courierbid_faq_category_panel( $categories, $questions ); ?>
	<?php courierbid_final_cta( 'Still have questions?', 'Our support team responds within 2 working hours. Or browse the Help Centre for instant answers.', array(
		array( 'label' => 'Post a delivery job', 'url' => '/register/' ),
		array( 'label' => 'Join as a courier', 'url' => courierbid_courier_apply_url_path() ),
		array( 'label' => 'Contact support', 'url' => '/contact/' ),
	) ); ?>
	<?php
}

function courierbid_screen_blog_index() {
	$posts = array(
		array( 'category' => 'For Couriers', 'title' => 'Top 5 tips for winning more bids as a UK courier', 'meta' => 'CourierBid Team | 8 min read' ),
		array( 'category' => 'Industry', 'title' => 'UK same-day delivery market: what is changing in 2026', 'meta' => 'CourierBid Team | 6 min read' ),
		array( 'category' => 'For Customers', 'title' => 'How to choose the right courier for fragile items', 'meta' => 'CourierBid Team | 4 min read' ),
		array( 'category' => 'Guides', 'title' => 'Understanding goods in transit insurance for couriers', 'meta' => 'CourierBid Team | 7 min read' ),
		array( 'category' => 'For Couriers', 'title' => 'How payout timing works on CourierBid', 'meta' => 'CourierBid Team | 3 min read' ),
		array( 'category' => 'For Customers', 'title' => 'Business delivery accounts: how CourierBid helps SMEs', 'meta' => 'CourierBid Team | 5 min read' ),
	);
	?>
	<section class="cb-blog-filter-wrap"><div class="cb-container cb-filter-row"><span class="is-active">All</span><span>For Customers</span><span>For Couriers</span><span>Industry</span><span>Guides</span></div></section>
	<section class="cb-internal-section"><div class="cb-container cb-split cb-split--wide"><?php courierbid_placeholder_art( 'FEATURED ARTICLE IMAGE' ); ?><div><span class="cb-chip cb-chip--active">For Customers</span><h2>How competitive courier bidding can improve delivery choices</h2><p>CourierBid lets customers compare bids from verified couriers by price, timing, rating, and vehicle fit before choosing.</p><p class="cb-meta-line">CourierBid Team | 15 May 2026 | 5 min read</p><a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( home_url( '/blog/how-to-save-30-on-your-next-courier-delivery/' ) ); ?>">Read article</a></div></div></section>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container"><div class="cb-blog-grid"><?php foreach ( $posts as $post ) : ?><article class="cb-blog-card"><?php courierbid_placeholder_art( 'BLOG IMAGE' ); ?><span class="cb-chip"><?php echo esc_html( $post['category'] ); ?></span><h3><?php echo esc_html( $post['title'] ); ?></h3><p><?php echo esc_html( $post['meta'] ); ?></p></article><?php endforeach; ?></div></div></section>
	<section class="cb-newsletter"><div class="cb-container"><h2>Stay up to date on courier and delivery trends</h2><p>Guides for customers, couriers, and UK businesses. No spam. Unsubscribe any time.</p><form action="#" method="post" aria-describedby="cb-newsletter-status"><label class="screen-reader-text" for="cb-newsletter-email">Email address</label><input id="cb-newsletter-email" name="newsletter_email" type="email" placeholder="Enter your email address" /><button class="cb-button cb-button-contained cb-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true">Newsletter coming soon</button></form><p id="cb-newsletter-status" class="cb-alert cb-form-status cb-form-status--warning" role="status" aria-live="polite">Newsletter signup is not available yet.</p><span>No spam | Unsubscribe any time</span></div></section>
	<?php
}

function courierbid_screen_blog_article() {
	?>
	<section class="cb-article-image"><?php courierbid_placeholder_art( 'ARTICLE HERO IMAGE' ); ?></section>
	<section class="cb-internal-section"><div class="cb-container cb-article-layout"><aside class="cb-sidebar"><strong>In this article</strong><a href="#why-couriers-bid-lower">Why couriers bid lower</a><a href="#compare-bids">How to compare bids</a><a href="#verification">Verification matters</a><a href="#after-pay">What happens after you pay</a><a href="#repeat-savings">Tips for repeat savings</a></aside><article class="cb-article"><p>Traditional courier booking is a black box. Fixed prices, no comparison, and no way to know if you are overpaying. CourierBid changes that by introducing a bidding model.</p><h2 id="why-couriers-bid-lower">Why couriers bid lower</h2><p>When multiple couriers compete for the same job, each prices their bid to win the work. The result is typically 20-40% below a single fixed-rate courier.</p><?php courierbid_placeholder_art( 'IN-ARTICLE IMAGE' ); ?><h2 id="compare-bids">How to compare bids effectively</h2><p>Do not just sort by price. CourierBid shows completed jobs, rating, cancellation rate, and vehicle type so you can choose the best value.</p><h2 id="verification">Verification matters</h2><p>Verified courier profiles help you balance price with trust, vehicle suitability, and previous delivery history.</p><h2 id="after-pay">What happens after you pay</h2><p>Payments remain protected while the courier completes pickup, transit, and proof of delivery checks.</p><h2 id="repeat-savings">Tips for repeat savings</h2><p>Save frequent routes and compare bids across several verified couriers before accepting.</p></article><aside class="cb-article-side"><div class="cb-help-card cb-help-card--blue"><h3>Try CourierBid free</h3><p>Post a delivery job and receive competitive bids in minutes.</p><a href="<?php echo esc_url( home_url( '/register/' ) ); ?>">Get free quotes &rarr;</a></div></aside></div></section>
	<?php
}

function courierbid_screen_help() {
	$topics = array(
		array( 'icon' => '&#128100;', 'title' => 'Customer help', 'items' => array(
			array( 'label' => 'Posting a job', 'url' => '/faq/' ),
			array( 'label' => 'Comparing bids', 'url' => '/faq/' ),
			array( 'label' => 'Making a payment', 'url' => '/faq/' ),
			array( 'label' => 'Tracking your delivery', 'url' => '/faq/' ),
			array( 'label' => 'Raising a dispute', 'url' => '/faq/' ),
		) ),
		array( 'icon' => '&#128656;', 'title' => 'Courier help', 'items' => array(
			array( 'label' => 'Getting verified', 'url' => '/faq/' ),
			array( 'label' => 'Placing a bid', 'url' => '/faq/' ),
			array( 'label' => 'Updating delivery status', 'url' => '/faq/' ),
			array( 'label' => 'Uploading proof', 'url' => '/faq/' ),
			array( 'label' => 'Getting paid', 'url' => '/faq/' ),
		) ),
		array( 'icon' => '&#128179;', 'title' => 'Payments', 'items' => array(
			array( 'label' => 'Stripe Connect', 'url' => '/faq/' ),
			array( 'label' => 'Refunds and disputes', 'url' => '/faq/' ),
			array( 'label' => 'Platform fees', 'url' => '/pricing/' ),
			array( 'label' => 'Invoice downloads', 'url' => '/faq/' ),
			array( 'label' => 'Failed payments', 'url' => '/faq/' ),
		) ),
		array( 'icon' => '&#9878;', 'title' => 'Disputes', 'items' => array(
			array( 'label' => 'Opening a dispute', 'url' => '/faq/' ),
			array( 'label' => 'Evidence guidelines', 'url' => '/faq/' ),
			array( 'label' => 'Resolution timelines', 'url' => '/faq/' ),
			array( 'label' => 'Appeals process', 'url' => '/faq/' ),
			array( 'label' => 'Cancellations', 'url' => '/faq/' ),
		) ),
	);
	$popular = array(
		array( 'title' => 'How to post your first delivery job', 'url' => '/blog/how-to-save-30-on-your-next-courier-delivery/' ),
		array( 'title' => 'Understanding the 12% platform fee', 'url' => '/pricing/' ),
		array( 'title' => 'How to upload proof of delivery', 'url' => '/help/' ),
		array( 'title' => 'Raising a dispute: step by step', 'url' => '/faq/' ),
		array( 'title' => 'When and how couriers get paid', 'url' => '/for-couriers/' ),
		array( 'title' => 'How courier verification works', 'url' => '/for-couriers/#verification' ),
	);
	?>
	<section class="cb-internal-section cb-internal-section--soft"><div class="cb-container"><div class="cb-section-heading"><h2>Browse by topic</h2></div><?php courierbid_topic_cards( $topics ); ?></div></section>
	<section class="cb-internal-section"><div class="cb-container"><div class="cb-section-heading"><h2>Most viewed articles</h2></div><?php courierbid_article_cards( $popular, 'cb-article-card-grid--six' ); ?></div></section>
	<?php courierbid_support_cta_cards( array(
		array( 'icon' => '&#128100;', 'title' => 'Customer help', 'text' => 'Find answers about posting jobs, payments, and tracking.', 'label' => 'Post a delivery job', 'url' => '/register/' ),
		array( 'icon' => '&#128656;', 'title' => 'Courier help', 'text' => 'Get help with verification, bidding, proof upload, and payouts.', 'label' => 'Join as a courier', 'url' => courierbid_courier_apply_url_path() ),
		array( 'icon' => '&#128172;', 'title' => 'Contact support', 'text' => "Can't find your answer? Our team responds within 2 hours.", 'label' => 'Contact support', 'url' => '/contact/' ),
	) ); ?>
	<?php
}

function courierbid_screen_tracking_search() {
	?>
	<section class="cb-internal-section cb-internal-section--soft">
		<div class="cb-container cb-split">
			<div>
				<p class="cb-eyebrow"><?php echo esc_html( 'Track your delivery' ); ?></p>
				<h2><?php echo esc_html( 'Tracking is designed for safe delivery updates' ); ?></h2>
				<p><?php echo esc_html( 'The latest Figma file includes public tracking search and result screens. This WordPress shell is present for design parity, but public live lookup remains disabled until secure tracking-code rules and proof visibility are reviewed.' ); ?></p>
				<form class="cb-form-card cb-tracking-preview-form" action="<?php echo esc_url( home_url( '/tracking/example/' ) ); ?>" method="get" aria-describedby="cb-tracking-preview-status">
					<label>
						<?php echo esc_html( 'Job ID or tracking code' ); ?>
						<input type="text" name="tracking_code" placeholder="<?php echo esc_attr( 'e.g. JOB-2891' ); ?>" disabled aria-disabled="true" />
					</label>
					<button class="cb-button cb-button-warning is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Tracking lookup locked' ); ?></button>
					<p id="cb-tracking-preview-status" class="cb-alert cb-form-status cb-form-status--warning"><?php echo esc_html( 'Customer/admin portal tracking remains permission checked. Public tracking must not expose private proof files, locations, or contact details.' ); ?></p>
				</form>
			</div>
			<article class="cb-card cb-tracking-preview-card">
				<span class="cb-status-pill"><?php echo esc_html( 'Design parity shell' ); ?></span>
				<h3><?php echo esc_html( 'Safe tracking states' ); ?></h3>
				<ul class="cb-check-list">
					<li><?php echo esc_html( 'Job posted and payment confirmed' ); ?></li>
					<li><?php echo esc_html( 'Proof of pickup uploaded through private storage' ); ?></li>
					<li><?php echo esc_html( 'In transit status from server events' ); ?></li>
					<li><?php echo esc_html( 'Delivery proof visible only after permission checks' ); ?></li>
				</ul>
			</article>
		</div>
	</section>
	<?php
}

function courierbid_screen_tracking_result() {
	?>
	<section class="cb-internal-section">
		<div class="cb-container cb-tracking-preview">
			<div class="cb-section-head">
				<p class="cb-eyebrow"><?php echo esc_html( 'Tracking result preview' ); ?></p>
				<h2><?php echo esc_html( 'Delivery status timeline' ); ?></h2>
				<p><?php echo esc_html( 'This is a non-live Figma parity preview. It does not query public tracking data or reveal proof files, GPS coordinates, customer contact details, courier contact details, or private notes.' ); ?></p>
			</div>
			<div class="cb-dashboard-grid cb-dashboard-grid--three">
				<?php
				foreach (
					array(
						array( 'label' => 'Payment', 'value' => 'Server confirmed only' ),
						array( 'label' => 'Pickup proof', 'value' => 'Private file gated' ),
						array( 'label' => 'Delivery', 'value' => 'Awaiting safe lookup' ),
					) as $item
				) :
					?>
					<article class="cb-card-elevated cb-dashboard-card">
						<span><?php echo esc_html( $item['label'] ); ?></span>
						<strong><?php echo esc_html( $item['value'] ); ?></strong>
					</article>
				<?php endforeach; ?>
			</div>
			<section class="cb-alert cb-state cb-state--warning">
				<span class="cb-alert cb-state__icon" aria-hidden="true">!</span>
				<h3><?php echo esc_html( 'Public tracking backend pending' ); ?></h3>
				<p><?php echo esc_html( 'Add a permission-aware tracking endpoint before this screen displays live delivery rows. Customer and admin portal tracking remain the safe source of truth.' ); ?></p>
			</section>
		</div>
	</section>
	<?php
}

function courierbid_screen_legal( $screen ) {
	$data = array(
		'terms'   => array(
			array( 'Introduction and Agreement', 'By using CourierBid, you agree to these Terms and Conditions. These terms govern posting jobs, placing bids, making payments, and receiving payouts through Stripe Connect.' ),
			array( 'Platform Role', 'CourierBid operates as a marketplace intermediary only. Delivery services are carried out by independent verified couriers.' ),
			array( 'Customer Obligations', 'Customers must provide accurate delivery information, ensure items are legal and properly packaged, and use platform payments.' ),
			array( 'Courier Obligations', 'Couriers must maintain verification, hold insurance, complete accepted jobs, and upload proof of pickup and delivery.' ),
			array( 'Payments and Commission', 'All payments are processed through Stripe Connect. CourierBid deducts a 12% platform commission from courier payouts.' ),
			array( 'Disputes and Refunds', 'Customers have a 4-hour window after delivery to raise a dispute. Admin resolves based on evidence.' ),
			array( 'Intellectual Property', 'All content, branding, and design on CourierBid is owned by CourierBid Ltd.' ),
			array( 'Governing Law', 'These terms are governed by the laws of England and Wales.' ),
		),
		'privacy' => array(
			array( 'What we collect', 'We collect account information, delivery addresses, payment references, identity documents, and usage data.' ),
			array( 'How we use your data', 'Your data is used to operate the marketplace, verify couriers, process payments, resolve disputes, and improve the platform.' ),
			array( 'Payment data', 'Payment information is handled by Stripe. CourierBid does not store card numbers.' ),
			array( 'Document uploads', 'Courier verification documents are stored securely and restricted to verification admins.' ),
			array( 'Data sharing', 'We share data with Stripe, storage providers, analytics tools, and as required by law.' ),
			array( 'Your rights', 'Under UK GDPR, you can access, correct, or delete your data by contacting privacy@courierbid.com.' ),
			array( 'Cookies', 'We use cookies for session management, analytics, and preferences.' ),
			array( 'Contact', 'For privacy questions: privacy@courierbid.com.' ),
		),
		'cookies' => array(
			array( 'What are cookies?', 'Cookies are small files stored on your device to keep you logged in and remember preferences.' ),
			array( 'Essential cookies', 'Required cookies include session tokens, CSRF security tokens, and login state.' ),
			array( 'Analytics cookies', 'Anonymised analytics help us understand platform usage. These can be declined.' ),
			array( 'Preference cookies', 'Preference cookies remember your settings and notification choices.' ),
			array( 'Third-party cookies', 'Stripe may set cookies when processing payments.' ),
			array( 'Your controls', 'You can manage cookie preferences or block cookies in your browser.' ),
		),
	);
	?>
	<section class="cb-internal-section"><div class="cb-container cb-legal-layout"><aside class="cb-sidebar"><strong>Contents</strong><?php foreach ( $data[ $screen ] as $index => $row ) : ?><a href="#legal-<?php echo esc_attr( (string) $index ); ?>"><?php echo esc_html( $row[0] ); ?></a><?php endforeach; ?></aside><article class="cb-legal-content"><?php foreach ( $data[ $screen ] as $index => $row ) : ?><section id="legal-<?php echo esc_attr( (string) $index ); ?>"><h2><?php echo esc_html( ( $index + 1 ) . '. ' . $row[0] ); ?></h2><p><?php echo esc_html( $row[1] ); ?></p></section><?php endforeach; ?></article></div></section>
	<?php
}

function courierbid_faq_list( $items ) {
	?>
	<div class="cb-faq-panel cb-faq-panel--centered">
		<?php foreach ( $items as $index => $item ) : ?>
			<details <?php echo 0 === $index ? 'open' : ''; ?>>
				<summary><?php echo esc_html( $item['question'] ); ?></summary>
				<p><?php echo esc_html( $item['answer'] ); ?></p>
			</details>
		<?php endforeach; ?>
	</div>
	<?php
}

function courierbid_final_cta( $title, $intro, $buttons ) {
	?>
	<section class="cb-final-cta cb-final-cta--internal">
		<div class="cb-container">
			<h2><?php echo esc_html( $title ); ?></h2>
			<?php if ( '' !== $intro ) : ?>
				<p><?php echo esc_html( $intro ); ?></p>
			<?php endif; ?>
			<div>
				<?php foreach ( $buttons as $index => $button ) : ?>
					<a class="cb-button <?php echo esc_attr( 0 === $index ? 'cb-button--light cb-button-secondary' : 'cb-button-outlined cb-button--outline cb-button-outline' ); ?>" href="<?php echo esc_url( home_url( $button['url'] ) ); ?>"><?php echo esc_html( $button['label'] ); ?></a>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
}

function courierbid_number_list( $items ) {
	?>
	<ol class="cb-number-list">
		<?php foreach ( $items as $item ) : ?><li><?php echo esc_html( $item ); ?></li><?php endforeach; ?>
	</ol>
	<?php
}

function courierbid_render_auth_screen( $screen ) {
	$current_path  = courierbid_internal_current_path();
	$selected_role = isset( $_GET['role'] ) && 'courier' === sanitize_key( wp_unslash( $_GET['role'] ) ) ? 'courier' : 'customer';
	if ( in_array( $current_path, array( 'courier/register', 'become-a-courier' ), true ) ) {
		$selected_role = 'courier';
	}
	$auth = array(
		'login'           => array( 'title' => 'Welcome back', 'intro' => 'Sign in to your CourierBid account', 'brand' => 'The UK courier bidding marketplace for customers and couriers.', 'button' => 'Sign in' ),
		'register'        => array( 'title' => 'Create your account', 'intro' => 'Get started in 30 seconds. Choose your role.', 'brand' => "Join the UK's fastest-growing courier marketplace.", 'button' => 'Create account' ),
		'forgot-password' => array( 'title' => 'Forgot your password?', 'intro' => "Enter your email address and we'll send you a secure reset link.", 'brand' => 'Reset your password securely.', 'button' => 'Send reset link' ),
		'verify-email'    => array( 'title' => 'Check your email', 'intro' => "We've sent a verification link. Verify your email to finish account setup.", 'brand' => 'Almost there. Verify your email to get started.', 'button' => 'Back to sign in' ),
	);
	$data = $auth[ $screen ];
	?>
	<div class="cb-auth-page cb-auth-<?php echo esc_attr( $screen ); ?>">
		<header class="cb-auth-nav"><a class="cb-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">CourierBid</a><div><span>Need help?</span><a href="<?php echo esc_url( home_url( '/help/' ) ); ?>">Help Centre</a></div></header>
		<main class="cb-auth-layout">
			<section class="cb-auth-brand"><h1>CourierBid</h1><p><?php echo esc_html( $data['brand'] ); ?></p><ul><li>Verified couriers across the UK</li><li>Competitive bids, not fixed prices</li><li>Secure payments via Stripe</li><li>Live tracking from pickup to delivery</li></ul></section>
			<section class="cb-auth-card">
				<?php if ( 'verify-email' === $screen ) : ?><div class="cb-auth-icon">&#128231;</div><?php endif; ?>
				<h2><?php echo esc_html( $data['title'] ); ?></h2><p><?php echo esc_html( $data['intro'] ); ?></p>
				<?php if ( 'verify-email' !== $screen ) : ?>
					<?php if ( in_array( $screen, array( 'login', 'register' ), true ) ) : ?>
						<button class="cb-auth-google" type="button"><strong>G</strong><span><?php echo esc_html( 'login' === $screen ? 'Continue with Google' : 'Sign up with Google' ); ?></span></button>
						<div class="cb-auth-divider"><span><?php echo esc_html( 'login' === $screen ? 'or sign in with email' : 'or continue with email' ); ?></span></div>
					<?php endif; ?>
					<?php if ( 'register' === $screen ) : ?><div class="cb-role-row"><label class="<?php echo esc_attr( 'customer' === $selected_role ? 'is-active' : '' ); ?>"><input class="screen-reader-text" type="radio" name="account_role" value="customer" <?php checked( 'customer', $selected_role ); ?> />&#128230;<strong>I want to send a delivery</strong><span>Post jobs, compare bids, track deliveries</span></label><label class="<?php echo esc_attr( 'courier' === $selected_role ? 'is-active' : '' ); ?>"><input class="screen-reader-text" type="radio" name="account_role" value="courier" <?php checked( 'courier', $selected_role ); ?> />&#128656;<strong>I want to earn as a courier</strong><span>Browse jobs, place bids, get paid</span></label></div><?php endif; ?>
					<form class="cb-form" action="<?php echo esc_url( home_url( '/' . $screen . '/' ) ); ?>" method="post" aria-describedby="cb-auth-status">
						<?php if ( 'login' === $screen ) : ?>
							<input type="hidden" name="courierbid_auth_action" value="login" />
							<input type="hidden" name="redirect_to" value="<?php echo esc_attr( isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '' ); ?>" />
							<?php wp_nonce_field( 'courierbid_frontend_login', 'courierbid_login_nonce' ); ?>
						<?php endif; ?>
						<?php if ( 'register' === $screen ) : ?>
							<input type="hidden" name="courierbid_auth_action" value="register" />
							<?php wp_nonce_field( 'courierbid_frontend_register', 'courierbid_register_nonce' ); ?>
						<?php endif; ?>
						<?php if ( 'forgot-password' === $screen ) : ?>
							<input type="hidden" name="courierbid_auth_action" value="forgot-password" />
							<?php wp_nonce_field( 'courierbid_frontend_forgot_password', 'courierbid_forgot_nonce' ); ?>
						<?php endif; ?>
						<?php if ( 'register' === $screen ) : ?><div class="cb-form-row"><label for="cb-auth-name">Full name<input id="cb-auth-name" name="full_name" placeholder="Sarah Jones" /></label><label for="cb-auth-phone">Phone (optional)<input id="cb-auth-phone" name="phone" placeholder="+44 7700 900000" /></label></div><?php endif; ?>
						<label for="cb-auth-email"><?php echo esc_html( 'login' === $screen ? 'Email or username' : 'Email address' ); ?><input id="cb-auth-email" name="<?php echo esc_attr( 'login' === $screen ? 'log' : 'email' ); ?>" type="<?php echo esc_attr( 'login' === $screen ? 'text' : 'email' ); ?>" autocomplete="<?php echo esc_attr( 'login' === $screen ? 'username' : 'email' ); ?>" placeholder="<?php echo esc_attr( 'login' === $screen ? 'you@example.com or username' : 'you@example.com' ); ?>" <?php echo 'login' === $screen ? 'required' : ''; ?> /></label>
						<?php if ( 'forgot-password' !== $screen ) : ?><label for="cb-auth-password">Password<input id="cb-auth-password" name="<?php echo esc_attr( 'login' === $screen ? 'pwd' : 'password' ); ?>" type="password" autocomplete="<?php echo esc_attr( 'login' === $screen ? 'current-password' : 'new-password' ); ?>" placeholder="<?php echo esc_attr( 'register' === $screen ? 'Min 8 characters' : 'Enter your password' ); ?>" <?php echo 'login' === $screen ? 'required' : ''; ?> /></label><?php endif; ?>
						<?php if ( 'register' === $screen ) : ?><div class="cb-password-strength" aria-label="<?php echo esc_attr( 'Password strength' ); ?>"><span></span><span></span><span></span><strong><?php echo esc_html( 'Password strength: add 8+ characters, a number, and a symbol.' ); ?></strong></div><?php endif; ?>
						<?php if ( 'login' === $screen ) : ?><div class="cb-auth-form-row"><label class="cb-check"><input name="rememberme" type="checkbox" value="forever" /> Remember me</label><a href="<?php echo esc_url( home_url( '/forgot-password/' ) ); ?>">Forgot password?</a></div><?php endif; ?>
						<?php if ( 'register' === $screen ) : ?><label for="cb-auth-confirm">Confirm password<input id="cb-auth-confirm" name="password_confirm" type="password" placeholder="Repeat password" /></label><label class="cb-check"><input name="marketing_opt_in" type="checkbox" /> Send me delivery tips, courier offers, and product updates.</label><label class="cb-check"><input name="terms" type="checkbox" /> I agree to the <a href="<?php echo esc_url( home_url( '/legal/terms/' ) ); ?>">Terms and Conditions</a> and <a href="<?php echo esc_url( home_url( '/legal/privacy/' ) ); ?>">Privacy Policy</a></label><?php endif; ?>
						<button class="cb-button cb-button-contained cb-button--primary cb-button-primary" type="submit"><?php echo esc_html( $data['button'] ); ?></button>
						<?php $login_status = 'login' === $screen ? courierbid_login_status() : null; ?>
						<?php $auth_status = 'login' !== $screen ? courierbid_auth_status() : null; ?>
						<?php if ( 'login' === $screen && $login_status ) : ?>
							<p id="cb-auth-status" class="cb-alert cb-form-status cb-form-status--<?php echo esc_attr( $login_status['tone'] ); ?>" role="status" aria-live="polite"><?php echo esc_html( $login_status['message'] ); ?></p>
						<?php elseif ( 'login' === $screen ) : ?>
							<p id="cb-auth-status" class="cb-alert cb-form-status cb-form-status--success" role="status" aria-live="polite"><?php echo esc_html( 'Use your WordPress account credentials to sign in.' ); ?></p>
						<?php elseif ( $auth_status ) : ?>
							<p id="cb-auth-status" class="cb-alert cb-form-status cb-form-status--<?php echo esc_attr( $auth_status['tone'] ); ?>" role="status" aria-live="polite"><?php echo esc_html( $auth_status['message'] ); ?></p>
						<?php else : ?>
							<p id="cb-auth-status" class="cb-alert cb-form-status cb-form-status--success" role="status" aria-live="polite"><?php echo esc_html( 'This form uses WordPress account handlers, nonces, and marketplace role assignment.' ); ?></p>
						<?php endif; ?>
					</form>
				<?php else : ?>
					<?php $auth_status = courierbid_auth_status(); ?>
					<a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php echo esc_html( $data['button'] ); ?></a>
					<?php if ( $auth_status ) : ?><p id="cb-auth-status" class="cb-alert cb-form-status cb-form-status--<?php echo esc_attr( $auth_status['tone'] ); ?>" role="status" aria-live="polite"><?php echo esc_html( $auth_status['message'] ); ?></p><?php endif; ?>
					<form class="cb-form cb-auth-resend" action="<?php echo esc_url( home_url( '/verify-email/' ) ); ?>" method="post" aria-describedby="cb-auth-status">
						<input type="hidden" name="courierbid_auth_action" value="resend-verification" />
						<?php wp_nonce_field( 'courierbid_frontend_resend_verification', 'courierbid_resend_nonce' ); ?>
						<label for="cb-auth-resend-email"><?php echo esc_html( 'Resend verification email' ); ?><input id="cb-auth-resend-email" name="email" type="email" placeholder="<?php echo esc_attr( 'you@example.com' ); ?>" /></label>
						<button class="cb-button" type="submit"><?php echo esc_html( 'Resend email' ); ?></button>
					</form>
					<p><?php echo esc_html( "Didn't receive the email? Check your spam folder or request a new link above." ); ?></p>
				<?php endif; ?>
				<?php if ( 'login' === $screen ) : ?><a href="<?php echo esc_url( home_url( '/register/' ) ); ?>">Don't have an account? Sign up &rarr;</a><?php endif; ?>
				<?php if ( 'forgot-password' === $screen ) : ?><a href="<?php echo esc_url( home_url( '/login/' ) ); ?>">&larr; Back to sign in</a><div class="cb-auth-success"><strong>Check your email</strong><p>We've sent a reset link to you@example.com.</p></div><?php endif; ?>
				<?php if ( in_array( $screen, array( 'login', 'register' ), true ) ) : ?><p class="cb-auth-secure">&#128274; Secured by Stripe. Your details are encrypted.</p><?php endif; ?>
			</section>
		</main>
	</div>
	<?php
}
