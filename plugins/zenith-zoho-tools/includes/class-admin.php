<?php
/**
 * Admin settings — Settings → Zenith Zoho Tools
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Tools_Admin {

	/**
	 * @var Zenith_Zoho_Tools
	 */
	private static $plugin;

	/**
	 * @param Zenith_Zoho_Tools $plugin Plugin.
	 */
	public static function init( Zenith_Zoho_Tools $plugin ) {
		self::$plugin = $plugin;
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/**
	 * Settings page.
	 */
	public static function register_menu() {
		add_options_page(
			__( 'Zenith Zoho Tools', 'zenith-zoho-tools' ),
			__( 'Zenith Zoho Tools', 'zenith-zoho-tools' ),
			'manage_options',
			'zenith-zoho-tools',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register setting.
	 */
	public static function register_settings() {
		register_setting(
			'zenith_zoho_tools',
			Zenith_Zoho_Tools::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => Zenith_Zoho_Tools::default_settings(),
			)
		);
	}

	/**
	 * @param array $input Raw.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$defaults = Zenith_Zoho_Tools::default_settings();
		$output   = $defaults;

		if ( ! is_array( $input ) ) {
			return $output;
		}

		if ( ! empty( $input['booking_url'] ) ) {
			$output['booking_url'] = esc_url_raw( $input['booking_url'] );
		}
		if ( ! empty( $input['consultancy_plans_url'] ) ) {
			$output['consultancy_plans_url'] = esc_url_raw( $input['consultancy_plans_url'] );
		}

		foreach ( array( 'calculator', 'health_check', 'automation_finder', 'integration_finder', 'agent_mcp_planner' ) as $tool ) {
			$output['tools'][ $tool ]['enabled'] = ! empty( $input['tools'][ $tool ]['enabled'] ) ? 1 : 0;
			if ( ! empty( $input['tools'][ $tool ]['analytics_prefix'] ) ) {
				$output['tools'][ $tool ]['analytics_prefix'] = sanitize_key( $input['tools'][ $tool ]['analytics_prefix'] );
			}
		}

		$assumption_bounds = array(
			'working_days_per_month'       => array( 1, 31 ),
			'weekly_occurrences_per_month' => array( 1, 6 ),
			'several_times_a_day_count'    => array( 2, 12 ),
			'several_times_a_week_count'   => array( 2, 7 ),
			'occasionally_per_month'       => array( 0.25, 2 ),
			'monthly_occurrences'          => array( 1, 1 ),
			'people_50_plus_max'           => array( 50, 200 ),
			'more_than_hour_max_minutes'   => array( 60, 180 ),
		);
		foreach ( $assumption_bounds as $name => $bounds ) {
			$raw = isset( $input['tools']['automation_finder']['assumptions'][ $name ] ) ? $input['tools']['automation_finder']['assumptions'][ $name ] : null;
			if ( ! is_numeric( $raw ) ) {
				continue;
			}
			$value = (float) $raw;
			$output['tools']['automation_finder']['assumptions'][ $name ] = min( $bounds[1], max( $bounds[0], $value ) );
		}

		if ( isset( $input['tools']['automation_finder']['thresholds']['moderate'] ) ) {
			$output['tools']['automation_finder']['thresholds']['moderate'] = min( 90, max( 1, absint( $input['tools']['automation_finder']['thresholds']['moderate'] ) ) );
		}
		if ( isset( $input['tools']['automation_finder']['thresholds']['high'] ) ) {
			$output['tools']['automation_finder']['thresholds']['high'] = min( 100, max( 1, absint( $input['tools']['automation_finder']['thresholds']['high'] ) ) );
		}

		foreach ( array( 'starter', 'basic', 'standard', 'premium' ) as $key ) {
			if ( empty( $input['plans'][ $key ] ) || ! is_array( $input['plans'][ $key ] ) ) {
				continue;
			}
			$plan = $input['plans'][ $key ];
			$output['plans'][ $key ]['name']  = isset( $plan['name'] ) ? sanitize_text_field( $plan['name'] ) : $defaults['plans'][ $key ]['name'];
			$output['plans'][ $key ]['price'] = isset( $plan['price'] ) ? absint( $plan['price'] ) : $defaults['plans'][ $key ]['price'];
			$output['plans'][ $key ]['hours'] = isset( $plan['hours'] ) ? absint( $plan['hours'] ) : $defaults['plans'][ $key ]['hours'];
		}

		if ( ! empty( $input['plans']['enterprise']['name'] ) ) {
			$output['plans']['enterprise']['name'] = sanitize_text_field( $input['plans']['enterprise']['name'] );
		}
		$output['plans']['enterprise']['price'] = null;
		$output['plans']['enterprise']['hours'] = null;

		return $output;
	}

	/**
	 * Render page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::$plugin->get_settings();
		$plans    = $settings['plans'];
		$key      = Zenith_Zoho_Tools::OPTION_KEY;
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Zenith Zoho Tools', 'zenith-zoho-tools' ); ?></h1>
			<p><?php echo esc_html__( 'Shared settings for the Consultation Calculator, Zoho Health Check, Automation Opportunity Finder, Zoho Integration Finder, and Zoho Agent MCP Setup Planner.', 'zenith-zoho-tools' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'zenith_zoho_tools' ); ?>

				<h2><?php echo esc_html__( 'Shared', 'zenith-zoho-tools' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="zenith-booking-url"><?php echo esc_html__( 'Booking URL', 'zenith-zoho-tools' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="zenith-booking-url" name="<?php echo esc_attr( $key ); ?>[booking_url]" value="<?php echo esc_attr( $settings['booking_url'] ); ?>" />
							<p class="description"><?php echo esc_html__( 'Existing Zoho Bookings consultation link.', 'zenith-zoho-tools' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-plans-url"><?php echo esc_html__( 'Consultancy plans URL', 'zenith-zoho-tools' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="zenith-plans-url" name="<?php echo esc_attr( $key ); ?>[consultancy_plans_url]" value="<?php echo esc_attr( $settings['consultancy_plans_url'] ); ?>" />
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Tools', 'zenith-zoho-tools' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Consultation Calculator', 'zenith-zoho-tools' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[tools][calculator][enabled]" value="1" <?php checked( ! empty( $settings['tools']['calculator']['enabled'] ) ); ?> />
								<?php echo esc_html__( 'Enable [zenith_zoho_calculator]', 'zenith-zoho-tools' ); ?>
							</label>
							<p>
								<label for="zenith-calc-prefix"><?php echo esc_html__( 'Analytics prefix', 'zenith-zoho-tools' ); ?></label>
								<input type="text" id="zenith-calc-prefix" name="<?php echo esc_attr( $key ); ?>[tools][calculator][analytics_prefix]" value="<?php echo esc_attr( $settings['tools']['calculator']['analytics_prefix'] ); ?>" />
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Zoho Health Check', 'zenith-zoho-tools' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[tools][health_check][enabled]" value="1" <?php checked( ! empty( $settings['tools']['health_check']['enabled'] ) ); ?> />
								<?php echo esc_html__( 'Enable [zenith_zoho_health_check]', 'zenith-zoho-tools' ); ?>
							</label>
							<p>
								<label for="zenith-hc-prefix"><?php echo esc_html__( 'Analytics prefix', 'zenith-zoho-tools' ); ?></label>
								<input type="text" id="zenith-hc-prefix" name="<?php echo esc_attr( $key ); ?>[tools][health_check][analytics_prefix]" value="<?php echo esc_attr( $settings['tools']['health_check']['analytics_prefix'] ); ?>" />
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Zoho Integration Finder', 'zenith-zoho-tools' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[tools][integration_finder][enabled]" value="1" <?php checked( ! empty( $settings['tools']['integration_finder']['enabled'] ) ); ?> />
								<?php echo esc_html__( 'Enable [zenith_zoho_integration_finder]', 'zenith-zoho-tools' ); ?>
							</label>
							<p>
								<label for="zenith-if-prefix"><?php echo esc_html__( 'Analytics prefix', 'zenith-zoho-tools' ); ?></label>
								<input type="text" id="zenith-if-prefix" name="<?php echo esc_attr( $key ); ?>[tools][integration_finder][analytics_prefix]" value="<?php echo esc_attr( $settings['tools']['integration_finder']['analytics_prefix'] ); ?>" />
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Zoho Agent MCP Setup Planner', 'zenith-zoho-tools' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[tools][agent_mcp_planner][enabled]" value="1" <?php checked( ! empty( $settings['tools']['agent_mcp_planner']['enabled'] ) ); ?> />
								<?php echo esc_html__( 'Enable [zenith_zoho_agent_mcp_planner]', 'zenith-zoho-tools' ); ?>
							</label>
							<p>
								<label for="zenith-mcp-prefix"><?php echo esc_html__( 'Analytics prefix', 'zenith-zoho-tools' ); ?></label>
								<input type="text" id="zenith-mcp-prefix" name="<?php echo esc_attr( $key ); ?>[tools][agent_mcp_planner][analytics_prefix]" value="<?php echo esc_attr( $settings['tools']['agent_mcp_planner']['analytics_prefix'] ); ?>" />
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Automation Opportunity Finder', 'zenith-zoho-tools' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[tools][automation_finder][enabled]" value="1" <?php checked( ! empty( $settings['tools']['automation_finder']['enabled'] ) ); ?> />
								<?php echo esc_html__( 'Enable [zenith_zoho_automation_finder]', 'zenith-zoho-tools' ); ?>
							</label>
							<p>
								<label for="zenith-af-prefix"><?php echo esc_html__( 'Analytics prefix', 'zenith-zoho-tools' ); ?></label>
								<input type="text" id="zenith-af-prefix" name="<?php echo esc_attr( $key ); ?>[tools][automation_finder][analytics_prefix]" value="<?php echo esc_attr( $settings['tools']['automation_finder']['analytics_prefix'] ); ?>" />
							</p>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Automation Finder workload assumptions', 'zenith-zoho-tools' ); ?></h2>
				<p class="description"><?php echo esc_html__( 'Used only for the indicative monthly workload range. These are not promised time savings.', 'zenith-zoho-tools' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					$assumption_fields = array(
						'working_days_per_month'       => __( 'Working days per month (daily)', 'zenith-zoho-tools' ),
						'weekly_occurrences_per_month' => __( 'Weekly occurrences per month', 'zenith-zoho-tools' ),
						'several_times_a_day_count'    => __( 'Default times per day', 'zenith-zoho-tools' ),
						'several_times_a_week_count'   => __( 'Default times per week', 'zenith-zoho-tools' ),
						'occasionally_per_month'       => __( 'Occasional occurrences per month', 'zenith-zoho-tools' ),
						'monthly_occurrences'          => __( 'Monthly occurrences', 'zenith-zoho-tools' ),
						'people_50_plus_max'           => __( 'Upper people count for 50+', 'zenith-zoho-tools' ),
						'more_than_hour_max_minutes'   => __( 'Upper minutes for “more than 1 hour”', 'zenith-zoho-tools' ),
					);
					$assumptions = $settings['tools']['automation_finder']['assumptions'];
					foreach ( $assumption_fields as $field => $label ) :
						?>
						<tr>
							<th scope="row"><label for="zenith-af-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td>
								<input type="number" step="0.01" id="zenith-af-<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $key ); ?>[tools][automation_finder][assumptions][<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $assumptions[ $field ] ); ?>" />
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="zenith-af-moderate"><?php echo esc_html__( 'Moderate opportunity from score', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="number" min="1" max="100" id="zenith-af-moderate" name="<?php echo esc_attr( $key ); ?>[tools][automation_finder][thresholds][moderate]" value="<?php echo esc_attr( $settings['tools']['automation_finder']['thresholds']['moderate'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="zenith-af-high"><?php echo esc_html__( 'High opportunity from score', 'zenith-zoho-tools' ); ?></label></th>
						<td><input type="number" min="1" max="100" id="zenith-af-high" name="<?php echo esc_attr( $key ); ?>[tools][automation_finder][thresholds][high]" value="<?php echo esc_attr( $settings['tools']['automation_finder']['thresholds']['high'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Plan prices & hours', 'zenith-zoho-tools' ); ?></h2>
				<p class="description"><?php echo esc_html__( 'Used by the Consultation Calculator. Must match the public plans page.', 'zenith-zoho-tools' ); ?></p>
				<table class="widefat striped" style="max-width:720px;">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Plan', 'zenith-zoho-tools' ); ?></th>
							<th><?php echo esc_html__( 'Name', 'zenith-zoho-tools' ); ?></th>
							<th><?php echo esc_html__( 'Monthly price', 'zenith-zoho-tools' ); ?></th>
							<th><?php echo esc_html__( 'Hours', 'zenith-zoho-tools' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array( 'starter', 'basic', 'standard', 'premium' ) as $plan_key ) : ?>
							<tr>
								<td><code><?php echo esc_html( $plan_key ); ?></code></td>
								<td><input type="text" name="<?php echo esc_attr( $key ); ?>[plans][<?php echo esc_attr( $plan_key ); ?>][name]" value="<?php echo esc_attr( $plans[ $plan_key ]['name'] ); ?>" /></td>
								<td><input type="number" min="0" name="<?php echo esc_attr( $key ); ?>[plans][<?php echo esc_attr( $plan_key ); ?>][price]" value="<?php echo esc_attr( $plans[ $plan_key ]['price'] ); ?>" /></td>
								<td><input type="number" min="0" name="<?php echo esc_attr( $key ); ?>[plans][<?php echo esc_attr( $plan_key ); ?>][hours]" value="<?php echo esc_attr( $plans[ $plan_key ]['hours'] ); ?>" /></td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<td><code>enterprise</code></td>
							<td><input type="text" name="<?php echo esc_attr( $key ); ?>[plans][enterprise][name]" value="<?php echo esc_attr( $plans['enterprise']['name'] ); ?>" /></td>
							<td colspan="2"><em><?php echo esc_html__( 'Custom pricing / hours', 'zenith-zoho-tools' ); ?></em></td>
						</tr>
					</tbody>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
