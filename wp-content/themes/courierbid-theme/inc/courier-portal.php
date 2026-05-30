<?php
/**
 * Courier portal screens for the CourierBid theme.
 *
 * The first pass is intentionally theme/shortcode based. Existing REST
 * contracts are referenced only where they already exist; missing backend
 * contracts remain static UI until plugin endpoints are added.
 *
 * @package CourierBid_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the courier portal shortcode and virtual routes.
 *
 * @return void
 */
function courierbid_courier_portal_register() {
	add_shortcode( 'courierbid_courier_portal', 'courierbid_courier_portal_shortcode' );
}
add_action( 'init', 'courierbid_courier_portal_register' );
add_action( 'template_redirect', 'courierbid_courier_portal_maybe_render_route', 0 );
add_filter( 'redirect_canonical', 'courierbid_courier_portal_disable_canonical_redirect', 10, 2 );

/**
 * Render a courier portal shortcode.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function courierbid_courier_portal_shortcode( $atts ) {
	$atts   = shortcode_atts( array( 'screen' => 'dashboard' ), $atts, 'courierbid_courier_portal' );
	$screen = sanitize_key( $atts['screen'] );

	ob_start();
	if ( courierbid_courier_portal_can_access() ) {
		courierbid_courier_portal_render( $screen );
	} else {
		courierbid_courier_portal_permission_denied();
	}
	return (string) ob_get_clean();
}

/**
 * Render virtual courier portal routes without requiring page records.
 *
 * @return void
 */
function courierbid_courier_portal_maybe_render_route() {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}

	$path   = courierbid_courier_portal_current_path();
	$screen = courierbid_courier_portal_resolve_screen( $path );

	if ( null === $screen ) {
		return;
	}

	global $wp_query;

	if ( $wp_query instanceof WP_Query ) {
		$wp_query->is_404  = false;
		$wp_query->is_page = true;
	}

	status_header( courierbid_courier_portal_can_access() ? 200 : 403 );
	?>
	<!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo esc_html( 'Courier Portal - CourierBid' ); ?></title>
		<?php wp_head(); ?>
	</head>
	<body <?php body_class( 'cb-courier-portal-route' ); ?>>
		<?php wp_body_open(); ?>
		<?php
		if ( courierbid_courier_portal_can_access() ) {
			courierbid_courier_portal_render( $screen );
		} else {
			courierbid_courier_portal_permission_denied();
		}
		?>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
	exit;
}

/**
 * Prevent WordPress canonical redirects from hijacking virtual courier routes.
 *
 * @param string|false $redirect_url  Redirect URL.
 * @param string       $requested_url Requested URL.
 * @return string|false
 */
function courierbid_courier_portal_disable_canonical_redirect( $redirect_url, $requested_url ) {
	$path = courierbid_courier_portal_normalize_path( (string) wp_parse_url( $requested_url, PHP_URL_PATH ) );

	return null !== courierbid_courier_portal_resolve_screen( $path ) ? false : $redirect_url;
}

/**
 * Current request path normalized for virtual route matching.
 *
 * @return string
 */
function courierbid_courier_portal_current_path() {
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

	return courierbid_courier_portal_normalize_path( $path );
}

/**
 * Normalize route paths so links work regardless of trailing slash or case.
 *
 * @param string $path Raw path.
 * @return string
 */
function courierbid_courier_portal_normalize_path( $path ) {
	$path      = trim( strtolower( $path ), '/' );
	$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

	if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
		$path = substr( $path, strlen( $home_path ) + 1 );
	}

	return trim( $path, '/' );
}

/**
 * Resolve a normalized path to a screen. Unknown courier child routes fall
 * back to dashboard instead of leaking to a WordPress 404/template.
 *
 * @param string $path Normalized path.
 * @return string|null
 */
function courierbid_courier_portal_resolve_screen( $path ) {
	$routes = courierbid_courier_portal_routes();

	if ( in_array( $path, array( 'courier/register' ), true ) ) {
		return null;
	}

	if ( isset( $routes[ $path ] ) ) {
		return $routes[ $path ];
	}

	if ( 'courier' === $path || 0 === strpos( $path, 'courier/' ) || 'courier-dashboard' === $path ) {
		return 'dashboard';
	}

	return null;
}

/**
 * Build a courier portal URL from a route path.
 *
 * @param string $path Route path.
 * @return string
 */
function courierbid_courier_portal_url( $path ) {
	return home_url( '/' . trim( $path, '/' ) . '/' );
}

/**
 * Check whether the current user may view the courier portal.
 *
 * @return bool
 */
function courierbid_courier_portal_can_access() {
	if ( class_exists( 'CBM_Permissions' ) ) {
		return CBM_Permissions::can_access_courier_portal();
	}

	return current_user_can( 'cbm_access_courier_portal' ) || current_user_can( 'manage_options' );
}

function courierbid_courier_portal_user_summary() {
	$user = wp_get_current_user();
	$name = $user && $user->exists() ? ( $user->display_name ?: $user->user_login ) : __( 'Courier', 'courierbid-theme' );
	$initial = strtoupper( substr( sanitize_text_field( $name ), 0, 1 ) );

	return array(
		'name'    => sanitize_text_field( $name ),
		'initial' => $initial ? $initial : 'C',
	);
}

function courierbid_courier_portal_verification_summary() {
	$status = 'not_started';
	$profile = null;

	if ( class_exists( 'CBM_Couriers' ) ) {
		$profile = CBM_Couriers::get_profile( get_current_user_id() );
		if ( $profile && ! empty( $profile->verification_status ) ) {
			$status = sanitize_key( $profile->verification_status );
		}
	}

	$labels = array(
		'not_started' => __( 'Not started', 'courierbid-theme' ),
		'pending'     => __( 'Pending review', 'courierbid-theme' ),
		'approved'    => __( 'Approved', 'courierbid-theme' ),
		'rejected'    => __( 'Rejected', 'courierbid-theme' ),
		'suspended'   => __( 'Suspended', 'courierbid-theme' ),
	);

	return array(
		'status'  => $status,
		'label'   => $labels[ $status ] ?? ucfirst( str_replace( '_', ' ', $status ) ),
		'profile' => $profile,
	);
}

/**
 * Render a safe courier portal permission state.
 *
 * @return void
 */
function courierbid_courier_portal_permission_denied() {
	$login_url = add_query_arg( 'redirect_to', rawurlencode( courierbid_courier_portal_url( 'courier-dashboard' ) ), home_url( '/login/' ) );
	?>
	<div class="cb-admin-denied cb-portal-denied">
		<section class="cb-alert cb-state cb-state--error">
			<span class="cb-alert cb-state__icon" aria-hidden="true">!</span>
			<h1><?php echo esc_html( 'Courier access required' ); ?></h1>
			<p><?php echo esc_html( 'Sign in with a courier account to view available jobs, bids, deliveries, documents, and earnings.' ); ?></p>
			<a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( $login_url ); ?>"><?php echo esc_html( 'Sign in' ); ?></a>
		</section>
	</div>
	<?php
}

/**
 * Courier portal route map.
 *
 * @return array<string,string>
 */
function courierbid_courier_portal_routes() {
	return array(
		'courier-dashboard'          => 'dashboard',
		'available-jobs'             => 'jobs',
		'job-detail'                 => 'job-detail',
		'place-bid'                  => 'job-detail',
		'accepted-job'               => 'deliveries',
		'upload-proof-of-delivery'   => 'deliveries',
		'courier-earnings'           => 'earnings',
		'courier'                    => 'dashboard',
		'courier/dashboard'          => 'dashboard',
		'courier/jobs'               => 'jobs',
		'courier/jobs/job-2891'      => 'job-detail',
		'courier/bids'               => 'bids',
		'courier/onboarding'         => 'documents',
		'courier/deliveries'         => 'deliveries',
		'courier/profile'            => 'profile',
		'courier/documents'          => 'documents',
		'courier/earnings'           => 'earnings',
		'courier/messages'           => 'figma-shell-messages',
		'courier/disputes'           => 'figma-shell-disputes',
		'courier/performance'        => 'figma-shell-performance',
		'courier/settings'           => 'figma-shell-settings',
		'courier/stripe-onboarding'  => 'figma-shell-stripe',
		'courier/payouts'            => 'figma-shell-payouts',
		'courier/jobs-map'           => 'figma-shell-map',
		'courier/vehicles'           => 'figma-shell-vehicles',
		'courier/vehicles/add'       => 'figma-shell-add-vehicle',
	);
}

/**
 * Screen metadata.
 *
 * @return array<string,array<string,string>>
 */
function courierbid_courier_portal_screens() {
	return array(
		'dashboard'   => array( 'title' => 'Courier dashboard', 'crumb' => 'Home / Dashboard', 'section' => 'dashboard' ),
		'jobs'        => array( 'title' => 'Available jobs', 'crumb' => 'Jobs / Available', 'section' => 'jobs' ),
		'job-detail'  => array( 'title' => 'JOB-2891', 'crumb' => 'Jobs / JOB-2891', 'section' => 'jobs' ),
		'bids'        => array( 'title' => 'My bids', 'crumb' => 'Bids / My bids', 'section' => 'bids' ),
		'deliveries'  => array( 'title' => 'Active deliveries', 'crumb' => 'Deliveries / Active', 'section' => 'deliveries' ),
		'profile'     => array( 'title' => 'Courier profile', 'crumb' => 'Account / Profile', 'section' => 'profile' ),
		'documents'   => array( 'title' => 'Documents', 'crumb' => 'Verification / Documents', 'section' => 'documents' ),
		'earnings'    => array( 'title' => 'Earnings', 'crumb' => 'Finance / Earnings', 'section' => 'earnings' ),
		'figma-shell-messages'    => array( 'title' => 'Messages', 'crumb' => 'Messages / Figma shell', 'section' => 'profile' ),
		'figma-shell-disputes'    => array( 'title' => 'Courier disputes', 'crumb' => 'Disputes / Figma shell', 'section' => 'profile' ),
		'figma-shell-performance' => array( 'title' => 'Performance', 'crumb' => 'Performance / Figma shell', 'section' => 'earnings' ),
		'figma-shell-settings'    => array( 'title' => 'Courier settings', 'crumb' => 'Account / Settings', 'section' => 'profile' ),
		'figma-shell-stripe'      => array( 'title' => 'Stripe onboarding', 'crumb' => 'Finance / Stripe onboarding', 'section' => 'earnings' ),
		'figma-shell-payouts'     => array( 'title' => 'Payouts', 'crumb' => 'Finance / Payouts', 'section' => 'earnings' ),
		'figma-shell-map'         => array( 'title' => 'Jobs map view', 'crumb' => 'Jobs / Map', 'section' => 'jobs' ),
		'figma-shell-vehicles'    => array( 'title' => 'Vehicle management', 'crumb' => 'Account / Vehicles', 'section' => 'documents' ),
		'figma-shell-add-vehicle' => array( 'title' => 'Add vehicle', 'crumb' => 'Account / Vehicles / Add', 'section' => 'documents' ),
	);
}

/**
 * Portal nav items.
 *
 * @return array<int,array<string,string>>
 */
function courierbid_courier_portal_nav_items() {
	return array(
		array( 'label' => 'Home', 'icon' => 'H', 'url' => 'courier-dashboard', 'section' => 'dashboard' ),
		array( 'label' => 'Jobs', 'icon' => 'J', 'url' => 'courier/jobs', 'section' => 'jobs' ),
		array( 'label' => 'Bids', 'icon' => 'B', 'url' => 'courier/bids', 'section' => 'bids' ),
		array( 'label' => 'Earn', 'icon' => 'E', 'url' => 'courier/earnings', 'section' => 'earnings' ),
		array( 'label' => 'More', 'icon' => 'M', 'url' => 'courier/profile', 'section' => 'profile' ),
		array( 'label' => 'Deliveries', 'icon' => 'T', 'url' => 'courier/deliveries', 'section' => 'deliveries' ),
		array( 'label' => 'Documents', 'icon' => 'V', 'url' => 'courier/documents', 'section' => 'documents' ),
		array( 'label' => 'Settings', 'icon' => 'S', 'url' => 'courier/settings', 'section' => 'profile' ),
	);
}

/**
 * Render a complete courier portal screen.
 *
 * @param string $screen Screen key.
 * @return void
 */
function courierbid_courier_portal_render( $screen ) {
	$screens = courierbid_courier_portal_screens();
	$screen  = isset( $screens[ $screen ] ) ? $screen : 'dashboard';
	$data    = $screens[ $screen ];
	$user    = courierbid_courier_portal_user_summary();
	$verification = courierbid_courier_portal_verification_summary();
	?>
	<div class="cb-portal cb-courier-portal cb-dashboard-shell cb-courier-portal--<?php echo esc_attr( $screen ); ?>">
		<a class="cb-portal__skip" href="#cb-courier-portal-main"><?php echo esc_html( 'Skip to courier portal content' ); ?></a>
		<aside class="cb-portal-sidebar" aria-label="<?php echo esc_attr( 'Courier portal navigation' ); ?>">
			<div class="cb-portal-brand">
				<a href="<?php echo esc_url( courierbid_courier_portal_url( 'courier-dashboard' ) ); ?>"><?php echo esc_html( 'CourierBid' ); ?></a>
				<span><?php echo esc_html( 'Courier' ); ?></span>
			</div>
			<nav class="cb-portal-nav cb-mobile-nav" aria-label="<?php echo esc_attr( 'Courier sections' ); ?>">
				<?php foreach ( courierbid_courier_portal_nav_items() as $item ) : ?>
					<a class="<?php echo esc_attr( $item['section'] === $data['section'] ? 'is-active' : '' ); ?>" href="<?php echo esc_url( courierbid_courier_portal_url( $item['url'] ) ); ?>" <?php echo $item['section'] === $data['section'] ? 'aria-current="page"' : ''; ?>>
						<span aria-hidden="true"><?php echo esc_html( $item['icon'] ); ?></span>
						<?php echo esc_html( $item['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="cb-portal-user">
				<span class="cb-portal-avatar" aria-hidden="true"><?php echo esc_html( $user['initial'] ); ?></span>
				<div>
					<strong><?php echo esc_html( $user['name'] ); ?></strong>
					<span><?php echo esc_html( $verification['label'] ); ?></span>
				</div>
			</div>
		</aside>
		<div class="cb-portal-main">
			<header class="cb-portal-mobile-appbar">
				<a href="<?php echo esc_url( courierbid_courier_portal_url( 'courier-dashboard' ) ); ?>"><?php echo esc_html( 'Back' ); ?></a>
				<strong><?php echo esc_html( $data['title'] ); ?></strong>
				<span class="cb-portal-avatar" aria-hidden="true"><?php echo esc_html( $user['initial'] ); ?></span>
			</header>
			<header class="cb-portal-topbar">
				<div>
					<p><?php echo esc_html( $data['crumb'] ); ?></p>
					<h1><?php echo esc_html( $data['title'] ); ?></h1>
				</div>
				<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary" href="<?php echo esc_url( courierbid_courier_portal_url( 'courier/jobs' ) ); ?>"><?php echo esc_html( 'Find jobs' ); ?></a>
			</header>
			<main id="cb-courier-portal-main" class="cb-portal-content" tabindex="-1">
				<?php courierbid_courier_portal_render_screen( $screen ); ?>
			</main>
		</div>
	</div>
	<?php
}

/**
 * Mock available job rows until a logged-in REST-fed frontend is wired.
 *
 * @return array<int,array<string,string>>
 */
function courierbid_courier_portal_available_jobs() {
	return array(
		array( 'id' => 'Example job layout', 'route' => 'Pickup area -> Delivery area', 'pickup' => 'Pickup area', 'dropoff' => 'Delivery area', 'item' => 'Example parcel details', 'service' => 'Parcel', 'budget' => 'Example budget range', 'timing' => 'Example pickup window', 'deadline' => 'Example bidding deadline', 'distance' => 'Example distance', 'status' => 'EXAMPLE', 'url' => '', 'example' => true ),
		array( 'id' => 'Example nearby layout', 'route' => 'Origin area -> Destination area', 'pickup' => 'Origin area', 'dropoff' => 'Destination area', 'item' => 'Example van-suitable item', 'service' => 'Van', 'budget' => 'Example estimate', 'timing' => 'Example scheduled time', 'deadline' => 'Example bidding window', 'distance' => 'Example mileage', 'status' => 'EXAMPLE', 'url' => '', 'example' => true ),
	);
}

/**
 * Example courier bid rows until a safe "my bids" endpoint exists.
 *
 * @return array<int,array<string,string>>
 */
function courierbid_courier_portal_bids() {
	return array(
		array( 'job' => 'Example bid layout', 'route' => 'Pickup area -> Delivery area', 'pickup' => 'Pickup area', 'dropoff' => 'Delivery area', 'service' => 'Parcel', 'amount' => 'Example bid amount', 'eta' => 'Example ETA', 'submitted' => 'Example submitted time', 'status' => 'PENDING', 'example' => true ),
		array( 'job' => 'Example accepted layout', 'route' => 'Origin area -> Destination area', 'pickup' => 'Origin area', 'dropoff' => 'Destination area', 'service' => 'Van', 'amount' => 'Example accepted bid', 'eta' => 'Example pickup window', 'submitted' => 'Example accepted time', 'status' => 'ACCEPTED', 'example' => true ),
		array( 'job' => 'Example rejected layout', 'route' => 'Collection area -> Dropoff area', 'pickup' => 'Collection area', 'dropoff' => 'Dropoff area', 'service' => 'Same-day', 'amount' => 'Example rejected bid', 'eta' => 'Example ETA', 'submitted' => 'Example past bid', 'status' => 'REJECTED', 'example' => true ),
	);
}

/**
 * Example active delivery rows until courier-specific delivery listing exists.
 *
 * @return array<int,array<string,string>>
 */
function courierbid_courier_portal_deliveries() {
	return array(
		array( 'id' => 'Example accepted delivery', 'route' => 'Pickup area -> Delivery area', 'pickup' => 'Pickup area', 'dropoff' => 'Delivery area', 'item' => 'Example accepted item', 'status' => 'ACCEPTED', 'next' => 'Proof upload locked', 'eta' => 'Example pickup window', 'proof' => 'Proof required later', 'example' => true ),
		array( 'id' => 'Example in-transit delivery', 'route' => 'Origin area -> Destination area', 'pickup' => 'Origin area', 'dropoff' => 'Destination area', 'item' => 'Example freight item', 'status' => 'IN TRANSIT', 'next' => 'Delivery locked', 'eta' => 'Example delivery ETA', 'proof' => 'Proof of delivery required later', 'example' => true ),
	);
}

/**
 * Dispatch screen content.
 *
 * @param string $screen Screen key.
 * @return void
 */
function courierbid_courier_portal_render_screen( $screen ) {
	switch ( $screen ) {
		case 'dashboard':
			courierbid_courier_portal_dashboard();
			break;
		case 'jobs':
			courierbid_courier_portal_jobs_feed();
			break;
		case 'job-detail':
			courierbid_courier_portal_job_detail();
			break;
		case 'bids':
			courierbid_courier_portal_bids_screen();
			break;
		case 'deliveries':
			courierbid_courier_portal_deliveries_screen();
			break;
		case 'profile':
			courierbid_courier_portal_profile_screen();
			break;
		case 'documents':
			courierbid_courier_portal_documents_screen();
			break;
		case 'earnings':
			courierbid_courier_portal_earnings_screen();
			break;
		case 'figma-shell-messages':
		case 'figma-shell-disputes':
		case 'figma-shell-performance':
		case 'figma-shell-settings':
		case 'figma-shell-stripe':
		case 'figma-shell-payouts':
		case 'figma-shell-map':
		case 'figma-shell-vehicles':
		case 'figma-shell-add-vehicle':
			courierbid_courier_portal_figma_shell( $screen );
			break;
	}
}

function courierbid_courier_portal_figma_shell_data() {
	return array(
		'figma-shell-messages' => array( 'badge' => 'Coming soon', 'title' => 'Courier message centre', 'copy' => 'A cleaner inbox view is prepared, with customer contact details protected until the booking is accepted and paid.', 'items' => array( 'Job messages will appear here', 'Contact unlocks after payment', 'Flagged messages stay under admin review' ) ),
		'figma-shell-disputes' => array( 'badge' => 'Protected', 'title' => 'Courier dispute status', 'copy' => 'Dispute updates are shown in plain language. Opening or resolving a dispute remains controlled by the secure marketplace flow.', 'items' => array( 'Active disputes block payout', 'Evidence upload is not available yet', 'Refund status is shown for awareness only' ) ),
		'figma-shell-performance' => array( 'badge' => 'Coming soon', 'title' => 'Courier performance overview', 'copy' => 'Ratings, completion, and earnings summaries will appear here once live aggregates are connected.', 'items' => array( 'Completed jobs use verified profile data', 'Ratings require confirmed reviews', 'No preview earnings are shown as live' ) ),
		'figma-shell-settings' => array( 'badge' => 'Coming soon', 'title' => 'Courier account settings', 'copy' => 'Account, notification, and privacy settings are prepared but not editable yet.', 'items' => array( 'Profile saving is not available yet', 'Notification preferences are coming soon', 'Account security stays handled by WordPress' ) ),
		'figma-shell-stripe' => array( 'badge' => 'Payout setup', 'title' => 'Payout onboarding readiness', 'copy' => 'Stripe Connect setup is shown as a locked readiness view. Transfers and payout release remain off.', 'items' => array( 'Connect status comes from courier profile fields', 'Onboarding links are not available yet', 'Transfers remain disabled' ) ),
		'figma-shell-payouts' => array( 'badge' => 'Payout locked', 'title' => 'Payout readiness and blocks', 'copy' => 'Payouts stay locked until payment, proof, completion, dispute, refund, and payout setup checks all pass.', 'items' => array( 'Delivery and proof checks apply', 'Release button remains unavailable', 'Manual payout policy remains outside this screen' ) ),
		'figma-shell-map' => array( 'badge' => 'Preview only', 'title' => 'Available jobs map view', 'copy' => 'A map-style jobs view is prepared for later. Exact addresses and live locations remain hidden until privacy-safe data is ready.', 'items' => array( 'Map provider is not connected', 'Full addresses stay hidden', 'Area labels are used before acceptance/payment' ) ),
		'figma-shell-vehicles' => array( 'badge' => 'Coming soon', 'title' => 'Vehicle management', 'copy' => 'Vehicle management is prepared, but adding or editing vehicles is not available yet.', 'items' => array( 'Vehicle rows must belong to the courier', 'Insurance and document files stay private', 'Admin review remains separate' ) ),
		'figma-shell-add-vehicle' => array( 'badge' => 'Coming soon', 'title' => 'Add vehicle', 'copy' => 'The add-vehicle form is ready visually, but submission is not available yet.', 'items' => array( 'Submit is disabled', 'Documents are not uploaded here', 'Validation will be added before launch' ) ),
	);
}

function courierbid_courier_portal_figma_shell( $screen ) {
	$data = courierbid_courier_portal_figma_shell_data()[ $screen ] ?? null;
	if ( ! $data ) {
		return;
	}
	?>
	<section class="cb-portal-grid cb-portal-grid--two cb-figma-parity-shell">
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<span class="cb-badge"><?php echo esc_html( $data['badge'] ); ?></span>
			<h2><?php echo esc_html( $data['title'] ); ?></h2>
			<p><?php echo esc_html( $data['copy'] ); ?></p>
			<?php courierbid_courier_portal_mock_state( 'warning', 'Not available yet', 'This screen is a safe preview. It does not enable contact reveal, evidence upload, Stripe transfers, or payout release.' ); ?>
		</article>
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Safety notes' ); ?></h2>
			<ul class="cb-portal-list">
				<?php foreach ( $data['items'] as $item ) : ?>
					<li><?php echo esc_html( $item ); ?></li>
				<?php endforeach; ?>
			</ul>
			<button class="cb-button cb-portal-button cb-button-muted is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Action locked' ); ?></button>
		</article>
	</section>
	<?php
}

function courierbid_courier_portal_dashboard() {
	$verification = courierbid_courier_portal_verification_summary();
	$profile = $verification['profile'];
	$bid_action_label = 'approved' === $verification['status'] ? 'Bidding locked' : 'Verify account to bid';
	?>
	<section class="cb-courier-dashboard-hero cb-dashboard-card cb-portal-card min-w-0">
		<div class="min-w-0">
			<span class="cb-badge"><?php echo esc_html( 'Courier dashboard' ); ?></span>
			<h2><?php echo esc_html( 'Find suitable jobs and keep your payout setup ready.' ); ?></h2>
			<p><?php echo esc_html( 'Bidding, proof uploads, contact details, and payouts only unlock when verification, payment, and delivery checks allow them.' ); ?></p>
		</div>
		<?php courierbid_customer_portal_status( $verification['label'] ); ?>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--kpis gap-4 md:gap-6">
		<?php
		courierbid_customer_portal_kpi( 'Verification', $verification['label'], 'Your current courier approval status.' );
		courierbid_customer_portal_kpi( 'Available jobs', 'Protected', 'Open jobs appear after approval.' );
		courierbid_customer_portal_kpi( 'My bids', 'Coming soon', 'Your bid history will appear here later.' );
		courierbid_customer_portal_kpi( 'Earnings', 'Locked', 'Payout totals require completed delivery checks.' );
		?>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--detail gap-5 md:gap-6">
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head gap-4">
				<div class="min-w-0">
					<h2><?php echo esc_html( 'Verification status' ); ?></h2>
					<p><?php echo esc_html( 'Your approval status controls when bidding becomes available.' ); ?></p>
				</div>
				<?php courierbid_customer_portal_status( $verification['label'] ); ?>
			</div>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Status' ); ?></dt><dd><?php echo esc_html( $verification['label'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Rating' ); ?></dt><dd><?php echo esc_html( $profile && null !== $profile->avg_rating ? number_format_i18n( (float) $profile->avg_rating, 1 ) : 'Pending completed jobs' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Completed jobs' ); ?></dt><dd><?php echo esc_html( $profile ? (string) (int) $profile->jobs_completed : '0' ); ?></dd></div>
			</dl>
			<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
				<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_courier_portal_url( 'courier/documents' ) ); ?>"><?php echo esc_html( 'View verification checklist' ); ?></a>
				<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( $bid_action_label ); ?></button>
			</div>
		</article>
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head gap-4">
				<div class="min-w-0">
					<h2><?php echo esc_html( 'Available jobs preview' ); ?></h2>
					<p><?php echo esc_html( 'Open jobs appear after approval. Preview cards never reveal customer contact details.' ); ?></p>
				</div>
				<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_courier_portal_url( 'courier/jobs' ) ); ?>"><?php echo esc_html( 'Open available jobs' ); ?></a>
			</div>
			<?php courierbid_customer_portal_live_panel( 'Available jobs', '/courierbid/v1/jobs/feed?per_page=3', 'Approved couriers can see open jobs when live data is available.', 'No available jobs', 'There are no suitable jobs available right now.' ); ?>
		</article>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--two gap-5 md:gap-6">
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'My bids preview' ); ?></h2><p><?php echo esc_html( 'Bid history is coming soon. Until then, this card shows what to expect.' ); ?></p></div><span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Coming soon' ); ?></span></div>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Pending bids' ); ?></dt><dd><?php echo esc_html( 'Coming soon' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Accepted jobs' ); ?></dt><dd><?php echo esc_html( 'Shown after accepted paid booking' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Customer contact' ); ?></dt><dd><?php echo esc_html( 'Locked until accepted paid booking' ); ?></dd></div>
			</dl>
			<button class="cb-button cb-portal-button cb-button-warning is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Bidding locked' ); ?></button>
		</article>
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Earnings and payout setup' ); ?></h2><p><?php echo esc_html( 'Earnings appear only after completed delivery checks. Payout release is not available here.' ); ?></p></div><span class="cb-status-pill cb-portal-status is-awaiting-payment"><?php echo esc_html( 'Setup required' ); ?></span></div>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Stripe onboarding' ); ?></dt><dd><?php echo esc_html( $profile && ! empty( $profile->stripe_onboarding_complete ) ? 'Complete' : 'Setup not complete' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Charges' ); ?></dt><dd><?php echo esc_html( $profile && ! empty( $profile->stripe_charges_enabled ) ? 'Enabled' : 'Disabled' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Payouts' ); ?></dt><dd><?php echo esc_html( $profile && ! empty( $profile->stripe_payouts_enabled ) ? 'Enabled' : 'Disabled' ); ?></dd></div>
			</dl>
			<button class="cb-button cb-portal-button cb-button-warning is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Payout setup locked' ); ?></button>
		</article>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--two gap-5 md:gap-6">
		<?php courierbid_courier_portal_mock_state( 'empty', 'No accepted jobs yet', 'Accepted jobs appear only after safe bid acceptance and payment confirmation.' ); ?>
		<?php courierbid_courier_portal_mock_state( 'error', 'Could not load courier data', 'Please refresh or try again. Private system details stay hidden.' ); ?>
	</section>
	<?php
}

function courierbid_courier_portal_jobs_feed() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-courier-jobs-page min-w-0">
		<div class="cb-portal-section-head gap-4">
			<div class="min-w-0"><span class="cb-badge"><?php echo esc_html( 'Available jobs' ); ?></span><h2><?php echo esc_html( 'Browse open delivery work' ); ?></h2><p><?php echo esc_html( 'Approved couriers can browse open jobs here. Preview cards show layout only and never reveal customer contact details.' ); ?></p></div>
			<span class="cb-portal-pill"><?php echo esc_html( 'Example layout' ); ?></span>
		</div>
		<div class="cb-portal-filterbar gap-3 md:gap-4">
			<label><?php echo esc_html( 'Search jobs' ); ?><input type="search" placeholder="<?php echo esc_attr( 'Search route, postcode, job ID, or item' ); ?>" /></label>
			<div class="cb-tabs cb-portal-tabs gap-2 overflow-x-auto" aria-label="<?php echo esc_attr( 'Available job filters' ); ?>">
				<button class="is-active" type="button"><?php echo esc_html( 'All' ); ?></button>
				<button type="button"><?php echo esc_html( 'Parcel' ); ?></button>
				<button type="button"><?php echo esc_html( 'Same-day' ); ?></button>
				<button type="button"><?php echo esc_html( 'Van' ); ?></button>
				<button type="button"><?php echo esc_html( 'Nearby' ); ?></button>
			</div>
		</div>
		<?php courierbid_customer_portal_live_panel( 'Available jobs', '/courierbid/v1/jobs/feed?per_page=12', 'Open jobs appear here when live data is available for this courier.', 'No available jobs', 'There are no suitable jobs available right now.' ); ?>
		<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example available jobs layout preview' ); ?>">
			<div class="cb-portal-section-head"><div><span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span><h3><?php echo esc_html( 'Available job card preview' ); ?></h3><p><?php echo esc_html( 'These cards show safe area-level job information and disabled bid actions only.' ); ?></p></div></div>
		</div>
		<?php courierbid_courier_portal_job_cards( courierbid_courier_portal_available_jobs() ); ?>
		<?php courierbid_courier_portal_mock_state( 'loading', 'Loading available jobs', 'We are checking for suitable open jobs.' ); ?>
		<?php courierbid_courier_portal_mock_state( 'error', 'Could not load available jobs', 'Please refresh or check your verification status.' ); ?>
	</section>
	<?php
}

function courierbid_courier_portal_job_detail() {
	$job = courierbid_courier_portal_available_jobs()[0];
	$verification = courierbid_courier_portal_verification_summary();
	$bid_label = 'approved' === $verification['status'] ? 'Bidding locked' : 'Verify account to bid';
	?>
	<section class="cb-portal-grid cb-portal-grid--detail cb-courier-bid-layout gap-5 md:gap-6">
		<article class="cb-paper cb-card-elevated cb-portal-card cb-dashboard-card min-w-0">
			<div class="cb-portal-section-head gap-4">
				<div class="min-w-0"><span class="cb-badge"><?php echo esc_html( 'Example job detail' ); ?></span><h2><?php echo esc_html( 'Safe job summary' ); ?></h2></div>
				<?php courierbid_customer_portal_status( $job['status'] ); ?>
			</div>
			<div class="cb-route-card cb-route-card--large" aria-label="<?php echo esc_attr( 'Pickup to delivery area summary' ); ?>">
				<span><?php echo esc_html( $job['pickup'] ); ?></span>
				<strong aria-hidden="true"><?php echo esc_html( '->' ); ?></strong>
				<span><?php echo esc_html( $job['dropoff'] ); ?></span>
			</div>
			<p><?php echo esc_html( 'Area-level preview only. Exact private customer contact details stay hidden before accepted paid booking.' ); ?></p>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Pickup' ); ?></dt><dd><?php echo esc_html( $job['pickup'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Dropoff' ); ?></dt><dd><?php echo esc_html( $job['dropoff'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Service' ); ?></dt><dd><?php echo esc_html( $job['service'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Item' ); ?></dt><dd><?php echo esc_html( $job['item'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Budget' ); ?></dt><dd><?php echo esc_html( $job['budget'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Timing' ); ?></dt><dd><?php echo esc_html( $job['timing'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Bidding window' ); ?></dt><dd><?php echo esc_html( $job['deadline'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Distance' ); ?></dt><dd><?php echo esc_html( $job['distance'] ); ?></dd></div>
			</dl>
		</article>
		<form class="cb-paper cb-card-elevated cb-portal-card cb-portal-form cb-courier-bid-form cb-dashboard-card min-w-0" aria-describedby="cb-courier-bid-status">
			<div class="cb-portal-section-head gap-4">
				<div class="min-w-0"><span class="cb-badge"><?php echo esc_html( 'Bid panel' ); ?></span><h2><?php echo esc_html( 'Prepare a bid' ); ?></h2></div>
				<?php courierbid_customer_portal_status( $verification['label'] ); ?>
			</div>
			<p class="cb-portal-note"><?php echo esc_html( 'Bid submission is locked until verification, bidding-window checks, and private address handling are ready.' ); ?></p>
			<?php courierbid_courier_portal_mock_state( 'warning', 'Verification and job checks required', 'The marketplace checks courier approval, job status, duplicate bids, ownership, and amount limits before bidding can open.' ); ?>
			<label><?php echo esc_html( 'Bid amount' ); ?><input name="bid_amount" type="number" min="5" step="0.01" placeholder="<?php echo esc_attr( 'Minimum GBP 5.00' ); ?>" disabled aria-describedby="cb-courier-bid-status" /></label>
			<div class="cb-portal-form-row gap-4"><label><?php echo esc_html( 'Pickup ETA' ); ?><input name="pickup_eta" type="datetime-local" disabled /></label><label><?php echo esc_html( 'Delivery ETA' ); ?><input name="delivery_eta" type="datetime-local" disabled /></label></div>
			<label><?php echo esc_html( 'Vehicle type' ); ?><select name="vehicle_type" disabled><option><?php echo esc_html( 'Available after vehicle verification' ); ?></option></select></label>
			<label><?php echo esc_html( 'Message to customer' ); ?><textarea name="message" placeholder="<?php echo esc_attr( 'Bid notes are not available yet.' ); ?>" disabled></textarea></label>
			<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( $bid_label ); ?></button>
			<p id="cb-courier-bid-status" class="cb-alert cb-form-status cb-form-status--warning" data-cb-form-status role="status" aria-live="polite"><?php echo esc_html( 'Bidding is locked until all courier and job checks pass.' ); ?></p>
		</form>
	</section>
	<section class="cb-paper cb-card-elevated cb-portal-card min-w-0">
		<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Bid visibility note' ); ?></h2><p><?php echo esc_html( 'Courier bid comparison data should not expose competitor or private customer information before the correct state. This panel stays informational only.' ); ?></p></div><span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Read-only' ); ?></span></div>
		<?php courierbid_courier_portal_mock_state( 'empty', 'No bid history shown here', 'Only your own bid records should appear in this area once bid history is connected.' ); ?>
	</section>
	<?php
}

function courierbid_courier_portal_bids_screen() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-courier-bids-page min-w-0">
		<div class="cb-portal-section-head gap-4">
			<div class="min-w-0">
				<span class="cb-badge"><?php echo esc_html( 'My bids' ); ?></span>
				<h2><?php echo esc_html( 'Track bid status safely' ); ?></h2>
				<p><?php echo esc_html( 'Your bid history will appear here once live bid records are connected. Preview cards are labelled clearly.' ); ?></p>
			</div>
			<span class="cb-portal-pill"><?php echo esc_html( 'Coming soon' ); ?></span>
		</div>
		<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--kpis gap-4 md:gap-6" aria-label="<?php echo esc_attr( 'Bid status summary' ); ?>">
			<?php
			courierbid_customer_portal_kpi( 'Pending bids', 'Coming soon', 'Only your bid records will appear here.' );
			courierbid_customer_portal_kpi( 'Accepted bids', 'Locked', 'Accepted jobs appear only after accepted paid booking.' );
			courierbid_customer_portal_kpi( 'Rejected or expired', 'Coming soon', 'Past bid outcomes will be shown later.' );
			courierbid_customer_portal_kpi( 'Customer contact', 'Locked', 'Contact details remain hidden before accepted paid booking.' );
			?>
		</section>
		<?php courierbid_courier_portal_mock_state( 'empty', 'No bid history yet', 'Only your own bids will appear here once bid history is connected.' ); ?>
		<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example my bids layout preview' ); ?>">
			<div class="cb-portal-section-head"><div><span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span><h3><?php echo esc_html( 'Bid card preview' ); ?></h3><p><?php echo esc_html( 'These cards show layout only, not live bids, payouts, or customer contact data.' ); ?></p></div></div>
		</div>
		<?php courierbid_courier_portal_bid_cards( courierbid_courier_portal_bids() ); ?>
		<?php courierbid_courier_portal_mock_state( 'loading', 'Loading my bids', 'We are checking for your bid history.' ); ?>
		<?php courierbid_courier_portal_mock_state( 'error', 'Could not load my bids', 'Please refresh or try again.' ); ?>
	</section>
	<?php
}

function courierbid_courier_portal_deliveries_screen() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-courier-deliveries-page min-w-0">
		<div class="cb-portal-section-head gap-4">
			<div class="min-w-0">
				<span class="cb-badge"><?php echo esc_html( 'Accepted deliveries' ); ?></span>
				<h2><?php echo esc_html( 'Accepted delivery queue' ); ?></h2>
				<p><?php echo esc_html( 'Assigned deliveries load from a courier-owned endpoint. Proof actions only unlock after verified payment and backend delivery gates.' ); ?></p>
			</div>
			<span class="cb-portal-pill"><?php echo esc_html( 'Payment gated' ); ?></span>
		</div>
		<?php courierbid_customer_portal_live_panel( 'Assigned deliveries', '/courierbid/v1/courier/deliveries', 'Proof upload controls appear only when delivery checks allow them. Payout and contact actions remain locked.', 'No assigned deliveries', 'Paid assigned jobs will appear here when proof upload is allowed.', array( 'data-cb-live-actions' => 'delivery-proofs', 'data-cb-loaded-text' => 'Assigned deliveries loaded.' ) ); ?>
		<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example accepted deliveries layout preview' ); ?>">
			<div class="cb-portal-section-head"><div><span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span><h3><?php echo esc_html( 'Delivery card preview' ); ?></h3><p><?php echo esc_html( 'These cards preview safe delivery states without revealing customer contact details or enabling proof/actions.' ); ?></p></div></div>
		</div>
		<?php courierbid_courier_portal_delivery_cards( courierbid_courier_portal_deliveries() ); ?>
		<?php courierbid_courier_portal_mock_state( 'loading', 'Loading accepted deliveries', 'We are checking for your assigned deliveries.' ); ?>
		<?php courierbid_courier_portal_mock_state( 'error', 'Could not load deliveries', 'Please refresh or try again. Proof, contact, and payout actions stay locked.' ); ?>
	</section>
	<?php
}

function courierbid_courier_portal_profile_screen() {
	?>
	<section class="cb-portal-grid cb-portal-grid--two">
		<form class="cb-paper cb-card-elevated cb-portal-card cb-portal-form">
			<h2><?php echo esc_html( 'Courier details' ); ?></h2>
			<div class="cb-portal-form-row"><label><?php echo esc_html( 'Full name' ); ?><input value="<?php echo esc_attr( 'Mark Taylor' ); ?>" /></label><label><?php echo esc_html( 'Phone' ); ?><input value="<?php echo esc_attr( '+44 7700 900123' ); ?>" /></label></div>
			<label><?php echo esc_html( 'Email address' ); ?><input type="email" value="<?php echo esc_attr( 'mark@example.com' ); ?>" /></label>
			<label><?php echo esc_html( 'Vehicle' ); ?><input value="<?php echo esc_attr( 'Large Van - Ford Transit' ); ?>" /></label>
			<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Saving locked' ); ?></button>
			<p class="cb-alert cb-form-status cb-form-status--warning"><?php echo esc_html( 'Profile updates are not available yet.' ); ?></p>
		</form>
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Verification status' ); ?></h2>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Status' ); ?></dt><dd><?php echo esc_html( 'Approved' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Average rating' ); ?></dt><dd><?php echo esc_html( '4.9' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Jobs completed' ); ?></dt><dd><?php echo esc_html( '203' ); ?></dd></div>
			</dl>
		</article>
	</section>
	<?php
}

function courierbid_courier_portal_documents_screen() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card">
		<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Documents' ); ?></h2><p><?php echo esc_html( 'Upload and review controls will appear here once secure private document storage is connected.' ); ?></p></div></div>
		<?php courierbid_courier_portal_simple_table( array( 'Document', 'Status', 'Last updated' ), array(
			array( 'Photo ID', 'Approved', '24 May 2026' ),
			array( 'Vehicle insurance', 'Pending review', '28 May 2026' ),
			array( 'Goods in transit insurance', 'Action required', '28 May 2026' ),
		) ); ?>
		<?php courierbid_courier_portal_mock_state( 'warning', 'Secure uploads coming soon', 'Private courier documents must stay protected before uploads go live.' ); ?>
	</section>
	<?php
}

function courierbid_courier_portal_earnings_screen() {
	?>
	<section class="cb-portal-grid cb-portal-grid--kpis">
		<?php
		courierbid_customer_portal_kpi( 'This Week', 'GBP 640', 'Preview earnings' );
		courierbid_customer_portal_kpi( 'Pending Payout', 'GBP 184', 'Awaiting completion gates' );
		courierbid_customer_portal_kpi( 'Completed Jobs', '12', 'This month' );
		courierbid_customer_portal_kpi( 'Platform Fee', '12%', 'Deducted from accepted bids' );
		?>
	</section>
	<section class="cb-paper cb-card-elevated cb-portal-card">
		<h2><?php echo esc_html( 'Completed deliveries' ); ?></h2>
		<p class="cb-portal-note"><?php echo esc_html( 'Payout readiness is server-provided. Couriers cannot trigger payout release.' ); ?></p>
		<?php courierbid_customer_portal_live_panel( 'Live payout readiness', '/courierbid/v1/courier/payouts', 'Shows delivered jobs awaiting completion approval, proof checks, dispute blocks, and Stripe Connect readiness. No payout action is exposed.', 'No payout readiness rows', 'Delivered jobs awaiting approval will appear here after proof and backend checks.', array( 'data-cb-live-actions' => 'payout-status', 'data-cb-loaded-text' => 'Courier payout readiness loaded.' ) ); ?>
		<?php courierbid_courier_portal_simple_table( array( 'Job', 'Gross bid', 'Platform fee', 'Payout', 'Status' ), array(
			array( 'JOB-2871', 'GBP 110.00', 'GBP 13.20', 'GBP 96.80', 'Pending' ),
			array( 'JOB-2860', 'GBP 35.00', 'GBP 4.20', 'GBP 30.80', 'Paid' ),
		) ); ?>
		<?php courierbid_courier_portal_mock_state( 'error', 'Payouts remain locked', 'Payout release must wait for proof of delivery, completion checks, disputes, and audit logging.' ); ?>
	</section>
	<?php
}

function courierbid_courier_portal_mock_state( $tone, $title, $message ) {
	$icon = 'empty' === $tone ? '0' : ( 'loading' === $tone ? '...' : ( 'success' === $tone ? 'OK' : '!' ) );
	?>
	<div class="cb-alert cb-state cb-state--<?php echo esc_attr( $tone ); ?> cb-portal-inline-state" role="status" aria-live="polite">
		<span class="cb-alert cb-state__icon" aria-hidden="true"><?php echo esc_html( $icon ); ?></span>
		<h3><?php echo esc_html( $title ); ?></h3>
		<p><?php echo esc_html( $message ); ?></p>
	</div>
	<?php
}

function courierbid_courier_portal_job_cards( $jobs ) {
	?>
	<div class="cb-courier-job-grid gap-5 md:gap-6">
		<?php foreach ( $jobs as $job ) : ?>
			<article class="cb-courier-job-card min-w-0 overflow-hidden <?php echo esc_attr( ! empty( $job['example'] ) ? 'is-example' : '' ); ?>">
				<div class="cb-portal-section-head gap-3">
					<div class="min-w-0"><span class="cb-badge"><?php echo esc_html( $job['service'] ?? 'Delivery' ); ?></span><h3><?php echo esc_html( $job['id'] ); ?></h3></div>
					<?php courierbid_customer_portal_status( $job['status'] ); ?>
				</div>
				<div class="cb-route-card" aria-label="<?php echo esc_attr( 'Pickup to delivery area' ); ?>">
					<span><?php echo esc_html( $job['pickup'] ); ?></span>
					<strong aria-hidden="true"><?php echo esc_html( '->' ); ?></strong>
					<span><?php echo esc_html( $job['dropoff'] ); ?></span>
				</div>
				<p><?php echo esc_html( $job['item'] . ' / ' . $job['timing'] ); ?></p>
				<dl class="cb-portal-description-list">
					<div><dt><?php echo esc_html( 'Budget' ); ?></dt><dd><?php echo esc_html( $job['budget'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Distance' ); ?></dt><dd><?php echo esc_html( $job['distance'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Bidding window' ); ?></dt><dd><?php echo esc_html( $job['deadline'] ?? 'Window pending' ); ?></dd></div>
				</dl>
				<?php if ( empty( $job['example'] ) && ! empty( $job['url'] ) ) : ?>
					<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary max-sm:w-full" href="<?php echo esc_url( courierbid_courier_portal_url( $job['url'] ) ); ?>"><?php echo esc_html( 'View job' ); ?></a>
				<?php else : ?>
					<button class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-muted is-readonly max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Preview only' ); ?></button>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
}

function courierbid_courier_portal_delivery_list( $deliveries, $actions = false ) {
	?>
	<div class="cb-portal-list cb-courier-delivery-list">
		<?php foreach ( $deliveries as $delivery ) : ?>
			<a href="<?php echo esc_url( courierbid_courier_portal_url( 'courier/deliveries' ) ); ?>">
				<strong><?php echo esc_html( $delivery['id'] . ' / ' . $delivery['route'] ); ?></strong>
				<?php courierbid_customer_portal_status( $delivery['status'] ); ?>
				<span><?php echo esc_html( $delivery['item'] . ' / ' . $delivery['eta'] ); ?></span>
				<?php if ( $actions ) : ?><em><?php echo esc_html( $delivery['next'] ); ?></em><?php endif; ?>
			</a>
		<?php endforeach; ?>
	</div>
	<?php
}

function courierbid_courier_portal_bid_cards( $bids ) {
	?>
	<div class="cb-comparison-grid cb-courier-bid-grid gap-5 md:gap-6">
		<?php foreach ( $bids as $bid ) : ?>
			<article class="cb-bid-card cb-portal-bid min-w-0 overflow-hidden <?php echo esc_attr( ! empty( $bid['example'] ) ? 'is-example' : '' ); ?>">
				<div class="cb-portal-section-head gap-3">
					<div class="min-w-0">
						<span class="cb-badge"><?php echo esc_html( $bid['service'] ?? 'Delivery' ); ?></span>
						<h3><?php echo esc_html( $bid['job'] ); ?></h3>
					</div>
					<?php courierbid_customer_portal_status( $bid['status'] ); ?>
				</div>
				<div class="cb-route-card" aria-label="<?php echo esc_attr( 'Bid route summary' ); ?>">
					<span><?php echo esc_html( $bid['pickup'] ); ?></span>
					<strong aria-hidden="true"><?php echo esc_html( '->' ); ?></strong>
					<span><?php echo esc_html( $bid['dropoff'] ); ?></span>
				</div>
				<dl class="cb-portal-description-list">
					<div><dt><?php echo esc_html( 'Bid amount' ); ?></dt><dd><?php echo esc_html( $bid['amount'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'ETA' ); ?></dt><dd><?php echo esc_html( $bid['eta'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Submitted' ); ?></dt><dd><?php echo esc_html( $bid['submitted'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Customer contact' ); ?></dt><dd><?php echo esc_html( 'Locked until accepted paid booking' ); ?></dd></div>
				</dl>
				<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
					<button class="cb-button cb-portal-button cb-button-muted is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'View job locked' ); ?></button>
					<button class="cb-button cb-portal-button cb-button-warning is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Bid actions locked' ); ?></button>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
}

function courierbid_courier_portal_delivery_cards( $deliveries ) {
	?>
	<div class="cb-comparison-grid cb-courier-delivery-grid gap-5 md:gap-6">
		<?php foreach ( $deliveries as $delivery ) : ?>
			<article class="cb-job-card cb-dashboard-card cb-portal-card min-w-0 overflow-hidden <?php echo esc_attr( ! empty( $delivery['example'] ) ? 'is-example' : '' ); ?>">
				<div class="cb-portal-section-head gap-3">
					<div class="min-w-0">
						<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
						<h3><?php echo esc_html( $delivery['id'] ); ?></h3>
					</div>
					<?php courierbid_customer_portal_status( $delivery['status'] ); ?>
				</div>
				<div class="cb-route-card" aria-label="<?php echo esc_attr( 'Accepted delivery route summary' ); ?>">
					<span><?php echo esc_html( $delivery['pickup'] ); ?></span>
					<strong aria-hidden="true"><?php echo esc_html( '->' ); ?></strong>
					<span><?php echo esc_html( $delivery['dropoff'] ); ?></span>
				</div>
				<dl class="cb-portal-description-list">
					<div><dt><?php echo esc_html( 'Item' ); ?></dt><dd><?php echo esc_html( $delivery['item'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Schedule' ); ?></dt><dd><?php echo esc_html( $delivery['eta'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Proof' ); ?></dt><dd><?php echo esc_html( $delivery['proof'] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Customer contact' ); ?></dt><dd><?php echo esc_html( 'Contact unlocks after accepted paid booking' ); ?></dd></div>
				</dl>
				<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
					<button class="cb-button cb-portal-button cb-button-warning is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Proof upload locked' ); ?></button>
					<button class="cb-button cb-portal-button cb-button-warning is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Delivery locked' ); ?></button>
					<button class="cb-button cb-portal-button cb-button-muted is-locked max-sm:w-full" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Payout locked' ); ?></button>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
}

function courierbid_courier_portal_bids_table( $bids ) {
	$rows = array();
	foreach ( $bids as $bid ) {
		$rows[] = array( $bid['job'], $bid['route'], $bid['amount'], $bid['payout'], $bid['status'] );
	}
	courierbid_courier_portal_simple_table( array( 'Job', 'Route', 'Bid', 'Est. payout', 'Status' ), $rows );
}

function courierbid_courier_portal_simple_table( $headers, $rows ) {
	?>
	<div class="cb-portal-table-wrap">
		<table class="cb-portal-table">
			<thead><tr><?php foreach ( $headers as $header ) : ?><th scope="col"><?php echo esc_html( $header ); ?></th><?php endforeach; ?></tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr><?php foreach ( $row as $cell ) : ?><td><?php echo esc_html( $cell ); ?></td><?php endforeach; ?></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}
