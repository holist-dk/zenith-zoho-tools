<?php
/**
 * Zenith consultations admin.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Consultation_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_zenith_consultation_notes', array( __CLASS__, 'handle_notes' ) );
		add_action( 'admin_post_zenith_consultation_retry', array( __CLASS__, 'handle_retry' ) );
		add_action( 'admin_post_zenith_consultation_test', array( __CLASS__, 'handle_test' ) );
	}

	/**
	 * Menus.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'Zenith', 'zenith-zoho-tools' ),
			__( 'Zenith', 'zenith-zoho-tools' ),
			'manage_options',
			'zenith-consultations',
			array( __CLASS__, 'render_list' ),
			'dashicons-clipboard',
			58
		);
		add_submenu_page(
			'zenith-consultations',
			__( 'Consultations', 'zenith-zoho-tools' ),
			__( 'Consultations', 'zenith-zoho-tools' ),
			'manage_options',
			'zenith-consultations',
			array( __CLASS__, 'render_list' )
		);
		add_submenu_page(
			'zenith-consultations',
			__( 'Consultation Integrations', 'zenith-zoho-tools' ),
			__( 'Settings', 'zenith-zoho-tools' ),
			'manage_options',
			'zenith-consultation-settings',
			array( __CLASS__, 'render_settings' )
		);
		add_submenu_page(
			null,
			__( 'Consultation', 'zenith-zoho-tools' ),
			__( 'Consultation', 'zenith-zoho-tools' ),
			'manage_options',
			'zenith-consultation',
			array( __CLASS__, 'render_detail' )
		);
	}

	/**
	 * Settings registration.
	 */
	public static function register_settings() {
		register_setting(
			'zenith_zoho_consultation',
			Zenith_Consultation_Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => Zenith_Consultation_Settings::defaults(),
			)
		);
	}

	/**
	 * @param array $input Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$defaults = Zenith_Consultation_Settings::defaults();
		$output   = $defaults;
		if ( ! is_array( $input ) ) {
			return $output;
		}

		$retention = isset( $input['retention_months'] ) ? (int) $input['retention_months'] : 24;
		$output['retention_months'] = in_array( $retention, array( 0, 12, 24 ), true ) ? $retention : 24;
		$output['booking_reference_field'] = Zenith_Consultation_Sanitizer::plain( isset( $input['booking_reference_field'] ) ? $input['booking_reference_field'] : $defaults['booking_reference_field'], 80 );
		$output['email_enabled'] = empty( $input['email_enabled'] ) ? 0 : 1;
		$output['email_recipient'] = Zenith_Consultation_Sanitizer::email( isset( $input['email_recipient'] ) ? $input['email_recipient'] : '' );
		$output['connect_enabled'] = empty( $input['connect_enabled'] ) ? 0 : 1;
		$base = isset( $input['connect_base_url'] ) ? rtrim( esc_url_raw( $input['connect_base_url'] ), '/' ) : '';
		$output['connect_base_url'] = Zenith_Consultation_Http::connect_base_allowed( $base ) ? $base : $defaults['connect_base_url'];
		$output['connect_scope_id'] = preg_replace( '/[^0-9]/', '', isset( $input['connect_scope_id'] ) ? (string) $input['connect_scope_id'] : '' );
		$output['connect_partition_id'] = preg_replace( '/[^0-9]/', '', isset( $input['connect_partition_id'] ) ? (string) $input['connect_partition_id'] : '' );
		$prefix = isset( $input['connect_post_url_prefix'] ) ? rtrim( esc_url_raw( $input['connect_post_url_prefix'] ), '/' ) : '';
		$output['connect_post_url_prefix'] = Zenith_Consultation_Http::host_allowed( $prefix, Zenith_Consultation_Http::connect_hosts(), '' ) ? $prefix : '';
		$token_endpoint = isset( $input['fallback_endpoint'] ) ? esc_url_raw( $input['fallback_endpoint'] ) : '';
		$output['fallback_endpoint'] = Zenith_Consultation_Http::safe_https_url( $token_endpoint ) ? $token_endpoint : '';
		$output['cliq_enabled'] = empty( $input['cliq_enabled'] ) ? 0 : 1;
		$output['cliq_channel'] = Zenith_Consultation_Sanitizer::plain( isset( $input['cliq_channel'] ) ? $input['cliq_channel'] : '', 80 );

		self::store_secrets( $input );
		return $output;
	}

	/**
	 * @param array $input Raw input.
	 */
	private static function store_secrets( array $input ) {
		$existing = get_option( Zenith_Consultation_Settings::SECRET_KEY, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}
		$fields = array(
			'webhook_secret',
			'connect_access_token',
			'connect_refresh_token',
			'connect_client_id',
			'connect_client_secret',
			'cliq_webhook_url',
		);
		foreach ( $fields as $field ) {
			if ( ! empty( $input[ 'clear_' . $field ] ) ) {
				$existing[ $field ] = '';
				continue;
			}
			if ( ! isset( $input[ $field ] ) || '' === trim( (string) $input[ $field ] ) ) {
				continue;
			}
			$value = trim( (string) $input[ $field ] );
			if ( 'cliq_webhook_url' === $field ) {
				$value = esc_url_raw( $value );
				if ( ! Zenith_Consultation_Http::cliq_webhook_allowed( $value ) ) {
					continue;
				}
			} else {
				$value = Zenith_Consultation_Sanitizer::token( $value, 2000 );
			}
			if ( '' !== $value ) {
				$existing[ $field ] = $value;
			}
		}
		if ( false === get_option( Zenith_Consultation_Settings::SECRET_KEY, false ) ) {
			add_option( Zenith_Consultation_Settings::SECRET_KEY, $existing, '', false );
		} else {
			update_option( Zenith_Consultation_Settings::SECRET_KEY, $existing, false );
		}
	}

	/**
	 * Consultation list.
	 */
	public static function render_list() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$repo = Zenith_Consultation_Services::repository();
		$page = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$args = array(
			'tool'           => isset( $_GET['tool'] ) ? sanitize_text_field( wp_unslash( $_GET['tool'] ) ) : '',
			'status'         => isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '',
			'booking_status' => isset( $_GET['booking_status'] ) ? sanitize_text_field( wp_unslash( $_GET['booking_status'] ) ) : '',
			'date_from'      => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
			'date_to'        => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
			'search'         => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'limit'          => 20,
			'offset'         => ( $page - 1 ) * 20,
		);
		$result = $repo->search( $args );
		$log    = get_option( Zenith_Consultation_Retention::LOG, array() );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Zenith Consultations', 'zenith-zoho-tools' ); ?></h1>
			<?php if ( ! empty( $log['count'] ) ) : ?>
				<div class="notice notice-info"><p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: count, 2: datetime */
							__( 'Retention removed %1$d consultation records on %2$s.', 'zenith-zoho-tools' ),
							(int) $log['count'],
							isset( $log['at'] ) ? $log['at'] : ''
						)
					);
					?>
				</p></div>
			<?php endif; ?>
			<form method="get">
				<input type="hidden" name="page" value="zenith-consultations" />
				<p class="search-box">
					<label class="screen-reader-text" for="zenith-consultation-search"><?php echo esc_html__( 'Search consultations', 'zenith-zoho-tools' ); ?></label>
					<input type="search" id="zenith-consultation-search" name="s" value="<?php echo esc_attr( $args['search'] ); ?>" placeholder="<?php echo esc_attr__( 'Search consultations...', 'zenith-zoho-tools' ); ?>" />
					<?php submit_button( __( 'Search', 'zenith-zoho-tools' ), 'secondary', '', false ); ?>
				</p>
				<p>
					<select name="tool">
						<option value=""><?php echo esc_html__( 'All Tools', 'zenith-zoho-tools' ); ?></option>
						<?php foreach ( Zenith_Consultation_Analyzer::tools() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $args['tool'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="status">
						<option value=""><?php echo esc_html__( 'All Statuses', 'zenith-zoho-tools' ); ?></option>
						<?php foreach ( Zenith_Consultation_Status::all() as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $args['status'], $status ); ?>><?php echo esc_html( strtoupper( str_replace( '_', ' ', $status ) ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="booking_status">
						<option value=""><?php echo esc_html__( 'All Booking Statuses', 'zenith-zoho-tools' ); ?></option>
						<?php foreach ( array( 'booking_pending', 'booked', 'cancelled', 'no_show' ) as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $args['booking_status'], $status ); ?>><?php echo esc_html( strtoupper( str_replace( '_', ' ', $status ) ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<label for="zenith-date-from"><?php echo esc_html__( 'From', 'zenith-zoho-tools' ); ?></label>
					<input type="date" id="zenith-date-from" name="date_from" value="<?php echo esc_attr( $args['date_from'] ); ?>" />
					<label for="zenith-date-to"><?php echo esc_html__( 'To', 'zenith-zoho-tools' ); ?></label>
					<input type="date" id="zenith-date-to" name="date_to" value="<?php echo esc_attr( $args['date_to'] ); ?>" />
					<?php submit_button( __( 'Filter', 'zenith-zoho-tools' ), 'secondary', '', false ); ?>
				</p>
			</form>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Reference', 'zenith-zoho-tools' ); ?></th>
						<th><?php echo esc_html__( 'Customer', 'zenith-zoho-tools' ); ?></th>
						<th><?php echo esc_html__( 'Company', 'zenith-zoho-tools' ); ?></th>
						<th><?php echo esc_html__( 'Tool', 'zenith-zoho-tools' ); ?></th>
						<th><?php echo esc_html__( 'Status', 'zenith-zoho-tools' ); ?></th>
						<th><?php echo esc_html__( 'Booking', 'zenith-zoho-tools' ); ?></th>
						<th><?php echo esc_html__( 'Appointment', 'zenith-zoho-tools' ); ?></th>
						<th><?php echo esc_html__( 'Created', 'zenith-zoho-tools' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $result['items'] ) ) : ?>
						<tr><td colspan="8"><?php echo esc_html__( 'No consultations match these filters.', 'zenith-zoho-tools' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $result['items'] as $item ) : ?>
							<?php $summary = Zenith_Consultation_REST::admin_summary( $item ); ?>
							<tr>
								<td><a href="<?php echo esc_url( self::detail_url( $summary['reference'] ) ); ?>"><code><?php echo esc_html( $summary['reference'] ); ?></code></a></td>
								<td><?php echo esc_html( $summary['customer'] ); ?></td>
								<td><?php echo esc_html( $summary['company'] ); ?></td>
								<td><?php echo esc_html( $summary['tool'] ); ?></td>
								<td><?php echo esc_html( strtoupper( str_replace( '_', ' ', $summary['status'] ) ) ); ?></td>
								<td><?php echo esc_html( strtoupper( str_replace( '_', ' ', (string) $summary['booking_status'] ) ) ); ?></td>
								<td><?php echo esc_html( (string) $summary['appointment'] ); ?></td>
								<td><?php echo esc_html( $summary['created_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $result['total'] / 20 );
			if ( $pages > 1 ) {
				echo '<p>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'zenith-zoho-tools' ), $page, $pages ) ) . '</p>';
			}
			self::render_review_queue( $repo->correlation_failures( 20 ) );
			?>
		</div>
		<?php
	}

	/**
	 * Consultation detail.
	 */
	public static function render_detail() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$reference = isset( $_GET['reference'] ) ? Zenith_Consultation_Reference::sanitize( wp_unslash( $_GET['reference'] ) ) : '';
		$manager   = '' !== $reference ? Zenith_Consultation_Manager::load( $reference ) : null;
		if ( ! $manager ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Consultation not found', 'zenith-zoho-tools' ) . '</h1></div>';
			return;
		}
		$detail = Zenith_Consultation_REST::admin_detail( $manager->record() );
		$when   = Zenith_Consultation_Brief::appointment( $detail );
		?>
		<div class="wrap">
			<h1><code><?php echo esc_html( $detail['reference'] ); ?></code> <?php echo esc_html( strtoupper( str_replace( '_', ' ', $detail['status'] ) ) ); ?></h1>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=zenith-consultations' ) ); ?>"><?php echo esc_html__( 'All consultations', 'zenith-zoho-tools' ); ?></a></p>
			<h2><?php echo esc_html__( 'Customer', 'zenith-zoho-tools' ); ?></h2>
			<p>
				<?php echo esc_html( (string) $detail['customer_name'] ); ?><br />
				<?php echo esc_html( (string) $detail['customer_company'] ); ?><br />
				<?php echo esc_html( (string) $detail['customer_email'] ); ?><br />
				<?php echo esc_html( (string) $detail['customer_phone'] ); ?>
			</p>
			<h2><?php echo esc_html__( 'Appointment', 'zenith-zoho-tools' ); ?></h2>
			<ul>
				<li><?php echo esc_html__( 'Booking status', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( (string) $detail['booking_status'] ); ?></li>
				<li><?php echo esc_html__( 'Booking ID', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( (string) $detail['booking_id'] ); ?></li>
				<li><?php echo esc_html__( 'Booking reference', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( (string) $detail['booking_reference'] ); ?></li>
				<li><?php echo esc_html__( 'Date', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( $when['date'] ); ?></li>
				<li><?php echo esc_html__( 'Time', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( $when['time'] ); ?></li>
				<li><?php echo esc_html__( 'Timezone', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( (string) $detail['booking_timezone'] ); ?></li>
			</ul>
			<?php foreach ( $detail['sessions'] as $session ) : ?>
				<?php $result = isset( $session['result'] ) && is_array( $session['result'] ) ? $session['result'] : array(); ?>
				<h2><?php echo esc_html( $session['label'] ); ?></h2>
				<?php if ( ! empty( $result['objective'] ) ) : ?>
					<h3><?php echo esc_html__( 'Original objective', 'zenith-zoho-tools' ); ?></h3>
					<p><?php echo esc_html( $result['objective'] ); ?></p>
				<?php endif; ?>
				<?php self::render_lines( __( 'Findings', 'zenith-zoho-tools' ), isset( $result['findings'] ) ? $result['findings'] : array() ); ?>
				<?php self::render_lines( __( 'Recommendations', 'zenith-zoho-tools' ), isset( $result['recommendations'] ) ? $result['recommendations'] : array() ); ?>
				<?php self::render_lines( __( 'Open questions', 'zenith-zoho-tools' ), isset( $result['open_questions'] ) ? $result['open_questions'] : array() ); ?>
				<?php self::render_lines( __( 'Systems', 'zenith-zoho-tools' ), isset( $result['systems'] ) ? $result['systems'] : array() ); ?>
				<?php self::render_lines( __( 'Requirements', 'zenith-zoho-tools' ), isset( $result['requirements'] ) ? $result['requirements'] : array() ); ?>
			<?php endforeach; ?>
			<h2><?php echo esc_html__( 'Questions and answers', 'zenith-zoho-tools' ); ?></h2>
			<?php if ( empty( $detail['interactions'] ) ) : ?>
				<p><?php echo esc_html__( 'No answers were stored.', 'zenith-zoho-tools' ); ?></p>
			<?php else : ?>
				<?php foreach ( $detail['interactions'] as $interaction ) : ?>
					<p><strong><?php echo esc_html( $interaction['question_text'] ); ?></strong><br /><?php echo esc_html( $interaction['answer'] ); ?></p>
				<?php endforeach; ?>
			<?php endif; ?>
			<h2><?php echo esc_html__( 'Internal integration status', 'zenith-zoho-tools' ); ?></h2>
			<ul>
				<li><?php echo esc_html__( 'Connect', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( self::channel_label( isset( $detail['connect_status'] ) ? $detail['connect_status'] : '', 'created' ) ); ?></li>
				<li><?php echo esc_html__( 'Cliq', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( self::channel_label( isset( $detail['cliq_status'] ) ? $detail['cliq_status'] : '', 'sent' ) ); ?></li>
				<li><?php echo esc_html__( 'Email', 'zenith-zoho-tools' ); ?>: <?php echo esc_html( self::channel_label( isset( $detail['email_status'] ) ? $detail['email_status'] : '', 'sent' ) ); ?></li>
			</ul>
			<?php if ( ! empty( $detail['connect_url'] ) ) : ?>
				<p><a href="<?php echo esc_url( $detail['connect_url'] ); ?>"><?php echo esc_html__( 'Open Connect post', 'zenith-zoho-tools' ); ?></a></p>
			<?php endif; ?>
			<p>
				<?php self::retry_button( $detail['reference'], 'connect', __( 'Retry Connect', 'zenith-zoho-tools' ) ); ?>
				<?php self::retry_button( $detail['reference'], 'cliq', __( 'Retry Cliq', 'zenith-zoho-tools' ) ); ?>
				<?php self::retry_button( $detail['reference'], 'email', __( 'Retry Email', 'zenith-zoho-tools' ) ); ?>
			</p>
			<h2><?php echo esc_html__( 'Events', 'zenith-zoho-tools' ); ?></h2>
			<ul>
				<?php foreach ( $detail['events'] as $event ) : ?>
					<li><code><?php echo esc_html( $event['event_type'] ); ?></code> <?php echo esc_html( $event['created_at'] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<h2><?php echo esc_html__( 'Consultant notes', 'zenith-zoho-tools' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="zenith_consultation_notes" />
				<input type="hidden" name="reference" value="<?php echo esc_attr( $detail['reference'] ); ?>" />
				<?php wp_nonce_field( 'zenith_consultation_notes' ); ?>
				<label class="screen-reader-text" for="zenith-consultant-notes"><?php echo esc_html__( 'Consultant notes', 'zenith-zoho-tools' ); ?></label>
				<textarea id="zenith-consultant-notes" name="notes" rows="6" class="large-text"><?php echo esc_textarea( (string) $detail['internal_notes'] ); ?></textarea>
				<?php submit_button( __( 'Save Notes', 'zenith-zoho-tools' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Integration settings.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Zenith_Consultation_Settings::all_settings();
		$key      = Zenith_Consultation_Settings::OPTION_KEY;
		$status   = get_option( 'zenith_consultation_connection_status', array() );
		$webhook  = rest_url( 'zenith/v1/booking/webhook' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Consultation Integrations', 'zenith-zoho-tools' ); ?></h1>
			<p><?php echo esc_html__( 'Connect, Cliq, booking correlation, and email. Tokens are stored on the server and are not shown again after saving.', 'zenith-zoho-tools' ); ?></p>
			<?php self::render_status_notice( $status ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'zenith_zoho_consultation' ); ?>
				<h2><?php echo esc_html__( 'Booking', 'zenith-zoho-tools' ); ?></h2>
				<p><?php echo esc_html__( 'Zoho Bookings can prefill a custom form field when its label is added to the booking-page URL. Create a single-line field with this exact label. Confirmed appointments should send that field back in customer_more_info.', 'zenith-zoho-tools' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Booking URL', 'zenith-zoho-tools' ); ?></th>
						<td><code><?php echo esc_html( function_exists( 'zenith_zoho_tools' ) ? zenith_zoho_tools()->get_booking_url() : '' ); ?></code></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-reference-field"><?php echo esc_html__( 'Reference field label', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="text" class="regular-text" id="zenith-reference-field" name="<?php echo esc_attr( $key ); ?>[booking_reference_field]" value="<?php echo esc_attr( $settings['booking_reference_field'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Webhook URL', 'zenith-zoho-tools' ); ?></th>
						<td>
							<code><?php echo esc_html( $webhook ); ?></code>
							<p class="description"><?php echo esc_html__( 'Send the saved token in the X-Zenith-Booking-Token header. The token itself is not shown here.', 'zenith-zoho-tools' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-webhook-secret"><?php echo esc_html__( 'Webhook token', 'zenith-zoho-tools' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="zenith-webhook-secret" name="<?php echo esc_attr( $key ); ?>[webhook_secret]" value="" autocomplete="new-password" />
							<?php echo self::saved_label( 'webhook_secret' ); ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[clear_webhook_secret]" value="1" /> <?php echo esc_html__( 'Remove saved token', 'zenith-zoho-tools' ); ?></label>
						</td>
					</tr>
				</table>
				<h2><?php echo esc_html__( 'Zoho Connect', 'zenith-zoho-tools' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Enabled', 'zenith-zoho-tools' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[connect_enabled]" value="1" <?php checked( ! empty( $settings['connect_enabled'] ) ); ?> /> <?php echo esc_html__( 'Post consultations to Zoho Connect', 'zenith-zoho-tools' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-connect-base"><?php echo esc_html__( 'API base URL', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="url" class="regular-text" id="zenith-connect-base" name="<?php echo esc_attr( $key ); ?>[connect_base_url]" value="<?php echo esc_attr( $settings['connect_base_url'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-connect-scope"><?php echo esc_html__( 'Network / scope ID', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="text" class="regular-text" id="zenith-connect-scope" name="<?php echo esc_attr( $key ); ?>[connect_scope_id]" value="<?php echo esc_attr( $settings['connect_scope_id'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-connect-partition"><?php echo esc_html__( 'Group / partition ID', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="text" class="regular-text" id="zenith-connect-partition" name="<?php echo esc_attr( $key ); ?>[connect_partition_id]" value="<?php echo esc_attr( $settings['connect_partition_id'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-connect-prefix"><?php echo esc_html__( 'Post URL prefix', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="url" class="regular-text" id="zenith-connect-prefix" name="<?php echo esc_attr( $key ); ?>[connect_post_url_prefix]" value="<?php echo esc_attr( $settings['connect_post_url_prefix'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-fallback-endpoint"><?php echo esc_html__( 'Fallback endpoint URL', 'zenith-zoho-tools' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="zenith-fallback-endpoint" name="<?php echo esc_attr( $key ); ?>[fallback_endpoint]" value="<?php echo esc_attr( $settings['fallback_endpoint'] ); ?>" />
							<p class="description"><?php echo esc_html__( 'When set, a fresh Connect access token is fetched from this URL on every request. The client ID, secret and tokens below are only used if this is empty or does not return a token.', 'zenith-zoho-tools' ); ?></p>
						</td>
					</tr>
					<?php self::secret_row( $key, 'connect_access_token', __( 'Access token', 'zenith-zoho-tools' ) ); ?>
					<?php self::secret_row( $key, 'connect_refresh_token', __( 'Refresh token', 'zenith-zoho-tools' ) ); ?>
					<?php self::secret_row( $key, 'connect_client_id', __( 'Client ID', 'zenith-zoho-tools' ) ); ?>
					<?php self::secret_row( $key, 'connect_client_secret', __( 'Client secret', 'zenith-zoho-tools' ) ); ?>
				</table>
				<h2><?php echo esc_html__( 'Zoho Cliq', 'zenith-zoho-tools' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Enabled', 'zenith-zoho-tools' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[cliq_enabled]" value="1" <?php checked( ! empty( $settings['cliq_enabled'] ) ); ?> /> <?php echo esc_html__( 'Send a short Cliq notification after booking', 'zenith-zoho-tools' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-cliq-channel"><?php echo esc_html__( 'Destination label', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="text" class="regular-text" id="zenith-cliq-channel" name="<?php echo esc_attr( $key ); ?>[cliq_channel]" value="<?php echo esc_attr( $settings['cliq_channel'] ); ?>" /></td>
					</tr>
					<?php self::secret_row( $key, 'cliq_webhook_url', __( 'Incoming webhook URL', 'zenith-zoho-tools' ) ); ?>
				</table>
				<h2><?php echo esc_html__( 'Email', 'zenith-zoho-tools' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Enabled', 'zenith-zoho-tools' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[email_enabled]" value="1" <?php checked( ! empty( $settings['email_enabled'] ) ); ?> /> <?php echo esc_html__( 'Send the consultation brief by email after booking', 'zenith-zoho-tools' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-email-recipient"><?php echo esc_html__( 'Notification recipient', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="email" class="regular-text" id="zenith-email-recipient" name="<?php echo esc_attr( $key ); ?>[email_recipient]" value="<?php echo esc_attr( $settings['email_recipient'] ); ?>" /></td>
					</tr>
				</table>
				<h2><?php echo esc_html__( 'Retention', 'zenith-zoho-tools' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="zenith-retention"><?php echo esc_html__( 'Consultation retention', 'zenith-zoho-tools' ); ?></label></th>
						<td>
							<select id="zenith-retention" name="<?php echo esc_attr( $key ); ?>[retention_months]">
								<option value="12" <?php selected( (int) $settings['retention_months'], 12 ); ?>><?php echo esc_html__( '12 months', 'zenith-zoho-tools' ); ?></option>
								<option value="24" <?php selected( (int) $settings['retention_months'], 24 ); ?>><?php echo esc_html__( '24 months', 'zenith-zoho-tools' ); ?></option>
								<option value="0" <?php selected( (int) $settings['retention_months'], 0 ); ?>><?php echo esc_html__( 'Never automatically delete', 'zenith-zoho-tools' ); ?></option>
							</select>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<h2><?php echo esc_html__( 'Connection testing', 'zenith-zoho-tools' ); ?></h2>
			<p><?php echo esc_html__( 'Tests do not create consultation records. The Cliq test sends one labeled message. The Connect test only checks authentication.', 'zenith-zoho-tools' ); ?></p>
			<?php self::test_button( 'connect', __( 'Test Zoho Connect', 'zenith-zoho-tools' ) ); ?>
			<?php self::test_button( 'cliq', __( 'Test Zoho Cliq', 'zenith-zoho-tools' ) ); ?>
			<?php self::test_button( 'webhook', __( 'Test Booking Webhook', 'zenith-zoho-tools' ) ); ?>
		</div>
		<?php
	}

	/**
	 * Save consultant notes.
	 */
	public static function handle_notes() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'zenith-zoho-tools' ) );
		}
		check_admin_referer( 'zenith_consultation_notes' );
		$reference = isset( $_POST['reference'] ) ? Zenith_Consultation_Reference::sanitize( wp_unslash( $_POST['reference'] ) ) : '';
		$manager   = '' !== $reference ? Zenith_Consultation_Manager::load( $reference ) : null;
		if ( $manager ) {
			$notes = isset( $_POST['notes'] ) ? wp_unslash( $_POST['notes'] ) : '';
			$manager->save_notes( $notes );
		}
		wp_safe_redirect( self::detail_url( $reference ) );
		exit;
	}

	/**
	 * Retry one notification channel.
	 */
	public static function handle_retry() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'zenith-zoho-tools' ) );
		}
		check_admin_referer( 'zenith_consultation_retry' );
		$reference = isset( $_POST['reference'] ) ? Zenith_Consultation_Reference::sanitize( wp_unslash( $_POST['reference'] ) ) : '';
		$channel   = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
		$manager   = '' !== $reference ? Zenith_Consultation_Manager::load( $reference ) : null;
		if ( $manager && in_array( $channel, array( 'connect', 'cliq', 'email' ), true ) ) {
			$notifier = new Zenith_Consultation_Notifier();
			$record   = $manager->record();
			if ( 'connect' === $channel ) {
				$notifier->send_connect( $record, true );
			} elseif ( 'cliq' === $channel ) {
				$notifier->send_cliq( $record, true );
			} else {
				$notifier->send_email( $record, true );
			}
		}
		wp_safe_redirect( self::detail_url( $reference ) );
		exit;
	}

	/**
	 * Run a connection test without creating a consultation.
	 */
	public static function handle_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'zenith-zoho-tools' ) );
		}
		check_admin_referer( 'zenith_consultation_test' );
		$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		$result = array(
			'ok'      => false,
			'http'    => 0,
			'message' => __( 'Failed', 'zenith-zoho-tools' ),
		);
		if ( 'connect' === $target ) {
			$test   = ( new Zenith_Zoho_Connect() )->test();
			$result = self::diagnostic( $test );
		} elseif ( 'cliq' === $target ) {
			$test   = ( new Zenith_Zoho_Cliq() )->test();
			$result = self::diagnostic( $test );
		} elseif ( 'webhook' === $target ) {
			$test   = ( new Zenith_Booking_Webhook() )->test_configuration();
			$result = array(
				'ok'      => ! empty( $test['ok'] ),
				'http'    => isset( $test['http'] ) ? (int) $test['http'] : 0,
				'message' => isset( $test['message'] ) ? $test['message'] : '',
			);
		}
		$stored = get_option( 'zenith_consultation_connection_status', array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		if ( in_array( $target, array( 'connect', 'cliq' ), true ) && '' !== Zenith_Consultation_Http::$last_summary ) {
			$result['message'] .= ' | ' . Zenith_Consultation_Http::$last_summary;
		}
		$stored[ $target ] = array(
			'status'  => $result['ok'] ? 'connected' : 'failed',
			'http'    => $result['http'],
			'message' => Zenith_Consultation_Sanitizer::plain( $result['message'], 900 ),
			'at'      => Zenith_Consultation_Time::now(),
		);
		update_option( 'zenith_consultation_connection_status', $stored, false );
		wp_safe_redirect( admin_url( 'admin.php?page=zenith-consultation-settings' ) );
		exit;
	}

	/**
	 * @param string $reference Reference.
	 * @return string
	 */
	private static function detail_url( $reference ) {
		return add_query_arg(
			array(
				'page'      => 'zenith-consultation',
				'reference' => $reference,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * @param array $failures Failure events.
	 */
	private static function render_review_queue( array $failures ) {
		echo '<h2>' . esc_html__( 'Bookings needing review', 'zenith-zoho-tools' ) . '</h2>';
		if ( empty( $failures ) ) {
			echo '<p>' . esc_html__( 'No unmatched bookings.', 'zenith-zoho-tools' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Booking', 'zenith-zoho-tools' ) . '</th><th>' . esc_html__( 'Customer', 'zenith-zoho-tools' ) . '</th><th>' . esc_html__( 'Reason', 'zenith-zoho-tools' ) . '</th><th>' . esc_html__( 'When', 'zenith-zoho-tools' ) . '</th></tr></thead><tbody>';
		foreach ( $failures as $failure ) {
			$data = isset( $failure['event_data'] ) && is_array( $failure['event_data'] ) ? $failure['event_data'] : array();
			echo '<tr><td>' . esc_html( isset( $data['booking_id'] ) ? $data['booking_id'] : '' ) . '</td>';
			echo '<td>' . esc_html( trim( ( isset( $data['customer_name'] ) ? $data['customer_name'] : '' ) . ' ' . ( isset( $data['customer_email'] ) ? $data['customer_email'] : '' ) ) ) . '</td>';
			echo '<td>' . esc_html( isset( $data['reason'] ) ? $data['reason'] : '' ) . '</td>';
			echo '<td>' . esc_html( $failure['created_at'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * @param string $title Title.
	 * @param array  $lines Lines.
	 */
	private static function render_lines( $title, $lines ) {
		if ( empty( $lines ) || ! is_array( $lines ) ) {
			return;
		}
		echo '<h3>' . esc_html( $title ) . '</h3><ul>';
		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( (string) $line ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * @param string $status Stored status.
	 * @param string $ok_value Success value.
	 * @return string
	 */
	private static function channel_label( $status, $ok_value ) {
		if ( $ok_value === $status ) {
			return 'created' === $ok_value ? __( 'Created', 'zenith-zoho-tools' ) : __( 'Sent', 'zenith-zoho-tools' );
		}
		if ( 'failed' === $status ) {
			return __( 'Failed', 'zenith-zoho-tools' );
		}
		return __( 'Pending', 'zenith-zoho-tools' );
	}

	/**
	 * @param string $reference Reference.
	 * @param string $channel Channel.
	 * @param string $label Label.
	 */
	private static function retry_button( $reference, $channel, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px;">';
		echo '<input type="hidden" name="action" value="zenith_consultation_retry" />';
		echo '<input type="hidden" name="reference" value="' . esc_attr( $reference ) . '" />';
		echo '<input type="hidden" name="channel" value="' . esc_attr( $channel ) . '" />';
		wp_nonce_field( 'zenith_consultation_retry' );
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * @param string $target Target.
	 * @param string $label Label.
	 */
	private static function test_button( $target, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px;">';
		echo '<input type="hidden" name="action" value="zenith_consultation_test" />';
		echo '<input type="hidden" name="target" value="' . esc_attr( $target ) . '" />';
		wp_nonce_field( 'zenith_consultation_test' );
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * @param string $field Secret field.
	 * @return string
	 */
	private static function saved_label( $field ) {
		if ( ! Zenith_Consultation_Settings::secret_saved( $field ) ) {
			return '';
		}
		return '<p class="description">' . esc_html__( 'A value is saved. Leave this blank to keep it.', 'zenith-zoho-tools' ) . '</p>';
	}

	/**
	 * @param string $key Option key.
	 * @param string $field Field.
	 * @param string $label Label.
	 */
	private static function secret_row( $key, $field, $label ) {
		echo '<tr><th scope="row"><label for="zenith-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="password" class="regular-text" id="zenith-' . esc_attr( $field ) . '" name="' . esc_attr( $key . '[' . $field . ']' ) . '" value="" autocomplete="new-password" />';
		echo self::saved_label( $field );
		echo '<label><input type="checkbox" name="' . esc_attr( $key . '[clear_' . $field . ']' ) . '" value="1" /> ' . esc_html__( 'Remove saved value', 'zenith-zoho-tools' ) . '</label>';
		echo '</td></tr>';
	}

	/**
	 * @param array $status Status map.
	 */
	private static function render_status_notice( $status ) {
		if ( ! is_array( $status ) || empty( $status ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>';
		foreach ( array( 'connect', 'cliq', 'webhook' ) as $target ) {
			if ( empty( $status[ $target ] ) || ! is_array( $status[ $target ] ) ) {
				continue;
			}
			$item = $status[ $target ];
			echo esc_html( ucfirst( $target ) . ': ' . ( isset( $item['status'] ) ? $item['status'] : '' ) );
			if ( ! empty( $item['http'] ) ) {
				echo esc_html( ' HTTP ' . (int) $item['http'] );
			}
			if ( ! empty( $item['message'] ) ) {
				echo esc_html( ' — ' . $item['message'] );
			}
			echo '<br />';
		}
		echo '</p></div>';
	}

	/**
	 * @param array $test Test result.
	 * @return array
	 */
	private static function diagnostic( array $test ) {
		$ok     = ! empty( $test['ok'] );
		$code   = isset( $test['code'] ) ? (string) $test['code'] : '';
		$detail = isset( $test['detail'] ) ? (string) $test['detail'] : '';
		if ( $ok ) {
			$message = __( 'Connected', 'zenith-zoho-tools' );
		} elseif ( '' !== $code ) {
			$message = sprintf(
				/* translators: %s: internal error code, e.g. not_configured, http_401, destination_rejected */
				__( 'Failed (%s)', 'zenith-zoho-tools' ),
				$code
			);
			if ( '' !== $detail ) {
				$message .= ': ' . $detail;
			}
		} else {
			$message = __( 'Failed', 'zenith-zoho-tools' );
		}
		return array(
			'ok'      => $ok,
			'http'    => isset( $test['http'] ) ? (int) $test['http'] : 0,
			'message' => $message,
		);
	}
}
