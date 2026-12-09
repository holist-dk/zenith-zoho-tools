<?php
/**
 * Offline scenario tests for analyzer + recommendation engine.
 *
 * Usage: php tests/run-scenarios.php
 *
 * @package Zenith_Zoho_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', true );
}

// Minimal WP stubs used by included classes.
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}

require_once dirname( __DIR__ ) . '/includes/calculator/interface-requirement-analyzer.php';
require_once dirname( __DIR__ ) . '/includes/calculator/class-rule-based-analyzer.php';
require_once dirname( __DIR__ ) . '/includes/calculator/class-recommendation-engine.php';

$plans = array(
	'starter'    => array( 'name' => 'Starter', 'price' => 750, 'hours' => 24 ),
	'basic'      => array( 'name' => 'Basic', 'price' => 1900, 'hours' => 40 ),
	'standard'   => array( 'name' => 'Standard', 'price' => 3200, 'hours' => 60 ),
	'premium'    => array( 'name' => 'Premium', 'price' => 4800, 'hours' => 100 ),
	'enterprise' => array( 'name' => 'Enterprise', 'price' => null, 'hours' => null ),
);

$analyzer = new Zenith_Rule_Based_Requirement_Analyzer();
$engine   = new Zenith_Zoho_Recommendation_Engine( $plans );

/**
 * Run full estimate with optional clarification answers.
 *
 * @param array $input Input.
 * @return array
 */
function zenith_test_estimate( $analyzer, $engine, array $input ) {
	$analysis = $analyzer->analyze( $input );
	$result   = $engine->recommend( $analysis );
	$result['analysis'] = $analysis;
	return $result;
}

$scenarios = array(
	'A' => array(
		'label'    => 'Basic CRM configuration',
		'input'    => array(
			'requirements'  => 'I just need help configuring Zoho CRM and basic workflows.',
			'applications'  => array( 'crm' ),
			'customization' => 'configuration',
			'integration'   => false,
			'users'         => '1-5',
		),
		'expect'   => array( 'starter', 'basic' ),
	),
	'B' => array(
		'label'    => 'CRM customization + website integration',
		'input'    => array(
			'requirements'  => 'We need CRM customization, automation and integration with our website.',
			'applications'  => array( 'crm' ),
			'customization' => 'automation',
			'integration'   => true,
			'users'         => '6-20',
		),
		'expect'   => array( 'basic', 'standard' ),
	),
	'C' => array(
		'label'    => 'Multi-app Deluge + APIs',
		'input'    => array(
			'requirements'  => 'We use CRM, Books and Creator and need Deluge automation and several APIs.',
			'applications'  => array( 'crm', 'books', 'creator' ),
			'customization' => 'deluge',
			'integration'   => true,
			'users'         => '21-50',
		),
		'expect'   => array( 'standard', 'premium' ),
	),
	'D' => array(
		'label'    => 'Zoho One multi-department custom apps',
		'input'    => array(
			'requirements'  => 'We need a complete Zoho One implementation across multiple departments with custom applications and complex integrations.',
			'applications'  => array( 'zoho_one' ),
			'customization' => 'custom_app',
			'integration'   => true,
			'users'         => '100+',
		),
		'expect'   => array( 'premium', 'enterprise' ),
	),
);

$passed = 0;
$failed = 0;

echo "Zenith Zoho Calculator — scenario tests\n";
echo str_repeat( '-', 56 ) . "\n";

foreach ( $scenarios as $id => $scenario ) {
	$result  = zenith_test_estimate( $analyzer, $engine, $scenario['input'] );
	$plan    = $result['plan']['key'];
	$ok      = in_array( $plan, $scenario['expect'], true );
	$status  = $ok ? 'PASS' : 'FAIL';
	$hours   = $result['analysis']['estimated_hours'];
	$score   = $result['analysis']['complexity_score'];

	printf(
		"[%s] Scenario %s — %s\n  plan=%s (expected %s) hours=%d score=%d\n  signals: %s\n",
		$status,
		$id,
		$scenario['label'],
		$plan,
		implode( '|', $scenario['expect'] ),
		$hours,
		$score,
		implode( ', ', $result['signals'] )
	);

	if ( $ok ) {
		$passed++;
	} else {
		$failed++;
	}
}

// Clarification question selection smoke test.
$clarify = $analyzer->analyze(
	array(
		'requirements' => 'We want to improve reporting.',
	)
);
$q_count = count( $clarify['questions'] );
$q_ok    = $q_count >= 1 && $q_count <= 3;
printf(
	"[%s] Clarification questions — count=%d (expect 1–3)\n",
	$q_ok ? 'PASS' : 'FAIL',
	$q_count
);
if ( $q_ok ) {
	$passed++;
} else {
	$failed++;
}

echo str_repeat( '-', 56 ) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit( $failed ? 1 : 0 );
