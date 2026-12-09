<?php
/**
 * Zoho Agent MCP Setup Planner — shortcode, assets, and plan orchestration.
 *
 * The planner does not connect to MCP servers or accept credentials.
 *
 * @package Zenith_Zoho_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Zenith_Zoho_Agent_Mcp_Planner {

	/**
	 * @var Zenith_Zoho_Tools
	 */
	private $plugin;

	const SHORTCODE = 'zenith_zoho_agent_mcp_planner';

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
			'zenith-zoho-agent-mcp-planner',
			ZENITH_ZOHO_TOOLS_URL . 'assets/css/zoho-agent-mcp-planner.css',
			array( 'zenith-zoho-tools-shared' ),
			ZENITH_ZOHO_TOOLS_VERSION
		);

		wp_register_script(
			'zenith-zoho-agent-mcp-planner',
			ZENITH_ZOHO_TOOLS_URL . 'assets/js/zoho-agent-mcp-planner.js',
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
		if ( ! $this->plugin->is_tool_enabled( 'agent_mcp_planner' ) ) {
			return;
		}

		$this->plugin->mark_shortcode_present( self::SHORTCODE );

		wp_enqueue_style( 'zenith-zoho-tools-shared' );
		wp_enqueue_style( 'zenith-zoho-agent-mcp-planner' );
		wp_enqueue_script( 'zenith-zoho-agent-mcp-planner' );

		wp_localize_script(
			'zenith-zoho-agent-mcp-planner',
			'zenithZohoAgentMcpPlanner',
			array(
				'restUrl'             => esc_url_raw( rest_url( 'zenith/v1/zoho-agent-mcp-planner' ) ),
				'restNonce'           => wp_create_nonce( 'wp_rest' ),
				'bookingUrl'          => esc_url_raw( $this->plugin->get_booking_url() ),
				'consultancyPlansUrl' => esc_url_raw( $this->plugin->get_consultancy_plans_url() ),
				'analyticsPrefix'     => $this->plugin->get_analytics_prefix( 'agent_mcp_planner' ),
				'analyticsEvents'     => Zenith_Agent_Mcp_Config::analytics_events(),
				'loadingMessages'     => Zenith_Agent_Mcp_Config::loading_messages(),
				'i18n'                => array(
					'create'           => __( 'Create My MCP Setup Plan →', 'zenith-zoho-tools' ),
					'continue'         => __( 'Continue', 'zenith-zoho-tools' ),
					'back'             => __( 'Back', 'zenith-zoho-tools' ),
					'skip'             => __( 'Skip', 'zenith-zoho-tools' ),
					'progress'         => __( 'Question %1$s of %2$s', 'zenith-zoho-tools' ),
					'loading'          => __( 'Building your MCP setup plan...', 'zenith-zoho-tools' ),
					'errorTitle'       => __( 'We couldn\'t build the MCP setup plan.', 'zenith-zoho-tools' ),
					'errorBody'        => __( 'Your information has not been lost. Please try again.', 'zenith-zoho-tools' ),
					'tryAgain'         => __( 'Try Again', 'zenith-zoho-tools' ),
					'startOver'        => __( 'Start Over', 'zenith-zoho-tools' ),
					'descriptionError' => __( 'Describe what you want the Zoho Agent to do. A sentence or two is enough.', 'zenith-zoho-tools' ),
					'otherLabel'       => __( 'Which system?', 'zenith-zoho-tools' ),
					'emptyTools'       => __( 'No MCP tools are recommended until the task is clearer.', 'zenith-zoho-tools' ),
					'none'             => __( 'None', 'zenith-zoho-tools' ),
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
		if ( ! $this->plugin->is_tool_enabled( 'agent_mcp_planner' ) ) {
			return '';
		}

		$this->enqueue_assets();
		$booking = $this->plugin->get_booking_url();
		$plans   = $this->plugin->get_consultancy_plans_url();
		$placeholder = "Example:\n\nI want an agent that can look up customer information in Zoho CRM, check invoices in Zoho Books, and create follow-up tasks for the sales team.\n\nOr:\n\nI want an agent that can answer questions about our CRM data but should not modify records.";

		ob_start();
		?>
		<section class="zenith-zoho-agent-mcp-planner zenith-zoho-tool" id="zenith-zoho-agent-mcp-planner" aria-labelledby="zenith-zoho-agent-mcp-heading" data-state="intro">
			<div class="zenith-zoho-agent-mcp-planner__shell zenith-zoho-tool__shell">
				<div class="zenith-zoho-agent-mcp-planner__panel" data-panel="intro">
					<p class="zenith-zoho-agent-mcp-planner__eyebrow"><?php echo esc_html__( 'Zoho Agent MCP Setup Planner', 'zenith-zoho-tools' ); ?></p>
					<h1 class="zenith-zoho-agent-mcp-planner__heading" id="zenith-zoho-agent-mcp-heading">
						<?php echo esc_html__( 'Plan a Secure MCP Setup for Your Zoho Agent', 'zenith-zoho-tools' ); ?>
					</h1>
					<p class="zenith-zoho-agent-mcp-planner__intro">
						<?php echo esc_html__( 'Tell us what you want your Zoho Agent to do. We\'ll help map the required MCP tools, permissions, data access, security controls, and configuration steps.', 'zenith-zoho-tools' ); ?>
					</p>
					<form class="zenith-zoho-agent-mcp-planner__form" novalidate>
						<div class="zenith-zoho-agent-mcp-planner__field">
							<label class="zenith-zoho-agent-mcp-planner__label" for="zenith-zoho-agent-mcp-description">
								<?php echo esc_html__( 'What do you want your Zoho Agent to do?', 'zenith-zoho-tools' ); ?>
							</label>
							<textarea
								id="zenith-zoho-agent-mcp-description"
								class="zenith-zoho-agent-mcp-planner__textarea"
								name="description"
								rows="8"
								maxlength="2000"
								required
								placeholder="<?php echo esc_attr( $placeholder ); ?>"
							></textarea>
							<p class="zenith-zoho-agent-mcp-planner__hint">
								<?php echo esc_html__( 'Describe the business task in plain language. You do not need to know MCP terminology.', 'zenith-zoho-tools' ); ?>
							</p>
							<p class="zenith-zoho-agent-mcp-planner__warning">
								<?php echo esc_html( Zenith_Agent_Mcp_Config::credential_warning() ); ?>
							</p>
							<p class="zenith-zoho-agent-mcp-planner__error" data-error-for="description" hidden role="alert"></p>
						</div>
						<div class="zenith-zoho-agent-mcp-planner__examples" role="group" aria-label="<?php echo esc_attr__( 'Example prompts', 'zenith-zoho-tools' ); ?>">
							<?php foreach ( Zenith_Agent_Mcp_Config::examples() as $example ) : ?>
								<button
									type="button"
									class="zenith-zoho-agent-mcp-planner__example"
									data-action="example"
									data-example-id="<?php echo esc_attr( $example['id'] ); ?>"
									data-example-text="<?php echo esc_attr( $example['text'] ); ?>"
								><?php echo esc_html( $example['label'] ); ?></button>
							<?php endforeach; ?>
						</div>
						<div class="zenith-zoho-agent-mcp-planner__actions zenith-zoho-agent-mcp-planner__actions--center">
							<button type="submit" class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="create">
								<?php echo esc_html__( 'Create My MCP Setup Plan →', 'zenith-zoho-tools' ); ?>
							</button>
						</div>
					</form>
				</div>

				<div class="zenith-zoho-agent-mcp-planner__panel" data-panel="analyzing" hidden>
					<div class="zenith-zoho-agent-mcp-planner__loading" aria-live="polite" aria-busy="true">
						<p class="zenith-zoho-agent-mcp-planner__loading-title" data-loading-title>
							<?php echo esc_html__( 'Building your MCP setup plan...', 'zenith-zoho-tools' ); ?>
						</p>
						<p class="zenith-zoho-agent-mcp-planner__loading-detail" data-loading-detail></p>
					</div>
				</div>

				<div class="zenith-zoho-agent-mcp-planner__panel" data-panel="questions" hidden>
					<p class="zenith-zoho-agent-mcp-planner__step" data-step-label></p>
					<p class="zenith-zoho-agent-mcp-planner__warning" data-notice hidden></p>
					<div class="zenith-zoho-agent-mcp-planner__questions" data-questions></div>
					<p class="zenith-zoho-agent-mcp-planner__error" data-error-for="question" hidden role="alert"></p>
					<div class="zenith-zoho-agent-mcp-planner__actions">
						<button type="button" class="zenith-zoho-agent-mcp-planner__ghost" data-action="back">
							<?php echo esc_html__( 'Back', 'zenith-zoho-tools' ); ?>
						</button>
						<button type="button" class="zenith-zoho-agent-mcp-planner__ghost" data-action="skip">
							<?php echo esc_html__( 'Skip', 'zenith-zoho-tools' ); ?>
						</button>
						<button type="button" class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="continue">
							<?php echo esc_html__( 'Continue', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>

				<div class="zenith-zoho-agent-mcp-planner__panel" data-panel="result" hidden>
					<p class="zenith-zoho-agent-mcp-planner__eyebrow"><?php echo esc_html__( 'Zoho Agent MCP Setup Planner', 'zenith-zoho-tools' ); ?></p>
					<h2 class="zenith-zoho-agent-mcp-planner__heading"><?php echo esc_html__( 'Your Zoho Agent MCP Setup Plan', 'zenith-zoho-tools' ); ?></h2>
					<p class="zenith-zoho-agent-mcp-planner__intro">
						<?php echo esc_html__( 'Based on your requirements, we\'ve mapped the proposed MCP capabilities, access boundaries, security controls, and implementation considerations.', 'zenith-zoho-tools' ); ?>
					</p>
					<div data-result aria-live="polite"></div>
					<div class="zenith-zoho-agent-mcp-planner__cta">
						<h3 class="zenith-zoho-agent-mcp-planner__section-title"><?php echo esc_html__( 'Need Help Implementing the MCP Setup?', 'zenith-zoho-tools' ); ?></h3>
						<p class="zenith-zoho-agent-mcp-planner__intro">
							<?php echo esc_html__( 'A Zenith consultant can review the Agent requirements, MCP architecture, permissions, authentication, and production configuration with you.', 'zenith-zoho-tools' ); ?>
						</p>
						<div class="zenith-zoho-agent-mcp-planner__actions zenith-zoho-agent-mcp-planner__actions--center">
							<a class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="book" href="<?php echo esc_url( $booking ); ?>" target="_blank" rel="noopener noreferrer">
								<?php echo esc_html__( 'Discuss My MCP Setup →', 'zenith-zoho-tools' ); ?>
							</a>
							<a class="zenith-zoho-agent-mcp-planner__secondary-link" href="<?php echo esc_url( $plans ); ?>">
								<?php echo esc_html__( 'View Zoho Consultancy Plans', 'zenith-zoho-tools' ); ?>
							</a>
							<button type="button" class="zenith-zoho-agent-mcp-planner__link-btn" data-action="restart">
								<?php echo esc_html__( 'Start Again', 'zenith-zoho-tools' ); ?>
							</button>
						</div>
					</div>
					<p class="zenith-zoho-agent-mcp-planner__disclaimer">
						<?php echo esc_html( Zenith_Agent_Mcp_Config::disclaimer() ); ?>
					</p>
				</div>

				<div class="zenith-zoho-agent-mcp-planner__panel" data-panel="error" hidden>
					<div aria-live="assertive" role="alert">
						<h2 class="zenith-zoho-agent-mcp-planner__heading"><?php echo esc_html__( 'We couldn\'t build the MCP setup plan.', 'zenith-zoho-tools' ); ?></h2>
						<p class="zenith-zoho-agent-mcp-planner__intro">
							<?php echo esc_html__( 'Your information has not been lost. Please try again.', 'zenith-zoho-tools' ); ?>
						</p>
					</div>
					<div class="zenith-zoho-agent-mcp-planner__actions zenith-zoho-agent-mcp-planner__actions--center">
						<button type="button" class="zenith-zoho-tool__btn zenith-zoho-tool__btn--primary" data-action="retry">
							<?php echo esc_html__( 'Try Again', 'zenith-zoho-tools' ); ?>
						</button>
						<button type="button" class="zenith-zoho-agent-mcp-planner__link-btn" data-action="restart">
							<?php echo esc_html__( 'Start Over', 'zenith-zoho-tools' ); ?>
						</button>
					</div>
				</div>
			</div>

			<div class="zenith-zoho-agent-mcp-planner__seo">
				<h2><?php echo esc_html__( 'Plan Your Zoho Agent MCP Configuration', 'zenith-zoho-tools' ); ?></h2>
				<p>
					<?php echo esc_html__( 'MCP can give AI agents structured access to business systems and actions. A useful implementation requires more than connecting a tool. The Agent needs carefully defined capabilities, permissions, authentication, data boundaries, confirmation policies, and monitoring.', 'zenith-zoho-tools' ); ?>
				</p>
				<p>
					<?php echo esc_html__( 'Zenith Innovations can help businesses plan and implement Zoho Agent and MCP-based workflows with an emphasis on practical architecture, controlled access, and maintainability.', 'zenith-zoho-tools' ); ?>
				</p>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Run the analyzer. The endpoint does not write WordPress data or call MCP.
	 *
	 * @param array $input Raw request data.
	 * @return array
	 */
	public function plan( array $input ) {
		$analyzer = $this->get_analyzer();
		return $analyzer->analyze( $input );
	}

	/**
	 * @return Zenith_Zoho_Agent_Mcp_Analyzer_Interface
	 */
	public function get_analyzer() {
		$analyzer = new Zenith_Rule_Based_Zoho_Agent_Mcp_Analyzer();
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'zenith_zoho_agent_mcp_analyzer', $analyzer );
			if ( $filtered instanceof Zenith_Zoho_Agent_Mcp_Analyzer_Interface ) {
				$analyzer = $filtered;
			}
		}
		return $analyzer;
	}
}
