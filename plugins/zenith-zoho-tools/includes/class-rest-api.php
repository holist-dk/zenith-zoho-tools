<?php
/**
 * REST API for the Consultation Calculator, Zoho Health Check, Automation Finder, Integration Finder, and Agent MCP Planner.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Tools_REST_API {

	/**
	 * @var Zenith_Zoho_Tools
	 */
	private static $plugin;

	/**
	 * @param Zenith_Zoho_Tools $plugin Plugin.
	 */
	public static function init( Zenith_Zoho_Tools $plugin ) {
		self::$plugin = $plugin;
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function register_routes() {
		register_rest_route(
			'zenith/v1',
			'/zoho-estimate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_estimate' ),
				'permission_callback' => '__return_true',
				'args'                => self::estimate_args(),
			)
		);

		register_rest_route(
			'zenith/v1',
			'/zoho-health-check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_health_check' ),
				'permission_callback' => '__return_true',
				'args'                => self::health_check_args(),
			)
		);

		register_rest_route(
			'zenith/v1',
			'/zoho-integration-finder',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_integration_finder' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'zenith/v1',
			'/zoho-agent-mcp-planner',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_agent_mcp_planner' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'zenith/v1',
			'/zoho-automation-finder',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_automation_finder' ),
				'permission_callback' => '__return_true',
				'args'                => self::automation_finder_args(),
			)
		);
	}

	/**
	 * @return array
	 */
	private static function estimate_args() {
		return array(
			'requirements'  => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'applications'  => array(
				'type'              => 'array',
				'required'          => false,
				'items'             => array( 'type' => 'string' ),
				'sanitize_callback' => array( __CLASS__, 'sanitize_string_array' ),
			),
			'customization' => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'integration'   => array(
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_integration' ),
			),
			'users'         => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'phase'         => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
		);
	}

	/**
	 * @return array
	 */
	private static function health_check_args() {
		return array(
			'products'          => array(
				'type'              => 'array',
				'required'          => false,
				'items'             => array( 'type' => 'string' ),
				'sanitize_callback' => array( __CLASS__, 'sanitize_string_array' ),
			),
			'duration'          => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'crm_usage'         => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'automation'        => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'data_quality'      => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'integrations'      => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'reporting'         => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'adoption'          => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'challenge'         => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'challenge_details' => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'phase'             => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
		);
	}

	/**
	 * @param mixed $value Raw.
	 * @return array
	 */
	public static function sanitize_string_array( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'sanitize_key', $value ) ) );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string|bool|null
	 */
	public static function sanitize_integration( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}
		if ( is_bool( $value ) ) {
			return $value;
		}
		$value = sanitize_key( (string) $value );
		if ( in_array( $value, array( 'yes', 'true', '1' ), true ) ) {
			return true;
		}
		if ( in_array( $value, array( 'no', 'false', '0' ), true ) ) {
			return false;
		}
		if ( 'not_sure' === $value ) {
			return 'not_sure';
		}
		return null;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_estimate( WP_REST_Request $request ) {
		if ( ! self::$plugin->is_tool_enabled( 'calculator' ) ) {
			return new WP_Error( 'zenith_calculator_disabled', __( 'The calculator is currently disabled.', 'zenith-zoho-tools' ), array( 'status' => 503 ) );
		}

		$requirements = trim( (string) $request->get_param( 'requirements' ) );
		if ( strlen( $requirements ) < 8 ) {
			return new WP_Error( 'zenith_invalid_requirements', __( 'Please provide a short description of your requirements.', 'zenith-zoho-tools' ), array( 'status' => 400 ) );
		}
		if ( strlen( $requirements ) > 5000 ) {
			return new WP_Error( 'zenith_requirements_too_long', __( 'Requirements text is too long.', 'zenith-zoho-tools' ), array( 'status' => 400 ) );
		}

		$input = array(
			'requirements'  => $requirements,
			'applications'  => $request->get_param( 'applications' ),
			'customization' => $request->get_param( 'customization' ),
			'integration'   => $request->get_param( 'integration' ),
			'users'         => $request->get_param( 'users' ),
			'phase'         => $request->get_param( 'phase' ),
		);

		$result = self::$plugin->calculator->estimate( $input );
		$result = self::with_consultation( 'zoho_consultation_calculator', $input, $result, $request );
		return rest_ensure_response( $result );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_health_check( WP_REST_Request $request ) {
		if ( ! self::$plugin->is_tool_enabled( 'health_check' ) ) {
			return new WP_Error( 'zenith_health_check_disabled', __( 'The Health Check is currently disabled.', 'zenith-zoho-tools' ), array( 'status' => 503 ) );
		}

		$phase = $request->get_param( 'phase' );
		$input = array(
			'products'          => $request->get_param( 'products' ),
			'duration'          => $request->get_param( 'duration' ),
			'crm_usage'         => $request->get_param( 'crm_usage' ),
			'automation'        => $request->get_param( 'automation' ),
			'data_quality'      => $request->get_param( 'data_quality' ),
			'integrations'      => $request->get_param( 'integrations' ),
			'reporting'         => $request->get_param( 'reporting' ),
			'adoption'          => $request->get_param( 'adoption' ),
			'challenge'         => $request->get_param( 'challenge' ),
			'challenge_details' => $request->get_param( 'challenge_details' ),
			'phase'             => $phase,
		);

		if ( 'questions' === $phase ) {
			return rest_ensure_response( self::$plugin->health_check->assess( $input ) );
		}

		$details = isset( $input['challenge_details'] ) ? (string) $input['challenge_details'] : '';
		if ( strlen( $details ) > 2000 ) {
			return new WP_Error( 'zenith_details_too_long', __( 'Additional details are too long.', 'zenith-zoho-tools' ), array( 'status' => 400 ) );
		}

		// Require core answers for a full assessment.
		$required = array( 'products', 'duration', 'automation', 'data_quality', 'integrations', 'reporting', 'adoption', 'challenge' );
		foreach ( $required as $key ) {
			if ( empty( $input[ $key ] ) && '0' !== (string) $input[ $key ] ) {
				return new WP_Error( 'zenith_incomplete_health_check', __( 'Please complete all Health Check questions.', 'zenith-zoho-tools' ), array( 'status' => 400 ) );
			}
		}

		$result = self::$plugin->health_check->assess( $input );
		$result = self::with_consultation( 'zoho_health_check', $input, $result, $request );
		return rest_ensure_response( $result );
	}

	/**
	 * Automation finder argument schema.
	 *
	 * @return array
	 */
	private static function automation_finder_args() {
		return array(
			'description'         => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'products'            => array(
				'type'              => 'array',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_string_array' ),
			),
			'frequency'           => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_frequency' ),
			),
			'people'              => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_people' ),
			),
			'time_per_occurrence' => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_time' ),
			),
			'existing_automation' => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_existing' ),
			),
			'phase'               => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'process_focus'       => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_focus' ),
			),
			'clarifications'      => array(
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_clarifications' ),
			),
			'accounting_system'   => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_accounting' ),
			),
			'assignment_method'   => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_assignment' ),
			),
			'sync_systems'        => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_automation_sync' ),
			),
		);
	}

	/**
	 * @param mixed  $value Raw.
	 * @param string $list  Analyzer whitelist.
	 * @return string
	 */
	private static function whitelist_automation_value( $value, $list ) {
		$allowed = Zenith_Rule_Based_Automation_Analyzer::allowed_values();
		if ( ! isset( $allowed[ $list ] ) ) {
			return '';
		}
		$value = trim( wp_strip_all_tags( (string) $value ) );
		return in_array( $value, $allowed[ $list ], true ) ? $value : '';
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_frequency( $value ) {
		return self::whitelist_automation_value( $value, 'frequency' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_people( $value ) {
		return self::whitelist_automation_value( $value, 'people' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_time( $value ) {
		return self::whitelist_automation_value( $value, 'time_per_occurrence' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_existing( $value ) {
		return self::whitelist_automation_value( $value, 'existing_automation' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_focus( $value ) {
		return self::whitelist_automation_value( $value, 'process_focus' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_accounting( $value ) {
		return self::whitelist_automation_value( $value, 'accounting_system' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_assignment( $value ) {
		return self::whitelist_automation_value( $value, 'assignment_method' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_automation_sync( $value ) {
		return self::whitelist_automation_value( $value, 'sync_systems' );
	}

	/**
	 * @param mixed $value Raw.
	 * @return array
	 */
	public static function sanitize_automation_clarifications( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$clean = array();
		foreach ( array( 'accounting_system', 'assignment_method', 'sync_systems' ) as $key ) {
			if ( ! isset( $value[ $key ] ) ) {
				continue;
			}
			$item = self::whitelist_automation_value( $value[ $key ], $key );
			if ( '' !== $item ) {
				$clean[ $key ] = $item;
			}
		}
		return $clean;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_automation_finder( WP_REST_Request $request ) {
		$limited = self::automation_finder_rate_limit();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		if ( ! self::$plugin->is_tool_enabled( 'automation_finder' ) ) {
			return new WP_Error( 'zenith_automation_finder_disabled', __( 'The Automation Finder is currently disabled.', 'zenith-zoho-tools' ), array( 'status' => 503 ) );
		}

		$description = trim( (string) $request->get_param( 'description' ) );
		if ( strlen( $description ) < 8 ) {
			return new WP_Error( 'zenith_invalid_description', __( 'Describe one repetitive task, process, or workflow.', 'zenith-zoho-tools' ), array( 'status' => 400 ) );
		}
		if ( strlen( $description ) > 5000 ) {
			return new WP_Error( 'zenith_description_too_long', __( 'That description is too long. Please focus on one process.', 'zenith-zoho-tools' ), array( 'status' => 400 ) );
		}

		$products = $request->get_param( 'products' );
		$products = is_array( $products ) ? $products : array();
		$allowed  = Zenith_Rule_Based_Automation_Analyzer::allowed_values();
		$products = array_values(
			array_filter(
				$products,
				function ( $product ) use ( $allowed ) {
					return in_array( $product, $allowed['products'], true );
				}
			)
		);

		$clarifications = $request->get_param( 'clarifications' );
		if ( ! is_array( $clarifications ) ) {
			$clarifications = array();
		}
		foreach ( array( 'accounting_system', 'assignment_method', 'sync_systems' ) as $key ) {
			$direct = $request->get_param( $key );
			if ( is_string( $direct ) && '' !== $direct ) {
				$clarifications[ $key ] = $direct;
			}
		}

		$input = array(
			'description'         => $description,
			'products'            => $products,
			'frequency'           => $request->get_param( 'frequency' ),
			'people'              => $request->get_param( 'people' ),
			'time_per_occurrence' => $request->get_param( 'time_per_occurrence' ),
			'existing_automation' => $request->get_param( 'existing_automation' ),
			'phase'               => $request->get_param( 'phase' ),
			'process_focus'       => $request->get_param( 'process_focus' ),
			'clarifications'      => $clarifications,
		);

		foreach ( array( 'accounting_system', 'assignment_method', 'sync_systems' ) as $key ) {
			if ( ! empty( $clarifications[ $key ] ) ) {
				$input[ $key ] = $clarifications[ $key ];
			}
		}

		$result = self::$plugin->automation_finder->analyze( $input );
		$result = self::with_consultation( 'zoho_automation_finder', $input, $result, $request );
		return rest_ensure_response( $result );
	}

	/**
	 * Public integration assessment. Does not create or update WordPress data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_integration_finder( WP_REST_Request $request ) {
		$limited = Zenith_Zoho_Tools_Rate_Limiter::check(
			'zoho_integration_finder',
			Zenith_Integration_Finder_Config::rate_limit(),
			Zenith_Integration_Finder_Config::rate_window()
		);
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		if ( ! self::$plugin->is_tool_enabled( 'integration_finder' ) ) {
			return new WP_Error( 'zenith_integration_finder_disabled', __( 'The Integration Finder is currently disabled.', 'zenith-zoho-tools' ), array( 'status' => 503 ) );
		}

		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( $length > Zenith_Integration_Finder_Config::payload_max_bytes() ) {
			return new WP_Error( 'zenith_payload_too_large', __( 'That request is too large.', 'zenith-zoho-tools' ), array( 'status' => 413 ) );
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array(
				'description' => $request->get_param( 'description' ),
				'answers'     => $request->get_param( 'answers' ),
				'phase'       => $request->get_param( 'phase' ),
			);
		}
		$reference = self::consultation_reference( $request, $body );
		unset( $body['consultation_reference'] );

		$result = self::$plugin->integration_finder->assess( $body );
		if ( empty( $result['success'] ) ) {
			$message = isset( $result['error'] ) ? $result['error'] : __( 'The assessment could not be completed.', 'zenith-zoho-tools' );
			return new WP_Error( 'zenith_invalid_integration_finder', $message, array( 'status' => 400 ) );
		}

		$result = self::with_consultation( 'zoho_integration_finder', $body, $result, $reference );
		return rest_ensure_response( $result );
	}

	/**
	 * Public MCP setup plan. Does not connect to MCP servers. Completed plans are stored as consultations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_agent_mcp_planner( WP_REST_Request $request ) {
		$limited = Zenith_Zoho_Tools_Rate_Limiter::check(
			'zoho_agent_mcp_planner',
			Zenith_Agent_Mcp_Config::rate_limit(),
			Zenith_Agent_Mcp_Config::rate_window()
		);
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		if ( ! self::$plugin->is_tool_enabled( 'agent_mcp_planner' ) ) {
			return new WP_Error( 'zenith_agent_mcp_planner_disabled', __( 'The MCP Setup Planner is currently disabled.', 'zenith-zoho-tools' ), array( 'status' => 503 ) );
		}

		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( $length > Zenith_Agent_Mcp_Config::payload_max_bytes() ) {
			return new WP_Error( 'zenith_payload_too_large', __( 'That request is too large.', 'zenith-zoho-tools' ), array( 'status' => 413 ) );
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array(
				'description' => $request->get_param( 'description' ),
				'answers'     => $request->get_param( 'answers' ),
				'phase'       => $request->get_param( 'phase' ),
			);
		}
		$reference = self::consultation_reference( $request, $body );
		unset( $body['consultation_reference'] );

		$result = self::$plugin->agent_mcp_planner->plan( $body );
		if ( empty( $result['success'] ) ) {
			$message = isset( $result['error'] ) ? $result['error'] : __( 'The MCP setup plan could not be completed.', 'zenith-zoho-tools' );
			return new WP_Error( 'zenith_invalid_agent_mcp_planner', $message, array( 'status' => 400 ) );
		}

		$result = self::with_consultation( 'zoho_agent_mcp_planner', $body, $result, $reference );
		return rest_ensure_response( $result );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @param array|null      $body    Parsed body.
	 * @return string
	 */
	private static function consultation_reference( WP_REST_Request $request, $body = null ) {
		$reference = $request->get_param( 'consultation_reference' );
		if ( ( ! is_string( $reference ) || '' === $reference ) && is_array( $body ) && isset( $body['consultation_reference'] ) ) {
			$reference = $body['consultation_reference'];
		}
		if ( ! class_exists( 'Zenith_Consultation_Reference' ) ) {
			return '';
		}
		return Zenith_Consultation_Reference::sanitize( $reference );
	}

	/**
	 * Store a completed assessment. Failures stay out of the customer response.
	 *
	 * @param string          $tool_key Tool key.
	 * @param array           $input    Tool input.
	 * @param array           $result   Analyzer result.
	 * @param WP_REST_Request|string $reference Request or reference.
	 * @return array
	 */
	private static function with_consultation( $tool_key, array $input, array $result, $reference ) {
		if ( ! class_exists( 'Zenith_Consultation_Capture' ) ) {
			return $result;
		}
		if ( $reference instanceof WP_REST_Request ) {
			$reference = self::consultation_reference( $reference );
		}
		return Zenith_Consultation_Capture::attach( $tool_key, $input, $result, (string) $reference );
	}

	/**
	 * Simple per-IP limit. Descriptions are not stored.
	 *
	 * @return true|WP_Error
	 */
	private static function automation_finder_rate_limit() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '0';
		$key = 'zenith_af_rl_' . md5( $ip );
		$hits = get_transient( $key );

		if ( false === $hits ) {
			set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );
			return true;
		}

		$hits = (int) $hits;
		if ( $hits >= 30 ) {
			return new WP_Error(
				'zenith_automation_finder_rate_limited',
				__( 'Too many assessment requests. Please wait a few minutes and try again.', 'zenith-zoho-tools' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}
}
