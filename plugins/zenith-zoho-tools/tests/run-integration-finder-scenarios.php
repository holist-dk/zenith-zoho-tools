<?php
/**
 * Offline scenarios for the Zoho Integration Finder.
 *
 * Usage: php tests/run-integration-finder-scenarios.php
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', true );
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $str ) ) );
	}
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) {
		return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $str ) ) );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-rate-limiter.php';
require_once dirname( __DIR__ ) . '/includes/integration-finder/class-integration-config.php';
require_once dirname( __DIR__ ) . '/includes/integration-finder/interface-integration-analyzer.php';
require_once dirname( __DIR__ ) . '/includes/integration-finder/class-rule-based-integration-analyzer.php';

$analyzer = new Zenith_Rule_Based_Integration_Analyzer();
$failed   = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message Message.
 */
function zenith_if_assert( $condition, $message ) {
	global $failed;
	if ( $condition ) {
		echo "  PASS  {$message}\n";
		return;
	}
	$failed++;
	echo "  FAIL  {$message}\n";
}

/**
 * @param array $value Value.
 * @param array $needles Needles.
 * @return bool
 */
function zenith_if_has_all( $value, array $needles ) {
	$haystack = strtolower( zenith_if_flatten( $value ) );
	foreach ( $needles as $needle ) {
		if ( false === strpos( $haystack, strtolower( $needle ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * @param mixed $value Value.
 * @return string
 */
function zenith_if_flatten( $value ) {
	if ( is_array( $value ) ) {
		$parts = array();
		foreach ( $value as $item ) {
			$parts[] = zenith_if_flatten( $item );
		}
		return implode( ' ', $parts );
	}
	return (string) $value;
}

/**
 * @param array $value Value.
 * @param array $banned Keys.
 * @return bool
 */
function zenith_if_has_key( $value, array $banned ) {
	if ( ! is_array( $value ) ) {
		return false;
	}
	foreach ( $value as $key => $item ) {
		if ( in_array( $key, $banned, true ) ) {
			return true;
		}
		if ( zenith_if_has_key( $item, $banned ) ) {
			return true;
		}
	}
	return false;
}

function zenith_if_assess( $analyzer, $description, array $answers = array() ) {
	return $analyzer->analyze(
		array(
			'description' => $description,
			'answers'     => $answers,
			'phase'       => 'assess',
		)
	);
}

echo "Integration Finder scenarios\n";

$cases = array(
	array(
		'name'        => 'Test 1 website form to Zoho CRM',
		'description' => 'I want website form submissions to create leads in Zoho CRM.',
		'checks'      => function ( $inspect, $result ) {
			zenith_if_assert( in_array( 'website', $inspect['systems'], true ) && in_array( 'zoho_crm', $inspect['systems'], true ), 'detects Website and Zoho CRM' );
			zenith_if_assert( zenith_if_has_all( $inspect['flows'], array( 'Website', 'Zoho CRM', '→' ) ), 'flow is Website → Zoho CRM. Actual: ' . implode( ' | ', $inspect['flows'] ) );
			zenith_if_assert( in_array( 'leads', $inspect['data_types'], true ), 'data includes leads' );
			zenith_if_assert( 'one_way' === $inspect['direction'], 'direction is one-way. Actual: ' . $inspect['direction'] );
			zenith_if_assert( 'simple' === $inspect['complexity'], 'complexity is simple. Actual: ' . $inspect['complexity'] . ' (' . $inspect['complexity_score'] . ')' );
			zenith_if_assert( 'crm' === $result['assessment']['opportunities'][0]['category'], 'category is CRM' );
			$approach = $result['assessment']['opportunities'][0]['approach'];
			zenith_if_assert( zenith_if_has_all( $approach, array( 'webhook', 'api' ) ), 'approach mentions webhook and API. Actual: ' . $approach );
			zenith_if_assert( false !== stripos( $approach, 'connector' ) || false !== stripos( $approach, 'native' ), 'mentions a native connector where applicable' );
		},
	),
	array(
		'name'        => 'Test 2 CRM deal to Books invoice',
		'description' => 'When a deal is closed in Zoho CRM, create an invoice in Zoho Books.',
		'checks'      => function ( $inspect, $result ) {
			zenith_if_assert( zenith_if_has_all( $inspect['flows'], array( 'Zoho CRM', 'Zoho Books', '→' ) ), 'flow is Zoho CRM → Zoho Books. Actual: ' . implode( ' | ', $inspect['flows'] ) );
			zenith_if_assert( zenith_if_has_all( $inspect['data_labels'], array( 'Deals', 'Customers', 'Invoices' ) ), 'data includes deals, customers, invoices. Actual: ' . implode( ', ', $inspect['data_labels'] ) );
			zenith_if_assert( 'status_change' === $inspect['trigger'], 'trigger is a status change. Actual: ' . $inspect['trigger'] );
			zenith_if_assert( in_array( $inspect['complexity'], array( 'simple', 'moderate' ), true ), 'complexity is simple or moderate. Actual: ' . $inspect['complexity'] );
			$approach = $result['assessment']['opportunities'][0]['approach'];
			zenith_if_assert( false !== stripos( $approach, 'Native Zoho integration' ), 'mentions native Zoho integration' );
			zenith_if_assert( false !== stripos( $approach, 'Deluge' ), 'mentions Deluge where needed' );
		},
	),
	array(
		'name'        => 'Test 3 Shopify and Zoho CRM sync',
		'description' => 'We use Shopify and Zoho CRM and want customers and orders synchronized.',
		'checks'      => function ( $inspect, $result ) {
			zenith_if_assert( 'two_way' === $inspect['direction'], 'direction is two-way' );
			zenith_if_assert( zenith_if_has_all( $inspect['flows'], array( 'Shopify', 'Zoho CRM', '↔' ) ), 'flow is Shopify ↔ Zoho CRM. Actual: ' . implode( ' | ', $inspect['flows'] ) );
			zenith_if_assert( in_array( 'contacts', $inspect['data_types'], true ) && in_array( 'orders', $inspect['data_types'], true ), 'data includes customers and orders' );
			zenith_if_assert( 'moderate' === $inspect['complexity'], 'complexity is moderate. Actual: ' . $inspect['complexity'] . ' (' . $inspect['complexity_score'] . ')' );
			$approach = $result['assessment']['opportunities'][0]['approach'];
			zenith_if_assert( zenith_if_has_all( $approach, array( 'Zoho Flow', 'API', 'webhook' ) ), 'approach includes Flow, API, and webhook. Actual: ' . $approach );
		},
	),
	array(
		'name'        => 'Test 4 custom Laravel application',
		'description' => 'We have our own Laravel application and need customer data synchronized with Zoho CRM.',
		'checks'      => function ( $inspect, $result ) {
			zenith_if_assert( in_array( 'custom_application', $inspect['systems'], true ) && in_array( 'zoho_crm', $inspect['systems'], true ), 'detects a custom application and Zoho CRM' );
			zenith_if_assert( 'two_way' === $inspect['direction'], 'direction is two-way' );
			zenith_if_assert( zenith_if_has_all( $inspect['flows'], array( 'Custom Application', 'Zoho CRM', '↔' ) ), 'flow is Custom Application ↔ Zoho CRM. Actual: ' . implode( ' | ', $inspect['flows'] ) );
			zenith_if_assert( in_array( $inspect['complexity'], array( 'moderate', 'complex' ), true ), 'complexity is moderate or complex. Actual: ' . $inspect['complexity'] . ' (' . $inspect['complexity_score'] . ')' );
			$approach = $result['assessment']['opportunities'][0]['approach'];
			zenith_if_assert( zenith_if_has_all( $approach, array( 'REST API', 'webhook', 'middleware' ) ), 'approach includes API, webhook, and middleware. Actual: ' . $approach );
		},
	),
	array(
		'name'        => 'Test 5 Stripe payments update CRM',
		'description' => 'We want Stripe payments to update CRM deals.',
		'checks'      => function ( $inspect, $result ) {
			zenith_if_assert( in_array( 'stripe', $inspect['systems'], true ) && in_array( 'zoho_crm', $inspect['systems'], true ), 'detects Stripe and Zoho CRM' );
			zenith_if_assert( zenith_if_has_all( $inspect['flows'], array( 'Stripe', 'Zoho CRM', '→' ) ), 'flow is Stripe → Zoho CRM. Actual: ' . implode( ' | ', $inspect['flows'] ) );
			zenith_if_assert( 'payment' === $inspect['trigger'], 'trigger is a payment event. Actual: ' . $inspect['trigger'] );
			$approach = $result['assessment']['opportunities'][0]['approach'];
			zenith_if_assert( zenith_if_has_all( $approach, array( 'Stripe', 'webhook', 'API', 'Deluge' ) ), 'approach is a Stripe webhook with API or Deluge. Actual: ' . $approach );
		},
	),
	array(
		'name'        => 'Test 6 many systems stay synchronized',
		'description' => 'We have CRM, Books, Shopify, Stripe and our own application and everything needs to stay synchronized.',
		'checks'      => function ( $inspect, $result ) {
			zenith_if_assert( count( $inspect['systems'] ) >= 5, 'detects multiple systems. Actual: ' . implode( ', ', $inspect['labels'] ) );
			zenith_if_assert( 'advanced' === $inspect['complexity'], 'complexity is advanced. Actual: ' . $inspect['complexity'] . ' (' . $inspect['complexity_score'] . ')' );
			zenith_if_assert( count( $result['assessment']['data_flows'] ) >= 2, 'shows multiple data flows' );
			$text = zenith_if_flatten( $result['assessment'] );
			zenith_if_assert( zenith_if_has_all( $text, array( 'middleware', 'Zoho Flow', 'API' ) ), 'recommends an architecture rather than one connector' );
			zenith_if_assert( false !== stripos( $text, 'technical discovery' ), 'recommends technical discovery' );
			zenith_if_assert( ! empty( $result['assessment']['discovery_questions'] ), 'includes discovery questions' );
		},
	),
	array(
		'name'        => 'Test 7 vague request does not invent an integration',
		'description' => "I don't know. I just need my systems connected.",
		'checks'      => function ( $inspect, $result ) use ( $analyzer ) {
			$planned = $analyzer->analyze(
				array(
					'description' => "I don't know. I just need my systems connected.",
					'phase'       => 'analyze',
				)
			);
			$ids = array();
			foreach ( $planned['questions'] as $question ) {
				$ids[] = $question['id'];
			}
			zenith_if_assert( in_array( 'systems', $ids, true ), 'asks which systems are involved. Actual questions: ' . implode( ', ', $ids ) );
			zenith_if_assert( empty( $inspect['systems'] ), 'does not invent systems' );
			zenith_if_assert( empty( $result['assessment']['opportunities'] ), 'does not invent an integration' );
			zenith_if_assert( zenith_if_has_all( $result['assessment']['discovery_questions'], array( 'Which systems are you currently using?' ) ), 'asks which systems during discovery' );
			zenith_if_assert( false !== stripos( $result['assessment']['consultant_note'], 'technical consultant' ), 'low confidence is not presented as fact' );
		},
	),
);

foreach ( $cases as $case ) {
	echo "\n{$case['name']}\n";
	$inspect = $analyzer->inspect( array( 'description' => $case['description'], 'phase' => 'assess' ) );
	$result  = zenith_if_assess( $analyzer, $case['description'] );
	zenith_if_assert( ! empty( $result['success'] ), 'assessment succeeds' );
	zenith_if_assert( ! zenith_if_has_key( $result, array( 'complexity_score', 'score', 'weights' ) ), 'numeric score is not exposed' );
	$flat = strtolower( zenith_if_flatten( $result ) );
	foreach ( array( 'this will work', 'definitely be integrated', 'guaranteed', 'fully automated', 'no development required' ) as $banned ) {
		zenith_if_assert( false === strpos( $flat, $banned ), 'does not say "' . $banned . '"' );
	}
	$case['checks']( $inspect, $result );
}

echo "\nDetection\n";
$detection = array(
	'Zoho CRM'     => array( 'Sync contacts in Zoho CRM.', 'zoho_crm' ),
	'Zoho Books'   => array( 'Create invoices in Zoho Books from sales.', 'zoho_books' ),
	'Shopify'      => array( 'Shopify orders should be reviewed.', 'shopify' ),
	'Stripe'       => array( 'Stripe payments need a home in our records.', 'stripe' ),
	'WordPress'    => array( 'WordPress form submissions should create leads in Zoho CRM.', 'wordpress' ),
	'QuickBooks'   => array( 'Keep QuickBooks and Zoho CRM customers synchronized.', 'quickbooks' ),
	'Xero'         => array( 'Send invoices from Xero to Zoho CRM each week.', 'xero' ),
	'WooCommerce'  => array( 'WooCommerce orders should go into Zoho CRM.', 'woocommerce' ),
	'Custom API'   => array( 'Our custom API needs to push records into Zoho CRM every day.', 'custom_api' ),
);
foreach ( $detection as $label => $spec ) {
	$inspect = $analyzer->inspect( array( 'description' => $spec[0], 'phase' => 'assess' ) );
	$found   = in_array( $spec[1], $inspect['systems'], true ) || in_array( $spec[1], $inspect['signals'], true );
	zenith_if_assert( $found, $label . ' detected' );
}

echo "\nIntent\n";
$intents = array(
	'one-way'          => array( 'Create leads in Zoho CRM from the website.', 'direction', 'one_way' ),
	'two-way'          => array( 'Keep Zoho CRM and Zoho Books in sync.', 'direction', 'two_way' ),
	'webhook'          => array( 'Use a webhook when a Zoho CRM deal is created.', 'signals', 'webhook' ),
	'scheduled'        => array( 'Sync Zoho CRM contacts to Mailchimp every night.', 'frequency', 'scheduled' ),
	'record creation'  => array( 'When a record is created in Zoho CRM, add it to Zoho Books.', 'trigger', 'record_change' ),
	'status change'    => array( 'When a deal is closed in Zoho CRM, create an invoice in Zoho Books.', 'trigger', 'status_change' ),
	'payment'          => array( 'We want Stripe payments to update CRM deals.', 'trigger', 'payment' ),
	'synchronization'  => array( 'We need Shopify and Zoho CRM customers synchronized.', 'direction', 'two_way' ),
);
foreach ( $intents as $label => $spec ) {
	$inspect = $analyzer->inspect( array( 'description' => $spec[0], 'phase' => 'assess' ) );
	$actual  = $inspect[ $spec[1] ];
	if ( is_array( $actual ) ) {
		$ok = in_array( $spec[2], $actual, true );
	} else {
		$ok = $actual === $spec[2];
	}
	zenith_if_assert( $ok, $label . ' detected. Actual: ' . zenith_if_flatten( $actual ) );
}

echo "\nComplexity factors\n";
$pair = $analyzer->inspect( array( 'description' => 'Create Zoho Books invoices from Zoho CRM deals.', 'phase' => 'assess' ) );
$many = $analyzer->inspect( array( 'description' => 'We have CRM, Books, Shopify, Stripe and our own application and everything needs to stay synchronized.', 'phase' => 'assess' ) );
$one  = $analyzer->inspect( array( 'description' => 'Send Zoho CRM customers to Zoho Books.', 'phase' => 'assess' ) );
$two  = $analyzer->inspect( array( 'description' => 'Keep Zoho CRM and Zoho Books customers synchronized.', 'phase' => 'assess' ) );
$base = $analyzer->inspect( array( 'description' => 'Synchronize Shopify orders with Zoho CRM.', 'phase' => 'assess' ) );
$volume = $analyzer->inspect( array( 'description' => 'Synchronize Shopify orders with Zoho CRM for 100,000 records a month.', 'phase' => 'assess' ) );
$history = $analyzer->inspect( array( 'description' => 'Synchronize Zoho CRM and Zoho Books customers including historical records.', 'phase' => 'assess' ) );
$plain = $analyzer->inspect( array( 'description' => 'Synchronize Zoho CRM and Zoho Books customers.', 'phase' => 'assess' ) );
$transform = $analyzer->inspect( array( 'description' => 'Synchronize Zoho CRM and Zoho Books customers with data transformation.', 'phase' => 'assess' ) );
zenith_if_assert( $many['complexity_score'] > $pair['complexity_score'], 'multiple systems score higher than one pair' );
zenith_if_assert( $two['complexity_score'] > $one['complexity_score'], 'two-way scores higher than one-way' );
zenith_if_assert( $volume['complexity_score'] > $base['complexity_score'], 'high volume scores higher' );
zenith_if_assert( $history['complexity_score'] > $plain['complexity_score'], 'historical sync scores higher' );
zenith_if_assert( $transform['complexity_score'] > $plain['complexity_score'], 'transformation scores higher' );
$custom = $analyzer->inspect( array( 'description' => 'Our custom API needs to push records into Zoho CRM every day.', 'phase' => 'assess' ) );
$crm_only = $analyzer->inspect( array( 'description' => 'Push new contacts into Zoho CRM every day.', 'phase' => 'assess' ) );
zenith_if_assert( $custom['complexity_score'] > $crm_only['complexity_score'], 'custom API scores higher than CRM-only' );

echo "\nWorkload\n";
$work = $analyzer->inspect( array( 'description' => 'Our team copies 100 records/month into Zoho CRM and each record takes 5 minutes.', 'phase' => 'assess' ) );
zenith_if_assert( is_array( $work['workload'] ), 'workload is calculated only when time and volume are provided' );
zenith_if_assert( 500 === $work['workload']['minutes_per_month'], '500 minutes/month' );
zenith_if_assert( 8.3 === $work['workload']['hours_per_month'], 'about 8.3 hours/month' );
zenith_if_assert( false !== strpos( $work['workload']['note'], 'Actual effort may vary' ), 'workload is labelled as indicative' );
$missing = $analyzer->inspect( array( 'description' => 'Send website leads into Zoho CRM.', 'phase' => 'assess' ) );
zenith_if_assert( null === $missing['workload'], 'does not invent a workload' );

echo "\nSecurity\n";
$bad_json = $analyzer->prepare_input( 'not-an-array' );
zenith_if_assert( empty( $bad_json['ok'] ), 'rejects a non-array payload' );
$missing_desc = $analyzer->prepare_input( array( 'answers' => array() ) );
zenith_if_assert( empty( $missing_desc['ok'] ), 'rejects a missing description' );
$array_desc = $analyzer->prepare_input( array( 'description' => array( 'nope' ) ) );
zenith_if_assert( empty( $array_desc['ok'] ), 'rejects an unexpected description type' );
$long = $analyzer->prepare_input( array( 'description' => str_repeat( 'a', 2001 ) ) );
zenith_if_assert( empty( $long['ok'] ), 'rejects an excessive description' );
$answers = $analyzer->prepare_input( array( 'description' => 'Connect the website to Zoho CRM for new leads today.', 'answers' => 'nope' ) );
zenith_if_assert( empty( $answers['ok'] ), 'rejects answers that are not an object' );

$token = 'UNIQUE_TOKEN_SHOULD_NOT_LEAK';
$injected = $analyzer->analyze(
	array(
		'description' => '<script>' . $token . '</script> We want website leads to go into Zoho CRM for this security check.',
		'answers'     => array(
			'systems'       => array( 'DROP TABLE', '<script>alert(1)</script>', 'Zoho CRM' ),
			'data_types'    => array( array( 'leads' ), 'nope' ),
			'direction'     => '<b>one_way</b>',
			'systems_other' => '<img src=x onerror=alert(1)>',
		),
		'phase'       => 'assess',
	)
);
$encoded = json_encode( $injected );
zenith_if_assert( ! empty( $injected['success'] ), 'sanitized request still assesses' );
zenith_if_assert( false === strpos( $encoded, '<script' ), 'script tags are not returned' );
zenith_if_assert( false === strpos( $encoded, 'onerror=' ), 'event-handler markup is not returned' );
zenith_if_assert( false === strpos( $encoded, $token ), 'description text is not echoed' );
zenith_if_assert( false === strpos( $encoded, 'DROP TABLE' ), 'unknown ids are dropped' );
zenith_if_assert( ! zenith_if_has_key( $injected, array( 'complexity_score' ) ), 'score stays internal after hostile input' );

zenith_if_assert( Zenith_Zoho_Tools_Rate_Limiter::is_limited( 30, 30 ), 'rate limit blocks at the threshold' );
zenith_if_assert( ! Zenith_Zoho_Tools_Rate_Limiter::is_limited( 29, 30 ), 'rate limit still allows the 30th request' );

echo "\nREST contract\n";
$contract = $analyzer->analyze(
	array(
		'description' => 'When a deal closes in Zoho CRM, create an invoice in Zoho Books and update the customer after payment.',
		'answers'     => array(
			'systems'    => array( 'Zoho CRM', 'Zoho Books' ),
			'data_types' => array( 'Deals', 'Invoices', 'Payments' ),
			'direction'  => 'one_way',
			'trigger'    => 'status_change',
			'volume'     => '100_1000',
		),
		'phase'       => 'assess',
	)
);
zenith_if_assert( ! empty( $contract['success'] ) && isset( $contract['assessment']['complexity'] ), 'example payload returns an assessment' );
zenith_if_assert( in_array( 'Zoho CRM', $contract['assessment']['systems'], true ) && in_array( 'Zoho Books', $contract['assessment']['systems'], true ), 'example payload keeps the named systems' );
zenith_if_assert( ! zenith_if_has_key( $contract, array( 'complexity_score' ) ), 'example payload hides the score' );

echo "\nQuestion adaptation\n";
$clear = $analyzer->analyze( array( 'description' => 'When a deal is closed in Zoho CRM, create an invoice in Zoho Books.', 'phase' => 'analyze' ) );
$clear_ids = array();
foreach ( $clear['questions'] as $question ) {
	$clear_ids[] = $question['id'];
}
zenith_if_assert( ! in_array( 'systems', $clear_ids, true ), 'skips the systems question when both products are clear. Actual: ' . implode( ', ', $clear_ids ) );
$vague = $analyzer->analyze( array( 'description' => "I don't know. I just need my systems connected.", 'phase' => 'analyze' ) );
zenith_if_assert( null === $vague['assessment'], 'vague input does not return a finished assessment before questions' );

echo "\n";
if ( $failed > 0 ) {
	echo "FAILED {$failed} assertion(s)\n";
	exit( 1 );
}
echo "All integration finder assertions passed.\n";
exit( 0 );
