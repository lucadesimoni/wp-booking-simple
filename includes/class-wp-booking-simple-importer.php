<?php
/**
 * One-off import of bookings from WP Booking System (wpbs_ tables).
 *
 * Nothing happens by itself: the tool only appears while the old plugin's
 * tables exist, shows a preview first, and imports only when an administrator
 * confirms (Bookings > Import, or `wp booking-simple import-wpbs`). It never
 * changes or deletes anything in the old tables, can be run again safely
 * (already imported bookings are skipped) and does not send any email.
 *
 * @package WP_Booking_Simple
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP Booking System importer.
 */
class WP_Booking_Simple_Importer {

	const MAP_OPTION = 'wpbsl_import_map';
	const PAGE       = 'wp-booking-simple-import';

	/**
	 * Default options.
	 *
	 * @return array
	 */
	public static function default_options() {
		return array(
			'include_trash'       => false, // Import trashed bookings as cancelled.
			'calendar_id'         => 0,     // 0 = every calendar.
			'mark_past_paid'      => false, // Mark stays that already ended as paid.
			'recalc_prices'       => false, // Price with the current rates (else 0 = unknown).
			'mark_scheduled_sent' => true,  // Do not send reminders the old plugin already handled.
			'set_owners'          => false, // Fill the owner list from the old form when empty.
		);
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 30 );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'booking-simple import-wpbs', array( $this, 'cli' ) );
		}
	}

	/**
	 * Name of a table of the old plugin.
	 *
	 * @param string $name Table suffix, e.g. "bookings".
	 * @return string
	 */
	private static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'wpbs_' . $name;
	}

	/**
	 * Whether the old plugin's booking table exists.
	 *
	 * @return bool
	 */
	public static function available() {
		global $wpdb;

		$table = self::table( 'bookings' );

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * The value a guest entered into the old form, found by what the field is.
	 *
	 * @param array  $fields Decoded `fields` column (list of fields with user_value).
	 * @param string $kind   first_name|last_name|email|phone|guests|owner|visitors|notes.
	 * @return string|array '' when the form has no such field.
	 */
	public static function field_value( array $fields, $kind ) {
		$patterns = array(
			'first_name' => '/vorname|first/i',
			'last_name'  => '/nachname|last|surname/i',
			'phone'      => '/telefon|phone|handy|mobile/i',
			'guests'     => '/person|guest|gäste|gaeste/i',
			'owner'      => '/besitz|owner|eigent/i',
			'visitors'   => '/besuch|visitor/i',
			'notes'      => '/bemerk|notiz|note|comment|nachricht|message/i',
		);

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! array_key_exists( 'user_value', $field ) ) {
				continue;
			}
			$type  = isset( $field['type'] ) ? (string) $field['type'] : '';
			$label = isset( $field['values']['default']['label'] ) ? (string) $field['values']['default']['label'] : '';

			if ( 'email' === $kind ) {
				if ( 'email' === $type ) {
					return $field['user_value'];
				}
				continue;
			}
			if ( 'notes' === $kind && 'textarea' === $type ) {
				return $field['user_value'];
			}
			if ( isset( $patterns[ $kind ] ) && '' !== $label && preg_match( $patterns[ $kind ], $label ) ) {
				return $field['user_value'];
			}
		}

		return '';
	}

	/**
	 * Map one row of the old table to a booking, or say why it is skipped.
	 *
	 * @param object|array $row  Row of wpbs_bookings.
	 * @param array        $opts Options (see default_options()).
	 * @return array array( 'data' => array|null, 'skip' => string ).
	 */
	public static function map_row( $row, array $opts ) {
		$row  = (object) $row;
		$opts = wp_parse_args( $opts, self::default_options() );

		$status_map = array(
			'accepted' => 'confirmed',
			'pending'  => 'pending',
			'trash'    => 'cancelled',
		);
		$old_status = isset( $row->status ) ? (string) $row->status : '';
		if ( ! isset( $status_map[ $old_status ] ) ) {
			return array( 'data' => null, 'skip' => 'status' );
		}
		if ( 'trash' === $old_status && empty( $opts['include_trash'] ) ) {
			return array( 'data' => null, 'skip' => 'trash' );
		}
		if ( ! empty( $opts['calendar_id'] ) && (int) $row->calendar_id !== (int) $opts['calendar_id'] ) {
			return array( 'data' => null, 'skip' => 'calendar' );
		}

		$check_in  = substr( (string) $row->start_date, 0, 10 );
		$check_out = substr( (string) $row->end_date, 0, 10 );
		// The old plugin allowed single-day bookings; here a stay has at least one night.
		$one_day = $check_in === $check_out && false !== strtotime( $check_in );
		if ( $one_day ) {
			$check_out = gmdate( 'Y-m-d', strtotime( $check_in . ' 12:00:00 UTC' ) + DAY_IN_SECONDS );
		}
		if ( ! WP_Booking_Simple_Helpers::is_valid_range( $check_in, $check_out ) ) {
			return array( 'data' => null, 'skip' => 'dates' );
		}

		$fields = json_decode( (string) $row->fields, true );
		$fields = is_array( $fields ) ? $fields : array();

		$text = static function ( $value ) {
			return is_array( $value ) ? sanitize_text_field( implode( ', ', array_map( 'strval', $value ) ) ) : sanitize_text_field( (string) $value );
		};

		$email = sanitize_email( $text( self::field_value( $fields, 'email' ) ) );
		$first = $text( self::field_value( $fields, 'first_name' ) );
		$last  = $text( self::field_value( $fields, 'last_name' ) );
		if ( '' === $first && '' === $last && '' === $email ) {
			return array( 'data' => null, 'skip' => 'empty' );
		}

		$adults   = max( 1, (int) $text( self::field_value( $fields, 'guests' ) ) );
		$visitors = in_array( strtolower( $text( self::field_value( $fields, 'visitors' ) ) ), array( 'ja', 'yes', 'y', '1', 'on', 'true' ), true ) ? 1 : 0;
		$owner    = substr( $text( self::field_value( $fields, 'owner' ) ), 0, 100 );

		$paid  = ! empty( $opts['mark_past_paid'] ) && 'cancelled' !== $status_map[ $old_status ] && $check_out < gmdate( 'Y-m-d' );
		$price = 0.0;
		if ( ! empty( $opts['recalc_prices'] ) ) {
			$price = WP_Booking_Simple_Helpers::calculate_price( $check_in, $check_out, $adults, 0, (float) get_option( 'wpbsl_price_adult', 50 ), (float) get_option( 'wpbsl_price_kid', 25 ), (float) get_option( 'wpbsl_price_min', 0 ) );
		}

		$notes = self::field_value( $fields, 'notes' );
		$notes = sanitize_textarea_field( is_array( $notes ) ? '' : (string) $notes );
		if ( $one_day ) {
			$notes = trim( $notes . "\n" . __( 'Imported: a single day in WP Booking System, taken over as one night.', 'wp-booking-simple' ) );
		}

		return array(
			'data' => array(
				'first_name'       => $first,
				'last_name'        => $last,
				'email'            => $email,
				'phone'            => $text( self::field_value( $fields, 'phone' ) ),
				'check_in'         => $check_in,
				'check_out'        => $check_out,
				'adults'           => $adults,
				'kids'             => 0,
				'owner'            => $owner,
				'visitors_welcome' => $visitors,
				'total_price'      => $price,
				'status'           => $status_map[ $old_status ],
				'payment_status'   => $paid ? 'paid' : 'unpaid',
				'amount_paid'      => $paid ? $price : 0.0,
				'notes'            => $notes,
				'created_at'       => ! empty( $row->date_created ) ? (string) $row->date_created : '',
			),
			'skip' => '',
		);
	}

	/**
	 * Read the old bookings.
	 *
	 * @return array
	 */
	private static function source_rows() {
		global $wpdb;

		return (array) $wpdb->get_results( 'SELECT id, calendar_id, form_id, start_date, end_date, fields, status, date_created FROM ' . self::table( 'bookings' ) . ' ORDER BY id ASC' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Table name built from the prefix; no user input.
	}

	/**
	 * Dry run: what an import would do.
	 *
	 * @param array $opts Options.
	 * @return array counts (import, already, skipped by reason) and a sample.
	 */
	public static function plan( array $opts ) {
		$map    = get_option( self::MAP_OPTION, array() );
		$map    = is_array( $map ) ? $map : array();
		$result = array(
			'import'  => 0,
			'already' => 0,
			'skipped' => array(),
			'sample'  => array(),
			'total'   => 0,
		);

		foreach ( self::source_rows() as $row ) {
			++$result['total'];
			if ( isset( $map[ (int) $row->id ] ) ) {
				++$result['already'];
				continue;
			}
			$mapped = self::map_row( $row, $opts );
			if ( $mapped['skip'] ) {
				$result['skipped'][ $mapped['skip'] ] = ( isset( $result['skipped'][ $mapped['skip'] ] ) ? $result['skipped'][ $mapped['skip'] ] : 0 ) + 1;
				continue;
			}
			++$result['import'];
			if ( count( $result['sample'] ) < 5 ) {
				$result['sample'][] = $mapped['data'];
			}
		}

		return $result;
	}

	/**
	 * Import. Safe to repeat: bookings already imported are skipped.
	 *
	 * @param array $opts Options.
	 * @return array counts: imported, already, skipped.
	 */
	public static function run( array $opts ) {
		global $wpdb;

		$opts = wp_parse_args( $opts, self::default_options() );
		$db   = wp_booking_simple()->database;
		$map  = get_option( self::MAP_OPTION, array() );
		$map  = is_array( $map ) ? $map : array();

		$imported = 0;
		$already  = 0;
		$skipped  = 0;
		$new_ids  = array();

		foreach ( self::source_rows() as $row ) {
			if ( isset( $map[ (int) $row->id ] ) ) {
				++$already;
				continue;
			}
			$mapped = self::map_row( $row, $opts );
			if ( $mapped['skip'] ) {
				++$skipped;
				continue;
			}

			$data    = $mapped['data'];
			$created = $data['created_at'];
			unset( $data['created_at'] );

			$id = $db->insert_booking( $data );
			if ( ! $id ) {
				++$skipped;
				continue;
			}
			if ( $created ) {
				$wpdb->update( $db->get_table_name(), array( 'created_at' => $created ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			}
			$db->insert_history(
				$id,
				array( 'import' => array( 'from' => '', 'to' => 'WP Booking System #' . (int) $row->id ) ),
				'import'
			);

			$map[ (int) $row->id ] = (int) $id;
			$new_ids[]             = (int) $id;
			++$imported;
		}

		update_option( self::MAP_OPTION, $map, false );

		if ( ! empty( $opts['mark_scheduled_sent'] ) ) {
			self::mark_handled( $new_ids );
		}
		if ( ! empty( $opts['set_owners'] ) ) {
			self::maybe_set_owners();
		}

		return array(
			'imported' => $imported,
			'already'  => $already,
			'skipped'  => $skipped,
		);
	}

	/**
	 * Remember that reminders whose moment has already passed were handled by
	 * the old plugin, so the new scheduler does not send them a second time.
	 *
	 * @param int[] $ids New booking IDs.
	 */
	private static function mark_handled( array $ids ) {
		if ( empty( $ids ) ) {
			return;
		}

		$sent  = get_option( 'wpbsl_sent_scheduled', array() );
		$sent  = is_array( $sent ) ? $sent : array();
		$today = wp_date( 'Y-m-d' );

		foreach ( $ids as $id ) {
			$booking = wp_booking_simple()->database->get_booking( $id );
			if ( ! $booking ) {
				continue;
			}
			foreach ( WP_Booking_Simple_Scheduler::types() as $type => $column ) {
				$conf   = WP_Booking_Simple_Scheduler::settings( $type );
				$target = gmdate( 'Y-m-d', strtotime( $booking->$column . ' -' . (int) $conf['days'] . ' days' ) );
				if ( $today >= $target ) {
					$sent[ $type . ':' . $id ] = time();
				}
			}
		}

		update_option( 'wpbsl_sent_scheduled', $sent, false );
	}

	/**
	 * Fill the owner list from the old form's owner field, when empty.
	 */
	private static function maybe_set_owners() {
		global $wpdb;

		if ( '' !== trim( (string) get_option( 'wpbsl_owners', '' ) ) ) {
			return;
		}

		$fields_json = $wpdb->get_var( 'SELECT fields FROM ' . self::table( 'forms' ) . ' ORDER BY id ASC LIMIT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Table name built from the prefix; no user input.
		$fields      = json_decode( (string) $fields_json, true );
		if ( ! is_array( $fields ) ) {
			return;
		}

		foreach ( $fields as $field ) {
			$label = isset( $field['values']['default']['label'] ) ? (string) $field['values']['default']['label'] : '';
			if ( preg_match( '/besitz|owner|eigent/i', $label ) && ! empty( $field['values']['default']['options'] ) ) {
				$names = array_map( 'sanitize_text_field', (array) $field['values']['default']['options'] );
				update_option( 'wpbsl_owners', implode( "\n", $names ) );
				update_option( 'wpbsl_show_owner', 1 );
				return;
			}
		}
	}

	/**
	 * Read the options from a submitted form.
	 *
	 * @param array $post Request data.
	 * @return array
	 */
	private static function options_from_request( array $post ) {
		return array(
			'include_trash'       => ! empty( $post['include_trash'] ),
			'calendar_id'         => isset( $post['calendar_id'] ) ? absint( $post['calendar_id'] ) : 0,
			'mark_past_paid'      => ! empty( $post['mark_past_paid'] ),
			'recalc_prices'       => ! empty( $post['recalc_prices'] ),
			'mark_scheduled_sent' => ! empty( $post['mark_scheduled_sent'] ),
			'set_owners'          => ! empty( $post['set_owners'] ),
		);
	}

	/**
	 * Add the page under the plugin's menu (only while the old tables exist).
	 */
	public function add_menu() {
		if ( ! self::available() ) {
			return;
		}

		add_submenu_page(
			'wp-booking-simple',
			__( 'Import from WP Booking System', 'wp-booking-simple' ),
			__( 'Import', 'wp-booking-simple' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the page: options, preview, confirmation.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = '';
		$plan   = null;
		$opts   = self::default_options();

		if ( isset( $_POST['wpbsl_import_action'] ) ) {
			check_admin_referer( 'wpbsl_import' );
			$opts   = self::options_from_request( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is cast in options_from_request().
			$action = sanitize_key( wp_unslash( $_POST['wpbsl_import_action'] ) );

			if ( 'import' === $action && ! empty( $_POST['wpbsl_import_confirm'] ) ) {
				$result = self::run( $opts );
				$notice = sprintf(
					/* translators: 1: imported, 2: already imported, 3: skipped */
					__( 'Import finished: %1$d imported, %2$d already imported before, %3$d skipped.', 'wp-booking-simple' ),
					$result['imported'],
					$result['already'],
					$result['skipped']
				);
			} elseif ( 'import' === $action ) {
				$notice = __( 'Please tick the confirmation box to import.', 'wp-booking-simple' );
			}
			$plan = self::plan( $opts );
		}

		$reasons = array(
			'trash'    => __( 'trashed', 'wp-booking-simple' ),
			'calendar' => __( 'other calendar', 'wp-booking-simple' ),
			'dates'    => __( 'invalid dates', 'wp-booking-simple' ),
			'empty'    => __( 'no guest data', 'wp-booking-simple' ),
			'status'   => __( 'unknown status', 'wp-booking-simple' ),
		);
		?>
		<div class="wrap wpbs-admin-wrap">
			<h1><?php esc_html_e( 'Import from WP Booking System', 'wp-booking-simple' ); ?></h1>
			<p class="description wpbs-intro">
				<?php esc_html_e( 'Copies the bookings of WP Booking System into this plugin. The old data is not changed or deleted, nothing is emailed, and you can run it again safely: bookings already imported are skipped. Use "Preview" first and make a backup before importing.', 'wp-booking-simple' ); ?>
			</p>
			<?php if ( $notice ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'wpbsl_import' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'wp-booking-simple' ); ?></th>
						<td class="wpbs-check-list">
							<label><input type="checkbox" name="include_trash" value="1" <?php checked( $opts['include_trash'] ); ?> /> <?php esc_html_e( 'Also import trashed bookings (as cancelled)', 'wp-booking-simple' ); ?></label>
							<label><input type="checkbox" name="mark_past_paid" value="1" <?php checked( $opts['mark_past_paid'] ); ?> /> <?php esc_html_e( 'Mark stays that already ended as paid', 'wp-booking-simple' ); ?></label>
							<label><input type="checkbox" name="recalc_prices" value="1" <?php checked( $opts['recalc_prices'] ); ?> /> <?php esc_html_e( 'Calculate prices with the current rates (otherwise the price stays 0)', 'wp-booking-simple' ); ?></label>
							<label><input type="checkbox" name="mark_scheduled_sent" value="1" <?php checked( $opts['mark_scheduled_sent'] ); ?> /> <?php esc_html_e( 'Do not send reminders for moments that have already passed', 'wp-booking-simple' ); ?></label>
							<label><input type="checkbox" name="set_owners" value="1" <?php checked( $opts['set_owners'] ); ?> /> <?php esc_html_e( 'Take the owner names from the old form (only while the owner list is empty)', 'wp-booking-simple' ); ?></label>
						</td>
					</tr>
				</table>
				<p>
					<button type="submit" class="button" name="wpbsl_import_action" value="preview"><?php esc_html_e( 'Preview', 'wp-booking-simple' ); ?></button>
				</p>

				<?php if ( $plan ) : ?>
					<h2><?php esc_html_e( 'Preview', 'wp-booking-simple' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: 1: total rows, 2: to import, 3: already imported */
							esc_html__( '%1$d bookings found: %2$d would be imported, %3$d were imported before.', 'wp-booking-simple' ),
							(int) $plan['total'],
							(int) $plan['import'],
							(int) $plan['already']
						);
						foreach ( $plan['skipped'] as $reason => $n ) {
							echo ' ' . esc_html( sprintf( '%s: %d.', isset( $reasons[ $reason ] ) ? $reasons[ $reason ] : $reason, $n ) );
						}
						?>
					</p>
					<?php if ( $plan['sample'] ) : ?>
						<div class="wpbs-table-responsive">
						<table class="wp-list-table widefat striped">
							<thead><tr>
								<th><?php esc_html_e( 'Guest', 'wp-booking-simple' ); ?></th>
								<th><?php esc_html_e( 'Check-in', 'wp-booking-simple' ); ?></th>
								<th><?php esc_html_e( 'Check-out', 'wp-booking-simple' ); ?></th>
								<th><?php esc_html_e( 'Guests', 'wp-booking-simple' ); ?></th>
								<th><?php esc_html_e( 'Owner', 'wp-booking-simple' ); ?></th>
								<th><?php esc_html_e( 'Status', 'wp-booking-simple' ); ?></th>
							</tr></thead>
							<tbody>
							<?php foreach ( $plan['sample'] as $b ) : ?>
								<tr>
									<td><?php echo esc_html( trim( $b['first_name'] . ' ' . $b['last_name'] ) ); ?></td>
									<td><?php echo esc_html( $b['check_in'] ); ?></td>
									<td><?php echo esc_html( $b['check_out'] ); ?></td>
									<td><?php echo esc_html( (int) $b['adults'] ); ?></td>
									<td><?php echo esc_html( $b['owner'] ); ?></td>
									<td><?php echo esc_html( $b['status'] ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						</div>
						<p class="description"><?php esc_html_e( 'The first five bookings, as they would be imported.', 'wp-booking-simple' ); ?></p>
					<?php endif; ?>
					<?php if ( $plan['import'] > 0 ) : ?>
						<p>
							<label><input type="checkbox" name="wpbsl_import_confirm" value="1" /> <?php esc_html_e( 'I have a backup and want to import these bookings now.', 'wp-booking-simple' ); ?></label>
						</p>
						<p>
							<button type="submit" class="button button-primary" name="wpbsl_import_action" value="import"><?php esc_html_e( 'Import bookings', 'wp-booking-simple' ); ?></button>
						</p>
					<?php endif; ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * WP-CLI: wp booking-simple import-wpbs [--dry-run] [--include-trash] [--calendar=<id>] [--mark-past-paid] [--recalc-prices] [--no-mark-sent] [--set-owners]
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Flags.
	 */
	public function cli( $args, $assoc_args ) {
		if ( ! self::available() ) {
			WP_CLI::error( 'WP Booking System tables were not found.' );
		}

		$opts = array(
			'include_trash'       => isset( $assoc_args['include-trash'] ),
			'calendar_id'         => isset( $assoc_args['calendar'] ) ? absint( $assoc_args['calendar'] ) : 0,
			'mark_past_paid'      => isset( $assoc_args['mark-past-paid'] ),
			'recalc_prices'       => isset( $assoc_args['recalc-prices'] ),
			'mark_scheduled_sent' => ! isset( $assoc_args['no-mark-sent'] ),
			'set_owners'          => isset( $assoc_args['set-owners'] ),
		);

		$plan = self::plan( $opts );
		WP_CLI::log( sprintf( '%d found, %d to import, %d already imported.', $plan['total'], $plan['import'], $plan['already'] ) );

		if ( isset( $assoc_args['dry-run'] ) ) {
			WP_CLI::success( 'Dry run: nothing imported.' );
			return;
		}

		$result = self::run( $opts );
		WP_CLI::success( sprintf( '%d imported, %d already imported, %d skipped.', $result['imported'], $result['already'], $result['skipped'] ) );
	}
}
