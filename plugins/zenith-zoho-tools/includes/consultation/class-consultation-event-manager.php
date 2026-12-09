<?php
/**
 * Consultation lifecycle events.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Event_Manager {

	/**
	 * @var Zenith_Consultation_Repository
	 */
	private $repository;

	/**
	 * @param object|null $repository Repository.
	 */
	public function __construct( $repository = null ) {
		$this->repository = $repository ? $repository : new Zenith_Consultation_Repository();
	}

	/**
	 * @param int    $consultation_id Consultation id. Zero records an unmatched booking.
	 * @param string $type            Event type.
	 * @param string $event_key       Idempotency key.
	 * @param array  $data            Safe details.
	 * @return array|null
	 */
	public function record( $consultation_id, $type, $event_key, array $data = array() ) {
		$type = Zenith_Consultation_Sanitizer::key( $type );
		if ( '' === $type ) {
			return null;
		}
		return $this->repository->insert_event(
			array(
				'consultation_id' => (int) $consultation_id,
				'event_type'      => $type,
				'event_key'       => Zenith_Consultation_Sanitizer::plain( $event_key, 64 ),
				'event_data'      => $data,
			)
		);
	}

	/**
	 * @param int    $consultation_id Consultation id.
	 * @param string $type            Event type.
	 * @param string $event_key       Idempotency key.
	 * @return bool
	 */
	public function exists( $consultation_id, $type, $event_key ) {
		return $this->repository->has_event(
			(int) $consultation_id,
			Zenith_Consultation_Sanitizer::key( $type ),
			Zenith_Consultation_Sanitizer::plain( $event_key, 64 )
		);
	}
}
