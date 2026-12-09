<?php
/**
 * Deterministic Zoho automation opportunity analyzer.
 *
 * Keyword and phrase rules only. No AI API. Designed so an AI extractor can
 * later supply the same input shape; this class remains the validator that
 * decides what is safe to show.
 *
 * Scores are internal. Public results use Low / Moderate / High opportunity.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Rule_Based_Automation_Analyzer implements Zenith_Automation_Analyzer_Interface {

	/**
	 * Configurable assumptions and thresholds.
	 *
	 * @var array
	 */
	private $config;

	/**
	 * @param array $config Optional overrides for assumptions and thresholds.
	 */
	public function __construct( array $config = array() ) {
		$this->config = array_merge( self::default_config(), $config );
	}

	/**
	 * Scoring and workload defaults. Admin settings and the
	 * zenith_zoho_automation_finder_config filter can override these.
	 *
	 * @return array
	 */
	public static function default_config() {
		return array(
			'working_days_per_month'       => 22,
			'weekly_occurrences_per_month' => 4.33,
			'several_times_a_day_count'    => 3,
			'several_times_a_week_count'   => 3,
			'occasionally_per_month'       => 1,
			'monthly_occurrences'          => 1,
			'people_50_plus_max'           => 80,
			'more_than_hour_max_minutes'   => 90,
			'threshold_moderate'           => 40,
			'threshold_high'               => 65,
			'weights'                      => array(
				'frequency'   => array(
					'several_times_a_day' => 25,
					'daily'               => 22,
					'several_times_a_week'=> 16,
					'weekly'              => 12,
					'monthly'             => 7,
					'occasionally'        => 3,
					'not_sure'            => 8,
					'unknown'             => 8,
				),
				'effort'      => array(
					'lt_5'    => 4,
					'5-15'    => 9,
					'15-30'   => 14,
					'30-60'   => 18,
					'gt_60'   => 22,
					'not_sure'=> 8,
					'unknown' => 8,
				),
				'people'      => array(
					'just_me'  => 4,
					'2-5'      => 8,
					'6-20'     => 12,
					'21-50'    => 15,
					'50+'      => 18,
					'unknown'  => 6,
				),
				'manual'      => array(
					'fully_automated'      => 0,
					'partially_automated'  => 6,
					'mostly_manual'        => 14,
					'completely_manual'    => 18,
					'not_sure'             => 10,
					'unknown'              => 10,
				),
				'cross_system' => 10,
				'repetition'   => 5,
			),
		);
	}

	/**
	 * Whitelists shared by the REST layer.
	 *
	 * @return array
	 */
	public static function allowed_values() {
		return array(
			'products'            => array( 'crm', 'books', 'desk', 'creator', 'campaigns', 'analytics', 'zoho_one', 'multiple', 'other', 'not_sure' ),
			'frequency'           => array( 'several_times_a_day', 'daily', 'several_times_a_week', 'weekly', 'monthly', 'occasionally', 'not_sure' ),
			'people'              => array( 'just_me', '2-5', '6-20', '21-50', '50+' ),
			'time_per_occurrence' => array( 'lt_5', '5-15', '15-30', '30-60', 'gt_60', 'not_sure' ),
			'existing_automation' => array( 'fully_automated', 'partially_automated', 'mostly_manual', 'completely_manual', 'not_sure' ),
			'accounting_system'   => array( 'zoho_books', 'zoho_invoice', 'other_accounting', 'excel', 'not_sure' ),
			'assignment_method'   => array( 'round_robin', 'territory', 'product', 'availability', 'manual_decision', 'other' ),
			'sync_systems'        => array( 'crm_books', 'crm_other_zoho', 'external', 'spreadsheets', 'not_sure' ),
			'process_focus'       => array( 'lead_assignment', 'invoice', 'reporting', 'data_sync', 'other' ),
		);
	}

	/**
	 * @return array
	 */
	public static function category_labels() {
		return array(
			'lead_management'       => 'Lead Management',
			'sales_automation'      => 'Sales Automation',
			'customer_communication'=> 'Customer Communication',
			'data_entry'            => 'Data Entry',
			'data_synchronization'  => 'Data Synchronization',
			'finance'               => 'Finance',
			'support'               => 'Support',
			'reporting'             => 'Reporting',
			'approvals'             => 'Approvals',
			'notifications'         => 'Notifications',
			'task_management'       => 'Task Management',
			'marketing'             => 'Marketing',
			'integration'           => 'Integration',
			'custom_application'    => 'Custom Application',
		);
	}

	/**
	 * Zenith services this tool is allowed to recommend.
	 *
	 * @return array
	 */
	public static function service_catalog() {
		return array(
			'crm_automation' => 'Zoho CRM Automation',
			'deluge'         => 'Zoho Deluge Development',
			'api'            => 'Zoho API Integration',
			'zoho_one'       => 'Zoho One Automation',
			'creator'        => 'Zoho Creator Development',
			'reporting'      => 'Zoho Analytics / Reporting',
			'integration'    => 'Zoho Integration',
			'consultancy'    => 'Zoho Consultancy',
		);
	}

	/**
	 * @param array $input Sanitized input.
	 * @return array
	 */
	public function analyze( array $input ) {
		$description = isset( $input['description'] ) ? trim( (string) $input['description'] ) : '';
		$focus       = $this->whitelist( isset( $input['process_focus'] ) ? $input['process_focus'] : '', 'process_focus' );

		if ( $focus && 'other' !== $focus ) {
			$description = $this->focus_description( $focus );
		}

		$text     = strtolower( $description );
		$concepts = $this->detect_concepts( $text );
		$vague    = ( 'other' !== $focus ) && $this->is_vague( $text, $concepts );

		if ( $vague ) {
			return $this->empty_payload(
				array( $this->question( 'process_focus' ) ),
				true
			);
		}

		$inferred = $this->infer_context( $text, $concepts );
		$context  = $this->merge_context( $inferred, $input );
		$pending  = $this->pending_questions( $input, $inferred, $concepts, $text );
		$phase    = isset( $input['phase'] ) ? (string) $input['phase'] : '';

		// Interactive steps ask follow-ups first. A complete API payload (no describe
		// phase) returns opportunities immediately, matching the public REST example.
		$ask = ! empty( $pending ) && ( 'describe' === $phase || 'clarify' === $phase || ( '' === $phase && ! $this->core_ready( $input ) ) );
		if ( $ask ) {
			return $this->empty_payload( $pending, false );
		}

		$opportunities = $this->build_opportunities( $concepts, $text, $context );

		if ( empty( $opportunities ) ) {
			return $this->empty_payload(
				array( $this->question( 'process_focus' ) ),
				true
			);
		}

		$workload = $this->estimate_workload( $context );
		$services = $this->collect_services( $opportunities, $context );

		$highest = $opportunities[0];

		return array(
			'needs_clarification'            => false,
			'vague'                          => false,
			'questions'                      => array(),
			'opportunities'                  => $opportunities,
			'summary'                        => array(
				'count'    => count( $opportunities ),
				'headline' => $this->headline( count( $opportunities ) ),
			),
			'highest_opportunity'            => array(
				'id'                => $highest['id'],
				'title'             => $highest['title'],
				'category'          => $highest['category'],
				'category_label'    => $highest['category_label'],
				'opportunity_level' => $highest['opportunity_level'],
				'level_label'       => $highest['level_label'],
			),
			'estimated_monthly_manual_hours' => $workload,
			'recommended_services'           => $services,
			'context_notes'                  => $this->context_notes( $context ),
			'disclaimer'                     => 'These are potential automation opportunities based on your description. A technical review is needed before confirming what can be implemented.',
		);
	}

	/**
	 * @param array $questions Questions.
	 * @param bool  $vague     Whether the description was too broad.
	 * @return array
	 */
	private function empty_payload( array $questions, $vague ) {
		return array(
			'needs_clarification'            => true,
			'vague'                          => (bool) $vague,
			'questions'                      => $questions,
			'opportunities'                  => array(),
			'summary'                        => array(
				'count'    => 0,
				'headline' => '',
			),
			'highest_opportunity'            => null,
			'estimated_monthly_manual_hours' => null,
			'recommended_services'           => array(),
			'context_notes'                  => array(),
			'disclaimer'                     => '',
		);
	}

	/**
	 * @param int $count Opportunity count.
	 * @return string
	 */
	private function headline( $count ) {
		if ( 1 === (int) $count ) {
			return 'We found 1 potential automation opportunity';
		}
		return 'We found ' . (int) $count . ' potential automation opportunities';
	}

	/**
	 * Concept detectors. Patterns are fixed (not built from user input).
	 *
	 * @param string $text Lowercase description.
	 * @return array
	 */
	private function detect_concepts( $text ) {
		$patterns = array(
			'lead'          => '/\bleads?\b/',
			'assign'        => '/\b(assign(?:s|ed|ing|ment)?|round[\s-]?robin)\b/',
			'website'       => '/\b(website|web[\s-]?form|online form|form submission|landing page)\b/',
			'capture_verb'  => '/\b(checks?|checking|creates?|creating|enters?|entering|types?|typing|copies|copying)\b/',
			'deal'          => '/\b(deals?|closed[\s-]?won|deal is closed|deal is won|when a deal)\b/',
			'invoice'       => '/\binvoices?\b/',
			'books'         => '/\bzoho books\b|\bbooks\b/',
			'excel'         => '/\b(excel|spreadsheet|google sheets|csv)\b/',
			'export'        => '/\bexports?\b|\bexporting\b/',
			'report'        => '/\b(reports?|reporting|dashboards?)\b/',
			'sync'          => '/\b(copy|copies|copying|sync|synchron\w*|re-?enter|retype|duplicate data entry)\b/',
			'between'       => '/\bbetween\b|\banother system\b|\bother system\b|\bexternal system\b/',
			'crm'           => '/\bcrm\b/',
			'task'          => '/\btasks?\b/',
			'followup'      => '/\bfollow[\s-]?ups?\b/',
			'email'         => '/\be-?mails?\b/',
			'sms'           => '/\bsms\b|\btext messages?\b/',
			'whatsapp'      => '/\bwhatsapp\b/',
			'approval'      => '/\bapprov(?:e|al|als|ed|ing)\b/',
			'duplicate'     => '/\bduplicates?\b/',
			'reminder'      => '/\breminders?\b/',
			'notification'  => '/\bnotif(?:y|ies|ication|ications)\b/',
			'escalation'    => '/\bescalat\w*/',
			'pdf'           => '/\bpdfs?\b/',
			'document'      => '/\b(documents?|quotes?|proposals?|contracts?)\b/',
			'generate'      => '/\b(generat\w*|produces?|producing)\b/',
			'payment'       => '/\bpayments?\b/',
			'desk'          => '/\b(zoho desk|help[\s-]?desk|tickets?|support tickets?)\b/',
			'campaigns'     => '/\b(campaigns?|newsletters?|email marketing)\b/',
			'creator'       => '/\b(zoho creator|custom apps?|custom applications?)\b/',
			'api'           => '/\b(apis?|webhooks?)\b/',
			'ecommerce'     => '/\b(shopify|woocommerce|ecommerce|e-commerce|online store)\b/',
			'deluge'        => '/\bdeluge\b/',
			'flow'          => '/\bzoho flow\b/',
			'status'        => '/\bstatus (?:change|changes|update|updates)\b|\bupdat(?:e|es|ing) (?:the )?status\b/',
			'manual'        => '/\b(manually|manual|by hand)\b/',
			'finance'       => '/\b(finance|accounting|accounts team)\b/',
			'customer'      => '/\b(customers?|clients?)\b/',
			'send'          => '/\b(sends?|sending|sent)\b/',
			'zoho_one'      => '/\bzoho one\b/',
			'analytics'     => '/\bzoho analytics\b|\banalytics\b/',
			'scheduled'     => '/\b(every\s+(?:monday|tuesday|wednesday|thursday|friday|saturday|sunday|week|day|month)|each week|weekly|daily|every friday)\b/',
		);

		$found = array();
		foreach ( $patterns as $key => $pattern ) {
			if ( preg_match( $pattern, $text ) ) {
				$found[ $key ] = true;
			}
		}
		return $found;
	}

	/**
	 * @param string $text     Lowercase description.
	 * @param array  $concepts Concepts.
	 * @return bool
	 */
	private function is_vague( $text, array $concepts ) {
		if ( $this->has_specific_signal( $concepts ) ) {
			return false;
		}

		if ( preg_match( '/\b(everything|anything|all (?:of )?(?:our|the|my) (?:processes|workflows|work)|not sure what|automate all)\b/', $text ) ) {
			return true;
		}

		$words = preg_split( '/\s+/', trim( $text ) );
		$words = is_array( $words ) ? array_filter( $words ) : array();
		return count( $words ) < 8;
	}

	/**
	 * @param array $concepts Concepts.
	 * @return bool
	 */
	private function has_specific_signal( array $concepts ) {
		$keys = array( 'lead', 'invoice', 'report', 'export', 'excel', 'sync', 'task', 'followup', 'email', 'sms', 'whatsapp', 'approval', 'duplicate', 'desk', 'payment', 'pdf', 'document', 'api', 'ecommerce', 'reminder', 'escalation', 'campaigns', 'creator', 'status' );
		foreach ( $keys as $key ) {
			if ( ! empty( $concepts[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $text     Lowercase description.
	 * @param array  $concepts Concepts.
	 * @return array
	 */
	private function infer_context( $text, array $concepts ) {
		$inferred = array(
			'products'            => array(),
			'frequency'           => '',
			'people'              => '',
			'time_per_occurrence' => '',
			'existing_automation' => '',
			'accounting_system'   => '',
			'assignment_method'   => '',
			'sync_systems'        => '',
		);

		$map = array(
			'crm'       => 'crm',
			'books'     => 'books',
			'desk'      => 'desk',
			'creator'   => 'creator',
			'campaigns' => 'campaigns',
			'analytics' => 'analytics',
			'zoho_one'  => 'zoho_one',
		);
		foreach ( $map as $concept => $product ) {
			if ( ! empty( $concepts[ $concept ] ) ) {
				$inferred['products'][] = $product;
			}
		}
		if ( count( $inferred['products'] ) >= 2 ) {
			$inferred['products'][] = 'multiple';
		}

		if ( preg_match( '/\b(several times a day|many times a day|multiple times a day)\b/', $text ) ) {
			$inferred['frequency'] = 'several_times_a_day';
		} elseif ( preg_match( '/\b(every day|each day|daily)\b/', $text ) ) {
			$inferred['frequency'] = 'daily';
		} elseif ( preg_match( '/\b(several times a week|a few times a week)\b/', $text ) ) {
			$inferred['frequency'] = 'several_times_a_week';
		} elseif ( preg_match( '/\b(every\s+(?:monday|tuesday|wednesday|thursday|friday|saturday|sunday)|each week|every week|weekly)\b/', $text ) ) {
			$inferred['frequency'] = 'weekly';
		} elseif ( preg_match( '/\b(every month|each month|monthly|once a month)\b/', $text ) ) {
			$inferred['frequency'] = 'monthly';
		} elseif ( preg_match( '/\b(occasionally|sometimes|rarely|now and then)\b/', $text ) ) {
			$inferred['frequency'] = 'occasionally';
		}

		if ( preg_match( '/\b(less than (?:5|five) minutes|a couple of minutes|a few minutes)\b/', $text ) ) {
			$inferred['time_per_occurrence'] = 'lt_5';
		} elseif ( preg_match( '/\b(\d+)\s*minutes?\b/', $text, $mins ) ) {
			$inferred['time_per_occurrence'] = $this->minutes_to_band( (int) $mins[1] );
		} elseif ( preg_match( '/\b(an hour|one hour|more than (?:an|1) hour|several hours|\d+\s*hours?)\b/', $text ) ) {
			$inferred['time_per_occurrence'] = 'gt_60';
		}

		if ( preg_match( '/\b(fully automated|already automated|completely automated)\b/', $text ) ) {
			$inferred['existing_automation'] = 'fully_automated';
		} elseif ( preg_match( '/\b(partially automated|partly automated|some automation)\b/', $text ) ) {
			$inferred['existing_automation'] = 'partially_automated';
		} elseif ( preg_match( '/\b(completely manual|entirely manual|all manual)\b/', $text ) ) {
			$inferred['existing_automation'] = 'completely_manual';
		} elseif ( ! empty( $concepts['manual'] ) ) {
			$inferred['existing_automation'] = 'mostly_manual';
		}

		if ( ! empty( $concepts['books'] ) ) {
			$inferred['accounting_system'] = 'zoho_books';
		}

		if ( ! empty( $concepts['assign'] ) && preg_match( '/\bround[\s-]?robin\b/', $text ) ) {
			$inferred['assignment_method'] = 'round_robin';
		} elseif ( ! empty( $concepts['assign'] ) && preg_match( '/\bterritor(?:y|ies)\b/', $text ) ) {
			$inferred['assignment_method'] = 'territory';
		}

		return $inferred;
	}

	/**
	 * @param int $minutes Minutes.
	 * @return string
	 */
	private function minutes_to_band( $minutes ) {
		if ( $minutes < 5 ) {
			return 'lt_5';
		}
		if ( $minutes <= 15 ) {
			return '5-15';
		}
		if ( $minutes <= 30 ) {
			return '15-30';
		}
		if ( $minutes <= 60 ) {
			return '30-60';
		}
		return 'gt_60';
	}

	/**
	 * Explicit answers override inferences. Inferred values stay marked.
	 *
	 * @param array $inferred Inferred context.
	 * @param array $input    Request input.
	 * @return array
	 */
	private function merge_context( array $inferred, array $input ) {
		$context = array();

		$products = array();
		if ( ! empty( $input['products'] ) && is_array( $input['products'] ) ) {
			foreach ( $input['products'] as $product ) {
				$clean = $this->whitelist( $product, 'products' );
				if ( $clean && 'not_sure' !== $clean ) {
					$products[] = $clean;
				}
			}
			$products = array_values( array_unique( $products ) );
		}
		if ( ! empty( $products ) ) {
			$context['products'] = array( 'value' => $products, 'basis' => 'provided' );
		} elseif ( ! empty( $inferred['products'] ) ) {
			$context['products'] = array( 'value' => array_values( array_unique( $inferred['products'] ) ), 'basis' => 'inferred' );
		} else {
			$context['products'] = array( 'value' => array(), 'basis' => 'unknown' );
		}

		foreach ( array( 'frequency', 'people', 'time_per_occurrence', 'existing_automation', 'accounting_system', 'assignment_method', 'sync_systems' ) as $key ) {
			$provided = $this->whitelist( isset( $input[ $key ] ) ? $input[ $key ] : '', $key );
			if ( '' === $provided && ! empty( $input['clarifications'][ $key ] ) ) {
				$provided = $this->whitelist( $input['clarifications'][ $key ], $key );
			}
			if ( '' !== $provided && 'not_sure' !== $provided ) {
				$context[ $key ] = array( 'value' => $provided, 'basis' => 'provided' );
			} elseif ( ! empty( $inferred[ $key ] ) ) {
				$context[ $key ] = array( 'value' => $inferred[ $key ], 'basis' => 'inferred' );
			} else {
				$context[ $key ] = array( 'value' => '', 'basis' => 'unknown' );
			}
		}

		return $context;
	}

	/**
	 * Ask only questions that are still unknown and would change the result.
	 *
	 * @param array  $input     Raw input.
	 * @param array  $inferred  Inferred values.
	 * @param array  $concepts  Concepts.
	 * @param string $text      Lowercase description.
	 * @return array
	 */
	private function pending_questions( array $input, array $inferred, array $concepts, $text ) {
		$questions = array();
		$answered  = $this->answered_keys( $input );

		if ( $this->rule_matches( 'crm_books', $concepts, $text ) && empty( $concepts['books'] ) && ! in_array( 'accounting_system', $answered, true ) ) {
			$questions[] = $this->question( 'accounting_system' );
		}
		if ( $this->rule_matches( 'lead_assignment', $concepts, $text ) && empty( $inferred['assignment_method'] ) && ! in_array( 'assignment_method', $answered, true ) ) {
			$questions[] = $this->question( 'assignment_method' );
		}
		if ( $this->rule_matches( 'data_sync', $concepts, $text ) && empty( $concepts['books'] ) && ! in_array( 'sync_systems', $answered, true ) ) {
			$questions[] = $this->question( 'sync_systems' );
		}

		if ( empty( $inferred['products'] ) && ! in_array( 'products', $answered, true ) ) {
			$questions[] = $this->question( 'products' );
		}
		if ( empty( $inferred['frequency'] ) && ! in_array( 'frequency', $answered, true ) ) {
			$questions[] = $this->question( 'frequency' );
		}
		if ( empty( $inferred['time_per_occurrence'] ) && ! in_array( 'time_per_occurrence', $answered, true ) ) {
			$questions[] = $this->question( 'time_per_occurrence' );
		}
		if ( ! in_array( 'people', $answered, true ) ) {
			$questions[] = $this->question( 'people' );
		}
		if ( empty( $inferred['existing_automation'] ) && ! in_array( 'existing_automation', $answered, true ) ) {
			$questions[] = $this->question( 'existing_automation' );
		}

		return array_slice( $questions, 0, 6 );
	}

	/**
	 * Core context the public API example sends with a description.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	private function core_ready( array $input ) {
		foreach ( array( 'frequency', 'people', 'time_per_occurrence', 'existing_automation' ) as $key ) {
			if ( '' === $this->whitelist( isset( $input[ $key ] ) ? $input[ $key ] : '', $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param array $input Input.
	 * @return array
	 */
	private function answered_keys( array $input ) {
		$keys = array();
		if ( ! empty( $input['products'] ) && is_array( $input['products'] ) ) {
			$keys[] = 'products';
		}
		foreach ( array( 'frequency', 'people', 'time_per_occurrence', 'existing_automation' ) as $key ) {
			if ( $this->whitelist( isset( $input[ $key ] ) ? $input[ $key ] : '', $key ) !== '' ) {
				$keys[] = $key;
			}
		}
		if ( ! empty( $input['clarifications'] ) && is_array( $input['clarifications'] ) ) {
			foreach ( $input['clarifications'] as $key => $value ) {
				if ( $this->whitelist( $value, $key ) !== '' ) {
					$keys[] = $key;
				}
			}
		}
		return $keys;
	}

	/**
	 * @param string $id Question id.
	 * @return array
	 */
	private function question( $id ) {
		$catalog = array(
			'process_focus'       => array(
				'id'      => 'process_focus',
				'type'    => 'single',
				'label'   => 'Which repetitive process would you like to automate first?',
				'options' => array(
					array(
						'value' => 'lead_assignment',
						'label' => 'Someone manually assigns incoming leads to salespeople.',
						'fill'  => 'Someone manually assigns incoming leads to salespeople.',
					),
					array(
						'value' => 'invoice',
						'label' => 'When a deal is won, we manually create an invoice and notify the finance team.',
						'fill'  => 'When a deal is won, we manually create an invoice and notify the finance team.',
					),
					array(
						'value' => 'reporting',
						'label' => 'Every Friday we export CRM data to Excel and prepare a sales report.',
						'fill'  => 'Every Friday we export CRM data to Excel and prepare a sales report.',
					),
					array(
						'value' => 'data_sync',
						'label' => 'Our team copies customer data between CRM and another system.',
						'fill'  => 'Our team copies customer data between CRM and another system.',
					),
					array(
						'value' => 'other',
						'label' => 'A different process — I will describe it',
						'fill'  => '',
					),
				),
			),
			'products'             => array(
				'id'      => 'products',
				'type'    => 'multi',
				'label'   => 'Which Zoho product is involved?',
				'options' => array(
					array( 'value' => 'crm', 'label' => 'CRM' ),
					array( 'value' => 'books', 'label' => 'Books' ),
					array( 'value' => 'desk', 'label' => 'Desk' ),
					array( 'value' => 'creator', 'label' => 'Creator' ),
					array( 'value' => 'campaigns', 'label' => 'Campaigns' ),
					array( 'value' => 'analytics', 'label' => 'Analytics' ),
					array( 'value' => 'zoho_one', 'label' => 'Zoho One' ),
					array( 'value' => 'multiple', 'label' => 'Multiple Zoho apps' ),
					array( 'value' => 'other', 'label' => 'Other' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'frequency'            => array(
				'id'      => 'frequency',
				'type'    => 'single',
				'label'   => 'How often does this process happen?',
				'options' => array(
					array( 'value' => 'several_times_a_day', 'label' => 'Several times a day' ),
					array( 'value' => 'daily', 'label' => 'Daily' ),
					array( 'value' => 'several_times_a_week', 'label' => 'Several times a week' ),
					array( 'value' => 'weekly', 'label' => 'Weekly' ),
					array( 'value' => 'monthly', 'label' => 'Monthly' ),
					array( 'value' => 'occasionally', 'label' => 'Occasionally' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'people'               => array(
				'id'      => 'people',
				'type'    => 'single',
				'label'   => 'How many people are involved in this process?',
				'options' => array(
					array( 'value' => 'just_me', 'label' => 'Just me' ),
					array( 'value' => '2-5', 'label' => '2–5' ),
					array( 'value' => '6-20', 'label' => '6–20' ),
					array( 'value' => '21-50', 'label' => '21–50' ),
					array( 'value' => '50+', 'label' => '50+' ),
				),
			),
			'time_per_occurrence'  => array(
				'id'      => 'time_per_occurrence',
				'type'    => 'single',
				'label'   => 'Approximately how much time does this process take each time?',
				'options' => array(
					array( 'value' => 'lt_5', 'label' => 'Less than 5 minutes' ),
					array( 'value' => '5-15', 'label' => '5–15 minutes' ),
					array( 'value' => '15-30', 'label' => '15–30 minutes' ),
					array( 'value' => '30-60', 'label' => '30–60 minutes' ),
					array( 'value' => 'gt_60', 'label' => 'More than 1 hour' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'existing_automation'  => array(
				'id'      => 'existing_automation',
				'type'    => 'single',
				'label'   => 'Is any part of this process already automated?',
				'options' => array(
					array( 'value' => 'fully_automated', 'label' => 'Fully automated' ),
					array( 'value' => 'partially_automated', 'label' => 'Partially automated' ),
					array( 'value' => 'mostly_manual', 'label' => 'Mostly manual' ),
					array( 'value' => 'completely_manual', 'label' => 'Completely manual' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'accounting_system'    => array(
				'id'      => 'accounting_system',
				'type'    => 'single',
				'label'   => 'Which system do you create the invoice in?',
				'options' => array(
					array( 'value' => 'zoho_books', 'label' => 'Zoho Books' ),
					array( 'value' => 'zoho_invoice', 'label' => 'Zoho Invoice' ),
					array( 'value' => 'other_accounting', 'label' => 'Another accounting system' ),
					array( 'value' => 'excel', 'label' => 'Excel/manual document' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'assignment_method'    => array(
				'id'      => 'assignment_method',
				'type'    => 'single',
				'label'   => 'How are leads currently assigned?',
				'options' => array(
					array( 'value' => 'round_robin', 'label' => 'Round robin' ),
					array( 'value' => 'territory', 'label' => 'Territory' ),
					array( 'value' => 'product', 'label' => 'Product/service' ),
					array( 'value' => 'availability', 'label' => 'Salesperson availability' ),
					array( 'value' => 'manual_decision', 'label' => 'Manually decided' ),
					array( 'value' => 'other', 'label' => 'Other' ),
				),
			),
			'sync_systems'         => array(
				'id'      => 'sync_systems',
				'type'    => 'single',
				'label'   => 'What are you copying data between?',
				'options' => array(
					array( 'value' => 'crm_books', 'label' => 'Zoho CRM and Zoho Books' ),
					array( 'value' => 'crm_other_zoho', 'label' => 'Zoho CRM and another Zoho app' ),
					array( 'value' => 'external', 'label' => 'Zoho and an external system' ),
					array( 'value' => 'spreadsheets', 'label' => 'Spreadsheets' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
		);

		return isset( $catalog[ $id ] ) ? $catalog[ $id ] : array();
	}

	/**
	 * @param string $focus Focus value.
	 * @return string
	 */
	private function focus_description( $focus ) {
		$question = $this->question( 'process_focus' );
		foreach ( $question['options'] as $option ) {
			if ( $option['value'] === $focus && ! empty( $option['fill'] ) ) {
				return $option['fill'];
			}
		}
		return '';
	}

	/**
	 * @param array  $concepts Concepts.
	 * @param string $text     Description.
	 * @param array  $context  Merged context.
	 * @return array
	 */
	private function build_opportunities( array $concepts, $text, array $context ) {
		$order = array(
			'crm_books',
			'lead_assignment',
			'lead_capture',
			'followup_task',
			'data_sync',
			'reporting',
			'ecommerce_crm',
			'desk_process',
			'campaigns_sync',
			'approval',
			'duplicate_check',
			'document_generation',
			'payment_notification',
			'customer_message',
			'reminder',
			'escalation',
			'api_integration',
			'creator_app',
			'task_creation',
			'deal_creation',
			'status_update',
			'generic_data_entry',
		);

		$blocked = array();
		$matched = array();

		foreach ( $order as $id ) {
			if ( ! empty( $blocked[ $id ] ) ) {
				continue;
			}
			if ( ! $this->rule_matches( $id, $concepts, $text ) ) {
				continue;
			}
			$matched[ $id ] = true;
			foreach ( $this->suppresses( $id ) as $other ) {
				$blocked[ $other ] = true;
			}
		}

		$items = array();
		foreach ( $matched as $id => $yes ) {
			if ( ! empty( $blocked[ $id ] ) ) {
				continue;
			}
			$items[] = $this->make_opportunity( $id, $concepts, $context );
		}

		$strong = array();
		$weak   = array();
		foreach ( $items as $item ) {
			if ( 'low' === $item['confidence'] ) {
				$weak[] = $item;
			} else {
				$strong[] = $item;
			}
		}

		$visible = ! empty( $strong ) ? $strong : array_slice( $weak, 0, 1 );
		usort(
			$visible,
			function ( $a, $b ) {
				if ( $a['score'] === $b['score'] ) {
					return $b['specificity'] - $a['specificity'];
				}
				return $b['score'] - $a['score'];
			}
		);

		$visible = array_slice( $visible, 0, 4 );
		$public  = array();
		foreach ( $visible as $item ) {
			$public[] = $this->to_public_opportunity( $item );
		}
		return $public;
	}

	/**
	 * @param string $id       Rule id.
	 * @param array  $concepts Concepts.
	 * @param string $text     Lowercase description.
	 * @return bool
	 */
	private function rule_matches( $id, array $concepts, $text ) {
		switch ( $id ) {
			case 'crm_books':
				return ! empty( $concepts['invoice'] ) && ( ! empty( $concepts['deal'] ) || ! empty( $concepts['books'] ) || ! empty( $concepts['finance'] ) );
			case 'lead_assignment':
				return ! empty( $concepts['lead'] ) && ! empty( $concepts['assign'] );
			case 'lead_capture':
				return ! empty( $concepts['lead'] ) && ! empty( $concepts['capture_verb'] ) && ( ! empty( $concepts['website'] ) || ! empty( $concepts['crm'] ) );
			case 'followup_task':
				return ! empty( $concepts['task'] ) && ! empty( $concepts['followup'] );
			case 'data_sync':
				return ! empty( $concepts['sync'] ) && ( ! empty( $concepts['between'] ) || ! empty( $concepts['excel'] ) || ! empty( $concepts['api'] ) || ! empty( $concepts['books'] ) );
			case 'reporting':
				return ! empty( $concepts['report'] ) || ( ! empty( $concepts['export'] ) && ( ! empty( $concepts['excel'] ) || ! empty( $concepts['crm'] ) ) ) || ( ! empty( $concepts['excel'] ) && ! empty( $concepts['crm'] ) );
			case 'ecommerce_crm':
				return ! empty( $concepts['ecommerce'] ) && ( ! empty( $concepts['crm'] ) || ! empty( $concepts['lead'] ) || ! empty( $concepts['deal'] ) );
			case 'desk_process':
				return ! empty( $concepts['desk'] ) && ( ! empty( $concepts['manual'] ) || ! empty( $concepts['assign'] ) || ! empty( $concepts['capture_verb'] ) || ! empty( $concepts['escalation'] ) );
			case 'campaigns_sync':
				return ! empty( $concepts['campaigns'] ) && ( ! empty( $concepts['crm'] ) || ! empty( $concepts['manual'] ) || ! empty( $concepts['sync'] ) );
			case 'approval':
				return ! empty( $concepts['approval'] );
			case 'duplicate_check':
				return ! empty( $concepts['duplicate'] );
			case 'document_generation':
				return ! empty( $concepts['pdf'] ) || ( ! empty( $concepts['document'] ) && ( ! empty( $concepts['generate'] ) || ! empty( $concepts['manual'] ) ) );
			case 'payment_notification':
				return ! empty( $concepts['payment'] ) && ( ! empty( $concepts['notification'] ) || ! empty( $concepts['email'] ) || ! empty( $concepts['manual'] ) );
			case 'customer_message':
				$channel = ! empty( $concepts['email'] ) || ! empty( $concepts['sms'] ) || ! empty( $concepts['whatsapp'] );
				return $channel && ( ! empty( $concepts['send'] ) || ! empty( $concepts['manual'] ) || ! empty( $concepts['notification'] ) || ! empty( $concepts['customer'] ) );
			case 'reminder':
				return ! empty( $concepts['reminder'] );
			case 'escalation':
				return ! empty( $concepts['escalation'] );
			case 'api_integration':
				return ! empty( $concepts['api'] ) || ( ! empty( $concepts['between'] ) && ! empty( $concepts['crm'] ) && empty( $concepts['sync'] ) );
			case 'creator_app':
				return ! empty( $concepts['creator'] );
			case 'task_creation':
				return ! empty( $concepts['task'] ) && ( ! empty( $concepts['capture_verb'] ) || ! empty( $concepts['manual'] ) );
			case 'deal_creation':
				return ! empty( $concepts['deal'] ) && ! empty( $concepts['capture_verb'] ) && empty( $concepts['invoice'] );
			case 'status_update':
				return ! empty( $concepts['status'] );
			case 'generic_data_entry':
				return ! empty( $concepts['manual'] ) && ! empty( $concepts['capture_verb'] );
			default:
				return false;
		}
	}

	/**
	 * More specific rules hide generic leftovers.
	 *
	 * @param string $id Rule id.
	 * @return array
	 */
	private function suppresses( $id ) {
		$map = array(
			'crm_books'            => array( 'generic_data_entry', 'payment_notification', 'customer_message', 'data_sync', 'deal_creation' ),
			'lead_assignment'      => array( 'generic_data_entry', 'status_update' ),
			'lead_capture'         => array( 'generic_data_entry', 'deal_creation' ),
			'followup_task'        => array( 'task_creation', 'generic_data_entry' ),
			'data_sync'            => array( 'generic_data_entry', 'api_integration', 'reporting' ),
			'reporting'            => array( 'generic_data_entry' ),
			'customer_message'     => array(),
			'ecommerce_crm'        => array( 'api_integration', 'lead_capture' ),
			'document_generation'  => array( 'generic_data_entry' ),
			'desk_process'         => array( 'escalation', 'generic_data_entry' ),
		);
		return isset( $map[ $id ] ) ? $map[ $id ] : array();
	}

	/**
	 * @param string $id       Rule id.
	 * @param array  $concepts Concepts.
	 * @param array  $context  Context.
	 * @return array
	 */
	private function make_opportunity( $id, array $concepts, array $context ) {
		$defs    = $this->definitions();
		$def     = $defs[ $id ];
		$cross   = ! empty( $def['cross_system'] );
		$score   = $this->score_opportunity( $context, $cross, isset( $def['actions'] ) ? count( $def['actions'] ) : 1 );
		$level   = $this->level_for_score( $score, $context );
		$approach = $this->approaches_for( $id, $concepts, $context );
		$services = $this->services_for( $id, $approach, $context );
		$confidence = $def['confidence'];

		if ( 'lead_assignment' === $id && ! empty( $concepts['website'] ) ) {
			$def['current_process'] = 'Someone manually assigns website leads to a salesperson.';
		}
		if ( 'crm_books' === $id && ( ! empty( $concepts['books'] ) || 'zoho_books' === $this->ctx( $context, 'accounting_system' ) ) ) {
			$def['current_process'] = 'Finance manually creates the invoice in Zoho Books after a deal is closed.';
		}
		if ( 'reporting' === $id && ! empty( $concepts['excel'] ) ) {
			$def['current_process'] = 'CRM data is exported to a spreadsheet so a report can be prepared manually.';
		}
		if ( 'reporting' === $id && empty( $concepts['report'] ) ) {
			$confidence = 'medium';
		}
		if ( 'customer_message' === $id && ! empty( $concepts['email'] ) && empty( $concepts['sms'] ) && empty( $concepts['whatsapp'] ) ) {
			$def['title']           = 'Email Notification';
			$def['current_process'] = 'An email is sent manually as part of this process.';
			$def['actions']         = array( 'Send the email' );
		}
		if ( 'customer_message' === $id && ! empty( $concepts['whatsapp'] ) && empty( $concepts['email'] ) && empty( $concepts['sms'] ) ) {
			$def['title']           = 'WhatsApp Notification';
			$def['current_process'] = 'WhatsApp messages are sent manually.';
		}
		if ( 'customer_message' === $id && ! empty( $concepts['sms'] ) && empty( $concepts['whatsapp'] ) && empty( $concepts['email'] ) ) {
			$def['title']           = 'SMS Notification';
			$def['current_process'] = 'SMS messages are sent manually.';
		}

		$labels = self::category_labels();

		return array(
			'id'                 => $id,
			'category'           => $def['category'],
			'category_label'     => isset( $labels[ $def['category'] ] ) ? $labels[ $def['category'] ] : $def['category'],
			'title'              => $def['title'],
			'current_process'    => $def['current_process'],
			'process_basis'      => 'detected',
			'possible_trigger'   => $def['trigger'],
			'trigger_basis'      => 'inferred',
			'actions'            => $def['actions'],
			'potential_approach' => $approach,
			'potential_benefit'  => $def['benefit'],
			'complexity'         => $def['complexity'],
			'confidence'         => $confidence,
			'opportunity_level'  => $level,
			'level_label'        => $this->level_label( $level ),
			'review_note'        => ( 'low' === $confidence ) ? 'This may be worth reviewing.' : '',
			'services'           => $services,
			'specificity'        => $def['specificity'],
			'score'              => $score,
		);
	}

	/**
	 * @return array
	 */
	private function definitions() {
		return array(
			'crm_books'             => array(
				'category'        => 'finance',
				'title'           => 'CRM → Books',
				'current_process' => 'Finance manually creates an invoice after a deal is closed.',
				'trigger'         => 'Deal is marked closed or won',
				'actions'         => array( 'Create invoice', 'Update the CRM record', 'Notify finance' ),
				'benefit'         => 'Reduce duplicate data entry between sales and finance.',
				'complexity'      => 'medium',
				'confidence'      => 'high',
				'specificity'     => 90,
				'cross_system'    => true,
			),
			'lead_assignment'       => array(
				'category'        => 'lead_management',
				'title'           => 'Lead Assignment',
				'current_process' => 'Someone manually reviews incoming leads and assigns them to a salesperson.',
				'trigger'         => 'New lead created',
				'actions'         => array( 'Check lead attributes', 'Assign salesperson' ),
				'benefit'         => 'Reduce repetitive manual assignment.',
				'complexity'      => 'low',
				'confidence'      => 'high',
				'specificity'     => 88,
				'cross_system'    => false,
			),
			'lead_capture'          => array(
				'category'        => 'lead_management',
				'title'           => 'Lead Capture',
				'current_process' => 'Someone manually checks a website form and creates a CRM record.',
				'trigger'         => 'Website form submitted',
				'actions'         => array( 'Create CRM lead', 'Store the source details' ),
				'benefit'         => 'Reduce manual re-entry of leads that already arrive online.',
				'complexity'      => 'low',
				'confidence'      => 'high',
				'specificity'     => 84,
				'cross_system'    => true,
			),
			'followup_task'         => array(
				'category'        => 'task_management',
				'title'           => 'Follow-up Tasks',
				'current_process' => 'Follow-up tasks are created manually.',
				'trigger'         => 'Lead or deal activity',
				'actions'         => array( 'Create a follow-up task', 'Set a due date' ),
				'benefit'         => 'Consistent follow-up without manual task creation.',
				'complexity'      => 'low',
				'confidence'      => 'high',
				'specificity'     => 80,
				'cross_system'    => false,
			),
			'data_sync'             => array(
				'category'        => 'data_synchronization',
				'title'           => 'Data Synchronization',
				'current_process' => 'Customer data is copied manually between CRM and another system.',
				'trigger'         => 'A record is created or updated',
				'actions'         => array( 'Send the record to the other system', 'Update both sides' ),
				'benefit'         => 'Reduce repetitive copying between systems.',
				'complexity'      => 'medium',
				'confidence'      => 'high',
				'specificity'     => 86,
				'cross_system'    => true,
			),
			'reporting'             => array(
				'category'        => 'reporting',
				'title'           => 'Scheduled Reporting',
				'current_process' => 'A report is prepared manually from CRM data.',
				'trigger'         => 'A recurring schedule',
				'actions'         => array( 'Gather CRM data', 'Prepare the report', 'Share it with the team' ),
				'benefit'         => 'This process may be a good candidate for scheduled reporting and could reduce repetitive spreadsheet work.',
				'complexity'      => 'medium',
				'confidence'      => 'high',
				'specificity'     => 76,
				'cross_system'    => false,
			),
			'ecommerce_crm'         => array(
				'category'        => 'integration',
				'title'           => 'Ecommerce → CRM',
				'current_process' => 'Ecommerce activity is brought into CRM manually.',
				'trigger'         => 'An order or store form is submitted',
				'actions'         => array( 'Create or update the CRM record' ),
				'benefit'         => 'Reduce manual transfer of store activity into CRM.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 74,
				'cross_system'    => true,
			),
			'desk_process'          => array(
				'category'        => 'support',
				'title'           => 'Support Process',
				'current_process' => 'A support step is handled manually in the desk process.',
				'trigger'         => 'A ticket is created or changes status',
				'actions'         => array( 'Route the ticket', 'Notify the right person' ),
				'benefit'         => 'This may be a good candidate for Zoho Desk automation and could reduce repetitive ticket handling.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 70,
				'cross_system'    => false,
			),
			'campaigns_sync'        => array(
				'category'        => 'marketing',
				'title'           => 'CRM → Campaigns',
				'current_process' => 'Marketing lists or campaign updates are handled manually.',
				'trigger'         => 'A CRM record meets campaign criteria',
				'actions'         => array( 'Add or update the campaign list' ),
				'benefit'         => 'Reduce manual list updates between CRM and campaigns.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 68,
				'cross_system'    => true,
			),
			'approval'              => array(
				'category'        => 'approvals',
				'title'           => 'Approval Routing',
				'current_process' => 'An approval step is chased or recorded manually.',
				'trigger'         => 'A record is submitted for approval',
				'actions'         => array( 'Request approval', 'Update the record when a decision is made' ),
				'benefit'         => 'This may be a good candidate for automation and could reduce manual approval chasing.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 64,
				'cross_system'    => false,
			),
			'duplicate_check'       => array(
				'category'        => 'data_entry',
				'title'           => 'Duplicate Checking',
				'current_process' => 'Someone manually checks for duplicate records.',
				'trigger'         => 'A record is created',
				'actions'         => array( 'Compare key fields', 'Flag or block a likely duplicate' ),
				'benefit'         => 'Reduce repetitive duplicate checks. A review would confirm which fields are reliable enough to match on.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 66,
				'cross_system'    => false,
			),
			'document_generation'   => array(
				'category'        => 'sales_automation',
				'title'           => 'Document Generation',
				'current_process' => 'Documents or PDFs are prepared manually from record data.',
				'trigger'         => 'A deal or record reaches a chosen stage',
				'actions'         => array( 'Generate the document', 'Store or send it' ),
				'benefit'         => 'This may be a good candidate for document automation and could reduce repetitive document preparation.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 63,
				'cross_system'    => false,
			),
			'payment_notification'  => array(
				'category'        => 'finance',
				'title'           => 'Payment Notification',
				'current_process' => 'Someone manually notifies the team or the customer when a payment happens.',
				'trigger'         => 'A payment is recorded',
				'actions'         => array( 'Notify the relevant people', 'Update the related record' ),
				'benefit'         => 'Reduce manual payment notifications.',
				'complexity'      => 'low',
				'confidence'      => 'medium',
				'specificity'     => 60,
				'cross_system'    => true,
			),
			'customer_message'      => array(
				'category'        => 'customer_communication',
				'title'           => 'Customer Notification',
				'current_process' => 'Customer messages are sent manually.',
				'trigger'         => 'A record event that should notify the customer',
				'actions'         => array( 'Send the message' ),
				'benefit'         => 'Reduce repetitive manual messages. The channel still needs a technical review.',
				'complexity'      => 'low',
				'confidence'      => 'medium',
				'specificity'     => 58,
				'cross_system'    => false,
			),
			'reminder'              => array(
				'category'        => 'notifications',
				'title'           => 'Reminders',
				'current_process' => 'Reminders are sent or tracked manually.',
				'trigger'         => 'A due date or inactivity period',
				'actions'         => array( 'Create a reminder', 'Notify the owner' ),
				'benefit'         => 'Reduce manually tracked reminders.',
				'complexity'      => 'low',
				'confidence'      => 'medium',
				'specificity'     => 57,
				'cross_system'    => false,
			),
			'escalation'            => array(
				'category'        => 'notifications',
				'title'           => 'Escalation',
				'current_process' => 'Escalations are noticed and passed on manually.',
				'trigger'         => 'A time threshold or status is reached',
				'actions'         => array( 'Notify a manager', 'Update the record' ),
				'benefit'         => 'This may be worth reviewing as a candidate for automatic escalation.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 56,
				'cross_system'    => false,
			),
			'api_integration'       => array(
				'category'        => 'integration',
				'title'           => 'External Integration',
				'current_process' => 'Data needs to move between Zoho and another system.',
				'trigger'         => 'A record event or an incoming webhook',
				'actions'         => array( 'Exchange the relevant fields' ),
				'benefit'         => 'Reduce manual transfer. The external system needs a technical review before an approach is confirmed.',
				'complexity'      => 'medium',
				'confidence'      => 'medium',
				'specificity'     => 72,
				'cross_system'    => true,
			),
			'creator_app'           => array(
				'category'        => 'custom_application',
				'title'           => 'Custom Application',
				'current_process' => 'The process appears to sit outside standard CRM configuration.',
				'trigger'         => 'A custom process starts',
				'actions'         => array( 'Run the process in a purpose-built app' ),
				'benefit'         => 'This may be worth reviewing as a Zoho Creator process if standard CRM configuration is not enough.',
				'complexity'      => 'high',
				'confidence'      => 'low',
				'specificity'     => 50,
				'cross_system'    => false,
			),
			'task_creation'         => array(
				'category'        => 'task_management',
				'title'           => 'Task Creation',
				'current_process' => 'Tasks are created manually.',
				'trigger'         => 'A record event',
				'actions'         => array( 'Create a task' ),
				'benefit'         => 'Reduce manual task creation.',
				'complexity'      => 'low',
				'confidence'      => 'medium',
				'specificity'     => 55,
				'cross_system'    => false,
			),
			'deal_creation'         => array(
				'category'        => 'sales_automation',
				'title'           => 'Deal Creation',
				'current_process' => 'Deals are created manually from another record.',
				'trigger'         => 'A lead converts or qualifies',
				'actions'         => array( 'Create the deal', 'Copy the relevant fields' ),
				'benefit'         => 'Reduce manual deal creation.',
				'complexity'      => 'low',
				'confidence'      => 'medium',
				'specificity'     => 54,
				'cross_system'    => false,
			),
			'status_update'         => array(
				'category'        => 'sales_automation',
				'title'           => 'Status Updates',
				'current_process' => 'Record status is updated manually.',
				'trigger'         => 'A related activity happens',
				'actions'         => array( 'Update the status' ),
				'benefit'         => 'This may be worth reviewing if the status always follows a clear event.',
				'complexity'      => 'low',
				'confidence'      => 'low',
				'specificity'     => 40,
				'cross_system'    => false,
			),
			'generic_data_entry'    => array(
				'category'        => 'data_entry',
				'title'           => 'Manual Data Entry',
				'current_process' => 'Information is entered manually.',
				'trigger'         => 'Not confirmed from the description',
				'actions'         => array( 'Enter the record' ),
				'benefit'         => 'This may be worth reviewing. A more specific description would narrow the approach.',
				'complexity'      => 'medium',
				'confidence'      => 'low',
				'specificity'     => 30,
				'cross_system'    => false,
			),
		);
	}

	/**
	 * @param string $id       Rule id.
	 * @param array  $concepts Concepts.
	 * @param array  $context  Context.
	 * @return array
	 */
	private function approaches_for( $id, array $concepts, array $context ) {
		$assignment = $this->ctx( $context, 'assignment_method' );
		$accounting = $this->ctx( $context, 'accounting_system' );
		$sync       = $this->ctx( $context, 'sync_systems' );

		switch ( $id ) {
			case 'lead_assignment':
				$items = array( 'Zoho CRM Assignment Rules', 'Workflow' );
				if ( 'availability' === $assignment || 'manual_decision' === $assignment ) {
					$items[] = 'Deluge if assignment depends on custom logic';
				} elseif ( 'territory' === $assignment ) {
					$items[] = 'Territory rules, where the territory model already exists';
				}
				return $items;
			case 'lead_capture':
				return array( 'Website → CRM integration', 'Workflow' );
			case 'followup_task':
			case 'task_creation':
			case 'reminder':
				return array( 'Zoho CRM Workflow' );
			case 'crm_books':
				if ( 'other_accounting' === $accounting ) {
					return array( 'Zoho Flow', 'API Integration' );
				}
				if ( 'excel' === $accounting ) {
					return array( 'Document generation', 'Deluge if the invoice must be calculated from CRM data' );
				}
				if ( 'zoho_invoice' === $accounting ) {
					return array( 'Workflow', 'Zoho Invoice integration' );
				}
				return array( 'Workflow', 'CRM + Zoho Books integration', 'Deluge if several steps must run together' );
			case 'data_sync':
				if ( 'crm_books' === $sync || 'zoho_books' === $accounting ) {
					return array( 'Zoho Integration', 'Workflow' );
				}
				if ( 'spreadsheets' === $sync ) {
					return array( 'Scheduled reporting', 'Zoho Analytics' );
				}
				if ( 'crm_other_zoho' === $sync ) {
					return array( 'Zoho Flow', 'Native Zoho automation where the apps already connect' );
				}
				return array( 'Zoho Flow', 'API Integration' );
			case 'reporting':
				$items = array( 'Scheduled CRM report', 'Zoho Analytics' );
				if ( ! empty( $concepts['excel'] ) || ! empty( $concepts['export'] ) ) {
					$items[] = 'Native Zoho automation for scheduled delivery';
				}
				return $items;
			case 'ecommerce_crm':
			case 'api_integration':
				return array( 'API Integration', 'Zoho Flow' );
			case 'customer_message':
				if ( ! empty( $concepts['whatsapp'] ) || ! empty( $concepts['sms'] ) ) {
					return array( 'Zoho Flow', 'API Integration', 'Workflow for the CRM record event' );
				}
				return array( 'Workflow', 'Email notification' );
			case 'desk_process':
				return array( 'Zoho Desk workflow', 'Assignment rules, if routing is criteria-based' );
			case 'campaigns_sync':
				return array( 'CRM → Campaigns sync', 'Workflow' );
			case 'approval':
				return array( 'Workflow', 'Deluge if the approval path needs custom logic' );
			case 'duplicate_check':
				return array( 'Duplicate check rules', 'Deluge if matching needs custom logic' );
			case 'document_generation':
				return array( 'CRM template / document merge', 'Deluge if the document depends on custom calculations' );
			case 'payment_notification':
				return array( 'Zoho Books automation', 'Workflow' );
			case 'escalation':
				return array( 'Workflow', 'Zoho Desk escalation, if this is a ticket process' );
			case 'creator_app':
				return array( 'Zoho Creator' );
			case 'deal_creation':
			case 'status_update':
				return array( 'Workflow' );
			default:
				return array( 'Workflow' );
		}
	}

	/**
	 * @param string $id       Rule id.
	 * @param array  $approach Approach labels.
	 * @param array  $context  Context.
	 * @return array
	 */
	private function services_for( $id, array $approach, array $context ) {
		$catalog  = self::service_catalog();
		$services = array();
		$products = isset( $context['products']['value'] ) ? (array) $context['products']['value'] : array();
		$blob     = strtolower( implode( ' ', $approach ) );

		if ( false !== strpos( $blob, 'analytics' ) || 'reporting' === $id ) {
			$services[] = $catalog['reporting'];
		}
		if ( false !== strpos( $blob, 'api' ) || in_array( $id, array( 'api_integration', 'ecommerce_crm' ), true ) ) {
			$services[] = $catalog['api'];
		}
		if ( false !== strpos( $blob, 'deluge' ) ) {
			$services[] = $catalog['deluge'];
		}
		if ( 'creator_app' === $id || false !== strpos( $blob, 'creator' ) ) {
			$services[] = $catalog['creator'];
		}
		if ( in_array( $id, array( 'data_sync', 'crm_books', 'lead_capture', 'campaigns_sync' ), true ) || false !== strpos( $blob, 'integration' ) || false !== strpos( $blob, 'zoho flow' ) ) {
			$services[] = $catalog['integration'];
		}
		if ( in_array( 'zoho_one', $products, true ) || in_array( 'multiple', $products, true ) ) {
			$services[] = $catalog['zoho_one'];
		}
		if ( in_array( $id, array( 'lead_assignment', 'lead_capture', 'followup_task', 'task_creation', 'deal_creation', 'customer_message', 'reminder' ), true ) ) {
			$services[] = $catalog['crm_automation'];
		}
		if ( 'desk_process' === $id && ! in_array( $catalog['consultancy'], $services, true ) ) {
			$services[] = $catalog['consultancy'];
		}
		if ( empty( $services ) ) {
			$services[] = $catalog['consultancy'];
		}

		return array_values( array_unique( $services ) );
	}

	/**
	 * @param array $opportunities Public opportunities — services already copied.
	 * @param array $context       Context.
	 * @return array
	 */
	private function collect_services( array $opportunities, array $context ) {
		$services = array();
		foreach ( $opportunities as $opportunity ) {
			if ( ! empty( $opportunity['services'] ) && is_array( $opportunity['services'] ) ) {
				foreach ( $opportunity['services'] as $service ) {
					$services[] = $service;
				}
			}
		}
		return array_values( array_unique( $services ) );
	}

	/**
	 * @param array $context Context.
	 * @param bool  $cross   Cross-system process.
	 * @param int   $actions Action count.
	 * @return int
	 */
	private function score_opportunity( array $context, $cross, $actions ) {
		$weights = $this->config['weights'];
		$score   = 0;
		$score  += $this->weight_lookup( $weights['frequency'], $this->ctx( $context, 'frequency' ) );
		$score  += $this->weight_lookup( $weights['effort'], $this->ctx( $context, 'time_per_occurrence' ) );
		$score  += $this->weight_lookup( $weights['people'], $this->ctx( $context, 'people' ) );
		$score  += $this->weight_lookup( $weights['manual'], $this->ctx( $context, 'existing_automation' ) );

		if ( $cross ) {
			$score += (int) $weights['cross_system'];
		}

		$frequency = $this->ctx( $context, 'frequency' );
		if ( in_array( $frequency, array( 'several_times_a_day', 'daily', 'several_times_a_week' ), true ) ) {
			$score += (int) $weights['repetition'];
		}

		$score += min( 6, max( 0, ( (int) $actions - 1 ) * 2 ) );

		if ( 'fully_automated' === $this->ctx( $context, 'existing_automation' ) ) {
			$score = (int) round( $score * 0.25 );
		}

		return max( 0, min( 100, (int) $score ) );
	}

	/**
	 * @param array  $map Map.
	 * @param string $key Key.
	 * @return int
	 */
	private function weight_lookup( array $map, $key ) {
		if ( '' === $key || 'not_sure' === $key ) {
			$fallback = isset( $map['unknown'] ) ? $map['unknown'] : 0;
			if ( 'not_sure' === $key && isset( $map['not_sure'] ) ) {
				return (int) $map['not_sure'];
			}
			return (int) $fallback;
		}
		return isset( $map[ $key ] ) ? (int) $map[ $key ] : (int) ( isset( $map['unknown'] ) ? $map['unknown'] : 0 );
	}

	/**
	 * @param int   $score   Score.
	 * @param array $context Context.
	 * @return string
	 */
	private function level_for_score( $score, array $context ) {
		if ( 'fully_automated' === $this->ctx( $context, 'existing_automation' ) ) {
			return 'low';
		}
		if ( $score >= (int) $this->config['threshold_high'] ) {
			return 'high';
		}
		if ( $score >= (int) $this->config['threshold_moderate'] ) {
			return 'moderate';
		}
		return 'low';
	}

	/**
	 * @param string $level Level key.
	 * @return string
	 */
	private function level_label( $level ) {
		$map = array(
			'low'      => 'Low opportunity',
			'moderate' => 'Moderate opportunity',
			'high'     => 'High opportunity',
		);
		return isset( $map[ $level ] ) ? $map[ $level ] : 'Moderate opportunity';
	}

	/**
	 * Remove the raw score before the result leaves the analyzer.
	 *
	 * @param array $item Internal opportunity.
	 * @return array
	 */
	private function to_public_opportunity( array $item ) {
		unset( $item['score'], $item['specificity'] );
		return $item;
	}

	/**
	 * Indicative monthly manual hours. Null unless frequency, time, and people are known.
	 *
	 * @param array $context Context.
	 * @return array|null
	 */
	public function estimate_workload( array $context ) {
		$frequency = $this->ctx( $context, 'frequency' );
		$time      = $this->ctx( $context, 'time_per_occurrence' );
		$people    = $this->ctx( $context, 'people' );

		if ( '' === $frequency || 'not_sure' === $frequency || '' === $time || 'not_sure' === $time || '' === $people ) {
			return null;
		}

		$occurrences = $this->frequency_occurrences();
		if ( ! isset( $occurrences[ $frequency ] ) ) {
			return null;
		}

		$minutes = $this->time_bands();
		$heads   = $this->people_bands();
		if ( ! isset( $minutes[ $time ] ) || ! isset( $heads[ $people ] ) ) {
			return null;
		}

		$occ = (float) $occurrences[ $frequency ];
		$min = ( $occ * $minutes[ $time ][0] * $heads[ $people ][0] ) / 60;
		$max = ( $occ * $minutes[ $time ][1] * $heads[ $people ][1] ) / 60;

		return array(
			'min'         => (int) round( $min ),
			'max'         => max( (int) round( $min ), (int) round( $max ) ),
			'label'       => 'Indicative estimate based on the information provided.',
			'assumptions' => $this->assumption_lines( $frequency ),
			'basis'       => array(
				'frequency' => $context['frequency']['basis'],
				'time'      => $context['time_per_occurrence']['basis'],
				'people'    => $context['people']['basis'],
			),
		);
	}

	/**
	 * @return array
	 */
	private function frequency_occurrences() {
		$days   = (float) $this->config['working_days_per_month'];
		$weekly = (float) $this->config['weekly_occurrences_per_month'];
		return array(
			'several_times_a_day' => $days * (float) $this->config['several_times_a_day_count'],
			'daily'               => $days,
			'several_times_a_week'=> $weekly * (float) $this->config['several_times_a_week_count'],
			'weekly'              => $weekly,
			'monthly'             => (float) $this->config['monthly_occurrences'],
			'occasionally'        => (float) $this->config['occasionally_per_month'],
		);
	}

	/**
	 * @return array
	 */
	private function time_bands() {
		$hour_max = (int) $this->config['more_than_hour_max_minutes'];
		return array(
			'lt_5'  => array( 1, 5 ),
			'5-15'  => array( 5, 15 ),
			'15-30' => array( 15, 30 ),
			'30-60' => array( 30, 60 ),
			'gt_60' => array( 60, max( 60, $hour_max ) ),
		);
	}

	/**
	 * @return array
	 */
	private function people_bands() {
		$max = max( 50, (int) $this->config['people_50_plus_max'] );
		return array(
			'just_me' => array( 1, 1 ),
			'2-5'     => array( 2, 5 ),
			'6-20'    => array( 6, 20 ),
			'21-50'   => array( 21, 50 ),
			'50+'     => array( 50, $max ),
		);
	}

	/**
	 * @param string $frequency Frequency key.
	 * @return array
	 */
	private function assumption_lines( $frequency ) {
		$lines   = array();
		$days    = $this->config['working_days_per_month'];
		$weekly  = $this->config['weekly_occurrences_per_month'];
		$per_day = $this->config['several_times_a_day_count'];
		$per_wk  = $this->config['several_times_a_week_count'];

		if ( 'several_times_a_day' === $frequency ) {
			$lines[] = 'Several times a day uses a conservative default of ' . $per_day . ' occurrences per working day, across ' . $days . ' working days per month.';
		} elseif ( 'daily' === $frequency ) {
			$lines[] = 'Daily processes use ' . $days . ' working days per month.';
		} elseif ( 'several_times_a_week' === $frequency ) {
			$lines[] = 'Several times a week uses about ' . $per_wk . ' occurrences per week, or about ' . $weekly . ' weeks per month.';
		} elseif ( 'weekly' === $frequency ) {
			$lines[] = 'Weekly processes use about ' . $weekly . ' occurrences per month.';
		} elseif ( 'monthly' === $frequency ) {
			$lines[] = 'Monthly processes use 1 occurrence per month.';
		} elseif ( 'occasionally' === $frequency ) {
			$lines[] = 'Occasionally is estimated as about ' . $this->config['occasionally_per_month'] . ' occurrence per month.';
		}

		$lines[] = 'This is an indication of manual workload, not guaranteed time savings.';
		return $lines;
	}

	/**
	 * @param array $context Context.
	 * @return array
	 */
	private function context_notes( array $context ) {
		$labels = array(
			'products'            => 'Zoho products',
			'frequency'           => 'Frequency',
			'people'              => 'People involved',
			'time_per_occurrence' => 'Time each time',
			'existing_automation' => 'Current automation',
		);
		$value_labels = array(
			'crm' => 'CRM',
			'books' => 'Books',
			'desk' => 'Desk',
			'creator' => 'Creator',
			'campaigns' => 'Campaigns',
			'analytics' => 'Analytics',
			'zoho_one' => 'Zoho One',
			'multiple' => 'Multiple Zoho apps',
			'other' => 'Other',
			'several_times_a_day' => 'Several times a day',
			'daily' => 'Daily',
			'several_times_a_week' => 'Several times a week',
			'weekly' => 'Weekly',
			'monthly' => 'Monthly',
			'occasionally' => 'Occasionally',
			'just_me' => 'Just me',
			'2-5' => '2–5',
			'6-20' => '6–20',
			'21-50' => '21–50',
			'50+' => '50+',
			'lt_5' => 'Less than 5 minutes',
			'5-15' => '5–15 minutes',
			'15-30' => '15–30 minutes',
			'30-60' => '30–60 minutes',
			'gt_60' => 'More than 1 hour',
			'fully_automated' => 'Fully automated',
			'partially_automated' => 'Partially automated',
			'mostly_manual' => 'Mostly manual',
			'completely_manual' => 'Completely manual',
		);

		$notes = array();
		foreach ( $labels as $key => $label ) {
			if ( empty( $context[ $key ]['value'] ) || 'unknown' === $context[ $key ]['basis'] ) {
				continue;
			}
			$value = $context[ $key ]['value'];
			if ( is_array( $value ) ) {
				$parts = array();
				foreach ( $value as $item ) {
					if ( 'multiple' === $item ) {
						continue;
					}
					$parts[] = isset( $value_labels[ $item ] ) ? $value_labels[ $item ] : $item;
				}
				$display = implode( ', ', $parts );
			} else {
				$display = isset( $value_labels[ $value ] ) ? $value_labels[ $value ] : $value;
			}
			if ( '' === $display ) {
				continue;
			}
			$notes[] = array(
				'label' => $label,
				'value' => $display,
				'basis' => $context[ $key ]['basis'],
			);
		}
		return $notes;
	}

	/**
	 * @param array  $context Context.
	 * @param string $key     Key.
	 * @return string
	 */
	private function ctx( array $context, $key ) {
		if ( empty( $context[ $key ]['value'] ) || is_array( $context[ $key ]['value'] ) ) {
			return '';
		}
		return (string) $context[ $key ]['value'];
	}

	/**
	 * @param mixed  $value Raw value.
	 * @param string $list  Whitelist name.
	 * @return string
	 */
	private function whitelist( $value, $list ) {
		$allowed = self::allowed_values();
		if ( ! isset( $allowed[ $list ] ) ) {
			return '';
		}
		$value = trim( (string) $value );
		return in_array( $value, $allowed[ $list ], true ) ? $value : '';
	}
}
