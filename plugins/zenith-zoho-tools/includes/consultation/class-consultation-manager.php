<?php
/**
 * Shared consultation context.
 *
 * Tools call this service. They do not write consultation tables themselves.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Services {

	/**
	 * @var object|null
	 */
	private static $repository = null;

	/**
	 * @var callable|null
	 */
	private static $notifier_factory = null;

	/**
	 * @return object
	 */
	public static function repository() {
		if ( null === self::$repository ) {
			self::$repository = new Zenith_Consultation_Repository();
		}
		return self::$repository;
	}

	/**
	 * @param object $repository Repository.
	 */
	public static function set_repository( $repository ) {
		self::$repository = $repository;
	}

	/**
	 * @return Zenith_Consultation_Notifier
	 */
	public static function notifier() {
		if ( is_callable( self::$notifier_factory ) ) {
			return call_user_func( self::$notifier_factory );
		}
		return new Zenith_Consultation_Notifier();
	}

	/**
	 * @param callable|null $factory Factory.
	 */
	public static function set_notifier_factory( $factory ) {
		self::$notifier_factory = $factory;
	}

	/**
	 * Reset shared services. Used by tests.
	 */
	public static function reset() {
		self::$repository        = null;
		self::$notifier_factory  = null;
	}
}

class Zenith_Consultation_Manager {

	/**
	 * @var array
	 */
	private $record = array();

	/**
	 * @var object|null
	 */
	private $repository;

	/**
	 * @var Zenith_Consultation_Event_Manager|null
	 */
	private $events;

	/**
	 * @var int
	 */
	private $session_id = 0;

	/**
	 * @var array
	 */
	private $failure = array();

	/**
	 * @var string
	 */
	private $booking_url = '';

	/**
	 * @param array       $record     Row.
	 * @param object|null $repository Repository.
	 */
	private function __construct( array $record, $repository ) {
		$this->record     = $record;
		$this->repository = $repository;
		if ( $repository ) {
			$this->events = new Zenith_Consultation_Event_Manager( $repository );
		}
	}

	/**
	 * @param array $args tool_key.
	 * @return Zenith_Consultation_Manager
	 */
	public static function start( array $args ) {
		$tool = Zenith_Consultation_Analyzer::sanitize_tool( isset( $args['tool_key'] ) ? $args['tool_key'] : '' );
		$repo = Zenith_Consultation_Services::repository();
		if ( '' === $tool ) {
			return self::failure_manager( 'invalid_tool', 400 );
		}

		$reference = Zenith_Consultation_Reference::generate(
			function ( $candidate ) use ( $repo ) {
				return $repo->reference_exists( $candidate );
			}
		);
		if ( '' === $reference ) {
			Zenith_Consultation_Logger::log( '', 'consultation_started', false, 'reference_unavailable' );
			return self::failure_manager( 'reference_unavailable', 500 );
		}

		$row = $repo->insert_consultation(
			array(
				'reference' => $reference,
				'tool_key'  => $tool,
				'status'    => Zenith_Consultation_Status::STARTED,
			)
		);
		if ( ! is_array( $row ) ) {
			Zenith_Consultation_Logger::log( $reference, 'consultation_started', false, 'db_insert_failed' );
			return self::failure_manager( 'store_failed', 500 );
		}

		$manager = new self( $row, $repo );
		$manager->open_session( $tool );
		$manager->events->record( (int) $row['id'], 'consultation_started', $reference, array( 'tool' => $tool ) );
		Zenith_Consultation_Logger::log( $reference, 'consultation_started', true, 'ok' );
		self::emit( 'zenith_consultation_started', $reference, $tool );
		return $manager;
	}

	/**
	 * @param string $reference Reference.
	 * @return Zenith_Consultation_Manager|null
	 */
	public static function load( $reference ) {
		$row = Zenith_Consultation_Services::repository()->find_by_reference( $reference );
		if ( ! is_array( $row ) ) {
			return null;
		}
		return new self( $row, Zenith_Consultation_Services::repository() );
	}

	/**
	 * Continue an existing consultation or start one at the completed-result step.
	 *
	 * @param string $reference Existing reference, if the browser still has one.
	 * @param string $tool_key  Tool key.
	 * @return Zenith_Consultation_Manager
	 */
	public static function acquire( $reference, $tool_key ) {
		$loaded = self::load( $reference );
		if ( $loaded && Zenith_Consultation_Status::CANCELLED !== $loaded->status() ) {
			$loaded->open_session( $tool_key );
			return $loaded;
		}
		return self::start( array( 'tool_key' => $tool_key ) );
	}

	/**
	 * @return bool
	 */
	public function failed() {
		return ! empty( $this->failure );
	}

	/**
	 * @return array
	 */
	public function failure() {
		return $this->failure;
	}

	/**
	 * @return string
	 */
	public function reference() {
		return isset( $this->record['reference'] ) ? (string) $this->record['reference'] : '';
	}

	/**
	 * @return string
	 */
	public function status() {
		return isset( $this->record['status'] ) ? (string) $this->record['status'] : '';
	}

	/**
	 * @return array
	 */
	public function record() {
		return $this->record;
	}

	/**
	 * @return string
	 */
	public function booking_response_url() {
		return $this->booking_url;
	}

	/**
	 * @param string $key  Question key.
	 * @param string $text Question text.
	 * @return Zenith_Consultation_Manager
	 */
	public function add_question( $key, $text ) {
		return $this->add_answer(
			array(
				'question_key'  => $key,
				'question_text' => $text,
				'answer'        => '',
			)
		);
	}

	/**
	 * @param array $answer Answer payload.
	 * @return Zenith_Consultation_Manager
	 */
	public function add_answer( array $answer ) {
		if ( $this->failed() || ! $this->repository ) {
			return $this;
		}
		if ( $this->repository->count_interactions( $this->id() ) >= Zenith_Consultation_Sanitizer::STORED_MAX ) {
			return $this->fail( 'too_many_answers', 400 );
		}
		$display = Zenith_Consultation_Sanitizer::multiline( isset( $answer['answer'] ) ? $answer['answer'] : '', Zenith_Consultation_Sanitizer::ANSWER_MAX );
		$this->repository->insert_interaction(
			array(
				'consultation_id' => $this->id(),
				'session_id'      => $this->session_id,
				'question_key'    => Zenith_Consultation_Sanitizer::key( isset( $answer['question_key'] ) ? $answer['question_key'] : 'answer' ),
				'question_text'   => Zenith_Consultation_Sanitizer::plain( isset( $answer['question_text'] ) ? $answer['question_text'] : '', 500 ),
				'answer'          => $display,
				'answer_value'    => Zenith_Consultation_Sanitizer::multiline( isset( $answer['answer_value'] ) ? $answer['answer_value'] : $display, Zenith_Consultation_Sanitizer::ANSWER_MAX ),
			)
		);
		$this->events->record( $this->id(), 'question_answered', (string) $this->session_id . '-' . (string) $this->repository->count_interactions( $this->id() ), array( 'question_key' => Zenith_Consultation_Sanitizer::key( isset( $answer['question_key'] ) ? $answer['question_key'] : '' ) ) );
		return $this;
	}

	/**
	 * @param array $customer Customer fields already known. Booking remains authoritative later.
	 * @return Zenith_Consultation_Manager
	 */
	public function set_customer( array $customer ) {
		if ( $this->failed() || ! $this->repository ) {
			return $this;
		}
		$update = array();
		$map    = array(
			'name'    => 'customer_name',
			'email'   => 'customer_email',
			'company' => 'customer_company',
			'phone'   => 'customer_phone',
		);
		foreach ( $map as $from => $column ) {
			if ( ! isset( $customer[ $from ] ) && ! isset( $customer[ $column ] ) ) {
				continue;
			}
			$raw = isset( $customer[ $from ] ) ? $customer[ $from ] : $customer[ $column ];
			if ( 'customer_email' === $column ) {
				$update[ $column ] = Zenith_Consultation_Sanitizer::email( $raw );
			} elseif ( 'customer_phone' === $column ) {
				$update[ $column ] = Zenith_Consultation_Sanitizer::phone( $raw );
			} else {
				$update[ $column ] = Zenith_Consultation_Sanitizer::plain( $raw, 255 );
			}
		}
		if ( ! empty( $update ) ) {
			$this->record = $this->repository->update_consultation( $this->id(), $update );
		}
		return $this;
	}

	/**
	 * @param array $analysis Analysis interpretation.
	 * @return Zenith_Consultation_Manager
	 */
	public function set_analysis( array $analysis ) {
		return $this->write_session( array( 'analysis_json' => Zenith_Consultation_Sanitizer::redact_deep( $analysis ) ) );
	}

	/**
	 * @param array $result Result interpretation.
	 * @return Zenith_Consultation_Manager
	 */
	public function set_result( array $result ) {
		$result = Zenith_Consultation_Analyzer::public_projection( Zenith_Consultation_Sanitizer::redact_deep( $result ) );
		$this->write_session(
			array(
				'result_json'  => $result,
				'tool_summary' => isset( $result['summary'] ) ? $result['summary'] : '',
			)
		);
		$this->rebuild_rollup();
		return $this;
	}

	/**
	 * @return Zenith_Consultation_Manager
	 */
	public function complete() {
		if ( $this->failed() || ! $this->repository ) {
			return $this;
		}
		$status = $this->status();
		if ( Zenith_Consultation_Status::STARTED === $status || Zenith_Consultation_Status::COMPLETED === $status ) {
			$this->record = $this->repository->update_consultation(
				$this->id(),
				array( 'status' => Zenith_Consultation_Status::COMPLETED )
			);
		}
		$key = 'session-' . (string) $this->session_id;
		if ( ! $this->events->exists( $this->id(), 'consultation_completed', $key ) ) {
			$this->events->record( $this->id(), 'consultation_completed', $key, array( 'tool' => $this->tool_key() ) );
			Zenith_Consultation_Logger::log( $this->reference(), 'consultation_completed', true, 'ok' );
			self::emit( 'zenith_consultation_completed', $this->reference(), $this->tool_key() );
		}
		return $this;
	}

	/**
	 * @return Zenith_Consultation_Manager
	 */
	public function prepare_booking() {
		if ( $this->failed() || ! $this->repository ) {
			return $this;
		}
		if ( ! Zenith_Consultation_Status::can_prepare_booking( $this->status() ) ) {
			return $this->fail( 'consultation_incomplete', 409 );
		}
		if ( Zenith_Consultation_Status::COMPLETED === $this->status() ) {
			$this->record = $this->repository->update_consultation(
				$this->id(),
				array(
					'status'         => Zenith_Consultation_Status::BOOKING_PENDING,
					'booking_status' => Zenith_Consultation_Status::BOOKING_PENDING,
				)
			);
		}
		if ( ! $this->events->exists( $this->id(), 'booking_clicked', 'booking' ) ) {
			$this->events->record( $this->id(), 'booking_clicked', 'booking', array() );
			Zenith_Consultation_Logger::log( $this->reference(), 'booking_clicked', true, 'ok' );
			self::emit( 'zenith_consultation_booking_clicked', $this->reference(), $this->tool_key() );
		}
		$settings = array();
		if ( function_exists( 'zenith_zoho_tools' ) ) {
			$settings_url = zenith_zoho_tools()->get_booking_url();
		} else {
			$settings_url = 'https://zenovate-automations.zohobookings.com/#/4202663000002956036';
		}
		$this->booking_url = Zenith_Booking_Url::with_reference(
			$settings_url,
			$this->reference(),
			Zenith_Consultation_Settings::booking_reference_field()
		);
		return $this;
	}

	/**
	 * @param array $booking Booking fields from Zoho Bookings.
	 * @return Zenith_Consultation_Manager
	 */
	public function attach_booking( array $booking ) {
		if ( $this->failed() || ! $this->repository ) {
			return $this;
		}
		$update = array();
		foreach ( array( 'booking_id', 'booking_reference', 'booking_timezone' ) as $column ) {
			if ( ! empty( $booking[ $column ] ) ) {
				$update[ $column ] = Zenith_Consultation_Sanitizer::plain( $booking[ $column ], 255 );
			}
		}
		if ( ! empty( $booking['appointment_mysql'] ) ) {
			$update['booking_date'] = $booking['appointment_mysql'];
		}
		$people = array(
			'customer_name'    => 'customer_name',
			'customer_email'   => 'customer_email',
			'company'          => 'customer_company',
			'customer_company' => 'customer_company',
			'phone'            => 'customer_phone',
			'customer_phone'   => 'customer_phone',
		);
		foreach ( $people as $from => $column ) {
			if ( empty( $booking[ $from ] ) ) {
				continue;
			}
			if ( 'customer_email' === $column ) {
				$value = Zenith_Consultation_Sanitizer::email( $booking[ $from ] );
			} elseif ( 'customer_phone' === $column ) {
				$value = Zenith_Consultation_Sanitizer::phone( $booking[ $from ] );
			} else {
				$value = Zenith_Consultation_Sanitizer::plain( $booking[ $from ], 255 );
			}
			if ( '' !== $value ) {
				$update[ $column ] = $value;
			}
		}
		if ( ! empty( $update ) ) {
			$this->record = $this->repository->update_consultation( $this->id(), $update );
		}
		$key = isset( $update['booking_id'] ) ? $update['booking_id'] : $this->reference();
		if ( ! $this->events->exists( $this->id(), 'booking_reference_received', $key ) ) {
			$this->events->record( $this->id(), 'booking_reference_received', $key, array( 'booking_id' => $key ) );
		}
		return $this;
	}

	/**
	 * @param array $booking Normalized booking.
	 * @return Zenith_Consultation_Manager
	 */
	public function mark_booked( array $booking ) {
		$this->attach_booking( $booking );
		if ( $this->failed() ) {
			return $this;
		}
		$target = isset( $booking['booking_status'] ) ? $booking['booking_status'] : Zenith_Consultation_Status::BOOKED;
		if ( ! in_array( $target, array( Zenith_Consultation_Status::BOOKED, Zenith_Consultation_Status::CANCELLED, Zenith_Consultation_Status::NO_SHOW, Zenith_Consultation_Status::CONSULTATION_COMPLETED ), true ) ) {
			$target = Zenith_Consultation_Status::BOOKED;
		}
		if ( Zenith_Consultation_Status::TEAM_NOTIFIED === $this->status() && Zenith_Consultation_Status::BOOKED === $target ) {
			$target = Zenith_Consultation_Status::TEAM_NOTIFIED;
		}
		$this->record = $this->repository->update_consultation(
			$this->id(),
			array(
				'status'         => $target,
				'booking_status' => $target,
			)
		);
		$event = 'booking_confirmed';
		if ( Zenith_Consultation_Status::CANCELLED === $target ) {
			$event = 'booking_cancelled';
		} elseif ( Zenith_Consultation_Status::NO_SHOW === $target ) {
			$event = 'booking_no_show';
		}
		$key = ! empty( $booking['booking_id'] ) ? Zenith_Consultation_Sanitizer::plain( $booking['booking_id'], 64 ) : $this->reference();
		if ( ! $this->events->exists( $this->id(), $event, $key ) ) {
			$this->events->record(
				$this->id(),
				$event,
				$key,
				array(
					'booking_id' => $key,
					'service'    => isset( $booking['service'] ) ? Zenith_Consultation_Sanitizer::plain( $booking['service'], 255 ) : '',
				)
			);
		}
		if ( Zenith_Consultation_Status::BOOKED === $target || Zenith_Consultation_Status::TEAM_NOTIFIED === $target ) {
			self::emit( 'zenith_consultation_booked', $this->reference(), $this->tool_key() );
		}
		Zenith_Consultation_Logger::log( $this->reference(), $event, true, 'ok' );
		return $this;
	}

	/**
	 * @return Zenith_Consultation_Manager
	 */
	public function create_connect_record() {
		if ( $this->failed() ) {
			return $this;
		}
		$notifier = Zenith_Consultation_Services::notifier();
		$notifier->send_connect( $this->fresh(), true );
		$this->reload();
		return $this;
	}

	/**
	 * @param bool $force Send again when an admin explicitly retries.
	 * @return Zenith_Consultation_Manager
	 */
	public function send_cliq_notification( $force = false ) {
		if ( $this->failed() ) {
			return $this;
		}
		$notifier = Zenith_Consultation_Services::notifier();
		$notifier->send_cliq( $this->fresh(), (bool) $force );
		$this->reload();
		return $this;
	}

	/**
	 * @param string $notes Notes.
	 * @return Zenith_Consultation_Manager
	 */
	public function save_notes( $notes ) {
		if ( $this->failed() || ! $this->repository ) {
			return $this;
		}
		$this->record = $this->repository->update_consultation(
			$this->id(),
			array(
				'internal_notes' => Zenith_Consultation_Sanitizer::multiline( $notes, Zenith_Consultation_Sanitizer::NOTES_MAX ),
			)
		);
		return $this;
	}

	/**
	 * @param string $tool_key Tool key.
	 */
	private function open_session( $tool_key ) {
		if ( ! $this->repository ) {
			return;
		}
		$tool_key = Zenith_Consultation_Analyzer::sanitize_tool( $tool_key );
		if ( '' === $tool_key ) {
			$this->fail( 'invalid_tool', 400 );
			return;
		}
		$session = $this->repository->insert_session(
			array(
				'consultation_id' => $this->id(),
				'tool_key'        => $tool_key,
			)
		);
		if ( ! is_array( $session ) ) {
			$this->fail( 'store_failed', 500 );
			return;
		}
		$this->session_id = (int) $session['id'];
	}

	/**
	 * @param array $data Session columns.
	 * @return Zenith_Consultation_Manager
	 */
	private function write_session( array $data ) {
		if ( $this->failed() || ! $this->repository || ! $this->session_id ) {
			return $this;
		}
		$this->repository->update_session( $this->session_id, $data );
		return $this;
	}

	/**
	 * Keep every tool session. The parent row stores the combined interpretation.
	 */
	private function rebuild_rollup() {
		$sessions = $this->repository->sessions_for( $this->id() );
		$tools    = array();
		$summary  = array();
		foreach ( $sessions as $session ) {
			$result = isset( $session['result_json'] ) && is_array( $session['result_json'] ) ? $session['result_json'] : array();
			if ( empty( $result ) ) {
				continue;
			}
			$tools[] = Zenith_Consultation_Analyzer::public_projection( $result );
			if ( ! empty( $result['summary'] ) ) {
				$summary[] = $result['summary'];
			}
		}
		$this->record = $this->repository->update_consultation(
			$this->id(),
			array(
				'tool_summary' => Zenith_Consultation_Sanitizer::limit( implode( "\n", $summary ), Zenith_Consultation_Sanitizer::SUMMARY_MAX ),
				'result_json'  => array( 'tools' => $tools ),
				'analysis_json'=> array( 'tools' => $tools ),
			)
		);
	}

	/**
	 * @return array
	 */
	private function fresh() {
		$row = $this->repository->find_by_id( $this->id() );
		return is_array( $row ) ? $row : $this->record;
	}

	/**
	 * Reload after a notifier writes status columns.
	 */
	private function reload() {
		$row = $this->repository->find_by_id( $this->id() );
		if ( is_array( $row ) ) {
			$this->record = $row;
		}
	}

	/**
	 * @return int
	 */
	private function id() {
		return isset( $this->record['id'] ) ? (int) $this->record['id'] : 0;
	}

	/**
	 * @return string
	 */
	private function tool_key() {
		return isset( $this->record['tool_key'] ) ? (string) $this->record['tool_key'] : '';
	}

	/**
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 * @return Zenith_Consultation_Manager
	 */
	private function fail( $code, $status ) {
		$this->failure = array(
			'code'    => $code,
			'status'  => (int) $status,
			'message' => self::message( $code ),
		);
		return $this;
	}

	/**
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 * @return Zenith_Consultation_Manager
	 */
	private static function failure_manager( $code, $status ) {
		$manager = new self( array(), null );
		$manager->fail( $code, $status );
		return $manager;
	}

	/**
	 * @param string $code Code.
	 * @return string
	 */
	public static function message( $code ) {
		$messages = array(
			'invalid_tool'              => 'That tool is not available.',
			'reference_unavailable'     => 'The consultation could not be prepared. Please try again.',
			'store_failed'              => 'The consultation could not be saved. Please try again.',
			'too_many_answers'          => 'This consultation has too many answers.',
			'consultation_incomplete'   => 'Complete the assessment before booking.',
			'not_found'                 => 'That consultation could not be found.',
			'invalid_reference'         => 'That consultation reference is not valid.',
			'unauthorized'              => 'The request could not be verified.',
			'webhook_not_configured'    => 'Booking confirmation is not configured.',
			'malformed'                 => 'The booking confirmation could not be read.',
			'payload_too_large'         => 'That request is too large.',
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : 'The consultation could not be updated.';
	}

	/**
	 * @param string $hook Hook.
	 * @param string $reference Reference.
	 * @param string $tool Tool.
	 */
	private static function emit( $hook, $reference, $tool ) {
		if ( function_exists( 'do_action' ) ) {
			do_action( $hook, $reference, $tool );
		}
	}
}

if ( ! class_exists( 'ConsultationManager' ) ) {
	class_alias( 'Zenith_Consultation_Manager', 'ConsultationManager' );
}
