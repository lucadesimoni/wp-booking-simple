<?php
/**
 * Booking insights / aggregation.
 *
 * Pure aggregation logic kept separate so it can be unit-tested without a
 * running WordPress instance.
 *
 * @package WP_Booking_Simple
 * @since 1.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Stats Class
 */
class WP_Booking_Simple_Stats {

	/**
	 * Summarise a set of bookings into dashboard metrics.
	 *
	 * Cancelled bookings are excluded from usage/revenue metrics but still
	 * counted in the status breakdown and the cancelled tally.
	 *
	 * @param array $bookings Array of booking objects/arrays.
	 * @return array
	 */
	public static function summarize( $bookings ) {
		$totals = array(
			'bookings'    => 0,
			'nights'      => 0,
			'days'        => 0,
			'adults'      => 0,
			'kids'        => 0,
			'children'    => array(),
			'guests'      => 0,
			'guest_nights' => 0,
			'revenue'     => 0.0,
			'collected'   => 0.0,
			'outstanding' => 0.0,
			'cancelled'   => 0,
			'visitors'    => 0,
		);

		$by_email  = array();
		$by_person = array();
		$by_owner  = array();
		$by_method = array();
		$by_status = array();
		$by_month  = array();

		$bookings = array_values( (array) $bookings );
		$people   = self::people( $bookings );

		foreach ( $bookings as $index => $b ) {
			$b      = (object) $b;
			$status = isset( $b->status ) ? $b->status : 'pending';

			// Status breakdown counts everything.
			$by_status[ $status ] = isset( $by_status[ $status ] ) ? $by_status[ $status ] + 1 : 1;

			if ( 'cancelled' === $status ) {
				$totals['cancelled']++;
				continue;
			}

			$nights = WP_Booking_Simple_Helpers::calculate_nights( $b->check_in, $b->check_out );
			$adults = (int) $b->adults;
			$kids   = (int) $b->kids;
			$guests = $adults + $kids;
			$price  = (float) $b->total_price;
			$paid   = isset( $b->amount_paid ) ? (float) $b->amount_paid : 0.0;

			$totals['bookings']++;
			$totals['nights']    += $nights;
			$totals['days']      += $nights + 1;
			$totals['adults']    += $adults;
			$totals['kids']      += $kids;
			if ( WP_Booking_Simple_Helpers::configured_child_groups() ) {
				foreach ( WP_Booking_Simple_Helpers::split_kids( $kids, isset( $b->child_groups ) ? (string) $b->child_groups : '' ) as $key => $n ) {
					$totals['children'][ $key ] = ( isset( $totals['children'][ $key ] ) ? $totals['children'][ $key ] : 0 ) + $n;
				}
			}
			$totals['guests']    += $guests;
			$totals['guest_nights'] += WP_Booking_Simple_Helpers::guest_nights( $b )['total'];
			$totals['revenue']   += $price;
			$totals['collected'] += $paid;
			$totals['outstanding'] += self::open_amount( $b );
			if ( ! empty( $b->visitors_welcome ) ) {
				$totals['visitors']++;
			}

			// Per booking email, per person and per owner. Several owners of one
			// booking each count it; its amounts are shared equally among them.
			$name   = trim( $b->first_name . ' ' . $b->last_name );
			$email  = isset( $b->email ) ? strtolower( trim( (string) $b->email ) ) : '';
			$owners = array_values( array_filter( array_map( 'trim', explode( ',', isset( $b->owner ) ? (string) $b->owner : '' ) ), 'strlen' ) );
			$owners = $owners ? $owners : array( '' );
			$row    = array(
				'bookings'     => 1,
				'nights'       => $nights,
				'days'         => $nights + 1,
				'guests'       => $guests,
				'guest_nights' => WP_Booking_Simple_Helpers::guest_nights( $b )['total'],
				'expected'     => $price,
				'received'     => $paid,
				'open'         => self::open_amount( $b ),
			);

			self::add_to( $by_email, $email, $email, $name, $row );
			self::add_to( $by_person, $people[ $index ], $name, $email, $row );

			$share = $row;
			foreach ( array( 'expected', 'received', 'open' ) as $amount ) {
				$share[ $amount ] = $row[ $amount ] / count( $owners );
			}
			foreach ( $owners as $owner ) {
				self::add_to( $by_owner, $owner, $owner, '', $share );
			}

			// Payment method breakdown (by collected amount).
			if ( $paid > 0 ) {
				$method = isset( $b->payment_method ) && '' !== trim( (string) $b->payment_method ) ? $b->payment_method : '__none__';
				if ( ! isset( $by_method[ $method ] ) ) {
					$by_method[ $method ] = array(
						'method' => '__none__' === $method ? '' : $b->payment_method,
						'count'  => 0,
						'amount' => 0.0,
					);
				}
				$by_method[ $method ]['count']++;
				$by_method[ $method ]['amount'] += $paid;
			}

			// Per check-in month.
			$month = substr( (string) $b->check_in, 0, 7 );
			if ( '' !== $month ) {
				self::add_to( $by_month, $month, $month, '', $row );
			}
		}

		foreach ( array( &$by_email, &$by_person, &$by_owner ) as &$group ) {
			$group = array_values( $group );
			usort(
				$group,
				static function ( $a, $z ) {
					return array( $z['nights'], $z['bookings'], $a['label'] ) <=> array( $a['nights'], $a['bookings'], $z['label'] );
				}
			);
		}
		unset( $group );

		$by_method = array_values( $by_method );
		ksort( $by_month );

		return array(
			'totals'    => $totals,
			'by_email'  => $by_email,
			'by_person' => $by_person,
			'by_owner'  => $by_owner,
			'by_method' => $by_method,
			'by_status' => $by_status,
			'by_month'  => array_values( $by_month ),
		);
	}

	/**
	 * Who made each booking. The same full name is one person, and so is the
	 * same first name with the same email address, whatever the last name.
	 *
	 * @param array $bookings Bookings.
	 * @return string[] Person key per booking.
	 */
	private static function people( $bookings ) {
		$lower = function_exists( 'mb_strtolower' ) ? 'mb_strtolower' : 'strtolower';
		$same  = array();
		$root  = static function ( $key ) use ( &$same ) {
			while ( isset( $same[ $key ] ) ) {
				$key = $same[ $key ];
			}
			return $key;
		};
		$names = array();

		foreach ( $bookings as $n => $b ) {
			$b           = (object) $b;
			$names[ $n ] = trim( preg_replace( '/\s+/u', ' ', $lower( $b->first_name . ' ' . $b->last_name ) ) );
			$email       = isset( $b->email ) ? $lower( trim( (string) $b->email ) ) : '';
			if ( '' === $email || '' === trim( (string) $b->first_name ) ) {
				continue;
			}
			$a = $root( $names[ $n ] );
			$z = $root( '@' . $lower( trim( $b->first_name ) ) . '|' . $email );
			if ( $a !== $z ) {
				$same[ $z ] = $a;
			}
		}

		return array_map( $root, $names );
	}

	/**
	 * Add one booking to a group.
	 *
	 * @param array  $groups Groups by key, changed in place.
	 * @param string $key    What to group by; case does not matter.
	 * @param string $label  Name of the group.
	 * @param string $detail Further information, listed once each.
	 * @param array  $row    Figures of the booking.
	 */
	private static function add_to( &$groups, $key, $label, $detail, $row ) {
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $key ) : strtolower( $key );
		$key = preg_replace( '/\s+/u', ' ', $key );

		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array( 'label' => $label, 'details' => array() ) + array_fill_keys( array_keys( $row ), 0 );
		}
		foreach ( $row as $field => $value ) {
			$groups[ $key ][ $field ] += $value;
		}
		if ( '' !== $detail && ! in_array( $detail, $groups[ $key ]['details'], true ) ) {
			$groups[ $key ]['details'][] = $detail;
		}
	}

	/**
	 * What a guest still owes: nothing once the booking is refunded.
	 *
	 * @param object $b Booking.
	 * @return float
	 */
	private static function open_amount( $b ) {
		return isset( $b->payment_status ) && 'refunded' === $b->payment_status ? 0.0 : WP_Booking_Simple_Helpers::amount_due( $b );
	}

	/**
	 * Expected against received payment, booking by booking, in order of stay.
	 *
	 * @param array  $bookings  Bookings; cancelled ones are left out.
	 * @param string $today     Today (Y-m-d).
	 * @param bool   $open_only Only bookings with an open amount.
	 * @return array[] Rows: booking, name, expected, received, difference, open, over.
	 */
	public static function payments( $bookings, $today, $open_only = false ) {
		$rows = array();

		foreach ( $bookings as $b ) {
			$b    = (object) $b;
			$open = self::open_amount( $b );

			if ( ( isset( $b->status ) && 'cancelled' === $b->status ) || ( $open_only && $open <= 0 ) ) {
				continue;
			}

			$expected = (float) $b->total_price;
			$received = isset( $b->amount_paid ) ? (float) $b->amount_paid : 0.0;
			$rows[]   = array(
				'booking'    => $b,
				'name'       => trim( $b->first_name . ' ' . $b->last_name ),
				'expected'   => $expected,
				'received'   => $received,
				'difference' => round( $received - $expected, 2 ),
				'open'       => $open,
				'over'       => (string) $b->check_out <= (string) $today,
			);
		}

		usort(
			$rows,
			static function ( $a, $z ) {
				return strcmp( $a['booking']->check_in, $z['booking']->check_in );
			}
		);

		return $rows;
	}

	/**
	 * Unpaid bookings by email address, highest open amount first. Requests
	 * that are not confirmed yet are left out: nobody owes money for them.
	 *
	 * @param array[] $payments Result of payments().
	 * @return array[] email, name, first_name, rows, open.
	 */
	public static function open_by_email( $payments ) {
		$people = array();

		foreach ( $payments as $row ) {
			$b = $row['booking'];
			if ( $row['open'] <= 0 || ( isset( $b->status ) && 'confirmed' !== $b->status ) ) {
				continue;
			}
			$email = strtolower( trim( (string) $b->email ) );
			$key   = '' !== $email ? $email : 'name:' . strtolower( $row['name'] );
			if ( ! isset( $people[ $key ] ) ) {
				$people[ $key ] = array( 'email' => $email, 'names' => array(), 'rows' => array(), 'open' => 0.0 );
			}
			$people[ $key ]['names'][ strtolower( $row['name'] ) ] = array( $row['name'], trim( (string) $b->first_name ) );
			$people[ $key ]['rows'][]                              = $row;
			$people[ $key ]['open']                                = round( $people[ $key ]['open'] + $row['open'], 2 );
		}

		foreach ( $people as $key => $person ) {
			$people[ $key ]['name']       = implode( ', ', array_filter( array_column( $person['names'], 0 ) ) );
			$people[ $key ]['first_name'] = implode( ', ', array_unique( array_filter( array_column( $person['names'], 1 ) ) ) );
			unset( $people[ $key ]['names'] );
		}

		usort(
			$people,
			static function ( $a, $z ) {
				return $z['open'] <=> $a['open'];
			}
		);

		return $people;
	}
}
