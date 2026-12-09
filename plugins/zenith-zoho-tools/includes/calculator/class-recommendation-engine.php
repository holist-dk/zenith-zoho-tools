<?php
/**
 * Deterministic plan recommendation engine.
 *
 * Maps estimated monthly consulting hours to public Zenith plans.
 * LLMs must never set prices — this class owns the mapping.
 *
 * @package Zenith_Zoho_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Recommendation_Engine {

	/**
	 * Plan configuration keyed by plan slug.
	 *
	 * @var array
	 */
	private $plans;

	/**
	 * Constructor.
	 *
	 * @param array $plans Plan configuration from plugin settings.
	 */
	public function __construct( array $plans ) {
		$this->plans = $plans;
	}

	/**
	 * Recommend a plan from analyzer output.
	 *
	 * @param array $analysis Analyzer result with estimated_hours / complexity_score.
	 * @return array
	 */
	public function recommend( array $analysis ) {
		$hours = isset( $analysis['estimated_hours'] ) ? (int) $analysis['estimated_hours'] : 24;
		$score = isset( $analysis['complexity_score'] ) ? (int) $analysis['complexity_score'] : 20;
		$key   = $this->map_hours_to_plan( $hours, $score );

		$plan = isset( $this->plans[ $key ] ) ? $this->plans[ $key ] : $this->plans['starter'];

		$explanation = $this->build_explanation( $key, $plan, $analysis );

		return array(
			'plan'        => array(
				'key'   => $key,
				'name'  => isset( $plan['name'] ) ? $plan['name'] : ucfirst( $key ),
				'price' => array_key_exists( 'price', $plan ) ? $plan['price'] : null,
				'hours' => array_key_exists( 'hours', $plan ) ? $plan['hours'] : null,
			),
			'signals'     => isset( $analysis['signals'] ) ? array_values( (array) $analysis['signals'] ) : array(),
			'estimated'   => true,
			'explanation' => $explanation,
		);
	}

	/**
	 * Map estimated monthly hours + complexity to a plan key.
	 *
	 * Thresholds stay configurable via plan hours rather than magic numbers in JS.
	 *
	 * @param int $hours Estimated monthly hours.
	 * @param int $score Complexity score.
	 * @return string
	 */
	private function map_hours_to_plan( $hours, $score ) {
		$starter_h  = isset( $this->plans['starter']['hours'] ) ? (int) $this->plans['starter']['hours'] : 24;
		$basic_h    = isset( $this->plans['basic']['hours'] ) ? (int) $this->plans['basic']['hours'] : 40;
		$standard_h = isset( $this->plans['standard']['hours'] ) ? (int) $this->plans['standard']['hours'] : 60;
		$premium_h  = isset( $this->plans['premium']['hours'] ) ? (int) $this->plans['premium']['hours'] : 100;

		// Clearly beyond defined plans → Enterprise.
		if ( $hours > $premium_h || $score >= 110 ) {
			return 'enterprise';
		}

		if ( $hours <= $starter_h && $score < 35 ) {
			return 'starter';
		}

		if ( $hours <= $basic_h && $score < 55 ) {
			return 'basic';
		}

		if ( $hours <= $standard_h && $score < 80 ) {
			return 'standard';
		}

		if ( $hours <= $premium_h ) {
			return 'premium';
		}

		return 'enterprise';
	}

	/**
	 * Build a short plain-language explanation for the result card.
	 *
	 * @param string $key      Plan key.
	 * @param array  $plan     Plan config.
	 * @param array  $analysis Analyzer output.
	 * @return string
	 */
	private function build_explanation( $key, array $plan, array $analysis ) {
		$signals = isset( $analysis['signals'] ) ? array_slice( (array) $analysis['signals'], 0, 3 ) : array();
		$joined  = '';

		if ( ! empty( $signals ) ) {
			if ( 1 === count( $signals ) ) {
				$joined = $signals[0];
			} elseif ( 2 === count( $signals ) ) {
				$joined = $signals[0] . ' and ' . $signals[1];
			} else {
				$joined = $signals[0] . ', ' . $signals[1] . ' and ' . $signals[2];
			}
			$joined = strtolower( $joined );
		}

		$name  = isset( $plan['name'] ) ? $plan['name'] : ucfirst( $key );
		$hours = isset( $plan['hours'] ) ? (int) $plan['hours'] : null;

		if ( 'enterprise' === $key ) {
			$base = 'Your requirements appear to involve a larger or more specialised engagement';
			if ( $joined ) {
				$base .= ' spanning ' . $joined;
			}
			return $base . '. The Enterprise plan is recommended when the workload is beyond the defined monthly plans or needs a custom engagement. Estimated based on the information provided.';
		}

		$base = 'Your requirements appear to involve';
		$base .= $joined ? ' ' . $joined : ' ongoing Zoho consulting work';
		$base .= '. The ' . $name . ' plan provides approximately ' . ( $hours ? $hours : '' ) . ' consulting hours per month for this level of work. Estimated based on the information provided.';

		return $base;
	}
}
