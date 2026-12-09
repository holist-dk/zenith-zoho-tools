<?php
/**
 * Integration analyzer contract.
 *
 * IntegrationAnalyzerInterface — a future AiIntegrationAnalyzer can implement
 * this without changing the REST response or the frontend.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Zenith_Integration_Analyzer_Interface {

	/**
	 * Analyze a description and optional answers.
	 *
	 * @param array $input Description, answers, and phase.
	 * @return array Public response. Must not include numeric scores.
	 */
	public function analyze( array $input );
}

if ( ! interface_exists( 'IntegrationAnalyzerInterface' ) ) {
	class_alias( 'Zenith_Integration_Analyzer_Interface', 'IntegrationAnalyzerInterface' );
}
