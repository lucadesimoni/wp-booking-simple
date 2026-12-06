<?php
/**
 * Frontend Calendar Widget Class
 *
 * @package WP_Booking_Simple
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Widget Class
 */
class WP_Booking_Simple_Widget extends WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'WP_Booking_Simple_widget',
			__( 'Booking Calendar', 'wp-booking-simple' ),
			array(
				'description' => __( 'Display a monthly calendar showing booking availability and allowing date selection.', 'wp-booking-simple' ),
			)
		);
	}

	/**
	 * Output the widget content.
	 *
	 * @param array $args     Widget arguments.
	 * @param array $instance Saved values from database.
	 */
	public function widget( $args, $instance ) {
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Booking Calendar', 'wp-booking-simple' );
		$title = apply_filters( 'widget_title', $title, $instance, $this->id_base );

		if ( $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		// Reuse the shared, interactive calendar renderer (static enqueued JS,
		// range selection, tooltips) so the widget behaves exactly like the
		// shortcode and block. The title is emitted above, so render without one.
		echo WP_Booking_Simple_Helpers::safe_render( 'calendar widget', array( wp_booking_simple()->frontend, 'render_booking_calendar' ), array(
				array(
					'title'    => '',
					'card'     => 'no',
					'months'   => isset( $instance['months'] ) ? $instance['months'] : 1,
					'legend'   => ! empty( $instance['legend'] ) || ! isset( $instance['legend'] ) ? 'yes' : 'no',
					'dropdown' => ! empty( $instance['dropdown'] ) ? 'yes' : 'no',
				)
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Output the settings form.
	 *
	 * @param array $instance Current settings.
	 */
	public function form( $instance ) {
		$title    = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Booking Calendar', 'wp-booking-simple' );
		$months   = isset( $instance['months'] ) ? min( 2, max( 1, absint( $instance['months'] ) ) ) : 1;
		$legend   = ! isset( $instance['legend'] ) || ! empty( $instance['legend'] );
		$dropdown = ! empty( $instance['dropdown'] );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'wp-booking-simple' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'months' ) ); ?>"><?php esc_html_e( 'Months shown:', 'wp-booking-simple' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'months' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'months' ) ); ?>">
				<option value="1" <?php selected( 1, $months ); ?>>1</option>
				<option value="2" <?php selected( 2, $months ); ?>>2</option>
			</select>
			<span class="description"><?php esc_html_e( 'Use 1 in narrow sidebars.', 'wp-booking-simple' ); ?></span>
		</p>
		<p>
			<input class="checkbox" type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'legend' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'legend' ) ); ?>" value="1" <?php checked( $legend ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'legend' ) ); ?>"><?php esc_html_e( 'Show legend', 'wp-booking-simple' ); ?></label>
			<br>
			<input class="checkbox" type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'dropdown' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'dropdown' ) ); ?>" value="1" <?php checked( $dropdown ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'dropdown' ) ); ?>"><?php esc_html_e( 'Show month dropdown', 'wp-booking-simple' ); ?></label>
		</p>
		<?php
	}

	/**
	 * Save widget settings.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$instance          = array();
		$instance['title']    = ! empty( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '';
		$instance['months']   = isset( $new_instance['months'] ) ? min( 2, max( 1, absint( $new_instance['months'] ) ) ) : 1;
		$instance['legend']   = empty( $new_instance['legend'] ) ? 0 : 1;
		$instance['dropdown'] = empty( $new_instance['dropdown'] ) ? 0 : 1;

		return $instance;
	}
}

