<?php
/**
 * Persists a completed tool result through the consultation service.
 *
 * A storage failure is logged and does not change the tool response the customer already earned.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Capture {

	/**
	 * @param string $tool_key  Tool key.
	 * @param array  $input     Tool input.
	 * @param array  $result    Analyzer result.
	 * @param string $reference Optional existing reference.
	 * @return array
	 */
	public static function attach( $tool_key, array $input, array $result, $reference = '' ) {
		try {
			$mapped = Zenith_Consultation_Analyzer::map( $tool_key, $input, $result );
			if ( empty( $mapped['complete'] ) ) {
				return $result;
			}

			$manager = Zenith_Consultation_Manager::acquire( $reference, $tool_key );
			if ( $manager->failed() ) {
				$code = isset( $manager->failure()['code'] ) ? $manager->failure()['code'] : 'store_failed';
				Zenith_Consultation_Logger::log( '', 'consultation_completed', false, $code );
				return $result;
			}

			if ( ! empty( $mapped['interactions'] ) && is_array( $mapped['interactions'] ) ) {
				foreach ( $mapped['interactions'] as $answer ) {
					if ( is_array( $answer ) ) {
						$manager->add_answer( $answer );
					}
				}
			}
			if ( ! empty( $mapped['analysis'] ) && is_array( $mapped['analysis'] ) ) {
				$manager->set_analysis( $mapped['analysis'] );
			}
			if ( ! empty( $mapped['result'] ) && is_array( $mapped['result'] ) ) {
				$manager->set_result( $mapped['result'] );
			}
			$manager->complete();
			if ( $manager->failed() || '' === $manager->reference() ) {
				return $result;
			}

			$result['consultation'] = array(
				'reference' => $manager->reference(),
				'status'    => Zenith_Consultation_Status::public_status( $manager->status() ),
				'tool'      => Zenith_Consultation_Analyzer::sanitize_tool( $tool_key ),
			);
			return $result;
		} catch ( Exception $exception ) {
			unset( $exception );
			Zenith_Consultation_Logger::log( '', 'consultation_completed', false, 'exception' );
			return $result;
		}
	}
}
