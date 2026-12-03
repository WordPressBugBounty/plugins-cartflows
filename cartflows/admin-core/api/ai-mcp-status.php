<?php
/**
 * CartFlows AI / MCP status REST API controller.
 *
 * @package CartFlows
 */

namespace CartflowsAdmin\AdminCore\Api;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CartflowsAdmin\AdminCore\Api\ApiBase;
use CartflowsAdmin\AdminCore\Inc\AiMcp;

/**
 * Class AiMcpStatus: serves the AI & MCP tab's connection status on its own route, so the
 * plugin scan behind it runs only when that tab is open.
 *
 * @since 3.4.0
 */
class AiMcpStatus extends ApiBase {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = '/admin/ai-mcp/status/';

	/**
	 * Instance
	 *
	 * @access private
	 * @var AiMcpStatus|null Class object.
	 * @since 3.4.0
	 */
	private static $instance;

	/**
	 * Initiator
	 *
	 * @since 3.4.0
	 * @return object initialized object of class.
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register API routes.
	 *
	 * @since 3.4.0
	 * @return void
	 */
	public function register_routes() {

		register_rest_route(
			$this->get_api_namespace(),
			'/admin/ai-mcp/status/',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_status' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Return the AI / MCP connection status.
	 *
	 * @since 3.4.0
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response
	 */
	public function get_status( $request ) {
		return rest_ensure_response( AiMcp::get_status() );
	}

	/**
	 * Same access as the settings screen that shows this status.
	 *
	 * @since 3.4.0
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function permissions_check( $request ) {

		if ( ! current_user_can( 'cartflows_manage_settings' ) ) {
			return new \WP_Error( 'cartflows_rest_cannot_view', __( 'Sorry, you cannot view the AI & MCP status.', 'cartflows' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}
}
