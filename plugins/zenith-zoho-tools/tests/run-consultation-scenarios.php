<?php
/**
 * Consultation context, booking correlation, and notification tests.
 *
 * Usage: php tests/run-consultation-scenarios.php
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
 * @param string $message Message.
 */
function zenith_consult_assert( $condition, $message ) {
	global $failed;
	if ( $condition ) {
		echo "  PASS  {$message}\n";
		return;
	}
	$failed++;
	echo "  FAIL  {$message}\n";
}

require_once dirname( __DIR__ ) . '/includes/consultation/bootstrap.php';
require_once dirname( __DIR__ ) . '/includes/class-rate-limiter.php';

/**
 * In-memory consultation store for tests.
 */
class Zenith_Test_Consultation_Repository {

	public $consultations = array();
	public $sessions      = array();
	public $interactions  = array();
	public $events        = array();
	private $next         = 1;

	public function reference_exists( $reference ) {
		return is_array( $this->find_by_reference( $reference ) );
	}

	public function insert_consultation( array $data ) {
		$id   = $this->next++;
		$row  = array_merge(
			array(
				'id'                 => $id,
				'customer_name'      => '',
				'customer_email'     => '',
				'customer_company'   => '',
				'customer_phone'     => '',
				'booking_status'     => '',
				'booking_reference'  => '',
				'booking_id'         => '',
				'booking_date'       => '',
				'booking_timezone'   => '',
				'tool_summary'       => '',
				'analysis_json'      => array(),
				'result_json'        => array(),
				'connect_status'     => '',
				'connect_post_id'    => '',
				'connect_url'        => '',
				'cliq_status'        => '',
				'cliq_message_id'    => '',
				'email_status'       => '',
				'internal_notes'     => '',
				'created_at'         => Zenith_Consultation_Time::now(),
				'updated_at'         => Zenith_Consultation_Time::now(),
			),
			$data
		);
		$row['id'] = $id;
		$this->consultations[ $id ] = $row;
		return $row;
	}

	public function update_consultation( $id, array $data ) {
		if ( ! isset( $this->consultations[ $id ] ) ) {
			return null;
		}
		foreach ( $data as $key => $value ) {
			$this->consultations[ $id ][ $key ] = $value;
		}
		$this->consultations[ $id ]['updated_at'] = Zenith_Consultation_Time::now();
		return $this->consultations[ $id ];
	}

	public function find_by_reference( $reference ) {
		$reference = Zenith_Consultation_Reference::sanitize( $reference );
		foreach ( $this->consultations as $row ) {
			if ( $row['reference'] === $reference ) {
				return $row;
			}
		}
		return null;
	}

	public function find_by_id( $id ) {
		return isset( $this->consultations[ $id ] ) ? $this->consultations[ $id ] : null;
	}

	public function find_by_booking_id( $booking_id ) {
		foreach ( $this->consultations as $row ) {
			if ( (string) $row['booking_id'] === (string) $booking_id ) {
				return $row;
			}
		}
		return null;
	}

	public function insert_session( array $data ) {
		$id = $this->next++;
		$row = array(
			'id'              => $id,
			'consultation_id' => (int) $data['consultation_id'],
			'tool_key'        => $data['tool_key'],
			'tool_summary'    => isset( $data['tool_summary'] ) ? $data['tool_summary'] : '',
			'analysis_json'   => isset( $data['analysis_json'] ) ? $data['analysis_json'] : array(),
			'result_json'     => isset( $data['result_json'] ) ? $data['result_json'] : array(),
			'created_at'      => Zenith_Consultation_Time::now(),
		);
		$this->sessions[ $id ] = $row;
		return $row;
	}

	public function update_session( $id, array $data ) {
		if ( ! isset( $this->sessions[ $id ] ) ) {
			return null;
		}
		foreach ( $data as $key => $value ) {
			$this->sessions[ $id ][ $key ] = $value;
		}
		return $this->sessions[ $id ];
	}

	public function sessions_for( $consultation_id ) {
		$out = array();
		foreach ( $this->sessions as $row ) {
			if ( (int) $row['consultation_id'] === (int) $consultation_id ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function insert_interaction( array $data ) {
		$id = $this->next++;
		$row = array_merge(
			array(
				'id'            => $id,
				'session_id'    => 0,
				'question_text' => '',
				'answer'        => '',
				'answer_value'  => '',
				'sequence'      => $this->next_sequence( $data['consultation_id'] ),
				'created_at'    => Zenith_Consultation_Time::now(),
			),
			$data
		);
		$row['id'] = $id;
		$this->interactions[ $id ] = $row;
		return $row;
	}

	public function count_interactions( $consultation_id ) {
		$count = 0;
		foreach ( $this->interactions as $row ) {
			if ( (int) $row['consultation_id'] === (int) $consultation_id ) {
				$count++;
			}
		}
		return $count;
	}

	public function next_sequence( $consultation_id ) {
		return $this->count_interactions( $consultation_id ) + 1;
	}

	public function interactions_for( $consultation_id ) {
		$out = array();
		foreach ( $this->interactions as $row ) {
			if ( (int) $row['consultation_id'] === (int) $consultation_id ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function insert_event( array $data ) {
		$id = $this->next++;
		$row = array(
			'id'              => $id,
			'consultation_id' => isset( $data['consultation_id'] ) ? (int) $data['consultation_id'] : 0,
			'event_type'      => $data['event_type'],
			'event_key'       => isset( $data['event_key'] ) ? $data['event_key'] : '',
			'event_data'      => isset( $data['event_data'] ) ? $data['event_data'] : array(),
			'created_at'      => Zenith_Consultation_Time::now(),
		);
		$this->events[ $id ] = $row;
		return $row;
	}

	public function has_event( $consultation_id, $type, $event_key ) {
		foreach ( $this->events as $row ) {
			if ( (int) $row['consultation_id'] === (int) $consultation_id && $row['event_type'] === $type && (string) $row['event_key'] === (string) $event_key ) {
				return true;
			}
		}
		return false;
	}

	public function events_for( $consultation_id ) {
		$out = array();
		foreach ( $this->events as $row ) {
			if ( (int) $row['consultation_id'] === (int) $consultation_id ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function correlation_failures( $limit = 20 ) {
		$out = array();
		foreach ( $this->events as $row ) {
			if ( 0 === (int) $row['consultation_id'] && 'booking_correlation_failed' === $row['event_type'] ) {
				$out[] = $row;
			}
		}
		return array_slice( $out, 0, $limit );
	}
}

/**
 * Fake Connect client.
 */
class Zenith_Test_Connect {
	public $calls = array();
	public $fail  = false;

	public function publish( $title, $html, $post_id = '' ) {
		$this->calls[] = array(
			'title'   => $title,
			'post_id' => $post_id,
			'html'    => $html,
		);
		if ( $this->fail ) {
			return array(
				'ok'      => false,
				'post_id' => '',
				'url'     => '',
				'http'    => 500,
				'code'    => 'http_500',
			);
		}
		$id = '' !== (string) $post_id ? (string) $post_id : '9001';
		return array(
			'ok'      => true,
			'post_id' => $id,
			'url'     => 'https://connect.zoho.com/portal/zenith/stream/' . $id,
			'http'    => 200,
			'code'    => '' !== (string) $post_id ? 'updated' : 'created',
		);
	}
}

/**
 * Fake Cliq client.
 */
class Zenith_Test_Cliq {
	public $calls = array();
	public $fail  = false;

	public function send( $text ) {
		$this->calls[] = $text;
		if ( $this->fail ) {
			return array(
				'ok'         => false,
				'message_id' => '',
				'http'       => 502,
				'code'       => 'http_502',
			);
		}
		return array(
			'ok'         => true,
			'message_id' => 'msg-1',
			'http'       => 200,
			'code'       => 'sent',
		);
	}
}

$repo    = new Zenith_Test_Consultation_Repository();
$connect = new Zenith_Test_Connect();
$cliq    = new Zenith_Test_Cliq();
Zenith_Consultation_Services::set_repository( $repo );
Zenith_Consultation_Services::set_notifier_factory(
	function () use ( $connect, $cliq, $repo ) {
		return new Zenith_Consultation_Notifier( $connect, $cliq, null, $repo );
	}
);
Zenith_Consultation_Settings::use_overrides(
	array(
		'connect_enabled'         => 1,
		'cliq_enabled'            => 1,
		'booking_reference_field' => 'Consultation Reference',
		'retention_months'        => 24,
	),
	array(
		'webhook_secret'       => 'test-webhook-secret',
		'connect_access_token' => 'access-token-value',
		'cliq_webhook_url'     => 'https://cliq.zoho.com/company/1/api/v2/channelsbyname/zenith/message?zapikey=hidden',
	)
);

echo "Consultation reference\n";
$seen = array();
for ( $i = 0; $i < 200; $i++ ) {
	$reference = Zenith_Consultation_Reference::generate();
	$seen[ $reference ] = true;
	zenith_consult_assert( Zenith_Consultation_Reference::is_valid( $reference ), 'generated reference ' . $reference . ' matches ZN-XXXXXXXX' );
	if ( ! Zenith_Consultation_Reference::is_valid( $reference ) ) {
		break;
	}
}
zenith_consult_assert( 200 === count( $seen ), '200 generated references are unique' );
zenith_consult_assert( '' === Zenith_Consultation_Reference::sanitize( "ZN-AAAAAAA' OR 1=1" ), 'SQL-shaped reference is rejected' );
zenith_consult_assert( '' === Zenith_Consultation_Reference::sanitize( 'user@example.com' ), 'email is not a reference' );
zenith_consult_assert( '' === Zenith_Consultation_Reference::sanitize( '12' ), 'sequential id is not a reference' );

echo "Redaction and outbound hosts\n";
$redacted = Zenith_Consultation_Sanitizer::plain( 'api_key=supersecretvalue please connect Shopify', 500 );
zenith_consult_assert( false === strpos( $redacted, 'supersecretvalue' ), 'pasted API key is removed' );
zenith_consult_assert( false === strpos( Zenith_Consultation_Sanitizer::plain( '<script>alert(1)</script>Hello', 100 ), '<script>' ), 'script tags are stripped' );
zenith_consult_assert( ! Zenith_Consultation_Http::connect_base_allowed( 'http://127.0.0.1/pulse/api/v2/addStream' ), 'loopback Connect URL is rejected' );
zenith_consult_assert( ! Zenith_Consultation_Http::connect_base_allowed( 'https://evil.example/pulse/api/v2/addStream' ), 'non-Zoho Connect host is rejected' );
zenith_consult_assert( Zenith_Consultation_Http::connect_base_allowed( 'https://connect.zoho.com' ), 'Zoho Connect host is allowed' );
zenith_consult_assert( Zenith_Consultation_Http::cliq_webhook_allowed( 'https://cliq.zoho.com/company/1/api/v2/channelsbyname/zenith/message?zapikey=hidden' ), 'Cliq webhook host is allowed' );
zenith_consult_assert( ! Zenith_Consultation_Http::cliq_webhook_allowed( 'https://cliq.zoho.com.evil.com/api/v2/message' ), 'lookalike Cliq host is rejected' );
$browser = Zenith_Consultation_Settings::browser_config();
zenith_consult_assert( ! isset( $browser['webhook_secret'] ) && ! isset( $browser['cliq_webhook_url'] ) && ! isset( $browser['connect_access_token'] ), 'browser config has no credentials' );

echo "Consultation lifecycle\n";
$manager = Zenith_Consultation_Manager::start( array( 'tool_key' => 'zoho_integration_finder' ) );
zenith_consult_assert( ! $manager->failed(), 'consultation starts' );
$manager->add_answer(
	array(
		'question_key'  => 'goal',
		'question_text' => 'What do you want to connect?',
		'answer'        => 'Shopify with Zoho CRM and Zoho Books.',
	)
);
$manager->set_result(
	array(
		'tool'            => 'zoho_integration_finder',
		'label'           => 'Zoho Integration Finder',
		'summary'         => 'Customer wants to connect Shopify with Zoho CRM and Zoho Books.',
		'systems'         => array( 'Shopify', 'Zoho CRM', 'Zoho Books' ),
		'requirements'    => array( 'Order synchronization', 'Customer synchronization', 'Invoice creation' ),
		'complexity'      => 'Moderate',
		'recommendations' => array( 'Review the data flow' ),
		'internal_scores' => array( 'complexity_score' => 88 ),
	)
);
$manager->complete();
$reference = $manager->reference();
zenith_consult_assert( Zenith_Consultation_Reference::is_valid( $reference ), 'completed consultation keeps its reference' );
$reloaded = Zenith_Consultation_Manager::load( $reference );
zenith_consult_assert( 'completed' === $reloaded->status(), 'status is completed' );
$answers = $repo->interactions_for( (int) $reloaded->record()['id'] );
zenith_consult_assert( isset( $answers[0]['answer'] ) && false !== strpos( $answers[0]['answer'], 'Shopify' ), 'customer answer is stored' );
$stored = $repo->sessions_for( (int) $reloaded->record()['id'] );
zenith_consult_assert( empty( $stored[0]['result_json']['internal_scores'] ), 'numeric scores are not the stored result' );

$second = Zenith_Consultation_Manager::acquire( $reference, 'zoho_health_check' );
$second->set_result(
	array(
		'tool'     => 'zoho_health_check',
		'label'    => 'Zoho Health Check',
		'summary'  => 'Needs Attention',
		'findings' => array( 'Automation: Needs Attention' ),
	)
);
$second->complete();
$sessions = $repo->sessions_for( (int) $reloaded->record()['id'] );
zenith_consult_assert( 2 === count( $sessions ), 'a second tool adds a session' );
zenith_consult_assert( false !== strpos( $sessions[0]['result_json']['summary'], 'Shopify' ), 'the first tool result is kept' );
zenith_consult_assert( $reference === $second->reference(), 'the reference stays stable across tools' );

echo "Booking\n";
$booking = Zenith_Booking_Url::with_reference(
	'https://zenovate-automations.zohobookings.com/#/4202663000002956036',
	$reference,
	'Consultation Reference'
);
zenith_consult_assert( false !== strpos( $booking, '#/4202663000002956036?Consultation%20Reference=' . $reference ), 'reference is appended inside the Zoho Bookings hash URL' );
zenith_consult_assert(
	'https://zenovate-automations.zohobookings.com/#/4202663000002956036' === Zenith_Booking_Url::with_reference( 'https://zenovate-automations.zohobookings.com/#/4202663000002956036', $reference, '' ),
	'an empty field label does not invent a query parameter'
);

$pending = Zenith_Consultation_Manager::load( $reference );
$pending->prepare_booking();
zenith_consult_assert( 'booking_pending' === $pending->status(), 'prepare booking marks booking pending' );
zenith_consult_assert( false !== strpos( $pending->booking_response_url(), $reference ), 'prepare booking returns the correlated URL' );

$started = Zenith_Consultation_Manager::start( array( 'tool_key' => 'zoho_consultation_calculator' ) );
$started->prepare_booking();
zenith_consult_assert( $started->failed(), 'an unfinished consultation cannot be booked' );

$webhook = new Zenith_Booking_Webhook();
zenith_consult_assert( 401 === $webhook->authorize( 'wrong' )['http'], 'invalid webhook token is rejected' );
zenith_consult_assert( empty( $webhook->process( array() )['ok'] ), 'malformed webhook is rejected' );

$before = count( $repo->consultations );
$missing = $webhook->process(
	array(
		'booking_id'     => '#AN-00014',
		'status'         => 'upcoming',
		'customer_name'  => 'John Smith',
		'customer_email' => 'john@example.com',
	)
);
zenith_consult_assert( 'manual_review' === $missing['status'], 'missing reference is flagged for review' );
zenith_consult_assert( count( $repo->consultations ) === $before, 'missing reference does not create a consultation' );
zenith_consult_assert( ! empty( $repo->correlation_failures() ), 'correlation failure is logged' );

$confirmed = $webhook->process(
	array(
		'booking_id'         => '#AN-00014',
		'status'             => 'upcoming',
		'customer_name'      => 'John Smith',
		'customer_email'     => 'john@example.com',
		'service_name'       => 'Zoho Consultation',
		'start_time'         => '2026-10-03 10:00:00',
		'time_zone'          => 'America/New_York',
		'customer_more_info' => array(
			'Consultation Reference' => $reference,
			'Company'                => 'ABC Corporation',
		),
	)
);
zenith_consult_assert( 'accepted' === $confirmed['status'], 'valid booking webhook is accepted' );
$booked = Zenith_Consultation_Manager::load( $reference );
zenith_consult_assert( in_array( $booked->status(), array( 'booked', 'team_notified' ), true ), 'consultation is booked' );
zenith_consult_assert( 'John Smith' === $booked->record()['customer_name'], 'booking supplies the customer name' );
zenith_consult_assert( 'ABC Corporation' === $booked->record()['customer_company'], 'booking supplies the company' );
zenith_consult_assert( 1 === count( $connect->calls ), 'Connect post is created once' );
zenith_consult_assert( 1 === count( $cliq->calls ), 'Cliq notification is sent once' );
zenith_consult_assert( false === strpos( $cliq->calls[0], 'api_key' ), 'Cliq message has no secret' );
zenith_consult_assert( false !== strpos( $cliq->calls[0], $reference ), 'Cliq message includes the reference' );
zenith_consult_assert( false === strpos( $cliq->calls[0], 'What do you want to connect' ), 'Cliq message does not dump the questionnaire' );

$again = $webhook->process(
	array(
		'booking_id'         => '#AN-00014',
		'status'             => 'upcoming',
		'customer_more_info' => array( 'Consultation Reference' => $reference ),
	)
);
zenith_consult_assert( 'already_processed' === $again['status'], 'duplicate webhook is idempotent' );
zenith_consult_assert( 1 === count( $connect->calls ), 'duplicate webhook does not create another Connect post' );
zenith_consult_assert( 1 === count( $cliq->calls ), 'duplicate webhook does not send another Cliq message' );

echo "Notification failures and retry\n";
$connect->fail = true;
$retry_connect = ( new Zenith_Consultation_Notifier( $connect, $cliq, null, $repo ) )->send_connect( $booked->record(), true );
zenith_consult_assert( 'failed' === $repo->find_by_reference( $reference )['connect_status'] || 'failed' === $retry_connect['connect_status'], 'Connect failure is stored' );
zenith_consult_assert( in_array( $repo->find_by_reference( $reference )['status'], array( 'booked', 'team_notified' ), true ), 'Connect failure does not undo the booking' );

$connect->fail = false;
$cliq->fail    = true;
( new Zenith_Consultation_Notifier( $connect, $cliq, null, $repo ) )->send_cliq( $repo->find_by_reference( $reference ), true );
zenith_consult_assert( 'failed' === $repo->find_by_reference( $reference )['cliq_status'], 'Cliq failure is stored' );
zenith_consult_assert( 'created' === $repo->find_by_reference( $reference )['connect_status'] || '' !== $repo->find_by_reference( $reference )['connect_post_id'], 'Cliq failure leaves Connect in place' );

$cliq->fail = false;
$before_cliq = count( $cliq->calls );
( new Zenith_Consultation_Notifier( $connect, $cliq, null, $repo ) )->send_cliq( $repo->find_by_reference( $reference ), false );
zenith_consult_assert( count( $cliq->calls ) === $before_cliq, 'automatic Cliq send does not duplicate a sent notification' );
( new Zenith_Consultation_Notifier( $connect, $cliq, null, $repo ) )->send_cliq( $repo->find_by_reference( $reference ), true );
zenith_consult_assert( count( $cliq->calls ) === $before_cliq + 1, 'admin retry sends Cliq again' );

$post_before = count( $connect->calls );
( new Zenith_Consultation_Notifier( $connect, $cliq, null, $repo ) )->send_connect( $repo->find_by_reference( $reference ), true );
$last = $connect->calls[ count( $connect->calls ) - 1 ];
zenith_consult_assert( count( $connect->calls ) === $post_before + 1 && '9001' === (string) $last['post_id'], 'Connect retry updates the existing post' );

echo "Cancelled booking\n";
$cancelled = $webhook->process(
	array(
		'booking_id'         => '#AN-00014',
		'status'             => 'cancel',
		'customer_more_info' => array( 'Consultation Reference' => $reference ),
	)
);
zenith_consult_assert( 'accepted' === $cancelled['status'], 'cancelled booking is accepted' );
zenith_consult_assert( 'cancelled' === Zenith_Consultation_Manager::load( $reference )->status(), 'status becomes cancelled' );

echo "Tool mapping\n";
$mapped = Zenith_Consultation_Analyzer::map(
	'zoho_health_check',
	array(
		'products'   => array( 'crm' ),
		'automation' => 'manual',
		'challenge'  => 'automation',
	),
	array(
		'health_label'     => 'Needs Attention',
		'summary'          => 'Several areas could benefit from improvement.',
		'dimension_labels' => array( 'automation' => 'Needs Attention' ),
		'dimensions'       => array( 'automation' => 22 ),
		'opportunities'    => array( array( 'title' => 'Lead assignment opportunity' ) ),
	)
);
zenith_consult_assert( ! empty( $mapped['complete'] ), 'health check result is complete' );
zenith_consult_assert( ! isset( $mapped['result']['dimensions'] ), 'health check result does not lead with raw scores' );
zenith_consult_assert( 'Needs Attention' === $mapped['result']['complexity'], 'health check stores the interpretation' );

$public = Zenith_Consultation_Analyzer::public_projection(
	array(
		'summary'         => 'Visible',
		'connect_post_id' => '9001',
		'internal_notes'  => 'Private',
		'internal_scores' => array( 'score' => 99 ),
	)
);
zenith_consult_assert( isset( $public['summary'] ) && ! isset( $public['connect_post_id'] ) && ! isset( $public['internal_notes'] ), 'public projection hides internal fields' );

$brief = Zenith_Consultation_Brief::plain(
	$repo->find_by_reference( $reference ),
	$repo->sessions_for( (int) $repo->find_by_reference( $reference )['id'] ),
	$repo->interactions_for( (int) $repo->find_by_reference( $reference )['id'] )
);
zenith_consult_assert( false !== strpos( $brief, $reference ), 'brief includes the consultation reference' );
zenith_consult_assert( false !== strpos( $brief, 'TOOLS COMPLETED' ), 'brief lists completed tools' );
zenith_consult_assert( false === strpos( $brief, 'internal_notes' ), 'brief does not include consultant notes' );

if ( class_exists( 'Zenith_Zoho_Tools_Rate_Limiter' ) ) {
	zenith_consult_assert( Zenith_Zoho_Tools_Rate_Limiter::is_limited( 30, 30 ), 'rate limiter blocks the 31st request' );
}

echo "\n";
if ( $failed > 0 ) {
	echo "{$failed} consultation test(s) failed.\n";
	exit( 1 );
}
echo "All consultation tests passed.\n";
exit( 0 );
