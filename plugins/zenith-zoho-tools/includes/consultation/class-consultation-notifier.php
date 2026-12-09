<?php
/**
 * Booking notification sequence.
 *
 * A Connect or Cliq failure does not undo the booking.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Notifier {

	/**
	 * @var Zenith_Zoho_Connect
	 */
	private $connect;

	/**
	 * @var Zenith_Zoho_Cliq
	 */
	private $cliq;

	/**
	 * @var object
	 */
	private $repository;

	/**
	 * @var Zenith_Consultation_Event_Manager
	 */
	private $events;

	/**
	 * @param object|null $connect Connect client.
	 * @param object|null $cliq Cliq client.
	 * @param object|null $unused Reserved.
	 * @param object|null $repository Repository.
	 * @param object|null $events Event manager.
	 */
	public function __construct( $connect = null, $cliq = null, $unused = null, $repository = null, $events = null ) {
		unset( $unused );
		$this->connect    = $connect ? $connect : new Zenith_Zoho_Connect();
		$this->cliq       = $cliq ? $cliq : new Zenith_Zoho_Cliq();
		$this->repository = $repository ? $repository : Zenith_Consultation_Services::repository();
		$this->events     = $events ? $events : new Zenith_Consultation_Event_Manager( $this->repository );
	}

	/**
	 * @param array $consultation Consultation row.
	 */
	public function after_booking( array $consultation ) {
		$consultation = $this->send_connect( $consultation, false );
		$consultation = $this->send_cliq( $consultation, false );
		$consultation = $this->send_email( $consultation, false );
		$this->mark_team_notified( $consultation );
	}

	/**
	 * @param array $consultation Consultation.
	 * @param bool  $force        Admin retry.
	 * @return array
	 */
	public function send_connect( array $consultation, $force ) {
		$id = isset( $consultation['id'] ) ? (int) $consultation['id'] : 0;
		$reference = isset( $consultation['reference'] ) ? $consultation['reference'] : '';
		if ( ! Zenith_Consultation_Settings::connect_enabled() ) {
			return $consultation;
		}
		$post_id = isset( $consultation['connect_post_id'] ) ? (string) $consultation['connect_post_id'] : '';
		$context = $this->context( $consultation );
		$html    = Zenith_Consultation_Brief::html( $consultation, $context['sessions'], $context['interactions'] );
		$title   = 'New Zoho Consultation | ' . $reference;
		$result  = $this->connect->publish( $title, $html, $post_id );
		$event   = '' !== $post_id ? 'connect_post_updated' : 'connect_post_created';
		if ( $result['ok'] ) {
			$consultation['connect_status']  = 'created';
			$consultation['connect_post_id'] = '' !== $result['post_id'] ? $result['post_id'] : $post_id;
			$consultation['connect_url']     = $result['url'];
			$this->repository->update_consultation(
				$id,
				array(
					'connect_status'  => 'created',
					'connect_post_id' => $consultation['connect_post_id'],
					'connect_url'     => $result['url'],
				)
			);
			$this->events->record( $id, $event, $consultation['connect_post_id'], array( 'code' => $result['code'] ) );
			Zenith_Consultation_Logger::log( $reference, $event, true, 'ok' );
			if ( function_exists( 'do_action' ) ) {
				do_action( 'zenith_consultation_connect_created', $reference, '' );
			}
		} else {
			$this->repository->update_consultation( $id, array( 'connect_status' => 'failed' ) );
			$consultation['connect_status'] = 'failed';
			$this->events->record( $id, 'connect_post_failed', $event, array( 'code' => $result['code'] ) );
			Zenith_Consultation_Logger::log( $reference, 'connect_post_failed', false, $result['code'] );
		}
		unset( $force );
		return $this->repository->find_by_id( $id ) ? $this->repository->find_by_id( $id ) : $consultation;
	}

	/**
	 * @param array $consultation Consultation.
	 * @param bool  $force        Admin retry sends again.
	 * @return array
	 */
	public function send_cliq( array $consultation, $force ) {
		$id        = isset( $consultation['id'] ) ? (int) $consultation['id'] : 0;
		$reference = isset( $consultation['reference'] ) ? $consultation['reference'] : '';
		$key       = ! empty( $consultation['booking_id'] ) ? Zenith_Consultation_Sanitizer::plain( $consultation['booking_id'], 64 ) : $reference;
		if ( ! $force && $this->events->exists( $id, 'cliq_notification_sent', $key ) ) {
			return $consultation;
		}
		if ( ! Zenith_Consultation_Settings::cliq_enabled() ) {
			return $consultation;
		}
		$context = $this->context( $consultation );
		$text    = Zenith_Consultation_Brief::cliq( $consultation, $context['sessions'] );
		$result  = $this->cliq->send( $text );
		if ( $result['ok'] ) {
			$this->repository->update_consultation(
				$id,
				array(
					'cliq_status'     => 'sent',
					'cliq_message_id' => $result['message_id'],
				)
			);
			$this->events->record( $id, 'cliq_notification_sent', $force ? $key . '-retry-' . gmdate( 'YmdHis' ) : $key, array( 'code' => 'sent' ) );
			Zenith_Consultation_Logger::log( $reference, 'cliq_notification_sent', true, 'ok' );
			if ( function_exists( 'do_action' ) ) {
				do_action( 'zenith_consultation_cliq_notified', $reference, '' );
			}
		} else {
			$this->repository->update_consultation( $id, array( 'cliq_status' => 'failed' ) );
			$this->events->record( $id, 'cliq_notification_failed', $key, array( 'code' => $result['code'] ) );
			Zenith_Consultation_Logger::log( $reference, 'cliq_notification_failed', false, $result['code'] );
		}
		$fresh = $this->repository->find_by_id( $id );
		return is_array( $fresh ) ? $fresh : $consultation;
	}

	/**
	 * @param array $consultation Consultation.
	 * @param bool  $force        Admin retry.
	 * @return array
	 */
	public function send_email( array $consultation, $force ) {
		$id        = isset( $consultation['id'] ) ? (int) $consultation['id'] : 0;
		$reference = isset( $consultation['reference'] ) ? $consultation['reference'] : '';
		$key       = ! empty( $consultation['booking_id'] ) ? Zenith_Consultation_Sanitizer::plain( $consultation['booking_id'], 64 ) : $reference;
		if ( ! Zenith_Consultation_Settings::email_enabled() ) {
			return $consultation;
		}
		$recipient = Zenith_Consultation_Settings::email_recipient();
		if ( '' === $recipient ) {
			$this->repository->update_consultation( $id, array( 'email_status' => 'failed' ) );
			Zenith_Consultation_Logger::log( $reference, 'email_notification_failed', false, 'missing_recipient' );
			return $consultation;
		}
		if ( ! $force && $this->events->exists( $id, 'email_notification_sent', $key ) ) {
			return $consultation;
		}
		$context = $this->context( $consultation );
		$body    = Zenith_Consultation_Brief::plain( $consultation, $context['sessions'], $context['interactions'] );
		$subject = 'New Zoho Consultation Booked | ' . $reference;
		$sent    = false;
		if ( function_exists( 'wp_mail' ) ) {
			$sent = (bool) wp_mail( $recipient, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );
		}
		if ( $sent ) {
			$this->repository->update_consultation( $id, array( 'email_status' => 'sent' ) );
			$this->events->record( $id, 'email_notification_sent', $force ? $key . '-retry' : $key, array() );
			Zenith_Consultation_Logger::log( $reference, 'email_notification_sent', true, 'ok' );
		} else {
			$this->repository->update_consultation( $id, array( 'email_status' => 'failed' ) );
			$this->events->record( $id, 'email_notification_failed', $key, array( 'code' => 'mail_failed' ) );
			Zenith_Consultation_Logger::log( $reference, 'email_notification_failed', false, 'mail_failed' );
		}
		$fresh = $this->repository->find_by_id( $id );
		return is_array( $fresh ) ? $fresh : $consultation;
	}

	/**
	 * @param array $consultation Consultation.
	 */
	private function mark_team_notified( array $consultation ) {
		$id = isset( $consultation['id'] ) ? (int) $consultation['id'] : 0;
		$connect = isset( $consultation['connect_status'] ) ? $consultation['connect_status'] : '';
		$cliq    = isset( $consultation['cliq_status'] ) ? $consultation['cliq_status'] : '';
		$email   = isset( $consultation['email_status'] ) ? $consultation['email_status'] : '';
		$ok      = in_array( 'created', array( $connect ), true ) || in_array( 'sent', array( $cliq, $email ), true );
		if ( ! $ok ) {
			return;
		}
		if ( Zenith_Consultation_Status::BOOKED !== ( isset( $consultation['status'] ) ? $consultation['status'] : '' ) ) {
			return;
		}
		$this->repository->update_consultation(
			$id,
			array( 'status' => Zenith_Consultation_Status::TEAM_NOTIFIED )
		);
	}

	/**
	 * @param array $consultation Consultation.
	 * @return array
	 */
	private function context( array $consultation ) {
		$id = isset( $consultation['id'] ) ? (int) $consultation['id'] : 0;
		return array(
			'sessions'     => $this->repository->sessions_for( $id ),
			'interactions' => $this->repository->interactions_for( $id ),
		);
	}
}
