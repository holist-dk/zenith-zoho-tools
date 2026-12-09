<?php
/**
 * Confirmed Zoho Bookings webhook.
 *
 * A repeated delivery does not create another Connect post or Cliq message.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Booking_Webhook {

	/**
	 * @param string $provided Secret from the request header.
	 * @return array
	 */
	public function authorize( $provided ) {
		$secret = Zenith_Consultation_Settings::webhook_secret();
		if ( '' === $secret ) {
			return array(
				'ok'   => false,
				'http' => 503,
				'code' => 'webhook_not_configured',
			);
		}
		$provided = is_string( $provided ) ? $provided : '';
		if ( strlen( $provided ) > 200 || ! hash_equals( $secret, $provided ) ) {
			return array(
				'ok'   => false,
				'http' => 401,
				'code' => 'unauthorized',
			);
		}
		return array( 'ok' => true );
	}

	/**
	 * @param array $payload JSON body.
	 * @return array
	 */
	public function process( array $payload ) {
		$normal = Zenith_Booking_Correlation::normalize( $payload, Zenith_Consultation_Settings::booking_reference_field() );
		if ( empty( $normal['ok'] ) ) {
			Zenith_Consultation_Logger::log( $this->correlation_id(), 'booking_webhook', false, 'malformed' );
			return array(
				'ok'   => false,
				'http' => 400,
				'code' => 'malformed',
			);
		}

		$reference = $normal['consultation_reference'];
		if ( '' === $reference ) {
			$this->flag( $normal, 'missing_reference' );
			return array(
				'ok'     => true,
				'http'   => 200,
				'status' => 'manual_review',
			);
		}

		$manager = Zenith_Consultation_Manager::load( $reference );
		if ( ! $manager ) {
			$this->flag( $normal, 'unknown_reference' );
			return array(
				'ok'     => true,
				'http'   => 200,
				'status' => 'manual_review',
			);
		}

		$event = $this->event_for_status( $normal['booking_status'] );
		$key   = $normal['event_key'];
		$repo  = Zenith_Consultation_Services::repository();
		if ( '' !== $key && $repo->has_event( (int) $manager->record()['id'], $event, Zenith_Consultation_Sanitizer::plain( $key, 64 ) ) ) {
			return array(
				'ok'     => true,
				'http'   => 200,
				'status' => 'already_processed',
			);
		}

		$lock = 'zzt_wh_' . md5( $reference . '|' . $event . '|' . $key );
		if ( function_exists( 'get_transient' ) && get_transient( $lock ) ) {
			return array(
				'ok'     => true,
				'http'   => 200,
				'status' => 'already_processed',
			);
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $lock, 1, MINUTE_IN_SECONDS );
		}

		$manager->mark_booked( $normal );
		if ( Zenith_Consultation_Status::BOOKED === $normal['booking_status'] ) {
			Zenith_Consultation_Services::notifier()->after_booking( $manager->record() );
		} elseif ( ! empty( $manager->record()['connect_post_id'] ) ) {
			$manager->create_connect_record();
		}

		return array(
			'ok'     => true,
			'http'   => 200,
			'status' => 'accepted',
		);
	}

	/**
	 * Configuration check. Does not create a consultation.
	 *
	 * @return array
	 */
	public function test_configuration() {
		if ( '' === Zenith_Consultation_Settings::webhook_secret() ) {
			return array(
				'ok'      => false,
				'http'    => 0,
				'code'    => 'not_configured',
				'message' => 'Add a webhook token before Zoho Bookings can call this endpoint.',
			);
		}
		$field  = Zenith_Consultation_Settings::booking_reference_field();
		$sample = array(
			'booking_id'          => '#AN-00014',
			'status'              => 'upcoming',
			'customer_name'       => 'Sample',
			'customer_more_info'  => array(
				$field => 'ZN-7K4P92AB',
			),
		);
		if ( ! Zenith_Consultation_Reference::is_valid( 'ZN-7K4P92AB' ) ) {
			$sample['customer_more_info'][ $field ] = 'ZN-7K4P92M2';
		}
		$normal = Zenith_Booking_Correlation::normalize( $sample, $field );
		$matched = ! empty( $normal['ok'] ) && '' !== $normal['consultation_reference'];
		return array(
			'ok'      => $matched,
			'http'    => 200,
			'code'    => $matched ? 'ready' : 'field_unmapped',
			'message' => $matched
				? 'Webhook token is saved. A sample Zoho Bookings payload can be matched to a consultation reference.'
				: 'The consultation reference field could not be read from a sample payload.',
		);
	}

	/**
	 * @param string $status Mapped status.
	 * @return string
	 */
	private function event_for_status( $status ) {
		if ( Zenith_Consultation_Status::CANCELLED === $status ) {
			return 'booking_cancelled';
		}
		if ( Zenith_Consultation_Status::NO_SHOW === $status ) {
			return 'booking_no_show';
		}
		return 'booking_confirmed';
	}

	/**
	 * @param array  $normal Normalized booking.
	 * @param string $reason Reason code.
	 */
	private function flag( array $normal, $reason ) {
		$correlation = $this->correlation_id();
		$events      = new Zenith_Consultation_Event_Manager( Zenith_Consultation_Services::repository() );
		$events->record(
			0,
			'booking_correlation_failed',
			isset( $normal['booking_id'] ) ? $normal['booking_id'] : $correlation,
			array(
				'correlation_id' => $correlation,
				'reason'         => $reason,
				'booking_id'     => isset( $normal['booking_id'] ) ? $normal['booking_id'] : '',
				'customer_name'  => isset( $normal['customer_name'] ) ? $normal['customer_name'] : '',
				'customer_email' => isset( $normal['customer_email'] ) ? $normal['customer_email'] : '',
				'service'        => isset( $normal['service'] ) ? $normal['service'] : '',
			)
		);
		Zenith_Consultation_Logger::log( $correlation, 'booking_correlation_failed', false, $reason );
	}

	/**
	 * @return string
	 */
	private function correlation_id() {
		return bin2hex( random_bytes( 8 ) );
	}
}
