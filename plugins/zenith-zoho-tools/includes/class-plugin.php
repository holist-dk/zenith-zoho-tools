<?php
/**
 * Shared plugin core: settings, booking, asset helpers.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Tools {

	/**
	 * Singleton.
	 *
	 * @var Zenith_Zoho_Tools|null
	 */
	private static $instance = null;

	/**
	 * Option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'zenith_zoho_tools_settings';

	/**
	 * Legacy calculator option key (migrated on activate).
	 *
	 * @var string
	 */
	const LEGACY_OPTION_KEY = 'zenith_zoho_calculator_settings';

	/**
	 * Calculator tool instance.
	 *
	 * @var Zenith_Zoho_Calculator|null
	 */
	public $calculator = null;

	/**
	 * Health check tool instance.
	 *
	 * @var Zenith_Zoho_Health_Check|null
	 */
	public $health_check = null;

	/**
	 * Integration finder tool instance.
	 *
	 * @var Zenith_Zoho_Integration_Finder|null
	 */
	public $integration_finder = null;

	/**
	 * Automation finder tool instance.
	 *
	 * @var Zenith_Zoho_Automation_Finder|null
	 */
	public $automation_finder = null;

	/**
	 * Zoho Agent MCP planner tool instance.
	 *
	 * @var Zenith_Zoho_Agent_Mcp_Planner|null
	 */
	public $agent_mcp_planner = null;

	/**
	 * Shortcodes detected on current request.
	 *
	 * @var array
	 */
	private $detected_shortcodes = array();

	/**
	 * @return Zenith_Zoho_Tools
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire tools.
	 */
	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_shared_assets' ), 5 );
		add_filter( 'the_posts', array( $this, 'detect_shortcodes_early' ), 10, 2 );

		$this->calculator          = new Zenith_Zoho_Calculator( $this );
		$this->health_check        = new Zenith_Zoho_Health_Check( $this );
		$this->automation_finder   = new Zenith_Zoho_Automation_Finder( $this );
		$this->integration_finder  = new Zenith_Zoho_Integration_Finder( $this );
		$this->agent_mcp_planner   = new Zenith_Zoho_Agent_Mcp_Planner( $this );

		Zenith_Consultation_Installer::maybe_install();
		Zenith_Consultation_REST::init();
		Zenith_Consultation_Admin::init();
		Zenith_Consultation_Retention::init();

		Zenith_Zoho_Tools_REST_API::init( $this );
		Zenith_Zoho_Tools_Admin::init( $this );
	}

	/**
	 * Activation: seed settings; migrate legacy calculator options.
	 */
	public static function activate() {
		Zenith_Consultation_Installer::install();
		Zenith_Consultation_Retention::schedule();

		$existing = get_option( self::OPTION_KEY );
		if ( false !== $existing ) {
			return;
		}

		$defaults = self::default_settings();
		$legacy   = get_option( self::LEGACY_OPTION_KEY );

		if ( is_array( $legacy ) ) {
			if ( ! empty( $legacy['booking_url'] ) ) {
				$defaults['booking_url'] = $legacy['booking_url'];
			}
			if ( isset( $legacy['enabled'] ) ) {
				$defaults['tools']['calculator']['enabled'] = ! empty( $legacy['enabled'] ) ? 1 : 0;
			}
			if ( ! empty( $legacy['plans'] ) && is_array( $legacy['plans'] ) ) {
				$defaults['plans'] = array_merge( $defaults['plans'], $legacy['plans'] );
			}
			if ( ! empty( $legacy['analytics_prefix'] ) ) {
				$defaults['tools']['calculator']['analytics_prefix'] = sanitize_key( $legacy['analytics_prefix'] );
			}
		}

		add_option( self::OPTION_KEY, $defaults );
	}

	/**
	 * Default shared + per-tool settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'booking_url'        => 'https://zenovate-automations.zohobookings.com/#/4202663000002956036',
			'consultancy_plans_url' => 'https://zenithinnovations.net/zoho-consultancy-plans/',
			'plans'              => array(
				'starter'    => array(
					'name'  => 'Starter',
					'price' => 750,
					'hours' => 24,
				),
				'basic'      => array(
					'name'  => 'Basic',
					'price' => 1900,
					'hours' => 40,
				),
				'standard'   => array(
					'name'  => 'Standard',
					'price' => 3200,
					'hours' => 60,
				),
				'premium'    => array(
					'name'  => 'Premium',
					'price' => 4800,
					'hours' => 100,
				),
				'enterprise' => array(
					'name'  => 'Enterprise',
					'price' => null,
					'hours' => null,
				),
			),
			'tools'              => array(
				'calculator'   => array(
					'enabled'          => 1,
					'analytics_prefix' => 'zoho_calculator',
				),
				'health_check' => array(
					'enabled'          => 1,
					'analytics_prefix' => 'zoho_health_check',
				),
				'integration_finder' => array(
					'enabled'          => 1,
					'analytics_prefix' => 'zoho_integration_finder',
				),
				'automation_finder' => array(
					'enabled'          => 1,
					'analytics_prefix' => 'zoho_automation_finder',
					'assumptions'      => array(
						'working_days_per_month'       => 22,
						'weekly_occurrences_per_month' => 4.33,
						'several_times_a_day_count'    => 3,
						'several_times_a_week_count'   => 3,
						'occasionally_per_month'       => 1,
						'monthly_occurrences'          => 1,
						'people_50_plus_max'           => 80,
						'more_than_hour_max_minutes'   => 90,
					),
					'thresholds'       => array(
						'moderate' => 40,
						'high'     => 65,
					),
				),
				'agent_mcp_planner' => array(
					'enabled'          => 1,
					'analytics_prefix' => 'zoho_agent_mcp_planner',
				),
			),
		);
	}

	/**
	 * @return array
	 */
	public function get_settings() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return $this->merge_settings( self::default_settings(), $saved );
	}

	/**
	 * @param array $defaults Defaults.
	 * @param array $saved    Saved.
	 * @return array
	 */
	public function merge_settings( array $defaults, array $saved ) {
		$out = $defaults;
		foreach ( $saved as $key => $value ) {
			if ( is_array( $value ) && isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) ) {
				$out[ $key ] = $this->merge_settings( $defaults[ $key ], $value );
			} else {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * @return array
	 */
	public function get_plans() {
		$settings = $this->get_settings();
		return isset( $settings['plans'] ) && is_array( $settings['plans'] ) ? $settings['plans'] : self::default_settings()['plans'];
	}

	/**
	 * @return string
	 */
	public function get_booking_url() {
		$settings = $this->get_settings();
		$url      = isset( $settings['booking_url'] ) ? esc_url_raw( $settings['booking_url'] ) : '';
		if ( empty( $url ) ) {
			$url = self::default_settings()['booking_url'];
		}
		return $url;
	}

	/**
	 * @return string
	 */
	public function get_consultancy_plans_url() {
		$settings = $this->get_settings();
		$url      = isset( $settings['consultancy_plans_url'] ) ? esc_url_raw( $settings['consultancy_plans_url'] ) : '';
		if ( empty( $url ) ) {
			$url = self::default_settings()['consultancy_plans_url'];
		}
		return $url;
	}

	/**
	 * Whether a named tool is enabled.
	 *
	 * @param string $tool Tool slug (calculator|health_check|automation_finder|integration_finder|agent_mcp_planner).
	 * @return bool
	 */
	public function is_tool_enabled( $tool ) {
		$settings = $this->get_settings();
		return ! empty( $settings['tools'][ $tool ]['enabled'] );
	}

	/**
	 * Analytics event prefix for a tool.
	 *
	 * @param string $tool Tool slug.
	 * @return string
	 */
	public function get_analytics_prefix( $tool ) {
		$settings = $this->get_settings();
		$defaults = array(
			'calculator'         => 'zoho_calculator',
			'health_check'       => 'zoho_health_check',
			'automation_finder'  => 'zoho_automation_finder',
			'integration_finder' => 'zoho_integration_finder',
			'agent_mcp_planner'  => 'zoho_agent_mcp_planner',
		);
		$default  = isset( $defaults[ $tool ] ) ? $defaults[ $tool ] : 'zoho_calculator';
		$prefix   = isset( $settings['tools'][ $tool ]['analytics_prefix'] ) ? $settings['tools'][ $tool ]['analytics_prefix'] : $default;
		return sanitize_key( $prefix );
	}

	/**
	 * Register shared CSS used by both tools.
	 */
	public function register_shared_assets() {
		wp_register_style(
			'zenith-zoho-tools-shared',
			ZENITH_ZOHO_TOOLS_URL . 'assets/css/shared.css',
			array(),
			ZENITH_ZOHO_TOOLS_VERSION
		);

		wp_register_script(
			'zenith-consultation',
			ZENITH_ZOHO_TOOLS_URL . 'assets/js/consultation.js',
			array(),
			ZENITH_ZOHO_TOOLS_VERSION,
			true
		);

		wp_localize_script(
			'zenith-consultation',
			'zenithConsultation',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'zenith/v1/' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Mark a shortcode as present (for asset loading).
	 *
	 * @param string $shortcode Shortcode tag.
	 */
	public function mark_shortcode_present( $shortcode ) {
		$this->detected_shortcodes[ $shortcode ] = true;
	}

	/**
	 * @param string $shortcode Shortcode tag.
	 * @return bool
	 */
	public function is_shortcode_present( $shortcode ) {
		return ! empty( $this->detected_shortcodes[ $shortcode ] );
	}

	/**
	 * Early shortcode detection for both tools (content + Elementor).
	 *
	 * @param array    $posts Posts.
	 * @param WP_Query $query Query.
	 * @return array
	 */
	public function detect_shortcodes_early( $posts, $query ) {
		if ( empty( $posts ) || ! $query->is_main_query() ) {
			return $posts;
		}

		$tags = array( 'zenith_zoho_calculator', 'zenith_zoho_health_check', 'zenith_zoho_automation_finder', 'zenith_zoho_integration_finder', 'zenith_zoho_agent_mcp_planner' );

		foreach ( $posts as $post ) {
			if ( ! is_object( $post ) ) {
				continue;
			}
			$content   = isset( $post->post_content ) ? $post->post_content : '';
			$elementor = isset( $post->ID ) ? get_post_meta( $post->ID, '_elementor_data', true ) : '';
			$haystack  = $content . ( is_string( $elementor ) ? $elementor : '' );

			foreach ( $tags as $tag ) {
				if ( ! empty( $this->detected_shortcodes[ $tag ] ) ) {
					continue;
				}
				if ( ( $content && has_shortcode( $content, $tag ) ) || false !== strpos( $haystack, $tag ) ) {
					$this->detected_shortcodes[ $tag ] = true;
				}
			}
		}

		return $posts;
	}

	/**
	 * Check current singular request for a shortcode.
	 *
	 * @param string $shortcode Shortcode tag.
	 * @return bool
	 */
	public function current_request_has_shortcode( $shortcode ) {
		if ( $this->is_shortcode_present( $shortcode ) ) {
			return true;
		}

		if ( ! is_singular() ) {
			return false;
		}

		$post = get_post();
		if ( ! $post ) {
			return false;
		}

		if ( has_shortcode( $post->post_content, $shortcode ) ) {
			$this->detected_shortcodes[ $shortcode ] = true;
			return true;
		}

		$elementor = get_post_meta( $post->ID, '_elementor_data', true );
		if ( is_string( $elementor ) && false !== strpos( $elementor, $shortcode ) ) {
			$this->detected_shortcodes[ $shortcode ] = true;
			return true;
		}

		return false;
	}
}
