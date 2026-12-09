<?php
/**
 * Readable internal consultation brief.
 *
 * The same brief is used by Zoho Connect, email, and the admin screen.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Brief {

	/**
	 * @param array $consultation Consultation row.
	 * @param array $sessions     Tool sessions.
	 * @param array $interactions Questions and answers.
	 * @return string
	 */
	public static function plain( array $consultation, array $sessions, array $interactions ) {
		$sections = self::sections( $consultation, $sessions, $interactions );
		$blocks   = array();
		foreach ( $sections as $section ) {
			$blocks[] = $section['heading'];
			$blocks[] = $section['body'];
			$blocks[] = '';
		}
		return trim( implode( "\n", $blocks ) );
	}

	/**
	 * @param array $consultation Consultation row.
	 * @param array $sessions     Tool sessions.
	 * @param array $interactions Questions and answers.
	 * @return string
	 */
	public static function html( array $consultation, array $sessions, array $interactions ) {
		$sections = self::sections( $consultation, $sessions, $interactions );
		$html     = '';
		foreach ( $sections as $section ) {
			$html .= '<h3>' . self::escape( $section['heading'] ) . '</h3>';
			$html .= self::body_html( $section['body'] );
		}
		return $html;
	}

	/**
	 * @param array $consultation Consultation.
	 * @param array $sessions Sessions.
	 * @return string
	 */
	public static function cliq( array $consultation, array $sessions ) {
		$reference = isset( $consultation['reference'] ) ? $consultation['reference'] : '';
		$tools     = array();
		$latest    = array();
		foreach ( $sessions as $session ) {
			$result = isset( $session['result_json'] ) && is_array( $session['result_json'] ) ? $session['result_json'] : array();
			$label  = isset( $result['label'] ) ? $result['label'] : Zenith_Consultation_Analyzer::label( isset( $session['tool_key'] ) ? $session['tool_key'] : '' );
			if ( '' !== $label ) {
				$tools[] = $label;
			}
			$latest = $result;
		}
		$when = self::appointment( $consultation );
		$lines = array(
			'New Zoho Consultation Booked',
			'',
			'Reference: ' . $reference,
			'',
			'Customer:',
			self::customer_line( $consultation ),
			'',
			'Tool:',
			implode( ', ', array_unique( $tools ) ),
			'',
			'Appointment:',
			trim( $when['date'] . ' ' . $when['time'] ),
		);
		if ( ! empty( $latest['summary'] ) ) {
			$lines[] = '';
			$lines[] = 'Requirement:';
			$lines[] = Zenith_Consultation_Sanitizer::limit( $latest['summary'], 280 );
		}
		$areas = array();
		foreach ( array( 'requirements', 'opportunities' ) as $key ) {
			if ( empty( $latest[ $key ] ) || ! is_array( $latest[ $key ] ) ) {
				continue;
			}
			foreach ( $latest[ $key ] as $item ) {
				$areas[] = $item;
				if ( count( $areas ) >= 3 ) {
					break 2;
				}
			}
		}
		if ( ! empty( $areas ) ) {
			$lines[] = '';
			$lines[] = 'Key areas:';
			foreach ( $areas as $area ) {
				$lines[] = '- ' . $area;
			}
		}
		if ( ! empty( $latest['complexity'] ) ) {
			$lines[] = '';
			$lines[] = 'Complexity:';
			$lines[] = $latest['complexity'];
		}
		$url = isset( $consultation['connect_url'] ) ? (string) $consultation['connect_url'] : '';
		if ( '' !== $url && Zenith_Consultation_Http::connect_base_allowed( $url ) ) {
			$lines[] = '';
			$lines[] = 'View Consultation:';
			$lines[] = $url;
		}
		return Zenith_Consultation_Sanitizer::limit( implode( "\n", $lines ), 3500 );
	}

	/**
	 * @param array $consultation Consultation.
	 * @param array $sessions Sessions.
	 * @param array $interactions Interactions.
	 * @return array
	 */
	private static function sections( array $consultation, array $sessions, array $interactions ) {
		$reference = isset( $consultation['reference'] ) ? $consultation['reference'] : '';
		$when      = self::appointment( $consultation );
		$customer  = self::customer_block( $consultation );
		$sections  = array(
			array(
				'heading' => 'NEW ZENITH CONSULTATION',
				'body'    => "Consultation Reference\n" . $reference,
			),
			array(
				'heading' => 'CUSTOMER',
				'body'    => $customer,
			),
			array(
				'heading' => 'APPOINTMENT',
				'body'    => trim(
					"Date: " . $when['date'] . "\nTime: " . $when['time'] . "\nTimezone: " . ( isset( $consultation['booking_timezone'] ) ? $consultation['booking_timezone'] : '' ) . "\nBooking Reference: " . ( isset( $consultation['booking_reference'] ) ? $consultation['booking_reference'] : '' )
				),
			),
		);

		$tool_lines = array();
		foreach ( $sessions as $session ) {
			$result = isset( $session['result_json'] ) && is_array( $session['result_json'] ) ? $session['result_json'] : array();
			$label  = isset( $result['label'] ) ? $result['label'] : Zenith_Consultation_Analyzer::label( isset( $session['tool_key'] ) ? $session['tool_key'] : '' );
			if ( '' !== $label ) {
				$tool_lines[] = $label;
			}
		}
		$sections[] = array(
			'heading' => 'TOOLS COMPLETED',
			'body'    => self::bullets( $tool_lines ),
		);

		foreach ( $sessions as $session ) {
			$result = isset( $session['result_json'] ) && is_array( $session['result_json'] ) ? Zenith_Consultation_Analyzer::public_projection( $session['result_json'] ) : array();
			$label  = isset( $result['label'] ) ? $result['label'] : 'Tool';
			$body   = array();
			if ( ! empty( $result['objective'] ) ) {
				$body[] = "Customer objective\n" . $result['objective'];
			}
			if ( ! empty( $result['summary'] ) ) {
				$body[] = "Summary\n" . $result['summary'];
			}
			foreach (
				array(
					'systems'         => 'Current systems',
					'requirements'    => 'Data / requirements',
					'findings'        => 'Key findings',
					'approaches'      => 'Potential approaches',
					'recommendations' => 'Recommendations',
					'open_questions'  => 'Open questions',
					'complexity'      => 'Complexity',
				) as $key => $title
			) {
				if ( empty( $result[ $key ] ) ) {
					continue;
				}
				if ( is_array( $result[ $key ] ) ) {
					$body[] = $title . "\n" . self::bullets( $result[ $key ] );
				} else {
					$body[] = $title . "\n" . $result[ $key ];
				}
			}
			$sections[] = array(
				'heading' => strtoupper( $label ),
				'body'    => implode( "\n\n", $body ),
			);
		}

		$answers = array();
		foreach ( $interactions as $interaction ) {
			$question = isset( $interaction['question_text'] ) ? $interaction['question_text'] : '';
			$answer   = isset( $interaction['answer'] ) ? $interaction['answer'] : '';
			if ( '' === $question && '' === $answer ) {
				continue;
			}
			$answers[] = $question . "\n" . $answer;
		}
		$sections[] = array(
			'heading' => 'CUSTOMER ANSWERS',
			'body'    => implode( "\n\n", $answers ),
		);
		$sections[] = array(
			'heading' => 'CONSULTATION REFERENCE',
			'body'    => $reference,
		);
		return $sections;
	}

	/**
	 * @param array $consultation Consultation.
	 * @return array
	 */
	public static function appointment( array $consultation ) {
		$raw = isset( $consultation['booking_date'] ) ? (string) $consultation['booking_date'] : '';
		$date = DateTime::createFromFormat( 'Y-m-d H:i:s', $raw );
		if ( ! $date instanceof DateTime ) {
			return array(
				'date' => '',
				'time' => '',
			);
		}
		return array(
			'date' => $date->format( 'F j, Y' ),
			'time' => $date->format( 'g:i A' ),
		);
	}

	/**
	 * @param array $consultation Consultation.
	 * @return string
	 */
	private static function customer_block( array $consultation ) {
		return "Name: " . self::field( $consultation, 'customer_name' ) . "\nCompany: " . self::field( $consultation, 'customer_company' ) . "\nEmail: " . self::field( $consultation, 'customer_email' ) . "\nPhone: " . self::field( $consultation, 'customer_phone' );
	}

	/**
	 * @param array $consultation Consultation.
	 * @return string
	 */
	private static function customer_line( array $consultation ) {
		$name    = self::field( $consultation, 'customer_name' );
		$company = self::field( $consultation, 'customer_company' );
		if ( '' !== $name && '' !== $company ) {
			return $name . "\n" . $company;
		}
		return '' !== $name ? $name : $company;
	}

	/**
	 * @param array  $consultation Consultation.
	 * @param string $key          Key.
	 * @return string
	 */
	private static function field( array $consultation, $key ) {
		return isset( $consultation[ $key ] ) ? trim( (string) $consultation[ $key ] ) : '';
	}

	/**
	 * @param array $items Items.
	 * @return string
	 */
	private static function bullets( array $items ) {
		$lines = array();
		foreach ( $items as $item ) {
			$item = trim( (string) $item );
			if ( '' !== $item ) {
				$lines[] = '- ' . $item;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * @param string $body Plain body.
	 * @return string
	 */
	private static function body_html( $body ) {
		$chunks = preg_split( "/\n\n+/", (string) $body );
		$html   = '';
		if ( ! is_array( $chunks ) ) {
			return '';
		}
		foreach ( $chunks as $chunk ) {
			$lines = explode( "\n", $chunk );
			$list  = array();
			$text  = array();
			foreach ( $lines as $line ) {
				if ( 0 === strpos( $line, '- ' ) ) {
					$list[] = substr( $line, 2 );
				} else {
					$text[] = $line;
				}
			}
			if ( ! empty( $text ) ) {
				$html .= '<p>' . self::escape( implode( "\n", $text ) ) . '</p>';
			}
			if ( ! empty( $list ) ) {
				$html .= '<ul>';
				foreach ( $list as $item ) {
					$html .= '<li>' . self::escape( $item ) . '</li>';
				}
				$html .= '</ul>';
			}
		}
		return str_replace( "\n", '<br>', $html );
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	private static function escape( $value ) {
		return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! class_exists( 'ConsultationBriefGenerator' ) ) {
	class_alias( 'Zenith_Consultation_Brief', 'ConsultationBriefGenerator' );
}
