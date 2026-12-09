<?php
/**
 * Requirement analyzer contract.
 *
 * Future AI analyzers should implement this interface without changing the
 * frontend or the deterministic recommendation engine.
 *
 * @package Zenith_Zoho_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Zenith_Requirement_Analyzer_Interface {

	/**
	 * Analyze requirements and return scoring metadata + clarification questions.
	 *
	 * Expected return shape:
	 * [
	 *   'complexity_score' => int,
	 *   'estimated_hours'  => int,
	 *   'signals'          => string[],
	 *   'detected_apps'    => string[],
	 *   'questions'        => array[],
	 * ]
	 *
	 * @param array $input Sanitized calculator input.
	 * @return array
	 */
	public function analyze( array $input );
}
