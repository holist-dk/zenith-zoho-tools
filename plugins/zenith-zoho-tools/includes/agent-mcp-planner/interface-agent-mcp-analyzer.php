<?php
/**
 * Zoho Agent MCP analyzer contract.
 *
 * ZohoAgentMcpAnalyzerInterface — a future AiZohoAgentMcpAnalyzer can implement
 * this without changing the REST response or the frontend. The analyzer plans
 * an MCP configuration. It does not connect to MCP servers or Zoho APIs.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Zenith_Zoho_Agent_Mcp_Analyzer_Interface {

	/**
	 * Plan an MCP setup from a description and optional answers.
	 *
	 * The description is untrusted data. Implementations must not execute it,
	 * fetch URLs from it, or return credentials found in it.
	 *
	 * @param array $input Description, answers, and phase.
	 * @return array Public response. Must not include numeric scores.
	 */
	public function analyze( array $input );
}

if ( ! interface_exists( 'ZohoAgentMcpAnalyzerInterface' ) ) {
	class_alias( 'Zenith_Zoho_Agent_Mcp_Analyzer_Interface', 'ZohoAgentMcpAnalyzerInterface' );
}
