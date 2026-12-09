<?php
/**
 * Zoho Health Check tool — shortcode, assets, analysis orchestration.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Health_Check {

	/**
	 * @var Zenith_Zoho_Tools
	 */
	private $plugin;

	const SHORTCODE = 'zenith_zoho_health_check';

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
	 * Register assets; enqueue when shortcode present.
	 */
	public function register_assets() {
		wp_register_style(
			'zenith-zoho-health-check',
			ZENITH_ZOHO_TOOLS_URL . 'assets/css/health-check.css',
			array( 'zenith-zoho-tools-shared' ),
			ZENITH_ZOHO_TOOLS_VERSION
		);

		wp_register_script(
			'zenith-zoho-health-check',
			ZENITH_ZOHO_TOOLS_URL . 'assets/js/health-check.js',
			array( 'zenith-consultation' ),
			ZENITH_ZOHO_TOOLS_VERSION,
			true
		);

		if ( $this->plugin->current_request_has_shortcode( self::SHORTCODE ) ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Enqueue + localize.
	 */
	public function enqueue_assets() {
		if ( ! $this->plugin->is_tool_enabled( 'health_check' ) ) {
			return;
		}

		$this->plugin->mark_shortcode_present( self::SHORTCODE );

		wp_enqueue_style( 'zenith-zoho-tools-shared' );
		wp_enqueue_style( 'zenith-zoho-health-check' );
		wp_enqueue_script( 'zenith-zoho-health-check' );

		$analyzer  = new Zenith_Rule_Based_Health_Check_Analyzer();
		$questions = $analyzer->select_questions( array() );

		wp_localize_script(
			'zenith-zoho-health-check',
			'zenithZohoHealthCheck',
			array(
				'restUrl'              => esc_url_raw( rest_url( 'zenith/v1/zoho-health-check' ) ),
				'restNonce'            => wp_create_nonce( 'wp_rest' ),
				'bookingUrl'           => esc_url_raw( $this->plugin->get_booking_url() ),
				'consultancyPlansUrl'  => esc_url_raw( $this->plugin->get_consultancy_plans_url() ),
				'analyticsPrefix'      => $this->plugin->get_analytics_prefix( 'health_check' ),
				'questions'            => $questions,
				'questionCatalog'      => $analyzer->question_catalog(),
				'i18n'                 => array(
					'start'            => __( 'Start Health Check →', 'zenith-zoho-tools' ),
					'continue'         => __( 'Continue →', 'zenith-zoho-tools' ),
					'book'             => __( 'Book a Zoho Consultation →', 'zenith-zoho-tools' ),
					'startOver'        => __( 'Start Over', 'zenith-zoho-tools' ),
					'runAgain'         => __( 'Run Again', 'zenith-zoho-tools' ),
					'viewPlans'        => __( 'View Consultancy Plans', 'zenith-zoho-tools' ),
					'questionError'    => __( 'Please select an option to continue.', 'zenith-zoho-tools' ),
					'productsError'    => __( 'Please select at least one Zoho product (or Not sure).', 'zenith-zoho-tools' ),
					'stepOf'           => __( 'Question %1$s of %2$s', 'zenith-zoho-tools' ),
					'fallbackMessage'  => __( 'We couldn\'t complete the assessment right now. You can still book a consultation to discuss your Zoho setup with our team.', 'zenith-zoho-tools' ),
					'disclaimer'       => __( 'This is an indicative assessment based on your answers, not a technical audit of your Zoho environment.', 'zenith-zoho-tools' ),
					'topOpportunities' => __( 'Your top opportunities', 'zenith-zoho-tools' ),
					'recommendedNext'  => __( 'Recommended next step', 'zenith-zoho-tools' ),
					'wantImprove'      => __( 'Want to improve your Zoho setup?', 'zenith-zoho-tools' ),
					'wantImproveBody'  => __( 'Our Zoho consultants can review the areas identified in your assessment and recommend practical next steps.', 'zenith-zoho-tools' ),
					'resultEyebrow'    => __( 'Your Zoho Health Check', 'zenith-zoho-tools' ),
				),
			)
		);
	}

	/**
	 * Shortcode markup.
	 *
	 * @return string
	 */
	public function render_shortcode() {
		if ( ! $this->plugin->is_tool_enabled( 'health_check' ) ) {
			return '';
		}

		$this->enqueue_assets();
		$booking = $this->plugin->get_booking_url();
		$plans   = $this->plugin->get_consultancy_plans_url();

		ob_start();
		?>
		<section class="zenith-zoho-health-check zenith-zoho-tool" id="zenith-zoho-health-check" aria-labelledby="zenith-zoho-health-heading" data-state="intro">
			<div class="zenith-zoho-health-check__shell zenith-zoho-tool__shell">

				<div class="zenith-zoho-health-check__panel" data-panel="intro">
					<p class="zenith-zoho-health-check__eyebrow"><?php echo esc_html__( 'Zoho Health Check', 'zenith-zoho-tools' ); ?></p>
					<h2 class="zenith-zoho-health-check__heading" id="zenith-zoho-health-heading">
						<?php echo esc_html__( 'How healthy is your Zoho setup?', 'zenith-zoho-tools' ); ?>
					</h2>
					<p class="zenith-zoho-health-check__intro">
						<?php echo esc_html__( 'Answer a few questions about your current Zoho environment and get an instant assessment of:', 'zenith-zoho-tools' ); ?>
					</p>
					<ul class="zenith-zoho-health-check__pillars">
						<li><?php echo esc_html__( 'Configuration', 'zenith-zoho-tools' ); ?></li>
						<li><?php echo esc_html__( 'Automation', 'zenith-zoho-tools' ); ?></li>
						<li><?php echo esc_html__( 'Data quality', 'zenith-zoho-tools' ); ?></li>
						<li><?php echo esc_html__( 'Integrations', 'zenith-zoho-tools' ); ?></li>
						<li><?php echo esc_html__( 'Reporting', 'zenith-zoho-tools' ); ?></li>
						<li><?php echo esc_html__( 'User adoption', 'zenith-zoho-tools' ); ?></li>
						<li><?php echo esc_html__( 'Scalability', 'zenith-zoho-tools' ); ?></li>
					</ul>
					<p class="zenith-zoho-health-check__note">
						<?php echo esc_html__( 'This assessment takes about 60 seconds and gives you practical areas to review. It is an indicative assessment, not a technical audit.', 'zenith-zoho-tools' ); ?>
					</p>
					<div class="zenith-zoho-health-check__actions zenith-zoho-health-check__actions--center">
						<button type="button" class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="start">
							<?php echo esc_html__( 'Start Health Check →', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>

				<div class="zenith-zoho-health-check__panel" data-panel="questions" hidden>
					<div class="zenith-zoho-health-check__progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-progress>
						<div class="zenith-zoho-health-check__progress-track">
							<div class="zenith-zoho-health-check__progress-bar" data-progress-bar></div>
						</div>
						<p class="zenith-zoho-health-check__step" data-step-label></p>
					</div>
					<div class="zenith-zoho-health-check__questions" data-questions></div>
					<p class="zenith-zoho-health-check__error" data-error-for="questions" hidden role="alert"></p>
					<div class="zenith-zoho-health-check__actions">
						<button type="button" class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="continue">
							<?php echo esc_html__( 'Continue →', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>

				<div class="zenith-zoho-health-check__panel" data-panel="result" hidden aria-live="polite">
					<p class="zenith-zoho-health-check__eyebrow"><?php echo esc_html__( 'Your Zoho Health Check', 'zenith-zoho-tools' ); ?></p>
					<h2 class="zenith-zoho-health-check__level" data-result-level></h2>
					<p class="zenith-zoho-health-check__summary" data-result-summary></p>

					<div class="zenith-zoho-health-check__dimensions" data-result-dimensions></div>

					<div class="zenith-zoho-health-check__opportunities">
						<h3 class="zenith-zoho-health-check__section-title"><?php echo esc_html__( 'Your top opportunities', 'zenith-zoho-tools' ); ?></h3>
						<ol class="zenith-zoho-health-check__opportunity-list" data-result-opportunities></ol>
					</div>

					<div class="zenith-zoho-health-check__next">
						<h3 class="zenith-zoho-health-check__section-title"><?php echo esc_html__( 'Want to improve your Zoho setup?', 'zenith-zoho-tools' ); ?></h3>
						<p class="zenith-zoho-health-check__next-copy">
							<?php echo esc_html__( 'Our Zoho consultants can review the areas identified in your assessment and recommend practical next steps.', 'zenith-zoho-tools' ); ?>
						</p>
						<div class="zenith-zoho-health-check__actions zenith-zoho-health-check__actions--center">
							<a class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="book" href="<?php echo esc_url( $booking ); ?>" target="_blank" rel="noopener noreferrer">
								<?php echo esc_html__( 'Book a Zoho Consultation →', 'zenith-zoho-tools' ); ?>
							</a>
							<a class="zenith-zoho-health-check__secondary-link" href="<?php echo esc_url( $plans ); ?>">
								<?php echo esc_html__( 'View Consultancy Plans', 'zenith-zoho-tools' ); ?>
							</a>
							<button type="button" class="zenith-zoho-health-check__link-btn" data-action="restart">
								<?php echo esc_html__( 'Start Over', 'zenith-zoho-tools' ); ?>
							</button>
						</div>
					</div>

					<p class="zenith-zoho-health-check__disclaimer" data-result-disclaimer></p>
				</div>

				<div class="zenith-zoho-health-check__panel" data-panel="fallback" hidden>
					<p class="zenith-zoho-health-check__summary" data-fallback-message></p>
					<div class="zenith-zoho-health-check__actions zenith-zoho-health-check__actions--center">
						<a class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="book-fallback" href="<?php echo esc_url( $booking ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo esc_html__( 'Book a Zoho Consultation →', 'zenith-zoho-tools' ); ?>
						</a>
						<button type="button" class="zenith-zoho-health-check__link-btn" data-action="restart">
							<?php echo esc_html__( 'Start Over', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Run health check analysis.
	 *
	 * @param array $answers Sanitized answers.
	 * @return array
	 */
	public function assess( array $answers ) {
		$analyzer = $this->get_analyzer();

		// Adaptive question rebuild when only products submitted (optional phase).
		if ( ! empty( $answers['phase'] ) && 'questions' === $answers['phase'] ) {
			return array(
				'questions' => $analyzer->select_questions( $answers ),
			);
		}

		return $analyzer->analyze( $answers );
	}

	/**
	 * @return Zenith_Health_Check_Analyzer_Interface
	 */
	public function get_analyzer() {
		$analyzer = apply_filters( 'zenith_zoho_health_check_analyzer', new Zenith_Rule_Based_Health_Check_Analyzer() );
		if ( ! $analyzer instanceof Zenith_Health_Check_Analyzer_Interface ) {
			$analyzer = new Zenith_Rule_Based_Health_Check_Analyzer();
		}
		return $analyzer;
	}
}
