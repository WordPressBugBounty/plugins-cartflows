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
class CartFlows_Ai_Utils {

	/**
	 * Prefix that marks an account_ref token, so the credit server can tell it from a
	 * license key (both are UUIDs). The header value is base64( 'ref:' . account_ref ).
	 *
	 * @since x.x.x
	 * @var string
	 */
	const ACCOUNT_REF_TOKEN_PREFIX = 'ref:';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance;

	/**
	 *  Initiator
	 *
	 * @return self
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Get Credit System API URL.
	 *
	 * @return string API URL.
	 * @since x.x.x
	 */
	public static function get_credit_system_api_url() {
		if ( ! defined( 'CARTFLOWS_CREDIT_SERVER_API' ) ) {
			define( 'CARTFLOWS_CREDIT_SERVER_API', 'https://credits.startertemplates.com/' );
		}
		return trailingslashit( (string) CARTFLOWS_CREDIT_SERVER_API );
	}

	/**
	 * Get Auth Token.
	 *
	 * @since x.x.x
	 * @return string|WP_Error
	 */
	public function get_auth_token() {
		$account_ref = class_exists( 'Cartflows_Ai_Auth' ) ? Cartflows_Ai_Auth::get_account_ref() : '';

		if ( '' !== $account_ref ) {
			$token = self::ACCOUNT_REF_TOKEN_PREFIX . $account_ref;
		} else {
			// Transition only: an email-only connection sends the email until it reconnects or is refused.
			$token = class_exists( 'Cartflows_Ai_Auth' ) ? Cartflows_Ai_Auth::get_legacy_email() : '';
		}

		// Pro has a license-key filter for this, but does not load it yet (cartflows-pro#1575).
		$token = apply_filters( 'cartflows_content_generation_auth_token', $token );

		if ( empty( $token ) || is_wp_error( $token ) ) {
			return $this->get_no_token_error();
		}

		if ( ! is_string( $token ) ) {
			return new WP_Error( 'invalid_auth_token', __( 'Invalid authentication token format.', 'cartflows' ) );
		}

		return sanitize_text_field( $token );
	}

	/**
	 * The error returned when there is no token to send.
	 *
	 * The code stays `no_auth_token`, which callers already read as "not connected".
	 *
	 * @since x.x.x
	 * @return WP_Error
	 */
	private function get_no_token_error() {
		if ( class_exists( 'Cartflows_Ai_Auth' ) && Cartflows_Ai_Auth::needs_reconnect() ) {
			return new WP_Error( 'no_auth_token', __( 'Reconnect your CartFlows account to keep using AI.', 'cartflows' ) );
		}

		return new WP_Error( 'no_auth_token', __( 'No authentication token found. Please connect your account.', 'cartflows' ) );
	}

	/**
	 * Forget the token after the credit server answers `401 reconnect_required`.
	 *
	 * Only for a `ref:` token or the old email; a license key rejection or other error is ignored.
	 *
	 * @since x.x.x
	 * @param mixed  $response   Response from wp_remote_*().
	 * @param string $auth_token Token that was sent.
	 * @return void
	 */
	private function maybe_forget_rejected_token( $response, $auth_token ) {
		if ( ! is_array( $response ) || ! class_exists( 'Cartflows_Ai_Auth' ) || 401 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || ! isset( $body['code'] ) || 'reconnect_required' !== $body['code'] ) {
			return;
		}

		if ( 0 === strpos( $auth_token, self::ACCOUNT_REF_TOKEN_PREFIX ) ) {
			Cartflows_Ai_Auth::forget_account_ref( substr( $auth_token, strlen( self::ACCOUNT_REF_TOKEN_PREFIX ) ) );
			return;
		}

		$legacy_email = Cartflows_Ai_Auth::get_legacy_email();

		if ( '' !== $legacy_email && $legacy_email === $auth_token ) {
			Cartflows_Ai_Auth::forget_legacy_email();
		}
	}

	/**
	 * Send GET request to service.
	 *
	 * @since x.x.x
	 * @param string $route   API route.
	 * @param int    $timeout Request timeout in seconds.
	 * @return array<string, mixed>|WP_Error API response or WP_Error.
	 */
	public function send_get_request( $route, $timeout = 30 ) {
		$auth_token = $this->get_auth_token();

		if ( is_wp_error( $auth_token ) ) {
			return $auth_token;
		}

		if ( empty( $auth_token ) ) {
			return $this->get_no_token_error();
		}

		$url = $this->build_credit_system_url( $route );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_token = base64_encode( $auth_token );

		$args = array(
			'headers' => array(
				'X-Token'      => $encoded_token,
				'Content-Type' => 'application/json; charset=utf-8',
			),
			'timeout' => $timeout, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
		);

		if ( function_exists( 'vip_safe_wp_remote_get' ) ) {
			// Signature: vip_safe_wp_remote_get( $url, $fallback_value, $threshold, $timeout, $retry, $args ).
			// $args (with the auth headers) is the 6th argument; the function ignores $args['timeout']
			// and uses the 4th argument. An empty fallback keeps failures returning a WP_Error.
			$response = vip_safe_wp_remote_get( $url, '', 3, $timeout, 20, $args );
		} else {
			// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get
			$response = wp_remote_get( $url, $args );
		}

		$this->maybe_forget_rejected_token( $response, $auth_token );

		return $response;
	}

	/**
	 * Send API request to service.
	 *
	 * @since x.x.x
	 * @param array<string, mixed> $request_data Request data to send.
	 * @param string               $route        API route.
	 * @param int                  $timeout      Request timeout in seconds.
	 * @return array<string, mixed>|WP_Error API response or WP_Error.
	 */
	public function send_api_request( $request_data, $route, $timeout = 30 ) {
		$auth_token = $this->get_auth_token();

		if ( is_wp_error( $auth_token ) ) {
			return $auth_token;
		}

		if ( empty( $auth_token ) ) {
			return $this->get_no_token_error();
		}

		$url = $this->build_credit_system_url( $route );

		$body = wp_json_encode( $request_data );

		if ( false === $body ) {
			return new WP_Error( 'json_encode_error', __( 'Failed to encode request data to JSON.', 'cartflows' ) );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_token = base64_encode( $auth_token );

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'X-Token'      => $encoded_token,
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'    => $body,
				'timeout' => $timeout, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
			)
		);

		$this->maybe_forget_rejected_token( $response, $auth_token );

		return $response;
	}

	/**
	 * Build a normalized credit-system endpoint URL.
	 *
	 * @since 1.7.2
	 * @param string $route API route.
	 * @return string
	 */
	protected function build_credit_system_url( $route ) {
		$base  = self::get_credit_system_api_url();
		$route = ltrim( (string) $route, '/' );

		return $base . $route;
	}
}
