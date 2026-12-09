<?php
/**
 * Automation analyzer contract.
 *
 * This is the plugin's AutomationAnalyzerInterface. A future AI analyzer can
 * implement it and be swapped in through the zenith_zoho_automation_analyzer
 * filter. Deterministic validation and wording stay in the rule-based layer
 * until an AI result is explicitly merged and checked.
 *
 * Future pipeline (not active):
 * user description → AI extraction (trigger, conditions, actions, apps) →
 * potential method → deterministic validation → result.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Zenith_Automation_Analyzer_Interface {

	/**
	 * Turn a manual-process description into opportunities or clarification questions.
	 *
	 * @param array $input Sanitized finder input.
	 * @return array
	 */
	public function analyze( array $input );
}
