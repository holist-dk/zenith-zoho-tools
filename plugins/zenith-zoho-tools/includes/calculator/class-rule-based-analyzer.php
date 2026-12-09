<?php
/**
 * Deterministic rule-based requirement analyzer.
 *
 * Uses keyword/concept scoring. Designed so an AI analyzer can replace this
 * class later without changing pricing logic.
 *
 * Scoring model:
 * - Apps / customization / integration prefer clarification answers when present
 * - Text fills gaps and adds specialty signals (migration, portal, etc.)
 * - Avoids double-counting the same work category
 *
 * @package Zenith_Zoho_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Rule_Based_Requirement_Analyzer implements Zenith_Requirement_Analyzer_Interface {

	/**
	 * Concept patterns used for soft matching (not exact-only keywords).
	 *
	 * @var array
	 */
	private $concept_patterns = array(
		'crm'                => array( 'crm', 'sales pipeline', 'sales process', 'leads', 'deals', 'contacts module' ),
		'books'              => array( 'books', 'accounting', 'invoicing', 'finance', 'gst', 'bookkeeping' ),
		'creator'            => array( 'creator', 'custom app', 'custom application', 'low code', 'low-code' ),
		'desk'               => array( 'desk', 'helpdesk', 'ticketing', 'customer support', 'support tickets' ),
		'campaigns'          => array( 'campaigns', 'email marketing', 'newsletter', 'marketing automation' ),
		'zoho_one'           => array( 'zoho one', 'multiple zoho', 'entire zoho', 'zoho suite', 'zoho ecosystem' ),
		'automation'         => array( 'automat', 'workflow', 'blueprint', 'assignment rule' ),
		'deluge'             => array( 'deluge', 'custom function', 'custom script', 'serverless function' ),
		'integration'        => array( 'integrat', 'api', 'webhook', 'third[- ]party', 'connect .* system', 'zapier', 'make.com' ),
		'migration'          => array( 'migrat', 'data import', 'import data', 'move from', 'switch from' ),
		'website'            => array( 'website', 'web form', 'landing page', 'wordpress', 'ecommerce', 'e-commerce', 'shopify', 'woocommerce' ),
		'messaging'          => array( 'whatsapp', 'sms', 'twilio', 'messaging' ),
		'reporting'          => array( 'report', 'dashboard', 'analytics', 'kpi ' ),
		'portal'             => array( 'portal', 'customer portal', 'vendor portal', 'client portal' ),
		'multi_department'   => array( 'multiple department', 'multi department', 'cross[- ]department', 'entire organisation', 'entire organization', 'company[- ]wide' ),
		'implementation'     => array( 'implement', 'rollout', 'roll out', 'setup', 'set up', 'onboard' ),
		'support'            => array( 'ongoing support', 'maintenance', 'retain', 'managed service' ),
		'custom_development' => array( 'custom develop', 'custom module', 'build an app', 'build a custom' ),
	);

	/**
	 * Analyze input and produce complexity estimates + follow-up questions.
	 *
	 * @param array $input Sanitized input.
	 * @return array
	 */
	public function analyze( array $input ) {
		$requirements = isset( $input['requirements'] ) ? (string) $input['requirements'] : '';
		$text         = strtolower( $requirements );
		$detected     = $this->detect_concepts( $text );

		$score   = 10;
		$hours   = 16;
		$signals = array();
		$apps    = array();

		$has_app_answers    = ! empty( $input['applications'] ) && is_array( $input['applications'] );
		$has_custom_answer  = ! empty( $input['customization'] );
		$has_integ_answer   = array_key_exists( 'integration', $input ) && null !== $input['integration'] && '' !== $input['integration'];
		$has_users_answer   = ! empty( $input['users'] );

		// --- Applications ---
		if ( $has_app_answers ) {
			$this->score_applications_from_answers( $input['applications'], $score, $hours, $apps, $signals );
		} else {
			$this->score_applications_from_text( $detected, $score, $hours, $apps, $signals );
		}

		// --- Customization depth ---
		if ( $has_custom_answer ) {
			$this->score_customization_answer( $input['customization'], $score, $hours, $signals );
		} else {
			$this->score_customization_from_text( $detected, $score, $hours, $signals );
		}

		// --- Integration ---
		if ( $has_integ_answer ) {
			$this->score_integration_answer( $input['integration'], $score, $hours, $signals );
			// Website/messaging from text still add specialty weight when user said yes/not sure.
			if ( true === $input['integration'] || 'yes' === $input['integration'] || 'not_sure' === $input['integration'] ) {
				if ( ! empty( $detected['website'] ) ) {
					$hours   += 4;
					$score   += 3;
					$signals[] = 'Website connection';
				}
				if ( ! empty( $detected['messaging'] ) ) {
					$hours   += 3;
					$score   += 3;
					$signals[] = 'Messaging integration';
				}
			}
		} else {
			$this->score_integration_from_text( $detected, $score, $hours, $signals );
		}

		// --- Specialty extras from text (always additive, not duplicated by answers) ---
		if ( ! empty( $detected['migration'] ) ) {
			$score    += 10;
			$hours    += 12;
			$signals[] = 'Data migration';
		}
		if ( ! empty( $detected['reporting'] ) ) {
			$score    += 4;
			$hours    += 4;
			$signals[] = 'Reporting & analytics';
		}
		if ( ! empty( $detected['portal'] ) ) {
			$score    += 10;
			$hours    += 10;
			$signals[] = 'Portal development';
		}
		if ( ! empty( $detected['multi_department'] ) ) {
			$score    += 12;
			$hours    += 14;
			$signals[] = 'Multi-department rollout';
		}
		if ( ! empty( $detected['implementation'] ) && ( ! empty( $detected['zoho_one'] ) || count( $apps ) >= 2 || ( $has_app_answers && count( $input['applications'] ) >= 2 ) ) ) {
			$score    += 6;
			$hours    += 8;
			$signals[] = 'Implementation';
		}
		if ( ! empty( $detected['support'] ) ) {
			$score    += 3;
			$hours    += 4;
			$signals[] = 'Ongoing support';
		}
		if ( ! empty( $detected['custom_development'] ) && ! $has_custom_answer ) {
			// Already partly covered if creator/custom_app scored; only boost when no customization answer.
			if ( empty( $detected['creator'] ) ) {
				$score    += 12;
				$hours    += 14;
				$signals[] = 'Custom development';
			}
		}

		// --- Users / scale ---
		if ( $has_users_answer ) {
			$this->score_users_answer( $input['users'], $score, $hours, $signals );
		}

		$apps    = array_values( array_unique( $apps ) );
		$signals = array_values( array_unique( $signals ) );

		if ( empty( $signals ) ) {
			$signals[] = 'Zoho consulting';
		}

		$questions = $this->select_questions( $detected, $input, $apps );

		return array(
			'complexity_score' => (int) round( $score ),
			'estimated_hours'  => (int) max( 12, round( $hours ) ),
			'signals'          => $signals,
			'detected_apps'    => $apps,
			'questions'        => $questions,
		);
	}

	/**
	 * Soft-match concepts against requirement text.
	 *
	 * @param string $text Lowercased requirements.
	 * @return array
	 */
	private function detect_concepts( $text ) {
		$found = array();

		foreach ( $this->concept_patterns as $key => $patterns ) {
			foreach ( $patterns as $pattern ) {
				if ( false !== strpos( $pattern, '.*' ) || false !== strpos( $pattern, '[' ) ) {
					if ( preg_match( '/' . $pattern . '/i', $text ) ) {
						$found[ $key ] = true;
						break;
					}
				} elseif ( false !== strpos( $text, $pattern ) ) {
					$found[ $key ] = true;
					break;
				}
			}
		}

		return $found;
	}

	/**
	 * Score apps from multi-select answers.
	 *
	 * @param array $applications App keys.
	 * @param int   $score Score ref.
	 * @param int   $hours Hours ref.
	 * @param array $apps Apps ref.
	 * @param array $signals Signals ref.
	 */
	private function score_applications_from_answers( array $applications, &$score, &$hours, array &$apps, array &$signals ) {
		$map = array(
			'crm'       => array( 6, 6, 'CRM customization' ),
			'books'     => array( 7, 8, 'Zoho Books' ),
			'creator'   => array( 14, 16, 'Custom application' ),
			'desk'      => array( 6, 7, 'Zoho Desk' ),
			'campaigns' => array( 5, 5, 'Campaigns' ),
			'zoho_one'  => array( 16, 18, 'Zoho One' ),
			'other'     => array( 4, 4, 'Additional Zoho apps' ),
		);

		$counted = 0;
		foreach ( $applications as $app ) {
			$app = sanitize_key( (string) $app );
			if ( 'not_sure' === $app ) {
				$score   += 3;
				$hours   += 3;
				continue;
			}
			if ( isset( $map[ $app ] ) ) {
				$score    += $map[ $app ][0];
				$hours    += $map[ $app ][1];
				$apps[]    = $app;
				$signals[] = $map[ $app ][2];
				$counted++;
			}
		}

		if ( $counted >= 3 ) {
			$score    += 8;
			$hours    += 8;
			$signals[] = 'Multiple Zoho applications';
		}
	}

	/**
	 * Score apps from requirement text.
	 *
	 * @param array $detected Detected concepts.
	 * @param int   $score Score ref.
	 * @param int   $hours Hours ref.
	 * @param array $apps Apps ref.
	 * @param array $signals Signals ref.
	 */
	private function score_applications_from_text( array $detected, &$score, &$hours, array &$apps, array &$signals ) {
		$map = array(
			'crm'       => array( 6, 6, 'crm', 'CRM customization' ),
			'books'     => array( 7, 8, 'books', 'Zoho Books' ),
			'creator'   => array( 14, 16, 'creator', 'Custom application' ),
			'desk'      => array( 6, 7, 'desk', 'Zoho Desk' ),
			'campaigns' => array( 5, 5, 'campaigns', 'Campaigns' ),
			'zoho_one'  => array( 16, 18, 'zoho_one', 'Zoho One' ),
		);

		$count = 0;
		foreach ( $map as $key => $row ) {
			if ( ! empty( $detected[ $key ] ) ) {
				$score    += $row[0];
				$hours    += $row[1];
				$apps[]    = $row[2];
				$signals[] = $row[3];
				$count++;
			}
		}

		if ( $count >= 3 ) {
			$score    += 8;
			$hours    += 8;
			$signals[] = 'Multiple Zoho applications';
		}
	}

	/**
	 * Score customization answer.
	 *
	 * @param string $custom Answer key.
	 * @param int    $score Score ref.
	 * @param int    $hours Hours ref.
	 * @param array  $signals Signals ref.
	 */
	private function score_customization_answer( $custom, &$score, &$hours, array &$signals ) {
		$custom = sanitize_key( (string) $custom );
		$map    = array(
			'configuration' => array( 4, 4, 'Configuration and setup' ),
			'automation'    => array( 8, 8, 'Automation' ),
			'deluge'        => array( 14, 14, 'Deluge / custom functions' ),
			'integrations'  => array( 12, 12, 'Advanced integrations' ),
			'custom_app'    => array( 16, 18, 'Custom application development' ),
			'not_sure'      => array( 5, 5, 'Consultation scoping' ),
		);
		if ( isset( $map[ $custom ] ) ) {
			$score    += $map[ $custom ][0];
			$hours    += $map[ $custom ][1];
			$signals[] = $map[ $custom ][2];
		}
	}

	/**
	 * Score customization depth from text.
	 *
	 * @param array $detected Detected concepts.
	 * @param int   $score Score ref.
	 * @param int   $hours Hours ref.
	 * @param array $signals Signals ref.
	 */
	private function score_customization_from_text( array $detected, &$score, &$hours, array &$signals ) {
		if ( ! empty( $detected['deluge'] ) || ! empty( $detected['custom_development'] ) ) {
			$score    += 14;
			$hours    += 14;
			$signals[] = ! empty( $detected['deluge'] ) ? 'Deluge / custom functions' : 'Custom development';
		} elseif ( ! empty( $detected['automation'] ) ) {
			$score    += 8;
			$hours    += 8;
			$signals[] = 'Automation';
		} elseif ( ! empty( $detected['implementation'] ) ) {
			$score    += 4;
			$hours    += 4;
			$signals[] = 'Configuration and setup';
		}
	}

	/**
	 * Score integration answer.
	 *
	 * @param mixed $integration Answer.
	 * @param int   $score Score ref.
	 * @param int   $hours Hours ref.
	 * @param array $signals Signals ref.
	 */
	private function score_integration_answer( $integration, &$score, &$hours, array &$signals ) {
		if ( true === $integration || 'yes' === $integration || 1 === $integration || '1' === $integration ) {
			$score    += 10;
			$hours    += 10;
			$signals[] = 'Integration';
		} elseif ( 'not_sure' === $integration ) {
			$score += 3;
			$hours += 3;
		}
	}

	/**
	 * Score integration-related concepts from text.
	 *
	 * @param array $detected Detected concepts.
	 * @param int   $score Score ref.
	 * @param int   $hours Hours ref.
	 * @param array $signals Signals ref.
	 */
	private function score_integration_from_text( array $detected, &$score, &$hours, array &$signals ) {
		if ( ! empty( $detected['integration'] ) ) {
			$score    += 10;
			$hours    += 10;
			$signals[] = 'API integration';
		}
		if ( ! empty( $detected['website'] ) ) {
			$score    += 5;
			$hours    += 5;
			$signals[] = 'Website connection';
		}
		if ( ! empty( $detected['messaging'] ) ) {
			$score    += 5;
			$hours    += 4;
			$signals[] = 'Messaging integration';
		}
	}

	/**
	 * Score user-scale answer.
	 *
	 * @param string $users Answer.
	 * @param int    $score Score ref.
	 * @param int    $hours Hours ref.
	 * @param array  $signals Signals ref.
	 */
	private function score_users_answer( $users, &$score, &$hours, array &$signals ) {
		$users = sanitize_text_field( (string) $users );
		$map   = array(
			'1-5'    => array( 0, 0 ),
			'6-20'   => array( 3, 3 ),
			'21-50'  => array( 6, 6 ),
			'51-100' => array( 10, 10 ),
			'100+'   => array( 14, 14 ),
		);
		if ( isset( $map[ $users ] ) ) {
			$score += $map[ $users ][0];
			$hours += $map[ $users ][1];
			if ( in_array( $users, array( '51-100', '100+' ), true ) ) {
				$signals[] = 'Larger user base';
			}
		}
	}

	/**
	 * Choose ~1–3 clarification questions based on what is still unknown.
	 *
	 * @param array $detected Detected concepts.
	 * @param array $input    Current input.
	 * @param array $apps     Detected apps.
	 * @return array
	 */
	private function select_questions( array $detected, array $input, array $apps ) {
		if ( ! empty( $input['applications'] ) || ! empty( $input['customization'] ) || isset( $input['integration'] ) || ! empty( $input['users'] ) ) {
			return array();
		}

		$questions = array();
		$catalog   = $this->question_catalog();

		$has_app_signal = ! empty( $detected['crm'] ) || ! empty( $detected['books'] ) || ! empty( $detected['creator'] )
			|| ! empty( $detected['desk'] ) || ! empty( $detected['campaigns'] ) || ! empty( $detected['zoho_one'] );

		if ( ! $has_app_signal ) {
			$questions[] = $catalog['applications'];
		}

		$has_depth = ! empty( $detected['automation'] ) || ! empty( $detected['deluge'] )
			|| ! empty( $detected['custom_development'] ) || ! empty( $detected['integration'] );

		if ( ! $has_depth ) {
			$questions[] = $catalog['customization'];
		} elseif ( empty( $detected['integration'] ) && empty( $detected['website'] ) && empty( $detected['messaging'] ) ) {
			$questions[] = $catalog['integration'];
		}

		$needs_scale = ! empty( $detected['zoho_one'] ) || ! empty( $detected['multi_department'] )
			|| ! empty( $detected['custom_development'] ) || ! empty( $detected['implementation'] )
			|| count( $apps ) >= 2 || count( $questions ) < 2;

		if ( $needs_scale && count( $questions ) < 3 ) {
			$questions[] = $catalog['users'];
		}

		if ( empty( $questions ) ) {
			$questions[] = $catalog['customization'];
		}

		return array_slice( $questions, 0, 3 );
	}

	/**
	 * Question definitions used by the frontend.
	 *
	 * @return array
	 */
	private function question_catalog() {
		return array(
			'applications'  => array(
				'id'       => 'applications',
				'type'     => 'multi',
				'label'    => 'Which Zoho applications are involved?',
				'required' => true,
				'options'  => array(
					array( 'value' => 'crm', 'label' => 'Zoho CRM' ),
					array( 'value' => 'books', 'label' => 'Zoho Books' ),
					array( 'value' => 'creator', 'label' => 'Zoho Creator' ),
					array( 'value' => 'desk', 'label' => 'Zoho Desk' ),
					array( 'value' => 'campaigns', 'label' => 'Zoho Campaigns' ),
					array( 'value' => 'zoho_one', 'label' => 'Zoho One / Multiple Zoho apps' ),
					array( 'value' => 'other', 'label' => 'Other' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'customization' => array(
				'id'       => 'customization',
				'type'     => 'single',
				'label'    => 'What level of customization do you need?',
				'required' => true,
				'options'  => array(
					array( 'value' => 'configuration', 'label' => 'Configuration and setup' ),
					array( 'value' => 'automation', 'label' => 'Automation and workflows' ),
					array( 'value' => 'deluge', 'label' => 'Custom functions / Deluge' ),
					array( 'value' => 'integrations', 'label' => 'Advanced integrations' ),
					array( 'value' => 'custom_app', 'label' => 'Custom application development' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'integration'   => array(
				'id'       => 'integration',
				'type'     => 'single',
				'label'    => 'Do you need to connect Zoho with other systems?',
				'required' => true,
				'options'  => array(
					array( 'value' => 'yes', 'label' => 'Yes' ),
					array( 'value' => 'no', 'label' => 'No' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'users'         => array(
				'id'       => 'users',
				'type'     => 'single',
				'label'    => 'Approximately how many users will use the system?',
				'required' => true,
				'options'  => array(
					array( 'value' => '1-5', 'label' => '1–5' ),
					array( 'value' => '6-20', 'label' => '6–20' ),
					array( 'value' => '21-50', 'label' => '21–50' ),
					array( 'value' => '51-100', 'label' => '51–100' ),
					array( 'value' => '100+', 'label' => '100+' ),
				),
			),
		);
	}
}
