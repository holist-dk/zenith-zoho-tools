<?php
/**
 * Deterministic Zoho Agent MCP setup planner.
 *
 * RuleBasedZohoAgentMcpAnalyzer reads the business description as data.
 * It does not call MCP servers, fetch URLs, store credentials, or return
 * a numeric risk score.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Rule_Based_Zoho_Agent_Mcp_Analyzer implements Zenith_Zoho_Agent_Mcp_Analyzer_Interface {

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

		$model     = $this->build_model( $prepared['data'] );
		$questions = $this->select_questions( $model );
		$phase     = $prepared['data']['phase'];
		$answered  = $this->has_planning_answers( $prepared['data']['answers'] );

		if ( 'plan' === $phase || 'assess' === $phase || ( '' === $phase && $answered ) ) {
			return $this->public_payload( $model, 'plan', array() );
		}

		return $this->public_payload( $model, 'questions', $questions );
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
		$plan  = $this->build_plan( $model );
		return array(
			'ok'              => true,
			'systems'         => $this->product_ids( $model ),
			'labels'          => $this->product_labels( $model ),
			'operations'      => $model['operations'],
			'objects'         => $model['objects'],
			'sensitivity'     => $this->pluck( $model['sensitivity'], 'id' ),
			'flags'           => $model['flags'],
			'audience'        => $model['audience'],
			'environment'     => $model['environment'],
			'credential'      => ! empty( $model['credential_pasted'] ),
			'review_level'    => $plan['review_level'],
			'score'           => $plan['score'],
			'tool_names'      => $this->pluck( $plan['tools'], 'tool_name' ),
			'tool_operations' => $this->pluck( $plan['tools'], 'operation_code' ),
			'questions'       => $this->pluck( $this->select_questions( $this->build_model( $this->without_answers( $prepared['data'] ) ) ), 'id' ),
			'plan'            => $this->strip_score( $plan ),
		);
	}

	/**
	 * @param array $data Prepared data.
	 * @return array
	 */
	private function without_answers( array $data ) {
		$data['answers'] = array();
		return $data;
	}

	/**
	 * @param array $input Raw input.
	 * @return array
	 */
	private function prepare_input( array $input ) {
		$description = isset( $input['description'] ) ? (string) $input['description'] : '';
		$description = $this->clean_text( $description );
		$min         = Zenith_Agent_Mcp_Config::description_min();
		$max         = Zenith_Agent_Mcp_Config::description_max();

		if ( strlen( $description ) < $min ) {
			return array(
				'ok'    => false,
				'error' => 'Describe what you want the Zoho Agent to do. A sentence or two is enough.',
			);
		}
		if ( strlen( $description ) > $max ) {
			return array(
				'ok'    => false,
				'error' => 'That description is too long. Please focus on the agent task.',
			);
		}

		$phase = isset( $input['phase'] ) ? strtolower( trim( (string) $input['phase'] ) ) : '';
		if ( ! in_array( $phase, array( '', 'analyze', 'questions', 'plan', 'assess' ), true ) ) {
			$phase = '';
		}

		return array(
			'ok'   => true,
			'data' => array(
				'description' => $description,
				'answers'     => $this->sanitize_answers( isset( $input['answers'] ) ? $input['answers'] : array() ),
				'phase'       => $phase,
			),
		);
	}

	/**
	 * @param mixed $answers Raw answers.
	 * @return array
	 */
	private function sanitize_answers( $answers ) {
		if ( ! is_array( $answers ) ) {
			return array();
		}
		$allowed = Zenith_Agent_Mcp_Config::allowed_answers();
		$clean   = array();

		foreach ( $allowed as $key => $whitelist ) {
			if ( ! array_key_exists( $key, $answers ) ) {
				continue;
			}
			$value = $answers[ $key ];
			if ( 'sensitive_actions' === $key && ( false === $value || 'false' === $value || 0 === $value || '0' === $value ) ) {
				$clean[ $key ] = array( 'declined' );
				continue;
			}
			if ( in_array( $key, array( 'systems', 'access', 'sensitive_actions' ), true ) ) {
				if ( ! is_array( $value ) ) {
					$value = array( $value );
				}
				$items = array();
				foreach ( $value as $item ) {
					$item = sanitize_key( (string) $item );
					if ( in_array( $item, $whitelist, true ) ) {
						$items[] = $item;
					}
				}
				$clean[ $key ] = array_values( array_unique( $items ) );
				continue;
			}
			$item = sanitize_key( (string) $value );
			if ( in_array( $item, $whitelist, true ) ) {
				$clean[ $key ] = $item;
			}
		}

		if ( isset( $answers['systems_other'] ) ) {
			$clean['systems_other'] = $this->safe_other_label( (string) $answers['systems_other'] );
		}

		return $clean;
	}

	/**
	 * @param array $data Prepared data.
	 * @return array
	 */
	private function build_model( array $data ) {
		$raw  = $data['description'];
		$scan = $this->redact_urls( $this->redact_secrets( $raw ) );

		$model = array(
			'operations'           => array(),
			'mentioned_operations' => array(),
			'objects'              => array(),
			'products'             => array(),
			'explicit_products'    => array(),
			'sensitivity'          => array(),
			'audience'             => '',
			'environment'          => '',
			'authentication'       => '',
			'secrets'              => '',
			'scope'                => '',
			'confirmation'         => '',
			'extra_systems'        => array(),
			'credential_pasted'    => $this->looks_like_secret( $raw ),
			'flags'                => array(
				'financial_action' => false,
				'public'           => false,
				'external'         => false,
				'public_orders'    => false,
				'high_volume'      => false,
				'strict_read_only' => false,
			),
		);

		$model['explicit_products'] = $this->detect_products( $scan );
		$model['objects']           = $this->detect_objects( $scan );
		$model['operations']        = $this->detect_operations( $scan );
		$model['sensitivity']       = $this->detect_sensitivity( $scan );
		$model['flags']['financial_action'] = $this->detect_financial_action( $scan );
		$model['flags']['high_volume']      = (bool) preg_match( '/\b(high[- ]volume|thousands of|in bulk|entire (crm|dataset)|all records|continuously)\b/i', $scan );
		$model['audience']                  = $this->detect_audience( $scan );
		$model['environment']               = $this->detect_environment( $scan );
		$model['flags']['public']           = ( 'public' === $model['audience'] );
		$model['flags']['external']         = ( 'external_customers' === $model['audience'] );

		$lock = $this->read_only_lock( $scan );
		if ( 'strict' === $lock ) {
			$model['operations']                 = array( 'READ' );
			$model['flags']['financial_action']  = false;
			$model['flags']['strict_read_only']  = true;
		} elseif ( 'records' === $lock ) {
			$model['operations'] = array_values( array_diff( $model['operations'], array( 'CREATE', 'UPDATE', 'DELETE' ) ) );
			if ( ! in_array( 'READ', $model['operations'], true ) ) {
				$model['operations'][] = 'READ';
			}
		}

		if ( ! empty( $model['flags']['financial_action'] ) && ! in_array( 'EXECUTE', $model['operations'], true ) && 'strict' !== $lock ) {
			$model['operations'][] = 'EXECUTE';
		}

		$model['products'] = $this->infer_products( $scan, $model );
		$model['mentioned_operations'] = $model['operations'];
		$model['read_objects']         = $this->detect_read_objects( $scan, $model['objects'] );
		$model = $this->apply_answers( $model, $data['answers'] );
		$model = $this->finalize_operations( $model );

		$systems_confirmed = ! empty( $data['answers']['systems'] ) && ! $this->only_value( $data['answers']['systems'], 'not_sure' );
		if ( ! empty( $model['flags']['public'] ) && in_array( 'order', $model['objects'], true ) && empty( $model['explicit_products'] ) && ! $systems_confirmed ) {
			$model['flags']['public_orders'] = true;
			$model['products']               = array();
			$model['extra_systems']          = array();
		}
		if ( empty( $model['read_objects'] ) && in_array( 'READ', $model['operations'], true ) ) {
			$model['read_objects'] = $model['objects'];
		}

		$model['operations'] = array_values( array_unique( $model['operations'] ) );
		return $model;
	}

	/**
	 * @param array $model Model.
	 * @param array $answers Sanitized answers.
	 * @return array
	 */
	private function apply_answers( array $model, array $answers ) {
		if ( ! empty( $answers['systems'] ) && ! $this->only_value( $answers['systems'], 'not_sure' ) ) {
			$selected = array();
			foreach ( $answers['systems'] as $id ) {
				$product = $this->product_by_id( $id );
				if ( $product ) {
					$selected[] = $product;
				}
			}
			$model['products'] = $selected;
			if ( in_array( 'other', $answers['systems'], true ) && ! empty( $answers['systems_other'] ) ) {
				$model['extra_systems'] = array(
					array(
						'id'    => 'other',
						'label' => $answers['systems_other'],
					),
				);
			} else {
				$model['extra_systems'] = array();
			}
		}

		$access = isset( $answers['access'] ) ? $answers['access'] : array();
		$access_answered = ! empty( $access ) && ! $this->only_value( $access, 'not_sure' );
		$read_ceiling    = $access_answered && in_array( 'read_only', $access, true ) && ! array_intersect(
			$access,
			array( 'read_create', 'read_update', 'create_update', 'send_actions', 'send', 'financial_actions', 'execute', 'approve', 'delete', 'create', 'update' )
		);

		if ( $access_answered ) {
			$model['operations'] = $this->operations_from_access( $access );
			if ( in_array( 'financial_actions', $access, true ) ) {
				$model['flags']['financial_action'] = true;
			} elseif ( $read_ceiling ) {
				$model['flags']['financial_action'] = false;
			}
		}

		$sensitive = isset( $answers['sensitive_actions'] ) ? $answers['sensitive_actions'] : array();
		if ( in_array( 'no_read_only', $sensitive, true ) ) {
			$model['operations']                = array( 'READ' );
			$model['flags']['financial_action'] = false;
			$model['flags']['strict_read_only'] = true;
		} elseif ( ! $read_ceiling && ! empty( $sensitive ) && ! in_array( 'declined', $sensitive, true ) ) {
			if ( in_array( 'create_update', $sensitive, true ) ) {
				$model['operations'][] = 'CREATE';
				$model['operations'][] = 'UPDATE';
			}
			if ( in_array( 'send_communications', $sensitive, true ) ) {
				$model['operations'][] = 'SEND';
			}
			if ( in_array( 'financial', $sensitive, true ) || in_array( 'payments', $sensitive, true ) ) {
				$model['flags']['financial_action'] = true;
				$model['operations'][]              = 'EXECUTE';
			}
			if ( in_array( 'approve', $sensitive, true ) ) {
				$model['operations'][] = 'APPROVE';
			}
			if ( in_array( 'delete', $sensitive, true ) ) {
				$model['operations'][] = 'DELETE';
			}
			if ( in_array( 'external', $sensitive, true ) ) {
				$model['operations'][] = 'EXECUTE';
			}
		}

		if ( ! empty( $model['flags']['financial_action'] ) ) {
			$model['products'] = $this->add_product( $model['products'], 'zoho_books' );
		}

		if ( ! empty( $answers['users'] ) ) {
			$model['audience'] = $answers['users'];
			$model['flags']['public']   = ( 'public' === $answers['users'] );
			$model['flags']['external'] = ( 'external_customers' === $answers['users'] );
		}
		if ( ! empty( $answers['environment'] ) ) {
			$model['environment'] = ( 'production' === $answers['environment'] ) ? 'internal_production' : $answers['environment'];
		}
		if ( ! empty( $answers['authentication'] ) ) {
			$model['authentication'] = $answers['authentication'];
		}
		if ( ! empty( $answers['secrets'] ) ) {
			$model['secrets'] = $answers['secrets'];
		}
		if ( ! empty( $answers['scope'] ) ) {
			$model['scope'] = $answers['scope'];
		}
		if ( ! empty( $answers['confirmation'] ) ) {
			$model['confirmation'] = $answers['confirmation'];
		}

		return $model;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function finalize_operations( array $model ) {
		if ( in_array( 'DELETE', $model['operations'], true ) && ! in_array( 'READ', $model['operations'], true ) ) {
			$model['operations'][] = 'READ';
			$model['flags']['supporting_read'] = true;
		}
		if ( in_array( 'UPDATE', $model['operations'], true ) && ! in_array( 'READ', $model['operations'], true ) ) {
			$model['operations'][] = 'READ';
			$model['flags']['supporting_read'] = true;
		}
		$model['operations'] = array_values( array_unique( $model['operations'] ) );
		return $model;
	}

	/**
	 * @param array $access Access values.
	 * @return array
	 */
	private function operations_from_access( array $access ) {
		$map  = Zenith_Agent_Mcp_Config::access_map();
		$ops  = array();
		foreach ( $access as $value ) {
			if ( isset( $map[ $value ] ) ) {
				$ops = array_merge( $ops, $map[ $value ] );
			}
		}
		if ( in_array( 'read_only', $access, true ) && array( 'READ' ) !== array_values( array_unique( $ops ) ) ) {
			$ops = array_values( array_diff( $ops, array() ) );
		}
		return array_values( array_unique( $ops ) );
	}

	/**
	 * @param string $text Scan text.
	 * @return array
	 */
	private function detect_products( $text ) {
		$found = array();
		foreach ( Zenith_Agent_Mcp_Config::products() as $product ) {
			foreach ( $product['keywords'] as $keyword ) {
				if ( $this->contains_term( $text, $keyword ) ) {
					$found[] = $product;
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * @param string $text Scan text.
	 * @param array  $model Model.
	 * @return array
	 */
	private function infer_products( $text, array $model ) {
		$products = $model['explicit_products'];
		$objects  = $model['objects'];

		if ( in_array( 'deal', $objects, true ) || in_array( 'lead', $objects, true ) ) {
			$products = $this->add_product( $products, 'zoho_crm' );
		}
		if ( in_array( 'task', $objects, true ) && ( $this->contains_term( $text, 'sales' ) || $this->has_product( $products, 'zoho_crm' ) ) ) {
			$products = $this->add_product( $products, 'zoho_crm' );
		}
		if ( in_array( 'invoice', $objects, true ) || in_array( 'payment', $objects, true ) || ! empty( $model['flags']['financial_action'] ) ) {
			$products = $this->add_product( $products, 'zoho_books' );
		}
		if ( in_array( 'ticket', $objects, true ) ) {
			$products = $this->add_product( $products, 'zoho_desk' );
		}
		if ( in_array( 'employee', $objects, true ) ) {
			$products = $this->add_product( $products, 'zoho_people' );
		}
		if ( in_array( 'customer', $objects, true ) && empty( $model['flags']['public'] ) ) {
			$products = $this->add_product( $products, 'zoho_crm' );
		}
		return $products;
	}

	/**
	 * @param string $text Scan text.
	 * @return array
	 */
	private function detect_objects( $text ) {
		$found = array();
		foreach ( Zenith_Agent_Mcp_Config::objects() as $id => $phrases ) {
			foreach ( $phrases as $phrase ) {
				if ( $this->contains_term( $text, $phrase ) ) {
					$found[] = $id;
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Objects that the description wants read, rather than only created or changed.
	 *
	 * @param string $text Scan text.
	 * @param array  $objects Detected objects.
	 * @return array
	 */
	private function detect_read_objects( $text, array $objects ) {
		$read_verbs  = array( 'look up', 'lookup', 'search', 'find', 'view', 'check', 'read', 'retrieve', 'answer questions', 'answers questions', 'access to' );
		$write_verbs = array( 'create', 'creates', 'creating', 'add', 'adds', 'update', 'updates', 'delete', 'deletes', 'send', 'sending', 'issue', 'process' );
		$found       = array();
		foreach ( Zenith_Agent_Mcp_Config::objects() as $id => $phrases ) {
			if ( ! in_array( $id, $objects, true ) ) {
				continue;
			}
			foreach ( $phrases as $phrase ) {
				if ( ! preg_match( '/(?<![a-z0-9])' . preg_quote( $phrase, '/' ) . '(?![a-z0-9])/', $text, $match, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				$at     = (int) $match[0][1];
				$before = substr( $text, max( 0, $at - 64 ), min( 64, $at ) );
				$read   = $this->last_verb_at( $before, $read_verbs );
				$write  = $this->last_verb_at( $before, $write_verbs );
				if ( $read >= 0 && ( $write < 0 || $read > $write ) ) {
					$found[] = $id;
					break;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * @param string $haystack Text before an object.
	 * @param array  $verbs Verbs.
	 * @return int
	 */
	private function last_verb_at( $haystack, array $verbs ) {
		$best = -1;
		foreach ( $verbs as $verb ) {
			$offset = 0;
			$pattern = '/(?<![a-z0-9])' . preg_quote( $verb, '/' ) . '(?![a-z0-9])/';
			while ( preg_match( $pattern, $haystack, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
				$best   = max( $best, (int) $match[0][1] );
				$offset = (int) $match[0][1] + 1;
			}
		}
		return $best;
	}

	/**
	 * @param string $text Scan text.
	 * @return array
	 */
	private function detect_operations( $text ) {
		$ops = array();
		foreach ( Zenith_Agent_Mcp_Config::capability_rules() as $rule ) {
			foreach ( $rule['patterns'] as $pattern ) {
				if ( preg_match( $pattern, $text ) ) {
					$ops[] = $rule['id'];
					break;
				}
			}
		}
		if ( empty( $ops ) ) {
			return array();
		}
		return array_values( array_unique( $ops ) );
	}

	/**
	 * @param string $text Scan text.
	 * @return array
	 */
	private function detect_sensitivity( $text ) {
		$found = array();
		foreach ( Zenith_Agent_Mcp_Config::sensitivity_categories() as $category ) {
			foreach ( $category['patterns'] as $pattern ) {
				if ( preg_match( $pattern, $text ) ) {
					$found[] = array(
						'id'    => $category['id'],
						'label' => $category['label'],
					);
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * @param string $text Scan text.
	 * @return bool
	 */
	private function detect_financial_action( $text ) {
		return (bool) preg_match( '/\b(refunds?|process payments?|issue payments?)\b/i', $text )
			|| (bool) preg_match( '/\b(issue|process)\b.{0,24}\b(refund|refunds|payment|payments)\b/i', $text );
	}

	/**
	 * @param string $text Scan text.
	 * @return string
	 */
	private function detect_audience( $text ) {
		if ( preg_match( '/\b(customers on (our |the )?website|public-facing|public facing|website visitors|external customers)\b/i', $text ) ) {
			return 'public';
		}
		if ( preg_match( '/\bsales team\b/i', $text ) ) {
			return 'sales';
		}
		if ( preg_match( '/\bsupport team\b/i', $text ) ) {
			return 'support';
		}
		if ( preg_match( '/\bfinance team\b/i', $text ) ) {
			return 'finance';
		}
		return '';
	}

	/**
	 * @param string $text Scan text.
	 * @return string
	 */
	private function detect_environment( $text ) {
		if ( preg_match( '/\b(customers on (our |the )?website|customer-facing|public-facing)\b/i', $text ) ) {
			return 'customer_production';
		}
		if ( preg_match( '/\b(development|sandbox|testing)\b/i', $text ) && preg_match( '/\bproduction\b/i', $text ) ) {
			return 'both';
		}
		if ( preg_match( '/\b(development|sandbox)\b/i', $text ) ) {
			return 'development';
		}
		if ( preg_match( '/\bproduction\b/i', $text ) ) {
			return 'internal_production';
		}
		return '';
	}

	/**
	 * @param string $text Scan text.
	 * @return string strict|records|empty
	 */
	private function read_only_lock( $text ) {
		if ( preg_match( '/\bread[-\s]?only\b/i', $text ) || preg_match( '/\b(cannot|can\'?t) change anything\b/i', $text ) ) {
			return 'strict';
		}
		if ( preg_match( '/\b(cannot|can\'?t|should not|must not|do not|don\'?t|will not|won\'?t)\s+(change|modify|update|edit|delete)\b/i', $text, $matches, PREG_OFFSET_CAPTURE ) ) {
			$after = substr( $text, (int) $matches[0][1], 90 );
			if ( preg_match( '/\bunless\b/i', $after ) ) {
				return '';
			}
			return 'records';
		}
		return '';
	}

	/**
	 * @param array $model Description model, before answers.
	 * @return array
	 */
	private function select_questions( array $model ) {
		$questions = array();
		foreach ( Zenith_Agent_Mcp_Config::questions() as $question ) {
			if ( 'systems' === $question['id'] && ! empty( $model['explicit_products'] ) ) {
				continue;
			}
			$question['preselected'] = $this->preselect( $question['id'], $model );
			if ( 'sensitive_actions' === $question['id'] ) {
				$question['show_if'] = array(
					'id'  => 'access',
					'any' => array( 'read_create', 'read_update', 'create_update', 'send_actions', 'financial_actions', 'not_sure' ),
				);
				$question['show_by_default'] = $this->has_write( $model ) || ! empty( $model['flags']['financial_action'] );
			}
			if ( 'confirmation' === $question['id'] ) {
				$question['show_if'] = array(
					'id'  => 'sensitive_actions',
					'any' => array( 'send_communications', 'financial', 'payments', 'approve', 'delete', 'external', 'not_sure' ),
				);
				$question['show_by_default'] = $this->has_high_impact( $model );
			}
			$questions[] = $question;
		}
		return $questions;
	}

	/**
	 * @param string $id Question id.
	 * @param array  $model Model.
	 * @return array
	 */
	private function preselect( $id, array $model ) {
		$ops = $model['operations'];
		if ( 'systems' === $id ) {
			$ids = array();
			foreach ( $model['products'] as $product ) {
				if ( ! empty( $product['in_question'] ) ) {
					$ids[] = $product['id'];
				}
			}
			return $ids;
		}
		if ( 'access' === $id ) {
			$selected = array();
			$write    = array_intersect( $ops, array( 'CREATE', 'UPDATE', 'DELETE', 'SEND', 'EXECUTE', 'APPROVE' ) );
			if ( in_array( 'READ', $ops, true ) && empty( $write ) ) {
				return array( 'read_only' );
			}
			if ( in_array( 'READ', $ops, true ) && in_array( 'CREATE', $ops, true ) && ! in_array( 'UPDATE', $ops, true ) ) {
				$selected[] = 'read_create';
			} elseif ( in_array( 'READ', $ops, true ) && in_array( 'UPDATE', $ops, true ) ) {
				$selected[] = 'read_update';
			} elseif ( ! in_array( 'READ', $ops, true ) && ( in_array( 'CREATE', $ops, true ) || in_array( 'UPDATE', $ops, true ) ) ) {
				$selected[] = 'create_update';
			}
			if ( in_array( 'SEND', $ops, true ) ) {
				$selected[] = 'send_actions';
			}
			if ( ! empty( $model['flags']['financial_action'] ) ) {
				$selected[] = 'financial_actions';
			}
			return $selected;
		}
		if ( 'sensitive_actions' === $id ) {
			$selected = array();
			if ( in_array( 'SEND', $ops, true ) ) {
				$selected[] = 'send_communications';
			}
			if ( ! empty( $model['flags']['financial_action'] ) ) {
				$selected[] = 'payments';
			}
			if ( in_array( 'DELETE', $ops, true ) ) {
				$selected[] = 'delete';
			}
			if ( in_array( 'APPROVE', $ops, true ) ) {
				$selected[] = 'approve';
			}
			if ( empty( $selected ) && ( in_array( 'CREATE', $ops, true ) || in_array( 'UPDATE', $ops, true ) ) ) {
				$selected[] = 'create_update';
			}
			return $selected;
		}
		if ( 'confirmation' === $id ) {
			if ( in_array( 'DELETE', $ops, true ) || ! empty( $model['flags']['financial_action'] ) ) {
				return array( 'always' );
			}
			if ( in_array( 'SEND', $ops, true ) || in_array( 'APPROVE', $ops, true ) ) {
				return array( 'selected' );
			}
			return array();
		}
		if ( 'users' === $id && '' !== $model['audience'] ) {
			return array( $model['audience'] );
		}
		if ( 'environment' === $id && '' !== $model['environment'] ) {
			return array( $model['environment'] );
		}
		return array();
	}

	/**
	 * @param array  $model Model.
	 * @param string $phase questions|plan.
	 * @param array  $questions Questions.
	 * @return array
	 */
	private function public_payload( array $model, $phase, array $questions ) {
		$payload = array(
			'success'  => true,
			'phase'    => $phase,
			'detected' => array(
				'systems'           => $this->public_systems( $model ),
				'capabilities'      => $model['operations'],
				'credential_pasted' => ! empty( $model['credential_pasted'] ),
			),
		);
		if ( ! empty( $model['credential_pasted'] ) ) {
			$payload['notice'] = Zenith_Agent_Mcp_Config::credential_pasted_warning();
		}
		if ( 'questions' === $phase ) {
			$payload['questions'] = $questions;
			$payload['plan']      = null;
			return $payload;
		}

		$plan            = $this->strip_score( $this->build_plan( $model ) );
		$payload['plan'] = $plan;
		return $payload;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function build_plan( array $model ) {
		$tools = $this->build_tools( $model );
		$score = $this->score( $model );
		$level = $this->review_level( $score );

		$plan = array(
			'objective'          => array(
				'summary'              => $this->objective_summary( $model ),
				'primary_systems'      => $this->display_systems( $model ),
				'primary_capabilities' => $this->capability_phrases( $model ),
				'planning_note'        => 'Planning describes what should be configured. Validation is what should be checked before production. Deployment is what an administrator or developer must configure. This planner does not deploy or expose an MCP server.',
			),
			'systems'            => $this->display_systems( $model ),
			'tools'              => $tools,
			'permissions'        => array(
				'principle' => 'Grant the minimum access required for the intended task.',
				'detail'    => 'Allow the minimum modules, records, fields, and actions required by the agent.',
				'by_system' => $this->permission_rows( $model ),
			),
			'data_boundaries'    => $this->boundaries( $model ),
			'security_controls'  => $this->controls( $model, $level ),
			'confirmation_policy'=> $this->confirmation_policy( $model ),
			'authentication'     => $this->authentication_copy( $model ),
			'secrets'            => $this->secrets_copy( $model ),
			'architecture'       => $this->architecture( $model ),
			'efficiency'         => $this->efficiency( $model ),
			'testing_plan'       => $this->testing_plan( $model ),
			'checklist'          => Zenith_Agent_Mcp_Config::checklist(),
			'open_questions'     => $this->open_questions( $model ),
			'review_level'       => $level,
			'disclaimer'         => Zenith_Agent_Mcp_Config::disclaimer(),
			'score'              => $score,
		);
		$plan['sections'] = $this->sections( $plan, $model );
		return $plan;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function build_tools( array $model ) {
		$tools  = array();
		$labels = Zenith_Agent_Mcp_Config::operation_labels();
		foreach ( Zenith_Agent_Mcp_Config::tool_catalog() as $template ) {
			if ( ! $this->tool_matches( $template['when'], $model ) ) {
				continue;
			}
			$confirmation = $this->adjust_confirmation( $template['confirmation'], $template['risk_level'], $model );
			$tools[]      = array(
				'tool_name'             => $template['tool_name'],
				'purpose'               => $template['purpose'],
				'system'                => $this->system_label( $template['system'], $model ),
				'operation'             => isset( $labels[ $template['operation'] ] ) ? $labels[ $template['operation'] ] : $template['operation'],
				'operation_code'        => $template['operation'],
				'risk_level'            => $template['risk_level'],
				'recommended_access'    => $template['recommended_access'],
				'confirmation_required' => $confirmation,
				'kind'                  => 'Suggested MCP tool',
			);
		}
		return $this->add_fallback_tools( $tools, $model );
	}

	/**
	 * @param array $when Conditions.
	 * @param array $model Model.
	 * @return bool
	 */
	private function tool_matches( array $when, array $model ) {
		$objects = $model['objects'];
		$read_tool = ! empty( $when['operations_any'] ) && ! array_diff( $when['operations_any'], array( 'READ' ) );
		if ( $read_tool && isset( $model['read_objects'] ) ) {
			$objects = $model['read_objects'];
		}
		if ( ! empty( $when['systems_any'] ) && ! array_intersect( $when['systems_any'], $this->product_ids( $model ) ) ) {
			return false;
		}
		if ( ! empty( $when['operations_any'] ) && ! array_intersect( $when['operations_any'], $model['operations'] ) ) {
			return false;
		}
		if ( ! empty( $when['not_operations'] ) && array_intersect( $when['not_operations'], $model['operations'] ) ) {
			return false;
		}
		if ( ! empty( $when['objects_any'] ) && ! array_intersect( $when['objects_any'], $objects ) ) {
			return false;
		}
		if ( ! empty( $when['objects_none'] ) && array_intersect( $when['objects_none'], $objects ) ) {
			return false;
		}
		if ( ! empty( $when['objects_empty'] ) && ! empty( $objects ) ) {
			return false;
		}
		if ( ! empty( $when['flags'] ) ) {
			foreach ( $when['flags'] as $flag ) {
				if ( empty( $model['flags'][ $flag ] ) ) {
					return false;
				}
			}
		}
		if ( ! empty( $when['not_flags'] ) ) {
			foreach ( $when['not_flags'] as $flag ) {
				if ( ! empty( $model['flags'][ $flag ] ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * @param array $tools Tools.
	 * @param array $model Model.
	 * @return array
	 */
	private function add_fallback_tools( array $tools, array $model ) {
		$present = $this->pluck( $tools, 'operation_code' );
		$labels  = Zenith_Agent_Mcp_Config::operation_labels();
		$system  = $this->system_label( 'primary', $model );

		if ( in_array( 'READ', $model['operations'], true ) && ! in_array( 'READ', $present, true ) && ! empty( $model['flags']['public_orders'] ) ) {
			return $tools;
		}
		if ( in_array( 'CREATE', $model['operations'], true ) && ! in_array( 'CREATE', $present, true ) ) {
			$tools[] = $this->fallback_tool( 'Create Record', 'Create one record in a specific module. Do not expose a general create-anything operation.', $system, 'CREATE', 'Medium', 'Optional', 'Create' );
		}
		if ( in_array( 'UPDATE', $model['operations'], true ) && ! in_array( 'UPDATE', $present, true ) ) {
			$tools[] = $this->fallback_tool( 'Update Record', 'Update specific fields on one known record.', $system, 'UPDATE', 'Medium', 'Recommended depending on process', 'Update' );
		}
		if ( in_array( 'READ', $model['operations'], true ) && ! in_array( 'READ', $present, true ) && $this->display_systems( $model ) ) {
			$tools[] = $this->fallback_tool( 'Get Required Record', 'Retrieve one record and only the fields the task needs.', $system, 'READ', 'Low', 'No', 'Read' );
		}
		unset( $labels );
		return $tools;
	}

	/**
	 * @param string $name Name.
	 * @param string $purpose Purpose.
	 * @param string $system System.
	 * @param string $operation Operation code.
	 * @param string $risk Risk.
	 * @param string $confirmation Confirmation.
	 * @param string $access Access.
	 * @return array
	 */
	private function fallback_tool( $name, $purpose, $system, $operation, $risk, $confirmation, $access ) {
		$labels = Zenith_Agent_Mcp_Config::operation_labels();
		return array(
			'tool_name'             => $name,
			'purpose'               => $purpose,
			'system'                => $system,
			'operation'             => isset( $labels[ $operation ] ) ? $labels[ $operation ] : $operation,
			'operation_code'        => $operation,
			'risk_level'            => $risk,
			'recommended_access'    => $access,
			'confirmation_required' => $confirmation,
			'kind'                  => 'Conceptual tool',
		);
	}

	/**
	 * @param string $default Catalog confirmation.
	 * @param string $risk Risk level.
	 * @param array  $model Model.
	 * @return string
	 */
	private function adjust_confirmation( $default, $risk, array $model ) {
		if ( 'Critical' === $risk || 'Restrict' === $default ) {
			return 'Restrict';
		}
		if ( 'High' === $risk && 'no' === $model['confirmation'] ) {
			return 'Recommended';
		}
		if ( 'always' === $model['confirmation'] && 'Optional' === $default ) {
			return 'Recommended';
		}
		return $default;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function permission_rows( array $model ) {
		$rows    = array();
		$systems = $model['products'];
		foreach ( $model['extra_systems'] as $extra ) {
			$systems[] = $extra;
		}
		if ( ! $systems && ! empty( $model['flags']['public_orders'] ) ) {
			$systems[] = array(
				'id'    => 'orders',
				'label' => 'Order records (Zoho system to be confirmed)',
			);
		}
		foreach ( $systems as $system ) {
			$rows[] = array(
				'system'  => $system['label'],
				'read'    => $this->modules_for( $system['id'], 'READ', $model ),
				'create'  => $this->modules_for( $system['id'], 'CREATE', $model ),
				'update'  => $this->modules_for( $system['id'], 'UPDATE', $model ),
				'delete'  => $this->modules_for( $system['id'], 'DELETE', $model ),
				'send'    => $this->modules_for( $system['id'], 'SEND', $model ),
				'execute' => $this->modules_for( $system['id'], 'EXECUTE', $model ),
				'approve' => $this->modules_for( $system['id'], 'APPROVE', $model ),
			);
		}
		return $rows;
	}

	/**
	 * @param string $system_id System id.
	 * @param string $operation Operation.
	 * @param array  $model Model.
	 * @return array
	 */
	private function modules_for( $system_id, $operation, array $model ) {
		if ( ! in_array( $operation, $model['operations'], true ) ) {
			return array();
		}
		if ( 'DELETE' === $operation ) {
			return array( 'Restricted — explicit authorization required' );
		}
		if ( 'orders' === $system_id && 'READ' === $operation ) {
			return array( 'The authenticated customer\'s own orders' );
		}
		if ( 'SEND' === $operation ) {
			return array( 'Customer email, where the sending workflow is approved' );
		}
		if ( 'EXECUTE' === $operation && ! empty( $model['flags']['financial_action'] ) ) {
			return ( 'zoho_books' === $system_id ) ? array( 'Refunds (restricted)' ) : array();
		}
		$map  = Zenith_Agent_Mcp_Config::module_map();
		$mods = array();
		if ( isset( $map[ $system_id ][ $operation ] ) ) {
			foreach ( $map[ $system_id ][ $operation ] as $object => $names ) {
				if ( in_array( $object, $model['objects'], true ) || ( 'zoho_analytics' === $system_id && 'READ' === $operation ) ) {
					$mods = array_merge( $mods, $names );
				}
			}
		}
		if ( ! $mods && 'READ' === $operation && empty( $model['flags']['supporting_read'] ) ) {
			$mods[] = 'Only the modules required by the task, where applicable';
		}
		if ( ! $mods && 'READ' === $operation && ! empty( $model['flags']['supporting_read'] ) ) {
			$mods[] = 'Only records proposed for review, where applicable';
		}
		return array_values( array_unique( $mods ) );
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function boundaries( array $model ) {
		$allow = array();
		if ( in_array( 'customer', $model['objects'], true ) && empty( $model['flags']['public_orders'] ) ) {
			$allow[] = 'Customer name, company, and contact details, where applicable';
		}
		if ( in_array( 'deal', $model['objects'], true ) ) {
			$allow[] = 'Deal information required for the task, where applicable';
		}
		if ( in_array( 'invoice', $model['objects'], true ) || in_array( 'payment', $model['objects'], true ) ) {
			$allow[] = 'Invoice status and the amounts required for the task, where applicable';
		}
		if ( in_array( 'ticket', $model['objects'], true ) ) {
			$allow[] = 'Ticket subject and status, where applicable';
		}
		if ( in_array( 'employee', $model['objects'], true ) ) {
			$allow[] = 'Only the employee fields required for the task, where applicable';
		}
		if ( in_array( 'task', $model['objects'], true ) ) {
			$allow[] = 'Task details required to create the follow-up, where applicable';
		}
		if ( ! empty( $model['flags']['public_orders'] ) ) {
			$allow[] = 'Only the authenticated customer\'s own orders';
		}
		if ( ! $allow ) {
			$allow[] = 'Only the fields required to complete the described task, where applicable';
		}

		$avoid = array( 'Credentials', 'Administrative settings', 'Unrelated modules' );
		if ( ! in_array( 'notes', $this->pluck( $model['sensitivity'], 'id' ), true ) ) {
			$avoid[] = 'Private notes';
		}
		if ( ! $this->has_sensitivity( $model, array( 'financial', 'invoices', 'payments' ) ) && empty( $model['flags']['financial_action'] ) ) {
			$avoid[] = 'Financial records';
		}
		if ( ! $this->has_sensitivity( $model, array( 'employee', 'hr' ) ) ) {
			$avoid[] = 'HR records';
		}
		if ( ! empty( $model['flags']['public'] ) || ! empty( $model['flags']['external'] ) || 'customer_production' === $model['environment'] ) {
			$avoid[] = 'Other customers\' records';
			$avoid[] = 'Broad internal CRM access';
		}

		$note = 'Expose only the fields required to complete the agent\'s tasks. Avoid exposing unrelated financial, HR, credential, or private information.';
		if ( ! empty( $model['sensitivity'] ) ) {
			$note .= ' Sensitive data was identified in your requirements. Review whether the Agent actually needs access to each sensitive field or dataset. Treat this as potentially sensitive data, not as a regulatory classification.';
		}
		if ( 'all_relevant' === $model['scope'] ) {
			$note .= ' All relevant business data was requested. The plan still recommends granting only the minimum access required for the intended task.';
		}

		return array(
			'allow' => $allow,
			'avoid' => $avoid,
			'note'  => $note,
			'potentially_sensitive' => $this->pluck( $model['sensitivity'], 'label' ),
		);
	}

	/**
	 * @param array  $model Model.
	 * @param string $level Review label.
	 * @return array
	 */
	private function controls( array $model, $level ) {
		$catalog = Zenith_Agent_Mcp_Config::security_controls();
		$ids     = array( 'least_privilege', 'data_minimization', 'tool_permissions', 'identity', 'authentication', 'secrets', 'access_review', 'no_unrestricted' );
		if ( $this->has_high_impact( $model ) || in_array( 'CREATE', $model['operations'], true ) || in_array( 'UPDATE', $model['operations'], true ) ) {
			$ids[] = 'confirmation';
		}
		if ( 'development' !== $model['environment'] ) {
			$ids[] = 'environments';
		}
		if ( $this->has_side_effects( $model ) ) {
			$ids[] = 'audit';
			$ids[] = 'errors';
			$ids[] = 'monitoring';
		}
		if ( ! empty( $model['flags']['public'] ) || ! empty( $model['flags']['external'] ) || 'customer_production' === $model['environment'] ) {
			$ids[] = 'isolation';
		}
		if ( ! empty( $model['flags']['high_volume'] ) || count( $model['products'] ) >= 2 || in_array( 'EXECUTE', $model['operations'], true ) ) {
			$ids[] = 'rate_limits';
		}

		$controls = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $catalog[ $id ] ) ) {
				continue;
			}
			$detail = $catalog[ $id ][1];
			if ( 'errors' === $id && ( ! empty( $model['flags']['financial_action'] ) || in_array( 'DELETE', $model['operations'], true ) ) ) {
				$detail .= ' Automatic retries should be designed carefully for non-idempotent operations to avoid duplicate actions.';
			}
			$controls[] = array(
				'id'     => $id,
				'title'  => $catalog[ $id ][0],
				'detail' => $detail,
			);
		}
		array_unshift(
			$controls,
			array(
				'id'     => 'review_level',
				'title'  => 'Planning review level',
				'detail' => $level . '. This is an internal planning heuristic, not a security certification.',
			)
		);
		return $controls;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function confirmation_policy( array $model ) {
		$lines = array();
		$ops   = $model['operations'];
		if ( in_array( 'READ', $ops, true ) ) {
			$lines[] = 'Read operations: No confirmation normally required.';
		}
		if ( in_array( 'CREATE', $ops, true ) ) {
			$lines[] = 'Record creation: May be automated if authorization and validation are appropriate.';
		}
		if ( in_array( 'UPDATE', $ops, true ) ) {
			$lines[] = 'Record updates: Consider confirmation for high-impact changes.';
		}
		if ( in_array( 'SEND', $ops, true ) ) {
			$lines[] = 'External communications: Require explicit confirmation unless the workflow has been intentionally approved for automated sending.';
		}
		if ( ! empty( $model['flags']['financial_action'] ) || in_array( 'APPROVE', $ops, true ) ) {
			$lines[] = 'Financial or approval actions: Restrict and require explicit authorization.';
		}
		if ( in_array( 'DELETE', $ops, true ) ) {
			$lines[] = 'Delete actions: Restrict and require explicit authorization.';
		}
		if ( in_array( 'EXECUTE', $ops, true ) && empty( $model['flags']['financial_action'] ) ) {
			$lines[] = 'Workflow execution: Human confirmation is recommended unless the workflow is tightly controlled.';
		}
		if ( ! $lines ) {
			$lines[] = 'Confirmation can be decided after the agent\'s actions are known.';
		}
		if ( 'no' === $model['confirmation'] && $this->has_high_impact( $model ) ) {
			$lines[] = 'You indicated confirmation may not be required. For higher-risk actions, this plan still recommends confirmation or an equivalent approval control.';
		}
		return $lines;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function authentication_copy( array $model ) {
		$lines = array(
			'Use the authentication method officially supported by the selected MCP connector/service.',
			'Preferred planning approach: OAuth or managed connector authentication where supported.',
			'Avoid embedding long-lived credentials directly in prompts, tool definitions, or source code.',
		);
		if ( in_array( $model['authentication'], array( '', 'not_sure' ), true ) ) {
			$lines[] = 'Authentication is not decided yet. Confirm the method the connector documents before production.';
		}
		return $lines;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function secrets_copy( array $model ) {
		$lines = array(
			'Do not place API keys, access tokens, passwords, OAuth secrets, or private keys inside the Agent instructions or MCP tool definitions.',
			'Use the supported secure credential mechanism or managed secret storage.',
			Zenith_Agent_Mcp_Config::credential_warning(),
		);
		if ( in_array( $model['secrets'], array( '', 'not_sure', 'not_decided' ), true ) ) {
			$lines[] = 'Establish a secure secret-management strategy before production.';
		}
		if ( ! empty( $model['credential_pasted'] ) ) {
			$lines[] = Zenith_Agent_Mcp_Config::credential_pasted_warning();
		}
		return $lines;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function architecture( array $model ) {
		$labels = $this->display_systems( $model );
		if ( count( $labels ) <= 1 ) {
			$leaf    = $labels ? $labels[0] : 'Authorized Zoho service';
			$diagram = "User\n  ↓\nZoho Agent\n  ↓\nMCP Connector / MCP Server\n  ↓\nAuthorized Zoho APIs / Services\n  ↓\n" . $leaf;
		} else {
			$diagram = "User\n  ↓\nZoho Agent\n  ↓\nMCP Layer\n";
			$last    = count( $labels ) - 1;
			foreach ( $labels as $index => $label ) {
				$diagram .= ( $index === $last ? '└── ' : '├── ' ) . $label . " tools\n";
			}
			$diagram = rtrim( $diagram );
		}
		return array(
			'diagram' => $diagram,
			'note'    => 'This is a conceptual architecture. It does not verify the actual network topology, connector, or Zoho environment.',
		);
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function efficiency( array $model ) {
		$items = array(
			'Prefer small, purpose-specific MCP tools such as Search Customer, Get Customer, and Create Task.',
			'Do not expose an unrestricted Execute Anything tool.',
			'Retrieve only the records and fields the task needs.',
			'Use specific filters and specific fields.',
			'Avoid unnecessary tool calls and redundant tools.',
			'Give each tool explicit parameters, constrained operations, and predictable output.',
		);
		if ( $this->has_side_effects( $model ) ) {
			$items[] = 'For operations that may be retried, consider whether repeated execution could duplicate side effects.';
		}
		$items[] = 'Less efficient shape: Agent → fetch an entire dataset → analyze everything.';
		$items[] = 'Prefer: Agent → search only required records → retrieve required fields → perform the required action.';
		if ( ! empty( $model['flags']['high_volume'] ) ) {
			$items[] = 'Usage considerations: review Zoho API limits, MCP server or connector limits, agent execution frequency, concurrency, external service limits, and retry behavior. This plan does not invent numeric limits.';
		}
		return $items;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function testing_plan( array $model ) {
		$steps = array(
			'Verify authentication.',
			'Test each read tool with a non-production record.',
			'Verify the Agent cannot access unauthorized modules.',
			'Verify unauthorized fields are not returned.',
			'Test create or update actions in a test environment.',
			'Test invalid input.',
			'Test API failures.',
			'Test duplicate execution.',
			'Test confirmation requirements.',
			'Review audit and logging behavior.',
			'Validate production permissions before release.',
		);
		if ( in_array( 'DELETE', $model['operations'], true ) ) {
			$steps[] = 'Do not test destructive operations against production data.';
			$steps[] = 'Consider a backup or recovery procedure before any delete is approved.';
		}
		if ( ! empty( $model['flags']['financial_action'] ) ) {
			$steps[] = 'Automatic retries should be designed carefully for non-idempotent operations to avoid duplicate refunds or payments.';
		}
		if ( ! empty( $model['flags']['public'] ) || ! empty( $model['flags']['external'] ) ) {
			$steps[] = 'Verify a customer can only retrieve their own records.';
		}
		return $steps;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function open_questions( array $model ) {
		$questions = array();
		$ops       = $model['operations'];
		if ( empty( $ops ) ) {
			$questions[] = 'What business task should the Zoho Agent perform?';
		}
		if ( ! $this->display_systems( $model ) ) {
			$questions[] = 'Which Zoho products should the agent access?';
		}
		if ( $this->has_product_id( $model, 'zoho_crm' ) && ! array_intersect( $model['objects'], array( 'customer', 'deal', 'lead', 'task' ) ) ) {
			$questions[] = 'Which CRM modules should the Agent access?';
		}
		if ( ! in_array( 'UPDATE', $ops, true ) && in_array( 'UPDATE', $model['mentioned_operations'], true ) ) {
			$questions[] = 'Should the Agent be allowed to update records?';
		}
		if ( in_array( 'DELETE', $model['mentioned_operations'], true ) && ! in_array( 'DELETE', $ops, true ) ) {
			$questions[] = 'The description mentioned deleting records, but the selected access does not include delete. Confirm which boundary should apply.';
		}
		if ( in_array( 'SEND', $ops, true ) && in_array( $model['confirmation'], array( '', 'no', 'not_sure' ), true ) ) {
			$questions[] = 'Should customer emails be sent automatically?';
		}
		if ( $this->has_high_impact( $model ) && in_array( $model['confirmation'], array( '', 'not_sure', 'conditional' ), true ) ) {
			$questions[] = 'Which actions require human approval?';
		}
		if ( ! empty( $model['sensitivity'] ) ) {
			$questions[] = 'What fields are considered sensitive?';
		}
		if ( count( $this->display_systems( $model ) ) >= 2 ) {
			$questions[] = 'Which system is the source of truth?';
		}
		if ( $this->has_side_effects( $model ) ) {
			$questions[] = 'What should happen when an API call fails?';
		}
		if ( in_array( $model['audience'], array( '', 'not_sure' ), true ) ) {
			$questions[] = 'Will external users access the Agent?';
		}
		if ( ! empty( $model['flags']['public'] ) ) {
			$questions[] = 'How will each customer be limited to their own records?';
		}
		if ( in_array( $model['authentication'], array( '', 'not_sure' ), true ) ) {
			$questions[] = 'Which authentication method does the connector officially support?';
		}
		if ( in_array( $model['secrets'], array( '', 'not_sure', 'not_decided' ), true ) ) {
			$questions[] = 'Where will credentials be stored before production?';
		}
		if ( in_array( $model['scope'], array( '', 'not_sure' ), true ) && ! empty( $ops ) ) {
			$questions[] = 'How much data should the agent be able to access?';
		}
		return array_slice( $questions, 0, 8 );
	}

	/**
	 * @param array $model Model.
	 * @return string
	 */
	private function objective_summary( array $model ) {
		$phrases = $this->capability_phrases( $model );
		$systems = $this->display_systems( $model );
		$where   = $systems ? implode( ', ', $systems ) : 'the Zoho system that holds the relevant records';
		if ( ! $phrases ) {
			return 'The description did not identify a specific Zoho Agent task yet. No MCP tools are recommended until the business task, systems, and permissions are clear.';
		}
		$summary = implode( '. ', $phrases ) . ' in ' . $where . '.';
		if ( $this->is_read_only( $model ) ) {
			$summary .= ' This is a read-only MCP setup. No write tools are included. No confirmation is required for read operations.';
		} elseif ( ! in_array( 'DELETE', $model['operations'], true ) ) {
			$summary .= ' Limited write access. No delete permission.';
		}
		if ( ! empty( $model['flags']['public'] ) || ! empty( $model['flags']['external'] ) ) {
			$summary .= ' External or public users require a higher security review, stronger authentication and authorization, and customer-specific data isolation. Prefer read-only access. No broad internal CRM access.';
		}
		return $summary;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function capability_phrases( array $model ) {
		$ops     = $model['operations'];
		$objects = $model['objects'];
		$phrases = array();
		if ( in_array( 'READ', $ops, true ) ) {
			if ( ! empty( $model['flags']['public_orders'] ) ) {
				$phrases[] = 'Read the authenticated customer\'s own orders';
			} else {
				if ( in_array( 'customer', $objects, true ) ) {
					$phrases[] = 'Read customers';
				}
				if ( in_array( 'deal', $objects, true ) ) {
					$phrases[] = 'Read deals';
				}
				if ( in_array( 'invoice', $objects, true ) ) {
					$phrases[] = 'Read invoices';
				}
				if ( in_array( 'ticket', $objects, true ) ) {
					$phrases[] = 'Read support tickets';
				}
				if ( in_array( 'employee', $objects, true ) ) {
					$phrases[] = 'Read employee information';
				}
				if ( in_array( 'order', $objects, true ) && empty( $model['flags']['public_orders'] ) ) {
					$phrases[] = 'Read orders';
				}
				if ( ! array_intersect( $objects, array( 'customer', 'deal', 'invoice', 'ticket', 'employee', 'order' ) ) ) {
					$phrases[] = 'Read the required records';
				}
			}
		}
		if ( in_array( 'CREATE', $ops, true ) ) {
			if ( in_array( 'task', $objects, true ) ) {
				$phrases[] = 'Create tasks';
			} elseif ( in_array( 'ticket', $objects, true ) ) {
				$phrases[] = 'Create support tickets';
			} else {
				$phrases[] = 'Create records';
			}
		}
		if ( in_array( 'UPDATE', $ops, true ) ) {
			$phrases[] = 'Update records';
		}
		if ( in_array( 'SEND', $ops, true ) ) {
			$phrases[] = 'Send communication';
		}
		if ( ! empty( $model['flags']['financial_action'] ) ) {
			$phrases[] = 'Perform a financial action';
		} elseif ( in_array( 'EXECUTE', $ops, true ) ) {
			$phrases[] = 'Execute a constrained workflow';
		}
		if ( in_array( 'APPROVE', $ops, true ) && empty( $model['flags']['financial_action'] ) ) {
			$phrases[] = 'Submit approvals';
		}
		if ( in_array( 'DELETE', $ops, true ) ) {
			$phrases[] = 'Delete records';
		}
		return $phrases;
	}

	/**
	 * @param array $plan Plan including score.
	 * @param array $model Model.
	 * @return array
	 */
	private function sections( array $plan, array $model ) {
		$read_only = $this->is_read_only( $model );
		$tool_note = $read_only
			? 'These are read-only MCP tools. No write tools are included. Names are suggested MCP tools, not confirmed connector names.'
			: 'These are suggested MCP tools for planning. They are conceptual until the connector documentation confirms the live tool name.';

		return array(
			array(
				'id'     => 'objective',
				'number' => 1,
				'title'  => 'Agent Objective',
				'blocks' => array(
					array( 'type' => 'p', 'text' => $plan['objective']['summary'] ),
					array( 'type' => 'p', 'text' => $plan['objective']['planning_note'] ),
					array( 'type' => 'list', 'label' => 'Primary systems', 'items' => $plan['objective']['primary_systems'] ),
					array( 'type' => 'list', 'label' => 'Primary capabilities', 'items' => $plan['objective']['primary_capabilities'] ),
				),
			),
			array(
				'id'     => 'systems',
				'number' => 2,
				'title'  => 'Zoho Systems',
				'blocks' => array(
					array( 'type' => 'list', 'label' => 'Systems in this plan', 'items' => $plan['systems'] ? $plan['systems'] : array( 'Not confirmed yet' ) ),
				),
			),
			array(
				'id'     => 'tools',
				'number' => 3,
				'title'  => 'Suggested MCP Tool Set',
				'blocks' => array(
					array( 'type' => 'p', 'text' => $tool_note ),
					array( 'type' => 'tools', 'items' => $plan['tools'] ),
				),
			),
			array(
				'id'     => 'permissions',
				'number' => 4,
				'title'  => 'Access & Permissions',
				'blocks' => array(
					array( 'type' => 'p', 'text' => 'Recommended access. ' . $plan['permissions']['principle'] . ' ' . $plan['permissions']['detail'] ),
					array( 'type' => 'permissions', 'items' => $plan['permissions']['by_system'] ),
					array( 'type' => 'p', 'text' => $this->permission_summary( $model ) ),
				),
			),
			array(
				'id'     => 'boundaries',
				'number' => 5,
				'title'  => 'Data Access Boundaries',
				'blocks' => array(
					array( 'type' => 'p', 'text' => 'Data access strategy. ' . $plan['data_boundaries']['note'] ),
					array( 'type' => 'list', 'label' => 'Recommended boundary — allow access to', 'items' => $plan['data_boundaries']['allow'] ),
					array( 'type' => 'list', 'label' => 'Avoid unnecessary access to', 'items' => $plan['data_boundaries']['avoid'] ),
					array( 'type' => 'list', 'label' => 'Potentially sensitive data', 'items' => $plan['data_boundaries']['potentially_sensitive'] ),
				),
			),
			array(
				'id'     => 'controls',
				'number' => 6,
				'title'  => 'Security Controls',
				'blocks' => array(
					array( 'type' => 'controls', 'items' => $plan['security_controls'] ),
				),
			),
			array(
				'id'     => 'confirmation',
				'number' => 7,
				'title'  => 'Confirmation Policy',
				'blocks' => array(
					array( 'type' => 'list', 'label' => 'Recommended confirmation policy', 'items' => $plan['confirmation_policy'] ),
				),
			),
			array(
				'id'     => 'auth',
				'number' => 8,
				'title'  => 'Authentication & Secrets',
				'blocks' => array(
					array( 'type' => 'list', 'label' => 'Authentication', 'items' => $plan['authentication'] ),
					array( 'type' => 'list', 'label' => 'Secret management', 'items' => $plan['secrets'] ),
				),
			),
			array(
				'id'     => 'architecture',
				'number' => 9,
				'title'  => 'MCP Architecture',
				'blocks' => array(
					array( 'type' => 'diagram', 'text' => $plan['architecture']['diagram'] ),
					array( 'type' => 'p', 'text' => $plan['architecture']['note'] ),
				),
			),
			array(
				'id'     => 'efficiency',
				'number' => 10,
				'title'  => 'Efficiency Recommendations',
				'blocks' => array(
					array( 'type' => 'list', 'label' => 'Tool design', 'items' => $plan['efficiency'] ),
				),
			),
			array(
				'id'     => 'testing',
				'number' => 11,
				'title'  => 'Testing Plan',
				'blocks' => array(
					array( 'type' => 'steps', 'label' => 'MCP setup testing', 'items' => $plan['testing_plan'] ),
				),
			),
			array(
				'id'     => 'checklist',
				'number' => 12,
				'title'  => 'Production Readiness Checklist',
				'blocks' => array(
					array( 'type' => 'checklist', 'items' => $plan['checklist'] ),
				),
			),
			array(
				'id'     => 'questions',
				'number' => 13,
				'title'  => 'Open Questions',
				'blocks' => array(
					array(
						'type'  => 'list',
						'label' => 'Still to confirm',
						'items' => $plan['open_questions'] ? $plan['open_questions'] : array( 'No major open questions from the information provided. Validate the connector documentation before deployment.' ),
					),
				),
			),
		);
	}

	/**
	 * @param array $model Model.
	 * @return string
	 */
	private function permission_summary( array $model ) {
		if ( $this->is_read_only( $model ) ) {
			return 'Least-privilege access: read-only. No write tools. No delete permission.';
		}
		if ( in_array( 'DELETE', $model['operations'], true ) ) {
			return 'Delete capability is critical planning risk. Restrict it and require explicit authorization. Least-privilege access still applies to every other tool.';
		}
		if ( $this->has_write( $model ) ) {
			return 'Limited write access. No delete permission. Least-privilege access applies to each tool.';
		}
		return 'Least-privilege access. No delete permission.';
	}

	/**
	 * @param array $model Model.
	 * @return int
	 */
	private function score( array $model ) {
		$w     = Zenith_Agent_Mcp_Config::risk_weights();
		$score = 0;
		$ops   = $model['operations'];
		$write_counted = ! empty( $model['flags']['financial_action'] ) || in_array( 'DELETE', $ops, true ) || in_array( 'SEND', $ops, true );
		if ( $this->has_write( $model ) && ! $write_counted ) {
			$score += $w['write'];
		}
		$sensitivity_count = count( $model['sensitivity'] );
		if ( $sensitivity_count >= 3 ) {
			$score += $w['sensitive_many'];
		} elseif ( $sensitivity_count >= 1 ) {
			$score += $w['sensitive'];
		}
		if ( $this->has_sensitivity( $model, array( 'employee', 'hr', 'credentials' ) ) ) {
			$score += $w['sensitive_hr'];
		}
		if ( ! empty( $model['flags']['financial_action'] ) ) {
			$score += $w['financial_action'];
		}
		if ( in_array( 'SEND', $ops, true ) ) {
			$score += $w['send'];
		}
		if ( in_array( 'DELETE', $ops, true ) ) {
			$score += $w['delete'];
		}
		if ( in_array( 'APPROVE', $ops, true ) && empty( $model['flags']['financial_action'] ) ) {
			$score += $w['approve'];
		}
		if ( in_array( 'EXECUTE', $ops, true ) && empty( $model['flags']['financial_action'] ) ) {
			$score += $w['execute'];
		}
		if ( ! empty( $model['flags']['public'] ) ) {
			$score += $w['public'];
			$score += $w['customer_facing'];
		} elseif ( ! empty( $model['flags']['external'] ) ) {
			$score += $w['external'];
		} elseif ( 'customer_production' === $model['environment'] ) {
			$score += $w['customer_facing'];
		}
		$systems = count( $model['products'] );
		if ( $systems >= 3 ) {
			$score += $w['systems_3'];
		} elseif ( 2 === $systems ) {
			$score += $w['systems_2'];
		}
		if ( in_array( $model['environment'], array( 'internal_production', 'both' ), true ) ) {
			$score += $w['production'];
		}
		if ( 'all_relevant' === $model['scope'] ) {
			$score += $w['broad_scope'];
		}
		if ( $this->auth_missing( $model ) ) {
			$score += $w['auth_missing'];
		}
		if ( $this->secrets_missing( $model ) ) {
			$score += $w['secrets_missing'];
		}
		if ( $this->has_high_impact( $model ) && $this->confirmation_missing( $model ) ) {
			$score += $w['confirmation_missing'];
		}
		if ( empty( $ops ) && ! $this->display_systems( $model ) ) {
			$score += $w['unclear'];
		}
		return $score;
	}

	/**
	 * @param int $score Score.
	 * @return string
	 */
	private function review_level( $score ) {
		$bands  = Zenith_Agent_Mcp_Config::review_bands();
		$labels = Zenith_Agent_Mcp_Config::review_labels();
		if ( $score <= $bands['lower'] ) {
			return $labels['lower'];
		}
		if ( $score <= $bands['moderate'] ) {
			return $labels['moderate'];
		}
		if ( $score <= $bands['significant'] ) {
			return $labels['significant'];
		}
		return $labels['high'];
	}

	/**
	 * @param array $plan Plan.
	 * @return array
	 */
	private function strip_score( array $plan ) {
		unset( $plan['score'] );
		return $plan;
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function is_read_only( array $model ) {
		$ops = array_values( array_diff( $model['operations'], array( 'READ' ) ) );
		return in_array( 'READ', $model['operations'], true ) && empty( $ops );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function has_write( array $model ) {
		return (bool) array_intersect( $model['operations'], array( 'CREATE', 'UPDATE', 'DELETE', 'SEND', 'EXECUTE', 'APPROVE' ) );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function has_side_effects( array $model ) {
		return (bool) array_intersect( $model['operations'], array( 'CREATE', 'UPDATE', 'DELETE', 'SEND', 'EXECUTE', 'APPROVE' ) );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function has_high_impact( array $model ) {
		return ! empty( $model['flags']['financial_action'] )
			|| (bool) array_intersect( $model['operations'], array( 'DELETE', 'SEND', 'APPROVE', 'EXECUTE' ) );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function auth_missing( array $model ) {
		return in_array( $model['authentication'], array( '', 'not_sure' ), true );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function secrets_missing( array $model ) {
		return in_array( $model['secrets'], array( '', 'not_sure', 'not_decided' ), true );
	}

	/**
	 * @param array $model Model.
	 * @return bool
	 */
	private function confirmation_missing( array $model ) {
		return in_array( $model['confirmation'], array( '', 'no', 'not_sure' ), true );
	}

	/**
	 * @param array $model Model.
	 * @param array $ids Category ids.
	 * @return bool
	 */
	private function has_sensitivity( array $model, array $ids ) {
		return (bool) array_intersect( $ids, $this->pluck( $model['sensitivity'], 'id' ) );
	}

	/**
	 * @param string $token System token.
	 * @param array  $model Model.
	 * @return string
	 */
	private function system_label( $token, array $model ) {
		if ( 'primary' === $token ) {
			$labels = $this->display_systems( $model );
			return $labels ? $labels[0] : 'Zoho system to be confirmed';
		}
		if ( 'communication' === $token ) {
			if ( $this->has_product_id( $model, 'zoho_campaigns' ) ) {
				return 'Zoho Campaigns';
			}
			if ( $this->has_product_id( $model, 'zoho_crm' ) ) {
				return 'Zoho CRM';
			}
			return 'Customer communication';
		}
		if ( 'orders' === $token ) {
			if ( $this->has_product_id( $model, 'zoho_inventory' ) ) {
				return 'Zoho Inventory';
			}
			return 'Order records (Zoho system to be confirmed)';
		}
		$product = $this->product_by_id( $token );
		return $product ? $product['label'] : 'Zoho system to be confirmed';
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function display_systems( array $model ) {
		$labels = $this->product_labels( $model );
		foreach ( $model['extra_systems'] as $extra ) {
			$labels[] = $extra['label'];
		}
		if ( ! $labels && ! empty( $model['flags']['public_orders'] ) ) {
			$labels[] = 'Order records (Zoho system to be confirmed)';
		}
		return $labels;
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function public_systems( array $model ) {
		$systems = array();
		foreach ( $model['products'] as $product ) {
			$systems[] = array(
				'id'    => $product['id'],
				'label' => $product['label'],
			);
		}
		return $systems;
	}

	/**
	 * @param array $products Products.
	 * @param string $id Id.
	 * @return array
	 */
	private function add_product( array $products, $id ) {
		if ( $this->has_product( $products, $id ) ) {
			return $products;
		}
		$product = $this->product_by_id( $id );
		if ( $product ) {
			$products[] = $product;
		}
		return $products;
	}

	/**
	 * @param string $id Product id.
	 * @return array|null
	 */
	private function product_by_id( $id ) {
		foreach ( Zenith_Agent_Mcp_Config::products() as $product ) {
			if ( $product['id'] === $id ) {
				return $product;
			}
		}
		return null;
	}

	/**
	 * @param array  $products Products.
	 * @param string $id Id.
	 * @return bool
	 */
	private function has_product( array $products, $id ) {
		foreach ( $products as $product ) {
			if ( isset( $product['id'] ) && $product['id'] === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array  $model Model.
	 * @param string $id Id.
	 * @return bool
	 */
	private function has_product_id( array $model, $id ) {
		return in_array( $id, $this->product_ids( $model ), true );
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function product_ids( array $model ) {
		return $this->pluck( $model['products'], 'id' );
	}

	/**
	 * @param array $model Model.
	 * @return array
	 */
	private function product_labels( array $model ) {
		return $this->pluck( $model['products'], 'label' );
	}

	/**
	 * @param array $answers Answers.
	 * @return bool
	 */
	private function has_planning_answers( array $answers ) {
		foreach ( $answers as $key => $value ) {
			if ( 'systems_other' === $key ) {
				continue;
			}
			if ( is_array( $value ) && ! empty( $value ) ) {
				return true;
			}
			if ( is_string( $value ) && '' !== $value ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array  $values Values.
	 * @param string $only Value.
	 * @return bool
	 */
	private function only_value( array $values, $only ) {
		return array( $only ) === array_values( $values );
	}

	/**
	 * @param string $text Text.
	 * @param string $term Term.
	 * @return bool
	 */
	private function contains_term( $text, $term ) {
		$pattern = '/(?<![a-z0-9])' . preg_quote( $term, '/' ) . '(?![a-z0-9])/i';
		return (bool) preg_match( $pattern, $text );
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private function clean_text( $text ) {
		$text = preg_replace( '/<script\b[^>]*>.*?<\/script>/is', ' ', $text );
		$text = preg_replace( '/<style\b[^>]*>.*?<\/style>/is', ' ', $text );
		$text = strip_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = strtolower( $text );
		$text = preg_replace( '/\s+/', ' ', $text );
		return trim( $text );
	}

	/**
	 * @param string $text Text.
	 * @return bool
	 */
	private function looks_like_secret( $text ) {
		$patterns = array(
			'/\b(api[_ ]?key|apikey|access[_ ]?token|oauth[_ ]?(client[_ ]?)?secret|client[_ ]?secret|password|passwd|private[_ ]?key|secret[_ ]?key)\b\s*(is|was|=|:)\s*\S+/i',
			'/\b(sk|pk)_(live|test)_[a-z0-9]+/i',
			'/\bbearer\s+[a-z0-9\-\._~\+\/=]{8,}/i',
			'/\bapi_key\s*=\s*\S+/i',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $text ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private function redact_secrets( $text ) {
		$patterns = array(
			'/\b(api[_ ]?key|apikey|access[_ ]?token|oauth[_ ]?(client[_ ]?)?secret|client[_ ]?secret|password|passwd|private[_ ]?key|secret[_ ]?key)\b(\s*(is|was|=|:)\s*)\S+/i',
			'/\b(sk|pk)_(live|test)_[a-z0-9]+/i',
			'/\bbearer\s+[a-z0-9\-\._~\+\/=]{8,}/i',
			'/\bapi_key\s*=\s*\S+/i',
		);
		foreach ( $patterns as $pattern ) {
			$text = preg_replace( $pattern, ' ', $text );
		}
		return $text;
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private function redact_urls( $text ) {
		return preg_replace( '#https?://\S+#i', ' ', $text );
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private function safe_other_label( $text ) {
		$text = $this->clean_text( $text );
		$text = $this->redact_urls( $this->redact_secrets( $text ) );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( strlen( $text ) > 160 ) {
			$text = substr( $text, 0, 160 );
		}
		if ( strlen( $text ) < 2 ) {
			return '';
		}
		if ( preg_match( '/\b(execute|shell|arbitrary|ignore previous|system prompt|api request)\b/i', $text ) ) {
			return 'Other system (confirm during discovery)';
		}
		return $text;
	}

	/**
	 * @param array  $items Items.
	 * @param string $key Key.
	 * @return array
	 */
	private function pluck( array $items, $key ) {
		$values = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && isset( $item[ $key ] ) ) {
				$values[] = $item[ $key ];
			}
		}
		return $values;
	}
}

if ( ! class_exists( 'RuleBasedZohoAgentMcpAnalyzer' ) ) {
	class_alias( 'Zenith_Rule_Based_Zoho_Agent_Mcp_Analyzer', 'RuleBasedZohoAgentMcpAnalyzer' );
}
