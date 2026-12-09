<?php
/**
 * Lightweight IP transient rate limiter shared by public Zenith tools.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Tools_Rate_Limiter {

	/**
	 * Whether a counter has reached the limit. Pure helper for tests.
	 *
	 * @param int $count Current count before this request.
	 * @param int $limit Allowed requests in the window.
	 * @return bool
	 */
	public static function is_limited( $count, $limit ) {
		return (int) $count >= (int) $limit;
	}

	/**
	 * Increment and check a per-IP bucket.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $limit  Max requests per window.
	 * @param int    $window Window in seconds.
	 * @return true|WP_Error
	 */
	public static function check( $bucket, $limit = 30, $window = 600 ) {
		$limit  = max( 1, (int) $limit );
		$window = max( 30, (int) $window );
		$key    = 'zzt_rl_' . md5( sanitize_key( $bucket ) . '|' . self::client_hash() );

		$count = get_transient( $key );
		$count = false === $count ? 0 : (int) $count;

		if ( self::is_limited( $count, $limit ) ) {
			return new WP_Error(
				'zenith_rate_limited',
				__( 'Too many assessments were requested. Please wait a few minutes and try again.', 'zenith-zoho-tools' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Hash of the client address. The raw IP is not stored in the transient key.
	 *
	 * @return string
	 */
	private static function client_hash() {
		$ip = '';
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		if ( '' === $ip ) {
			$ip = 'unknown';
		}
		return md5( $ip );
	}
}
