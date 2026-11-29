<?php
/**
 * Ready-made block patterns for booking pages.
 *
 * Built from core blocks and this plugin's own blocks only (group, columns,
 * heading, paragraph, buttons), so they work in plain Gutenberg, inside Spectra
 * containers and with any theme; headings and buttons pick up Astra's palette
 * and typography on their own.
 *
 * @package WP_Booking_Simple
 * @since 1.26.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Patterns Class
 */
class WP_Booking_Simple_Patterns {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register' ), 20 );
	}

	/**
	 * Register the pattern category and the patterns. Never breaks the page.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		try {
			register_block_pattern_category(
				'wp-booking-simple',
				array( 'label' => __( 'WP Booking Simple', 'wp-booking-simple' ) )
			);

			foreach ( self::get_patterns() as $name => $pattern ) {
				register_block_pattern( 'wp-booking-simple/' . $name, $pattern );
			}
		} catch ( \Throwable $e ) {
			WP_Booking_Simple_Helpers::report_error( 'patterns', $e );
		}
	}

	/**
	 * The patterns, name => registration arguments.
	 *
	 * @return array
	 */
	public static function get_patterns() {
		$book_title = esc_html__( 'Book your stay', 'wp-booking-simple' );
		$intro      = esc_html__( 'Check availability, pick your dates and send your request - the price is calculated while you fill in the form.', 'wp-booking-simple' );

		return array(
			'booking-page'    => array(
				'title'       => __( 'Booking page', 'wp-booking-simple' ),
				'description' => __( 'Heading, intro and the booking form next to the availability calendar.', 'wp-booking-simple' ),
				'categories'  => array( 'wp-booking-simple' ),
				'keywords'    => array( 'booking', 'reservation', 'calendar', 'form' ),
				'content'     => '<!-- wp:group {"align":"wide","layout":{"type":"constrained","wideSize":"1200px"}} -->
<div class="wp-block-group alignwide"><!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">' . $book_title . '</h1>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>' . $intro . '</p>
<!-- /wp:paragraph -->

<!-- wp:columns {"align":"wide"} -->
<div class="wp-block-columns alignwide"><!-- wp:column {"width":"58%"} -->
<div class="wp-block-column" style="flex-basis:58%"><!-- wp:wp-booking-simple/form /--></div>
<!-- /wp:column -->

<!-- wp:column {"width":"42%"} -->
<div class="wp-block-column" style="flex-basis:42%"><!-- wp:wp-booking-simple/calendar /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->',
			),
			'availability'    => array(
				'title'       => __( 'Availability with call to action', 'wp-booking-simple' ),
				'description' => __( 'The availability calendar with a button to the booking page - for the home page.', 'wp-booking-simple' ),
				'categories'  => array( 'wp-booking-simple' ),
				'keywords'    => array( 'availability', 'calendar', 'home' ),
				'content'     => '<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide"><!-- wp:heading -->
<h2 class="wp-block-heading">' . esc_html__( 'Availability', 'wp-booking-simple' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:wp-booking-simple/calendar /-->

<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#">' . esc_html__( 'Book now', 'wp-booking-simple' ) . '</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->',
			),
			'manage-booking'  => array(
				'title'       => __( 'Manage booking page', 'wp-booking-simple' ),
				'description' => __( 'The page where guests look up, change or cancel their booking.', 'wp-booking-simple' ),
				'categories'  => array( 'wp-booking-simple' ),
				'keywords'    => array( 'booking', 'manage', 'cancel' ),
				'content'     => '<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">' . esc_html__( 'Your booking', 'wp-booking-simple' ) . '</h1>
<!-- /wp:heading -->

<!-- wp:shortcode -->
[wp_booking_manage_simple]
<!-- /wp:shortcode --></div>
<!-- /wp:group -->',
			),
		);
	}
}
