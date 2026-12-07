<?php
/**
 * Scheduled guest emails: a reminder before arrival and a note before departure.
 *
 * Runs from an hourly WP-Cron event. Each email type has its own switch, a
 * "days before" offset and an hour of the day (site time). A booking receives
 * each email once: sent messages are remembered in the `wpbsl_sent_scheduled`
 * option, which is pruned as bookings age out.
 *
 * @package WP_Booking_Simple
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the scheduled emails.
 */
class WP_Booking_Simple_Scheduler {

	const HOOK = 'wpbsl_scheduled_emails';

	/**
	 * Email types: option prefix and the date column the offset counts back from.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'arrival'   => 'check_in',
			'departure' => 'check_out',
		);
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Make sure the hourly event exists (also repairs a cleared cron table).
	 */
	public static function ensure_scheduled() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/**
	 * Remove the event (deactivation, uninstall).
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Settings of one email type.
	 *
	 * @param string $type arrival|departure.
	 * @return array enabled (bool), days (int), hour (int).
	 */
	public static function settings( $type ) {
		$default_days = 'arrival' === $type ? 7 : 1;

		return array(
			'enabled' => (bool) get_option( 'wpbsl_mail_' . $type . '_enabled', 0 ),
			'days'    => min( 60, absint( get_option( 'wpbsl_mail_' . $type . '_days', $default_days ) ) ),
			'hour'    => min( 23, absint( get_option( 'wpbsl_mail_' . $type . '_hour', 9 ) ) ),
		);
	}

	/**
	 * Whether a booking is due for an email now (pure function, no I/O).
	 *
	 * The email goes out on the target day (the date column minus $days) once
	 * the configured hour has passed. If that moment was missed (a site that
	 * was down, a cron that did not run) it is caught up on a later day, as
	 * long as the stay has not yet reached that date, but only for bookings
	 * that already existed before the target day: a late booking does not get
	 * a "your stay is coming up" mail minutes after it was made.
	 *
	 * @param string $status     Booking status.
	 * @param string $date       Date column value (Y-m-d): check-in or check-out.
	 * @param string $created    Booking creation time (Y-m-d H:i:s or Y-m-d).
	 * @param int    $days       Days before $date.
	 * @param int    $hour       Hour of day to send from.
	 * @param string $today      Today (Y-m-d, site time).
	 * @param int    $hour_now   Current hour (0-23, site time).
	 * @return bool
	 */
	public static function is_due( $status, $date, $created, $days, $hour, $today, $hour_now ) {
		if ( 'cancelled' === $status || '' === (string) $date ) {
			return false;
		}

		$target = gmdate( 'Y-m-d', strtotime( $date . ' -' . (int) $days . ' days' ) );

		if ( $today < $target || $today > $date ) {
			return false;
		}
		if ( 0 < (int) $days && $today >= $date ) {
			return false; // The day itself is too late for a "before" email.
		}
		if ( $today === $target ) {
			return $hour_now >= (int) $hour;
		}

		// Catch-up: only for bookings made before the target day.
		return substr( (string) $created, 0, 10 ) < $target;
	}

	/**
	 * Send everything that is due. Hooked to the hourly event.
	 *
	 * @return int Number of emails sent.
	 */
	public function run() {
		// Keep the imported calendars fresh (cheap: cached for an hour).
		WP_Booking_Simple_Ical::sync( false );

		$today    = wp_date( 'Y-m-d' );
		$hour_now = (int) wp_date( 'G' );
		$sent     = get_option( 'wpbsl_sent_scheduled', array() );
		$sent     = is_array( $sent ) ? $sent : array();
		$count    = 0;
		$dirty    = false;

		$bookings = null;

		foreach ( self::types() as $type => $column ) {
			$conf = self::settings( $type );
			if ( ! $conf['enabled'] ) {
				continue;
			}

			if ( null === $bookings ) {
				$bookings = wp_booking_simple()->database->get_bookings( array( 'status' => '' ) );
			}

			foreach ( $bookings as $booking ) {
				$key = $type . ':' . (int) $booking->id;
				if ( isset( $sent[ $key ] ) ) {
					continue;
				}
				if ( empty( $booking->email ) || ! is_email( $booking->email ) ) {
					continue;
				}
				if ( ! self::is_due( (string) $booking->status, (string) $booking->$column, (string) $booking->created_at, $conf['days'], $conf['hour'], $today, $hour_now ) ) {
					continue;
				}

				$method = 'send_' . $type . '_reminder';
				if ( wp_booking_simple()->email->$method( $booking ) ) {
					$sent[ $key ] = time();
					$dirty        = true;
					++$count;
					wp_booking_simple()->database->insert_history(
						(int) $booking->id,
						array( 'email' => array( 'from' => '', 'to' => $type . '_reminder' ) ),
						'system'
					);
				}
			}
		}

		// Forget entries older than four months so the option stays small.
		$cutoff = time() - 120 * DAY_IN_SECONDS;
		foreach ( $sent as $key => $ts ) {
			if ( (int) $ts < $cutoff ) {
				unset( $sent[ $key ] );
				$dirty = true;
			}
		}

		if ( $dirty ) {
			update_option( 'wpbsl_sent_scheduled', $sent, false );
		}

		return $count;
	}
}
