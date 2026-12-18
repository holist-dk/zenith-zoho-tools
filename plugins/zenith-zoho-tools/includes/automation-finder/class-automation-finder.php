<?php
/**
 * Zoho Automation Opportunity Finder — shortcode, assets, orchestration.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Automation_Finder {

	/**
	 * @var Zenith_Zoho_Tools
	 */
	private $plugin;

	const SHORTCODE = 'zenith_zoho_automation_finder';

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
	 * Register assets and enqueue them when the shortcode is on the page.
	 */
	public function register_assets() {
		wp_register_style(
			'zenith-zoho-automation-finder',
			ZENITH_ZOHO_TOOLS_URL . 'assets/css/automation-finder.css',
			array( 'zenith-zoho-tools-shared' ),
			ZENITH_ZOHO_TOOLS_VERSION
		);

		wp_register_script(
			'zenith-zoho-automation-finder',
			ZENITH_ZOHO_TOOLS_URL . 'assets/js/automation-finder.js',
			array( 'zenith-consultation' ),
			ZENITH_ZOHO_TOOLS_VERSION,
			true
		);

		if ( $this->plugin->current_request_has_shortcode( self::SHORTCODE ) ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Enqueue and localize. Safe to call from the shortcode as well.
	 */
	public function enqueue_assets() {
		if ( ! $this->plugin->is_tool_enabled( 'automation_finder' ) ) {
			return;
		}

		$this->plugin->mark_shortcode_present( self::SHORTCODE );

		wp_enqueue_style( 'zenith-zoho-tools-shared' );
		wp_enqueue_style( 'zenith-zoho-automation-finder' );
		wp_enqueue_script( 'zenith-zoho-automation-finder' );

		wp_localize_script(
			'zenith-zoho-automation-finder',
			'zenithZohoAutomationFinder',
			array(
				'restUrl'             => esc_url_raw( rest_url( 'zenith/v1/zoho-automation-finder' ) ),
				'restNonce'           => wp_create_nonce( 'wp_rest' ),
				'bookingUrl'          => esc_url_raw( $this->plugin->get_booking_url() ),
				'consultancyPlansUrl' => esc_url_raw( $this->plugin->get_consultancy_plans_url() ),
				'analyticsPrefix'     => $this->plugin->get_analytics_prefix( 'automation_finder' ),
				'i18n'                => array(
					'find'            => __( 'Find Automation Opportunities', 'zenith-zoho-tools' ),
					'continue'        => __( 'Continue', 'zenith-zoho-tools' ),
					'discuss'         => __( 'Discuss My Automation Opportunities', 'zenith-zoho-tools' ),
					'startAgain'      => __( 'Start Again', 'zenith-zoho-tools' ),
					'viewPlans'       => __( 'View Zoho Consultancy Plans', 'zenith-zoho-tools' ),
					'descriptionError'=> __( 'Describe one repetitive task, process, or workflow to continue.', 'zenith-zoho-tools' ),
					'questionError'   => __( 'Please select an option to continue.', 'zenith-zoho-tools' ),
					'stepOf'          => __( 'Question %1$s of %2$s', 'zenith-zoho-tools' ),
					'fallbackMessage' => __( 'We couldn\'t complete the assessment right now. You can still book a consultation and walk through the process with our team.', 'zenith-zoho-tools' ),
					'otherProcess'    => __( 'Describe one repetitive process you would like to look at first.', 'zenith-zoho-tools' ),
					'currentProcess'  => __( 'Current process', 'zenith-zoho-tools' ),
					'potentialApproach' => __( 'Potential approach', 'zenith-zoho-tools' ),
					'potentialBenefit'=> __( 'Potential benefit', 'zenith-zoho-tools' ),
					'possibleTrigger' => __( 'Possible trigger (inferred, not confirmed)', 'zenith-zoho-tools' ),
					'highest'         => __( 'Highest apparent automation opportunity', 'zenith-zoho-tools' ),
					'workloadTitle'   => __( 'Estimated manual workload', 'zenith-zoho-tools' ),
					'hoursRange'      => __( '~%1$s–%2$s hours/month', 'zenith-zoho-tools' ),
					'inferred'        => __( 'Inferred from your description', 'zenith-zoho-tools' ),
					'provided'        => __( 'From your answers', 'zenith-zoho-tools' ),
					'servicesTitle'   => __( 'Zenith services that may be relevant', 'zenith-zoho-tools' ),
					'complexity'      => __( 'Indicative complexity', 'zenith-zoho-tools' ),
					'emptyResult'     => __( 'Describe one specific process and we can look for automation opportunities in it.', 'zenith-zoho-tools' ),
				),
			)
		);
	}

	/**
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		if ( ! $this->plugin->is_tool_enabled( 'automation_finder' ) ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'show_guide' => '0',
			),
			$atts,
			self::SHORTCODE
		);

		$this->enqueue_assets();

		$booking = $this->plugin->get_booking_url();
		$plans   = $this->plugin->get_consultancy_plans_url();
		$guide   = in_array( strtolower( (string) $atts['show_guide'] ), array( '1', 'yes', 'true' ), true );

		$examples = array(
			__( 'When a deal is won, we manually create an invoice and notify the finance team.', 'zenith-zoho-tools' ),
			__( 'We export CRM data to Excel every Friday and prepare a sales report.', 'zenith-zoho-tools' ),
			__( 'Someone manually assigns incoming leads to salespeople.', 'zenith-zoho-tools' ),
		);

		ob_start();
		?>
		<section class="zenith-zoho-automation-finder zenith-zoho-tool"
			id="zenith-zoho-automation-finder"
			aria-labelledby="zenith-zoho-automation-heading"
			data-state="describe">

			<div class="zenith-zoho-automation-finder__assessment-card">

				<!-- Automation journey sidebar -->
				<aside class="zenith-zoho-automation-finder__sidebar zenith-zoho-tool__sidebar"
					aria-label="<?php echo esc_attr__( 'Automation assessment journey', 'zenith-zoho-tools' ); ?>">

					<div class="zenith-zoho-tool__sidebar-content">

						<span class="zenith-zoho-tool__sidebar-icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
								stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
								<rect x="9" y="9" width="6" height="6" rx="1" />
								<path d="M12 3v4M12 17v4M3 12h4M17 12h4" />
								<path d="m7 7 2 2m6 6 2 2m0-10-2 2m-6 6-2 2" />
							</svg>
						</span>

						<h2>
    <?php echo esc_html__( 'Zoho Automation Opportunity Finder', 'zenith-zoho-tools' ); ?>
</h2>

						<p class="zenith-zoho-tool__sidebar-description">
							<?php echo esc_html__( 'Identify repetitive work and discover practical opportunities to automate your business processes.', 'zenith-zoho-tools' ); ?>
						</p>

						<p class="zenith-zoho-tool__journey-kicker">
							<?php echo esc_html__( 'YOUR AUTOMATION JOURNEY', 'zenith-zoho-tools' ); ?>
						</p>

						<ol class="zenith-zoho-tool__journey-list">
							<li class="is-active" data-journey-step="0" aria-current="step">
    <span data-journey-number aria-hidden="true">1</span>
    <div>
        <strong><?php echo esc_html__( 'Process & workflow assessment', 'zenith-zoho-tools' ); ?></strong>
        <span class="zenith-zoho-tool__journey-progress" data-journey-progress hidden>
            <i data-journey-progress-fill></i>
        </span>
    </div>
</li>

<li data-journey-step="1">
    <span data-journey-number aria-hidden="true">2</span>
    <div>
        <strong><?php echo esc_html__( 'Workflow friction', 'zenith-zoho-tools' ); ?></strong>
        <span class="zenith-zoho-tool__journey-progress" data-journey-progress hidden>
            <i data-journey-progress-fill></i>
        </span>
    </div>
</li>

<li data-journey-step="2">
    <span data-journey-number aria-hidden="true">3</span>
    <div>
        <strong><?php echo esc_html__( 'Automation readiness', 'zenith-zoho-tools' ); ?></strong>
        <span class="zenith-zoho-tool__journey-progress" data-journey-progress hidden>
            <i data-journey-progress-fill></i>
        </span>
    </div>
</li>

<li data-journey-step="3">
    <span data-journey-number aria-hidden="true">4</span>
    <div>
        <strong><?php echo esc_html__( 'Opportunity summary', 'zenith-zoho-tools' ); ?></strong>
    </div>
</li>
						</ol>
					</div>

					<p class="zenith-zoho-tool__sidebar-note">
						<?php echo esc_html__( 'Keep passwords, API keys, access tokens and other credentials out of this planner.', 'zenith-zoho-tools' ); ?>
					</p>
				</aside>

				<!-- Main assessment workspace -->
				<div class="zenith-zoho-automation-finder__workspace">

						<!-- Initial description -->
						<div class="zenith-zoho-automation-finder__panel" data-panel="describe">

						<p class="zenith-zoho-automation-finder__eyebrow">
    <?php echo esc_html__( 'Zoho Automation Opportunity Finder', 'zenith-zoho-tools' ); ?>
</p>

							<h2 class="zenith-zoho-automation-finder__heading"
								id="zenith-zoho-automation-heading">
								<?php echo esc_html__( 'What could you automate?', 'zenith-zoho-tools' ); ?>
							</h2>

							<p class="zenith-zoho-automation-finder__intro">
								<?php echo esc_html__( 'Tell us about the repetitive work your team currently does manually.', 'zenith-zoho-tools' ); ?>
							</p>

							<p class="zenith-zoho-automation-finder__support">
								<?php echo esc_html__( 'We\'ll identify processes that may be good candidates for Zoho automation.', 'zenith-zoho-tools' ); ?>
							</p>

							<p class="zenith-zoho-automation-finder__quote">
								<?php echo esc_html__( 'Describe a repetitive task, process or workflow. We\'ll break it down and identify potential automation opportunities.', 'zenith-zoho-tools' ); ?>
							</p>

							<form class="zenith-zoho-automation-finder__form" novalidate>

								<div class="zenith-zoho-automation-finder__field">
									<label class="zenith-zoho-automation-finder__label"
										for="zenith-zoho-automation-description">
										<?php echo esc_html__( 'What do you currently do manually?', 'zenith-zoho-tools' ); ?>
									</label>

									<textarea
										id="zenith-zoho-automation-description"
										name="description"
										class="zenith-zoho-automation-finder__textarea"
										rows="6"
										required
										placeholder="<?php echo esc_attr__( 'When a new lead comes in, someone checks the website form, creates a CRM record, assigns it to a salesperson, sends an email and creates a follow-up task.', 'zenith-zoho-tools' ); ?>"
									></textarea>

									<p class="zenith-zoho-automation-finder__error"
										data-error-for="description" hidden></p>
								</div>

								<div class="zenith-zoho-automation-finder__examples">
									<p class="zenith-zoho-automation-finder__examples-label"
										id="zenith-zoho-automation-examples-label">
										<?php echo esc_html__( 'Examples', 'zenith-zoho-tools' ); ?>
									</p>

									<ul class="zenith-zoho-automation-finder__example-list">
										<?php foreach ( $examples as $example ) : ?>
											<li>
												<button type="button"
													class="zenith-zoho-automation-finder__example"
													data-action="example"
													data-example="<?php echo esc_attr( $example ); ?>">


													<span class="zenith-zoho-automation-finder__example-text">
														<?php echo esc_html( $example ); ?>
													</span>
												</button>
											</li>
										<?php endforeach; ?>
									</ul>
								</div>

								<div class="zenith-zoho-automation-finder__actions zenith-zoho-automation-finder__actions--left">
    <button type="submit"
        class="zenith-zoho-automation-finder__btn zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
        data-action="find">
        <?php echo esc_html__( 'Find Automation Opportunities', 'zenith-zoho-tools' ); ?>
    </button>

    <p class="zenith-zoho-automation-finder__time-note">
        <?php echo esc_html__( 'Takes approximately 60 seconds', 'zenith-zoho-tools' ); ?>
    </p>
</div>

							</form>
						</div>

						<div class="zenith-zoho-automation-finder__panel"
    data-panel="questions" hidden>

	<div class="zenith-zoho-tool__assessment-progress"
    role="progressbar"
    aria-valuemin="0"
    aria-valuemax="100"
    aria-valuenow="0"
    data-progress
>
    <div class="zenith-zoho-tool__assessment-progress-heading">
        <p class="zenith-zoho-tool__assessment-progress-kicker">
            <?php echo esc_html__( 'YOUR ASSESSMENT', 'zenith-zoho-tools' ); ?>
        </p>

        <p class="zenith-zoho-tool__assessment-step"
            data-step-label></p>
    </div>

    <div class="zenith-zoho-tool__assessment-progress-track">
        <div class="zenith-zoho-tool__assessment-progress-bar"
            data-progress-bar></div>
    </div>
</div>

    <div class="zenith-zoho-automation-finder__questions"
        data-questions></div>

    <p class="zenith-zoho-automation-finder__error"
        data-error-for="questions" hidden></p>

    <div class="zenith-zoho-automation-finder__question-actions">

        <div class="zenith-zoho-automation-finder__question-nav">
            <button type="button"
                class="zenith-zoho-automation-finder__ghost"
                data-action="back">
                <?php echo esc_html__( 'Back', 'zenith-zoho-tools' ); ?>
            </button>

            <button type="button"
                class="zenith-zoho-automation-finder__ghost"
                data-action="skip">
                <?php echo esc_html__( 'Skip', 'zenith-zoho-tools' ); ?>
            </button>
        </div>

        <button type="button"
            class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
            data-action="continue">
            <?php echo esc_html__( 'Continue', 'zenith-zoho-tools' ); ?>
        </button>

    </div>

</div>

						<!-- Assessment results -->
						<div class="zenith-zoho-automation-finder__panel"
							data-panel="result" hidden>

							<div aria-live="polite" data-result-live>

								<p class="zenith-zoho-automation-finder__eyebrow">
									<?php echo esc_html__( 'Your automation opportunities', 'zenith-zoho-tools' ); ?>
								</p>

								<h2 class="zenith-zoho-automation-finder__heading"
									id="zenith-zoho-automation-result-heading"
									tabindex="-1"
									data-result-heading></h2>

								<p class="zenith-zoho-automation-finder__intro"
									data-result-support>
									<?php echo esc_html__( 'These are potential candidates based on what you described. They are not a confirmation that a specific build is already possible.', 'zenith-zoho-tools' ); ?>
								</p>

								<div class="zenith-zoho-automation-finder__workload"
									data-result-workload hidden></div>

								<div class="zenith-zoho-automation-finder__notes"
									data-result-notes hidden></div>

								<div class="zenith-zoho-automation-finder__opportunities"
									data-result-opportunities></div>

								<div class="zenith-zoho-automation-finder__services"
									data-result-services hidden></div>

								<p class="zenith-zoho-automation-finder__disclaimer"
									data-result-disclaimer></p>
							</div>

							<div class="zenith-consultation" data-consultation-mount></div>

							<div class="zenith-zoho-automation-finder__result-cta-actions">

    <a class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
        data-action="book"
        href="<?php echo esc_url( $booking ); ?>"
        target="_blank"
        rel="noopener noreferrer">
        <?php echo esc_html__( 'Discuss My Automation Opportunities', 'zenith-zoho-tools' ); ?>
    </a>

    <button type="button"
        class="zenith-zoho-automation-finder__result-secondary"
        data-action="restart">
        <?php echo esc_html__( 'Start Again', 'zenith-zoho-tools' ); ?>
    </button>

    <a class="zenith-zoho-automation-finder__result-consultancy"
        href="<?php echo esc_url( $plans ); ?>">
        <?php echo esc_html__( 'View Zoho Consultancy Plans', 'zenith-zoho-tools' ); ?>
    </a>

</div>
						</div>

						<!-- Safe fallback -->
						<div class="zenith-zoho-automation-finder__panel"
							data-panel="fallback" hidden>

							<p class="zenith-zoho-automation-finder__intro"
								data-fallback-message></p>

							<div class="zenith-zoho-automation-finder__actions zenith-zoho-automation-finder__actions--center">

								<a class="zenith-zoho-automation-finder__btn zenith-zoho-tool__btn zenith-zoho-tool__btn--primary"
									data-action="book-fallback"
									href="<?php echo esc_url( $booking ); ?>"
									target="_blank"
									rel="noopener noreferrer">
									<?php echo esc_html__( 'Discuss My Automation Opportunities', 'zenith-zoho-tools' ); ?>
								</a>

								<button type="button"
									class="zenith-zoho-automation-finder__link-btn"
									data-action="restart">
									<?php echo esc_html__( 'Start Again', 'zenith-zoho-tools' ); ?>
								</button>

							</div>
						</div>

					</div>
				</div>
			</div>

			<noscript>
				<p class="zenith-zoho-automation-finder__noscript">
					<?php echo esc_html__( 'This assessment needs JavaScript. You can still book a consultation to talk through a manual process.', 'zenith-zoho-tools' ); ?>
					<a href="<?php echo esc_url( $booking ); ?>">
						<?php echo esc_html__( 'Discuss My Automation Opportunities', 'zenith-zoho-tools' ); ?>
					</a>
				</p>
			</noscript>

			<?php if ( $guide ) : ?>
				<?php echo $this->render_guide(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the method. ?>
			<?php endif; ?>

		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Supporting copy for the dedicated finder page. Not shown on embeds unless requested.
	 *
	 * @return string
	 */
	private function render_guide() {
		ob_start();
		?>
		<div class="zenith-zoho-automation-finder__guide">
			<h2 class="zenith-zoho-automation-finder__guide-heading"><?php echo esc_html__( 'What Zoho automation can cover', 'zenith-zoho-tools' ); ?></h2>
			<p>
				<?php echo esc_html__( 'Zoho automation is usually a fit when the same steps happen over and over: a lead is assigned, a follow-up is created, an invoice is raised, or a report is rebuilt from an export. Zoho CRM automation can cover record-triggered work such as assignments, tasks, and email notifications. Deluge is the scripting layer teams use when the path needs calculations or several updates in one go.', 'zenith-zoho-tools' ); ?>
			</p>
			<p>
				<?php echo esc_html__( 'Zoho Flow and Zoho integration work sit alongside that when information has to move between Zoho apps, or between Zoho and another system. A Zoho consultancy conversation is the right next step when you want someone to confirm which of those options fits the way your team actually works.', 'zenith-zoho-tools' ); ?>
			</p>
			<h2 class="zenith-zoho-automation-finder__guide-heading"><?php echo esc_html__( 'How this assessment works', 'zenith-zoho-tools' ); ?></h2>
			<ol class="zenith-zoho-automation-finder__guide-list">
				<li><?php echo esc_html__( 'You describe one manual process in everyday language. You do not need to know workflow, Deluge, or API terminology.', 'zenith-zoho-tools' ); ?></li>
				<li><?php echo esc_html__( 'A few follow-up questions cover the Zoho products involved, how often the work happens, and how manual it still is.', 'zenith-zoho-tools' ); ?></li>
				<li><?php echo esc_html__( 'You get a short list of potential automation opportunities, a likely Zoho approach, and a booking link if you want it reviewed.', 'zenith-zoho-tools' ); ?></li>
			</ol>
			<p class="zenith-zoho-automation-finder__disclaimer">
				<?php echo esc_html__( 'The result is an indicative assessment from your description. It is not a technical audit, and it does not promise a specific time saving.', 'zenith-zoho-tools' ); ?>
			</p>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * @param array $input Sanitized input.
	 * @return array
	 */
	public function analyze( array $input ) {
		return $this->get_analyzer()->analyze( $input );
	}

	/**
	 * @return Zenith_Automation_Analyzer_Interface
	 */
	public function get_analyzer() {
		$config   = apply_filters( 'zenith_zoho_automation_finder_config', $this->analyzer_config() );
		$analyzer = apply_filters( 'zenith_zoho_automation_analyzer', new Zenith_Rule_Based_Automation_Analyzer( is_array( $config ) ? $config : array() ) );
		if ( ! $analyzer instanceof Zenith_Automation_Analyzer_Interface ) {
			$analyzer = new Zenith_Rule_Based_Automation_Analyzer( is_array( $config ) ? $config : array() );
		}
		return $analyzer;
	}

	/**
	 * Merge saved workload assumptions onto the analyzer defaults.
	 *
	 * @return array
	 */
	private function analyzer_config() {
		$config   = Zenith_Rule_Based_Automation_Analyzer::default_config();
		$settings = $this->plugin->get_settings();
		$tool     = isset( $settings['tools']['automation_finder'] ) ? $settings['tools']['automation_finder'] : array();

		if ( ! empty( $tool['assumptions'] ) && is_array( $tool['assumptions'] ) ) {
			foreach ( $tool['assumptions'] as $key => $value ) {
				if ( isset( $config[ $key ] ) && is_numeric( $value ) ) {
					$config[ $key ] = $value + 0;
				}
			}
		}

		if ( ! empty( $tool['thresholds']['moderate'] ) ) {
			$config['threshold_moderate'] = (int) $tool['thresholds']['moderate'];
		}
		if ( ! empty( $tool['thresholds']['high'] ) ) {
			$config['threshold_high'] = (int) $tool['thresholds']['high'];
		}

		return $config;
	}
}
