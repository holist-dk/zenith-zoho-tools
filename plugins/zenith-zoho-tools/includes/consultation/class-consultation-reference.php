<?php
/**
 * Public consultation references.
 *
 * Format: ZN- followed by 8 uppercase letters and digits.
 * The value is random, URL-safe, and is not a database id or any PII.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Reference {

	const PREFIX  = 'ZN-';
	const LENGTH  = 8;
	const CHARSET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * @param mixed $reference Candidate.
	 * @return bool
	 */
	public static function is_valid( $reference ) {
		return is_string( $reference ) && 1 === preg_match( '/^ZN-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/', $reference );
	}

	/**
	 * @param mixed $reference Candidate.
	 * @return string Empty when the value is not a consultation reference.
	 */
	public static function sanitize( $reference ) {
		$reference = strtoupper( trim( (string) $reference ) );
		return self::is_valid( $reference ) ? $reference : '';
	}

	/**
	 * Generate a reference that the storage callback has not already issued.
	 *
	 * @param callable|null $exists function( string $reference ): bool.
	 * @return string Empty when a unique value could not be issued.
	 */
	public static function generate( $exists = null ) {
		$chars = self::CHARSET;
		$max   = strlen( $chars ) - 1;

		for ( $attempt = 0; $attempt < 8; $attempt++ ) {
			$body = '';
			for ( $i = 0; $i < self::LENGTH; $i++ ) {
				$body .= $chars[ random_int( 0, $max ) ];
			}
			$reference = self::PREFIX . $body;
			if ( ! is_callable( $exists ) || ! $exists( $reference ) ) {
				return $reference;
			}
		}

		return '';
	}
}

if ( ! class_exists( 'ConsultationReference' ) ) {
	class_alias( 'Zenith_Consultation_Reference', 'ConsultationReference' );
}
