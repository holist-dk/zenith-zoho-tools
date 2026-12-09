<?php
/**
 * Zoho Connect posts for confirmed consultations.
 *
 * Credentials stay on the server. Destinations come from settings, never from customer input.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Connect {

	/**
	 * @var Zenith_Consultation_Http
	 */
	private $http;

	/**
	 * Token fetched from the configured live endpoint for the current request only.
	 * Never persisted.
	 *
	 * @var string|null
	 */
	private $live_token = null;

	/**
	 * Whether the live endpoint was already tried for this request, so a failing
	 * endpoint is not called again and again.
	 *
	 * @var bool
	 */
	private $endpoint_tried = false;

	/**
	 * @param Zenith_Consultation_Http|null $http HTTP client.
	 */
	public function __construct( $http = null ) {
		$this->http = $http ? $http : new Zenith_Consultation_Http();
	}

	/**
	 * The live endpoint is the real source of the token used on every request.
	 * The stored access token (client id/secret flow) is only a last resort when
	 * the endpoint is not configured or does not return a usable token.
	 *
	 * @return string
	 */
	private function access_token() {
		if ( is_string( $this->live_token ) ) {
			return $this->live_token;
		}
		$endpoint = Zenith_Consultation_Settings::fallback_endpoint();
		if ( ! $this->endpoint_tried && '' !== $endpoint && Zenith_Consultation_Http::connect_token_endpoint_allowed( $endpoint, $endpoint ) ) {
			$this->endpoint_tried = true;
			$response = $this->http->request(
				$endpoint,
				array(
					'method'  => 'GET',
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);
			if ( $response['ok'] ) {
				$decoded = json_decode( $response['body'], true );
				if ( is_array( $decoded ) && ! empty( $decoded['success'] ) && ! empty( $decoded['token'] ) && is_string( $decoded['token'] ) ) {
					$this->live_token = $decoded['token'];
					return $this->live_token;
				}
			}
		}
		return Zenith_Consultation_Settings::connect_access_token();
	}

	/**
	 * Create or update the consultation post.
	 *
	 * @param string $title    Post title.
	 * @param string $html     Post body.
	 * @param string $post_id  Existing stream id.
	 * @return array
	 */
	public function publish( $title, $html, $post_id = '' ) {
		if ( ! Zenith_Consultation_Settings::connect_enabled() ) {
			return $this->result( false, '', '', 0, 'disabled' );
		}
		$base  = Zenith_Consultation_Settings::connect_base_url();
		$scope = Zenith_Consultation_Settings::connect_scope_id();
		if ( '' === $base || '' === $scope || '' === $this->access_token() ) {
			return $this->result( false, '', '', 0, 'not_configured' );
		}

		$title   = Zenith_Consultation_Sanitizer::limit( Zenith_Consultation_Sanitizer::plain( $title, 300 ), 300 );
		$html    = Zenith_Consultation_Sanitizer::limit( $html, 20000 );
		$post_id = preg_replace( '/[^0-9]/', '', (string) $post_id );

		if ( '' !== $post_id ) {
			$created = $this->request( $base . '/pulse/api/updateStream', $this->body( $scope, $title, $html, $post_id ), false );
		} else {
			$created = $this->request( $base . '/pulse/api/v2/addStream', $this->body( $scope, $title, $html, '' ), true );
		}

		if ( ! $created['ok'] && 401 === (int) $created['http'] && $this->refresh_token() ) {
			if ( '' !== $post_id ) {
				$created = $this->request( $base . '/pulse/api/updateStream', $this->body( $scope, $title, $html, $post_id ), false );
			} else {
				$created = $this->request( $base . '/pulse/api/v2/addStream', $this->body( $scope, $title, $html, '' ), true );
			}
		}

		return $created;
	}

	/**
	 * Authenticated read. Does not create a consultation or a customer post.
	 *
	 * @return array
	 */
	public function test() {
		if ( ! Zenith_Consultation_Settings::connect_enabled() ) {
			return $this->result( false, '', '', 0, 'disabled' );
		}
		$base = Zenith_Consultation_Settings::connect_base_url();
		if ( '' === $base || '' === $this->access_token() ) {
			return $this->result( false, '', '', 0, 'not_configured' );
		}
		$response = $this->call(
			$base . '/pulse/api/allScopes',
			array(
				'method'  => 'GET',
				'headers' => $this->headers(),
			)
		);
		if ( ! $response['ok'] && 401 === (int) $response['code'] && $this->refresh_token() ) {
			$response = $this->call(
				$base . '/pulse/api/allScopes',
				array(
					'method'  => 'GET',
					'headers' => $this->headers(),
				)
			);
		}
		return $this->result( $response['ok'], '', '', (int) $response['code'], $response['ok'] ? 'connected' : $response['error'] );
	}

	/**
	 * @param string $scope   Network id.
	 * @param string $title   Title.
	 * @param string $html    Body.
	 * @param string $post_id Stream id when updating.
	 * @return array
	 */
	private function body( $scope, $title, $html, $post_id ) {
		$fields = array(
			'scopeID'       => $scope,
			'streamTitle'   => $title,
			'streamContent' => $html,
		);
		if ( '' === $post_id ) {
			$fields['streamType'] = 'STATUS';
			$partition            = Zenith_Consultation_Settings::connect_partition_id();
			if ( '' !== $partition ) {
				$fields['partitionID'] = $partition;
			}
		} else {
			$fields['streamId'] = $post_id;
		}
		return $fields;
	}

	/**
	 * @param string $url    Endpoint.
	 * @param array  $fields Form fields.
	 * @param bool   $create Whether this creates a stream.
	 * @return array
	 */
	private function request( $url, array $fields, $create ) {
		$response = $this->call(
			$url,
			array(
				'method'  => 'POST',
				'headers' => $this->headers( true ),
				'body'    => $fields,
			)
		);
		if ( ! $response['ok'] ) {
			return $this->result( false, '', '', (int) $response['code'], $response['error'] );
		}
		list( $id, $link ) = $this->stream_from( $response['body'] );
		if ( '' === $id && ! $create ) {
			$post = '';
			foreach ( $fields as $key => $value ) {
				if ( 'streamId' === $key ) {
					$post = (string) $value;
				}
			}
			$id = $post;
		}
		$url = $this->safe_url( $link, $id );
		return $this->result( true, $id, $url, (int) $response['code'], $create ? 'created' : 'updated' );
	}

	/**
	 * @param string $url  URL.
	 * @param array  $args Arguments.
	 * @return array
	 */
	private function call( $url, array $args ) {
		if ( ! Zenith_Consultation_Http::connect_base_allowed( $url ) && ! $this->same_connect_host( $url ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'body'  => '',
				'error' => 'destination_rejected',
			);
		}
		return $this->http->request( $url, $args );
	}

	/**
	 * Update and create endpoints share the configured Connect host.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function same_connect_host( $url ) {
		$base = Zenith_Consultation_Settings::connect_base_url();
		return '' !== $base && Zenith_Consultation_Http::host( $url ) === Zenith_Consultation_Http::host( $base ) && Zenith_Consultation_Http::safe_https_url( $url );
	}

	/**
	 * @param bool $form Form body.
	 * @return array
	 */
	private function headers( $form = false ) {
		$headers = array(
			'Authorization' => 'Zoho-oauthtoken ' . $this->access_token(),
		);
		if ( $form ) {
			$headers['Content-Type'] = 'application/x-www-form-urlencoded';
		}
		return $headers;
	}

	/**
	 * @return bool
	 */
	private function refresh_token() {
		$endpoint = Zenith_Consultation_Settings::fallback_endpoint();
		if ( '' !== $endpoint ) {
			// Force a fresh fetch from the live endpoint on the next access_token() call.
			$this->live_token     = null;
			$this->endpoint_tried = false;
			return '' !== $this->access_token();
		}
		$refresh = Zenith_Consultation_Settings::connect_refresh_token();
		$client  = Zenith_Consultation_Settings::connect_client_id();
		$secret  = Zenith_Consultation_Settings::connect_client_secret();
		$account = Zenith_Consultation_Http::accounts_base( Zenith_Consultation_Settings::connect_base_url() );
		if ( '' === $refresh || '' === $client || '' === $secret || '' === $account ) {
			return false;
		}
		$response = $this->http->request(
			$account . '/oauth/v2/token',
			array(
				'method' => 'POST',
				'body'   => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $refresh,
					'client_id'     => $client,
					'client_secret' => $secret,
				),
			)
		);
		if ( ! $response['ok'] ) {
			return false;
		}
		$decoded = json_decode( $response['body'], true );
		if ( ! is_array( $decoded ) || empty( $decoded['access_token'] ) ) {
			return false;
		}
		Zenith_Consultation_Settings::store_connect_access_token( $decoded['access_token'] );
		return true;
	}

	/**
	 * @param string $body Response body.
	 * @return array
	 */
	private function stream_from( $body ) {
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return array( '', '' );
		}
		$stream = array();
		if ( isset( $data['addStream']['stream'] ) && is_array( $data['addStream']['stream'] ) ) {
			$stream = $data['addStream']['stream'];
		} elseif ( isset( $data['updateStream']['stream'] ) && is_array( $data['updateStream']['stream'] ) ) {
			$stream = $data['updateStream']['stream'];
		}
		$id  = isset( $stream['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $stream['id'] ) : '';
		$url = '';
		foreach ( array( 'url', 'streamUrl' ) as $key ) {
			if ( ! empty( $stream[ $key ] ) && is_string( $stream[ $key ] ) ) {
				$url = $stream[ $key ];
				break;
			}
		}
		return array( $id, $url );
	}

	/**
	 * @param string $link Link or slug from Connect.
	 * @param string $id   Stream id.
	 * @return string
	 */
	private function safe_url( $link, $id ) {
		if ( '' !== $link && Zenith_Consultation_Http::safe_https_url( $link ) && in_array( Zenith_Consultation_Http::host( $link ), Zenith_Consultation_Http::connect_hosts(), true ) ) {
			return $link;
		}
		$prefix = Zenith_Consultation_Settings::connect_post_url_prefix();
		if ( '' === $prefix || '' === $id ) {
			return '';
		}
		return $prefix . '/' . rawurlencode( $id );
	}

	/**
	 * @param bool   $ok      Success.
	 * @param string $post_id Post id.
	 * @param string $url     URL.
	 * @param int    $http    HTTP status.
	 * @param string $code    Safe code.
	 * @return array
	 */
	private function result( $ok, $post_id, $url, $http, $code ) {
		return array(
			'ok'      => (bool) $ok,
			'post_id' => $post_id,
			'url'     => $url,
			'http'    => (int) $http,
			'code'    => $code,
		);
	}
}
