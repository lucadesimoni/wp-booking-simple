<?php
/**
 * Self-contained test runner.
 *
 * Runs without PHPUnit or a WordPress install by stubbing the small slice of
 * the WordPress API the plugin touches at load time. It verifies:
 *
 *   1. The pure booking logic in WP_Booking_Simple_Helpers.
 *   2. That the whole plugin boots with no fatal errors and registers its
 *      shortcodes, blocks and AJAX handlers.
 *
 * Usage: php tests/standalone/run.php
 *
 * @package WP_Booking_Simple
 */

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

$plugin_dir = dirname( __DIR__, 2 );

/* --------------------------------------------------------------------------
 * Tiny assertion framework.
 * ------------------------------------------------------------------------ */
$tests_run    = 0;
$tests_failed = 0;

/**
 * Assert a condition is true.
 *
 * @param bool   $condition Condition.
 * @param string $message   Description.
 */
function check( $condition, $message ) {
	global $tests_run, $tests_failed;
	$tests_run++;
	if ( $condition ) {
		echo "  \033[32mPASS\033[0m  {$message}\n";
	} else {
		$tests_failed++;
		echo "  \033[31mFAIL\033[0m  {$message}\n";
	}
}

/**
 * Assert two values are equal (loose, with type-aware float compare).
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  Description.
 */
function check_equals( $expected, $actual, $message ) {
	$ok = is_float( $expected ) || is_float( $actual )
		? abs( (float) $expected - (float) $actual ) < 0.00001
		: $expected === $actual;
	check( $ok, $message . ( $ok ? '' : ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' ) );
}

/* --------------------------------------------------------------------------
 * Minimal WordPress stubs needed to load the plugin.
 * ------------------------------------------------------------------------ */
define( 'ABSPATH', $plugin_dir . '/' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['_wpbsl_test'] = array(
	'shortcodes' => array(),
	'actions'    => array(),
	'blocks'     => array(),
	'options'    => array(),
);

function plugin_dir_path( $f ) { return rtrim( dirname( $f ), '/' ) . '/'; }
function plugin_dir_url( $f ) { return 'http://example.test/wp-content/plugins/' . basename( dirname( $f ) ) . '/'; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
function plugins_url( $p = '', $f = '' ) { return 'http://example.test' . $p; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function register_activation_hook( $f, $cb ) {}
function register_deactivation_hook( $f, $cb ) {}
function add_action( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['_wpbsl_test']['actions'][ $h ] = $cb; $GLOBALS['_wpbsl_test']['all_actions'][ $h ][ $p ][] = $cb; }
function add_filter( $h, $cb, $p = 10, $a = 1 ) {}
function add_shortcode( $t, $cb ) { $GLOBALS['_wpbsl_test']['shortcodes'][ $t ] = $cb; }
function shortcode_exists( $t ) { return isset( $GLOBALS['_wpbsl_test']['shortcodes'][ $t ] ) && 'wpbs' !== $t; }
if ( ! function_exists( 'wp_parse_args' ) ) { function wp_parse_args( $a, $d = array() ) { return array_merge( (array) $d, (array) $a ); } }
if ( ! function_exists( 'sanitize_email' ) ) { function sanitize_email( $e ) { return trim( (string) $e ); } }
if ( ! function_exists( 'sanitize_textarea_field' ) ) { function sanitize_textarea_field( $s ) { return trim( (string) $s ); } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); } }
if ( ! function_exists( 'wp_next_scheduled' ) ) { function wp_next_scheduled() { return 1; } }
if ( ! function_exists( 'wp_schedule_event' ) ) { function wp_schedule_event() { return true; } }
if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) { function wp_clear_scheduled_hook() { return 0; } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $s ) { return strip_tags( $s ); } }
if ( ! function_exists( 'apply_filters' ) ) { function apply_filters( $h, $v ) { return $v; } }
if ( ! function_exists( 'sanitize_hex_color' ) ) { function sanitize_hex_color( $c ) { return preg_match( '/^#[0-9a-f]{3,6}$/i', $c ) ? $c : ''; } }
if ( ! function_exists( 'wp_date' ) ) { function wp_date( $f, $t = null ) { return date( $f, $t ); } }
if ( ! function_exists( 'remove_filter' ) ) { function remove_filter() {} }
function wp_add_inline_script( $h, $d, $p = 'after' ) { $GLOBALS['_wpbsl_test']['inline'][ $h ][] = $d; return true; }
function determine_locale() { return 'de_DE'; }
function get_translations_for_domain( $d ) { return (object) array( 'entries' => array() ); }
function register_block_type( $name, $args = array() ) { $GLOBALS['_wpbsl_test']['blocks'][ $name ] = $args; return true; }
function is_admin() { return true; }
function load_plugin_textdomain() { return true; }
function __( $s, $d = null ) { return $s; }
function _n( $single, $plural, $number, $d = null ) { return 1 === (int) $number ? $single : $plural; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return $s; }
function esc_html_e( $s, $d = null ) { echo $s; }
function esc_attr( $s ) { return $s; }
function esc_url( $s ) { return $s; }
function register_widget( $c ) {}
function wp_register_script( $h, $s = '', $d = array(), $v = false, $f = false ) {}
function wp_register_style( $h, $s = '', $d = array(), $v = false ) {}
function wp_enqueue_script( $h, $s = '', $d = array(), $v = false, $f = false ) {}
function wp_enqueue_style( $h, $s = '', $d = array(), $v = false ) {}
function wp_localize_script( $h, $o, $l ) {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['_wpbsl_test']['options'] ) ? $GLOBALS['_wpbsl_test']['options'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['_wpbsl_test']['options'][ $k ] = $v; return true; }
function add_option( $k, $v ) { $GLOBALS['_wpbsl_test']['options'][ $k ] = $v; return true; }
function wp_create_nonce( $a = -1 ) { return 'nonce'; }
function admin_url( $p = '' ) { return 'http://example.test/wp-admin/' . $p; }
function get_bloginfo( $k = '' ) { return 'Test Site'; }
function wp_json_encode( $d ) { return json_encode( $d ); }
function shortcode_atts( $defaults, $atts ) { return array_merge( $defaults, (array) $atts ); }
function home_url( $p = '' ) { return 'http://example.test' . $p; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function get_locale() { return 'en_US'; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function absint( $n ) { return abs( (int) $n ); }
function wpautop( $s ) { return '<p>' . str_replace( "\n\n", '</p><p>', (string) $s ) . '</p>'; }
function date_i18n( $f, $ts ) { return gmdate( $f, $ts ); }
function add_query_arg( $k, $v, $url ) { return $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . $k . '=' . $v; }
function get_post_status( $id ) { return false; }

class WP_Widget {
	public $id_base;
	public $id;
	public function __construct( $id_base = '', $name = '', $opts = array() ) { $this->id_base = strtolower( $id_base ); }
	public function get_field_id( $f ) { return $f; }
	public function get_field_name( $f ) { return $f; }
}

class wpdb_stub {
	public $prefix = 'wp_';
	public $insert_id = 0;
	public function get_charset_collate() { return ''; }
	public function prepare( $q, ...$a ) { return $q; }
	public function query( $q ) { return true; }
	public function insert( $t, $d, $f = null ) { $this->insert_id = 123; return 1; }
	public function update( $t, $d, $w, $df = null, $wf = null ) { return 1; }
	public function delete( $t, $w, $wf = null ) { return 1; }
	public function get_row( $q ) { return null; }
	public function get_results( $q ) { return array(); }
	public function get_var( $q ) { return 0; }
}
$GLOBALS['wpdb'] = new wpdb_stub();

/* --------------------------------------------------------------------------
 * 1. Helper unit tests (pure logic — the heart of the booking system).
 * ------------------------------------------------------------------------ */
require $plugin_dir . '/includes/class-wp-booking-simple-helpers.php';
require $plugin_dir . '/includes/class-wp-booking-simple-stats.php';
require $plugin_dir . '/includes/class-wp-booking-simple-pdf.php';

echo "\nHelpers: nights & pricing\n";
check_equals( 1, WP_Booking_Simple_Helpers::calculate_nights( '2026-06-01', '2026-06-02' ), 'one night between consecutive days' );
check_equals( 7, WP_Booking_Simple_Helpers::calculate_nights( '2026-06-01', '2026-06-08' ), 'seven nights for a week' );
check_equals( 1, WP_Booking_Simple_Helpers::calculate_nights( '2026-06-08', '2026-06-01' ), 'reversed dates floor to one night' );
check_equals( 1, WP_Booking_Simple_Helpers::calculate_nights( 'garbage', 'also-bad' ), 'invalid dates floor to one night' );

// 2 adults @50 + 1 kid @25 over 3 nights = (100 + 25) * 3 = 375.
check_equals( 375.0, WP_Booking_Simple_Helpers::calculate_price( '2026-06-01', '2026-06-04', 2, 1, 50, 25 ), '2 adults + 1 kid x 3 nights = 375.00' );
// 1 adult @120.5 over 2 nights = 241.0.
check_equals( 241.0, WP_Booking_Simple_Helpers::calculate_price( '2026-06-01', '2026-06-03', 1, 0, 120.5, 60 ), 'fractional nightly rate rounds correctly' );
check_equals( 0.0, WP_Booking_Simple_Helpers::calculate_price( '2026-06-01', '2026-06-04', 0, 0, 50, 25 ), 'zero guests cost nothing' );

echo "\nHelpers: date & range validation\n";
check( WP_Booking_Simple_Helpers::is_valid_date( '2026-06-11' ), 'valid Y-m-d date accepted' );
check( ! WP_Booking_Simple_Helpers::is_valid_date( '2026-13-40' ), 'impossible date rejected' );
check( ! WP_Booking_Simple_Helpers::is_valid_date( '11-06-2026' ), 'wrong format rejected' );
check( ! WP_Booking_Simple_Helpers::is_valid_date( '' ), 'empty date rejected' );
check( WP_Booking_Simple_Helpers::is_valid_range( '2026-06-01', '2026-06-05' ), 'check-out after check-in is a valid range' );
check( ! WP_Booking_Simple_Helpers::is_valid_range( '2026-06-05', '2026-06-05' ), 'same day is not a valid range' );
check( ! WP_Booking_Simple_Helpers::is_valid_range( '2026-06-05', '2026-06-01' ), 'check-out before check-in rejected' );

echo "\nHelpers: token, capacity & status\n";
check( WP_Booking_Simple_Helpers::is_valid_token( str_repeat( 'a', 64 ) ), '64-char hex token accepted' );
check( WP_Booking_Simple_Helpers::is_valid_token( bin2hex( random_bytes( 32 ) ) ), 'generated token shape accepted' );
check( ! WP_Booking_Simple_Helpers::is_valid_token( str_repeat( 'a', 63 ) ), 'too-short token rejected' );
check( ! WP_Booking_Simple_Helpers::is_valid_token( str_repeat( 'z', 64 ) ), 'non-hex token rejected' );
check( WP_Booking_Simple_Helpers::exceeds_capacity( 8, 3, 10 ), '11 guests exceed capacity of 10' );
check( ! WP_Booking_Simple_Helpers::exceeds_capacity( 6, 4, 10 ), 'exactly 10 guests are within capacity' );
check( WP_Booking_Simple_Helpers::is_valid_status( 'confirmed' ), 'confirmed is a valid status' );
check( ! WP_Booking_Simple_Helpers::is_valid_status( 'deleted' ), 'unknown status rejected' );

echo "\nHelpers: stay length & booking window (entry options)\n";
// Use a fixed reference date so the window tests are deterministic.
$ref = strtotime( '2026-06-01' );
check_equals( 9, WP_Booking_Simple_Helpers::days_until( '2026-06-10', $ref ), 'days_until counts whole days ahead' );
check_equals( -1, WP_Booking_Simple_Helpers::days_until( '2026-05-31', $ref ), 'days_until is negative for past dates' );
check( WP_Booking_Simple_Helpers::meets_stay_length( '2026-06-01', '2026-06-04', 2, 7 ), '3 nights satisfies min 2 / max 7' );
check( ! WP_Booking_Simple_Helpers::meets_stay_length( '2026-06-01', '2026-06-02', 2, 7 ), '1 night fails a 2-night minimum' );
check( ! WP_Booking_Simple_Helpers::meets_stay_length( '2026-06-01', '2026-06-15', 2, 7 ), '14 nights fails a 7-night maximum' );
check( WP_Booking_Simple_Helpers::meets_stay_length( '2026-06-01', '2026-06-30', 2, 0 ), 'max 0 means no upper limit on nights' );
check( WP_Booking_Simple_Helpers::is_within_booking_window( '2026-06-08', 7, 365, $ref ), '7 days out meets a 7-day minimum notice' );
check( ! WP_Booking_Simple_Helpers::is_within_booking_window( '2026-06-03', 7, 365, $ref ), '2 days out fails a 7-day minimum notice' );
check( ! WP_Booking_Simple_Helpers::is_within_booking_window( '2027-06-01', 0, 90, $ref ), 'a year out fails a 90-day booking window' );
check( WP_Booking_Simple_Helpers::is_within_booking_window( '2026-12-01', 0, 0, $ref ), 'max 0 means no upper bound on the window' );

/* --------------------------------------------------------------------------
 * 2. Boot smoke test — load the full plugin and assert registrations.
 * ------------------------------------------------------------------------ */
echo "\nPlugin boot & registration\n";
require $plugin_dir . '/wp-booking-simple.php';
$instance = wp_booking_simple();

check( $instance instanceof WP_Booking_Simple, 'main instance constructed without fatal errors' );
check( $instance->database instanceof WP_Booking_Simple_Database, 'database subsystem initialised' );
check( $instance->frontend instanceof WP_Booking_Simple_Frontend, 'frontend subsystem initialised' );
check( $instance->email instanceof WP_Booking_Simple_Email, 'email subsystem initialised' );

$shortcodes = $GLOBALS['_wpbsl_test']['shortcodes'];
check( isset( $shortcodes['wp_booking_form_simple'] ), 'booking form shortcode registered' );
check( isset( $shortcodes['wp_booking_manage_simple'] ), 'manage booking shortcode registered' );
check( isset( $shortcodes['wp_booking_calendar_simple'] ), 'calendar shortcode registered' );

$actions = $GLOBALS['_wpbsl_test']['actions'];
foreach ( array( 'wp_ajax_wpbsl_submit_booking', 'wp_ajax_nopriv_wpbsl_submit_booking', 'wp_ajax_wpbsl_cancel_booking', 'wp_ajax_wpbsl_update_status' ) as $hook ) {
	check( isset( $actions[ $hook ] ), "AJAX handler hooked: {$hook}" );
}

// Blocks register on the WordPress `init` action; fire it to register them.
// Run every init callback in priority order (styles, translations, blocks).
$init_callbacks = isset( $GLOBALS['_wpbsl_test']['all_actions']['init'] ) ? $GLOBALS['_wpbsl_test']['all_actions']['init'] : array();
ksort( $init_callbacks );
foreach ( $init_callbacks as $callbacks ) {
	foreach ( $callbacks as $callback ) {
		call_user_func( $callback );
	}
}
$blocks = $GLOBALS['_wpbsl_test']['blocks'];
check( isset( $blocks['wp-booking-simple/calendar'] ), 'calendar block registered' );
check( isset( $blocks['wp-booking-simple/form'] ), 'booking form block registered' );

check( isset( $actions['phpmailer_init'] ), 'phpmailer_init hooked for SMTP support' );
check( isset( $actions['wp_ajax_wpbsl_send_test_email'] ), 'test-email AJAX handler hooked' );

/* --------------------------------------------------------------------------
 * 3. SMTP configuration logic (PHPMailer wiring).
 * ------------------------------------------------------------------------ */
echo "\nEmail: SMTP / PHPMailer configuration\n";

// Minimal PHPMailer test double exposing the bits configure_phpmailer touches.
class WPBSL_FakePHPMailer {
	public $Host = '';
	public $Port = 25;
	public $SMTPAuth = false;
	public $SMTPSecure = '';
	public $SMTPAutoTLS = true;
	public $Username = '';
	public $Password = '';
	public $is_smtp = false;
	public function isSMTP() { $this->is_smtp = true; }
}

$email = $instance->email;

// Disabled: PHPMailer must be left untouched (default mail transport).
$GLOBALS['_wpbsl_test']['options']['wpbsl_smtp_enabled'] = 0;
$pm = new WPBSL_FakePHPMailer();
$email->configure_phpmailer( $pm );
check( false === $pm->is_smtp, 'SMTP disabled leaves PHPMailer on default transport' );

// Enabled but no host: still must not switch to SMTP (avoids broken sends).
$GLOBALS['_wpbsl_test']['options']['wpbsl_smtp_enabled'] = 1;
$GLOBALS['_wpbsl_test']['options']['wpbsl_smtp_host'] = '';
$pm = new WPBSL_FakePHPMailer();
$email->configure_phpmailer( $pm );
check( false === $pm->is_smtp, 'SMTP enabled without a host falls back safely' );

// Enabled + Gmail TLS config: PHPMailer wired correctly.
$GLOBALS['_wpbsl_test']['options'] = array_merge(
	$GLOBALS['_wpbsl_test']['options'],
	array(
		'wpbsl_smtp_enabled'    => 1,
		'wpbsl_smtp_host'       => 'smtp.gmail.com',
		'wpbsl_smtp_port'       => 587,
		'wpbsl_smtp_encryption' => 'tls',
		'wpbsl_smtp_auth'       => 1,
		'wpbsl_smtp_username'   => 'host@gmail.com',
		'wpbsl_smtp_password'   => 'app-password',
	)
);
$pm = new WPBSL_FakePHPMailer();
$email->configure_phpmailer( $pm );
check( true === $pm->is_smtp, 'Gmail config switches PHPMailer to SMTP' );
check_equals( 'smtp.gmail.com', $pm->Host, 'SMTP host applied' );
check_equals( 587, $pm->Port, 'SMTP port applied' );
check_equals( 'tls', $pm->SMTPSecure, 'TLS encryption applied' );
check( true === $pm->SMTPAuth, 'SMTP auth enabled' );
check_equals( 'host@gmail.com', $pm->Username, 'SMTP username applied' );
check_equals( 'app-password', $pm->Password, 'SMTP password applied' );

// SSL on 465.
$GLOBALS['_wpbsl_test']['options']['wpbsl_smtp_encryption'] = 'ssl';
$GLOBALS['_wpbsl_test']['options']['wpbsl_smtp_port'] = 465;
$pm = new WPBSL_FakePHPMailer();
$email->configure_phpmailer( $pm );
check_equals( 'ssl', $pm->SMTPSecure, 'SSL encryption applied' );

// Encryption "none" disables auto-TLS and secure transport.
$GLOBALS['_wpbsl_test']['options']['wpbsl_smtp_encryption'] = 'none';
$pm = new WPBSL_FakePHPMailer();
$email->configure_phpmailer( $pm );
check_equals( '', $pm->SMTPSecure, 'encryption "none" clears SMTPSecure' );
check( false === $pm->SMTPAutoTLS, 'encryption "none" disables SMTPAutoTLS' );

echo "\nGuest count wording (shared by emails and the manage page)\n";
$guests_of = function ( $adults, $kids ) {
	return WP_Booking_Simple_Helpers::guests_label( array( 'adults' => $adults, 'kids' => $kids ) );
};
check_equals( '2 adults, 1 kid', $guests_of( 2, 1 ), 'a single kid is not pluralised' );
check_equals( '1 adult', $guests_of( 1, 0 ), 'a single adult is not pluralised' );
check_equals( '2 adults, 3 kids', $guests_of( 2, 3 ), 'several kids are pluralised' );
check_equals( '4 adults', $guests_of( 4, 0 ), 'zero kids are left out entirely' );

echo "\nEmail: merge-tag replacement (customizable templates)\n";
$vars = array(
	'{guest_name}'  => 'Anna Rossi',
	'{check_in}'    => '01 Jul 2026',
	'{total_price}' => '375.00 CHF',
	'{site_name}'   => 'Chalet Muster',
);
$tpl = "Dear {guest_name}, your stay from {check_in} costs {total_price}. — {site_name}";
$out = WP_Booking_Simple_Email::replace_merge_tags( $tpl, $vars );
check_equals( 'Dear Anna Rossi, your stay from 01 Jul 2026 costs 375.00 CHF. — Chalet Muster', $out, 'all merge tags substituted' );
check( false === strpos( $out, '{' ), 'no unreplaced tags remain' );
check_equals( '', WP_Booking_Simple_Email::replace_merge_tags( '', $vars ), 'empty template yields empty string' );
check_equals( 'No tags here', WP_Booking_Simple_Email::replace_merge_tags( 'No tags here', $vars ), 'plain text passes through unchanged' );
// Unknown tags are left intact (so typos are visible rather than silently dropped).
check_equals( 'Hi {unknown}', WP_Booking_Simple_Email::replace_merge_tags( 'Hi {unknown}', $vars ), 'unknown tags are left untouched' );

// Defaults are non-empty and reference the key tags they rely on.
$email_obj = $instance->email;
check( false !== strpos( $email_obj->default_confirmation_body(), '{manage_link}' ), 'confirmation default references {manage_link}' );
check( false !== strpos( $email_obj->default_confirmation_body(), '{booking_details}' ), 'confirmation default references {booking_details}' );
check( false !== strpos( $email_obj->default_admin_body(), '{admin_link}' ), 'admin default references {admin_link}' );
check( false !== strpos( $email_obj->default_confirmation_subject(), '{site_name}' ), 'confirmation subject default references {site_name}' );

echo "\nEmail: ICS calendar attachment\n";
$ics_booking = (object) array(
	'id'         => 213,
	'first_name' => 'Maria',
	'last_name'  => 'Muster',
	'check_in'   => '2026-08-03',
	'check_out'  => '2026-08-08',
	'adults'     => 4,
	'kids'       => 0,
);
$ics = $email_obj->generate_ics( $ics_booking );
check( 0 === strpos( $ics, "BEGIN:VCALENDAR\r\n" ), 'ICS starts with VCALENDAR + CRLF' );
check( false !== strpos( $ics, 'DTSTART;VALUE=DATE:20260803' ), 'ICS DTSTART is the check-in date' );
check( false !== strpos( $ics, 'DTEND;VALUE=DATE:20260808' ), 'ICS DTEND is the check-out date' );
check( false !== strpos( $ics, 'UID:wpbs-213@example.test' ), 'ICS UID embeds booking id and host' );
check( false !== strpos( $ics, '#213' ), 'ICS summary includes the booking number' );
check( false !== strpos( $ics, 'END:VCALENDAR' ), 'ICS terminates with VCALENDAR' );
check( substr_count( $ics, "\r\n" ) >= 14, 'ICS uses CRLF line endings throughout' );

echo "\nHelpers: owner list parsing\n";
$owners = WP_Booking_Simple_Helpers::parse_owners( "Marco\nMaria, Anna\n\nMaria" );
check_equals( array( 'Marco', 'Maria', 'Anna' ), $owners, 'owners split on newlines/commas, trimmed and de-duplicated' );
check_equals( array(), WP_Booking_Simple_Helpers::parse_owners( '   ' ), 'blank owners list yields empty array' );

echo "\nEmail: visual block builder rendering\n";
$block_booking = (object) array(
	'id'         => 5,
	'first_name' => 'Anna',
	'last_name'  => 'Rossi',
	'email'      => 'anna@example.com',
	'phone'      => '',
	'check_in'   => '2026-08-03',
	'check_out'  => '2026-08-08',
	'adults'     => 4,
	'kids'       => 0,
	'total_price'=> 375.0,
	'status'     => 'confirmed',
	'owner'      => 'Marco',
	'visitors_welcome' => 1,
	'notes'      => '',
	'booking_token' => str_repeat( 'a', 64 ),
);
$render = new ReflectionMethod( 'WP_Booking_Simple_Email', 'render_blocks' );
$render->setAccessible( true );
$blocks = array(
	array( 'type' => 'heading', 'text' => 'Hallo {first_name}' ),
	array( 'type' => 'text', 'text' => 'Owner is {owner}.' ),
	array( 'type' => 'details' ),
	array( 'type' => 'button', 'label' => 'Manage', 'url' => '{manage_url}' ),
	array( 'type' => 'divider' ),
	array( 'type' => 'image', 'src' => 'https://example.test/qr.png', 'alt' => 'QR', 'width' => 200 ),
);
$out = $render->invoke( $email_obj, $blocks, $block_booking );
check( false !== strpos( $out, '<h2' ) && false !== strpos( $out, 'Hallo Anna' ), 'heading block renders with merged {first_name}' );
check( false !== strpos( $out, 'Owner is Marco.' ), 'text block renders with merged {owner}' );
check( false !== strpos( $out, 'booking-details' ), 'details block injects the booking-details box' );
check( false !== strpos( $out, '<a href="http' ) && false !== strpos( $out, '>Manage<' ), 'button block renders an anchor with {manage_url}' );
check( false !== strpos( $out, '<hr' ), 'divider block renders an <hr>' );
check( false !== strpos( $out, '<img src="https://example.test/qr.png"' ) && false !== strpos( $out, 'width="200"' ), 'image block renders an <img> with width' );

echo "\nHelpers: booking change diff\n";
$old_booking = (object) array(
	'first_name' => 'Anna', 'last_name' => 'Rossi', 'email' => 'a@x.com', 'phone' => '',
	'check_in' => '2026-08-03', 'check_out' => '2026-08-08', 'adults' => 2, 'kids' => 0,
	'owner' => 'Marco', 'visitors_welcome' => 0, 'total_price' => 500.0, 'status' => 'pending',
	'payment_status' => 'unpaid', 'payment_method' => '', 'amount_paid' => 0.0, 'notes' => '',
);
$new_vals = array(
	'first_name' => 'Anna', 'last_name' => 'Rossi', 'email' => 'a@x.com', 'phone' => '',
	'check_in' => '2026-08-03', 'check_out' => '2026-08-10', 'adults' => 2, 'kids' => 0,
	'owner' => 'Maria', 'visitors_welcome' => 1, 'total_price' => 500.00, 'status' => 'confirmed',
	'payment_status' => 'paid', 'payment_method' => 'twint', 'amount_paid' => 500.0, 'notes' => '',
);
$diff = WP_Booking_Simple_Helpers::compute_changes( $old_booking, $new_vals );
check_equals( array( 'check_out', 'owner', 'visitors_welcome', 'status', 'payment_status', 'payment_method', 'amount_paid' ), array_keys( $diff ), 'compute_changes detects exactly the changed fields' );
check_equals( array( 'from' => 'Marco', 'to' => 'Maria' ), $diff['owner'], 'owner change captures from/to' );
check( ! isset( $diff['total_price'] ), 'numeric 500.0 vs 500.00 is not a change' );
check( ! isset( $diff['first_name'] ), 'unchanged fields are excluded' );

echo "\nHelpers: Swiss IBAN validation\n";
check( WP_Booking_Simple_Helpers::is_valid_ch_iban( 'CH9300762011623852957' ), 'valid CH IBAN accepted' );
check( WP_Booking_Simple_Helpers::is_valid_ch_iban( 'CH93 0076 2011 6238 5295 7' ), 'spaced CH IBAN accepted' );
check( WP_Booking_Simple_Helpers::is_valid_ch_iban( 'LI21088100002324013AA' ), 'valid LI IBAN accepted' );
check( ! WP_Booking_Simple_Helpers::is_valid_ch_iban( 'CH9300762011623852958' ), 'wrong check digits rejected' );
check( ! WP_Booking_Simple_Helpers::is_valid_ch_iban( 'DE89370400440532013000' ), 'non-CH/LI IBAN rejected' );
check( ! WP_Booking_Simple_Helpers::is_valid_ch_iban( 'CH12' ), 'too-short IBAN rejected' );

echo "\nHelpers: Swiss QR-bill payload\n";
$qr = WP_Booking_Simple_Helpers::build_swiss_qr_payload( array(
	'iban'    => 'CH93 0076 2011 6238 5295 7',
	'name'    => 'Chalet Muster',
	'address' => 'Musterstrasse 1',
	'city'    => '8000 Zuerich',
	'amount'  => 250,
	'currency'=> 'CHF',
	'message' => 'Booking #12 Mark Bianchi',
) );
$rows = explode( "\n", $qr );
check_equals( 'SPC', $rows[0], 'payload starts with SPC' );
check_equals( '0200', $rows[1], 'version 0200' );
check_equals( 'CH9300762011623852957', $rows[3], 'IBAN normalised (spaces stripped)' );
check_equals( array( 'S', 'Chalet Muster', 'Musterstrasse', '1', '8000', 'Zuerich', 'CH' ), array_slice( $rows, 4, 7 ), 'structured creditor address (combined ones are no longer accepted)' );
check_equals( array( 'Im Dorf', '12a' ), WP_Booking_Simple_Helpers::split_street( 'Im Dorf 12a' ), 'street and number split' );
check_equals( array( 'Hof Sonnenberg', '' ), WP_Booking_Simple_Helpers::split_street( 'Hof Sonnenberg' ), 'street without number' );
check_equals( array( '6390', 'Engelberg' ), WP_Booking_Simple_Helpers::split_town( 'CH-6390 Engelberg' ), 'postal code with country prefix' );
check_equals( '250.00', $rows[18], 'amount formatted with 2 decimals' );
check_equals( 'CHF', $rows[19], 'currency present' );
check_equals( 'NON', $rows[27], 'reference type NON' );
check_equals( 'Booking #12 Mark Bianchi', $rows[29], 'unstructured message present' );
check_equals( 'EPD', $rows[30], 'payload ends with EPD trailer' );
check_equals( 31, count( $rows ), 'payload has the 31 Swiss QR elements' );

echo "\nHelpers: outstanding balance\n";
check_equals( 200.0, WP_Booking_Simple_Helpers::amount_due( (object) array( 'total_price' => 500, 'amount_paid' => 300 ) ), 'due = total - paid' );
check_equals( 0.0, WP_Booking_Simple_Helpers::amount_due( (object) array( 'total_price' => 500, 'amount_paid' => 500 ) ), 'fully paid is zero due' );
check_equals( 0.0, WP_Booking_Simple_Helpers::amount_due( (object) array( 'total_price' => 100, 'amount_paid' => 150 ) ), 'overpaid clamps to zero' );
check_equals( 80.0, WP_Booking_Simple_Helpers::amount_due( array( 'total_price' => 80 ) ), 'missing amount_paid treats as unpaid (array input)' );

echo "\nHelpers: date-range filter\n";
$range_set = array(
	(object) array( 'check_in' => '2026-07-15' ),
	(object) array( 'check_in' => '2026-08-01' ),
	(object) array( 'check_in' => '2026-09-30' ),
);
check_equals( 3, count( WP_Booking_Simple_Helpers::filter_by_date_range( $range_set, '', '' ) ), 'empty bounds return everything' );
check_equals( 1, count( WP_Booking_Simple_Helpers::filter_by_date_range( $range_set, '2026-08-01', '2026-08-31' ) ), 'August window keeps only the August check-in' );
check_equals( 2, count( WP_Booking_Simple_Helpers::filter_by_date_range( $range_set, '2026-08-01', '' ) ), 'open-ended from-bound is inclusive' );
check_equals( 2, count( WP_Booking_Simple_Helpers::filter_by_date_range( $range_set, '', '2026-08-01' ) ), 'open-ended to-bound is inclusive' );

echo "\nStats: dashboard aggregation\n";
$sample = array(
	(object) array( 'first_name' => 'Anna', 'last_name' => 'Rossi', 'email' => 'a@x.com', 'check_in' => '2026-08-03', 'check_out' => '2026-08-08', 'adults' => 2, 'kids' => 1, 'owner' => 'Marco', 'visitors_welcome' => 1, 'total_price' => 600.0, 'amount_paid' => 600.0, 'payment_method' => 'bank', 'status' => 'confirmed' ),
	(object) array( 'first_name' => 'Anna', 'last_name' => 'Rossi', 'email' => 'a@x.com', 'check_in' => '2026-09-01', 'check_out' => '2026-09-03', 'adults' => 2, 'kids' => 0, 'owner' => 'Maria', 'visitors_welcome' => 0, 'total_price' => 200.0, 'amount_paid' => 100.0, 'payment_method' => 'twint', 'status' => 'pending' ),
	(object) array( 'first_name' => 'Bob', 'last_name' => 'Neri', 'email' => 'b@x.com', 'check_in' => '2026-09-10', 'check_out' => '2026-09-12', 'adults' => 4, 'kids' => 0, 'owner' => 'Marco', 'visitors_welcome' => 0, 'total_price' => 400.0, 'amount_paid' => 0.0, 'payment_method' => '', 'status' => 'confirmed' ),
	(object) array( 'first_name' => 'Cara', 'last_name' => 'X', 'email' => 'c@x.com', 'check_in' => '2026-09-20', 'check_out' => '2026-09-25', 'adults' => 1, 'kids' => 0, 'owner' => '', 'visitors_welcome' => 0, 'total_price' => 250.0, 'amount_paid' => 0.0, 'payment_method' => '', 'status' => 'cancelled' ),
);
$s = WP_Booking_Simple_Stats::summarize( $sample );
check_equals( 3, $s['totals']['bookings'], 'cancelled bookings excluded from totals (3 of 4)' );
check_equals( 1, $s['totals']['cancelled'], 'cancelled tally counts the cancelled booking' );
check_equals( 9, $s['totals']['nights'], 'nights summed across non-cancelled (5+2+2)' );
check_equals( 9, $s['totals']['guests'], 'guests summed (3+2+4)' );
check_equals( 1200.0, $s['totals']['revenue'], 'revenue summed (600+200+400)' );
check_equals( 700.0, $s['totals']['collected'], 'collected summed (600+100)' );
check_equals( 500.0, $s['totals']['outstanding'], 'outstanding = revenue - collected' );
check_equals( 'a@x.com', $s['by_email'][0]['label'], 'most nights: the repeat guest' );
check_equals( 2, $s['by_email'][0]['bookings'], 'repeat guest has 2 bookings merged by email' );
check_equals( array( 'Anna Rossi' ), $s['by_email'][0]['details'], 'an email lists its people once' );
check_equals( 100.0, $s['by_person'][0]['open'], 'open amount per person' );
check_equals( 'Marco', $s['by_owner'][0]['label'], 'Marco leads owner usage by nights (5+2=7)' );
check_equals( 7, $s['by_owner'][0]['nights'], 'Marco owner nights total' );
check_equals( 1, $s['totals']['visitors'], 'one booking welcomes visitors' );
$shared = $sample;
$shared[0] = clone $shared[0];
$shared[0]->owner = 'Marco, Maria';
$o = array_column( WP_Booking_Simple_Stats::summarize( $shared )['by_owner'], null, 'label' );
check_equals( array( 700.0, 500.0 ), array( $o['Marco']['expected'], $o['Maria']['expected'] ), 'joint owners share the amount' );
check_equals( 1200.0, array_sum( array_column( $o, 'expected' ) ), 'owner amounts still add up to the total' );
$p = WP_Booking_Simple_Stats::payments( $sample, '2026-09-05' );
check_equals( array( 0.0, -100.0, -400.0 ), array_column( $p, 'difference' ), 'expected vs received, in order of stay, without cancelled' );
check_equals( array( true, true, false ), array_column( $p, 'over' ), 'stays already over' );
check_equals( 2, count( WP_Booking_Simple_Stats::payments( $sample, '2026-09-05', true ) ), 'unpaid list has the open bookings only' );
$refunded = array( clone $sample[2] );
$refunded[0]->payment_status = 'refunded';
check_equals( 0.0, WP_Booking_Simple_Stats::summarize( $refunded )['totals']['outstanding'], 'a refunded booking owes nothing' );

check_equals( 12, WP_Booking_Simple_Stats::summarize( $sample )['totals']['days'], 'days are nights plus one per stay (6+3+3)' );
$who = array( clone $sample[0], clone $sample[1], clone $sample[2] );
$who[1]->last_name = 'Bianchi';
$who[2]->email     = 'a@x.com';
$g = WP_Booking_Simple_Stats::summarize( $who )['by_person'];
check_equals( array( 2, 1 ), array_column( $g, 'bookings' ), 'one person despite two last names, two people sharing an email stay apart' );
$GLOBALS['wpbs_kids'] = array( clone $sample[2], clone $sample[0] );
check_equals( array( 'Anna Rossi', 'Bob Neri' ), array_column( WP_Booking_Simple_Stats::summarize( $GLOBALS['wpbs_kids'] )['by_person'], 'label' ), 'people stay apart whatever the number of kids' );
check_equals( array( '2026-08', '2026-09' ), array_column( WP_Booking_Simple_Stats::summarize( $sample )['by_month'], 'label' ), 'months in order' );
check_equals( array( 2023, 2024, 2025, 2026 ), array( WP_Booking_Simple_Helpers::stay_year( '2022-12-31', '2023-01-07' ), WP_Booking_Simple_Helpers::stay_year( '2024-05-01', '2024-05-03' ), WP_Booking_Simple_Helpers::stay_year( '2025-12-30', '2026-01-03' ), WP_Booking_Simple_Helpers::stay_year( '2025-12-30', '2026-01-04' ) ), 'a stay over New Year counts for the year with more nights, a tie for the arrival' );
check_equals( array( '2026-01-05', '2026-02-02', null, null ), array( WP_Booking_Simple_Helpers::paid_on( '2026-01-05', 10, 0, '2026-02-02' ), WP_Booking_Simple_Helpers::paid_on( '', 10, 0, '2026-02-02' ), WP_Booking_Simple_Helpers::paid_on( '', 10, 10, '2026-02-02' ), WP_Booking_Simple_Helpers::paid_on( '2026-01-05', 0, 10, '2026-02-02' ) ), 'day of payment: given, today, unknown, none' );
$two = (object) array( 'check_in' => '2026-08-03', 'check_out' => '2026-08-05', 'adults' => 2, 'kids' => 0, 'nightly_guests' => '{"2026-08-04":[4,0]}' );
check_equals( 140.0, WP_Booking_Simple_Helpers::price_from_nights( $two, 20, 20, 60 ), 'minimum price applies night by night (60+80)' );
check_equals( 120.0, WP_Booking_Simple_Helpers::calculate_price( '2026-08-03', '2026-08-05', 2, 0, 20, 20, 60 ), 'minimum price of a plain stay' );

$GLOBALS['wpbs_rf'] = WP_Booking_Simple_Helpers::required_fields();
check( $GLOBALS['wpbs_rf']['last_name'] && ! $GLOBALS['wpbs_rf']['phone'] && ! $GLOBALS['wpbs_rf']['notes'], 'by default the last name is required, phone and notes are optional' );

echo "\nPDF writer\n";
$pdf = new WP_Booking_Simple_Pdf( 'Test (1)', 'Footer', '#8b0000' );
$pdf->heading( 'Übersicht', 'Note' );
$pdf->table( array( array( 'Name', 3, 'left' ), array( 'CHF', 1, 'right' ) ), array_fill( 0, 100, array( 'Jürg (Graf) \\ ' . str_repeat( 'lang ', 40 ), '1’200.00' ) ), array( 'Total', '1' ) );
$out = $pdf->output();
check( 0 === strpos( $out, '%PDF-1.4' ) && '%%EOF' === trim( substr( $out, -6 ) ), 'PDF has head and end' );
check_equals( 3, substr_count( $out, '/Type /Page ' ), 'long tables continue on further pages' );
preg_match_all( '/^(\d{10}) 00000 n $/m', $out, $m );
$good = true;
foreach ( $m[1] as $i => $offset ) {
	$good = $good && 0 === strpos( substr( $out, (int) $offset, 12 ), ( $i + 1 ) . ' 0 obj' );
}
check( $good && count( $m[1] ) === 11, 'PDF cross-reference table is exact' );

echo "\nHelpers: status & payment maps\n";
check_equals( array( 'pending', 'confirmed', 'cancelled' ), WP_Booking_Simple_Helpers::allowed_statuses(), 'allowed booking statuses' );
$ps = WP_Booking_Simple_Helpers::payment_statuses();
check_equals( array( 'unpaid', 'partial', 'paid', 'refunded' ), array_keys( $ps ), 'payment statuses incl. refunded' );
$pm = WP_Booking_Simple_Helpers::payment_methods();
check_equals( array( 'bank', 'twint', 'bar' ), array_keys( $pm ), 'payment methods (bank/twint/cash)' );
check( WP_Booking_Simple_Helpers::is_valid_status( 'confirmed' ), 'confirmed is a valid status' );
check( ! WP_Booking_Simple_Helpers::is_valid_status( 'refunded' ), 'payment status is not a booking status' );

echo "\nHelpers: IBAN normalization\n";
check_equals( 'CH9300762011623852957', WP_Booking_Simple_Helpers::normalize_iban( ' ch93 0076 2011 6238 5295 7 ' ), 'normalize strips spaces and uppercases' );
check_equals( '', WP_Booking_Simple_Helpers::normalize_iban( '' ), 'empty IBAN normalizes to empty' );

echo "\nHelpers: tracked fields\n";
$tf = WP_Booking_Simple_Helpers::tracked_fields();
check( isset( $tf['payment_status'], $tf['total_price'], $tf['check_in'], $tf['status'] ), 'tracked fields include the key booking fields' );
check( is_string( $tf['payment_status'] ) && '' !== $tf['payment_status'], 'each tracked field has a human label' );

echo "\nHelpers: removable booking-form fields\n";
$saved_options = $GLOBALS['_wpbsl_test']['options'];

// Nothing configured: every optional field defaults to shown, except the owner
// dropdown, which also needs at least one configured name.
$GLOBALS['_wpbsl_test']['options'] = array();
$ff = WP_Booking_Simple_Helpers::form_fields();
check( true === $ff['last_name'], 'last name shown by default' );
check( true === $ff['phone'], 'phone shown by default' );
check( true === $ff['kids'], 'kids shown by default' );
check( true === $ff['notes'], 'notes shown by default' );
check( true === $ff['visitors'], 'visitors shown by default' );
check( false === $ff['owner'], 'owner hidden while no owners are configured' );

$GLOBALS['_wpbsl_test']['options']['wpbsl_owners'] = "Marco\nMaria";
check( true === WP_Booking_Simple_Helpers::shows_field( 'owner' ), 'owner shown once names exist' );

// Switching fields off.
$GLOBALS['_wpbsl_test']['options']['wpbsl_show_last_name'] = 0;
$GLOBALS['_wpbsl_test']['options']['wpbsl_show_phone']     = 0;
$GLOBALS['_wpbsl_test']['options']['wpbsl_show_kids']      = 0;
$ff = WP_Booking_Simple_Helpers::form_fields();
check( false === $ff['last_name'], 'last name can be switched off' );
check( false === $ff['phone'], 'phone can be switched off' );
check( false === $ff['kids'], 'kids can be switched off' );
check( true === $ff['notes'], 'switching one field off leaves the others alone' );

// Mandatory fields are not part of the map and must never read as hidden.
check( true === WP_Booking_Simple_Helpers::shows_field( 'email' ), 'unknown/mandatory field reads as shown' );
check( true === WP_Booking_Simple_Helpers::shows_field( 'check_in' ), 'check-in is never hidden' );
check( false === WP_Booking_Simple_Helpers::shows_field( 'kids' ), 'shows_field agrees with the map' );

// With kids switched off nobody is charged the kid rate: 3 nights x 2 adults
// x 50 = 300, where the same stay with one kid would have been 375.
check_equals( 300, WP_Booking_Simple_Helpers::calculate_price( '2026-03-01', '2026-03-04', 2, 0, 50, 25 ), 'kids forced to zero bills adults only' );
check_equals( 375, WP_Booking_Simple_Helpers::calculate_price( '2026-03-01', '2026-03-04', 2, 1, 50, 25 ), 'the same stay with a kid costs more' );

$GLOBALS['_wpbsl_test']['options'] = $saved_options;

echo "\nHelpers: owners parsing edge cases\n";
check_equals( array( 'Marco', 'Maria' ), WP_Booking_Simple_Helpers::parse_owners( "  Marco \n\n Maria \n" ), 'owners trimmed and blank lines dropped' );
check_equals( array(), WP_Booking_Simple_Helpers::parse_owners( "\n \n" ), 'all-blank owners list yields empty array' );

echo "\nHelpers: capacity & range edge cases\n";
check( WP_Booking_Simple_Helpers::exceeds_capacity( 8, 3, 10 ), '11 guests exceeds capacity of 10' );
check( ! WP_Booking_Simple_Helpers::exceeds_capacity( 6, 4, 10 ), 'exactly at capacity is allowed' );
check( ! WP_Booking_Simple_Helpers::is_valid_range( '2026-08-05', '2026-08-05' ), 'same-day range is invalid (needs a night)' );
check( WP_Booking_Simple_Helpers::is_valid_range( '2026-08-05', '2026-08-06' ), 'one-night range is valid' );

/* --------------------------------------------------------------------------
 * Theme & builder integration (Astra, Spectra / Gutenberg, Elementor).
 * ------------------------------------------------------------------------ */
echo "\nTheme: colour sanitiser\n";
foreach ( array( '#8B0000', '#fff', 'rgb(1, 2, 3)', 'hsl(0 100% 27%)', 'var(--ast-global-color-0)', 'var(--wp--preset--color--primary)', 'var(--e-global-color-primary)' ) as $c ) {
	check_equals( $c, WP_Booking_Simple_Theme::sanitize_color( $c ), "accepts {$c}" );
}
foreach ( array( 'red;}body{', 'var(--x);}a{', 'var(--a, red)', 'url(javascript:1)', '#12' ) as $c ) {
	check_equals( '', WP_Booking_Simple_Theme::sanitize_color( $c ), "rejects {$c}" );
}

echo "\nTheme: colour scheme\n";
$saved_options = $GLOBALS['_wpbsl_test']['options'];
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) { return $value; }
}
unset( $GLOBALS['_wpbsl_test']['options']['wpbsl_color_scheme'] );
check_equals( '', WP_Booking_Simple_Theme::scheme_css(), 'plugin palette by default (no inline CSS)' );
$GLOBALS['_wpbsl_test']['options']['wpbsl_color_scheme'] = 'theme';
$scheme = WP_Booking_Simple_Theme::scheme_css();
check( 0 === strpos( $scheme, 'body{' ), 'theme scheme is declared on body (where Elementor kit colours resolve)' );
check( false !== strpos( $scheme, '--wpbs-primary:var(--ast-global-color-0, var(--e-global-color-primary, var(--wp--preset--color--primary, #8B0000)))' ), 'primary follows Astra, then Elementor, then block-theme presets' );
check( false !== strpos( $scheme, '--wpbs-button-bg:var(--wpbs-primary)' ), 'buttons re-derive from the theme primary' );
if ( ! function_exists( 'astra_get_option' ) ) {
	function astra_get_option( $key, $default = '' ) {
		$o = array(
			'button-radius-fields' => array( 'desktop' => array( 'top' => 20, 'right' => 20, 'bottom' => 20, 'left' => 20 ), 'desktop-unit' => 'px' ),
			'button-bg-color'      => 'var(--ast-global-color-1)',
			'button-color'         => 'nope;}',
			'font-size-button'     => array( 'desktop' => '14', 'desktop-unit' => 'px' ),
			'font-weight-button'   => '700',
			'headings-font-family' => "'Lora', serif",
		);
		return isset( $o[ $key ] ) ? $o[ $key ] : $default;
	}
}
$scheme = WP_Booking_Simple_Theme::scheme_css();
check( false !== strpos( $scheme, '--wpbs-button-radius:20px 20px 20px 20px' ), 'Astra button radius is used' );
check( false !== strpos( $scheme, '--wpbs-field-bg:var(--ast-comment-inputs-background' ) && false !== strpos( $scheme, '--wpbs-radius:4px;--wpbs-radius-sm:2px;--wpbs-field-radius:2px;--wpbs-shadow:none;' ) && false !== strpos( $scheme, '--wpbs-button-size:14px;--wpbs-button-weight:700;' ), 'fields and button text follow Astra' );
check( ! array_diff( array( 'months', 'history' ), array_keys( $GLOBALS['_wpbsl_test']['blocks']['wp-booking-simple/calendar']['attributes'] ) ), 'the calendar block can show several months' );
check( false !== strpos( $scheme, '--wpbs-surface:var(--ast-global-color-4' ), 'the calendar background follows Astra' );
check( false !== strpos( $scheme, '--wpbs-button-bg:var(--ast-global-color-1)' ), 'Astra button colour is used' );
check( false === strpos( $scheme, 'nope' ), 'invalid Astra colour is ignored' );
check( false !== strpos( $scheme, "--wpbs-heading-font:'Lora', serif" ), 'Astra heading font is used' );
$GLOBALS['_wpbsl_test']['options'] = $saved_options;

echo "\nBlocks: editor integration\n";
$form_block = $GLOBALS['_wpbsl_test']['blocks']['wp-booking-simple/form'];
check_equals( 3, isset( $form_block['api_version'] ) ? $form_block['api_version'] : 0, 'blocks use block API v3 (iframed editor)' );
check_equals( 'wp-booking-simple-frontend', isset( $form_block['style'] ) ? $form_block['style'] : '', 'front-end styles load in the editor canvas' );
check( isset( $form_block['supports']['align'] ) && in_array( 'full', $form_block['supports']['align'], true ), 'wide/full alignment supported' );
check( ! empty( $form_block['supports']['spacing']['padding'] ), 'spacing supported' );
$legacy_block = $GLOBALS['_wpbsl_test']['blocks']['wp-booking-system/form'];
check( false === $legacy_block['supports']['inserter'] && ! empty( $legacy_block['supports']['align'] ), 'legacy alias hidden from the inserter but keeps the supports' );
$block_js = file_get_contents( $plugin_dir . '/assets/js/block.js' );
check( false !== strpos( $block_js, "registerBlockType('wp-booking-system/form'" ), 'legacy block names are registered in the editor' );
check( false !== strpos( $block_js, 'useBlockProps()' ), 'edit() uses useBlockProps' );
check( false !== strpos( $block_js, '__nextHasNoMarginBottom: true' ), 'controls use the WordPress 7.0 control styles' );
check( (bool) preg_match( '/Requires at least:\s*6\.5/', file_get_contents( $plugin_dir . '/wp-booking-simple.php' ) ), 'plugin header requires WordPress 6.5' );

echo "\nElementor: editor re-initialisation\n";
$frontend_js = file_get_contents( $plugin_dir . '/assets/js/frontend.js' );
check( false !== strpos( $frontend_js, "frontend/element_ready/' + name + '.default" ), 'widgets re-initialise after an Elementor re-render' );
check( false !== strpos( $frontend_js, "$(document).on('submit', '#wpbs-booking-form'" ), 'form submit handler is delegated' );
check( false !== strpos( $frontend_js, 'calendarEl.dataset.wpbsReady' ), 'calendar init is idempotent' );

/* --------------------------------------------------------------------------
 * WordPress.org directory readiness.
 * ------------------------------------------------------------------------ */
echo "\nSecurity: SMTP password encryption\n";
if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( $scheme = 'auth' ) { return $GLOBALS['_wpbsl_salt'] ?? 'test-salt-A'; }
}
$enc = WP_Booking_Simple_Helpers::encrypt_secret( 'p@ss "w0rd" ü' );
check( 0 === strpos( $enc, WP_Booking_Simple_Helpers::SECRET_PREFIX ), 'secret is stored with the encryption prefix' );
check( false === strpos( $enc, 'p@ss' ), 'plain text does not appear in the stored value' );
check_equals( 'p@ss "w0rd" ü', WP_Booking_Simple_Helpers::decrypt_secret( $enc ), 'round-trips, including quotes and UTF-8' );
check( $enc !== WP_Booking_Simple_Helpers::encrypt_secret( 'p@ss "w0rd" ü' ), 'a fresh IV each time (no identical ciphertexts)' );
check_equals( 'legacy-plain', WP_Booking_Simple_Helpers::decrypt_secret( 'legacy-plain' ), 'a password saved by an earlier version still works' );
check_equals( '', WP_Booking_Simple_Helpers::encrypt_secret( '' ), 'empty stays empty' );
$tampered = substr( $enc, 0, -4 ) . ( 'AAAA' === substr( $enc, -4 ) ? 'BBBB' : 'AAAA' );
check_equals( '', WP_Booking_Simple_Helpers::decrypt_secret( $tampered ), 'tampered ciphertext is rejected (GCM tag)' );
$GLOBALS['_wpbsl_salt'] = 'rotated-salt';
check_equals( '', WP_Booking_Simple_Helpers::decrypt_secret( $enc ), 'rotated salts make the old value unreadable (re-enter the password)' );
unset( $GLOBALS['_wpbsl_salt'] );

echo "\nDirectory: code and headers\n";
$php_src = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir . '/includes' ) ) as $f ) {
	if ( '.php' === substr( $f->getPathname(), -4 ) ) {
		$php_src[ $f->getPathname() ] = file_get_contents( $f->getPathname() );
	}
}
$php_src['main'] = file_get_contents( $plugin_dir . '/wp-booking-simple.php' );
$all_php = implode( "\n", $php_src );
check( ! preg_match( '/<script(?![^>]*application\/ld\+json)/i', $all_php ), 'no inline <script> tags' );
check( ! preg_match( '/(?<![\w>:$])date\(/', $all_php ), 'no date() (gmdate()/wp_date() instead)' );
// absint()/intval() need no unslashing (WPCS treats them as unslash-safe).
check( ! preg_match( '/(sanitize_\w+|esc_url_raw)\(\s*\$_(POST|GET|REQUEST)\[/', $all_php ), 'request data is unslashed before sanitising' );
check( ! preg_match( '/famiglia-desimoni|Raiffeisen|Alberto|Eggliweg|Engelberg|Sieben Quellen|De Simoni\b(?! ?\*)/i', preg_replace( '/^\s*\*\s*(Author|@author).*$/m', '', $all_php ) ), 'no family/site-specific strings outside the author credit' );
check( ! preg_match( '/famiglia-desimoni|Raiffeisen|Eggliweg/i', file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ) . file_get_contents( dirname( __DIR__, 2 ) . '/changelog.txt' ) ), 'readme and changelog hold no private details' );
check( false === strpos( $all_php, "get_option( 'wpbsl_smtp_password'" ) || false !== strpos( $all_php, 'decrypt_secret( get_option( \'wpbsl_smtp_password\'' ), 'SMTP password is only read through decrypt_secret()' );
$main_hdr = $php_src['main'];
foreach ( array( 'Plugin Name', 'Version', 'Requires at least', 'Requires PHP', 'Author', 'License', 'License URI', 'Text Domain', 'Domain Path' ) as $h ) {
	check( (bool) preg_match( '/^\s*\*\s*' . preg_quote( $h, '/' ) . ':\s*\S/m', $main_hdr ), "plugin header: {$h}" );
}
$readme_src = file_get_contents( $plugin_dir . '/readme.txt' );
foreach ( array( 'Description', 'Installation', 'Frequently Asked Questions', 'External services', 'Changelog' ) as $sec ) {
	check( false !== strpos( $readme_src, "== {$sec} ==" ), "readme section: {$sec}" );
}

echo "\nRobustness: errors never break the page\n";
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) { return ! empty( $GLOBALS['_wpbsl_can_edit'] ); }
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) { if ( 'wpbsl_render_error' === $hook ) { $GLOBALS['_wpbsl_reported'][] = $args[0]; } }
}
$lvl  = ob_get_level();
$out  = WP_Booking_Simple_Helpers::safe_render( 'test', function () { echo '<form class="half'; throw new RuntimeException( 'boom' ); } );
check_equals( '', $out, 'a crashing renderer returns nothing to visitors' );
check( ob_get_level() === $lvl, 'partial output is discarded and buffers are balanced' );
$GLOBALS['_wpbsl_can_edit'] = true;
check( false !== strpos( WP_Booking_Simple_Helpers::safe_render( 'test', function () { throw new Error( 'x' ); } ), 'wpbs-render-error' ), 'editors see a short note' );
$GLOBALS['_wpbsl_can_edit'] = false;
check_equals( '', WP_Booking_Simple_Helpers::safe_render( 'test', function () { return wpbsl_missing_function(); } ), 'undefined function is contained' );
check_equals( 'ok', WP_Booking_Simple_Helpers::safe_render( 'test', function ( $a ) { return $a; }, array( 'ok' ) ), 'working renderers are untouched' );
$sc_cb = $GLOBALS['_wpbsl_test']['shortcodes']['wp_booking_form_simple'];
check( $sc_cb instanceof Closure, 'shortcodes are registered through the guard' );
$blk = $GLOBALS['_wpbsl_test']['blocks']['wp-booking-simple/form']['render_callback'];
check( $blk instanceof Closure, 'block renders go through the guard' );
$widget_src = file_get_contents( $plugin_dir . '/includes/class-wp-booking-simple-widget.php' ) . file_get_contents( $plugin_dir . '/includes/elementor/class-wp-booking-simple-elementor-widgets.php' );
check( 3 === substr_count( $widget_src, 'WP_Booking_Simple_Helpers::safe_render(' ), 'widget and both Elementor widgets render through the guard' );
$main_src = file_get_contents( $plugin_dir . '/wp-booking-simple.php' );
check( false !== strpos( $main_src, "if ( ! function_exists( 'wp_booking_simple' ) )" ), 'the global function is declared conditionally' );
// Loading the plugin a second time (two copies installed) must return, not fatal.
ob_start();
$second = include $plugin_dir . '/wp-booking-simple.php';
ob_end_clean();
check( true, 'including the plugin twice does not fatal' );
$handles_src = file_get_contents( $plugin_dir . '/includes/class-wp-booking-simple-frontend.php' ) . file_get_contents( $plugin_dir . '/includes/class-wp-booking-simple-admin.php' ) . file_get_contents( $plugin_dir . '/includes/class-wp-booking-simple-theme.php' );
check( ! preg_match( "/wp_(register|enqueue)_(script|style)\(\s*'(flatpickr|fullcalendar)'/", $handles_src ), 'bundled libraries use prefixed handles (no clash with other plugins)' );
$css_src = file_get_contents( $plugin_dir . '/assets/css/frontend.css' );
check( ! preg_match( '/(^|[,}]\s*)\.flatpickr-/m', $css_src ), 'date-picker styles only apply to our own pickers' );

echo "\nBlock patterns\n";
$patterns = WP_Booking_Simple_Patterns::get_patterns();
check( isset( $patterns['booking-page'], $patterns['availability'], $patterns['manage-booking'] ), 'booking page, availability and manage patterns exist' );
check( false !== strpos( $patterns['booking-page']['content'], 'wp:wp-booking-simple/form' ) && false !== strpos( $patterns['booking-page']['content'], 'wp:wp-booking-simple/calendar' ), 'booking page pattern uses both blocks' );
foreach ( $patterns as $name => $pattern ) {
	check( ! preg_match( '/wp:(?:uagb|elementor)/', $pattern['content'] ), "pattern {$name} is core blocks only (no Spectra/Elementor dependency)" );
}

check( ! empty( $GLOBALS['_wpbsl_test']['inline']['wp-booking-simple-block'] ) && false !== strpos( $GLOBALS['_wpbsl_test']['inline']['wp-booking-simple-block'][0], 'setLocaleData' ), 'block editor script receives the loaded translations' );
$email_src = file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-wp-booking-simple-email.php' );
check( false !== strpos( $email_src, 'METHOD:CANCEL' ) && false !== strpos( $email_src, 'BEGIN:VALARM' ) && false !== strpos( $email_src, 'ics_fold' ), 'ICS has a cancellation variant, a reminder and line folding' );
require_once dirname( __DIR__, 2 ) . '/includes/class-wp-booking-simple-abilities.php';
$ab = WP_Booking_Simple_Abilities::settings_schema();
check( isset( $ab['wpbsl_price_adult'], $ab['wpbsl_email_confirmation_body'] ) && ! isset( $ab['wpbsl_smtp_password'] ), 'abilities expose settings and templates but never the SMTP password' );
check_equals( 1, WP_Booking_Simple_Abilities::sanitize_value( 'yes', 'bool' ), 'ability bool values normalise to 1' );
check_equals( 3, WP_Booking_Simple_Abilities::sanitize_value( '-3', 'int' ), 'ability ints are absolute values' );
foreach ( array( 'de_DE', 'de_DE_formal', 'de_CH', 'de_CH_informal', 'de_AT' ) as $loc ) {
	check( is_readable( dirname( __DIR__, 2 ) . "/lang/wp-booking-simple-{$loc}.mo" ), "German catalogue compiled: {$loc}" );
}
$du   = file_get_contents( dirname( __DIR__, 2 ) . '/lang/wp-booking-simple-de_DE.po' );
$sie  = file_get_contents( dirname( __DIR__, 2 ) . '/lang/wp-booking-simple-de_DE_formal.po' );
check( ! preg_match( '/msgstr.*\\b(Sie|Ihre[nrms]?|Ihr)\\b/', $du ), 'informal catalogue never says Sie/Ihr' );
check( false !== strpos( $sie, 'Ihre Buchung' ) && false !== strpos( $du, 'deine Buchung' ), 'formal and informal registers differ as intended' );
$frontend_src = file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-wp-booking-simple-frontend.php' );
check( false !== strpos( $frontend_src, "add_shortcode(\n\t\t\t'wpbs'" ), 'the [wpbs] compatibility shortcode is registered' );
check( false !== strpos( $frontend_src, "shortcode_exists( 'wpbs' )" ), '[wpbs] compatibility is skipped while another plugin owns the tag' );
check( false !== strpos( $frontend_src, 'data-months=' ) && false !== strpos( $frontend_src, 'wpbs-legend-side' ), 'calendar supports several months and a side legend' );


echo "\nScheduler: arrival and departure emails\n";
require_once dirname( __DIR__, 2 ) . '/includes/class-wp-booking-simple-scheduler.php';
$due = array( 'WP_Booking_Simple_Scheduler', 'is_due' );
// Arrival, 7 days before 2026-12-20 = 2026-12-13, from 09:00.
check( ! $due( 'confirmed', '2026-12-20', '2026-11-01', 7, 9, '2026-12-12', 12 ), 'arrival: not before the target day' );
check( ! $due( 'confirmed', '2026-12-20', '2026-11-01', 7, 9, '2026-12-13', 8 ), 'arrival: not before the configured hour' );
check( $due( 'confirmed', '2026-12-20', '2026-11-01', 7, 9, '2026-12-13', 9 ), 'arrival: due on the target day from the hour' );
check( $due( 'pending', '2026-12-20', '2026-11-01', 7, 9, '2026-12-15', 3 ), 'arrival: a missed send is caught up on a later day' );
check( ! $due( 'confirmed', '2026-12-20', '2026-12-14 10:00:00', 7, 9, '2026-12-15', 12 ), 'arrival: no catch-up mail for a booking made after the target day' );
check( ! $due( 'confirmed', '2026-12-20', '2026-11-01', 7, 9, '2026-12-20', 12 ), 'arrival: nothing on the arrival day itself' );
check( ! $due( 'cancelled', '2026-12-20', '2026-11-01', 7, 9, '2026-12-13', 12 ), 'cancelled bookings never get scheduled mail' );
// Departure, 1 day before check-out 2026-12-27 = 2026-12-26.
check( $due( 'confirmed', '2026-12-27', '2026-11-01', 1, 9, '2026-12-26', 10 ), 'departure: due the day before check-out' );
check( ! $due( 'confirmed', '2026-12-27', '2026-11-01', 1, 9, '2026-12-27', 10 ), 'departure: not on the check-out day when set to 1 day before' );
check( $due( 'confirmed', '2026-12-27', '2026-11-01', 0, 9, '2026-12-27', 9 ), 'departure: zero days means the check-out day' );
check( isset( WP_Booking_Simple_Scheduler::types()['arrival'], WP_Booking_Simple_Scheduler::types()['departure'] ), 'scheduler knows both email types' );


echo "\niCal: import parsing and export\n";
require_once dirname( __DIR__, 2 ) . '/includes/class-wp-booking-simple-ical.php';
$ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20261224\r\nDTEND;VALUE=DATE:20261227\r\nSUMMARY:Family\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART:20270105T150000Z\r\nDTEND:20270107T100000Z\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270301\r\nSTATUS:CANCELLED\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270401\r\nTRANSP:TRANSPARENT\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270501\r\nDTEND;VALUE=DATE:20280101\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nSUMMARY:Folded\r\n  line\r\nDTSTART;VALUE=DATE:20270601\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$ranges = WP_Booking_Simple_Ical::parse( $ics );
check_equals( array( '2026-12-24', '2026-12-27' ), $ranges[0], 'all-day event keeps its [start, end) range' );
check_equals( array( '2027-01-05', '2027-01-08' ), $ranges[1], 'a timed event ending after midnight occupies its last day' );
check_equals( 3, count( $ranges ), 'cancelled, transparent and year-long events are skipped' );
check_equals( array( '2027-06-01', '2027-06-02' ), $ranges[2], 'an event without end blocks one night; folded lines are unfolded' );
$feed = WP_Booking_Simple_Ical::build_feed(
	array(
		(object) array( 'id' => 5, 'first_name' => 'Anna', 'last_name' => 'Rossi', 'check_in' => '2026-12-24', 'check_out' => '2026-12-27', 'status' => 'confirmed' ),
		(object) array( 'id' => 6, 'first_name' => 'Marco', 'last_name' => 'Bianchi', 'check_in' => '2027-01-02', 'check_out' => '2027-01-03', 'status' => 'cancelled' ),
	),
	false,
	'example.test',
	'Test'
);
check( false !== strpos( $feed, 'UID:wpbs-5@example.test' ) && false === strpos( $feed, 'wpbs-6@' ), 'export lists live bookings, not cancelled ones' );
check( false === strpos( $feed, 'Rossi' ), 'export hides guest names by default' );
check( false !== strpos( WP_Booking_Simple_Ical::build_feed( array( (object) array( 'id' => 1, 'first_name' => 'Anna', 'last_name' => 'Rossi', 'check_in' => '2026-12-24', 'check_out' => '2026-12-27', 'status' => 'pending' ) ), true, 'h', 'S' ), 'SUMMARY:Anna Rossi' ), 'export can include guest names' );
check_equals( 'Beat, Carla', WP_Booking_Simple_Helpers::clean_owners( array( 'Carla', 'Beat', 'Hacker' ), array( 'Beat', 'Carla', 'Anna' ) ), 'owners: only configured names, in configured order' );
check_equals( 'Anna', WP_Booking_Simple_Helpers::clean_owners( 'Anna', array( 'Beat', 'Anna' ) ), 'owners: a single name string still works' );


echo "\nImporter: WP Booking System rows\n";
require_once dirname( __DIR__, 2 ) . '/includes/class-wp-booking-simple-importer.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-wp-booking-simple-admin-bar.php';
$wpbs_fields = wp_json_encode(
	array(
		array( 'type' => 'checkbox', 'id' => '6', 'values' => array( 'default' => array( 'label' => 'Besitzer' ) ), 'user_value' => array( 'Carla', 'Beat' ) ),
		array( 'type' => 'text', 'id' => '3', 'values' => array( 'default' => array( 'label' => 'Vorname' ) ), 'user_value' => 'Anna' ),
		array( 'type' => 'text', 'id' => '4', 'values' => array( 'default' => array( 'label' => 'Nachname' ) ), 'user_value' => 'Rossi' ),
		array( 'type' => 'email', 'id' => '1', 'values' => array( 'default' => array( 'label' => 'Mail' ) ), 'user_value' => 'anna@example.test' ),
		array( 'type' => 'dropdown', 'id' => '2', 'values' => array( 'default' => array( 'label' => 'Anzahl Personen' ) ), 'user_value' => '5' ),
		array( 'type' => 'total', 'id' => '8', 'values' => array( 'default' => array( 'label' => '' ) ) ),
		array( 'type' => 'radio', 'id' => '7', 'values' => array( 'default' => array( 'label' => 'Besuchende willkommen?' ) ), 'user_value' => 'Ja' ),
		array( 'type' => 'textarea', 'id' => '5', 'values' => array( 'default' => array( 'label' => 'Bemerkungen' ) ), 'user_value' => 'Spaet' ),
	)
);
$wpbs_row = (object) array( 'id' => 12, 'calendar_id' => 1, 'status' => 'accepted', 'start_date' => '2026-12-20 00:00:00', 'end_date' => '2026-12-27 00:00:00', 'fields' => $wpbs_fields, 'date_created' => '2026-11-01 10:00:00' );
$mapped = WP_Booking_Simple_Importer::map_row( $wpbs_row, array() );
check_equals( '', $mapped['skip'], 'an accepted booking maps' );
check_equals( 'confirmed', $mapped['data']['status'], 'accepted becomes confirmed' );
check_equals( 'Anna', $mapped['data']['first_name'], 'first name found by its label' );
check_equals( 'anna@example.test', $mapped['data']['email'], 'email found by field type' );
check_equals( 5, $mapped['data']['adults'], 'guest count becomes adults' );
check_equals( 'Carla, Beat', $mapped['data']['owner'], 'several owners are joined' );
check_equals( 1, $mapped['data']['visitors_welcome'], '"Ja" means visitors welcome' );
check_equals( '2026-12-20', $mapped['data']['check_in'], 'check-in is the start date' );
check_equals( '2026-12-27', $mapped['data']['check_out'], 'check-out is the end date' );
check_equals( '2026-11-01 10:00:00', $mapped['data']['created_at'], 'creation time is kept' );
$trash = (object) array_merge( (array) $wpbs_row, array( 'status' => 'trash' ) );
check_equals( 'trash', WP_Booking_Simple_Importer::map_row( $trash, array() )['skip'], 'trashed bookings are skipped by default' );
check_equals( 'cancelled', WP_Booking_Simple_Importer::map_row( $trash, array( 'include_trash' => true ) )['data']['status'], 'trashed bookings can be imported as cancelled' );
check_equals( 'calendar', WP_Booking_Simple_Importer::map_row( $wpbs_row, array( 'calendar_id' => 2 ) )['skip'], 'a calendar filter skips other calendars' );
$empty = (object) array_merge( (array) $wpbs_row, array( 'fields' => '[]' ) );
check_equals( 'empty', WP_Booking_Simple_Importer::map_row( $empty, array() )['skip'], 'a row without guest data is skipped' );
$baddates = (object) array_merge( (array) $wpbs_row, array( 'end_date' => '2026-12-01 00:00:00' ) );
check_equals( 'dates', WP_Booking_Simple_Importer::map_row( $baddates, array() )['skip'], 'invalid date ranges are skipped' );
$oneday = WP_Booking_Simple_Importer::map_row( (object) array_merge( (array) $wpbs_row, array( 'start_date' => '2026-12-31 00:00:00', 'end_date' => '2026-12-31 00:00:00' ) ), array() );
check_equals( '2027-01-01', $oneday['data']['check_out'], 'a single-day booking is imported as one night' );
check( false !== strpos( $oneday['data']['notes'], 'one night' ), 'and its note says so' );


echo "\nEmail attachments\n";
$tmp_up = sys_get_temp_dir() . '/wpbs-uploads-' . getmypid();
@mkdir( $tmp_up . '/2026/12', 0777, true );
file_put_contents( $tmp_up . '/2026/12/qr.png', 'x' );
file_put_contents( $tmp_up . '/2026/12/evil.php', 'x' );
file_put_contents( dirname( $tmp_up ) . '/outside.png', 'x' );
$upload = array( 'baseurl' => 'https://example.test/wp-content/uploads', 'basedir' => $tmp_up );
$base   = realpath( $tmp_up );
check_equals( realpath( $tmp_up . '/2026/12/qr.png' ), WP_Booking_Simple_Email::upload_url_to_path( 'http://example.test/wp-content/uploads/2026/12/qr.png', $upload, $base ), 'attachments: a media-library URL resolves (http/https alike)' );
check_equals( '', WP_Booking_Simple_Email::upload_url_to_path( 'https://example.test/wp-content/uploads/2026/12/evil.php', $upload, $base ), 'attachments: other file types are refused' );
check_equals( '', WP_Booking_Simple_Email::upload_url_to_path( 'https://example.test/wp-content/uploads/../outside.png', $upload, $base ), 'attachments: path traversal is refused' );
check_equals( '', WP_Booking_Simple_Email::upload_url_to_path( 'https://evil.test/wp-content/uploads/2026/12/qr.png', $upload, $base ), 'attachments: URLs outside the uploads folder are refused' );
check_equals( '', WP_Booking_Simple_Email::upload_url_to_path( 'https://example.test/wp-content/uploads/2026/12/missing.png', $upload, $base ), 'attachments: missing files are refused' );

echo "\nSecurity helpers\n";
check( WP_Booking_Simple_Helpers::is_bot_submission( 'http://spam.test', 20 ), 'spam: a filled honeypot is refused' );
check( WP_Booking_Simple_Helpers::is_bot_submission( '', 1 ), 'spam: a form sent within a second is refused' );
check( WP_Booking_Simple_Helpers::is_bot_submission( '', '' ), 'spam: a request without the timing field is refused' );
check( ! WP_Booking_Simple_Helpers::is_bot_submission( '', 25 ), 'spam: a normal submission passes' );
$ref = strtotime( '2026-12-10 12:00:00' );
check( WP_Booking_Simple_Helpers::can_cancel_online( (object) array( 'status' => 'confirmed', 'check_in' => '2026-12-11' ), $ref ), 'cancel: possible until the day before arrival' );
check( ! WP_Booking_Simple_Helpers::can_cancel_online( (object) array( 'status' => 'confirmed', 'check_in' => '2026-12-10' ), $ref ), 'cancel: not on the arrival day' );
check( ! WP_Booking_Simple_Helpers::can_cancel_online( (object) array( 'status' => 'confirmed', 'check_in' => '2026-12-01' ), $ref ), 'cancel: not after arrival' );
check( ! WP_Booking_Simple_Helpers::can_cancel_online( (object) array( 'status' => 'cancelled', 'check_in' => '2027-01-01' ), $ref ), 'cancel: not twice' );
check_equals( "'=HYPERLINK(1)", WP_Booking_Simple_Helpers::csv_safe( '=HYPERLINK(1)' ), 'csv: formulas are neutralised' );
check_equals( "'+41 79", WP_Booking_Simple_Helpers::csv_safe( '+41 79' ), 'csv: a leading plus is neutralised' );
check_equals( 'Anna', WP_Booking_Simple_Helpers::csv_safe( 'Anna' ), 'csv: plain text stays' );
check_equals( 12, WP_Booking_Simple_Helpers::csv_safe( 12 ), 'csv: numbers stay' );
check_equals( array( '2026-12-01', '2027-01-05' ), WP_Booking_Simple_Helpers::calendar_range( '2026-12-01T00:00:00+01:00', '2027-01-05T00:00:00+01:00' ), 'calendar range: ISO date-times are reduced to dates' );
check( null === WP_Booking_Simple_Helpers::calendar_range( '2000-01-01', '2030-01-01' ), 'calendar range: very long ranges are refused' );
check_equals( array( '2026-12-01', '2027-01-01' ), WP_Booking_Simple_Helpers::calendar_range( "2026-12-01' OR 1=1", '2027-01-01' ), 'calendar range: anything after the date is dropped' );
check( null === WP_Booking_Simple_Helpers::calendar_range( 'garbage', '2027-01-01' ), 'calendar range: invalid dates are refused' );
check( null === WP_Booking_Simple_Helpers::calendar_range( '2027-01-01', '2026-12-01' ), 'calendar range: reversed ranges are refused' );

echo "\nTheme brand colour\n";
if ( ! function_exists( 'sanitize_hex_color' ) ) {
	function sanitize_hex_color( $c ) { return preg_match( '/^#([a-f0-9]{3}){1,2}$/i', $c ) ? $c : null; }
}
$GLOBALS['_wpbsl_test']['options']['astra-color-palettes'] = array( 'currentPalette' => 'palette_1', 'palettes' => array( 'palette_1' => array( '#ca1b47', '#9d1738' ) ) );
$GLOBALS['_wpbsl_test']['options']['wpbsl_color_scheme'] = 'plugin';
check_equals( '', WP_Booking_Simple_Theme::brand_hex(), 'brand colour: not used with the plugin colour scheme' );
$GLOBALS['_wpbsl_test']['options']['wpbsl_color_scheme'] = 'theme';
check_equals( '#ca1b47', WP_Booking_Simple_Theme::brand_hex(), 'brand colour: Astra palette slot 0 with "Theme colors"' );
$GLOBALS['_wpbsl_test']['options']['astra-color-palettes'] = array( 'currentPalette' => 'palette_1', 'palettes' => array( 'palette_1' => array( 'red;}' ) ) );
check_equals( '', WP_Booking_Simple_Theme::brand_hex(), 'brand colour: invalid values are ignored' );
unset( $GLOBALS['_wpbsl_test']['options']['astra-color-palettes'] );
$GLOBALS['_wpbsl_test']['options']['wpbsl_color_scheme'] = 'plugin';

echo "\nGuests per night\n";
$stay = (object) array( 'check_in' => '2026-12-20', 'check_out' => '2026-12-24', 'adults' => 4, 'kids' => 1, 'nightly_guests' => '', 'status' => 'confirmed', 'payment_status' => 'unpaid' );
check_equals( array( '2026-12-20', '2026-12-21', '2026-12-22', '2026-12-23' ), WP_Booking_Simple_Helpers::stay_nights( '2026-12-20', '2026-12-24' ), 'nights: one entry per night, check-out day excluded' );
check_equals( 20, WP_Booking_Simple_Helpers::guest_nights( $stay )['total'], 'nights: uncorrected stay = booked guests x nights' );
check_equals( 360.0, WP_Booking_Simple_Helpers::price_from_nights( $stay, 20, 10 ), 'nights: price from booked numbers' );
check_equals( '', WP_Booking_Simple_Helpers::nightly_summary( $stay ), 'nights: no summary while every night is the same' );
$raw = array(
	'2026-12-20' => array( 'adults' => '4', 'kids' => '1' ),
	'2026-12-21' => array( 'adults' => '', 'kids' => '' ),
	'2026-12-22' => array( 'adults' => '6', 'kids' => '2' ),
	'2026-12-23' => array( 'adults' => '6', 'kids' => '2' ),
	'2027-01-05' => array( 'adults' => '9', 'kids' => '9' ),
	'bogus'      => array( 'adults' => '9', 'kids' => '9' ),
);
$f = WP_Booking_Simple_Helpers::nightly_fields( $stay, $raw );
check_equals( '{"2026-12-22":[6,2],"2026-12-23":[6,2]}', $f['nightly_guests'], 'nights: only differing nights inside the stay are stored; empty = as booked' );
check_equals( 4, $f['adults'], 'nights: booked adults stay when nights differ' );
$stay2 = (object) array_merge( (array) $stay, $f );
check_equals( 26, WP_Booking_Simple_Helpers::guest_nights( $stay2 )['total'], 'nights: guest nights follow the corrections' );
check_equals( 460.0, WP_Booking_Simple_Helpers::price_from_nights( $stay2, 20, 10 ), 'nights: price follows the corrections (20 adult + 6 kid nights)' );
check( false !== strpos( WP_Booking_Simple_Helpers::nightly_summary( $stay2 ), '6 adults, 2 kids' ), 'nights: summary groups equal nights' );
$uniform = WP_Booking_Simple_Helpers::nightly_fields( $stay, array( '2026-12-20' => array( 3, 0 ), '2026-12-21' => array( 3, 0 ), '2026-12-22' => array( 3, 0 ), '2026-12-23' => array( 3, 0 ) ) );
check_equals( array( 'adults' => 3, 'kids' => 0, 'nightly_guests' => '' ), $uniform, 'nights: the same correction every night just changes adults/kids' );
check_equals( array( 'adults' => 4, 'kids' => 1, 'nightly_guests' => '' ), WP_Booking_Simple_Helpers::nightly_fields( $stay, 'not json' ), 'nights: garbage input changes nothing' );
check_equals( '', WP_Booking_Simple_Helpers::nightly_rule_error( WP_Booking_Simple_Helpers::nightly_guests( $stay2 ), 10 ), 'rules: valid nights pass' );
check( '' !== WP_Booking_Simple_Helpers::nightly_rule_error( array( '2026-12-20' => array( 9, 3 ) ), 10 ), 'rules: capacity applies per night' );
check( '' !== WP_Booking_Simple_Helpers::nightly_rule_error( array( '2026-12-20' => array( 0, 2 ) ), 10 ), 'rules: at least one adult per night' );
$ref = strtotime( '2026-12-19 12:00:00' );
check( ! WP_Booking_Simple_Helpers::guest_can_edit_nights( $stay, $ref ), 'guest edit: not before arrival' );
check( WP_Booking_Simple_Helpers::guest_can_edit_nights( $stay, strtotime( '2026-12-20 08:00:00' ) ), 'guest edit: from the arrival day' );
check( WP_Booking_Simple_Helpers::guest_can_edit_nights( $stay, strtotime( '2027-01-10 08:00:00' ) ), 'guest edit: after the stay' );
check( ! WP_Booking_Simple_Helpers::guest_can_edit_nights( (object) array_merge( (array) $stay, array( 'payment_status' => 'paid' ) ), strtotime( '2027-01-10' ) ), 'guest edit: not once fully paid' );
check( ! WP_Booking_Simple_Helpers::guest_can_edit_nights( (object) array_merge( (array) $stay, array( 'status' => 'cancelled' ) ), strtotime( '2027-01-10' ) ), 'guest edit: not when cancelled' );
check( isset( WP_Booking_Simple_Helpers::tracked_fields()['nightly_guests'] ), 'history: per-night changes are recorded' );

echo "\nAge groups for kids\n";
$H      = 'WP_Booking_Simple_Helpers';
$groups = $H::sanitize_child_groups(
	array(
		array( 'label' => 'Kids up to 6', 'price' => '0' ),
		array( 'label' => '', 'price' => '5' ),
		array( 'label' => 'Kids 7-16', 'price' => '20', 'beds' => '1', 'default' => '-2' ),
		array( 'label' => '6', 'price' => '-3', 'beds' => '0', 'key' => '6' ),
		array( 'label' => 'Kids up to 6', 'price' => 'x' ),
		'junk',
	)
);
check_equals( array( 'g_kids_up_to_6', 'g_kids_7_16', 'g_6', 'g_kids_up_to_6_2' ), array_column( $groups, 'key' ), 'groups: rows without a name are dropped, keys are unique and never numeric' );
check_equals( array( 0.0, 20.0, 0.0, 0.0 ), array_map( 'floatval', array_column( $groups, 'price' ) ), 'groups: prices are never negative' );
check_equals( array( 1, 1, 0, 1 ), array_column( $groups, 'beds' ), 'groups: need a bed unless switched off' );
check_equals( $groups, $H::sanitize_child_groups( json_encode( $groups ) ), 'groups: cleaning twice (or JSON) changes nothing' );
check_equals( array(), $H::sanitize_child_groups( 'garbage' ), 'groups: garbage gives no groups' );
check_equals( 8, count( $H::sanitize_child_groups( array_fill( 0, 30, array( 'label' => 'x' ) ) ) ), 'groups: at most eight' );
check_equals( array( 'kids' ), array_keys( $H::child_groups() ), 'groups: none configured means one plain Kids field' );
check_equals( '', $H::encode_children( array( 'kids' => 2 ) ), 'groups: nothing is stored without configured groups' );

$GLOBALS['_wpbsl_test']['options']['wpbsl_child_groups'] = array(
	array( 'key' => 'small', 'label' => 'Up to 6', 'price' => 0, 'beds' => 1 ),
	array( 'key' => 'big', 'label' => '6-16', 'price' => 20, 'beds' => 1 ),
	array( 'key' => 'baby', 'label' => 'Cot', 'price' => 0, 'beds' => 0 ),
);
$GLOBALS['_wpbsl_test']['options']['wpbsl_price_adult'] = 20;
$party = (object) array( 'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'adults' => 2, 'kids' => 4, 'child_groups' => '{"small":1,"big":2,"baby":1}', 'nightly_guests' => '' );
check_equals( 160.0, $H::current_price( $party ), 'groups: each group has its price (2 x 20 + 2 x 20, two nights)' );
check_equals( '2 adults, 1 × Up to 6, 2 × 6-16, 1 × Cot', $H::guests_label( $party ), 'groups: the label names every group' );
check_equals( 5, $H::beds_needed( 2, array( 'small' => 1, 'big' => 2, 'baby' => 1 ) ), 'groups: a group without a bed does not fill the house' );
check_equals( '', $H::nightly_rule_error( $H::nightly_guests( $party ), 5 ), 'groups: capacity follows the beds per night' );
check( '' !== $H::nightly_rule_error( $H::nightly_guests( $party ), 4 ), 'groups: too many beds are refused' );
check_equals( array( 'small' => 0, 'big' => 3, 'baby' => 0 ), $H::split_kids( 3, '' ), 'groups: kids of unknown age count in the dearest group' );
check_equals( array( 'small' => 1, 'big' => 1, 'baby' => 0 ), $H::split_kids( 2, '{"small":1,"gone":1}' ), 'groups: a removed group is never silently free' );
check_equals( array( 'small' => 0, 'big' => 2, 'baby' => 0 ), $H::read_children( array( 'children' => array( 'small' => '-4', 'big' => '2', 'evil' => '9' ) ) ), 'groups: unknown groups and negative numbers are ignored' );
check_equals( null, $H::read_children( array() ), 'groups: nothing sent is not the same as zero' );
$fix = $H::nightly_fields( $party, array( '2026-12-21' => array( 'adults' => '', 'children' => array( 'small' => '', 'big' => '0', 'baby' => '' ) ) ) );
check_equals( '{"2026-12-21":[2,2,{"small":1,"big":0,"baby":1}]}', $fix['nightly_guests'], 'groups: a night is corrected per group, empty = as booked' );
check_equals( 120.0, $H::current_price( array_merge( (array) $party, $fix ) ), 'groups: the price follows the corrected night' );
$same = $H::nightly_fields( $party, array( '2026-12-20' => array( 'adults' => 2, 'children' => array( 'small' => 2, 'big' => 0, 'baby' => 0 ) ), '2026-12-21' => array( 'adults' => 2, 'children' => array( 'small' => 2, 'big' => 0, 'baby' => 0 ) ) ) );
check_equals( array( 'adults' => 2, 'kids' => 2, 'nightly_guests' => '', 'child_groups' => '{"small":2}' ), $same, 'groups: the same correction every night changes the booking itself' );
$swap = $H::nightly_fields( $party, array( '2026-12-21' => array( 'children' => array( 'small' => 2, 'big' => 1, 'baby' => 1 ) ) ) );
check( '' !== $swap['nightly_guests'], 'groups: moving a kid to another group is a correction, even with the same total' );
unset( $GLOBALS['_wpbsl_test']['options']['wpbsl_child_groups'], $GLOBALS['_wpbsl_test']['options']['wpbsl_price_adult'] );

echo "\nBookings list\n";
$mk = function ( $id, $in, $out, $status, $last, $owner = '', $total = 100, $paid = 0 ) {
	return (object) array( 'id' => $id, 'first_name' => 'A', 'last_name' => $last, 'email' => strtolower( $last ) . '@example.test', 'phone' => '', 'check_in' => $in, 'check_out' => $out, 'adults' => 2, 'kids' => 0, 'owner' => $owner, 'notes' => '', 'status' => $status, 'total_price' => $total, 'amount_paid' => $paid, 'payment_status' => $paid ? 'paid' : 'unpaid', 'created_at' => '' );
};
$list = array(
	$mk( 1, '2026-05-01', '2026-05-03', 'confirmed', 'Past', 'Ann', 100, 100 ),
	$mk( 2, '2026-06-01', '2026-06-03', 'confirmed', 'Owing', 'Bob' ),
	$mk( 3, '2026-06-09', '2026-06-10', 'pending', 'Leaving', 'Ann, Bob' ),
	$mk( 4, '2027-01-01', '2027-01-03', 'cancelled', 'Gone' ),
	$mk( 5, '2027-02-01', '2027-02-03', 'confirmed', 'Next', 'Ann' ),
);
$ids = function ( $args ) use ( $list, $H ) { return array_map( function ( $b ) { return $b->id; }, $H::filter_bookings( $list, $args, '2026-06-10' ) ); };
check_equals( array( 5, 4, 3, 2, 1 ), $ids( array() ), 'list: everything, latest arrival first' );
check_equals( array( 3, 5 ), $ids( array( 'view' => 'upcoming', 'order' => 'asc' ) ), 'list: upcoming includes the day of departure, not cancelled stays' );
check_equals( array( 2, 1 ), $ids( array( 'view' => 'past' ) ), 'list: past stays' );
check_equals( array( 2 ), $ids( array( 'view' => 'open' ) ), 'list: past stays with an open balance' );
check_equals( array( 4 ), $ids( array( 'view' => 'cancelled' ) ), 'list: cancelled' );
check_equals( array( 3, 1 ), $ids( array( 'owner' => 'Ann', 'year' => '2026' ) ), 'list: owner and year together' );
check_equals( array( 2 ), $ids( array( 's' => ' OWING' ) ), 'list: search ignores case and spaces' );
check_equals( array( 4 ), $ids( array( 's' => '#4' ) ), 'list: search by number' );
check_equals( array( 4, 3, 5, 2, 1 ), $ids( array( 'orderby' => 'guest', 'order' => 'asc' ) ), 'list: sort by guest' );
check_equals( array( 5, 4, 3, 2, 1 ), $ids( array( 'orderby' => 'evil' ) ), 'list: an unknown column falls back to the arrival' );

echo "\nSwitches of the automatic emails\n";
$M = 'WP_Booking_Simple_Email';
check( $M::is_on( 'confirmation' ) && $M::is_on( 'admin' ) && $M::is_on( 'cancellation' ) && $M::is_on( 'nights' ), 'mails that were always sent stay on' );
check( ! $M::is_on( 'arrival' ) && ! $M::is_on( 'departure' ) && ! $M::is_on( 'unknown' ), 'reminders start switched off' );
$GLOBALS['_wpbsl_mails'] = array();
if ( ! function_exists( 'get_theme_mod' ) ) { function get_theme_mod( $k, $d = false ) { return $d; } }
if ( ! function_exists( 'wp_kses_post' ) ) { function wp_kses_post( $t ) { return $t; } }
if ( ! function_exists( 'get_temp_dir' ) ) { function get_temp_dir() { return sys_get_temp_dir(); } }
if ( ! function_exists( 'trailingslashit' ) ) { function trailingslashit( $p ) { return rtrim( $p, '/' ) . '/'; } }
if ( ! function_exists( 'wp_delete_file' ) ) { function wp_delete_file( $p ) { unlink( $p ); } }
if ( ! function_exists( 'remove_action' ) ) { function remove_action() { return true; } }
if ( ! function_exists( 'is_email' ) ) { function is_email( $e ) { return filter_var( $e, FILTER_VALIDATE_EMAIL ); } }
if ( ! function_exists( 'wp_mail' ) ) { function wp_mail( $to, $subject, $message ) { $GLOBALS['_wpbsl_mails'][] = array( $to, $subject, $message ); return true; } }
$mail_list = function () { $to = array_column( $GLOBALS['_wpbsl_mails'], 0 ); $GLOBALS['_wpbsl_mails'] = array(); sort( $to ); return $to; };
$opt       = &$GLOBALS['_wpbsl_test']['options'];
$opt_saved = $opt;
$opt['wpbsl_admin_notification_email'] = 'host@example.test';
$stay                = $mk( 7, '2026-06-01', '2026-06-03', 'confirmed', 'Guest' );
$stay->booking_token = str_repeat( 'a', 64 );
$email_obj->send_booking_confirmation( $stay );
check_equals( array( 'guest@example.test', 'host@example.test' ), $mail_list(), 'default: guest and host are emailed' );
$opt['wpbsl_mail_confirmation_enabled'] = 0;
$email_obj->send_booking_confirmation( $stay );
check_equals( array( 'host@example.test' ), $mail_list(), 'confirmation off: only the host' );
$email_obj->send_booking_confirmation( $stay, true );
check_equals( array( 'guest@example.test' ), $mail_list(), 'sent by hand: only the guest, whatever the switch says' );
$opt['wpbsl_mail_admin_enabled']        = 0;
$opt['wpbsl_mail_cancellation_enabled'] = 0;
$opt['wpbsl_mail_nights_enabled']       = 0;
$email_obj->send_booking_confirmation( $stay );
$email_obj->send_booking_cancellation( $stay );
$email_obj->send_nights_notice( $stay, $stay );
check_equals( array(), $mail_list(), 'everything off: nothing is sent' );
$email_obj->send_payment_reminder( $stay );
check_equals( array( 'guest@example.test' ), $mail_list(), 'a payment reminder sent by hand always goes out' );

echo "\nOverview of unpaid bookings\n";
$a = $mk( 11, '2026-05-01', '2026-05-03', 'confirmed', 'Rossi', '', 100 );
$b = $mk( 12, '2026-07-01', '2026-07-03', 'confirmed', 'ROSSI', '', 80 );
$b->email          = ' Rossi@Example.test';
$b->amount_paid    = 30;
$b->payment_status = 'partial';
$c = $mk( 13, '2026-08-01', '2026-08-03', 'pending', 'Rossi', '', 500 );
$d = $mk( 14, '2026-08-05', '2026-08-07', 'confirmed', 'Bianchi', '', 400 );
$e = $mk( 15, '2026-08-09', '2026-08-11', 'confirmed', 'Rossi', '', 90, 90 );
foreach ( array( $a, $b, $c, $d, $e ) as $x ) { $x->booking_token = str_repeat( 'b', 64 ); }
$people = WP_Booking_Simple_Stats::open_by_email( WP_Booking_Simple_Stats::payments( array( $a, $b, $c, $d, $e ), '2026-06-15' ) );
check_equals( array( 'bianchi@example.test', 'rossi@example.test' ), array_column( $people, 'email' ), 'one entry per address, highest amount first' );
check_equals( 150.0, $people[1]['open'], 'paid and unconfirmed bookings are not claimed, part payments are deducted' );
check( $email_obj->send_open_overview( $people[1], 2026 ), 'overview sent' );
$sent = $GLOBALS['_wpbsl_mails'][0];
check_equals( 'rossi@example.test', $sent[0], 'to that person only' );
check( false !== strpos( $sent[1], '2026' ) && false === strpos( $sent[1] . $sent[2], '{' . 'open' ) && false === strpos( $sent[2], '{year}' ), 'all tags are filled in' );
check( false !== strpos( $sent[2], '150.00' ) && false !== strpos( $sent[2], '50.00' ) && false === strpos( $sent[2], '400.00' ) && false === strpos( $sent[2], '500.00' ), 'own open amounts and the total, nobody else\'s' );
check( ! $email_obj->send_open_overview( array( 'email' => '', 'rows' => $people[1]['rows'] ), 2026 ), 'no address, no email' );
$GLOBALS['_wpbsl_mails'] = array();
$opt                     = $opt_saved;
unset( $opt );

echo "\nLinks in names\n";
foreach ( array( 'Win https://example.test', 'www.example', 'Casino example.com/x' ) as $n ) {
	check( WP_Booking_Simple_Helpers::has_link( $n ), "'{$n}' is refused" );
}
foreach ( array( 'Anna-Maria Müller', 'J. R. Keller', "Zoë D'Angelo", 'Dr. Meier' ) as $n ) {
	check( ! WP_Booking_Simple_Helpers::has_link( $n ), "'{$n}' is a name" );
}

echo "\nNew bookings in the admin bar\n";
$bar_rows = array();
foreach ( array( array( 1, 'confirmed', '2027-02-05' ), array( 2, 'pending', '2027-02-05' ), array( 3, 'cancelled', '2027-02-05' ), array( 4, 'confirmed', '2026-12-31' ), array( 5, 'confirmed', '2027-02-05' ), array( 6, 'confirmed', '2027-02-05' ), array( 7, 'pending', '2027-02-05' ) ) as $r ) {
	$bar_rows[] = (object) array( 'id' => $r[0], 'status' => $r[1], 'check_out' => $r[2] );
}
$picked = WP_Booking_Simple_Admin_Bar::pick( $bar_rows, 2, array( 10 => 6 ), '2027-01-01' );
check_equals( array( 7, 5, 2 ), array_map( function ( $b ) { return $b->id; }, $picked ), 'requests and unseen bookings, newest first; no cancelled, past or imported ones' );
check_equals( array( true, true, false ), array_map( function ( $b ) { return $b->is_new; }, $picked ), 'a request already seen stays listed, but is not new' );

echo "\nNo style names shared with WP Booking System\n";
foreach ( array( 'includes/class-wp-booking-simple-admin.php', 'assets/js/admin.js', 'assets/css/admin.css' ) as $file ) {
	check( ! preg_match( '/\bwpbs-(col-|modal|add-booking|legend-item)/', file_get_contents( $plugin_dir . '/' . $file ) ), $file );
}

echo "\nAdmin screens exist\n";
foreach ( glob( $plugin_dir . '/includes/class-*.php' ) as $file ) {
	$src = file_get_contents( $file );
	if ( ! preg_match( '/^(?:final |abstract )?class (\w+)/m', $src, $class ) || ! class_exists( $class[1] ) ) {
		continue;
	}
	preg_match_all( "/\\\$this, '(\w+)' \)/", $src, $used );
	$missing = array_filter( array_unique( $used[1] ), function ( $m ) use ( $class ) { return ! method_exists( $class[1], $m ); } );
	check_equals( array(), array_values( $missing ), $class[1] . ': every callback is a real method' );
}

echo "\nHidden headers\n";
foreach ( array( '', 'no', 'No', '0', 'false' ) as $v ) {
	check( WP_Booking_Simple_Frontend::is_off( $v ), "'{$v}' hides the header" );
}
check( ! WP_Booking_Simple_Frontend::is_off( 'Notes' ), 'a real title stays' );

echo "\nHalf days\n";
$front_js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/frontend.js' );
check( false !== strpos( $front_js, 'disable: [function(date) { return bookedHalves(date).am; }]' ), 'the next arrival day can be chosen as departure' );
$tip_stay = (object) array( 'first_name' => 'Nora', 'last_name' => 'Keller', 'owner' => '', 'email' => 'nora@example.test', 'check_in' => '2027-01-08', 'check_out' => '2027-01-10', 'adults' => 2, 'kids' => 0, 'visitors_welcome' => 0 );
check_equals( "Nora\n2 nights", WP_Booking_Simple_Helpers::tooltip_text( "{first_name} ({owner})\n{owner}\n{nights}", $tip_stay ), 'the tooltip leaves out empty values' );
check_equals( '{guest_email}', WP_Booking_Simple_Helpers::tooltip_text( '{guest_email}', $tip_stay ), 'the public tooltip never fills in contact details' );
check( false !== strpos( $front_js, "e.pointerType !== 'mouse'" ) && false === strpos( $front_js, "setAttribute('title', tip)" ), 'day hints also work by tap' );
check( false === strpos( $front_js, 'toISOString' ), "today is the visitor's date, not UTC" );

/* --------------------------------------------------------------------------
 * Summary.
 * ------------------------------------------------------------------------ */
echo "\n----------------------------------------\n";
$passed = $tests_run - $tests_failed;
echo "Ran {$tests_run} checks: {$passed} passed, {$tests_failed} failed.\n";

exit( $tests_failed > 0 ? 1 : 0 );
