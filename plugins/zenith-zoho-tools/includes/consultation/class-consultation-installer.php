<?php
/**
 * Consultation tables.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Installer {

	const VERSION = '1.0.0';

	/**
	 * Install or upgrade tables when the stored schema version differs.
	 */
	public static function maybe_install() {
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}
		$current = get_option( 'zenith_consultation_db_version', '' );
		if ( self::VERSION === $current ) {
			return;
		}
		self::install();
	}

	/**
	 * Create or update custom tables with dbDelta.
	 */
	public static function install() {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! function_exists( 'dbDelta' ) ) {
			$upgrade = ABSPATH . 'wp-admin/includes/upgrade.php';
			if ( file_exists( $upgrade ) ) {
				require_once $upgrade;
			}
		}
		if ( ! isset( $wpdb ) || ! function_exists( 'dbDelta' ) ) {
			return;
		}

		$charset       = $wpdb->get_charset_collate();
		$consultations = $wpdb->prefix . 'zenith_consultations';
		$sessions      = $wpdb->prefix . 'zenith_consultation_sessions';
		$interactions  = $wpdb->prefix . 'zenith_consultation_interactions';
		$events        = $wpdb->prefix . 'zenith_consultation_events';

		$consultations_sql = "CREATE TABLE {$consultations} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reference varchar(32) NOT NULL,
  tool_key varchar(100) NOT NULL,
  status varchar(40) NOT NULL,
  customer_name varchar(255) DEFAULT NULL,
  customer_email varchar(320) DEFAULT NULL,
  customer_company varchar(255) DEFAULT NULL,
  customer_phone varchar(100) DEFAULT NULL,
  booking_status varchar(40) DEFAULT NULL,
  booking_reference varchar(255) DEFAULT NULL,
  booking_id varchar(255) DEFAULT NULL,
  booking_date datetime DEFAULT NULL,
  booking_timezone varchar(100) DEFAULT NULL,
  tool_summary longtext DEFAULT NULL,
  analysis_json longtext DEFAULT NULL,
  result_json longtext DEFAULT NULL,
  connect_status varchar(40) DEFAULT NULL,
  connect_post_id varchar(255) DEFAULT NULL,
  connect_url text DEFAULT NULL,
  cliq_status varchar(40) DEFAULT NULL,
  cliq_message_id varchar(255) DEFAULT NULL,
  email_status varchar(40) DEFAULT NULL,
  internal_notes longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY reference (reference),
  KEY tool_key (tool_key),
  KEY status (status),
  KEY booking_status (booking_status),
  KEY booking_id (booking_id),
  KEY created_at (created_at)
) {$charset};";

		$sessions_sql = "CREATE TABLE {$sessions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  consultation_id bigint(20) unsigned NOT NULL,
  tool_key varchar(100) NOT NULL,
  tool_summary longtext DEFAULT NULL,
  analysis_json longtext DEFAULT NULL,
  result_json longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY consultation_id (consultation_id),
  KEY tool_key (tool_key)
) {$charset};";

		$interactions_sql = "CREATE TABLE {$interactions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  consultation_id bigint(20) unsigned NOT NULL,
  session_id bigint(20) unsigned DEFAULT NULL,
  question_key varchar(100) NOT NULL,
  question_text text DEFAULT NULL,
  answer longtext DEFAULT NULL,
  answer_value longtext DEFAULT NULL,
  sequence int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY consultation_id (consultation_id),
  KEY session_id (session_id)
) {$charset};";

		$events_sql = "CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  consultation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event_type varchar(40) NOT NULL,
  event_key varchar(64) DEFAULT NULL,
  event_data longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY consultation_id (consultation_id),
  KEY event_lookup (consultation_id, event_type, event_key),
  KEY created_at (created_at)
) {$charset};";

		dbDelta( $consultations_sql );
		dbDelta( $sessions_sql );
		dbDelta( $interactions_sql );
		dbDelta( $events_sql );

		update_option( 'zenith_consultation_db_version', self::VERSION );
	}
}
