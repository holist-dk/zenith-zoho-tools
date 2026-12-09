<?php
/**
 * Zoho Cliq notifications.
 *
 * The webhook URL stays on the server.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Cliq {

	/**
	 * @var Zenith_Consultation_Http
	 */
	private $http;

	/**
	 * @param Zenith_Consultation_Http|null $http HTTP client.
	 */
	public function __construct( $http = null ) {
		$this->http = $http ? $http : new Zenith_Consultation_Http();
	}

	/**
	 * @param string $text Message text.
	 * @return array
	 */
	public function send( $text ) {
		if ( ! Zenith_Consultation_Settings::cliq_enabled() ) {
			return $this->result( false, '', 0, 'disabled' );
		}
		$url = Zenith_Consultation_Settings::cliq_webhook_url();
		if ( '' === $url ) {
			return $this->result( false, '', 0, 'not_configured' );
		}
		$text = Zenith_Consultation_Sanitizer::limit( Zenith_Consultation_Sanitizer::redact_secrets( (string) $text ), 3500 );
		$response = $this->http->request(
			$url,
			array(
				'method'  => 'POST',
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => Zenith_Consultation_Sanitizer::json( array( 'text' => $text ) ),
			)
		);
		$message_id = '';
		if ( $response['ok'] ) {
			$decoded = json_decode( $response['body'], true );
			if ( is_array( $decoded ) ) {
				foreach ( array( 'message_id', 'id' ) as $key ) {
					if ( ! empty( $decoded[ $key ] ) && is_scalar( $decoded[ $key ] ) ) {
						$message_id = Zenith_Consultation_Sanitizer::plain( $decoded[ $key ], 255 );
						break;
					}
				}
			}
		}
		return $this->result( $response['ok'], $message_id, (int) $response['code'], $response['ok'] ? 'sent' : $response['error'] );
	}

	/**
	 * @return array
	 */
	public function test() {
		return $this->send( "Zenith Cliq test\nNo customer record was created." );
	}

	/**
	 * @param bool   $ok         Success.
	 * @param string $message_id Message id.
	 * @param int    $http       HTTP status.
	 * @param string $code       Safe code.
	 * @return array
	 */
	private function result( $ok, $message_id, $http, $code ) {
		return array(
			'ok'         => (bool) $ok,
			'message_id' => $message_id,
			'http'       => (int) $http,
			'code'       => $code,
		);
	}
}
