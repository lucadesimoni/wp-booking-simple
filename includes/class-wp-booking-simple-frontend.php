<?php
/**
 * Frontend class for booking form
 *
 * @package WP_Booking_Simple
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Frontend Class
 */
class WP_Booking_Simple_Frontend {

	/**
	 * Mark of a required field. Screen readers get it from the input itself.
	 */
	const REQUIRED = '<span class="wpbs-required" aria-hidden="true">*</span>';


	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'init', array( $this, 'register_compat_shortcode' ), 20 );

		foreach ( self::get_shortcodes() as $shortcode => $method ) {
			// Guarded: an error while rendering never breaks the page.
			add_shortcode(
				$shortcode,
				function ( $atts = array() ) use ( $shortcode, $method ) {
					return WP_Booking_Simple_Helpers::safe_render( '[' . $shortcode . ']', array( $this, $method ), array( $atts ) );
				}
			);
		}
	}

	/**
	 * Register `[wpbs]` unless WP Booking System (or anything else) owns it.
	 */
	public function register_compat_shortcode() {
		if ( shortcode_exists( 'wpbs' ) ) {
			return;
		}
		add_shortcode(
			'wpbs',
			function ( $atts = array() ) {
				return WP_Booking_Simple_Helpers::safe_render( '[wpbs]', array( $this, 'render_wpbs_compat' ), array( $atts ) );
			}
		);
	}

	/**
	 * Map every supported shortcode tag to its renderer.
	 *
	 * The `_luca` tags are what the plugin registered before it was renamed to
	 * WP Booking Simple. They stay registered as aliases so pages that already
	 * embed them - including the "Book Now" and "Manage Booking" pages created
	 * by earlier versions - keep rendering instead of printing the raw tag.
	 *
	 * @return array Shortcode tag => method name.
	 */
	public static function get_shortcodes() {
		return array(
			'wp_booking_form_simple'     => 'render_booking_form',
			'wp_booking_manage_simple'   => 'render_booking_manage',
			'wp_booking_calendar_simple' => 'render_booking_calendar',
			// Legacy aliases (pre-rename).
			'wp_booking_form_luca'       => 'render_booking_form',
			'wp_booking_manage_luca'     => 'render_booking_manage',
			'wp_booking_calendar_luca'   => 'render_booking_calendar',
		);
	}

	/**
	 * Register assets, and enqueue them only on pages that need them.
	 *
	 * Registering up front means the inline calendar scripts always have the
	 * localized data available, while conditional enqueuing keeps the rest of
	 * the site lean and fast.
	 */
	public function enqueue_scripts() {
		// Third-party libraries bundled with the plugin. The handles are
		// prefixed: other plugins commonly register "fullcalendar" or
		// "flatpickr" with a different major version, and WordPress keeps
		// whichever registers first, which would break one of the two.
		// Third-party libraries bundled with the plugin (no external CDN, so the
		// date picker and calendar work even behind a strict CSP or offline).
		wp_register_script( 'wpbs-flatpickr', WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/vendor/flatpickr/flatpickr.min.js', array(), '4.6.13', true );
		wp_register_script( 'wpbs-fullcalendar', WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/vendor/fullcalendar/index.global.min.js', array(), '6.1.10', true );
		wp_register_script( 'wpbs-qrcode', WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/vendor/qrcode/qrcode.js', array(), WP_BOOKING_SIMPLE_VERSION, true );

		// Plugin assets. The stylesheets are registered on init by
		// WP_Booking_Simple_Theme, so the block editor can load them too.
		wp_register_script(
			'wp-booking-simple-frontend',
			WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/js/frontend.js',
			array( 'jquery', 'wpbs-flatpickr', 'wpbs-fullcalendar' ),
			WP_BOOKING_SIMPLE_VERSION,
			true
		);

		wp_localize_script(
			'wp-booking-simple-frontend',
			'wpbsFrontend',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wp-booking-simple-frontend' ),
				'config'  => array(
					'locale'         => str_replace( '_', '-', determine_locale() ),
					'minNights'      => max( 1, absint( get_option( 'wpbsl_min_nights', 1 ) ) ),
					'maxNights'      => absint( get_option( 'wpbsl_max_nights', 0 ) ),
					'minAdvanceDays' => absint( get_option( 'wpbsl_min_advance_days', 0 ) ),
					'maxAdvanceDays' => absint( get_option( 'wpbsl_max_advance_days', 0 ) ),
				),
				'unavailableDates' => $this->get_unavailable_dates(),
				'stays'   => $this->get_stays(),
				'i18n'    => array(
					'checking'      => __( 'Checking availability...', 'wp-booking-simple' ),
					'available'     => __( 'Available', 'wp-booking-simple' ),
					'unavailable'   => __( 'Unavailable', 'wp-booking-simple' ),
					'tipAvailable'  => __( 'Available — click to select your dates', 'wp-booking-simple' ),
					'tipBooked'     => __( 'Already booked', 'wp-booking-simple' ),
					'tipArrival'    => __( 'Free from the afternoon: arrival possible', 'wp-booking-simple' ),
					'tipDeparture'  => __( 'Free until the morning: only departure possible', 'wp-booking-simple' ),
					'tipSoon'       => __( 'Too short notice to book online: please contact us', 'wp-booking-simple' ),
					'tipPast'       => __( 'This date has already passed', 'wp-booking-simple' ),
					'selectDates'   => __( 'Please select check-in and check-out dates', 'wp-booking-simple' ),
					'invalidDates'  => __( 'Check-out date must be after check-in date', 'wp-booking-simple' ),
					'calculating'   => __( 'Calculating price...', 'wp-booking-simple' ),
					'submitting'    => __( 'Submitting...', 'wp-booking-simple' ),
					'submittedNote' => __( 'A confirmation email with a link to manage your booking is on its way. If you don\'t see it shortly, please check your spam folder.', 'wp-booking-simple' ),
					'keepLink'      => __( 'Please keep this link: with it you can view or cancel your booking, and correct the number of guests from the day of arrival.', 'wp-booking-simple' ),
					'openBooking'   => __( 'Open my booking', 'wp-booking-simple' ),
					'bookAnother'   => __( 'Book another stay', 'wp-booking-simple' ),
					'payTitle'      => __( 'Pay now', 'wp-booking-simple' ),
					'payIntro'      => __( 'Scan the QR code with TWINT or your banking app to pay.', 'wp-booking-simple' ),
					'payWithTwint'  => __( 'Pay with TWINT', 'wp-booking-simple' ),
					'labelAmount'   => __( 'Amount:', 'wp-booking-simple' ),
					'labelName'     => __( 'Payable to:', 'wp-booking-simple' ),
					'labelBank'     => __( 'Bank:', 'wp-booking-simple' ),
					'labelIban'     => __( 'IBAN:', 'wp-booking-simple' ),
					'labelReference' => __( 'Reference:', 'wp-booking-simple' ),
					'confirmCancel' => __( 'Are you sure you want to cancel this booking?', 'wp-booking-simple' ),
					'cancelled'     => __( 'Cancelled', 'wp-booking-simple' ),
					'required'      => __( 'Please fill in this field.', 'wp-booking-simple' ),
					'requiredOwner' => __( 'Please choose at least one.', 'wp-booking-simple' ),
					'badEmail'      => __( 'Please enter a valid email address.', 'wp-booking-simple' ),
					'badNumber'     => __( 'Please check this number.', 'wp-booking-simple' ),
					/* translators: %s: names of the fields */
					'checkFields'   => __( 'Please check: %s', 'wp-booking-simple' ),
					'genericError'  => __( 'An error occurred. Please try again.', 'wp-booking-simple' ),
					'priceError'    => __( 'Unable to calculate price.', 'wp-booking-simple' ),
					'priceFailed'   => __( 'An error occurred while calculating the price.', 'wp-booking-simple' ),
					'jumpToMonth'   => __( 'Jump to month', 'wp-booking-simple' ),
					'cancelFailed'  => __( 'Failed to cancel booking.', 'wp-booking-simple' ),
				),
			)
		);

		if ( $this->should_enqueue_assets() ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Enqueue the (already registered) booking assets.
	 *
	 * Safe to call multiple times and at render time: WordPress de-dupes
	 * enqueues, and because the scripts are footer scripts this still works
	 * when called from inside a shortcode/block rendered by a page builder
	 * (Elementor, Divi, WPBakery, etc.) where the content is not in
	 * `post_content` and head-time detection cannot see it. This is what makes
	 * the form/calendar embeddable on any existing page.
	 */
	public function enqueue_assets() {
		wp_enqueue_style( 'wp-booking-simple-frontend' );
		wp_enqueue_script( 'wp-booking-simple-frontend' );
	}

	/**
	 * Decide whether the current request needs the booking assets.
	 *
	 * @return bool
	 */
	private function should_enqueue_assets() {
		// The booking calendar widget can appear in any sidebar.
		if ( is_active_widget( false, false, 'wp_booking_simple_widget', true ) ) {
			return true;
		}

		if ( is_singular() ) {
			$post = get_post();

			if ( $post instanceof WP_Post ) {
				// Includes the legacy `_luca` aliases, so pages embedding the
				// pre-rename tags still get the styles and scripts.
				foreach ( array_keys( self::get_shortcodes() ) as $shortcode ) {
					if ( has_shortcode( $post->post_content, $shortcode ) ) {
						return true;
					}
				}

				foreach ( WP_Booking_Simple_Block::get_block_names() as $block ) {
					if ( has_block( $block, $post ) ) {
						return true;
					}
				}
			}
		}

		/**
		 * Allow themes/plugins to force-load the booking assets (e.g. when the
		 * form is rendered outside of post content).
		 *
		 * @param bool $enqueue Whether to enqueue the assets.
		 */
		return (bool) apply_filters( 'wpbsl_enqueue_assets', false );
	}

	/**
	 * Render booking form shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_booking_form( $atts = array() ) {
		$this->enqueue_assets();

		// When TWINT/QR payment is configured, load the QR generator so the
		// post-booking confirmation can offer payment immediately at checkout.
		if ( (int) get_option( 'wpbsl_qr_enabled', 0 ) && WP_Booking_Simple_Helpers::is_valid_ch_iban( WP_Booking_Simple_Helpers::normalize_iban( get_option( 'wpbsl_qr_creditor_iban', '' ) ) ) ) {
			wp_enqueue_script( 'wpbs-qrcode' );
		}

		$atts = shortcode_atts(
			array(
				'title' => __( 'Book Your Stay', 'wp-booking-simple' ),
			),
			$atts,
			'wp_booking_form_simple'
		);

		$default_adults = max( 1, absint( get_option( 'wpbsl_default_adults', 2 ) ) );
		$child_groups   = WP_Booking_Simple_Helpers::child_groups();
		$has_groups     = array() !== WP_Booking_Simple_Helpers::configured_child_groups();
		$currency       = get_option( 'wpbsl_currency', 'CHF' );
		$owners         = WP_Booking_Simple_Helpers::parse_owners( get_option( 'wpbsl_owners', '' ) );

		// Which optional fields this site shows. The AJAX handler reads the same
		// map, so hiding a field here also stops it being required on submit.
		$fields         = WP_Booking_Simple_Helpers::form_fields();
		$show_last_name = $fields['last_name'];
		$show_phone     = $fields['phone'];
		$show_kids      = $fields['kids'];
		$show_owner     = $fields['owner'];
		$show_visitors  = $fields['visitors'];
		$show_notes     = $fields['notes'];

		$required      = WP_Booking_Simple_Helpers::required_fields();
		$price_min     = (float) get_option( 'wpbsl_price_min', 0 );

		ob_start();
		?>
		<div class="wpbs-booking-form-wrapper">
			<?php if ( ! self::is_off( $atts['title'] ) ) : ?>
			<h2 class="wpbs-form-title"><?php echo esc_html( $atts['title'] ); ?></h2>
			<?php endif; ?>
			<form id="wpbs-booking-form" class="wpbs-booking-form" novalidate>
				<div class="wpbs-hp" aria-hidden="true">
					<label for="wpbs-website"><?php esc_html_e( 'Leave this field empty', 'wp-booking-simple' ); ?></label>
					<input type="text" id="wpbs-website" name="wpbs_website" value="" tabindex="-1" autocomplete="off" />
				</div>
				<div class="wpbs-form-row wpbs-form-row-pair">
					<div class="wpbs-form-group">
						<label for="wpbs-check-in"><?php esc_html_e( 'Check-in', 'wp-booking-simple' ); ?><?php echo self::REQUIRED; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<input type="text" id="wpbs-check-in" name="check_in" class="wpbs-date-input" placeholder="<?php esc_attr_e( 'Select a date', 'wp-booking-simple' ); ?>" required readonly />
						<span class="wpbs-field-hint"><?php esc_html_e( 'From the afternoon', 'wp-booking-simple' ); ?></span>
					</div>
					<div class="wpbs-form-group">
						<label for="wpbs-check-out"><?php esc_html_e( 'Check-out', 'wp-booking-simple' ); ?><?php echo self::REQUIRED; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<input type="text" id="wpbs-check-out" name="check_out" class="wpbs-date-input" placeholder="<?php esc_attr_e( 'Select a date', 'wp-booking-simple' ); ?>" required readonly />
						<span class="wpbs-field-hint"><?php esc_html_e( 'Until the morning', 'wp-booking-simple' ); ?></span>
					</div>
				</div>

				<div class="wpbs-form-row wpbs-form-row-pair wpbs-guest-row">
					<div class="wpbs-form-group<?php echo $show_kids ? '' : ' wpbs-form-group-full'; ?>">
						<label for="wpbs-adults"><?php esc_html_e( 'Adults', 'wp-booking-simple' ); ?><?php echo self::REQUIRED; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<input type="number" id="wpbs-adults" name="adults" min="1" value="<?php echo esc_attr( $default_adults ); ?>" required />
						<?php if ( $show_kids && $has_groups ) : ?>
						<span class="wpbs-field-hint"><?php echo esc_html( $this->rate_hint( get_option( 'wpbsl_price_adult', 50 ), $currency ) ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $show_kids ) : ?>
						<?php foreach ( $child_groups as $group_key => $group ) : ?>
					<div class="wpbs-form-group">
						<label for="wpbs-children-<?php echo esc_attr( $group_key ); ?>"><?php echo esc_html( $group['label'] ); ?></label>
						<input type="number" id="wpbs-children-<?php echo esc_attr( $group_key ); ?>" class="wpbs-children" data-group="<?php echo esc_attr( $group_key ); ?>" name="children[<?php echo esc_attr( $group_key ); ?>]" min="0" value="<?php echo esc_attr( $group['default'] ); ?>" />
							<?php if ( $has_groups ) : ?>
						<span class="wpbs-field-hint"><?php echo esc_html( $this->rate_hint( $group['price'], $currency ) ); ?></span>
							<?php endif; ?>
					</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>

				<div class="wpbs-form-row">
					<div class="wpbs-form-group<?php echo $show_last_name ? '' : ' wpbs-form-group-full'; ?>">
						<label for="wpbs-first-name"><?php esc_html_e( 'First Name', 'wp-booking-simple' ); ?><?php echo self::REQUIRED; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<input type="text" id="wpbs-first-name" name="first_name" autocomplete="given-name" required />
					</div>
					<?php if ( $show_last_name ) : ?>
					<div class="wpbs-form-group">
						<label for="wpbs-last-name"><?php esc_html_e( 'Last Name', 'wp-booking-simple' ); ?><?php echo $required['last_name'] ? self::REQUIRED : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<input type="text" id="wpbs-last-name" name="last_name" autocomplete="family-name" <?php echo $required['last_name'] ? 'required' : ''; ?> />
					</div>
					<?php endif; ?>
				</div>

				<div class="wpbs-form-row">
					<div class="wpbs-form-group<?php echo $show_phone ? '' : ' wpbs-form-group-full'; ?>">
						<label for="wpbs-email"><?php esc_html_e( 'Email', 'wp-booking-simple' ); ?><?php echo self::REQUIRED; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<input type="email" id="wpbs-email" name="email" autocomplete="email" required />
					</div>
					<?php if ( $show_phone ) : ?>
					<div class="wpbs-form-group">
						<label for="wpbs-phone"><?php esc_html_e( 'Phone', 'wp-booking-simple' ); ?><?php echo $required['phone'] ? self::REQUIRED : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<input type="tel" id="wpbs-phone" name="phone" autocomplete="tel" <?php echo $required['phone'] ? 'required' : ''; ?> />
					</div>
					<?php endif; ?>
				</div>

				<?php if ( $show_owner ) : ?>
				<div class="wpbs-form-row">
					<fieldset class="wpbs-form-group wpbs-form-group-full wpbs-checkbox-group"<?php echo $required['owner'] ? ' data-required="1"' : ''; ?>>
						<legend><?php esc_html_e( 'Owner', 'wp-booking-simple' ); ?><?php echo $required['owner'] ? self::REQUIRED : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></legend>
						<?php foreach ( $owners as $owner_index => $owner_name ) : ?>
							<label class="wpbs-checkbox" for="wpbs-owner-<?php echo esc_attr( $owner_index ); ?>">
								<input type="checkbox" id="wpbs-owner-<?php echo esc_attr( $owner_index ); ?>" name="owner[]" value="<?php echo esc_attr( $owner_name ); ?>" />
								<span><?php echo esc_html( $owner_name ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				</div>
				<?php endif; ?>

				<?php if ( $show_visitors ) : ?>
				<div class="wpbs-form-row">
					<div class="wpbs-form-group wpbs-form-group-full">
						<label for="wpbs-visitors-welcome"><?php esc_html_e( 'Visitors welcome?', 'wp-booking-simple' ); ?><?php echo $required['visitors'] ? self::REQUIRED : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<select id="wpbs-visitors-welcome" name="visitors_welcome" <?php echo $required['visitors'] ? 'required' : ''; ?>>
							<?php if ( $required['visitors'] ) : ?>
							<option value=""><?php esc_html_e( 'Please choose', 'wp-booking-simple' ); ?></option>
							<?php endif; ?>
							<option value="0"><?php esc_html_e( 'No', 'wp-booking-simple' ); ?></option>
							<option value="1"><?php esc_html_e( 'Yes', 'wp-booking-simple' ); ?></option>
						</select>
					</div>
				</div>
				<?php endif; ?>

				<?php if ( $show_notes ) : ?>
				<div class="wpbs-form-row">
					<div class="wpbs-form-group wpbs-form-group-full">
						<label for="wpbs-notes"><?php esc_html_e( 'Notes', 'wp-booking-simple' ); ?><?php echo $required['notes'] ? self::REQUIRED : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></label>
						<textarea id="wpbs-notes" name="notes" rows="4" <?php echo $required['notes'] ? 'required' : ''; ?>></textarea>
					</div>
				</div>
				<?php endif; ?>

				<div class="wpbs-price-summary" id="wpbs-price-summary" style="display: none;">
					<div class="wpbs-price-row">
						<span class="wpbs-price-label"><?php esc_html_e( 'Total Price:', 'wp-booking-simple' ); ?></span>
						<span class="wpbs-price-value" id="wpbs-total-price"></span>
					</div>
					<?php if ( $price_min > 0 ) : ?>
					<span class="wpbs-field-hint"><?php echo esc_html( sprintf( /* translators: %s: price with currency */ __( 'At least %s per night', 'wp-booking-simple' ), number_format_i18n( $price_min, 2 ) . ' ' . $currency ) ); ?></span>
					<?php endif; ?>
				</div>

				<p class="wpbs-required-note"><?php echo self::REQUIRED; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?> <?php esc_html_e( 'Required field', 'wp-booking-simple' ); ?></p>

				<div class="wpbs-form-messages" id="wpbs-form-messages" role="alert"></div>

				<button type="submit" class="wpbs-submit-button">
					<?php esc_html_e( 'Book Now', 'wp-booking-simple' ); ?>
				</button>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * "Free" or "20.00 CHF per night" under a guest field.
	 *
	 * @param float  $price    Price per person and night.
	 * @param string $currency Currency.
	 * @return string
	 */
	private function rate_hint( $price, $currency ) {
		if ( (float) $price <= 0 ) {
			return __( 'Free', 'wp-booking-simple' );
		}

		/* translators: %s: price with currency */
		return sprintf( __( '%s per night', 'wp-booking-simple' ), number_format_i18n( (float) $price, 2 ) . ' ' . $currency );
	}

	/**
	 * The form a guest uses (from the arrival day on) to enter how many
	 * people actually stayed each night.
	 *
	 * @param object $booking Booking.
	 * @param string $token   Booking token.
	 * @return string
	 */
	private function render_nights_form( $booking, $token ) {
		$nights    = WP_Booking_Simple_Helpers::nightly_guests( $booking );
		$show_kids = WP_Booking_Simple_Helpers::shows_field( 'kids' ) || (int) $booking->kids > 0;
		$currency  = get_option( 'wpbsl_currency', 'CHF' );
		$p_adult   = floatval( get_option( 'wpbsl_price_adult', 50 ) );
		$groups    = $show_kids ? WP_Booking_Simple_Helpers::child_groups() : array();
		$capacity  = absint( get_option( 'wpbsl_chalet_capacity', 10 ) );

		ob_start();
		?>
		<form class="wpbs-nights-form" data-min="<?php echo esc_attr( (float) get_option( 'wpbsl_price_min', 0 ) ); ?>" data-token="<?php echo esc_attr( $token ); ?>" data-currency="<?php echo esc_attr( $currency ); ?>">
			<h3><?php esc_html_e( 'Who stayed each night?', 'wp-booking-simple' ); ?></h3>
			<p class="wpbs-nights-intro"><?php esc_html_e( 'Please enter how many people actually stayed each night. The price is worked out from these numbers.', 'wp-booking-simple' ); ?></p>
			<div class="wpbs-nights-table-wrap">
				<table class="wpbs-nights-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Night', 'wp-booking-simple' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Adults', 'wp-booking-simple' ); ?></th>
							<?php foreach ( $groups as $group ) : ?>
								<th scope="col"><?php echo esc_html( $group['label'] ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $nights as $date => $row ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( date_i18n( /* translators: short date of a night: weekday, day, month */ __( 'D, M j', 'wp-booking-simple' ), strtotime( $date ) ) ); ?></th>
								<td><input type="number" inputmode="numeric" min="1" max="<?php echo esc_attr( $capacity ); ?>" data-price="<?php echo esc_attr( $p_adult ); ?>" name="nightly[<?php echo esc_attr( $date ); ?>][adults]" value="<?php echo esc_attr( $row[0] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: date */ __( 'Adults on %s', 'wp-booking-simple' ), $date ) ); ?>" /></td>
								<?php $children = isset( $row[2] ) ? $row[2] : WP_Booking_Simple_Helpers::split_kids( $row[1], array() ); ?>
								<?php foreach ( $groups as $group_key => $group ) : ?>
									<td><input type="number" inputmode="numeric" min="0" max="<?php echo esc_attr( $group['beds'] ? $capacity : 99 ); ?>" data-price="<?php echo esc_attr( $group['price'] ); ?>" name="nightly[<?php echo esc_attr( $date ); ?>][children][<?php echo esc_attr( $group_key ); ?>]" value="<?php echo esc_attr( $children[ $group_key ] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: age group, 2: date */ __( '%1$s on %2$s', 'wp-booking-simple' ), $group['label'], $date ) ); ?>" /></td>
								<?php endforeach; ?>
								<?php if ( ! $groups ) : ?>
									<input type="hidden" name="nightly[<?php echo esc_attr( $date ); ?>][kids]" value="0" />
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="wpbs-nights-total"><?php esc_html_e( 'New total:', 'wp-booking-simple' ); ?> <strong class="wpbs-nights-price"><?php echo esc_html( number_format_i18n( WP_Booking_Simple_Helpers::current_price( $booking ), 2 ) . ' ' . $currency ); ?></strong></p>
			<button type="submit" class="wpbs-submit-button wpbs-nights-save"><?php esc_html_e( 'Save guest numbers', 'wp-booking-simple' ); ?></button>
			<div class="wpbs-form-messages wpbs-nights-messages" role="status"></div>
		</form>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render booking management page.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_booking_manage( $atts = array() ) {
		$this->enqueue_assets();

		$atts = shortcode_atts( array( 'title' => __( 'Your booking', 'wp-booking-simple' ) ), $atts, 'wp_booking_manage_simple' );

		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';

		if ( empty( $token ) || ! WP_Booking_Simple_Helpers::is_valid_token( $token ) ) {
			return '<div class="wpbs-booking-manage-wrapper"><p class="wpbs-manage-empty">' . esc_html__( 'Invalid or missing booking link.', 'wp-booking-simple' ) . '</p></div>';
		}

		$booking = wp_booking_simple()->database->get_booking_by_token( $token );

		if ( ! $booking ) {
			return '<div class="wpbs-booking-manage-wrapper"><p class="wpbs-manage-empty">' . esc_html__( 'Booking not found.', 'wp-booking-simple' ) . '</p></div>';
		}

		$currency       = get_option( 'wpbsl_currency', 'CHF' );
		$nights         = WP_Booking_Simple_Helpers::calculate_nights( $booking->check_in, $booking->check_out );
		$pay_labels     = WP_Booking_Simple_Helpers::payment_statuses();
		$pstatus        = isset( $booking->payment_status ) ? $booking->payment_status : 'unpaid';
		$due            = WP_Booking_Simple_Helpers::amount_due( $booking );
		$status_message = array(
			'pending'   => __( 'Your booking is awaiting confirmation', 'wp-booking-simple' ),
			'confirmed' => __( 'Your booking is confirmed', 'wp-booking-simple' ),
			'cancelled' => __( 'This booking has been cancelled', 'wp-booking-simple' ),
		);
		$status_icon    = array( 'pending' => '⏳', 'confirmed' => '✓', 'cancelled' => '✕' );
		$bstatus        = isset( $status_message[ $booking->status ] ) ? $booking->status : 'pending';

		ob_start();
		?>
		<div class="wpbs-booking-manage-wrapper">
			<?php if ( ! self::is_off( $atts['title'] ) ) : ?>
				<h2><?php echo esc_html( $atts['title'] ); ?></h2>
			<?php endif; ?>

			<div class="wpbs-manage-banner wpbs-manage-banner-<?php echo esc_attr( $bstatus ); ?>">
				<span class="wpbs-manage-banner-text"><span class="wpbs-manage-icon" aria-hidden="true"><?php echo esc_html( $status_icon[ $bstatus ] ); ?></span><?php echo esc_html( $status_message[ $bstatus ] ); ?></span>
				<span class="wpbs-manage-ref"><?php echo esc_html( sprintf( /* translators: %d: booking id */ __( 'Booking #%d', 'wp-booking-simple' ), (int) $booking->id ) ); ?></span>
			</div>

			<dl class="wpbs-booking-details">
				<div><dt><?php esc_html_e( 'Guest:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( $booking->first_name . ' ' . $booking->last_name ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Check-in:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $booking->check_in ) ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Check-out:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $booking->check_out ) ) ); ?>
					<span class="wpbs-nights">(<?php echo esc_html( sprintf( _n( '%d night', '%d nights', $nights, 'wp-booking-simple' ), $nights ) ); ?>)</span></dd></div>
				<div><dt><?php esc_html_e( 'Guests:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( WP_Booking_Simple_Helpers::guests_label( $booking ) ); ?></dd></div>
				<?php $wpbs_per_night = WP_Booking_Simple_Helpers::nightly_summary( $booking ); ?>
				<?php if ( '' !== $wpbs_per_night ) : ?>
					<div><dt><?php esc_html_e( 'Per night:', 'wp-booking-simple' ); ?></dt><dd><?php echo '<span class="wpbs-night-line">' . str_replace( ' · ', '</span><span class="wpbs-night-line">', esc_html( $wpbs_per_night ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, one line per night. ?></dd></div>
				<?php endif; ?>
				<div><dt><?php esc_html_e( 'Total Price:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( number_format( $booking->total_price, 2 ) . ' ' . $currency ); ?></dd></div>
				<?php if ( 'cancelled' !== $booking->status || 'unpaid' !== $pstatus ) : ?>
				<div><dt><?php esc_html_e( 'Payment:', 'wp-booking-simple' ); ?></dt><dd>
					<span class="wpbs-pay wpbs-pay-<?php echo esc_attr( $pstatus ); ?>"><?php echo esc_html( isset( $pay_labels[ $pstatus ] ) ? $pay_labels[ $pstatus ] : ucfirst( $pstatus ) ); ?></span>
					<?php if ( $due > 0 && 'cancelled' !== $booking->status ) : ?>
						<span class="wpbs-outstanding"><?php echo esc_html( sprintf( /* translators: %s: amount */ __( '%s outstanding', 'wp-booking-simple' ), number_format( $due, 2 ) . ' ' . $currency ) ); ?></span>
					<?php endif; ?>
				</dd></div>
				<?php endif; ?>
			</dl>

			<?php if ( WP_Booking_Simple_Helpers::guest_can_edit_nights( $booking ) ) : ?>
				<?php echo $this->render_nights_form( $booking, $token ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
			<?php endif; ?>

			<?php
			$pay = wp_booking_simple()->email->payment_context( $booking );
			if ( $pay ) :
				wp_enqueue_script( 'wpbs-qrcode' );
				?>
				<div class="wpbs-qr-pay">
					<h3><?php esc_html_e( 'Payment', 'wp-booking-simple' ); ?></h3>
					<?php if ( '' !== $pay['qr_payload'] ) : ?>
						<p><?php esc_html_e( 'Scan this QR code with TWINT or your banking app to pay the outstanding balance.', 'wp-booking-simple' ); ?></p>
						<div id="wpbs-qr" class="wpbs-qr" data-payload="<?php echo esc_attr( $pay['qr_payload'] ); ?>" aria-label="<?php esc_attr_e( 'Swiss QR payment code', 'wp-booking-simple' ); ?>"></div>
					<?php endif; ?>
					<dl class="wpbs-qr-info">
						<div><dt><?php esc_html_e( 'Amount:', 'wp-booking-simple' ); ?></dt><dd><strong><?php echo esc_html( $pay['amount'] ); ?></strong></dd></div>
						<?php if ( '' !== $pay['name'] ) : ?>
							<div><dt><?php esc_html_e( 'Payable to:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( $pay['name'] ); ?></dd></div>
						<?php endif; ?>
						<?php if ( '' !== $pay['bank'] ) : ?>
							<div><dt><?php esc_html_e( 'Bank:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( $pay['bank'] ); ?></dd></div>
						<?php endif; ?>
						<div><dt><?php esc_html_e( 'IBAN:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( $pay['iban'] ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Reference:', 'wp-booking-simple' ); ?></dt><dd><?php echo esc_html( $pay['reference'] ); ?></dd></div>
					</dl>
					<?php if ( '' !== $pay['paylink'] ) : ?>
						<a class="wpbs-twint-btn" href="<?php echo esc_url( $pay['paylink'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Pay with TWINT', 'wp-booking-simple' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( 'cancelled' !== $booking->status && ! WP_Booking_Simple_Helpers::can_cancel_online( $booking ) ) : ?>
				<p class="wpbs-manage-note"><?php echo esc_html( WP_Booking_Simple_Helpers::guest_can_edit_nights( $booking ) ? __( 'For anything else about this stay, please contact us.', 'wp-booking-simple' ) : __( 'To change or cancel this stay now, please contact us.', 'wp-booking-simple' ) ); ?></p>
			<?php endif; ?>

			<?php if ( WP_Booking_Simple_Helpers::can_cancel_online( $booking ) ) : ?>
				<div class="wpbs-booking-actions">
					<button type="button" class="wpbs-cancel-booking" data-token="<?php echo esc_attr( $token ); ?>">
						<?php esc_html_e( 'Cancel Booking', 'wp-booking-simple' ); ?>
					</button>
				</div>
			<?php endif; ?>

			<div class="wpbs-form-messages" id="wpbs-manage-messages"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Dates (Y-m-d) that are already taken by a non-cancelled booking, with
	 * each booked night marked unavailable (check-out day stays selectable as
	 * a new check-in). Used to disable dates in the picker and calendar.
	 *
	 * @return array
	 */
	private function get_unavailable_dates() {
		$bookings = wp_booking_simple()->database->get_bookings( array( 'status' => '' ) );

		$dates = array();
		foreach ( $bookings as $booking ) {
			if ( 'cancelled' === $booking->status ) {
				continue;
			}
			$current = new DateTime( $booking->check_in );
			$end     = new DateTime( $booking->check_out );
			while ( $current < $end ) {
				$dates[] = $current->format( 'Y-m-d' );
				$current->modify( '+1 day' );
			}
		}

		return array_values( array_unique( array_merge( $dates, WP_Booking_Simple_Ical::blocked_dates() ) ) );
	}

	/**
	 * Tooltip texts of current and coming stays: [check-in, check-out, text].
	 * Empty unless a tooltip is set up, so no names leave the site by default.
	 *
	 * @return array
	 */
	private function get_stays() {
		$template = trim( (string) get_option( 'wpbsl_tooltip', '' ) );
		$stays    = array();
		if ( '' === $template ) {
			return $stays;
		}
		foreach ( wp_booking_simple()->database->get_bookings( array( 'status' => '' ) ) as $booking ) {
			if ( 'cancelled' !== $booking->status && $booking->check_out >= current_time( 'Y-m-d' ) ) {
				$stays[] = array( $booking->check_in, $booking->check_out, WP_Booking_Simple_Helpers::tooltip_text( $template, $booking ) );
			}
		}
		return $stays;
	}

	/**
	 * Whether a shortcode attribute switches something off: empty, "no", "0"
	 * or "false".
	 *
	 * @param mixed $value Attribute value.
	 * @return bool
	 */
	public static function is_off( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '', 'no', '0', 'false' ), true );
	}

	/**
	 * Render booking calendar shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_booking_calendar( $atts = array() ) {
		$this->enqueue_assets();

		$atts = shortcode_atts(
			array(
				'title'           => __( 'Booking Calendar', 'wp-booking-simple' ),
				'months'          => 1,
				'navigation'      => 'yes',
				'legend'          => 'yes',
				'legend_position' => 'bottom',
				'first_day'       => 1,
				'dropdown'        => 'no',
				'history'         => -1,
				'card'            => 'yes',
			),
			$atts,
			'wp_booking_calendar_simple'
		);

		$months          = min( 3, max( 1, absint( $atts['months'] ) ) );
		$first_day       = min( 6, max( 0, absint( $atts['first_day'] ) ) );
		$show_legend     = ! in_array( strtolower( (string) $atts['legend'] ), array( 'no', '0', 'false' ), true );
		$dropdown        = in_array( strtolower( (string) $atts['dropdown'] ), array( 'yes', '1', 'true' ), true );
		$history         = (int) $atts['history'];
		$legend_side     = 'side' === $atts['legend_position'];
		$wrapper_classes = 'wpbs-calendar-shortcode-wrapper' . ( $show_legend && $legend_side ? ' wpbs-legend-side' : '' ) . ( $months > 1 ? ' wpbs-calendar-wide' : '' ) . ( in_array( strtolower( (string) $atts['card'] ), array( 'no', '0', 'false' ), true ) ? ' wpbs-calendar-plain' : '' );

		$cal_id = wp_unique_id( 'wpbs-calendar-' );

		ob_start();
		?>
		<div class="<?php echo esc_attr( $wrapper_classes ); ?>">
			<?php if ( ! self::is_off( $atts['title'] ) ) : ?>
				<h3 class="wpbs-calendar-title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<?php endif; ?>
			<div id="<?php echo esc_attr( $cal_id ); ?>" class="wpbs-calendar-shortcode" data-months="<?php echo esc_attr( $months ); ?>" data-first-day="<?php echo esc_attr( $first_day ); ?>" data-navigation="<?php echo self::is_off( $atts['navigation'] ) ? '0' : '1'; ?>" data-dropdown="<?php echo $dropdown ? '1' : '0'; ?>" data-history="<?php echo esc_attr( $history ); ?>"></div>
			<?php if ( $show_legend ) : ?>
			<div class="wpbs-calendar-legend">
				<span class="wpbsl-legend-item">
					<span class="wpbs-legend-available"></span>
					<?php esc_html_e( 'Available', 'wp-booking-simple' ); ?>
				</span>
				<span class="wpbsl-legend-item">
					<span class="wpbs-legend-half"></span>
					<?php esc_html_e( 'Arrival or departure day', 'wp-booking-simple' ); ?>
				</span>
				<span class="wpbsl-legend-item">
					<span class="wpbs-legend-booked"></span>
					<?php esc_html_e( 'Booked', 'wp-booking-simple' ); ?>
				</span>
			</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Compatibility shortcode for pages that embed WP Booking System's `[wpbs ...]`.
	 *
	 * Registered only while no other plugin owns the tag, so the two never clash.
	 * It maps the attributes a page is likely to use (display, start, legend,
	 * legend_position, title, form_position) onto the calendar and renders the
	 * booking form above or below it. Everything else is ignored.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_wpbs_compat( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'id'              => 1,
				'form_id'         => 0,
				'title'           => 'no',
				'legend'          => 'yes',
				'legend_position' => 'bottom',
				'display'         => 1,
				'start'           => 1,
				'form_position'   => 'bottom',
				'dropdown'        => 'no',
				'history'         => -1,
			),
			$atts,
			'wpbs'
		);

		$title    = in_array( strtolower( (string) $atts['title'] ), array( 'yes', '1', 'true' ), true ) ? get_the_title() : '';
		$calendar = $this->render_booking_calendar(
			array(
				'title'           => $title,
				'months'          => $atts['display'],
				'legend'          => $atts['legend'],
				'legend_position' => $atts['legend_position'],
				'first_day'       => absint( $atts['start'] ) % 7,
				'dropdown'        => $atts['dropdown'],
				'history'         => $atts['history'],
			)
		);

		if ( ! absint( $atts['form_id'] ) ) {
			return $calendar;
		}

		$form = $this->render_booking_form( array( 'title' => __( 'Book Your Stay', 'wp-booking-simple' ) ) );

		return 'top' === $atts['form_position'] ? $form . $calendar : $calendar . $form;
	}
}
