<?php
/**
 * AJAX class for handling frontend and admin requests
 *
 * @package WP_Booking_Simple
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Ajax Class
 */
class WP_Booking_Simple_Ajax {

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Frontend AJAX.
		add_action( 'wp_ajax_wpbsl_check_availability', array( $this, 'check_availability' ) );
		add_action( 'wp_ajax_nopriv_wpbsl_check_availability', array( $this, 'check_availability' ) );
		add_action( 'wp_ajax_wpbsl_calculate_price', array( $this, 'calculate_price' ) );
		add_action( 'wp_ajax_nopriv_wpbsl_calculate_price', array( $this, 'calculate_price' ) );
		add_action( 'wp_ajax_wpbsl_submit_booking', array( $this, 'submit_booking' ) );
		add_action( 'wp_ajax_nopriv_wpbsl_submit_booking', array( $this, 'submit_booking' ) );
		add_action( 'wp_ajax_wpbsl_cancel_booking', array( $this, 'cancel_booking' ) );
		add_action( 'wp_ajax_nopriv_wpbsl_cancel_booking', array( $this, 'cancel_booking' ) );
		add_action( 'wp_ajax_wpbsl_guest_update_nights', array( $this, 'guest_update_nights' ) );
		add_action( 'wp_ajax_nopriv_wpbsl_guest_update_nights', array( $this, 'guest_update_nights' ) );
		add_action( 'wp_ajax_wpbsl_refresh_nonce', array( $this, 'refresh_nonce' ) );
		add_action( 'wp_ajax_nopriv_wpbsl_refresh_nonce', array( $this, 'refresh_nonce' ) );

		// Admin AJAX.
		add_action( 'wp_ajax_wpbsl_get_bookings', array( $this, 'get_bookings' ) );
		add_action( 'wp_ajax_wpbsl_get_booking', array( $this, 'get_booking' ) );
		add_action( 'wp_ajax_wpbsl_delete_booking', array( $this, 'delete_booking' ) );
		add_action( 'wp_ajax_wpbsl_update_status', array( $this, 'update_status' ) );
		add_action( 'wp_ajax_wpbsl_update_booking', array( $this, 'update_booking' ) );
		add_action( 'wp_ajax_wpbsl_send_payment_reminder', array( $this, 'send_payment_reminder' ) );
		add_action( 'wp_ajax_wpbsl_send_open_overview', array( $this, 'send_open_overview' ) );
		add_action( 'wp_ajax_wpbsl_send_test_email', array( $this, 'send_test_email' ) );
		add_action( 'wp_ajax_wpbsl_send_preview', array( $this, 'send_preview' ) );

		// Calendar availability (frontend).
		add_action( 'wp_ajax_wpbsl_get_calendar_availability', array( $this, 'get_calendar_availability' ) );
		add_action( 'wp_ajax_nopriv_wpbsl_get_calendar_availability', array( $this, 'get_calendar_availability' ) );
	}

	/**
	 * Check availability.
	 */
	public function check_availability() {
		check_ajax_referer( 'wp-booking-simple-frontend', 'nonce' );

		$check_in  = isset( $_POST['check_in'] ) ? sanitize_text_field( wp_unslash( $_POST['check_in'] ) ) : '';
		$check_out = isset( $_POST['check_out'] ) ? sanitize_text_field( wp_unslash( $_POST['check_out'] ) ) : '';

		if ( empty( $check_in ) || empty( $check_out ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select both dates.', 'wp-booking-simple' ) ) );
		}

		// Validate date format and range.
		if ( ! WP_Booking_Simple_Helpers::is_valid_range( $check_in, $check_out ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select a valid date range (check-out after check-in).', 'wp-booking-simple' ) ) );
		}

		$available = wp_booking_simple()->database->is_available( $check_in, $check_out );

		wp_send_json_success( array( 'available' => $available ) );
	}

	/**
	 * Calculate price.
	 */
	public function calculate_price() {
		check_ajax_referer( 'wp-booking-simple-frontend', 'nonce' );

		$check_in  = isset( $_POST['check_in'] ) ? sanitize_text_field( wp_unslash( $_POST['check_in'] ) ) : '';
		$check_out = isset( $_POST['check_out'] ) ? sanitize_text_field( wp_unslash( $_POST['check_out'] ) ) : '';
		$adults    = isset( $_POST['adults'] ) ? absint( $_POST['adults'] ) : 1;
		$party     = $this->requested_party( $adults );

		if ( empty( $check_in ) || empty( $check_out ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select both dates.', 'wp-booking-simple' ) ) );
		}

		// Validate date format and range.
		if ( ! WP_Booking_Simple_Helpers::is_valid_range( $check_in, $check_out ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select a valid date range (check-out after check-in).', 'wp-booking-simple' ) ) );
		}

		// Validate capacity.
		$max_capacity = absint( get_option( 'wpbsl_chalet_capacity', 10 ) );

		if ( WP_Booking_Simple_Helpers::beds_needed( $adults, $party['children'] ) > $max_capacity ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d: Maximum capacity */
						__( 'The property can accommodate a maximum of %d guests. Please reduce the number of guests.', 'wp-booking-simple' ),
						$max_capacity
					),
				)
			);
		}

		// Enforce booking rules (stay length and booking window).
		$rule_error = $this->validate_booking_rules( $check_in, $check_out );
		if ( '' !== $rule_error ) {
			wp_send_json_error( array( 'message' => $rule_error ) );
		}

		$price    = WP_Booking_Simple_Helpers::current_price( array_merge( $party['fields'], array( 'check_in' => $check_in, 'check_out' => $check_out ) ) );
		$currency = get_option( 'wpbsl_currency', 'CHF' );

		wp_send_json_success(
			array(
				'price'    => $price,
				'currency' => $currency,
				'formatted' => number_format_i18n( $price, 2 ) . ' ' . esc_html( $currency ),
			)
		);
	}

	/**
	 * Submit booking.
	 */
	public function submit_booking() {
		check_ajax_referer( 'wp-booking-simple-frontend', 'nonce' );

		// Spam protection: hidden honeypot field, minimum fill time and a
		// per-visitor limit, so the form cannot be used to send mail to
		// arbitrary addresses.
		$honeypot = isset( $_POST['wpbs_website'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbs_website'] ) ) : '';
		$elapsed  = isset( $_POST['wpbs_elapsed'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbs_elapsed'] ) ) : '';

		if ( WP_Booking_Simple_Helpers::is_bot_submission( $honeypot, $elapsed ) ) {
			wp_send_json_error( array( 'message' => __( 'The request could not be sent. Please reload the page and try again.', 'wp-booking-simple' ) ) );
		}

		if ( $this->rate_limited( 'submit', (int) apply_filters( 'wp_booking_simple_submit_limit', 5 ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please try again in an hour or contact us directly.', 'wp-booking-simple' ) ) );
		}

		$data = array(
			'first_name' => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
			'last_name'  => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
			'email'      => isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '', // Checked below; a wrong address is refused, not repaired.
			'phone'      => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'check_in'   => isset( $_POST['check_in'] ) ? sanitize_text_field( wp_unslash( $_POST['check_in'] ) ) : '',
			'check_out'  => isset( $_POST['check_out'] ) ? sanitize_text_field( wp_unslash( $_POST['check_out'] ) ) : '',
			'adults'     => isset( $_POST['adults'] ) ? absint( $_POST['adults'] ) : 1,
			'notes'      => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		);

		// A link in a name is never a guest: it would be mailed to the address given.
		if ( WP_Booking_Simple_Helpers::has_link( $data['first_name'] . ' ' . $data['last_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The request could not be sent. Please reload the page and try again.', 'wp-booking-simple' ) ) );
		}

		// Optional extra fields. Owner must be one of the configured names.
		$owner          = isset( $_POST['owner'] ) ? wp_unslash( $_POST['owner'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to configured names by clean_owners().
		$allowed_owners = WP_Booking_Simple_Helpers::parse_owners( get_option( 'wpbsl_owners', '' ) );
		$data['owner']  = WP_Booking_Simple_Helpers::clean_owners( $owner, $allowed_owners );
		$data['visitors_welcome'] = ( isset( $_POST['visitors_welcome'] ) && '1' === $_POST['visitors_welcome'] ) ? 1 : 0;

		// Discard anything sent for a field this site has switched off. The form
		// does not render those inputs, so a value can only come from a crafted
		// request - and a hidden field must not reach the booking either way.
		$fields = WP_Booking_Simple_Helpers::form_fields();

		foreach ( array(
			'last_name' => '',
			'phone'     => '',
			'notes'     => '',
		) as $field => $blank ) {
			if ( ! $fields[ $field ] ) {
				$data[ $field ] = $blank;
			}
		}

		$party = $this->requested_party( $data['adults'] );
		$data  = array_merge( $data, $party['fields'] );

		if ( ! $fields['visitors'] ) {
			$data['visitors_welcome'] = 0;
		}

		if ( ! $fields['owner'] ) {
			$data['owner'] = '';
		}

		// Validate required fields; a hidden field is never required.
		$required = WP_Booking_Simple_Helpers::required_fields();
		$missing = empty( $data['first_name'] ) || empty( $data['email'] )
			|| empty( $data['check_in'] ) || empty( $data['check_out'] )
			|| ( $required['last_name'] && empty( $data['last_name'] ) )
			|| ( $required['phone'] && empty( $data['phone'] ) )
			|| ( $required['owner'] && empty( $data['owner'] ) )
			|| ( $required['visitors'] && ! isset( $_POST['visitors_welcome'] ) )
			|| ( $required['visitors'] && '' === $_POST['visitors_welcome'] )
			|| ( $required['notes'] && '' === trim( $data['notes'] ) );

		if ( $missing ) {
			wp_send_json_error( array( 'message' => __( 'Please fill in all required fields.', 'wp-booking-simple' ) ) );
		}

		// Validate email format.
		if ( ! is_email( $data['email'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'wp-booking-simple' ) ) );
		}

		// Validate date format and range.
		if ( ! WP_Booking_Simple_Helpers::is_valid_range( $data['check_in'], $data['check_out'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Check-out date must be after check-in date.', 'wp-booking-simple' ) ) );
		}

		// Validate guest counts.
		if ( $data['adults'] < 1 ) {
			wp_send_json_error( array( 'message' => __( 'At least one adult is required.', 'wp-booking-simple' ) ) );
		}

		// Validate capacity.
		$max_capacity = absint( get_option( 'wpbsl_chalet_capacity', 10 ) );

		if ( WP_Booking_Simple_Helpers::beds_needed( $data['adults'], $party['children'] ) > $max_capacity ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d: Maximum capacity */
						__( 'The property can accommodate a maximum of %d guests. Please reduce the number of guests.', 'wp-booking-simple' ),
						$max_capacity
					),
				)
			);
		}

		// Enforce booking rules (stay length and booking window).
		$rule_error = $this->validate_booking_rules( $data['check_in'], $data['check_out'] );
		if ( '' !== $rule_error ) {
			wp_send_json_error( array( 'message' => $rule_error ) );
		}

		// Calculate price.
		$data['total_price'] = WP_Booking_Simple_Helpers::current_price( $data );

		// Auto-confirm new bookings when enabled.
		$data['status'] = (int) get_option( 'wpbsl_auto_confirm', 0 ) ? 'confirmed' : 'pending';

		// Check and insert under a lock, so two guests sending the same dates
		// at the same moment cannot both get them.
		$database = wp_booking_simple()->database;
		$locked   = $database->lock();

		if ( ! $database->is_available( $data['check_in'], $data['check_out'] ) ) {
			if ( $locked ) {
				$database->unlock();
			}
			wp_send_json_error( array( 'message' => __( 'Selected dates are not available.', 'wp-booking-simple' ) ) );
		}

		$booking_id = $database->insert_booking( $data );

		if ( $locked ) {
			$database->unlock();
		}

		if ( ! $booking_id ) {
			wp_send_json_error( array( 'message' => __( 'Failed to create booking. Please try again.', 'wp-booking-simple' ) ) );
		}

		// Only bookings that went through count towards the hourly limit, so a
		// guest correcting a form error is never locked out.
		$this->rate_hit( 'submit' );

		// Get booking with token.
		$booking = wp_booking_simple()->database->get_booking( $booking_id );

		// Send email.
		wp_booking_simple()->email->send_booking_confirmation( $booking );
		$mailed = WP_Booking_Simple_Email::is_on( 'confirmation' );

		wp_send_json_success(
			array(
				'message'    => $mailed ? __( 'Booking submitted successfully! Check your email for confirmation.', 'wp-booking-simple' ) : __( 'Booking submitted successfully!', 'wp-booking-simple' ),
				'booking_id' => $booking_id,
				// Without a confirmation email this is the only way to the booking page.
				'manage_url' => $mailed ? '' : wp_booking_simple()->email->get_manage_url( $booking->booking_token ),
				'payment'    => wp_booking_simple()->email->payment_context( $booking ),
			)
		);
	}

	/**
	 * Cancel booking.
	 */
	public function cancel_booking() {
		check_ajax_referer( 'wp-booking-simple-frontend', 'nonce' );

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

		if ( empty( $token ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid booking token.', 'wp-booking-simple' ) ) );
		}

		// Validate token format (64 character hex string).
		if ( ! WP_Booking_Simple_Helpers::is_valid_token( $token ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid booking token format.', 'wp-booking-simple' ) ) );
		}

		$booking = wp_booking_simple()->database->get_booking_by_token( $token );

		if ( ! $booking ) {
			wp_send_json_error( array( 'message' => __( 'Booking not found.', 'wp-booking-simple' ) ) );
		}

		if ( 'cancelled' === $booking->status ) {
			wp_send_json_error( array( 'message' => __( 'This booking has already been cancelled.', 'wp-booking-simple' ) ) );
		}

		if ( ! WP_Booking_Simple_Helpers::can_cancel_online( $booking ) ) {
			wp_send_json_error( array( 'message' => __( 'This booking can no longer be cancelled online. Please contact us.', 'wp-booking-simple' ) ) );
		}

		// Update status to cancelled.
		$result = wp_booking_simple()->database->update_booking( $booking->id, array( 'status' => 'cancelled' ) );

		if ( $result ) {
			if ( 'cancelled' !== $booking->status ) {
				wp_booking_simple()->database->insert_history(
					$booking->id,
					array( 'status' => array( 'from' => (string) $booking->status, 'to' => 'cancelled' ) ),
					__( 'Guest', 'wp-booking-simple' )
				);
			}
			// Send cancellation email.
			wp_booking_simple()->email->send_booking_cancellation( $booking );
			wp_send_json_success( array( 'message' => __( 'Booking cancelled successfully.', 'wp-booking-simple' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to cancel booking.', 'wp-booking-simple' ) ) );
		}
	}

	/**
	 * Guest enters how many people actually stayed each night (from the
	 * arrival day on, via the private booking link). The price is worked out
	 * again from the current rates; the guest cannot set it.
	 */
	public function guest_update_nights() {
		check_ajax_referer( 'wp-booking-simple-frontend', 'nonce' );

		$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$booking = WP_Booking_Simple_Helpers::is_valid_token( $token ) ? wp_booking_simple()->database->get_booking_by_token( $token ) : null;

		if ( ! $booking ) {
			wp_send_json_error( array( 'message' => __( 'Booking not found.', 'wp-booking-simple' ) ) );
		}

		if ( ! WP_Booking_Simple_Helpers::guest_can_edit_nights( $booking ) ) {
			wp_send_json_error( array( 'message' => __( 'The guest numbers of this booking can no longer be changed here. Please contact us.', 'wp-booking-simple' ) ) );
		}

		$raw = isset( $_POST['nightly'] ) && is_array( $_POST['nightly'] ) ? wp_unslash( $_POST['nightly'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to whole numbers per stay night by nightly_fields().

		// With the kids field switched off there are no kids to enter.
		if ( ! WP_Booking_Simple_Helpers::shows_field( 'kids' ) && 0 === (int) $booking->kids ) {
			foreach ( $raw as $night => $row ) {
				if ( is_array( $row ) ) {
					$raw[ $night ] = array( 'adults' => isset( $row['adults'] ) ? $row['adults'] : '', 'kids' => 0 );
				}
			}
		}

		$fields = WP_Booking_Simple_Helpers::nightly_fields( $booking, $raw );
		$probe  = (object) array_merge( (array) $booking, $fields );
		$error  = WP_Booking_Simple_Helpers::nightly_rule_error( WP_Booking_Simple_Helpers::nightly_guests( $probe ), absint( get_option( 'wpbsl_chalet_capacity', 10 ) ) );

		if ( '' !== $error ) {
			wp_send_json_error( array( 'message' => $error ) );
		}

		$fields['total_price'] = WP_Booking_Simple_Helpers::current_price( $probe );

		$changes = WP_Booking_Simple_Helpers::compute_changes( $booking, $fields );

		if ( empty( $changes ) ) {
			wp_send_json_success( array( 'message' => __( 'No changes to save.', 'wp-booking-simple' ) ) );
		}

		wp_booking_simple()->database->update_booking( $booking->id, $fields );
		wp_booking_simple()->database->insert_history( $booking->id, $changes, __( 'Guest', 'wp-booking-simple' ) );

		$updated = wp_booking_simple()->database->get_booking( $booking->id );
		wp_booking_simple()->email->send_nights_notice( $updated, $booking );

		$currency = get_option( 'wpbsl_currency', 'CHF' );

		wp_send_json_success(
			array(
				'message' => __( 'Thank you! The guest numbers and the price have been updated.', 'wp-booking-simple' ),
				'total'   => number_format_i18n( (float) $updated->total_price, 2 ) . ' ' . $currency,
				'due'     => number_format_i18n( WP_Booking_Simple_Helpers::amount_due( $updated ), 2 ) . ' ' . $currency,
			)
		);
	}

	/**
	 * Get bookings for calendar (admin).
	 */
	public function get_bookings() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$start = isset( $_GET['start'] ) ? sanitize_text_field( wp_unslash( $_GET['start'] ) ) : '';
		$end   = isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : '';

		$bookings = wp_booking_simple()->database->get_bookings_for_calendar( $start, $end );

		$events = array();
		foreach ( $bookings as $booking ) {
			$guests = (int) $booking->adults + (int) $booking->kids;
			$name   = trim( $booking->first_name . ' ' . $booking->last_name );

			$events[] = array(
				'id'            => $booking->id,
				'title'         => $name . ' (' . $guests . ')',
				'start'         => $booking->check_in,
				'end'           => gmdate( 'Y-m-d', strtotime( $booking->check_out . ' +1 day' ) ),
				'classNames'    => array( 'wpbs-event-' . sanitize_html_class( $booking->status ) ),
				'extendedProps' => array(
					'status'  => WP_Booking_Simple_Helpers::status_labels()[ $booking->status ] ?? $booking->status,
					'guestsLabel' => WP_Booking_Simple_Helpers::guests_label( $booking ),
					'guests'  => $guests,
					'owner'   => isset( $booking->owner ) ? $booking->owner : '',
					'checkIn' => $booking->check_in,
					'checkOut' => $booking->check_out,
				),
			);
		}

		wp_send_json_success( $events );
	}

	/**
	 * Get single booking (admin).
	 */
	public function get_booking() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid booking ID.', 'wp-booking-simple' ) ) );
		}

		$booking = wp_booking_simple()->database->get_booking( $id );

		if ( ! $booking ) {
			wp_send_json_error( array( 'message' => __( 'Booking not found.', 'wp-booking-simple' ) ) );
		}

		wp_send_json_success(
			array(
				'booking' => $booking,
				'history' => $this->format_history( wp_booking_simple()->database->get_history( $id ) ),
			)
		);
	}

	/**
	 * Update an entire booking from the admin editor, recording the change
	 * history. All editable fields are tracked.
	 */
	public function update_booking() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$is_new  = ! $id && ! empty( $_POST['create'] );
		$booking = $id ? wp_booking_simple()->database->get_booking( $id ) : null;

		if ( $is_new ) {
			$booking = (object) array(
				'first_name'     => '',
				'last_name'      => '',
				'email'          => '',
				'phone'          => '',
				'check_in'       => '',
				'check_out'      => '',
				'adults'         => 1,
				'kids'           => 0,
				'child_groups'   => '',
				'nightly_guests' => '',
				'total_price'    => 0,
				'status'         => 'confirmed',
				'amount_paid'    => 0,
				'notes'          => '',
			);
		}

		if ( ! $booking ) {
			wp_send_json_error( array( 'message' => __( 'Booking not found.', 'wp-booking-simple' ) ) );
		}

		$post = wp_unslash( $_POST );

		$check_in  = isset( $post['check_in'] ) ? sanitize_text_field( $post['check_in'] ) : $booking->check_in;
		$check_out = isset( $post['check_out'] ) ? sanitize_text_field( $post['check_out'] ) : $booking->check_out;

		if ( ! WP_Booking_Simple_Helpers::is_valid_range( $check_in, $check_out ) ) {
			wp_send_json_error( array( 'message' => __( 'Check-out must be after check-in.', 'wp-booking-simple' ) ) );
		}

		// Admins may override booking rules, but never double-book the chalet.
		if ( ! wp_booking_simple()->database->is_available( $check_in, $check_out, $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Those dates overlap another booking.', 'wp-booking-simple' ) ) );
		}

		// Bookings taken by phone or imported ones may have no email address.
		$typed_email = isset( $post['email'] ) ? trim( sanitize_text_field( $post['email'] ) ) : (string) $booking->email;
		$email       = sanitize_email( $typed_email );
		if ( '' !== $typed_email && ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'wp-booking-simple' ) ) );
		}

		$status         = isset( $post['status'] ) ? sanitize_text_field( $post['status'] ) : $booking->status;
		$payment_status = isset( $post['payment_status'] ) ? sanitize_text_field( $post['payment_status'] ) : 'unpaid';
		$payment_method = isset( $post['payment_method'] ) ? sanitize_text_field( $post['payment_method'] ) : '';
		$owner          = isset( $post['owner'] ) ? $post['owner'] : '';
		// Names already on the booking stay possible after they left the settings.
		$allowed_owners = array_merge(
			WP_Booking_Simple_Helpers::parse_owners( get_option( 'wpbsl_owners', '' ) ),
			WP_Booking_Simple_Helpers::parse_owners( isset( $booking->owner ) ? $booking->owner : '' )
		);
		$allowed_owners = array_values( array_unique( $allowed_owners ) );

		$adults   = isset( $post['adults'] ) ? max( 1, absint( $post['adults'] ) ) : (int) $booking->adults;
		$children = WP_Booking_Simple_Helpers::read_children( $post );
		if ( null === $children ) {
			$children = WP_Booking_Simple_Helpers::split_kids( $booking->kids, isset( $booking->child_groups ) ? (string) $booking->child_groups : '' );
		}

		$new = array(
			'first_name'       => isset( $post['first_name'] ) ? sanitize_text_field( $post['first_name'] ) : $booking->first_name,
			'last_name'        => isset( $post['last_name'] ) ? sanitize_text_field( $post['last_name'] ) : $booking->last_name,
			'email'            => $email,
			'phone'            => isset( $post['phone'] ) ? sanitize_text_field( $post['phone'] ) : $booking->phone,
			'check_in'         => $check_in,
			'check_out'        => $check_out,
			'adults'           => $adults,
			'kids'             => array_sum( $children ),
			'child_groups'     => WP_Booking_Simple_Helpers::encode_children( $children ),
			'owner'            => WP_Booking_Simple_Helpers::clean_owners( $owner, $allowed_owners ),
			'visitors_welcome' => ( isset( $post['visitors_welcome'] ) && '1' === (string) $post['visitors_welcome'] ) ? 1 : 0,
			'total_price'      => isset( $post['total_price'] ) ? max( 0, floatval( $post['total_price'] ) ) : (float) $booking->total_price,
			'status'           => WP_Booking_Simple_Helpers::is_valid_status( $status ) ? $status : $booking->status,
			'payment_status'   => array_key_exists( $payment_status, WP_Booking_Simple_Helpers::payment_statuses() ) ? $payment_status : 'unpaid',
			'payment_method'   => array_key_exists( $payment_method, WP_Booking_Simple_Helpers::payment_methods() ) ? $payment_method : '',
			'amount_paid'      => isset( $post['amount_paid'] ) ? max( 0, floatval( $post['amount_paid'] ) ) : (float) $booking->amount_paid,
			'notes'            => isset( $post['notes'] ) ? sanitize_textarea_field( $post['notes'] ) : $booking->notes,
		);

		$paid_on        = isset( $post['paid_on'] ) ? sanitize_text_field( $post['paid_on'] ) : ( isset( $booking->paid_on ) ? (string) $booking->paid_on : '' );
		$new['paid_on'] = WP_Booking_Simple_Helpers::paid_on( $paid_on, $new['amount_paid'], (float) $booking->amount_paid, current_time( 'Y-m-d' ) );

		// Guests per night: corrected numbers from the editor, or the stored
		// ones trimmed to the (possibly changed) dates.
		$nightly_raw = isset( $post['nightly'] ) && is_array( $post['nightly'] ) ? $post['nightly'] : ( isset( $booking->nightly_guests ) ? (string) $booking->nightly_guests : '' );
		$new         = array_merge( $new, WP_Booking_Simple_Helpers::nightly_fields( (object) $new, $nightly_raw ) );

		$rule_error = WP_Booking_Simple_Helpers::nightly_rule_error( WP_Booking_Simple_Helpers::nightly_guests( (object) $new ), absint( get_option( 'wpbsl_chalet_capacity', 10 ) ) );
		if ( '' !== $rule_error ) {
			wp_send_json_error( array( 'message' => $rule_error ) );
		}

		if ( '' === trim( $new['first_name'] . $new['last_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a name.', 'wp-booking-simple' ) ) );
		}

		if ( $is_new ) {
			$this->create_from_admin( $new, ! empty( $post['notify_guest'] ) );
		}

		$changes = WP_Booking_Simple_Helpers::compute_changes( $booking, $new );

		wp_booking_simple()->database->update_booking( $id, $new );

		if ( ! empty( $changes ) ) {
			wp_booking_simple()->database->insert_history( $id, $changes, $this->current_actor() );
		}

		// Email the guest if an admin edit cancelled the booking.
		if ( 'cancelled' === $new['status'] && 'cancelled' !== $booking->status && '' !== $email ) {
			wp_booking_simple()->email->send_booking_cancellation( wp_booking_simple()->database->get_booking( $id ) );
		}

		wp_send_json_success(
			array(
				'message' => empty( $changes ) ? __( 'No changes to save.', 'wp-booking-simple' ) : __( 'Booking updated.', 'wp-booking-simple' ),
				'booking' => wp_booking_simple()->database->get_booking( $id ),
				'history' => $this->format_history( wp_booking_simple()->database->get_history( $id ) ),
			)
		);
	}

	/**
	 * Save a booking entered by an administrator and end the request.
	 *
	 * @param array $data   Checked booking fields.
	 * @param bool  $notify Email the confirmation to the guest.
	 */
	private function create_from_admin( $data, $notify ) {
		$database = wp_booking_simple()->database;
		$unseen   = WP_Booking_Simple_Admin_Bar::new_ids();
		$id       = $database->insert_booking( $data );

		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Failed to create booking. Please try again.', 'wp-booking-simple' ) ) );
		}

		$database->insert_history( $id, array( 'status' => array( 'from' => '', 'to' => $data['status'] ) ), $this->current_actor() );

		// A booking you add yourself is not news to you.
		if ( ! $unseen ) {
			WP_Booking_Simple_Admin_Bar::mark_seen( array( (int) $id ), array( (int) $id ) );
		}

		$booking = $database->get_booking( $id );
		if ( $notify && is_email( $booking->email ) ) {
			wp_booking_simple()->email->send_booking_confirmation( $booking, true );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Booking created.', 'wp-booking-simple' ),
				'booking' => $booking,
				'history' => $this->format_history( $database->get_history( $id ) ),
			)
		);
	}

	/**
	 * Send a payment-reminder email to the guest (admin).
	 */
	public function send_payment_reminder() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$booking = $id ? wp_booking_simple()->database->get_booking( $id ) : null;

		if ( ! $booking ) {
			wp_send_json_error( array( 'message' => __( 'Booking not found.', 'wp-booking-simple' ) ) );
		}

		if ( ! is_email( $booking->email ) ) {
			wp_send_json_error( array( 'message' => __( 'This booking has no valid email address.', 'wp-booking-simple' ) ) );
		}

		$sent = wp_booking_simple()->email->send_payment_reminder( $booking );

		if ( $sent ) {
			wp_send_json_success( array( 'message' => __( 'Payment reminder sent.', 'wp-booking-simple' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'The reminder could not be sent. Check your email settings.', 'wp-booking-simple' ) ) );
	}

	/**
	 * Email one person the overview of their unpaid bookings of a year (admin).
	 * The list is worked out anew, so it is right even if the page was open
	 * for a while.
	 */
	public function send_open_overview() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$year  = isset( $_POST['year'] ) ? absint( $_POST['year'] ) : 0;
		$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? strtolower( sanitize_email( wp_unslash( $_POST['email'] ) ) ) : '';
		$found = null;

		if ( $year && is_email( $email ) ) {
			$bookings = WP_Booking_Simple_Admin::of_year( wp_booking_simple()->database->get_bookings(), $year );
			foreach ( WP_Booking_Simple_Stats::open_by_email( WP_Booking_Simple_Stats::payments( $bookings, current_time( 'Y-m-d' ) ) ) as $person ) {
				if ( $email === $person['email'] ) {
					$found = $person;
				}
			}
		}

		if ( ! $found ) {
			wp_send_json_error( array( 'message' => __( 'Nothing is unpaid here any more. Please reload the page.', 'wp-booking-simple' ) ) );
		}

		if ( ! wp_booking_simple()->email->send_open_overview( $found, $year ) ) {
			wp_send_json_error( array( 'message' => __( 'The overview could not be sent. Check your email settings.', 'wp-booking-simple' ) ) );
		}

		$sent                                             = (array) get_option( 'wpbsl_open_sent', array() );
		$sent[ WP_Booking_Simple_Admin::open_key( $year, $email ) ] = time();
		arsort( $sent );
		update_option( 'wpbsl_open_sent', array_slice( $sent, 0, 500, true ), false );

		/* translators: %s: recipient email address */
		wp_send_json_success( array( 'message' => sprintf( __( 'Sent to %s.', 'wp-booking-simple' ), $email ) ) );
	}

	/**
	 * Hourly request counter for this visitor. Visitors are told apart by a
	 * salted hash of their IP (REMOTE_ADDR only: forwarded headers can be
	 * forged); nothing personal is stored.
	 *
	 * @param string $bucket Kind of request.
	 * @return string Transient key.
	 */
	private function rate_key( $bucket ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return 'wpbsl_rl_' . $bucket . '_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * Whether this visitor has used up the hourly allowance. Logged-in admins
	 * are never limited.
	 *
	 * @param string $bucket Kind of request.
	 * @param int    $max    Allowed per hour (0 = no limit).
	 * @return bool
	 */
	private function rate_limited( $bucket, $max ) {
		if ( $max <= 0 || current_user_can( 'manage_options' ) ) {
			return false;
		}

		return (int) get_transient( $this->rate_key( $bucket ) ) >= $max;
	}

	/**
	 * Count one use for this visitor.
	 *
	 * @param string $bucket Kind of request.
	 */
	private function rate_hit( $bucket ) {
		$key = $this->rate_key( $bucket );
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}

	/**
	 * Hand out a fresh frontend nonce. Pages are often served from a page
	 * cache for longer than a nonce lives; the script asks for a current one
	 * so the calendar and the form keep working on cached pages.
	 */
	public function refresh_nonce() {
		nocache_headers();
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'wp-booking-simple-frontend' ) ) );
	}

	/**
	 * Current actor label for history entries.
	 *
	 * @return string
	 */
	private function current_actor() {
		$user = wp_get_current_user();
		return ( $user && $user->exists() ) ? $user->display_name : __( 'System', 'wp-booking-simple' );
	}

	/**
	 * Turn raw history rows into display-ready data for the editor.
	 *
	 * @param array $rows History rows.
	 * @return array
	 */
	private function format_history( $rows ) {
		$labels = WP_Booking_Simple_Helpers::tracked_fields();
		$out    = array();

		foreach ( (array) $rows as $row ) {
			$changes = json_decode( $row->changes, true );
			if ( ! is_array( $changes ) ) {
				continue;
			}

			$items = array();
			foreach ( $changes as $field => $pair ) {
				$items[] = array(
					'label' => isset( $labels[ $field ] ) ? $labels[ $field ] : $field,
					'from'  => $this->format_field_value( $field, isset( $pair['from'] ) ? $pair['from'] : '' ),
					'to'    => $this->format_field_value( $field, isset( $pair['to'] ) ? $pair['to'] : '' ),
				);
			}

			$out[] = array(
				'changed_at' => date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->changed_at ) ),
				'changed_by' => $row->changed_by ? $row->changed_by : __( 'System', 'wp-booking-simple' ),
				'items'      => $items,
			);
		}

		return $out;
	}

	/**
	 * Human-format a single field value for the history view.
	 *
	 * @param string $field Field name.
	 * @param string $value Raw value.
	 * @return string
	 */
	private function format_field_value( $field, $value ) {
		$currency = get_option( 'wpbsl_currency', 'CHF' );

		switch ( $field ) {
			case 'status':
				$map = WP_Booking_Simple_Helpers::status_labels();
				return isset( $map[ $value ] ) ? $map[ $value ] : (string) $value;
			case 'payment_status':
				$map = WP_Booking_Simple_Helpers::payment_statuses();
				return isset( $map[ $value ] ) ? $map[ $value ] : (string) $value;
			case 'payment_method':
				$map = WP_Booking_Simple_Helpers::payment_methods();
				return isset( $map[ $value ] ) ? $map[ $value ] : '—';
			case 'visitors_welcome':
				return $value ? __( 'Yes', 'wp-booking-simple' ) : __( 'No', 'wp-booking-simple' );
			case 'total_price':
			case 'amount_paid':
				return number_format( (float) $value, 2 ) . ' ' . $currency;
			case 'nightly_guests':
				$map = json_decode( (string) $value, true );
				if ( ! is_array( $map ) || ! $map ) {
					return __( 'as booked', 'wp-booking-simple' );
				}
				$parts = array();
				foreach ( $map as $night => $row ) {
					$who     = array(
						'adults'       => (int) $row[0],
						'kids'         => (int) $row[1],
						'child_groups' => isset( $row[2] ) ? wp_json_encode( $row[2] ) : '',
					);
					$parts[] = gmdate( _x( 'j.n.', 'short date in the per-night guest summary', 'wp-booking-simple' ), strtotime( $night ) ) . ' ' . WP_Booking_Simple_Helpers::guests_label( $who );
				}
				return implode( ' · ', $parts );
			case 'child_groups':
				$map    = json_decode( (string) $value, true );
				$groups = WP_Booking_Simple_Helpers::configured_child_groups();
				$parts  = array();
				foreach ( is_array( $map ) ? $map : array() as $key => $n ) {
					$parts[] = (int) $n . ' × ' . ( isset( $groups[ $key ] ) ? $groups[ $key ]['label'] : $key );
				}
				return $parts ? implode( ', ', $parts ) : '—';
			case 'check_in':
			case 'check_out':
				return $value ? date_i18n( get_option( 'date_format' ), strtotime( $value ) ) : '—';
			default:
				return ( '' === (string) $value ) ? '—' : (string) $value;
		}
	}

	/**
	 * Delete booking (admin).
	 */
	public function delete_booking() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid booking ID.', 'wp-booking-simple' ) ) );
		}

		$result = wp_booking_simple()->database->delete_booking( $id );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Booking deleted successfully.', 'wp-booking-simple' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to delete booking.', 'wp-booking-simple' ) ) );
		}
	}

	/**
	 * Validate a requested stay against the configured booking rules.
	 *
	 * @param string $check_in  Check-in date (Y-m-d).
	 * @param string $check_out Check-out date (Y-m-d).
	 * @return string Error message, or empty string when the stay is allowed.
	 */
	private function validate_booking_rules( $check_in, $check_out ) {
		$min_nights       = max( 1, absint( get_option( 'wpbsl_min_nights', 1 ) ) );
		$max_nights       = absint( get_option( 'wpbsl_max_nights', 0 ) );
		$min_advance_days = absint( get_option( 'wpbsl_min_advance_days', 0 ) );
		$max_advance_days = absint( get_option( 'wpbsl_max_advance_days', 0 ) );

		$nights = WP_Booking_Simple_Helpers::calculate_nights( $check_in, $check_out );

		if ( $nights < $min_nights ) {
			return sprintf(
				/* translators: %d: Minimum number of nights */
				_n( 'A minimum stay of %d night is required.', 'A minimum stay of %d nights is required.', $min_nights, 'wp-booking-simple' ),
				$min_nights
			);
		}

		if ( $max_nights > 0 && $nights > $max_nights ) {
			return sprintf(
				/* translators: %d: Maximum number of nights */
				_n( 'The maximum stay is %d night.', 'The maximum stay is %d nights.', $max_nights, 'wp-booking-simple' ),
				$max_nights
			);
		}

		if ( ! WP_Booking_Simple_Helpers::is_within_booking_window( $check_in, $min_advance_days, $max_advance_days ) ) {
			if ( $min_advance_days > 0 && WP_Booking_Simple_Helpers::days_until( $check_in ) < $min_advance_days ) {
				return sprintf(
					/* translators: %d: Minimum advance days */
					_n( 'Bookings must be made at least %d day in advance.', 'Bookings must be made at least %d days in advance.', $min_advance_days, 'wp-booking-simple' ),
					$min_advance_days
				);
			}

			return sprintf(
				/* translators: %d: Maximum advance days */
				__( 'Bookings can only be made up to %d days ahead.', 'wp-booking-simple' ),
				$max_advance_days
			);
		}

		return '';
	}

	/**
	 * The adults and children sent with the booking form. With the kids field
	 * switched off there are no kids, so the quoted price matches the booking.
	 *
	 * @param int $adults Adults.
	 * @return array array( 'children' => group key => number, 'fields' => adults, kids, child_groups ).
	 */
	private function requested_party( $adults ) {
		$children = array();
		if ( WP_Booking_Simple_Helpers::shows_field( 'kids' ) ) {
			$children = WP_Booking_Simple_Helpers::read_children( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; reduced to whole numbers.
			$children = null === $children ? array() : $children;
		}

		return array(
			'children' => $children,
			'fields'   => array(
				'adults'       => $adults,
				'kids'         => array_sum( $children ),
				'child_groups' => WP_Booking_Simple_Helpers::encode_children( $children ),
			),
		);
	}

	/**
	 * Update a booking status (admin).
	 */
	public function update_status() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';

		if ( ! $id || ! WP_Booking_Simple_Helpers::is_valid_status( $status ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'wp-booking-simple' ) ) );
		}

		$booking = wp_booking_simple()->database->get_booking( $id );

		if ( ! $booking ) {
			wp_send_json_error( array( 'message' => __( 'Booking not found.', 'wp-booking-simple' ) ) );
		}

		$result = wp_booking_simple()->database->update_booking( $id, array( 'status' => $status ) );

		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to update booking status.', 'wp-booking-simple' ) ) );
		}

		if ( $status !== $booking->status ) {
			wp_booking_simple()->database->insert_history(
				$id,
				array( 'status' => array( 'from' => (string) $booking->status, 'to' => $status ) ),
				$this->current_actor()
			);
		}

		// Notify the guest when their booking is cancelled by an admin.
		if ( 'cancelled' === $status && 'cancelled' !== $booking->status && is_email( $booking->email ) ) {
			wp_booking_simple()->email->send_booking_cancellation( $booking );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Booking status updated.', 'wp-booking-simple' ),
				'status'  => $status,
				'label'   => WP_Booking_Simple_Helpers::status_labels()[ $status ],
			)
		);
	}

	/**
	 * Send a test email so the admin can verify delivery (e.g. Gmail SMTP).
	 */
	public function send_test_email() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$to = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : get_option( 'admin_email' );

		$result = wp_booking_simple()->email->send_test_email( $to );

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}

		wp_send_json_error( array( 'message' => $result['message'] ) );
	}

	/**
	 * Send one email type with an example booking (admin).
	 */
	public function send_preview() {
		check_ajax_referer( 'wp-booking-simple-admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'wp-booking-simple' ) ) );
		}

		$to   = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';

		if ( ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address to send the test to.', 'wp-booking-simple' ) ) );
		}

		if ( wp_booking_simple()->email->send_preview( $type, $to ) ) {
			/* translators: %s: recipient email address */
			wp_send_json_success( array( 'message' => sprintf( __( 'Preview sent to %s.', 'wp-booking-simple' ), $to ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'The preview could not be sent. Check your email settings.', 'wp-booking-simple' ) ) );
	}

	/**
	 * Get calendar availability for frontend widget.
	 */
	public function get_calendar_availability() {
		check_ajax_referer( 'wp-booking-simple-frontend', 'nonce' );

		$range = WP_Booking_Simple_Helpers::calendar_range(
			isset( $_GET['start'] ) ? sanitize_text_field( wp_unslash( $_GET['start'] ) ) : '',
			isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : ''
		);

		if ( ! $range ) {
			wp_send_json_error( array( 'message' => __( 'Invalid date range.', 'wp-booking-simple' ) ) );
		}

		list( $start, $end ) = $range;

		$bookings = wp_booking_simple()->database->get_bookings_for_calendar( $start, $end );

		// Visitors only learn which days are taken: no ids, names or details.
		$events = array();
		foreach ( $bookings as $booking ) {
			$events[] = array(
				'id'    => 'b-' . $booking->check_in,
				'title' => __( 'Booked', 'wp-booking-simple' ),
				'start' => $booking->check_in,
				'end'   => gmdate( 'Y-m-d', strtotime( $booking->check_out . ' +1 day' ) ),
				'display' => 'background',
			);
		}

		// Imported calendars show up as booked days too.
		foreach ( WP_Booking_Simple_Ical::blocked_ranges() as $range ) {
			if ( $range[0] < $end && $range[1] > $start ) {
				$events[] = array(
					'id'              => 'ical-' . $range[0],
					'title'           => __( 'Booked', 'wp-booking-simple' ),
					'start'           => $range[0],
					'end'             => gmdate( 'Y-m-d', strtotime( $range[1] . ' +1 day' ) ),
					'display'         => 'background',
				);
			}
		}

		wp_send_json_success( $events );
	}
}
