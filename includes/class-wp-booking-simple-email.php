<?php
/**
 * Email class for sending booking notifications
 *
 * @package WP_Booking_Simple
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Email Class
 */
class WP_Booking_Simple_Email {

	/**
	 * True while a preview is being sent: subjects get a marker and no
	 * copy goes to the admin.
	 *
	 * @var bool
	 */
	private $preview = false;

	/**
	 * Email types that can be previewed, with their labels.
	 *
	 * @return array
	 */
	public static function preview_types() {
		return array(
			'confirmation' => __( 'Booking confirmation', 'wp-booking-simple' ),
			'admin'        => __( 'Admin notification', 'wp-booking-simple' ),
			'cancellation' => __( 'Cancellation', 'wp-booking-simple' ),
			'reminder'     => __( 'Payment reminder', 'wp-booking-simple' ),
			'arrival'      => __( 'Arrival reminder', 'wp-booking-simple' ),
			'departure'    => __( 'Departure note', 'wp-booking-simple' ),
			'open'         => __( 'Overview of unpaid bookings', 'wp-booking-simple' ),
		);
	}

	/**
	 * The automatic emails that can be switched on and off one by one
	 * (option `wpbsl_mail_{slug}_enabled`). Emails an admin sends by hand, such
	 * as payment reminders, need no switch.
	 *
	 * @return array Slug => label, to (guest|admin), when, default (0|1).
	 */
	public static function automatic() {
		return array(
			'confirmation' => array(
				'label'   => __( 'Booking confirmation', 'wp-booking-simple' ),
				'to'      => 'guest',
				'when'    => __( 'right after the booking', 'wp-booking-simple' ),
				'default' => 1,
			),
			'cancellation' => array(
				'label'   => __( 'Cancellation', 'wp-booking-simple' ),
				'to'      => 'guest',
				'when'    => __( 'when a booking is cancelled', 'wp-booking-simple' ),
				'default' => 1,
			),
			'arrival'      => array(
				'label'   => __( 'Arrival reminder', 'wp-booking-simple' ),
				'to'      => 'guest',
				'when'    => __( 'some days before check-in', 'wp-booking-simple' ),
				'default' => 0,
			),
			'departure'    => array(
				'label'   => __( 'Departure note', 'wp-booking-simple' ),
				'to'      => 'guest',
				'when'    => __( 'some days before check-out', 'wp-booking-simple' ),
				'default' => 0,
			),
			'admin'        => array(
				'label'   => __( 'New booking', 'wp-booking-simple' ),
				'to'      => 'admin',
				'when'    => __( 'right after the booking', 'wp-booking-simple' ),
				'default' => 1,
			),
			'nights'       => array(
				'label'   => __( 'Guests per night updated', 'wp-booking-simple' ),
				'to'      => 'admin',
				'when'    => __( 'when a guest corrects the numbers', 'wp-booking-simple' ),
				'default' => 1,
			),
		);
	}

	/**
	 * Whether an automatic email is switched on.
	 *
	 * @param string $slug Key of automatic().
	 * @return bool
	 */
	public static function is_on( $slug ) {
		$all = self::automatic();

		return isset( $all[ $slug ] ) && (bool) get_option( 'wpbsl_mail_' . $slug . '_enabled', $all[ $slug ]['default'] );
	}

	/**
	 * An example booking for previews: a week from next month, the current
	 * rates, nothing paid yet. Never stored.
	 *
	 * @param string $email Recipient of the preview.
	 * @return object
	 */
	public static function sample_booking( $email ) {
		$owners    = WP_Booking_Simple_Helpers::parse_owners( get_option( 'wpbsl_owners', '' ) );
		$check_in  = gmdate( 'Y-m-d', strtotime( '+30 days' ) );
		$check_out = gmdate( 'Y-m-d', strtotime( '+37 days' ) );
		$adults    = 4;
		$groups    = array_keys( WP_Booking_Simple_Helpers::child_groups() );
		$children  = WP_Booking_Simple_Helpers::encode_children( array( $groups[0] => 1 ) );

		$booking = (object) array(
			'id'               => 0,
			'booking_token'    => str_repeat( '0', 64 ),
			'first_name'       => 'Anna',
			'last_name'        => 'Muster',
			'email'            => $email,
			'phone'            => '+41 79 000 00 00',
			'check_in'         => $check_in,
			'check_out'        => $check_out,
			'adults'           => $adults,
			'kids'             => 1,
			'child_groups'     => $children,
			'owner'            => $owners ? implode( ', ', array_slice( $owners, 0, 1 ) ) : '',
			'visitors_welcome' => 1,
			'total_price'      => 0,
			'status'           => 'confirmed',
			'payment_status'   => 'unpaid',
			'payment_method'   => '',
			'amount_paid'      => 0,
			'notes'            => __( 'We arrive in the evening.', 'wp-booking-simple' ),
			'created_at'       => current_time( 'mysql' ),
		);

		$booking->total_price = WP_Booking_Simple_Helpers::current_price( $booking );

		return $booking;
	}

	/**
	 * Send one email type with the example booking to the given address.
	 *
	 * @param string $type Key of preview_types().
	 * @param string $to   Recipient.
	 * @return bool
	 */
	private function do_send_preview( $type, $to ) {
		if ( ! is_email( $to ) || ! array_key_exists( $type, self::preview_types() ) ) {
			return false;
		}

		$booking       = self::sample_booking( $to );
		$this->preview = true;

		switch ( $type ) {
			case 'admin':
				$filter = static function () use ( $to ) {
					return $to;
				};
				add_filter( 'pre_option_wpbsl_admin_notification_email', $filter );
				$sent = $this->send_admin_notification( $booking );
				remove_filter( 'pre_option_wpbsl_admin_notification_email', $filter );
				break;
			case 'cancellation':
				$booking->status = 'cancelled';
				$sent            = $this->send_booking_cancellation( $booking );
				break;
			case 'reminder':
				$sent = $this->send_payment_reminder( $booking );
				break;
			case 'arrival':
				$sent = $this->send_arrival_reminder( $booking );
				break;
			case 'departure':
				$sent = $this->send_departure_reminder( $booking );
				break;
			case 'open':
				$second                 = clone $booking;
				$second->check_in       = gmdate( 'Y-m-d', strtotime( $booking->check_in . ' -60 days' ) );
				$second->check_out      = gmdate( 'Y-m-d', strtotime( $second->check_in . ' +2 days' ) );
				$second->total_price    = WP_Booking_Simple_Helpers::current_price( $second );
				$second->payment_status = 'partial';
				$second->amount_paid    = round( $second->total_price / 2, 2 );
				$people                 = WP_Booking_Simple_Stats::open_by_email( WP_Booking_Simple_Stats::payments( array( $second, $booking ), current_time( 'Y-m-d' ) ) );
				$sent                   = $people && $this->send_open_overview( $people[0], (int) substr( $booking->check_in, 0, 4 ) );
				break;
			default:
				$sent = $this->send_booking_confirmation( $booking );
		}

		$this->preview = false;

		return (bool) $sent;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Apply the configured "From" address/name to every email WordPress sends
		// from this site (so even the test email and any fallback path use it).
		add_filter( 'wp_mail_from', array( $this, 'filter_mail_from' ) );
		add_filter( 'wp_mail_from_name', array( $this, 'filter_mail_from_name' ) );

		// Route mail through an external SMTP server (e.g. Gmail) when configured.
		add_action( 'phpmailer_init', array( $this, 'configure_phpmailer' ) );
	}

	/**
	 * Filter the global "From" email address.
	 *
	 * @param string $from Default from address.
	 * @return string
	 */
	public function filter_mail_from( $from ) {
		$configured = get_option( 'wpbsl_email_from', '' );

		return ( $configured && is_email( $configured ) ) ? $configured : $from;
	}

	/**
	 * Filter the global "From" name.
	 *
	 * @param string $name Default from name.
	 * @return string
	 */
	public function filter_mail_from_name( $name ) {
		$configured = get_option( 'wpbsl_email_from_name', '' );

		return $configured ? $configured : $name;
	}

	/**
	 * Configure PHPMailer to send through an external SMTP server.
	 *
	 * Hooked to `phpmailer_init`. When SMTP delivery is enabled in Settings,
	 * this reroutes WordPress mail (including this plugin's notifications)
	 * through the configured server — e.g. Gmail / Google Workspace.
	 *
	 * @param object $phpmailer PHPMailer instance (passed by reference by WP).
	 * @return void
	 */
	public function configure_phpmailer( $phpmailer ) {
		if ( ! (int) get_option( 'wpbsl_smtp_enabled', 0 ) ) {
			return;
		}

		$host = trim( (string) get_option( 'wpbsl_smtp_host', '' ) );

		if ( '' === $host ) {
			// Misconfigured: fall back to the default mail transport rather than failing.
			return;
		}

		$encryption = get_option( 'wpbsl_smtp_encryption', 'tls' );

		$phpmailer->isSMTP();
		$phpmailer->Host        = $host;
		$phpmailer->Port        = (int) get_option( 'wpbsl_smtp_port', 587 );
		$phpmailer->SMTPAuth    = (bool) (int) get_option( 'wpbsl_smtp_auth', 1 );
		$phpmailer->SMTPSecure  = in_array( $encryption, array( 'ssl', 'tls' ), true ) ? $encryption : '';
		$phpmailer->SMTPAutoTLS = ( 'none' !== $encryption );

		if ( $phpmailer->SMTPAuth ) {
			$phpmailer->Username = (string) get_option( 'wpbsl_smtp_username', '' );
			$phpmailer->Password = WP_Booking_Simple_Helpers::decrypt_secret( get_option( 'wpbsl_smtp_password', '' ) );
		}
	}

	/**
	 * Send a test email to verify the current delivery configuration.
	 *
	 * @param string $to Recipient address.
	 * @return array { @type bool $success, @type string $message }
	 */
	private function do_send_test_email( $to ) {
		$to = sanitize_email( $to );

		if ( ! is_email( $to ) ) {
			return array(
				'success' => false,
				'message' => __( 'Please enter a valid email address to send the test to.', 'wp-booking-simple' ),
			);
		}

		// Capture any PHPMailer error so we can surface it to the admin.
		$error_holder = new stdClass();
		$error_holder->message = '';
		$capture = function ( $wp_error ) use ( $error_holder ) {
			$error_holder->message = $wp_error->get_error_message();
		};
		add_action( 'wp_mail_failed', $capture );

		$subject = sprintf(
			/* translators: %s: Site name */
			__( '[%s] Test email from WP Booking Simple', 'wp-booking-simple' ),
			get_bloginfo( 'name' )
		);

		$smtp_on = (int) get_option( 'wpbsl_smtp_enabled', 0 );
		$message = sprintf(
			/* translators: %s: delivery method description */
			__( 'This is a test email from WP Booking Simple. If you received it, your booking notifications are being delivered correctly (%s).', 'wp-booking-simple' ),
			$smtp_on ? sprintf( __( 'via SMTP host %s', 'wp-booking-simple' ), get_option( 'wpbsl_smtp_host', '' ) ) : __( 'via the default WordPress mailer', 'wp-booking-simple' )
		);

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sent    = wp_mail( $to, $subject, '<p>' . esc_html( $message ) . '</p>', $headers );

		remove_action( 'wp_mail_failed', $capture );

		if ( $sent ) {
			return array(
				'success' => true,
				/* translators: %s: recipient email address */
				'message' => sprintf( __( 'Test email sent to %s. Please check the inbox (and spam folder).', 'wp-booking-simple' ), $to ),
			);
		}

		return array(
			'success' => false,
			'message' => $error_holder->message
				? sprintf( __( 'Sending failed: %s', 'wp-booking-simple' ), $error_holder->message )
				: __( 'Sending failed. Check your SMTP settings or install an SMTP plugin.', 'wp-booking-simple' ),
		);
	}

	/**
	 * Build the magic-link URL a guest uses to manage their booking.
	 *
	 * Resolves to the page created on activation; falls back to a
	 * conventional slug if that page is missing.
	 *
	 * @param string $token Booking token.
	 * @return string
	 */
	public function get_manage_url( $token ) {
		$manage_page_id = (int) get_option( 'wpbsl_manage_page_id', 0 );

		if ( $manage_page_id && 'publish' === get_post_status( $manage_page_id ) ) {
			$base = get_permalink( $manage_page_id );
		} else {
			$base = home_url( '/booking-manage/' );
		}

		return add_query_arg( 'token', rawurlencode( $token ), $base );
	}

	/**
	 * Send booking confirmation email.
	 *
	 * @param object $booking Booking object.
	 * @return bool
	 */
	private function do_send_booking_confirmation( $booking, $by_hand = false ) {
		// An admin who enters a booking and ticks "email the guest" wants that
		// one email, whatever the switches say, and no notification about it.
		if ( ! $this->preview && ! $by_hand ) {
			$this->send_admin_notification( $booking );
			if ( ! self::is_on( 'confirmation' ) ) {
				return false;
			}
		}

		$to      = $booking->email;
		$subject = $this->render_subject( 'wpbsl_email_confirmation_subject', $this->default_confirmation_subject(), $booking );
		$body    = $this->compose_body( 'confirmation', $this->default_confirmation_body(), $booking );
		$message = $this->wrap_email( __( 'Booking Confirmation', 'wp-booking-simple' ), $body );

		return $this->send_with_files( 'confirmation', $booking, $to, $subject, $message, $this->build_ics_attachment( $booking ) );
	}

	/**
	 * Send admin notification email for new booking.
	 *
	 * @param object $booking Booking object.
	 * @return bool
	 */
	private function do_send_admin_notification( $booking ) {
		if ( ! $this->preview && ! self::is_on( 'admin' ) ) {
			return false;
		}

		$admin_email = get_option( 'wpbsl_admin_notification_email', get_option( 'admin_email' ) );

		if ( empty( $admin_email ) || ! is_email( $admin_email ) ) {
			return false;
		}

		$to      = $admin_email;
		$subject = $this->render_subject( 'wpbsl_email_admin_subject', $this->default_admin_subject(), $booking );
		$body    = $this->compose_body( 'admin', $this->default_admin_body(), $booking );
		$message = $this->wrap_email( __( 'New Booking Received', 'wp-booking-simple' ), $body );

		// Answering the notification writes straight to the guest.
		$reply = array();
		if ( is_email( $booking->email ) ) {
			$reply[] = 'Reply-To: ' . str_replace( array( "\r", "\n", '"', '<', '>' ), '', trim( $booking->first_name . ' ' . $booking->last_name ) ) . ' <' . $booking->email . '>';
		}

		$attachments = $this->build_ics_attachment( $booking );
		$result      = $this->deliver( $to, $subject, $message, $attachments, $reply );
		$this->cleanup_attachments( $attachments );

		return $result;
	}

	/**
	 * Files the admin chose to attach to one email type.
	 *
	 * Files must live in the uploads folder (pick them from the media library),
	 * have an allowed extension and stay within a size budget. The list can be
	 * limited to bookings that still owe money (a payment QR code, say), and
	 * the `wp_booking_simple_email_attachments` filter has the last word.
	 *
	 * @param string $slug    Template slug: confirmation|cancellation|reminder|arrival|departure.
	 * @param object $booking Booking object.
	 * @return string[] Absolute paths.
	 */
	public function attachment_files( $slug, $booking ) {
		$raw   = (string) get_option( 'wpbsl_email_' . $slug . '_attachments', '' );
		$paths = array();

		if ( '' !== trim( $raw ) && ! ( (int) get_option( 'wpbsl_email_' . $slug . '_attachments_due_only', 0 ) && WP_Booking_Simple_Helpers::amount_due( $booking ) <= 0 ) ) {
			$upload = wp_get_upload_dir();
			$base   = realpath( $upload['basedir'] );
			$bytes  = 0;

			foreach ( preg_split( '/[\r\n]+/', $raw ) as $line ) {
				$path = self::upload_url_to_path( trim( $line ), $upload, $base );
				if ( '' === $path || count( $paths ) >= 5 ) {
					continue;
				}
				$size = (int) filesize( $path );
				if ( $bytes + $size > 10 * MB_IN_BYTES ) {
					continue;
				}
				$bytes   += $size;
				$paths[] = $path;
			}
		}

		return array_values( (array) apply_filters( 'wp_booking_simple_email_attachments', $paths, $slug, $booking ) );
	}

	/**
	 * Resolve a media-library URL to a safe file path, or ''.
	 *
	 * @param string       $url    URL from the settings.
	 * @param array        $upload wp_get_upload_dir() result.
	 * @param string|false $base   Real path of the uploads folder.
	 * @return string
	 */
	public static function upload_url_to_path( $url, array $upload, $base ) {
		if ( '' === $url || false === $base ) {
			return '';
		}
		// Compare without the scheme: the site may have moved from http to https.
		$norm_url  = preg_replace( '#^https?:#i', '', $url );
		$norm_base = preg_replace( '#^https?:#i', '', $upload['baseurl'] );
		if ( 0 !== strpos( $norm_url, $norm_base . '/' ) ) {
			return '';
		}

		$relative = rawurldecode( substr( $norm_url, strlen( $norm_base ) + 1 ) );
		$relative = preg_replace( '/[?#].*$/', '', $relative );
		$real     = realpath( $base . '/' . $relative );
		if ( false === $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) || ! is_file( $real ) ) {
			return '';
		}
		$ext = strtolower( pathinfo( $real, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf', 'ics' ), true ) ) {
			return '';
		}

		return $real;
	}

	/**
	 * Send with the generated temporary files and the chosen attachments;
	 * only the temporary files are deleted afterwards.
	 *
	 * @param string   $slug    Template slug.
	 * @param object   $booking Booking object.
	 * @param string   $to      Recipient.
	 * @param string   $subject Subject.
	 * @param string   $message HTML body.
	 * @param string[] $temp    Temporary generated files (deleted after sending).
	 * @return bool
	 */
	private function send_with_files( $slug, $booking, $to, $subject, $message, array $temp ) {
		$result = $this->deliver( $to, $subject, $message, array_merge( $temp, $this->attachment_files( $slug, $booking ) ) );
		$this->cleanup_attachments( $temp );

		return $result;
	}

	/**
	 * Send an HTML email with a plain-text alternative.
	 *
	 * Mail clients that cannot (or prefer not to) show HTML get a readable
	 * text version, and spam filters rate a multipart message better.
	 *
	 * @param string   $to          Recipient.
	 * @param string   $subject     Subject.
	 * @param string   $message     HTML body.
	 * @param string[] $attachments Attachment paths.
	 * @return bool
	 */
	private function deliver( $to, $subject, $message, $attachments = array(), $extra_headers = array() ) {
		$alt = static function ( $phpmailer ) use ( $message ) {
			$text = preg_replace( '#<(style|head|title)[^>]*>.*?</\1>#is', '', $message );
			$text = preg_replace( '#</t[dh]>#i', ' ', $text );
			$text = preg_replace( '#</(p|div|tr|h[1-6]|li|table)>|<br\s*/?>#i', "\n", $text );
			$text = preg_replace( '#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $text );
			$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
			$text = preg_replace( "/[ \t]+/", ' ', $text );
			$phpmailer->AltBody = trim( preg_replace( "/\n\s*\n+/", "\n\n", $text ) );
		};

		add_action( 'phpmailer_init', $alt );
		$result = wp_mail( $to, $subject, $message, array_merge( $this->mail_headers(), $extra_headers ), $attachments );
		remove_action( 'phpmailer_init', $alt );

		return $result;
	}

	/**
	 * Standard headers for every email this plugin sends.
	 *
	 * @return string[]
	 */
	private function mail_headers() {
		return array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . get_option( 'wpbsl_email_from_name', get_bloginfo( 'name' ) ) . ' <' . get_option( 'wpbsl_email_from', get_option( 'admin_email' ) ) . '>',
		);
	}

	/**
	 * Read a saved template, falling back to the built-in default when blank.
	 *
	 * An empty saved value therefore acts as "reset to default".
	 *
	 * @param string $option_key Option name.
	 * @param string $default    Built-in default.
	 * @return string
	 */
	private function get_template_part( $option_key, $default ) {
		$value = (string) get_option( $option_key, '' );

		return '' !== trim( $value ) ? $value : $default;
	}

	/**
	 * Replace {merge_tags} in a string. Pure and side-effect free.
	 *
	 * @param string $text Template text.
	 * @param array  $vars Map of tag => replacement.
	 * @return string
	 */
	public static function replace_merge_tags( $text, array $vars ) {
		return str_replace( array_keys( $vars ), array_values( $vars ), (string) $text );
	}

	/**
	 * Build the merge-tag map for a booking. Text values are escaped so
	 * guest-supplied data cannot inject markup into the email.
	 *
	 * @param object $booking Booking object.
	 * @return array
	 */
	/**
	 * Human label for a booking status key.
	 *
	 * @param string $key Status key.
	 * @return string
	 */
	private function status_label( $key ) {
		$labels = array(
			'pending'   => __( 'Pending', 'wp-booking-simple' ),
			'confirmed' => __( 'Confirmed', 'wp-booking-simple' ),
			'cancelled' => __( 'Cancelled', 'wp-booking-simple' ),
		);

		return isset( $labels[ $key ] ) ? $labels[ $key ] : ucfirst( $key );
	}

	/**
	 * Brand colour used in emails (filterable).
	 *
	 * @return string Hex colour.
	 */
	private function brand_color() {
		$theme = class_exists( 'WP_Booking_Simple_Theme' ) ? WP_Booking_Simple_Theme::brand_hex() : '';
		$color = apply_filters( 'wp_booking_simple_email_color', $theme ? $theme : '#8B0000' );

		return sanitize_hex_color( $color ) ? $color : '#8B0000';
	}

	/**
	 * Human label for a payment status key.
	 *
	 * @param string $key Status key.
	 * @return string
	 */
	private function payment_status_label( $key ) {
		$map = WP_Booking_Simple_Helpers::payment_statuses();
		return isset( $map[ $key ] ) ? $map[ $key ] : ucfirst( (string) $key );
	}

	/**
	 * Human label for a payment method key ('' = none).
	 *
	 * @param string $key Method key.
	 * @return string
	 */
	private function payment_method_label( $key ) {
		$map = WP_Booking_Simple_Helpers::payment_methods();
		return isset( $map[ $key ] ) ? $map[ $key ] : '—';
	}

	/**
	 * Configured creditor IBAN, grouped in fours (e.g. "CH20 8080 …"), or ''.
	 *
	 * @return string
	 */
	private function formatted_iban() {
		$iban = WP_Booking_Simple_Helpers::normalize_iban( get_option( 'wpbsl_qr_creditor_iban', '' ) );
		return '' === $iban ? '' : trim( chunk_split( $iban, 4, ' ' ) );
	}

	/**
	 * The TWINT pay link as an HTML anchor (using the configured label, or a
	 * default), or '' when no pay link is set.
	 *
	 * @return string
	 */
	private function twint_paylink_html() {
		$url = (string) get_option( 'wpbsl_qr_twint_paylink', '' );
		if ( '' === trim( $url ) ) {
			return '';
		}
		$label = trim( (string) get_option( 'wpbsl_qr_twint_label', '' ) );
		if ( '' === $label ) {
			$label = __( 'Pay with TWINT', 'wp-booking-simple' );
		}
		return '<a href="' . esc_url( $url ) . '" style="color:#8B0000; font-weight:bold;">' . esc_html( $label ) . '</a>';
	}

	private function get_merge_vars( $booking ) {
		$currency   = get_option( 'wpbsl_currency', 'CHF' );
		$date_fmt   = get_option( 'date_format' );
		$manage_url = $this->get_manage_url( $booking->booking_token );
		$admin_url  = admin_url( 'admin.php?page=wp-booking-simple-list' );

		$guests = WP_Booking_Simple_Helpers::guests_label( $booking );

		// Values that replace the ones of a single booking (see open_booking()).
		$own = isset( $booking->merge_vars ) ? (array) $booking->merge_vars : array();

		return $own + array(
			'{site_name}'       => esc_html( get_bloginfo( 'name' ) ),
			'{first_name}'      => esc_html( $booking->first_name ),
			'{last_name}'       => esc_html( $booking->last_name ),
			'{guest_name}'      => esc_html( trim( $booking->first_name . ' ' . $booking->last_name ) ),
			'{guest_email}'     => esc_html( $booking->email ),
			'{guest_phone}'     => esc_html( $booking->phone ? $booking->phone : __( 'N/A', 'wp-booking-simple' ) ),
			'{check_in}'        => esc_html( date_i18n( $date_fmt, strtotime( $booking->check_in ) ) ),
			'{check_out}'       => esc_html( date_i18n( $date_fmt, strtotime( $booking->check_out ) ) ),
			'{adults}'          => (int) $booking->adults,
			'{kids}'            => (int) $booking->kids,
			'{guests}'          => esc_html( $guests ),
			'{guests_per_night}' => esc_html( WP_Booking_Simple_Helpers::nightly_summary( $booking ) ),
			'{guest_nights}'    => (int) WP_Booking_Simple_Helpers::guest_nights( $booking )['total'],
			'{total_price}'     => esc_html( number_format( (float) $booking->total_price, 2 ) . ' ' . $currency ),
			'{status}'          => esc_html( $this->status_label( (string) $booking->status ) ),
			'{owner}'           => esc_html( isset( $booking->owner ) ? (string) $booking->owner : '' ),
			'{visitors_welcome}' => esc_html( ( isset( $booking->visitors_welcome ) && (int) $booking->visitors_welcome ) ? __( 'Yes', 'wp-booking-simple' ) : __( 'No', 'wp-booking-simple' ) ),
			'{payment_status}'  => esc_html( $this->payment_status_label( isset( $booking->payment_status ) ? $booking->payment_status : 'unpaid' ) ),
			'{payment_method}'  => esc_html( $this->payment_method_label( isset( $booking->payment_method ) ? $booking->payment_method : '' ) ),
			'{amount_paid}'     => esc_html( number_format( isset( $booking->amount_paid ) ? (float) $booking->amount_paid : 0, 2 ) . ' ' . $currency ),
			'{amount_due}'      => esc_html( number_format( WP_Booking_Simple_Helpers::amount_due( $booking ), 2 ) . ' ' . $currency ),
			'{notes}'           => esc_html( (string) $booking->notes ),
			'{payment_account}' => esc_html( (string) get_option( 'wpbsl_qr_creditor_name', '' ) ),
			'{payment_bank}'    => esc_html( (string) get_option( 'wpbsl_qr_bank_name', '' ) ),
			'{payment_iban}'    => esc_html( $this->formatted_iban() ),
			'{payment_twint}'   => $this->twint_paylink_html(),
			'{payment_twint_url}' => esc_url( (string) get_option( 'wpbsl_qr_twint_paylink', '' ) ),
			'{manage_url}'      => esc_url( $manage_url ),
			'{manage_link}'     => $this->button_html( $manage_url, __( 'Manage Booking', 'wp-booking-simple' ) ),
			'{admin_link}'      => $this->button_html( $admin_url, __( 'View Booking', 'wp-booking-simple' ) ),
			'{booking_details}' => $this->render_booking_details( $booking ),
			'{payment_info}'    => $this->render_payment_info( $booking ),
		);
	}

	/**
	 * A bulletproof call-to-action button (table based, works in Outlook).
	 *
	 * @param string $url   Target URL.
	 * @param string $label Button text (plain).
	 * @return string
	 */
	private function button_html( $url, $label ) {
		$color = $this->brand_color();

		return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:20px 0;"><tr><td align="center" bgcolor="' . esc_attr( $color ) . '" style="background-color:' . esc_attr( $color ) . ';border-radius:6px;"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:13px 28px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;line-height:1.2;color:#ffffff;text-decoration:none;border-radius:6px;">' . esc_html( $label ) . '</a></td></tr></table>';
	}

	/**
	 * One label/value row of a details box.
	 *
	 * @param string $label Plain label.
	 * @param string $value Plain value.
	 * @return string
	 */
	private function detail_row( $label, $value ) {
		return '<tr><td style="width:130px;padding:7px 12px 7px 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#6b6b6b;vertical-align:top;">' . esc_html( $label ) . '</td><td style="padding:7px 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;color:#222222;font-weight:bold;vertical-align:top;">' . esc_html( $value ) . '</td></tr>';
	}

	/**
	 * Styled "booking details" box used by the {booking_details} tag.
	 *
	 * @param object $booking Booking object.
	 * @return string
	 */
	private function render_booking_details( $booking ) {
		$currency = get_option( 'wpbsl_currency', 'CHF' );
		$date_fmt = 'l, ' . get_option( 'date_format' );
		$nights   = max( 0, (int) round( ( strtotime( $booking->check_out ) - strtotime( $booking->check_in ) ) / DAY_IN_SECONDS ) );
		$color    = $this->brand_color();

		$rows  = $this->detail_row( __( 'Check-in:', 'wp-booking-simple' ), wp_date( $date_fmt, strtotime( $booking->check_in ) ) );
		$rows .= $this->detail_row( __( 'Check-out:', 'wp-booking-simple' ), wp_date( $date_fmt, strtotime( $booking->check_out ) ) );
		if ( $nights ) {
			/* translators: %d: number of nights */
			$rows .= $this->detail_row( __( 'Nights:', 'wp-booking-simple' ), sprintf( _n( '%d night', '%d nights', $nights, 'wp-booking-simple' ), $nights ) );
		}
		$rows .= $this->detail_row( __( 'Guests:', 'wp-booking-simple' ), WP_Booking_Simple_Helpers::guests_label( $booking ) );
		$per_night = WP_Booking_Simple_Helpers::nightly_summary( $booking );
		if ( '' !== $per_night ) {
			$rows .= $this->detail_row( __( 'Per night:', 'wp-booking-simple' ), $per_night );
		}
		$rows .= $this->detail_row( __( 'Total Price:', 'wp-booking-simple' ), number_format( (float) $booking->total_price, 2 ) . ' ' . $currency );
		if ( ! empty( $booking->notes ) ) {
			$rows .= $this->detail_row( __( 'Notes:', 'wp-booking-simple' ), $booking->notes );
		}

		return '<table role="presentation" class="booking-details" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:18px 0;background-color:#f7f5f2;border-left:4px solid ' . esc_attr( $color ) . ';border-radius:4px;"><tr><td style="padding:16px 18px;"><div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:' . esc_attr( $color ) . ';margin-bottom:6px;">' . esc_html__( 'Booking Details', 'wp-booking-simple' ) . '</div><table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">' . $rows . '</table></td></tr></table>';
	}

	/**
	 * Build the payment context (bank details, amount due, reference, QR
	 * payload and TWINT pay link) for a booking, or null when QR/TWINT payment
	 * is not applicable (disabled, no valid IBAN, nothing due, or
	 * cancelled/refunded). Reused by the email, the manage page and checkout.
	 *
	 * @param object $booking Booking object.
	 * @return array|null
	 */
	public function payment_context( $booking ) {
		if ( ! (int) get_option( 'wpbsl_qr_enabled', 0 ) ) {
			return null;
		}

		$iban = WP_Booking_Simple_Helpers::normalize_iban( get_option( 'wpbsl_qr_creditor_iban', '' ) );
		if ( ! WP_Booking_Simple_Helpers::is_valid_ch_iban( $iban ) ) {
			return null;
		}

		$pstatus = isset( $booking->payment_status ) ? $booking->payment_status : 'unpaid';
		if ( 'refunded' === $pstatus || ( isset( $booking->status ) && 'cancelled' === $booking->status ) ) {
			return null;
		}

		$due = WP_Booking_Simple_Helpers::amount_due( $booking );
		if ( $due <= 0 ) {
			return null;
		}

		$cur = strtoupper( (string) get_option( 'wpbsl_currency', 'CHF' ) );
		$cur = in_array( $cur, array( 'CHF', 'EUR' ), true ) ? $cur : 'CHF';
		// Goes into the QR bill's message field and the payment details the guest
		// reads, so it follows the site language like the rest of the email.
		$ref = ! empty( $booking->payment_reference ) ? $booking->payment_reference : trim(
			sprintf(
				/* translators: 1: booking id, 2: guest first name, 3: guest last name */
				__( 'Booking #%1$d %2$s %3$s', 'wp-booking-simple' ),
				(int) $booking->id,
				$booking->first_name,
				$booking->last_name
			)
		);

		// Banks refuse a QR bill without name, postal code and town: then only
		// the bank details are shown.
		$town    = WP_Booking_Simple_Helpers::split_town( get_option( 'wpbsl_qr_creditor_city', '' ) );
		$can_qr  = empty( $booking->payment_reference ) && '' !== trim( (string) get_option( 'wpbsl_qr_creditor_name', '' ) ) && '' !== $town[0] && '' !== $town[1];
		$payload = ! $can_qr ? '' : WP_Booking_Simple_Helpers::build_swiss_qr_payload(
			array(
				'iban'     => $iban,
				'name'     => get_option( 'wpbsl_qr_creditor_name', '' ),
				'address'  => get_option( 'wpbsl_qr_creditor_address', '' ),
				'city'     => get_option( 'wpbsl_qr_creditor_city', '' ),
				'country'  => get_option( 'wpbsl_qr_creditor_country', 'CH' ),
				'amount'   => $due,
				'currency' => $cur,
				'message'  => $ref,
			)
		);

		return array(
			'name'       => (string) get_option( 'wpbsl_qr_creditor_name', '' ),
			'bank'       => (string) get_option( 'wpbsl_qr_bank_name', '' ),
			'iban'       => trim( chunk_split( $iban, 4, ' ' ) ),
			'amount'     => number_format( $due, 2 ) . ' ' . $cur,
			'reference'  => $ref,
			'paylink'    => (string) get_option( 'wpbsl_qr_twint_paylink', '' ),
			'qr_payload' => base64_encode( $payload ),
			'manage_url' => '' !== (string) $booking->booking_token ? $this->get_manage_url( $booking->booking_token ) : '',
		);
	}

	/**
	 * Render the {payment_info} block for emails. Empty when not applicable.
	 *
	 * @param object $booking Booking object.
	 * @return string
	 */
	private function render_payment_info( $booking ) {
		$ctx = $this->payment_context( $booking );
		if ( ! $ctx ) {
			return '';
		}

		ob_start();
		?>
		<div class="payment-info" style="background-color:#f7f5f2; color:#222222; padding:16px 18px; margin:18px 0; border-left:4px solid <?php echo esc_attr( $this->brand_color() ); ?>; border-radius:4px; font-family:Arial,Helvetica,sans-serif; font-size:14px; line-height:1.6;">
			<h3 style="color:<?php echo esc_attr( $this->brand_color() ); ?>; margin:0 0 8px; font-size:13px; letter-spacing:1px; text-transform:uppercase;"><?php esc_html_e( 'Payment Details', 'wp-booking-simple' ); ?></h3>
			<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- detail_row() escapes.
				echo $this->detail_row( __( 'Amount:', 'wp-booking-simple' ), $ctx['amount'] );
				echo '' !== $ctx['name'] ? $this->detail_row( __( 'Payable to:', 'wp-booking-simple' ), $ctx['name'] ) : '';
				echo '' !== $ctx['bank'] ? $this->detail_row( __( 'Bank:', 'wp-booking-simple' ), $ctx['bank'] ) : '';
				echo $this->detail_row( __( 'IBAN:', 'wp-booking-simple' ), $ctx['iban'] );
				echo $this->detail_row( __( 'Reference:', 'wp-booking-simple' ), $ctx['reference'] );
				// phpcs:enable
				?>
			</table>
			<?php if ( '' !== $ctx['paylink'] ) : ?>
				<p style="margin:10px 0 0;"><?php esc_html_e( 'Or pay by TWINT:', 'wp-booking-simple' ); ?> <a href="<?php echo esc_url( $ctx['paylink'] ); ?>" style="color:<?php echo esc_attr( $this->brand_color() ); ?>; font-weight:bold;"><?php esc_html_e( 'Pay with TWINT', 'wp-booking-simple' ); ?></a></p>
			<?php endif; ?>
			<?php if ( '' !== $ctx['qr_payload'] ) : ?>
				<p style="margin:10px 0 0; font-size:13px; color:#666666;"><?php esc_html_e( 'You can also scan the Swiss QR code on your booking page.', 'wp-booking-simple' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Resolve a subject line: merge tags applied, HTML stripped.
	 *
	 * @param string $option_key Option name.
	 * @param string $default    Default subject.
	 * @param object $booking    Booking object.
	 * @return string
	 */
	private function render_subject( $option_key, $default, $booking ) {
		$raw = $this->get_template_part( $option_key, $default );

		$subject = html_entity_decode( wp_strip_all_tags( self::replace_merge_tags( $raw, $this->get_merge_vars( $booking ) ) ), ENT_QUOTES, 'UTF-8' );
		$subject = trim( preg_replace( '/\s+/', ' ', $subject ) );

		return $this->preview ? '[' . __( 'Preview', 'wp-booking-simple' ) . '] ' . $subject : $subject;
	}

	/**
	 * Resolve a body: merge tags applied, then paragraph formatting.
	 *
	 * @param string $option_key Option name.
	 * @param string $default    Default body.
	 * @param object $booking    Booking object.
	 * @return string
	 */
	private function get_template_body( $option_key, $default, $booking ) {
		$raw = $this->get_template_part( $option_key, $default );

		return wpautop( self::replace_merge_tags( $raw, $this->get_merge_vars( $booking ) ) );
	}

	/**
	 * Build an email body, preferring the visual block builder when one has
	 * been configured for this template, otherwise the plain-text template.
	 *
	 * @param string $slug         Template slug: confirmation|cancellation|admin.
	 * @param string $default_body Default plain-text body.
	 * @param object $booking      Booking object.
	 * @return string
	 */
	private function compose_body( $slug, $default_body, $booking ) {
		$blocks = json_decode( (string) get_option( 'wpbsl_email_' . $slug . '_blocks', '' ), true );

		if ( is_array( $blocks ) && ! empty( $blocks ) ) {
			return $this->render_blocks( $blocks, $booking );
		}

		return $this->get_template_body( 'wpbsl_email_' . $slug . '_body', $default_body, $booking );
	}

	/**
	 * Render an ordered list of content blocks (from the drag-and-drop
	 * builder) into email HTML, resolving merge tags per block.
	 *
	 * @param array  $blocks  Block definitions.
	 * @param object $booking Booking object.
	 * @return string
	 */
	private function render_blocks( $blocks, $booking ) {
		$vars   = $this->get_merge_vars( $booking );
				$html   = '';

		foreach ( $blocks as $block ) {
			$type = isset( $block['type'] ) ? $block['type'] : '';

			switch ( $type ) {
				case 'heading':
					$text  = self::replace_merge_tags( esc_html( isset( $block['text'] ) ? $block['text'] : '' ), $vars );
					$html .= '<h2 style="color:#222222; margin:0 0 12px; font-family:Arial,Helvetica,sans-serif;">' . $text . '</h2>';
					break;

				case 'text':
					$text  = self::replace_merge_tags( wpautop( esc_html( isset( $block['text'] ) ? $block['text'] : '' ) ), $vars );
					$html .= $text;
					break;

				case 'details':
					$html .= $vars['{booking_details}'];
					break;

				case 'button':
					$label = self::replace_merge_tags( esc_html( isset( $block['label'] ) ? $block['label'] : '' ), $vars );
					$url   = esc_url( self::replace_merge_tags( isset( $block['url'] ) ? $block['url'] : '', $vars ) );
					$html .= $this->button_html( $url, wp_strip_all_tags( html_entity_decode( $label ) ) );
					break;

				case 'image':
					$src = esc_url( isset( $block['src'] ) ? $block['src'] : '' );
					if ( $src ) {
						$alt   = esc_attr( isset( $block['alt'] ) ? $block['alt'] : '' );
						$width = isset( $block['width'] ) ? absint( $block['width'] ) : 0;
						$wattr = $width ? ' width="' . $width . '" style="max-width:100%;height:auto;"' : ' style="max-width:100%;height:auto;"';
						$html .= '<p><img src="' . $src . '" alt="' . $alt . '"' . $wattr . ' /></p>';
					}
					break;

				case 'divider':
					$html .= '<hr style="border:none;border-top:1px solid #dddddd;margin:20px 0;" />';
					break;
			}
		}

		return $html;
	}

	/**
	 * Wrap a body in the branded HTML email shell.
	 *
	 * @param string $heading Header-bar heading.
	 * @param string $body    Body HTML.
	 * @return string
	 */
	private function wrap_email( $heading, $body ) {
		$color  = $this->brand_color();
		$name   = get_bloginfo( 'name' );
		$logo   = '';
		$logoid = (int) get_theme_mod( 'custom_logo' );
		if ( $logoid ) {
			$src = wp_get_attachment_image_url( $logoid, 'medium' );
			if ( $src ) {
				$logo = '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $name ) . '" height="48" style="display:block;margin:0 auto 10px;height:48px;width:auto;border:0;" />';
			}
		}
		$font = 'font-family:Arial,Helvetica,sans-serif;';

		// The body carries inline styles (tables, buttons) that wp_kses_post()
		// would otherwise strip: allow the few extra properties it needs.
		$allow_css = static function ( $props ) {
			return array_merge( $props, array( 'display', 'border-radius', 'text-transform', 'letter-spacing', 'white-space', 'vertical-align', 'line-height', 'font-family', 'font-weight', 'border-collapse' ) );
		};
		add_filter( 'safe_style_css', $allow_css );
		$safe_body = wp_kses_post( $body );
		remove_filter( 'safe_style_css', $allow_css );

		ob_start();
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="color-scheme" content="light only">
	<meta name="supported-color-schemes" content="light only">
	<title><?php echo esc_html( $heading ); ?></title>
	<style>
		:root { color-scheme: light only; supported-color-schemes: light only; }
		body { margin: 0; padding: 0; }
		a { color: <?php echo esc_attr( $color ); ?>; }
		p { margin: 0 0 14px; }
		@media only screen and (max-width: 620px) { .wrap { width: 100% !important; } .pad { padding: 22px 18px !important; } }
	</style>
</head>
<body style="margin:0;padding:0;background-color:#efece8;<?php echo esc_attr( $font ); ?>">
	<div style="display:none;max-height:0;overflow:hidden;opacity:0;"><?php echo esc_html( $heading . ' - ' . $name ); ?></div>
	<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#efece8" style="background-color:#efece8;">
		<tr><td align="center" style="padding:28px 12px;">
			<table role="presentation" class="wrap" width="600" cellspacing="0" cellpadding="0" border="0" style="width:600px;max-width:600px;">
				<tr><td align="center" bgcolor="<?php echo esc_attr( $color ); ?>" style="background-color:<?php echo esc_attr( $color ); ?>;border-radius:10px 10px 0 0;padding:26px 24px;">
					<?php echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above. ?>
					<div style="<?php echo esc_attr( $font ); ?>font-size:12px;letter-spacing:2px;text-transform:uppercase;color:#f3d9d9;margin-bottom:6px;"><?php echo esc_html( $name ); ?></div>
					<h1 style="<?php echo esc_attr( $font ); ?>margin:0;font-size:24px;line-height:1.3;font-weight:bold;color:#ffffff;"><?php echo esc_html( $heading ); ?></h1>
				</td></tr>
				<tr><td class="pad" bgcolor="#ffffff" style="background-color:#ffffff;padding:30px 32px;<?php echo esc_attr( $font ); ?>font-size:15px;line-height:1.65;color:#333333;">
					<?php echo $safe_body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitised with wp_kses_post() above. ?>
				</td></tr>
				<tr><td align="center" style="padding:18px 12px;<?php echo esc_attr( $font ); ?>font-size:12px;line-height:1.6;color:#7a7a7a;">
					<?php echo esc_html( $name ); ?> &middot; <a href="<?php echo esc_url( home_url() ); ?>" style="color:#7a7a7a;"><?php echo esc_html( preg_replace( '#^https?://#', '', home_url() ) ); ?></a>
				</td></tr>
			</table>
		</td></tr>
	</table>
</body>
</html>
		<?php
		return ob_get_clean();
	}

	/**
	 * Default guest-confirmation subject.
	 *
	 * @return string
	 */
	public function default_confirmation_subject() {
		return __( 'Booking Confirmation - {site_name}', 'wp-booking-simple' );
	}

	/**
	 * Default guest-confirmation body.
	 *
	 * @return string
	 */
	public function default_confirmation_body() {
		return __(
			"Dear {guest_name},\n\nThank you for your booking! We are pleased to confirm your reservation.\n\n{booking_details}\n\n{payment_info}\n\nYou can manage or cancel your booking using the link below:\n\n{manage_link}\n\nWe look forward to welcoming you!\n\nBest regards,\n{site_name}",
			'wp-booking-simple'
		);
	}

	/**
	 * Default guest-cancellation subject.
	 *
	 * @return string
	 */
	public function default_cancellation_subject() {
		return __( 'Booking Cancelled - {site_name}', 'wp-booking-simple' );
	}

	/**
	 * Default guest-cancellation body.
	 *
	 * @return string
	 */
	public function default_cancellation_body() {
		return __(
			"Dear {guest_name},\n\nYour booking has been cancelled as requested.\n\nWe hope to welcome you in the future!\n\nBest regards,\n{site_name}",
			'wp-booking-simple'
		);
	}

	/**
	 * Default payment-reminder subject.
	 *
	 * @return string
	 */
	public function default_reminder_subject() {
		return __( 'Payment reminder - {site_name}', 'wp-booking-simple' );
	}

	/**
	 * Default payment-reminder body.
	 *
	 * @return string
	 */
	public function default_reminder_body() {
		return __(
			"Dear {guest_name},\n\nThis is a friendly reminder about the balance for your booking.\n\n{booking_details}\n\nAmount paid: {amount_paid}\nOutstanding balance: {amount_due}\n\nYou can review your booking using the link below:\n\n{manage_link}\n\nThank you,\n{site_name}",
			'wp-booking-simple'
		);
	}

	/**
	 * Default admin-notification subject.
	 *
	 * @return string
	 */
	public function default_admin_subject() {
		return __( 'New Booking Received - {site_name}', 'wp-booking-simple' );
	}

	/**
	 * Default admin-notification body.
	 *
	 * @return string
	 */
	public function default_admin_body() {
		return __(
			"A new booking has been submitted.\n\nGuest: {guest_name}\nEmail: {guest_email}\nPhone: {guest_phone}\nOwner: {owner}\nVisitors welcome: {visitors_welcome}\nStatus: {status}\n\n{booking_details}\n\n{admin_link}",
			'wp-booking-simple'
		);
	}

	/**
	 * Escape a value for inclusion in an iCalendar (.ics) text field.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function ics_escape( $value ) {
		$value = (string) $value;
		$value = str_replace( array( "\\", ';', ',' ), array( '\\\\', '\\;', '\\,' ), $value );
		$value = str_replace( array( "\r\n", "\n", "\r" ), '\\n', $value );

		return $value;
	}

	/**
	 * Fold a content line to 75 octets as RFC 5545 requires.
	 *
	 * @param string $line Unfolded line.
	 * @return string Folded line (CRLF + space continuation).
	 */
	private static function ics_fold( $line ) {
		$out   = '';
		$limit = 75;

		while ( strlen( $line ) > $limit ) {
			$cut = $limit;
			// Never split inside a multi-byte UTF-8 sequence.
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				--$cut;
			}
			$out  .= substr( $line, 0, $cut ) . "\r\n ";
			$line  = substr( $line, $cut );
			$limit = 74; // Continuation lines start with a space.
		}

		return $out . $line;
	}

	/**
	 * Build an iCalendar (.ics) document for a booking, as an all-day VEVENT
	 * spanning check-in (inclusive) to check-out (exclusive).
	 *
	 * Includes a location (Settings), a link to the booking page, a reminder
	 * the day before arrival and a status that follows the booking. For a
	 * cancellation ($cancel = true) it emits METHOD:CANCEL with the same UID
	 * and a higher SEQUENCE, so calendar apps remove the entry.
	 *
	 * @param object $booking Booking object.
	 * @param bool   $cancel  Build the cancellation variant.
	 * @return string
	 */
	public function generate_ics( $booking, $cancel = false ) {
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$host  = $host ? $host : 'localhost';
		$id    = isset( $booking->id ) ? (int) $booking->id : 0;
		$site  = get_bloginfo( 'name' );
		$start = gmdate( 'Ymd', strtotime( $booking->check_in ) );
		$end   = gmdate( 'Ymd', strtotime( $booking->check_out ) );

		$summary = sprintf(
			/* translators: 1: site name, 2: booking id */
			__( '%1$s - Booking #%2$d', 'wp-booking-simple' ),
			$site,
			$id
		);

		$description = sprintf(
			/* translators: 1: guest name, 2: number of guests */
			__( 'Booking for %1$s (%2$d guests).', 'wp-booking-simple' ),
			trim( $booking->first_name . ' ' . $booking->last_name ),
			(int) $booking->adults + (int) $booking->kids
		);

		$status = isset( $booking->status ) ? (string) $booking->status : 'confirmed';
		if ( $cancel || 'cancelled' === $status ) {
			$ics_status = 'CANCELLED';
		} elseif ( 'pending' === $status ) {
			$ics_status = 'TENTATIVE';
		} else {
			$ics_status = 'CONFIRMED';
		}

		$location   = trim( (string) get_option( 'wpbsl_event_location', '' ) );
		$manage_url = ! empty( $booking->booking_token ) ? $this->get_manage_url( $booking->booking_token ) : '';

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//WP Booking Simple//EN',
			'CALSCALE:GREGORIAN',
			$cancel ? 'METHOD:CANCEL' : 'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:wpbs-' . $id . '@' . $host,
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'SEQUENCE:' . ( $cancel || 'cancelled' === $status ? 1 : 0 ),
			'DTSTART;VALUE=DATE:' . $start,
			'DTEND;VALUE=DATE:' . $end,
			'SUMMARY:' . self::ics_escape( $summary ),
			'DESCRIPTION:' . self::ics_escape( $description . ( $manage_url ? "\n" . $manage_url : '' ) ),
		);
		if ( '' !== $location ) {
			$lines[] = 'LOCATION:' . self::ics_escape( $location );
		}
		if ( $manage_url ) {
			$lines[] = 'URL:' . $manage_url;
		}
		$lines[] = 'STATUS:' . $ics_status;
		$lines[] = 'TRANSP:OPAQUE';
		if ( 'CANCELLED' !== $ics_status ) {
			$lines[] = 'BEGIN:VALARM';
			$lines[] = 'ACTION:DISPLAY';
			$lines[] = 'DESCRIPTION:' . self::ics_escape( $summary );
			$lines[] = 'TRIGGER:-P1D';
			$lines[] = 'END:VALARM';
		}
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", array_map( array( __CLASS__, 'ics_fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * Write the booking's .ics to a temp file and return it as a wp_mail
	 * attachments array. In the mail it is named booking-{id}.ics.
	 *
	 * @param object $booking Booking object.
	 * @return string[] Attachment paths (empty on failure).
	 */
	private function build_ics_attachment( $booking, $cancel = false ) {
		if ( empty( $booking->check_in ) || empty( $booking->check_out ) ) {
			return array();
		}

		$id   = isset( $booking->id ) ? (int) $booking->id : 0;
		$name = 'booking-' . ( $id ? $id : 'new' ) . '.ics';
		// A random name: the temp folder can be shared with other sites on the server.
		$path = trailingslashit( get_temp_dir() ) . 'wpbsl-' . bin2hex( random_bytes( 16 ) ) . '.ics';

		if ( false === file_put_contents( $path, $this->generate_ics( $booking, $cancel ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return array();
		}

		return array( $name => $path );
	}

	/**
	 * Remove temporary attachment files after sending.
	 *
	 * @param string[] $attachments Attachment paths.
	 * @return void
	 */
	private function cleanup_attachments( $attachments ) {
		foreach ( (array) $attachments as $path ) {
			if ( $path && file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Send booking cancellation email.
	 *
	 * @param object $booking Booking object.
	 * @return bool
	 */
	private function do_send_booking_cancellation( $booking ) {
		if ( ! $this->preview && ! self::is_on( 'cancellation' ) ) {
			return false;
		}

		$to      = $booking->email;
		$subject = $this->render_subject( 'wpbsl_email_cancellation_subject', $this->default_cancellation_subject(), $booking );
		$body    = $this->compose_body( 'cancellation', $this->default_cancellation_body(), $booking );
		$message = $this->wrap_email( __( 'Booking Cancelled', 'wp-booking-simple' ), $body );

		return $this->send_with_files( 'cancellation', $booking, $to, $subject, $message, $this->build_ics_attachment( $booking, true ) );
	}

	/**
	 * Send the "your stay is coming up" email (with the calendar file).
	 *
	 * @param object $booking Booking object.
	 * @return bool
	 */
	private function do_send_arrival_reminder( $booking ) {
		$to      = $booking->email;
		$subject = $this->render_subject( 'wpbsl_email_arrival_subject', $this->default_arrival_subject(), $booking );
		$body    = $this->compose_body( 'arrival', $this->default_arrival_body(), $booking );
		$message = $this->wrap_email( __( 'Your stay is coming up', 'wp-booking-simple' ), $body );

		return $this->send_with_files( 'arrival', $booking, $to, $subject, $message, $this->build_ics_attachment( $booking ) );
	}

	/**
	 * Send the "before you leave" email.
	 *
	 * @param object $booking Booking object.
	 * @return bool
	 */
	private function do_send_departure_reminder( $booking ) {
		$to      = $booking->email;
		$subject = $this->render_subject( 'wpbsl_email_departure_subject', $this->default_departure_subject(), $booking );
		$body    = $this->compose_body( 'departure', $this->default_departure_body(), $booking );
		$message = $this->wrap_email( __( 'Before you leave', 'wp-booking-simple' ), $body );

		return $this->send_with_files( 'departure', $booking, $to, $subject, $message, array() );
	}

	/**
	 * Default subject of the arrival reminder.
	 *
	 * @return string
	 */
	public function default_arrival_subject() {
		return __( 'Your stay is coming up - {site_name}', 'wp-booking-simple' );
	}

	/**
	 * Default body of the arrival reminder.
	 *
	 * @return string
	 */
	public function default_arrival_body() {
		return __(
			"Dear {guest_name},\n\nYour stay is coming up soon.\n\n{booking_details}\n\nPlease let us know about any changes or a cancellation as soon as possible.\n\n{manage_link}\n\nBest regards,\n{site_name}",
			'wp-booking-simple'
		);
	}

	/**
	 * Default subject of the departure note.
	 *
	 * @return string
	 */
	public function default_departure_subject() {
		return __( 'Before you leave - {site_name}', 'wp-booking-simple' );
	}

	/**
	 * Default body of the departure note.
	 *
	 * @return string
	 */
	public function default_departure_body() {
		return __(
			"Dear {guest_name},\n\nYour stay is almost over. On your booking page you can enter how many people stayed each night; the price is then worked out automatically.\n\n{manage_link}\n\n{payment_info}\n\nWe wish you a safe journey.\n\nBest regards,\n{site_name}",
			'wp-booking-simple'
		);
	}

	/**
	 * Tell the admin that a guest entered the actual numbers per night.
	 *
	 * @param object $booking Booking after the change.
	 * @param object $before  Booking before the change.
	 * @return bool
	 */
	private function do_send_nights_notice( $booking, $before ) {
		if ( ! self::is_on( 'nights' ) ) {
			return false;
		}

		$to = get_option( 'wpbsl_admin_notification_email', get_option( 'admin_email' ) );
		if ( empty( $to ) || ! is_email( $to ) ) {
			return false;
		}

		$currency = get_option( 'wpbsl_currency', 'CHF' );
		$name     = trim( $booking->first_name . ' ' . $booking->last_name );
		/* translators: 1: guest name, 2: site name */
		$subject  = sprintf( __( '%1$s updated the guests per night - %2$s', 'wp-booking-simple' ), $name, get_bloginfo( 'name' ) );
		$summary  = WP_Booking_Simple_Helpers::nightly_summary( $booking );

		$body  = '<p>' . esc_html(
			sprintf(
				/* translators: %s: guest name */
				__( '%s entered how many people actually stayed each night.', 'wp-booking-simple' ),
				$name
			)
		) . '</p>';
		$body .= '<p>' . str_replace( ' · ', '<br />', esc_html( '' !== $summary ? $summary : WP_Booking_Simple_Helpers::guests_label( $booking ) ) ) . '</p>';
		$body .= '<p>' . esc_html(
			sprintf(
				/* translators: 1: old price, 2: new price */
				__( 'Total price: %1$s → %2$s', 'wp-booking-simple' ),
				number_format( (float) $before->total_price, 2 ) . ' ' . $currency,
				number_format( (float) $booking->total_price, 2 ) . ' ' . $currency
			)
		) . '</p>';
		$body .= $this->render_booking_details( $booking );

		$headers = array();
		if ( is_email( $booking->email ) ) {
			$headers[] = 'Reply-To: ' . str_replace( array( "\r", "\n", '"', '<', '>' ), '', $name ) . ' <' . $booking->email . '>';
		}

		return $this->deliver( $to, $subject, $this->wrap_email( __( 'Guests per night updated', 'wp-booking-simple' ), $body ), array(), $headers );
	}

	/**
	 * Send a payment-reminder email to the guest.
	 *
	 * @param object $booking Booking object.
	 * @return bool
	 */
	private function do_send_payment_reminder( $booking ) {
		$to      = $booking->email;
		$subject = $this->render_subject( 'wpbsl_email_reminder_subject', $this->default_reminder_subject(), $booking );
		$body    = $this->compose_body( 'reminder', $this->default_reminder_body(), $booking );
		$message = $this->wrap_email( __( 'Payment Reminder', 'wp-booking-simple' ), $body );

		return $this->send_with_files( 'reminder', $booking, $to, $subject, $message, array() );
	}

	/**
	 * Default subject of the overview of unpaid bookings.
	 *
	 * @return string
	 */
	public function default_open_subject() {
		return __( 'Unpaid bookings {year} - {site_name}', 'wp-booking-simple' );
	}

	/**
	 * Default body of the overview of unpaid bookings.
	 *
	 * @return string
	 */
	public function default_open_body() {
		return __(
			"Dear {guest_name},\n\nHere is an overview of your {year} bookings that are not fully paid yet.\n\n{open_bookings}\n\n{payment_info}\n\nIf you have paid in the meantime, please ignore this message.\n\nThank you,\n{site_name}",
			'wp-booking-simple'
		);
	}

	/**
	 * Send one person the list of all their unpaid bookings of a year. Only
	 * ever sent by hand, from the dashboard.
	 *
	 * @param array $person Entry of WP_Booking_Simple_Stats::open_by_email().
	 * @param int   $year   Year.
	 * @return bool
	 */
	private function do_send_open_overview( $person, $year ) {
		if ( empty( $person['rows'] ) || ! is_email( $person['email'] ) ) {
			return false;
		}

		$booking = $this->open_booking( $person, $year );
		$subject = $this->render_subject( 'wpbsl_email_open_subject', $this->default_open_subject(), $booking );
		$body    = $this->compose_body( 'open', $this->default_open_body(), $booking );
		$message = $this->wrap_email( __( 'Overview of unpaid bookings', 'wp-booking-simple' ), $body );

		return $this->send_with_files( 'open', $booking, $person['email'], $subject, $message, array() );
	}

	/**
	 * The unpaid bookings of one person as a single stand-in booking, so the
	 * templates, tags and payment details work as in every other email.
	 *
	 * @param array $person Entry of WP_Booking_Simple_Stats::open_by_email().
	 * @param int   $year   Year.
	 * @return object
	 */
	private function open_booking( $person, $year ) {
		$last    = end( $person['rows'] );
		$booking = clone $last['booking'];
		$list    = $this->render_open_bookings( $person );
		$total   = number_format( $person['open'], 2 ) . ' ' . get_option( 'wpbsl_currency', 'CHF' );

		$booking->id                = 0;
		$booking->booking_token     = '';
		$booking->status            = 'confirmed';
		$booking->payment_status    = 'unpaid';
		$booking->total_price       = $person['open'];
		$booking->amount_paid       = 0;
		/* translators: 1: year, 2: guest name */
		$booking->payment_reference = trim( sprintf( __( 'Bookings %1$d %2$s', 'wp-booking-simple' ), $year, $person['name'] ) );
		$booking->merge_vars        = array(
			'{guest_name}'      => esc_html( $person['name'] ),
			'{first_name}'      => esc_html( $person['first_name'] ),
			'{year}'            => (int) $year,
			'{open_bookings}'   => $list,
			'{open_total}'      => esc_html( $total ),
			'{booking_details}' => $list,
			'{manage_url}'      => '',
			'{manage_link}'     => '',
		);

		return $booking;
	}

	/**
	 * The {open_bookings} list: stay, guests and open amount of each booking,
	 * and the total.
	 *
	 * @param array $person Entry of WP_Booking_Simple_Stats::open_by_email().
	 * @return string
	 */
	private function render_open_bookings( $person ) {
		$color = $this->brand_color();
		$cur   = ' ' . get_option( 'wpbsl_currency', 'CHF' );
		$font  = 'font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222222;';
		$small = '<br /><span style="font-size:13px;color:#666666;">';
		$rows  = '';

		foreach ( $person['rows'] as $row ) {
			$b      = $row['booking'];
			/* translators: date format of short dates in lists */
			$format = __( 'Y-m-d', 'wp-booking-simple' );
			$stay   = esc_html( date_i18n( $format, strtotime( $b->check_in ) ) . ' – ' . date_i18n( $format, strtotime( $b->check_out ) ) );
			if ( ! $this->preview && ! empty( $b->booking_token ) ) {
				$stay = '<a href="' . esc_url( $this->get_manage_url( $b->booking_token ) ) . '" style="color:' . esc_attr( $color ) . ';">' . $stay . '</a>';
			}
			$info = WP_Booking_Simple_Helpers::guests_label( $b );
			if ( ! $row['over'] ) {
				$info .= ' · ' . __( 'Stay not over yet', 'wp-booking-simple' );
			}
			$paid = '';
			if ( $row['received'] > 0 ) {
				/* translators: 1: amount already paid, 2: full price */
				$paid = $small . esc_html( sprintf( __( '%1$s of %2$s paid', 'wp-booking-simple' ), number_format( $row['received'], 2 ), number_format( $row['expected'], 2 ) ) ) . '</span>';
			}
			$rows .= '<tr><td style="padding:8px 12px 8px 0;border-bottom:1px solid #e4dfd8;vertical-align:top;' . $font . '">' . $stay . $small . esc_html( $info ) . '</span></td><td align="right" style="padding:8px 0;border-bottom:1px solid #e4dfd8;vertical-align:top;white-space:nowrap;' . $font . '">' . esc_html( number_format( $row['open'], 2 ) . $cur ) . $paid . '</td></tr>';
		}
		$rows .= '<tr><td style="padding:10px 12px 0 0;font-weight:bold;' . $font . '">' . esc_html__( 'Total', 'wp-booking-simple' ) . '</td><td align="right" style="padding:10px 0 0;font-weight:bold;white-space:nowrap;' . $font . '">' . esc_html( number_format( $person['open'], 2 ) . $cur ) . '</td></tr>';

		return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:18px 0;background-color:#f7f5f2;border-left:4px solid ' . esc_attr( $color ) . ';border-radius:4px;"><tr><td style="padding:12px 18px 16px;"><table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">' . $rows . '</table></td></tr></table>';
	}

	/**
	 * Run a sender in the site's language, so a guest gets German mail on a
	 * German site even when the admin who triggered it uses English in their
	 * profile (and the other way round).
	 *
	 * @param callable $callback Sender.
	 * @param array    $args     Arguments.
	 * @return mixed
	 */
	private function in_site_locale( $callback, array $args ) {
		$switched = function_exists( 'switch_to_locale' ) && function_exists( 'get_locale' ) ? switch_to_locale( get_locale() ) : false;

		try {
			return call_user_func_array( $callback, $args );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_test_email( $to ) {
		return $this->in_site_locale( array( $this, 'do_send_test_email' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_preview( $type, $to ) {
		return $this->in_site_locale( array( $this, 'do_send_preview' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_booking_confirmation( $booking, $by_hand = false ) {
		return $this->in_site_locale( array( $this, 'do_send_booking_confirmation' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_admin_notification( $booking ) {
		return $this->in_site_locale( array( $this, 'do_send_admin_notification' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_booking_cancellation( $booking ) {
		return $this->in_site_locale( array( $this, 'do_send_booking_cancellation' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_arrival_reminder( $booking ) {
		return $this->in_site_locale( array( $this, 'do_send_arrival_reminder' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_departure_reminder( $booking ) {
		return $this->in_site_locale( array( $this, 'do_send_departure_reminder' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_payment_reminder( $booking ) {
		return $this->in_site_locale( array( $this, 'do_send_payment_reminder' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_nights_notice( $booking, $before ) {
		return $this->in_site_locale( array( $this, 'do_send_nights_notice' ), func_get_args() );
	}

	/**
	 * Public entry, written in the site language (see in_site_locale()).
	 *
	 * @return mixed
	 */
	public function send_open_overview( $person, $year ) {
		return $this->in_site_locale( array( $this, 'do_send_open_overview' ), func_get_args() );
	}
}
