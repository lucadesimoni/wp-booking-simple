<?php
/**
 * New bookings and open requests in the WordPress admin bar.
 *
 * @package WP_Booking_Simple
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin bar class.
 */
class WP_Booking_Simple_Admin_Bar {

	const SEEN_META = 'wpbsl_seen_booking';
	const LISTED    = 5;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_bar_menu', array( $this, 'add_item' ), 81 );
		add_action( 'wp_enqueue_scripts', array( $this, 'add_styles' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_styles' ), 20 );
	}

	/**
	 * Which bookings need attention: requests waiting for an answer, and
	 * bookings this user has not seen yet. Newest first. Imported bookings,
	 * cancelled ones and past stays never count.
	 *
	 * @param array  $bookings Booking rows.
	 * @param int    $seen     Highest booking id the user has seen.
	 * @param int[]  $imported Ids of imported bookings.
	 * @param string $today    Today (Y-m-d).
	 * @return array Rows, each with is_new added.
	 */
	public static function pick( $bookings, $seen, $imported, $today ) {
		$imported = array_flip( array_map( 'intval', (array) $imported ) );
		$found    = array();

		foreach ( $bookings as $booking ) {
			$id = (int) $booking->id;
			if ( 'cancelled' === $booking->status || $booking->check_out < $today ) {
				continue;
			}
			$is_new = $id > $seen && ! isset( $imported[ $id ] );
			if ( $is_new || 'pending' === $booking->status ) {
				$booking->is_new = $is_new;
				$found[ $id ]    = $booking;
			}
		}
		krsort( $found );

		return array_values( $found );
	}

	/**
	 * Highest booking id the current user has seen.
	 *
	 * @return int
	 */
	public static function seen() {
		return (int) get_user_meta( get_current_user_id(), self::SEEN_META, true );
	}

	/**
	 * Bookings that need the current user's attention.
	 *
	 * @param array|null $bookings Booking rows, if already loaded.
	 * @param int|null   $seen     Start after this booking id instead.
	 * @return array
	 */
	public static function waiting( $bookings = null, $seen = null ) {
		$seen = null === $seen ? self::seen() : $seen;

		return self::pick(
			null === $bookings ? wp_booking_simple()->database->get_open_since( $seen, current_time( 'Y-m-d' ) ) : $bookings,
			$seen,
			(array) get_option( WP_Booking_Simple_Importer::MAP_OPTION, array() ),
			current_time( 'Y-m-d' )
		);
	}

	/**
	 * Ids of the bookings that are new, not just open requests.
	 *
	 * @param array|null $waiting Rows of waiting(), if already loaded.
	 * @return int[]
	 */
	public static function new_ids( $waiting = null ) {
		$ids = array();
		foreach ( null === $waiting ? self::waiting() : $waiting as $booking ) {
			if ( $booking->is_new ) {
				$ids[] = (int) $booking->id;
			}
		}
		return $ids;
	}

	/**
	 * Remember what the user has seen, but only once every new booking was on
	 * the screen: a filtered list must not hide the others.
	 *
	 * @param int[] $new_ids   New bookings.
	 * @param int[] $shown_ids Bookings on the screen.
	 */
	public static function mark_seen( $new_ids, $shown_ids ) {
		if ( $new_ids && ! array_diff( $new_ids, $shown_ids ) ) {
			update_user_meta( get_current_user_id(), self::SEEN_META, max( self::seen(), max( $new_ids ) ) );
		}
	}

	/**
	 * Add the item with its list.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function add_item( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$waiting = self::waiting();
		$count   = count( $waiting );
		$list    = admin_url( 'admin.php?page=wp-booking-simple-list' );
		$newest  = $count ? add_query_arg( array( 'view' => 'new', 'since' => self::seen() ), $list ) : $list;
		$text    = __( 'New bookings', 'wp-booking-simple' );

		$bar->add_node(
			array(
				'id'    => 'wpbsl-new',
				'title' => '<span class="ab-icon" aria-hidden="true"></span>'
					. ( $count ? '<span class="wpbsl-bar-count">' . esc_html( number_format_i18n( $count ) ) . '</span>' : '' )
					. '<span class="ab-label">' . esc_html( $text ) . '</span>',
				'href'  => $newest,
			)
		);

		foreach ( array_slice( $waiting, 0, self::LISTED ) as $booking ) {
			$label = trim( $booking->first_name . ' ' . $booking->last_name ) . ' · '
				. date_i18n( __( 'D, M j', 'wp-booking-simple' ), strtotime( $booking->check_in ) ) . ' – '
				. date_i18n( __( 'D, M j', 'wp-booking-simple' ), strtotime( $booking->check_out ) );

			$bar->add_node(
				array(
					'parent' => 'wpbsl-new',
					'id'     => 'wpbsl-new-' . (int) $booking->id,
					'title'  => esc_html( $label ) . ( 'pending' === $booking->status ? ' <span class="wpbsl-bar-tag">' . esc_html__( 'Request', 'wp-booking-simple' ) . '</span>' : '' ),
					'href'   => add_query_arg( array( 'view' => 'all', 's' => rawurlencode( '#' . (int) $booking->id ) ), $list ),
				)
			);
		}

		if ( ! $count ) {
			$bar->add_node(
				array(
					'parent' => 'wpbsl-new',
					'id'     => 'wpbsl-new-none',
					'title'  => esc_html__( 'No new bookings', 'wp-booking-simple' ),
				)
			);
		}

		$bar->add_node(
			array(
				'parent' => 'wpbsl-new',
				'id'     => 'wpbsl-new-all',
				'title'  => esc_html( $count > self::LISTED ? sprintf( /* translators: %d: number of bookings */ __( 'Show all %d', 'wp-booking-simple' ), $count ) : __( 'All Bookings', 'wp-booking-simple' ) ),
				'href'   => $newest,
			)
		);
	}

	/**
	 * Styles, only where the bar is shown.
	 */
	public function add_styles() {
		if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar #wp-admin-bar-wpbsl-new>.ab-item .ab-icon:before{content:"\f145";top:2px}'
			. '#wpadminbar .wpbsl-bar-count{display:inline-block;box-sizing:border-box;min-width:18px;height:18px;margin-right:6px;padding:0 5px;border-radius:9px;background:#d63638;color:#fff;font-size:11px;line-height:18px;text-align:center;vertical-align:middle}'
			. '#wpadminbar .wpbsl-bar-tag{margin-left:6px;padding:1px 7px;border-radius:9px;background:#f0c33c;color:#1d2327;font-size:11px}'
			. '@media screen and (max-width:782px){#wpadminbar li#wp-admin-bar-wpbsl-new{display:block;position:relative}'
			. '#wpadminbar #wp-admin-bar-wpbsl-new>.ab-item{width:52px;padding:0;text-align:center}'
			. '#wpadminbar .wpbsl-bar-count{position:absolute;top:5px;right:3px;margin:0}'
			. '#wpadminbar #wp-admin-bar-wpbsl-new>.ab-item .ab-icon:before{font-size:26px;line-height:38px;top:0}}'
		);
	}
}
