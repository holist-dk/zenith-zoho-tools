<?php
/**
 * Deletes expired consultations and records what was removed.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Retention {

	const HOOK = 'zenith_consultation_retention';
	const LOG  = 'zenith_consultation_retention_log';

	/**
	 * Hook the daily retention run.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Schedule the daily job when it is missing.
	 */
	public static function schedule() {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Remove the scheduled job on deactivation.
	 */
	public static function unschedule() {
		if ( ! function_exists( 'wp_next_scheduled' ) ) {
			return;
		}
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	/**
	 * Apply the configured retention window.
	 */
	public static function run() {
		$months = Zenith_Consultation_Settings::retention_months();
		if ( $months < 1 ) {
			return;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-' . (int) $months . ' months' ) );
		$refs   = Zenith_Consultation_Services::repository()->delete_older_than( $cutoff );
		if ( empty( $refs ) ) {
			return;
		}
		if ( function_exists( 'update_option' ) ) {
			update_option(
				self::LOG,
				array(
					'at'         => Zenith_Consultation_Time::now(),
					'count'      => count( $refs ),
					'references' => $refs,
				),
				false
			);
		}
		foreach ( $refs as $reference ) {
			Zenith_Consultation_Logger::log( $reference, 'consultation_deleted', true, 'retention' );
		}
	}
}
