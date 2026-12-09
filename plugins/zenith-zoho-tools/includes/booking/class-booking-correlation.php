<?php
/**
 * Zoho Bookings correlation.
 *
 * Prefill uses the documented booking-page field parameter. The parameter name
 * is the custom field label configured in WordPress, which must match the
 * field on the Zenith booking form. Confirmed appointments are read from the
 * fields Zoho Bookings includes in bookingInfo / customer_more_info.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Booking_Url {

	/**
	 * Append the consultation reference using Zoho Bookings' supported prefill.
	 *
	 * Hash booking URLs keep the parameter inside the fragment:
	 * https://workspace.zohobookings.com/#/service?Field=ZN-XXXXXXXX
	 *
	 * @param string $booking_url  Configured booking URL.
	 * @param string $reference    Consultation reference.
	 * @param string $field_label  Custom field label.
	 * @return string
	 */
	public static function with_reference( $booking_url, $reference, $field_label ) {
		$booking_url = trim( (string) $booking_url );
		$reference   = Zenith_Consultation_Reference::sanitize( $reference );
		$field_label = trim( Zenith_Consultation_Sanitizer::plain( $field_label, 80 ) );

		if ( '' === $booking_url || ! Zenith_Consultation_Http::safe_https_url( $booking_url ) ) {
			return '';
		}
		if ( '' === $reference || '' === $field_label ) {
			return $booking_url;
		}

		$param = rawurlencode( $field_label ) . '=' . rawurlencode( $reference );
		$hash  = strpos( $booking_url, '#' );
		if ( false !== $hash ) {
			$base     = substr( $booking_url, 0, $hash );
			$fragment = substr( $booking_url, $hash + 1 );
			$sep      = ( false !== strpos( $fragment, '?' ) ) ? '&' : '?';
			return $base . '#' . $fragment . $sep . $param;
		}

		$sep = ( false !== strpos( $booking_url, '?' ) ) ? '&' : '?';
		return $booking_url . $sep . $param;
	}
}

class Zenith_Booking_Correlation {

	/**
	 * Normalize a Zoho Bookings webhook body.
	 *
	 * @param array  $payload     Request body.
	 * @param string $field_label Configured consultation field label.
	 * @return array
	 */
	public static function normalize( array $payload, $field_label ) {
		$payload = self::unwrap( $payload );
		if ( empty( $payload ) ) {
			return array(
				'ok'   => false,
				'code' => 'malformed',
			);
		}

		$booking_id = self::booking_id( $payload );
		$reference  = self::reference( $payload, $field_label );
		$start      = self::first_string(
			$payload,
			array( 'customer_booking_start_time', 'start_time', 'booking_start_time', 'appointment_date' )
		);
		$email      = self::first_string( $payload, array( 'customer_email', 'email' ) );
		$name       = self::first_string( $payload, array( 'customer_name', 'name' ) );

		if ( '' === $booking_id && '' === $start && '' === $email && '' === $name && '' === $reference ) {
			return array(
				'ok'   => false,
				'code' => 'malformed',
			);
		}

		$more    = self::more_info( $payload );
		$company = self::company( $more );
		$status  = self::first_string( $payload, array( 'status', 'booking_status' ) );
		$phone   = self::first_string( $payload, array( 'customer_contact_no', 'phone', 'contact_number' ) );
		$service = self::first_string( $payload, array( 'service_name', 'service' ) );
		$zone    = self::first_string( $payload, array( 'customer_booking_time_zone', 'time_zone', 'timezone' ) );

		return array(
			'ok'                     => true,
			'consultation_reference' => $reference,
			'booking_id'             => $booking_id,
			'booking_reference'      => $booking_id,
			'customer_name'          => Zenith_Consultation_Sanitizer::plain( $name, 255 ),
			'customer_email'         => Zenith_Consultation_Sanitizer::email( $email ),
			'company'                => Zenith_Consultation_Sanitizer::plain( $company, 255 ),
			'phone'                  => Zenith_Consultation_Sanitizer::phone( $phone ),
			'appointment_raw'        => Zenith_Consultation_Sanitizer::plain( $start, 100 ),
			'appointment_mysql'      => self::to_mysql( $start ),
			'timezone'               => Zenith_Consultation_Sanitizer::plain( $zone, 100 ),
			'booking_status'         => Zenith_Consultation_Status::from_booking( $status ),
			'service'                => Zenith_Consultation_Sanitizer::plain( $service, 255 ),
			'event_key'              => '' !== $booking_id ? $booking_id : $reference,
		);
	}

	/**
	 * @param array $payload Payload.
	 * @return array
	 */
	private static function unwrap( array $payload ) {
		if ( isset( $payload['bookingInfo'] ) ) {
			$inner = $payload['bookingInfo'];
			if ( is_string( $inner ) ) {
				$decoded = json_decode( $inner, true );
				if ( is_array( $decoded ) ) {
					return self::unwrap( $decoded );
				}
			}
			if ( is_array( $inner ) ) {
				return self::unwrap( $inner );
			}
		}
		if ( isset( $payload['response']['returnvalue'] ) && is_array( $payload['response']['returnvalue'] ) ) {
			return $payload['response']['returnvalue'];
		}
		return $payload;
	}

	/**
	 * @param array  $payload     Payload.
	 * @param string $field_label Field label.
	 * @return string
	 */
	private static function reference( array $payload, $field_label ) {
		$candidates = array();
		foreach ( array( 'consultation_reference', 'consultationReference' ) as $key ) {
			if ( isset( $payload[ $key ] ) ) {
				$candidates[] = $payload[ $key ];
			}
		}

		$more = self::more_info( $payload );
		$label = trim( (string) $field_label );
		if ( '' !== $label ) {
			$candidates[] = self::more_value( $more, $label );
			$slug         = strtolower( preg_replace( '/[^a-z0-9]+/i', '_', $label ) );
			$slug         = trim( $slug, '_' );
			$candidates[] = self::more_value( $more, $slug );
			if ( isset( $payload[ 'customer_' . $slug ] ) ) {
				$candidates[] = $payload[ 'customer_' . $slug ];
			}
			if ( isset( $payload[ $label ] ) ) {
				$candidates[] = $payload[ $label ];
			}
		}

		foreach ( $candidates as $candidate ) {
			$reference = Zenith_Consultation_Reference::sanitize( is_scalar( $candidate ) ? (string) $candidate : '' );
			if ( '' !== $reference ) {
				return $reference;
			}
		}
		return '';
	}

	/**
	 * @param array $payload Payload.
	 * @return array
	 */
	private static function more_info( array $payload ) {
		if ( isset( $payload['customer_more_info'] ) && is_array( $payload['customer_more_info'] ) ) {
			return $payload['customer_more_info'];
		}
		if ( isset( $payload['customer_more_info'] ) && is_string( $payload['customer_more_info'] ) ) {
			$decoded = json_decode( $payload['customer_more_info'], true );
			return is_array( $decoded ) ? $decoded : array();
		}
		return array();
	}

	/**
	 * @param array  $more  Custom fields.
	 * @param string $label Label.
	 * @return string
	 */
	private static function more_value( array $more, $label ) {
		if ( isset( $more[ $label ] ) && is_scalar( $more[ $label ] ) ) {
			return (string) $more[ $label ];
		}
		foreach ( $more as $key => $value ) {
			if ( is_string( $key ) && 0 === strcasecmp( $key, $label ) && is_scalar( $value ) ) {
				return (string) $value;
			}
		}
		return '';
	}

	/**
	 * @param array $more Custom fields.
	 * @return string
	 */
	private static function company( array $more ) {
		foreach ( array( 'Company', 'company', 'Organisation', 'Organization' ) as $label ) {
			$value = self::more_value( $more, $label );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * @param array $payload Payload.
	 * @return string
	 */
	private static function booking_id( array $payload ) {
		$raw = self::first_string( $payload, array( 'booking_id', 'bookingId' ) );
		$raw = preg_replace( '/[^A-Za-z0-9#\-_:.]+/', '', $raw );
		return Zenith_Consultation_Sanitizer::limit( $raw, 255 );
	}

	/**
	 * @param array $payload Payload.
	 * @param array $keys    Keys.
	 * @return string
	 */
	private static function first_string( array $payload, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ) {
				$value = trim( (string) $payload[ $key ] );
				if ( '' !== $value ) {
					return $value;
				}
			}
		}
		return '';
	}

	/**
	 * Store the appointment wall time without inventing a timezone conversion.
	 *
	 * @param string $raw Raw Zoho datetime.
	 * @return string
	 */
	public static function to_mysql( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$formats = array( 'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'd-M-Y H:i:s', 'd-M-Y H:i', DateTime::ATOM );
		foreach ( $formats as $format ) {
			$date = DateTime::createFromFormat( $format, $raw );
			if ( $date instanceof DateTime ) {
				return $date->format( 'Y-m-d H:i:s' );
			}
		}
		$stamp = strtotime( $raw );
		if ( false === $stamp ) {
			return '';
		}
		return gmdate( 'Y-m-d H:i:s', $stamp );
	}
}
