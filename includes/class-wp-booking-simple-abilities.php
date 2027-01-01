<?php
/**
 * WordPress Abilities API integration.
 *
 * Exposes the plugin's settings, email templates and bookings as abilities so
 * AI tools such as WPVibe (and anything else that speaks the Abilities API or
 * its REST endpoints) can read and change them through the plugin's own
 * validation instead of editing options or database rows directly.
 *
 * Every ability requires the manage_options capability. Secrets (the SMTP
 * password) are neither readable nor writable here.
 *
 * @package WP_Booking_Simple
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's abilities (WordPress 6.9+; a no-op on older versions).
 */
class WP_Booking_Simple_Abilities {

	const CATEGORY = 'wp-booking-simple';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Settings that may be read and written, with the type used to sanitise them.
	 *
	 * Types: text, textarea, html, email, int, float, bool, url, child_groups
	 * (list of {label, price, beds, default, key}).
	 *
	 * @return array Option name => type.
	 */
	public static function settings_schema() {
		$settings = array(
			'wpbsl_price_adult'              => 'float',
			'wpbsl_price_kid'                => 'float',
			'wpbsl_price_min'                => 'float',
			'wpbsl_child_groups'             => 'child_groups',
			'wpbsl_currency'                 => 'text',
			'wpbsl_chalet_capacity'          => 'int',
			'wpbsl_min_nights'               => 'int',
			'wpbsl_max_nights'               => 'int',
			'wpbsl_min_advance_days'         => 'int',
			'wpbsl_max_advance_days'         => 'int',
			'wpbsl_default_adults'           => 'int',
			'wpbsl_default_kids'             => 'int',
			'wpbsl_owners'                   => 'textarea',
			'wpbsl_auto_confirm'             => 'bool',
			'wpbsl_require_phone'            => 'bool',
			'wpbsl_require_owner'            => 'bool',
			'wpbsl_require_last_name'        => 'bool',
			'wpbsl_require_visitors'         => 'bool',
			'wpbsl_require_notes'            => 'bool',
			'wpbsl_show_last_name'           => 'bool',
			'wpbsl_show_phone'               => 'bool',
			'wpbsl_show_kids'                => 'bool',
			'wpbsl_show_owner'               => 'bool',
			'wpbsl_show_visitors'            => 'bool',
			'wpbsl_show_notes'               => 'bool',
			'wpbsl_color_scheme'             => 'text',
			'wpbsl_form_of_address'          => 'form_of_address',
			'wpbsl_tooltip'                  => 'textarea',
			'wpbsl_email_from'               => 'email',
			'wpbsl_email_from_name'          => 'text',
			'wpbsl_admin_notification_email' => 'email',
			'wpbsl_event_location'           => 'text',
			'wpbsl_qr_enabled'               => 'bool',
			'wpbsl_qr_creditor_name'         => 'text',
			'wpbsl_qr_creditor_address'      => 'text',
			'wpbsl_qr_creditor_city'         => 'text',
			'wpbsl_qr_creditor_country'      => 'text',
			'wpbsl_qr_creditor_iban'         => 'text',
			'wpbsl_qr_bank_name'             => 'text',
			'wpbsl_qr_twint_label'           => 'text',
			'wpbsl_qr_twint_paylink'         => 'url',
		);

		foreach ( array_keys( WP_Booking_Simple_Email::automatic() ) as $slug ) {
			$settings[ 'wpbsl_mail_' . $slug . '_enabled' ] = 'bool';
		}
		foreach ( array_keys( WP_Booking_Simple_Scheduler::types() ) as $slug ) {
			$settings[ 'wpbsl_mail_' . $slug . '_days' ] = 'int';
			$settings[ 'wpbsl_mail_' . $slug . '_hour' ] = 'int';
		}

		foreach ( array( 'confirmation', 'cancellation', 'reminder', 'open', 'admin', 'arrival', 'departure' ) as $slug ) {
			$settings[ 'wpbsl_email_' . $slug . '_subject' ] = 'text';
			$settings[ 'wpbsl_email_' . $slug . '_body' ]    = 'html';
		}

		return $settings;
	}

	/**
	 * Booking fields an ability may change.
	 *
	 * @return array Column => type.
	 */
	public static function booking_fields() {
		return array(
			'status'         => 'status',
			'owner'          => 'text',
			'notes'          => 'textarea',
			'payment_status' => 'payment_status',
			'payment_method' => 'text',
			'amount_paid'    => 'float',
			'total_price'    => 'float',
			'paid_on'        => 'text',
		);
	}

	/**
	 * Register the ability category.
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'WP Booking Simple', 'wp-booking-simple' ),
				'description' => __( 'Bookings, settings and email templates of WP Booking Simple.', 'wp-booking-simple' ),
			)
		);
	}

	/**
	 * Permission check shared by every ability.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register the abilities.
	 */
	public function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$common = array(
			'category'            => self::CATEGORY,
			'permission_callback' => array( $this, 'can_manage' ),
		);

		wp_register_ability(
			'wp-booking-simple/get-settings',
			array_merge(
				$common,
				array(
					'label'               => __( 'Get booking settings', 'wp-booking-simple' ),
					'description'         => __( 'Returns prices, stay rules, form fields, payment details and email templates (subjects and bodies).', 'wp-booking-simple' ),
					'input_schema'        => array(
						'type'       => 'object',
						'properties' => array(),
					),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => array( $this, 'get_settings' ),
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array( 'readonly' => true ),
					),
				)
			)
		);

		wp_register_ability(
			'wp-booking-simple/update-settings',
			array_merge(
				$common,
				array(
					'label'               => __( 'Update booking settings', 'wp-booking-simple' ),
					'description'         => __( 'Changes one or more settings or email templates. Pass only the options to change, keyed by option name (see get-settings). Unknown options are rejected.', 'wp-booking-simple' ),
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array(
							'settings' => array(
								'type'                 => 'object',
								'additionalProperties' => true,
							),
						),
						'required'             => array( 'settings' ),
					),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => array( $this, 'update_settings' ),
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					),
				)
			)
		);

		wp_register_ability(
			'wp-booking-simple/list-bookings',
			array_merge(
				$common,
				array(
					'label'               => __( 'List bookings', 'wp-booking-simple' ),
					'description'         => __( 'Lists bookings, optionally filtered by status (pending, confirmed, cancelled) and a date range (YYYY-MM-DD).', 'wp-booking-simple' ),
					'input_schema'        => array(
						'type'       => 'object',
						'properties' => array(
							'status'    => array( 'type' => 'string' ),
							'date_from' => array( 'type' => 'string' ),
							'date_to'   => array( 'type' => 'string' ),
							'limit'     => array( 'type' => 'integer', 'default' => 50 ),
						),
					),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => array( $this, 'list_bookings' ),
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array( 'readonly' => true ),
					),
				)
			)
		);

		wp_register_ability(
			'wp-booking-simple/update-booking',
			array_merge(
				$common,
				array(
					'label'               => __( 'Update a booking', 'wp-booking-simple' ),
					'description'         => __( 'Changes a booking: status (pending, confirmed, cancelled), owner, notes, payment_status, payment_method, amount_paid, paid_on (YYYY-MM-DD), total_price, and nightly_guests (people who actually stayed each night: {"YYYY-MM-DD": {"adults": n, "kids": n}} or, with age groups, {"adults": n, "children": {"group key": n}}}; the price is recalculated from the current rates, and the global rules apply: at least one adult and at most the capacity per night). Cancelling emails the guest and the change is recorded in the booking history.', 'wp-booking-simple' ),
					'input_schema'        => array(
						'type'       => 'object',
						'properties' => array(
							'id'             => array( 'type' => 'integer' ),
							'status'         => array( 'type' => 'string' ),
							'owner'          => array( 'type' => 'string' ),
							'notes'          => array( 'type' => 'string' ),
							'payment_status' => array( 'type' => 'string' ),
							'payment_method' => array( 'type' => 'string' ),
							'amount_paid'    => array( 'type' => 'number' ),
							'total_price'    => array( 'type' => 'number' ),
							'paid_on'        => array( 'type' => 'string' ),
							'nightly_guests' => array( 'type' => 'object' ),
						),
						'required'   => array( 'id' ),
					),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => array( $this, 'update_booking' ),
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					),
				)
			)
		);

		if ( ! WP_Booking_Simple_Importer::available() ) {
			return;
		}

		wp_register_ability(
			'wp-booking-simple/import-wpbs',
			array_merge(
				$common,
				array(
					'label'               => __( 'Import from WP Booking System', 'wp-booking-simple' ),
					'description'         => __( 'Copies the bookings of WP Booking System. Without "confirm": true it only returns a preview. The old data is not changed, nothing is emailed, and bookings already imported are skipped.', 'wp-booking-simple' ),
					'input_schema'        => array(
						'type'       => 'object',
						'properties' => array(
							'confirm'        => array( 'type' => 'boolean', 'default' => false ),
							'include_trash'  => array( 'type' => 'boolean', 'default' => false ),
							'mark_past_paid' => array( 'type' => 'boolean', 'default' => false ),
							'recalc_prices'  => array( 'type' => 'boolean', 'default' => false ),
							'calendar_id'    => array( 'type' => 'integer', 'default' => 0 ),
						),
					),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => array( $this, 'import_wpbs' ),
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					),
				)
			)
		);
	}

	/**
	 * Ability: preview or run the import from WP Booking System.
	 *
	 * @param array $input Options.
	 * @return array
	 */
	public function import_wpbs( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$opts  = array_merge(
			WP_Booking_Simple_Importer::default_options(),
			array(
				'include_trash'  => ! empty( $input['include_trash'] ),
				'mark_past_paid' => ! empty( $input['mark_past_paid'] ),
				'recalc_prices'  => ! empty( $input['recalc_prices'] ),
				'calendar_id'    => isset( $input['calendar_id'] ) ? absint( $input['calendar_id'] ) : 0,
			)
		);

		if ( empty( $input['confirm'] ) ) {
			$plan = WP_Booking_Simple_Importer::plan( $opts );
			return array( 'preview' => $plan );
		}

		return array( 'result' => WP_Booking_Simple_Importer::run( $opts ) );
	}

	/**
	 * Sanitise one setting value by type.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Type from settings_schema().
	 * @return mixed
	 */
	public static function sanitize_value( $value, $type ) {
		switch ( $type ) {
			case 'int':
				return absint( $value );
			case 'form_of_address':
				return in_array( $value, array( 'du', 'sie' ), true ) ? $value : '';
			case 'child_groups':
				return WP_Booking_Simple_Helpers::sanitize_child_groups( $value );
			case 'float':
				return max( 0, (float) $value );
			case 'bool':
				return ( true === $value || 1 === (int) $value || 'yes' === $value || 'true' === $value ) ? 1 : 0;
			case 'email':
				return sanitize_email( (string) $value );
			case 'url':
				return esc_url_raw( (string) $value );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'html':
				return wp_kses_post( (string) $value );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Ability: read settings.
	 *
	 * @return array
	 */
	public function get_settings() {
		$out = array();

		foreach ( array_keys( self::settings_schema() ) as $name ) {
			$out[ $name ] = get_option( $name, '' );
		}

		return array( 'settings' => $out );
	}

	/**
	 * Ability: change settings.
	 *
	 * @param array $input Input with a "settings" map.
	 * @return array|WP_Error
	 */
	public function update_settings( $input ) {
		$schema  = self::settings_schema();
		$changes = isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array();

		if ( empty( $changes ) ) {
			return new WP_Error( 'wpbs_no_settings', __( 'No settings given.', 'wp-booking-simple' ) );
		}

		$unknown = array_diff( array_keys( $changes ), array_keys( $schema ) );
		if ( $unknown ) {
			return new WP_Error(
				'wpbs_unknown_settings',
				/* translators: %s: list of option names */
				sprintf( __( 'Unknown or protected settings: %s', 'wp-booking-simple' ), implode( ', ', $unknown ) )
			);
		}

		$updated = array();
		foreach ( $changes as $name => $value ) {
			$clean = self::sanitize_value( $value, $schema[ $name ] );
			update_option( $name, $clean );
			$updated[ $name ] = $clean;
		}

		return array( 'updated' => $updated );
	}

	/**
	 * Shape a booking row for output.
	 *
	 * @param object $booking Booking row.
	 * @return array
	 */
	private function present_booking( $booking ) {
		$row = (array) $booking;
		unset( $row['booking_token'] );

		return $row;
	}

	/**
	 * Ability: list bookings.
	 *
	 * @param array $input Filters.
	 * @return array
	 */
	public function list_bookings( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : '';
		$limit  = isset( $input['limit'] ) ? min( 200, max( 1, absint( $input['limit'] ) ) ) : 50;
		$args   = array(
			'status' => WP_Booking_Simple_Helpers::is_valid_status( $status ) ? $status : '',
			'limit'  => $limit,
		);

		foreach ( array( 'date_from', 'date_to' ) as $key ) {
			if ( ! empty( $input[ $key ] ) && WP_Booking_Simple_Helpers::is_valid_date( $input[ $key ] ) ) {
				$args[ $key ] = $input[ $key ];
			}
		}

		$rows = wp_booking_simple()->database->get_bookings( $args );

		return array(
			'count'    => count( $rows ),
			'bookings' => array_map( array( $this, 'present_booking' ), $rows ),
		);
	}

	/**
	 * Ability: change a booking.
	 *
	 * @param array $input Booking id and the fields to change.
	 * @return array|WP_Error
	 */
	public function update_booking( $input ) {
		$id      = isset( $input['id'] ) ? absint( $input['id'] ) : 0;
		$db      = wp_booking_simple()->database;
		$booking = $id ? $db->get_booking( $id ) : null;

		if ( ! $booking ) {
			return new WP_Error( 'wpbs_not_found', __( 'Booking not found.', 'wp-booking-simple' ) );
		}

		$data = array();
		foreach ( self::booking_fields() as $field => $type ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$value = $input[ $field ];

			if ( 'status' === $type ) {
				$value = sanitize_key( $value );
				if ( ! WP_Booking_Simple_Helpers::is_valid_status( $value ) ) {
					return new WP_Error( 'wpbs_invalid_status', __( 'Invalid request.', 'wp-booking-simple' ) );
				}
			} elseif ( 'payment_status' === $type ) {
				$value = sanitize_key( $value );
				if ( ! isset( WP_Booking_Simple_Helpers::payment_statuses()[ $value ] ) ) {
					return new WP_Error( 'wpbs_invalid_payment_status', __( 'Invalid request.', 'wp-booking-simple' ) );
				}
			} else {
				$value = self::sanitize_value( $value, $type );
			}

			if ( (string) $value !== (string) $booking->$field ) {
				$data[ $field ] = $value;
			}
		}

		// The day of payment follows the amount, as in the editor.
		if ( isset( $data['amount_paid'] ) || isset( $data['paid_on'] ) ) {
			$amount  = isset( $data['amount_paid'] ) ? $data['amount_paid'] : $booking->amount_paid;
			$paid_on = WP_Booking_Simple_Helpers::paid_on( isset( $data['paid_on'] ) ? $data['paid_on'] : $booking->paid_on, $amount, $booking->amount_paid, current_time( 'Y-m-d' ) );
			unset( $data['paid_on'] );
			if ( (string) $paid_on !== (string) $booking->paid_on ) {
				$data['paid_on'] = $paid_on;
			}
		}

		// Actual guests per night: same rules and price logic as the editor.
		if ( isset( $input['nightly_guests'] ) && is_array( $input['nightly_guests'] ) ) {
			$fields = WP_Booking_Simple_Helpers::nightly_fields( $booking, $input['nightly_guests'] );
			$probe  = (object) array_merge( (array) $booking, $fields );
			$error  = WP_Booking_Simple_Helpers::nightly_rule_error( WP_Booking_Simple_Helpers::nightly_guests( $probe ), absint( get_option( 'wpbsl_chalet_capacity', 10 ) ) );
			if ( '' !== $error ) {
				return new WP_Error( 'wpbs_invalid_guests', $error );
			}
			$fields['total_price'] = WP_Booking_Simple_Helpers::current_price( $probe );
			foreach ( WP_Booking_Simple_Helpers::compute_changes( $booking, $fields ) as $field => $pair ) {
				$data[ $field ] = $fields[ $field ];
			}
		}

		if ( empty( $data ) ) {
			return array( 'id' => $id, 'changed' => array() );
		}

		if ( false === $db->update_booking( $id, $data ) ) {
			return new WP_Error( 'wpbs_update_failed', __( 'Failed to update booking status.', 'wp-booking-simple' ) );
		}

		$changes = array();
		foreach ( $data as $field => $value ) {
			$changes[ $field ] = array(
				'from' => isset( $booking->$field ) ? (string) $booking->$field : '',
				'to'   => (string) $value,
			);
		}
		$user = wp_get_current_user();
		$db->insert_history( $id, $changes, $user && $user->exists() ? $user->display_name : 'api' );

		if ( isset( $data['status'] ) && 'cancelled' === $data['status'] ) {
			wp_booking_simple()->email->send_booking_cancellation( $booking );
		}

		return array(
			'id'      => $id,
			'changed' => $changes,
		);
	}
}
