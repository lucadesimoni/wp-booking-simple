<?php
/**
 * iCalendar (.ics) sync: import external calendars, export the bookings.
 *
 * Import: any number of feed URLs (Google Calendar's "secret address in iCal
 * format", Airbnb, Booking.com, ...). Their events block the same dates as a
 * booking does, in the calendar, the date picker and the server-side
 * availability check. Feeds are fetched at most once an hour (the scheduler
 * refreshes them) and the last good result is kept when a feed is unreachable.
 *
 * Export: a secret feed URL other calendar apps can subscribe to. It lists
 * pending and confirmed bookings as all-day events; guest names are only
 * included when the admin switches that on.
 *
 * @package WP_Booking_Simple
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * iCal import and export.
 */
class WP_Booking_Simple_Ical {

	const CACHE_OPTION = 'wpbsl_ical_cache';
	const MAX_SPAN     = 120; // Days: longer events are ignored (holidays, "all year" markers).

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'maybe_serve_feed' ), 5 );
	}

	/**
	 * The configured feed URLs.
	 *
	 * @return string[]
	 */
	public static function feed_urls() {
		$raw  = (string) get_option( 'wpbsl_ical_feeds', '' );
		$urls = array();

		foreach ( preg_split( '/[\r\n]+/', $raw ) as $line ) {
			$url = trim( $line );
			if ( '' !== $url && preg_match( '#^https?://#i', $url ) ) {
				$urls[] = esc_url_raw( $url );
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Unfold and parse an iCalendar document into blocked date ranges.
	 *
	 * Handles all-day (DATE) and timed (DATE-TIME) events, skips cancelled and
	 * transparent ("free") events and ignores recurrence rules. Ranges are
	 * returned as [start, end) in Y-m-d, like a booking's check-in/check-out.
	 *
	 * @param string $ics Raw .ics content.
	 * @return array[] List of array( start, end ).
	 */
	public static function parse( $ics ) {
		$ics   = preg_replace( "/\r\n|\r/", "\n", (string) $ics );
		$ics   = preg_replace( "/\n[ \t]/", '', $ics ); // Unfold continuation lines.
		$lines = explode( "\n", $ics );

		$ranges = array();
		$event  = null;

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( 'BEGIN:VEVENT' === $line ) {
				$event = array();
				continue;
			}
			if ( 'END:VEVENT' === $line ) {
				if ( is_array( $event ) ) {
					$range = self::event_range( $event );
					if ( $range ) {
						$ranges[] = $range;
					}
				}
				$event = null;
				continue;
			}
			if ( null === $event || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $name, $value ) = explode( ':', $line, 2 );
			$parts                = explode( ';', $name );
			$key                  = strtoupper( array_shift( $parts ) );
			if ( in_array( $key, array( 'DTSTART', 'DTEND', 'STATUS', 'TRANSP' ), true ) ) {
				$event[ $key ] = array(
					'value'  => trim( $value ),
					'params' => strtoupper( implode( ';', $parts ) ),
				);
			}
		}

		return $ranges;
	}

	/**
	 * One event's blocked range, or null when it should not block.
	 *
	 * @param array $event Parsed properties.
	 * @return array|null
	 */
	private static function event_range( array $event ) {
		if ( empty( $event['DTSTART'] ) ) {
			return null;
		}
		if ( isset( $event['STATUS'] ) && 'CANCELLED' === strtoupper( $event['STATUS']['value'] ) ) {
			return null;
		}
		if ( isset( $event['TRANSP'] ) && 'TRANSPARENT' === strtoupper( $event['TRANSP']['value'] ) ) {
			return null;
		}

		$start = self::date_part( $event['DTSTART']['value'] );
		if ( ! $start ) {
			return null;
		}

		if ( empty( $event['DTEND'] ) ) {
			$end = gmdate( 'Y-m-d', strtotime( $start . ' +1 day' ) );
		} else {
			$end_raw = $event['DTEND']['value'];
			$end     = self::date_part( $end_raw );
			if ( ! $end ) {
				return null;
			}
			// A timed event that ends after midnight occupies its last day too.
			if ( preg_match( '/T(\d{2})(\d{2})/', $end_raw, $m ) && ( (int) $m[1] > 0 || (int) $m[2] > 0 ) ) {
				$end = gmdate( 'Y-m-d', strtotime( $end . ' +1 day' ) );
			}
		}

		if ( $end <= $start ) {
			$end = gmdate( 'Y-m-d', strtotime( $start . ' +1 day' ) );
		}
		if ( ( strtotime( $end ) - strtotime( $start ) ) / DAY_IN_SECONDS > self::MAX_SPAN ) {
			return null;
		}

		return array( $start, $end );
	}

	/**
	 * The Y-m-d part of an iCal DATE or DATE-TIME value.
	 *
	 * @param string $value Value such as 20261224, 20261224T150000Z.
	 * @return string Y-m-d or ''.
	 */
	private static function date_part( $value ) {
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}

		return '';
	}

	/**
	 * Fetch all feeds and store the merged ranges.
	 *
	 * @param bool $force Ignore the one-hour cache.
	 * @return array Cache array with 'time' and 'ranges'.
	 */
	public static function sync( $force = false ) {
		$cache = get_option( self::CACHE_OPTION, array() );
		$cache = is_array( $cache ) ? $cache : array();
		$urls  = self::feed_urls();

		if ( empty( $urls ) ) {
			if ( ! empty( $cache ) ) {
				delete_option( self::CACHE_OPTION );
			}
			return array();
		}

		$ttl = (int) apply_filters( 'wp_booking_simple_ical_refresh_seconds', HOUR_IN_SECONDS );
		if ( ! $force && isset( $cache['time'], $cache['urls'] ) && $cache['urls'] === $urls && ( time() - (int) $cache['time'] ) < $ttl ) {
			return $cache;
		}

		$ranges = array();
		$errors = array();
		$failed = false;

		foreach ( $urls as $url ) {
			$response = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 3 ) );
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				$failed   = true;
				$errors[] = $url;
				continue;
			}
			foreach ( self::parse( wp_remote_retrieve_body( $response ) ) as $range ) {
				$ranges[] = $range;
			}
		}

		// Keep the last good data when a feed fails, so a hiccup never frees dates.
		if ( $failed && isset( $cache['ranges'] ) && $cache['urls'] === $urls ) {
			$ranges = $cache['ranges'];
		}

		$cache = array(
			'time'   => time(),
			'urls'   => $urls,
			'ranges' => $ranges,
			'errors' => $errors,
		);
		update_option( self::CACHE_OPTION, $cache, false );

		return $cache;
	}

	/**
	 * Blocked ranges from the imported feeds (cached; refreshed hourly).
	 *
	 * @return array[]
	 */
	public static function blocked_ranges() {
		$cache = self::sync( false );

		return isset( $cache['ranges'] ) && is_array( $cache['ranges'] ) ? $cache['ranges'] : array();
	}

	/**
	 * Every blocked night (Y-m-d) from the imported feeds.
	 *
	 * @return string[]
	 */
	public static function blocked_dates() {
		$dates = array();

		foreach ( self::blocked_ranges() as $range ) {
			$current = strtotime( $range[0] );
			$end     = strtotime( $range[1] );
			while ( $current < $end ) {
				$dates[ gmdate( 'Y-m-d', $current ) ] = true;
				$current                              = strtotime( '+1 day', $current );
			}
		}

		return array_keys( $dates );
	}

	/**
	 * Whether a stay [check_in, check_out) overlaps an imported event.
	 *
	 * @param string $check_in  Check-in (Y-m-d).
	 * @param string $check_out Check-out (Y-m-d).
	 * @return bool
	 */
	public static function overlaps( $check_in, $check_out ) {
		foreach ( self::blocked_ranges() as $range ) {
			if ( $range[0] < $check_out && $range[1] > $check_in ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The secret token of the export feed (created on first use).
	 *
	 * @return string
	 */
	public static function export_token() {
		$token = (string) get_option( 'wpbsl_ical_token', '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			$token = bin2hex( random_bytes( 16 ) );
			update_option( 'wpbsl_ical_token', $token, false );
		}

		return $token;
	}

	/**
	 * The URL calendar apps subscribe to.
	 *
	 * @return string
	 */
	public static function export_url() {
		return add_query_arg( 'wpbsl_ical', self::export_token(), home_url( '/' ) );
	}

	/**
	 * Build the export document.
	 *
	 * @param array $bookings Booking rows.
	 * @param bool  $names    Include guest names.
	 * @param string $host    Host for event UIDs.
	 * @param string $site    Site name.
	 * @return string
	 */
	public static function build_feed( array $bookings, $names, $host, $site ) {
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//WP Booking Simple//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::escape( $site ),
		);

		foreach ( $bookings as $booking ) {
			if ( 'cancelled' === $booking->status ) {
				continue;
			}
			$summary = $names ? trim( $booking->first_name . ' ' . $booking->last_name ) : __( 'Booked', 'wp-booking-simple' );
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:wpbs-' . (int) $booking->id . '@' . $host;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			$lines[] = 'DTSTART;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $booking->check_in ) );
			$lines[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $booking->check_out ) );
			$lines[] = 'SUMMARY:' . self::escape( '' !== $summary ? $summary : __( 'Booked', 'wp-booking-simple' ) );
			$lines[] = 'STATUS:' . ( 'pending' === $booking->status ? 'TENTATIVE' : 'CONFIRMED' );
			$lines[] = 'TRANSP:OPAQUE';
			$lines[] = 'END:VEVENT';
		}

		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Escape a text value.
	 *
	 * @param string $value Raw text.
	 * @return string
	 */
	private static function escape( $value ) {
		$value = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), (string) $value );

		return str_replace( array( "\r\n", "\n", "\r" ), '\\n', $value );
	}

	/**
	 * Serve the export feed for a request carrying the right token.
	 */
	public function maybe_serve_feed() {
		if ( ! isset( $_GET['wpbsl_ical'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, token-protected feed.
			return;
		}

		$given = sanitize_text_field( wp_unslash( $_GET['wpbsl_ical'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! hash_equals( self::export_token(), $given ) ) {
			status_header( 403 );
			exit;
		}

		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$bookings = wp_booking_simple()->database->get_bookings( array( 'status' => '' ) );
		$body     = self::build_feed( $bookings, (bool) get_option( 'wpbsl_ical_export_names', 0 ), $host ? $host : 'localhost', get_bloginfo( 'name' ) );

		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="bookings.ics"' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped per RFC 5545 in build_feed().
		exit;
	}
}
