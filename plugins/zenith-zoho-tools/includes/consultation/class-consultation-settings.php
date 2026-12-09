<?php
/**
 * Consultation integration settings.
 *
 * Secrets live in a separate option and are never returned to the browser.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Settings {

	const OPTION_KEY = 'zenith_zoho_consultation_settings';
	const SECRET_KEY = 'zenith_zoho_consultation_secrets';

	/**
	 * Test override. Production leaves this null.
	 *
	 * @var array|null
	 */
	private static $overrides = null;

	/**
	 * @return array
	 */
	public static function defaults() {
		return array(
			'retention_months'        => 24,
			'booking_reference_field' => 'Consultation Reference',
			'email_enabled'           => 0,
			'email_recipient'         => '',
			'connect_enabled'         => 0,
			'connect_base_url'        => 'https://connect.zoho.com',
			'connect_scope_id'        => '',
			'connect_partition_id'    => '',
			'connect_post_url_prefix' => '',
			'fallback_endpoint'       => '',
			'cliq_enabled'            => 0,
			'cliq_channel'            => '',
		);
	}

	/**
	 * @param array $settings Settings.
	 * @param array $secrets  Secrets.
	 */
	public static function use_overrides( array $settings, array $secrets = array() ) {
		self::$overrides = array(
			'settings' => array_merge( self::defaults(), $settings ),
			'secrets'  => $secrets,
		);
	}

	/**
	 * Clear test overrides.
	 */
	public static function clear_overrides() {
		self::$overrides = null;
	}

	/**
	 * Values that may be localized to the browser. No credentials.
	 *
	 * @return array
	 */
	public static function browser_config() {
		$url = '';
		if ( function_exists( 'rest_url' ) ) {
			$url = rest_url( 'zenith/v1/' );
		}
		return array(
			'restUrl' => $url,
		);
	}

	/**
	 * @return int 0, 12, or 24.
	 */
	public static function retention_months() {
		$value = (int) self::setting( 'retention_months', 24 );
		return in_array( $value, array( 0, 12, 24 ), true ) ? $value : 24;
	}

	/**
	 * Zoho Bookings custom field label used for prefill and webhook correlation.
	 *
	 * @return string
	 */
	public static function booking_reference_field() {
		$field = Zenith_Consultation_Sanitizer::plain( self::setting( 'booking_reference_field', 'Consultation Reference' ), 80 );
		return trim( $field );
	}

	/**
	 * @return bool
	 */
	public static function email_enabled() {
		return ! empty( self::setting( 'email_enabled', 0 ) );
	}

	/**
	 * @return string
	 */
	public static function email_recipient() {
		return Zenith_Consultation_Sanitizer::email( self::setting( 'email_recipient', '' ) );
	}

	/**
	 * @return bool
	 */
	public static function connect_enabled() {
		return ! empty( self::setting( 'connect_enabled', 0 ) );
	}

	/**
	 * @return string
	 */
	public static function connect_base_url() {
		$url = (string) self::setting( 'connect_base_url', 'https://connect.zoho.com' );
		$url = rtrim( $url, '/' );
		return Zenith_Consultation_Http::connect_base_allowed( $url ) ? $url : '';
	}

	/**
	 * @return string
	 */
	public static function connect_scope_id() {
		return preg_replace( '/[^0-9]/', '', (string) self::setting( 'connect_scope_id', '' ) );
	}

	/**
	 * @return string
	 */
	public static function connect_partition_id() {
		return preg_replace( '/[^0-9]/', '', (string) self::setting( 'connect_partition_id', '' ) );
	}

	/**
	 * @return string
	 */
	public static function connect_post_url_prefix() {
		$url = rtrim( (string) self::setting( 'connect_post_url_prefix', '' ), '/' );
		return self::prefix_allowed( $url ) ? $url : '';
	}

	/**
	 * @param string $url URL.
	 * @return bool
	 */
	private static function prefix_allowed( $url ) {
		if ( '' === $url ) {
			return false;
		}
		return Zenith_Consultation_Http::host_allowed( $url, Zenith_Consultation_Http::connect_hosts(), '' );
	}

	/**
	 * URL that returns a live Zoho Connect access token on each call.
	 * When set, it is the token source for every Connect request; the stored
	 * access/refresh token pair is used only if this URL is empty or does not
	 * return a usable token.
	 *
	 * @return string
	 */
	public static function fallback_endpoint() {
		$url = rtrim( (string) self::setting( 'fallback_endpoint', '' ), '/' );
		return Zenith_Consultation_Http::safe_https_url( $url ) ? $url : '';
	}

	/**
	 * @return bool
	 */
	public static function cliq_enabled() {
		return ! empty( self::setting( 'cliq_enabled', 0 ) );
	}

	/**
	 * @return string
	 */
	public static function cliq_channel() {
		return Zenith_Consultation_Sanitizer::plain( self::setting( 'cliq_channel', '' ), 80 );
	}

	/**
	 * @return string
	 */
	public static function webhook_secret() {
		return (string) self::secret( 'webhook_secret' );
	}

	/**
	 * @return string
	 */
	public static function connect_access_token() {
		return (string) self::secret( 'connect_access_token' );
	}

	/**
	 * @return string
	 */
	public static function connect_refresh_token() {
		return (string) self::secret( 'connect_refresh_token' );
	}

	/**
	 * @return string
	 */
	public static function connect_client_id() {
		return (string) self::secret( 'connect_client_id' );
	}

	/**
	 * @return string
	 */
	public static function connect_client_secret() {
		return (string) self::secret( 'connect_client_secret' );
	}

	/**
	 * @return string
	 */
	/**
	 * @return string
	 */
	public static function cliq_webhook_url() {
		$url = (string) self::secret( 'cliq_webhook_url' );

		return Zenith_Consultation_Http::cliq_webhook_allowed( $url ) ? $url : '';
	}

	/**
	 * Replace the stored access token after a refresh. The value is not logged.
	 *
	 * @param string $token Access token.
	 */
	public static function store_connect_access_token( $token ) {
		$token = Zenith_Consultation_Sanitizer::token( $token, 2000 );
		if ( '' === $token ) {
			return;
		}
		if ( is_array( self::$overrides ) ) {
			self::$overrides['secrets']['connect_access_token'] = $token;
			return;
		}
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}
		$secrets = get_option( self::SECRET_KEY, array() );
		if ( ! is_array( $secrets ) ) {
			$secrets = array();
		}
		$secrets['connect_access_token'] = $token;
		update_option( self::SECRET_KEY, $secrets, false );
	}

	/**
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	private static function setting( $key, $default ) {
		$all = self::all_settings();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * @return array
	 */
	public static function all_settings() {
		if ( is_array( self::$overrides ) ) {
			return self::$overrides['settings'];
		}
		if ( ! function_exists( 'get_option' ) ) {
			return self::defaults();
		}
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * @param string $key Key.
	 * @return string
	 */
	private static function secret( $key ) {
		if ( is_array( self::$overrides ) ) {
			return isset( self::$overrides['secrets'][ $key ] ) ? (string) self::$overrides['secrets'][ $key ] : '';
		}
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		$saved = get_option( self::SECRET_KEY, array() );
		if ( ! is_array( $saved ) || ! isset( $saved[ $key ] ) ) {
			return '';
		}
		return (string) $saved[ $key ];
	}

	/**
	 * @param string $key Key.
	 * @return bool
	 */
	public static function secret_saved( $key ) {
		return '' !== self::secret( $key );
	}
}
