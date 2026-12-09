<?php
/**
 * WordPress storage for consultations, tool sessions, answers, and events.
 *
 * Tool code does not call this class directly.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Repository {

	/**
	 * @param string $reference Reference.
	 * @return bool
	 */
	public function reference_exists( $reference ) {
		$row = $this->find_by_reference( $reference );
		return is_array( $row );
	}

	/**
	 * @param array $data Columns.
	 * @return array|null
	 */
	public function insert_consultation( array $data ) {
		global $wpdb;
		$now  = Zenith_Consultation_Time::now();
		$row  = array(
			'reference'    => $data['reference'],
			'tool_key'     => $data['tool_key'],
			'status'       => $data['status'],
			'tool_summary' => isset( $data['tool_summary'] ) ? $data['tool_summary'] : null,
			'analysis_json'=> $this->encode( isset( $data['analysis_json'] ) ? $data['analysis_json'] : array() ),
			'result_json'  => $this->encode( isset( $data['result_json'] ) ? $data['result_json'] : array() ),
			'created_at'   => isset( $data['created_at'] ) ? $data['created_at'] : $now,
			'updated_at'   => $now,
		);
		$ok = $wpdb->insert( $this->table( 'consultations' ), $row );
		if ( ! $ok ) {
			return null;
		}
		return $this->find_by_id( (int) $wpdb->insert_id );
	}

	/**
	 * @param int   $id   Consultation id.
	 * @param array $data Columns.
	 * @return array|null
	 */
	public function update_consultation( $id, array $data ) {
		global $wpdb;
		$allowed = array(
			'tool_key',
			'status',
			'customer_name',
			'customer_email',
			'customer_company',
			'customer_phone',
			'booking_status',
			'booking_reference',
			'booking_id',
			'booking_date',
			'booking_timezone',
			'tool_summary',
			'analysis_json',
			'result_json',
			'connect_status',
			'connect_post_id',
			'connect_url',
			'cliq_status',
			'cliq_message_id',
			'email_status',
			'internal_notes',
		);
		$update = array();
		foreach ( $allowed as $column ) {
			if ( ! array_key_exists( $column, $data ) ) {
				continue;
			}
			$value = $data[ $column ];
			if ( in_array( $column, array( 'analysis_json', 'result_json' ), true ) && is_array( $value ) ) {
				$value = $this->encode( $value );
			}
			$update[ $column ] = $value;
		}
		$update['updated_at'] = Zenith_Consultation_Time::now();
		$wpdb->update( $this->table( 'consultations' ), $update, array( 'id' => (int) $id ) );
		return $this->find_by_id( (int) $id );
	}

	/**
	 * @param string $reference Reference.
	 * @return array|null
	 */
	public function find_by_reference( $reference ) {
		$reference = Zenith_Consultation_Reference::sanitize( $reference );
		if ( '' === $reference ) {
			return null;
		}
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'consultations' ) . ' WHERE reference = %s LIMIT 1',
			$reference
		);
		return $this->hydrate_consultation( $wpdb->get_row( $sql, ARRAY_A ) );
	}

	/**
	 * @param int $id Id.
	 * @return array|null
	 */
	public function find_by_id( $id ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'consultations' ) . ' WHERE id = %d LIMIT 1',
			(int) $id
		);
		return $this->hydrate_consultation( $wpdb->get_row( $sql, ARRAY_A ) );
	}

	/**
	 * @param string $booking_id Booking id.
	 * @return array|null
	 */
	public function find_by_booking_id( $booking_id ) {
		$booking_id = Zenith_Consultation_Sanitizer::plain( $booking_id, 255 );
		if ( '' === $booking_id ) {
			return null;
		}
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'consultations' ) . ' WHERE booking_id = %s ORDER BY id DESC LIMIT 1',
			$booking_id
		);
		return $this->hydrate_consultation( $wpdb->get_row( $sql, ARRAY_A ) );
	}

	/**
	 * @param array $data Session.
	 * @return array|null
	 */
	public function insert_session( array $data ) {
		global $wpdb;
		$row = array(
			'consultation_id' => (int) $data['consultation_id'],
			'tool_key'        => $data['tool_key'],
			'tool_summary'    => isset( $data['tool_summary'] ) ? $data['tool_summary'] : '',
			'analysis_json'   => $this->encode( isset( $data['analysis_json'] ) ? $data['analysis_json'] : array() ),
			'result_json'     => $this->encode( isset( $data['result_json'] ) ? $data['result_json'] : array() ),
			'created_at'      => Zenith_Consultation_Time::now(),
		);
		$ok = $wpdb->insert( $this->table( 'sessions' ), $row );
		if ( ! $ok ) {
			return null;
		}
		$row['id']            = (int) $wpdb->insert_id;
		$row['analysis_json'] = isset( $data['analysis_json'] ) ? $data['analysis_json'] : array();
		$row['result_json']   = isset( $data['result_json'] ) ? $data['result_json'] : array();
		return $row;
	}

	/**
	 * @param int   $id   Session id.
	 * @param array $data Columns.
	 * @return array|null
	 */
	public function update_session( $id, array $data ) {
		global $wpdb;
		$update = array();
		foreach ( array( 'tool_summary', 'analysis_json', 'result_json' ) as $column ) {
			if ( ! array_key_exists( $column, $data ) ) {
				continue;
			}
			$value = $data[ $column ];
			if ( in_array( $column, array( 'analysis_json', 'result_json' ), true ) && is_array( $value ) ) {
				$value = $this->encode( $value );
			}
			$update[ $column ] = $value;
		}
		if ( ! empty( $update ) ) {
			$wpdb->update( $this->table( 'sessions' ), $update, array( 'id' => (int) $id ) );
		}
		return $this->find_session( (int) $id );
	}

	/**
	 * @param int $consultation_id Consultation id.
	 * @return array
	 */
	public function sessions_for( $consultation_id ) {
		global $wpdb;
		$sql  = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'sessions' ) . ' WHERE consultation_id = %d ORDER BY id ASC',
			(int) $consultation_id
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = $this->hydrate_session( $row );
		}
		return $out;
	}

	/**
	 * @param array $data Interaction.
	 * @return array|null
	 */
	public function insert_interaction( array $data ) {
		global $wpdb;
		$row = array(
			'consultation_id' => (int) $data['consultation_id'],
			'session_id'      => isset( $data['session_id'] ) ? (int) $data['session_id'] : 0,
			'question_key'    => $data['question_key'],
			'question_text'   => isset( $data['question_text'] ) ? $data['question_text'] : '',
			'answer'          => isset( $data['answer'] ) ? $data['answer'] : '',
			'answer_value'    => isset( $data['answer_value'] ) ? $data['answer_value'] : '',
			'sequence'        => isset( $data['sequence'] ) ? (int) $data['sequence'] : $this->next_sequence( $data['consultation_id'] ),
			'created_at'      => Zenith_Consultation_Time::now(),
		);
		$ok = $wpdb->insert( $this->table( 'interactions' ), $row );
		if ( ! $ok ) {
			return null;
		}
		$row['id'] = (int) $wpdb->insert_id;
		return $row;
	}

	/**
	 * @param int $consultation_id Consultation id.
	 * @return int
	 */
	public function count_interactions( $consultation_id ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM ' . $this->table( 'interactions' ) . ' WHERE consultation_id = %d',
			(int) $consultation_id
		);
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * @param int $consultation_id Consultation id.
	 * @return int
	 */
	public function next_sequence( $consultation_id ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT MAX(sequence) FROM ' . $this->table( 'interactions' ) . ' WHERE consultation_id = %d',
			(int) $consultation_id
		);
		$max = $wpdb->get_var( $sql );
		return (int) $max + 1;
	}

	/**
	 * @param int $consultation_id Consultation id.
	 * @return array
	 */
	public function interactions_for( $consultation_id ) {
		global $wpdb;
		$sql  = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'interactions' ) . ' WHERE consultation_id = %d ORDER BY sequence ASC, id ASC',
			(int) $consultation_id
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param array $data Event.
	 * @return array|null
	 */
	public function insert_event( array $data ) {
		global $wpdb;
		$payload = isset( $data['event_data'] ) ? $data['event_data'] : array();
		if ( ! is_array( $payload ) ) {
			$payload = array();
		}
		$row = array(
			'consultation_id' => isset( $data['consultation_id'] ) ? (int) $data['consultation_id'] : 0,
			'event_type'      => substr( (string) $data['event_type'], 0, 40 ),
			'event_key'       => isset( $data['event_key'] ) ? substr( (string) $data['event_key'], 0, 64 ) : '',
			'event_data'      => Zenith_Consultation_Sanitizer::json( Zenith_Consultation_Sanitizer::redact_deep( $payload ) ),
			'created_at'      => Zenith_Consultation_Time::now(),
		);
		$ok = $wpdb->insert( $this->table( 'events' ), $row );
		if ( ! $ok ) {
			return null;
		}
		$row['id']         = (int) $wpdb->insert_id;
		$row['event_data'] = $payload;
		return $row;
	}

	/**
	 * @param int    $consultation_id Consultation id.
	 * @param string $type            Event type.
	 * @param string $event_key       Idempotency key.
	 * @return bool
	 */
	public function has_event( $consultation_id, $type, $event_key ) {
		if ( '' === (string) $event_key ) {
			return false;
		}
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT id FROM ' . $this->table( 'events' ) . ' WHERE consultation_id = %d AND event_type = %s AND event_key = %s LIMIT 1',
			(int) $consultation_id,
			substr( (string) $type, 0, 40 ),
			substr( (string) $event_key, 0, 64 )
		);
		return (bool) $wpdb->get_var( $sql );
	}

	/**
	 * @param int $consultation_id Consultation id.
	 * @return array
	 */
	public function events_for( $consultation_id ) {
		global $wpdb;
		$sql  = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'events' ) . ' WHERE consultation_id = %d ORDER BY id ASC',
			(int) $consultation_id
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$decoded = json_decode( (string) $row['event_data'], true );
			$row['event_data'] = is_array( $decoded ) ? $decoded : array();
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Correlation failures have no consultation id.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public function correlation_failures( $limit = 20 ) {
		global $wpdb;
		$sql  = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'events' ) . ' WHERE consultation_id = 0 AND event_type = %s ORDER BY id DESC LIMIT %d',
			'booking_correlation_failed',
			max( 1, (int) $limit )
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		foreach ( $rows as $index => $row ) {
			$decoded = json_decode( (string) $row['event_data'], true );
			$rows[ $index ]['event_data'] = is_array( $decoded ) ? $decoded : array();
		}
		return $rows;
	}

	/**
	 * @param array $args Filters.
	 * @return array
	 */
	public function search( array $args ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		$tool   = isset( $args['tool'] ) ? Zenith_Consultation_Sanitizer::key( $args['tool'] ) : '';
		if ( '' !== $tool ) {
			$where[]  = '(c.tool_key = %s OR c.id IN (SELECT consultation_id FROM ' . $this->table( 'sessions' ) . ' WHERE tool_key = %s))';
			$params[] = $tool;
			$params[] = $tool;
		}
		$status = isset( $args['status'] ) ? (string) $args['status'] : '';
		if ( Zenith_Consultation_Status::is_known( $status ) ) {
			$where[]  = 'c.status = %s';
			$params[] = $status;
		}
		$booking = isset( $args['booking_status'] ) ? Zenith_Consultation_Sanitizer::key( $args['booking_status'] ) : '';
		if ( '' !== $booking ) {
			$where[]  = 'c.booking_status = %s';
			$params[] = $booking;
		}
		$from = isset( $args['date_from'] ) ? $this->date_bound( $args['date_from'], false ) : '';
		$to   = isset( $args['date_to'] ) ? $this->date_bound( $args['date_to'], true ) : '';
		if ( '' !== $from ) {
			$where[]  = 'c.created_at >= %s';
			$params[] = $from;
		}
		if ( '' !== $to ) {
			$where[]  = 'c.created_at <= %s';
			$params[] = $to;
		}
		$term = isset( $args['search'] ) ? Zenith_Consultation_Sanitizer::plain( $args['search'], 100 ) : '';
		if ( '' !== $term ) {
			$like     = '%' . $wpdb->esc_like( $term ) . '%';
			$where[]  = '(c.reference LIKE %s OR c.customer_email LIKE %s OR c.customer_name LIKE %s OR c.customer_company LIKE %s OR c.booking_reference LIKE %s OR c.booking_id LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$limit  = isset( $args['limit'] ) ? min( 100, max( 1, (int) $args['limit'] ) ) : 20;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$sql    = 'SELECT c.* FROM ' . $this->table( 'consultations' ) . ' c WHERE ' . implode( ' AND ', $where ) . ' ORDER BY c.created_at DESC LIMIT %d OFFSET %d';
		$params[] = $limit;
		$params[] = $offset;
		$prepared = $wpdb->prepare( $sql, $params );
		$rows     = $wpdb->get_results( $prepared, ARRAY_A );
		$items    = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = $this->hydrate_consultation( $row );
			}
		}

		$count_sql = 'SELECT COUNT(*) FROM ' . $this->table( 'consultations' ) . ' c WHERE ' . implode( ' AND ', $where );
		$count_params = array_slice( $params, 0, count( $params ) - 2 );
		if ( empty( $count_params ) ) {
			$total = (int) $wpdb->get_var( $count_sql );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $count_params ) );
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Delete consultations older than the cutoff, including related rows.
	 *
	 * @param string $cutoff MySQL datetime.
	 * @return array References removed.
	 */
	public function delete_older_than( $cutoff ) {
		global $wpdb;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $cutoff ) ) {
			return array();
		}
		$sql  = $wpdb->prepare(
			'SELECT id, reference FROM ' . $this->table( 'consultations' ) . ' WHERE created_at < %s',
			$cutoff
		);
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			$this->delete_old_orphan_events( $cutoff );
			return array();
		}
		$ids = array();
		$refs = array();
		foreach ( $rows as $row ) {
			$ids[]  = (int) $row['id'];
			$refs[] = $row['reference'];
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table( 'interactions' ) . " WHERE consultation_id IN ({$placeholders})", $ids ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table( 'sessions' ) . " WHERE consultation_id IN ({$placeholders})", $ids ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table( 'events' ) . " WHERE consultation_id IN ({$placeholders})", $ids ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $this->table( 'consultations' ) . " WHERE id IN ({$placeholders})", $ids ) );
		$this->delete_old_orphan_events( $cutoff );
		return $refs;
	}

	/**
	 * @param string $name Logical name.
	 * @return string
	 */
	private function table( $name ) {
		global $wpdb;
		$map = array(
			'consultations' => 'zenith_consultations',
			'sessions'      => 'zenith_consultation_sessions',
			'interactions'  => 'zenith_consultation_interactions',
			'events'        => 'zenith_consultation_events',
		);
		return $wpdb->prefix . $map[ $name ];
	}

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	private function encode( $value ) {
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return Zenith_Consultation_Sanitizer::json( $value );
	}

	/**
	 * @param mixed $row Row.
	 * @return array|null
	 */
	private function hydrate_consultation( $row ) {
		if ( ! is_array( $row ) ) {
			return null;
		}
		foreach ( array( 'analysis_json', 'result_json' ) as $column ) {
			$decoded = array();
			if ( isset( $row[ $column ] ) && is_string( $row[ $column ] ) && '' !== $row[ $column ] ) {
				$parsed = json_decode( $row[ $column ], true );
				if ( is_array( $parsed ) ) {
					$decoded = $parsed;
				}
			}
			$row[ $column ] = $decoded;
		}
		return $row;
	}

	/**
	 * @param int $id Session id.
	 * @return array|null
	 */
	private function find_session( $id ) {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT * FROM ' . $this->table( 'sessions' ) . ' WHERE id = %d LIMIT 1',
			(int) $id
		);
		$row = $wpdb->get_row( $sql, ARRAY_A );
		return is_array( $row ) ? $this->hydrate_session( $row ) : null;
	}

	/**
	 * @param array $row Row.
	 * @return array
	 */
	private function hydrate_session( array $row ) {
		foreach ( array( 'analysis_json', 'result_json' ) as $column ) {
			$decoded = array();
			if ( isset( $row[ $column ] ) && is_string( $row[ $column ] ) && '' !== $row[ $column ] ) {
				$parsed = json_decode( $row[ $column ], true );
				if ( is_array( $parsed ) ) {
					$decoded = $parsed;
				}
			}
			$row[ $column ] = $decoded;
		}
		return $row;
	}

	/**
	 * @param string $value Date input.
	 * @param bool   $end   End of day.
	 * @return string
	 */
	private function date_bound( $value, $end ) {
		$value = Zenith_Consultation_Sanitizer::plain( $value, 10 );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return '';
		}
		return $value . ( $end ? ' 23:59:59' : ' 00:00:00' );
	}

	/**
	 * @param string $cutoff Cutoff.
	 */
	private function delete_old_orphan_events( $cutoff ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . $this->table( 'events' ) . ' WHERE consultation_id = 0 AND created_at < %s',
				$cutoff
			)
		);
	}
}
