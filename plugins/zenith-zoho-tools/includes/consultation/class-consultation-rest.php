<?php
/**
 * Consultation REST routes.
 *
 * Public responses omit internal ids, notes, credentials, and integration records.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_REST {

	/**
	 * Register routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register public and admin routes.
	 */
	public static function register_routes() {
		$public = array(
			array( '/consultation/start', 'POST', 'start' ),
			array( '/consultation/(?P<reference>[A-Za-z0-9\-]+)/answer', 'POST', 'answer' ),
			array( '/consultation/(?P<reference>[A-Za-z0-9\-]+)/complete', 'POST', 'complete' ),
			array( '/consultation/(?P<reference>[A-Za-z0-9\-]+)/identify', 'POST', 'identify' ),
			array( '/consultation/(?P<reference>[A-Za-z0-9\-]+)/prepare-booking', 'POST', 'prepare_booking' ),
			array( '/booking/webhook', 'POST', 'webhook' ),
			array( '/consultation/(?P<reference>[A-Za-z0-9\-]+)', 'GET', 'show' ),
		);
		foreach ( $public as $route ) {
			register_rest_route(
				'zenith/v1',
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( __CLASS__, $route[2] ),
					'permission_callback' => '__return_true',
				)
			);
		}

		$admin = array(
			array( '/admin/consultations', 'GET', 'admin_list' ),
			array( '/admin/consultations/(?P<reference>[A-Za-z0-9\-]+)', 'GET', 'admin_show' ),
			array( '/admin/consultations/(?P<reference>[A-Za-z0-9\-]+)/notes', 'POST', 'admin_notes' ),
			array( '/admin/consultations/(?P<reference>[A-Za-z0-9\-]+)/retry-connect', 'POST', 'retry_connect' ),
			array( '/admin/consultations/(?P<reference>[A-Za-z0-9\-]+)/retry-cliq', 'POST', 'retry_cliq' ),
			array( '/admin/consultations/(?P<reference>[A-Za-z0-9\-]+)/retry-email', 'POST', 'retry_email' ),
		);
		foreach ( $admin as $route ) {
			register_rest_route(
				'zenith/v1',
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( __CLASS__, $route[2] ),
					'permission_callback' => array( __CLASS__, 'admin_permission' ),
				)
			);
		}
	}

	/**
	 * @return bool
	 */
	public static function admin_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start( WP_REST_Request $request ) {
		$limited = self::limit( 'consultation_start', 10 );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$body    = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$manager = Zenith_Consultation_Manager::start(
			array(
				'tool_key' => isset( $body['tool_key'] ) ? $body['tool_key'] : '',
			)
		);
		if ( $manager->failed() ) {
			return self::error_from( $manager );
		}
		return rest_ensure_response(
			array(
				'consultation_reference' => $manager->reference(),
				'status'                 => Zenith_Consultation_Status::public_status( $manager->status() ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function answer( WP_REST_Request $request ) {
		$limited = self::limit( 'consultation_answer', 60 );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$manager = self::load_reference( $request );
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		$body = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$answers = isset( $body['answers'] ) && is_array( $body['answers'] ) ? $body['answers'] : array( $body );
		if ( count( $answers ) > Zenith_Consultation_Sanitizer::QUESTIONS_MAX ) {
			return new WP_Error( 'zenith_too_many_answers', Zenith_Consultation_Manager::message( 'too_many_answers' ), array( 'status' => 400 ) );
		}
		foreach ( $answers as $answer ) {
			if ( ! is_array( $answer ) ) {
				return new WP_Error( 'zenith_malformed_json', 'The answers could not be read.', array( 'status' => 400 ) );
			}
			$text = isset( $answer['answer'] ) ? (string) $answer['answer'] : '';
			if ( strlen( $text ) > Zenith_Consultation_Sanitizer::ANSWER_MAX ) {
				return new WP_Error( 'zenith_answer_too_long', 'That answer is too long.', array( 'status' => 400 ) );
			}
			$manager->add_answer( $answer );
		}
		if ( $manager->failed() ) {
			return self::error_from( $manager );
		}
		return rest_ensure_response(
			array(
				'consultation_reference' => $manager->reference(),
				'status'                 => Zenith_Consultation_Status::public_status( $manager->status() ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function complete( WP_REST_Request $request ) {
		$limited = self::limit( 'consultation_complete', 20 );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$body = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$tool = isset( $body['tool_key'] ) ? $body['tool_key'] : '';
		$input = isset( $body['input'] ) && is_array( $body['input'] ) ? $body['input'] : array();
		$result = isset( $body['result'] ) && is_array( $body['result'] ) ? $body['result'] : $body;
		$reference = Zenith_Consultation_Reference::sanitize( $request['reference'] );
		$attached  = Zenith_Consultation_Capture::attach( $tool, $input, $result, $reference );
		if ( empty( $attached['consultation']['reference'] ) ) {
			return new WP_Error( 'zenith_consultation_incomplete', Zenith_Consultation_Manager::message( 'consultation_incomplete' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'consultation_reference' => $attached['consultation']['reference'],
				'status'                 => $attached['consultation']['status'],
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function identify( WP_REST_Request $request ) {
		$limited = self::limit( 'consultation_identify', 20 );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$manager = self::load_reference( $request );
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		$body = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$manager->set_customer( $body );
		return rest_ensure_response(
			array(
				'consultation_reference' => $manager->reference(),
				'status'                 => Zenith_Consultation_Status::public_status( $manager->status() ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function prepare_booking( WP_REST_Request $request ) {
		$limited = self::limit( 'consultation_prepare_booking', 20 );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$manager = self::load_reference( $request );
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		$manager->prepare_booking();
		if ( $manager->failed() ) {
			return self::error_from( $manager );
		}
		return rest_ensure_response(
			array(
				'reference'      => $manager->reference(),
				'booking_status' => Zenith_Consultation_Status::public_status( $manager->status() ),
				'booking_url'    => $manager->booking_response_url(),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function webhook( WP_REST_Request $request ) {
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( $length > Zenith_Consultation_Sanitizer::PAYLOAD_MAX ) {
			return new WP_Error( 'zenith_payload_too_large', Zenith_Consultation_Manager::message( 'payload_too_large' ), array( 'status' => 413 ) );
		}
		$webhook = new Zenith_Booking_Webhook();
		$auth    = $webhook->authorize( self::webhook_secret( $request ) );
		if ( empty( $auth['ok'] ) ) {
			$limited = self::limit( 'booking_webhook_auth', 30 );
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}
			return new WP_Error( 'zenith_' . $auth['code'], Zenith_Consultation_Manager::message( $auth['code'] ), array( 'status' => (int) $auth['http'] ) );
		}
		$body = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$result = $webhook->process( $body );
		if ( empty( $result['ok'] ) ) {
			return new WP_Error( 'zenith_' . $result['code'], Zenith_Consultation_Manager::message( $result['code'] ), array( 'status' => (int) $result['http'] ) );
		}
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'status' => $result['status'],
			),
			200
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function show( WP_REST_Request $request ) {
		$limited = self::limit( 'consultation_show', 60 );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$manager = self::load_reference( $request );
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		$record   = $manager->record();
		$sessions = Zenith_Consultation_Services::repository()->sessions_for( (int) $record['id'] );
		$tools    = array();
		foreach ( $sessions as $session ) {
			if ( ! empty( $session['result_json'] ) && is_array( $session['result_json'] ) ) {
				$tools[] = Zenith_Consultation_Analyzer::public_projection( $session['result_json'] );
			}
		}
		$recommendations = array();
		foreach ( $tools as $tool ) {
			if ( ! empty( $tool['recommendations'] ) && is_array( $tool['recommendations'] ) ) {
				$recommendations = array_merge( $recommendations, $tool['recommendations'] );
			}
		}
		$booking = '';
		if ( function_exists( 'zenith_zoho_tools' ) ) {
			$booking = Zenith_Booking_Url::with_reference(
				zenith_zoho_tools()->get_booking_url(),
				$manager->reference(),
				Zenith_Consultation_Settings::booking_reference_field()
			);
		}
		return rest_ensure_response(
			array(
				'consultation_reference' => $manager->reference(),
				'status'                 => Zenith_Consultation_Status::public_status( $manager->status() ),
				'result'                 => array( 'tools' => $tools ),
				'recommendations'        => array_values( array_unique( $recommendations ) ),
				'booking_destination'    => $booking,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function admin_list( WP_REST_Request $request ) {
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$limit  = 20;
		$result = Zenith_Consultation_Services::repository()->search(
			array(
				'tool'           => $request->get_param( 'tool' ),
				'status'         => $request->get_param( 'status' ),
				'booking_status' => $request->get_param( 'booking_status' ),
				'date_from'      => $request->get_param( 'date_from' ),
				'date_to'        => $request->get_param( 'date_to' ),
				'search'         => $request->get_param( 'search' ),
				'limit'          => $limit,
				'offset'         => ( $page - 1 ) * $limit,
			)
		);
		$items = array();
		foreach ( $result['items'] as $item ) {
			$items[] = self::admin_summary( $item );
		}
		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => $result['total'],
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function admin_show( WP_REST_Request $request ) {
		$manager = self::load_reference( $request );
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		return rest_ensure_response( self::admin_detail( $manager->record() ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function admin_notes( WP_REST_Request $request ) {
		$manager = self::load_reference( $request );
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		$body = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$manager->save_notes( isset( $body['notes'] ) ? $body['notes'] : '' );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function retry_connect( WP_REST_Request $request ) {
		return self::retry( $request, 'connect' );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function retry_cliq( WP_REST_Request $request ) {
		return self::retry( $request, 'cliq' );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function retry_email( WP_REST_Request $request ) {
		return self::retry( $request, 'email' );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @param string          $channel Channel.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function retry( WP_REST_Request $request, $channel ) {
		$manager = self::load_reference( $request );
		if ( is_wp_error( $manager ) ) {
			return $manager;
		}
		$notifier = new Zenith_Consultation_Notifier();
		$record   = $manager->record();
		if ( 'connect' === $channel ) {
			$notifier->send_connect( $record, true );
		} elseif ( 'cliq' === $channel ) {
			$notifier->send_cliq( $record, true );
		} else {
			$notifier->send_email( $record, true );
		}
		$fresh = Zenith_Consultation_Manager::load( $manager->reference() );
		return rest_ensure_response( self::admin_detail( $fresh->record() ) );
	}

	/**
	 * @param array $record Consultation.
	 * @return array
	 */
	public static function admin_summary( array $record ) {
		$sessions = Zenith_Consultation_Services::repository()->sessions_for( (int) $record['id'] );
		$tools    = array();
		foreach ( $sessions as $session ) {
			$tools[] = Zenith_Consultation_Analyzer::label( $session['tool_key'] );
		}
		if ( empty( $tools ) && ! empty( $record['tool_key'] ) ) {
			$tools[] = Zenith_Consultation_Analyzer::label( $record['tool_key'] );
		}
		return array(
			'reference'      => $record['reference'],
			'customer'       => isset( $record['customer_name'] ) ? $record['customer_name'] : '',
			'company'        => isset( $record['customer_company'] ) ? $record['customer_company'] : '',
			'tool'           => implode( ', ', array_unique( $tools ) ),
			'status'         => $record['status'],
			'booking_status' => isset( $record['booking_status'] ) ? $record['booking_status'] : '',
			'appointment'    => isset( $record['booking_date'] ) ? $record['booking_date'] : '',
			'created_at'     => $record['created_at'],
		);
	}

	/**
	 * @param array $record Consultation.
	 * @return array
	 */
	public static function admin_detail( array $record ) {
		$repo = Zenith_Consultation_Services::repository();
		$id   = (int) $record['id'];
		$sessions = $repo->sessions_for( $id );
		$safe_sessions = array();
		foreach ( $sessions as $session ) {
			$safe_sessions[] = array(
				'tool_key'     => $session['tool_key'],
				'label'        => Zenith_Consultation_Analyzer::label( $session['tool_key'] ),
				'tool_summary' => $session['tool_summary'],
				'result'       => isset( $session['result_json'] ) ? Zenith_Consultation_Analyzer::public_projection( $session['result_json'] ) : array(),
				'created_at'   => $session['created_at'],
			);
		}
		unset( $record['id'], $record['analysis_json'] );
		$record['sessions']     = $safe_sessions;
		$record['interactions'] = $repo->interactions_for( $id );
		$record['events']       = $repo->events_for( $id );
		$record['brief_html']   = Zenith_Consultation_Brief::html( $record, $sessions, $record['interactions'] );
		return $record;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return Zenith_Consultation_Manager|WP_Error
	 */
	private static function load_reference( WP_REST_Request $request ) {
		$reference = Zenith_Consultation_Reference::sanitize( $request['reference'] );
		if ( '' === $reference ) {
			return new WP_Error( 'zenith_invalid_reference', Zenith_Consultation_Manager::message( 'invalid_reference' ), array( 'status' => 404 ) );
		}
		$manager = Zenith_Consultation_Manager::load( $reference );
		if ( ! $manager ) {
			return new WP_Error( 'zenith_not_found', Zenith_Consultation_Manager::message( 'not_found' ), array( 'status' => 404 ) );
		}
		return $manager;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	private static function body( WP_REST_Request $request ) {
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( $length > Zenith_Consultation_Sanitizer::PAYLOAD_MAX ) {
			return new WP_Error( 'zenith_payload_too_large', Zenith_Consultation_Manager::message( 'payload_too_large' ), array( 'status' => 413 ) );
		}
		$raw = $request->get_body();
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			json_decode( $raw, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				return new WP_Error( 'zenith_malformed_json', 'The request could not be read.', array( 'status' => 400 ) );
			}
		}
		$body = $request->get_json_params();
		return is_array( $body ) ? $body : array();
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private static function webhook_secret( WP_REST_Request $request ) {
		$header = $request->get_header( 'x-zenith-booking-token' );
		if ( is_string( $header ) && '' !== $header ) {
			return $header;
		}
		$auth = $request->get_header( 'authorization' );
		if ( is_string( $auth ) && 0 === stripos( $auth, 'bearer ' ) ) {
			return trim( substr( $auth, 7 ) );
		}
		return '';
	}

	/**
	 * @param string $bucket Bucket.
	 * @param int    $limit  Limit.
	 * @return true|WP_Error
	 */
	private static function limit( $bucket, $limit ) {
		return Zenith_Zoho_Tools_Rate_Limiter::check( 'consultation_' . $bucket, $limit, 600 );
	}

	/**
	 * @param Zenith_Consultation_Manager $manager Manager.
	 * @return WP_Error
	 */
	private static function error_from( Zenith_Consultation_Manager $manager ) {
		$failure = $manager->failure();
		$code    = isset( $failure['code'] ) ? $failure['code'] : 'store_failed';
		$status  = isset( $failure['status'] ) ? (int) $failure['status'] : 400;
		return new WP_Error( 'zenith_' . $code, Zenith_Consultation_Manager::message( $code ), array( 'status' => $status ) );
	}
}
