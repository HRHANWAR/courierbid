<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Placeholder shortcodes for CourierBid.
 *
 * @since 0.1.0
 */
class CBM_Shortcodes {
	/**
	 * Register shortcodes.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public static function register() {
		add_shortcode( 'courierbid_customer_dashboard', array( __CLASS__, 'customer_dashboard' ) );
		add_shortcode( 'courierbid_courier_dashboard', array( __CLASS__, 'courier_dashboard' ) );
		add_shortcode( 'courierbid_post_job', array( __CLASS__, 'post_job_form' ) );
		add_shortcode( 'courierbid_available_jobs', array( __CLASS__, 'available_jobs' ) );
		add_shortcode( 'courierbid_tracking', array( __CLASS__, 'placeholder' ) );
	}

	/**
	 * Generic placeholder output.
	 *
	 * @since 0.1.0
	 *
	 * @return string
	 */
	public static function placeholder() {
		ob_start();
		?>
		<div class="cbm-shortcode-placeholder" role="note" aria-label="<?php echo esc_attr( 'Coming soon' ); ?>">
			<strong><?php echo esc_html( 'Coming soon' ); ?></strong>
			<span><?php echo esc_html( 'This feature will be available in a future phase.' ); ?></span>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Customer dashboard placeholder.
	 *
	 * @return string
	 */
	public static function customer_dashboard() {
		return self::portal_placeholder( 'Customer dashboard', 'Customer job list and bid comparison will appear here as the portal evolves.' );
	}

	/**
	 * Courier dashboard placeholder.
	 *
	 * @return string
	 */
	public static function courier_dashboard() {
		return self::portal_placeholder( 'Courier dashboard', 'Courier earnings, active jobs, and onboarding status will appear here.' );
	}

	/**
	 * Available jobs placeholder.
	 *
	 * @return string
	 */
	public static function available_jobs() {
		return self::portal_placeholder( 'Available jobs', 'Approved couriers will browse open jobs here once the theme portal is built.' );
	}

	/**
	 * Minimal job post form wired to REST.
	 *
	 * @return string
	 */
	public static function post_job_form() {
		if ( ! is_user_logged_in() ) {
			return self::portal_placeholder( 'Post a job', 'Please log in as a customer to post a delivery job.' );
		}

		wp_enqueue_script( 'wp-api-fetch' );
		wp_add_inline_script(
			'wp-api-fetch',
			'window.cbmPostJobConfig = ' . wp_json_encode(
				array(
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'route' => '/courierbid/v1/jobs',
				)
			) . ';',
			'before'
		);
		wp_add_inline_script(
			'wp-api-fetch',
			"document.addEventListener('submit',function(e){var f=e.target;if(!f.classList.contains('cbm-post-job-form'))return;e.preventDefault();var status=f.querySelector('.cbm-form-status');var button=f.querySelector('[data-cbm-submit]');var setStatus=function(text,tone){status.textContent=text;status.className='cbm-form-status cb-form-status cb-form-status--'+tone;};setStatus('Submitting your delivery job...','warning');if(button){button.disabled=true;button.setAttribute('aria-busy','true');}wp.apiFetch.use(wp.apiFetch.createNonceMiddleware(window.cbmPostJobConfig.nonce));wp.apiFetch({path:window.cbmPostJobConfig.route,method:'POST',data:{submit:true,job_type:f.job_type.value,pickup_address:f.pickup_address.value,delivery_address:f.delivery_address.value,item_type:f.item_type.value,item_description:f.item_description.value,budget_min:f.budget_min.value,budget_max:f.budget_max.value,bidding_duration_minutes:f.bidding_duration_minutes.value}}).then(function(r){setStatus('Job created. ID: '+r.job_id,'success');f.reset();}).catch(function(err){setStatus((err&&err.message)?err.message:'Could not create job.','error');}).finally(function(){if(button){button.disabled=false;button.removeAttribute('aria-busy');}});});"
		);

		ob_start();
		?>
		<form class="cbm-post-job-form cb-portal-card cb-portal-form" data-cbm-shortcode="post-job" aria-describedby="cbm-post-job-status">
			<h2><?php echo esc_html( 'Post a delivery job' ); ?></h2>
			<p class="cb-portal-note"><?php echo esc_html( 'This shortcode uses the existing /courierbid/v1/jobs endpoint and exposes loading, success, and error states.' ); ?></p>
			<div class="cb-portal-form-row">
				<label><?php echo esc_html( 'Job type' ); ?>
					<select name="job_type">
						<option value="parcel"><?php echo esc_html( 'Parcel' ); ?></option>
						<option value="pallet"><?php echo esc_html( 'Pallet' ); ?></option>
						<option value="freight"><?php echo esc_html( 'Freight' ); ?></option>
						<option value="same_day"><?php echo esc_html( 'Same-day' ); ?></option>
						<option value="multi_drop"><?php echo esc_html( 'Multi-drop' ); ?></option>
					</select>
				</label>
				<label><?php echo esc_html( 'Bidding window' ); ?>
					<select name="bidding_duration_minutes">
						<option value="15">15 <?php echo esc_html( 'minutes' ); ?></option>
						<option value="30" selected>30 <?php echo esc_html( 'minutes' ); ?></option>
						<option value="45">45 <?php echo esc_html( 'minutes' ); ?></option>
						<option value="60">60 <?php echo esc_html( 'minutes' ); ?></option>
					</select>
				</label>
			</div>
			<div class="cb-portal-form-row">
				<label><?php echo esc_html( 'Pickup address' ); ?>
					<input type="text" name="pickup_address" required />
				</label>
				<label><?php echo esc_html( 'Delivery address' ); ?>
					<input type="text" name="delivery_address" required />
				</label>
			</div>
			<label><?php echo esc_html( 'Item type' ); ?>
					<input type="text" name="item_type" value="parcel" />
			</label>
			<label><?php echo esc_html( 'Item description' ); ?>
				<textarea name="item_description" required></textarea>
			</label>
			<div class="cb-portal-form-row">
				<label><?php echo esc_html( 'Budget min' ); ?>
					<input type="number" step="0.01" min="0" name="budget_min" />
				</label>
				<label><?php echo esc_html( 'Budget max' ); ?>
					<input type="number" step="0.01" min="0" name="budget_max" />
				</label>
			</div>
			<button class="cb-portal-button cb-portal-button--primary" type="submit" data-cbm-submit><?php echo esc_html( 'Post job' ); ?></button>
			<p id="cbm-post-job-status" class="cbm-form-status cb-form-status cb-form-status--warning" role="status" aria-live="polite"><?php echo esc_html( 'Ready to submit. Totals and fees are still calculated server-side.' ); ?></p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Shared portal placeholder.
	 *
	 * @param string $title Title.
	 * @param string $message Message.
	 * @return string
	 */
	private static function portal_placeholder( $title, $message ) {
		ob_start();
		?>
		<div class="cbm-shortcode-placeholder" role="note">
			<strong><?php echo esc_html( $title ); ?></strong>
			<span><?php echo esc_html( $message ); ?></span>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}

