<?php
/**
 * Static Page 5 Customer Portal screens for the CourierBid theme.
 *
 * @package CourierBid_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the customer portal shortcode and virtual routes.
 *
 * @return void
 */
function courierbid_customer_portal_register() {
	add_shortcode( 'courierbid_customer_portal', 'courierbid_customer_portal_shortcode' );
}
add_action( 'init', 'courierbid_customer_portal_register' );
add_action( 'template_redirect', 'courierbid_customer_portal_maybe_render_route', 0 );
add_filter( 'redirect_canonical', 'courierbid_customer_portal_disable_canonical_redirect', 10, 2 );

/**
 * Render a customer portal shortcode.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function courierbid_customer_portal_shortcode( $atts ) {
	$atts   = shortcode_atts( array( 'screen' => 'dashboard' ), $atts, 'courierbid_customer_portal' );
	$screen = sanitize_key( $atts['screen'] );

	ob_start();
	if ( courierbid_customer_portal_can_access() ) {
		courierbid_customer_portal_render( $screen );
	} else {
		courierbid_customer_portal_permission_denied();
	}
	return (string) ob_get_clean();
}

/**
 * Render virtual customer portal routes without requiring WordPress page records.
 *
 * @return void
 */
function courierbid_customer_portal_maybe_render_route() {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}

	$path   = courierbid_customer_portal_current_path();
	$screen = courierbid_customer_portal_resolve_screen( $path );

	if ( null === $screen ) {
		return;
	}

	global $wp_query;

	if ( $wp_query instanceof WP_Query ) {
		$wp_query->is_404  = false;
		$wp_query->is_page = true;
	}

	status_header( courierbid_customer_portal_can_access() ? 200 : 403 );
	?>
	<!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo esc_html( 'Customer Portal - CourierBid' ); ?></title>
		<?php wp_head(); ?>
	</head>
	<body <?php body_class( 'cb-customer-portal-route' ); ?>>
		<?php wp_body_open(); ?>
		<?php
		if ( courierbid_customer_portal_can_access() ) {
			courierbid_customer_portal_render( $screen );
		} else {
			courierbid_customer_portal_permission_denied();
		}
		?>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
	exit;
}

/**
 * Prevent canonical redirects from hijacking virtual customer routes.
 *
 * @param string|false $redirect_url  Redirect URL.
 * @param string       $requested_url Requested URL.
 * @return string|false
 */
function courierbid_customer_portal_disable_canonical_redirect( $redirect_url, $requested_url ) {
	$path = courierbid_customer_portal_normalize_path( (string) wp_parse_url( $requested_url, PHP_URL_PATH ) );

	return null !== courierbid_customer_portal_resolve_screen( $path ) ? false : $redirect_url;
}

/**
 * Current request path normalized for virtual route matching.
 *
 * @return string
 */
function courierbid_customer_portal_current_path() {
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

	return courierbid_customer_portal_normalize_path( $path );
}

/**
 * Normalize customer route paths so matching survives trailing slash and case differences.
 *
 * @param string $path Raw path.
 * @return string
 */
function courierbid_customer_portal_normalize_path( $path ) {
	$path      = trim( strtolower( $path ), '/' );
	$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

	if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
		$path = substr( $path, strlen( $home_path ) + 1 );
	}

	return trim( $path, '/' );
}

/**
 * Resolve a normalized customer path to a screen.
 *
 * @param string $path Normalized path.
 * @return string|null
 */
function courierbid_customer_portal_resolve_screen( $path ) {
	$routes = courierbid_customer_portal_routes();

	if ( isset( $routes[ $path ] ) ) {
		return $routes[ $path ];
	}

	if ( 'customer' === $path || 0 === strpos( $path, 'customer/' ) || 'customer-dashboard' === $path ) {
		return 'dashboard';
	}

	return null;
}

/**
 * Build a customer portal URL from a route path.
 *
 * @param string $path Route path.
 * @return string
 */
function courierbid_customer_portal_url( $path ) {
	return home_url( '/' . trim( $path, '/' ) . '/' );
}

/**
 * Check whether the current user may view the customer portal.
 *
 * @return bool
 */
function courierbid_customer_portal_can_access() {
	if ( class_exists( 'CBM_Permissions' ) ) {
		return CBM_Permissions::can_access_customer_portal();
	}

	return current_user_can( 'cbm_access_customer_portal' ) || current_user_can( 'manage_options' );
}

/**
 * Render a safe customer portal permission state.
 *
 * @return void
 */
function courierbid_customer_portal_permission_denied() {
	$login_url = add_query_arg( 'redirect_to', rawurlencode( courierbid_customer_portal_url( 'customer-dashboard' ) ), home_url( '/login/' ) );
	?>
	<div class="cb-admin-denied cb-portal-denied">
		<section class="cb-alert cb-state cb-state--error">
			<span class="cb-alert cb-state__icon" aria-hidden="true">!</span>
			<h1><?php echo esc_html( 'Customer access required' ); ?></h1>
			<p><?php echo esc_html( 'Sign in with a customer account to view jobs, bids, invoices, disputes, and payment methods.' ); ?></p>
			<a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( $login_url ); ?>"><?php echo esc_html( 'Sign in' ); ?></a>
		</section>
	</div>
	<?php
}

/**
 * Current customer display details for the portal shell.
 *
 * @return array
 */
function courierbid_customer_portal_user_summary() {
	$user         = wp_get_current_user();
	$display_name = $user && $user->exists() ? $user->display_name : __( 'Customer', 'courierbid-theme' );
	$initial      = '' !== $display_name ? strtoupper( substr( $display_name, 0, 1 ) ) : 'C';

	return array(
		'name'    => $display_name,
		'initial' => $initial,
		'label'   => __( 'Customer account', 'courierbid-theme' ),
	);
}

/**
 * Customer portal route map.
 *
 * @return array
 */
function courierbid_customer_portal_routes() {
	return array(
		'customer-dashboard'                    => 'dashboard',
		'customer-tracking'                     => 'tracking',
		'customer-bid-comparison'               => 'bid-comparison',
		'post-job-step-1'                       => 'post-job-step-1',
		'post-job'                              => 'post-job-step-1',
		'customer'                              => 'dashboard',
		'customer/dashboard'                    => 'dashboard',
		'customer/jobs'                         => 'jobs',
		'customer/jobs/job-2891'                => 'job-detail',
		'customer/jobs/job-2891/bids'           => 'open-bids',
		'customer/jobs/job-2891/bids/mark-t'    => 'courier-bid-detail',
		'customer/jobs/job-2891/accept'         => 'accept-bid',
		'customer/jobs/job-2887/awaiting-payment' => 'awaiting-payment',
		'customer/post-job'                     => 'post-job-step-1',
		'customer/post-job/step-1'              => 'post-job-step-1',
		'customer/post-job/step-2'              => 'post-job-step-2',
		'customer/post-job/step-3'              => 'post-job-step-3',
		'customer/post-job/step-4'              => 'post-job-step-4',
		'customer/post-job/step-5'              => 'post-job-step-5',
		'customer/post-job/step-6'              => 'post-job-step-6',
		'customer/post-job/step-7'              => 'post-job-step-7',
		'customer/post-job/success'             => 'job-posted-success',
		'customer/checkout'                     => 'checkout',
		'customer/payment/success'              => 'payment-success',
		'customer/payment/failed'               => 'payment-failed',
		'customer/tracking'                     => 'tracking',
		'customer/proof-of-delivery'            => 'proof-of-delivery',
		'customer/messages'                     => 'messages',
		'customer/invoices'                     => 'invoices',
		'customer/invoices/inv-1042'            => 'invoice-detail',
		'customer/disputes'                     => 'disputes',
		'customer/disputes/create'              => 'create-dispute',
		'customer/support'                      => 'support',
		'customer/support/create'               => 'create-support-ticket',
		'customer/reviews'                      => 'reviews',
		'customer/reviews/leave'                => 'leave-review',
		'customer/profile'                      => 'profile',
		'customer/settings'                     => 'settings',
		'customer/address-book'                 => 'address-book',
		'customer/payment-methods'              => 'payment-methods',
	);
}

/**
 * Render a complete customer portal screen.
 *
 * @param string $screen Screen key.
 * @return void
 */
function courierbid_customer_portal_render( $screen ) {
	$screens = courierbid_customer_portal_screens();
	$screen  = isset( $screens[ $screen ] ) ? $screen : 'dashboard';
	$data    = $screens[ $screen ];
	$user    = courierbid_customer_portal_user_summary();
	?>
	<div class="cb-portal cb-customer-portal cb-dashboard-shell cb-portal--<?php echo esc_attr( $screen ); ?> min-w-0">
		<a class="cb-portal__skip" href="#cb-portal-main"><?php echo esc_html( 'Skip to customer portal content' ); ?></a>
		<aside class="cb-portal-sidebar" aria-label="<?php echo esc_attr( 'Customer portal navigation' ); ?>">
			<div class="cb-portal-brand">
				<a href="<?php echo esc_url( courierbid_customer_portal_url( 'customer-dashboard' ) ); ?>"><?php echo esc_html( 'CourierBid' ); ?></a>
				<span><?php echo esc_html( 'Customer' ); ?></span>
			</div>
			<nav class="cb-portal-nav cb-mobile-nav" aria-label="<?php echo esc_attr( 'Customer sections' ); ?>">
				<?php foreach ( courierbid_customer_portal_nav_items() as $item ) : ?>
					<a class="<?php echo esc_attr( $item['section'] === $data['section'] ? 'is-active' : '' ); ?>" href="<?php echo esc_url( courierbid_customer_portal_url( $item['url'] ) ); ?>" <?php echo $item['section'] === $data['section'] ? 'aria-current="page"' : ''; ?>>
						<span aria-hidden="true"><?php echo esc_html( $item['icon'] ); ?></span>
						<?php echo esc_html( $item['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="cb-portal-user">
				<span class="cb-portal-avatar" aria-hidden="true"><?php echo esc_html( $user['initial'] ); ?></span>
				<div>
					<strong><?php echo esc_html( $user['name'] ); ?></strong>
					<span><?php echo esc_html( $user['label'] ); ?></span>
				</div>
			</div>
		</aside>
		<div class="cb-portal-main min-w-0">
			<header class="cb-portal-mobile-appbar">
				<a href="<?php echo esc_url( courierbid_customer_portal_url( 'customer-dashboard' ) ); ?>"><?php echo esc_html( 'Back' ); ?></a>
				<strong><?php echo esc_html( $data['title'] ); ?></strong>
				<span class="cb-portal-avatar" aria-hidden="true"><?php echo esc_html( $user['initial'] ); ?></span>
			</header>
			<header class="cb-portal-topbar gap-4 max-sm:items-stretch">
				<div class="min-w-0">
					<p><?php echo esc_html( $data['crumb'] ); ?></p>
					<h1><?php echo esc_html( $data['title'] ); ?></h1>
				</div>
				<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/post-job' ) ); ?>"><?php echo esc_html( 'Post a job' ); ?></a>
			</header>
			<main id="cb-portal-main" class="cb-portal-content min-w-0" tabindex="-1">
				<?php courierbid_customer_portal_render_screen( $screen ); ?>
			</main>
		</div>
	</div>
	<?php
}

/**
 * Screen metadata.
 *
 * @return array
 */
function courierbid_customer_portal_screens() {
	return array(
		'dashboard'             => array( 'title' => 'Dashboard', 'crumb' => 'Home / Dashboard', 'section' => 'dashboard' ),
		'jobs'                  => array( 'title' => 'My Jobs', 'crumb' => 'Home / My Jobs', 'section' => 'jobs' ),
		'job-detail'            => array( 'title' => 'JOB-2891', 'crumb' => 'My Jobs / JOB-2891', 'section' => 'jobs' ),
		'bid-comparison'        => array( 'title' => 'Bid Comparison', 'crumb' => 'My Jobs / Bid Comparison', 'section' => 'jobs' ),
		'open-bids'             => array( 'title' => 'Open Job Bids', 'crumb' => 'My Jobs / JOB-2891 / Bids', 'section' => 'jobs' ),
		'courier-bid-detail'    => array( 'title' => 'Courier Bid Detail', 'crumb' => 'My Jobs / JOB-2891 / Mark T.', 'section' => 'jobs' ),
		'accept-bid'            => array( 'title' => 'Accept Bid Confirmation', 'crumb' => 'My Jobs / Accept Bid', 'section' => 'jobs' ),
		'awaiting-payment'      => array( 'title' => 'Awaiting Payment', 'crumb' => 'My Jobs / JOB-2887', 'section' => 'jobs' ),
		'post-job-step-1'       => array( 'title' => 'Post a delivery', 'crumb' => 'Post Job / Step 1', 'section' => 'jobs' ),
		'post-job-step-2'       => array( 'title' => 'Pickup details', 'crumb' => 'Post Job / Step 2', 'section' => 'jobs' ),
		'post-job-step-3'       => array( 'title' => 'Delivery details', 'crumb' => 'Post Job / Step 3', 'section' => 'jobs' ),
		'post-job-step-4'       => array( 'title' => 'Item details', 'crumb' => 'Post Job / Step 4', 'section' => 'jobs' ),
		'post-job-step-5'       => array( 'title' => 'Timing', 'crumb' => 'Post Job / Step 5', 'section' => 'jobs' ),
		'post-job-step-6'       => array( 'title' => 'Budget', 'crumb' => 'Post Job / Step 6', 'section' => 'jobs' ),
		'post-job-step-7'       => array( 'title' => 'Review job', 'crumb' => 'Post Job / Step 7', 'section' => 'jobs' ),
		'job-posted-success'    => array( 'title' => 'Job posted', 'crumb' => 'Post Job / Success', 'section' => 'jobs' ),
		'checkout'              => array( 'title' => 'Checkout', 'crumb' => 'Payment / Checkout', 'section' => 'invoices' ),
		'payment-success'       => array( 'title' => 'Payment Success', 'crumb' => 'Payment / Success', 'section' => 'invoices' ),
		'payment-failed'        => array( 'title' => 'Payment Failed', 'crumb' => 'Payment / Failed', 'section' => 'invoices' ),
		'tracking'              => array( 'title' => 'Tracking', 'crumb' => 'Home / Tracking', 'section' => 'tracking' ),
		'proof-of-delivery'     => array( 'title' => 'Proof of Delivery', 'crumb' => 'Tracking / Proof', 'section' => 'tracking' ),
		'messages'              => array( 'title' => 'Messages', 'crumb' => 'Home / Messages', 'section' => 'messages' ),
		'invoices'              => array( 'title' => 'Invoices', 'crumb' => 'Home / Invoices', 'section' => 'invoices' ),
		'invoice-detail'        => array( 'title' => 'Invoice Detail', 'crumb' => 'Invoices / INV-1042', 'section' => 'invoices' ),
		'disputes'              => array( 'title' => 'Disputes', 'crumb' => 'Home / Disputes', 'section' => 'disputes' ),
		'create-dispute'        => array( 'title' => 'Create Dispute', 'crumb' => 'Disputes / Create', 'section' => 'disputes' ),
		'support'               => array( 'title' => 'Support', 'crumb' => 'Home / Support', 'section' => 'support' ),
		'create-support-ticket' => array( 'title' => 'Create Support Ticket', 'crumb' => 'Support / New Ticket', 'section' => 'support' ),
		'reviews'               => array( 'title' => 'Reviews', 'crumb' => 'Home / Reviews', 'section' => 'support' ),
		'leave-review'          => array( 'title' => 'Leave Review', 'crumb' => 'Reviews / Leave Review', 'section' => 'support' ),
		'profile'               => array( 'title' => 'Profile', 'crumb' => 'Account / Profile', 'section' => 'settings' ),
		'settings'              => array( 'title' => 'Settings', 'crumb' => 'Account / Settings', 'section' => 'settings' ),
		'address-book'          => array( 'title' => 'Address Book', 'crumb' => 'Account / Address Book', 'section' => 'settings' ),
		'payment-methods'       => array( 'title' => 'Payment Methods', 'crumb' => 'Account / Payment Methods', 'section' => 'settings' ),
	);
}

/**
 * Portal navigation.
 *
 * @return array
 */
function courierbid_customer_portal_nav_items() {
	return array(
		array( 'label' => 'Home', 'icon' => 'H', 'url' => '/customer-dashboard/', 'section' => 'dashboard' ),
		array( 'label' => 'Jobs', 'icon' => 'J', 'url' => '/customer/jobs/', 'section' => 'jobs' ),
		array( 'label' => 'Track', 'icon' => 'T', 'url' => '/customer/tracking/', 'section' => 'tracking' ),
		array( 'label' => 'Pay', 'icon' => 'P', 'url' => '/customer/invoices/', 'section' => 'invoices' ),
		array( 'label' => 'More', 'icon' => 'M', 'url' => '/customer/settings/', 'section' => 'settings' ),
		array( 'label' => 'Messages', 'icon' => 'M', 'url' => '/customer/messages/', 'section' => 'messages' ),
		array( 'label' => 'Disputes', 'icon' => 'D', 'url' => '/customer/disputes/', 'section' => 'disputes' ),
		array( 'label' => 'Support', 'icon' => 'S', 'url' => '/customer/support/', 'section' => 'support' ),
	);
}

/**
 * Mock jobs for Page 5.
 *
 * @return array
 */
function courierbid_customer_portal_jobs() {
	return array(
		array( 'id' => 'JOB-2891', 'route' => 'London SW1 -> Manchester M1', 'pickup' => 'London SW1', 'delivery' => 'Manchester M1', 'item' => '2 medium boxes', 'service' => 'Parcel', 'date' => 'Today, 14:00', 'bids' => '4 bids', 'budget' => 'GBP 80-120', 'status' => 'BIDDING', 'window' => 'Bids close 16:00', 'url' => '/customer/jobs/JOB-2891/' ),
		array( 'id' => 'JOB-2887', 'route' => 'Leeds LS1 -> Bristol BS1', 'pickup' => 'Leeds LS1', 'delivery' => 'Bristol BS1', 'item' => 'Sofa delivery', 'service' => 'Large item', 'date' => 'Tomorrow, 09:30', 'bids' => '1 bid', 'budget' => 'GBP 90-130', 'status' => 'AWAITING PAYMENT', 'window' => 'Payment not enabled', 'url' => '/customer/jobs/JOB-2887/awaiting-payment/' ),
		array( 'id' => 'JOB-2884', 'route' => 'Birmingham B1 -> Glasgow G1', 'pickup' => 'Birmingham B1', 'delivery' => 'Glasgow G1', 'item' => 'Pallet freight', 'service' => 'Freight', 'date' => '28 May, 08:00', 'bids' => 'Accepted', 'budget' => 'GBP 240-300', 'status' => 'IN TRANSIT', 'window' => 'Tracking handoff', 'url' => '/customer/tracking/' ),
		array( 'id' => 'JOB-2871', 'route' => 'Cardiff CF10 -> Bath BA1', 'pickup' => 'Cardiff CF10', 'delivery' => 'Bath BA1', 'item' => 'Antique table', 'service' => 'Fragile', 'date' => '20 May, 11:00', 'bids' => 'Complete', 'budget' => 'GBP 110', 'status' => 'DELIVERED', 'window' => 'Proof gated', 'url' => '/customer/proof-of-delivery/' ),
		array( 'id' => 'JOB-2860', 'route' => 'London E1 -> London W1', 'pickup' => 'London E1', 'delivery' => 'London W1', 'item' => 'Documents', 'service' => 'Same-day', 'date' => '12 May, 16:30', 'bids' => 'Complete', 'budget' => 'GBP 35', 'status' => 'DELIVERED', 'window' => 'Invoice ready', 'url' => '/customer/invoices/INV-1042/' ),
	);
}

/**
 * Mock bids.
 *
 * @return array
 */
function courierbid_customer_portal_bids() {
	return array(
		array( 'name' => 'Verified courier 1', 'rating' => '4.9', 'jobs' => '203 jobs', 'vehicle' => 'Large van', 'price' => 'GBP 82', 'eta' => '3hr 20min', 'badge' => 'Best value', 'status' => 'PENDING', 'note' => 'Includes loading help and proof photos. Contact details stay hidden until the accepted-and-paid stage.', 'url' => '/customer/jobs/JOB-2891/bids/mark-t/' ),
		array( 'name' => 'Verified courier 2', 'rating' => '4.8', 'jobs' => '156 jobs', 'vehicle' => 'Van', 'price' => 'GBP 95', 'eta' => '3hr 0min', 'badge' => 'Fast pickup', 'status' => 'PENDING', 'note' => 'Fast pickup window with van suitability for boxes and bulky parcels.', 'url' => '/customer/jobs/JOB-2891/bids/' ),
		array( 'name' => 'Verified courier 3', 'rating' => '5.0', 'jobs' => '89 jobs', 'vehicle' => 'Car', 'price' => 'GBP 110', 'eta' => '2hr 45min', 'badge' => 'Fastest', 'status' => 'PENDING', 'note' => 'Fastest ETA; customer should still compare price, vehicle fit, and rating.', 'url' => '/customer/jobs/JOB-2891/bids/' ),
	);
}

/**
 * Render a live REST panel alongside the Figma-static fallback content.
 *
 * @param string $title Panel title.
 * @param string $route REST route relative to wp-json.
 * @param string $note  Explanatory note.
 * @param array  $attributes Optional extra data attributes.
 * @return void
 */
function courierbid_customer_portal_live_panel( $title, $route, $note, $empty_title = 'No jobs yet', $empty_text = 'Post a delivery job to start receiving verified courier bids.', $attributes = array() ) {
	$extra_attributes = '';
	foreach ( $attributes as $name => $value ) {
		if ( 0 !== strpos( (string) $name, 'data-' ) ) {
			continue;
		}
		$extra_attributes .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
	}
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-live-panel" data-cb-live-panel data-cb-live-route="<?php echo esc_attr( $route ); ?>" data-cb-empty-title="<?php echo esc_attr( $empty_title ); ?>" data-cb-empty-text="<?php echo esc_attr( $empty_text ); ?>"<?php echo $extra_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped data-* attributes above. ?>>
		<div class="cb-portal-section-head">
			<div>
				<h2><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $note ); ?></p>
			</div>
			<span class="cb-portal-status"><?php echo esc_html( 'Live data' ); ?></span>
		</div>
		<div class="cb-live-rows" data-cb-live-rows></div>
		<p class="cb-alert cb-form-status cb-form-status--warning" data-cb-live-status role="status" aria-live="polite"><?php echo esc_html( 'Waiting to load live data.' ); ?></p>
	</section>
	<?php
}

/**
 * Dispatch screen content.
 *
 * @param string $screen Screen key.
 * @return void
 */
function courierbid_customer_portal_render_screen( $screen ) {
	if ( 0 === strpos( $screen, 'post-job-step-' ) ) {
		courierbid_customer_portal_post_job_step( (int) str_replace( 'post-job-step-', '', $screen ) );
		return;
	}

	switch ( $screen ) {
		case 'dashboard':
			courierbid_customer_portal_dashboard();
			break;
		case 'jobs':
			courierbid_customer_portal_jobs_list();
			break;
		case 'job-detail':
			courierbid_customer_portal_job_detail();
			break;
		case 'bid-comparison':
		case 'open-bids':
			courierbid_customer_portal_bids_screen();
			break;
		case 'courier-bid-detail':
			courierbid_customer_portal_courier_bid_detail();
			break;
		case 'accept-bid':
			courierbid_customer_portal_accept_bid();
			break;
		case 'awaiting-payment':
			courierbid_customer_portal_awaiting_payment();
			break;
		case 'job-posted-success':
			courierbid_customer_portal_state_card( 'Job request received', 'Only backend-confirmed jobs should open for bids. Check My Jobs for live customer-owned records returned by the marketplace API.', 'View my jobs', '/customer/jobs/' );
			break;
		case 'checkout':
			courierbid_customer_portal_checkout();
			break;
		case 'payment-success':
			courierbid_customer_portal_state_card( 'Payment successful', 'Your selected courier is confirmed. Tracking will activate at pickup.', 'Track delivery', '/customer/tracking/' );
			break;
		case 'payment-failed':
			courierbid_customer_portal_state_card( 'Payment failed', 'Your card was not charged. Try another method or contact support.', 'Try checkout again', '/customer/checkout/', 'error' );
			break;
		case 'tracking':
			courierbid_customer_portal_tracking();
			break;
		case 'proof-of-delivery':
			courierbid_customer_portal_proof();
			break;
		case 'messages':
			courierbid_customer_portal_messages();
			break;
		case 'invoices':
			courierbid_customer_portal_invoices();
			break;
		case 'invoice-detail':
			courierbid_customer_portal_invoice_detail();
			break;
		case 'disputes':
			courierbid_customer_portal_disputes();
			break;
		case 'create-dispute':
			courierbid_customer_portal_ticket_form( 'Create dispute', 'Dispute type', 'Describe what went wrong', 'Submit dispute' );
			break;
		case 'support':
			courierbid_customer_portal_support();
			break;
		case 'create-support-ticket':
			courierbid_customer_portal_ticket_form( 'Create support ticket', 'Topic', 'How can we help?', 'Create ticket' );
			break;
		case 'reviews':
			courierbid_customer_portal_reviews();
			break;
		case 'leave-review':
			courierbid_customer_portal_leave_review();
			break;
		case 'profile':
			courierbid_customer_portal_account_form( 'Profile details' );
			break;
		case 'settings':
			courierbid_customer_portal_settings();
			break;
		case 'address-book':
			courierbid_customer_portal_address_book();
			break;
		case 'payment-methods':
			courierbid_customer_portal_payment_methods();
			break;
	}
}

function courierbid_customer_portal_dashboard() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-customer-dashboard-hero min-w-0">
		<div class="min-w-0">
			<span class="cb-badge"><?php echo esc_html( 'Customer dashboard' ); ?></span>
			<h2><?php echo esc_html( 'Manage delivery jobs, bids, tracking, and account details in one place.' ); ?></h2>
			<p><?php echo esc_html( 'Your portal shows job activity when live records are available. Payment, contact, proof, and dispute actions only appear when the marketplace checks allow them.' ); ?></p>
		</div>
		<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
			<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/post-job' ) ); ?>"><?php echo esc_html( 'Post a delivery job' ); ?></a>
			<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/settings' ) ); ?>"><?php echo esc_html( 'Account settings' ); ?></a>
		</div>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--kpis gap-4 md:gap-6" aria-label="<?php echo esc_attr( 'Customer dashboard overview' ); ?>">
		<?php
		courierbid_customer_portal_kpi( 'Recent jobs', 'Ready', 'Shown when your jobs are available.' );
		courierbid_customer_portal_kpi( 'Open bids', 'Protected', 'Visible only on jobs you own.' );
		courierbid_customer_portal_kpi( 'Draft job', 'Coming soon', 'Draft saving will be added later.' );
		courierbid_customer_portal_kpi( 'Payments', 'Locked', 'Checkout opens only after a bid is accepted.' );
		?>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--two gap-5 md:gap-6">
		<?php courierbid_customer_portal_active_job_dashboard_card(); ?>
		<?php courierbid_customer_portal_bid_summary_dashboard_card(); ?>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--two gap-5 md:gap-6">
		<?php courierbid_customer_portal_draft_job_dashboard_card(); ?>
		<?php courierbid_customer_portal_account_shortcut_card(); ?>
	</section>
	<?php courierbid_customer_portal_live_panel( 'Recent jobs', '/courierbid/v1/jobs?per_page=5', 'Your latest jobs appear here when live data is available. Empty results show a clear no-jobs state.' ); ?>
	<section class="cb-paper cb-card-elevated cb-portal-card min-w-0">
		<div class="cb-portal-section-head">
			<div>
				<h2><?php echo esc_html( 'What you may see' ); ?></h2>
				<p><?php echo esc_html( 'Helpful empty, loading, and error messages keep the dashboard clear while live data loads.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'UI states' ); ?></span>
		</div>
		<div class="cb-customer-state-grid gap-4 md:gap-6">
			<?php courierbid_customer_portal_mock_state( 'empty', 'No jobs yet', 'Post a delivery job to start receiving verified courier bids.' ); ?>
			<?php courierbid_customer_portal_mock_state( 'loading', 'Loading jobs', 'We are checking for your latest delivery jobs.' ); ?>
			<?php courierbid_customer_portal_mock_state( 'error', 'Could not load your jobs', 'Please refresh or try again. Private system details stay hidden.' ); ?>
		</div>
	</section>
	<section class="cb-paper cb-card-elevated cb-portal-card min-w-0">
		<h2><?php echo esc_html( 'Quick actions' ); ?></h2>
		<div class="cb-portal-actions gap-3 md:gap-4">
			<?php
			courierbid_customer_portal_action( 'Post a delivery job', '/customer/post-job/' );
			courierbid_customer_portal_action( 'Track deliveries', '/customer/tracking/' );
			courierbid_customer_portal_action( 'View invoices', '/customer/invoices/' );
			courierbid_customer_portal_action( 'Open support', '/customer/support/' );
			?>
		</div>
	</section>
	<?php
}

function courierbid_customer_portal_jobs_list() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-jobs-page min-w-0">
		<div class="cb-portal-section-head gap-4">
			<div class="min-w-0">
				<span class="cb-badge"><?php echo esc_html( 'My jobs' ); ?></span>
				<h2><?php echo esc_html( 'Delivery jobs and bidding status' ); ?></h2>
				<p><?php echo esc_html( 'Review your delivery jobs, bids, route summaries, and next steps. Payment and contact actions unlock only after the right job stage.' ); ?></p>
			</div>
			<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/post-job' ) ); ?>"><?php echo esc_html( 'Post a delivery job' ); ?></a>
		</div>
		<div class="cb-portal-filterbar gap-3 md:gap-4">
			<label><?php echo esc_html( 'Search jobs' ); ?><input type="search" placeholder="<?php echo esc_attr( 'Search by route, job ID, or item' ); ?>" /></label>
			<div class="cb-tabs cb-portal-tabs gap-2 overflow-x-auto" aria-label="<?php echo esc_attr( 'Job status filters' ); ?>">
				<button class="is-active" type="button"><?php echo esc_html( 'All' ); ?></button>
				<button type="button"><?php echo esc_html( 'Open for bids' ); ?></button>
				<button type="button"><?php echo esc_html( 'Tracking' ); ?></button>
				<button type="button"><?php echo esc_html( 'Completed' ); ?></button>
			</div>
		</div>
		<?php courierbid_customer_portal_live_panel( 'Your live jobs', '/courierbid/v1/jobs?per_page=12', 'Only your jobs appear here. Checkout, completion, and dispute controls show only when the job is eligible.', 'No jobs yet', 'Post a delivery job to start receiving courier bids.', array( 'data-cb-live-actions' => 'checkout-jobs completion-dispute', 'data-cb-loaded-text' => 'Your latest jobs are loaded.' ) ); ?>
		<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example job card layout preview' ); ?>">
			<div class="cb-portal-section-head">
				<div>
					<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
					<h3><?php echo esc_html( 'Job card preview' ); ?></h3>
					<p><?php echo esc_html( 'These cards show the layout only. They are not live jobs, bid counts, or delivery statuses.' ); ?></p>
				</div>
			</div>
		</div>
		<div class="cb-job-card-grid cb-job-card-grid--examples gap-5 md:gap-6">
			<?php foreach ( courierbid_customer_portal_example_jobs() as $job ) : ?>
				<?php courierbid_customer_portal_job_card( $job ); ?>
			<?php endforeach; ?>
		</div>
		<?php courierbid_customer_portal_mock_state( 'empty', 'No jobs match this filter', 'Try another status or post a new delivery job.' ); ?>
	</section>
	<?php
}

function courierbid_customer_portal_example_jobs() {
	return array(
		array( 'id' => 'Example job layout', 'route' => 'Pickup area -> Delivery area', 'pickup' => 'Pickup area', 'delivery' => 'Delivery area', 'item' => 'Example parcel details', 'service' => 'Example layout', 'date' => 'Example pickup window', 'bids' => 'Example only', 'budget' => 'Example budget range', 'status' => 'EXAMPLE', 'window' => 'Design preview only', 'url' => '', 'example' => true ),
		array( 'id' => 'Example tracking layout', 'route' => 'Origin area -> Destination area', 'pickup' => 'Origin area', 'delivery' => 'Destination area', 'item' => 'Example large item', 'service' => 'Example layout', 'date' => 'Example scheduled time', 'bids' => 'Example only', 'budget' => 'Example estimate', 'status' => 'EXAMPLE', 'window' => 'Not a live delivery', 'url' => '', 'example' => true ),
	);
}

function courierbid_customer_portal_job_card( $job ) {
	$is_example = ! empty( $job['example'] );
	?>
	<article class="cb-job-card cb-dashboard-card cb-portal-card min-w-0 overflow-hidden <?php echo esc_attr( $is_example ? 'is-example' : '' ); ?>">
		<div class="cb-portal-section-head gap-3">
			<div class="min-w-0">
				<span class="cb-badge"><?php echo esc_html( $job['service'] ?? 'Delivery' ); ?></span>
				<h3><?php echo esc_html( $job['id'] ); ?></h3>
			</div>
			<?php courierbid_customer_portal_status( $job['status'] ); ?>
		</div>
		<div class="cb-route-card" aria-label="<?php echo esc_attr( 'Route summary' ); ?>">
			<span><?php echo esc_html( $job['pickup'] ?? 'Pickup' ); ?></span>
			<strong aria-hidden="true"><?php echo esc_html( '->' ); ?></strong>
			<span><?php echo esc_html( $job['delivery'] ?? 'Delivery' ); ?></span>
		</div>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Item' ); ?></dt><dd><?php echo esc_html( $job['item'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Pickup' ); ?></dt><dd><?php echo esc_html( $job['date'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Budget' ); ?></dt><dd><?php echo esc_html( $job['budget'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Bids' ); ?></dt><dd><?php echo esc_html( $job['bids'] ); ?></dd></div>
		</dl>
		<p class="cb-portal-note"><?php echo esc_html( $job['window'] ); ?></p>
		<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
			<?php if ( ! $is_example && ! empty( $job['url'] ) ) : ?>
				<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( $job['url'] ) ); ?>"><?php echo esc_html( 'View details' ); ?></a>
			<?php else : ?>
				<button class="cb-button cb-portal-button cb-button-muted is-readonly max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Preview only' ); ?></button>
			<?php endif; ?>
			<button class="cb-button cb-portal-button cb-button-destructive cb-button-danger is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Cancel locked' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_customer_portal_active_job_dashboard_card() {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
		<div class="cb-portal-section-head">
			<div>
				<h2><?php echo esc_html( 'Active job' ); ?></h2>
				<p><?php echo esc_html( 'Your current delivery appears here when a live job is in progress.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status is-awaiting-payment"><?php echo esc_html( 'Waiting for job' ); ?></span>
		</div>
		<div class="cb-empty-state cb-state cb-state--empty min-w-0" role="status" aria-live="polite">
			<span class="cb-alert cb-state__icon" aria-hidden="true">0</span>
			<h3><?php echo esc_html( 'No active delivery selected' ); ?></h3>
			<p><?php echo esc_html( 'Open, accepted, and in-transit jobs will show route, status, next milestone, and tracking shortcuts here.' ); ?></p>
		</div>
		<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
			<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs' ) ); ?>"><?php echo esc_html( 'View my jobs' ); ?></a>
			<button class="cb-button cb-portal-button cb-button-warning is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Payment not ready' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_customer_portal_bid_summary_dashboard_card() {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
		<div class="cb-portal-section-head">
			<div>
				<h2><?php echo esc_html( 'Bid summary' ); ?></h2>
				<p><?php echo esc_html( 'Bid comparison appears only for jobs you own.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Protected' ); ?></span>
		</div>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Open bid count' ); ?></dt><dd><?php echo esc_html( 'Loaded per job' ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Courier contact' ); ?></dt><dd><?php echo esc_html( 'Hidden until accepted and paid' ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Accept bid' ); ?></dt><dd><?php echo esc_html( 'Available when the job is eligible' ); ?></dd></div>
		</dl>
		<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
			<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs' ) ); ?>"><?php echo esc_html( 'Review jobs' ); ?></a>
			<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Accept bid locked' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_customer_portal_draft_job_dashboard_card() {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card">
		<div class="cb-portal-section-head">
			<div>
				<h2><?php echo esc_html( 'Draft job' ); ?></h2>
				<p><?php echo esc_html( 'Draft saving is coming later. Start a new delivery job when you are ready to publish.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status"><?php echo esc_html( 'Not saved' ); ?></span>
		</div>
		<div class="cb-portal-summary-list">
			<span><?php echo esc_html( 'Route' ); ?><strong><?php echo esc_html( 'Choose pickup and delivery' ); ?></strong></span>
			<span><?php echo esc_html( 'Items' ); ?><strong><?php echo esc_html( 'Add parcel or freight details' ); ?></strong></span>
			<span><?php echo esc_html( 'Bids' ); ?><strong><?php echo esc_html( 'Open after publish' ); ?></strong></span>
		</div>
		<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/post-job' ) ); ?>"><?php echo esc_html( 'Start a delivery job' ); ?></a>
	</article>
	<?php
}

function courierbid_customer_portal_account_shortcut_card() {
	$user = courierbid_customer_portal_user_summary();
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card cb-customer-account-card">
		<div class="cb-portal-section-head">
			<div>
				<h2><?php echo esc_html( 'Account shortcut' ); ?></h2>
				<p><?php echo esc_html( 'Manage profile details, addresses, notifications, and payment settings from account screens.' ); ?></p>
			</div>
			<span class="cb-portal-avatar" aria-hidden="true"><?php echo esc_html( $user['initial'] ); ?></span>
		</div>
		<strong><?php echo esc_html( $user['name'] ); ?></strong>
		<p class="cb-portal-note"><?php echo esc_html( 'Profile saving is coming soon.' ); ?></p>
		<div class="cb-portal-button-row">
			<a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/settings' ) ); ?>"><?php echo esc_html( 'Settings' ); ?></a>
			<a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/address-book' ) ); ?>"><?php echo esc_html( 'Address book' ); ?></a>
		</div>
	</article>
	<?php
}

function courierbid_customer_portal_job_detail() {
	$job = courierbid_customer_portal_jobs()[0];
	?>
	<section class="cb-portal-grid cb-portal-grid--detail cb-job-detail-layout">
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card cb-job-detail-card">
			<div class="cb-portal-section-head">
				<div>
					<span class="cb-badge"><?php echo esc_html( $job['service'] ); ?></span>
					<h2><?php echo esc_html( $job['id'] . ' route details' ); ?></h2>
				</div>
				<?php courierbid_customer_portal_status( $job['status'] ); ?>
			</div>
			<div class="cb-route-card cb-route-card--large" aria-label="<?php echo esc_attr( 'Pickup to delivery route' ); ?>">
				<span><?php echo esc_html( $job['pickup'] ); ?></span>
				<strong aria-hidden="true"><?php echo esc_html( '->' ); ?></strong>
				<span><?php echo esc_html( $job['delivery'] ); ?></span>
			</div>
			<p><?php echo esc_html( 'Customer-owned job summary. Courier contact details stay hidden until an accepted-and-paid booking stage.' ); ?></p>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Pickup' ); ?></dt><dd><?php echo esc_html( $job['pickup'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Delivery' ); ?></dt><dd><?php echo esc_html( $job['delivery'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Service type' ); ?></dt><dd><?php echo esc_html( $job['service'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Budget' ); ?></dt><dd><?php echo esc_html( $job['budget'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Bids' ); ?></dt><dd><?php echo esc_html( $job['bids'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Bidding window' ); ?></dt><dd><?php echo esc_html( $job['window'] ); ?></dd></div>
			</dl>
		</article>
		<aside class="cb-card-elevated cb-dashboard-card cb-portal-card">
			<div class="cb-portal-section-head">
				<div>
					<h2><?php echo esc_html( 'Safe next actions' ); ?></h2>
					<p><?php echo esc_html( 'Actions that could change marketplace state stay locked until the job is eligible.' ); ?></p>
				</div>
			</div>
			<div class="cb-portal-button-row">
				<a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs/JOB-2891/bids' ) ); ?>"><?php echo esc_html( 'Compare bids' ); ?></a>
				<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Accept bid locked' ); ?></button>
				<button class="cb-button cb-portal-button cb-button-warning is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Payment not ready' ); ?></button>
				<button class="cb-button cb-portal-button cb-button-muted is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Contact locked' ); ?></button>
			</div>
		</aside>
	</section>
	<section class="cb-paper cb-card-elevated cb-portal-card">
		<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Job status summary' ); ?></h2><p><?php echo esc_html( 'This timeline explains the expected delivery flow until live job events are connected.' ); ?></p></div><span class="cb-status-pill cb-portal-status"><?php echo esc_html( 'Preview' ); ?></span></div>
		<?php courierbid_customer_portal_timeline( array( 'Job posted by customer', 'Open for verified courier bids', 'Compare price, ETA, rating, and vehicle suitability', 'Payment and tracking unlock when the job is eligible' ) ); ?>
	</section>
	<?php courierbid_customer_portal_live_panel( 'Live job data', '/courierbid/v1/jobs/2891', 'Read-only detail endpoint. Checkout, completion, and dispute controls appear only when the backend says this customer-owned job is eligible.', 'No live job detail', 'The seeded demo job was not found for this customer.', array( 'data-cb-live-actions' => 'checkout-jobs completion-dispute', 'data-cb-loaded-text' => 'Live job detail loaded.' ) ); ?>
	<?php
}

function courierbid_customer_portal_bids_screen() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-bids-page">
		<div class="cb-portal-section-head">
			<div><span class="cb-badge"><?php echo esc_html( 'Bid comparison' ); ?></span><h2><?php echo esc_html( 'Compare bids on JOB-2891' ); ?></h2><p><?php echo esc_html( 'Compare price, ETA, rating, vehicle suitability, and safe notes. Accepting a bid and checkout stay locked until payment is ready.' ); ?></p></div>
			<a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs/JOB-2891' ) ); ?>"><?php echo esc_html( 'Back to job' ); ?></a>
		</div>
		<div class="cb-comparison-grid cb-portal-bid-grid">
			<?php foreach ( courierbid_customer_portal_bids() as $index => $bid ) : ?>
				<?php courierbid_customer_portal_bid_card( $bid, 0 === $index ); ?>
			<?php endforeach; ?>
		</div>
		<?php courierbid_customer_portal_live_panel( 'Bid comparison', '/courierbid/v1/jobs/2891/bids', 'Bids are shown only when you can view the job. Preview cards remain clearly labelled when no live bid data is available.', 'No bids yet', 'Verified courier bids will appear here once your job receives bids.', array( 'data-cb-live-actions' => 'accept-bids', 'data-cb-loaded-text' => 'Bids loaded. Accept is available only when the job is eligible.' ) ); ?>
		<?php courierbid_customer_portal_mock_state( 'loading', 'Loading bid comparison', 'We are checking for courier bids.' ); ?>
		<?php courierbid_customer_portal_mock_state( 'error', 'Could not load bids', 'Please refresh or try again. Private system details stay hidden.' ); ?>
	</section>
	<?php
}

function courierbid_customer_portal_bid_card( $bid, $recommended = false ) {
	?>
	<article class="cb-bid-card cb-portal-bid <?php echo esc_attr( $recommended ? 'is-recommended' : '' ); ?>">
		<div class="cb-portal-section-head">
			<span class="cb-portal-pill"><?php echo esc_html( $bid['badge'] ); ?></span>
			<?php courierbid_customer_portal_status( $bid['status'] ); ?>
		</div>
		<h3><?php echo esc_html( $bid['name'] ); ?></h3>
		<p><?php echo esc_html( $bid['note'] ); ?></p>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Bid price' ); ?></dt><dd><?php echo esc_html( $bid['price'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Pickup ETA' ); ?></dt><dd><?php echo esc_html( $bid['eta'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Rating' ); ?></dt><dd><?php echo esc_html( $bid['rating'] . ' / ' . $bid['jobs'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Vehicle' ); ?></dt><dd><?php echo esc_html( $bid['vehicle'] ); ?></dd></div>
		</dl>
		<div class="cb-portal-button-row">
			<a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_customer_portal_url( $bid['url'] ) ); ?>"><?php echo esc_html( 'View bid details' ); ?></a>
			<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Accept bid locked' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_customer_portal_courier_bid_detail() {
	$bid = courierbid_customer_portal_bids()[0];
	?>
	<section class="cb-portal-grid cb-portal-grid--detail">
		<article class="cb-paper cb-card-elevated cb-portal-card cb-portal-profile-card">
			<span class="cb-portal-avatar cb-portal-avatar--large">V</span>
			<h2><?php echo esc_html( $bid['name'] ); ?></h2>
			<p><?php echo esc_html( $bid['rating'] . ' rating / ' . $bid['jobs'] . ' / ' . $bid['vehicle'] . ' / Verified courier' ); ?></p>
			<div class="cb-portal-price"><?php echo esc_html( $bid['price'] ); ?></div>
			<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Accept bid locked' ); ?></button>
			<button class="cb-button cb-portal-button cb-button-muted is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Contact locked' ); ?></button>
		</article>
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Bid details' ); ?></h2>
			<p><?php echo esc_html( 'Safe bid summary only. Phone, email, admin notes, payout internals, and private contact details are not shown.' ); ?></p>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Pickup ETA' ); ?></dt><dd><?php echo esc_html( $bid['eta'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Delivery ETA' ); ?></dt><dd><?php echo esc_html( 'Today, 18:20' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Vehicle' ); ?></dt><dd><?php echo esc_html( $bid['vehicle'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Status' ); ?></dt><dd><?php echo esc_html( $bid['status'] ); ?></dd></div>
			</dl>
		</article>
	</section>
	<?php
}

function courierbid_customer_portal_accept_bid() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-portal-modal-card">
		<h2><?php echo esc_html( 'Bid acceptance is not available yet' ); ?></h2>
		<p><?php echo esc_html( 'Accepting a bid requires the job to pass ownership, state, and payment checks. Checkout will open only when the booking is eligible.' ); ?></p>
		<div class="cb-portal-summary-list">
			<span><?php echo esc_html( 'Courier bid' ); ?><strong><?php echo esc_html( 'GBP 82.00' ); ?></strong></span>
			<span><?php echo esc_html( 'Payment' ); ?><strong><?php echo esc_html( 'Not enabled' ); ?></strong></span>
			<span><?php echo esc_html( 'Courier contact' ); ?><strong><?php echo esc_html( 'Locked' ); ?></strong></span>
		</div>
		<div class="cb-portal-button-row">
			<a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs/JOB-2891/bids' ) ); ?>"><?php echo esc_html( 'Cancel' ); ?></a>
			<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Payment not ready' ); ?></button>
		</div>
	</section>
	<?php
}

function courierbid_customer_portal_awaiting_payment() {
	courierbid_customer_portal_state_card( 'Checkout not available yet', 'Payment must be confirmed securely before courier pickup can start.', 'Back to my jobs', '/customer/jobs/' );
}

function courierbid_customer_portal_post_job_step( $step ) {
	$steps = array(
		1 => array(
			'label'  => 'Pickup details',
			'helper' => 'Tell couriers where the delivery starts. Full contact details stay private until the correct job stage.',
			'fields' => array(
				array( 'label' => 'Pickup postcode', 'name' => 'pickup_postcode', 'placeholder' => 'e.g. SW1A 1AA', 'required' => true ),
				array( 'label' => 'Pickup address', 'name' => 'pickup_address', 'placeholder' => 'Building, street, town or city', 'required' => true ),
				array( 'label' => 'Access notes', 'name' => 'pickup_notes', 'placeholder' => 'Parking, stairs, loading bay, collection desk' ),
			),
		),
		2 => array(
			'label'  => 'Delivery details',
			'helper' => 'Add the destination and recipient instructions. Contact details are not exposed publicly.',
			'fields' => array(
				array( 'label' => 'Delivery postcode', 'name' => 'delivery_postcode', 'placeholder' => 'e.g. M1 1AE', 'required' => true ),
				array( 'label' => 'Delivery address', 'name' => 'delivery_address', 'placeholder' => 'Building, street, town or city', 'required' => true ),
				array( 'label' => 'Recipient notes', 'name' => 'delivery_notes', 'placeholder' => 'Reception, safe place, access restrictions' ),
			),
		),
		3 => array(
			'label'  => 'Parcel or freight details',
			'helper' => 'Describe what is moving so couriers can judge vehicle fit before bidding.',
			'fields' => array(
				array( 'label' => 'Item type', 'name' => 'item_type', 'placeholder' => 'Parcel, pallet, furniture, documents', 'required' => true ),
				array( 'label' => 'Item dimensions', 'name' => 'item_dimensions', 'placeholder' => 'e.g. 60 x 40 x 30 cm' ),
				array( 'label' => 'Item weight', 'name' => 'item_weight', 'placeholder' => 'e.g. 18kg' ),
				array( 'label' => 'Item description', 'name' => 'item_description', 'placeholder' => 'Add fragile, high-value, or handling notes', 'type' => 'textarea', 'required' => true ),
			),
		),
		4 => array(
			'label'  => 'Vehicle and service type',
			'helper' => 'Choose the type of courier and service level you expect bidders to support.',
			'fields' => array(
				array( 'label' => 'Service type', 'name' => 'job_type', 'placeholder' => 'Parcel, same-day, pallet, freight', 'required' => true ),
				array( 'label' => 'Vehicle needed', 'name' => 'vehicle_type', 'placeholder' => 'Bike, car, van, large van' ),
				array( 'label' => 'Loading help', 'name' => 'loading_help', 'placeholder' => 'Driver only, one helper, two-person lift' ),
			),
		),
		5 => array(
			'label'  => 'Timing and urgency',
			'helper' => 'Set pickup and delivery windows. Couriers can bid with realistic ETAs.',
			'fields' => array(
				array( 'label' => 'Pickup date', 'name' => 'pickup_date', 'type' => 'date', 'required' => true ),
				array( 'label' => 'Pickup window', 'name' => 'pickup_window', 'placeholder' => 'e.g. 09:00-12:00', 'required' => true ),
				array( 'label' => 'Delivery deadline', 'name' => 'delivery_deadline', 'placeholder' => 'e.g. Same day by 18:00' ),
			),
		),
		6 => array(
			'label'  => 'Budget or estimate',
			'helper' => 'Give couriers a budget range. Final payment is not collected in this flow.',
			'fields' => array(
				array( 'label' => 'Minimum budget', 'name' => 'budget_min', 'type' => 'number', 'placeholder' => '50' ),
				array( 'label' => 'Maximum budget', 'name' => 'budget_max', 'type' => 'number', 'placeholder' => '120' ),
				array( 'label' => 'Bidding window minutes', 'name' => 'bidding_duration_minutes', 'type' => 'number', 'placeholder' => '30', 'required' => true ),
			),
		),
		7 => array(
			'label'  => 'Review and publish',
			'helper' => 'Review the delivery request. Publishing only happens after the backend confirms the job was created.',
			'fields' => array(),
		),
	);
	$step = max( 1, min( 7, $step ) );
	$next = 7 === $step ? '/customer/post-job/success/' : '/customer/post-job/step-' . ( $step + 1 ) . '/';
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-portal-wizard cb-post-job-flow">
		<div class="cb-post-job-layout">
			<aside class="cb-post-job-side">
				<span class="cb-badge"><?php echo esc_html( 'Step ' . $step . ' of 8' ); ?></span>
				<h2><?php echo esc_html( 'Post a delivery job' ); ?></h2>
				<p><?php echo esc_html( 'Collect the details couriers need to bid safely. Payment, bid acceptance, and proof upload are not part of this flow.' ); ?></p>
				<?php courierbid_customer_portal_stepper( $step ); ?>
			</aside>
			<div class="cb-post-job-main">
				<div class="cb-portal-section-head">
					<div>
						<h2><?php echo esc_html( $steps[ $step ]['label'] ); ?></h2>
						<p><?php echo esc_html( $steps[ $step ]['helper'] ); ?></p>
					</div>
					<span class="cb-status-pill cb-portal-status"><?php echo esc_html( 7 === $step ? 'Review' : 'Draft' ); ?></span>
				</div>
				<?php if ( 7 !== $step ) : ?>
					<form class="cb-portal-form cb-form-card cb-post-job-step-form min-w-0" action="<?php echo esc_url( courierbid_customer_portal_url( $next ) ); ?>" method="get" aria-describedby="cb-post-job-step-status">
						<div class="cb-post-job-field-grid gap-4 md:gap-5">
							<?php foreach ( $steps[ $step ]['fields'] as $field ) : ?>
								<label class="<?php echo esc_attr( 'textarea' === ( $field['type'] ?? '' ) ? 'cb-post-job-field--full' : '' ); ?>">
									<?php echo esc_html( $field['label'] ); ?>
									<?php if ( 'textarea' === ( $field['type'] ?? '' ) ) : ?>
										<textarea name="<?php echo esc_attr( $field['name'] ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>" <?php echo ! empty( $field['required'] ) ? 'required' : ''; ?>></textarea>
									<?php else : ?>
										<input type="<?php echo esc_attr( $field['type'] ?? 'text' ); ?>" name="<?php echo esc_attr( $field['name'] ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>" <?php echo ! empty( $field['required'] ) ? 'required' : ''; ?> />
									<?php endif; ?>
								</label>
							<?php endforeach; ?>
						</div>
						<label><?php echo esc_html( 'Additional notes' ); ?><textarea name="notes" placeholder="<?php echo esc_attr( 'Add any useful delivery details for verified couriers.' ); ?>"></textarea></label>
						<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
							<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 1 === $step ? 'customer/jobs' : 'customer/post-job/step-' . ( $step - 1 ) ) ); ?>"><?php echo esc_html( 'Back' ); ?></a>
							<button class="cb-button cb-portal-button cb-button-muted is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Save draft locked' ); ?></button>
							<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary max-sm:w-full" type="submit"><?php echo esc_html( 'Continue' ); ?></button>
						</div>
						<p id="cb-post-job-step-status" class="cb-alert cb-form-status cb-form-status--warning" role="status" aria-live="polite"><?php echo esc_html( 'Required fields are checked in the browser here; real publishing still relies on server-side validation.' ); ?></p>
					</form>
				<?php else : ?>
					<div class="cb-post-job-review-grid gap-4 md:gap-6">
						<?php courierbid_customer_portal_review_card( 'Route', array( 'Pickup address required', 'Delivery address required', 'Contact details remain private' ) ); ?>
						<?php courierbid_customer_portal_review_card( 'Items', array( 'Parcel/freight description required', 'Vehicle suitability shown to couriers', 'Preview bids are not created as real records' ) ); ?>
						<?php courierbid_customer_portal_review_card( 'Budget and timing', array( 'Budget range remains an estimate', 'Bidding window is server-clamped', 'No payment is collected here' ) ); ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( 7 === $step ) : ?>
			<!-- Implementation note: replace repeated review fields with a persisted draft payload before multi-step publishing is complete. -->
			<form class="cb-portal-form cb-form-card cb-portal-live-form cb-post-job-publish-form min-w-0" data-cb-rest-form="customer-job" aria-describedby="cb-customer-job-status" novalidate>
				<h3><?php echo esc_html( 'Publish delivery request' ); ?></h3>
				<p class="cb-portal-note"><?php echo esc_html( 'This uses the existing permission-checked job endpoint. A job is only published after the backend returns a job ID.' ); ?></p>
				<input type="hidden" name="submit" value="1" />
				<input type="hidden" name="currency" value="GBP" />
				<div class="cb-portal-form-row gap-4">
					<label><?php echo esc_html( 'Service type' ); ?><input name="job_type" value="parcel" required /></label>
					<label><?php echo esc_html( 'Bidding window minutes' ); ?><input name="bidding_duration_minutes" type="number" min="15" max="60" value="30" required /></label>
				</div>
				<div class="cb-portal-form-row gap-4">
					<label><?php echo esc_html( 'Pickup address' ); ?><input name="pickup_address" required /></label>
					<label><?php echo esc_html( 'Delivery address' ); ?><input name="delivery_address" required /></label>
				</div>
				<label><?php echo esc_html( 'Item description' ); ?><textarea name="item_description" required></textarea></label>
				<div class="cb-portal-form-row gap-4">
					<label><?php echo esc_html( 'Budget minimum' ); ?><input name="budget_min" type="number" min="0" step="0.01" /></label>
					<label><?php echo esc_html( 'Budget maximum' ); ?><input name="budget_max" type="number" min="0" step="0.01" /></label>
				</div>
				<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
					<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/post-job/step-6' ) ); ?>"><?php echo esc_html( 'Back to budget' ); ?></a>
					<button class="cb-button cb-portal-button cb-button-muted is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Save draft locked' ); ?></button>
					<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary max-sm:w-full" type="submit"><?php echo esc_html( 'Publish job request' ); ?></button>
				</div>
				<p id="cb-customer-job-status" class="cb-alert cb-form-status cb-form-status--warning" data-cb-form-status role="status" aria-live="polite"><?php echo esc_html( 'No payment or bid acceptance happens here. Fees and payout values remain server-calculated.' ); ?></p>
			</form>
		<?php endif; ?>
	</section>
	<?php
}

function courierbid_customer_portal_review_card( $title, $items ) {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
		<h3><?php echo esc_html( $title ); ?></h3>
		<?php courierbid_customer_portal_timeline( $items ); ?>
	</article>
	<?php
}

function courierbid_customer_portal_checkout() {
	?>
	<section class="cb-portal-grid cb-portal-grid--detail">
		<form class="cb-paper cb-card-elevated cb-portal-card cb-portal-form">
			<h2><?php echo esc_html( 'Payment method' ); ?></h2>
			<label><?php echo esc_html( 'Card number' ); ?><input placeholder="<?php echo esc_attr( '4242 4242 4242 4242' ); ?>" /></label>
			<div class="cb-portal-form-row"><label><?php echo esc_html( 'Expiry' ); ?><input placeholder="<?php echo esc_attr( '12/28' ); ?>" /></label><label><?php echo esc_html( 'CVC' ); ?><input placeholder="<?php echo esc_attr( '123' ); ?>" /></label></div>
			<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/payment/success' ) ); ?>"><?php echo esc_html( 'Pay GBP 82.00' ); ?></a>
		</form>
		<aside class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Order summary' ); ?></h2>
			<div class="cb-portal-summary-list">
				<span><?php echo esc_html( 'Courier' ); ?><strong><?php echo esc_html( 'Mark T.' ); ?></strong></span>
				<span><?php echo esc_html( 'Job' ); ?><strong><?php echo esc_html( 'JOB-2891' ); ?></strong></span>
				<span><?php echo esc_html( 'Total' ); ?><strong><?php echo esc_html( 'GBP 82.00' ); ?></strong></span>
			</div>
			<p class="cb-portal-note"><?php echo esc_html( 'Payment preview only. Real payments must be handled server-side by the plugin.' ); ?></p>
		</aside>
	</section>
	<?php
}

function courierbid_customer_portal_tracking() {
	?>
	<section class="cb-portal-grid cb-portal-grid--detail">
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Birmingham B1 -> Glasgow G1' ); ?></h2>
			<p><?php echo esc_html( 'Courier: Mark T. / ETA 18:40 / Job JOB-2884' ); ?></p>
			<div class="cb-portal-map" role="img" aria-label="<?php echo esc_attr( 'Preview route map from Birmingham to Glasgow' ); ?>"><span><?php echo esc_html( 'Live tracking map' ); ?></span></div>
		</article>
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Delivery progress' ); ?></h2>
			<?php courierbid_customer_portal_timeline( array( 'Courier assigned', 'Proof of pickup uploaded', 'In transit', 'Arriving soon' ) ); ?>
			<button class="cb-button cb-portal-button cb-button-muted is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Contact locked' ); ?></button>
		</article>
	</section>
	<?php
}

function courierbid_customer_portal_messages() {
	?>
	<section class="cb-portal-chat">
		<aside class="cb-paper cb-card-elevated cb-portal-card cb-portal-chat-list">
			<h2><?php echo esc_html( 'Conversations' ); ?></h2>
			<a class="is-active" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/messages' ) ); ?>"><strong><?php echo esc_html( 'Mark T.' ); ?></strong><span><?php echo esc_html( 'ETA update for JOB-2884' ); ?></span></a>
			<a href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/messages' ) ); ?>"><strong><?php echo esc_html( 'Support' ); ?></strong><span><?php echo esc_html( 'Invoice request received' ); ?></span></a>
		</aside>
		<article class="cb-paper cb-card-elevated cb-portal-card cb-portal-thread">
			<h2><?php echo esc_html( 'Mark T. / JOB-2884' ); ?></h2>
			<div class="cb-portal-message"><strong><?php echo esc_html( 'Mark' ); ?></strong><p><?php echo esc_html( 'I have collected the pallet and uploaded proof of pickup.' ); ?></p></div>
			<div class="cb-portal-message is-mine"><strong><?php echo esc_html( 'Sarah' ); ?></strong><p><?php echo esc_html( 'Thanks, please call on arrival.' ); ?></p></div>
			<form class="cb-portal-form"><label><?php echo esc_html( 'Message' ); ?><textarea placeholder="<?php echo esc_attr( 'Type a message...' ); ?>"></textarea></label><button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Messaging locked' ); ?></button><p class="cb-alert cb-form-status cb-form-status--warning"><?php echo esc_html( 'Customer messaging is not available yet.' ); ?></p></form>
		</article>
	</section>
	<?php
}

function courierbid_customer_portal_invoices() {
	$rows = array(
		array( 'INV-1042', 'JOB-2860', 'GBP 35.00', 'Paid', '/customer/invoices/INV-1042/' ),
		array( 'INV-1037', 'JOB-2871', 'GBP 110.00', 'Paid', '/customer/invoices/' ),
		array( 'INV-1029', 'JOB-2887', 'GBP 95.00', 'Awaiting payment', '/customer/checkout/' ),
	);
	courierbid_customer_portal_simple_table( array( 'Invoice', 'Job', 'Amount', 'Status', 'Action' ), $rows );
	courierbid_customer_portal_mock_state( 'loading', 'Preparing invoice download', 'Invoice downloads are coming soon.' );
}

function courierbid_customer_portal_invoice_detail() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-portal-invoice">
		<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Invoice INV-1042' ); ?></h2><p><?php echo esc_html( 'JOB-2860 / London E1 -> London W1' ); ?></p></div><span class="cb-portal-status is-delivered"><?php echo esc_html( 'PAID' ); ?></span></div>
		<div class="cb-portal-summary-list">
			<span><?php echo esc_html( 'Courier bid' ); ?><strong><?php echo esc_html( 'GBP 35.00' ); ?></strong></span>
			<span><?php echo esc_html( 'Platform fee' ); ?><strong><?php echo esc_html( 'Included' ); ?></strong></span>
			<span><?php echo esc_html( 'Total paid' ); ?><strong><?php echo esc_html( 'GBP 35.00' ); ?></strong></span>
		</div>
	</section>
	<?php
}

function courierbid_customer_portal_disputes() {
	$rows = array(
		array( 'DSP-018', 'JOB-2871', 'Proof review', 'Resolved', '/customer/disputes/' ),
		array( 'DSP-017', 'JOB-2844', 'Late pickup', 'Closed', '/customer/disputes/' ),
	);
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card">
		<div class="cb-portal-section-head"><h2><?php echo esc_html( 'Disputes' ); ?></h2><a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/disputes/create' ) ); ?>"><?php echo esc_html( 'Open dispute' ); ?></a></div>
		<?php courierbid_customer_portal_simple_table( array( 'Dispute', 'Job', 'Type', 'Status', 'Action' ), $rows, false ); ?>
		<?php courierbid_customer_portal_mock_state( 'success', 'No open escalations', 'Resolved and closed cases stay visible for audit, while empty active queues show this state.' ); ?>
	</section>
	<?php
}

function courierbid_customer_portal_support() {
	?>
	<section class="cb-portal-grid cb-portal-grid--two">
		<article class="cb-paper cb-card-elevated cb-portal-card"><h2><?php echo esc_html( 'Help topics' ); ?></h2><?php courierbid_customer_portal_timeline( array( 'Posting a job', 'Comparing bids', 'Payments and invoices', 'Tracking and proof', 'Disputes and refunds' ) ); ?></article>
		<article class="cb-paper cb-card-elevated cb-portal-card"><h2><?php echo esc_html( 'Need help?' ); ?></h2><p><?php echo esc_html( 'Create a support ticket and our team will reply in the portal.' ); ?></p><a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/support/create' ) ); ?>"><?php echo esc_html( 'Open support' ); ?></a><?php courierbid_customer_portal_mock_state( 'empty', 'No open support tickets', 'Support ticket submission is coming soon.' ); ?></article>
	</section>
	<?php
}

function courierbid_customer_portal_reviews() {
	$rows = array(
		array( 'JOB-2871', 'Mark T.', 'Ready to review', 'Delivered', '/customer/reviews/leave/' ),
		array( 'JOB-2860', 'Sarah L.', '5 stars', 'Reviewed', '/customer/reviews/' ),
	);
	courierbid_customer_portal_simple_table( array( 'Job', 'Courier', 'Review', 'Status', 'Action' ), $rows );
}

function courierbid_customer_portal_leave_review() {
	?>
	<form class="cb-paper cb-card-elevated cb-portal-card cb-portal-form">
		<h2><?php echo esc_html( 'Review Mark T.' ); ?></h2>
		<label><?php echo esc_html( 'Rating' ); ?><select><option><?php echo esc_html( '5 stars' ); ?></option><option><?php echo esc_html( '4 stars' ); ?></option></select></label>
		<label><?php echo esc_html( 'Review' ); ?><textarea placeholder="<?php echo esc_attr( 'Tell other customers about this courier' ); ?>"></textarea></label>
		<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Review locked' ); ?></button>
		<p class="cb-alert cb-form-status cb-form-status--warning"><?php echo esc_html( 'Review submission is not available yet.' ); ?></p>
	</form>
	<?php
}

function courierbid_customer_portal_proof() {
	?>
	<section class="cb-portal-grid cb-portal-grid--two">
		<article class="cb-paper cb-card-elevated cb-portal-card"><h2><?php echo esc_html( 'Proof of pickup' ); ?></h2><div class="cb-portal-proof"><span><?php echo esc_html( 'Pickup proof preview' ); ?></span></div><p><?php echo esc_html( 'GPS verified at 14:12.' ); ?></p></article>
		<article class="cb-paper cb-card-elevated cb-portal-card"><h2><?php echo esc_html( 'Proof of delivery' ); ?></h2><div class="cb-portal-proof"><span><?php echo esc_html( 'Delivery proof preview' ); ?></span></div><p><?php echo esc_html( 'Signed by A. Rahman at 18:36.' ); ?></p></article>
	</section>
	<?php
}

function courierbid_customer_portal_account_form( $title ) {
	?>
	<form class="cb-paper cb-card-elevated cb-portal-card cb-portal-form">
		<h2><?php echo esc_html( $title ); ?></h2>
		<div class="cb-portal-form-row"><label><?php echo esc_html( 'Full name' ); ?><input value="<?php echo esc_attr( 'Sarah Mitchell' ); ?>" /></label><label><?php echo esc_html( 'Phone' ); ?><input value="<?php echo esc_attr( '+44 7700 900000' ); ?>" /></label></div>
		<label><?php echo esc_html( 'Email address' ); ?><input type="email" value="<?php echo esc_attr( 'sarah@example.com' ); ?>" /></label>
		<label><?php echo esc_html( 'Company' ); ?><input value="<?php echo esc_attr( 'Mitchell Homeware' ); ?>" /></label>
		<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Saving locked' ); ?></button>
		<p class="cb-alert cb-form-status cb-form-status--warning"><?php echo esc_html( 'Profile saving is not available yet.' ); ?></p>
	</form>
	<?php
}

function courierbid_customer_portal_settings() {
	?>
	<section class="cb-portal-grid cb-portal-grid--two">
		<?php courierbid_customer_portal_account_form( 'Account settings' ); ?>
		<article class="cb-paper cb-card-elevated cb-portal-card"><h2><?php echo esc_html( 'Preferences' ); ?></h2><label class="cb-portal-toggle"><input type="checkbox" checked /> <?php echo esc_html( 'Email bid notifications' ); ?></label><label class="cb-portal-toggle"><input type="checkbox" checked /> <?php echo esc_html( 'SMS tracking updates' ); ?></label><label class="cb-portal-toggle"><input type="checkbox" /> <?php echo esc_html( 'Marketing emails' ); ?></label></article>
	</section>
	<?php
}

function courierbid_customer_portal_address_book() {
	$rows = array(
		array( 'Home', 'Buckingham Gate, London SW1', 'Default pickup', 'Active', '/customer/address-book/' ),
		array( 'Warehouse', 'Deansgate, Manchester M1', 'Frequent dropoff', 'Active', '/customer/address-book/' ),
	);
	courierbid_customer_portal_simple_table( array( 'Name', 'Address', 'Use', 'Status', 'Action' ), $rows );
}

function courierbid_customer_portal_payment_methods() {
	$rows = array(
		array( 'Visa ending 4242', 'Sarah Mitchell', 'Default', 'Active', '/customer/payment-methods/' ),
		array( 'Mastercard ending 1881', 'Mitchell Homeware', 'Backup', 'Active', '/customer/payment-methods/' ),
	);
	courierbid_customer_portal_simple_table( array( 'Card', 'Name', 'Use', 'Status', 'Action' ), $rows );
	courierbid_customer_portal_mock_state( 'warning', 'Payment method editing is locked', 'Customer payment method editing is not available yet.' );
}

function courierbid_customer_portal_ticket_form( $title, $select_label, $message_label, $button ) {
	?>
	<form class="cb-paper cb-card-elevated cb-portal-card cb-portal-form">
		<h2><?php echo esc_html( $title ); ?></h2>
		<label><?php echo esc_html( 'Related job' ); ?><select><option><?php echo esc_html( 'JOB-2891' ); ?></option><option><?php echo esc_html( 'JOB-2884' ); ?></option></select></label>
		<label><?php echo esc_html( $select_label ); ?><input placeholder="<?php echo esc_attr( 'Choose a category' ); ?>" /></label>
		<label><?php echo esc_html( $message_label ); ?><textarea></textarea></label>
		<label><?php echo esc_html( 'Attach evidence' ); ?><input type="file" /></label>
		<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Submission locked' ); ?></button>
		<p class="cb-alert cb-form-status cb-form-status--warning"><?php echo esc_html( 'Submission is not available yet.' ); ?></p>
	</form>
	<?php
}

function courierbid_customer_portal_state_card( $title, $message, $button, $url, $tone = 'success' ) {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-portal-state cb-portal-state--<?php echo esc_attr( $tone ); ?>">
		<span aria-hidden="true"><?php echo esc_html( 'success' === $tone ? 'OK' : '!' ); ?></span>
		<h2><?php echo esc_html( $title ); ?></h2>
		<p><?php echo esc_html( $message ); ?></p>
		<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary" href="<?php echo esc_url( courierbid_customer_portal_url( $url ) ); ?>"><?php echo esc_html( $button ); ?></a>
	</section>
	<?php
}

function courierbid_customer_portal_mock_state( $tone, $title, $message ) {
	$icon = 'empty' === $tone ? '0' : ( 'loading' === $tone ? '...' : ( 'success' === $tone ? 'OK' : '!' ) );
	?>
	<div class="cb-alert cb-state cb-state--<?php echo esc_attr( $tone ); ?> cb-portal-inline-state" role="status" aria-live="polite">
		<span class="cb-alert cb-state__icon" aria-hidden="true"><?php echo esc_html( $icon ); ?></span>
		<h3><?php echo esc_html( $title ); ?></h3>
		<p><?php echo esc_html( $message ); ?></p>
	</div>
	<?php
}

function courierbid_customer_portal_kpi( $label, $value, $meta ) {
	?>
	<article class="cb-paper cb-card-elevated cb-portal-card cb-portal-kpi"><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( $value ); ?></strong><p><?php echo esc_html( $meta ); ?></p></article>
	<?php
}

function courierbid_customer_portal_active_jobs_card() {
	?>
	<article class="cb-paper cb-card-elevated cb-portal-card">
		<div class="cb-portal-section-head"><h2><?php echo esc_html( 'Active Jobs' ); ?></h2><a href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs' ) ); ?>"><?php echo esc_html( 'View all' ); ?></a></div>
		<div class="cb-portal-list">
			<?php foreach ( array_slice( courierbid_customer_portal_jobs(), 0, 3 ) as $job ) : ?>
				<a href="<?php echo esc_url( courierbid_customer_portal_url( $job['url'] ) ); ?>"><strong><?php echo esc_html( $job['id'] ); ?></strong><span><?php echo esc_html( $job['route'] ); ?></span><?php courierbid_customer_portal_status( $job['status'] ); ?></a>
			<?php endforeach; ?>
		</div>
	</article>
	<?php
}

function courierbid_customer_portal_latest_bids_card() {
	?>
	<article class="cb-paper cb-card-elevated cb-portal-card">
		<div class="cb-portal-section-head"><h2><?php echo esc_html( 'Latest Bids' ); ?></h2><a href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs/JOB-2891/bids' ) ); ?>"><?php echo esc_html( 'View all' ); ?></a></div>
		<div class="cb-portal-list cb-portal-list--bids">
			<?php foreach ( courierbid_customer_portal_bids() as $bid ) : ?>
				<a href="<?php echo esc_url( courierbid_customer_portal_url( $bid['url'] ) ); ?>"><span class="cb-portal-avatar"><?php echo esc_html( substr( $bid['name'], 0, 1 ) ); ?></span><strong><?php echo esc_html( $bid['name'] ); ?></strong><span><?php echo esc_html( $bid['rating'] . ' / JOB-2891' ); ?></span><em><?php echo esc_html( $bid['price'] ); ?></em></a>
			<?php endforeach; ?>
		</div>
	</article>
	<?php
}

function courierbid_customer_portal_jobs_table() {
	$rows = array();
	foreach ( courierbid_customer_portal_jobs() as $job ) {
		$rows[] = array( $job['id'], $job['route'], $job['item'], $job['date'], $job['budget'], $job['status'], $job['url'] );
	}
	courierbid_customer_portal_simple_table( array( 'Job', 'Route', 'Item', 'Date', 'Budget', 'Status', 'Action' ), $rows, false );
}

function courierbid_customer_portal_simple_table( $headings, $rows, $wrap = true ) {
	if ( $wrap ) {
		echo '<section class="cb-paper cb-card-elevated cb-portal-card">';
	}
	?>
	<div class="cb-portal-table-wrap">
		<table class="cb-portal-table">
			<thead><tr><?php foreach ( $headings as $heading ) : ?><th scope="col"><?php echo esc_html( $heading ); ?></th><?php endforeach; ?></tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<?php foreach ( $row as $index => $cell ) : ?>
							<?php if ( count( $row ) - 1 === $index ) : ?>
								<td><a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_customer_portal_url( $cell ) ); ?>" aria-label="<?php echo esc_attr( 'View ' . (string) $row[0] ); ?>"><?php echo esc_html( 'View' ); ?></a></td>
							<?php elseif ( count( $row ) - 2 === $index && in_array( strtoupper( (string) $cell ), array( 'BIDDING', 'AWAITING PAYMENT', 'IN TRANSIT', 'DELIVERED', 'PAID', 'RESOLVED', 'CLOSED', 'ACTIVE' ), true ) ) : ?>
								<td><?php courierbid_customer_portal_status( (string) $cell ); ?></td>
							<?php else : ?>
								<td><?php echo esc_html( (string) $cell ); ?></td>
							<?php endif; ?>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
	if ( $wrap ) {
		echo '</section>';
	}
}

function courierbid_customer_portal_status( $status ) {
	$slug = sanitize_html_class( strtolower( str_replace( ' ', '-', $status ) ) );
	?>
	<span class="cb-portal-status is-<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $status ); ?></span>
	<?php
}

function courierbid_customer_portal_action( $label, $url ) {
	?>
	<a class="cb-portal-action" href="<?php echo esc_url( courierbid_customer_portal_url( $url ) ); ?>"><?php echo esc_html( $label ); ?></a>
	<?php
}

function courierbid_customer_portal_timeline( $items ) {
	?>
	<ol class="cb-portal-timeline">
		<?php foreach ( $items as $item ) : ?><li><?php echo esc_html( $item ); ?></li><?php endforeach; ?>
	</ol>
	<?php
}

function courierbid_customer_portal_stepper( $active ) {
	$labels = array( 'Pickup', 'Delivery', 'Items', 'Service', 'Timing', 'Budget', 'Review', 'Publish' );
	?>
	<ol class="cb-portal-stepper" aria-label="<?php echo esc_attr( 'Post job progress' ); ?>">
		<?php foreach ( $labels as $index => $label ) : ?>
			<?php $number = $index + 1; ?>
			<li class="<?php echo esc_attr( $number === $active ? 'is-active' : ( $number < $active ? 'is-complete' : '' ) ); ?>">
				<span><?php echo esc_html( (string) $number ); ?></span>
				<small><?php echo esc_html( $label ); ?></small>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php
}
