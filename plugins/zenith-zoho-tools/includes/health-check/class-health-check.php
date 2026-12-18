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
					'start'            => __( 'Start Health Check', 'zenith-zoho-tools' ),
					'continue'         => __( 'Continue', 'zenith-zoho-tools' ),
					'book'             => __( 'Book a Zoho Consultation', 'zenith-zoho-tools' ),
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
	<section
		class="zenith-zoho-health-check zenith-zoho-tool"
		id="zenith-zoho-health-check"
		aria-label="<?php echo esc_attr__( 'Zoho Health Check assessment', 'zenith-zoho-tools' ); ?>"
		data-state="intro"
	>
		<div class="zenith-zoho-health-check__assessment-card">

			<!-- Dark assessment sidebar -->
			<aside class="zenith-zoho-tool__sidebar zenith-zoho-health-check__sidebar">
				<div class="zenith-zoho-tool__sidebar-content zenith-zoho-health-check__sidebar-content">
					<span class="zenith-zoho-tool__sidebar-icon zenith-zoho-health-check__sidebar-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
							<path d="M3 3v18h18" />
							<path d="M18 17V9" />
							<path d="M13 17V5" />
							<path d="M8 17v-3" />
						</svg>
					</span>

					<h2><?php echo esc_html__( 'Zoho Health Check', 'zenith-zoho-tools' ); ?></h2>

					<p class="zenith-zoho-tool__sidebar-description">
						<?php echo esc_html__( 'A quick review across the systems and processes that shape your team’s performance.', 'zenith-zoho-tools' ); ?>
					</p>

					<p class="zenith-zoho-tool__journey-kicker zenith-zoho-health-check__journey-kicker">
    <?php echo esc_html__( 'YOUR HEALTH CHECK JOURNEY', 'zenith-zoho-tools' ); ?>
</p>

					<ol class="zenith-zoho-tool__journey-list zenith-zoho-health-check__area-list">
    <li data-journey-step="0">
        <span data-journey-number>1</span>
        <div class="zenith-zoho-health-check__area-content">
            <strong>Configuration</strong>
            <div class="zenith-zoho-tool__journey-progress zenith-zoho-health-check__journey-progress"
     data-journey-progress hidden>
                <i data-journey-progress-fill></i>
            </div>
        </div>
    </li>

    <li data-journey-step="1">
        <span data-journey-number>2</span>
        <div class="zenith-zoho-health-check__area-content">
            <strong>Automation</strong>
            <div class="zenith-zoho-tool__journey-progress zenith-zoho-health-check__journey-progress" data-journey-progress hidden>
                <i data-journey-progress-fill></i>
            </div>
        </div>
    </li>

    <li data-journey-step="2">
        <span data-journey-number>3</span>
        <div class="zenith-zoho-health-check__area-content">
            <strong>Data quality</strong>
            <div class="zenith-zoho-tool__journey-progress zenith-zoho-health-check__journey-progress" data-journey-progress hidden>
                <i data-journey-progress-fill></i>
            </div>
        </div>
    </li>

    <li data-journey-step="3">
        <span data-journey-number>4</span>
        <div class="zenith-zoho-health-check__area-content">
            <strong>Integrations</strong>
            <div class="zenith-zoho-tool__journey-progress zenith-zoho-health-check__journey-progress" data-journey-progress hidden>
                <i data-journey-progress-fill></i>
            </div>
        </div>
    </li>

    <li data-journey-step="4">
        <span data-journey-number>5</span>
        <div class="zenith-zoho-health-check__area-content">
            <strong>Reporting</strong>
            <div class="zenith-zoho-tool__journey-progress zenith-zoho-health-check__journey-progress" data-journey-progress hidden>
                <i data-journey-progress-fill></i>
            </div>
        </div>
    </li>

    <li data-journey-step="5">
        <span data-journey-number>6</span>
        <div class="zenith-zoho-health-check__area-content">
            <strong>User adoption</strong>
            <div class="zenith-zoho-tool__journey-progress zenith-zoho-health-check__journey-progress" data-journey-progress hidden>
                <i data-journey-progress-fill></i>
            </div>
        </div>
    </li>

    <li data-journey-step="6">
        <span data-journey-number>7</span>
        <div class="zenith-zoho-health-check__area-content">
            <strong>Scalability</strong>
            <div class="zenith-zoho-tool__journey-progress zenith-zoho-health-check__journey-progress" data-journey-progress hidden>
                <i data-journey-progress-fill></i>
            </div>
        </div>
    </li>
</ol>
				</div>

				<p class="zenith-zoho-tool__sidebar-note zenith-zoho-health-check__privacy-note">
                    <?php echo esc_html__( 'Keep passwords, API keys, access tokens and other credentials out of this assessment.', 'zenith-zoho-tools' ); ?>
                </p>

			</aside>

			<!-- Interactive assessment workspace -->
			<div class="zenith-zoho-health-check__workspace">

				<!-- Intro -->
				<div class="zenith-zoho-health-check__panel" data-panel="intro">
					<p class="zenith-zoho-health-check__eyebrow">
						<?php echo esc_html__( 'START HERE', 'zenith-zoho-tools' ); ?>
					</p>

					<h2
						class="zenith-zoho-health-check__heading"
						id="zenith-zoho-health-heading"
					>
						<?php echo esc_html__( 'How healthy is your Zoho setup?', 'zenith-zoho-tools' ); ?>
					</h2>

					<p class="zenith-zoho-health-check__intro">
						<?php echo esc_html__( 'This assessment looks at the foundations of your Zoho environment and highlights practical areas for improvement.', 'zenith-zoho-tools' ); ?>
					</p>

					<div class="zenith-zoho-health-check__intro-features">
						<div class="zenith-zoho-health-check__intro-feature">
							<span aria-hidden="true">◈</span>
							<div>
								<strong><?php echo esc_html__( 'No sign-up required', 'zenith-zoho-tools' ); ?></strong>
								<small><?php echo esc_html__( 'No contact form to complete', 'zenith-zoho-tools' ); ?></small>
							</div>
						</div>

						<div class="zenith-zoho-health-check__intro-feature">
							<span aria-hidden="true">✦</span>
							<div>
								<strong><?php echo esc_html__( 'Practical guidance', 'zenith-zoho-tools' ); ?></strong>
								<small><?php echo esc_html__( 'Clear areas to focus on next', 'zenith-zoho-tools' ); ?></small>
							</div>
						</div>
					</div>

					<button
						type="button"
						class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary zenith-zoho-health-check__begin-button"
						data-action="start"
					>
						<?php echo esc_html__( 'Begin assessment', 'zenith-zoho-tools' ); ?>
					</button>

					<p class="zenith-zoho-health-check__time-note">
						<?php echo esc_html__( 'Takes approximately 60 seconds', 'zenith-zoho-tools' ); ?>
					</p>
				</div>

				<!-- Questions -->
				<div class="zenith-zoho-health-check__panel" data-panel="questions" hidden>
					<div
						class="zenith-zoho-health-check__progress"
						role="progressbar"
						aria-valuemin="0"
						aria-valuemax="100"
						aria-valuenow="0"
						data-progress
					>
						<div class="zenith-zoho-health-check__progress-heading">
							<p class="zenith-zoho-health-check__progress-kicker">
								<?php echo esc_html__( 'YOUR ASSESSMENT', 'zenith-zoho-tools' ); ?>
							</p>
							<p class="zenith-zoho-health-check__step" data-step-label></p>
						</div>

						<div class="zenith-zoho-health-check__progress-track">
							<div class="zenith-zoho-health-check__progress-bar" data-progress-bar></div>
						</div>
					</div>

					<div class="zenith-zoho-health-check__questions" data-questions></div>

					<p
						class="zenith-zoho-health-check__error"
						data-error-for="questions"
						hidden
						role="alert"
					></p>

					<div class="zenith-zoho-health-check__question-actions">

    <div class="zenith-zoho-health-check__question-nav">
        <button
            type="button"
            class="zenith-zoho-health-check__text-button"
            data-action="back"
        >
            <?php echo esc_html__( 'Back', 'zenith-zoho-tools' ); ?>
        </button>

        <button
            type="button"
            class="zenith-zoho-health-check__text-button"
            data-action="skip"
        >
            <?php echo esc_html__( 'Skip', 'zenith-zoho-tools' ); ?>
        </button>
    </div>

    <button
        type="button"
        class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
        data-action="continue"
    >
        <?php echo esc_html__( 'Continue', 'zenith-zoho-tools' ); ?>
    </button>

</div>
				</div>

				<!-- Results -->
<div
	class="zenith-zoho-health-check__panel"
	data-panel="result"
	hidden
	aria-live="polite"
>
	<!-- Assessment complete indicator -->
	<div class="zenith-zoho-health-check__result-status">
		<span aria-hidden="true">✓</span>
		<p><?php echo esc_html__( 'ASSESSMENT COMPLETE', 'zenith-zoho-tools' ); ?></p>
	</div>

	<!-- Result heading -->
	<h2
		class="zenith-zoho-health-check__result-heading"
		data-result-heading
	>
		<?php echo esc_html__( 'Your setup has a solid base — with room to perform better.', 'zenith-zoho-tools' ); ?>
	</h2>

	<!-- Personalized summary -->
	<p
		class="zenith-zoho-health-check__result-intro"
		data-result-focus
	>
		<?php echo esc_html__( 'Based on your answers, focus first on automation consistency, data quality, and team adoption. A structured review could uncover several quick wins.', 'zenith-zoho-tools' ); ?>
	</p>

	<!-- Seven health dimensions -->
	<div class="zenith-zoho-health-check__result-section">
		<h3 class="zenith-zoho-health-check__section-title">
			<?php echo esc_html__( 'Your Zoho health by area', 'zenith-zoho-tools' ); ?>
		</h3>

		<div
			class="zenith-zoho-health-check__dimensions"
			data-result-dimensions
		></div>
	</div>

	<!-- Top three opportunities -->
	<div
		class="zenith-zoho-health-check__opportunity-grid"
		data-result-opportunities
		aria-label="<?php echo esc_attr__( 'Your priority areas', 'zenith-zoho-tools' ); ?>"
	></div>

<!-- Consultation reference -->
<div class="zenith-consultation" data-consultation-mount></div>

<!-- Final result actions -->
<div class="zenith-zoho-health-check__result-cta-actions">

    <a
        class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
        data-action="book"
        href="<?php echo esc_url( $booking ); ?>"
        target="_blank"
        rel="noopener noreferrer"
    >
        <?php echo esc_html__( 'Talk to a Zoho expert', 'zenith-zoho-tools' ); ?>
    </a>

    <button
        type="button"
        class="zenith-zoho-health-check__result-secondary"
        data-action="restart"
    >
        <?php echo esc_html__( 'Retake check', 'zenith-zoho-tools' ); ?>
    </button>

    <a
        class="zenith-zoho-health-check__result-consultancy"
        href="<?php echo esc_url( $plans ); ?>"
    >
        <?php echo esc_html__( 'View Consultancy Plans', 'zenith-zoho-tools' ); ?>
    </a>

</div>

	<p
		class="zenith-zoho-health-check__disclaimer"
		data-result-disclaimer
		hidden
	></p>
</div>

				<!-- Fallback -->
				<div class="zenith-zoho-health-check__panel" data-panel="fallback" hidden>
					<div class="zenith-zoho-health-check__result-status zenith-zoho-health-check__result-status--warning">
						<span aria-hidden="true">!</span>
						<p><?php echo esc_html__( 'ASSESSMENT UNAVAILABLE', 'zenith-zoho-tools' ); ?></p>
					</div>

					<h2 class="zenith-zoho-health-check__heading">
						<?php echo esc_html__( 'We couldn’t complete your assessment.', 'zenith-zoho-tools' ); ?>
					</h2>

					<p class="zenith-zoho-health-check__summary" data-fallback-message></p>

					<div class="zenith-zoho-health-check__result-actions">
						<a
							class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
							data-action="book-fallback"
							href="<?php echo esc_url( $booking ); ?>"
							target="_blank"
							rel="noopener noreferrer"
						>
							<?php echo esc_html__( 'Book a Zoho Consultation', 'zenith-zoho-tools' ); ?>
						</a>

						<button
							type="button"
							class="zenith-zoho-health-check__text-button"
							data-action="restart"
						>
							<?php echo esc_html__( 'Try again', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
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
