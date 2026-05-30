<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page placeholder.
 *
 * @since 0.1.0
 */
?>
<div class="wrap">
	<h1><?php echo esc_html( 'CourierBid Settings' ); ?></h1>
	<p><?php echo esc_html( 'Settings UI will be implemented in a later phase.' ); ?></p>

	<h2 class="title"><?php echo esc_html( 'Foundation status' ); ?></h2>
	<ul>
		<li><?php echo esc_html( 'Custom roles and capabilities are registered on activation.' ); ?></li>
		<li><?php echo esc_html( 'Database tables are created via dbDelta on activation.' ); ?></li>
		<li><?php echo esc_html( 'REST endpoints exist for health and basic user/admin summaries.' ); ?></li>
		<li><?php echo esc_html( 'Stripe production logic is not enabled in this phase.' ); ?></li>
	</ul>

	<form method="post" action="">
		<p>
			<label for="cbm_placeholder_setting"><?php echo esc_html( 'Commission rate (coming soon)' ); ?></label>
		</p>
		<input type="text" id="cbm_placeholder_setting" name="cbm_placeholder_setting" disabled value="—" style="max-width: 420px;" />
		<p class="description"><?php echo esc_html( 'This field is intentionally disabled in Phase 1.' ); ?></p>
	</form>
</div>

