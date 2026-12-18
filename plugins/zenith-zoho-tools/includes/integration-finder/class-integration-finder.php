<?php
/**
 * Zoho Integration Finder — shortcode, assets, and assessment orchestration.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Integration_Finder {

	/**
	 * @var Zenith_Zoho_Tools
	 */
	private $plugin;

	const SHORTCODE = 'zenith_zoho_integration_finder';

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
	 * Register assets and enqueue them when the shortcode is present.
	 */
	public function register_assets() {
		wp_register_style(
			'zenith-zoho-integration-finder',
			ZENITH_ZOHO_TOOLS_URL . 'assets/css/integration-finder.css',
			array( 'zenith-zoho-tools-shared' ),
			ZENITH_ZOHO_TOOLS_VERSION
		);

		wp_register_script(
			'zenith-zoho-integration-finder',
			ZENITH_ZOHO_TOOLS_URL . 'assets/js/integration-finder.js',
			array( 'zenith-consultation' ),
			ZENITH_ZOHO_TOOLS_VERSION,
			true
		);

		if ( $this->plugin->current_request_has_shortcode( self::SHORTCODE ) ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Enqueue and localize. Assets are not loaded site-wide.
	 */
	public function enqueue_assets() {
		if ( ! $this->plugin->is_tool_enabled( 'integration_finder' ) ) {
			return;
		}

		$this->plugin->mark_shortcode_present( self::SHORTCODE );

		wp_enqueue_style( 'zenith-zoho-tools-shared' );
		wp_enqueue_style( 'zenith-zoho-integration-finder' );
		wp_enqueue_script( 'zenith-zoho-integration-finder' );

		wp_localize_script(
			'zenith-zoho-integration-finder',
			'zenithZohoIntegrationFinder',
			array(
				'restUrl'             => esc_url_raw( rest_url( 'zenith/v1/zoho-integration-finder' ) ),
				'restNonce'           => wp_create_nonce( 'wp_rest' ),
				'bookingUrl'          => esc_url_raw( $this->plugin->get_booking_url() ),
				'consultancyPlansUrl' => esc_url_raw( $this->plugin->get_consultancy_plans_url() ),
				'analyticsPrefix'     => $this->plugin->get_analytics_prefix( 'integration_finder' ),
				'analyticsEvents'     => Zenith_Integration_Finder_Config::analytics_events(),
				'loadingMessages'     => Zenith_Integration_Finder_Config::loading_messages(),
				'i18n'                => array(
					'find'            => __( 'Find Integration Options', 'zenith-zoho-tools' ),
					'continue'        => __( 'Continue', 'zenith-zoho-tools' ),
					'analyze'         => __( 'Analyze Integration', 'zenith-zoho-tools' ),
					'back'            => __( 'Back', 'zenith-zoho-tools' ),
					'skip'            => __( 'Skip', 'zenith-zoho-tools' ),
					'progress'        => __( 'A few more details', 'zenith-zoho-tools' ),
					'stepOf'          => __( 'Question %1$s of %2$s', 'zenith-zoho-tools' ),
					'loading'         => __( 'Reviewing your integration requirements...', 'zenith-zoho-tools' ),
					'errorTitle'      => __( 'We couldn\'t complete the assessment.', 'zenith-zoho-tools' ),
					'errorBody'       => __( 'Your information has not been lost. Please try again.', 'zenith-zoho-tools' ),
					'tryAgain'        => __( 'Try Again', 'zenith-zoho-tools' ),
					'startOver'       => __( 'Start Over', 'zenith-zoho-tools' ),
					'descriptionError'=> __( 'Describe what you want to connect. A sentence or two is enough.', 'zenith-zoho-tools' ),
					'otherLabel'      => __( 'Describe it briefly', 'zenith-zoho-tools' ),
					'systems'         => __( 'Systems', 'zenith-zoho-tools' ),
					'dataFlow'        => __( 'Data flow', 'zenith-zoho-tools' ),
					'overall'         => __( 'Overall complexity', 'zenith-zoho-tools' ),
					'approach'        => __( 'Potential approach', 'zenith-zoho-tools' ),
					'complexity'      => __( 'Complexity', 'zenith-zoho-tools' ),
					'why'             => __( 'Why it may matter', 'zenith-zoho-tools' ),
					'discovery'       => __( 'Things to confirm during technical discovery', 'zenith-zoho-tools' ),
				),
			)
		);
	}

	/**
	 * Shortcode markup. Usable inside an Elementor Shortcode widget.
	 *
	 * @return string
	 */
	public function render_shortcode() {
		if ( ! $this->plugin->is_tool_enabled( 'integration_finder' ) ) {
			return '';
		}

		$this->enqueue_assets();
		$booking = $this->plugin->get_booking_url();
		$plans   = $this->plugin->get_consultancy_plans_url();

		ob_start();
		?>
		<section class="zenith-zoho-integration-finder zenith-zoho-tool" id="zenith-zoho-integration-finder" aria-labelledby="zenith-zoho-integration-heading" data-state="intro">
		<div class="zenith-zoho-integration-finder__shell zenith-zoho-tool__shell">
			
<aside class="zenith-zoho-tool__sidebar zenith-zoho-integration-finder__sidebar">

    <div class="zenith-zoho-tool__sidebar-content zenith-zoho-integration-finder__sidebar-content zenith-zoho-integration-finder__sidebar-intro">

        <span class="zenith-zoho-tool__sidebar-icon zenith-zoho-integration-finder__sidebar-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.7"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 22v-5"/>
                <path d="M9 8V2"/>
                <path d="M15 8V2"/>
                <path d="M4 8h16v4a8 8 0 0 1-16 0V8Z"/>
            </svg>
        </span>

        <h3><?php echo esc_html__( 'Zoho Integration Finder', 'zenith-zoho-tools' ); ?></h3>

        <p class="zenith-zoho-tool__sidebar-description zenith-zoho-integration-finder__sidebar-description">
            <?php echo esc_html__( 'Explore how your business applications can share data and work together.', 'zenith-zoho-tools' ); ?>
        </p>

        <p class="zenith-zoho-tool__journey-kicker zenith-zoho-integration-finder__steps-kicker">
            YOUR INTEGRATION JOURNEY
        </p>

        <ol class="zenith-zoho-tool__journey-list">
            <li class="is-active" data-journey-step="0">
                <span data-journey-number>1</span>
                <div>
                    <strong>Systems & applications</strong>
                    <div class="zenith-zoho-tool__journey-progress"
                         data-journey-progress hidden>
                        <i data-journey-progress-fill></i>
                    </div>
                </div>
            </li>

            <li data-journey-step="1">
                <span data-journey-number>2</span>
                <div>
                    <strong>Data flow & direction</strong>
                    <div class="zenith-zoho-tool__journey-progress"
                         data-journey-progress hidden>
                        <i data-journey-progress-fill></i>
                    </div>
                </div>
            </li>

            <li data-journey-step="2">
                <span data-journey-number>3</span>
                <div>
                    <strong>Integration requirements</strong>
                    <div class="zenith-zoho-tool__journey-progress"
                         data-journey-progress hidden>
                        <i data-journey-progress-fill></i>
                    </div>
                </div>
            </li>

            <li data-journey-step="3">
                <span data-journey-number>4</span>
                <div>
                    <strong>Recommended approach</strong>
                    <div class="zenith-zoho-tool__journey-progress"
                         data-journey-progress hidden>
                        <i data-journey-progress-fill></i>
                    </div>
                </div>
            </li>
        </ol>

    </div>

    <p class="zenith-zoho-tool__sidebar-note zenith-zoho-integration-finder__privacy-note">
        <?php echo esc_html__( 'Keep passwords, API keys, access tokens and other credentials out of this assessment.', 'zenith-zoho-tools' ); ?>
    </p>

</aside>

				<div class="zenith-zoho-integration-finder__panel" data-panel="intro">
					<p class="zenith-zoho-integration-finder__eyebrow"><?php echo esc_html__( 'Zoho Integration Finder', 'zenith-zoho-tools' ); ?></p>
					<h1 class="zenith-zoho-integration-finder__heading" id="zenith-zoho-integration-heading">
						<?php echo esc_html__( 'What Do You Need to Connect?', 'zenith-zoho-tools' ); ?>
					</h1>
					<p class="zenith-zoho-integration-finder__intro">
						<?php echo esc_html__( 'Tell us which systems you use and what information needs to move between them. We\'ll identify potential integration approaches and the areas that may need technical review.', 'zenith-zoho-tools' ); ?>
					</p>
					<form class="zenith-zoho-integration-finder__form" novalidate>
						<div class="zenith-zoho-integration-finder__field">
							<label class="zenith-zoho-integration-finder__label" for="zenith-zoho-integration-description">
								<?php echo esc_html__( 'Describe what you want to connect...', 'zenith-zoho-tools' ); ?>
							</label>
							<textarea
								id="zenith-zoho-integration-description"
								class="zenith-zoho-integration-finder__textarea"
								name="description"
								rows="6"
								maxlength="2000"
								required
								placeholder="<?php echo esc_attr__( 'We want new website leads to go into Zoho CRM.', 'zenith-zoho-tools' ); ?>"
							></textarea>
							<p class="zenith-zoho-integration-finder__hint">
								<?php echo esc_html__( 'You don\'t need to know the technical details. Describe what you want to happen in plain language.', 'zenith-zoho-tools' ); ?>
							</p>
							<p class="zenith-zoho-integration-finder__error" data-error-for="description" hidden role="alert"></p>
						</div>
						<div class="zenith-zoho-integration-finder__examples" role="group" aria-label="<?php echo esc_attr__( 'Example prompts', 'zenith-zoho-tools' ); ?>">
							<?php foreach ( Zenith_Integration_Finder_Config::examples() as $example ) : ?>
								<button
									type="button"
									class="zenith-zoho-integration-finder__example"
									data-action="example"
									data-example-id="<?php echo esc_attr( $example['id'] ); ?>"
									data-example-text="<?php echo esc_attr( $example['text'] ); ?>"
								><?php echo esc_html( $example['label'] ); ?></button>
							<?php endforeach; ?>
						</div>
						<div class="zenith-zoho-integration-finder__actions">
    <button type="submit"
            class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary">
        <?php echo esc_html__( 'Find Integration Options', 'zenith-zoho-tools' ); ?>
    </button>
	<p class="zenith-zoho-integration-finder__time-note">
    <?php echo esc_html__( 'Takes approximately 60 seconds', 'zenith-zoho-tools' ); ?>
</p>
</div>
					</form>
				</div>

				<div class="zenith-zoho-integration-finder__panel" data-panel="analyzing" hidden>
					<div class="zenith-zoho-integration-finder__loading" aria-live="polite" aria-busy="true">
						<p class="zenith-zoho-integration-finder__loading-title" data-loading-title>
							<?php echo esc_html__( 'Reviewing your integration requirements...', 'zenith-zoho-tools' ); ?>
						</p>
						<p class="zenith-zoho-integration-finder__loading-detail" data-loading-detail></p>
					</div>
				</div>

				<div class="zenith-zoho-integration-finder__panel" data-panel="question" hidden>

    <div class="zenith-zoho-tool__assessment-progress"
        role="progressbar"
        aria-valuemin="0"
        aria-valuemax="100"
        aria-valuenow="0"
        data-progress
    >
        <div class="zenith-zoho-tool__assessment-progress-heading">
            <p class="zenith-zoho-tool__assessment-progress-kicker">
                YOUR ASSESSMENT
            </p>

            <p class="zenith-zoho-tool__assessment-step"
                data-step-label></p>
        </div>

        <div class="zenith-zoho-tool__assessment-progress-track">
            <div class="zenith-zoho-tool__assessment-progress-bar"
                data-progress-bar></div>
        </div>
    </div>

    <div class="zenith-zoho-integration-finder__questions" data-questions></div>
					<p class="zenith-zoho-integration-finder__error" data-error-for="question" hidden role="alert"></p>
					<div class="zenith-zoho-integration-finder__actions">
						<button type="button" class="zenith-zoho-integration-finder__ghost" data-action="back">
							<?php echo esc_html__( 'Back', 'zenith-zoho-tools' ); ?>
						</button>
						<button type="button" class="zenith-zoho-integration-finder__ghost" data-action="skip">
							<?php echo esc_html__( 'Skip', 'zenith-zoho-tools' ); ?>
						</button>
						<button type="button" class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="continue">
							<?php echo esc_html__( 'Continue', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>

				<div class="zenith-zoho-integration-finder__panel" data-panel="result" hidden>
					<p class="zenith-zoho-integration-finder__eyebrow"><?php echo esc_html__( 'Zoho Integration Finder', 'zenith-zoho-tools' ); ?></p>
					<h2 class="zenith-zoho-integration-finder__heading"><?php echo esc_html__( 'Your Integration Assessment', 'zenith-zoho-tools' ); ?></h2>
					<p class="zenith-zoho-integration-finder__intro">
						<?php echo esc_html__( 'Based on what you described, we identified the following potential integration approaches.', 'zenith-zoho-tools' ); ?>
					</p>
					<div data-result aria-live="polite"></div>
					<div class="zenith-zoho-integration-finder__cta">
						<h3 class="zenith-zoho-integration-finder__section-title"><?php echo esc_html__( 'Ready to Discuss the Integration?', 'zenith-zoho-tools' ); ?></h3>
						<p class="zenith-zoho-integration-finder__intro">
							<?php echo esc_html__( 'Bring your integration requirements to a Zenith consultant and validate the architecture, data flow, and implementation approach.', 'zenith-zoho-tools' ); ?>
						</p>
						<p class="zenith-zoho-integration-finder__hint">
							<?php echo esc_html__( 'Have Zenith review the integration requirements and discuss the appropriate implementation approach.', 'zenith-zoho-tools' ); ?>
						</p>
						<div class="zenith-consultation" data-consultation-mount></div>
						<div class="zenith-zoho-integration-finder__cta-actions">

    <a class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
       data-action="book"
       href="<?php echo esc_url( $booking ); ?>"
       target="_blank"
       rel="noopener noreferrer">
        <?php echo esc_html__( 'Discuss My Integration', 'zenith-zoho-tools' ); ?>
    </a>

    <button type="button"
            class="zenith-zoho-integration-finder__cta-secondary"
            data-action="restart">
        <?php echo esc_html__( 'Start Again', 'zenith-zoho-tools' ); ?>
    </button>

    <a class="zenith-zoho-integration-finder__cta-consultancy"
       href="<?php echo esc_url( $plans ); ?>">
        <?php echo esc_html__( 'View Zoho Consultancy Plans', 'zenith-zoho-tools' ); ?>
    </a>

</div>
					</div>
					<p class="zenith-zoho-integration-finder__disclaimer">
						<?php echo esc_html( Zenith_Integration_Finder_Config::disclaimer() ); ?>
					</p>
				</div>

				<div class="zenith-zoho-integration-finder__panel" data-panel="error" hidden>
					<div aria-live="assertive" role="alert">
						<h2 class="zenith-zoho-integration-finder__heading"><?php echo esc_html__( 'We couldn\'t complete the assessment.', 'zenith-zoho-tools' ); ?></h2>
						<p class="zenith-zoho-integration-finder__intro">
							<?php echo esc_html__( 'Your information has not been lost. Please try again.', 'zenith-zoho-tools' ); ?>
						</p>
					</div>
					<div class="zenith-zoho-integration-finder__actions zenith-zoho-integration-finder__actions--center">
						<button type="button" class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="retry">
							<?php echo esc_html__( 'Try Again', 'zenith-zoho-tools' ); ?>
						</button>
						<button type="button" class="zenith-zoho-integration-finder__link-btn" data-action="restart">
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
	 * Run the analyzer. The endpoint does not write WordPress data.
	 *
	 * @param array $input Raw request data.
	 * @return array
	 */
	public function assess( array $input ) {
		$analyzer = $this->get_analyzer();
		return $analyzer->analyze( $input );
	}

	/**
	 * @return Zenith_Integration_Analyzer_Interface
	 */
	public function get_analyzer() {
		$analyzer = new Zenith_Rule_Based_Integration_Analyzer();
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'zenith_zoho_integration_analyzer', $analyzer );
			if ( $filtered instanceof Zenith_Integration_Analyzer_Interface ) {
				$analyzer = $filtered;
			}
		}
		return $analyzer;
	}
}
