<?php
/**
 * Configuration for the Zoho Agent MCP Setup Planner.
 *
 * Products, capabilities, sensitivity, risk, permissions, confirmation,
 * controls, examples, and analytics live here so the analyzer stays
 * rule-driven and a future AI analyzer can reuse the same vocabulary.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Agent_Mcp_Config {

	/**
	 * @return int
	 */
	public static function description_min() {
		return 8;
	}

	/**
	 * @return int
	 */
	public static function description_max() {
		return 2000;
	}

	/**
	 * @return int
	 */
	public static function payload_max_bytes() {
		return 20000;
	}

	/**
	 * @return int
	 */
	public static function rate_limit() {
		return 30;
	}

	/**
	 * @return int
	 */
	public static function rate_window() {
		return 600;
	}

	/**
	 * @return string
	 */
	public static function disclaimer() {
		return 'This planner provides an indicative architecture and security planning checklist based on the information you provide. It does not verify the capabilities, permissions, security configuration, or availability of a specific MCP connector or Zoho environment. Validate the actual connector documentation, Zoho permissions, authentication method, API capabilities, and production configuration before deployment.';
	}

	/**
	 * @return string
	 */
	public static function credential_warning() {
		return 'Never paste API keys, passwords, OAuth client secrets, access tokens, private keys, or other credentials into this planner.';
	}

	/**
	 * Shown when the description appears to contain a secret value.
	 * The value itself is never included.
	 *
	 * @return string
	 */
	public static function credential_pasted_warning() {
		return 'Never provide API keys or secrets to the planner. Use a secure credential-management mechanism supported by the connector.';
	}

	/**
	 * @return array
	 */
	public static function analytics_events() {
		return array(
			'started'             => 'zoho_agent_mcp_planner_started',
			'question_answered'   => 'zoho_agent_mcp_planner_question_answered',
			'completed'           => 'zoho_agent_mcp_planner_completed',
			'high_risk_detected'  => 'zoho_agent_mcp_planner_high_risk_detected',
			'booking_clicked'     => 'zoho_agent_mcp_planner_booking_clicked',
			'example_clicked'     => 'zoho_agent_mcp_planner_example_clicked',
			'restarted'           => 'zoho_agent_mcp_planner_restarted',
		);
	}

	/**
	 * @return array
	 */
	public static function loading_messages() {
		return array(
			'Mapping Agent capabilities',
			'Identifying Zoho systems',
			'Planning MCP tools',
			'Reviewing access requirements',
			'Building security controls',
			'Preparing implementation checklist',
		);
	}

	/**
	 * @return array
	 */
	public static function examples() {
		return array(
			array(
				'id'    => 'crm_data_assistant',
				'label' => 'CRM Data Assistant',
				'text'  => 'I want an agent that can look up customer information in Zoho CRM and answer questions about contacts and accounts. It should not modify records.',
			),
			array(
				'id'    => 'sales_agent',
				'label' => 'Sales Agent',
				'text'  => 'The sales team should search customers, view deals, and create follow-up tasks in Zoho CRM.',
			),
			array(
				'id'    => 'customer_support',
				'label' => 'Customer Support Agent',
				'text'  => 'I want an agent that can find customers in Zoho CRM and create support tickets in Zoho Desk.',
			),
			array(
				'id'    => 'finance_assistant',
				'label' => 'Finance Assistant',
				'text'  => 'The agent should check invoices in Zoho Books. It should not change financial records unless a person approves the change.',
			),
			array(
				'id'    => 'read_only_reporting',
				'label' => 'Read-Only Reporting Agent',
				'text'  => 'I want an agent that can answer questions about our Zoho CRM and Zoho Analytics data but should not modify records.',
			),
			array(
				'id'    => 'multi_zoho',
				'label' => 'Multi-Zoho Agent',
				'text'  => 'Our agent should look up customers in Zoho CRM, check invoices in Zoho Books, and create support tickets in Zoho Desk.',
			),
		);
	}

	/**
	 * Zoho products the detector knows.
	 *
	 * explicit: named in the description, so the systems question can be skipped.
	 * inferred: added by the analyzer from objects such as deals or invoices.
	 * in_question: offered in the product question.
	 *
	 * @return array
	 */
	public static function products() {
		return array(
			array( 'id' => 'zoho_crm', 'label' => 'Zoho CRM', 'in_question' => true, 'keywords' => array( 'zoho crm', 'crm' ) ),
			array( 'id' => 'zoho_books', 'label' => 'Zoho Books', 'in_question' => true, 'keywords' => array( 'zoho books', 'books' ) ),
			array( 'id' => 'zoho_desk', 'label' => 'Zoho Desk', 'in_question' => true, 'keywords' => array( 'zoho desk', 'desk' ) ),
			array( 'id' => 'zoho_creator', 'label' => 'Zoho Creator', 'in_question' => true, 'keywords' => array( 'zoho creator', 'creator' ) ),
			array( 'id' => 'zoho_campaigns', 'label' => 'Zoho Campaigns', 'in_question' => true, 'keywords' => array( 'zoho campaigns', 'campaigns' ) ),
			array( 'id' => 'zoho_analytics', 'label' => 'Zoho Analytics', 'in_question' => true, 'keywords' => array( 'zoho analytics', 'analytics' ) ),
			array( 'id' => 'zoho_inventory', 'label' => 'Zoho Inventory', 'in_question' => true, 'keywords' => array( 'zoho inventory', 'inventory' ) ),
			array( 'id' => 'zoho_projects', 'label' => 'Zoho Projects', 'in_question' => true, 'keywords' => array( 'zoho projects' ) ),
			array( 'id' => 'zoho_people', 'label' => 'Zoho People', 'in_question' => true, 'keywords' => array( 'zoho people' ) ),
			array( 'id' => 'zoho_recruit', 'label' => 'Zoho Recruit', 'in_question' => true, 'keywords' => array( 'zoho recruit', 'recruit' ) ),
			array( 'id' => 'zoho_forms', 'label' => 'Zoho Forms', 'in_question' => false, 'keywords' => array( 'zoho forms' ) ),
			array( 'id' => 'zoho_one', 'label' => 'Zoho One', 'in_question' => true, 'keywords' => array( 'zoho one' ) ),
		);
	}

	/**
	 * MCP vocabulary. Detected as context, never as an instruction to run.
	 *
	 * @return array
	 */
	public static function mcp_terms() {
		return array(
			'zoho agent',
			'model context protocol',
			'mcp server',
			'mcp connector',
			'mcp tool',
			'mcp',
		);
	}

	/**
	 * Object keywords used to choose tools and field boundaries.
	 *
	 * @return array
	 */
	public static function objects() {
		return array(
			'customer' => array( 'customers', 'customer', 'contacts', 'contact', 'accounts', 'account' ),
			'deal'     => array( 'deals', 'deal', 'opportunities', 'opportunity', 'pipeline' ),
			'lead'     => array( 'leads', 'lead' ),
			'task'     => array( 'follow-up tasks', 'follow up tasks', 'follow-up task', 'tasks', 'task' ),
			'invoice'  => array( 'invoices', 'invoice' ),
			'payment'  => array( 'refunds', 'refund', 'payments', 'payment' ),
			'ticket'   => array( 'support tickets', 'support ticket', 'tickets', 'ticket', 'help desk', 'helpdesk' ),
			'employee' => array( 'employees', 'employee', 'payroll', 'human resources' ),
			'order'    => array( 'orders', 'order' ),
			'campaign' => array( 'campaigns', 'campaign' ),
			'report'   => array( 'dashboards', 'dashboard', 'reports', 'report' ),
		);
	}

	/**
	 * Capability patterns. First match adds the capability; negations are applied later.
	 *
	 * @return array
	 */
	public static function capability_rules() {
		return array(
			array(
				'id'       => 'DELETE',
				'patterns' => array( '/\b(delete|deletes|deleting|purge|erase)\b/i' ),
			),
			array(
				'id'       => 'APPROVE',
				'patterns' => array( '/\b(approve|approval|authorize)\b/i' ),
			),
			array(
				'id'       => 'SEND',
				'patterns' => array(
					'/\bsend(?:ing)?\b.{0,48}\b(email|emails|message|messages|notification|notifications)\b/i',
					'/\b(email|message)\s+(the\s+)?(customer|customers)\b/i',
					'/\bfollow-up emails\b/i',
				),
			),
			array(
				'id'       => 'EXECUTE',
				'patterns' => array(
					'/\b(run|trigger)\b.{0,24}\b(workflow|workflows|external)\b/i',
					'/\b(synchroni[sz]e|synchroni[sz]ing|sync)\b/i',
					'/\b(issue|process)\b.{0,24}\b(refund|refunds|payment|payments)\b/i',
				),
			),
			array(
				'id'       => 'UPDATE',
				'patterns' => array( '/\b(update|updates|updating|modify|modifies|modifying|edit|edits|editing)\b/i' ),
			),
			array(
				'id'       => 'CREATE',
				'patterns' => array( '/\b(create|creates|creating|add|adds|adding)\b/i' ),
			),
			array(
				'id'       => 'READ',
				'patterns' => array( '/\b(look(?:\s+|-)up|lookup|search|find|view|check|read|retrieve|answer questions|answers questions|access to|report|reporting|analy[sz]e|analysis)\b/i' ),
			),
		);
	}

	/**
	 * @return array
	 */
	public static function sensitivity_categories() {
		return array(
			array( 'id' => 'customer', 'label' => 'Customer information', 'patterns' => array( '/\b(customers?|accounts?)\b/i' ) ),
			array( 'id' => 'contact', 'label' => 'Contact information', 'patterns' => array( '/\b(contacts?|email address|phone)\b/i' ) ),
			array( 'id' => 'financial', 'label' => 'Financial information', 'patterns' => array( '/\b(financial|billing)\b/i' ) ),
			array( 'id' => 'invoices', 'label' => 'Invoices', 'patterns' => array( '/\binvoices?\b/i' ) ),
			array( 'id' => 'payments', 'label' => 'Payments', 'patterns' => array( '/\b(payments?|refunds?)\b/i' ) ),
			array( 'id' => 'employee', 'label' => 'Employee information', 'patterns' => array( '/\bemployees?\b/i' ) ),
			array( 'id' => 'hr', 'label' => 'HR data', 'patterns' => array( '/\b(hr data|human resources|payroll)\b/i' ) ),
			array( 'id' => 'tickets', 'label' => 'Support tickets', 'patterns' => array( '/\b(tickets?|support cases?)\b/i' ) ),
			array( 'id' => 'notes', 'label' => 'Private notes', 'patterns' => array( '/\b(private notes?|internal notes?)\b/i' ) ),
			array( 'id' => 'documents', 'label' => 'Internal documents', 'patterns' => array( '/\binternal documents?\b/i' ) ),
			array( 'id' => 'credentials', 'label' => 'Credentials', 'patterns' => array( '/\b(credentials?|passwords?|api keys?|secrets?|tokens?)\b/i' ) ),
			array( 'id' => 'personal', 'label' => 'Personal data', 'patterns' => array( '/\b(personal data|personally identifiable|pii)\b/i' ) ),
			array( 'id' => 'business', 'label' => 'Business-sensitive data', 'patterns' => array( '/\b(confidential|business-sensitive)\b/i' ) ),
		);
	}

	/**
	 * Internal planning weights. The numeric total is never returned.
	 *
	 * @return array
	 */
	public static function risk_weights() {
		return array(
			'write'                => 8,
			'sensitive'            => 6,
			'sensitive_many'       => 22,
			'sensitive_hr'         => 10,
			'financial_action'     => 28,
			'send'                 => 14,
			'delete'               => 26,
			'approve'              => 12,
			'execute'              => 8,
			'public'               => 34,
			'external'             => 16,
			'systems_2'            => 4,
			'systems_3'            => 6,
			'production'           => 6,
			'customer_facing'      => 8,
			'broad_scope'          => 8,
			'auth_missing'         => 4,
			'secrets_missing'      => 4,
			'confirmation_missing' => 10,
			'unclear'              => 12,
		);
	}

	/**
	 * Inclusive ceilings. A score above significant is High Security Review.
	 *
	 * @return array
	 */
	public static function review_bands() {
		return array(
			'lower'       => 18,
			'moderate'    => 36,
			'significant' => 48,
		);
	}

	/**
	 * @return array
	 */
	public static function review_labels() {
		return array(
			'lower'       => 'Lower Risk Setup',
			'moderate'    => 'Moderate Security Review',
			'significant' => 'Significant Security Review',
			'high'        => 'High Security Review',
		);
	}

	/**
	 * @return array
	 */
	public static function operation_labels() {
		return array(
			'READ'    => 'Read',
			'CREATE'  => 'Create',
			'UPDATE'  => 'Update',
			'DELETE'  => 'Delete',
			'SEND'    => 'Send',
			'EXECUTE' => 'Execute',
			'APPROVE' => 'Approve',
		);
	}

	/**
	 * Access answers, including the short aliases used by the REST example.
	 *
	 * @return array
	 */
	public static function access_map() {
		return array(
			'read_only'          => array( 'READ' ),
			'read'               => array( 'READ' ),
			'read_create'        => array( 'READ', 'CREATE' ),
			'create'             => array( 'CREATE' ),
			'read_update'        => array( 'READ', 'UPDATE' ),
			'update'             => array( 'UPDATE' ),
			'create_update'      => array( 'CREATE', 'UPDATE' ),
			'send_actions'       => array( 'SEND' ),
			'send'               => array( 'SEND' ),
			'financial_actions'  => array( 'EXECUTE' ),
			'execute'            => array( 'EXECUTE' ),
			'approve'            => array( 'APPROVE' ),
			'delete'             => array( 'DELETE' ),
		);
	}

	/**
	 * @return array
	 */
	public static function questions() {
		return array(
			array(
				'id'        => 'systems',
				'prompt'    => 'Which Zoho products will the agent need to access?',
				'type'      => 'multi',
				'exclusive' => array( 'not_sure' ),
				'hint'      => 'Choose every Zoho product the agent will need. This planner will not connect to them.',
				'options'   => array(
					array( 'value' => 'zoho_crm', 'label' => 'Zoho CRM' ),
					array( 'value' => 'zoho_books', 'label' => 'Zoho Books' ),
					array( 'value' => 'zoho_desk', 'label' => 'Zoho Desk' ),
					array( 'value' => 'zoho_creator', 'label' => 'Zoho Creator' ),
					array( 'value' => 'zoho_campaigns', 'label' => 'Zoho Campaigns' ),
					array( 'value' => 'zoho_analytics', 'label' => 'Zoho Analytics' ),
					array( 'value' => 'zoho_inventory', 'label' => 'Zoho Inventory' ),
					array( 'value' => 'zoho_projects', 'label' => 'Zoho Projects' ),
					array( 'value' => 'zoho_people', 'label' => 'Zoho People' ),
					array( 'value' => 'zoho_recruit', 'label' => 'Zoho Recruit' ),
					array( 'value' => 'zoho_one', 'label' => 'Zoho One' ),
					array( 'value' => 'other', 'label' => 'Other' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'        => 'access',
				'prompt'    => 'What should the agent be allowed to do?',
				'type'      => 'multi',
				'exclusive' => array( 'not_sure' ),
				'hint'      => 'Read, create, update, and delete are planned as separate permissions.',
				'options'   => array(
					array( 'value' => 'read_only', 'label' => 'Read information only' ),
					array( 'value' => 'read_create', 'label' => 'Read and create records' ),
					array( 'value' => 'read_update', 'label' => 'Read and update records' ),
					array( 'value' => 'create_update', 'label' => 'Create and update records' ),
					array( 'value' => 'send_actions', 'label' => 'Perform actions such as sending messages' ),
					array( 'value' => 'financial_actions', 'label' => 'Perform financial or business-critical actions' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'        => 'sensitive_actions',
				'prompt'    => 'Will the agent perform actions that could have significant business impact?',
				'type'      => 'multi',
				'exclusive' => array( 'no_read_only', 'not_sure' ),
				'hint'      => 'High-impact actions should be planned with confirmation or another approval control.',
				'options'   => array(
					array( 'value' => 'no_read_only', 'label' => 'No, read-only' ),
					array( 'value' => 'create_update', 'label' => 'Create or update business records' ),
					array( 'value' => 'send_communications', 'label' => 'Send customer communications' ),
					array( 'value' => 'financial', 'label' => 'Change financial information' ),
					array( 'value' => 'payments', 'label' => 'Process payments/refunds' ),
					array( 'value' => 'approve', 'label' => 'Approve transactions' ),
					array( 'value' => 'delete', 'label' => 'Delete records' ),
					array( 'value' => 'external', 'label' => 'Trigger external systems' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'     => 'confirmation',
				'prompt' => 'Should sensitive actions require human confirmation?',
				'type'   => 'single',
				'hint'   => 'For higher-risk operations, this plan recommends confirmation or an equivalent approval control.',
				'options' => array(
					array( 'value' => 'always', 'label' => 'Yes, always' ),
					array( 'value' => 'selected', 'label' => 'Yes, for selected actions' ),
					array( 'value' => 'conditional', 'label' => 'Only above certain conditions' ),
					array( 'value' => 'no', 'label' => 'No' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'     => 'environment',
				'prompt' => 'Where will the MCP setup be used?',
				'type'   => 'single',
				'hint'   => 'Separate development/test and production configurations are recommended where appropriate.',
				'options' => array(
					array( 'value' => 'development', 'label' => 'Development / testing' ),
					array( 'value' => 'internal_production', 'label' => 'Internal production' ),
					array( 'value' => 'customer_production', 'label' => 'Customer-facing production' ),
					array( 'value' => 'both', 'label' => 'Both development and production' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'     => 'users',
				'prompt' => 'Who will use the Agent?',
				'type'   => 'single',
				'options' => array(
					array( 'value' => 'one_internal', 'label' => 'One internal user' ),
					array( 'value' => 'internal_team', 'label' => 'Small internal team' ),
					array( 'value' => 'sales', 'label' => 'Sales team' ),
					array( 'value' => 'support', 'label' => 'Support team' ),
					array( 'value' => 'finance', 'label' => 'Finance team' ),
					array( 'value' => 'multiple_departments', 'label' => 'Multiple departments' ),
					array( 'value' => 'external_customers', 'label' => 'External customers' ),
					array( 'value' => 'public', 'label' => 'Public-facing users' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'     => 'authentication',
				'prompt' => 'How will the MCP connection authenticate?',
				'type'   => 'single',
				'hint'   => 'Use the authentication method officially supported by the connector/service.',
				'options' => array(
					array( 'value' => 'zoho_oauth', 'label' => 'Zoho OAuth' ),
					array( 'value' => 'oauth_connector', 'label' => 'OAuth-based connector' ),
					array( 'value' => 'api_credentials', 'label' => 'API credentials' ),
					array( 'value' => 'service_account', 'label' => 'Service account / dedicated integration identity' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'     => 'secrets',
				'prompt' => 'Where will credentials and secrets be stored?',
				'type'   => 'single',
				'hint'   => 'Do not paste API keys, passwords, tokens, or other credentials here.',
				'options' => array(
					array( 'value' => 'managed_store', 'label' => 'Managed secret store' ),
					array( 'value' => 'environment', 'label' => 'Environment variables / secure server configuration' ),
					array( 'value' => 'connector_managed', 'label' => 'Connector-managed credentials' ),
					array( 'value' => 'not_decided', 'label' => 'Not decided' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			array(
				'id'     => 'scope',
				'prompt' => 'How much data should the Agent be able to access?',
				'type'   => 'single',
				'hint'   => 'Grant the minimum access required for the intended task.',
				'options' => array(
					array( 'value' => 'specific_records', 'label' => 'Only specific records' ),
					array( 'value' => 'specific_modules', 'label' => 'Specific modules' ),
					array( 'value' => 'specific_fields', 'label' => 'Specific fields' ),
					array( 'value' => 'all_relevant', 'label' => 'All relevant business data' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
		);
	}

	/**
	 * Conceptual tools. Names are planning labels, not confirmed connector tool names.
	 *
	 * @return array
	 */
	public static function tool_catalog() {
		return array(
			array(
				'id'                 => 'crm_search_customers',
				'tool_name'          => 'Search Customers',
				'purpose'            => 'Find matching customer records with specific filters instead of exporting the CRM.',
				'system'             => 'zoho_crm',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'customer' ), 'not_flags' => array( 'public_orders' ) ),
			),
			array(
				'id'                 => 'crm_get_customer',
				'tool_name'          => 'Get Customer',
				'purpose'            => 'Retrieve the fields required for one customer record.',
				'system'             => 'zoho_crm',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'customer' ), 'not_flags' => array( 'public_orders' ) ),
			),
			array(
				'id'                 => 'crm_search_deals',
				'tool_name'          => 'Search Deals',
				'purpose'            => 'Find deals that match the request, using filters rather than a full export.',
				'system'             => 'zoho_crm',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'deal' ) ),
			),
			array(
				'id'                 => 'crm_get_deal',
				'tool_name'          => 'Get Deal',
				'purpose'            => 'Retrieve the fields required for one deal.',
				'system'             => 'zoho_crm',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'deal' ) ),
			),
			array(
				'id'                 => 'crm_search_leads',
				'tool_name'          => 'Search Leads',
				'purpose'            => 'Find leads that match the request.',
				'system'             => 'zoho_crm',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'lead' ) ),
			),
			array(
				'id'                 => 'crm_get_lead',
				'tool_name'          => 'Get Lead',
				'purpose'            => 'Retrieve the fields required for one lead.',
				'system'             => 'zoho_crm',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'lead' ) ),
			),
			array(
				'id'                 => 'crm_search_records',
				'tool_name'          => 'Search CRM Records',
				'purpose'            => 'Search only the CRM module required by the task. Do not expose an export of the CRM.',
				'system'             => 'zoho_crm',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'READ' ), 'objects_empty' => true, 'not_operations' => array( 'DELETE' ) ),
			),
			array(
				'id'                 => 'crm_create_task',
				'tool_name'          => 'Create Follow-up Task',
				'purpose'            => 'Create one follow-up task for a known record. Do not expose a general create-anything operation.',
				'system'             => 'zoho_crm',
				'operation'          => 'CREATE',
				'risk_level'         => 'Medium',
				'confirmation'       => 'Optional',
				'recommended_access' => 'Create',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'CREATE' ), 'objects_any' => array( 'task' ) ),
			),
			array(
				'id'                 => 'crm_update_deal',
				'tool_name'          => 'Update Deal',
				'purpose'            => 'Update specific deal fields that the task requires.',
				'system'             => 'zoho_crm',
				'operation'          => 'UPDATE',
				'risk_level'         => 'Medium',
				'confirmation'       => 'Recommended depending on process',
				'recommended_access' => 'Update',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'UPDATE' ), 'objects_any' => array( 'deal' ) ),
			),
			array(
				'id'                 => 'crm_update_customer',
				'tool_name'          => 'Update Customer',
				'purpose'            => 'Update specific customer fields that the task requires.',
				'system'             => 'zoho_crm',
				'operation'          => 'UPDATE',
				'risk_level'         => 'Medium',
				'confirmation'       => 'Recommended depending on process',
				'recommended_access' => 'Update',
				'when'               => array( 'systems_any' => array( 'zoho_crm' ), 'operations_any' => array( 'UPDATE' ), 'objects_any' => array( 'customer' ), 'objects_none' => array( 'deal' ) ),
			),
			array(
				'id'                 => 'books_search_invoices',
				'tool_name'          => 'Search Invoices',
				'purpose'            => 'Find invoices that match the request, using filters and the fields the task needs.',
				'system'             => 'zoho_books',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_books' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'invoice', 'payment' ) ),
			),
			array(
				'id'                 => 'books_get_invoice',
				'tool_name'          => 'Get Invoice',
				'purpose'            => 'Retrieve one invoice and only the fields required to answer the request.',
				'system'             => 'zoho_books',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_books' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'invoice', 'payment' ) ),
			),
			array(
				'id'                 => 'books_review_refund',
				'tool_name'          => 'Review Refund',
				'purpose'            => 'Prepare a refund for explicit authorization. Do not expose an unrestricted payment or refund operation.',
				'system'             => 'zoho_books',
				'operation'          => 'EXECUTE',
				'risk_level'         => 'High',
				'confirmation'       => 'Restrict',
				'recommended_access' => 'Execute',
				'when'               => array( 'flags' => array( 'financial_action' ) ),
			),
			array(
				'id'                 => 'desk_search_tickets',
				'tool_name'          => 'Search Tickets',
				'purpose'            => 'Find support tickets that match the request.',
				'system'             => 'zoho_desk',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_desk' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'ticket' ) ),
			),
			array(
				'id'                 => 'desk_get_ticket',
				'tool_name'          => 'Get Ticket',
				'purpose'            => 'Retrieve one support ticket and the fields required for the task.',
				'system'             => 'zoho_desk',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_desk' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'ticket' ) ),
			),
			array(
				'id'                 => 'desk_create_ticket',
				'tool_name'          => 'Create Support Ticket',
				'purpose'            => 'Create one support ticket with the fields the workflow requires.',
				'system'             => 'zoho_desk',
				'operation'          => 'CREATE',
				'risk_level'         => 'Medium',
				'confirmation'       => 'Optional',
				'recommended_access' => 'Create',
				'when'               => array( 'systems_any' => array( 'zoho_desk' ), 'operations_any' => array( 'CREATE' ), 'objects_any' => array( 'ticket' ) ),
			),
			array(
				'id'                 => 'people_search_employees',
				'tool_name'          => 'Search Employee Records',
				'purpose'            => 'Find only the employee records required for the task. HR data should stay limited to those fields.',
				'system'             => 'zoho_people',
				'operation'          => 'READ',
				'risk_level'         => 'Medium',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_people' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'employee' ) ),
			),
			array(
				'id'                 => 'analytics_get_report',
				'tool_name'          => 'Get Report',
				'purpose'            => 'Retrieve a specific report rather than an entire analytics workspace.',
				'system'             => 'zoho_analytics',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_analytics' ), 'operations_any' => array( 'READ' ) ),
			),
			array(
				'id'                 => 'inventory_search_orders',
				'tool_name'          => 'Search Orders',
				'purpose'            => 'Find orders that match a specific filter.',
				'system'             => 'zoho_inventory',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'systems_any' => array( 'zoho_inventory' ), 'operations_any' => array( 'READ' ), 'objects_any' => array( 'order' ), 'not_flags' => array( 'public_orders' ) ),
			),
			array(
				'id'                 => 'public_own_orders',
				'tool_name'          => 'Search Own Orders',
				'purpose'            => 'Return only the orders that belong to the authenticated customer. Do not expose a broad internal order or CRM search.',
				'system'             => 'orders',
				'operation'          => 'READ',
				'risk_level'         => 'Low',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'flags' => array( 'public_orders' ), 'operations_any' => array( 'READ' ) ),
			),
			array(
				'id'                 => 'send_customer_email',
				'tool_name'          => 'Send Customer Email',
				'purpose'            => 'Send one customer email. Human confirmation is recommended unless a tightly controlled sending workflow has been intentionally approved.',
				'system'             => 'communication',
				'operation'          => 'SEND',
				'risk_level'         => 'High',
				'confirmation'       => 'Recommended',
				'recommended_access' => 'Send',
				'when'               => array( 'operations_any' => array( 'SEND' ) ),
			),
			array(
				'id'                 => 'approve_action',
				'tool_name'          => 'Submit Approval',
				'purpose'            => 'Submit an approval request for a person to decide. Do not treat approval as an unrestricted execute operation.',
				'system'             => 'primary',
				'operation'          => 'APPROVE',
				'risk_level'         => 'High',
				'confirmation'       => 'Restrict',
				'recommended_access' => 'Approve',
				'when'               => array( 'operations_any' => array( 'APPROVE' ), 'not_flags' => array( 'financial_action' ) ),
			),
			array(
				'id'                 => 'find_deletion_candidates',
				'tool_name'          => 'Find Deletion Candidates',
				'purpose'            => 'List records that match an approved retention rule so a person can review them. This does not delete anything.',
				'system'             => 'primary',
				'operation'          => 'READ',
				'risk_level'         => 'Medium',
				'confirmation'       => 'No',
				'recommended_access' => 'Read',
				'when'               => array( 'operations_any' => array( 'DELETE' ) ),
			),
			array(
				'id'                 => 'restricted_delete',
				'tool_name'          => 'Delete Record',
				'purpose'            => 'Restricted conceptual delete for records that meet an approved retention rule. Do not expose an unrestricted delete operation.',
				'system'             => 'primary',
				'operation'          => 'DELETE',
				'risk_level'         => 'Critical',
				'confirmation'       => 'Restrict',
				'recommended_access' => 'Delete',
				'when'               => array( 'operations_any' => array( 'DELETE' ) ),
			),
		);
	}

	/**
	 * @return array
	 */
	public static function module_map() {
		return array(
			'zoho_crm' => array(
				'READ'   => array(
					'customer' => array( 'Contacts', 'Accounts' ),
					'deal'     => array( 'Deals' ),
					'lead'     => array( 'Leads' ),
					'task'     => array( 'Tasks' ),
				),
				'CREATE' => array(
					'task' => array( 'Tasks' ),
				),
				'UPDATE' => array(
					'customer' => array( 'Contacts', 'Accounts' ),
					'deal'     => array( 'Deals' ),
				),
			),
			'zoho_books' => array(
				'READ'    => array(
					'invoice' => array( 'Invoices' ),
					'payment' => array( 'Invoices' ),
				),
				'EXECUTE' => array(
					'payment' => array( 'Refunds (restricted)' ),
				),
			),
			'zoho_desk' => array(
				'READ'   => array(
					'ticket' => array( 'Tickets' ),
				),
				'CREATE' => array(
					'ticket' => array( 'Tickets' ),
				),
			),
			'zoho_people' => array(
				'READ' => array(
					'employee' => array( 'Employee records required by the task' ),
				),
			),
			'zoho_analytics' => array(
				'READ' => array(
					'report' => array( 'Specific reports' ),
				),
			),
			'zoho_inventory' => array(
				'READ' => array(
					'order' => array( 'Sales orders' ),
				),
			),
		);
	}

	/**
	 * @return array
	 */
	public static function security_controls() {
		return array(
			'least_privilege'    => array( 'Least privilege', 'Allow the minimum modules, records, fields, and actions required by the agent.' ),
			'data_minimization'  => array( 'Data minimization', 'Expose only the fields required to complete the agent\'s tasks.' ),
			'tool_permissions'   => array( 'Tool-level permissions', 'Grant each suggested MCP tool only the operation it performs.' ),
			'identity'           => array( 'Dedicated integration identity where appropriate', 'Prefer a dedicated integration identity over a personal user account where the connector supports it.' ),
			'authentication'     => array( 'OAuth / supported authentication', 'Use the authentication method officially supported by the connector/service.' ),
			'secrets'            => array( 'Secure secret storage', 'Keep credentials in a managed secret store, connector-managed credentials, or secure server configuration.' ),
			'confirmation'       => array( 'Human confirmation for sensitive actions', 'Require confirmation, or an equivalent approval control, before sensitive actions run.' ),
			'environments'       => array( 'Environment separation', 'Use separate development/test and production configurations where appropriate.' ),
			'audit'              => array( 'Audit logging', 'Review who invoked the action, which tool ran, which record was affected, whether confirmation was provided, and whether the action succeeded.' ),
			'errors'             => array( 'Error handling', 'Define timeout, API failure, duplicate prevention, and partial-failure behavior before production use.' ),
			'rate_limits'        => array( 'Rate limiting where applicable', 'Review Zoho API limits, connector limits, agent frequency, concurrency, and retry behavior. This plan does not state a numeric limit.' ),
			'monitoring'         => array( 'Monitoring', 'Watch failed actions, unexpected tool use, and access outside the planned boundary.' ),
			'access_review'      => array( 'Periodic access review', 'Revisit tool list, permissions, and secrets on a regular cadence and after the agent\'s job changes.' ),
			'isolation'          => array( 'Customer-specific data isolation', 'A public or external agent should only read records that belong to the authenticated customer. No broad internal CRM access.' ),
			'no_unrestricted'    => array( 'No unrestricted execution', 'Do not expose an execute-anything, arbitrary API, or shell capability to the agent.' ),
		);
	}

	/**
	 * @return array
	 */
	public static function checklist() {
		return array(
			'Required systems identified',
			'Required MCP tools identified',
			'Least-privilege permissions defined',
			'Sensitive data reviewed',
			'Authentication method confirmed',
			'Secrets stored securely',
			'Tool parameters constrained',
			'Human confirmation defined for sensitive actions',
			'Error handling defined',
			'Logging/auditing reviewed',
			'API/usage limits reviewed',
			'Development/test environment validated',
			'Production permissions reviewed',
			'Unauthorized access tested',
			'Rollback/recovery procedure considered',
		);
	}

	/**
	 * @return array
	 */
	public static function allowed_answers() {
		return array(
			'systems'            => array( 'zoho_crm', 'zoho_books', 'zoho_desk', 'zoho_creator', 'zoho_campaigns', 'zoho_analytics', 'zoho_inventory', 'zoho_projects', 'zoho_people', 'zoho_recruit', 'zoho_one', 'other', 'not_sure' ),
			'access'             => array( 'read_only', 'read', 'read_create', 'create', 'read_update', 'update', 'create_update', 'send_actions', 'send', 'financial_actions', 'execute', 'approve', 'delete', 'not_sure' ),
			'sensitive_actions'  => array( 'no_read_only', 'create_update', 'send_communications', 'financial', 'payments', 'approve', 'delete', 'external', 'not_sure' ),
			'confirmation'       => array( 'always', 'selected', 'conditional', 'no', 'not_sure' ),
			'environment'        => array( 'development', 'internal_production', 'production', 'customer_production', 'both', 'not_sure' ),
			'users'              => array( 'one_internal', 'internal_team', 'sales', 'support', 'finance', 'multiple_departments', 'external_customers', 'public', 'not_sure' ),
			'authentication'     => array( 'zoho_oauth', 'oauth_connector', 'api_credentials', 'service_account', 'not_sure' ),
			'secrets'            => array( 'managed_store', 'environment', 'connector_managed', 'not_decided', 'not_sure' ),
			'scope'              => array( 'specific_records', 'specific_modules', 'specific_fields', 'all_relevant', 'not_sure' ),
		);
	}
}
