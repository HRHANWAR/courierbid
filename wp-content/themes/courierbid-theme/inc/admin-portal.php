<?php
/**
 * Protected Page 7 Admin Backend screens for the CourierBid theme.
 *
 * This front-end admin portal mirrors the Figma-style portal shell while the
 * plugin remains the owner of admin capabilities, REST routes, and data writes.
 *
 * @package CourierBid_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register admin portal routes.
 *
 * @return void
 */
function courierbid_admin_portal_register() {
	add_shortcode( 'courierbid_admin_portal', 'courierbid_admin_portal_shortcode' );
}
add_action( 'init', 'courierbid_admin_portal_register' );
add_action( 'template_redirect', 'courierbid_admin_portal_maybe_render_route', 0 );
add_filter( 'redirect_canonical', 'courierbid_admin_portal_disable_canonical_redirect', 10, 2 );

/**
 * Render admin portal shortcode.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function courierbid_admin_portal_shortcode( $atts ) {
	$atts   = shortcode_atts( array( 'screen' => 'dashboard' ), $atts, 'courierbid_admin_portal' );
	$screen = sanitize_key( $atts['screen'] );

	ob_start();
	courierbid_admin_portal_render( $screen );
	return (string) ob_get_clean();
}

/**
 * Render protected virtual admin routes.
 *
 * @return void
 */
function courierbid_admin_portal_maybe_render_route() {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}

	$path   = courierbid_admin_portal_current_path();
	$screen = courierbid_admin_portal_resolve_screen( $path );

	if ( null === $screen ) {
		return;
	}

	global $wp_query;
	if ( $wp_query instanceof WP_Query ) {
		$wp_query->is_404  = false;
		$wp_query->is_page = true;
	}

	status_header( courierbid_admin_portal_can_access() ? 200 : 403 );
	?>
	<!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo esc_html( 'Admin Backend - CourierBid' ); ?></title>
		<?php wp_head(); ?>
	</head>
	<body <?php body_class( 'cb-admin-portal-route' ); ?>>
		<?php wp_body_open(); ?>
		<?php courierbid_admin_portal_render( $screen ); ?>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
	exit;
}

/**
 * Prevent canonical redirects from hijacking virtual admin routes.
 *
 * @param string|false $redirect_url Redirect URL.
 * @param string       $requested_url Requested URL.
 * @return string|false
 */
function courierbid_admin_portal_disable_canonical_redirect( $redirect_url, $requested_url ) {
	$path = courierbid_admin_portal_normalize_path( (string) wp_parse_url( $requested_url, PHP_URL_PATH ) );

	return null !== courierbid_admin_portal_resolve_screen( $path ) ? false : $redirect_url;
}

/**
 * Current request path normalized for matching.
 *
 * @return string
 */
function courierbid_admin_portal_current_path() {
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

	return courierbid_admin_portal_normalize_path( $path );
}

/**
 * Normalize an admin route path.
 *
 * @param string $path Raw path.
 * @return string
 */
function courierbid_admin_portal_normalize_path( $path ) {
	$path      = trim( strtolower( $path ), '/' );
	$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

	if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
		$path = substr( $path, strlen( $home_path ) + 1 );
	}

	return trim( $path, '/' );
}

/**
 * Resolve admin path to a screen.
 *
 * @param string $path Normalized path.
 * @return string|null
 */
function courierbid_admin_portal_resolve_screen( $path ) {
	$routes = courierbid_admin_portal_routes();

	if ( isset( $routes[ $path ] ) ) {
		return $routes[ $path ];
	}

	if ( 'admin' === $path || 0 === strpos( $path, 'admin/' ) || 'admin-dashboard' === $path ) {
		return 'not-found';
	}

	return null;
}

/**
 * Build an admin portal URL.
 *
 * @param string $path Route path.
 * @return string
 */
function courierbid_admin_portal_url( $path ) {
	return home_url( '/' . trim( $path, '/' ) . '/' );
}

/**
 * Admin portal route map.
 *
 * @return array<string,string>
 */
function courierbid_admin_portal_routes() {
	return array(
		'admin-dashboard'       => 'dashboard',
		'admin-alert-review'    => 'disputes',
		'admin/alerts'          => 'disputes',
		'admin/alerts/review'   => 'disputes',
		'admin'                 => 'dashboard',
		'admin/dashboard'       => 'dashboard',
		'admin/jobs'            => 'jobs',
		'admin/jobs/job-2891'   => 'job-detail',
		'admin/couriers'        => 'couriers',
		'admin/customers'       => 'customers',
		'admin/bids'            => 'bids',
		'admin/disputes'        => 'disputes',
		'admin/payments'        => 'payments',
		'admin/settings'        => 'settings',
		'admin/audit-log'       => 'figma-shell-audit',
		'admin/reports'         => 'figma-shell-reports',
		'admin/analytics'       => 'figma-shell-analytics',
		'admin/risk-flags'      => 'figma-shell-risk',
		'admin/webhooks'        => 'figma-shell-webhooks',
		'admin/notifications'   => 'figma-shell-notifications',
		'admin/seo'             => 'figma-shell-seo',
		'admin/refunds'         => 'figma-shell-refunds',
		'admin/email-templates' => 'figma-shell-email',
		'admin/platform-fees'   => 'figma-shell-fees',
		'admin/user-bans'       => 'figma-shell-bans',
		'admin/payout-release'  => 'figma-shell-payout-release',
	);
}

/**
 * Check admin portal access.
 *
 * @return bool
 */
function courierbid_admin_portal_can_access() {
	return current_user_can( 'cbm_access_admin' ) || current_user_can( 'manage_options' );
}

/**
 * Screen metadata.
 *
 * @return array<string,array<string,string>>
 */
function courierbid_admin_portal_screens() {
	return array(
		'dashboard'  => array( 'title' => 'Admin dashboard', 'crumb' => 'Admin / Dashboard', 'section' => 'dashboard' ),
		'jobs'       => array( 'title' => 'Jobs management', 'crumb' => 'Admin / Jobs', 'section' => 'jobs' ),
		'job-detail' => array( 'title' => 'JOB-2891', 'crumb' => 'Admin / Jobs / JOB-2891', 'section' => 'jobs' ),
		'couriers'   => array( 'title' => 'Courier management', 'crumb' => 'Admin / Couriers', 'section' => 'couriers' ),
		'customers'  => array( 'title' => 'Customer management', 'crumb' => 'Admin / Customers', 'section' => 'customers' ),
		'bids'       => array( 'title' => 'Bids management', 'crumb' => 'Admin / Bids', 'section' => 'bids' ),
		'disputes'   => array( 'title' => 'Disputes and support', 'crumb' => 'Admin / Disputes', 'section' => 'disputes' ),
		'payments'   => array( 'title' => 'Payments and earnings', 'crumb' => 'Admin / Payments', 'section' => 'payments' ),
		'settings'   => array( 'title' => 'Admin settings', 'crumb' => 'Admin / Settings', 'section' => 'settings' ),
		'figma-shell-audit'          => array( 'title' => 'Audit log', 'crumb' => 'Admin / Audit log', 'section' => 'settings' ),
		'figma-shell-reports'        => array( 'title' => 'Reports', 'crumb' => 'Admin / Reports', 'section' => 'settings' ),
		'figma-shell-analytics'      => array( 'title' => 'Analytics', 'crumb' => 'Admin / Analytics', 'section' => 'settings' ),
		'figma-shell-risk'           => array( 'title' => 'Risk flags', 'crumb' => 'Admin / Risk flags', 'section' => 'settings' ),
		'figma-shell-webhooks'       => array( 'title' => 'Webhook log', 'crumb' => 'Admin / Webhooks', 'section' => 'settings' ),
		'figma-shell-notifications'  => array( 'title' => 'Notifications', 'crumb' => 'Admin / Notifications', 'section' => 'settings' ),
		'figma-shell-seo'            => array( 'title' => 'SEO manager', 'crumb' => 'Admin / SEO', 'section' => 'settings' ),
		'figma-shell-refunds'        => array( 'title' => 'Refund manager', 'crumb' => 'Admin / Refunds', 'section' => 'payments' ),
		'figma-shell-email'          => array( 'title' => 'Email templates', 'crumb' => 'Admin / Email templates', 'section' => 'settings' ),
		'figma-shell-fees'           => array( 'title' => 'Platform fee manager', 'crumb' => 'Admin / Fees', 'section' => 'payments' ),
		'figma-shell-bans'           => array( 'title' => 'User bans', 'crumb' => 'Admin / User bans', 'section' => 'settings' ),
		'figma-shell-payout-release' => array( 'title' => 'Payout release confirmation', 'crumb' => 'Admin / Payout release', 'section' => 'payments' ),
		'not-found'  => array( 'title' => 'Admin route not available', 'crumb' => 'Admin / Safe fallback', 'section' => 'dashboard' ),
	);
}

/**
 * Admin nav items.
 *
 * @return array<int,array<string,string>>
 */
function courierbid_admin_portal_nav_items() {
	return array(
		array( 'label' => 'Home', 'icon' => 'H', 'url' => 'admin-dashboard', 'section' => 'dashboard' ),
		array( 'label' => 'Jobs', 'icon' => 'J', 'url' => 'admin/jobs', 'section' => 'jobs' ),
		array( 'label' => 'Couriers', 'icon' => 'C', 'url' => 'admin/couriers', 'section' => 'couriers' ),
		array( 'label' => 'Alerts', 'icon' => 'A', 'url' => 'admin/disputes', 'section' => 'disputes' ),
		array( 'label' => 'More', 'icon' => 'M', 'url' => 'admin/settings', 'section' => 'settings' ),
		array( 'label' => 'Customers', 'icon' => 'U', 'url' => 'admin/customers', 'section' => 'customers' ),
		array( 'label' => 'Bids', 'icon' => 'B', 'url' => 'admin/bids', 'section' => 'bids' ),
		array( 'label' => 'Payments', 'icon' => 'P', 'url' => 'admin/payments', 'section' => 'payments' ),
		array( 'label' => 'Audit', 'icon' => 'L', 'url' => 'admin/audit-log', 'section' => 'settings' ),
		array( 'label' => 'Settings', 'icon' => 'G', 'url' => 'admin/settings', 'section' => 'settings' ),
	);
}

/**
 * Render admin portal shell.
 *
 * @param string $screen Screen key.
 * @return void
 */
function courierbid_admin_portal_render( $screen ) {
	$screens = courierbid_admin_portal_screens();
	$screen  = isset( $screens[ $screen ] ) ? $screen : 'not-found';
	$data    = $screens[ $screen ];

	if ( ! courierbid_admin_portal_can_access() ) {
		courierbid_admin_portal_permission_denied();
		return;
	}
	?>
	<div class="cb-portal cb-admin-portal cb-dashboard-shell cb-admin-portal--<?php echo esc_attr( $screen ); ?>">
		<a class="cb-portal__skip" href="#cb-admin-portal-main"><?php echo esc_html( 'Skip to admin content' ); ?></a>
		<aside class="cb-portal-sidebar" aria-label="<?php echo esc_attr( 'Admin backend navigation' ); ?>">
			<div class="cb-portal-brand">
				<a href="<?php echo esc_url( courierbid_admin_portal_url( 'admin-dashboard' ) ); ?>"><?php echo esc_html( 'CourierBid' ); ?></a>
				<span><?php echo esc_html( 'Admin' ); ?></span>
			</div>
			<nav class="cb-portal-nav cb-mobile-nav" aria-label="<?php echo esc_attr( 'Admin sections' ); ?>">
				<?php foreach ( courierbid_admin_portal_nav_items() as $item ) : ?>
					<a class="<?php echo esc_attr( $item['section'] === $data['section'] ? 'is-active' : '' ); ?>" href="<?php echo esc_url( courierbid_admin_portal_url( $item['url'] ) ); ?>" <?php echo $item['section'] === $data['section'] ? 'aria-current="page"' : ''; ?>>
						<span aria-hidden="true"><?php echo esc_html( $item['icon'] ); ?></span>
						<?php echo esc_html( $item['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="cb-portal-user">
				<span class="cb-portal-avatar" aria-hidden="true"><?php echo esc_html( 'A' ); ?></span>
				<div>
					<strong><?php echo esc_html( wp_get_current_user()->display_name ? wp_get_current_user()->display_name : 'Admin user' ); ?></strong>
					<span><?php echo esc_html( 'Protected admin area' ); ?></span>
				</div>
			</div>
		</aside>
		<div class="cb-portal-main">
			<header class="cb-portal-mobile-appbar">
				<a href="<?php echo esc_url( courierbid_admin_portal_url( 'admin-dashboard' ) ); ?>"><?php echo esc_html( 'Back' ); ?></a>
				<strong><?php echo esc_html( $data['title'] ); ?></strong>
				<span class="cb-portal-avatar" aria-hidden="true"><?php echo esc_html( 'A' ); ?></span>
			</header>
			<header class="cb-portal-topbar">
				<div>
					<p><?php echo esc_html( $data['crumb'] ); ?></p>
					<h1><?php echo esc_html( $data['title'] ); ?></h1>
				</div>
				<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary cb-button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=courierbid' ) ); ?>"><?php echo esc_html( 'Open WP Admin' ); ?></a>
			</header>
			<main id="cb-admin-portal-main" class="cb-portal-content" tabindex="-1">
				<?php courierbid_admin_portal_render_screen( $screen ); ?>
			</main>
		</div>
	</div>
	<?php
}

/**
 * Render permission denied state.
 *
 * @return void
 */
function courierbid_admin_portal_permission_denied() {
	?>
	<div class="cb-admin-denied">
		<section class="cb-alert cb-state cb-state--error">
			<span class="cb-alert cb-state__icon" aria-hidden="true">!</span>
			<h1><?php echo esc_html( 'Admin access required' ); ?></h1>
			<p><?php echo esc_html( 'This admin area is restricted to CourierBid admins and users with the correct marketplace capability.' ); ?></p>
			<a class="cb-button cb-button-contained cb-button--primary cb-button-primary" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( courierbid_admin_portal_url( 'admin-dashboard' ) ), home_url( '/login/' ) ) ); ?>"><?php echo esc_html( 'Go to login' ); ?></a>
		</section>
	</div>
	<?php
}

/**
 * Dispatch admin screen content.
 *
 * @param string $screen Screen key.
 * @return void
 */
function courierbid_admin_portal_render_screen( $screen ) {
	switch ( $screen ) {
		case 'dashboard':
			courierbid_admin_portal_dashboard();
			break;
		case 'jobs':
			courierbid_admin_portal_jobs();
			break;
		case 'job-detail':
			courierbid_admin_portal_job_detail();
			break;
		case 'couriers':
			courierbid_admin_portal_couriers();
			break;
		case 'customers':
			courierbid_admin_portal_customers();
			break;
		case 'bids':
			courierbid_admin_portal_bids();
			break;
		case 'disputes':
			courierbid_admin_portal_disputes();
			break;
		case 'payments':
			courierbid_admin_portal_payments();
			break;
		case 'settings':
			courierbid_admin_portal_settings();
			break;
		case 'figma-shell-audit':
		case 'figma-shell-reports':
		case 'figma-shell-analytics':
		case 'figma-shell-risk':
		case 'figma-shell-webhooks':
		case 'figma-shell-notifications':
		case 'figma-shell-seo':
		case 'figma-shell-refunds':
		case 'figma-shell-email':
		case 'figma-shell-fees':
		case 'figma-shell-bans':
		case 'figma-shell-payout-release':
			courierbid_admin_portal_figma_shell( $screen );
			break;
		default:
			courierbid_admin_portal_safe_fallback();
			break;
	}
}

function courierbid_admin_portal_figma_shell_data() {
	return array(
		'figma-shell-audit' => array( 'badge' => 'Read-only', 'title' => 'Audit log review', 'copy' => 'Audit activity is prepared for review without exposing raw IPs, private file paths, Stripe secrets, or internal notes.', 'items' => array( 'Sensitive actions are written to audit logs', 'Admin review tools are coming soon', 'Retention rules must be agreed before launch' ) ),
		'figma-shell-reports' => array( 'badge' => 'Coming soon', 'title' => 'Marketplace reports', 'copy' => 'Reports are prepared visually, but financial and operational totals must come from trusted server records.', 'items' => array( 'Dashboard aggregates are coming soon', 'CSV export is not available yet', 'Finance numbers must come from server-side tables' ) ),
		'figma-shell-analytics' => array( 'badge' => 'Coming soon', 'title' => 'Analytics overview', 'copy' => 'Analytics will show privacy-safe aggregate metrics once reporting endpoints are connected.', 'items' => array( 'Private customer/courier data stays hidden', 'No external analytics script added', 'No live location data shown' ) ),
		'figma-shell-risk' => array( 'badge' => 'Read-only', 'title' => 'Risk flags', 'copy' => 'Risk review is available as a locked surface until moderation rules and reason capture are built.', 'items' => array( 'User suspension is disabled', 'Manual state changes are disabled', 'Escalation workflow is coming soon' ) ),
		'figma-shell-webhooks' => array( 'badge' => 'Read-only', 'title' => 'Stripe webhook log', 'copy' => 'Webhook monitoring is represented without showing sensitive Stripe payload data.', 'items' => array( 'Webhook signatures are verified', 'Retry/replay hardening is still required', 'Raw payload display is disabled' ) ),
		'figma-shell-notifications' => array( 'badge' => 'Coming soon', 'title' => 'Admin notifications', 'copy' => 'Notification centre layout is ready, but email and push sending are not connected yet.', 'items' => array( 'Email provider is not configured', 'Notification preferences are coming soon', 'Background sending is disabled' ) ),
		'figma-shell-seo' => array( 'badge' => 'Read-only', 'title' => 'SEO manager', 'copy' => 'SEO metadata exists in the theme. Admin editing is intentionally unavailable for now.', 'items' => array( 'SEO editing is not available yet', 'Sitemap submission is not connected', 'No SEO plugin integration is assumed' ) ),
		'figma-shell-refunds' => array( 'badge' => 'Test mode only', 'title' => 'Refund manager', 'copy' => 'Prepared refunds can be processed only through the existing test-mode rules. Manual amount overrides remain disabled.', 'items' => array( 'Refund amount cannot be changed in the browser', 'Live Stripe mode is disabled', 'Payout stays blocked after refund' ) ),
		'figma-shell-email' => array( 'badge' => 'Coming soon', 'title' => 'Email templates', 'copy' => 'Template management is prepared visually, but no emails are sent or saved from this screen.', 'items' => array( 'Template saving is not available yet', 'Production email provider is not connected', 'Bulk email actions are disabled' ) ),
		'figma-shell-fees' => array( 'badge' => 'Locked', 'title' => 'Platform fee manager', 'copy' => 'Fee settings are locked until audited admin setting changes and reason capture are ready.', 'items' => array( 'Browser totals are never trusted', 'Server-side fee calculation is preserved', 'Setting changes require audit logs later' ) ),
		'figma-shell-bans' => array( 'badge' => 'Locked', 'title' => 'User bans', 'copy' => 'User suspension and destructive account actions are not available yet.', 'items' => array( 'Ban action is disabled', 'Account deletion is disabled', 'Support/admin reason flow is required first' ) ),
		'figma-shell-payout-release' => array( 'badge' => 'Payout locked', 'title' => 'Payout release confirmation', 'copy' => 'Payout release remains a locked review surface. Stripe Connect transfers are still disabled.', 'items' => array( 'Release attempts do not create transfers', 'Connect transfers are not implemented', 'Manual payout policy remains outside the app' ) ),
	);
}

function courierbid_admin_portal_figma_shell( $screen ) {
	$data = courierbid_admin_portal_figma_shell_data()[ $screen ] ?? null;
	if ( ! $data ) {
		return;
	}
	?>
	<section class="cb-portal-grid cb-portal-grid--two cb-figma-parity-shell">
		<article class="cb-paper cb-card-elevated cb-portal-card cb-admin-panel">
			<span class="cb-badge"><?php echo esc_html( $data['badge'] ); ?></span>
			<h2><?php echo esc_html( $data['title'] ); ?></h2>
			<p><?php echo esc_html( $data['copy'] ); ?></p>
			<?php courierbid_admin_portal_state( 'warning', 'Action locked', 'This screen does not enable payment capture, live refunds, payout release, transfers, user suspension, or private data access.' ); ?>
		</article>
		<article class="cb-paper cb-card-elevated cb-portal-card cb-admin-panel">
			<h2><?php echo esc_html( 'Launch guardrails' ); ?></h2>
			<ul class="cb-portal-list">
				<?php foreach ( $data['items'] as $item ) : ?>
					<li><?php echo esc_html( $item ); ?></li>
				<?php endforeach; ?>
			</ul>
			<button class="cb-button cb-portal-button cb-button-destructive cb-button-danger is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Admin action locked' ); ?></button>
		</article>
	</section>
	<?php
}

/**
 * Admin counts from available plugin tables and WP roles.
 *
 * @return array<string,int>
 */
function courierbid_admin_portal_counts() {
	$counts = array(
		'jobs'          => 0,
		'active_jobs'   => 0,
		'completed'     => 0,
		'bids'          => 0,
		'customers'     => 0,
		'couriers'      => 0,
		'verification'  => 0,
		'payments'      => 0,
		'disputes'      => 0,
	);

	if ( class_exists( 'CBM_Database' ) ) {
		$counts['jobs']         = CBM_Database::count_table_rows( 'cbm_jobs' );
		$counts['bids']         = CBM_Database::count_table_rows( 'cbm_bids' );
		$counts['verification'] = CBM_Database::count_table_rows( 'cbm_courier_documents' );
		$counts['payments']     = CBM_Database::count_table_rows( 'cbm_payments' );
		$counts['disputes']     = CBM_Database::count_table_rows( 'cbm_disputes' );
	}

	if ( class_exists( 'CBM_Helpers' ) ) {
		$counts['customers'] = CBM_Helpers::count_users_by_role( 'cbm_customer' );
		$counts['couriers']  = CBM_Helpers::count_users_by_role( 'cbm_courier' );
	}

	return $counts;
}

function courierbid_admin_portal_count_jobs_by_status( $statuses ) {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_jobs';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return 0;
	}

	$statuses = array_values( array_filter( array_map( 'sanitize_key', (array) $statuses ) ) );
	if ( empty( $statuses ) ) {
		return 0;
	}

	$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status IN ({$placeholders})", $statuses ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked and placeholders fixed.
}

function courierbid_admin_portal_dashboard() {
	$counts = courierbid_admin_portal_counts();
	$open_jobs = courierbid_admin_portal_count_jobs_by_status( array( 'open', 'bidding' ) );
	$accepted_jobs = courierbid_admin_portal_count_jobs_by_status( array( 'accepted', 'in_transit', 'delivered' ) );
	?>
	<section class="cb-admin-dashboard-hero cb-dashboard-card cb-portal-card min-w-0">
		<div class="min-w-0">
			<span class="cb-badge"><?php echo esc_html( 'Read-only admin overview' ); ?></span>
			<h2><?php echo esc_html( 'Monitor marketplace health safely.' ); ?></h2>
			<p><?php echo esc_html( 'Review jobs, bids, verification, payments, payouts, disputes, and audit readiness. Sensitive finance and moderation actions remain locked.' ); ?></p>
		</div>
		<span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Read-only' ); ?></span>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--kpis gap-4 md:gap-6">
		<?php
		courierbid_admin_portal_kpi( 'Open jobs', (string) $open_jobs, 'Jobs currently open for bidding.', 'admin/jobs' );
		courierbid_admin_portal_kpi( 'Bids', (string) $counts['bids'], 'Current bid records.', 'admin/bids' );
		courierbid_admin_portal_kpi( 'Courier verification', (string) $counts['verification'], 'Document rows awaiting review.', 'admin/couriers' );
		courierbid_admin_portal_kpi( 'Disputes', (string) $counts['disputes'], 'Dispute records requiring attention.', 'admin/disputes' );
		?>
	</section>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--two gap-5 md:gap-6">
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head gap-4"><div class="min-w-0"><h2><?php echo esc_html( 'Marketplace overview' ); ?></h2><p><?php echo esc_html( 'Live counts where supported, with sensitive finance and moderation actions left locked.' ); ?></p></div><span class="cb-status-pill cb-portal-status"><?php echo esc_html( 'Overview' ); ?></span></div>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Customers' ); ?></dt><dd><?php echo esc_html( (string) $counts['customers'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Couriers' ); ?></dt><dd><?php echo esc_html( (string) $counts['couriers'] ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Accepted or active jobs' ); ?></dt><dd><?php echo esc_html( (string) $accepted_jobs ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Payment rows' ); ?></dt><dd><?php echo esc_html( (string) $counts['payments'] ); ?></dd></div>
			</dl>
		</article>
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head gap-4"><div class="min-w-0"><h2><?php echo esc_html( 'Finance and risk gates' ); ?></h2><p><?php echo esc_html( 'Payment, refund, and payout controls stay locked until production setup is complete.' ); ?></p></div><span class="cb-status-pill cb-portal-status is-awaiting-payment"><?php echo esc_html( 'Locked' ); ?></span></div>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Payment capture' ); ?></dt><dd><?php echo esc_html( 'Locked until Stripe production setup is approved' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Payout release' ); ?></dt><dd><?php echo esc_html( 'Locked until proof, completion, dispute, and audit checks pass' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Refunds' ); ?></dt><dd><?php echo esc_html( 'Test-mode only where prepared records allow it' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Dispute resolution' ); ?></dt><dd><?php echo esc_html( 'Available only through approved admin review flow' ); ?></dd></div>
			</dl>
		</article>
	</section>
	<?php courierbid_customer_portal_live_panel( 'Admin summary', '/courierbid/v1/admin/summary', 'Operational counts appear here when admin summary data is available.' ); ?>
	<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--two gap-5 md:gap-6">
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Marketplace monitoring areas' ); ?></h2><p><?php echo esc_html( 'These shortcuts open monitoring screens only. They do not change marketplace state.' ); ?></p></div></div>
			<div class="cb-admin-action-grid cb-admin-action-grid--compact gap-3 md:gap-4">
				<?php
				courierbid_admin_portal_action( 'Jobs overview', 'admin/jobs', 'Read jobs and live job count panels.' );
				courierbid_admin_portal_action( 'Bids monitoring', 'admin/bids', 'Read per-job bid visibility only.' );
				courierbid_admin_portal_action( 'Payments overview', 'admin/payments', 'Review payment and payout status safely.' );
				courierbid_admin_portal_action( 'Settings', 'admin/settings', 'Read marketplace safety requirements.' );
				?>
			</div>
		</article>
		<article class="cb-card-elevated cb-dashboard-card cb-portal-card min-w-0">
			<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Audit log readiness' ); ?></h2><p><?php echo esc_html( 'Sensitive actions are written to audit logs. Admin review tooling is coming soon.' ); ?></p></div><span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Coming soon' ); ?></span></div>
			<?php courierbid_admin_portal_state( 'warning', 'Audit review coming soon', 'Add permission-checked audit review before showing live audit rows. Private operational metadata must stay protected.' ); ?>
		</article>
	</section>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-admin-panel min-w-0">
		<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Locked admin actions' ); ?></h2><p><?php echo esc_html( 'Risky operations stay visibly locked until production controls are complete.' ); ?></p></div><span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Actions locked' ); ?></span></div>
		<div class="cb-admin-disabled-actions gap-3">
			<?php
			courierbid_admin_portal_disabled_action( 'Payment locked' );
			courierbid_admin_portal_disabled_action( 'Payout locked' );
			courierbid_admin_portal_disabled_action( 'Refund locked' );
			courierbid_admin_portal_disabled_action( 'Verification locked' );
			courierbid_admin_portal_disabled_action( 'Dispute action locked' );
			courierbid_admin_portal_disabled_action( 'User suspension locked' );
			?>
		</div>
	</section>
	<?php
}

function courierbid_admin_portal_jobs() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-admin-marketplace-overview min-w-0">
		<div class="cb-portal-section-head gap-4">
			<div class="min-w-0">
				<span class="cb-badge"><?php echo esc_html( 'Marketplace overview' ); ?></span>
				<h2><?php echo esc_html( 'Read-only jobs overview' ); ?></h2>
				<p><?php echo esc_html( 'Review job records and status at a glance. Editing, cancellation, payments, refunds, payouts, disputes, and bid actions remain locked.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Read-only' ); ?></span>
		</div>
		<div class="cb-portal-filterbar gap-3 md:gap-4">
			<label><?php echo esc_html( 'Search jobs' ); ?><input type="search" name="admin_job_search" placeholder="<?php echo esc_attr( 'Search job ID, route, customer, courier' ); ?>" /></label>
			<div class="cb-tabs cb-portal-tabs gap-2 overflow-x-auto" aria-label="<?php echo esc_attr( 'Admin job filters' ); ?>">
				<button class="is-active" type="button"><?php echo esc_html( 'All' ); ?></button>
				<button type="button"><?php echo esc_html( 'Open' ); ?></button>
				<button type="button"><?php echo esc_html( 'Accepted' ); ?></button>
				<button type="button"><?php echo esc_html( 'Completed' ); ?></button>
				<button type="button"><?php echo esc_html( 'Disputed' ); ?></button>
			</div>
		</div>
		<?php courierbid_customer_portal_live_panel( 'Admin job list', '/courierbid/v1/jobs?per_page=12', 'Job rows appear here when admin data is available. Write actions stay locked.', 'No jobs found', 'No marketplace jobs are available yet.' ); ?>
		<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example admin marketplace layout preview' ); ?>">
			<div class="cb-portal-section-head">
				<div>
					<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
					<h3><?php echo esc_html( 'Read-only marketplace row preview' ); ?></h3>
					<p><?php echo esc_html( 'These rows and cards show admin overview layout only. They are not live jobs, payments, payouts, disputes, or verification records.' ); ?></p>
				</div>
			</div>
		</div>
		<?php courierbid_admin_portal_marketplace_cards( courierbid_admin_portal_job_rows() ); ?>
		<?php courierbid_admin_portal_table( array( 'Preview', 'Customer', 'Courier', 'Status', 'Bids', 'Read-only action' ), courierbid_admin_portal_job_rows() ); ?>
		<div class="cb-admin-disabled-actions gap-3">
			<?php
			courierbid_admin_portal_disabled_action( 'Edit job locked' );
			courierbid_admin_portal_disabled_action( 'Cancel job locked' );
			courierbid_admin_portal_disabled_action( 'Delete job locked' );
			courierbid_admin_portal_disabled_action( 'Payment locked' );
			courierbid_admin_portal_disabled_action( 'Payout locked' );
			courierbid_admin_portal_disabled_action( 'Resolve dispute locked' );
			?>
		</div>
	</section>
	<?php
}

function courierbid_admin_portal_job_detail() {
	?>
	<section class="cb-portal-grid cb-portal-grid--detail gap-5 md:gap-6">
		<article class="cb-paper cb-card-elevated cb-portal-card min-w-0">
			<?php courierbid_admin_portal_status( 'BIDDING' ); ?>
			<h2><?php echo esc_html( 'London SW1 -> Manchester M1' ); ?></h2>
			<p><?php echo esc_html( 'Customer job detail with linked bids, accepted courier snapshot, and payment status.' ); ?></p>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Customer' ); ?></dt><dd><?php echo esc_html( 'Sarah Mitchell / #102' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Assigned courier' ); ?></dt><dd><?php echo esc_html( 'Not assigned' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Bids' ); ?></dt><dd><?php echo esc_html( '3 pending' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Budget' ); ?></dt><dd><?php echo esc_html( 'GBP 80-120' ); ?></dd></div>
			</dl>
			<div class="cb-portal-button-row gap-3 max-sm:grid max-sm:grid-cols-1">
				<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_customer_portal_url( 'customer/jobs/JOB-2891' ) ); ?>"><?php echo esc_html( 'Customer view' ); ?></a>
				<a class="cb-button cb-portal-button max-sm:w-full" href="<?php echo esc_url( courierbid_courier_portal_url( 'courier/jobs/JOB-2891' ) ); ?>"><?php echo esc_html( 'Courier view' ); ?></a>
			</div>
		</article>
		<article class="cb-paper cb-card-elevated cb-portal-card min-w-0">
			<h2><?php echo esc_html( 'Linked bids' ); ?></h2>
			<?php courierbid_admin_portal_table( array( 'Bid', 'Courier', 'Amount', 'Status' ), array(
				array( 'BID-481', 'Mark T.', 'GBP 82', 'Pending' ),
				array( 'BID-482', 'Sarah L.', 'GBP 95', 'Pending' ),
				array( 'BID-483', 'James P.', 'GBP 110', 'Pending' ),
			), false ); ?>
		</article>
	</section>
	<section class="cb-paper cb-card-elevated cb-portal-card min-w-0">
		<h2><?php echo esc_html( 'Admin notes' ); ?></h2>
		<p class="cb-alert cb-form-status cb-form-status--warning"><?php echo esc_html( 'Admin notes are not available yet. Notes will require permissions, a reason, and audit logging before launch.' ); ?></p>
	</section>
	<?php
}

function courierbid_admin_portal_couriers() {
	$couriers = courierbid_admin_portal_courier_summaries();
	$pending_documents = courierbid_admin_portal_count_documents_by_status( 'pending' );
	$pending_profiles = count(
		array_filter(
			$couriers,
			function ( $courier ) {
				return 'pending' === $courier['status'];
			}
		)
	);
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-admin-couriers-page min-w-0">
		<div class="cb-portal-section-head gap-4">
			<div class="min-w-0">
				<span class="cb-badge"><?php echo esc_html( 'Read-only preview' ); ?></span>
				<h2><?php echo esc_html( 'Courier management' ); ?></h2>
				<p><?php echo esc_html( 'Review courier labels, profile readiness, document counts, and verification status. Approval, suspension, document access, payout setup, and payment actions remain locked.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'Actions locked' ); ?></span>
		</div>
		<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--kpis gap-4 md:gap-6" aria-label="<?php echo esc_attr( 'Courier management summary' ); ?>">
			<?php
			courierbid_admin_portal_kpi( 'Courier accounts', (string) count( $couriers ), 'Courier users in the marketplace.', 'admin/couriers' );
			courierbid_admin_portal_kpi( 'Pending profiles', (string) $pending_profiles, 'Profiles waiting for review.', 'admin/couriers' );
			courierbid_admin_portal_kpi( 'Pending documents', (string) $pending_documents, 'Documents waiting for review.', 'admin/couriers' );
			courierbid_admin_portal_kpi( 'Payout setup', 'Locked', 'Stripe Connect actions are disabled.', 'admin/payments' );
			?>
		</section>
		<?php if ( empty( $couriers ) ) : ?>
			<?php courierbid_admin_portal_state( 'warning', 'No courier accounts found', 'No live courier users are available. Keep approval, document access, and payout actions disabled.' ); ?>
		<?php else : ?>
			<div class="cb-admin-courier-grid gap-5 md:gap-6" aria-label="<?php echo esc_attr( 'Read-only courier cards' ); ?>">
				<?php foreach ( $couriers as $courier ) : ?>
					<?php courierbid_admin_portal_courier_card( $courier ); ?>
				<?php endforeach; ?>
			</div>
			<?php courierbid_admin_portal_table( array( 'Courier', 'Verification', 'Documents', 'Jobs', 'Bids', 'Read-only action' ), courierbid_admin_portal_courier_table_rows( $couriers ) ); ?>
		<?php endif; ?>
	</section>
	<section class="cb-portal-grid cb-portal-grid--two cb-admin-verification-layout gap-5 md:gap-6">
		<article class="cb-paper cb-card-elevated cb-portal-card cb-admin-panel min-w-0">
			<div class="cb-portal-section-head gap-4">
				<div class="min-w-0">
					<span class="cb-badge"><?php echo esc_html( 'Verification queue' ); ?></span>
					<h2><?php echo esc_html( 'Pending verification review' ); ?></h2>
					<p><?php echo esc_html( 'Read-only queue surface. Document contents and private file references are not shown.' ); ?></p>
				</div>
				<span class="cb-status-pill cb-portal-status is-pending-review"><?php echo esc_html( 'Review locked' ); ?></span>
			</div>
			<?php if ( $pending_documents > 0 || $pending_profiles > 0 ) : ?>
				<div class="cb-admin-verification-list gap-3 md:gap-4">
					<?php foreach ( $couriers as $courier ) : ?>
						<?php if ( 'pending' === $courier['status'] || $courier['pending_documents'] > 0 ) : ?>
							<?php courierbid_admin_portal_verification_item( $courier, false ); ?>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<?php courierbid_admin_portal_state( 'warning', 'No live verification queue items', 'No pending courier documents are available. The example layout below is not live verification data.' ); ?>
			<?php endif; ?>
			<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example verification queue layout preview' ); ?>">
				<div class="cb-portal-section-head">
					<div>
						<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
						<h3><?php echo esc_html( 'Verification queue preview' ); ?></h3>
						<p><?php echo esc_html( 'This example shows the future queue layout only. It is not a real courier, document, Stripe account, payout, or audit record.' ); ?></p>
					</div>
				</div>
			</div>
			<div class="cb-admin-verification-list gap-3 md:gap-4">
				<?php courierbid_admin_portal_verification_item( courierbid_admin_portal_example_courier(), true ); ?>
			</div>
		</article>
		<article class="cb-paper cb-card-elevated cb-portal-card cb-admin-courier-profile-panel min-w-0">
			<div class="cb-portal-section-head gap-4">
				<div class="min-w-0">
					<span class="cb-badge"><?php echo esc_html( 'Profile preview' ); ?></span>
					<h2><?php echo esc_html( 'Read-only courier profile panel' ); ?></h2>
					<p><?php echo esc_html( 'Shows only safe operational fields. No emails, phone numbers, private document URLs, Stripe account IDs, or admin notes are exposed.' ); ?></p>
				</div>
				<span class="cb-status-pill cb-portal-status"><?php echo esc_html( 'Safe fields' ); ?></span>
			</div>
			<?php courierbid_admin_portal_profile_preview( ! empty( $couriers ) ? $couriers[0] : courierbid_admin_portal_example_courier() ); ?>
			<div class="cb-admin-disabled-actions gap-3">
				<?php
				courierbid_admin_portal_disabled_action( 'Approve locked' );
				courierbid_admin_portal_disabled_action( 'Reject locked' );
				courierbid_admin_portal_disabled_action( 'Suspend locked' );
				courierbid_admin_portal_disabled_action( 'Document review locked' );
				?>
			</div>
		</article>
	</section>
	<?php
}

function courierbid_admin_portal_customers() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card min-w-0">
		<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Customers' ); ?></h2><p><?php echo esc_html( 'Customer records are shown as a safe overview. Detailed admin customer management is coming soon.' ); ?></p></div></div>
		<?php courierbid_admin_portal_table( array( 'Customer', 'Jobs', 'Spend', 'Account', 'Action' ), array(
			array( 'Sarah Mitchell / #102', '8 jobs', 'GBP 420', 'Active', 'View jobs' ),
			array( 'Mitchell Homeware / #118', '14 jobs', 'GBP 1,240', 'Active', 'View jobs' ),
			array( 'North Retail / #131', '3 jobs', 'GBP 260', 'Active', 'View jobs' ),
		) ); ?>
		<?php courierbid_admin_portal_state( 'warning', 'Customer management coming soon', 'Detailed profile actions need permission-checked admin tooling before launch.' ); ?>
	</section>
	<?php
}

function courierbid_admin_portal_bids() {
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card min-w-0">
		<div class="cb-portal-section-head"><div><h2><?php echo esc_html( 'Bids' ); ?></h2><p><?php echo esc_html( 'Review bid activity safely. A full admin bid feed will be connected later.' ); ?></p></div></div>
		<?php courierbid_admin_portal_table( array( 'Bid', 'Job', 'Courier', 'Amount', 'Payout', 'Status' ), array(
			array( 'BID-481', 'JOB-2891', 'Mark T.', 'GBP 82', 'GBP 72.16', 'Pending' ),
			array( 'BID-446', 'JOB-2876', 'Sarah L.', 'GBP 110', 'GBP 96.80', 'Accepted' ),
			array( 'BID-421', 'JOB-2869', 'James P.', 'GBP 35', 'GBP 30.80', 'Rejected' ),
		) ); ?>
		<?php courierbid_customer_portal_live_panel( 'Job bids', '/courierbid/v1/jobs/2891/bids', 'Bid rows appear when data is available for the selected job. Global bid monitoring is coming soon.' ); ?>
	</section>
	<?php
}

function courierbid_admin_portal_disputes() {
	$counts = courierbid_admin_portal_finance_counts();
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-admin-disputes-page min-w-0">
		<div class="cb-portal-section-head gap-4">
			<div class="min-w-0">
				<span class="cb-badge"><?php echo esc_html( 'Read-only disputes' ); ?></span>
				<h2><?php echo esc_html( 'Refunds and disputes overview' ); ?></h2>
				<p><?php echo esc_html( 'Dispute, refund, evidence, payout, and contact actions are disabled. This screen shows safe counts, empty states, and labelled layout previews only.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'No writes' ); ?></span>
		</div>
		<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--kpis gap-4 md:gap-6" aria-label="<?php echo esc_attr( 'Refund and dispute summary' ); ?>">
			<?php
			courierbid_admin_portal_kpi( 'Open disputes', (string) $counts['disputes_open'], 'Open/under review rows in cbm_disputes.', 'admin/disputes' );
			courierbid_admin_portal_kpi( 'Refund rows', (string) $counts['refunds'], 'Payments with refund_status only.', 'admin/payments' );
			courierbid_admin_portal_kpi( 'Proof rows', (string) $counts['proofs'], 'Private proof references; files hidden.', 'admin/disputes' );
			courierbid_admin_portal_kpi( 'Audit rows', (string) $counts['audit_logs'], 'Admin review coming soon.', 'admin/settings' );
			?>
		</section>
		<?php if ( 0 === (int) $counts['disputes'] ) : ?>
			<?php courierbid_admin_portal_state( 'warning', 'No live disputes found', 'No dispute rows are available. Dispute resolution, evidence handling, refunds, and payout release remain disabled.' ); ?>
		<?php endif; ?>
		<?php courierbid_customer_portal_live_panel( 'Live disputes', '/courierbid/v1/admin/disputes', 'Dispute outcomes prepare state. Prepared refunds can be processed in Stripe test mode only; payout release, evidence actions, and destructive actions remain disabled.', 'No live disputes', 'Open disputes will appear here without private evidence file paths.', array( 'data-cb-live-actions' => 'dispute-resolution', 'data-cb-loaded-text' => 'Dispute rows loaded.' ) ); ?>
		<?php courierbid_customer_portal_live_panel( 'Completion approval queue', '/courierbid/v1/jobs?status=delivered&per_page=25', 'Admins may approve completion only when backend payment, delivery proof, and dispute gates allow it. Payout remains disabled.', 'No delivered jobs awaiting approval', 'Delivered jobs awaiting completion approval will appear here.', array( 'data-cb-live-actions' => 'admin-completion-review', 'data-cb-loaded-text' => 'Completion approval rows loaded.' ) ); ?>
		<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example disputes and refunds layout preview' ); ?>">
			<div class="cb-portal-section-head">
				<div>
					<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
					<h3><?php echo esc_html( 'Refund and dispute queue preview' ); ?></h3>
					<p><?php echo esc_html( 'These examples are not real disputes, refunds, proof files, Stripe records, or audit entries.' ); ?></p>
				</div>
			</div>
		</div>
		<div class="cb-admin-finance-grid">
			<?php foreach ( courierbid_admin_portal_example_disputes() as $item ) : ?>
				<?php courierbid_admin_portal_dispute_card( $item ); ?>
			<?php endforeach; ?>
		</div>
		<?php courierbid_admin_portal_table( array( 'Preview', 'Job', 'Parties', 'Refund/dispute', 'Proof', 'Read-only action' ), courierbid_admin_portal_dispute_table_rows() ); ?>
		<div class="cb-admin-disabled-actions">
			<?php
			courierbid_admin_portal_disabled_action( 'Live refunds locked' );
			courierbid_admin_portal_disabled_action( 'Dispute resolution locked' );
			courierbid_admin_portal_disabled_action( 'Evidence handling locked' );
			courierbid_admin_portal_disabled_action( 'Payout remains blocked while dispute is active' );
			?>
		</div>
	</section>
	<?php
}

function courierbid_admin_portal_payments() {
	$counts = courierbid_admin_portal_finance_counts();
	?>
	<section class="cb-paper cb-card-elevated cb-portal-card cb-admin-finance-page">
		<div class="cb-portal-section-head">
			<div>
				<span class="cb-badge"><?php echo esc_html( 'Read-only finance' ); ?></span>
				<h2><?php echo esc_html( 'Payments, payouts, and refunds' ); ?></h2>
				<p><?php echo esc_html( 'Only server-provided counts and labelled previews are shown. Capture, checkout, refunds, payout release, Stripe Connect actions, and manual overrides remain disabled.' ); ?></p>
			</div>
			<span class="cb-status-pill cb-portal-status is-action-required"><?php echo esc_html( 'No finance writes' ); ?></span>
		</div>
		<section class="cb-dashboard-grid cb-portal-grid cb-portal-grid--kpis" aria-label="<?php echo esc_attr( 'Finance summary' ); ?>">
			<?php
			courierbid_admin_portal_kpi( 'Payment rows', (string) $counts['payments'], 'Rows in cbm_payments.', 'admin/payments' );
			courierbid_admin_portal_kpi( 'Payout rows', (string) $counts['payouts'], 'Rows in cbm_payouts.', 'admin/payments' );
			courierbid_admin_portal_kpi( 'Refund markers', (string) $counts['refunds'], 'Rows with refund_status only.', 'admin/payments' );
			courierbid_admin_portal_kpi( 'Dispute blockers', (string) $counts['disputes_open'], 'Open disputes block payout flow.', 'admin/disputes' );
			?>
		</section>
		<?php courierbid_customer_portal_live_panel( 'Live finance counts', '/courierbid/v1/admin/summary', 'Read-only table counts only. No Stripe secrets, payment intent secrets, transfer IDs, or payout actions are exposed.', 'No live finance counts found', 'The finance summary endpoint did not return counts.' ); ?>
		<?php courierbid_customer_portal_live_panel( 'Live payout readiness review', '/courierbid/v1/admin/payout-readiness', 'Read-only readiness rows show payment, proof, completion, dispute, and Stripe Connect gates. Release remains disabled.', 'No payout readiness rows', 'Delivered/completed jobs with accepted bids will appear here for finance review.', array( 'data-cb-live-actions' => 'payout-review', 'data-cb-loaded-text' => 'Payout readiness rows loaded.' ) ); ?>
		<?php if ( 0 === (int) $counts['payments'] ) : ?>
			<?php courierbid_admin_portal_state( 'warning', 'No live payment rows found', 'No payment records are available. The example cards below are read-only layout previews, not real Stripe or customer payment records.' ); ?>
		<?php endif; ?>
		<div class="cb-example-preview" aria-label="<?php echo esc_attr( 'Example payments and payouts layout preview' ); ?>">
			<div class="cb-portal-section-head">
				<div>
					<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
					<h3><?php echo esc_html( 'Finance card preview' ); ?></h3>
					<p><?php echo esc_html( 'These examples are not real payments, payouts, refunds, disputes, Stripe objects, or customer records.' ); ?></p>
				</div>
			</div>
		</div>
		<div class="cb-admin-finance-grid">
			<?php foreach ( courierbid_admin_portal_example_payments() as $item ) : ?>
				<?php courierbid_admin_portal_payment_card( $item ); ?>
			<?php endforeach; ?>
			<?php foreach ( courierbid_admin_portal_example_payouts() as $item ) : ?>
				<?php courierbid_admin_portal_payout_card( $item ); ?>
			<?php endforeach; ?>
		</div>
		<?php courierbid_admin_portal_table( array( 'Preview', 'Job', 'Customer/Courier', 'Amount', 'Status', 'Read-only action' ), courierbid_admin_portal_finance_table_rows() ); ?>
		<section class="cb-portal-grid cb-portal-grid--two cb-admin-finance-detail-grid">
			<article class="cb-paper cb-card-elevated cb-portal-card cb-admin-panel">
				<h3><?php echo esc_html( 'Payment detail preview' ); ?></h3>
				<dl class="cb-portal-description-list">
					<div><dt><?php echo esc_html( 'Stripe status' ); ?></dt><dd><?php echo esc_html( 'Placeholder until safe read endpoint exists' ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Totals' ); ?></dt><dd><?php echo esc_html( 'Display only server-provided values' ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Client secrets' ); ?></dt><dd><?php echo esc_html( 'Never shown in admin UI' ); ?></dd></div>
				</dl>
			</article>
			<article class="cb-paper cb-card-elevated cb-portal-card cb-admin-panel">
				<h3><?php echo esc_html( 'Payout readiness preview' ); ?></h3>
				<dl class="cb-portal-description-list">
					<div><dt><?php echo esc_html( 'Proof requirement' ); ?></dt><dd><?php echo esc_html( 'Private proof required before completion' ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Dispute block' ); ?></dt><dd><?php echo esc_html( 'Payout remains blocked while dispute is active' ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Stripe Connect' ); ?></dt><dd><?php echo esc_html( 'Readiness check required' ); ?></dd></div>
				</dl>
			</article>
		</section>
		<div class="cb-admin-disabled-actions">
			<?php
			courierbid_admin_portal_disabled_action( 'Payment locked' );
			courierbid_admin_portal_disabled_action( 'Checkout locked' );
			courierbid_admin_portal_disabled_action( 'Refund locked' );
			courierbid_admin_portal_disabled_action( 'Payout locked' );
			courierbid_admin_portal_disabled_action( 'Payout blocked while dispute is active' );
			courierbid_admin_portal_disabled_action( 'Payout setup locked' );
			courierbid_admin_portal_disabled_action( 'Manual payout override locked' );
			?>
		</div>
	</section>
	<?php
}

function courierbid_admin_portal_settings() {
	?>
	<section class="cb-portal-grid cb-portal-grid--two">
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Marketplace settings' ); ?></h2>
			<dl class="cb-portal-description-list">
				<div><dt><?php echo esc_html( 'Commission' ); ?></dt><dd><?php echo esc_html( '12% default' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Dispute window' ); ?></dt><dd><?php echo esc_html( '4 hours default' ); ?></dd></div>
				<div><dt><?php echo esc_html( 'Stripe' ); ?></dt><dd><?php echo esc_html( 'Placeholder status' ); ?></dd></div>
			</dl>
		</article>
		<article class="cb-paper cb-card-elevated cb-portal-card">
			<h2><?php echo esc_html( 'Security requirements' ); ?></h2>
			<?php courierbid_admin_portal_timeline( array( 'Admin-only capability checks', 'Reason fields for sensitive changes', 'Secure tokens for browser-submitted writes', 'Audit logs for verification, dispute, payment, payout, and setting changes' ) ); ?>
		</article>
	</section>
	<?php
}

function courierbid_admin_portal_safe_fallback() {
	?>
	<section class="cb-alert cb-state cb-state--warning">
		<span class="cb-alert cb-state__icon" aria-hidden="true">!</span>
		<h2><?php echo esc_html( 'Admin route not available' ); ?></h2>
		<p><?php echo esc_html( 'This admin URL is reserved, but no screen is implemented for it yet.' ); ?></p>
		<a class="cb-button cb-portal-button cb-button-contained cb-portal-button--primary" href="<?php echo esc_url( courierbid_admin_portal_url( 'admin-dashboard' ) ); ?>"><?php echo esc_html( 'Back to dashboard' ); ?></a>
	</section>
	<?php
}

function courierbid_admin_portal_kpi( $label, $value, $meta, $url ) {
	?>
	<a class="cb-paper cb-card-elevated cb-portal-card cb-portal-kpi cb-admin-kpi" href="<?php echo esc_url( courierbid_admin_portal_url( $url ) ); ?>">
		<span><?php echo esc_html( $label ); ?></span>
		<strong><?php echo esc_html( $value ); ?></strong>
		<p><?php echo esc_html( $meta ); ?></p>
	</a>
	<?php
}

function courierbid_admin_portal_action( $label, $url, $description ) {
	?>
	<a class="cb-portal-action cb-admin-action" href="<?php echo esc_url( courierbid_admin_portal_url( $url ) ); ?>">
		<strong><?php echo esc_html( $label ); ?></strong>
		<span><?php echo esc_html( $description ); ?></span>
	</a>
	<?php
}

function courierbid_admin_portal_disabled_action( $label ) {
	$class = preg_match( '/delete|cancel|suspend|refund|resolve|reject/i', $label ) ? 'cb-button-destructive cb-button-danger' : 'cb-button-warning';
	?>
	<button class="cb-button cb-portal-button <?php echo esc_attr( $class ); ?> is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( $label ); ?></button>
	<?php
}

function courierbid_admin_portal_courier_summaries() {
	$users = get_users(
		array(
			'role'    => 'cbm_courier',
			'orderby' => 'display_name',
			'order'   => 'ASC',
		)
	);

	$couriers = array();
	foreach ( $users as $user ) {
		$profile = class_exists( 'CBM_Couriers' ) ? CBM_Couriers::get_profile( (int) $user->ID ) : null;
		$status  = $profile && ! empty( $profile->verification_status ) ? sanitize_key( $profile->verification_status ) : 'not_started';
		$couriers[] = array(
			'id'                  => (int) $user->ID,
			'label'               => sanitize_text_field( $user->display_name ? $user->display_name : 'Courier #' . (int) $user->ID ),
			'status'              => $status,
			'status_label'        => courierbid_admin_portal_verification_label( $status ),
			'documents'           => courierbid_admin_portal_count_courier_documents( (int) $user->ID ),
			'pending_documents'   => courierbid_admin_portal_count_courier_documents( (int) $user->ID, 'pending' ),
			'vehicle'             => courierbid_admin_portal_courier_vehicle_label( (int) $user->ID ),
			'bids'                => courierbid_admin_portal_count_courier_bids( (int) $user->ID ),
			'jobs_completed'      => $profile && isset( $profile->jobs_completed ) ? (int) $profile->jobs_completed : 0,
			'rating'              => $profile && null !== $profile->avg_rating ? number_format_i18n( (float) $profile->avg_rating, 1 ) : 'New',
			'payout_readiness'    => $profile && ! empty( $profile->stripe_payouts_enabled ) ? 'Payouts enabled' : 'Payout setup pending',
			'stripe_onboarding'   => $profile && ! empty( $profile->stripe_onboarding_complete ) ? 'Onboarding complete' : 'Stripe Connect pending',
			'service_radius'      => $profile && ! empty( $profile->service_radius_km ) ? absint( $profile->service_radius_km ) . ' km radius' : 'Area not set',
			'submitted'           => courierbid_admin_portal_courier_document_submitted_at( (int) $user->ID ),
			'profile_created'     => $profile && ! empty( $profile->created_at ) ? $profile->created_at : '',
			'is_example'          => false,
		);
	}

	return $couriers;
}

function courierbid_admin_portal_verification_label( $status ) {
	$labels = array(
		'not_started' => 'Not started',
		'pending'     => 'Pending review',
		'approved'    => 'Approved',
		'rejected'    => 'Rejected',
		'suspended'   => 'Suspended',
	);

	return $labels[ $status ] ?? 'Not started';
}

function courierbid_admin_portal_count_courier_documents( $courier_id, $status = '' ) {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_courier_documents';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return 0;
	}

	if ( '' !== $status ) {
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE courier_id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
				absint( $courier_id ),
				sanitize_key( $status )
			)
		);
	}

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE courier_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
			absint( $courier_id )
		)
	);
}

function courierbid_admin_portal_count_documents_by_status( $status ) {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_courier_documents';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return 0;
	}

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
			sanitize_key( $status )
		)
	);
}

function courierbid_admin_portal_count_courier_bids( $courier_id ) {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_bids';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return 0;
	}

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE courier_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
			absint( $courier_id )
		)
	);
}

function courierbid_admin_portal_courier_vehicle_label( $courier_id ) {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_vehicles';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return 'Vehicle/service not connected';
	}

	$vehicle_type = (string) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT vehicle_type FROM {$table} WHERE courier_id = %d ORDER BY updated_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
			absint( $courier_id )
		)
	);

	return '' !== $vehicle_type ? sanitize_text_field( $vehicle_type ) : 'Vehicle/service not connected';
}

function courierbid_admin_portal_courier_document_submitted_at( $courier_id ) {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_courier_documents';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return '';
	}

	$submitted = (string) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT created_at FROM {$table} WHERE courier_id = %d ORDER BY created_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked.
			absint( $courier_id )
		)
	);

	return $submitted;
}

function courierbid_admin_portal_courier_table_rows( $couriers ) {
	$rows = array();
	foreach ( $couriers as $courier ) {
		$rows[] = array(
			$courier['label'],
			$courier['status_label'],
			$courier['documents'] . ' document rows',
			$courier['jobs_completed'] . ' completed',
			$courier['bids'] . ' bids',
			'Profile preview only',
		);
	}
	return $rows;
}

function courierbid_admin_portal_courier_card( $courier ) {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card cb-admin-courier-card <?php echo ! empty( $courier['is_example'] ) ? 'is-example' : ''; ?>">
		<div class="cb-portal-section-head">
			<div>
				<span class="cb-badge"><?php echo esc_html( ! empty( $courier['is_example'] ) ? 'Example layout' : 'Courier account' ); ?></span>
				<h3><?php echo esc_html( $courier['label'] ); ?></h3>
			</div>
			<?php courierbid_admin_portal_status( $courier['status_label'] ); ?>
		</div>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Vehicle/service' ); ?></dt><dd><?php echo esc_html( $courier['vehicle'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Documents' ); ?></dt><dd><?php echo esc_html( $courier['documents'] . ' total / ' . $courier['pending_documents'] . ' pending' ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Rating' ); ?></dt><dd><?php echo esc_html( $courier['rating'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Jobs/bids' ); ?></dt><dd><?php echo esc_html( $courier['jobs_completed'] . ' completed / ' . $courier['bids'] . ' bids' ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Payout readiness' ); ?></dt><dd><?php echo esc_html( $courier['payout_readiness'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Area' ); ?></dt><dd><?php echo esc_html( $courier['service_radius'] ); ?></dd></div>
		</dl>
		<div class="cb-portal-button-row">
			<button class="cb-button cb-portal-button cb-button-muted is-readonly" type="button" disabled aria-disabled="true"><?php echo esc_html( 'View details' ); ?></button>
			<button class="cb-button cb-portal-button cb-button-destructive cb-button-danger is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Admin actions locked' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_admin_portal_verification_item( $courier, $example = false ) {
	?>
	<article class="cb-admin-verification-item <?php echo $example ? 'is-example' : ''; ?>">
		<div>
			<span class="cb-badge"><?php echo esc_html( $example ? 'Example layout' : 'Read-only queue item' ); ?></span>
			<h3><?php echo esc_html( $courier['label'] ); ?></h3>
			<p><?php echo esc_html( $example ? 'Example submitted date' : ( $courier['submitted'] ? 'Submitted ' . $courier['submitted'] : 'No submitted document date available' ) ); ?></p>
		</div>
		<?php courierbid_admin_portal_status( $courier['status_label'] ); ?>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Document status' ); ?></dt><dd><?php echo esc_html( $courier['documents'] . ' rows, ' . $courier['pending_documents'] . ' pending' ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Identity check' ); ?></dt><dd><?php echo esc_html( $example ? 'Placeholder' : 'Pending secure file access' ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Vehicle/insurance' ); ?></dt><dd><?php echo esc_html( $courier['vehicle'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Risk badge' ); ?></dt><dd><?php echo esc_html( $courier['pending_documents'] > 0 || 'pending' === $courier['status'] ? 'Review required' : 'No pending queue item' ); ?></dd></div>
		</dl>
		<div class="cb-admin-disabled-actions">
			<?php
			courierbid_admin_portal_disabled_action( 'Approve locked' );
			courierbid_admin_portal_disabled_action( 'Reject locked' );
			courierbid_admin_portal_disabled_action( 'Suspend locked' );
			courierbid_admin_portal_disabled_action( 'Document review locked' );
			?>
		</div>
	</article>
	<?php
}

function courierbid_admin_portal_profile_preview( $courier ) {
	?>
	<dl class="cb-portal-description-list">
		<div><dt><?php echo esc_html( 'Courier label' ); ?></dt><dd><?php echo esc_html( $courier['label'] ); ?></dd></div>
		<div><dt><?php echo esc_html( 'Verification' ); ?></dt><dd><?php echo esc_html( $courier['status_label'] ); ?></dd></div>
		<div><dt><?php echo esc_html( 'Stripe onboarding' ); ?></dt><dd><?php echo esc_html( $courier['stripe_onboarding'] ); ?></dd></div>
		<div><dt><?php echo esc_html( 'Payout readiness' ); ?></dt><dd><?php echo esc_html( $courier['payout_readiness'] ); ?></dd></div>
		<div><dt><?php echo esc_html( 'Document access' ); ?></dt><dd><?php echo esc_html( 'Private references hidden' ); ?></dd></div>
		<div><dt><?php echo esc_html( 'Audit preview' ); ?></dt><dd><?php echo esc_html( 'Admin review coming soon' ); ?></dd></div>
	</dl>
	<?php courierbid_admin_portal_state( 'warning', 'Read-only profile preview', 'Courier status changes, document review, Stripe payout setup, and suspension controls are intentionally disabled.' ); ?>
	<?php
}

function courierbid_admin_portal_example_courier() {
	return array(
		'id'                => 0,
		'label'             => 'Example courier',
		'status'            => 'pending',
		'status_label'      => 'Pending review',
		'documents'         => 3,
		'pending_documents' => 3,
		'vehicle'           => 'Small van / same-day',
		'bids'              => 0,
		'jobs_completed'    => 0,
		'rating'            => 'New',
		'payout_readiness'  => 'Payout setup pending',
		'stripe_onboarding' => 'Stripe Connect pending',
		'service_radius'    => 'Example region',
		'submitted'         => '',
		'profile_created'   => '',
		'is_example'        => true,
	);
}

function courierbid_admin_portal_finance_counts() {
	return array(
		'payments'      => courierbid_admin_portal_count_table_rows_safe( 'cbm_payments' ),
		'payouts'       => courierbid_admin_portal_count_table_rows_safe( 'cbm_payouts' ),
		'disputes'      => courierbid_admin_portal_count_table_rows_safe( 'cbm_disputes' ),
		'proofs'        => courierbid_admin_portal_count_table_rows_safe( 'cbm_proofs' ),
		'audit_logs'    => courierbid_admin_portal_count_table_rows_safe( 'cbm_audit_logs' ),
		'refunds'       => courierbid_admin_portal_count_payments_with_refund_status(),
		'disputes_open' => courierbid_admin_portal_count_disputes_by_statuses( array( 'open', 'awaiting_evidence', 'under_review', 'escalated' ) ),
	);
}

function courierbid_admin_portal_count_table_rows_safe( $table_suffix ) {
	if ( ! class_exists( 'CBM_Database' ) ) {
		return 0;
	}

	return (int) CBM_Database::count_table_rows( sanitize_key( $table_suffix ) );
}

function courierbid_admin_portal_count_payments_with_refund_status() {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_payments';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return 0;
	}

	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE refund_status IS NOT NULL AND refund_status <> ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked, no dynamic values.
}

function courierbid_admin_portal_count_disputes_by_statuses( $statuses ) {
	global $wpdb;

	$table = $wpdb->prefix . 'cbm_disputes';
	if ( ! class_exists( 'CBM_Database' ) || ! CBM_Database::table_exists( $table ) ) {
		return 0;
	}

	$statuses = array_values( array_filter( array_map( 'sanitize_key', (array) $statuses ) ) );
	if ( empty( $statuses ) ) {
		return 0;
	}

	$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status IN ({$placeholders})", $statuses ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table checked and placeholders fixed.
}

function courierbid_admin_portal_example_payments() {
	return array(
		array(
			'type'         => 'Payment preview',
			'id'           => 'Example payment',
			'job'          => 'Example job',
			'customer'     => 'Customer safe label',
			'courier'      => 'Courier safe label',
			'amount'       => 'Server-provided amount only',
			'fee'          => 'Server-provided fee only',
			'status'       => 'Authorised',
			'stripe'       => 'Stripe status pending',
			'proof'        => 'Proof pending',
			'dispute'      => 'No live dispute flag',
			'action_label' => 'Capture disabled',
		),
		array(
			'type'         => 'Refund preview',
			'id'           => 'Example refund',
			'job'          => 'Example job',
			'customer'     => 'Customer safe label',
			'courier'      => 'Courier safe label',
			'amount'       => 'Server-provided amount only',
			'fee'          => 'Refund fee review pending',
			'status'       => 'Reviewing',
			'stripe'       => 'Refund processing disabled',
			'proof'        => 'Evidence pending secure access',
			'dispute'      => 'Refund review queued',
			'action_label' => 'Refund action locked',
		),
	);
}

function courierbid_admin_portal_example_payouts() {
	return array(
		array(
			'id'           => 'Example payout',
			'job'          => 'Example completed job',
			'courier'      => 'Courier safe label',
			'amount'       => 'Server-provided payout only',
			'status'       => 'Not ready',
			'proof'        => 'Proof required',
			'completion'   => 'Completion approval pending',
			'dispute'      => 'Payout blocked if dispute opens',
			'stripe'       => 'Stripe Connect readiness required',
			'action_label' => 'Payout release locked',
		),
		array(
			'id'           => 'Example blocked payout',
			'job'          => 'Example disputed job',
			'courier'      => 'Courier safe label',
			'amount'       => 'Server-provided payout only',
			'status'       => 'Blocked',
			'proof'        => 'Private proof reference hidden',
			'completion'   => 'Completion blocked',
			'dispute'      => 'Active dispute',
			'stripe'       => 'Manual override locked',
			'action_label' => 'Payout blocked',
		),
	);
}

function courierbid_admin_portal_example_disputes() {
	return array(
		array(
			'id'           => 'Example dispute',
			'job'          => 'Example job',
			'customer'     => 'Customer safe label',
			'courier'      => 'Courier safe label',
			'status'       => 'Open',
			'refund'       => 'Refund requested',
			'proof'        => 'Evidence handling pending secure file access',
			'reason'       => 'Reason summary required',
			'audit'        => 'Admin review coming soon',
			'action_label' => 'Dispute resolution locked',
		),
		array(
			'id'           => 'Example evidence review',
			'job'          => 'Example delivered job',
			'customer'     => 'Customer safe label',
			'courier'      => 'Courier safe label',
			'status'       => 'Under review',
			'refund'       => 'Reviewing',
			'proof'        => 'Private proof reference hidden',
			'reason'       => 'Evidence summary required',
			'audit'        => 'Resolution notes required later',
			'action_label' => 'Evidence upload disabled',
		),
	);
}

function courierbid_admin_portal_payment_card( $item ) {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card cb-admin-finance-card is-example">
		<div class="cb-portal-section-head">
			<div>
				<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
				<h3><?php echo esc_html( $item['id'] ); ?></h3>
			</div>
			<?php courierbid_admin_portal_status( $item['status'] ); ?>
		</div>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Job' ); ?></dt><dd><?php echo esc_html( $item['job'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Customer' ); ?></dt><dd><?php echo esc_html( $item['customer'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Courier' ); ?></dt><dd><?php echo esc_html( $item['courier'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Amount' ); ?></dt><dd><?php echo esc_html( $item['amount'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Platform fee' ); ?></dt><dd><?php echo esc_html( $item['fee'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Stripe status' ); ?></dt><dd><?php echo esc_html( $item['stripe'] ); ?></dd></div>
		</dl>
		<div class="cb-portal-button-row">
			<button class="cb-button cb-portal-button cb-button-warning is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( $item['action_label'] ); ?></button>
			<button class="cb-button cb-portal-button cb-button-muted is-readonly" type="button" disabled aria-disabled="true"><?php echo esc_html( 'View payment details' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_admin_portal_payout_card( $item ) {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card cb-admin-finance-card is-example">
		<div class="cb-portal-section-head">
			<div>
				<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
				<h3><?php echo esc_html( $item['id'] ); ?></h3>
			</div>
			<?php courierbid_admin_portal_status( $item['status'] ); ?>
		</div>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Job' ); ?></dt><dd><?php echo esc_html( $item['job'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Courier' ); ?></dt><dd><?php echo esc_html( $item['courier'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Payout' ); ?></dt><dd><?php echo esc_html( $item['amount'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Proof' ); ?></dt><dd><?php echo esc_html( $item['proof'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Completion' ); ?></dt><dd><?php echo esc_html( $item['completion'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Dispute block' ); ?></dt><dd><?php echo esc_html( $item['dispute'] ); ?></dd></div>
		</dl>
		<div class="cb-portal-button-row">
			<button class="cb-button cb-portal-button cb-button-warning is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( $item['action_label'] ); ?></button>
			<button class="cb-button cb-portal-button cb-button-warning is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Payout setup locked' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_admin_portal_dispute_card( $item ) {
	?>
	<article class="cb-card-elevated cb-dashboard-card cb-portal-card cb-admin-finance-card is-example">
		<div class="cb-portal-section-head">
			<div>
				<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
				<h3><?php echo esc_html( $item['id'] ); ?></h3>
			</div>
			<?php courierbid_admin_portal_status( $item['status'] ); ?>
		</div>
		<dl class="cb-portal-description-list">
			<div><dt><?php echo esc_html( 'Job' ); ?></dt><dd><?php echo esc_html( $item['job'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Customer' ); ?></dt><dd><?php echo esc_html( $item['customer'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Courier' ); ?></dt><dd><?php echo esc_html( $item['courier'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Refund status' ); ?></dt><dd><?php echo esc_html( $item['refund'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Proof/evidence' ); ?></dt><dd><?php echo esc_html( $item['proof'] ); ?></dd></div>
			<div><dt><?php echo esc_html( 'Audit' ); ?></dt><dd><?php echo esc_html( $item['audit'] ); ?></dd></div>
		</dl>
		<div class="cb-portal-button-row">
			<button class="cb-button cb-portal-button cb-button-destructive cb-button-danger is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( $item['action_label'] ); ?></button>
			<button class="cb-button cb-portal-button cb-button-warning is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Payout locked' ); ?></button>
		</div>
	</article>
	<?php
}

function courierbid_admin_portal_finance_table_rows() {
	return array(
		array( 'Example payment', 'Example job', 'Customer/Courier safe labels', 'Server-provided amount only', 'Authorised', 'Capture locked' ),
		array( 'Example payout', 'Example completed job', 'Courier safe label', 'Server-provided payout only', 'Not ready', 'Payout locked' ),
		array( 'Example refund', 'Example disputed job', 'Customer safe label', 'Server-provided refund only', 'Reviewing', 'Refund locked' ),
	);
}

function courierbid_admin_portal_dispute_table_rows() {
	return array(
		array( 'Example dispute', 'Example job', 'Customer/Courier safe labels', 'Open', 'Evidence hidden', 'Resolve locked' ),
		array( 'Example refund review', 'Example job', 'Customer safe label', 'Reviewing', 'Secure access pending', 'Refund locked' ),
	);
}

function courierbid_admin_portal_table( $headers, $rows, $wrap = true ) {
	if ( $wrap ) {
		echo '<div class="cb-portal-table-wrap">';
	}
	?>
	<table class="cb-portal-table cb-admin-table">
		<thead><tr><?php foreach ( $headers as $header ) : ?><th scope="col"><?php echo esc_html( $header ); ?></th><?php endforeach; ?></tr></thead>
		<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<?php foreach ( $row as $index => $cell ) : ?>
						<?php if ( count( $row ) - 1 === $index && in_array( (string) $cell, array( 'View', 'View jobs', 'Profile', 'Review' ), true ) ) : ?>
							<td><a class="cb-button cb-portal-button" href="<?php echo esc_url( courierbid_admin_portal_url( 'admin/jobs/JOB-2891' ) ); ?>"><?php echo esc_html( (string) $cell ); ?></a></td>
						<?php elseif ( count( $row ) - 2 === $index && courierbid_admin_portal_is_status( (string) $cell ) ) : ?>
							<td><?php courierbid_admin_portal_status( (string) $cell ); ?></td>
						<?php else : ?>
							<td><?php echo esc_html( (string) $cell ); ?></td>
						<?php endif; ?>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	if ( $wrap ) {
		echo '</div>';
	}
}

function courierbid_admin_portal_job_rows() {
	return array(
		array( 'Example open job', 'Customer safe label', 'Unassigned', 'Bidding', 'Preview count', 'View details' ),
		array( 'Example payment-pending job', 'Business safe label', 'Courier assigned', 'Awaiting payment', 'Preview count', 'View details' ),
		array( 'Example in-transit job', 'Retail safe label', 'Courier assigned', 'In transit', 'Preview count', 'View details' ),
		array( 'Example completed job', 'Customer safe label', 'Courier assigned', 'Completed', 'Preview count', 'View details' ),
	);
}

function courierbid_admin_portal_marketplace_cards( $rows ) {
	?>
	<div class="cb-comparison-grid cb-admin-marketplace-grid">
		<?php foreach ( $rows as $row ) : ?>
			<article class="cb-job-card cb-dashboard-card cb-portal-card is-example">
				<div class="cb-portal-section-head">
					<div>
						<span class="cb-badge"><?php echo esc_html( 'Example layout' ); ?></span>
						<h3><?php echo esc_html( $row[0] ); ?></h3>
					</div>
					<?php courierbid_admin_portal_status( (string) $row[3] ); ?>
				</div>
				<div class="cb-route-card" aria-label="<?php echo esc_attr( 'Example marketplace route summary' ); ?>">
					<span><?php echo esc_html( 'Pickup area' ); ?></span>
					<strong aria-hidden="true"><?php echo esc_html( '->' ); ?></strong>
					<span><?php echo esc_html( 'Delivery area' ); ?></span>
				</div>
				<dl class="cb-portal-description-list">
					<div><dt><?php echo esc_html( 'Customer' ); ?></dt><dd><?php echo esc_html( $row[1] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Courier assignment' ); ?></dt><dd><?php echo esc_html( $row[2] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Bids' ); ?></dt><dd><?php echo esc_html( $row[4] ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Payment' ); ?></dt><dd><?php echo esc_html( 'Review only' ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Dispute flag' ); ?></dt><dd><?php echo esc_html( 'No live flag shown' ); ?></dd></div>
					<div><dt><?php echo esc_html( 'Created' ); ?></dt><dd><?php echo esc_html( 'Example date' ); ?></dd></div>
				</dl>
				<div class="cb-portal-button-row">
					<button class="cb-button cb-portal-button cb-button-muted is-readonly" type="button" disabled aria-disabled="true"><?php echo esc_html( 'View details' ); ?></button>
					<button class="cb-button cb-portal-button cb-button-destructive cb-button-danger is-locked" type="button" disabled aria-disabled="true"><?php echo esc_html( 'Admin actions locked' ); ?></button>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
}

function courierbid_admin_portal_is_status( $value ) {
	return in_array( strtoupper( $value ), array( 'BIDDING', 'OPEN', 'AWAITING PAYMENT', 'IN TRANSIT', 'COMPLETED', 'DISPUTED', 'PENDING', 'PENDING REVIEW', 'NOT STARTED', 'APPROVED', 'ACTION REQUIRED', 'ACCEPTED', 'REJECTED', 'SUSPENDED', 'RESOLVED', 'PREVIEW ONLY', 'UNPAID', 'AUTHORISED', 'AUTHORIZED', 'PAID', 'FAILED', 'REFUNDED', 'REQUESTED', 'REVIEWING', 'PROCESSED', 'NOT READY', 'PENDING PROOF', 'PENDING APPROVAL', 'READY', 'BLOCKED', 'UNDER REVIEW', 'AWAITING EVIDENCE', 'ESCALATED', 'CLOSED' ), true );
}

function courierbid_admin_portal_status( $status ) {
	$class = 'is-' . sanitize_html_class( strtolower( str_replace( ' ', '-', $status ) ) );
	?>
	<span class="cb-portal-status <?php echo esc_attr( $class ); ?>"><?php echo esc_html( strtoupper( $status ) ); ?></span>
	<?php
}

function courierbid_admin_portal_timeline( $items ) {
	?>
	<ol class="cb-portal-timeline">
		<?php foreach ( $items as $item ) : ?>
			<li><?php echo esc_html( $item ); ?></li>
		<?php endforeach; ?>
	</ol>
	<?php
}

function courierbid_admin_portal_state( $tone, $title, $message ) {
	$icon = 'success' === $tone ? 'OK' : '!';
	?>
	<div class="cb-alert cb-state cb-state--<?php echo esc_attr( $tone ); ?> cb-portal-inline-state" role="status" aria-live="polite">
		<span class="cb-alert cb-state__icon" aria-hidden="true"><?php echo esc_html( $icon ); ?></span>
		<h3><?php echo esc_html( $title ); ?></h3>
		<p><?php echo esc_html( $message ); ?></p>
	</div>
	<?php
}
