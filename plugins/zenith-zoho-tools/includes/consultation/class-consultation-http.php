<?php
/**
 * Outbound HTTP limited to Zoho Connect and Zoho Cliq hosts.
 *
 * Customer input never chooses the destination.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Http {

	/**
	 * @return array
	 */
	public static function connect_hosts() {
		return array(
			'connect.zoho.com',
			'connect.zoho.eu',
			'connect.zoho.in',
			'connect.zoho.com.au',
			'connect.zoho.jp',
			'connect.zoho.sa',
			'connect.zohocloud.ca',
		);
	}

	/**
	 * @return array
	 */
	public static function cliq_hosts() {
		return array(
			'cliq.zoho.com',
			'cliq.zoho.eu',
			'cliq.zoho.in',
			'cliq.zoho.com.au',
			'cliq.zoho.jp',
			'cliq.zoho.sa',
			'cliq.zohocloud.ca',
		);
	}

	/**
	 * @param string $url URL.
	 * @return bool
	 */
	public static function connect_base_allowed( $url ) {
		return self::host_allowed( $url, self::connect_hosts(), '' );
	}

	/**
	 * @param string $url Incoming webhook URL.
	 * @return bool
	 */
	public static function cliq_webhook_allowed( $url ) {
		return self::host_allowed( $url, self::cliq_hosts(), '/api/v2/' );
	}

	/**
	 * The Connect token endpoint is a single, admin-configured URL rather than
	 * a family of known hosts, so it is checked for an exact match against
	 * itself (scheme + host + path), not against a general allowlist.
	 *
	 * @param string $url      URL to check.
	 * @param string $expected The configured endpoint it must match.
	 * @return bool
	 */
	public static function connect_token_endpoint_allowed( $url, $expected ) {
		if ( '' === $expected || '' === $url ) {
			return false;
		}
		if ( ! self::safe_https_url( $expected ) || ! self::safe_https_url( $url ) ) {
			return false;
		}
		return hash_equals( $expected, $url );
	}

	/**
	 * @param string $connect_base Connect API base URL.
	 * @return string Accounts base URL, or empty when the host is not a known Zoho data center.
	 */
	public static function accounts_base( $connect_base ) {
		$host = self::host( $connect_base );
		$host = preg_replace( '/^connect\./', 'accounts.', $host );
		if ( ! is_string( $host ) || ! preg_match( '/^accounts\.(zoho\.(com|eu|in|com\.au|jp|sa)|zohocloud\.ca)$/', $host ) ) {
			return '';
		}
		return 'https://' . $host;
	}

	/**
	 * @param string $url      URL.
	 * @param array  $hosts    Allowed hosts.
	 * @param string $path_has Required path fragment.
	 * @return bool
	 */
	public static function host_allowed( $url, array $hosts, $path_has ) {
		$parts = self::parts( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( ! in_array( $host, $hosts, true ) ) {
			return false;
		}
		if ( '' !== $path_has ) {
			$path = isset( $parts['path'] ) ? $parts['path'] : '';
			if ( false === strpos( $path, $path_has ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Booking destinations stay on the configured HTTPS URL.
	 * The reference is appended; the host is not replaced.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function safe_https_url( $url ) {
		$parts = self::parts( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		return (bool) preg_match( '/^[a-z0-9.-]+$/', $host );
	}

	/**
	 * @param string $url URL.
	 * @return string
	 */
	public static function host( $url ) {
		$parts = self::parts( $url );
		return isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
	}

	/**
	 * @param string $url URL.
	 * @return array
	 */
	private static function parts( $url ) {
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		return is_array( $parts ) ? $parts : array();
	}

	public static $debug_enabled = false;

/**
 * Write diagnostic messages during development.
 *
 * @param string $event   Event name.
 * @param array  $details Safe diagnostic details.
 */
public static function debug_log( $event, array $details = array() ) {

    if ( ! self::$debug_enabled ) {
        return;
    }

    $line = '[ZENITH HTTP] '
        . gmdate( 'c' )
        . ' '
        . $event;

    if ( ! empty( $details ) ) {
        $json = json_encode( $details );
        $line .= ' ' . ( false !== $json ? $json : '[JSON unavailable]' );
    }

    if ( PHP_SAPI === 'cli' && defined( 'STDERR' ) ) {
        fwrite( STDERR, $line . PHP_EOL );
    } else {
        error_log( $line );
    }
}

	/**
	 * Safe summary of the most recent request, shown in the admin test notice.
	 * Holds no query values, header values, or successful response bodies.
	 *
	 * @var string
	 */
	public static $last_summary = '';

	/**
	 * Perform a server-side request. Redirects are disabled.
	 *
	 * @param string $url  Absolute https URL that has already been allow-listed.
	 * @param array  $args Request arguments.
	 * @return array
	 */
public function request( $url, array $args ) {

    $start_time = microtime( true );

    $args['timeout']     = isset( $args['timeout'] ) ? (int) $args['timeout'] : 15;
    $args['redirection'] = 0;
    $args['httpversion'] = '1.1';

    self::$last_summary = '';

    self::debug_log( 'request.entered', array(
        'method'  => isset( $args['method'] ) ? $args['method'] : 'GET',
        'host'    => self::host( $url ),
        'timeout' => $args['timeout'],
    ) );

    if ( ! function_exists( 'wp_remote_request' ) ) {

        self::$last_summary = 'transport_unavailable';

        self::debug_log( 'transport.unavailable' );

        return array(
            'ok'    => false,
            'code'  => 0,
            'body'  => '',
            'error' => 'transport_unavailable',
        );
    }

    self::$last_summary = self::describe_request( $url, $args );

    self::debug_log( 'request.prepared', array(
        'summary' => self::$last_summary,
    ) );

    self::debug_log( 'transport.call_started' );

    try {

        $response = wp_remote_request( $url, $args );

    } catch ( Throwable $e ) {

        $message = self::scrub( $e->getMessage() );

        self::$last_summary .= ' | exception: ' . $message;

        self::debug_log( 'transport.exception', array(
            'message' => $message,
            'duration_ms' => round(
                ( microtime( true ) - $start_time ) * 1000
            ),
        ) );

        return array(
            'ok'    => false,
            'code'  => 0,
            'body'  => '',
            'error' => 'transport_exception',
        );
    }

    $duration = round(
        ( microtime( true ) - $start_time ) * 1000
    );

    self::debug_log( 'transport.call_returned', array(
        'response_type' => is_object( $response )
            ? get_class( $response )
            : gettype( $response ),
        'duration_ms' => $duration,
    ) );

    if ( is_wp_error( $response ) ) {

        $message = self::scrub(
            $response->get_error_message()
        );

        self::$last_summary .= ' | transport error: ' . $message;

        self::debug_log( 'transport.failed', array(
            'message' => $message,
            'duration_ms' => $duration,
        ) );

        return array(
            'ok'    => false,
            'code'  => 0,
            'body'  => '',
            'error' => 'transport_failed',
        );
    }

    self::debug_log( 'response.processing_started' );

    $code = (int) wp_remote_retrieve_response_code( $response );
    $body = (string) wp_remote_retrieve_body( $response );

    $ok = $code >= 200 && $code < 300;

    self::$last_summary .= ' | response HTTP ' . $code;

    if ( ! $ok ) {
        self::$last_summary .= ' body: '
            . ( '' === $body
                ? '(empty)'
                : self::scrub( substr( $body, 0, 300 ) )
            );
    }

    self::debug_log( 'response.received', array(
        'http_status' => $code,
        'accepted'    => $ok,
        'body_bytes'  => strlen( $body ),
        'duration_ms' => $duration,
        'error_preview' => $ok
            ? ''
            : self::scrub( substr( $body, 0, 300 ) ),
    ) );

    if ( strlen( $body ) > 20000 ) {
        $body = substr( $body, 0, 20000 );
    }

    self::debug_log( 'request.completed', array(
        'accepted' => $ok,
        'http_status' => $code,
    ) );

    return array(
        'ok'    => $ok,
        'code'  => $code,
        'body'  => $body,
        'error' => $ok ? '' : 'http_' . $code,
    );
}


	/**
	 * @param string $text Text that may contain credentials.
	 * @return string
	 */
	private static function scrub( $text ) {
		$text = Zenith_Consultation_Sanitizer::redact_secrets( (string) $text );
		$text = preg_replace( '/\b\d{4}\.[a-f0-9]{32}\.[a-f0-9]{32}\b/i', '[removed]', $text );
		return is_string( $text ) ? $text : '';
	}

	/**
	 * Describe an outgoing request without exposing any secret values.
	 *
	 * @param string $url  URL.
	 * @param array  $args Request args.
	 * @return string
	 */
	private static function describe_request( $url, array $args ) {
		$parts = self::parts( $url );
		$host  = isset( $parts['host'] ) ? $parts['host'] : '';
		$path  = isset( $parts['path'] ) ? $parts['path'] : '';
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}
		$names = array();
		foreach ( $query as $name => $value ) {
			$names[] = $name . '(' . ( is_scalar( $value ) ? strlen( (string) $value ) : 0 ) . ')';
		}
		$headers = ( isset( $args['headers'] ) && is_array( $args['headers'] ) ) ? implode( ',', array_keys( $args['headers'] ) ) : '';
		$body    = isset( $args['body'] ) ? $args['body'] : '';
		$shape   = 'none';
		if ( is_array( $body ) ) {
			$shape = 'form fields=' . implode( ',', array_keys( $body ) );
		} elseif ( is_string( $body ) && '' !== $body ) {
			$decoded = json_decode( $body, true );
			$shape   = ( is_array( $decoded ) ? 'json keys=' . implode( ',', array_keys( $decoded ) ) : 'raw' ) . ' bytes=' . strlen( $body );
		}
		return sprintf(
			'request %s https://%s%s query=[%s] headers=[%s] body=%s http/%s',
			isset( $args['method'] ) ? $args['method'] : 'GET',
			$host,
			$path,
			implode( ',', $names ),
			$headers,
			$shape,
			isset( $args['httpversion'] ) ? $args['httpversion'] : '?'
		);
	}
}
