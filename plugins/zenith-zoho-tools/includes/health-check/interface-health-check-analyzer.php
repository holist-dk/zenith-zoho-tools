<?php
/**
 * Health Check analyzer contract.
 *
 * Future AI analyzers implement this without changing deterministic scoring rules.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Zenith_Health_Check_Analyzer_Interface {

	/**
	 * Select adaptive questions for the assessment.
	 *
	 * @param array $answers Partial answers submitted so far.
	 * @return array
	 */
	public function select_questions( array $answers = array() );

	/**
	 * Analyze answers and return dimensions, level, opportunities, services.
	 *
	 * @param array $answers Sanitized answers.
	 * @return array
	 */
	public function analyze( array $answers );
}
