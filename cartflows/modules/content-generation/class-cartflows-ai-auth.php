<?php
/**
 * AI Authentication.
 *
 * @package cartflows
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * AI Authentication.
 *
 * @since x.x.x
 */
class Cartflows_Ai_Auth {

	/**
	 * Fields kept from the decrypted access key; anything else the portal sends is dropped.
	 *
	 * `account_ref` is the per-account secret sent as the token. v2 access keys carry no email.
	 *
	 * @since x.x.x
	 * @var string[]
	 */
	const ALLOWED_AUTH_FIELDS = array( 'account_ref' );

	/**
	 * User meta key for the keys of connect flows still in progress, one row per flow.
	 *
	 * @since x.x.x
	 * @var string
	 */
	const PENDING_KEY_META = '_cartflows_ai_pending_key';

	/**
	 * How long a connect flow's key is kept. The portal drops a flow after 10 minutes.
	 *
	 * @since x.x.x
	 * @var int
	 */
	const PENDING_KEY_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Most connect flows kept per user, e.g. a Connect click in several tabs.
	 *
	 * @since x.x.x
	 * @var int
	 */
	const MAX_PENDING_KEYS = 5;

	/**
	 * Member Variable
	 *
	 * @var object instance
	 */
	private static $instance;

	/**
	 * Encryption key.
	 *
	 * @since x.x.x
	 * @var string
	 */
	public $key;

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
	 *  Constructor
	 */
	public function __construct() {}

	/**
	 * Get Auth URL.
	 *
	 * @since x.x.x
	 * @param string $redirect_back Absolute URL the auth flow should return to. Falls back to the CartFlows dashboard.
	 * @return string|WP_Error
	 */
	public function get_auth_url( $redirect_back = '' ) {
		// A 32-character key for AES-256, kept on this site because v2 access keys don't carry it.
		$this->key = wp_generate_password( 32, false );

		if ( ! $this->remember_pending_key( $this->key ) ) {
			return new WP_Error( 'failed_to_store_key', __( 'Could not start the connection. Please try again.', 'cartflows' ) );
		}

		$default_redirect = admin_url( 'admin.php?page=cartflows' );

		// Only allow same-site URLs — the portal appends the access key here, so an external URL would leak it.
		$redirect_back = ! empty( $redirect_back ) ? wp_validate_redirect( $redirect_back, $default_redirect ) : $default_redirect;

		// "v" => 2 asks for a v2 access key: this key, a random IV, the account_ref and no email.
		$token_data = array(
			'redirect-back' => $this->sanitize_redirect_back( $redirect_back ),
			'key'           => $this->key,
			'site-url'      => site_url(),
			'nonce'         => wp_create_nonce( 'cartflows_ai_auth_nonce' ),
			'v'             => 2,
		);

		$encoded_token_data = wp_json_encode( $token_data );

		if ( empty( $encoded_token_data ) ) {
			return new WP_Error( 'failed_to_encode_token_data', __( 'Failed to encode the token data.', 'cartflows' ) );
		}

		return CARTFLOWS_SERVER_URL . 'auth/?token=' . base64_encode( $encoded_token_data );
	}

	/**
	 * Get Auth status: whether the site has a token to send.
	 *
	 * That is an account_ref, or an old connection's email until it reconnects (see needs_reconnect()).
	 *
	 * @since x.x.x
	 * @return bool
	 */
	public function get_auth_status() {
		return '' !== self::get_account_ref() || '' !== self::get_legacy_email();
	}

	/**
	 * The email from a connection saved before account_ref existed, or ''.
	 *
	 * The transition-only token: unused once the site holds an account_ref or was asked to reconnect.
	 *
	 * @since x.x.x
	 * @return string
	 */
	public static function get_legacy_email() {
		$auth = get_option( 'cartflows_auth', false );

		if ( ! is_array( $auth ) || ! empty( $auth['reconnect_required'] ) || '' !== self::get_account_ref() ) {
			return '';
		}

		$email = isset( $auth['user_email'] ) && is_string( $auth['user_email'] ) ? $auth['user_email'] : '';

		return is_email( $email ) ? $email : '';
	}

	/**
	 * The stored account_ref, or '' when there is none or it is malformed.
	 *
	 * Never send this to the browser: it is the credential the credit server accepts.
	 *
	 * @since x.x.x
	 * @return string
	 */
	public static function get_account_ref() {
		$auth = get_option( 'cartflows_auth', false );

		if ( ! is_array( $auth ) || ! isset( $auth['account_ref'] ) || ! self::is_valid_account_ref( $auth['account_ref'] ) ) {
			return '';
		}

		return $auth['account_ref'];
	}

	/**
	 * Whether the site was connected but has to reconnect.
	 *
	 * It holds an old email-only connection, or the credit server rejected its token.
	 *
	 * @since x.x.x
	 * @return bool
	 */
	public static function needs_reconnect() {
		$auth = get_option( 'cartflows_auth', false );

		return is_array( $auth ) && ! empty( $auth ) && '' === self::get_account_ref();
	}

	/**
	 * Drop the stored account_ref after the credit server rejected it.
	 *
	 * Only when it is the ref that was sent: a late answer for an older ref keeps a newer one.
	 *
	 * @since x.x.x
	 * @param string $rejected_ref The account_ref the rejected request sent.
	 * @return void
	 */
	public static function forget_account_ref( $rejected_ref ) {
		$auth = get_option( 'cartflows_auth', false );

		if ( ! is_array( $auth ) || ! isset( $auth['account_ref'] ) || ! is_string( $auth['account_ref'] ) || ! is_string( $rejected_ref ) ) {
			return;
		}

		if ( ! hash_equals( strtolower( $auth['account_ref'] ), strtolower( $rejected_ref ) ) ) {
			return;
		}

		unset( $auth['account_ref'] );

		// The marker keeps needs_reconnect() true, so the site shows "Reconnect" rather than "Connect".
		$auth['reconnect_required'] = true;

		update_option( 'cartflows_auth', $auth, false );
	}

	/**
	 * Stop sending the old connection's email after the credit server rejected it (its cutoff).
	 *
	 * The marker keeps the site on "Reconnect" rather than a first-time "Connect".
	 *
	 * @since x.x.x
	 * @return void
	 */
	public static function forget_legacy_email() {
		$auth = get_option( 'cartflows_auth', false );

		if ( ! is_array( $auth ) || ! isset( $auth['user_email'] ) ) {
			return;
		}

		unset( $auth['user_email'] );
		$auth['reconnect_required'] = true;

		update_option( 'cartflows_auth', $auth, false );
	}

	/**
	 * UUID v4, as the auth provider issues it.
	 *
	 * @since x.x.x
	 * @param mixed $value Candidate account_ref.
	 * @return bool
	 */
	public static function is_valid_account_ref( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $value );
	}

	/**
	 * Keep a connect flow's key for the current user until the portal answers.
	 *
	 * @since x.x.x
	 * @param string $key Key sent to the portal.
	 * @return bool
	 */
	private function remember_pending_key( $key ) {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return false;
		}

		// One row per flow: add_user_meta() never rewrites the others, so two Connect clicks at once keep both keys.
		$added = add_user_meta(
			$user_id,
			self::PENDING_KEY_META,
			array(
				'key'     => $key,
				'expires' => time() + self::PENDING_KEY_TTL,
			)
		);

		if ( false === $added ) {
			return false;
		}

		$this->prune_pending_keys( $user_id );

		return true;
	}

	/**
	 * Unexpired keys of the user's connect flows, oldest first.
	 *
	 * @since x.x.x
	 * @param int $user_id User ID.
	 * @return array<int, array{key: string, expires: int}>
	 */
	private function get_pending_keys( $user_id ) {
		$rows = get_user_meta( $user_id, self::PENDING_KEY_META, false );

		return array_values( array_filter( is_array( $rows ) ? $rows : array(), array( $this, 'is_live_pending_key' ) ) );
	}

	/**
	 * Delete expired rows, and the oldest rows beyond MAX_PENDING_KEYS.
	 *
	 * @since x.x.x
	 * @param int $user_id User ID.
	 * @return void
	 */
	private function prune_pending_keys( $user_id ) {
		$rows = get_user_meta( $user_id, self::PENDING_KEY_META, false );
		$kept = 0;

		foreach ( array_reverse( is_array( $rows ) ? $rows : array() ) as $row ) {
			if ( $kept < self::MAX_PENDING_KEYS && $this->is_live_pending_key( $row ) ) {
				++$kept;
				continue;
			}

			delete_user_meta( $user_id, self::PENDING_KEY_META, $row );
		}
	}

	/**
	 * Whether a pending key row is well formed and unexpired.
	 *
	 * @since x.x.x
	 * @param mixed $row User meta value.
	 * @return bool
	 */
	private function is_live_pending_key( $row ) {
		return is_array( $row ) && isset( $row['key'], $row['expires'] ) && is_string( $row['key'] ) && (int) $row['expires'] > time();
	}

	/**
	 * Save the account_ref from a v2 access key.
	 *
	 * The key is base64( IV . '::' . ciphertext ), decrypted only with a key this site kept, so the redirect URL does not reveal the ref.
	 *
	 * @since x.x.x
	 * @param string $data   Access key from the portal.
	 * @param string $key    Unused. Kept for backward compatibility; the key comes from the pending flows.
	 * @param string $method Encryption method. Default is AES-256-CBC.
	 * @return bool|WP_Error
	 */
	public function save_auth( $data, $key = '', $method = 'AES-256-CBC' ) {
		unset( $key );

		$data      = (string) $data;
		$remainder = strlen( $data ) % 4;

		// The redirect can drop a trailing "=", which the strict decode below would refuse.
		if ( 0 !== $remainder ) {
			$data .= str_repeat( '=', 4 - $remainder );
		}

		$decoded_data = base64_decode( $data, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		// if the data is not base64 encoded then return false.
		if ( empty( $decoded_data ) || false === strpos( $decoded_data, '::' ) ) {
			return new WP_Error( 'failed_to_decode', __( 'Failed to decode the access key.', 'cartflows' ) );
		}

		list( $iv, $encrypted ) = explode( '::', $decoded_data, 2 );

		// v2 keys carry a 16-byte IV. Anything else is an old v1 key, which this site no longer accepts.
		if ( strlen( $iv ) !== openssl_cipher_iv_length( $method ) ) {
			return new WP_Error( 'failed_to_decrypt', __( 'This connection link is out of date. Please connect again.', 'cartflows' ) );
		}

		$user_id              = get_current_user_id();
		$decrypted_data_array = null;
		$used_entry           = null;

		foreach ( $this->get_pending_keys( $user_id ) as $entry ) {
			$decrypted = openssl_decrypt( $encrypted, $method, $entry['key'], 0, $iv );
			$candidate = is_string( $decrypted ) && '' !== $decrypted ? json_decode( $decrypted, true ) : null;

			if ( is_array( $candidate ) && ! empty( $candidate ) ) {
				$decrypted_data_array = $candidate;
				$used_entry           = $entry;
				break;
			}
		}

		if ( null === $decrypted_data_array ) {
			return new WP_Error( 'failed_to_decrypt', __( 'This connection link has expired. Please connect again.', 'cartflows' ) );
		}

		// The nonce ties the answer to a flow this user started on this site.
		if ( empty( $decrypted_data_array['nonce'] ) || ! wp_verify_nonce( $decrypted_data_array['nonce'], 'cartflows_ai_auth_nonce' ) ) {
			return new WP_Error( 'nonce_verification_failed', __( 'Nonce verification failed.', 'cartflows' ) );
		}

		// Each flow answers once. Other open flows keep their keys.
		delete_user_meta( $user_id, self::PENDING_KEY_META, $used_entry );

		// Without an account_ref the account service is older than this version needs, so retrying won't help.
		if ( ! isset( $decrypted_data_array['account_ref'] ) || ! self::is_valid_account_ref( $decrypted_data_array['account_ref'] ) ) {
			return new WP_Error( 'no_account_ref', __( 'Your CartFlows account could not be connected because the CartFlows account service needs an update. Please try again later or contact support.', 'cartflows' ) );
		}

		// Extract is_subscribed value if present.
		$is_subscribed = false;
		if ( isset( $decrypted_data_array['is_subscribed'] ) ) {
			// Convert string 'true'/'false' to boolean if needed.
			if ( is_string( $decrypted_data_array['is_subscribed'] ) ) {
				$is_subscribed = 'true' === $decrypted_data_array['is_subscribed'];
			} else {
				$is_subscribed = (bool) $decrypted_data_array['is_subscribed'];
			}

			// Update the analytics option based on the preference.
			// Set 'yes' if opted in, empty string if not.
			$enable_contribution = $is_subscribed ? 'yes' : '';
			update_option( 'cartflows_usage_optin', $enable_contribution );

			// Remove is_subscribed from the decrypted data.
			unset( $decrypted_data_array['is_subscribed'] );
		}

		// Keep only the known fields; this replaces any older connection and the reconnect marker.
		$auth = array_intersect_key( $decrypted_data_array, array_flip( self::ALLOWED_AUTH_FIELDS ) );

		// Not autoloaded: the ref is a credential, so keep it out of the alloptions cache.
		update_option( 'cartflows_auth', $auth, false );

		// One-shot transient so the next admin page load can show a success banner.
		set_transient( 'cartflows_auth_connected_notice', 1, MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Restrict the redirect-back URL to the current admin host so a hijacked
	 * request can't bounce users to an arbitrary site after auth completes.
	 *
	 * @since x.x.x
	 * @param string $url Candidate redirect URL.
	 * @return string
	 */
	private function sanitize_redirect_back( $url ) {
		$default = admin_url( 'admin.php?page=cartflows' );

		if ( empty( $url ) || ! is_string( $url ) ) {
			return $default;
		}

		$candidate  = esc_url_raw( $url );
		$admin_host = wp_parse_url( admin_url(), PHP_URL_HOST );
		$url_host   = wp_parse_url( $candidate, PHP_URL_HOST );

		if ( '' === $candidate || $admin_host !== $url_host ) {
			return $default;
		}

		return $candidate;
	}

}

/**
 *  Kicking this off by calling 'get_instance()' method
 */
Cartflows_Ai_Auth::get_instance();
