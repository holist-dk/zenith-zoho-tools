<?php
/**
 * Deterministic Zoho Health Check analyzer.
 *
 * Scoring tables live in one place. AI may later enrich explanations / questions
 * but must not arbitrarily override these rules.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Rule_Based_Health_Check_Analyzer implements Zenith_Health_Check_Analyzer_Interface {

	/**
	 * Dimension scoring maps (answer value => 0–100).
	 *
	 * @return array
	 */
	public static function scoring_config() {
		return array(
			'crm_usage'     => array(
				'very_well' => 92,
				'mostly'    => 72,
				'partially' => 45,
				'poorly'    => 22,
			),
			'automation'    => array(
				'highly_automated' => 90,
				'some'             => 68,
				'basic'            => 48,
				'mostly_manual'    => 24,
				'not_sure'         => 50,
			),
			'data_quality'  => array(
				'very_confident'  => 92,
				'mostly'          => 72,
				'some_concerns'   => 48,
				'major_concerns'  => 22,
				'not_sure'        => 52,
			),
			'integrations'  => array(
				'everything'      => 94,
				'most'            => 76,
				'some'            => 55,
				'manual_transfer' => 28,
				'none'            => 40,
				'not_sure'        => 52,
			),
			'reporting'     => array(
				'excellent' => 94,
				'good'      => 76,
				'limited'   => 48,
				'poor'      => 24,
				'not_sure'  => 52,
			),
			'adoption'      => array(
				'almost_everyone' => 92,
				'most'            => 74,
				'varies'          => 50,
				'many_avoid'      => 28,
				'still_trying'    => 32,
			),
			'duration'      => array(
				'getting_started' => 55,
				'lt_6_months'     => 58,
				'6_12_months'     => 65,
				'1_3_years'       => 72,
				'3_plus_years'    => 78,
			),
		);
	}

	/**
	 * Challenge → dimension boost (lowers that dimension as an attention signal).
	 *
	 * @return array
	 */
	public static function challenge_penalties() {
		return array(
			'automation'     => array( 'automation' => 12 ),
			'crm_config'     => array( 'configuration' => 14 ),
			'data_quality'   => array( 'data_quality' => 14 ),
			'integrations'   => array( 'integrations' => 14 ),
			'reporting'      => array( 'reporting' => 12 ),
			'adoption'       => array( 'adoption' => 12 ),
			'custom_dev'     => array( 'configuration' => 8, 'scalability' => 10 ),
			'migration'      => array( 'data_quality' => 10, 'scalability' => 8 ),
			'complexity'     => array( 'scalability' => 14, 'configuration' => 8 ),
			'not_sure'       => array(),
			'other'          => array( 'scalability' => 4 ),
		);
	}

	/**
	 * Service labels mapped from opportunity keys.
	 *
	 * @return array
	 */
	public static function service_map() {
		return array(
			'automation'     => 'Zoho CRM Automation',
			'configuration'  => 'Zoho CRM Configuration',
			'data_quality'   => 'Zoho Data Quality Review',
			'integrations'   => 'Zoho Integration',
			'reporting'      => 'Zoho Reporting & Dashboards',
			'adoption'       => 'Zoho Training & Adoption',
			'scalability'    => 'Zoho Consultancy',
			'custom_dev'     => 'Zoho Custom Development',
			'migration'      => 'Zoho Migration',
		);
	}

	/**
	 * Opportunity copy.
	 *
	 * @return array
	 */
	public static function opportunity_copy() {
		return array(
			'automation'    => array(
				'title'       => 'Improve automation',
				'description' => 'Several repetitive processes appear to remain manual and may be suitable for workflows or custom functions.',
				'recommendation' => 'Review workflows, custom functions and repetitive processes that could be automated.',
			),
			'configuration' => array(
				'title'       => 'Improve configuration',
				'description' => 'Your answers indicate that day-to-day processes may not be fully supported by the current Zoho configuration.',
				'recommendation' => 'Review module setup, layouts, and process configuration so Zoho better fits how your team works.',
			),
			'data_quality'  => array(
				'title'       => 'Strengthen data quality',
				'description' => 'Your answers indicate that data quality may deserve attention.',
				'recommendation' => 'Review duplicates, required fields, data structure and cleanup processes.',
			),
			'integrations'  => array(
				'title'       => 'Connect business systems',
				'description' => 'Your answers indicate that some business systems still require manual data transfer.',
				'recommendation' => 'Identify manual data transfers and evaluate API or native integrations.',
			),
			'reporting'     => array(
				'title'       => 'Improve reporting',
				'description' => 'Reporting may not yet give your team the clarity needed without spreadsheet workarounds.',
				'recommendation' => 'Review reporting requirements and dashboard structure.',
			),
			'adoption'      => array(
				'title'       => 'Improve user adoption',
				'description' => 'Usage consistency may be limiting the value your organisation gets from Zoho.',
				'recommendation' => 'Review user workflows, permissions, training and process simplicity.',
			),
			'scalability'   => array(
				'title'       => 'Review scalability',
				'description' => 'A broader review may help align Zoho with growing process complexity across teams or apps.',
				'recommendation' => 'Assess architecture, cross-app processes and where configuration or custom development is appropriate.',
			),
		);
	}

	/**
	 * @param array $answers Answers.
	 * @return array
	 */
	public function analyze( array $answers ) {
		$scoring = self::scoring_config();
		$products = isset( $answers['products'] ) && is_array( $answers['products'] ) ? $answers['products'] : array();

		$dimensions = array(
			'configuration' => 70,
			'automation'    => 70,
			'data_quality'  => 70,
			'integrations'  => 70,
			'reporting'     => 70,
			'adoption'      => 70,
			'scalability'   => 68,
		);

		// Duration lightly influences scalability / maturity baseline.
		$duration = isset( $answers['duration'] ) ? sanitize_key( $answers['duration'] ) : '';
		if ( isset( $scoring['duration'][ $duration ] ) ) {
			$maturity = (int) $scoring['duration'][ $duration ];
			$dimensions['scalability'] = (int) round( ( $dimensions['scalability'] + $maturity ) / 2 );
			// Slight positive tilt for mature environments.
			if ( in_array( $duration, array( '1_3_years', '3_plus_years' ), true ) ) {
				foreach ( array( 'configuration', 'adoption' ) as $dim ) {
					$dimensions[ $dim ] = min( 100, $dimensions[ $dim ] + 3 );
				}
			} elseif ( in_array( $duration, array( 'getting_started', 'lt_6_months' ), true ) ) {
				$dimensions['scalability'] = max( 0, $dimensions['scalability'] - 4 );
			}
		}

		if ( isset( $answers['crm_usage'] ) && isset( $scoring['crm_usage'][ $answers['crm_usage'] ] ) ) {
			$dimensions['configuration'] = (int) $scoring['crm_usage'][ $answers['crm_usage'] ];
		}

		if ( isset( $answers['automation'] ) && isset( $scoring['automation'][ $answers['automation'] ] ) ) {
			$dimensions['automation'] = (int) $scoring['automation'][ $answers['automation'] ];
		}

		if ( isset( $answers['data_quality'] ) && isset( $scoring['data_quality'][ $answers['data_quality'] ] ) ) {
			$dimensions['data_quality'] = (int) $scoring['data_quality'][ $answers['data_quality'] ];
		}

		if ( isset( $answers['integrations'] ) && isset( $scoring['integrations'][ $answers['integrations'] ] ) ) {
			$dimensions['integrations'] = (int) $scoring['integrations'][ $answers['integrations'] ];
		}

		if ( isset( $answers['reporting'] ) && isset( $scoring['reporting'][ $answers['reporting'] ] ) ) {
			$dimensions['reporting'] = (int) $scoring['reporting'][ $answers['reporting'] ];
		}

		if ( isset( $answers['adoption'] ) && isset( $scoring['adoption'][ $answers['adoption'] ] ) ) {
			$dimensions['adoption'] = (int) $scoring['adoption'][ $answers['adoption'] ];
		}

		// Product context: Zoho One / multi-app raises scalability expectations.
		$app_count = count( array_diff( $products, array( 'other', 'not_sure' ) ) );
		$has_one   = in_array( 'zoho_one', $products, true );
		if ( $has_one || $app_count >= 4 ) {
			// Cross-app environments: if automation/integrations lag, scalability suffers.
			$cross = (int) round( ( $dimensions['automation'] + $dimensions['integrations'] + $dimensions['adoption'] ) / 3 );
			$dimensions['scalability'] = (int) round( ( $dimensions['scalability'] + $cross ) / 2 );
			if ( $dimensions['automation'] < 60 || $dimensions['integrations'] < 60 ) {
				$dimensions['scalability'] = max( 0, $dimensions['scalability'] - 8 );
			}
		}

		// Biggest challenge penalties.
		$challenge = isset( $answers['challenge'] ) ? sanitize_key( $answers['challenge'] ) : '';
		$penalties = self::challenge_penalties();
		if ( $challenge && isset( $penalties[ $challenge ] ) ) {
			foreach ( $penalties[ $challenge ] as $dim => $penalty ) {
				if ( isset( $dimensions[ $dim ] ) ) {
					$dimensions[ $dim ] = max( 0, $dimensions[ $dim ] - (int) $penalty );
				}
			}
		}

		// Free-text challenge details: light, keyword-based adjustment only.
		$details = isset( $answers['challenge_details'] ) ? strtolower( (string) $answers['challenge_details'] ) : '';
		if ( $details ) {
			if ( preg_match( '/manual|repetitive|assign|follow[- ]?up/', $details ) ) {
				$dimensions['automation'] = max( 0, $dimensions['automation'] - 6 );
			}
			if ( preg_match( '/duplicate|incomplete|messy|cleanup|clean up/', $details ) ) {
				$dimensions['data_quality'] = max( 0, $dimensions['data_quality'] - 6 );
			}
			if ( preg_match( '/integrat|export|spreadsheet|csv|copy.?paste/', $details ) ) {
				$dimensions['integrations'] = max( 0, $dimensions['integrations'] - 6 );
			}
			if ( preg_match( '/report|dashboard|visibility/', $details ) ) {
				$dimensions['reporting'] = max( 0, $dimensions['reporting'] - 5 );
			}
			if ( preg_match( '/adopt|training|users? (avoid|resist)|don\'t use/', $details ) ) {
				$dimensions['adoption'] = max( 0, $dimensions['adoption'] - 5 );
			}
		}

		foreach ( $dimensions as $key => $value ) {
			$dimensions[ $key ] = (int) max( 0, min( 100, round( $value ) ) );
		}

		$health_level  = $this->map_health_level( $dimensions );
		$opportunities = $this->build_opportunities( $dimensions, $challenge, $has_one, $app_count );
		$services      = $this->build_services( $opportunities, $challenge );
		$summary       = $this->build_summary( $health_level );
		$dimension_labels = $this->dimension_status_labels( $dimensions );

		return array(
			'health_level'          => $health_level,
			'health_label'          => $this->health_label( $health_level ),
			'summary'               => $summary,
			'dimensions'            => $dimensions,
			'dimension_labels'      => $dimension_labels,
			'opportunities'         => $opportunities,
			'recommended_services'  => $services,
			'disclaimer'            => 'This is an indicative assessment based on your answers, not a technical audit of your Zoho environment.',
			'indicative'            => true,
		);
	}

	/**
	 * Select adaptive question IDs for the frontend.
	 *
	 * @param array $answers Partial answers so far.
	 * @return array Question definitions in order.
	 */
	public function select_questions( array $answers = array() ) {
		$catalog  = $this->question_catalog();
		$products = isset( $answers['products'] ) && is_array( $answers['products'] ) ? $answers['products'] : array();

		$order = array( 'products', 'duration' );

		$uses_crm = in_array( 'crm', $products, true ) || in_array( 'zoho_one', $products, true );
		// If products not yet answered, include CRM question provisionally; frontend re-queries after products.
		if ( empty( $products ) || $uses_crm ) {
			$order[] = 'crm_usage';
		}

		$order[] = 'automation';
		$order[] = 'data_quality';

		$skip_integrations = in_array( 'integrations', array( 'none' ), true ); // placeholder; decided after answer.
		// Always ask integrations unless user only selected Books and explicitly none later — ask by default.
		$books_only = ( 1 === count( $products ) && in_array( 'books', $products, true ) );
		if ( ! $books_only || in_array( 'zoho_one', $products, true ) || count( $products ) > 1 ) {
			$order[] = 'integrations';
		} else {
			$order[] = 'integrations'; // still relevant for Books (banks, ecommerce, etc.)
		}

		$order[] = 'reporting';
		$order[] = 'adoption';
		$order[] = 'challenge';

		$questions = array();
		foreach ( $order as $id ) {
			if ( isset( $catalog[ $id ] ) ) {
				$questions[] = $catalog[ $id ];
			}
		}

		return $questions;
	}

	/**
	 * Full question catalog.
	 *
	 * @return array
	 */
	public function question_catalog() {
		return array(
			'products'      => array(
				'id'      => 'products',
				'type'    => 'multi',
				'label'   => 'Which Zoho products are you currently using?',
				'options' => array(
					array( 'value' => 'crm', 'label' => 'Zoho CRM' ),
					array( 'value' => 'books', 'label' => 'Zoho Books' ),
					array( 'value' => 'desk', 'label' => 'Zoho Desk' ),
					array( 'value' => 'creator', 'label' => 'Zoho Creator' ),
					array( 'value' => 'campaigns', 'label' => 'Zoho Campaigns' ),
					array( 'value' => 'analytics', 'label' => 'Zoho Analytics' ),
					array( 'value' => 'projects', 'label' => 'Zoho Projects' ),
					array( 'value' => 'zoho_one', 'label' => 'Zoho One' ),
					array( 'value' => 'other', 'label' => 'Other' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'duration'      => array(
				'id'      => 'duration',
				'type'    => 'single',
				'label'   => 'How long have you been using Zoho?',
				'options' => array(
					array( 'value' => 'getting_started', 'label' => 'Just getting started', 'help' => '' ),
					array( 'value' => 'lt_6_months', 'label' => 'Less than 6 months' ),
					array( 'value' => '6_12_months', 'label' => '6–12 months' ),
					array( 'value' => '1_3_years', 'label' => '1–3 years' ),
					array( 'value' => '3_plus_years', 'label' => '3+ years' ),
				),
			),
			'crm_usage'     => array(
				'id'      => 'crm_usage',
				'type'    => 'single',
				'label'   => 'How well does Zoho support your day-to-day process?',
				'options' => array(
					array( 'value' => 'very_well', 'label' => 'Very well', 'help' => 'Most of our processes are handled in Zoho.' ),
					array( 'value' => 'mostly', 'label' => 'Mostly', 'help' => 'We use Zoho, but some processes are still manual.' ),
					array( 'value' => 'partially', 'label' => 'Partially', 'help' => 'We use basic features but work around many limitations.' ),
					array( 'value' => 'poorly', 'label' => 'Poorly', 'help' => 'We struggle to make Zoho fit our business.' ),
				),
			),
			'automation'    => array(
				'id'      => 'automation',
				'type'    => 'single',
				'label'   => 'How much of your repetitive work is automated?',
				'options' => array(
					array( 'value' => 'highly_automated', 'label' => 'Highly automated', 'help' => 'Most repetitive processes run automatically.' ),
					array( 'value' => 'some', 'label' => 'Some automation', 'help' => 'We have workflows, but many tasks remain manual.' ),
					array( 'value' => 'basic', 'label' => 'Basic automation', 'help' => 'We only use simple workflows.' ),
					array( 'value' => 'mostly_manual', 'label' => 'Mostly manual', 'help' => 'People still perform most repetitive tasks.' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'data_quality'  => array(
				'id'      => 'data_quality',
				'type'    => 'single',
				'label'   => 'How confident are you in the quality of your Zoho data?',
				'options' => array(
					array( 'value' => 'very_confident', 'label' => 'Very confident', 'help' => 'Our records are clean and consistent.' ),
					array( 'value' => 'mostly', 'label' => 'Mostly confident', 'help' => 'There are some duplicate or incomplete records.' ),
					array( 'value' => 'some_concerns', 'label' => 'Some concerns', 'help' => 'We regularly find data problems.' ),
					array( 'value' => 'major_concerns', 'label' => 'Major concerns', 'help' => 'Our data needs significant cleanup.' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'integrations'  => array(
				'id'      => 'integrations',
				'type'    => 'single',
				'label'   => 'How well does Zoho connect with the rest of your business systems?',
				'options' => array(
					array( 'value' => 'everything', 'label' => 'Everything is connected' ),
					array( 'value' => 'most', 'label' => 'Most important systems are connected' ),
					array( 'value' => 'some', 'label' => 'Some systems are connected' ),
					array( 'value' => 'manual_transfer', 'label' => 'We rely heavily on manual data transfer' ),
					array( 'value' => 'none', 'label' => 'We don\'t use integrations' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'reporting'     => array(
				'id'      => 'reporting',
				'type'    => 'single',
				'label'   => 'How useful are your current Zoho reports and dashboards?',
				'options' => array(
					array( 'value' => 'excellent', 'label' => 'Excellent', 'help' => 'We get the information we need.' ),
					array( 'value' => 'good', 'label' => 'Good', 'help' => 'Most reporting needs are covered.' ),
					array( 'value' => 'limited', 'label' => 'Limited', 'help' => 'We still export data to spreadsheets.' ),
					array( 'value' => 'poor', 'label' => 'Poor', 'help' => 'We struggle to understand performance.' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
				),
			),
			'adoption'      => array(
				'id'      => 'adoption',
				'type'    => 'single',
				'label'   => 'How consistently do your team members use Zoho?',
				'options' => array(
					array( 'value' => 'almost_everyone', 'label' => 'Almost everyone uses it consistently' ),
					array( 'value' => 'most', 'label' => 'Most users use it' ),
					array( 'value' => 'varies', 'label' => 'Usage varies by team/person' ),
					array( 'value' => 'many_avoid', 'label' => 'Many users avoid it' ),
					array( 'value' => 'still_trying', 'label' => 'We are still trying to get people to use it' ),
				),
			),
			'challenge'     => array(
				'id'           => 'challenge',
				'type'         => 'single',
				'label'        => 'What is the biggest challenge with your Zoho setup?',
				'allow_detail' => true,
				'detail_label' => 'Tell us a little more…',
				'options'      => array(
					array( 'value' => 'automation', 'label' => 'Automation' ),
					array( 'value' => 'crm_config', 'label' => 'CRM configuration' ),
					array( 'value' => 'data_quality', 'label' => 'Data quality' ),
					array( 'value' => 'integrations', 'label' => 'Integrations' ),
					array( 'value' => 'reporting', 'label' => 'Reporting' ),
					array( 'value' => 'adoption', 'label' => 'User adoption' ),
					array( 'value' => 'custom_dev', 'label' => 'Custom development' ),
					array( 'value' => 'migration', 'label' => 'Migration' ),
					array( 'value' => 'complexity', 'label' => 'Performance/process complexity' ),
					array( 'value' => 'not_sure', 'label' => 'Not sure' ),
					array( 'value' => 'other', 'label' => 'Other' ),
				),
			),
		);
	}

	/**
	 * @param array $dimensions Dimension scores.
	 * @return string
	 */
	private function map_health_level( array $dimensions ) {
		$values = array_values( $dimensions );
		$avg    = array_sum( $values ) / max( 1, count( $values ) );
		$low    = 0;
		foreach ( $values as $v ) {
			if ( $v < 50 ) {
				$low++;
			}
		}

		if ( $avg >= 80 && $low === 0 ) {
			return 'strong';
		}
		if ( $avg >= 68 && $low <= 1 ) {
			return 'stable';
		}
		if ( $avg < 52 || $low >= 3 ) {
			return 'priority_review';
		}
		return 'needs_attention';
	}

	/**
	 * @param string $level Level key.
	 * @return string
	 */
	private function health_label( $level ) {
		$map = array(
			'strong'           => 'Strong',
			'stable'           => 'Stable',
			'needs_attention'  => 'Needs Attention',
			'priority_review'  => 'Priority Review',
		);
		return isset( $map[ $level ] ) ? $map[ $level ] : 'Needs Attention';
	}

	/**
	 * @param string $level Level key.
	 * @return string
	 */
	private function build_summary( $level ) {
		$map = array(
			'strong'          => 'The answers indicate that the current environment is generally well established, with limited gaps relative to the areas reviewed.',
			'stable'          => 'The environment appears functional but has some opportunities for improvement.',
			'needs_attention' => 'Your Zoho environment is functional, but several areas could benefit from improvement.',
			'priority_review' => 'The answers indicate multiple areas that may warrant a structured review with a Zoho consultant.',
		);
		return isset( $map[ $level ] ) ? $map[ $level ] : $map['needs_attention'];
	}

	/**
	 * @param array $dimensions Scores.
	 * @return array
	 */
	private function dimension_status_labels( array $dimensions ) {
		$out = array();
		foreach ( $dimensions as $key => $score ) {
			$out[ $key ] = $this->status_for_score( $score );
		}
		return $out;
	}

	/**
	 * @param int $score Score.
	 * @return string
	 */
	private function status_for_score( $score ) {
		if ( $score >= 80 ) {
			return 'Strong';
		}
		if ( $score >= 65 ) {
			return 'Stable';
		}
		if ( $score >= 45 ) {
			return 'Needs Attention';
		}
		return 'Priority Review';
	}

	/**
	 * Top 2–3 opportunities.
	 *
	 * @param array  $dimensions Scores.
	 * @param string $challenge  Challenge key.
	 * @param bool   $has_one    Zoho One selected.
	 * @param int    $app_count  App count.
	 * @return array
	 */
	private function build_opportunities( array $dimensions, $challenge, $has_one, $app_count ) {
		$copy = self::opportunity_copy();
		asort( $dimensions ); // lowest first.
		$picked = array();

		$challenge_map = array(
			'automation'   => 'automation',
			'crm_config'   => 'configuration',
			'data_quality' => 'data_quality',
			'integrations' => 'integrations',
			'reporting'    => 'reporting',
			'adoption'     => 'adoption',
			'custom_dev'   => 'scalability',
			'migration'    => 'data_quality',
			'complexity'   => 'scalability',
		);

		if ( $challenge && isset( $challenge_map[ $challenge ] ) ) {
			$key = $challenge_map[ $challenge ];
			if ( isset( $copy[ $key ] ) ) {
				$picked[ $key ] = $copy[ $key ];
				$picked[ $key ]['key'] = $key;
			}
		}

		foreach ( $dimensions as $key => $score ) {
			if ( count( $picked ) >= 3 ) {
				break;
			}
			if ( $score >= 70 && isset( $picked[ $key ] ) === false && count( $picked ) >= 2 ) {
				continue;
			}
			if ( ! isset( $copy[ $key ] ) || isset( $picked[ $key ] ) ) {
				continue;
			}
			if ( $score >= 78 && count( $picked ) > 0 ) {
				continue;
			}
			$item       = $copy[ $key ];
			$item['key'] = $key;
			if ( ( $has_one || $app_count >= 4 ) && 'automation' === $key ) {
				$item['title']       = 'Improve cross-app automation';
				$item['description'] = 'Across multiple Zoho applications, several repetitive processes may still benefit from coordinated automation.';
			}
			$picked[ $key ] = $item;
		}

		return array_values( $picked );
	}

	/**
	 * @param array  $opportunities Opportunities.
	 * @param string $challenge     Challenge.
	 * @return array
	 */
	private function build_services( array $opportunities, $challenge ) {
		$map      = self::service_map();
		$services = array( 'Zoho Consultancy' );

		foreach ( $opportunities as $opp ) {
			$key = isset( $opp['key'] ) ? $opp['key'] : '';
			if ( $key && isset( $map[ $key ] ) ) {
				$services[] = $map[ $key ];
			}
		}

		if ( 'custom_dev' === $challenge && isset( $map['custom_dev'] ) ) {
			$services[] = $map['custom_dev'];
		}
		if ( 'migration' === $challenge && isset( $map['migration'] ) ) {
			$services[] = $map['migration'];
		}

		return array_values( array_unique( $services ) );
	}
}
