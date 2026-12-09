<?php
/**
 * Zoho Connect live token endpoint and outgoing request summary tests.
 *
 * No WordPress, database, or network needed.
 *
 * Usage: php tests/run-connect-token-scenarios.php
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ );
}

if ( ! defined( 'ZENITH_ZOHO_TOOLS_PATH' ) ) {
	define( 'ZENITH_ZOHO_TOOLS_PATH', dirname( __DIR__ ) . '/' );
}

$failed = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function zenith_token_assert( $condition, $message ) {
	global $failed;
	if ( $condition ) {
		echo "  PASS  {$message}\n";
		return;
	}
	$failed++;
	echo "  FAIL  {$message}\n";
}

// Minimal stand-ins for the WordPress HTTP functions, used only by the last scenario.
if ( ! function_exists( 'wp_remote_request' ) ) {
	function wp_remote_request( $url, $args ) {
		$GLOBALS['zenith_test_remote_args'] = $args;
		return array(
			'code' => $GLOBALS['zenith_test_remote_code'],
			'body' => $GLOBALS['zenith_test_remote_body'],
		);
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return false;
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return $response['code'];
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) {
		return $response['body'];
	}
}

require_once dirname( __DIR__ ) . '/includes/consultation/bootstrap.php';

const ZENITH_TEST_ENDPOINT = 'https://agent-1.development.catalystserverless.com/server/get_token/?connection=connect';

/**
 * Fake HTTP client. Answers the token endpoint and the Connect allScopes call.
 */
class Zenith_Test_Http {

	public $calls         = array();
	public $tokens        = array();
	public $endpoint_ok   = true;
	public $endpoint_body = null;
	public $scope_codes   = array( 200 );
	private $token_hits   = 0;
	private $scope_hits   = 0;

	public function request( $url, array $args ) {
		$this->calls[] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( false !== strpos( $url, 'get_token' ) ) {
			$index = min( $this->token_hits, max( 0, count( $this->tokens ) - 1 ) );
			++$this->token_hits;
			if ( ! $this->endpoint_ok ) {
				return array(
					'ok'    => false,
					'code'  => 500,
					'body'  => '',
					'error' => 'http_500',
				);
			}
			$body = null !== $this->endpoint_body ? $this->endpoint_body : json_encode(
				array(
					'success'    => true,
					'connection' => 'connect',
					'token'      => isset( $this->tokens[ $index ] ) ? $this->tokens[ $index ] : '',
				)
			);
			return array(
				'ok'    => true,
				'code'  => 200,
				'body'  => $body,
				'error' => '',
			);
		}
		$index = min( $this->scope_hits, count( $this->scope_codes ) - 1 );
		++$this->scope_hits;
		$code = $this->scope_codes[ $index ];
		$ok   = $code >= 200 && $code < 300;
		return array(
			'ok'    => $ok,
			'code'  => $code,
			'body'  => '{}',
			'error' => $ok ? '' : 'http_' . $code,
		);
	}

	/**
	 * @return array Authorization header of each allScopes call, in order.
	 */
	public function scope_auth() {
		$out = array();
		foreach ( $this->calls as $call ) {
			if ( false !== strpos( $call['url'], 'allScopes' ) ) {
				$out[] = isset( $call['args']['headers']['Authorization'] ) ? $call['args']['headers']['Authorization'] : '';
			}
		}
		return $out;
	}

	/**
	 * @return int
	 */
	public function endpoint_calls() {
		$count = 0;
		foreach ( $this->calls as $call ) {
			if ( false !== strpos( $call['url'], 'get_token' ) ) {
				++$count;
			}
		}
		return $count;
	}
}

/**
 * @param string $endpoint Token endpoint URL or empty.
 * @param string $stored   Stored access token or empty.
 */
function zenith_token_settings( $endpoint, $stored ) {
	Zenith_Consultation_Settings::use_overrides(
		array(
			'connect_enabled'   => 1,
			'connect_base_url'  => 'https://connect.zoho.com',
			'connect_scope_id'  => '123456',
			'fallback_endpoint' => $endpoint,
		),
		'' === $stored ? array() : array( 'connect_access_token' => $stored )
	);
}

echo "Live token wins over the stored token\n";
zenith_token_settings( ZENITH_TEST_ENDPOINT, 'stored-token' );
$http         = new Zenith_Test_Http();
$http->tokens = array( 'LIVE1' );
$result       = ( new Zenith_Zoho_Connect( $http ) )->test();
zenith_token_assert( ! empty( $result['ok'] ), 'connect test passes with a live token' );
zenith_token_assert( array( 'Zoho-oauthtoken LIVE1' ) === $http->scope_auth(), 'live token is sent, not the stored one' );
zenith_token_assert( 1 === $http->endpoint_calls(), 'endpoint is called once per request' );

echo "Falls back to the stored token\n";
zenith_token_settings( ZENITH_TEST_ENDPOINT, 'stored-token' );
$http              = new Zenith_Test_Http();
$http->endpoint_ok = false;
$result            = ( new Zenith_Zoho_Connect( $http ) )->test();
zenith_token_assert( array( 'Zoho-oauthtoken stored-token' ) === $http->scope_auth(), 'stored token is used when the endpoint errors' );
zenith_token_assert( 1 === $http->endpoint_calls(), 'a failing endpoint is only tried once per request' );

zenith_token_settings( ZENITH_TEST_ENDPOINT, 'stored-token' );
$http                = new Zenith_Test_Http();
$http->endpoint_body = '{"success":false}';
( new Zenith_Zoho_Connect( $http ) )->test();
zenith_token_assert( array( 'Zoho-oauthtoken stored-token' ) === $http->scope_auth(), 'stored token is used when the endpoint says success=false' );

echo "Nothing configured\n";
zenith_token_settings( '', '' );
$http   = new Zenith_Test_Http();
$result = ( new Zenith_Zoho_Connect( $http ) )->test();
zenith_token_assert( 'not_configured' === $result['code'], 'reports not_configured' );
zenith_token_assert( 0 === count( $http->calls ), 'makes no request' );

echo "A 401 fetches a fresh live token\n";
zenith_token_settings( ZENITH_TEST_ENDPOINT, '' );
$http              = new Zenith_Test_Http();
$http->tokens      = array( 'LIVE1', 'LIVE2' );
$http->scope_codes = array( 401, 200 );
$result            = ( new Zenith_Zoho_Connect( $http ) )->test();
zenith_token_assert( ! empty( $result['ok'] ), 'retry succeeds after a 401' );
zenith_token_assert( array( 'Zoho-oauthtoken LIVE1', 'Zoho-oauthtoken LIVE2' ) === $http->scope_auth(), 'retry uses a newly fetched token' );

echo "Endpoint URL validation\n";
Zenith_Consultation_Settings::use_overrides( array( 'fallback_endpoint' => 'http://insecure.example.com/token' ) );
zenith_token_assert( '' === Zenith_Consultation_Settings::fallback_endpoint(), 'plain http endpoint is rejected' );
Zenith_Consultation_Settings::use_overrides( array( 'fallback_endpoint' => ZENITH_TEST_ENDPOINT ) );
zenith_token_assert( ZENITH_TEST_ENDPOINT === Zenith_Consultation_Settings::fallback_endpoint(), 'https endpoint is accepted' );
zenith_token_assert( Zenith_Consultation_Http::connect_token_endpoint_allowed( ZENITH_TEST_ENDPOINT, ZENITH_TEST_ENDPOINT ), 'the configured URL is allowed' );
zenith_token_assert( ! Zenith_Consultation_Http::connect_token_endpoint_allowed( 'https://evil.example.com/get_token', ZENITH_TEST_ENDPOINT ), 'any other URL is refused' );

echo "Outgoing request summary never contains secrets\n";
$key                               = '1001.' . str_repeat( 'a', 32 ) . '.' . str_repeat( 'b', 32 );
$GLOBALS['zenith_test_remote_code'] = 400;
$GLOBALS['zenith_test_remote_body'] = '{"message":"bad key ' . $key . '"}';
$client = new Zenith_Consultation_Http();
$client->request(
	'https://cliq.zoho.com/company/1/api/v2/channelsbyname/zenith/message?zapikey=' . $key,
	array(
		'method'  => 'POST',
		'headers' => array( 'Content-Type' => 'application/json' ),
		'body'    => json_encode( array( 'text' => 'hello' ) ),
	)
);
$summary = Zenith_Consultation_Http::$last_summary;
echo '  summary: ' . $summary . "\n";
zenith_token_assert( false === strpos( $summary, $key ), 'the key is not in the summary' );
zenith_token_assert( false !== strpos( $summary, 'zapikey(70)' ), 'key length is reported instead' );
zenith_token_assert( false !== strpos( $summary, 'HTTP 400' ), 'response status is reported' );
zenith_token_assert( false !== strpos( $summary, 'http/1.1' ), 'summary shows HTTP/1.1' );
zenith_token_assert( '1.1' === $GLOBALS['zenith_test_remote_args']['httpversion'], 'requests are sent as HTTP/1.1' );

echo $failed ? "\n{$failed} test(s) failed.\n" : "\nAll tests passed.\n";
exit( $failed ? 1 : 0 );
