<?php
/**
 * Deterministic integration assessment.
 *
 * RuleBasedIntegrationAnalyzer — keyword rules and weights live in
 * Zenith_Integration_Finder_Config. Numeric scores stay internal.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Rule_Based_Integration_Analyzer implements Zenith_Integration_Analyzer_Interface {

	/**
	 * @param array $input Raw or prepared input.
	 * @return array
	 */
	public function analyze( array $input ) {
		$prepared = $this->prepare_input( $input );
		if ( empty( $prepared['ok'] ) ) {
			return array(
				'success' => false,
				'error'   => $prepared['error'],
			);
		}

		$model      = $this->build_model( $prepared['data'] );
		$questions  = $this->select_questions( $model );
		$detected   = $this->public_detected( $model );
		$phase      = $prepared['data']['phase'];
		$assessment = null;

		if ( 'assess' === $phase || empty( $questions ) ) {
			$assessment = $this->public_assessment( $model );
			$phase_out  = 'assessment';
			$questions  = ( 'assess' === $phase ) ? array() : $questions;
		} else {
			$phase_out = 'questions';
		}

		return array(
			'success'    => true,
			'phase'      => $phase_out,
			'confidence' => $model['confidence'],
			'detected'   => $detected,
			'questions'  => $questions,
			'assessment' => $assessment,
		);
	}

	/**
	 * Internal view for tests. Includes the numeric score.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function inspect( array $input ) {
		$prepared = $this->prepare_input( $input );
		if ( empty( $prepared['ok'] ) ) {
			return $prepared;
		}
		$model = $this->build_model( $prepared['data'] );
		$flows = $this->build_flows( $model );
		$primary_methods = array();
		if ( ! empty( $flows ) ) {
			$primary_methods = $this->rank_methods( $model, $flows[0] );
		} elseif ( count( $model['endpoints'] ) >= 4 ) {
			$primary_methods = array( 'middleware', 'rest_api', 'zoho_flow' );
		}
		return array(
			'systems'           => $this->pluck( $model['endpoints'], 'id' ),
			'labels'            => $this->pluck( $model['endpoints'], 'label' ),
			'data_types'        => $this->pluck( $model['data_types'], 'id' ),
			'data_labels'       => $this->pluck( $model['data_types'], 'label' ),
			'direction'         => $model['direction'],
			'trigger'           => $model['trigger'],
			'frequency'         => $model['frequency'],
			'volume'            => $model['volume'],
			'confidence'        => $model['confidence'],
			'complexity'        => $model['complexity'],
			'complexity_score'  => $model['complexity_score'],
			'requirements'      => $model['requirements'],
			'signals'           => array_keys( array_filter( $model['signals'] ) ),
			'questions'         => $this->pluck( $this->select_questions( $model ), 'id' ),
			'flows'             => $this->pluck( $flows, 'label' ),
			'methods'           => $primary_methods,
			'categories'        => $model['categories'],
			'intents'           => $model['intents'],
			'workload'          => $model['workload'],
		);
	}

	/**
	 * Validate and sanitize a request. Does not trust client values.
	 *
	 * @param array $raw Raw input.
	 * @return array
	 */
	public function prepare_input( $raw ) {
		if ( ! is_array( $raw ) ) {
			return $this->fail( 'The request could not be read. Please try again.' );
		}

		if ( ! isset( $raw['description'] ) || ! is_string( $raw['description'] ) ) {
			return $this->fail( 'Please describe what you want to connect.' );
		}

		$description = sanitize_textarea_field( $raw['description'] );
		$description = trim( $description );
		$length      = function_exists( 'mb_strlen' ) ? mb_strlen( $description ) : strlen( $description );

		if ( $length < Zenith_Integration_Finder_Config::description_min() ) {
			return $this->fail( 'Please describe what you want to connect.' );
		}
		if ( $length > Zenith_Integration_Finder_Config::description_max() ) {
			return $this->fail( 'Description is too long.' );
		}

		if ( isset( $raw['answers'] ) && null !== $raw['answers'] && ! is_array( $raw['answers'] ) ) {
			return $this->fail( 'Answers could not be read. Please try again.' );
		}

		$answers = ( isset( $raw['answers'] ) && is_array( $raw['answers'] ) ) ? $raw['answers'] : array();
		$clean   = array(
			'systems'              => $this->clean_id_list( isset( $answers['systems'] ) ? $answers['systems'] : array(), $this->allowed_system_tokens() ),
			'data_types'           => $this->clean_id_list( isset( $answers['data_types'] ) ? $answers['data_types'] : array(), $this->allowed_data_tokens() ),
			'direction'            => $this->clean_choice( isset( $answers['direction'] ) ? $answers['direction'] : '', array( 'one_way', 'a_to_b', 'b_to_a', 'two_way', 'not_sure' ) ),
			'trigger'              => $this->clean_choice( isset( $answers['trigger'] ) ? $answers['trigger'] : '', $this->ids_of( Zenith_Integration_Finder_Config::trigger_options() ) ),
			'volume'               => $this->clean_choice( isset( $answers['volume'] ) ? $answers['volume'] : '', $this->ids_of( Zenith_Integration_Finder_Config::volume_options() ) ),
			'existing_integration' => $this->clean_choice( isset( $answers['existing_integration'] ) ? $answers['existing_integration'] : '', $this->ids_of( Zenith_Integration_Finder_Config::existing_options() ) ),
			'source_of_truth'      => $this->clean_choice( isset( $answers['source_of_truth'] ) ? $answers['source_of_truth'] : '', array( 'system_a', 'system_b', 'both', 'not_sure' ) ),
			'requirements'         => $this->clean_id_list( isset( $answers['requirements'] ) ? $answers['requirements'] : array(), $this->ids_of( Zenith_Integration_Finder_Config::special_requirements() ) ),
			'systems_other'        => $this->clean_free_text( isset( $answers['systems_other'] ) ? $answers['systems_other'] : '' ),
			'data_other'           => $this->clean_free_text( isset( $answers['data_other'] ) ? $answers['data_other'] : '' ),
		);

		$clean['systems_provided']    = $this->was_provided( $answers, 'systems' );
		$clean['data_types_provided'] = $this->was_provided( $answers, 'data_types' );
		$clean['requirements_provided'] = $this->was_provided( $answers, 'requirements' );

		$phase = isset( $raw['phase'] ) ? sanitize_key( (string) $raw['phase'] ) : 'analyze';
		if ( ! in_array( $phase, array( 'analyze', 'assess' ), true ) ) {
			$phase = 'analyze';
		}

		return array(
			'ok'   => true,
			'data' => array(
				'description' => $description,
				'answers'     => $clean,
				'phase'       => $phase,
			),
		);
	}

	/**
	 * @param array $data Prepared input.
	 * @return array
	 */
	private function build_model( array $data ) {
		$text    = strtolower( $data['description'] );
		$systems = $this->detect_systems( $text );
		$data_types = $this->detect_data_types( $text );
		$signals = $this->detect_signals( $text, $systems );
		$trigger_hits = $this->detect_trigger_hits( $text );
		$trigger = $this->resolve_trigger( $trigger_hits, $text );
		$direction = $this->detect_direction( $text );
		$intents = $this->detect_intents( $text );
		$requirements = $this->requirements_from_signals( $signals );
		$volume = $this->detect_volume( $text );
		$endpoints = $this->endpoints_from( $systems );
		$endpoints = $this->mark_targets( $text, $endpoints );
		$data_types = $this->infer_data_types( $data_types, $endpoints, $intents );

		$model = array(
			'text'          => $text,
			'description'   => $data['description'],
			'systems_all'   => $systems,
			'endpoints'     => $endpoints,
			'data_types'    => $data_types,
			'signals'       => $signals,
			'trigger_hits'  => $trigger_hits,
			'trigger'       => $trigger,
			'direction'     => $direction,
			'flow_bias'     => '',
			'intents'       => $intents,
			'requirements'  => $requirements,
			'volume'        => $volume,
			'existing'      => '',
			'source_of_truth' => '',
			'frequency'     => '',
			'vague'         => $this->is_vague( $text ),
			'workload'      => $this->workload_from_text( $data['description'] ),
			'categories'    => array(),
			'confidence'    => 'low',
			'complexity_score' => 0,
			'complexity'    => '',
		);

		$model = $this->apply_answers( $model, $data['answers'] );
		$model['frequency'] = $this->frequency_for( $model );
		$model['categories'] = $this->categories_of( $model['endpoints'] );
		$model['confidence'] = $this->confidence_for( $model );
		$model['complexity_score'] = $this->score( $model );
		$model['complexity'] = $this->complexity_level( $model['complexity_score'] );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'zenith_integration_finder_model', $model, $data );
			if ( is_array( $filtered ) ) {
				$model = $filtered;
			}
		}

		return $model;
	}

	/**
	 * @param string $text Lowercase description.
	 * @return array
	 */
	private function detect_systems( $text ) {
		$matches = array();
		foreach ( Zenith_Integration_Finder_Config::systems() as $system ) {
			$system = $this->normalize_system_def( $system );
			$best   = null;
			foreach ( $system['keywords'] as $keyword ) {
				$pos = $this->find_keyword( $text, $keyword );
				if ( null === $pos ) {
					continue;
				}
				$len = strlen( $keyword );
				if ( null === $best || $len > $best['len'] || ( $len === $best['len'] && $pos < $best['pos'] ) ) {
					$best = array(
						'pos' => $pos,
						'len' => $len,
						'kw'  => $keyword,
					);
				}
			}
			if ( null === $best ) {
				continue;
			}
			$system['matched_keyword'] = $best['kw'];
			$system['start']           = $best['pos'];
			$system['end']             = $best['pos'] + $best['len'];
			if ( 'quickbooks online' === $best['kw'] ) {
				$system['label'] = 'QuickBooks Online';
			}
			$matches[ $system['id'] ] = $system;
		}

		$matches  = $this->resolve_overlaps( $matches );
		$families = array();
		foreach ( $matches as $system ) {
			if ( ! empty( $system['family'] ) ) {
				$families[ $system['family'] ] = true;
			}
		}

		foreach ( Zenith_Integration_Finder_Config::systems() as $system ) {
			$system = $this->normalize_system_def( $system );
			if ( isset( $matches[ $system['id'] ] ) || empty( $system['generic_keywords'] ) ) {
				continue;
			}
			if ( ! empty( $system['family'] ) && isset( $families[ $system['family'] ] ) ) {
				continue;
			}
			foreach ( $system['generic_keywords'] as $keyword ) {
				$pos = $this->find_keyword( $text, $keyword );
				if ( null === $pos ) {
					continue;
				}
				$system['matched_keyword'] = $keyword;
				$system['start']           = $pos;
				$system['end']             = $pos + strlen( $keyword );
				$system['generic_match']   = true;
				$matches[ $system['id'] ]  = $system;
				if ( ! empty( $system['family'] ) ) {
					$families[ $system['family'] ] = true;
				}
				break;
			}
		}

		$matches = $this->resolve_overlaps( $matches );
		return array_values( $this->apply_drop_rules( $matches ) );
	}

	/**
	 * @param array $matches Systems keyed by id.
	 * @return array
	 */
	private function resolve_overlaps( array $matches ) {
		$drop = array();
		$ids  = array_keys( $matches );
		foreach ( $ids as $id_a ) {
			foreach ( $ids as $id_b ) {
				if ( $id_a === $id_b || isset( $drop[ $id_a ] ) ) {
					continue;
				}
				$a = $matches[ $id_a ];
				$b = $matches[ $id_b ];
				if ( $a['start'] >= $b['end'] || $b['start'] >= $a['end'] ) {
					continue;
				}
				$len_a = $a['end'] - $a['start'];
				$len_b = $b['end'] - $b['start'];
				if ( $len_a < $len_b || ( $len_a === $len_b && $a['start'] >= $b['start'] ) ) {
					$drop[ $id_a ] = true;
				} else {
					$drop[ $id_b ] = true;
				}
			}
		}
		foreach ( $drop as $id => $unused ) {
			unset( $matches[ $id ] );
		}
		return $matches;
	}

	/**
	 * @param array $matches Systems keyed by id.
	 * @return array
	 */
	private function apply_drop_rules( array $matches ) {
		$drop_website = false;
		$drop_database = false;
		$drop_api = false;
		$drop_generic_zoho = false;
		foreach ( $matches as $system ) {
			if ( 'website' !== $system['id'] && 'website' === $system['category'] ) {
				$drop_website = true;
			}
			if ( 'database' !== $system['id'] && 'database' === $system['family'] ) {
				$drop_database = true;
			}
			if ( 'api' !== $system['id'] && 'api' === $system['family'] ) {
				$drop_api = true;
			}
			if ( ! empty( $system['zoho'] ) && 'zoho_generic' !== $system['id'] ) {
				$drop_generic_zoho = true;
			}
		}
		if ( $drop_website ) {
			unset( $matches['website'] );
		}
		if ( $drop_database ) {
			unset( $matches['database'] );
		}
		if ( $drop_api ) {
			unset( $matches['api'] );
		}
		if ( $drop_generic_zoho ) {
			unset( $matches['zoho_generic'] );
		}

		uasort(
			$matches,
			function ( $a, $b ) {
				if ( $a['start'] === $b['start'] ) {
					return 0;
				}
				return ( $a['start'] < $b['start'] ) ? -1 : 1;
			}
		);
		return $matches;
	}

	/**
	 * @param array $systems Detected systems.
	 * @return array
	 */
	private function endpoints_from( array $systems ) {
		$endpoints = array();
		$zoho_one  = null;
		$has_zoho_endpoint = false;
		foreach ( $systems as $system ) {
			if ( ! empty( $system['connector'] ) ) {
				continue;
			}
			if ( 'zoho_flow' === $system['id'] ) {
				continue;
			}
			if ( 'zoho_one' === $system['id'] ) {
				$zoho_one = $system;
				continue;
			}
			if ( ! empty( $system['zoho'] ) ) {
				$has_zoho_endpoint = true;
			}
			$endpoints[] = $system;
		}
		if ( ! $has_zoho_endpoint && $zoho_one ) {
			$endpoints[] = $zoho_one;
		}
		return $endpoints;
	}

	/**
	 * @param string $text Text.
	 * @param array  $endpoints Endpoints.
	 * @return array
	 */
	private function mark_targets( $text, array $endpoints ) {
		$verbs = '(?:create|add|send|push|import|update|post|available in|goes into|go into|into)';
		foreach ( $endpoints as $index => $system ) {
			$keyword = preg_quote( $system['matched_keyword'], '/' );
			$pattern = '/' . $verbs . '.{0,48}?' . $keyword . '/';
			$endpoints[ $index ]['is_target'] = (bool) preg_match( $pattern, $text );
		}
		return $endpoints;
	}

	/**
	 * @param string $text Text.
	 * @return array
	 */
	private function detect_data_types( $text ) {
		$found = array();
		foreach ( Zenith_Integration_Finder_Config::data_types() as $type ) {
			$matched = '';
			$start   = null;
			foreach ( $type['keywords'] as $keyword ) {
				$pos = $this->find_keyword( $text, $keyword );
				if ( null === $pos ) {
					continue;
				}
				if ( null === $start || $pos < $start ) {
					$start   = $pos;
					$matched = $keyword;
				}
			}
			if ( '' === $matched ) {
				continue;
			}
			$label = $type['label'];
			if ( 'contacts' === $type['id'] && in_array( $matched, array( 'customer', 'customers', 'client', 'clients' ), true ) ) {
				$label = 'Customers';
			}
			if ( 'deals' === $type['id'] && in_array( $matched, array( 'deal', 'deals' ), true ) ) {
				$label = 'Deals';
			}
			$found[ $type['id'] ] = array(
				'id'    => $type['id'],
				'label' => $label,
			);
		}
		return array_values( $found );
	}

	/**
	 * @param array $data_types Data types.
	 * @param array $endpoints Endpoints.
	 * @param array $intents Intents.
	 * @return array
	 */
	private function infer_data_types( array $data_types, array $endpoints, array $intents ) {
		$ids = $this->pluck( $data_types, 'id' );
		$has_crm_or_books = false;
		foreach ( $endpoints as $system ) {
			if ( in_array( $system['id'], array( 'zoho_crm', 'zoho_books' ), true ) || 'accounting' === $system['category'] ) {
				$has_crm_or_books = true;
			}
		}
		if ( in_array( 'invoices', $ids, true ) && $has_crm_or_books && ! in_array( 'contacts', $ids, true ) ) {
			$data_types[] = array(
				'id'    => 'contacts',
				'label' => 'Customers',
			);
		}
		if ( in_array( 'invoice_automation', $intents, true ) && in_array( 'deals', $ids, true ) && ! in_array( 'contacts', $this->pluck( $data_types, 'id' ), true ) ) {
			$data_types[] = array(
				'id'    => 'contacts',
				'label' => 'Customers',
			);
		}
		return $data_types;
	}

	/**
	 * @param string $text Text.
	 * @param array  $systems Systems.
	 * @return array
	 */
	private function detect_signals( $text, array $systems ) {
		$signals = array();
		foreach ( Zenith_Integration_Finder_Config::signal_groups() as $name => $keywords ) {
			$signals[ $name ] = $this->has_any_keyword( $text, $keywords );
		}
		foreach ( $systems as $system ) {
			if ( in_array( $system['id'], array( 'webhooks' ), true ) ) {
				$signals['webhook'] = true;
			}
			if ( in_array( $system['id'], array( 'rest_api', 'graphql', 'api' ), true ) ) {
				$signals['mentioned_api'] = true;
			}
			if ( 'zoho_flow' === $system['id'] ) {
				$signals['prefer_flow'] = true;
			}
			if ( 'rest_api' === $system['id'] ) {
				$signals['custom_api'] = true;
			}
		}
		if ( preg_match( '/\bcustom api\b/', $text ) ) {
			$signals['custom_api'] = true;
		}
		return $signals;
	}

	/**
	 * @param string $text Text.
	 * @return array
	 */
	private function detect_trigger_hits( $text ) {
		$hits = array();
		foreach ( Zenith_Integration_Finder_Config::trigger_groups() as $name => $keywords ) {
			if ( $this->has_any_keyword( $text, $keywords ) ) {
				$hits[] = $name;
			}
		}
		return $hits;
	}

	/**
	 * @param array  $hits Hits.
	 * @param string $text Text.
	 * @return string
	 */
	private function resolve_trigger( array $hits, $text ) {
		if ( count( $hits ) >= 2 ) {
			return 'combination';
		}
		if ( 1 === count( $hits ) ) {
			return $hits[0];
		}
		if ( $this->has_any_keyword( $text, array( 'whenever', 'as soon as', 'immediately', 'right away' ) ) ) {
			return 'immediate';
		}
		if ( preg_match( '/\b(when|after|once)\b/', $text ) ) {
			return 'immediate';
		}
		return '';
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private function detect_direction( $text ) {
		$intents = Zenith_Integration_Finder_Config::intents();
		if ( $this->has_any_keyword( $text, $intents['two_way'] ) ) {
			return 'two_way';
		}
		if ( $this->has_any_keyword( $text, $intents['one_way'] ) ) {
			return 'one_way';
		}
		return '';
	}

	/**
	 * @param string $text Text.
	 * @return array
	 */
	private function detect_intents( $text ) {
		$found = array();
		foreach ( Zenith_Integration_Finder_Config::intents() as $name => $keywords ) {
			if ( $this->has_any_keyword( $text, $keywords ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/**
	 * @param array $signals Signals.
	 * @return array
	 */
	private function requirements_from_signals( array $signals ) {
		$map = array(
			'historical'     => 'historical',
			'realtime'       => 'realtime',
			'high_volume'    => 'high_volume',
			'transformation' => 'transformation',
			'business_rules' => 'custom_rules',
			'error_handling' => 'retries',
			'compliance'     => 'compliance',
			'custom_api'     => 'custom_api',
		);
		$reqs = array();
		foreach ( $map as $signal => $req ) {
			if ( ! empty( $signals[ $signal ] ) ) {
				$reqs[] = $req;
			}
		}
		return $reqs;
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private function detect_volume( $text ) {
		if ( preg_match( '/100\s*,?\s*000\s*\+|100k\b|100,000\+/', $text ) ) {
			return '100000_plus';
		}
		if ( ! preg_match( '/\b(\d{1,3}(?:,\d{3})+|\d+)\s*records?\b/', $text, $match ) ) {
			if ( ! empty( $this->detect_signals( $text, array() )['high_volume'] ) ) {
				return '10000_100000';
			}
			return '';
		}
		$number = (int) str_replace( ',', '', $match[1] );
		if ( $number >= 100000 ) {
			return '100000_plus';
		}
		if ( $number >= 10000 ) {
			return '10000_100000';
		}
		if ( $number >= 1000 ) {
			return '1000_10000';
		}
		if ( $number >= 100 ) {
			return '100_1000';
		}
		return 'lt_100';
	}

	/**
	 * @param string $text Original description.
	 * @return array|null
	 */
	private function workload_from_text( $text ) {
		if ( ! preg_match( '/\bmonth\b/i', $text ) ) {
			return null;
		}
		if ( ! preg_match( '/(\d{1,4})\s*(?:minutes|minute|mins)\b/i', $text, $minutes_match ) ) {
			return null;
		}
		if ( ! preg_match( '/(\d{1,3}(?:,\d{3})+|\d+)\s*records?\b/i', $text, $records_match ) ) {
			return null;
		}
		$minutes = (int) $minutes_match[1];
		$records = (int) str_replace( ',', '', $records_match[1] );
		if ( $minutes < 1 || $records < 1 ) {
			return null;
		}
		$total = $minutes * $records;
		$hours = round( $total / 60, 1 );
		$hours_label = ( floor( $hours ) === $hours ) ? (string) (int) $hours : number_format( $hours, 1, '.', '' );
		return array(
			'label'              => 'Indicative manual workload',
			'minutes_per_month'  => $total,
			'hours_per_month'    => $hours,
			'summary'            => $total . ' minutes/month (about ' . $hours_label . ' hours/month)',
			'note'               => 'Based on the time and volume you provided. Actual effort may vary.',
		);
	}

	/**
	 * @param array $model Model.
	 * @param array $answers Clean answers.
	 * @return array
	 */
	private function apply_answers( array $model, array $answers ) {
		if ( ! empty( $answers['systems_provided'] ) && ! empty( $answers['systems'] ) ) {
			if ( array( 'not_sure' ) === $answers['systems'] ) {
				$model['endpoints'] = array();
			} else {
				$resolved = $this->systems_from_ids( $answers['systems'] );
				if ( ! empty( $answers['systems_other'] ) ) {
					$resolved[] = array(
						'id'               => 'other',
						'label'            => $answers['systems_other'],
						'category'         => 'custom_application',
						'family'           => 'custom',
						'zoho'             => false,
						'custom'           => true,
						'platform'         => false,
						'connector'        => false,
						'generic'          => false,
						'matched_keyword'  => strtolower( $answers['systems_other'] ),
						'start'            => 9999,
						'end'              => 9999,
						'is_target'        => false,
					);
				}
				$resolved = $this->endpoints_from( $resolved );
				if ( ! empty( $resolved ) ) {
					$model['endpoints'] = $resolved;
				}
			}
		}

		if ( ! empty( $answers['data_types_provided'] ) && ! empty( $answers['data_types'] ) ) {
			if ( array( 'not_sure' ) === $answers['data_types'] ) {
				$model['data_types'] = array();
			} else {
				$types = array();
				foreach ( Zenith_Integration_Finder_Config::data_types() as $type ) {
					if ( in_array( $type['id'], $answers['data_types'], true ) ) {
						$types[] = array(
							'id'    => $type['id'],
							'label' => $type['label'],
						);
					}
				}
				if ( in_array( 'other', $answers['data_types'], true ) && ! empty( $answers['data_other'] ) ) {
					$types[] = array(
						'id'    => 'other',
						'label' => $answers['data_other'],
					);
				}
				if ( ! empty( $types ) ) {
					$model['data_types'] = $types;
				}
			}
		}

		if ( ! empty( $answers['direction'] ) ) {
			if ( 'two_way' === $answers['direction'] ) {
				$model['direction'] = 'two_way';
				$model['flow_bias'] = '';
			} elseif ( 'not_sure' === $answers['direction'] ) {
				$model['direction'] = 'not_sure';
			} elseif ( 'b_to_a' === $answers['direction'] ) {
				$model['direction'] = 'one_way';
				$model['flow_bias'] = 'b_to_a';
			} else {
				$model['direction'] = 'one_way';
				$model['flow_bias'] = 'a_to_b';
			}
		}

		if ( ! empty( $answers['trigger'] ) ) {
			$model['trigger'] = ( 'not_sure' === $answers['trigger'] ) ? '' : $answers['trigger'];
		}
		if ( ! empty( $answers['volume'] ) && 'not_sure' !== $answers['volume'] ) {
			$model['volume'] = $answers['volume'];
		}
		if ( ! empty( $answers['existing_integration'] ) ) {
			$model['existing'] = $answers['existing_integration'];
		}
		if ( ! empty( $answers['source_of_truth'] ) ) {
			$model['source_of_truth'] = $answers['source_of_truth'];
		}
		if ( ! empty( $answers['requirements_provided'] ) ) {
			$reqs = array();
			foreach ( $answers['requirements'] as $req ) {
				if ( ! in_array( $req, array( 'none', 'not_sure' ), true ) ) {
					$reqs[] = $req;
				}
			}
			if ( in_array( 'none', $answers['requirements'], true ) && empty( $reqs ) ) {
				$model['requirements'] = array();
			} elseif ( ! empty( $reqs ) ) {
				$model['requirements'] = $reqs;
			}
		}

		return $model;
	}

	/**
	 * @param array $model Model.
	 * @return string
	 */
	private function frequency_for( array $model ) {
		if ( 'schedule' === $model['trigger'] ) {
			return 'scheduled';
		}
		if ( 'manual' === $model['trigger'] ) {
			return 'manual';
		}
		if ( 'combination' === $model['trigger'] ) {
			return 'mixed';
		}
		if ( '' !== $model['trigger'] ) {
			return 'event_based';
		}
		return '';
	}

	/**
	 * @param array $model Model.
	 * @return string
	 */
	private function confidence_for( array $model ) {
		$count = count( $model['endpoints'] );
		$dir   = $model['direction'];
		$known = ( '' !== $dir && 'not_sure' !== $dir );
		if ( 0 === $count || ( $model['vague'] && $count < 2 ) ) {
			return 'low';
		}
		if ( $count >= 2 && $known && count( $model['data_types'] ) >= 1 && ! $model['vague'] ) {
			return ( $count >= 4 ) ? 'medium' : 'high';
		}
		return 'medium';
	}

	/**
	 * @param array $model Model.
	 * @return int
	 */
	private function score( array $model ) {
		$weights = Zenith_Integration_Finder_Config::complexity_weights();
		$score   = 0;
		$count   = count( $model['endpoints'] );
		$band    = min( 5, $count );
		$score  += isset( $weights['systems'][ $band ] ) ? (int) $weights['systems'][ $band ] : 0;
		$score  += min( (int) $weights['data_type_cap'], count( $model['data_types'] ) * (int) $weights['data_type'] );

		if ( 'two_way' === $model['direction'] ) {
			$score += (int) $weights['two_way'];
		}
		if ( in_array( 'realtime', $model['requirements'], true ) ) {
			$score += (int) $weights['realtime'];
		}
		if ( ! empty( $model['volume'] ) && isset( $weights['volume'][ $model['volume'] ] ) ) {
			$score += (int) $weights['volume'][ $model['volume'] ];
		}
		if ( $this->has_custom_endpoint( $model['endpoints'] ) || in_array( 'custom_api', $model['requirements'], true ) ) {
			$score += (int) $weights['custom'];
		}
		if ( in_array( 'transformation', $model['requirements'], true ) || in_array( 'mapping', $model['requirements'], true ) ) {
			$score += (int) $weights['transformation'];
		}
		if ( in_array( 'custom_rules', $model['requirements'], true ) || in_array( 'approval', $model['requirements'], true ) ) {
			$score += (int) $weights['business_rules'];
		}
		if ( 'combination' === $model['trigger'] || count( $model['trigger_hits'] ) >= 2 ) {
			$score += (int) $weights['multiple_triggers'];
		}
		if ( in_array( 'historical', $model['requirements'], true ) ) {
			$score += (int) $weights['historical'];
		}
		if ( in_array( 'retries', $model['requirements'], true ) ) {
			$score += (int) $weights['error_handling'];
		}
		if ( in_array( $model['existing'], array( 'unreliable', 'replace' ), true ) ) {
			$score += (int) $weights['unreliable_existing'];
		}
		$categories = $this->categories_of( $model['endpoints'] );
		if ( count( $categories ) >= (int) $weights['many_categories_min'] ) {
			$score += (int) $weights['many_categories'];
		}
		if ( in_array( 'compliance', $model['requirements'], true ) ) {
			$score += (int) $weights['compliance'];
		}
		return min( 100, $score );
	}

	/**
	 * @param int $score Score.
	 * @return string
	 */
	private function complexity_level( $score ) {
		$thresholds = Zenith_Integration_Finder_Config::complexity_thresholds();
		if ( $score <= (int) $thresholds['simple_max'] ) {
			return 'simple';
		}
		if ( $score <= (int) $thresholds['moderate_max'] ) {
			return 'moderate';
		}
		if ( $score <= (int) $thresholds['complex_max'] ) {
			return 'complex';
		}
		return 'advanced';
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function select_questions( array $model ) {
		$questions = array();
		$endpoints = $model['endpoints'];

		if ( count( $endpoints ) < 2 || 'low' === $model['confidence'] ) {
			$questions[] = $this->question_systems( $model );
		}
		if ( count( $model['data_types'] ) < 1 || 'high' !== $model['confidence'] ) {
			$questions[] = $this->question_data( $model );
		}
		if ( '' === $model['direction'] || 'not_sure' === $model['direction'] ) {
			$questions[] = $this->question_direction( $model );
		}
		if ( 'two_way' === $model['direction'] && ! $this->source_known( $model ) ) {
			$questions[] = $this->question_source( $model, false );
		} elseif ( '' === $model['direction'] || 'not_sure' === $model['direction'] ) {
			$questions[] = $this->question_source( $model, true );
		}
		if ( '' === $model['trigger'] ) {
			$questions[] = $this->question_trigger();
		}
		if ( $this->volume_is_material( $model ) && '' === $model['volume'] ) {
			$questions[] = $this->question_volume();
		}
		if ( $this->should_ask_existing( $model ) ) {
			$questions[] = $this->question_existing();
		}
		if ( $this->should_ask_special( $model ) ) {
			$questions[] = $this->question_special( $model );
		}

		$drop = array( 'existing_integration', 'volume', 'requirements', 'trigger' );
		foreach ( $drop as $id ) {
			if ( count( $questions ) <= 6 ) {
				break;
			}
			$questions = array_values(
				array_filter(
					$questions,
					function ( $question ) use ( $id ) {
						return $question['id'] !== $id;
					}
				)
			);
		}
		return array_slice( $questions, 0, 6 );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function volume_is_material( array $model ) {
		if ( count( $model['endpoints'] ) >= 3 || $this->has_custom_endpoint( $model['endpoints'] ) ) {
			return true;
		}
		foreach ( $model['data_types'] as $type ) {
			if ( in_array( $type['id'], array( 'orders', 'inventory', 'payments' ), true ) ) {
				return true;
			}
		}
		foreach ( $model['endpoints'] as $system ) {
			if ( in_array( $system['category'], array( 'ecommerce', 'payments' ), true ) ) {
				return true;
			}
		}
		return ! empty( $model['signals']['high_volume'] );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function should_ask_existing( array $model ) {
		if ( '' !== $model['existing'] ) {
			return false;
		}
		if ( ! empty( $model['signals']['existing'] ) ) {
			return true;
		}
		if ( $this->is_simple_lead_capture( $model ) ) {
			return false;
		}
		foreach ( $model['endpoints'] as $system ) {
			if ( empty( $system['zoho'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function should_ask_special( array $model ) {
		if ( count( $model['endpoints'] ) >= 3 || $this->has_custom_endpoint( $model['endpoints'] ) ) {
			return true;
		}
		$flags = array( 'historical', 'realtime', 'transformation', 'business_rules', 'compliance', 'error_handling', 'high_volume' );
		foreach ( $flags as $flag ) {
			if ( ! empty( $model['signals'][ $flag ] ) ) {
				return true;
			}
		}
		return $model['complexity_score'] >= 55;
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function is_simple_lead_capture( array $model ) {
		if ( count( $model['endpoints'] ) > 2 || 'two_way' === $model['direction'] ) {
			return false;
		}
		$has_crm  = false;
		$has_site = false;
		foreach ( $model['endpoints'] as $system ) {
			if ( 'zoho_crm' === $system['id'] ) {
				$has_crm = true;
			}
			if ( 'website' === $system['category'] ) {
				$has_site = true;
			}
		}
		$has_leads = in_array( 'leads', $this->pluck( $model['data_types'], 'id' ), true );
		return $has_crm && $has_site && $has_leads;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function build_flows( array $model ) {
		$endpoints = $model['endpoints'];
		$count     = count( $endpoints );
		if ( $count < 2 ) {
			return array();
		}

		$direction = $model['direction'];
		if ( 'not_sure' === $direction ) {
			$direction = '';
		}

		if ( 2 === $count ) {
			$flow = $this->pair_flow( $endpoints[0], $endpoints[1], $direction, $model['flow_bias'] );
			return array( $flow );
		}

		$hub   = $this->hub_system( $endpoints );
		$flows = array();
		foreach ( $endpoints as $system ) {
			if ( $system['id'] === $hub['id'] && $system['label'] === $hub['label'] ) {
				continue;
			}
			$pair_direction = $direction;
			$bias           = '';
			if ( 'payments' === $system['category'] && 'payments' !== $hub['category'] ) {
				$pair_direction = 'one_way';
				$flow           = $this->ordered_flow( $system, $hub, 'one_way' );
			} else {
				$flow = $this->pair_flow( $hub, $system, $pair_direction, $bias );
				if ( $system['start'] < $hub['start'] && 'one_way' !== $pair_direction ) {
					$flow = $this->pair_flow( $system, $hub, $pair_direction, $bias );
				}
			}
			$flows[] = $flow;
		}
		return $flows;
	}

	/**
	 * @param array  $a First.
	 * @param array  $b Second.
	 * @param string $direction Direction.
	 * @param string $bias Bias.
	 * @return array
	 */
	private function pair_flow( array $a, array $b, $direction, $bias ) {
		if ( 'b_to_a' === $bias ) {
			return $this->ordered_flow( $b, $a, 'one_way' );
		}
		if ( 'one_way' === $direction ) {
			if ( ! empty( $b['is_target'] ) && empty( $a['is_target'] ) ) {
				return $this->ordered_flow( $a, $b, 'one_way' );
			}
			if ( ! empty( $a['is_target'] ) && empty( $b['is_target'] ) ) {
				return $this->ordered_flow( $b, $a, 'one_way' );
			}
			return $this->ordered_flow( $a, $b, 'one_way' );
		}
		if ( 'two_way' === $direction ) {
			return $this->ordered_flow( $a, $b, 'two_way' );
		}
		return $this->ordered_flow( $a, $b, '' );
	}

	/**
	 * @param array  $source Source.
	 * @param array  $target Target.
	 * @param string $direction Direction.
	 * @return array
	 */
	private function ordered_flow( array $source, array $target, $direction ) {
		$arrow = 'two_way' === $direction ? ' ↔ ' : ' → ';
		if ( '' === $direction ) {
			$arrow = ' → ';
		}
		return array(
			'id'        => $source['id'] . '__' . $target['id'],
			'source'    => $source,
			'target'    => $target,
			'direction' => '' === $direction ? 'one_way' : $direction,
			'label'     => $source['label'] . $arrow . $target['label'],
		);
	}

	/**
	 * @param array $endpoints Endpoints.
	 * @return array
	 */
	private function hub_system( array $endpoints ) {
		foreach ( $endpoints as $system ) {
			if ( 'zoho_crm' === $system['id'] ) {
				return $system;
			}
		}
		foreach ( $endpoints as $system ) {
			if ( ! empty( $system['zoho'] ) ) {
				return $system;
			}
		}
		return $endpoints[0];
	}

	/**
	 * @param array $model Model.
	 * @param array $flow Flow.
	 * @return array
	 */
	private function rank_methods( array $model, array $flow ) {
		if ( ! empty( $flow['architecture'] ) ) {
			return array( 'middleware', 'rest_api', 'zoho_flow' );
		}

		$scores = array(
			'native'     => 0,
			'webhook'    => 0,
			'rest_api'   => 0,
			'zoho_flow'  => 0,
			'deluge'     => 0,
			'creator'    => 0,
			'middleware' => 0,
		);

		$source    = $flow['source'];
		$target    = $flow['target'];
		$both_zoho = ! empty( $source['zoho'] ) && ! empty( $target['zoho'] );
		$website   = $this->is_website( $source ) || $this->is_website( $target );
		$payment   = ( 'payments' === $source['category'] || 'payments' === $target['category'] );
		$ecommerce = ( 'ecommerce' === $source['category'] || 'ecommerce' === $target['category'] );
		$custom    = ! empty( $source['custom'] ) || ! empty( $target['custom'] );
		$rules     = $this->intersects( $model['requirements'], array( 'custom_rules', 'approval', 'mapping' ) );
		$transform = $this->intersects( $model['requirements'], array( 'transformation', 'mapping' ) );
		$high      = in_array( $model['volume'], array( '10000_100000', '100000_plus' ), true ) || in_array( 'high_volume', $model['requirements'], true );
		$event     = in_array( $model['trigger'], array( 'immediate', 'record_change', 'status_change', 'payment', 'combination' ), true );

		if ( $both_zoho ) {
			$scores['native'] += 5;
			if ( $rules || $transform || in_array( 'invoice_automation', $model['intents'], true ) ) {
				$scores['deluge'] += 3;
			}
			if ( $rules || count( $model['endpoints'] ) >= 3 ) {
				$scores['zoho_flow'] += 3;
			}
		}

		if ( $website && ( 'zoho_crm' === $source['id'] || 'zoho_crm' === $target['id'] || ! empty( $source['zoho'] ) || ! empty( $target['zoho'] ) ) ) {
			$scores['webhook'] += 5;
			$scores['rest_api'] += 4;
			$scores['zoho_flow'] += 3;
			$scores['native'] = min( $scores['native'], 2 );
		}

		if ( $ecommerce && ! $both_zoho ) {
			$scores['zoho_flow'] += 4;
			$scores['rest_api'] += 4;
			$scores['webhook'] += 4;
			if ( $high || $transform ) {
				$scores['middleware'] += 4;
			}
		}

		if ( $payment && ! $both_zoho ) {
			$scores['webhook'] += 5;
			$scores['rest_api'] += 4;
			$scores['deluge'] += 3;
		}

		if ( $custom ) {
			$scores['rest_api'] += 5;
			$scores['webhook'] += 4;
			$scores['native'] = 0;
			if ( 'two_way' === $flow['direction'] || $high || $transform || $this->intersects( $model['requirements'], array( 'retries', 'auth' ) ) || count( $model['endpoints'] ) >= 3 ) {
				$scores['middleware'] += 4;
			}
		}

		$external = ! $both_zoho && ! $website && ! $ecommerce && ! $payment && ! $custom;
		if ( $external ) {
			$scores['zoho_flow'] += 4;
			$scores['rest_api'] += 3;
			if ( $event ) {
				$scores['webhook'] += 4;
			}
			if ( $rules && ( ! empty( $source['zoho'] ) || ! empty( $target['zoho'] ) ) ) {
				$scores['deluge'] += 3;
			}
			if ( $high || $transform ) {
				$scores['middleware'] += 4;
			}
		}

		if ( 'zoho_creator' === $source['id'] || 'zoho_creator' === $target['id'] ) {
			$scores['creator'] += 5;
		}
		if ( ! empty( $model['signals']['webhook'] ) ) {
			$scores['webhook'] += 2;
		}
		if ( ! empty( $model['signals']['prefer_flow'] ) ) {
			$scores['zoho_flow'] += 2;
		}
		if ( ! empty( $model['signals']['custom_api'] ) || ! empty( $model['signals']['mentioned_api'] ) ) {
			$scores['rest_api'] += 2;
		}

		$tie = array( 'webhook', 'rest_api', 'zoho_flow', 'native', 'deluge', 'creator', 'middleware' );
		$ranked = array();
		foreach ( $scores as $id => $value ) {
			if ( $value >= 3 ) {
				$ranked[] = array(
					'id'    => $id,
					'score' => $value,
					'tie'   => array_search( $id, $tie, true ),
				);
			}
		}
		usort(
			$ranked,
			function ( $a, $b ) {
				if ( $a['score'] === $b['score'] ) {
					return $a['tie'] - $b['tie'];
				}
				return ( $a['score'] > $b['score'] ) ? -1 : 1;
			}
		);
		$ids = array();
		foreach ( array_slice( $ranked, 0, 3 ) as $row ) {
			$ids[] = $row['id'];
		}
		return $ids;
	}

	/**
	 * @param array  $ids Method ids.
	 * @param string $kind Kind.
	 * @return string
	 */
	private function approach_sentence( array $ids, $kind, array $flow = array() ) {
		$caution = ' This would need technical validation.';
		if ( 'architecture' === $kind ) {
			return 'An integration architecture may be suitable, combining APIs, Zoho Flow where a workflow fits, and custom middleware where volume or transformation requires it. A technical discovery session would be useful before implementation.';
		}
		if ( 'website_crm' === $kind ) {
			return 'Webhook, REST API, or Zoho Flow. A native connector may be suitable where the website platform supports one.' . $caution;
		}
		if ( 'zoho_pair' === $kind ) {
			if ( in_array( 'deluge', $ids, true ) ) {
				return 'Native Zoho integration, with a Deluge function where additional business rules are required.' . $caution;
			}
			return 'Native Zoho integration may be suitable.' . $caution;
		}
		if ( 'payment' === $kind ) {
			$who = ( isset( $flow['source']['label'] ) ) ? $flow['source']['label'] : 'Payment';
			return $who . ' webhook with a REST API or Deluge integration may be suitable for payment events.' . $caution;
		}
		if ( 'ecommerce' === $kind ) {
			return 'Zoho Flow, a REST API, a webhook, or a connector may be suitable, depending on volume and how records should stay aligned.' . $caution;
		}
		if ( 'custom' === $kind ) {
			return 'REST API or webhook-driven integration. Custom middleware may be suitable if transformation, retries, or authentication need a dedicated layer.' . $caution;
		}
		$labels = Zenith_Integration_Finder_Config::method_labels();
		$names  = array();
		foreach ( $ids as $id ) {
			if ( isset( $labels[ $id ] ) ) {
				$names[] = $labels[ $id ];
			}
		}
		if ( empty( $names ) ) {
			return 'The likely approach would need technical validation before an implementation is chosen.';
		}
		return implode( ', ', $names ) . ' may be suitable.' . $caution;
	}

	/**
	 * @param array $flow Flow.
	 * @return string
	 */
	private function flow_kind( array $flow ) {
		if ( ! empty( $flow['architecture'] ) ) {
			return 'architecture';
		}
		$source = $flow['source'];
		$target = $flow['target'];
		if ( ( $this->is_website( $source ) || $this->is_website( $target ) ) && ( ! empty( $source['zoho'] ) || ! empty( $target['zoho'] ) ) ) {
			return 'website_crm';
		}
		if ( ! empty( $source['zoho'] ) && ! empty( $target['zoho'] ) ) {
			return 'zoho_pair';
		}
		if ( 'payments' === $source['category'] || 'payments' === $target['category'] ) {
			return 'payment';
		}
		if ( 'ecommerce' === $source['category'] || 'ecommerce' === $target['category'] ) {
			return 'ecommerce';
		}
		if ( ! empty( $source['custom'] ) || ! empty( $target['custom'] ) ) {
			return 'custom';
		}
		return 'external';
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function public_assessment( array $model ) {
		$copy = Zenith_Integration_Finder_Config::complexity_copy();
		$show = count( $model['endpoints'] ) >= 2;
		$opportunities = $show ? $this->opportunities( $model ) : array();
		$flows = array();
		foreach ( $opportunities as $opportunity ) {
			if ( ! empty( $opportunity['architecture'] ) ) {
				continue;
			}
			$flows[] = array(
				'id'        => $opportunity['id'],
				'label'     => $opportunity['title'],
				'direction' => $opportunity['direction'],
			);
		}

		$count = count( $opportunities );
		if ( 0 === $count ) {
			$summary = 'We need a little more detail before suggesting an integration approach.';
		} elseif ( 1 === $count ) {
			$summary = 'We identified 1 potential integration area.';
		} else {
			$summary = 'We identified ' . $count . ' potential integration areas.';
		}

		$note = '';
		if ( 'low' === $model['confidence'] ) {
			$note = 'This may be worth reviewing with a technical consultant.';
		} elseif ( 'advanced' === $model['complexity'] || count( $model['endpoints'] ) >= 4 ) {
			$note = 'A technical discovery session would help confirm data ownership, mapping, authentication, and error-handling requirements.';
		}

		$assessment = array(
			'summary'                 => $summary,
			'systems'                 => $this->pluck( $model['endpoints'], 'label' ),
			'data_labels'             => $this->pluck( $model['data_types'], 'label' ),
			'data_flows'              => $flows,
			'complexity'              => $show ? $model['complexity'] : '',
			'complexity_label'        => $show ? $this->complexity_label( $model['complexity'] ) : '',
			'complexity_explanation'  => ( $show && isset( $copy[ $model['complexity'] ] ) ) ? $copy[ $model['complexity'] ] : '',
			'opportunities'           => $opportunities,
			'discovery_questions'     => $this->discovery_questions( $model ),
			'consultant_note'         => $note,
			'workload'                => $model['workload'],
			'disclaimer'              => Zenith_Integration_Finder_Config::disclaimer(),
			'area_count'              => $count,
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'zenith_integration_finder_assessment', $assessment, $model );
			if ( is_array( $filtered ) ) {
				$assessment = $filtered;
			}
		}
		return $assessment;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function opportunities( array $model ) {
		$flows = $this->build_flows( $model );
		$cards = array();
		$broad = count( $model['endpoints'] ) >= 4;

		if ( $broad ) {
			$cards[] = $this->architecture_card( $model );
		}

		$limit = $broad ? 3 : 4;
		foreach ( array_slice( $flows, 0, $limit ) as $flow ) {
			$cards[] = $this->opportunity_card( $model, $flow, $broad );
		}
		return $cards;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function architecture_card( array $model ) {
		$labels = $this->pluck( $model['endpoints'], 'label' );
		$flow   = array(
			'architecture' => true,
			'id'           => 'architecture',
			'source'       => $model['endpoints'][0],
			'target'       => $model['endpoints'][1],
			'direction'    => 'two_way' === $model['direction'] ? 'two_way' : 'one_way',
			'label'        => 'Multiple systems',
		);
		$methods = $this->rank_methods( $model, $flow );
		return array(
			'id'              => 'architecture',
			'title'           => 'Multiple systems',
			'summary'         => 'Several systems may need to stay aligned, including ' . $this->join_labels( $labels ) . '.',
			'approach'        => $this->approach_sentence( $methods, 'architecture' ),
			'approaches'      => $this->approach_objects( $methods ),
			'complexity'      => $model['complexity'],
			'complexity_label'=> $this->complexity_label( $model['complexity'] ),
			'why_it_matters'  => 'A shared approach can keep these systems aligned. One connector is unlikely to cover every process.',
			'confidence'      => $model['confidence'],
			'direction'       => $flow['direction'],
			'category'        => 'data_synchronization',
			'architecture'    => true,
			'part_of_broader' => false,
		);
	}

	/**
	 * @param array $model Model.
	 * @param array $flow Flow.
	 * @param bool  $broad Broader architecture.
	 * @return array
	 */
	private function opportunity_card( array $model, array $flow, $broad ) {
		$kind     = $this->flow_kind( $flow );
		$methods  = $this->rank_methods( $model, $flow );
		$sliced   = $model;
		$sliced['endpoints'] = array( $flow['source'], $flow['target'] );
		$sliced['direction'] = $flow['direction'];
		$sliced['complexity_score'] = $this->score( $sliced );
		$level = $this->complexity_level( $sliced['complexity_score'] );
		$approach = $this->approach_sentence( $methods, $kind, $flow );
		if ( $broad ) {
			$approach .= ' This is one part of a broader integration and would need technical validation.';
		}
		if ( 'low' === $model['confidence'] && false === strpos( $approach, 'technical consultant' ) ) {
			$approach .= ' This may be worth reviewing with a technical consultant.';
		}

		$data_labels = $this->pluck( $model['data_types'], 'label' );
		$summary = $this->narrative( $flow, $data_labels, $kind );

		return array(
			'id'               => $flow['id'],
			'title'            => $flow['label'],
			'summary'          => $summary,
			'approach'         => $approach,
			'approaches'       => $this->approach_objects( $methods ),
			'complexity'       => $level,
			'complexity_label' => $this->complexity_label( $level ),
			'why_it_matters'   => $this->why_it_matters( $kind ),
			'confidence'       => $model['confidence'],
			'direction'        => $flow['direction'],
			'category'         => $this->primary_category( $flow, $model ),
			'data_labels'      => $data_labels,
			'architecture'     => false,
			'part_of_broader'  => $broad,
		);
	}

	/**
	 * @param array  $flow Flow.
	 * @param array  $data_labels Labels.
	 * @param string $kind Kind.
	 * @return string
	 */
	private function narrative( array $flow, array $data_labels, $kind ) {
		if ( 'payment' === $kind ) {
			return 'Payment events could potentially update the corresponding CRM customer or deal.';
		}
		$phrase = $this->join_labels( $data_labels );
		if ( '' === $phrase ) {
			$phrase = 'Information';
		}
		if ( 'two_way' === $flow['direction'] ) {
			return $phrase . ' may need to stay aligned between ' . $flow['source']['label'] . ' and ' . $flow['target']['label'] . '.';
		}
		return $phrase . ' may need to move from ' . $flow['source']['label'] . ' into ' . $flow['target']['label'] . '.';
	}

	/**
	 * @param string $kind Kind.
	 * @return string
	 */
	private function why_it_matters( $kind ) {
		$map = array(
			'website_crm' => 'Can capture enquiries as CRM leads without retyping them.',
			'zoho_pair'   => 'Can reduce duplicate data entry and keep customer information aligned between systems.',
			'payment'     => 'Can keep deal or customer records aligned when a payment happens.',
			'ecommerce'   => 'Can keep store customers and orders aligned with CRM.',
			'custom'      => 'Can move records between the application and Zoho without a manual export.',
			'external'    => 'May reduce manual re-entry and keep records more consistent across these systems.',
		);
		return isset( $map[ $kind ] ) ? $map[ $kind ] : $map['external'];
	}

	/**
	 * @param array $flow Flow.
	 * @param array $model Model.
	 * @return string
	 */
	private function primary_category( array $flow, array $model ) {
		if ( in_array( 'lead_capture', $model['intents'], true ) ) {
			return 'crm';
		}
		if ( in_array( 'invoice_automation', $model['intents'], true ) ) {
			return 'accounting';
		}
		if ( 'payments' === $flow['source']['category'] || 'payments' === $flow['target']['category'] ) {
			return 'payments';
		}
		if ( 'ecommerce' === $flow['source']['category'] || 'ecommerce' === $flow['target']['category'] ) {
			return 'ecommerce';
		}
		if ( ! empty( $flow['target']['zoho'] ) && 'crm' === $flow['target']['category'] ) {
			return 'crm';
		}
		if ( ! empty( $flow['source']['category'] ) ) {
			return $flow['source']['category'];
		}
		return 'data_synchronization';
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function discovery_questions( array $model ) {
		$questions = array();
		if ( count( $model['endpoints'] ) < 2 || 'low' === $model['confidence'] ) {
			$questions[] = 'Which systems are you currently using?';
		}
		if ( 'two_way' === $model['direction'] && ! $this->source_known( $model ) ) {
			$questions[] = 'Which system should be the source of truth for customer records?';
		}
		if ( '' === $model['direction'] || 'not_sure' === $model['direction'] ) {
			$questions[] = 'Should updates flow in both directions?';
		}
		if ( ! in_array( 'duplicates', $model['requirements'], true ) ) {
			$questions[] = 'How should duplicate records be handled?';
		}
		if ( count( $model['endpoints'] ) >= 2 && ! in_array( 'retries', $model['requirements'], true ) ) {
			$questions[] = 'What should happen when an API call fails?';
		}
		if ( ( 'two_way' === $model['direction'] || in_array( 'migration', $model['intents'], true ) ) && ! in_array( 'historical', $model['requirements'], true ) ) {
			$questions[] = 'Are historical records required?';
		}
		if ( $this->volume_is_material( $model ) && '' === $model['volume'] ) {
			$questions[] = 'Approximately how many records need to move each month?';
		}
		if ( $this->has_custom_endpoint( $model['endpoints'] ) ) {
			$questions[] = 'What authentication does the custom application use, and which records should it own?';
		}
		if ( count( $model['endpoints'] ) >= 4 ) {
			$questions[] = 'Which processes should be in the first release, and which can wait?';
		}
		return array_slice( array_values( array_unique( $questions ) ), 0, 5 );
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function public_detected( array $model ) {
		$systems = array();
		foreach ( $model['endpoints'] as $system ) {
			$systems[] = array(
				'id'    => $system['id'],
				'label' => $system['label'],
			);
		}
		$data = array();
		foreach ( $model['data_types'] as $type ) {
			$data[] = array(
				'id'    => $type['id'],
				'label' => $type['label'],
			);
		}
		return array(
			'systems'    => $systems,
			'data_types' => $data,
			'direction'  => $model['direction'],
			'trigger'    => $model['trigger'],
		);
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function question_systems( array $model ) {
		$catalog = array();
		foreach ( Zenith_Integration_Finder_Config::systems() as $system ) {
			$catalog[ $system['id'] ] = $this->normalize_system_def( $system );
		}
		$options = array();
		$seen = array();
		foreach ( Zenith_Integration_Finder_Config::question_system_order() as $id ) {
			if ( ! isset( $catalog[ $id ] ) ) {
				continue;
			}
			$options[] = array(
				'value' => $id,
				'label' => $catalog[ $id ]['label'],
			);
			$seen[ $id ] = true;
		}
		foreach ( $model['endpoints'] as $system ) {
			if ( isset( $seen[ $system['id'] ] ) || 'other' === $system['id'] ) {
				continue;
			}
			$options[] = array(
				'value' => $system['id'],
				'label' => $system['label'],
			);
		}
		$options[] = array( 'value' => 'other', 'label' => 'Other' );
		$options[] = array( 'value' => 'not_sure', 'label' => 'Not sure' );
		return $this->question(
			'systems',
			'Which systems are involved?',
			'multi',
			$options,
			$this->pluck( $model['endpoints'], 'id' ),
			array( 'not_sure' ),
			true
		);
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function question_data( array $model ) {
		$options = array();
		foreach ( Zenith_Integration_Finder_Config::data_types() as $type ) {
			$options[] = array(
				'value' => $type['id'],
				'label' => $type['label'],
			);
		}
		$options[] = array( 'value' => 'other', 'label' => 'Something else' );
		$options[] = array( 'value' => 'not_sure', 'label' => 'Not sure' );
		return $this->question(
			'data_types',
			'What information needs to move between the systems?',
			'multi',
			$options,
			$this->pluck( $model['data_types'], 'id' ),
			array( 'not_sure' ),
			true
		);
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function question_direction( array $model ) {
		list( $a, $b ) = $this->party_labels( $model );
		return $this->question(
			'direction',
			'How should the information move?',
			'single',
			array(
				array( 'value' => 'a_to_b', 'label' => 'One-way: ' . $a . ' → ' . $b ),
				array( 'value' => 'b_to_a', 'label' => 'One-way: ' . $b . ' → ' . $a ),
				array( 'value' => 'two_way', 'label' => 'Two-way synchronization' ),
				array( 'value' => 'not_sure', 'label' => 'Not sure' ),
			),
			array(),
			array(),
			false,
			null,
			true
		);
	}

	/**
	 * @param array $model Model.
	 * @param bool  $conditional Conditional.
	 * @return array
	 */
	private function question_source( array $model, $conditional ) {
		list( $a, $b ) = $this->party_labels( $model );
		$show = $conditional ? array( 'id' => 'direction', 'in' => array( 'two_way' ) ) : null;
		return $this->question(
			'source_of_truth',
			'Which system should be the primary source of truth?',
			'single',
			array(
				array( 'value' => 'system_a', 'label' => $a ),
				array( 'value' => 'system_b', 'label' => $b ),
				array( 'value' => 'both', 'label' => 'Both, depending on the data' ),
				array( 'value' => 'not_sure', 'label' => 'Not sure' ),
			),
			array(),
			array(),
			false,
			$show,
			true
		);
	}

	/**
	 * @return array
	 */
	private function question_trigger() {
		return $this->question(
			'trigger',
			'When should the integration happen?',
			'single',
			$this->options_from( Zenith_Integration_Finder_Config::trigger_options() ),
			array(),
			array(),
			false
		);
	}

	/**
	 * @return array
	 */
	private function question_volume() {
		return $this->question(
			'volume',
			'Approximately how much data will move through the integration?',
			'single',
			$this->options_from( Zenith_Integration_Finder_Config::volume_options() ),
			array(),
			array(),
			false
		);
	}

	/**
	 * @return array
	 */
	private function question_existing() {
		return $this->question(
			'existing_integration',
			'Do you already have an integration or automation in place?',
			'single',
			$this->options_from( Zenith_Integration_Finder_Config::existing_options() ),
			array(),
			array(),
			false
		);
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function question_special( array $model ) {
		return $this->question(
			'requirements',
			'Are there any special requirements?',
			'multi',
			$this->options_from( Zenith_Integration_Finder_Config::special_requirements() ),
			$model['requirements'],
			array( 'not_sure', 'none' ),
			false
		);
	}

	/**
	 * @param string     $id Id.
	 * @param string     $prompt Prompt.
	 * @param string     $type Type.
	 * @param array      $options Options.
	 * @param array      $preselected Preselected.
	 * @param array      $exclusive Exclusive values.
	 * @param bool       $allow_other Allow other text.
	 * @param array|null $show_if Condition.
	 * @param bool       $bind_parties Relabel from selected systems.
	 * @return array
	 */
	private function question( $id, $prompt, $type, array $options, array $preselected, array $exclusive, $allow_other, $show_if = null, $bind_parties = false ) {
		return array(
			'id'           => $id,
			'prompt'       => $prompt,
			'label'        => $prompt,
			'type'         => $type,
			'optional'     => true,
			'options'      => $options,
			'preselected'  => array_values( $preselected ),
			'exclusive'    => $exclusive,
			'allow_other'  => (bool) $allow_other,
			'show_if'      => $show_if,
			'bind_parties' => (bool) $bind_parties,
			'hint'         => 'You can skip this if you are not sure.',
		);
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function party_labels( array $model ) {
		$endpoints = $model['endpoints'];
		$a = isset( $endpoints[0]['label'] ) ? $endpoints[0]['label'] : 'System A';
		$b = isset( $endpoints[1]['label'] ) ? $endpoints[1]['label'] : 'System B';
		return array( $a, $b );
	}

	/**
	 * @param array $ids Ids.
	 * @return array
	 */
	private function approach_objects( array $ids ) {
		$labels = Zenith_Integration_Finder_Config::method_labels();
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'id'    => $id,
				'label' => isset( $labels[ $id ] ) ? $labels[ $id ] : $id,
			);
		}
		return $out;
	}

	/**
	 * @param array $rows Rows with id and label.
	 * @return array
	 */
	private function options_from( array $rows ) {
		$options = array();
		foreach ( $rows as $row ) {
			$options[] = array(
				'value' => $row['id'],
				'label' => $row['label'],
			);
		}
		return $options;
	}

	/**
	 * @param array $ids Selected ids.
	 * @return array
	 */
	private function systems_from_ids( array $ids ) {
		$catalog = array();
		foreach ( Zenith_Integration_Finder_Config::systems() as $system ) {
			$catalog[ $system['id'] ] = $this->normalize_system_def( $system );
		}
		$out = array();
		foreach ( $ids as $id ) {
			if ( in_array( $id, array( 'other', 'not_sure' ), true ) || ! isset( $catalog[ $id ] ) ) {
				continue;
			}
			$system = $catalog[ $id ];
			$system['matched_keyword'] = strtolower( $system['label'] );
			$system['start'] = count( $out );
			$system['end'] = $system['start'] + 1;
			$system['is_target'] = false;
			$out[] = $system;
		}
		return $out;
	}

	/**
	 * @param array $system System.
	 * @return array
	 */
	private function normalize_system_def( array $system ) {
		$defaults = array(
			'id'                => '',
			'label'             => '',
			'category'          => '',
			'family'            => '',
			'zoho'              => false,
			'custom'            => false,
			'platform'          => false,
			'connector'         => false,
			'generic'           => false,
			'keywords'          => array(),
			'generic_keywords'  => array(),
			'in_question'       => false,
			'matched_keyword'   => '',
			'start'             => 0,
			'end'               => 0,
			'is_target'         => false,
		);
		return array_merge( $defaults, $system );
	}

	/**
	 * @param array $endpoints Endpoints.
	 * @return bool
	 */
	private function has_custom_endpoint( array $endpoints ) {
		foreach ( $endpoints as $system ) {
			if ( ! empty( $system['custom'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array $system System.
	 * @return bool
	 */
	private function is_website( array $system ) {
		return 'website' === $system['category'];
	}

	/**
	 * @param array $endpoints Endpoints.
	 * @return array
	 */
	private function categories_of( array $endpoints ) {
		$categories = array();
		foreach ( $endpoints as $system ) {
			if ( ! empty( $system['category'] ) ) {
				$categories[ $system['category'] ] = true;
			}
		}
		return array_keys( $categories );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function source_known( array $model ) {
		return in_array( $model['source_of_truth'], array( 'system_a', 'system_b', 'both' ), true );
	}

	/**
	 * @param string $level Level.
	 * @return string
	 */
	private function complexity_label( $level ) {
		$map = array(
			'simple'   => 'Simple',
			'moderate' => 'Moderate',
			'complex'  => 'Complex',
			'advanced' => 'Advanced',
		);
		return isset( $map[ $level ] ) ? $map[ $level ] : '';
	}

	/**
	 * @param array $labels Labels.
	 * @return string
	 */
	private function join_labels( array $labels ) {
		$labels = array_values( array_filter( $labels ) );
		$count  = count( $labels );
		if ( 0 === $count ) {
			return '';
		}
		if ( 1 === $count ) {
			return $labels[0];
		}
		if ( 2 === $count ) {
			return $labels[0] . ' and ' . $labels[1];
		}
		$last = array_pop( $labels );
		return implode( ', ', $labels ) . ', and ' . $last;
	}

	/**
	 * @param string $text Text.
	 * @param string $keyword Keyword.
	 * @return int|null
	 */
	private function find_keyword( $text, $keyword ) {
		$keyword = strtolower( $keyword );
		$pattern = '/(?<![a-z0-9])' . preg_quote( $keyword, '/' ) . '(?![a-z0-9])/';
		if ( preg_match( $pattern, $text, $match, PREG_OFFSET_CAPTURE ) ) {
			return (int) $match[0][1];
		}
		return null;
	}

	/**
	 * @param string $text Text.
	 * @param array  $keywords Keywords.
	 * @return bool
	 */
	private function has_any_keyword( $text, array $keywords ) {
		foreach ( $keywords as $keyword ) {
			if ( null !== $this->find_keyword( $text, $keyword ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $text Text.
	 * @return bool
	 */
	private function is_vague( $text ) {
		if ( preg_match( '/\b(i don\'?t know|not sure|no idea)\b/', $text ) ) {
			return true;
		}
		return (bool) preg_match( '/just need .{0,60}connect/', $text );
	}

	/**
	 * @param array $left Left.
	 * @param array $right Right.
	 * @return bool
	 */
	private function intersects( array $left, array $right ) {
		return (bool) array_intersect( $left, $right );
	}

	/**
	 * @param array  $rows Rows.
	 * @param string $key Key.
	 * @return array
	 */
	private function pluck( array $rows, $key ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row[ $key ] ) ) {
				$out[] = $row[ $key ];
			}
		}
		return $out;
	}

	/**
	 * @param array $rows Option rows.
	 * @return array
	 */
	private function ids_of( array $rows ) {
		$ids = array();
		foreach ( $rows as $row ) {
			$ids[] = $row['id'];
		}
		return $ids;
	}

	/**
	 * @return array
	 */
	private function allowed_system_tokens() {
		$tokens = array(
			'other'     => 'other',
			'not_sure'  => 'not_sure',
		);
		foreach ( Zenith_Integration_Finder_Config::systems() as $system ) {
			$tokens[ $this->norm( $system['id'] ) ] = $system['id'];
			$tokens[ $this->norm( $system['label'] ) ] = $system['id'];
		}
		$tokens['quickbooks_online'] = 'quickbooks';
		$tokens['something_else'] = 'other';
		return $tokens;
	}

	/**
	 * @return array
	 */
	private function allowed_data_tokens() {
		$tokens = array(
			'other'            => 'other',
			'not_sure'         => 'not_sure',
			'something_else'   => 'other',
		);
		foreach ( Zenith_Integration_Finder_Config::data_types() as $type ) {
			$tokens[ $this->norm( $type['id'] ) ] = $type['id'];
			$tokens[ $this->norm( $type['label'] ) ] = $type['id'];
		}
		$tokens['deals_opportunities'] = 'deals';
		$tokens['customers'] = 'contacts';
		return $tokens;
	}

	/**
	 * @param mixed $value Value.
	 * @param array $allowed Allowed map or list.
	 * @return array
	 */
	private function clean_id_list( $value, array $allowed ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		$i = 0;
		foreach ( $value as $item ) {
			if ( $i >= 30 ) {
				break;
			}
			$i++;
			if ( ! is_string( $item ) && ! is_numeric( $item ) ) {
				continue;
			}
			$token = $this->norm( (string) $item );
			if ( isset( $allowed[ $token ] ) ) {
				$out[] = $allowed[ $token ];
			} elseif ( in_array( $token, $allowed, true ) ) {
				$out[] = $token;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param mixed $value Value.
	 * @param array $allowed Allowed ids.
	 * @return string
	 */
	private function clean_choice( $value, array $allowed ) {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}
		$token = $this->norm( (string) $value );
		$aliases = array(
			'one_way_system_a_system_b' => 'a_to_b',
			'both_depending_on_the_data' => 'both',
		);
		if ( isset( $aliases[ $token ] ) ) {
			$token = $aliases[ $token ];
		}
		return in_array( $token, $allowed, true ) ? $token : '';
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	private function clean_free_text( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$text = sanitize_text_field( $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, 200 );
		}
		return substr( $text, 0, 200 );
	}

	/**
	 * @param array  $answers Answers.
	 * @param string $key Key.
	 * @return bool
	 */
	private function was_provided( array $answers, $key ) {
		return isset( $answers[ $key ] ) && is_array( $answers[ $key ] );
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	private function norm( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9]+/', '_', $value );
		return trim( $value, '_' );
	}

	/**
	 * @param string $message Message.
	 * @return array
	 */
	private function fail( $message ) {
		return array(
			'ok'    => false,
			'error' => $message,
		);
	}
}

if ( ! class_exists( 'RuleBasedIntegrationAnalyzer' ) ) {
	class_alias( 'Zenith_Rule_Based_Integration_Analyzer', 'RuleBasedIntegrationAnalyzer' );
}
