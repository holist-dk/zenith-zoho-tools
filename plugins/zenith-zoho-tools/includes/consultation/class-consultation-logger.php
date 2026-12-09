<?php
/**
 * Safe consultation log lines.
 *
 * Tokens, webhook secrets, and customer payloads are not written.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Logger {

	/**
	 * @param string $correlation Reference or correlation id.
	 * @param string $event       Event name.
	 * @param bool   $ok          Success.
	 * @param string $code        Safe error or status code.
	 */
	public static function log( $correlation, $event, $ok, $code ) {
		$correlation = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $correlation );
		$event       = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $event ) );
		$code        = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $code );
		$line        = sprintf(
			'[zenith-consultation] correlation=%s event=%s ok=%s code=%s time=%s',
			$correlation,
			$event,
			$ok ? '1' : '0',
			$code,
			gmdate( 'c' )
		);
		if ( function_exists( 'error_log' ) ) {
			error_log( $line );
		}
	}
}
