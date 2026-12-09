<?php
/**
 * Maps an existing tool result into consultation context.
 *
 * The tool analyzers still produce the assessment. This class only
 * interprets that output for storage. It does not score anything.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Analyzer {

	/**
	 * @return array
	 */
	public static function tools() {
		$tools = array(
			'zoho_consultation_calculator' => 'Zoho Consultation Calculator',
			'zoho_health_check'            => 'Zoho Health Check',
			'zoho_automation_finder'       => 'Automation Opportunity Finder',
			'zoho_integration_finder'      => 'Zoho Integration Finder',
			'zoho_agent_mcp_planner'       => 'Zoho Agent MCP Setup Planner',
		);
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'zenith_consultation_tool_keys', $tools );
			if ( is_array( $filtered ) ) {
				$clean = array();
				foreach ( $filtered as $key => $label ) {
					$key = Zenith_Consultation_Sanitizer::key( $key );
					if ( '' === $key || ! is_string( $label ) ) {
						continue;
					}
					$clean[ $key ] = Zenith_Consultation_Sanitizer::plain( $label, 120 );
				}
				if ( ! empty( $clean ) ) {
					$tools = $clean;
				}
			}
		}
		return $tools;
	}

	/**
	 * @param string $tool_key Tool key.
	 * @return string
	 */
	public static function sanitize_tool( $tool_key ) {
		$tool_key = Zenith_Consultation_Sanitizer::key( $tool_key );
		$tools    = self::tools();
		return isset( $tools[ $tool_key ] ) ? $tool_key : '';
	}

	/**
	 * @param string $tool_key Tool key.
	 * @return string
	 */
	public static function label( $tool_key ) {
		$tools = self::tools();
		return isset( $tools[ $tool_key ] ) ? $tools[ $tool_key ] : $tool_key;
	}

	/**
	 * @param string $tool_key Tool key.
	 * @param array  $input    Sanitized tool input.
	 * @param array  $result   Existing analyzer output.
	 * @return array
	 */
	public static function map( $tool_key, array $input, array $result ) {
		$tool_key = self::sanitize_tool( $tool_key );
		if ( '' === $tool_key ) {
			return array( 'complete' => false );
		}

		if ( 'zoho_consultation_calculator' === $tool_key ) {
			return self::calculator( $input, $result );
		}
		if ( 'zoho_health_check' === $tool_key ) {
			return self::health( $input, $result );
		}
		if ( 'zoho_automation_finder' === $tool_key ) {
			return self::automation( $input, $result );
		}
		if ( 'zoho_integration_finder' === $tool_key ) {
			return self::integration( $input, $result );
		}
		return self::mcp( $input, $result );
	}

	/**
	 * Remove internal fields before a public response.
	 *
	 * @param array $result Result.
	 * @return array
	 */
	public static function public_projection( array $result ) {
		$deny = array(
			'internal_scores',
			'dimensions',
			'complexity_score',
			'score',
			'id',
			'connect_post_id',
			'connect_url',
			'cliq_message_id',
			'internal_notes',
			'customer_email',
			'customer_phone',
			'events',
		);
		return self::strip_keys( $result, $deny );
	}

	/**
	 * @param array $input  Input.
	 * @param array $result Result.
	 * @return array
	 */
	private static function calculator( array $input, array $result ) {
		$plan = isset( $result['plan']['name'] ) ? (string) $result['plan']['name'] : '';
		if ( ! empty( $result['needs_clarification'] ) || '' === $plan ) {
			return array( 'complete' => false );
		}
		$signals = self::lines( isset( $result['signals'] ) ? $result['signals'] : array() );
		$summary = '' !== $plan ? 'Recommended plan: ' . $plan . '.' : '';
		if ( ! empty( $result['explanation'] ) ) {
			$summary = Zenith_Consultation_Sanitizer::plain( $result['explanation'], 1000 );
		}
		$objective = Zenith_Consultation_Sanitizer::multiline( isset( $input['requirements'] ) ? $input['requirements'] : '', 5000 );
		$mapped    = self::context(
			'zoho_consultation_calculator',
			$summary,
			$objective,
			array(),
			$signals,
			'',
			array(),
			array( $plan ),
			array(),
			$signals
		);
		$mapped['interactions'] = self::pack_answers(
			array(
				self::qa( 'requirements', 'What do you want to accomplish?', $objective ),
				self::qa( 'applications', 'Which Zoho applications are involved?', isset( $input['applications'] ) ? $input['applications'] : '' ),
				self::qa( 'customization', 'How much customization do you need?', isset( $input['customization'] ) ? $input['customization'] : '' ),
				self::qa( 'integration', 'Do you need an integration?', isset( $input['integration'] ) ? $input['integration'] : '' ),
				self::qa( 'users', 'How many users are involved?', isset( $input['users'] ) ? $input['users'] : '' ),
			)
		);
		return $mapped;
	}

	/**
	 * @param array $input  Input.
	 * @param array $result Result.
	 * @return array
	 */
	private static function health( array $input, array $result ) {
		if ( isset( $input['phase'] ) && 'questions' === $input['phase'] ) {
			return array( 'complete' => false );
		}
		$label = isset( $result['health_label'] ) ? (string) $result['health_label'] : '';
		if ( '' === $label && empty( $result['health_level'] ) ) {
			return array( 'complete' => false );
		}
		$findings = array();
		$labels   = isset( $result['dimension_labels'] ) && is_array( $result['dimension_labels'] ) ? $result['dimension_labels'] : array();
		$names    = array(
			'crm_usage'    => 'CRM usage',
			'automation'   => 'Automation',
			'data_quality' => 'Data quality',
			'integrations' => 'Integrations',
			'reporting'    => 'Reporting',
			'adoption'     => 'Adoption',
		);
		foreach ( $labels as $key => $status ) {
			$name       = isset( $names[ $key ] ) ? $names[ $key ] : ucwords( str_replace( '_', ' ', (string) $key ) );
			$findings[] = $name . ': ' . Zenith_Consultation_Sanitizer::plain( $status, 80 );
		}
		$opportunities = self::lines( isset( $result['opportunities'] ) ? $result['opportunities'] : array() );
		$services      = self::lines( isset( $result['recommended_services'] ) ? $result['recommended_services'] : array() );
		$summary       = isset( $result['summary'] ) ? Zenith_Consultation_Sanitizer::plain( $result['summary'], 1000 ) : $label;
		$mapped        = self::context(
			'zoho_health_check',
			$summary,
			isset( $input['challenge_details'] ) ? $input['challenge_details'] : '',
			array(),
			array(),
			$label,
			$opportunities,
			$services,
			array(),
			$findings,
			array()
		);
		if ( isset( $result['dimensions'] ) && is_array( $result['dimensions'] ) ) {
			$mapped['analysis']['internal_scores'] = $result['dimensions'];
		}
		$mapped['interactions'] = self::health_answers( $input );
		return $mapped;
	}

	/**
	 * @param array $input  Input.
	 * @param array $result Result.
	 * @return array
	 */
	private static function automation( array $input, array $result ) {
		if ( ! empty( $result['needs_clarification'] ) || empty( $result['opportunities'] ) ) {
			return array( 'complete' => false );
		}
		$opportunities = self::lines( $result['opportunities'] );
		$approaches    = array();
		if ( is_array( $result['opportunities'] ) ) {
			foreach ( $result['opportunities'] as $item ) {
				if ( is_array( $item ) && ! empty( $item['level_label'] ) ) {
					$approaches[] = Zenith_Consultation_Sanitizer::plain( $item['title'] . ' — ' . $item['level_label'], 240 );
				}
			}
		}
		$services = self::lines( isset( $result['recommended_services'] ) ? $result['recommended_services'] : array() );
		$summary  = '';
		if ( ! empty( $result['summary']['headline'] ) ) {
			$summary = Zenith_Consultation_Sanitizer::plain( $result['summary']['headline'], 500 );
		}
		$objective = isset( $input['description'] ) ? $input['description'] : '';
		$level     = '';
		if ( ! empty( $result['highest_opportunity']['level_label'] ) ) {
			$level = Zenith_Consultation_Sanitizer::plain( $result['highest_opportunity']['level_label'], 80 );
		}
		$mapped = self::context(
			'zoho_automation_finder',
			$summary,
			$objective,
			array(),
			array(),
			$level,
			$opportunities,
			$services,
			array(),
			$opportunities,
			$approaches
		);
		$mapped['interactions'] = self::pack_answers(
			array(
				self::qa( 'description', 'What process do you want to automate?', $objective ),
				self::qa( 'products', 'Which products are involved?', isset( $input['products'] ) ? $input['products'] : '' ),
				self::qa( 'frequency', 'How often does this happen?', isset( $input['frequency'] ) ? $input['frequency'] : '' ),
				self::qa( 'people', 'How many people are involved?', isset( $input['people'] ) ? $input['people'] : '' ),
				self::qa( 'time_per_occurrence', 'How long does it take each time?', isset( $input['time_per_occurrence'] ) ? $input['time_per_occurrence'] : '' ),
				self::qa( 'existing_automation', 'What automation already exists?', isset( $input['existing_automation'] ) ? $input['existing_automation'] : '' ),
			)
		);
		return $mapped;
	}

	/**
	 * @param array $input  Input.
	 * @param array $result Result.
	 * @return array
	 */
	private static function integration( array $input, array $result ) {
		if ( empty( $result['phase'] ) || 'assessment' !== $result['phase'] ) {
			return array( 'complete' => false );
		}
		$assessment = isset( $result['assessment'] ) && is_array( $result['assessment'] ) ? $result['assessment'] : array();
		$systems    = self::lines( isset( $assessment['systems'] ) ? $assessment['systems'] : array() );
		$data       = self::lines( isset( $assessment['data_labels'] ) ? $assessment['data_labels'] : array() );
		$questions  = self::lines( isset( $assessment['discovery_questions'] ) ? $assessment['discovery_questions'] : array() );
		$opps       = self::lines( isset( $assessment['opportunities'] ) ? $assessment['opportunities'] : array() );
		$approaches = array();
		if ( ! empty( $assessment['opportunities'] ) && is_array( $assessment['opportunities'] ) ) {
			foreach ( $assessment['opportunities'] as $item ) {
				if ( is_array( $item ) && ! empty( $item['approach'] ) ) {
					$approaches[] = Zenith_Consultation_Sanitizer::plain( $item['approach'], 400 );
				}
			}
		}
		$summary   = isset( $assessment['summary'] ) ? $assessment['summary'] : '';
		$objective = isset( $input['description'] ) ? $input['description'] : '';
		$complex   = isset( $assessment['complexity_label'] ) ? $assessment['complexity_label'] : '';
		$mapped    = self::context(
			'zoho_integration_finder',
			$summary,
			$objective,
			$systems,
			$data,
			$complex,
			$opps,
			$approaches,
			$questions,
			$opps,
			$approaches
		);
		$answers = isset( $input['answers'] ) && is_array( $input['answers'] ) ? $input['answers'] : array();
		$pairs   = array( self::qa( 'description', 'What do you want to connect?', $objective ) );
		foreach ( $answers as $key => $value ) {
			if ( ! is_string( $key ) ) {
				continue;
			}
			$pairs[] = self::qa( $key, self::human_key( $key ), $value );
		}
		$mapped['interactions'] = self::pack_answers( $pairs );
		return $mapped;
	}

	/**
	 * @param array $input  Input.
	 * @param array $result Result.
	 * @return array
	 */
	private static function mcp( array $input, array $result ) {
		if ( isset( $result['phase'] ) && 'plan' !== $result['phase'] ) {
			return array( 'complete' => false );
		}
		$plan = isset( $result['plan'] ) && is_array( $result['plan'] ) ? $result['plan'] : array();
		if ( empty( $plan ) ) {
			return array( 'complete' => false );
		}
		$objective = '';
		if ( ! empty( $plan['objective']['summary'] ) ) {
			$objective = $plan['objective']['summary'];
		} elseif ( isset( $input['description'] ) ) {
			$objective = $input['description'];
		}
		$systems  = self::lines( isset( $plan['systems'] ) ? $plan['systems'] : array() );
		$tools    = array();
		if ( ! empty( $plan['tools'] ) && is_array( $plan['tools'] ) ) {
			foreach ( $plan['tools'] as $tool ) {
				if ( is_array( $tool ) && ! empty( $tool['tool_name'] ) ) {
					$tools[] = Zenith_Consultation_Sanitizer::plain( $tool['tool_name'], 160 );
				}
			}
		}
		$open      = self::lines( isset( $plan['open_questions'] ) ? $plan['open_questions'] : array() );
		$review    = isset( $plan['review_level'] ) ? Zenith_Consultation_Sanitizer::plain( $plan['review_level'], 80 ) : '';
		$controls  = self::lines( isset( $plan['security_controls'] ) ? $plan['security_controls'] : array() );
		$summary   = $objective;
		if ( '' !== $review ) {
			$summary = trim( $objective . ' Review level: ' . $review . '.' );
		}
		$mapped = self::context(
			'zoho_agent_mcp_planner',
			$summary,
			isset( $input['description'] ) ? $input['description'] : $objective,
			$systems,
			$tools,
			$review,
			$controls,
			$tools,
			$open,
			array_filter( array( $review ) ),
			$controls
		);
		$mapped['result']['permissions']           = self::lines( isset( $plan['permissions'] ) ? $plan['permissions'] : array() );
		$mapped['result']['data_boundaries']       = self::lines( isset( $plan['data_boundaries'] ) ? $plan['data_boundaries'] : array() );
		$mapped['result']['authentication']        = self::lines( isset( $plan['authentication'] ) ? $plan['authentication'] : array() );
		$mapped['result']['confirmation_policy']   = self::lines( isset( $plan['confirmation_policy'] ) ? $plan['confirmation_policy'] : array() );
		$mapped['result']['protected_access_approach'] = self::lines( isset( $plan['secrets'] ) ? $plan['secrets'] : array() );
		$mapped['result']['testing_plan']          = self::lines( isset( $plan['testing_plan'] ) ? $plan['testing_plan'] : array() );
		$mapped['result']['production_checklist']  = self::lines( isset( $plan['checklist'] ) ? $plan['checklist'] : array() );
		$mapped['analysis']                        = $mapped['result'];
		$answers = isset( $input['answers'] ) && is_array( $input['answers'] ) ? $input['answers'] : array();
		$pairs   = array( self::qa( 'description', 'What should the agent do?', isset( $input['description'] ) ? $input['description'] : '' ) );
		foreach ( $answers as $key => $value ) {
			if ( ! is_string( $key ) ) {
				continue;
			}
			$pairs[] = self::qa( $key, self::human_key( $key ), $value );
		}
		$mapped['interactions'] = self::pack_answers( $pairs );
		return $mapped;
	}

	/**
	 * @param array $input Answers.
	 * @return array
	 */
	private static function health_answers( array $input ) {
		$labels = array(
			'products'          => 'Which Zoho products are you currently using?',
			'duration'          => 'How long have you been using Zoho?',
			'crm_usage'         => 'How well is Zoho CRM being used?',
			'automation'        => 'How automated are your processes?',
			'data_quality'      => 'How would you describe your data quality?',
			'integrations'      => 'How are systems connected today?',
			'reporting'         => 'How do you report on Zoho data?',
			'adoption'          => 'How widely has the team adopted Zoho?',
			'challenge'         => 'What is the main challenge?',
			'challenge_details' => 'What else should we know?',
		);
		if ( class_exists( 'Zenith_Rule_Based_Health_Check_Analyzer' ) ) {
			$catalog = ( new Zenith_Rule_Based_Health_Check_Analyzer() )->question_catalog();
			if ( is_array( $catalog ) ) {
				foreach ( $catalog as $id => $question ) {
					if ( is_array( $question ) && ! empty( $question['label'] ) ) {
						$labels[ $id ] = $question['label'];
					}
				}
			}
		}
		$pairs = array();
		foreach ( $labels as $key => $label ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$pairs[] = self::qa( $key, $label, $input[ $key ] );
		}
		return self::pack_answers( $pairs );
	}

	/**
	 * @param string $tool        Tool key.
	 * @param string $summary     Summary.
	 * @param string $objective   Objective.
	 * @param array  $systems     Systems.
	 * @param array  $requirements Requirements or data.
	 * @param string $complexity  Interpretation.
	 * @param array  $opportunities Opportunities.
	 * @param array  $recommendations Recommendations.
	 * @param array  $open        Open questions.
	 * @param array  $findings    Findings.
	 * @param array  $approaches  Approaches.
	 * @return array
	 */
	private static function context( $tool, $summary, $objective, array $systems, array $requirements, $complexity, array $opportunities, array $recommendations, array $open, array $findings, array $approaches = array() ) {
		$result = array(
			'tool'             => $tool,
			'label'            => self::label( $tool ),
			'summary'          => Zenith_Consultation_Sanitizer::plain( $summary, 1000 ),
			'objective'        => Zenith_Consultation_Sanitizer::multiline( $objective, 5000 ),
			'systems'          => self::clean_lines( $systems ),
			'requirements'     => self::clean_lines( $requirements ),
			'complexity'       => Zenith_Consultation_Sanitizer::plain( $complexity, 120 ),
			'opportunities'    => self::clean_lines( $opportunities ),
			'recommendations'  => self::clean_lines( $recommendations ),
			'open_questions'   => self::clean_lines( $open ),
			'findings'         => self::clean_lines( $findings ),
			'approaches'       => self::clean_lines( $approaches ),
		);
		return array(
			'complete'      => true,
			'summary'       => $result['summary'],
			'objective'     => $result['objective'],
			'result'        => $result,
			'analysis'      => $result,
			'interactions'  => array(),
		);
	}

	/**
	 * @param string $key   Key.
	 * @param string $text  Question.
	 * @param mixed  $value Answer.
	 * @return array|null
	 */
	private static function qa( $key, $text, $value ) {
		$display = self::display_answer( $value );
		if ( '' === $display ) {
			return null;
		}
		$stored = is_array( $value ) ? Zenith_Consultation_Sanitizer::json( $value ) : $display;
		return array(
			'question_key'  => Zenith_Consultation_Sanitizer::key( $key ),
			'question_text' => Zenith_Consultation_Sanitizer::plain( $text, 500 ),
			'answer'        => $display,
			'answer_value'  => Zenith_Consultation_Sanitizer::limit( Zenith_Consultation_Sanitizer::redact_secrets( $stored ), 5000 ),
		);
	}

	/**
	 * @param array $pairs Pairs that may contain nulls.
	 * @return array
	 */
	private static function pack_answers( array $pairs ) {
		$out = array();
		foreach ( $pairs as $pair ) {
			if ( is_array( $pair ) ) {
				$out[] = $pair;
			}
			if ( count( $out ) >= Zenith_Consultation_Sanitizer::QUESTIONS_MAX ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function display_answer( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? 'Yes' : 'No';
		}
		if ( is_array( $value ) ) {
			return Zenith_Consultation_Sanitizer::plain( $value, 5000 );
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return Zenith_Consultation_Sanitizer::multiline( $value, 5000 );
	}

	/**
	 * @param mixed $value Value.
	 * @return array
	 */
	private static function lines( $value ) {
		$out = array();
		if ( is_string( $value ) ) {
			$text = Zenith_Consultation_Sanitizer::plain( $value, 500 );
			return '' === $text ? array() : array( $text );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		foreach ( $value as $item ) {
			if ( is_string( $item ) ) {
				$text = Zenith_Consultation_Sanitizer::plain( $item, 500 );
				if ( '' !== $text ) {
					$out[] = $text;
				}
				continue;
			}
			if ( ! is_array( $item ) ) {
				continue;
			}
			foreach ( array( 'title', 'label', 'summary', 'name', 'text', 'description' ) as $key ) {
				if ( ! empty( $item[ $key ] ) && is_string( $item[ $key ] ) ) {
					$out[] = Zenith_Consultation_Sanitizer::plain( $item[ $key ], 500 );
					break;
				}
			}
		}
		return self::clean_lines( $out );
	}

	/**
	 * @param array $lines Lines.
	 * @return array
	 */
	private static function clean_lines( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			$line = Zenith_Consultation_Sanitizer::plain( $line, 500 );
			if ( '' !== $line && ! in_array( $line, $out, true ) ) {
				$out[] = $line;
			}
			if ( count( $out ) >= 30 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param string $key Key.
	 * @return string
	 */
	private static function human_key( $key ) {
		$key = str_replace( array( '_', '-' ), ' ', (string) $key );
		return ucfirst( trim( $key ) );
	}

	/**
	 * @param array $value Value.
	 * @param array $deny  Keys.
	 * @return array
	 */
	private static function strip_keys( array $value, array $deny ) {
		$out = array();
		foreach ( $value as $key => $item ) {
			if ( in_array( $key, $deny, true ) || Zenith_Consultation_Sanitizer::is_secret_key( $key ) ) {
				continue;
			}
			$out[ $key ] = is_array( $item ) ? self::strip_keys( $item, $deny ) : $item;
		}
		return $out;
	}
}
