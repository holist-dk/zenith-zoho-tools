<?php
/**
 * Input limits and redaction for consultation data.
 *
 * Customer text is untrusted. Secrets are removed before storage,
 * Connect posts, Cliq messages, and logs.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Sanitizer {

	const ANSWER_MAX    = 5000;
	const QUESTION_MAX  = 500;
	const SUMMARY_MAX   = 4000;
	const NOTES_MAX     = 10000;
	const JSON_MAX      = 60000;
	const PAYLOAD_MAX   = 65536;
	const QUESTIONS_MAX = 40;
	const STORED_MAX    = 200;

	/**
	 * @param mixed $value Value.
	 * @param int   $max   Maximum characters.
	 * @return string
	 */
	public static function plain( $value, $max = 255 ) {
		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $item ) {
				$part = self::plain( $item, $max );
				if ( '' !== $part ) {
					$parts[] = $part;
				}
			}
			$value = implode( ', ', $parts );
		} elseif ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = (string) $value;
		$value = self::strip( $value );
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value );
		$value = trim( $value );
		$value = self::redact_secrets( $value );
		return self::limit( $value, $max );
	}

	/**
	 * Multiline text. Tags are removed.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum characters.
	 * @return string
	 */
	public static function multiline( $value, $max = 5000 ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		$value = self::strip( $value );
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value );
		$value = trim( $value );
		$value = self::redact_secrets( $value );
		return self::limit( $value, $max );
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function key( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9_\-]/', '', $value );
		return self::limit( $value, 100 );
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function email( $value ) {
		$value = self::plain( $value, 320 );
		return filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : '';
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function phone( $value ) {
		$value = self::plain( $value, 100 );
		$value = preg_replace( '/[^0-9+().\-\s]/', '', $value );
		return self::limit( trim( $value ), 100 );
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function token( $value, $max = 500 ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( preg_match( '/[\r\n]/', $value ) ) {
			return '';
		}
		return self::limit( $value, $max );
	}

	/**
	 * @param string $value Value.
	 * @param int    $max   Maximum characters.
	 * @return string
	 */
	public static function limit( $value, $max ) {
		$max = max( 0, (int) $max );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max );
		}
		return substr( $value, 0, $max );
	}

	/**
	 * Remove credential-shaped text. The matched secret is not returned.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function redact_secrets( $value ) {
		$patterns = array(
			'/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----[\s\S]*?-----END [A-Z0-9 ]*PRIVATE KEY-----/i',
			'/\b(api[_-]?key|secret|password|passwd|token|access[_-]?token|refresh[_-]?token|client[_-]?secret|private[_-]?key|zapikey)\b\s*[:=]\s*\S+/i',
			'/\b(sk_live|sk_test|rk_live|ya29\.)[A-Za-z0-9._\-]+/',
			'/\b(xox[baprs]-[A-Za-z0-9\-]+)/',
		);
		$redacted = preg_replace( $patterns, '[removed]', $value );
		return is_string( $redacted ) ? $redacted : '';
	}

	/**
	 * Drop secret-like keys from structured data before it is stored or sent.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function redact_deep( $value ) {
		if ( is_string( $value ) ) {
			return self::redact_secrets( $value );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$clean = array();
		foreach ( $value as $key => $item ) {
			if ( self::is_secret_key( $key ) ) {
				continue;
			}
			$clean[ $key ] = self::redact_deep( $item );
		}
		return $clean;
	}

	/**
	 * @param mixed $key Key.
	 * @return bool
	 */
	/**
	 * @param string $value Value.
	 * @return string
	 */
	private static function strip( $value ) {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return wp_strip_all_tags( $value );
		}
		return strip_tags( $value );
	}

	/**
	 * @param mixed $key Key.
	 * @return bool
	 */
	public static function is_secret_key( $key ) {
		$key = strtolower( (string) $key );
		return (bool) preg_match( '/token|secret|password|zapikey|authorization|credential|api_key|client_secret/', $key );
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function json( $value ) {
		$flags = JSON_UNESCAPED_UNICODE;
		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}
		if ( function_exists( 'wp_json_encode' ) ) {
			$json = wp_json_encode( $value, $flags );
		} else {
			$json = json_encode( $value, $flags );
		}
		if ( ! is_string( $json ) ) {
			return '{}';
		}
		return self::limit( $json, self::JSON_MAX );
	}
}

/**
 * UTC timestamps for consultation records.
 */
class Zenith_Consultation_Time {

	/**
	 * @return string
	 */
	public static function now() {
		if ( function_exists( 'current_time' ) ) {
			return current_time( 'mysql', true );
		}
		return gmdate( 'Y-m-d H:i:s' );
	}
}
