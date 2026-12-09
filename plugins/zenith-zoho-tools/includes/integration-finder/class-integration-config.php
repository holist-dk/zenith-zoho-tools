<?php
/**
 * Configuration for the Zoho Integration Finder.
 *
 * Systems, intents, methods, weights, and copy live here so the analyzer
 * stays rule-driven and a future AI analyzer can reuse the same vocabulary.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Integration_Finder_Config {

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
		return 'This is an indicative integration assessment based on the information you provide. It is not a technical integration audit or implementation specification. Actual feasibility, API capabilities, limits, authentication requirements, and implementation effort should be validated before development.';
	}

	/**
	 * Complexity band ceilings. Score above complex_max is advanced.
	 *
	 * @return array
	 */
	public static function complexity_thresholds() {
		return array(
			'simple_max'   => 29,
			'moderate_max' => 54,
			'complex_max'  => 74,
		);
	}

	/**
	 * @return array
	 */
	public static function complexity_weights() {
		return array(
			'systems'              => array(
				0 => 6,
				1 => 6,
				2 => 10,
				3 => 24,
				4 => 36,
				5 => 50,
			),
			'data_type'            => 5,
			'data_type_cap'        => 20,
			'two_way'              => 16,
			'realtime'             => 10,
			'volume'               => array(
				'1000_10000'   => 8,
				'10000_100000' => 14,
				'100000_plus'  => 18,
			),
			'custom'               => 14,
			'transformation'       => 10,
			'business_rules'       => 10,
			'multiple_triggers'    => 8,
			'historical'           => 10,
			'error_handling'       => 8,
			'unreliable_existing'  => 6,
			'many_categories'      => 6,
			'many_categories_min'  => 3,
			'compliance'           => 6,
		);
	}

	/**
	 * @return array
	 */
	public static function complexity_copy() {
		return array(
			'simple'   => 'The integration appears relatively straightforward based on the information provided.',
			'moderate' => 'The integration appears to involve some custom configuration or business logic.',
			'complex'  => 'The integration appears to require custom logic, data mapping, or multiple integration components.',
			'advanced' => 'The integration appears to involve multiple systems, custom APIs, synchronization logic, or higher-volume processing. A technical discovery session would be useful before implementation.',
		);
	}

	/**
	 * @return array
	 */
	public static function method_labels() {
		return array(
			'native'     => 'Native Zoho integration',
			'zoho_flow'  => 'Zoho Flow',
			'deluge'     => 'Deluge function with API integration',
			'rest_api'   => 'REST API integration',
			'webhook'    => 'Webhook-driven integration',
			'creator'    => 'Zoho Creator integration layer',
			'middleware' => 'Custom integration middleware',
		);
	}

	/**
	 * @return array
	 */
	public static function analytics_events() {
		return array(
			'started'              => 'zoho_integration_finder_started',
			'question_answered'    => 'zoho_integration_finder_question_answered',
			'completed'            => 'zoho_integration_finder_completed',
			'opportunity_detected' => 'zoho_integration_opportunity_detected',
			'booking_clicked'      => 'zoho_integration_finder_booking_clicked',
			'example_clicked'      => 'zoho_integration_finder_example_clicked',
			'restarted'            => 'zoho_integration_finder_restarted',
		);
	}

	/**
	 * Clickable examples. Text is placed in the textarea; it is not submitted automatically.
	 *
	 * @return array
	 */
	public static function examples() {
		return array(
			array(
				'id'    => 'website_crm',
				'label' => 'Website → Zoho CRM',
				'text'  => 'We want new website leads to go into Zoho CRM.',
			),
			array(
				'id'    => 'crm_accounting',
				'label' => 'CRM ↔ Accounting',
				'text'  => 'We need Zoho CRM and QuickBooks to stay synchronized.',
			),
			array(
				'id'    => 'ecommerce_zoho',
				'label' => 'Ecommerce → Zoho',
				'text'  => 'We want Shopify orders and customers available in Zoho CRM.',
			),
			array(
				'id'    => 'custom_app',
				'label' => 'Custom App → Zoho',
				'text'  => 'We need our custom application to send customer data to Zoho CRM.',
			),
			array(
				'id'    => 'email_marketing',
				'label' => 'Email / Marketing → CRM',
				'text'  => 'We want email marketing activity to update contacts in Zoho CRM.',
			),
			array(
				'id'    => 'support_crm',
				'label' => 'Support → CRM',
				'text'  => 'We want Zendesk support tickets to appear in Zoho CRM.',
			),
		);
	}

	/**
	 * Systems the detector knows. Longer keywords are matched before overlaps are removed.
	 *
	 * in_question: shown in the systems question.
	 * platform: a Zoho tool, not a data endpoint.
	 * connector: an integration mechanism mentioned as if it were a system.
	 * generic_keywords: used only when no system in the same family was specifically named.
	 *
	 * @return array
	 */
	public static function systems() {
		return array(
			array( 'id' => 'zoho_crm', 'label' => 'Zoho CRM', 'category' => 'crm', 'family' => 'crm', 'zoho' => true, 'keywords' => array( 'zoho crm' ), 'generic_keywords' => array( 'crm' ), 'in_question' => true ),
			array( 'id' => 'zoho_books', 'label' => 'Zoho Books', 'category' => 'accounting', 'family' => 'accounting', 'zoho' => true, 'keywords' => array( 'zoho books' ), 'generic_keywords' => array( 'books' ), 'in_question' => true ),
			array( 'id' => 'zoho_desk', 'label' => 'Zoho Desk', 'category' => 'customer_support', 'family' => 'support', 'zoho' => true, 'keywords' => array( 'zoho desk' ), 'in_question' => true ),
			array( 'id' => 'zoho_creator', 'label' => 'Zoho Creator', 'category' => 'custom_application', 'family' => 'creator', 'zoho' => true, 'keywords' => array( 'zoho creator' ), 'in_question' => true ),
			array( 'id' => 'zoho_campaigns', 'label' => 'Zoho Campaigns', 'category' => 'marketing', 'family' => 'marketing', 'zoho' => true, 'keywords' => array( 'zoho campaigns' ), 'in_question' => true ),
			array( 'id' => 'zoho_analytics', 'label' => 'Zoho Analytics', 'category' => 'reporting', 'family' => 'analytics', 'zoho' => true, 'keywords' => array( 'zoho analytics' ), 'in_question' => true ),
			array( 'id' => 'zoho_inventory', 'label' => 'Zoho Inventory', 'category' => 'ecommerce', 'family' => 'inventory', 'zoho' => true, 'keywords' => array( 'zoho inventory' ), 'in_question' => true ),
			array( 'id' => 'zoho_projects', 'label' => 'Zoho Projects', 'category' => 'automation', 'family' => 'projects', 'zoho' => true, 'keywords' => array( 'zoho projects' ) ),
			array( 'id' => 'zoho_people', 'label' => 'Zoho People', 'category' => 'crm', 'family' => 'people', 'zoho' => true, 'keywords' => array( 'zoho people' ) ),
			array( 'id' => 'zoho_recruit', 'label' => 'Zoho Recruit', 'category' => 'crm', 'family' => 'recruit', 'zoho' => true, 'keywords' => array( 'zoho recruit' ) ),
			array( 'id' => 'zoho_forms', 'label' => 'Zoho Forms', 'category' => 'website', 'family' => 'forms', 'zoho' => true, 'keywords' => array( 'zoho forms' ) ),
			array( 'id' => 'zoho_flow', 'label' => 'Zoho Flow', 'category' => 'automation', 'family' => 'flow', 'zoho' => true, 'platform' => true, 'keywords' => array( 'zoho flow' ) ),
			array( 'id' => 'zoho_one', 'label' => 'Zoho One', 'category' => 'crm', 'family' => 'zoho_one', 'zoho' => true, 'platform' => true, 'keywords' => array( 'zoho one' ) ),
			array( 'id' => 'zoho_generic', 'label' => 'Zoho', 'category' => 'crm', 'family' => 'zoho', 'zoho' => true, 'generic' => true, 'keywords' => array( 'zoho' ) ),

			array( 'id' => 'quickbooks', 'label' => 'QuickBooks', 'category' => 'accounting', 'family' => 'accounting', 'keywords' => array( 'quickbooks online', 'quickbooks' ), 'in_question' => true ),
			array( 'id' => 'xero', 'label' => 'Xero', 'category' => 'accounting', 'family' => 'accounting', 'keywords' => array( 'xero' ), 'in_question' => true ),
			array( 'id' => 'sage', 'label' => 'Sage', 'category' => 'accounting', 'family' => 'accounting', 'keywords' => array( 'sage' ) ),
			array( 'id' => 'freshbooks', 'label' => 'FreshBooks', 'category' => 'accounting', 'family' => 'accounting', 'keywords' => array( 'freshbooks' ) ),
			array( 'id' => 'wave', 'label' => 'Wave', 'category' => 'accounting', 'family' => 'accounting', 'keywords' => array( 'wave accounting', 'waveapps' ) ),

			array( 'id' => 'stripe', 'label' => 'Stripe', 'category' => 'payments', 'family' => 'payments', 'keywords' => array( 'stripe' ), 'in_question' => true ),
			array( 'id' => 'paypal', 'label' => 'PayPal', 'category' => 'payments', 'family' => 'payments', 'keywords' => array( 'paypal', 'pay pal' ) ),
			array( 'id' => 'square', 'label' => 'Square', 'category' => 'payments', 'family' => 'payments', 'keywords' => array( 'square payments', 'squareup' ) ),

			array( 'id' => 'shopify', 'label' => 'Shopify', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'shopify' ), 'in_question' => true ),
			array( 'id' => 'woocommerce', 'label' => 'WooCommerce', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'woocommerce', 'woo commerce' ), 'in_question' => true ),
			array( 'id' => 'magento', 'label' => 'Magento', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'magento' ) ),
			array( 'id' => 'bigcommerce', 'label' => 'BigCommerce', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'bigcommerce', 'big commerce' ) ),
			array( 'id' => 'prestashop', 'label' => 'PrestaShop', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'prestashop' ) ),
			array( 'id' => 'etsy', 'label' => 'Etsy', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'etsy' ) ),
			array( 'id' => 'amazon', 'label' => 'Amazon', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'amazon' ) ),
			array( 'id' => 'ebay', 'label' => 'eBay', 'category' => 'ecommerce', 'family' => 'ecommerce', 'keywords' => array( 'ebay' ) ),

			array( 'id' => 'mailchimp', 'label' => 'Mailchimp', 'category' => 'marketing', 'family' => 'marketing', 'keywords' => array( 'mailchimp' ) ),
			array( 'id' => 'hubspot_crm', 'label' => 'HubSpot CRM', 'category' => 'crm', 'family' => 'crm', 'keywords' => array( 'hubspot crm' ) ),
			array( 'id' => 'hubspot', 'label' => 'HubSpot', 'category' => 'marketing', 'family' => 'marketing', 'keywords' => array( 'hubspot' ) ),
			array( 'id' => 'activecampaign', 'label' => 'ActiveCampaign', 'category' => 'marketing', 'family' => 'marketing', 'keywords' => array( 'activecampaign', 'active campaign' ) ),
			array( 'id' => 'klaviyo', 'label' => 'Klaviyo', 'category' => 'marketing', 'family' => 'marketing', 'keywords' => array( 'klaviyo' ) ),
			array( 'id' => 'constant_contact', 'label' => 'Constant Contact', 'category' => 'marketing', 'family' => 'marketing', 'keywords' => array( 'constant contact' ) ),
			array( 'id' => 'meta', 'label' => 'Meta', 'category' => 'marketing', 'family' => 'marketing', 'keywords' => array( 'meta ads', 'facebook ads', 'facebook' ) ),
			array( 'id' => 'google_ads', 'label' => 'Google Ads', 'category' => 'marketing', 'family' => 'marketing', 'keywords' => array( 'google ads' ) ),
			array( 'id' => 'google_analytics', 'label' => 'Google Analytics', 'category' => 'reporting', 'family' => 'analytics', 'keywords' => array( 'google analytics' ) ),
			array( 'id' => 'email', 'label' => 'Email', 'category' => 'communication', 'family' => 'email', 'keywords' => array( 'email marketing', 'email tool', 'email platform' ) ),

			array( 'id' => 'twilio', 'label' => 'Twilio', 'category' => 'communication', 'family' => 'communication', 'keywords' => array( 'twilio' ) ),
			array( 'id' => 'whatsapp', 'label' => 'WhatsApp', 'category' => 'communication', 'family' => 'communication', 'keywords' => array( 'whatsapp', 'whats app' ) ),
			array( 'id' => 'sms', 'label' => 'SMS', 'category' => 'communication', 'family' => 'communication', 'keywords' => array( 'sms' ) ),
			array( 'id' => 'gmail', 'label' => 'Gmail', 'category' => 'communication', 'family' => 'email', 'keywords' => array( 'gmail' ) ),
			array( 'id' => 'outlook', 'label' => 'Outlook', 'category' => 'communication', 'family' => 'email', 'keywords' => array( 'outlook' ) ),
			array( 'id' => 'microsoft_365', 'label' => 'Microsoft 365', 'category' => 'communication', 'family' => 'microsoft', 'keywords' => array( 'microsoft 365', 'office 365' ), 'in_question' => true ),
			array( 'id' => 'slack', 'label' => 'Slack', 'category' => 'communication', 'family' => 'communication', 'keywords' => array( 'slack' ) ),
			array( 'id' => 'microsoft_teams', 'label' => 'Microsoft Teams', 'category' => 'communication', 'family' => 'communication', 'keywords' => array( 'microsoft teams', 'ms teams' ) ),

			array( 'id' => 'salesforce', 'label' => 'Salesforce', 'category' => 'crm', 'family' => 'crm', 'keywords' => array( 'salesforce' ) ),
			array( 'id' => 'pipedrive', 'label' => 'Pipedrive', 'category' => 'crm', 'family' => 'crm', 'keywords' => array( 'pipedrive' ) ),
			array( 'id' => 'monday', 'label' => 'Monday', 'category' => 'crm', 'family' => 'crm', 'keywords' => array( 'monday.com', 'monday crm' ) ),
			array( 'id' => 'freshsales', 'label' => 'Freshsales', 'category' => 'crm', 'family' => 'crm', 'keywords' => array( 'freshsales' ) ),

			array( 'id' => 'zendesk', 'label' => 'Zendesk', 'category' => 'customer_support', 'family' => 'support', 'keywords' => array( 'zendesk' ) ),
			array( 'id' => 'intercom', 'label' => 'Intercom', 'category' => 'customer_support', 'family' => 'support', 'keywords' => array( 'intercom' ) ),
			array( 'id' => 'freshdesk', 'label' => 'Freshdesk', 'category' => 'customer_support', 'family' => 'support', 'keywords' => array( 'freshdesk' ) ),
			array( 'id' => 'help_scout', 'label' => 'Help Scout', 'category' => 'customer_support', 'family' => 'support', 'keywords' => array( 'help scout', 'helpscout' ) ),

			array( 'id' => 'wordpress', 'label' => 'WordPress', 'category' => 'website', 'family' => 'website', 'keywords' => array( 'wordpress' ), 'in_question' => true ),
			array( 'id' => 'elementor', 'label' => 'Elementor', 'category' => 'website', 'family' => 'website', 'keywords' => array( 'elementor' ) ),
			array( 'id' => 'webflow', 'label' => 'Webflow', 'category' => 'website', 'family' => 'website', 'keywords' => array( 'webflow' ) ),
			array( 'id' => 'gravity_forms', 'label' => 'Gravity Forms', 'category' => 'website', 'family' => 'forms', 'keywords' => array( 'gravity forms' ) ),
			array( 'id' => 'typeform', 'label' => 'Typeform', 'category' => 'website', 'family' => 'forms', 'keywords' => array( 'typeform' ) ),
			array( 'id' => 'jotform', 'label' => 'Jotform', 'category' => 'website', 'family' => 'forms', 'keywords' => array( 'jotform', 'jot form' ) ),
			array( 'id' => 'google_forms', 'label' => 'Google Forms', 'category' => 'website', 'family' => 'forms', 'keywords' => array( 'google forms' ) ),
			array( 'id' => 'website', 'label' => 'Website', 'category' => 'website', 'family' => 'website', 'generic' => true, 'keywords' => array( 'website form', 'web form', 'website', 'web site', 'our site' ) ),

			array( 'id' => 'mysql', 'label' => 'MySQL', 'category' => 'custom_application', 'family' => 'database', 'keywords' => array( 'mysql' ) ),
			array( 'id' => 'postgresql', 'label' => 'PostgreSQL', 'category' => 'custom_application', 'family' => 'database', 'keywords' => array( 'postgresql', 'postgres' ) ),
			array( 'id' => 'sql_server', 'label' => 'SQL Server', 'category' => 'custom_application', 'family' => 'database', 'keywords' => array( 'sql server' ) ),
			array( 'id' => 'mongodb', 'label' => 'MongoDB', 'category' => 'custom_application', 'family' => 'database', 'keywords' => array( 'mongodb', 'mongo db' ) ),
			array( 'id' => 'firebase', 'label' => 'Firebase', 'category' => 'custom_application', 'family' => 'database', 'keywords' => array( 'firebase' ) ),
			array( 'id' => 'supabase', 'label' => 'Supabase', 'category' => 'custom_application', 'family' => 'database', 'keywords' => array( 'supabase' ) ),
			array( 'id' => 'database', 'label' => 'Database', 'category' => 'custom_application', 'family' => 'database', 'generic' => true, 'keywords' => array( 'database' ) ),
			array( 'id' => 'erp', 'label' => 'ERP', 'category' => 'custom_application', 'family' => 'erp', 'keywords' => array( 'erp' ) ),

			array( 'id' => 'custom_application', 'label' => 'Custom Application', 'category' => 'custom_application', 'family' => 'custom', 'custom' => true, 'keywords' => array( 'custom application', 'custom app', 'custom software', 'internal system', 'our own application', 'own application', 'laravel', 'our application' ), 'in_question' => true ),

			array( 'id' => 'rest_api', 'label' => 'REST API', 'category' => 'api', 'family' => 'api', 'connector' => true, 'keywords' => array( 'rest api', 'restful api' ) ),
			array( 'id' => 'graphql', 'label' => 'GraphQL', 'category' => 'api', 'family' => 'api', 'connector' => true, 'keywords' => array( 'graphql' ) ),
			array( 'id' => 'webhooks', 'label' => 'Webhooks', 'category' => 'api', 'family' => 'api', 'connector' => true, 'keywords' => array( 'webhooks', 'webhook' ) ),
			array( 'id' => 'api', 'label' => 'API', 'category' => 'api', 'family' => 'api', 'connector' => true, 'generic' => true, 'keywords' => array( 'api' ) ),

			array( 'id' => 'google_workspace', 'label' => 'Google Workspace', 'category' => 'communication', 'family' => 'google', 'keywords' => array( 'google workspace', 'g suite', 'gsuite' ), 'in_question' => true ),
		);
	}

	/**
	 * @return array
	 */
	public static function question_system_order() {
		return array(
			'zoho_crm',
			'zoho_books',
			'zoho_desk',
			'zoho_creator',
			'zoho_campaigns',
			'zoho_analytics',
			'zoho_inventory',
			'shopify',
			'woocommerce',
			'quickbooks',
			'xero',
			'stripe',
			'wordpress',
			'microsoft_365',
			'google_workspace',
			'custom_application',
		);
	}

	/**
	 * @return array
	 */
	public static function data_types() {
		return array(
			array( 'id' => 'leads', 'label' => 'Leads', 'keywords' => array( 'lead', 'leads', 'enquiry', 'enquiries', 'inquiry', 'inquiries', 'prospect', 'prospects' ) ),
			array( 'id' => 'contacts', 'label' => 'Contacts', 'customer_label' => 'Customers', 'keywords' => array( 'customer', 'customers', 'contact', 'contacts', 'client', 'clients' ) ),
			array( 'id' => 'companies', 'label' => 'Companies', 'keywords' => array( 'company', 'companies', 'organisation', 'organization', 'organisations', 'organizations' ) ),
			array( 'id' => 'deals', 'label' => 'Deals / Opportunities', 'keywords' => array( 'deal', 'deals', 'opportunity', 'opportunities', 'pipeline' ) ),
			array( 'id' => 'products', 'label' => 'Products', 'keywords' => array( 'product', 'products', 'sku', 'skus' ) ),
			array( 'id' => 'orders', 'label' => 'Orders', 'keywords' => array( 'orders', 'sales order', 'an order' ) ),
			array( 'id' => 'invoices', 'label' => 'Invoices', 'keywords' => array( 'invoice', 'invoices', 'billing' ) ),
			array( 'id' => 'payments', 'label' => 'Payments', 'keywords' => array( 'payment', 'payments', 'paid' ) ),
			array( 'id' => 'tickets', 'label' => 'Tickets', 'keywords' => array( 'ticket', 'tickets', 'helpdesk', 'help desk' ) ),
			array( 'id' => 'tasks', 'label' => 'Tasks', 'keywords' => array( 'task', 'tasks' ) ),
			array( 'id' => 'appointments', 'label' => 'Appointments', 'keywords' => array( 'appointment', 'appointments', 'booking', 'bookings' ) ),
			array( 'id' => 'emails', 'label' => 'Emails', 'keywords' => array( 'emails', 'inbox' ) ),
			array( 'id' => 'marketing_activity', 'label' => 'Marketing activity', 'keywords' => array( 'campaign', 'campaigns', 'newsletter', 'subscriber', 'subscribers', 'marketing activity' ) ),
			array( 'id' => 'customer_activity', 'label' => 'Customer activity', 'keywords' => array( 'customer activity', 'engagement' ) ),
			array( 'id' => 'documents', 'label' => 'Documents', 'keywords' => array( 'document', 'documents', 'attachment', 'attachments' ) ),
			array( 'id' => 'inventory', 'label' => 'Inventory', 'keywords' => array( 'inventory', 'stock', 'warehouse' ) ),
			array( 'id' => 'custom_data', 'label' => 'Custom data', 'keywords' => array( 'custom data', 'custom field', 'custom fields' ) ),
		);
	}

	/**
	 * Intent keyword groups.
	 *
	 * @return array
	 */
	public static function intents() {
		return array(
			'lead_capture'     => array( 'lead', 'leads', 'form submission', 'form submissions', 'website form', 'enquiry', 'inquiry' ),
			'customer_sync'    => array( 'customer', 'customers', 'contact', 'contacts' ),
			'order_sync'       => array( 'orders', 'sales order', 'an order' ),
			'invoice_automation' => array( 'invoice', 'invoices' ),
			'payment_sync'     => array( 'payment', 'payments', 'paid' ),
			'support_sync'     => array( 'ticket', 'tickets', 'helpdesk', 'help desk', 'support ticket' ),
			'marketing_sync'   => array( 'campaign', 'newsletter', 'marketing activity', 'email marketing' ),
			'reporting'        => array( 'report', 'reports', 'dashboard', 'dashboards', 'analytics' ),
			'migration'        => array( 'migrate', 'migration', 'move from', 'import into', 'switch from', 'legacy' ),
			'two_way'          => array( 'sync', 'synchronize', 'synchronise', 'synchronized', 'synchronised', 'synchronization', 'synchronisation', 'keep both', 'both systems', 'both ways', 'two-way', 'two way', 'stay synchronized', 'stay synchronised', 'bidirectional', 'bi-directional', 'keep updated', 'kept in sync', 'stay in sync', 'in sync' ),
			'one_way'          => array( 'go into', 'goes into', 'send to', 'push to', 'import into', 'available in', 'create', 'update' ),
			'event_driven'     => array( 'when ', 'after ', 'whenever', 'once ', 'on creation', 'on update', 'on payment', 'when status', 'deal closes', 'deal is closed', 'deal closed' ),
			'scheduled'        => array( 'daily', 'hourly', 'every night', 'weekly', 'periodically', 'sync every', 'each night', 'every hour', 'every day' ),
		);
	}

	/**
	 * @return array
	 */
	public static function trigger_groups() {
		return array(
			'payment'       => array( 'on payment', 'payment', 'payments', 'when paid', 'after payment', 'invoice is paid' ),
			'status_change' => array( 'when status', 'status change', 'status changes', 'deal is closed', 'deal closes', 'deal closed', 'closed won', 'stage change', 'when a deal' ),
			'schedule'      => array( 'daily', 'hourly', 'every night', 'weekly', 'periodically', 'sync every', 'each night', 'every hour', 'every day', 'on a schedule' ),
			'record_change' => array( 'on creation', 'on update', 'is created', 'is updated', 'new record', 'record is created', 'when a record', 'form submission', 'form submissions', 'submissions' ),
			'manual'        => array( 'manually', 'on demand', 'when needed', 'manual sync' ),
		);
	}

	/**
	 * @return array
	 */
	public static function signal_groups() {
		return array(
			'historical'    => array( 'historical', 'existing records', 'backfill', 'past data', 'legacy data', 'history of' ),
			'realtime'      => array( 'real-time', 'realtime', 'real time' ),
			'high_volume'   => array( 'high volume', 'high-volume', 'thousands of', 'bulk ' ),
			'transformation'=> array( 'transform', 'transformation', 'data mapping', 'field mapping', 'map fields' ),
			'business_rules'=> array( 'business rule', 'business rules', 'approval', 'approvals' ),
			'error_handling'=> array( 'retry', 'retries', 'error handling', 'if it fails', 'when it fails' ),
			'compliance'    => array( 'compliance', 'gdpr', 'hipaa', 'soc 2', 'soc2' ),
			'custom_api'    => array( 'custom api', 'our api', 'own api' ),
			'existing'      => array( 'already have', 'existing integration', 'current integration', 'zapier', 'unreliable', 'keeps failing', 'we already' ),
			'webhook'       => array( 'webhook', 'webhooks' ),
		);
	}

	/**
	 * @return array
	 */
	public static function special_requirements() {
		return array(
			array( 'id' => 'custom_rules', 'label' => 'Custom business rules' ),
			array( 'id' => 'approval', 'label' => 'Approval process' ),
			array( 'id' => 'mapping', 'label' => 'Complex data mapping' ),
			array( 'id' => 'transformation', 'label' => 'Data transformation' ),
			array( 'id' => 'duplicates', 'label' => 'Duplicate handling' ),
			array( 'id' => 'retries', 'label' => 'Error handling / retries' ),
			array( 'id' => 'historical', 'label' => 'Historical data synchronization' ),
			array( 'id' => 'high_volume', 'label' => 'High-volume processing' ),
			array( 'id' => 'realtime', 'label' => 'Real-time synchronization' ),
			array( 'id' => 'custom_api', 'label' => 'Custom API' ),
			array( 'id' => 'auth', 'label' => 'Authentication requirements' ),
			array( 'id' => 'multiple_systems', 'label' => 'Multiple systems' ),
			array( 'id' => 'compliance', 'label' => 'Compliance requirements' ),
			array( 'id' => 'not_sure', 'label' => 'Not sure' ),
			array( 'id' => 'none', 'label' => 'None' ),
		);
	}

	/**
	 * @return array
	 */
	public static function volume_options() {
		return array(
			array( 'id' => 'lt_100', 'label' => 'Less than 100 records/month' ),
			array( 'id' => '100_1000', 'label' => '100–1,000/month' ),
			array( 'id' => '1000_10000', 'label' => '1,000–10,000/month' ),
			array( 'id' => '10000_100000', 'label' => '10,000–100,000/month' ),
			array( 'id' => '100000_plus', 'label' => '100,000+/month' ),
			array( 'id' => 'not_sure', 'label' => 'Not sure' ),
		);
	}

	/**
	 * @return array
	 */
	public static function existing_options() {
		return array(
			array( 'id' => 'no', 'label' => 'No' ),
			array( 'id' => 'improve', 'label' => 'Yes, but it needs improvement' ),
			array( 'id' => 'unreliable', 'label' => 'Yes, but it is unreliable' ),
			array( 'id' => 'partial', 'label' => 'Yes, but it only handles part of the process' ),
			array( 'id' => 'replace', 'label' => 'Yes, and we want to replace it' ),
			array( 'id' => 'not_sure', 'label' => 'Not sure' ),
		);
	}

	/**
	 * @return array
	 */
	public static function trigger_options() {
		return array(
			array( 'id' => 'immediate', 'label' => 'Immediately when something happens' ),
			array( 'id' => 'record_change', 'label' => 'When a record is created or updated' ),
			array( 'id' => 'status_change', 'label' => 'When a status changes' ),
			array( 'id' => 'payment', 'label' => 'On payment/order completion' ),
			array( 'id' => 'schedule', 'label' => 'On a schedule' ),
			array( 'id' => 'manual', 'label' => 'Manually when needed' ),
			array( 'id' => 'combination', 'label' => 'A combination of these' ),
			array( 'id' => 'not_sure', 'label' => 'Not sure' ),
		);
	}

	/**
	 * @return array
	 */
	public static function loading_messages() {
		return array(
			'Identifying systems',
			'Mapping data flow',
			'Checking integration patterns',
			'Assessing complexity',
			'Preparing recommendations',
		);
	}
}
