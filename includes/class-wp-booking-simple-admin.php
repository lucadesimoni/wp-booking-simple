<?php
/**
 * Admin class for managing bookings
 *
 * @package WP_Booking_Simple
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Admin Class
 */
class WP_Booking_Simple_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_smtp_notice' ) );
		add_action( 'admin_post_wpbsl_export_csv', array( $this, 'export_csv' ) );
		add_action( 'admin_post_wpbsl_export_pdf', array( $this, 'export_pdf' ) );
		add_action( 'admin_post_wpbsl_bulk', array( $this, 'handle_bulk' ) );
	}

	/**
	 * Stream the bookings as a CSV download: the list as filtered on screen, or
	 * a check-in date range from the dashboard. Triggered from admin-post.php.
	 */
	public function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wp-booking-simple' ) );
		}

		check_admin_referer( 'wpbsl_export_csv' );

		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';

		$bookings = wp_booking_simple()->database->get_bookings();
		$bookings = WP_Booking_Simple_Helpers::filter_by_date_range( $bookings, $from, $to );
		$args     = $this->list_args();
		if ( isset( $args['since'] ) ) {
			$bookings = WP_Booking_Simple_Admin_Bar::waiting( $bookings, (int) $args['since'] );
		}
		$bookings = WP_Booking_Simple_Helpers::filter_bookings( $bookings, $args, current_time( 'Y-m-d' ) );

		// Excel opens a file by double click only with the separator of its
		// language, and needs the marker to read umlauts correctly.
		$separator = preg_match( '/^(de|fr|it|es|nl|pt)/', get_user_locale() ) ? ';' : ',';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=bookings-' . current_time( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );

		foreach ( self::csv_rows( $bookings ) as $row ) {
			fputcsv( $out, array_map( array( 'WP_Booking_Simple_Helpers', 'csv_safe' ), $row ), $separator, '"', '\\' );
		}

		fclose( $out );
		exit;
	}

	/**
	 * Send the statement of one year as a PDF file.
	 */
	public function export_pdf() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wp-booking-simple' ) );
		}

		check_admin_referer( 'wpbsl_export_pdf' );

		$year = isset( $_GET['year'] ) ? absint( $_GET['year'] ) : 0;
		$year = $year >= 1970 && $year <= 9999 ? $year : (int) current_time( 'Y' );
		$pdf  = self::year_pdf( wp_booking_simple()->database->get_bookings(), $year, ! empty( $_GET['all'] ) );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename=bookings-' . $year . '.pdf' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file.
		exit;
	}

	/**
	 * The yearly statement: key figures, statistics, open payments and, if
	 * wanted, every payment expected against received.
	 *
	 * @param array $bookings     Bookings of any year.
	 * @param int   $year         Year of arrival.
	 * @param bool  $all_payments Whether to list every payment.
	 * @return string PDF file.
	 */
	public static function year_pdf( $bookings, $year, $all_payments ) {
		$bookings = self::of_year( $bookings, $year );
		$stats    = WP_Booking_Simple_Stats::summarize( $bookings );
		$today    = current_time( 'Y-m-d' );
		$cur      = get_option( 'wpbsl_currency', 'CHF' );
		$t        = $stats['totals'];
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: date format of short dates in lists */
		$format = __( 'Y-m-d', 'wp-booking-simple' );
		$date   = static function ( $day ) use ( $format ) {
			return date_i18n( $format, strtotime( $day ) );
		};
		$money  = static function ( $v ) {
			return number_format_i18n( (float) $v, 2 );
		};
		/* translators: %d: year */
		$title = sprintf( __( 'Bookings %d', 'wp-booking-simple' ), $year );
		/* translators: 1: site name, 2: date */
		$pdf = new WP_Booking_Simple_Pdf( $title . ' - ' . $site, sprintf( __( '%1$s · as of %2$s', 'wp-booking-simple' ), $site, $date( $today ) ), WP_Booking_Simple_Theme::brand_hex() );

		$pdf->header( $title, $site );
		$pdf->figures(
			array(
				__( 'Bookings', 'wp-booking-simple' )     => (string) $t['bookings'],
				__( 'Nights', 'wp-booking-simple' )       => (string) $t['nights'],
				__( 'Days', 'wp-booking-simple' )         => (string) $t['days'],
				__( 'Guest nights', 'wp-booking-simple' ) => (string) $t['guest_nights'],
			)
		);
		$pdf->figures(
			array(
				/* translators: %s: currency */
				sprintf( __( 'Expected (%s)', 'wp-booking-simple' ), $cur ) => $money( $t['revenue'] ),
				/* translators: %s: currency */
				sprintf( __( 'Received (%s)', 'wp-booking-simple' ), $cur ) => $money( $t['collected'] ),
				/* translators: %s: currency */
				sprintf( __( 'Open (%s)', 'wp-booking-simple' ), $cur )     => $money( $t['outstanding'] ),
			)
		);

		if ( ! $t['bookings'] ) {
			$pdf->note( __( 'No bookings in this period.', 'wp-booking-simple' ) );

			return $pdf->output();
		}

		foreach ( self::stat_groups() as $key => $group ) {
			$rows = array();
			$top  = max( 1, max( array_column( $stats[ 'by_' . $key ], 'nights' ) ) );
			foreach ( $stats[ 'by_' . $key ] as $g ) {
				$rows[] = array( self::group_label( $key, $g['label'] ), $g['nights'] / $top, $g['bookings'], $g['nights'], $g['days'], $g['guest_nights'], $money( $g['expected'] ), $money( $g['received'] ), $money( $g['open'] ) );
			}
			$shared = 'owner' === $key && array_sum( array_column( $stats['by_owner'], 'bookings' ) ) > $t['bookings'];
			$pdf->heading( $group['title'], $shared ? self::shared_note() : '' );
			$pdf->table(
				array(
					array( $group['column'], 122, 'left' ),
					array( '', 42, 'bar' ),
					array( __( 'Bookings', 'wp-booking-simple' ), 56, 'right' ),
					array( __( 'Nights', 'wp-booking-simple' ), 41, 'right' ),
					array( __( 'Days', 'wp-booking-simple' ), 36, 'right' ),
					array( __( 'Guest nights', 'wp-booking-simple' ), 78, 'right' ),
					array( __( 'Expected', 'wp-booking-simple' ), 50, 'right' ),
					array( __( 'Received', 'wp-booking-simple' ), 50, 'right' ),
					array( __( 'Open', 'wp-booking-simple' ), 50, 'right' ),
				),
				$rows,
				array( __( 'Total', 'wp-booking-simple' ), 0, $t['bookings'], $t['nights'], $t['days'], $t['guest_nights'], $money( $t['revenue'] ), $money( $t['collected'] ), $money( $t['outstanding'] ) )
			);
		}

		$open = WP_Booking_Simple_Stats::payments( $bookings, $today, true );
		$pdf->heading( __( 'Unpaid bookings', 'wp-booking-simple' ) );

		if ( $open ) {
			$rows = array();
			foreach ( $open as $p ) {
				$rows[] = array( '#' . $p['booking']->id, $p['name'], $p['booking']->email, $date( $p['booking']->check_in ), $date( $p['booking']->check_out ), $money( $p['expected'] ), $money( $p['received'] ), $money( $p['open'] ) );
			}
			$pdf->table(
				array(
					array( __( 'No.', 'wp-booking-simple' ), 8, 'left' ),
					array( __( 'Guest', 'wp-booking-simple' ), 20, 'left' ),
					array( __( 'Email', 'wp-booking-simple' ), 27, 'left' ),
					array( __( 'Check-in', 'wp-booking-simple' ), 13, 'left' ),
					array( __( 'Check-out', 'wp-booking-simple' ), 13, 'left' ),
					array( __( 'Expected', 'wp-booking-simple' ), 13, 'right' ),
					array( __( 'Received', 'wp-booking-simple' ), 13, 'right' ),
					array( __( 'Open', 'wp-booking-simple' ), 13, 'right' ),
				),
				$rows,
				array( '', __( 'Total', 'wp-booking-simple' ), '', '', '', $money( array_sum( array_column( $open, 'expected' ) ) ), $money( array_sum( array_column( $open, 'received' ) ) ), $money( array_sum( array_column( $open, 'open' ) ) ) )
			);
		} else {
			$pdf->note( __( 'Everything is paid.', 'wp-booking-simple' ) );
		}

		if ( $all_payments ) {
			$methods = WP_Booking_Simple_Helpers::payment_methods();
			$all     = WP_Booking_Simple_Stats::payments( $bookings, $today );
			$rows    = array();
			foreach ( $all as $p ) {
				$method = (string) $p['booking']->payment_method;
				$rows[] = array( '#' . $p['booking']->id, $p['name'], $date( $p['booking']->check_in ), (string) $p['booking']->owner, $p['booking']->paid_on ? $date( $p['booking']->paid_on ) : '', isset( $methods[ $method ] ) ? $methods[ $method ] : '', $money( $p['expected'] ), $money( $p['received'] ), $money( $p['difference'] ) );
			}
			$pdf->heading( __( 'Payments: expected and received', 'wp-booking-simple' ) );
			$pdf->table(
				array(
					array( __( 'No.', 'wp-booking-simple' ), 8, 'left' ),
					array( __( 'Guest', 'wp-booking-simple' ), 23, 'left' ),
					array( __( 'Check-in', 'wp-booking-simple' ), 13, 'left' ),
					array( __( 'Owner', 'wp-booking-simple' ), 16, 'left' ),
					array( __( 'Paid on', 'wp-booking-simple' ), 13, 'left' ),
					array( __( 'Paid by', 'wp-booking-simple' ), 15, 'left' ),
					array( __( 'Expected', 'wp-booking-simple' ), 14, 'right' ),
					array( __( 'Received', 'wp-booking-simple' ), 14, 'right' ),
					array( __( 'Difference', 'wp-booking-simple' ), 14, 'right' ),
				),
				$rows,
				array( '', __( 'Total', 'wp-booking-simple' ), '', '', '', '', $money( $t['revenue'] ), $money( $t['collected'] ), $money( $t['collected'] - $t['revenue'] ) )
			);
		}

		return $pdf->output();
	}

	/**
	 * The bookings that count for a year.
	 *
	 * @param array $bookings Bookings.
	 * @param int   $year     Year.
	 * @return array
	 */
	public static function of_year( $bookings, $year ) {
		return array_values(
			array_filter(
				$bookings,
				static function ( $b ) use ( $year ) {
					return WP_Booking_Simple_Helpers::stay_year( $b->check_in, $b->check_out ) === (int) $year;
				}
			)
		);
	}

	/**
	 * The ways the statistics can be grouped.
	 *
	 * @return array[]
	 */
	private static function stat_groups() {
		return array(
			'owner'  => array(
				'title'  => __( 'By owner', 'wp-booking-simple' ),
				'column' => __( 'Owner', 'wp-booking-simple' ),
				'none'   => __( 'Unassigned', 'wp-booking-simple' ),
			),
			'email'  => array(
				'title'  => __( 'By booking email', 'wp-booking-simple' ),
				'column' => __( 'Email', 'wp-booking-simple' ),
				'none'   => __( 'No email', 'wp-booking-simple' ),
			),
			'person' => array(
				'title'  => __( 'By person', 'wp-booking-simple' ),
				'column' => __( 'Guest', 'wp-booking-simple' ),
				'none'   => __( 'No name', 'wp-booking-simple' ),
			),
			'month'  => array(
				'title'  => __( 'By month', 'wp-booking-simple' ),
				'column' => __( 'Month of arrival', 'wp-booking-simple' ),
				'none'   => '',
			),
		);
	}

	/**
	 * Name of a group as shown.
	 *
	 * @param string $key   Kind of group.
	 * @param string $label Stored label.
	 * @return string
	 */
	private static function group_label( $key, $label ) {
		if ( 'month' === $key ) {
			return date_i18n( 'F Y', strtotime( $label . '-01' ) );
		}

		return '' !== $label ? $label : self::stat_groups()[ $key ]['none'];
	}

	/**
	 * Why the owner figures add up to more than the total.
	 *
	 * @return string
	 */
	private static function shared_note() {
		return __( 'A booking with several owners counts for each of them; its amounts are shared equally.', 'wp-booking-simple' );
	}

	/**
	 * Header and rows of the CSV export.
	 *
	 * @param array $bookings Booking rows.
	 * @return array[]
	 */
	public static function csv_rows( $bookings ) {
		$statuses     = WP_Booking_Simple_Helpers::status_labels();
		$pay_statuses = WP_Booking_Simple_Helpers::payment_statuses();
		$pay_methods  = WP_Booking_Simple_Helpers::payment_methods();
		$groups       = WP_Booking_Simple_Helpers::configured_child_groups();
		$currency     = get_option( 'wpbsl_currency', 'CHF' );

		$head = array(
			__( 'ID', 'wp-booking-simple' ),
			__( 'First name', 'wp-booking-simple' ),
			__( 'Last name', 'wp-booking-simple' ),
			__( 'Email', 'wp-booking-simple' ),
			__( 'Phone', 'wp-booking-simple' ),
			__( 'Check-in', 'wp-booking-simple' ),
			__( 'Check-out', 'wp-booking-simple' ),
			__( 'Nights', 'wp-booking-simple' ),
			__( 'Adults', 'wp-booking-simple' ),
			__( 'Kids', 'wp-booking-simple' ),
		);
		foreach ( $groups as $group ) {
			$head[] = $group['label'];
		}
		$head = array_merge(
			$head,
			array(
				__( 'Guest nights', 'wp-booking-simple' ),
				__( 'Guests per night', 'wp-booking-simple' ),
				__( 'Owner', 'wp-booking-simple' ),
				__( 'Visitors welcome', 'wp-booking-simple' ),
				__( 'Status', 'wp-booking-simple' ),
				__( 'Total price', 'wp-booking-simple' ) . ' (' . $currency . ')',
				__( 'Amount paid', 'wp-booking-simple' ) . ' (' . $currency . ')',
				__( 'Outstanding', 'wp-booking-simple' ) . ' (' . $currency . ')',
				__( 'Payment status', 'wp-booking-simple' ),
				__( 'Payment method', 'wp-booking-simple' ),
				__( 'Paid on', 'wp-booking-simple' ),
				__( 'Notes', 'wp-booking-simple' ),
				__( 'Created', 'wp-booking-simple' ),
			)
		);

		$rows = array( $head );
		foreach ( $bookings as $b ) {
			$method = isset( $b->payment_method ) ? (string) $b->payment_method : '';
			$pstat  = isset( $b->payment_status ) ? (string) $b->payment_status : 'unpaid';
			$row    = array(
				$b->id,
				$b->first_name,
				$b->last_name,
				$b->email,
				$b->phone,
				$b->check_in,
				$b->check_out,
				WP_Booking_Simple_Helpers::calculate_nights( $b->check_in, $b->check_out ),
				$b->adults,
				$b->kids,
			);
			if ( $groups ) {
				$row = array_merge( $row, array_values( WP_Booking_Simple_Helpers::split_kids( $b->kids, isset( $b->child_groups ) ? (string) $b->child_groups : '' ) ) );
			}
			$rows[] = array_merge(
				$row,
				array(
					WP_Booking_Simple_Helpers::guest_nights( $b )['total'],
					WP_Booking_Simple_Helpers::nightly_summary( $b ),
					isset( $b->owner ) ? $b->owner : '',
					! empty( $b->visitors_welcome ) ? __( 'Yes', 'wp-booking-simple' ) : __( 'No', 'wp-booking-simple' ),
					isset( $statuses[ $b->status ] ) ? $statuses[ $b->status ] : $b->status,
					number_format( (float) $b->total_price, 2, '.', '' ),
					number_format( isset( $b->amount_paid ) ? (float) $b->amount_paid : 0, 2, '.', '' ),
					number_format( WP_Booking_Simple_Helpers::amount_due( $b ), 2, '.', '' ),
					isset( $pay_statuses[ $pstat ] ) ? $pay_statuses[ $pstat ] : $pstat,
					isset( $pay_methods[ $method ] ) ? $pay_methods[ $method ] : $method,
					isset( $b->paid_on ) ? (string) $b->paid_on : '',
					isset( $b->notes ) ? $b->notes : '',
					isset( $b->created_at ) ? $b->created_at : '',
				)
			);
		}

		return $rows;
	}

	/**
	 * Nudge the admin to set up reliable email delivery.
	 *
	 * Shown only on this plugin's own admin screens, and only while SMTP
	 * delivery is disabled, so it never nags across the whole dashboard.
	 */
	public function maybe_show_smtp_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || false === strpos( (string) $screen->id, 'wp-booking-simple' ) ) {
			return;
		}

		// Don't show it on the Settings screen itself — the guidance is already there.
		if ( false !== strpos( (string) $screen->id, 'wp-booking-simple-settings' ) ) {
			return;
		}

		if ( (int) get_option( 'wpbsl_smtp_enabled', 0 ) ) {
			return;
		}

		$settings_url = admin_url( 'admin.php?page=wp-booking-simple-settings' );
		?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'WP Booking Simple is using your server\'s default mailer, which can fail to deliver booking emails. For reliable delivery (e.g. through Gmail), enable SMTP in', 'wp-booking-simple' ); ?>
				<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Settings', 'wp-booking-simple' ); ?></a>.
			</p>
		</div>
		<?php
	}

	/**
	 * Add admin menu.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'Bookings', 'wp-booking-simple' ),
			__( 'WP Booking Simple', 'wp-booking-simple' ),
			'manage_options',
			'wp-booking-simple',
			array( $this, 'render_calendar_page' ),
			'dashicons-calendar-alt',
			30
		);

		add_submenu_page(
			'wp-booking-simple',
			__( 'All Bookings', 'wp-booking-simple' ),
			__( 'All Bookings', 'wp-booking-simple' ),
			'manage_options',
			'wp-booking-simple-list',
			array( $this, 'render_list_page' )
		);

		add_submenu_page(
			'wp-booking-simple',
			__( 'Dashboard', 'wp-booking-simple' ),
			__( 'Dashboard', 'wp-booking-simple' ),
			'manage_options',
			'wp-booking-simple-dashboard',
			array( $this, 'render_dashboard_page' )
		);

		add_submenu_page(
			'wp-booking-simple',
			__( 'Settings', 'wp-booking-simple' ),
			__( 'Settings', 'wp-booking-simple' ),
			'manage_options',
			'wp-booking-simple-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Our screen hooks are toplevel_page_wp-booking-simple and
		// wp-booking-simple_page_wp-booking-simple-{list,settings}; they all
		// share the "wp-booking-simple" stem.
		if ( strpos( $hook, 'wp-booking-simple' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'wp-booking-simple-admin',
			WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			WP_BOOKING_SIMPLE_VERSION
		);

		wp_enqueue_script(
			'wp-booking-simple-admin',
			WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wpbs-fullcalendar' ),
			WP_BOOKING_SIMPLE_VERSION,
			true
		);

		wp_localize_script(
			'wp-booking-simple-admin',
			'wpbsAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'wp-booking-simple-admin' ),
				'currency'   => get_option( 'wpbsl_currency', 'CHF' ),
				'priceAdult' => floatval( get_option( 'wpbsl_price_adult', 50 ) ),
				'priceMin'   => floatval( get_option( 'wpbsl_price_min', 0 ) ),
				'childGroups' => WP_Booking_Simple_Helpers::child_groups(),
				'newStatus'  => 'confirmed',
				'i18n'    => array(
					'confirmDelete'  => __( 'Are you sure you want to delete this booking?', 'wp-booking-simple' ),
					'confirmCancel'  => WP_Booking_Simple_Email::is_on( 'cancellation' ) ? __( 'Cancel this booking and email the guest?', 'wp-booking-simple' ) : __( 'Cancel this booking? The guest is not emailed (switched off in the settings).', 'wp-booking-simple' ),
					'genericError'   => __( 'An error occurred. Please try again.', 'wp-booking-simple' ),
					'saving'         => __( 'Saving…', 'wp-booking-simple' ),
					'sending'        => __( 'Sending…', 'wp-booking-simple' ),
					'noHistory'      => __( 'No changes recorded yet.', 'wp-booking-simple' ),
					'confirmInsertDe' => __( 'Replace the confirmation, cancellation and reminder email text with the German starter?', 'wp-booking-simple' ),
					'insertedDe'     => __( 'Inserted — remember to click Save Settings.', 'wp-booking-simple' ),
					'requestFailed'  => __( 'Request failed. Please try again.', 'wp-booking-simple' ),
					'deleteFailed'   => __( 'Failed to delete booking.', 'wp-booking-simple' ),
					'pickFiles'      => __( 'Choose files to attach', 'wp-booking-simple' ),
					'useFiles'       => __( 'Attach', 'wp-booking-simple' ),
					'night'          => __( 'Night', 'wp-booking-simple' ),
					'adults'         => __( 'Adults', 'wp-booking-simple' ),
					'guests'         => __( 'Guests', 'wp-booking-simple' ),
					'owner'          => __( 'Owner', 'wp-booking-simple' ),
					'today'          => __( 'Today', 'wp-booking-simple' ),
					'month'          => __( 'Month', 'wp-booking-simple' ),
					'list'           => __( 'List', 'wp-booking-simple' ),
					'newBooking'     => __( 'New booking', 'wp-booking-simple' ),
					'booking'        => __( 'Booking', 'wp-booking-simple' ),
					'pickRows'       => __( 'Select at least one booking and an action.', 'wp-booking-simple' ),
					'confirmBulkDelete' => __( 'Permanently delete the selected bookings?', 'wp-booking-simple' ),
				),
			)
		);

		// Email template block builder (settings screen only).
		if ( false !== strpos( $hook, 'wp-booking-simple-settings' ) ) {
			wp_enqueue_media(); // Media picker for email attachments.
			wp_enqueue_script(
				'wp-booking-simple-template-builder',
				WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/js/admin-template-builder.js',
				array(),
				WP_BOOKING_SIMPLE_VERSION,
				true
			);

			wp_localize_script(
				'wp-booking-simple-template-builder',
				'wpbsBuilder',
				array(
					'mergeTags' => array(
						'{site_name}', '{guest_name}', '{first_name}', '{last_name}', '{guest_email}', '{guest_phone}',
						'{check_in}', '{check_out}', '{adults}', '{kids}', '{guests}', '{guests_per_night}', '{guest_nights}', '{total_price}', '{status}',
						'{owner}', '{visitors_welcome}', '{payment_status}', '{payment_method}', '{amount_paid}', '{amount_due}',
						'{year}', '{open_bookings}', '{open_total}',
						'{notes}', '{booking_details}', '{payment_info}', '{payment_account}', '{payment_bank}', '{payment_iban}', '{payment_twint}',
						'{manage_url}', '{manage_link}', '{admin_link}',
					),
					'i18n'      => array(
						'addBlock'      => __( 'Add block', 'wp-booking-simple' ),
						'text'          => __( 'Text', 'wp-booking-simple' ),
						'heading'       => __( 'Heading', 'wp-booking-simple' ),
						'details'       => __( 'Booking details', 'wp-booking-simple' ),
						'button'        => __( 'Button', 'wp-booking-simple' ),
						'image'         => __( 'Image', 'wp-booking-simple' ),
						'divider'       => __( 'Divider', 'wp-booking-simple' ),
						'remove'        => __( 'Remove', 'wp-booking-simple' ),
						'drag'          => __( 'Drag to reorder', 'wp-booking-simple' ),
						'label'         => __( 'Button label', 'wp-booking-simple' ),
						'url'           => __( 'Button URL (e.g. {manage_url})', 'wp-booking-simple' ),
						'imageUrl'      => __( 'Image URL', 'wp-booking-simple' ),
						'altText'       => __( 'Alt text', 'wp-booking-simple' ),
						'widthPx'       => __( 'Width (px, optional)', 'wp-booking-simple' ),
						'detailsNote'   => __( 'The styled booking-details box is inserted here.', 'wp-booking-simple' ),
						'dividerNote'   => __( 'A horizontal divider.', 'wp-booking-simple' ),
						'insertTag'     => __( 'Insert tag', 'wp-booking-simple' ),
						'empty'         => __( 'No blocks yet — add one to start building this email.', 'wp-booking-simple' ),
					),
				)
			);
		}

		// FullCalendar (bundled v6 global build; injects its own styles, no CDN).
		wp_enqueue_script(
			'wpbs-fullcalendar',
			WP_BOOKING_SIMPLE_PLUGIN_URL . 'assets/vendor/fullcalendar/index.global.min.js',
			array(),
			'6.1.10',
			true
		);
	}

	/**
	 * The built-in default text for every email template field.
	 *
	 * Used to tell an untouched field from a genuinely customised one when the
	 * settings form is saved, so the defaults keep following the site language.
	 *
	 * @return array Option key => default text.
	 */
	private function email_template_defaults() {
		$email = wp_booking_simple()->email;

		return array(
			'wpbsl_email_confirmation_subject' => $email->default_confirmation_subject(),
			'wpbsl_email_confirmation_body'    => $email->default_confirmation_body(),
			'wpbsl_email_cancellation_subject' => $email->default_cancellation_subject(),
			'wpbsl_email_cancellation_body'    => $email->default_cancellation_body(),
			'wpbsl_email_reminder_subject'     => $email->default_reminder_subject(),
			'wpbsl_email_reminder_body'        => $email->default_reminder_body(),
			'wpbsl_email_admin_subject'        => $email->default_admin_subject(),
			'wpbsl_email_admin_body'           => $email->default_admin_body(),
			'wpbsl_email_arrival_subject'      => $email->default_arrival_subject(),
			'wpbsl_email_arrival_body'         => $email->default_arrival_body(),
			'wpbsl_email_departure_subject'    => $email->default_departure_subject(),
			'wpbsl_email_departure_body'       => $email->default_departure_body(),
			'wpbsl_email_open_subject'         => $email->default_open_subject(),
			'wpbsl_email_open_body'            => $email->default_open_body(),
		);
	}

	/**
	 * Key under which the last sending of an overview is remembered (the
	 * address itself is not stored).
	 *
	 * @param int    $year  Year.
	 * @param string $email Address.
	 * @return string
	 */
	public static function open_key( $year, $email ) {
		return (int) $year . ':' . md5( strtolower( trim( $email ) ) );
	}

	/**
	 * Dashboard: who still owes money in the chosen year, with a button that
	 * emails that person the list.
	 *
	 * @param array[]  $payments Result of WP_Booking_Simple_Stats::payments().
	 * @param int      $year     Chosen year, 0 for none.
	 * @param int[]    $years    Years with bookings.
	 * @param callable $here     Builds a dashboard link.
	 * @param callable $money    Formats an amount.
	 */
	private function render_open_people( $payments, $year, $years, $here, $money ) {
		$people = WP_Booking_Simple_Stats::open_by_email( $payments );
		if ( ! $people ) {
			return;
		}
		$sent = (array) get_option( 'wpbsl_open_sent', array() );
		?>
		<h3 id="wpbs-open-people"><?php esc_html_e( 'Send an overview per person', 'wp-booking-simple' ); ?></h3>
		<?php if ( ! $year ) : ?>
			<p class="description">
				<?php esc_html_e( 'Each person gets one email with all unpaid bookings of a year. Choose the year:', 'wp-booking-simple' ); ?>
				<?php foreach ( $years as $y ) : ?>
					<a href="<?php echo esc_url( $here( array( 'year' => $y, 'from' => '', 'to' => '' ) ) . '#wpbs-open-people' ); ?>"><?php echo esc_html( $y ); ?></a>
				<?php endforeach; ?>
			</p>
			<?php
			return;
		endif;
		?>
		<p class="description">
			<?php
			/* translators: %d: year */
			echo esc_html( sprintf( __( 'One email per person with all unpaid bookings of %d, the total and the payment details. Nothing is sent before you click.', 'wp-booking-simple' ), $year ) );
			?>
		</p>
		<ul class="wpbs-open-people">
			<?php
			foreach ( $people as $person ) :
				$count = count( $person['rows'] );
				$key   = self::open_key( $year, $person['email'] );
				/* translators: %d: number of bookings */
				$label = sprintf( _n( '%d booking', '%d bookings', $count, 'wp-booking-simple' ), $count );
				/* translators: 1: recipient, 2: year, 3: number of bookings, 4: open amount */
				$ask = sprintf( __( 'Email %1$s the overview %2$d (%3$s, %4$s)?', 'wp-booking-simple' ), $person['email'], $year, $label, $money( $person['open'] ) );
				?>
				<li>
					<span class="wpbs-open-who"><strong><?php echo esc_html( $person['name'] ); ?></strong><br /><small class="wpbs-muted"><?php echo esc_html( '' !== $person['email'] ? $person['email'] : __( 'No email address', 'wp-booking-simple' ) ); ?></small></span>
					<span class="wpbs-open-sum"><strong><?php echo esc_html( $money( $person['open'] ) ); ?></strong><br /><small class="wpbs-muted"><?php echo esc_html( $label ); ?></small></span>
					<span class="wpbs-open-send">
						<?php if ( is_email( $person['email'] ) ) : ?>
							<button type="button" class="button wpbs-send-open" data-email="<?php echo esc_attr( $person['email'] ); ?>" data-year="<?php echo esc_attr( $year ); ?>" data-ask="<?php echo esc_attr( $ask ); ?>"><?php esc_html_e( 'Send overview', 'wp-booking-simple' ); ?></button>
						<?php endif; ?>
						<small class="wpbs-muted" role="status">
							<?php
							if ( ! empty( $sent[ $key ] ) ) {
								/* translators: %s: date */
								echo esc_html( sprintf( __( 'Sent on %s', 'wp-booking-simple' ), wp_date( get_option( 'date_format' ), (int) $sent[ $key ] ) ) );
							}
							?>
						</small>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * The editable table of age groups (Settings > General).
	 *
	 * @param array  $groups   Clean list of groups.
	 * @param string $currency Currency.
	 */
	private function render_child_groups( $groups, $currency ) {
		$row = function ( $i, $group ) {
			$name = 'wpbsl_child_groups[' . $i . ']';
			?>
			<tr>
				<td data-label="<?php esc_attr_e( 'Name', 'wp-booking-simple' ); ?>">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[key]" value="<?php echo esc_attr( $group['key'] ); ?>" />
					<input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $group['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Kids up to 6 years', 'wp-booking-simple' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'wp-booking-simple' ); ?>" />
				</td>
				<td data-label="<?php esc_attr_e( 'Price per night', 'wp-booking-simple' ); ?>"><input type="number" step="0.01" min="0" class="small-text" name="<?php echo esc_attr( $name ); ?>[price]" value="<?php echo esc_attr( $group['price'] ); ?>" aria-label="<?php esc_attr_e( 'Price per night', 'wp-booking-simple' ); ?>" /></td>
				<td data-label="<?php esc_attr_e( 'Default', 'wp-booking-simple' ); ?>"><input type="number" min="0" class="small-text" name="<?php echo esc_attr( $name ); ?>[default]" value="<?php echo esc_attr( $group['default'] ); ?>" aria-label="<?php esc_attr_e( 'Default', 'wp-booking-simple' ); ?>" /></td>
				<td data-label="<?php esc_attr_e( 'Needs a bed', 'wp-booking-simple' ); ?>">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[beds]" value="0" />
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[beds]" value="1" <?php checked( 1, (int) $group['beds'] ); ?> aria-label="<?php esc_attr_e( 'Needs a bed', 'wp-booking-simple' ); ?>" />
				</td>
				<td><button type="button" class="button-link wpbs-group-remove"><?php esc_html_e( 'Remove', 'wp-booking-simple' ); ?></button></td>
			</tr>
			<?php
		};
		$blank = array( 'key' => '', 'label' => '', 'price' => 0, 'default' => 0, 'beds' => 1 );
		?>
		<table class="widefat wpbs-groups" id="wpbs-groups">
			<thead><tr>
				<th><?php esc_html_e( 'Name', 'wp-booking-simple' ); ?></th>
				<th><?php echo esc_html( __( 'Price per night', 'wp-booking-simple' ) . ' (' . $currency . ')' ); ?></th>
				<th><?php esc_html_e( 'Default', 'wp-booking-simple' ); ?></th>
				<th><?php esc_html_e( 'Needs a bed', 'wp-booking-simple' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
				<?php
				foreach ( $groups as $i => $group ) {
					$row( $i, $group );
				}
				?>
			</tbody>
		</table>
		<template id="wpbs-group-template"><?php $row( '__i__', $blank ); ?></template>
		<p><button type="button" class="button" id="wpbs-group-add"><?php esc_html_e( 'Add age group', 'wp-booking-simple' ); ?></button></p>
		<p class="description"><?php esc_html_e( 'Optional, up to eight. Each group gets its own field on the booking form and its own price; 0 means free. Without groups the form has one "Kids" field. "Needs a bed" decides whether the group counts towards the maximum capacity.', 'wp-booking-simple' ); ?></p>
		<?php
	}

	/**
	 * One "Attachments" settings row for an email template.
	 *
	 * @param string $slug Template slug.
	 */
	private function render_attachment_row( $slug ) {
		$field = 'wpbsl_email_' . $slug . '_attachments';
		?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Attachments', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" rows="3" class="large-text code" placeholder="https://example.test/wp-content/uploads/payment-qr.png"><?php echo esc_textarea( get_option( $field, '' ) ); ?></textarea>
						<p>
							<button type="button" class="button wpbs-pick-files" data-target="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Add from media library', 'wp-booking-simple' ); ?></button>
							<label class="wpbs-inline-note">
								<input type="checkbox" name="<?php echo esc_attr( $field ); ?>_due_only" value="1" <?php checked( 1, (int) get_option( $field . '_due_only', 0 ) ); ?> />
								<?php esc_html_e( 'Only attach while the booking still has an outstanding balance', 'wp-booking-simple' ); ?>
							</label>
						</p>
						<p class="description"><?php esc_html_e( 'Files from the media library (images or PDF), one URL per line, up to five and 10 MB in total. Use it for a payment QR code, a house guide or a checklist.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render calendar page.
	 */
	public function render_calendar_page() {
		$bookings = wp_booking_simple()->database->get_bookings();

		$today     = current_time( 'Y-m-d' );
		$counts    = array( 'pending' => 0, 'confirmed' => 0, 'cancelled' => 0 );
		$upcoming  = 0;
		$next_in   = null;

		foreach ( $bookings as $b ) {
			if ( isset( $counts[ $b->status ] ) ) {
				$counts[ $b->status ]++;
			}
			if ( 'cancelled' !== $b->status && $b->check_in >= $today ) {
				$upcoming++;
				if ( null === $next_in || $b->check_in < $next_in ) {
					$next_in = $b->check_in;
				}
			}
		}

		$cards = array(
			array( __( 'Upcoming stays', 'wp-booking-simple' ), $upcoming, '#2271b1' ),
			array( __( 'Pending', 'wp-booking-simple' ), $counts['pending'], '#f0c987' ),
			array( __( 'Confirmed', 'wp-booking-simple' ), $counts['confirmed'], '#a3d3ab' ),
			array( __( 'Total bookings', 'wp-booking-simple' ), count( $bookings ), '#757575' ),
		);
		?>
		<div class="wrap wpbs-admin-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Booking Calendar', 'wp-booking-simple' ); ?></h1>
			<a href="#" class="page-title-action wpbsl-add-booking"><?php esc_html_e( 'Add booking', 'wp-booking-simple' ); ?></a>
			<hr class="wp-header-end" />

			<div class="wpbs-stat-cards">
				<?php foreach ( $cards as $card ) : ?>
					<div class="wpbs-stat-card" style="border-top:3px solid <?php echo esc_attr( $card[2] ); ?>;">
						<span class="wpbs-stat-number"><?php echo esc_html( $card[1] ); ?></span>
						<span class="wpbs-stat-label"><?php echo esc_html( $card[0] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<?php if ( $next_in ) : ?>
				<p class="description wpbs-intro">
					<?php
					/* translators: %s: formatted date of the next check-in */
					printf( esc_html__( 'Next check-in: %s', 'wp-booking-simple' ), '<strong>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $next_in ) ) ) . '</strong>' );
					?>
				</p>
			<?php endif; ?>

			<div class="wpbs-calendar-legend">
				<span><span class="wpbs-legend-dot wpbs-dot-pending"></span><?php esc_html_e( 'Pending', 'wp-booking-simple' ); ?></span>
				<span><span class="wpbs-legend-dot wpbs-dot-confirmed"></span><?php esc_html_e( 'Confirmed', 'wp-booking-simple' ); ?></span>
				<span><span class="wpbs-legend-dot wpbs-dot-cancelled"></span><?php esc_html_e( 'Cancelled', 'wp-booking-simple' ); ?></span>
				<span class="description"><?php esc_html_e( 'Click an entry for details.', 'wp-booking-simple' ); ?></span>
			</div>

			<div id="wpbs-calendar" data-initial-date="<?php echo esc_attr( $next_in ? $next_in : $today ); ?>"></div>
		</div>
		<?php
		$this->render_booking_modal();
	}

	/**
	 * Tab, filters, search and sorting of the bookings list, read from the URL.
	 *
	 * @return array See WP_Booking_Simple_Helpers::filter_bookings().
	 */
	private function list_args() {
		// Read-only view parameters, so no nonce is needed.
		$get  = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised below.
		$args = array();
		foreach ( array( 'view', 's', 'year', 'owner', 'orderby', 'order', 'since' ) as $key ) {
			if ( isset( $get[ $key ] ) && is_scalar( $get[ $key ] ) && '' !== (string) $get[ $key ] ) {
				$args[ $key ] = sanitize_text_field( (string) $get[ $key ] );
			}
		}

		if ( isset( $args['view'] ) && 'new' === $args['view'] ) {
			// The address keeps where "new" starts, so the list stays the same after a reload.
			$args['since'] = isset( $args['since'] ) ? (string) absint( $args['since'] ) : (string) WP_Booking_Simple_Admin_Bar::seen();
		} else {
			unset( $args['since'] );
		}

		return $args;
	}

	/**
	 * Bulk actions of the bookings list: confirm, mark as paid, delete.
	 */
	public function handle_bulk() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wp-booking-simple' ) );
		}

		check_admin_referer( 'wpbsl_bulk' );

		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids    = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) : array();
		$db     = wp_booking_simple()->database;
		$user   = wp_get_current_user();
		$done   = 0;

		foreach ( $ids as $id ) {
			$booking = $db->get_booking( $id );
			if ( ! $booking ) {
				continue;
			}

			if ( 'delete' === $action ) {
				$db->delete_booking( $id );
				++$done;
				continue;
			}

			$fields = array();
			if ( 'confirm' === $action ) {
				$fields = array( 'status' => 'confirmed' );
			} elseif ( 'paid' === $action && 'cancelled' !== $booking->status ) {
				$fields = array(
					'payment_status' => 'paid',
					'amount_paid'    => (float) $booking->total_price,
					'paid_on'        => WP_Booking_Simple_Helpers::paid_on( $booking->paid_on, (float) $booking->total_price, 0, current_time( 'Y-m-d' ) ),
				);
			}

			$changes = WP_Booking_Simple_Helpers::compute_changes( $booking, $fields );
			if ( $changes ) {
				$db->update_booking( $id, $fields );
				$db->insert_history( $id, $changes, $user->display_name );
				++$done;
			}
		}

		$back = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'wpbs_done', $done, $back ? $back : admin_url( 'admin.php?page=wp-booking-simple-list' ) ) );
		exit;
	}

	/**
	 * Render list page.
	 */
	public function render_list_page() {
		$all    = wp_booking_simple()->database->get_bookings();
		$today  = current_time( 'Y-m-d' );
		$args   = $this->list_args();
		$labels = array(
			'new'       => __( 'New', 'wp-booking-simple' ),
			'all'       => __( 'All', 'wp-booking-simple' ),
			'upcoming'  => __( 'Current and upcoming', 'wp-booking-simple' ),
			'past'      => __( 'Past', 'wp-booking-simple' ),
			'open'      => __( 'Past with open balance', 'wp-booking-simple' ),
			'pending'   => __( 'Pending', 'wp-booking-simple' ),
			'confirmed' => __( 'Confirmed', 'wp-booking-simple' ),
			'cancelled' => __( 'Cancelled', 'wp-booking-simple' ),
		);

		$counts = array_fill_keys( array_keys( $labels ), 0 );
		$years  = array();
		foreach ( $all as $b ) {
			foreach ( $counts as $tab => $n ) {
				if ( WP_Booking_Simple_Helpers::in_view( $b, $tab, $today ) ) {
					++$counts[ $tab ];
				}
			}
			$years[ WP_Booking_Simple_Helpers::stay_year( $b->check_in, $b->check_out ) ] = true;
		}
		krsort( $years );
		$waiting       = WP_Booking_Simple_Admin_Bar::waiting( $all, isset( $args['since'] ) ? (int) $args['since'] : null );
		$counts['new'] = count( $waiting );
		if ( ! $waiting && ! isset( $args['since'] ) ) {
			unset( $labels['new'] );
		}

		// Opens with what comes next; a search looks through everything.
		if ( ! isset( $args['view'], $labels[ $args['view'] ] ) ) {
			$args['view'] = $counts['upcoming'] && ! isset( $args['s'] ) && ! isset( $args['year'] ) ? 'upcoming' : 'all';
		}
		$sorted          = isset( $args['orderby'] );
		$args['orderby'] = $sorted ? $args['orderby'] : ( 'new' === $args['view'] ? 'id' : 'check_in' );
		if ( ! isset( $args['order'] ) ) {
			$args['order'] = ! $sorted && 'upcoming' === $args['view'] ? 'asc' : 'desc';
		}

		$rows     = WP_Booking_Simple_Helpers::filter_bookings( 'new' === $args['view'] ? $waiting : $all, $args, $today );
		$per_page = 25;
		$pages    = max( 1, (int) ceil( count( $rows ) / $per_page ) );
		$page     = isset( $_GET['paged'] ) ? min( $pages, max( 1, absint( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$shown    = array_slice( $rows, ( $page - 1 ) * $per_page, $per_page );
		$new_ids  = WP_Booking_Simple_Admin_Bar::new_ids( $waiting );
		WP_Booking_Simple_Admin_Bar::mark_seen( $new_ids, array_map( 'intval', wp_list_pluck( 'new' === $args['view'] ? $waiting : $shown, 'id' ) ) );

		$list_url   = admin_url( 'admin.php?page=wp-booking-simple-list' );
		$encoded    = array_map( 'rawurlencode', $args );
		$export_url = wp_nonce_url( add_query_arg( array_merge( $encoded, array( 'action' => 'wpbsl_export_csv' ) ), admin_url( 'admin-post.php' ) ), 'wpbsl_export_csv' );
		$owners     = WP_Booking_Simple_Helpers::parse_owners( get_option( 'wpbsl_owners', '' ) );
		$statuses   = WP_Booking_Simple_Helpers::status_labels();
		$pay_labels = WP_Booking_Simple_Helpers::payment_statuses();
		$cur        = get_option( 'wpbsl_currency', 'CHF' );
		$date       = get_option( 'date_format' );
		$columns    = array(
			'id'          => __( 'ID', 'wp-booking-simple' ),
			'guest'       => __( 'Guest', 'wp-booking-simple' ),
			'check_in'    => __( 'Check-in', 'wp-booking-simple' ),
			'check_out'   => __( 'Check-out', 'wp-booking-simple' ),
			'guests'      => __( 'Guests', 'wp-booking-simple' ),
			''            => __( 'Owner', 'wp-booking-simple' ),
			'total_price' => __( 'Price', 'wp-booking-simple' ),
		);
		?>
		<div class="wrap wpbs-admin-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'All Bookings', 'wp-booking-simple' ); ?></h1>
			<a href="#" class="page-title-action wpbsl-add-booking"><?php esc_html_e( 'Add booking', 'wp-booking-simple' ); ?></a>
			<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php echo esc_html( sprintf( /* translators: %d: number of bookings in the file */ __( 'Export CSV (%d)', 'wp-booking-simple' ), count( $rows ) ) ); ?></a>
			<hr class="wp-header-end" />

			<?php if ( isset( $_GET['wpbs_done'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d: number of bookings */ __( '%d bookings changed.', 'wp-booking-simple' ), absint( $_GET['wpbs_done'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
			<?php endif; ?>

			<nav class="wpbs-list-tabs" aria-label="<?php esc_attr_e( 'Filter bookings', 'wp-booking-simple' ); ?>">
				<?php foreach ( $labels as $tab => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'view', $tab, $list_url ) ); ?>"<?php echo $tab === $args['view'] ? ' class="is-active" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?> <span><?php echo esc_html( $counts[ $tab ] ); ?></span></a>
				<?php endforeach; ?>
			</nav>

			<form method="get" class="wpbs-list-filter">
				<input type="hidden" name="page" value="wp-booking-simple-list" />
				<input type="hidden" name="view" value="<?php echo esc_attr( $args['view'] ); ?>" />
				<?php if ( isset( $args['since'] ) ) : ?>
					<input type="hidden" name="since" value="<?php echo esc_attr( $args['since'] ); ?>" />
				<?php endif; ?>
				<input type="search" name="s" value="<?php echo esc_attr( isset( $args['s'] ) ? $args['s'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone, note or #ID', 'wp-booking-simple' ); ?>" aria-label="<?php esc_attr_e( 'Search bookings', 'wp-booking-simple' ); ?>" />
				<select name="year" aria-label="<?php esc_attr_e( 'Year', 'wp-booking-simple' ); ?>">
					<option value=""><?php esc_html_e( 'All years', 'wp-booking-simple' ); ?></option>
					<?php foreach ( array_keys( $years ) as $year ) : ?>
						<option value="<?php echo esc_attr( $year ); ?>" <?php selected( isset( $args['year'] ) ? $args['year'] : '', (string) $year ); ?>><?php echo esc_html( $year ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( $owners ) : ?>
				<select name="owner" aria-label="<?php esc_attr_e( 'Owner', 'wp-booking-simple' ); ?>">
					<option value=""><?php esc_html_e( 'All owners', 'wp-booking-simple' ); ?></option>
					<?php foreach ( $owners as $owner ) : ?>
						<option value="<?php echo esc_attr( $owner ); ?>" <?php selected( isset( $args['owner'] ) ? $args['owner'] : '', $owner ); ?>><?php echo esc_html( $owner ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php endif; ?>
				<button type="submit" class="button"><?php esc_html_e( 'Apply', 'wp-booking-simple' ); ?></button>
				<?php if ( isset( $args['s'] ) || isset( $args['year'] ) || isset( $args['owner'] ) ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'view', $args['view'], $list_url ) ); ?>"><?php esc_html_e( 'Reset', 'wp-booking-simple' ); ?></a>
				<?php endif; ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wpbs-bulk-form">
			<input type="hidden" name="action" value="wpbsl_bulk" />
			<?php wp_nonce_field( 'wpbsl_bulk' ); ?>
			<div class="wpbs-list-bar">
				<select name="bulk_action" aria-label="<?php esc_attr_e( 'Bulk actions', 'wp-booking-simple' ); ?>">
					<option value=""><?php esc_html_e( 'Bulk actions', 'wp-booking-simple' ); ?></option>
					<option value="confirm"><?php esc_html_e( 'Confirm', 'wp-booking-simple' ); ?></option>
					<option value="paid"><?php esc_html_e( 'Mark as paid', 'wp-booking-simple' ); ?></option>
					<option value="delete"><?php esc_html_e( 'Delete', 'wp-booking-simple' ); ?></option>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Apply', 'wp-booking-simple' ); ?></button>
				<span class="wpbs-list-count"><?php echo esc_html( sprintf( /* translators: %d: number of bookings */ _n( '%d booking', '%d bookings', count( $rows ), 'wp-booking-simple' ), count( $rows ) ) ); ?></span>
			</div>
			<table class="widefat striped wpbs-bookings-table">
				<thead>
					<tr>
						<td class="manage-column check-column"><input type="checkbox" aria-label="<?php esc_attr_e( 'Select all', 'wp-booking-simple' ); ?>" /></td>
						<?php foreach ( $columns as $key => $label ) : ?>
							<?php
							if ( '' === $key ) {
								echo '<th scope="col">' . esc_html( $label ) . '</th>';
								continue;
							}
							$active = $key === $args['orderby'];
							$next   = $active && 'asc' === $args['order'] ? 'desc' : 'asc';
							?>
							<th scope="col"<?php echo $active ? ' aria-sort="' . ( 'asc' === $args['order'] ? 'ascending' : 'descending' ) . '"' : ''; ?>><a href="<?php echo esc_url( add_query_arg( array_merge( $encoded, array( 'orderby' => $key, 'order' => $next ) ), $list_url ) ); ?>"><?php echo esc_html( $label ); ?><?php echo $active ? ( 'asc' === $args['order'] ? ' ↑' : ' ↓' ) : ''; ?></a></th>
						<?php endforeach; ?>
						<th scope="col"><?php esc_html_e( 'Payment', 'wp-booking-simple' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'wp-booking-simple' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'wp-booking-simple' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $shown ) ) : ?>
						<tr class="no-items">
							<td colspan="11"><?php esc_html_e( 'No bookings found.', 'wp-booking-simple' ); ?></td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $shown as $booking ) : ?>
						<?php
						$pay_key = isset( $booking->payment_status ) ? $booking->payment_status : 'unpaid';
						$nights  = WP_Booking_Simple_Helpers::calculate_nights( $booking->check_in, $booking->check_out );
						?>
						<tr>
							<th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $booking->id ); ?>" aria-label="<?php echo esc_attr( '#' . $booking->id ); ?>" /></th>
							<td data-label="<?php esc_attr_e( 'ID', 'wp-booking-simple' ); ?>"><?php echo esc_html( $booking->id ); ?></td>
							<td class="wpbsl-col-guest" data-label="<?php esc_attr_e( 'Guest', 'wp-booking-simple' ); ?>"><span>
								<a href="#" class="wpbs-view-booking" data-id="<?php echo esc_attr( $booking->id ); ?>"><strong><?php echo esc_html( trim( $booking->first_name . ' ' . $booking->last_name ) ); ?></strong></a>
								<?php if ( in_array( (int) $booking->id, $new_ids, true ) ) : ?>
									<span class="wpbsl-new"><?php esc_html_e( 'New', 'wp-booking-simple' ); ?></span>
								<?php endif; ?>
								<?php if ( $booking->email ) : ?>
									<br /><a class="wpbs-muted" href="mailto:<?php echo esc_attr( $booking->email ); ?>"><?php echo esc_html( $booking->email ); ?></a>
								<?php endif; ?>
								<?php if ( $booking->phone ) : ?>
									<br /><a class="wpbs-muted" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $booking->phone ) ); ?>"><?php echo esc_html( $booking->phone ); ?></a>
								<?php endif; ?>
								<?php if ( $booking->notes ) : ?>
									<br /><small class="wpbs-muted" title="<?php echo esc_attr( $booking->notes ); ?>"><?php echo esc_html( wp_trim_words( $booking->notes, 10 ) ); ?></small>
								<?php endif; ?>
							</span></td>
							<td data-label="<?php esc_attr_e( 'Check-in', 'wp-booking-simple' ); ?>"><?php echo esc_html( date_i18n( $date, strtotime( $booking->check_in ) ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Check-out', 'wp-booking-simple' ); ?>"><span><?php echo esc_html( date_i18n( $date, strtotime( $booking->check_out ) ) ); ?><br /><small class="wpbs-muted"><?php echo esc_html( sprintf( /* translators: %d: number of nights */ _n( '%d night', '%d nights', $nights, 'wp-booking-simple' ), $nights ) ); ?></small></span></td>
							<td data-label="<?php esc_attr_e( 'Guests', 'wp-booking-simple' ); ?>"><?php echo esc_html( WP_Booking_Simple_Helpers::guests_label( $booking ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Owner', 'wp-booking-simple' ); ?>"><?php echo esc_html( ! empty( $booking->owner ) ? $booking->owner : '—' ); ?></td>
							<td data-label="<?php esc_attr_e( 'Price', 'wp-booking-simple' ); ?>"><?php echo esc_html( number_format_i18n( (float) $booking->total_price, 2 ) . ' ' . $cur ); ?></td>
							<td data-label="<?php esc_attr_e( 'Payment', 'wp-booking-simple' ); ?>"><span>
								<span class="wpbs-pay wpbs-pay-<?php echo esc_attr( $pay_key ); ?>"><?php echo esc_html( isset( $pay_labels[ $pay_key ] ) ? $pay_labels[ $pay_key ] : $pay_key ); ?></span>
								<?php if ( WP_Booking_Simple_Helpers::amount_due( $booking ) > 0 && (float) $booking->amount_paid > 0 ) : ?>
									<br /><small class="wpbs-muted"><?php echo esc_html( sprintf( /* translators: %s: open amount */ __( '%s open', 'wp-booking-simple' ), number_format_i18n( WP_Booking_Simple_Helpers::amount_due( $booking ), 2 ) . ' ' . $cur ) ); ?></small>
								<?php endif; ?>
							</span></td>
							<td data-label="<?php esc_attr_e( 'Status', 'wp-booking-simple' ); ?>">
								<span class="wpbs-status wpbs-status-<?php echo esc_attr( $booking->status ); ?>"><?php echo esc_html( isset( $statuses[ $booking->status ] ) ? $statuses[ $booking->status ] : $booking->status ); ?></span>
							</td>
							<td class="wpbsl-col-actions">
								<a href="#" class="wpbs-view-booking" data-id="<?php echo esc_attr( $booking->id ); ?>"><?php esc_html_e( 'View / Edit', 'wp-booking-simple' ); ?></a>
								<?php if ( 'confirmed' !== $booking->status && 'cancelled' !== $booking->status ) : ?>
									<a href="#" class="wpbs-set-status" data-id="<?php echo esc_attr( $booking->id ); ?>" data-status="confirmed"><?php esc_html_e( 'Confirm', 'wp-booking-simple' ); ?></a>
								<?php endif; ?>
								<?php if ( 'cancelled' !== $booking->status ) : ?>
									<a href="#" class="wpbs-set-status" data-id="<?php echo esc_attr( $booking->id ); ?>" data-status="cancelled"><?php esc_html_e( 'Cancel', 'wp-booking-simple' ); ?></a>
								<?php endif; ?>
								<a href="#" class="wpbs-delete-booking" data-id="<?php echo esc_attr( $booking->id ); ?>"><?php esc_html_e( 'Delete', 'wp-booking-simple' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</form>

			<?php if ( $pages > 1 ) : ?>
				<nav class="wpbs-list-pages" aria-label="<?php esc_attr_e( 'Pages', 'wp-booking-simple' ); ?>">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( array_merge( $encoded, array( 'paged' => '%#%' ) ), $list_url ),
								'format'    => '',
								'current'   => $page,
								'total'     => $pages,
								'prev_text' => '‹',
								'next_text' => '›',
							)
						)
					);
					?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
		$this->render_booking_modal();
	}

	/**
	 * Render the booking view/edit modal (shared by the list and calendar
	 * screens). Fields are populated client-side via AJAX.
	 */
	public function render_booking_modal() {
		$owners   = WP_Booking_Simple_Helpers::parse_owners( get_option( 'wpbsl_owners', '' ) );
		$statuses = WP_Booking_Simple_Helpers::status_labels();
		$cur = get_option( 'wpbsl_currency', 'CHF' );
		?>
		<div id="wpbsl-modal" class="wpbsl-modal" style="display:none;" aria-hidden="true">
			<div class="wpbsl-modal-backdrop"></div>
			<div class="wpbsl-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="wpbsl-modal-title">
				<div class="wpbsl-modal-head">
					<h2 id="wpbsl-modal-title"><span id="wpbsl-modal-kind"><?php esc_html_e( 'Booking', 'wp-booking-simple' ); ?></span> <span id="wpbsl-modal-id"></span></h2>
					<button type="button" class="wpbsl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'wp-booking-simple' ); ?>">&times;</button>
				</div>
				<div class="wpbsl-modal-body">
					<form id="wpbs-edit-form" class="wpbs-edit-form">
						<input type="hidden" name="id" id="wpbs-f-id" value="" />
						<input type="hidden" name="create" id="wpbs-f-create" value="" />

						<div class="wpbs-edit-grid">
							<label><?php esc_html_e( 'First name', 'wp-booking-simple' ); ?><input type="text" name="first_name" id="wpbs-f-first_name" /></label>
							<label><?php esc_html_e( 'Last name', 'wp-booking-simple' ); ?><input type="text" name="last_name" id="wpbs-f-last_name" /></label>
							<label><?php esc_html_e( 'Email', 'wp-booking-simple' ); ?><input type="email" name="email" id="wpbs-f-email" /></label>
							<label><?php esc_html_e( 'Phone', 'wp-booking-simple' ); ?><input type="text" name="phone" id="wpbs-f-phone" /></label>
							<label><?php esc_html_e( 'Check-in', 'wp-booking-simple' ); ?><input type="date" name="check_in" id="wpbs-f-check_in" /></label>
							<label><?php esc_html_e( 'Check-out', 'wp-booking-simple' ); ?><input type="date" name="check_out" id="wpbs-f-check_out" /></label>
							<label><?php esc_html_e( 'Adults', 'wp-booking-simple' ); ?><input type="number" min="1" name="adults" id="wpbs-f-adults" /></label>
							<?php foreach ( WP_Booking_Simple_Helpers::child_groups() as $group_key => $group ) : ?>
							<label><?php echo esc_html( $group['label'] ); ?><input type="number" min="0" name="children[<?php echo esc_attr( $group_key ); ?>]" class="wpbs-f-children" data-group="<?php echo esc_attr( $group_key ); ?>" /></label>
							<?php endforeach; ?>
							<div class="wpbs-owner-field" role="group" aria-labelledby="wpbs-owner-label">
								<span id="wpbs-owner-label"><?php esc_html_e( 'Owner', 'wp-booking-simple' ); ?></span>
								<div id="wpbs-owner-choices" class="wpbs-owner-choices" data-owners="<?php echo esc_attr( wp_json_encode( $owners ) ); ?>"></div>
								<?php if ( ! $owners ) : ?>
									<small><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-booking-simple-settings#form' ) ); ?>"><?php esc_html_e( 'Enter the owner names in the settings', 'wp-booking-simple' ); ?></a></small>
								<?php endif; ?>
							</div>
							<label><?php esc_html_e( 'Visitors welcome', 'wp-booking-simple' ); ?>
								<select name="visitors_welcome" id="wpbs-f-visitors_welcome">
									<option value="0"><?php esc_html_e( 'No', 'wp-booking-simple' ); ?></option>
									<option value="1"><?php esc_html_e( 'Yes', 'wp-booking-simple' ); ?></option>
								</select>
							</label>
							<label><?php esc_html_e( 'Status', 'wp-booking-simple' ); ?>
								<select name="status" id="wpbs-f-status">
									<?php foreach ( $statuses as $k => $v ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="wpbs-price-field"><?php echo esc_html( sprintf( /* translators: %s currency */ __( 'Total price (%s)', 'wp-booking-simple' ), $cur ) ); ?>
								<span class="wpbs-price-row">
									<input type="number" step="0.01" min="0" name="total_price" id="wpbs-f-total_price" />
									<button type="button" class="button" id="wpbs-recalc-price"><?php esc_html_e( 'Recalc', 'wp-booking-simple' ); ?></button>
								</span>
							</label>
						</div>

						<details class="wpbs-nightly-details" id="wpbs-nightly-details">
							<summary><?php esc_html_e( 'Guests per night', 'wp-booking-simple' ); ?> <span id="wpbs-nightly-hint" class="wpbs-nightly-hint"></span></summary>
							<p class="description"><?php esc_html_e( 'Correct how many people actually stayed each night. Empty fields mean "as booked". Click "Recalc" to price the stay from these numbers.', 'wp-booking-simple' ); ?></p>
							<div id="wpbs-nightly-table"></div>
						</details>

						<fieldset class="wpbs-pay-fieldset">
							<legend><?php esc_html_e( 'Payment', 'wp-booking-simple' ); ?></legend>
							<div class="wpbs-edit-grid">
								<label><?php esc_html_e( 'Payment status', 'wp-booking-simple' ); ?>
									<select name="payment_status" id="wpbs-f-payment_status">
										<?php foreach ( WP_Booking_Simple_Helpers::payment_statuses() as $k => $v ) : ?>
											<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label><?php esc_html_e( 'Payment method', 'wp-booking-simple' ); ?>
									<select name="payment_method" id="wpbs-f-payment_method">
										<option value="">&mdash;</option>
										<?php foreach ( WP_Booking_Simple_Helpers::payment_methods() as $k => $v ) : ?>
											<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label><?php echo esc_html( sprintf( /* translators: %s currency */ __( 'Amount paid (%s)', 'wp-booking-simple' ), $cur ) ); ?><input type="number" step="0.01" min="0" name="amount_paid" id="wpbs-f-amount_paid" /></label>
								<label><?php esc_html_e( 'Paid on', 'wp-booking-simple' ); ?><input type="date" name="paid_on" id="wpbs-f-paid_on" /></label>
							</div>
						</fieldset>

						<label class="wpbs-notes-field"><?php esc_html_e( 'Notes', 'wp-booking-simple' ); ?>
							<textarea name="notes" id="wpbs-f-notes" rows="3"></textarea>
						</label>

						<label class="wpbs-only-new wpbs-notify"><input type="checkbox" name="notify_guest" value="1" /> <?php esc_html_e( 'Email the confirmation to the guest', 'wp-booking-simple' ); ?></label>

						<div class="wpbsl-modal-actions">
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'wp-booking-simple' ); ?></button>
							<button type="button" class="button wpbs-only-edit" id="wpbs-send-reminder"><?php esc_html_e( 'Send payment reminder', 'wp-booking-simple' ); ?></button>
							<span id="wpbs-edit-msg" class="wpbs-edit-msg"></span>
						</div>
					</form>

					<div class="wpbs-history wpbs-only-edit">
						<h3><?php esc_html_e( 'Change history', 'wp-booking-simple' ); ?></h3>
						<div id="wpbs-history-list"></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the insights dashboard.
	 */
	public function render_dashboard_page() {
		// Optional check-in date-range filter (read-only GET, no nonce needed).
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$by     = isset( $_GET['by'] ) ? sanitize_key( wp_unslash( $_GET['by'] ) ) : 'owner'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$groups = self::stat_groups();
		$by     = isset( $groups[ $by ] ) ? $by : 'owner';
		$pay    = isset( $_GET['pay'] ) && 'all' === $_GET['pay'] ? 'all' : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$bookings = wp_booking_simple()->database->get_bookings();
		$years    = array();
		foreach ( $bookings as $b ) {
			$years[] = WP_Booking_Simple_Helpers::stay_year( $b->check_in, $b->check_out );
		}
		$years = array_unique( array_filter( $years ) );
		rsort( $years );

		// A year or a range of arrival days.
		$year = isset( $_GET['year'] ) ? absint( $_GET['year'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$from = $year ? '' : $from;
		$to   = $year ? '' : $to;

		$bookings = $year ? self::of_year( $bookings, $year ) : WP_Booking_Simple_Helpers::filter_by_date_range( $bookings, $from, $to );
		$stats    = WP_Booking_Simple_Stats::summarize( $bookings );
		$payments = WP_Booking_Simple_Stats::payments( $bookings, current_time( 'Y-m-d' ) );
		$open     = array_filter( array_column( $payments, 'open' ) );
		$here     = static function ( $change ) use ( $year, $from, $to, $by, $pay ) {
			return add_query_arg( array_filter( array_merge( array( 'page' => 'wp-booking-simple-dashboard', 'year' => $year, 'from' => $from, 'to' => $to, 'by' => $by, 'pay' => $pay ), $change ) ), admin_url( 'admin.php' ) );
		};
		$cur      = get_option( 'wpbsl_currency', 'CHF' );
		$t        = $stats['totals'];

		$export_args = array( 'action' => 'wpbsl_export_csv' );
		if ( $year ) {
			$export_args['year'] = $year;
		}
		if ( '' !== $from ) {
			$export_args['from'] = $from;
		}
		if ( '' !== $to ) {
			$export_args['to'] = $to;
		}
		$export_url = wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin-post.php' ) ), 'wpbsl_export_csv' );

		$money = function ( $v ) use ( $cur ) {
			return number_format_i18n( (float) $v, 2 ) . ' ' . $cur;
		};
		$pay_methods  = WP_Booking_Simple_Helpers::payment_methods();
		$cards = array(
			array( __( 'Bookings', 'wp-booking-simple' ), $t['bookings'], '#2271b1' ),
			array( __( 'Nights booked', 'wp-booking-simple' ), $t['nights'], '#3858e9' ),
			array( __( 'Days', 'wp-booking-simple' ), $t['days'], '#3858e9' ),
			array( __( 'Guests', 'wp-booking-simple' ), $t['guests'], '#00a32a' ),
			array( __( 'Guest nights', 'wp-booking-simple' ), $t['guest_nights'], '#007a7a' ),
			array( __( 'Revenue', 'wp-booking-simple' ), $money( $t['revenue'] ), '#8B0000' ),
			array( __( 'Collected', 'wp-booking-simple' ), $money( $t['collected'] ), '#a3d3ab' ),
			array( __( 'Outstanding', 'wp-booking-simple' ), $money( $t['outstanding'] ), '#f0c987' ),
		);
		?>
		<div class="wrap wpbs-admin-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Booking Dashboard', 'wp-booking-simple' ); ?></h1>
			<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'wp-booking-simple' ); ?></a>
			<hr class="wp-header-end" />
			<p class="description"><?php esc_html_e( 'Insights across all non-cancelled bookings. A stay over New Year counts for the year with more of its nights. The CSV export follows the selection below.', 'wp-booking-simple' ); ?></p>

			<nav class="wpbs-list-tabs" aria-label="<?php esc_attr_e( 'Year', 'wp-booking-simple' ); ?>">
				<a href="<?php echo esc_url( $here( array( 'year' => 0, 'from' => '', 'to' => '' ) ) ); ?>"<?php echo ! $year && '' === $from . $to ? ' class="is-active" aria-current="page"' : ''; ?>><?php esc_html_e( 'All years', 'wp-booking-simple' ); ?></a>
				<?php foreach ( $years as $y ) : ?>
					<a href="<?php echo esc_url( $here( array( 'year' => $y, 'from' => '', 'to' => '' ) ) ); ?>"<?php echo $y === $year ? ' class="is-active" aria-current="page"' : ''; ?>><?php echo esc_html( $y ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="wpbs-dash-bar">
			<form method="get" class="wpbs-dash-filter">
				<input type="hidden" name="page" value="wp-booking-simple-dashboard" />
				<input type="hidden" name="by" value="<?php echo esc_attr( $by ); ?>" />
				<input type="hidden" name="pay" value="<?php echo esc_attr( $pay ); ?>" />
				<label><?php esc_html_e( 'From', 'wp-booking-simple' ); ?>
					<input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" />
				</label>
				<label><?php esc_html_e( 'To', 'wp-booking-simple' ); ?>
					<input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" />
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Apply', 'wp-booking-simple' ); ?></button>
				<?php if ( '' !== $from || '' !== $to ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-booking-simple-dashboard' ) ); ?>" class="button-link"><?php esc_html_e( 'Reset', 'wp-booking-simple' ); ?></a>
				<?php endif; ?>
			</form>

			<?php if ( $years ) : ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpbs-dash-filter">
				<input type="hidden" name="action" value="wpbsl_export_pdf" />
				<?php wp_nonce_field( 'wpbsl_export_pdf', '_wpnonce', false ); ?>
				<label><?php esc_html_e( 'Year', 'wp-booking-simple' ); ?>
					<select name="year">
						<?php foreach ( $years as $y ) : ?>
							<option value="<?php echo esc_attr( $y ); ?>" <?php selected( $year ? $year : (int) current_time( 'Y' ), $y ); ?>><?php echo esc_html( $y ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="wpbs-dash-check"><input type="checkbox" name="all" value="1" checked /> <?php esc_html_e( 'List every payment', 'wp-booking-simple' ); ?></label>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Download PDF', 'wp-booking-simple' ); ?></button>
			</form>
			<?php endif; ?>
			</div>

			<div class="wpbs-stat-cards">
				<?php foreach ( $cards as $c ) : ?>
					<div class="wpbs-stat-card" style="border-top:3px solid <?php echo esc_attr( $c[2] ); ?>;">
						<span class="wpbs-stat-number"><?php echo esc_html( $c[1] ); ?></span>
						<span class="wpbs-stat-label"><?php echo esc_html( $c[0] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="wpbs-dash-panel wpbs-dash-wide" id="wpbs-groups">
				<h2><?php esc_html_e( 'Statistics', 'wp-booking-simple' ); ?></h2>
				<nav class="wpbs-list-tabs" aria-label="<?php esc_attr_e( 'Statistics', 'wp-booking-simple' ); ?>">
					<?php foreach ( $groups as $key => $group ) : ?>
						<a href="<?php echo esc_url( $here( array( 'by' => $key ) ) . '#wpbs-groups' ); ?>"<?php echo $key === $by ? ' class="is-active" aria-current="page"' : ''; ?>><?php echo esc_html( $group['title'] ); ?> <span><?php echo esc_html( count( $stats[ 'by_' . $key ] ) ); ?></span></a>
					<?php endforeach; ?>
				</nav>
				<?php if ( ! $t['bookings'] ) : ?>
					<p class="description"><?php esc_html_e( 'No data yet.', 'wp-booking-simple' ); ?></p>
				<?php else : ?>
					<table class="widefat striped wpbs-dash-table">
						<thead><tr>
							<th colspan="2"><?php echo esc_html( $groups[ $by ]['column'] ); ?></th>
							<th><?php esc_html_e( 'Bookings', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Nights', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Days', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Guest nights', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Expected', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Received', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Open', 'wp-booking-simple' ); ?></th>
						</tr></thead>
						<tbody>
						<?php $top = max( 1, max( array_column( $stats[ 'by_' . $by ], 'nights' ) ) ); ?>
						<?php foreach ( $stats[ 'by_' . $by ] as $g ) : ?>
							<tr>
								<td><strong><?php echo esc_html( self::group_label( $by, $g['label'] ) ); ?></strong><?php echo $g['details'] ? '<br /><small class="wpbs-muted">' . esc_html( implode( ', ', $g['details'] ) ) . '</small>' : ''; ?></td>
								<td class="wpbs-dash-barcell"><span class="wpbs-bar-track"><span class="wpbs-bar-fill" style="width:<?php echo esc_attr( round( $g['nights'] / $top * 100 ) ); ?>%;"></span></span></td>
								<td><?php echo esc_html( $g['bookings'] ); ?></td>
								<td><?php echo esc_html( $g['nights'] ); ?></td>
								<td><?php echo esc_html( $g['days'] ); ?></td>
								<td><?php echo esc_html( $g['guest_nights'] ); ?></td>
								<td><?php echo esc_html( $money( $g['expected'] ) ); ?></td>
								<td><?php echo esc_html( $money( $g['received'] ) ); ?></td>
								<td<?php echo $g['open'] > 0 ? ' class="wpbs-dash-open"' : ''; ?>><?php echo esc_html( $money( $g['open'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
						<tfoot><tr>
							<th colspan="2"><?php esc_html_e( 'Total', 'wp-booking-simple' ); ?></th>
							<th><?php echo esc_html( $t['bookings'] ); ?></th>
							<th><?php echo esc_html( $t['nights'] ); ?></th>
							<th><?php echo esc_html( $t['days'] ); ?></th>
							<th><?php echo esc_html( $t['guest_nights'] ); ?></th>
							<th><?php echo esc_html( $money( $t['revenue'] ) ); ?></th>
							<th><?php echo esc_html( $money( $t['collected'] ) ); ?></th>
							<th><?php echo esc_html( $money( $t['outstanding'] ) ); ?></th>
						</tr></tfoot>
					</table>
					<?php if ( 'owner' === $by && array_sum( array_column( $stats['by_owner'], 'bookings' ) ) > $t['bookings'] ) : ?>
						<p class="description"><?php echo esc_html( self::shared_note() ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<div class="wpbs-dash-panel wpbs-dash-wide" id="wpbs-payments">
				<h2><?php esc_html_e( 'Payments: expected and received', 'wp-booking-simple' ); ?></h2>
				<nav class="wpbs-list-tabs" aria-label="<?php esc_attr_e( 'Payments', 'wp-booking-simple' ); ?>">
					<a href="<?php echo esc_url( $here( array( 'pay' => 'open' ) ) . '#wpbs-payments' ); ?>"<?php echo 'open' === $pay ? ' class="is-active" aria-current="page"' : ''; ?>><?php esc_html_e( 'Unpaid', 'wp-booking-simple' ); ?> <span><?php echo esc_html( count( $open ) ); ?></span></a>
					<a href="<?php echo esc_url( $here( array( 'pay' => 'all' ) ) . '#wpbs-payments' ); ?>"<?php echo 'all' === $pay ? ' class="is-active" aria-current="page"' : ''; ?>><?php esc_html_e( 'All', 'wp-booking-simple' ); ?> <span><?php echo esc_html( count( $payments ) ); ?></span></a>
				</nav>
				<?php
				$listed = 'all' === $pay ? $payments : array_filter(
					$payments,
					static function ( $p ) {
						return $p['open'] > 0;
					}
				);
				?>
				<?php if ( ! $listed ) : ?>
					<p class="description"><?php echo esc_html( $payments ? __( 'Everything is paid.', 'wp-booking-simple' ) : __( 'No data yet.', 'wp-booking-simple' ) ); ?></p>
				<?php else : ?>
					<table class="widefat striped wpbs-dash-table wpbs-dash-pay">
						<thead><tr>
							<th><?php esc_html_e( 'Guest', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Stay', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Owner', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Payment', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Expected', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Received', 'wp-booking-simple' ); ?></th>
							<th><?php esc_html_e( 'Difference', 'wp-booking-simple' ); ?></th>
						</tr></thead>
						<tbody>
						<?php
						$pay_labels = WP_Booking_Simple_Helpers::payment_statuses();
						/* translators: date format of short dates in lists */
						$short = __( 'Y-m-d', 'wp-booking-simple' );
						foreach ( $listed as $p ) :
							$b      = $p['booking'];
							$state  = isset( $pay_labels[ $b->payment_status ] ) ? $b->payment_status : 'unpaid';
							?>
							<tr>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-booking-simple-list&view=all&s=' . rawurlencode( '#' . $b->id ) ) ); ?>"><strong><?php echo esc_html( '' !== $p['name'] ? $p['name'] : '#' . $b->id ); ?></strong></a><?php echo $b->email ? '<br /><small class="wpbs-muted">' . esc_html( $b->email ) . '</small>' : ''; ?></td>
								<td data-label="<?php esc_attr_e( 'Stay', 'wp-booking-simple' ); ?>"><?php echo esc_html( date_i18n( $short, strtotime( $b->check_in ) ) . ' – ' . date_i18n( $short, strtotime( $b->check_out ) ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Owner', 'wp-booking-simple' ); ?>"><?php echo esc_html( $b->owner ? $b->owner : '—' ); ?></td>
								<td data-label="<?php esc_attr_e( 'Payment', 'wp-booking-simple' ); ?>"><div><span class="wpbs-pay wpbs-pay-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $pay_labels[ $state ] ); ?></span><?php echo $b->paid_on ? '<br /><small class="wpbs-muted">' . esc_html( date_i18n( $short, strtotime( $b->paid_on ) ) . ( isset( $pay_methods[ $b->payment_method ] ) ? ' · ' . $pay_methods[ $b->payment_method ] : '' ) ) . '</small>' : ''; ?><?php echo $p['open'] > 0 && ! $p['over'] ? '<br /><small class="wpbs-muted">' . esc_html__( 'Stay not over yet', 'wp-booking-simple' ) . '</small>' : ''; ?></div></td>
								<td data-label="<?php esc_attr_e( 'Expected', 'wp-booking-simple' ); ?>"><?php echo esc_html( $money( $p['expected'] ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Received', 'wp-booking-simple' ); ?>"><?php echo esc_html( $money( $p['received'] ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Difference', 'wp-booking-simple' ); ?>"<?php echo $p['open'] > 0 ? ' class="wpbs-dash-open"' : ''; ?>><?php echo esc_html( $money( $p['difference'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
						<tfoot><tr>
							<th colspan="4"><?php esc_html_e( 'Total', 'wp-booking-simple' ); ?></th>
							<th data-label="<?php esc_attr_e( 'Expected', 'wp-booking-simple' ); ?>"><?php echo esc_html( $money( array_sum( array_column( $listed, 'expected' ) ) ) ); ?></th>
							<th data-label="<?php esc_attr_e( 'Received', 'wp-booking-simple' ); ?>"><?php echo esc_html( $money( array_sum( array_column( $listed, 'received' ) ) ) ); ?></th>
							<th data-label="<?php esc_attr_e( 'Difference', 'wp-booking-simple' ); ?>"><?php echo esc_html( $money( array_sum( array_column( $listed, 'difference' ) ) ) ); ?></th>
						</tr></tfoot>
					</table>
				<?php endif; ?>
				<?php $this->render_open_people( $payments, $year, $years, $here, $money ); ?>
			</div>

			<div class="wpbs-dash-grid">
				<div class="wpbs-dash-panel">
					<h2><?php esc_html_e( 'Payments by method', 'wp-booking-simple' ); ?></h2>
					<?php if ( empty( $stats['by_method'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'No payments recorded yet.', 'wp-booking-simple' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<tbody>
							<?php foreach ( $stats['by_method'] as $m ) : ?>
								<tr>
									<td><?php echo esc_html( $m['method'] && isset( $pay_methods[ $m['method'] ] ) ? $pay_methods[ $m['method'] ] : __( 'Unspecified', 'wp-booking-simple' ) ); ?></td>
									<td><?php echo esc_html( $m['count'] ); ?>&times;</td>
									<td><strong><?php echo esc_html( $money( $m['amount'] ) ); ?></strong></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<div class="wpbs-dash-panel">
					<h2><?php esc_html_e( 'Other', 'wp-booking-simple' ); ?></h2>
					<ul class="wpbs-dash-list">
						<li><?php echo esc_html( sprintf( /* translators: %d count */ __( 'Adults: %d', 'wp-booking-simple' ), $t['adults'] ) ); ?></li>
						<li><?php echo esc_html( sprintf( /* translators: %d count */ __( 'Kids: %d', 'wp-booking-simple' ), $t['kids'] ) ); ?></li>
						<?php foreach ( WP_Booking_Simple_Helpers::configured_child_groups() as $group_key => $group ) : ?>
							<li class="wpbs-dash-sub"><?php echo esc_html( $group['label'] . ': ' . ( isset( $t['children'][ $group_key ] ) ? $t['children'][ $group_key ] : 0 ) ); ?></li>
						<?php endforeach; ?>
						<li><?php echo esc_html( sprintf( /* translators: %d count */ __( 'Bookings welcoming visitors: %d', 'wp-booking-simple' ), $t['visitors'] ) ); ?></li>
						<li><?php echo esc_html( sprintf( /* translators: %d count */ __( 'Cancelled bookings: %d', 'wp-booking-simple' ), $t['cancelled'] ) ); ?></li>
					</ul>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Sanitize a JSON string of email builder blocks into a safe, whitelisted
	 * JSON string (or '' when empty/invalid).
	 *
	 * @param string $raw JSON from the builder's hidden field.
	 * @return string
	 */
	private function sanitize_blocks_json( $raw ) {
		if ( '' === trim( (string) $raw ) ) {
			return '';
		}

		$blocks = json_decode( (string) $raw, true );

		if ( ! is_array( $blocks ) ) {
			return '';
		}

		$clean = array();

		foreach ( $blocks as $block ) {
			$type = isset( $block['type'] ) ? $block['type'] : '';

			switch ( $type ) {
				case 'heading':
				case 'text':
					$clean[] = array(
						'type' => $type,
						'text' => sanitize_textarea_field( isset( $block['text'] ) ? $block['text'] : '' ),
					);
					break;

				case 'details':
				case 'divider':
					$clean[] = array( 'type' => $type );
					break;

				case 'button':
					$url = trim( (string) ( isset( $block['url'] ) ? $block['url'] : '' ) );
					$url = ( '' !== $url && false !== strpos( $url, '{' ) ) ? sanitize_text_field( $url ) : esc_url_raw( $url );
					$clean[] = array(
						'type'  => 'button',
						'label' => sanitize_text_field( isset( $block['label'] ) ? $block['label'] : '' ),
						'url'   => $url,
					);
					break;

				case 'image':
					$clean[] = array(
						'type'  => 'image',
						'src'   => esc_url_raw( isset( $block['src'] ) ? $block['src'] : '' ),
						'alt'   => sanitize_text_field( isset( $block['alt'] ) ? $block['alt'] : '' ),
						'width' => absint( isset( $block['width'] ) ? $block['width'] : 0 ),
					);
					break;
			}
		}

		return $clean ? wp_json_encode( $clean ) : '';
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wp-booking-simple' ) );
		}

		if ( isset( $_POST['wpbsl_save_settings'] ) && check_admin_referer( 'wpbsl_settings' ) ) {
			// Validate and sanitize input.
			$price_adult              = isset( $_POST['wpbsl_price_adult'] ) ? floatval( $_POST['wpbsl_price_adult'] ) : 0;
			$price_kid                = isset( $_POST['wpbsl_price_kid'] ) ? floatval( $_POST['wpbsl_price_kid'] ) : 0;
			$price_min                = isset( $_POST['wpbsl_price_min'] ) ? max( 0, floatval( $_POST['wpbsl_price_min'] ) ) : 0;
			$child_groups             = WP_Booking_Simple_Helpers::sanitize_child_groups( isset( $_POST['wpbsl_child_groups'] ) ? wp_unslash( $_POST['wpbsl_child_groups'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned field by field.
			$currency                 = isset( $_POST['wpbsl_currency'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_currency'] ) ) : 'CHF';
			$email_from               = isset( $_POST['wpbsl_email_from'] ) ? sanitize_email( wp_unslash( $_POST['wpbsl_email_from'] ) ) : '';
			$email_from_name          = isset( $_POST['wpbsl_email_from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_email_from_name'] ) ) : '';
			$event_location           = isset( $_POST['wpbsl_event_location'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_event_location'] ) ) : '';
			$admin_notification_email = isset( $_POST['wpbsl_admin_notification_email'] ) ? sanitize_email( wp_unslash( $_POST['wpbsl_admin_notification_email'] ) ) : '';
			$chalet_capacity          = isset( $_POST['wpbsl_chalet_capacity'] ) ? absint( $_POST['wpbsl_chalet_capacity'] ) : 10;

			// Booking entry options.
			$min_nights       = isset( $_POST['wpbsl_min_nights'] ) ? max( 1, absint( $_POST['wpbsl_min_nights'] ) ) : 1;
			$max_nights       = isset( $_POST['wpbsl_max_nights'] ) ? absint( $_POST['wpbsl_max_nights'] ) : 0;
			$min_advance_days = isset( $_POST['wpbsl_min_advance_days'] ) ? absint( $_POST['wpbsl_min_advance_days'] ) : 0;
			$max_advance_days = isset( $_POST['wpbsl_max_advance_days'] ) ? absint( $_POST['wpbsl_max_advance_days'] ) : 0;
			$default_adults   = isset( $_POST['wpbsl_default_adults'] ) ? max( 1, absint( $_POST['wpbsl_default_adults'] ) ) : 2;
			$default_kids     = isset( $_POST['wpbsl_default_kids'] ) ? absint( $_POST['wpbsl_default_kids'] ) : 0;
			$show_last_name   = isset( $_POST['wpbsl_show_last_name'] ) ? 1 : 0;
			$show_phone       = isset( $_POST['wpbsl_show_phone'] ) ? 1 : 0;
			$show_kids        = isset( $_POST['wpbsl_show_kids'] ) ? 1 : 0;
			$show_notes       = isset( $_POST['wpbsl_show_notes'] ) ? 1 : 0;
			$auto_confirm     = isset( $_POST['wpbsl_auto_confirm'] ) ? 1 : 0;
			$show_owner       = isset( $_POST['wpbsl_show_owner'] ) ? 1 : 0;
			$owners           = isset( $_POST['wpbsl_owners'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wpbsl_owners'] ) ) : '';
			$show_visitors    = isset( $_POST['wpbsl_show_visitors'] ) ? 1 : 0;
			$tooltip          = isset( $_POST['wpbsl_tooltip'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wpbsl_tooltip'] ) ) : '';
			$form_of_address  = WP_Booking_Simple_Abilities::sanitize_value( isset( $_POST['wpbsl_form_of_address'] ) ? sanitize_key( wp_unslash( $_POST['wpbsl_form_of_address'] ) ) : '', 'form_of_address' );
			$color_scheme     = ( isset( $_POST['wpbsl_color_scheme'] ) && 'theme' === $_POST['wpbsl_color_scheme'] ) ? 'theme' : 'plugin';

			// Children who take a bed by default (the groups have their own numbers).
			$default_beds = $default_adults + ( $child_groups ? 0 : $default_kids );
			foreach ( $child_groups as $group ) {
				$default_beds += $group['beds'] ? $group['default'] : 0;
			}

			// SMTP / email delivery options.
			$smtp_enabled    = isset( $_POST['wpbsl_smtp_enabled'] ) ? 1 : 0;
			$smtp_host       = isset( $_POST['wpbsl_smtp_host'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_smtp_host'] ) ) : '';
			$smtp_port       = isset( $_POST['wpbsl_smtp_port'] ) ? absint( $_POST['wpbsl_smtp_port'] ) : 587;
			$smtp_encryption = isset( $_POST['wpbsl_smtp_encryption'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_smtp_encryption'] ) ) : 'tls';
			$smtp_encryption = in_array( $smtp_encryption, array( 'none', 'ssl', 'tls' ), true ) ? $smtp_encryption : 'tls';
			$smtp_auth       = isset( $_POST['wpbsl_smtp_auth'] ) ? 1 : 0;
			$smtp_username   = isset( $_POST['wpbsl_smtp_username'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_smtp_username'] ) ) : '';
			// Password: keep the stored value when the field is left blank. Not
			// text-sanitised (that would strip valid characters); it is only
			// ever handed to PHPMailer, and stored encrypted.
			$smtp_password_input = isset( $_POST['wpbsl_smtp_password'] ) ? trim( (string) wp_unslash( $_POST['wpbsl_smtp_password'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$smtp_password_plain = '' === $smtp_password_input ? WP_Booking_Simple_Helpers::decrypt_secret( get_option( 'wpbsl_smtp_password', '' ) ) : $smtp_password_input;
			$smtp_password       = WP_Booking_Simple_Helpers::encrypt_secret( $smtp_password_plain );

			// TWINT / Swiss QR-bill payment options.
			$qr_enabled = isset( $_POST['wpbsl_qr_enabled'] ) ? 1 : 0;
			$qr_name    = isset( $_POST['wpbsl_qr_creditor_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_qr_creditor_name'] ) ) : '';
			$qr_iban    = isset( $_POST['wpbsl_qr_creditor_iban'] ) ? WP_Booking_Simple_Helpers::normalize_iban( wp_unslash( $_POST['wpbsl_qr_creditor_iban'] ) ) : '';
			$qr_address = isset( $_POST['wpbsl_qr_creditor_address'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_qr_creditor_address'] ) ) : '';
			$qr_city    = isset( $_POST['wpbsl_qr_creditor_city'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_qr_creditor_city'] ) ) : '';
			$qr_country = isset( $_POST['wpbsl_qr_creditor_country'] ) ? strtoupper( substr( sanitize_text_field( wp_unslash( $_POST['wpbsl_qr_creditor_country'] ) ), 0, 2 ) ) : 'CH';
			$qr_bank    = isset( $_POST['wpbsl_qr_bank_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_qr_bank_name'] ) ) : '';
			$qr_paylink = isset( $_POST['wpbsl_qr_twint_paylink'] ) ? esc_url_raw( wp_unslash( $_POST['wpbsl_qr_twint_paylink'] ) ) : '';
			$qr_tlabel  = isset( $_POST['wpbsl_qr_twint_label'] ) ? sanitize_text_field( wp_unslash( $_POST['wpbsl_qr_twint_label'] ) ) : '';

			// Email template options. Subjects are plain text; bodies allow safe
			// HTML. Saving a blank value resets that template to its built-in
			// default, which is also what an unedited field is stored as.
			$template_fields = array(
				'wpbsl_email_confirmation_subject' => 'subject',
				'wpbsl_email_confirmation_body'    => 'body',
				'wpbsl_email_cancellation_subject' => 'subject',
				'wpbsl_email_cancellation_body'    => 'body',
				'wpbsl_email_reminder_subject'     => 'subject',
				'wpbsl_email_reminder_body'        => 'body',
				'wpbsl_email_admin_subject'        => 'subject',
				'wpbsl_email_admin_body'           => 'body',
				'wpbsl_email_arrival_subject'      => 'subject',
				'wpbsl_email_arrival_body'         => 'body',
				'wpbsl_email_departure_subject'    => 'subject',
				'wpbsl_email_departure_body'       => 'body',
			);
			// The form pre-fills each field with the rendered default, so simply
			// opening this tab and pressing Save would otherwise freeze the
			// default into the option in whatever language the admin was viewing
			// - and the emails would stay in that language for good. Storing a
			// blank whenever the text still equals the current default keeps the
			// template following the site language until it is really edited.
			$template_defaults = $this->email_template_defaults();

			$template_values = array();
			foreach ( $template_fields as $field_key => $field_type ) {
				if ( ! isset( $_POST[ $field_key ] ) ) {
					$template_values[ $field_key ] = '';
					continue;
				}
				$raw   = wp_unslash( $_POST[ $field_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised on the next line (wp_kses_post / sanitize_text_field).
				$value = ( 'body' === $field_type ) ? wp_kses_post( $raw ) : sanitize_text_field( $raw );

				if ( isset( $template_defaults[ $field_key ] ) && trim( $value ) === trim( $template_defaults[ $field_key ] ) ) {
					$value = '';
				}

				$template_values[ $field_key ] = $value;
			}

			// Attachments per email type: media-library URLs and the "only while owed" switch.
			$attachment_values = array();
			foreach ( array( 'confirmation', 'cancellation', 'reminder', 'open', 'arrival', 'departure' ) as $att_slug ) {
				$att_key = 'wpbsl_email_' . $att_slug . '_attachments';
				$att_ok  = array();
				if ( isset( $_POST[ $att_key ] ) ) {
					foreach ( preg_split( '/[\r\n]+/', (string) wp_unslash( $_POST[ $att_key ] ) ) as $att_line ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each line is reduced to a URL below.
						$att_line = trim( $att_line );
						if ( preg_match( '#^https?://#i', $att_line ) ) {
							$att_ok[] = esc_url_raw( $att_line );
						}
					}
				}
				$attachment_values[ $att_key ]               = implode( "\n", array_slice( array_unique( $att_ok ), 0, 5 ) );
				$attachment_values[ $att_key . '_due_only' ] = isset( $_POST[ $att_key . '_due_only' ] ) ? 1 : 0;
			}

			// Calendar sync: imported feeds and export options.
			$ical_feeds = '';
			if ( isset( $_POST['wpbsl_ical_feeds'] ) ) {
				$ical_lines = array();
				foreach ( preg_split( '/[\r\n]+/', (string) wp_unslash( $_POST['wpbsl_ical_feeds'] ) ) as $ical_line ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each line is reduced to a URL below.
					$ical_line = trim( $ical_line );
					if ( preg_match( '#^https?://#i', $ical_line ) ) {
						$ical_lines[] = esc_url_raw( $ical_line );
					}
				}
				$ical_feeds = implode( "\n", array_unique( $ical_lines ) );
			}
			$ical_names = isset( $_POST['wpbsl_ical_export_names'] ) ? 1 : 0;

			// A switch for every automatic email; days before and hour of day for the scheduled ones.
			$schedule_values = array();
			foreach ( array_keys( WP_Booking_Simple_Email::automatic() ) as $mail_type ) {
				$schedule_values[ 'wpbsl_mail_' . $mail_type . '_enabled' ] = isset( $_POST[ 'wpbsl_mail_' . $mail_type . '_enabled' ] ) ? 1 : 0;
			}
			foreach ( array_keys( WP_Booking_Simple_Scheduler::types() ) as $sched_type ) {
				$schedule_values[ 'wpbsl_mail_' . $sched_type . '_days' ]    = isset( $_POST[ 'wpbsl_mail_' . $sched_type . '_days' ] ) ? min( 60, absint( $_POST[ 'wpbsl_mail_' . $sched_type . '_days' ] ) ) : 0;
				$schedule_values[ 'wpbsl_mail_' . $sched_type . '_hour' ]    = isset( $_POST[ 'wpbsl_mail_' . $sched_type . '_hour' ] ) ? min( 23, absint( $_POST[ 'wpbsl_mail_' . $sched_type . '_hour' ] ) ) : 9;
			}

			// Visual builder blocks (JSON) per template.
			$block_values = array();
			foreach ( array( 'confirmation', 'cancellation', 'reminder', 'open', 'admin', 'arrival', 'departure' ) as $slug ) {
				$block_key                   = 'wpbsl_email_' . $slug . '_blocks';
				$block_raw                   = isset( $_POST[ $block_key ] ) ? wp_unslash( $_POST[ $block_key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by sanitize_blocks_json().
				$block_values[ $block_key ]  = $this->sanitize_blocks_json( $block_raw );
			}

			// Validate emails.
			if ( ! is_email( $email_from ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Invalid email from address.', 'wp-booking-simple' ) . '</p></div>';
			} elseif ( ! empty( $admin_notification_email ) && ! is_email( $admin_notification_email ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Invalid admin notification email address.', 'wp-booking-simple' ) . '</p></div>';
			} elseif ( $max_nights > 0 && $max_nights < $min_nights ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Maximum nights cannot be less than minimum nights.', 'wp-booking-simple' ) . '</p></div>';
			} elseif ( $max_advance_days > 0 && $max_advance_days < $min_advance_days ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Maximum advance days cannot be less than minimum advance days.', 'wp-booking-simple' ) . '</p></div>';
			} elseif ( $default_beds > $chalet_capacity ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Default guests cannot exceed the maximum capacity.', 'wp-booking-simple' ) . '</p></div>';
			} elseif ( $smtp_enabled && '' === $smtp_host ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Please enter an SMTP host (e.g. smtp.gmail.com) to enable SMTP delivery.', 'wp-booking-simple' ) . '</p></div>';
			} elseif ( $qr_enabled && ! WP_Booking_Simple_Helpers::is_valid_ch_iban( $qr_iban ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Please enter a valid Swiss/Liechtenstein IBAN (CH… or LI…) to enable TWINT / QR-bill payments.', 'wp-booking-simple' ) . '</p></div>';
			} else {
				update_option( 'wpbsl_price_adult', $price_adult );
				update_option( 'wpbsl_price_kid', $price_kid );
				update_option( 'wpbsl_price_min', $price_min );
				update_option( 'wpbsl_child_groups', $child_groups );
				update_option( 'wpbsl_currency', $currency );
				update_option( 'wpbsl_email_from', $email_from );
				update_option( 'wpbsl_email_from_name', $email_from_name );
				update_option( 'wpbsl_event_location', $event_location );
				update_option( 'wpbsl_admin_notification_email', $admin_notification_email );
				update_option( 'wpbsl_chalet_capacity', $chalet_capacity );
				update_option( 'wpbsl_min_nights', $min_nights );
				update_option( 'wpbsl_max_nights', $max_nights );
				update_option( 'wpbsl_min_advance_days', $min_advance_days );
				update_option( 'wpbsl_max_advance_days', $max_advance_days );
				update_option( 'wpbsl_default_adults', $default_adults );
				update_option( 'wpbsl_default_kids', $default_kids );
				foreach ( array_keys( WP_Booking_Simple_Helpers::required_fields() ) as $field ) {
					update_option( 'wpbsl_require_' . $field, isset( $_POST[ 'wpbsl_require_' . $field ] ) ? 1 : 0 );
				}
				update_option( 'wpbsl_show_last_name', $show_last_name );
				update_option( 'wpbsl_show_phone', $show_phone );
				update_option( 'wpbsl_show_kids', $show_kids );
				update_option( 'wpbsl_show_notes', $show_notes );
				update_option( 'wpbsl_auto_confirm', $auto_confirm );
				update_option( 'wpbsl_show_owner', $show_owner );
				update_option( 'wpbsl_owners', $owners );
				update_option( 'wpbsl_show_visitors', $show_visitors );
				update_option( 'wpbsl_color_scheme', $color_scheme );
				update_option( 'wpbsl_form_of_address', $form_of_address );
				update_option( 'wpbsl_tooltip', $tooltip );
				update_option( 'wpbsl_smtp_enabled', $smtp_enabled );
				update_option( 'wpbsl_smtp_host', $smtp_host );
				update_option( 'wpbsl_smtp_port', $smtp_port );
				update_option( 'wpbsl_smtp_encryption', $smtp_encryption );
				update_option( 'wpbsl_smtp_auth', $smtp_auth );
				update_option( 'wpbsl_smtp_username', $smtp_username );
				update_option( 'wpbsl_smtp_password', $smtp_password );
				update_option( 'wpbsl_qr_enabled', $qr_enabled );
				update_option( 'wpbsl_qr_creditor_name', $qr_name );
				update_option( 'wpbsl_qr_creditor_iban', $qr_iban );
				update_option( 'wpbsl_qr_creditor_address', $qr_address );
				update_option( 'wpbsl_qr_creditor_city', $qr_city );
				update_option( 'wpbsl_qr_creditor_country', $qr_country );
				update_option( 'wpbsl_qr_bank_name', $qr_bank );
				update_option( 'wpbsl_qr_twint_paylink', $qr_paylink );
				update_option( 'wpbsl_qr_twint_label', $qr_tlabel );
				foreach ( $template_values as $field_key => $field_value ) {
					update_option( $field_key, $field_value );
				}
				foreach ( $block_values as $field_key => $field_value ) {
					update_option( $field_key, $field_value );
				}
				foreach ( $schedule_values as $field_key => $field_value ) {
					update_option( $field_key, $field_value );
				}
				foreach ( $attachment_values as $field_key => $field_value ) {
					update_option( $field_key, $field_value );
				}
				update_option( 'wpbsl_ical_feeds', $ical_feeds );
				update_option( 'wpbsl_ical_export_names', $ical_names );
				if ( isset( $_POST['wpbsl_ical_regenerate'] ) ) {
					delete_option( 'wpbsl_ical_token' );
				}
				// Fetch the imported calendars right away so problems show up now.
				WP_Booking_Simple_Ical::sync( true );
				echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'wp-booking-simple' ) . '</p></div>';
			}
		}

		$price_adult     = get_option( 'wpbsl_price_adult', 50 );
		$price_kid       = get_option( 'wpbsl_price_kid', 25 );
		$currency        = get_option( 'wpbsl_currency', 'CHF' );
		$email_from      = get_option( 'wpbsl_email_from', get_option( 'admin_email' ) );
		$email_from_name = get_option( 'wpbsl_email_from_name', get_bloginfo( 'name' ) );

		// Which settings tab to show. Posted back on save so the same tab stays open.
		$tabs       = array(
			'general'   => __( 'General', 'wp-booking-simple' ),
			'rules'     => __( 'Booking Rules', 'wp-booking-simple' ),
			'form'      => __( 'Booking Form', 'wp-booking-simple' ),
			'email'     => __( 'Email Delivery', 'wp-booking-simple' ),
			'templates' => __( 'Email Templates', 'wp-booking-simple' ),
			'sync'      => __( 'Calendar Sync', 'wp-booking-simple' ),
		);
		$active_tab = isset( $_POST['wpbsl_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['wpbsl_active_tab'] ) ) : 'general';
		$active     = isset( $tabs[ $active_tab ] ) ? $active_tab : 'general';
		?>
		<div class="wrap wpbs-admin-wrap wpbs-settings">
			<h1><?php esc_html_e( 'Booking Settings', 'wp-booking-simple' ); ?></h1>
			<form method="post" action="">
				<?php wp_nonce_field( 'wpbsl_settings' ); ?>
				<input type="hidden" name="wpbsl_active_tab" id="wpbsl_active_tab" value="<?php echo esc_attr( $active ); ?>" />

				<nav class="nav-tab-wrapper wpbs-settings-tabs">
					<?php foreach ( $tabs as $slug => $label ) : ?>
						<a href="#<?php echo esc_attr( $slug ); ?>" class="nav-tab<?php echo $active === $slug ? ' nav-tab-active' : ''; ?>" data-tab="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>

				<div class="wpbs-tab-panel<?php echo 'general' === $active ? ' is-active' : ''; ?>" data-tab="general">
				<h2 class="title"><?php esc_html_e( 'Pricing & Notifications', 'wp-booking-simple' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="wpbsl_price_adult"><?php esc_html_e( 'Price per Adult (per night)', 'wp-booking-simple' ); ?></label>
						</th>
						<td>
							<input type="number" step="0.01" id="wpbsl_price_adult" name="wpbsl_price_adult" value="<?php echo esc_attr( $price_adult ); ?>" class="regular-text" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpbsl_price_kid"><?php esc_html_e( 'Price per Kid (per night)', 'wp-booking-simple' ); ?></label>
						</th>
						<td>
							<input type="number" step="0.01" id="wpbsl_price_kid" name="wpbsl_price_kid" value="<?php echo esc_attr( $price_kid ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Used as long as no age groups are set up below.', 'wp-booking-simple' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Age groups for kids', 'wp-booking-simple' ); ?></th>
						<td>
							<?php $this->render_child_groups( WP_Booking_Simple_Helpers::sanitize_child_groups( get_option( 'wpbsl_child_groups', array() ) ), $currency ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpbsl_price_min"><?php esc_html_e( 'Minimum price per night', 'wp-booking-simple' ); ?></label>
						</th>
						<td>
							<input type="number" step="0.01" min="0" id="wpbsl_price_min" name="wpbsl_price_min" value="<?php echo esc_attr( get_option( 'wpbsl_price_min', 0 ) ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Charged for a night when the guests add up to less. 0 for none.', 'wp-booking-simple' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpbsl_currency"><?php esc_html_e( 'Currency', 'wp-booking-simple' ); ?></label>
						</th>
						<td>
							<input type="text" id="wpbsl_currency" name="wpbsl_currency" value="<?php echo esc_attr( $currency ); ?>" class="regular-text" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpbsl_email_from"><?php esc_html_e( 'Email From Address', 'wp-booking-simple' ); ?></label>
						</th>
						<td>
							<input type="email" id="wpbsl_email_from" name="wpbsl_email_from" value="<?php echo esc_attr( $email_from ); ?>" class="regular-text" />
						</td>
					</tr>
				<tr>
					<th scope="row">
						<label for="wpbsl_email_from_name"><?php esc_html_e( 'Email From Name', 'wp-booking-simple' ); ?></label>
					</th>
					<td>
						<input type="text" id="wpbsl_email_from_name" name="wpbsl_email_from_name" value="<?php echo esc_attr( $email_from_name ); ?>" class="regular-text" />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="wpbsl_event_location"><?php esc_html_e( 'Address in calendar entries', 'wp-booking-simple' ); ?></label>
					</th>
					<td>
						<input type="text" id="wpbsl_event_location" name="wpbsl_event_location" value="<?php echo esc_attr( get_option( 'wpbsl_event_location', '' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Example Street 1, 8000 Zurich', 'wp-booking-simple' ); ?>" />
						<p class="description"><?php esc_html_e( 'Shown as the location of the calendar file (.ics) attached to booking emails.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="wpbsl_admin_notification_email"><?php esc_html_e( 'Admin Notification Email', 'wp-booking-simple' ); ?></label>
					</th>
					<td>
						<input type="email" id="wpbsl_admin_notification_email" name="wpbsl_admin_notification_email" value="<?php echo esc_attr( get_option( 'wpbsl_admin_notification_email', get_option( 'admin_email' ) ) ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Email address to receive notifications when new bookings are made.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="wpbsl_chalet_capacity"><?php esc_html_e( 'Maximum capacity (guests)', 'wp-booking-simple' ); ?></label>
					</th>
					<td>
						<input type="number" id="wpbsl_chalet_capacity" name="wpbsl_chalet_capacity" value="<?php echo esc_attr( get_option( 'wpbsl_chalet_capacity', 10 ) ); ?>" min="1" class="regular-text" />
						<p class="description"><?php esc_html_e( 'The number of beds: adults plus kids per night. Age groups without "Needs a bed" do not count.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'TWINT / QR-bill Payments', 'wp-booking-simple' ); ?></h2>
			<p class="description wpbs-intro">
				<?php esc_html_e( 'Show a Swiss QR-bill on the guest\'s booking-management page so they can pay the outstanding balance by scanning it with TWINT or any Swiss banking app. This is free — it only needs your IBAN, with no merchant account or transaction fees.', 'wp-booking-simple' ); ?>
			</p>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable QR payments', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_qr_enabled" value="1" <?php checked( 1, (int) get_option( 'wpbsl_qr_enabled', 0 ) ); ?> />
							<?php esc_html_e( 'Offer TWINT / QR-bill payment on the manage-booking page.', 'wp-booking-simple' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_creditor_name"><?php esc_html_e( 'Account holder (name)', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_qr_creditor_name" name="wpbsl_qr_creditor_name" value="<?php echo esc_attr( get_option( 'wpbsl_qr_creditor_name', '' ) ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_creditor_iban"><?php esc_html_e( 'IBAN', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="text" id="wpbsl_qr_creditor_iban" name="wpbsl_qr_creditor_iban" value="<?php echo esc_attr( get_option( 'wpbsl_qr_creditor_iban', '' ) ); ?>" class="regular-text" placeholder="CH93 0076 2011 6238 5295 7" />
						<p class="description"><?php esc_html_e( 'Your Swiss or Liechtenstein IBAN (CH… or LI…).', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_creditor_address"><?php esc_html_e( 'Address (street & number)', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_qr_creditor_address" name="wpbsl_qr_creditor_address" value="<?php echo esc_attr( get_option( 'wpbsl_qr_creditor_address', '' ) ); ?>" class="regular-text" placeholder="Musterstrasse 1" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_creditor_city"><?php esc_html_e( 'Address (postal code & town)', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_qr_creditor_city" name="wpbsl_qr_creditor_city" value="<?php echo esc_attr( get_option( 'wpbsl_qr_creditor_city', '' ) ); ?>" class="regular-text" placeholder="8000 Zürich" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_creditor_country"><?php esc_html_e( 'Country code', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_qr_creditor_country" name="wpbsl_qr_creditor_country" value="<?php echo esc_attr( get_option( 'wpbsl_qr_creditor_country', 'CH' ) ); ?>" class="small-text" maxlength="2" placeholder="CH" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_bank_name"><?php esc_html_e( 'Bank name (optional)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="text" id="wpbsl_qr_bank_name" name="wpbsl_qr_bank_name" value="<?php echo esc_attr( get_option( 'wpbsl_qr_bank_name', '' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Example Bank', 'wp-booking-simple' ); ?>" />
						<p class="description"><?php esc_html_e( 'Shown in the payment details on the confirmation email and at checkout.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_twint_paylink"><?php esc_html_e( 'TWINT Pay link (optional)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="url" id="wpbsl_qr_twint_paylink" name="wpbsl_qr_twint_paylink" value="<?php echo esc_attr( get_option( 'wpbsl_qr_twint_paylink', '' ) ); ?>" class="regular-text" placeholder="https://go.twint.ch/..." />
						<p class="description"><?php esc_html_e( 'Your TWINT pay-link URL (from portal.twint.ch). Shown as a \'Pay with TWINT\' button alongside the QR code.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_qr_twint_label"><?php esc_html_e( 'TWINT link text (optional)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="text" id="wpbsl_qr_twint_label" name="wpbsl_qr_twint_label" value="<?php echo esc_attr( get_option( 'wpbsl_qr_twint_label', '' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Pay with TWINT', 'wp-booking-simple' ); ?>" />
						<p class="description"><?php esc_html_e( 'The clickable text for the {payment_twint} email link. Defaults to "Pay with TWINT".', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
			</table>

			</div><!-- /general -->

			<div class="wpbs-tab-panel<?php echo 'rules' === $active ? ' is-active' : ''; ?>" data-tab="rules">
			<table class="form-table">
				<tr>
					<th scope="row"><label for="wpbsl_min_nights"><?php esc_html_e( 'Minimum Stay (nights)', 'wp-booking-simple' ); ?></label></th>
					<td><input type="number" id="wpbsl_min_nights" name="wpbsl_min_nights" value="<?php echo esc_attr( get_option( 'wpbsl_min_nights', 1 ) ); ?>" min="1" class="small-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_max_nights"><?php esc_html_e( 'Maximum Stay (nights)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="number" id="wpbsl_max_nights" name="wpbsl_max_nights" value="<?php echo esc_attr( get_option( 'wpbsl_max_nights', 0 ) ); ?>" min="0" class="small-text" />
						<p class="description"><?php esc_html_e( 'Set to 0 for no maximum.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_min_advance_days"><?php esc_html_e( 'Minimum Advance Notice (days)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="number" id="wpbsl_min_advance_days" name="wpbsl_min_advance_days" value="<?php echo esc_attr( get_option( 'wpbsl_min_advance_days', 0 ) ); ?>" min="0" class="small-text" />
						<p class="description"><?php esc_html_e( 'Earliest a guest may check in, in days from today. 0 = today allowed.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_max_advance_days"><?php esc_html_e( 'Booking Window (days ahead)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="number" id="wpbsl_max_advance_days" name="wpbsl_max_advance_days" value="<?php echo esc_attr( get_option( 'wpbsl_max_advance_days', 0 ) ); ?>" min="0" class="small-text" />
						<p class="description"><?php esc_html_e( 'How far ahead guests may book, in days. 0 = no limit.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'New Bookings', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_auto_confirm" value="1" <?php checked( 1, (int) get_option( 'wpbsl_auto_confirm', 0 ) ); ?> />
							<?php esc_html_e( 'Confirm new bookings automatically (skip the pending step).', 'wp-booking-simple' ); ?>
						</label>
					</td>
				</tr>
			</table>

			</div><!-- /rules -->

			<div class="wpbs-tab-panel<?php echo 'form' === $active ? ' is-active' : ''; ?>" data-tab="form">
			<table class="form-table">
				<tr>
					<th scope="row"><label for="wpbsl_default_adults"><?php esc_html_e( 'Default Adults', 'wp-booking-simple' ); ?></label></th>
					<td><input type="number" id="wpbsl_default_adults" name="wpbsl_default_adults" value="<?php echo esc_attr( get_option( 'wpbsl_default_adults', 2 ) ); ?>" min="1" class="small-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_default_kids"><?php esc_html_e( 'Default Kids', 'wp-booking-simple' ); ?></label></th>
					<td><input type="number" id="wpbsl_default_kids" name="wpbsl_default_kids" value="<?php echo esc_attr( get_option( 'wpbsl_default_kids', 0 ) ); ?>" min="0" class="small-text" />
						<p class="description"><?php esc_html_e( 'Only without age groups; each group has its own default number.', 'wp-booking-simple' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Required fields', 'wp-booking-simple' ); ?></th>
					<td class="wpbs-required-fields">
						<?php
						$always = array( __( 'Check-in', 'wp-booking-simple' ), __( 'Check-out', 'wp-booking-simple' ), __( 'Adults', 'wp-booking-simple' ), __( 'First Name', 'wp-booking-simple' ), __( 'Email', 'wp-booking-simple' ) );
						foreach ( $always as $label ) :
							?>
							<label><input type="checkbox" checked disabled /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
						<?php
						$choices = array(
							'last_name' => array( __( 'Last Name', 'wp-booking-simple' ), 1 ),
							'phone'     => array( __( 'Phone', 'wp-booking-simple' ), 0 ),
							'owner'     => array( __( 'Owner', 'wp-booking-simple' ), 0 ),
							'visitors'  => array( __( 'Visitors welcome?', 'wp-booking-simple' ), 0 ),
							'notes'     => array( __( 'Notes', 'wp-booking-simple' ), 0 ),
						);
						foreach ( $choices as $field => $choice ) :
							?>
							<label><input type="checkbox" name="wpbsl_require_<?php echo esc_attr( $field ); ?>" value="1" <?php checked( 1, (int) get_option( 'wpbsl_require_' . $field, $choice[1] ) ); ?> /> <?php echo esc_html( $choice[0] ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Marked with * on the booking form. Grey ones are always needed. A field that is not shown is never required.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Last Name Field', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_show_last_name" value="1" <?php checked( 1, (int) get_option( 'wpbsl_show_last_name', 1 ) ); ?> />
							<?php esc_html_e( 'Show the last name field on the booking form.', 'wp-booking-simple' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Turn this off to ask for a first name only. Existing bookings keep the last name they were made with.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Kids Field', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_show_kids" value="1" <?php checked( 1, (int) get_option( 'wpbsl_show_kids', 1 ) ); ?> />
							<?php esc_html_e( 'Show the number of kids on the booking form.', 'wp-booking-simple' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'With this off, every booking counts as adults only and the kid price is never applied.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Phone Field', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_show_phone" value="1" <?php checked( 1, (int) get_option( 'wpbsl_show_phone', 1 ) ); ?> />
							<?php esc_html_e( 'Show the phone field on the booking form.', 'wp-booking-simple' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Notes Field', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_show_notes" value="1" <?php checked( 1, (int) get_option( 'wpbsl_show_notes', 1 ) ); ?> />
							<?php esc_html_e( 'Show the optional notes field on the booking form.', 'wp-booking-simple' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Owner Field', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_show_owner" value="1" <?php checked( 1, (int) get_option( 'wpbsl_show_owner', 1 ) ); ?> />
							<?php esc_html_e( 'Show an "Owner" dropdown on the booking form.', 'wp-booking-simple' ); ?>
						</label>
						<p class="wpbs-field-note">
							<label for="wpbsl_owners"><?php esc_html_e( 'Owner names (one per line):', 'wp-booking-simple' ); ?></label><br />
							<textarea id="wpbsl_owners" name="wpbsl_owners" rows="4" class="large-text code" placeholder="Anna&#10;Marco"><?php echo esc_textarea( get_option( 'wpbsl_owners', '' ) ); ?></textarea>
						</p>
						<p class="description"><?php esc_html_e( 'The owner choice only appears when at least one name is listed; guests can tick several. Available in emails as {owner}.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Visitors Field', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_show_visitors" value="1" <?php checked( 1, (int) get_option( 'wpbsl_show_visitors', 1 ) ); ?> />
							<?php esc_html_e( 'Show a "Visitors welcome?" yes/no field on the booking form.', 'wp-booking-simple' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Available in emails as {visitors_welcome}.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_tooltip"><?php esc_html_e( 'Calendar tooltip for booked days', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="wpbsl_tooltip" name="wpbsl_tooltip" rows="3" class="large-text code" placeholder="{first_name} ({owner})&#10;{check_in} – {check_out}, {nights}"><?php echo esc_textarea( get_option( 'wpbsl_tooltip', '' ) ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'Shown when a visitor points at or taps a booked day. Everyone who can open the calendar page sees it. Leave empty to show only "Already booked".', 'wp-booking-simple' ); ?><br />
							<?php foreach ( array_keys( WP_Booking_Simple_Helpers::tooltip_vars() ) as $wpbsl_var ) : ?>
								<code><?php echo esc_html( $wpbsl_var ); ?></code>
							<?php endforeach; ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_form_of_address"><?php esc_html_e( 'Form of address (German)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<?php $wpbsl_address = get_option( 'wpbsl_form_of_address', '' ); ?>
						<select id="wpbsl_form_of_address" name="wpbsl_form_of_address">
							<option value="" <?php selected( '', $wpbsl_address ); ?>><?php esc_html_e( 'Like the site language', 'wp-booking-simple' ); ?></option>
							<option value="du" <?php selected( 'du', $wpbsl_address ); ?>><?php esc_html_e( 'Informal (du)', 'wp-booking-simple' ); ?></option>
							<option value="sie" <?php selected( 'sie', $wpbsl_address ); ?>><?php esc_html_e( 'Formal (Sie)', 'wp-booking-simple' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'For the calendar, form, booking page and standard emails. The rest of the site stays as it is.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_color_scheme"><?php esc_html_e( 'Colors', 'wp-booking-simple' ); ?></label></th>
					<td>
						<select id="wpbsl_color_scheme" name="wpbsl_color_scheme">
							<option value="plugin" <?php selected( 'plugin', get_option( 'wpbsl_color_scheme', 'plugin' ) ); ?>><?php esc_html_e( 'Plugin colors (dark red)', 'wp-booking-simple' ); ?></option>
							<option value="theme" <?php selected( 'theme', get_option( 'wpbsl_color_scheme', 'plugin' ) ); ?>><?php esc_html_e( 'Theme colors', 'wp-booking-simple' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Theme colors use your theme\'s brand color, buttons and heading font: the Astra global palette and Customizer buttons, Elementor\'s global colors, or a block theme\'s palette. Colors set on a block or Elementor widget still take precedence.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
			</table>

			</div><!-- /form -->

			<div class="wpbs-tab-panel<?php echo 'email' === $active ? ' is-active' : ''; ?>" data-tab="email">
			<h2 class="title"><?php esc_html_e( 'Automatic emails', 'wp-booking-simple' ); ?></h2>
			<p class="description wpbs-intro"><?php esc_html_e( 'Only ticked emails are sent. Payment reminders and the overview of unpaid bookings are never sent on their own, only when you click Send.', 'wp-booking-simple' ); ?></p>
			<div class="wpbs-mail-switches">
				<?php foreach ( array( 'guest' => __( 'To the guest', 'wp-booking-simple' ), 'admin' => __( 'To you', 'wp-booking-simple' ) ) as $mail_to => $mail_title ) : ?>
					<fieldset>
						<legend><?php echo esc_html( $mail_title ); ?></legend>
						<?php
						foreach ( WP_Booking_Simple_Email::automatic() as $mail_slug => $mail ) :
							if ( $mail_to !== $mail['to'] ) {
								continue;
							}
							?>
							<label>
								<input type="checkbox" name="wpbsl_mail_<?php echo esc_attr( $mail_slug ); ?>_enabled" value="1" <?php checked( WP_Booking_Simple_Email::is_on( $mail_slug ) ); ?> />
								<span><strong><?php echo esc_html( $mail['label'] ); ?></strong><br /><span class="description"><?php echo esc_html( $mail['when'] ); ?></span></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>
			</div>

			<h2 class="title"><?php esc_html_e( 'Email Delivery (SMTP)', 'wp-booking-simple' ); ?></h2>
			<p class="description wpbs-intro">
				<?php esc_html_e( 'Booking confirmation and notification emails are sent automatically through WordPress. By default WordPress uses your server\'s mail, which is often unreliable. Enable SMTP below to send through a real mailbox such as Gmail / Google Workspace for dependable delivery.', 'wp-booking-simple' ); ?>
			</p>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'SMTP Delivery', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_smtp_enabled" value="1" <?php checked( 1, (int) get_option( 'wpbsl_smtp_enabled', 0 ) ); ?> />
							<?php esc_html_e( 'Send emails through an external SMTP server.', 'wp-booking-simple' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'For Gmail: host smtp.gmail.com, port 587 (TLS), your full address as the username, and a Google "App Password" (not your normal password) as the password.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_smtp_host"><?php esc_html_e( 'SMTP Host', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_smtp_host" name="wpbsl_smtp_host" value="<?php echo esc_attr( get_option( 'wpbsl_smtp_host', '' ) ); ?>" class="regular-text" placeholder="smtp.gmail.com" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_smtp_port"><?php esc_html_e( 'SMTP Port', 'wp-booking-simple' ); ?></label></th>
					<td><input type="number" id="wpbsl_smtp_port" name="wpbsl_smtp_port" value="<?php echo esc_attr( get_option( 'wpbsl_smtp_port', 587 ) ); ?>" min="1" class="small-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_smtp_encryption"><?php esc_html_e( 'Encryption', 'wp-booking-simple' ); ?></label></th>
					<td>
						<?php $enc = get_option( 'wpbsl_smtp_encryption', 'tls' ); ?>
						<select id="wpbsl_smtp_encryption" name="wpbsl_smtp_encryption">
							<option value="tls" <?php selected( 'tls', $enc ); ?>><?php esc_html_e( 'TLS (recommended, port 587)', 'wp-booking-simple' ); ?></option>
							<option value="ssl" <?php selected( 'ssl', $enc ); ?>><?php esc_html_e( 'SSL (port 465)', 'wp-booking-simple' ); ?></option>
							<option value="none" <?php selected( 'none', $enc ); ?>><?php esc_html_e( 'None', 'wp-booking-simple' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Authentication', 'wp-booking-simple' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpbsl_smtp_auth" value="1" <?php checked( 1, (int) get_option( 'wpbsl_smtp_auth', 1 ) ); ?> />
							<?php esc_html_e( 'Use a username and password to authenticate (required for Gmail).', 'wp-booking-simple' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_smtp_username"><?php esc_html_e( 'SMTP Username', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_smtp_username" name="wpbsl_smtp_username" value="<?php echo esc_attr( get_option( 'wpbsl_smtp_username', '' ) ); ?>" class="regular-text" placeholder="you@gmail.com" autocomplete="off" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_smtp_password"><?php esc_html_e( 'SMTP Password', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="password" id="wpbsl_smtp_password" name="wpbsl_smtp_password" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo get_option( 'wpbsl_smtp_password', '' ) ? esc_attr__( '•••••••• (saved — leave blank to keep)', 'wp-booking-simple' ) : ''; ?>" />
						<p class="description"><?php esc_html_e( 'Stored in your database. Leave blank to keep the current password.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'Send a Test Email', 'wp-booking-simple' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Save your settings first, then send a test email to confirm delivery works.', 'wp-booking-simple' ); ?></p>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="wpbsl_test_email_to"><?php esc_html_e( 'Send test to', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="email" id="wpbsl_test_email_to" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" class="regular-text" />
						<button type="button" class="button button-secondary" id="wpbs-send-test-email" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp-booking-simple-admin' ) ); ?>"><?php esc_html_e( 'Send Test Email', 'wp-booking-simple' ); ?></button>
						<span id="wpbs-test-email-result" class="wpbs-inline-msg"></span>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_preview_type"><?php esc_html_e( 'Preview an email', 'wp-booking-simple' ); ?></label></th>
					<td>
						<select id="wpbsl_preview_type">
							<?php foreach ( WP_Booking_Simple_Email::preview_types() as $wpbs_ptype => $wpbs_plabel ) : ?>
								<option value="<?php echo esc_attr( $wpbs_ptype ); ?>"><?php echo esc_html( $wpbs_plabel ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button button-secondary" id="wpbs-send-preview" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp-booking-simple-admin' ) ); ?>"><?php esc_html_e( 'Send preview', 'wp-booking-simple' ); ?></button>
						<span id="wpbs-preview-result" class="wpbs-inline-msg"></span>
						<p class="description"><?php esc_html_e( 'Sends the saved template with an example booking (dates next month, current prices, attachments included) to the address above. Nothing is stored and no guest is emailed.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
			</table>
			</div><!-- /email -->

			<?php
			$email = wp_booking_simple()->email;
			// Effective value: saved text, or the built-in default when blank.
			$eff = function ( $key, $default ) {
				$v = (string) get_option( $key, '' );
				return '' !== trim( $v ) ? $v : $default;
			};
			?>
			<div class="wpbs-tab-panel<?php echo 'templates' === $active ? ' is-active' : ''; ?>" data-tab="templates">
			<p class="description wpbs-intro">
				<?php esc_html_e( 'Customise the wording of the automatic emails. Clear a field and save to restore its default. You can use these merge tags, which are replaced with each booking\'s details:', 'wp-booking-simple' ); ?>
			</p>
			<p class="description wpbs-intro wpbs-merge-tags">
				<code>{site_name}</code> <code>{guest_name}</code> <code>{first_name}</code> <code>{last_name}</code> <code>{guest_email}</code> <code>{guest_phone}</code> <code>{check_in}</code> <code>{check_out}</code> <code>{adults}</code> <code>{kids}</code> <code>{guests}</code> <code>{guests_per_night}</code> <code>{guest_nights}</code> <code>{total_price}</code> <code>{status}</code> <code>{owner}</code> <code>{visitors_welcome}</code> <code>{payment_status}</code> <code>{payment_method}</code> <code>{amount_paid}</code> <code>{amount_due}</code> <code>{notes}</code> <code>{booking_details}</code> <code>{payment_info}</code> <code>{payment_account}</code> <code>{payment_bank}</code> <code>{payment_iban}</code> <code>{payment_twint}</code> <code>{manage_link}</code> <code>{manage_url}</code> <code>{admin_link}</code>
				<br /><?php esc_html_e( 'Only in the overview of unpaid bookings:', 'wp-booking-simple' ); ?> <code>{year}</code> <code>{open_bookings}</code> <code>{open_total}</code>
			</p>
			<?php
			$de_starters = array(
				'confirmation' => array(
					'subject' => 'Buchungsbestätigung – {site_name}',
					'body'    => "Liebe/r {guest_name}

vielen Dank für Ihre Buchung – wir freuen uns sehr auf Ihren Aufenthalt!

{booking_details}

{payment_info}

Ihre Buchung können Sie jederzeit über den folgenden Link ansehen oder anpassen:

{manage_link}

Herzliche Grüsse
{site_name}",
				),
				'cancellation' => array(
					'subject' => 'Buchung storniert – {site_name}',
					'body'    => "Liebe/r {guest_name}

Ihre Buchung wurde storniert. Falls dies ein Versehen war, melden Sie sich bitte bei uns.

Herzliche Grüsse
{site_name}",
				),
				'reminder'     => array(
					'subject' => 'Zahlungserinnerung – {site_name}',
					'body'    => "Liebe/r {guest_name}

eine freundliche Erinnerung an den offenen Betrag für Ihre Buchung.

{booking_details}

Bezahlter Betrag: {amount_paid}
Offener Betrag: {amount_due}

{payment_info}

Herzliche Grüsse
{site_name}",
				),
			);
			if ( WP_Booking_Simple_Helpers::is_informal_german() ) {
				$de_starters = array(
					'confirmation' => array(
						'subject' => 'Buchungsbestätigung – {site_name}',
						'body'    => "Hallo {first_name}

vielen Dank für deine Buchung – wir freuen uns sehr auf deinen Aufenthalt!

{booking_details}

{payment_info}

Deine Buchung kannst du jederzeit über den folgenden Link ansehen oder anpassen:

{manage_link}

Herzliche Grüsse
{site_name}",
					),
					'cancellation' => array(
						'subject' => 'Buchung storniert – {site_name}',
						'body'    => "Hallo {first_name}

deine Buchung wurde storniert. Falls dies ein Versehen war, melde dich bitte bei uns.

Herzliche Grüsse
{site_name}",
					),
					'reminder'     => array(
						'subject' => 'Zahlungserinnerung – {site_name}',
						'body'    => "Hallo {first_name}

eine freundliche Erinnerung an den offenen Betrag für deine Buchung.

{booking_details}

Bezahlter Betrag: {amount_paid}
Offener Betrag: {amount_due}

{payment_info}

Herzliche Grüsse
{site_name}",
					),
				);
			}
			?>
			<p class="wpbs-starter">
				<button type="button" class="button button-secondary" id="wpbs-insert-de" data-templates="<?php echo esc_attr( base64_encode( wp_json_encode( $de_starters ) ) ); ?>"><?php esc_html_e( 'Insert German starter templates', 'wp-booking-simple' ); ?></button>
				<span class="description wpbs-inline-note"><?php esc_html_e( 'Fills the guest confirmation, cancellation and payment-reminder emails with ready-made German text (used as the fallback body — you can still edit it). Then click Save Settings.', 'wp-booking-simple' ); ?></span>
				<span id="wpbs-insert-de-msg" class="wpbs-inline-msg"></span>
			</p>
			<table class="form-table">
				<tr>
					<th scope="row" colspan="2" class="wpbs-email-heading"><h3><?php esc_html_e( 'Guest Confirmation', 'wp-booking-simple' ); ?></h3></th>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_confirmation_subject"><?php esc_html_e( 'Subject', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_email_confirmation_subject" name="wpbsl_email_confirmation_subject" value="<?php echo esc_attr( $eff( 'wpbsl_email_confirmation_subject', $email->default_confirmation_subject() ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content', 'wp-booking-simple' ); ?></th>
					<td>
						<input type="hidden" class="wpbs-builder-data" name="wpbsl_email_confirmation_blocks" value="<?php echo esc_attr( get_option( 'wpbsl_email_confirmation_blocks', '' ) ); ?>" />
						<div class="wpbs-builder" data-slug="confirmation"></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_confirmation_body"><?php esc_html_e( 'Body (fallback)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="wpbsl_email_confirmation_body" name="wpbsl_email_confirmation_body" rows="6" class="large-text code"><?php echo esc_textarea( $eff( 'wpbsl_email_confirmation_body', $email->default_confirmation_body() ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Used only when no content blocks are added above.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<?php $this->render_attachment_row( 'confirmation' ); ?>

				<tr>
					<th scope="row" colspan="2" class="wpbs-email-heading"><h3><?php esc_html_e( 'Guest Cancellation', 'wp-booking-simple' ); ?></h3></th>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_cancellation_subject"><?php esc_html_e( 'Subject', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_email_cancellation_subject" name="wpbsl_email_cancellation_subject" value="<?php echo esc_attr( $eff( 'wpbsl_email_cancellation_subject', $email->default_cancellation_subject() ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content', 'wp-booking-simple' ); ?></th>
					<td>
						<input type="hidden" class="wpbs-builder-data" name="wpbsl_email_cancellation_blocks" value="<?php echo esc_attr( get_option( 'wpbsl_email_cancellation_blocks', '' ) ); ?>" />
						<div class="wpbs-builder" data-slug="cancellation"></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_cancellation_body"><?php esc_html_e( 'Body (fallback)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="wpbsl_email_cancellation_body" name="wpbsl_email_cancellation_body" rows="6" class="large-text code"><?php echo esc_textarea( $eff( 'wpbsl_email_cancellation_body', $email->default_cancellation_body() ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Used only when no content blocks are added above.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<?php $this->render_attachment_row( 'cancellation' ); ?>

				<tr>
					<th scope="row" colspan="2" class="wpbs-email-heading"><h3><?php esc_html_e( 'Payment Reminder', 'wp-booking-simple' ); ?></h3></th>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_reminder_subject"><?php esc_html_e( 'Subject', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_email_reminder_subject" name="wpbsl_email_reminder_subject" value="<?php echo esc_attr( $eff( 'wpbsl_email_reminder_subject', $email->default_reminder_subject() ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content', 'wp-booking-simple' ); ?></th>
					<td>
						<input type="hidden" class="wpbs-builder-data" name="wpbsl_email_reminder_blocks" value="<?php echo esc_attr( get_option( 'wpbsl_email_reminder_blocks', '' ) ); ?>" />
						<div class="wpbs-builder" data-slug="reminder"></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_reminder_body"><?php esc_html_e( 'Body (fallback)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="wpbsl_email_reminder_body" name="wpbsl_email_reminder_body" rows="6" class="large-text code"><?php echo esc_textarea( $eff( 'wpbsl_email_reminder_body', $email->default_reminder_body() ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Used only when no content blocks are added above. Send reminders from any booking via "View / Edit".', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<?php $this->render_attachment_row( 'reminder' ); ?>

				<tr>
					<th scope="row" colspan="2" class="wpbs-email-heading"><h3><?php esc_html_e( 'Overview of unpaid bookings', 'wp-booking-simple' ); ?></h3></th>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_open_subject"><?php esc_html_e( 'Subject', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_email_open_subject" name="wpbsl_email_open_subject" value="<?php echo esc_attr( $eff( 'wpbsl_email_open_subject', $email->default_open_subject() ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content', 'wp-booking-simple' ); ?></th>
					<td>
						<input type="hidden" class="wpbs-builder-data" name="wpbsl_email_open_blocks" value="<?php echo esc_attr( get_option( 'wpbsl_email_open_blocks', '' ) ); ?>" />
						<div class="wpbs-builder" data-slug="open"></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_open_body"><?php esc_html_e( 'Body (fallback)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="wpbsl_email_open_body" name="wpbsl_email_open_body" rows="6" class="large-text code"><?php echo esc_textarea( $eff( 'wpbsl_email_open_body', $email->default_open_body() ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Used only when no content blocks are added above. Sent from the dashboard, per person and year.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<?php $this->render_attachment_row( 'open' ); ?>

				<?php
				$wpbs_schedules = array(
					'arrival'   => array(
						'title' => __( 'Arrival Reminder', 'wp-booking-simple' ),
						'help'  => __( 'Sent to the guest a number of days before check-in, with the calendar file attached.', 'wp-booking-simple' ),
						'label' => __( 'days before check-in', 'wp-booking-simple' ),
					),
					'departure' => array(
						'title' => __( 'Departure Note', 'wp-booking-simple' ),
						'help'  => __( 'Sent to the guest a number of days before check-out, for example to ask about changes and remind about payment.', 'wp-booking-simple' ),
						'label' => __( 'days before check-out', 'wp-booking-simple' ),
					),
				);
				foreach ( $wpbs_schedules as $wpbs_slug => $wpbs_sched ) :
					$wpbs_conf   = WP_Booking_Simple_Scheduler::settings( $wpbs_slug );
					$wpbs_defs   = array(
						'arrival'   => array( $email->default_arrival_subject(), $email->default_arrival_body() ),
						'departure' => array( $email->default_departure_subject(), $email->default_departure_body() ),
					);
					$wpbs_sub_k  = 'wpbsl_email_' . $wpbs_slug . '_subject';
					$wpbs_body_k = 'wpbsl_email_' . $wpbs_slug . '_body';
					?>
				<tr>
					<th scope="row" colspan="2" class="wpbs-email-heading"><h3><?php echo esc_html( $wpbs_sched['title'] ); ?></h3></th>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'When', 'wp-booking-simple' ); ?></th>
					<td>
						<?php echo esc_html( $wpbs_sched['help'] ); ?>
						<?php if ( ! $wpbs_conf['enabled'] ) : ?>
							<strong><?php esc_html_e( 'Switched off at the moment: turn it on under Email.', 'wp-booking-simple' ); ?></strong>
						<?php endif; ?>
						<p class="wpbs-schedule-row">
							<input type="number" class="small-text" min="0" max="60" name="wpbsl_mail_<?php echo esc_attr( $wpbs_slug ); ?>_days" value="<?php echo esc_attr( $wpbs_conf['days'] ); ?>" />
							<?php echo esc_html( $wpbs_sched['label'] ); ?>,
							<?php esc_html_e( 'from', 'wp-booking-simple' ); ?>
							<input type="number" class="small-text" min="0" max="23" name="wpbsl_mail_<?php echo esc_attr( $wpbs_slug ); ?>_hour" value="<?php echo esc_attr( $wpbs_conf['hour'] ); ?>" />
							<?php esc_html_e( 'o\'clock (site time)', 'wp-booking-simple' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $wpbs_sub_k ); ?>"><?php esc_html_e( 'Subject', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="<?php echo esc_attr( $wpbs_sub_k ); ?>" name="<?php echo esc_attr( $wpbs_sub_k ); ?>" value="<?php echo esc_attr( $eff( $wpbs_sub_k, $wpbs_defs[ $wpbs_slug ][0] ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content', 'wp-booking-simple' ); ?></th>
					<td>
						<input type="hidden" class="wpbs-builder-data" name="wpbsl_email_<?php echo esc_attr( $wpbs_slug ); ?>_blocks" value="<?php echo esc_attr( get_option( 'wpbsl_email_' . $wpbs_slug . '_blocks', '' ) ); ?>" />
						<div class="wpbs-builder" data-slug="<?php echo esc_attr( $wpbs_slug ); ?>"></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $wpbs_body_k ); ?>"><?php esc_html_e( 'Body (fallback)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="<?php echo esc_attr( $wpbs_body_k ); ?>" name="<?php echo esc_attr( $wpbs_body_k ); ?>" rows="6" class="large-text code"><?php echo esc_textarea( $eff( $wpbs_body_k, $wpbs_defs[ $wpbs_slug ][1] ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Used only when no content blocks are added above.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
				<?php $this->render_attachment_row( $wpbs_slug ); ?>
				<?php endforeach; ?>

				<tr>
					<th scope="row" colspan="2" class="wpbs-email-heading"><h3><?php esc_html_e( 'Admin Notification', 'wp-booking-simple' ); ?></h3></th>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_admin_subject"><?php esc_html_e( 'Subject', 'wp-booking-simple' ); ?></label></th>
					<td><input type="text" id="wpbsl_email_admin_subject" name="wpbsl_email_admin_subject" value="<?php echo esc_attr( $eff( 'wpbsl_email_admin_subject', $email->default_admin_subject() ) ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content', 'wp-booking-simple' ); ?></th>
					<td>
						<input type="hidden" class="wpbs-builder-data" name="wpbsl_email_admin_blocks" value="<?php echo esc_attr( get_option( 'wpbsl_email_admin_blocks', '' ) ); ?>" />
						<div class="wpbs-builder" data-slug="admin"></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpbsl_email_admin_body"><?php esc_html_e( 'Body (fallback)', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="wpbsl_email_admin_body" name="wpbsl_email_admin_body" rows="6" class="large-text code"><?php echo esc_textarea( $eff( 'wpbsl_email_admin_body', $email->default_admin_body() ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Used only when no content blocks are added above.', 'wp-booking-simple' ); ?></p>
					</td>
				</tr>
			</table>
			</div><!-- /templates -->

			<div class="wpbs-tab-panel<?php echo 'sync' === $active ? ' is-active' : ''; ?>" data-tab="sync">
			<h2 class="title"><?php esc_html_e( 'Import calendars', 'wp-booking-simple' ); ?></h2>
			<p class="description wpbs-intro">
				<?php esc_html_e( 'Dates that are busy in another calendar (Google Calendar, Airbnb, Booking.com, ...) are blocked here too. Paste the iCal address of each calendar, one per line. Feeds are refreshed about once an hour.', 'wp-booking-simple' ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpbsl_ical_feeds"><?php esc_html_e( 'iCal feed URLs', 'wp-booking-simple' ); ?></label></th>
					<td>
						<textarea id="wpbsl_ical_feeds" name="wpbsl_ical_feeds" rows="4" class="large-text code" placeholder="https://calendar.google.com/calendar/ical/.../basic.ics"><?php echo esc_textarea( get_option( 'wpbsl_ical_feeds', '' ) ); ?></textarea>
						<?php
						$ical_cache = get_option( WP_Booking_Simple_Ical::CACHE_OPTION, array() );
						if ( ! empty( $ical_cache['time'] ) ) :
							?>
							<p class="description">
								<?php
								printf(
									/* translators: 1: number of blocked periods, 2: time of last sync */
									esc_html__( '%1$d blocked periods, last synced %2$s.', 'wp-booking-simple' ),
									count( (array) $ical_cache['ranges'] ),
									esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ical_cache['time'] ) )
								);
								?>
							</p>
							<?php if ( ! empty( $ical_cache['errors'] ) ) : ?>
								<p class="description wpbs-sync-error"><?php esc_html_e( 'These feeds could not be read (the last good data is kept):', 'wp-booking-simple' ); ?> <?php echo esc_html( implode( ', ', array_map( 'esc_url', (array) $ical_cache['errors'] ) ) ); ?></p>
							<?php endif; ?>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'Export bookings', 'wp-booking-simple' ); ?></h2>
			<p class="description wpbs-intro">
				<?php esc_html_e( 'Subscribe to this address in Google Calendar, Apple Calendar or Outlook to see your bookings there. Anyone with the link can read it, so keep it private.', 'wp-booking-simple' ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpbsl_ical_url"><?php esc_html_e( 'Feed address', 'wp-booking-simple' ); ?></label></th>
					<td>
						<input type="text" id="wpbsl_ical_url" class="large-text code" readonly value="<?php echo esc_attr( WP_Booking_Simple_Ical::export_url() ); ?>" onfocus="this.select()" />
						<p>
							<label><input type="checkbox" name="wpbsl_ical_regenerate" value="1" /> <?php esc_html_e( 'Create a new secret address when saving (the old one stops working)', 'wp-booking-simple' ); ?></label><br />
							<label><input type="checkbox" name="wpbsl_ical_export_names" value="1" <?php checked( 1, (int) get_option( 'wpbsl_ical_export_names', 0 ) ); ?> /> <?php esc_html_e( 'Show guest names in the feed (otherwise only "Booked")', 'wp-booking-simple' ); ?></label>
						</p>
					</td>
				</tr>
			</table>
			</div><!-- /sync -->

			<?php submit_button( __( 'Save Settings', 'wp-booking-simple' ), 'primary', 'wpbsl_save_settings' ); ?>
		</form>

	</div>
	<?php
	}
}

