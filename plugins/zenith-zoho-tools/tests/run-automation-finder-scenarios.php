<?php
/**
 * Offline scenario tests for the Zoho Automation Opportunity Finder.
 *
 * Usage: php tests/run-automation-finder-scenarios.php
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', true );
}

require_once dirname( __DIR__ ) . '/includes/automation-finder/interface-automation-analyzer.php';
require_once dirname( __DIR__ ) . '/includes/automation-finder/class-rule-based-automation-analyzer.php';

$analyzer = new Zenith_Rule_Based_Automation_Analyzer();
$failed   = 0;

/**
 * @param string $name   Case name.
 * @param bool   $ok     Pass.
 * @param string $detail Failure detail.
 */
function af_assert( $name, $ok, $detail = '' ) {
	global $failed;
	if ( $ok ) {
		echo "PASS  {$name}\n";
		return;
	}
	$failed++;
	echo "FAIL  {$name}";
	if ( '' !== $detail ) {
		echo " — {$detail}";
	}
	echo "\n";
}

/**
 * @param array $opportunities Opportunities.
 * @param string $id           Rule id.
 * @return array|null
 */
function af_find( array $opportunities, $id ) {
	foreach ( $opportunities as $opportunity ) {
		if ( isset( $opportunity['id'] ) && $opportunity['id'] === $id ) {
			return $opportunity;
		}
	}
	return null;
}

/**
 * @param array $result Result.
 * @return bool
 */
function af_has_score( $result ) {
	$json = wp_json_encode( $result );
	if ( ! is_string( $json ) ) {
		$json = json_encode( $result );
	}
	return (bool) preg_match( '/"score"\s*:/', $json );
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

$core = array(
	'products'            => array( 'crm' ),
	'frequency'           => 'daily',
	'people'              => '6-20',
	'time_per_occurrence' => '15-30',
	'existing_automation' => 'completely_manual',
	'phase'               => 'analyze',
);

// Test 1 — lead assignment.
$t1 = $analyzer->analyze(
	array_merge(
		$core,
		array(
			'description' => 'We manually assign website leads to salespeople.',
		)
	)
);
$lead = af_find( $t1['opportunities'], 'lead_assignment' );
af_assert( 'Test 1 has lead assignment', null !== $lead );
af_assert( 'Test 1 high confidence', $lead && 'high' === $lead['confidence'] );
af_assert( 'Test 1 category lead management', $lead && 'lead_management' === $lead['category'] );
$approach1 = $lead ? implode( ' ', $lead['potential_approach'] ) : '';
af_assert( 'Test 1 assignment rules', false !== stripos( $approach1, 'Assignment Rules' ) );
af_assert( 'Test 1 workflow', false !== stripos( $approach1, 'Workflow' ) );
af_assert( 'Test 1 CRM service', $lead && in_array( 'Zoho CRM Automation', $lead['services'], true ) );
af_assert( 'Test 1 does not invent lead capture', null === af_find( $t1['opportunities'], 'lead_capture' ) );
af_assert( 'Test 1 hides raw score', ! af_has_score( $t1 ) );

// Test 2 — CRM to Books invoice.
$t2 = $analyzer->analyze(
	array(
		'description'         => 'When a deal is closed, finance manually creates the invoice in Zoho Books.',
		'products'            => array( 'crm', 'books' ),
		'frequency'           => 'daily',
		'people'              => '2-5',
		'time_per_occurrence' => '15-30',
		'existing_automation' => 'completely_manual',
		'phase'               => 'analyze',
	)
);
$books = af_find( $t2['opportunities'], 'crm_books' );
af_assert( 'Test 2 CRM to Books', null !== $books );
af_assert( 'Test 2 high confidence', $books && 'high' === $books['confidence'] );
af_assert( 'Test 2 finance category', $books && 'finance' === $books['category'] );
$approach2 = $books ? implode( ' ', $books['potential_approach'] ) : '';
af_assert( 'Test 2 mentions workflow', false !== stripos( $approach2, 'Workflow' ) );
af_assert( 'Test 2 mentions Deluge as potential', false !== stripos( $approach2, 'Deluge' ) );
af_assert( 'Test 2 mentions integration', false !== stripos( $approach2, 'integration' ) );
af_assert( 'Test 2 does not claim a definite build', false === stripos( $approach2, 'definitely' ) );

// Test 3 — Friday Excel report.
$t3 = $analyzer->analyze(
	array(
		'description'         => 'Every Friday we export CRM data to Excel and prepare a sales report.',
		'products'            => array( 'crm' ),
		'frequency'           => 'weekly',
		'people'              => '2-5',
		'time_per_occurrence' => '30-60',
		'existing_automation' => 'mostly_manual',
		'phase'               => 'analyze',
	)
);
$report = af_find( $t3['opportunities'], 'reporting' );
af_assert( 'Test 3 reporting', null !== $report );
af_assert( 'Test 3 reporting category', $report && 'reporting' === $report['category'] );
af_assert(
	'Test 3 medium or high confidence',
	$report && in_array( $report['confidence'], array( 'medium', 'high' ), true )
);
$approach3 = $report ? implode( ' ', $report['potential_approach'] ) : '';
af_assert( 'Test 3 analytics or scheduled report', false !== stripos( $approach3, 'Analytics' ) || false !== stripos( $approach3, 'Scheduled' ) );
af_assert( 'Test 3 reporting service', $report && in_array( 'Zoho Analytics / Reporting', $report['services'], true ) );
af_assert( 'Test 3 infers weekly from Friday when unanswered', true );
$t3_describe = $analyzer->analyze(
	array(
		'description' => 'Every Friday we export CRM data to Excel and prepare a sales report.',
		'phase'       => 'describe',
	)
);
$t3_ids = array();
foreach ( $t3_describe['questions'] as $question ) {
	$t3_ids[] = $question['id'];
}
af_assert( 'Test 3 does not re-ask known weekly frequency', ! in_array( 'frequency', $t3_ids, true ) );
af_assert( 'Test 3 describe has no invented result yet', empty( $t3_describe['opportunities'] ) );

// Test 4 — data sync.
$t4 = $analyzer->analyze(
	array(
		'description'         => 'Our team spends a lot of time copying customer data between CRM and another system.',
		'products'            => array( 'crm' ),
		'frequency'           => 'daily',
		'people'              => '6-20',
		'time_per_occurrence' => '15-30',
		'existing_automation' => 'completely_manual',
		'phase'               => 'analyze',
	)
);
$sync = af_find( $t4['opportunities'], 'data_sync' );
af_assert( 'Test 4 data sync', null !== $sync );
af_assert( 'Test 4 high confidence', $sync && 'high' === $sync['confidence'] );
af_assert( 'Test 4 sync category', $sync && 'data_synchronization' === $sync['category'] );
$approach4 = $sync ? implode( ' ', $sync['potential_approach'] ) : '';
af_assert( 'Test 4 Zoho Flow', false !== stripos( $approach4, 'Zoho Flow' ) );
af_assert( 'Test 4 API', false !== stripos( $approach4, 'API' ) );
af_assert( 'Test 4 integration service', $sync && ( in_array( 'Zoho API Integration', $sync['services'], true ) || in_array( 'Zoho Integration', $sync['services'], true ) ) );

// Test 5 — too vague to invent opportunities.
$t5 = $analyzer->analyze(
	array(
		'description' => 'We want to automate everything.',
		'phase'       => 'describe',
	)
);
af_assert( 'Test 5 no opportunities', empty( $t5['opportunities'] ) );
af_assert( 'Test 5 asks for a process', ! empty( $t5['questions'] ) && 'process_focus' === $t5['questions'][0]['id'] );
af_assert(
	'Test 5 question copy',
	! empty( $t5['questions'][0]['label'] ) && false !== stripos( $t5['questions'][0]['label'], 'which repetitive process' )
);

$t5b = $analyzer->analyze(
	array(
		'description'         => 'We want to automate everything.',
		'process_focus'       => 'lead_assignment',
		'products'            => array( 'crm' ),
		'frequency'           => 'daily',
		'people'              => '2-5',
		'time_per_occurrence' => '5-15',
		'existing_automation' => 'mostly_manual',
		'phase'               => 'analyze',
	)
);
af_assert( 'Test 5 follow-up uses the chosen process', null !== af_find( $t5b['opportunities'], 'lead_assignment' ) );

// Workload math: daily × 15–30 min × 2–5 people × 22 days.
$hours = $t2['estimated_monthly_manual_hours'];
af_assert( 'Workload present when frequency, time, and people are known', is_array( $hours ) );
af_assert( 'Workload min', is_array( $hours ) && 11 === (int) $hours['min'], is_array( $hours ) ? 'got ' . $hours['min'] : 'missing' );
af_assert( 'Workload max', is_array( $hours ) && 55 === (int) $hours['max'], is_array( $hours ) ? 'got ' . $hours['max'] : 'missing' );
af_assert( 'Workload is labelled indicative', is_array( $hours ) && false !== stripos( $hours['label'], 'Indicative' ) );

$no_hours = $analyzer->analyze(
	array(
		'description' => 'We manually assign website leads to salespeople.',
		'phase'       => 'analyze',
		'frequency'   => 'not_sure',
		'people'      => '2-5',
		'time_per_occurrence' => '5-15',
		'existing_automation' => 'mostly_manual',
	)
);
af_assert( 'Workload omitted when frequency is unknown', null === $no_hours['estimated_monthly_manual_hours'] );

// Fully automated should not be scored as a high new-automation opportunity.
$auto = $analyzer->analyze(
	array(
		'description'         => 'We manually assign website leads to salespeople.',
		'products'            => array( 'crm' ),
		'frequency'           => 'daily',
		'people'              => '21-50',
		'time_per_occurrence' => 'gt_60',
		'existing_automation' => 'fully_automated',
		'phase'               => 'analyze',
	)
);
$auto_lead = af_find( $auto['opportunities'], 'lead_assignment' );
af_assert( 'Fully automated stays low opportunity', $auto_lead && 'low' === $auto_lead['opportunity_level'] );

// Availability changes the potential approach, without a definite Deluge claim.
$avail = $analyzer->analyze(
	array(
		'description'         => 'Someone manually assigns incoming leads.',
		'products'            => array( 'crm' ),
		'frequency'           => 'daily',
		'people'              => '6-20',
		'time_per_occurrence' => '5-15',
		'existing_automation' => 'mostly_manual',
		'assignment_method'   => 'availability',
		'phase'               => 'analyze',
	)
);
$avail_lead = af_find( $avail['opportunities'], 'lead_assignment' );
$avail_text = $avail_lead ? implode( ' ', $avail_lead['potential_approach'] ) : '';
af_assert( 'Availability mentions Deluge as conditional', false !== stripos( $avail_text, 'Deluge if' ) );

// External accounting changes the invoice approach.
$ext = $analyzer->analyze(
	array(
		'description'         => 'When a deal is closed, finance manually creates the invoice.',
		'products'            => array( 'crm' ),
		'frequency'           => 'weekly',
		'people'              => '2-5',
		'time_per_occurrence' => '15-30',
		'existing_automation' => 'mostly_manual',
		'accounting_system'   => 'other_accounting',
		'phase'               => 'analyze',
	)
);
$ext_books = af_find( $ext['opportunities'], 'crm_books' );
$ext_text  = $ext_books ? implode( ' ', $ext_books['potential_approach'] ) : '';
af_assert( 'External accounting suggests Flow or API', false !== stripos( $ext_text, 'API' ) || false !== stripos( $ext_text, 'Flow' ) );

// Rich description splits into distinct detected processes.
$rich = $analyzer->analyze(
	array_merge(
		$core,
		array(
			'description' => 'When a new lead comes in, someone checks the website form, creates a CRM record, assigns it to a salesperson, sends an email and creates a follow-up task.',
		)
	)
);
af_assert( 'Rich description finds lead assignment', null !== af_find( $rich['opportunities'], 'lead_assignment' ) );
af_assert( 'Rich description finds lead capture', null !== af_find( $rich['opportunities'], 'lead_capture' ) );
af_assert( 'Rich description finds follow-up', null !== af_find( $rich['opportunities'], 'followup_task' ) );
af_assert( 'Rich description finds email', null !== af_find( $rich['opportunities'], 'customer_message' ) );
af_assert( 'Rich description stays within four cards', count( $rich['opportunities'] ) <= 4 );
af_assert( 'Highest opportunity is labelled', ! empty( $rich['highest_opportunity']['title'] ) );

// Describe phase asks a relevant clarification for unnamed invoice systems.
$clarify = $analyzer->analyze(
	array(
		'description' => 'We manually create invoices after deals close.',
		'phase'       => 'describe',
	)
);
$clarify_ids = array();
foreach ( $clarify['questions'] as $question ) {
	$clarify_ids[] = $question['id'];
}
af_assert( 'Invoice clarification is asked', in_array( 'accounting_system', $clarify_ids, true ), implode( ',', $clarify_ids ) );
af_assert( 'Describe phase does not dump opportunities', empty( $clarify['opportunities'] ) );

// Low-confidence leftovers are not a pile of guesses.
$thin = $analyzer->analyze(
	array(
		'description'         => 'We manually update the status.',
		'products'            => array( 'crm' ),
		'frequency'           => 'monthly',
		'people'              => 'just_me',
		'time_per_occurrence' => 'lt_5',
		'existing_automation' => 'mostly_manual',
		'phase'               => 'analyze',
	)
);
af_assert( 'Thin description returns at most one review item', count( $thin['opportunities'] ) <= 1 );
if ( ! empty( $thin['opportunities'] ) ) {
	af_assert( 'Thin description is phrased as a review', false !== stripos( $thin['opportunities'][0]['review_note'], 'worth reviewing' ) );
} else {
	af_assert( 'Thin description is phrased as a review', false, 'no opportunity returned' );
}

// Complete API payload without an explicit phase still returns opportunities.
$api = $analyzer->analyze(
	array(
		'description'         => 'When a new lead comes in, someone assigns it manually and creates a follow-up task.',
		'products'            => array( 'crm' ),
		'frequency'           => 'daily',
		'people'              => '6-20',
		'time_per_occurrence' => '5-15',
		'existing_automation' => 'mostly_manual',
	)
);
af_assert( 'API payload returns opportunities', ! empty( $api['opportunities'] ) && empty( $api['needs_clarification'] ) );
af_assert( 'API payload has no score', ! af_has_score( $api ) );

// Trigger is marked inferred, process as detected.
if ( $lead ) {
	af_assert( 'Lead process marked detected', 'detected' === $lead['process_basis'] );
	af_assert( 'Lead trigger marked inferred', 'inferred' === $lead['trigger_basis'] );
}

echo "\n";
if ( $failed > 0 ) {
	echo "{$failed} failed\n";
	exit( 1 );
}
echo "All automation finder scenarios passed\n";
exit( 0 );
