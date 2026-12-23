<?php
/**
 * AI Initialization.
 *
 * @package cartflows
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * AI Initialization.
 *
 * @since x.x.x
 */
class Cartflows_Ai_Init {

	/**
	 * Member Variable
	 *
	 * @var object instance
	 */
	private static $instance;

	/**
	 *  Initiator
	 */
	public static function get_instance() {

		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
	
	/**
	 * Constructor
	 *
	 * @since x.x.x
	 */
	public function __construct() {
		if ( apply_filters( 'cartflows_ai_auth_enabled', true ) ) {
			include_once CARTFLOWS_DIR . 'modules/content-generation/class-cartflows-ai-utils.php';
			include_once CARTFLOWS_DIR . 'modules/content-generation/class-cartflows-ai-auth.php';
			include_once CARTFLOWS_DIR . 'modules/content-generation/class-cartflows-ai-api.php';

			add_action( 'admin_notices', array( $this, 'render_auth_connected_notice' ) );
			add_action( 'admin_notices', array( $this, 'render_reconnect_notice' ) );
			add_action( 'admin_post_cartflows_ai_reconnect', array( $this, 'handle_reconnect' ) );
			add_action( 'admin_post_cartflows_ai_reconnect_return', array( $this, 'handle_reconnect_return' ) );
		}
	}

	/**
	 * Ask the admin to reconnect: the site holds an old email-only connection, or its token was rejected.
	 *
	 * Shown on CartFlows and product screens.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function render_reconnect_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'Cartflows_Ai_Auth' ) || ! Cartflows_Ai_Auth::needs_reconnect() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ( false === strpos( (string) $screen->id, 'cartflows' ) && ! in_array( $screen->post_type, array( 'product', CARTFLOWS_FLOW_POST_TYPE, CARTFLOWS_STEP_POST_TYPE ), true ) ) ) {
			return;
		}

		// An email-only connection still works during the transition; a rejected one does not.
		$detail = '' !== Cartflows_Ai_Auth::get_legacy_email()
			? __( 'This site uses an older connection that CartFlows AI will stop accepting soon. It only takes a few seconds.', 'cartflows' )
			: __( 'AI features such as Auto Suggest are paused on this site until you do. It only takes a few seconds.', 'cartflows' );

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Reconnect your CartFlows account to keep using AI.', 'cartflows' ),
			esc_html( $detail ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cartflows_ai_reconnect' ), 'cartflows_ai_reconnect' ) ),
			esc_html__( 'Reconnect account', 'cartflows' )
		);
	}

	/**
	 * Start the connect flow from the reconnect notice.
	 *
	 * The portal sends the admin back to handle_reconnect_return(), which works in both admins.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function handle_reconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect the CartFlows account.', 'cartflows' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'cartflows_ai_reconnect' );

		$auth_url = Cartflows_Ai_Auth::get_instance()->get_auth_url( admin_url( 'admin-post.php?action=cartflows_ai_reconnect_return' ) );

		if ( is_wp_error( $auth_url ) ) {
			wp_die( esc_html( $auth_url->get_error_message() ) );
		}

		// The account portal lives on CARTFLOWS_SERVER_URL, another host, so wp_safe_redirect() would refuse it.
		wp_redirect( $auth_url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Save the access key the portal sends back after a reconnect, then open the CartFlows dashboard.
	 *
	 * Done in PHP, so it also works in the legacy admin, which does not load the AI app.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function handle_reconnect_return() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect the CartFlows account.', 'cartflows' ), '', array( 'response' => 403 ) );
		}

		// No form nonce: save_auth() decrypts only with a key this user kept and checks the nonce inside.
		$access_key = isset( $_GET['access_key'] ) ? sanitize_text_field( wp_unslash( $_GET['access_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$saved      = Cartflows_Ai_Auth::get_instance()->save_auth( $access_key );
		$dashboard  = admin_url( 'admin.php?page=cartflows' );

		if ( is_wp_error( $saved ) ) {
			wp_die(
				esc_html( $saved->get_error_message() ),
				esc_html__( 'CartFlows', 'cartflows' ),
				array(
					'response'  => 400,
					'link_url'  => esc_url( $dashboard ),
					'link_text' => esc_html__( 'Back to CartFlows', 'cartflows' ),
				)
			);
		}

		wp_safe_redirect( $dashboard );
		exit;
	}

	/**
	 * Render a one-shot success banner right after the account is connected.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function render_auth_connected_notice() {
		if ( ! get_transient( 'cartflows_auth_connected_notice' ) ) {
			return;
		}

		delete_transient( 'cartflows_auth_connected_notice' );

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html__( 'Your CartFlows account is now connected. Auto Suggest and related Pro features are ready to use.', 'cartflows' )
		);
	}
}

/**
 *  Kicking this off by calling 'get_instance()' method
 */
Cartflows_Ai_Init::get_instance();
