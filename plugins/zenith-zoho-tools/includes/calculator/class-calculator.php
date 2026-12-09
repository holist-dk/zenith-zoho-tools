<?php
/**
 * Consultation Calculator tool — shortcode, assets, estimate orchestration.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Calculator {

	/**
	 * Shared plugin.
	 *
	 * @var Zenith_Zoho_Tools
	 */
	private $plugin;

	/**
	 * Shortcode tag.
	 *
	 * @var string
	 */
	const SHORTCODE = 'zenith_zoho_calculator';

	/**
	 * @param Zenith_Zoho_Tools $plugin Plugin.
	 */
	public function __construct( Zenith_Zoho_Tools $plugin ) {
		$this->plugin = $plugin;
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register shortcode.
	 */
	public function register_shortcode() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
	}

	/**
	 * Register and conditionally enqueue assets.
	 */
	public function register_assets() {
		wp_register_style(
			'zenith-zoho-calculator',
			ZENITH_ZOHO_TOOLS_URL . 'assets/css/calculator.css',
			array( 'zenith-zoho-tools-shared' ),
			ZENITH_ZOHO_TOOLS_VERSION
		);

		wp_register_script(
			'zenith-zoho-calculator',
			ZENITH_ZOHO_TOOLS_URL . 'assets/js/calculator.js',
			array( 'zenith-consultation' ),
			ZENITH_ZOHO_TOOLS_VERSION,
			true
		);

		if ( $this->plugin->current_request_has_shortcode( self::SHORTCODE ) ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Enqueue calculator assets + localize config.
	 */
	public function enqueue_assets() {
		if ( ! $this->plugin->is_tool_enabled( 'calculator' ) ) {
			return;
		}

		$this->plugin->mark_shortcode_present( self::SHORTCODE );

		wp_enqueue_style( 'zenith-zoho-tools-shared' );
		wp_enqueue_style( 'zenith-zoho-calculator' );
		wp_enqueue_script( 'zenith-zoho-calculator' );

		wp_localize_script(
			'zenith-zoho-calculator',
			'zenithZohoCalculator',
			array(
				'restUrl'         => esc_url_raw( rest_url( 'zenith/v1/zoho-estimate' ) ),
				'restNonce'       => wp_create_nonce( 'wp_rest' ),
				'bookingUrl'      => esc_url_raw( $this->plugin->get_booking_url() ),
				'plans'           => $this->get_plans_for_js(),
				'analyticsPrefix' => $this->plugin->get_analytics_prefix( 'calculator' ),
				'i18n'            => array(
					'continue'          => __( 'Continue →', 'zenith-zoho-tools' ),
					'book'              => __( 'Book a Consultation →', 'zenith-zoho-tools' ),
					'startAgain'        => __( 'Start again', 'zenith-zoho-tools' ),
					'requirementsError' => __( 'Please briefly describe what you want to accomplish.', 'zenith-zoho-tools' ),
					'questionError'     => __( 'Please select an option to continue.', 'zenith-zoho-tools' ),
					'customPricing'     => __( 'Custom pricing', 'zenith-zoho-tools' ),
					'hoursApprox'       => __( 'Approximately %s hours/month', 'zenith-zoho-tools' ),
					'hoursCustom'       => __( 'Custom hours (50+/month)', 'zenith-zoho-tools' ),
					'fallbackMessage'   => __( 'We couldn\'t complete the estimate right now. You can still book a consultation and discuss your requirements with our team.', 'zenith-zoho-tools' ),
					'stepOf'            => __( 'Step %1$s of %2$s', 'zenith-zoho-tools' ),
					'perMonth'          => __( '/ month', 'zenith-zoho-tools' ),
				),
			)
		);
	}

	/**
	 * @return array
	 */
	private function get_plans_for_js() {
		$out = array();
		foreach ( $this->plugin->get_plans() as $key => $plan ) {
			$out[ $key ] = array(
				'name'  => isset( $plan['name'] ) ? (string) $plan['name'] : ucfirst( $key ),
				'price' => array_key_exists( 'price', $plan ) ? $plan['price'] : null,
				'hours' => array_key_exists( 'hours', $plan ) ? $plan['hours'] : null,
			);
		}
		return $out;
	}

	/**
	 * Shortcode callback.
	 *
	 * @return string
	 */
	public function render_shortcode() {
		if ( ! $this->plugin->is_tool_enabled( 'calculator' ) ) {
			return '';
		}

		$this->enqueue_assets();
		$booking = $this->plugin->get_booking_url();

		ob_start();
		?>
		<section class="zenith-zoho-calculator zenith-zoho-tool" id="zenith-zoho-calculator" aria-labelledby="zenith-zoho-calculator-heading" data-state="requirements">
			<div class="zenith-zoho-calculator__shell zenith-zoho-tool__shell">
				<div class="zenith-zoho-calculator__panel" data-panel="requirements">
					<p class="zenith-zoho-calculator__eyebrow"><?php echo esc_html__( 'Zoho Consultancy', 'zenith-zoho-tools' ); ?></p>
					<h2 class="zenith-zoho-calculator__heading" id="zenith-zoho-calculator-heading">
						<?php echo esc_html__( 'Find the right Zoho consulting plan', 'zenith-zoho-tools' ); ?>
					</h2>
					<p class="zenith-zoho-calculator__intro">
						<?php echo esc_html__( 'Tell us what you\'re trying to accomplish. We\'ll ask a few relevant questions and estimate the level of support you need.', 'zenith-zoho-tools' ); ?>
					</p>

					<form class="zenith-zoho-calculator__form" novalidate>
						<div class="zenith-zoho-calculator__field">
							<label class="zenith-zoho-calculator__label" for="zenith-zoho-requirements">
								<?php echo esc_html__( 'What are you trying to accomplish with Zoho?', 'zenith-zoho-tools' ); ?>
							</label>
							<textarea
								id="zenith-zoho-requirements"
								name="requirements"
								class="zenith-zoho-calculator__textarea"
								rows="5"
								required
								placeholder="<?php echo esc_attr__( 'We want to automate our sales process, customize Zoho CRM, connect our website and improve reporting.', 'zenith-zoho-tools' ); ?>"
							></textarea>
							<p class="zenith-zoho-calculator__error" data-error-for="requirements" hidden></p>
						</div>
						<div class="zenith-zoho-calculator__actions">
							<button type="submit" class="zenith-zoho-calculator__btn zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="continue-requirements">
								<?php echo esc_html__( 'Continue →', 'zenith-zoho-tools' ); ?>
							</button>
						</div>
					</form>
				</div>

				<div class="zenith-zoho-calculator__panel" data-panel="questions" hidden>
					<p class="zenith-zoho-calculator__step" data-step-label></p>
					<div class="zenith-zoho-calculator__questions" data-questions></div>
					<p class="zenith-zoho-calculator__error" data-error-for="questions" hidden></p>
					<div class="zenith-zoho-calculator__actions">
						<button type="button" class="zenith-zoho-calculator__btn zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="continue-questions">
							<?php echo esc_html__( 'Continue →', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>

				<div class="zenith-zoho-calculator__panel" data-panel="result" hidden>
					<p class="zenith-zoho-calculator__eyebrow"><?php echo esc_html__( 'Your Estimate', 'zenith-zoho-tools' ); ?></p>
					<p class="zenith-zoho-calculator__result-label"><?php echo esc_html__( 'Your estimated consulting requirement', 'zenith-zoho-tools' ); ?></p>
					<h2 class="zenith-zoho-calculator__plan-name" data-result-plan></h2>
					<p class="zenith-zoho-calculator__plan-price" data-result-price></p>
					<p class="zenith-zoho-calculator__plan-hours" data-result-hours></p>
					<div class="zenith-zoho-calculator__based-on">
						<h3 class="zenith-zoho-calculator__based-on-title"><?php echo esc_html__( 'Based on your requirements', 'zenith-zoho-tools' ); ?></h3>
						<ul class="zenith-zoho-calculator__signals" data-result-signals></ul>
						<p class="zenith-zoho-calculator__explanation" data-result-explanation></p>
					</div>
					<div class="zenith-zoho-calculator__actions zenith-zoho-calculator__actions--center">
						<a class="zenith-zoho-calculator__btn zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="book" href="<?php echo esc_url( $booking ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo esc_html__( 'Book a Consultation →', 'zenith-zoho-tools' ); ?>
						</a>
						<button type="button" class="zenith-zoho-calculator__link-btn" data-action="restart">
							<?php echo esc_html__( 'Start again', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>

				<div class="zenith-zoho-calculator__panel" data-panel="fallback" hidden>
					<p class="zenith-zoho-calculator__explanation" data-fallback-message></p>
					<div class="zenith-zoho-calculator__actions zenith-zoho-calculator__actions--center">
						<a class="zenith-zoho-calculator__btn zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="book-fallback" href="<?php echo esc_url( $booking ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo esc_html__( 'Book a Consultation →', 'zenith-zoho-tools' ); ?>
						</a>
						<button type="button" class="zenith-zoho-calculator__link-btn" data-action="restart">
							<?php echo esc_html__( 'Start again', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * @param array $input Sanitized input.
	 * @return array
	 */
	public function estimate( array $input ) {
		$analyzer = $this->get_analyzer();
		$analysis = $analyzer->analyze( $input );
		$engine   = new Zenith_Zoho_Recommendation_Engine( $this->plugin->get_plans() );
		$result   = $engine->recommend( $analysis );

		$has_answers = ! empty( $input['applications'] ) || ! empty( $input['customization'] )
			|| isset( $input['integration'] ) || ! empty( $input['users'] );

		if ( ! $has_answers && ! empty( $analysis['questions'] ) ) {
			$result['questions']           = $analysis['questions'];
			$result['needs_clarification'] = true;
		} else {
			$result['needs_clarification'] = false;
			$result['questions']           = array();
		}

		unset( $result['complexity_score'] );
		return $result;
	}

	/**
	 * @return Zenith_Requirement_Analyzer_Interface
	 */
	public function get_analyzer() {
		$analyzer = apply_filters( 'zenith_zoho_calculator_analyzer', new Zenith_Rule_Based_Requirement_Analyzer() );
		if ( ! $analyzer instanceof Zenith_Requirement_Analyzer_Interface ) {
			$analyzer = new Zenith_Rule_Based_Requirement_Analyzer();
		}
		return $analyzer;
	}
}
