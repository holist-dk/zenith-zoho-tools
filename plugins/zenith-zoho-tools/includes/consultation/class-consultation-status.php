<?php
/**
 * Controlled consultation statuses.
 *
 * Frontend flags never move a consultation to booked.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Status {

	const STARTED                  = 'started';
	const COMPLETED                = 'completed';
	const BOOKING_PENDING          = 'booking_pending';
	const BOOKED                   = 'booked';
	const TEAM_NOTIFIED            = 'team_notified';
	const CANCELLED                = 'cancelled';
	const NO_SHOW                  = 'no_show';
	const CONSULTATION_COMPLETED   = 'consultation_completed';

	/**
	 * @return array
	 */
	public static function all() {
		return array(
			self::STARTED,
			self::COMPLETED,
			self::BOOKING_PENDING,
			self::BOOKED,
			self::TEAM_NOTIFIED,
			self::CANCELLED,
			self::NO_SHOW,
			self::CONSULTATION_COMPLETED,
		);
	}

	/**
	 * @param string $status Status.
	 * @return bool
	 */
	public static function is_known( $status ) {
		return in_array( $status, self::all(), true );
	}

	/**
	 * A completed assessment can be booked. Later states must not move backward.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	public static function can_prepare_booking( $status ) {
		return in_array(
			$status,
			array(
				self::COMPLETED,
				self::BOOKING_PENDING,
				self::BOOKED,
				self::TEAM_NOTIFIED,
				self::CONSULTATION_COMPLETED,
			),
			true
		);
	}

	/**
	 * @param string $status Status.
	 * @return bool
	 */
	public static function is_terminal_booking( $status ) {
		return in_array(
			$status,
			array( self::BOOKED, self::TEAM_NOTIFIED, self::CONSULTATION_COMPLETED, self::CANCELLED, self::NO_SHOW ),
			true
		);
	}

	/**
	 * Customers do not need internal notification states.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function public_status( $status ) {
		if ( self::TEAM_NOTIFIED === $status || self::CONSULTATION_COMPLETED === $status ) {
			return self::BOOKED;
		}
		return $status;
	}

	/**
	 * Map a Zoho Bookings status onto the consultation model.
	 *
	 * @param string $status Raw booking status.
	 * @return string
	 */
	public static function from_booking( $status ) {
		$status = strtolower( trim( (string) $status ) );
		$status = str_replace( array( ' ', '-' ), '_', $status );
		if ( in_array( $status, array( 'cancel', 'cancelled', 'canceled' ), true ) ) {
			return self::CANCELLED;
		}
		if ( in_array( $status, array( 'no_show', 'noshow' ), true ) ) {
			return self::NO_SHOW;
		}
		if ( in_array( $status, array( 'completed', 'complete', 'consultation_completed' ), true ) ) {
			return self::CONSULTATION_COMPLETED;
		}
		return self::BOOKED;
	}
}
