<?php
/**
 * Checkout Ajax.
 *
 * @package CartFlows
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Global Checkout
 *
 * @since 1.0.0
 */
class Cartflows_Checkout_Ajax {

	/**
	 * Longest side, in pixels, of an image a shopper may upload at checkout.
	 *
	 * @var int
	 */
	const MAX_UPLOAD_IMAGE_SIDE = 8000;

	/**
	 * Most pixels (width x height) in an image a shopper may upload at checkout, all frames of an animation together.
	 *
	 * @var int
	 */
	const MAX_UPLOAD_IMAGE_PIXELS = 25000000;

	/**
	 * Most frames in an animated GIF or WebP a shopper may upload at checkout.
	 *
	 * @var int
	 */
	const MAX_UPLOAD_IMAGE_FRAMES = 1000;

	/**
	 * Bytes Imagick needs per pixel to re-encode a truecolor PNG with few colours; measured 28 on ImageMagick 7.1.1-15 Q16, rounded up.
	 *
	 * @var int
	 */
	const IMAGICK_PNG_BYTES_PER_PIXEL = 32;

	/**
	 * Most GIF blocks or WebP chunks read while counting frames: room for a few per frame.
	 *
	 * @var int
	 */
	const MAX_UPLOAD_IMAGE_BLOCKS = 4 * self::MAX_UPLOAD_IMAGE_FRAMES;

	/**
	 * Most checkout uploads one IP address may send in a clock hour.
	 *
	 * @var int
	 */
	const MAX_UPLOADS_PER_HOUR = 30;

	/**
	 * Option name prefix of the per-IP hourly upload counts.
	 *
	 * @var string
	 */
	const UPLOAD_COUNT_PREFIX = 'wcf_checkout_uploads_';

	/**
	 * Days a stored upload that no order uses is kept before the clean-up deletes it.
	 *
	 * @var int
	 */
	const UNUSED_UPLOAD_RETENTION_DAYS = 30;

	/**
	 * Action Scheduler hook that deletes stored uploads no order uses and old upload counts.
	 *
	 * @var string
	 */
	const CLEANUP_HOOK = 'cartflows_cleanup_checkout_uploads';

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
	 *  Constructor
	 */
	public function __construct() {

		/* Ajax Endpoint */
		add_filter( 'woocommerce_ajax_get_endpoint', array( $this, 'get_ajax_endpoint' ), 10, 2 );

		add_action( 'wp_ajax_wcf_woo_apply_coupon', array( $this, 'apply_coupon' ) );
		add_action( 'wp_ajax_nopriv_wcf_woo_apply_coupon', array( $this, 'apply_coupon' ) );

		add_action( 'wp_ajax_wcf_woo_remove_coupon', array( $this, 'remove_coupon' ) );
		add_action( 'wp_ajax_nopriv_wcf_woo_remove_coupon', array( $this, 'remove_coupon' ) );

		add_action( 'wp_ajax_wcf_woo_remove_cart_product', array( $this, 'wcf_woo_remove_cart_product' ) );
		add_action( 'wp_ajax_nopriv_wcf_woo_remove_cart_product', array( $this, 'wcf_woo_remove_cart_product' ) );

		add_action( 'wp_ajax_nopriv_wcf_check_email_exists', array( $this, 'check_email_exists' ) );
		add_action( 'wp_ajax_nopriv_wcf_woocommerce_login', array( $this, 'woocommerce_user_login' ) );

		add_action( 'wp_ajax_wcf_upload_checkout_file', array( $this, 'upload_checkout_file' ) );
		add_action( 'wp_ajax_nopriv_wcf_upload_checkout_file', array( $this, 'upload_checkout_file' ) );

		add_action( self::CLEANUP_HOOK, array( $this, 'cleanup_unused_uploads' ) );
	}

	/**
	 * Get ajax end points.
	 *
	 * @param string $endpoint_url end point URL.
	 * @param string $request end point request.
	 * @return string
	 */
	public function get_ajax_endpoint( $endpoint_url, $request ) {
		global $post;

		if ( ! empty( $post ) && ! empty( $_SERVER['REQUEST_URI'] ) ) {

			if ( _is_wcf_checkout_type() ) {

				$query_args = array();
				$url        = $endpoint_url;

				if ( mb_strpos( $endpoint_url, 'checkout', 0, 'utf-8' ) === false ) {

					if ( '' === $request ) {
						$query_args = array(
							'wc-ajax' => '%%endpoint%%',
						);
					} else {
						$query_args = array(
							'wc-ajax' => $request,
						);
					}

					// Same-origin request path only — a "//host" target would send wc_ajax_url off-site (Patchstack 39296).
					$url = esc_url( Cartflows_Helper::get_ajax_endpoint_base_path() );
				}

				$query_args['wcf_checkout_id'] = $post->ID;

				$endpoint_url = add_query_arg( $query_args, $url );
			}
		}

		return $endpoint_url;
	}

	/**
	 * Apply coupon on submit of custom coupon form.
	 */
	public function apply_coupon() {
		$response = '';

		if ( ! check_ajax_referer( 'wcf-apply-coupon', 'security', false ) ) {
			$response_data = array(
				'status' => false,
				'error'  => __( 'Nonce validation failed', 'cartflows' ),
			);
			wp_send_json_error( $response_data );
		}

		// Update the billing email before adding a coupon required for coupon conditions.
		$this->update_billing_email();

		ob_start();

		if ( ! empty( $_POST['coupon_code'] ) ) {
			$result = WC()->cart->add_discount( sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) );
		} else {
			wc_add_notice( WC_Coupon::get_generic_coupon_error( WC_Coupon::E_WC_COUPON_PLEASE_ENTER ), 'error' );
		}

		$response = array(
			'status' => $result,
			'msg'    => wc_print_notices( true ),
		);

		ob_clean(); // Clearing the uncessary echo HTML.
		wp_send_json( $response );

		die();
	}

	/**
	 * Remove coupon.
	 */
	public function remove_coupon() {
		check_ajax_referer( 'wcf-remove-coupon', 'security' );
		$coupon = isset( $_POST['coupon_code'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) : false;

		if ( empty( $coupon ) ) {
			echo "<div class='woocommerce-error'>" . esc_html__( 'Sorry there was a problem removing this coupon.', 'cartflows' ) . '</div>';
		} else {
			WC()->cart->remove_coupon( $coupon );
			echo "<div class='woocommerce-error'>" . esc_html__( 'Coupon has been removed.', 'cartflows' ) . '</div>';
		}
		wc_print_notices();
		wp_die();
	}

	/**
	 * Remove a cart item, naming only a product from the caller's own cart, found by its cart item key.
	 * The request's p_id is never resolved to a title, so other posts' titles can't be read (Patchstack 40701).
	 */
	public function wcf_woo_remove_cart_product() {
		check_ajax_referer( 'wcf-remove-cart-product', 'security' );
		$product_key = isset( $_POST['p_key'] ) ? sanitize_text_field( wp_unslash( $_POST['p_key'] ) ) : '';

		$needs_shipping = false;
		$is_order_bump  = false;
		$order_bump_id  = '';
		$cart_item      = array();

		if ( ! empty( $product_key ) ) {
			$cart_item = WC()->cart->get_cart_item( $product_key );

			if ( ! empty( $cart_item ) ) {

				// A CartFlows checkout product (not an order bump) may only be removed when its
				// own step enables cart editing. Without this guard an unauthenticated request
				// could drop a mandatory product and buy a discounted companion on its own
				// (checkout price-integrity bypass). Order bumps stay freely removable, and a
				// plain item that is not a CartFlows checkout product is left as before. The
				// step id is read from the item's own server-set metadata, never the request.
				$is_bump_item = ! empty( $cart_item['cartflows_bump'] );
				$step_id      = isset( $cart_item['wcf_product_data']['wcf_checkout_id'] ) ? absint( $cart_item['wcf_product_data']['wcf_checkout_id'] ) : 0;

				if ( ! $is_bump_item && $step_id > 0 && 'yes' !== wcf()->options->get_checkout_meta_value( $step_id, 'wcf-remove-product-field' ) ) {
					wp_send_json(
						array(
							'need_shipping' => false,
							'msg'           => "<div class='woocommerce-error'>" . esc_html__( 'This product cannot be removed.', 'cartflows' ) . '</div>',
							'is_order_bump' => false,
							'order_bump_id' => '',
						)
					);
				}

				WC()->cart->remove_cart_item( $product_key );
			} else {
				// A repeat click on an item this cart already removed still names and reports it; the property exists on every WC version.
				$removed_items = (array) WC()->cart->removed_cart_contents;
				$cart_item     = isset( $removed_items[ $product_key ] ) ? $removed_items[ $product_key ] : array();
			}
		}

		// Report an order bump so the front end unticks its checkbox.
		if ( isset( $cart_item['cartflows_bump'] ) && $cart_item['cartflows_bump'] ) {
			$is_order_bump = true;
			$order_bump_id = isset( $cart_item['ob_id'] ) ? $cart_item['ob_id'] : '';
		}

		if ( ! empty( $cart_item['product_id'] ) ) {
			$product_name = wp_strip_all_tags( get_the_title( absint( $cart_item['product_id'] ) ) );
			$msg          = "<div class='woocommerce-message'>" . esc_html( $product_name ) . esc_html__( ' has been removed.', 'cartflows' ) . '</div>';
		} else {
			$msg = "<div class='woocommerce-message'>" . esc_html__( 'Sorry there was a problem removing this product.', 'cartflows' ) . '</div>';
		}

		foreach ( WC()->cart->get_cart() as $cart_item_key => $values ) {
			if ( $values['data']->needs_shipping() ) {
				$needs_shipping = true;
				break;
			}
		}

		$response = array(
			'need_shipping' => $needs_shipping,
			'msg'           => $msg,
			'is_order_bump' => $is_order_bump,
			'order_bump_id' => $order_bump_id,
		);

		echo wp_json_encode( $response );
		wp_die();
	}

	/**
	 * Check email exist.
	 */
	public function check_email_exists() {

		check_ajax_referer( 'check-email-exist', 'security' );

		$email_address = isset( $_POST['email_address'] ) ? sanitize_email( wp_unslash( $_POST['email_address'] ) ) : false;

		$is_login_allowed = 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' );

		// Security: Only check email existence when the checkout login UX needs it.
		// Otherwise the boolean would leak registered emails for no UX benefit.
		$is_exist = $is_login_allowed && email_exists( $email_address );

		$response = array(
			'success'          => boolval( $is_exist ),
			'is_login_allowed' => $is_login_allowed,
			'msg'              => $is_exist ? __( 'Email Exist.', 'cartflows' ) : __( 'Email not exist', 'cartflows' ),
		);

		wp_send_json_success( $response );
	}

	/**
	 * Update billing email address before applying the coupon. This is used for coupon conditions.
	 *
	 * @return void
	 * @since 2.0.12
	 */
	public function update_billing_email() {

		if ( ! wcf()->is_woo_active ) {
			return;
		}

		if ( ! class_exists( 'Automattic\WooCommerce\Utilities\ArrayUtil' ) ) {
			return;
		}

		// Sanitize the billing email.
		$billing_email = ! empty( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : ''; //phpcs:ignore WordPress.Security.NonceVerification.Missing

		$billing_email = \Automattic\WooCommerce\Utilities\ArrayUtil::get_value_or_default(
			array(
				'billing_email' => $billing_email,
			),
			'billing_email' 
		);

		if ( is_string( $billing_email ) && is_email( $billing_email ) ) {
			wc()->customer->set_billing_email( $billing_email );
		}
	}

	/**
	 * Check email exist.
	 */
	public function woocommerce_user_login() {

		check_ajax_referer( 'woocommerce-login', 'security' );

		$response = array(
			'success' => false,
		);

		// wp_signon() accepts username or email via user_login; sanitize_email() would drop usernames.
		$user_login = isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '';
		$password   = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$creds = array(
			'user_login'    => $user_login,
			'user_password' => $password,
			'remember'      => false,
		);

		$user = wp_signon( $creds, false );

		if ( ! is_wp_error( $user ) ) {
			$response = array(
				'success' => true,
			);
		} else {
			// Mirror WC's process_login() so security plugins see the failure.
			do_action( 'woocommerce_login_failed' );
			// Generic error to prevent user enumeration.
			$response['error'] = __( 'Invalid username or password.', 'cartflows' );
		}

		wp_send_json_success( $response );
	}

	/**
	 * Handle checkout file upload via AJAX.
	 *
	 * @since 2.2.2
	 * @return void
	 */
	public function upload_checkout_file() {

		if ( ! check_ajax_referer( 'wcf-file-upload', 'security', false ) ) {
			wp_send_json_error(
				array( 'error' => __( 'Nonce validation failed.', 'cartflows' ) )
			);
		}

		// Security: this endpoint is nopriv, so bind every upload to a real checkout step's file field to prevent arbitrary writes.
		$checkout_id = empty( $_POST['checkout_id'] ) ? 0 : absint( $_POST['checkout_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$field_key   = empty( $_POST['field_key'] ) ? '' : sanitize_text_field( wp_unslash( $_POST['field_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! $this->is_valid_file_upload_field( $checkout_id, $field_key ) ) {
			wp_send_json_error(
				array( 'error' => __( 'This upload is not associated with a valid checkout file field.', 'cartflows' ) )
			);
		}

		if ( empty( $_FILES['wcf_checkout_file']['tmp_name'] ) ) {
			wp_send_json_error(
				array( 'error' => __( 'No file uploaded.', 'cartflows' ) )
			);
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$file = $_FILES['wcf_checkout_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing

		// A field posted as wcf_checkout_file[] arrives as arrays, which the string checks below cannot handle.
		if ( ! is_array( $file ) || ! is_string( $file['name'] ?? null ) || ! is_string( $file['tmp_name'] ?? null ) || ! is_numeric( $file['size'] ?? null ) ) {
			wp_send_json_error( array( 'error' => __( 'Invalid or corrupted file.', 'cartflows' ) ) );
		}

		if ( ! $this->reserve_upload_slot() ) {
			wp_send_json_error( array( 'error' => __( 'Too many files uploaded. Please try again later.', 'cartflows' ) ) );
		}

		// The daily clean-up also deletes old upload counts, so schedule it once a count exists.
		$this->schedule_cleanup();

		$file['name'] = sanitize_file_name( $file['name'] );
		$file['ext']  = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );

		$master_allowed = Cartflows_Helper::get_allowed_file_extensions();

		$restrictions = $this->get_field_restrictions();

		$allowed_extensions = empty( $restrictions['extensions'] )
			? $master_allowed
			: array_values( array_intersect( $master_allowed, $restrictions['extensions'] ) );

		if ( ! in_array( $file['ext'], $allowed_extensions, true ) ) {
			wp_send_json_error( array( 'error' => __( 'File type is not allowed.', 'cartflows' ) ) );
		}

		if ( (int) $file['size'] > $restrictions['max_size'] ) {
			wp_send_json_error( array( 'error' => __( 'File size exceeds the allowed limit.', 'cartflows' ) ) );
		}

		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], wp_get_mime_types() );

		if ( empty( $check['ext'] ) || $check['ext'] !== $file['ext'] ) {
			wp_send_json_error( array( 'error' => __( 'Invalid or corrupted file.', 'cartflows' ) ) );
		}

		// Re-encoding decodes the whole image, so a tiny file with huge dimensions could exhaust memory.
		if ( ! $this->is_image_size_allowed( $file['name'], $file['tmp_name'] ) ) {
			wp_send_json_error( array( 'error' => __( 'This image is too large. Please upload an image with smaller dimensions.', 'cartflows' ) ) );
		}

		$result = $this->move_uploaded_file( $file );

		wp_send_json_success(
			array(
				'success'  => true,
				'url'      => esc_url_raw( $result['url'] ),
				'filename' => sanitize_file_name( basename( $result['file'] ) ),
			)
		);
	}

	/**
	 * Whether an upload is small enough in pixels to re-encode safely.
	 *
	 * @since x.x.x
	 *
	 * @param string $name Sanitized file name, used to tell images from other files.
	 * @param mixed  $path Temporary path of the uploaded file.
	 * @return bool True for a non-image, or an image whose dimensions are readable and within the limits across all frames.
	 */
	private function is_image_size_allowed( $name, $path ) {

		$filetype = wp_check_filetype( $name );

		if ( empty( $filetype['type'] ) || 0 !== strpos( $filetype['type'], 'image/' ) ) {
			return true;
		}

		if ( ! is_string( $path ) ) {
			return false;
		}

		$size = wp_getimagesize( $path );

		if ( ! is_array( $size ) || empty( $size[0] ) || empty( $size[1] ) ) {
			return false;
		}

		$width  = (int) $size[0];
		$height = (int) $size[1];

		if ( $width > self::MAX_UPLOAD_IMAGE_SIDE || $height > self::MAX_UPLOAD_IMAGE_SIDE || $width * $height > self::MAX_UPLOAD_IMAGE_PIXELS ) {
			return false;
		}

		if ( $this->would_exceed_gd_memory( $width, $height, $filetype['type'] ) ) {
			return false;
		}

		if ( $this->would_exceed_imagick_png_memory( $path, $width, $height, $filetype['type'] ) ) {
			return false;
		}

		// The header gives only the first frame's size, but Imagick decodes every frame of an animated GIF or WebP.
		return $this->are_image_frames_allowed( $path, $filetype['type'] );
	}

	/**
	 * Whether GD would run out of memory re-encoding this image.
	 *
	 * @since x.x.x
	 *
	 * @param int    $width     Image width in pixels.
	 * @param int    $height    Image height in pixels.
	 * @param string $mime_type The image's MIME type.
	 * @return bool True when GD is the active editor and the image would not fit.
	 */
	private function would_exceed_gd_memory( $width, $height, $mime_type ) {

		$editor_class = _wp_image_editor_choose( array( 'mime_type' => $mime_type ) );

		if ( 'WP_Image_Editor_GD' !== $editor_class ) {
			return false;
		}

		wp_raise_memory_limit( 'image' );

		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

		// Unlimited or unreadable.
		if ( -1 === $limit || 0 === $limit ) {
			return false;
		}

		// GD stores every pixel as truecolor (4 bytes). JPEG needs ~5 bytes/pixel total; PNG/WebP need ~10 for alpha + compression overhead.
		$bytes_per_pixel = ( 'image/jpeg' === $mime_type ) ? 5 : 10;

		return $width * $height * $bytes_per_pixel > $limit - memory_get_usage( true );
	}

	/**
	 * Whether Imagick would run out of memory re-encoding this PNG.
	 *
	 * A truecolor PNG with few colours is written through a colour-reduction step that needs several copies of the pixels, and a refused write keeps its memory in the worker.
	 *
	 * @since x.x.x
	 *
	 * @param string $path      Temporary path of the uploaded file.
	 * @param int    $width     Image width in pixels.
	 * @param int    $height    Image height in pixels.
	 * @param string $mime_type The image's MIME type.
	 * @return bool True when Imagick is the active editor and the PNG would not fit in its memory cap.
	 */
	private function would_exceed_imagick_png_memory( $path, $width, $height, $mime_type ) {

		if ( 'image/png' !== $mime_type || ! class_exists( 'Imagick' ) ) {
			return false;
		}

		$editor_class = _wp_image_editor_choose( array( 'mime_type' => $mime_type ) );

		if ( ! is_string( $editor_class ) || ! is_a( $editor_class, 'WP_Image_Editor_Imagick', true ) ) {
			return false;
		}

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen -- Reads the header in place; WP_Filesystem has no partial reads.
		$header = false === $handle ? false : fread( $handle, 26 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fread -- Same header read.

		if ( false !== $handle ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fclose -- Same header read.
		}

		// Colour type is byte 25 of the header: only truecolor (2) and truecolor with alpha (6) need the extra copies.
		if ( is_string( $header ) && 26 === strlen( $header ) && ! in_array( ord( $header[25] ), array( 2, 6 ), true ) ) {
			return false;
		}

		// The caps are applied only for the re-encode, so read back what the re-encode will get after any policy.xml limit.
		$old_limits = $this->cap_imagick_resources();
		$cap        = min( Imagick::getResourceLimit( Imagick::RESOURCETYPE_MEMORY ), Imagick::getResourceLimit( Imagick::RESOURCETYPE_MAP ) );
		$this->restore_imagick_resources( $old_limits );

		return $width * $height * self::IMAGICK_PNG_BYTES_PER_PIXEL > $cap;
	}

	/**
	 * Whether a GIF or WebP stays within the frame and pixel limits across all its frames.
	 *
	 * Reads frame headers without decoding; stops as soon as a limit is passed.
	 *
	 * @since x.x.x
	 *
	 * @param string $path      Temporary path of the uploaded file.
	 * @param string $mime_type The image's MIME type, from its file name.
	 * @return bool True when the frame count, every frame's sides and all frames' pixels are within the limits.
	 */
	private function are_image_frames_allowed( $path, $mime_type ) {

		// Of the image types checkout accepts, only GIF and WebP hold more than one frame for Imagick; it reads a PNG as one.
		if ( 'image/gif' !== $mime_type && 'image/webp' !== $mime_type ) {
			return true;
		}

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen -- Reads headers in place; WP_Filesystem has no partial reads.

		if ( false === $handle ) {
			return false;
		}

		$frames = 0;
		$pixels = 0;

		try {
			$sizes = 'image/gif' === $mime_type ? $this->get_gif_frame_sizes( $handle ) : $this->get_webp_frame_sizes( $handle );

			foreach ( $sizes as $size ) {
				++$frames;
				$pixels += $size[0] * $size[1];

				if ( $frames > self::MAX_UPLOAD_IMAGE_FRAMES || $pixels > self::MAX_UPLOAD_IMAGE_PIXELS || $size[0] > self::MAX_UPLOAD_IMAGE_SIDE || $size[1] > self::MAX_UPLOAD_IMAGE_SIDE ) {
					return false;
				}
			}

			// False when the file has far more blocks than its frames need, which only a crafted file has.
			return (bool) $sizes->getReturn();
		} finally {
			fclose( $handle );
		}
	}

	/**
	 * Width and height of each frame of a GIF, read from the frame headers.
	 *
	 * @since x.x.x
	 *
	 * @param resource $handle File handle at the start of the GIF.
	 * @return Generator<int, array{0: int, 1: int}, mixed, bool> Returns false when the file has more blocks than the frame limit allows for.
	 */
	private function get_gif_frame_sizes( $handle ) {

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_read_fread -- Reads headers from the handle opened by the caller.
		$header = (string) fread( $handle, 13 );

		if ( 13 !== strlen( $header ) ) {
			return true;
		}

		$this->skip_gif_colour_table( $handle, ord( $header[10] ) );

		for ( $blocks = 1; ; $blocks++ ) {
			// A frame needs at most a few blocks, so many more means a file built to keep this loop busy.
			if ( $blocks > self::MAX_UPLOAD_IMAGE_BLOCKS ) {
				return false;
			}

			$block = (string) fread( $handle, 1 );

			if ( ',' === $block ) {
				// Image descriptor: left, top, width and height as 16-bit little-endian numbers, then flags.
				$descriptor = (string) fread( $handle, 9 );

				if ( 9 !== strlen( $descriptor ) ) {
					return true;
				}

				yield array( ord( $descriptor[4] ) | ( ord( $descriptor[5] ) << 8 ), ord( $descriptor[6] ) | ( ord( $descriptor[7] ) << 8 ) );

				$this->skip_gif_colour_table( $handle, ord( $descriptor[8] ) );

				// Skip the LZW minimum code size.
				fseek( $handle, 1, SEEK_CUR );
			} elseif ( '!' === $block ) {
				// Skip the extension label.
				fseek( $handle, 1, SEEK_CUR );
			} elseif ( '' === $block || ';' === $block ) {
				return true;
			} else {
				// Imagick skips bytes that start no block and keeps looking for frames, so do the same.
				$chunk = (string) fread( $handle, 8192 );

				if ( '' === $chunk ) {
					return true;
				}

				fseek( $handle, strcspn( $chunk, ',!;' ) - strlen( $chunk ), SEEK_CUR );
				continue;
			}

			// Skip the data sub-blocks; a zero length ends them.
			do {
				$length = (string) fread( $handle, 1 );
				$length = '' === $length ? 0 : ord( $length );
				fseek( $handle, $length, SEEK_CUR );
			} while ( $length > 0 );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_read_fread
	}

	/**
	 * Skip the colour table that a GIF header or image descriptor announces in its flags.
	 *
	 * @since x.x.x
	 *
	 * @param resource $handle File handle just after the header or descriptor.
	 * @param int      $flags  The flags byte.
	 * @return void
	 */
	private function skip_gif_colour_table( $handle, $flags ) {

		if ( $flags & 0x80 ) {
			fseek( $handle, 3 * ( 2 << ( $flags & 0x07 ) ), SEEK_CUR );
		}
	}

	/**
	 * Width and height of each frame of an animated WebP, read from its chunk headers.
	 *
	 * Each frame is counted at least at the canvas size; a still WebP yields nothing.
	 *
	 * @since x.x.x
	 *
	 * @param resource $handle File handle at the start of the WebP.
	 * @return Generator<int, array{0: int, 1: int}, mixed, bool> Returns false when the file has more chunks than the frame limit allows for.
	 */
	private function get_webp_frame_sizes( $handle ) {

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_read_fread -- Reads headers from the handle opened by the caller.
		$header = (string) fread( $handle, 12 );

		if ( 12 !== strlen( $header ) || 'RIFF' !== substr( $header, 0, 4 ) || 'WEBP' !== substr( $header, 8, 4 ) ) {
			return true;
		}

		$canvas_width  = 0;
		$canvas_height = 0;

		for ( $chunks = 1; ; $chunks++ ) {
			// A frame is one chunk, so many more means a file built to keep this loop busy.
			if ( $chunks > self::MAX_UPLOAD_IMAGE_BLOCKS ) {
				return false;
			}

			// Chunk header: a four-letter type and a 32-bit little-endian size; the data is padded to an even length.
			$chunk = (string) fread( $handle, 8 );

			if ( 8 !== strlen( $chunk ) ) {
				return true;
			}

			$type = substr( $chunk, 0, 4 );
			$size = $this->read_uint_le( substr( $chunk, 4, 4 ) );
			$read = 0;

			if ( 'VP8X' === $type || 'ANMF' === $type ) {
				// VP8X: flags, 3 reserved bytes, canvas width - 1, canvas height - 1. ANMF: x, y, width - 1, height - 1.
				$data = (string) fread( $handle, 12 );
				$read = strlen( $data );

				if ( 'VP8X' === $type && $read >= 10 ) {
					$canvas_width  = 1 + $this->read_uint_le( substr( $data, 4, 3 ) );
					$canvas_height = 1 + $this->read_uint_le( substr( $data, 7, 3 ) );
				} elseif ( 'ANMF' === $type && 12 === $read ) {
					yield array( max( $canvas_width, 1 + $this->read_uint_le( substr( $data, 6, 3 ) ) ), max( $canvas_height, 1 + $this->read_uint_le( substr( $data, 9, 3 ) ) ) );
				}
			}

			fseek( $handle, $size + ( $size % 2 ) - $read, SEEK_CUR );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_read_fread
	}

	/**
	 * Read an unsigned little-endian number of up to 4 bytes.
	 *
	 * @since x.x.x
	 *
	 * @param string $bytes The bytes, least significant first.
	 * @return int
	 */
	private function read_uint_le( $bytes ) {

		$value = 0;

		for ( $i = strlen( $bytes ) - 1; $i >= 0; $i-- ) {
			$value = ( $value << 8 ) | ord( $bytes[ $i ] );
		}

		return $value;
	}

	/**
	 * Resolve a checkout field from step meta, using the same accessors and gates as the renderer.
	 *
	 * @since 3.2.1
	 *
	 * @param int    $checkout_id Checkout step post ID.
	 * @param string $field_key   Billing/shipping field key.
	 * @return array|null The field definition when it is rendered on a checkout step, else null.
	 */
	private function get_upload_field( $checkout_id, $field_key ) {

		if ( empty( $checkout_id ) || empty( $field_key ) ) {
			return null;
		}

		// Must be a checkout step specifically (post type is shared across all step types).
		if ( CARTFLOWS_STEP_POST_TYPE !== get_post_type( $checkout_id ) || 'checkout' !== get_post_meta( $checkout_id, 'wcf-step-type', true ) ) {
			return null;
		}

		// Custom checkout fields must be enabled, mirroring the render path gate.
		if ( ! _is_wcf_meta_custom_checkout( $checkout_id ) ) {
			return null;
		}

		$field_type   = ( 0 === strpos( $field_key, 'shipping_' ) ) ? 'shipping' : 'billing';
		$saved_fields = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf_field_order_' . $field_type );

		if ( ! is_array( $saved_fields ) || empty( $saved_fields[ $field_key ] ) || ! is_array( $saved_fields[ $field_key ] ) ) {
			return null;
		}

		return $saved_fields[ $field_key ];
	}

	/**
	 * Confirm an upload targets a rendered checkout file field.
	 *
	 * @since 3.2.1
	 *
	 * @param int    $checkout_id Checkout step post ID.
	 * @param string $field_key   Billing/shipping field key.
	 * @return bool True when the field is an enabled file-upload field on a checkout step.
	 */
	private function is_valid_file_upload_field( $checkout_id, $field_key ) {

		$field = $this->get_upload_field( $checkout_id, $field_key );

		if ( null === $field || empty( $field['enabled'] ) ) {
			return false;
		}

		return isset( $field['type'] ) && 'file' === $field['type'];
	}

	/**
	 * Retrieve file size and type restrictions from field settings.
	 *
	 * @since 2.2.2
	 *
	 * @return array{max_size:int, extensions:string[]} Field-level upload restrictions.
	 */
	private function get_field_restrictions() {

		$max_size   = 5 * 1024 * 1024; // 5MB default
		$extensions = array();

		$field_key   = empty( $_POST['field_key'] ) ? '' : sanitize_text_field( wp_unslash( $_POST['field_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$checkout_id = empty( $_POST['checkout_id'] ) ? 0 : absint( $_POST['checkout_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$field = $this->get_upload_field( $checkout_id, $field_key );

		$custom_attributes = null === $field || empty( $field['custom_attributes'] ) || ! is_array( $field['custom_attributes'] )
			? array()
			: $field['custom_attributes'];

		if ( ! empty( $custom_attributes['file_size'] ) && is_scalar( $custom_attributes['file_size'] ) ) {
			$max_size = max( 1, absint( $custom_attributes['file_size'] ) ) * 1024 * 1024;
		}

		if ( ! empty( $custom_attributes['accepted_file_types'] ) ) {
			$extensions = $this->normalize_extension_list( $custom_attributes['accepted_file_types'] );
		}

		// The field's size setting has no upper bound, so never allow more than the server accepts.
		return array(
			'max_size'   => min( $max_size, (int) wp_max_upload_size() ),
			'extensions' => $extensions,
		);
	}

	/**
	 * Normalize accepted file types into a lowercase extension list.
	 *
	 * @since 2.2.2
	 *
	 * @param string $raw Raw accepted file types value.
	 * @return array Normalized extensions.
	 */
	private function normalize_extension_list( $raw ) {

		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}

		$extensions = array_map( 'strtolower', array_map( 'trim', explode( ',', $raw ) ) );
		
		return array_values( array_filter( $extensions ) );
	}

	/**
	 * Absolute path and URL of the protected checkout upload directory.
	 *
	 * @since 3.2.1
	 *
	 * @param array{basedir: string, baseurl: string}|null $upload_dir Uploads data to build on; null reads wp_upload_dir().
	 * @return array{path: string, url: string} Path and URL checkout uploads are stored under.
	 */
	private function get_checkout_upload_dir( $upload_dir = null ) {

		if ( ! is_array( $upload_dir ) ) {
			$upload_dir = wp_upload_dir();
		}

		return array(
			'path' => trailingslashit( $upload_dir['basedir'] ) . 'cartflows-checkout',
			'url'  => trailingslashit( $upload_dir['baseurl'] ) . 'cartflows-checkout',
		);
	}

	/**
	 * Point wp_handle_upload() at the protected checkout upload directory.
	 *
	 * @since 3.2.1
	 *
	 * @param array{path: string, url: string, subdir: string, basedir: string, baseurl: string, error: string|false} $dirs Upload directory data.
	 * @return array{path: string, url: string, subdir: string, basedir: string, baseurl: string, error: string|false}
	 */
	public function set_checkout_upload_dir( $dirs ) {

		// Build on the filter's own $dirs: calling wp_upload_dir() here re-runs this filter and recurses until PHP runs out of memory.
		$checkout_dir = $this->get_checkout_upload_dir( $dirs );

		$dirs['path']   = $checkout_dir['path'];
		$dirs['url']    = $checkout_dir['url'];
		$dirs['subdir'] = '';

		return $dirs;
	}

	/**
	 * Create the checkout upload directory with a deny-all .htaccess and an index.php.
	 *
	 * Security: this endpoint is nopriv and the files are shopper-supplied, so the directory
	 * that holds them must never execute or list what it contains.
	 *
	 * @since 3.2.1
	 *
	 * @return void
	 */
	private function protect_checkout_upload_dir() {

		$checkout_dir = $this->get_checkout_upload_dir();

		if ( ! wp_mkdir_p( $checkout_dir['path'] ) ) {
			return;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! WP_Filesystem() ) {
			return;
		}

		global $wp_filesystem;

		$htaccess = trailingslashit( $checkout_dir['path'] ) . '.htaccess';

		if ( ! $wp_filesystem->exists( $htaccess ) ) {
			$rules  = "# Generated by CartFlows - checkout uploads must never be executed or served as code.\n";
			$rules .= "<IfModule mod_php.c>\n\tphp_flag engine off\n</IfModule>\n";
			$rules .= "<IfModule mod_php7.c>\n\tphp_flag engine off\n</IfModule>\n";
			$rules .= "<IfModule mod_php8.c>\n\tphp_flag engine off\n</IfModule>\n";
			$rules .= "<FilesMatch \"\\.(?i:php|phar|phtml|php[0-9]|phps|pl|py|cgi|shtml)$\">\n";
			$rules .= "\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n";
			$rules .= "\t<IfModule !mod_authz_core.c>\n\t\tDeny from all\n\t</IfModule>\n";
			$rules .= "</FilesMatch>\n";

			$wp_filesystem->put_contents( $htaccess, $rules, FS_CHMOD_FILE );
		}

		$index = trailingslashit( $checkout_dir['path'] ) . 'index.php';

		if ( ! $wp_filesystem->exists( $index ) ) {
			$wp_filesystem->put_contents( $index, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
	}

	/**
	 * Re-encode an uploaded image so an appended payload cannot survive inside it.
	 *
	 * Security: a valid GIF or JPEG with PHP appended passes wp_check_filetype_and_ext();
	 * re-encoding keeps only the image data. An image that cannot be re-encoded is deleted.
	 *
	 * @since 3.2.1
	 *
	 * @param string $path Absolute path of the uploaded file.
	 * @return bool True when the stored file is safe to keep.
	 */
	private function reencode_uploaded_image( $path ) {

		$filetype = wp_check_filetype( $path );

		if ( empty( $filetype['type'] ) || 0 !== strpos( $filetype['type'], 'image/' ) ) {
			return true;
		}

		// Delete the stored file if the process dies mid-re-encode.
		$reencode_done = false;
		$cleanup_path  = $path;

		register_shutdown_function(
			static function () use ( $cleanup_path, &$reencode_done ) {
				if ( $reencode_done ) { // @phpstan-ignore if.alwaysFalse (by-reference; set to true after a successful re-encode)
					return;
				}
				$error = error_get_last();
				if ( $error && E_ERROR === $error['type'] && is_file( $cleanup_path ) ) {
					@unlink( $cleanup_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_unlink
				}
			}
		);

		// Cap Imagick so a crafted file that slipped past the PHP frame parser can't exhaust the worker's memory.
		$old_limits = $this->cap_imagick_resources();

		try {
			$editor = wp_get_image_editor( $path );

			if ( is_wp_error( $editor ) ) {
				wp_delete_file( $path );
				$reencode_done = true;
				return false;
			}

			$saved = $editor->save( $path );

			if ( is_wp_error( $saved ) ) {
				wp_delete_file( $path );
				$reencode_done = true;
				return false;
			}

			$reencode_done = true;
			return true;
		} finally {
			$this->restore_imagick_resources( $old_limits );
		}
	}

	/**
	 * Set Imagick resource limits for the checkout re-encode and return the previous values.
	 *
	 * @since x.x.x
	 *
	 * @return array<int, int> Previous limits keyed by resource type, empty when Imagick is unavailable.
	 */
	private function cap_imagick_resources() {

		if ( ! class_exists( 'Imagick' ) ) {
			return array();
		}

		$old = array(
			Imagick::RESOURCETYPE_MEMORY => Imagick::getResourceLimit( Imagick::RESOURCETYPE_MEMORY ),
			Imagick::RESOURCETYPE_MAP    => Imagick::getResourceLimit( Imagick::RESOURCETYPE_MAP ),
			Imagick::RESOURCETYPE_DISK   => Imagick::getResourceLimit( Imagick::RESOURCETYPE_DISK ),
		);

		// LISTLENGTH caps the number of images in a sequence; available since Imagick 3.4.0.
		if ( defined( 'Imagick::RESOURCETYPE_LISTLENGTH' ) ) {
			$old[ Imagick::RESOURCETYPE_LISTLENGTH ] = Imagick::getResourceLimit( Imagick::RESOURCETYPE_LISTLENGTH );
			Imagick::setResourceLimit( Imagick::RESOURCETYPE_LISTLENGTH, self::MAX_UPLOAD_IMAGE_FRAMES + 1 );
		}

		Imagick::setResourceLimit( Imagick::RESOURCETYPE_MEMORY, 512 * 1024 * 1024 );
		Imagick::setResourceLimit( Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024 );
		Imagick::setResourceLimit( Imagick::RESOURCETYPE_DISK, 1 );

		return $old;
	}

	/**
	 * Restore Imagick resource limits saved by cap_imagick_resources().
	 *
	 * @since x.x.x
	 *
	 * @param array<int, int> $old_limits Previous limits keyed by resource type.
	 * @return void
	 */
	private function restore_imagick_resources( $old_limits ) {

		foreach ( $old_limits as $type => $limit ) {
			Imagick::setResourceLimit( $type, $limit );
		}
	}

	/**
	 * Option name counting the current IP address's uploads in the current clock hour.
	 *
	 * @since x.x.x
	 *
	 * @return string
	 */
	private function get_upload_count_key() {

		// REMOTE_ADDR, not forwarded headers, so a shopper cannot reset the count by sending a different header.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders, WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR__

		return self::UPLOAD_COUNT_PREFIX . $this->get_upload_count_hour() . '_' . md5( $ip );
	}

	/**
	 * The current clock hour, zero-padded so count names sort by hour.
	 *
	 * @since x.x.x
	 *
	 * @return string
	 */
	private function get_upload_count_hour() {

		return sprintf( '%010d', (int) floor( time() / HOUR_IN_SECONDS ) );
	}

	/**
	 * Count this upload against the current IP address and say whether it is within the hourly limit.
	 *
	 * @since x.x.x
	 *
	 * @return bool False once the IP address has used every upload this hour allows.
	 */
	private function reserve_upload_slot() {

		/**
		 * Filters how many checkout uploads one IP address may send in a clock hour; 0 turns the limit off.
		 *
		 * @since x.x.x
		 *
		 * @param int $limit Uploads per hour.
		 */
		$limit = (int) apply_filters( 'cartflows_checkout_uploads_per_hour', self::MAX_UPLOADS_PER_HOUR );

		if ( $limit <= 0 ) {
			return true;
		}

		global $wpdb;

		$key = $this->get_upload_count_key();

		// One atomic statement adds this upload, so parallel requests cannot all read the same count and pass.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Parallel uploads may have added theirs too, so this can refuse slightly early but never lets more through.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return $count <= $limit;
	}

	/**
	 * Delete the upload counts of earlier hours.
	 *
	 * @since x.x.x
	 *
	 * @return void
	 */
	private function delete_old_upload_counts() {

		global $wpdb;

		// Count names sort by hour, so every name below the current hour's prefix belongs to an earlier hour.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s", $wpdb->esc_like( self::UPLOAD_COUNT_PREFIX ) . '%', self::UPLOAD_COUNT_PREFIX . $this->get_upload_count_hour() . '_' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Schedule the daily clean-up of unused uploads and old upload counts, if it is not scheduled yet.
	 *
	 * @since x.x.x
	 *
	 * @return void
	 */
	private function schedule_cleanup() {

		if ( ! function_exists( 'as_next_scheduled_action' ) || false !== as_next_scheduled_action( self::CLEANUP_HOOK ) ) {
			return;
		}

		as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::CLEANUP_HOOK, array(), 'cartflows' );
	}

	/**
	 * Delete stored uploads older than the retention period that no order points at, and earlier hours' upload counts.
	 *
	 * @since x.x.x
	 *
	 * @return void
	 */
	public function cleanup_unused_uploads() {

		$this->delete_old_upload_counts();

		$checkout_dir = $this->get_checkout_upload_dir();
		$files        = glob( trailingslashit( $checkout_dir['path'] ) . 'wcf_*' );

		if ( empty( $files ) ) {
			return;
		}

		/**
		 * Filters how many days a stored upload that no order uses is kept.
		 *
		 * @since x.x.x
		 *
		 * @param int $days Days to keep an unused upload.
		 */
		$days   = max( 1, (int) apply_filters( 'cartflows_checkout_upload_retention_days', self::UNUSED_UPLOAD_RETENTION_DAYS ) );
		$cutoff = time() - $days * DAY_IN_SECONDS;
		$used   = null;

		foreach ( $files as $file ) {

			if ( ! is_file( $file ) || filemtime( $file ) >= $cutoff ) {
				continue;
			}

			if ( null === $used ) {
				$used = $this->get_upload_names_used_by_orders();
			}

			if ( ! isset( $used[ wp_basename( $file ) ] ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * File names of stored uploads that any order meta (or other post meta) still points at.
	 *
	 * @since x.x.x
	 *
	 * @return array<string, bool> File names as keys.
	 */
	private function get_upload_names_used_by_orders() {

		global $wpdb;

		$like   = '%' . $wpdb->esc_like( '/cartflows-checkout/wcf_' ) . '%';
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$orders_meta = $wpdb->prefix . 'wc_orders_meta';

		if ( $orders_meta === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_meta ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$values = array_merge( $values, $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$orders_meta} WHERE meta_value LIKE %s", $like ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$names = array();

		foreach ( $values as $value ) {
			if ( is_string( $value ) && preg_match_all( '#/cartflows-checkout/(wcf_[A-Za-z0-9-]+\.[A-Za-z0-9]+)#', $value, $matches ) ) {
				foreach ( $matches[1] as $name ) {
					$names[ $name ] = true;
				}
			}
		}

		return $names;
	}

	/**
	 * Whether a URL points at a file the checkout upload stored.
	 *
	 * @since x.x.x
	 *
	 * @param string $url URL posted with the checkout form.
	 * @return bool True when the URL is in the checkout upload folder and the file exists there.
	 */
	public function is_checkout_upload_url( $url ) {

		$checkout_dir = $this->get_checkout_upload_dir();

		// Compare without the scheme, since the same upload can be posted back over http or https.
		$prefix = (string) preg_replace( '#^https?:#i', '', trailingslashit( $checkout_dir['url'] ) );
		$url    = (string) preg_replace( '#^https?:#i', '', $url );

		if ( '' === $url || 0 !== strpos( $url, $prefix ) ) {
			return false;
		}

		$name = substr( $url, strlen( $prefix ) );

		return 1 === preg_match( '/^wcf_[a-f0-9-]+\.[a-z0-9]+$/', $name ) && is_file( trailingslashit( $checkout_dir['path'] ) . $name );
	}

	/**
	 * Move the uploaded file into the WordPress uploads directory.
	 *
	 * @since 2.2.2
	 *
	 * @param array $file Normalized file data.
	 * @return array Upload result.
	 */
	private function move_uploaded_file( array $file ) {

		$this->protect_checkout_upload_dir();

		$checkout_dir = $this->get_checkout_upload_dir();
		$file['name'] = wp_unique_filename( $checkout_dir['path'], 'wcf_' . wp_generate_uuid4() . '.' . $file['ext'] );

		add_filter( 'upload_dir', array( $this, 'set_checkout_upload_dir' ) );

		try {
			$result = wp_handle_upload(
				$file,
				array(
					'test_form' => false,
					'mimes'     => wp_get_mime_types(),
				)
			);
		} finally {
			remove_filter( 'upload_dir', array( $this, 'set_checkout_upload_dir' ) );
		}

		if ( isset( $result['error'] ) ) {
			wp_send_json_error(
				array( 'error' => esc_html( $result['error'] ) )
			);
		}

		if ( ! $this->reencode_uploaded_image( $result['file'] ) ) {
			wp_send_json_error(
				array( 'error' => __( 'This image could not be processed. Please upload a different file.', 'cartflows' ) )
			);
		}

		return $result;
	}
}

/**
 *  Kicking this off by calling 'get_instance()' method
 */
Cartflows_Checkout_Ajax::get_instance();
