<?php
/**
 * Plugin Name:       Zenith Zoho Tools
 * Plugin URI:        https://zenithinnovations.net/zoho-consultancy-plans/
 * Description:       Interactive Zoho tools for Zenith Innovations — Consultation Calculator, Zoho Health Check, Automation Opportunity Finder, Zoho Integration Finder, and Zoho Agent MCP Setup Planner. Shortcodes: [zenith_zoho_calculator] [zenith_zoho_health_check] [zenith_zoho_automation_finder] [zenith_zoho_integration_finder] [zenith_zoho_agent_mcp_planner]
 * Version:           1.5.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Zenith Innovations
 * Author URI:        https://zenithinnovations.net/
 * License:           GPL-2.0-or-later
 * Text Domain:       zenith-zoho-tools
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZENITH_ZOHO_TOOLS_VERSION', '1.5.0' );
define( 'ZENITH_ZOHO_TOOLS_FILE', __FILE__ );
define( 'ZENITH_ZOHO_TOOLS_PATH', plugin_dir_path( __FILE__ ) );
define( 'ZENITH_ZOHO_TOOLS_URL', plugin_dir_url( __FILE__ ) );

// Shared core.
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/class-plugin.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/class-rest-api.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/class-admin.php';

// Consultation Calculator.
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/calculator/interface-requirement-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/calculator/class-rule-based-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/calculator/class-recommendation-engine.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/calculator/class-calculator.php';

// Zoho Health Check.
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/health-check/interface-health-check-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/health-check/class-rule-based-health-check-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/health-check/class-health-check.php';

// Zoho Integration Finder.
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/class-rate-limiter.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/integration-finder/class-integration-config.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/integration-finder/interface-integration-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/integration-finder/class-rule-based-integration-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/integration-finder/class-integration-finder.php';

// Zoho Agent MCP Setup Planner.
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/agent-mcp-planner/class-agent-mcp-config.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/agent-mcp-planner/interface-agent-mcp-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/agent-mcp-planner/class-rule-based-agent-mcp-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/agent-mcp-planner/class-agent-mcp-planner.php';

require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/consultation/bootstrap.php';

// Zoho Automation Opportunity Finder.
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/automation-finder/interface-automation-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/automation-finder/class-rule-based-automation-analyzer.php';
require_once ZENITH_ZOHO_TOOLS_PATH . 'includes/automation-finder/class-automation-finder.php';

/**
 * Bootstrap the plugin.
 *
 * @return Zenith_Zoho_Tools
 */
function zenith_zoho_tools() {
	return Zenith_Zoho_Tools::instance();
}

zenith_zoho_tools();

register_activation_hook( __FILE__, array( 'Zenith_Zoho_Tools', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Zenith_Consultation_Retention', 'unschedule' ) );
