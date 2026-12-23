<?php
/**
 * Checkout markup.
 *
 * @package CartFlows
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout Markup
 *
 * @since 1.0.0
 */
class Cartflows_Checkout_Markup {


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

		// Register early so get_value() returns URL-param values inside
		// WC_Checkout::initialize_checkout_fields(), which bakes the active
		// country into the state field definition on first call — potentially
		// before the wp action fires.
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'prefill_checkout_get_value' ), 10, 2 );

		/* Set is checkout flag */
		add_filter( 'woocommerce_is_checkout', array( $this, 'woo_checkout_flag' ), 9999 );

		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_checkout_fields' ), 10, 2 );

		// Keep a file field's posted value only when it is the URL of a stored checkout upload.
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'keep_only_stored_upload_urls' ) );

		/* Add order meta for payment gateways that use store api for checkout */
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'add_order_meta_for_store_api_checkout' ) );

		/* Show notice if cart is empty */
		add_action( 'cartflows_checkout_cart_empty', array( $this, 'display_woo_notices' ) );

		/* Checkout Shortcode */
		add_shortcode( 'cartflows_checkout', array( $this, 'checkout_shortcode_markup' ) );

		/* Preconfigured cart data */
		add_action( 'wp', array( $this, 'preconfigured_cart_data' ), 1 );

		/* Embed Checkout */
		add_action( 'wp', array( $this, 'shortcode_load_data' ), 999 );

		add_action( 'cartflows_add_before_main_section', array( $this, 'enable_logo_in_header' ) );

		add_action( 'cartflows_primary_container_bottom', array( $this, 'show_cartflows_copyright_message' ) );

		add_filter( 'woocommerce_login_redirect', array( $this, 'after_login_redirect' ), 9999, 2 );

		add_filter( 'global_cartflows_js_localize', array( $this, 'add_localize_vars' ) );

		add_filter( 'woocommerce_paypal_args', array( $this, 'modify_paypal_args' ), 10, 2 );

		add_filter( 'woocommerce_paypal_express_checkout_payment_button_data', array( $this, 'change_return_cancel_url' ), 10, 2 );

		add_filter( 'woocommerce_cart_item_name', array( $this, 'modify_order_review_item_summary' ), 10, 3 );

		add_action( 'woocommerce_before_calculate_totals', array( $this, 'custom_price_to_cart_item' ), 9999 );

		// Reject a checkout whose cart no longer matches the step's configured products,
		// so a cart tampered out of band cannot complete at a manipulated price.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout_products_integrity' ), 10, 2 );

		// POST /wc/store/v1/checkout never fires the classic validation hook above, so run the
		// same integrity check on the Store API's own cart-error hook, which blocks checkout.
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'validate_store_api_checkout_integrity' ), 10, 1 );

		add_action( 'init', array( $this, 'update_woo_actions_ajax' ), 10 );

		// In case of multiple checkout open at same time we are restoring the cart of specific checkout.
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'restore_cart_data' ) );

		// Change the shipping error messages text and UI.
		add_filter( 'woocommerce_shipping_may_be_available_html', array( $this, 'change_shipping_message_html' ) );
		add_filter( 'woocommerce_no_shipping_available_html', array( $this, 'change_shipping_message_html' ) );

		// Update the cart total price to display on button and on the mobile order view section.
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_updated_cart_price' ), 10, 1 );

		$this->gutenberg_editor_compatibility();

		if ( class_exists( '\Elementor\Plugin' ) ) {
			// Load the widgets.
			$this->elementor_editor_compatibility();
		}

		if ( class_exists( 'FLBuilder' ) ) {
			$this->bb_editor_compatibility();
		}

		$page_builder = Cartflows_Helper::get_common_setting( 'default_page_builder' );
		if ( Cartflows_Compatibility::is_bricks_enabled() && 'bricks-builder' === $page_builder ) {
			$this->bricks_editor_compatibility();
		}

		// Load Google Auto fill address fields actions.
		add_action( 'cartflows_checkout_scripts', array( $this, 'load_google_places_library' ) );
	}

	/**
	 * Enqueue Google Maps API js.
	 */
	public function load_google_places_library() {

		$auto_fields_settings = Cartflows_Helper::get_admin_settings_option( '_cartflows_google_auto_address', false, false );

		if ( empty( $auto_fields_settings['google_map_api_key'] ) ) {
			return;
		}

		global $post;

		$checkout_id = $post->ID;

		$is_autoaddress_enable = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-google-autoaddress' );

		if ( 'yes' === $is_autoaddress_enable ) {
			wp_enqueue_script(
				'wcf-google-places-api',
				'https://maps.googleapis.com/maps/api/js?key=' . $auto_fields_settings['google_map_api_key'] . '&libraries=places',
				array( 'wcf-checkout-template' ),
				CARTFLOWS_VER,
				true
			);

			wp_enqueue_script(
				'wcf-google-places',
				wcf()->utils->get_js_url( 'google-auto-fields' ),
				array( 'wcf-google-places-api' ),
				CARTFLOWS_VER,
				true
			);

			wp_localize_script(
				'wcf-google-places',
				'wcf_google_places',
				array(
					'show_errors' => current_user_can( 'cartflows_manage_settings' ),
					'i18n'        => array(
						'new_api_failed'    => __( 'CartFlows address autocomplete: Places API (New) is not enabled for this Google API key, so the legacy Places API is being used. Enable "Places API (New)" in Google Cloud Console. Google said:', 'cartflows' ),
						'auth_failed'       => __( 'CartFlows address autocomplete: Google rejected the API key. Check that the key is valid, billing is enabled and "Places API (New)" plus "Maps JavaScript API" are enabled.', 'cartflows' ),
						'new_api_missing'   => __( 'CartFlows address autocomplete: the loaded Google Maps JavaScript API does not include Places API (New), so the legacy Places API is being used.', 'cartflows' ),
						'request_failed'    => __( 'CartFlows address autocomplete: Google returned an error for the suggestions request:', 'cartflows' ),
						'suggestions_label' => __( 'Address suggestions', 'cartflows' ),
					),
				)
			);
		}
	}

	/**
	 * Restore the cart data on the checkout page.
	 */
	public function restore_cart_data() {

		global $post;

		$active_checkout = isset( $_COOKIE[ CARTFLOWS_ACTIVE_CHECKOUT ] ) ? intval( $_COOKIE[ CARTFLOWS_ACTIVE_CHECKOUT ] ) : false; // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE

		if ( $post && $post->ID && $active_checkout ) {

			$checkout_id = $post->ID;

			if ( $checkout_id !== $active_checkout ) {

				$user_key = WC()->session->get_customer_id();

				$cart_data = get_transient( 'wcf_user_' . $user_key . '_checkout_' . $checkout_id );

				if ( $cart_data ) {
					WC()->cart->empty_cart();

					foreach ( $cart_data as $key => $item ) {
						WC()->cart->add_to_cart( $item['product_id'], $item['quantity'], $item['variation_id'], $item['variation'], $item );
					}

					$expiration_time = 30;
					// Need to update the active checkout id.
					setcookie( CARTFLOWS_ACTIVE_CHECKOUT, $checkout_id, time() + $expiration_time * MINUTE_IN_SECONDS, '/', COOKIE_DOMAIN, CARTFLOWS_HTTPS, true ); //phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie

					// Prepare the cart data with cart item key. Need to update in product options.
					add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'prepare_required_cart_data' ), 10, 1 );

				}
			}
		}
	}

	/**
	 * Prepare the cart data on the checkout page.
	 *
	 * @param array $fragments woo ajax fragments.
	 */
	public function prepare_required_cart_data( $fragments ) {

		$cart = WC()->cart->get_cart();

		$cart_data = array();

		foreach ( $cart as $key => $data ) {
			$unique_id               = isset( $data['wcf_product_data'] ) && isset( $data['wcf_product_data']['unique_id'] ) ? $data['wcf_product_data']['unique_id'] : '';
			$cart_data[ $unique_id ] = $key;
		}

		$fragments['wcf_cart_data'] = $cart_data;

		return $fragments;
	}

	/**
	 * Remove login and registration actions.
	 */
	public function update_woo_actions_ajax() {
		add_action( 'cartflows_woo_checkout_update_order_review', array( $this, 'after_the_order_review_ajax_call' ) );

		if ( _is_wcf_doing_checkout_ajax() ) {
			add_filter( 'woocommerce_order_button_text', array( $this, 'place_order_button_text' ), 99, 1 );
		}
	}

	/**
	 * Call the actions after order review ajax call.
	 *
	 * @param string $post_data post data woo.
	 */
	public function after_the_order_review_ajax_call( $post_data ) {
		if ( isset( $post_data['_wcf_checkout_id'] ) ) {
			add_filter( 'woocommerce_order_button_text', array( $this, 'place_order_button_text' ), 99, 1 );
		}
	}

	/**
	 * Modify WooCommerce paypal arguments.
	 *
	 * @param array    $args argumenets for payment.
	 * @param WC_Order $order order data.
	 * @return array
	 */
	public function modify_paypal_args( $args, $order ) {
		$checkout_id = wcf()->utils->get_checkout_id_from_post_data();

		if ( ! $checkout_id ) {
			return $args;
		}

		// Set cancel return URL.
		$args['cancel_return'] = esc_url_raw( $order->get_cancel_order_url_raw( get_permalink( $checkout_id ) ) );

		return $args;
	}

	/**
	 * Elementor editor compatibility.
	 */
	public function elementor_editor_compatibility() {
		/* Add data */

		add_action(
			'cartflows_elementor_editor_compatibility',
			function ( $post_id, $elementor_ajax ) {

				add_action( 'cartflows_elementor_before_checkout_shortcode', array( $this, 'before_checkout_shortcode_actions' ) );
			},
			10,
			2
		);
	}

	/**
	 * Gutenburg editor compatibility.
	 */
	public function gutenberg_editor_compatibility() {
		/* Add data */

		add_action(
			'cartflows_gutenberg_editor_compatibility',
			function ( $post_id ) {

				add_action( 'cartflows_gutenberg_before_checkout_shortcode', array( $this, 'before_checkout_shortcode_actions' ) );
			},
			10,
			2
		);
	}

	/**
	 * Function for bb editor compatibility.
	 */
	public function bb_editor_compatibility() {
		/* Add data. */
		add_action(
			'cartflows_bb_editor_compatibility',
			function ( $post_id ) {
				add_action( 'cartflows_bb_before_checkout_shortcode', array( $this, 'before_checkout_shortcode_actions' ) );
			},
			10,
			1
		);
	}

	/**
	 * Function for bricks editor compatibility.
	 *
	 * @return void
	 */
	public function bricks_editor_compatibility() {
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form' );
		add_action( 'woocommerce_checkout_order_review', array( $this, 'display_custom_coupon_field' ) );
	}

	/**
	 * Change PayPal Express cancel URL.
	 *
	 * @param array  $data button data.
	 * @param string $page current page.
	 * @return array $data modified button data with new cancel url.
	 */
	public function change_return_cancel_url( $data, $page ) {
		global $post;

		if ( _is_wcf_checkout_type() ) {

			$checkout_id = $post->ID;

			if ( $checkout_id ) {

				// Change the default Cart URL with the CartFlows Checkout page.
				$data['cancel_url'] = esc_url_raw( get_permalink( $checkout_id ) );
			}
		}

		// Returing the modified data.
		return $data;
	}

	/**
	 * Modify order review section.
	 *
	 * @param string $product_name product name.
	 * @param object $cart_item cart item.
	 * @param string $cart_item_key cart item key.
	 * @return string
	 */
	public function modify_order_review_item_summary( $product_name, $cart_item, $cart_item_key ) {

		if ( wp_doing_ajax() && isset( $_GET['wcf_checkout_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			$checkout_id = _get_wcf_checkout_id();

			if ( ! $checkout_id ) {
				$checkout_id = isset( $_GET['wcf_checkout_id'] ) && ! empty( $_GET['wcf_checkout_id'] ) ? intval( wp_unslash( $_GET['wcf_checkout_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}

			if ( ! empty( $checkout_id ) ) {

				$is_remove_product_option = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-remove-product-field' );
				$show_product_image       = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-order-review-show-product-images' );

				$remove_label = '';
				$image        = '';

				if ( 'yes' === $is_remove_product_option ) {
					$remove_label = apply_filters(
						'woocommerce_cart_item_remove_link',
						sprintf(
							'<a href="#" rel="nofollow" class="wcf-remove-product cartflows-icon cartflows-circle-cross" data-id="%s" data-item-key="%s"></a>',
							esc_attr( $cart_item['product_id'] ),
							$cart_item_key
						),
						$cart_item_key
					);
				}

				if ( 'yes' === $show_product_image ) {

					// Get product object.
					$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );

					// Get product thumbnail.
					$thumbnail = $_product->get_image();

					// Add wrapper to image and add some css.
					$image = '<div class="wcf-product-thumbnail">' . $thumbnail . $remove_label . ' </div>';
					$image = apply_filters( 'cartflows_checkout_order_review_item_image', $image, $thumbnail, $remove_label, $cart_item, $checkout_id );
				} else {
					/**
					 * If no product image is enabled but remove_label is enabled
					 * then add the remove label outside image's div else blank will be added.
					*/
					$image = $remove_label;
				}

				$product_name = '<div class="wcf-product-image"> ' . $image . ' <div class="wcf-product-name">' . $product_name . '</div></div>';
			}
		}

		return apply_filters( 'cartflows_checkout_order_review_item_summary', $product_name, $cart_item );
	}

	/**
	 * Change order button text .
	 *
	 * @param string $button_text place order.
	 * @return string
	 */
	public function place_order_button_text( $button_text ) {
		$checkout_id = get_the_ID();
		//phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! $checkout_id && isset( Cartflows_Woo_Hooks::$ajax_data['_wcf_checkout_id'] ) ) {

			$checkout_id = intval( Cartflows_Woo_Hooks::$ajax_data['_wcf_checkout_id'] );
		}

		if ( ! $checkout_id && isset( $_GET['wcf_checkout_id'] ) ) {

			$checkout_id = intval( $_GET['wcf_checkout_id'] );
		}

		// Compatibility for Gutenebrg editor preview.
		if ( isset( $_REQUEST['cartflows_gb'] ) && isset( $_REQUEST['id'] ) ) {
			$checkout_id = intval( $_REQUEST['id'] );
		}

		if ( $checkout_id ) {

			$wcf_order_button_text = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-place-order-button-text' );

			if ( ! empty( $wcf_order_button_text ) ) {
				$button_text = $wcf_order_button_text;
			}

			if ( 'yes' === wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-place-order-button-price-display' ) ) {
				$button_text .= '&nbsp;&nbsp;' . wp_strip_all_tags( WC()->cart->get_total() );
			}
		}

		return $button_text;
		//phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Display all WooCommerce notices.
	 *
	 * @since 1.1.5
	 */
	public function display_woo_notices() {
		if ( null != WC()->session && function_exists( 'woocommerce_output_all_notices' ) ) {
			woocommerce_output_all_notices();
		}
	}

	/**
	 * Check for checkout flag
	 *
	 * @param bool $is_checkout is checkout.
	 *
	 * @return bool
	 */
	public function woo_checkout_flag( $is_checkout ) {
		if ( ! is_admin() ) {

			if ( _is_wcf_checkout_type() ) {

				$is_checkout = true;
			}
		}

		return $is_checkout;
	}

	/**
	 * Whether a post ID is a CartFlows checkout step (not merely a step post type).
	 *
	 * @since 3.2.1
	 *
	 * @param int $post_id Post ID to test.
	 * @return bool
	 */
	private function is_checkout_step( $post_id ) {
		return CARTFLOWS_STEP_POST_TYPE === get_post_type( $post_id ) && 'checkout' === get_post_meta( $post_id, 'wcf-step-type', true );
	}

	/**
	 * Resolve a checkout template candidate to a safe, includable path.
	 *
	 * Fail-closed: returns the real path only when the candidate is an existing
	 * `.php` file inside an allowed root (plugin, mu-plugin, or active/parent
	 * theme). The writable uploads dir is excluded by construction.
	 *
	 * @since 3.2.1
	 *
	 * @param mixed $candidate Filtered template value.
	 * @return string|false Real path to include, or false when it is not allowed.
	 */
	private function resolve_allowed_template( $candidate ) {

		if ( ! is_string( $candidate ) || '' === $candidate || ! file_exists( $candidate ) ) {
			return false;
		}

		$real_path = realpath( $candidate );

		if ( ! $real_path || 'php' !== strtolower( pathinfo( $real_path, PATHINFO_EXTENSION ) ) ) {
			return false;
		}

		$allowed_roots = array_filter(
			array_map(
				'realpath',
				array(
					WP_PLUGIN_DIR,
					defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '',
					get_stylesheet_directory(),
					get_template_directory(),
				)
			)
		);

		foreach ( $allowed_roots as $allowed_root ) {
			if ( 0 === strpos( $real_path, $allowed_root . DIRECTORY_SEPARATOR ) ) {
				return $real_path;
			}
		}

		return false;
	}

	/**
	 * Resolve the checkout template to include for a step.
	 *
	 * The `wcf-checkout-layout` meta is a layout slug, never a path. It is still
	 * passed to `cartflows_checkout_layout_template` as argument 1 so existing
	 * callbacks keep working, but when no callback replaces it the hardcoded
	 * default is used. A callback's return is honoured only when it resolves to a
	 * `.php` file inside an allowed root, so nothing writable can be included.
	 *
	 * @since 3.2.1
	 *
	 * @param int $checkout_id Checkout step post ID.
	 * @return array Template path to include, and whether an override was refused.
	 */
	private function resolve_checkout_template( $checkout_id ) {

		$template_default = CARTFLOWS_CHECKOUT_DIR . 'templates/embed/checkout-template-simple.php';

		$checkout_layout = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-layout' );

		// Back-compat: arg 1 stays the layout slug, arg 2 adds the checkout ID.
		$template_layout = apply_filters( 'cartflows_checkout_layout_template', $checkout_layout, $checkout_id );

		// Security: no callback replaced the slug, so there is no override - the meta is never used as a path.
		if ( $template_layout === $checkout_layout ) {
			$template_layout = $template_default;
		}

		$real_path = $this->resolve_allowed_template( $template_layout );

		if ( false !== $real_path ) {
			return array(
				'template' => $real_path,
				'rejected' => false,
			);
		}

		return array(
			'template' => $template_default,
			// A filter that returned a real file we refused to include is a misconfiguration worth surfacing.
			'rejected' => is_string( $template_layout ) && $template_layout !== $template_default && is_file( $template_layout ),
		);
	}

	/**
	 * Render checkout shortcode markup.
	 *
	 * @param array $atts attributes.
	 * @return string
	 */
	public function checkout_shortcode_markup( $atts ) {
		if ( ! function_exists( 'wc_print_notices' ) ) {
			$notice_out  = '<p class="woocommerce-notice">' . __( 'WooCommerce functions do not exist. If you are in an IFrame, please reload it.', 'cartflows' ) . '</p>';
			$notice_out .= '<button onClick="location.reload()">' . __( 'Click Here to Reload', 'cartflows' ) . '</button>';

			return $notice_out;
		}

		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts
		);

		$checkout_id = intval( $atts['id'] );

		// Security: an explicit `id` must resolve to a real checkout step, else it drives template inclusion for any post.
		if ( $checkout_id > 0 && ! $this->is_checkout_step( $checkout_id ) ) {
			$checkout_id = 0;
		}

		$show_checkout_demo = false;

		if ( is_admin() ) {

			$show_checkout_demo = apply_filters( 'cartflows_show_demo_checkout', false );

			if ( $show_checkout_demo && 0 === $checkout_id && isset( $_POST['id'] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Missing
				$demo_id     = intval( $_POST['id'] ); //phpcs:ignore WordPress.Security.NonceVerification.Missing
				$checkout_id = $this->is_checkout_step( $demo_id ) ? $demo_id : 0;
			}
		}
		if ( empty( $checkout_id ) ) {

			if ( ! _is_wcf_checkout_type() && false === $show_checkout_demo ) {

				$error_html  = '<h4>' . __( 'Checkout ID not found', 'cartflows' ) . '</h4>';
				$error_html .= '<p>' . sprintf(
					/* translators: %1$1s, %2$2s Link to article */
					__( 'It seems that this is not the CartFlows Checkout page where you have added this shortcode. Please refer to this %1$1sarticle%2$2s to know more.', 'cartflows' ),
					'<a href="' . esc_url( \Cartflows_Helper::get_kb_doc_link( 'https://cartflows.com/docs/resolve-checkout-id-not-found-error/' ) ) . '" target="_blank">',
					'</a>'
				) . '</p>';

				return $error_html;
			}

			global $post;

			$checkout_id = ! empty( $post ) ? intval( $post->ID ) : 0;
		}

		$output = '';

		ob_start();

		do_action( 'cartflows_checkout_form_before', $checkout_id );

		// Kept in scope because included templates have historically read it.
		$checkout_layout = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-layout' );

		$resolved_template = $this->resolve_checkout_template( $checkout_id );

		include $resolved_template['template'];

		$output .= ob_get_clean();

		if ( $resolved_template['rejected'] ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'The cartflows_checkout_layout_template filter must return a .php file inside a plugin, mu-plugin, or theme directory.', 'cartflows' ), '3.2.1' );
		}

		return Cartflows_Helper::escape_shortcode_brackets( $output );
	}

	/**
	 * Configure Cart Data.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function preconfigured_cart_data() {
		if ( is_admin() ) {
			return;
		}

		// Skip cart manipulation for order-pay pages as the order already exists.
		if ( is_checkout_pay_page() ) {
			return;
		}

		global $post, $wcf_step;

		if ( _is_wcf_checkout_type() ) {

			if ( wp_doing_ajax() ) {
				return;
			} else {

				$checkout_id = 0;
				$skip_cart   = false;

				if ( _is_wcf_checkout_type() ) {
					$checkout_id = $post->ID;
				}

				if ( $checkout_id && ( \Cartflows_Utils::get_instance()->is_step_disabled( $checkout_id ) || post_password_required( $checkout_id ) ) ) {
					return;
				}

				$store_checkout = \Cartflows_Helper::get_global_setting( '_cartflows_store_checkout' );

				$flow_id = wcf()->utils->get_flow_id_from_step_id( $checkout_id );

				if ( ! empty( $store_checkout ) && ( intval( $store_checkout ) === intval( $flow_id ) ) ) {

					if ( WC()->cart->is_empty() && ! isset( $_GET['wcf-add-to-cart'] ) && apply_filters( 'cartflows_checkout_show_empty_cart_notice', true ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
						wc_add_notice( __( 'Your cart is currently empty.', 'cartflows' ), 'error' );
					}

					$skip_cart = true;

					/**
					 * This action should/can be used to configure the cart of store checkout.
					 *
					 * @param int $checkout_id
					 * @hooked to wp action.
					 * @since 1.11.16
					 */
					do_action( 'cartflows_store_checkout_before_configure_cart', $checkout_id );
				}

				if ( ! apply_filters( 'cartflows_skip_configure_cart', $skip_cart, $checkout_id ) ) {

					do_action( 'cartflows_checkout_before_configure_cart', $checkout_id );

					$products = wcf()->utils->get_selected_checkout_products( $checkout_id );

					if ( wcf()->flow->is_flow_testmode( $flow_id ) && ( ! is_array( $products ) || empty( $products[0]['product'] ) ) ) {
						$products = $this->get_random_products();
					}

					if ( ! is_array( $products ) ) {
						return;
					}

					/* Empty the current cart */
					WC()->cart->empty_cart();

					if ( is_array( $products ) && empty( $products[0]['product'] ) && apply_filters( 'cartflows_checkout_show_empty_cart_notice', true ) ) {

						$a_start = '';
						$a_close = '';

						wc_add_notice(
							sprintf(
								/* translators: %1$1s, %2$2s Link to meta */
								__( 'No product is selected. Please select products from the %1$1scheckout meta settings%2$2s to continue.', 'cartflows' ),
								$a_start,
								$a_close
							),
							'error'
						);
						return;
					}

					/* Set customer session if not set */
					if ( ! is_user_logged_in() && WC()->cart->is_empty() ) {
						WC()->session->set_customer_session_cookie( true );
					}

					$cart_product_count = 0;
					$cart_key           = '';
					$products_new       = array();

					foreach ( $products as $index => $data ) {

						if ( ! isset( $data['product'] ) ) {
							continue;
						}

						/* Since 1.6.5 */
						if ( empty( $data['add_to_cart'] ) || 'no' === $data['add_to_cart'] ) {
							continue;
						}

						if ( apply_filters( 'cartflows_skip_other_products', false, $cart_product_count ) ) {
							break;
						}

						$product_id = $data['product'];
						$_product   = wc_get_product( $product_id );

						if ( ! empty( $_product ) ) {

							$quantity = 1;

							if ( isset( $data['quantity'] ) && ! empty( $data['quantity'] ) ) {
								$quantity = $data['quantity'];
							}

							$discount_type  = isset( $data['discount_type'] ) ? $data['discount_type'] : '';
							$discount_value = ! empty( $data['discount_value'] ) ? $data['discount_value'] : '';
							$_product_price = $_product->get_price(); // Removed the parameter as it was not required and was creating issue with MultiCurrency plugin.

							$custom_price = $this->calculate_discount( '', $discount_type, $discount_value, $_product_price );

							$cart_item_data = array(
								'wcf_product_data' => array(
									'unique_id'       => $data['unique_id'],
									'wcf_checkout_id' => $checkout_id,
									'wcf_flow_id'     => $flow_id,
								),
							);

							// Set the Product's custom price even if it is zero. Discount may have applied.
							if ( $custom_price >= 0 && '' !== $custom_price ) {

								$cart_item_data['custom_price'] = $custom_price;
							}

							if ( ! $_product->is_type( 'grouped' ) && ! $_product->is_type( 'external' ) ) {

								if ( $_product->is_type( 'variable' ) ) {

									$default_attributes = $_product->get_default_attributes();

									if ( ! empty( $default_attributes ) ) {

										foreach ( $_product->get_children() as $variation_id ) {

											$single_variation = new WC_Product_Variation( $variation_id );

											if ( $default_attributes == $single_variation->get_attributes() ) {
												$cart_key = WC()->cart->add_to_cart( $variation_id, $quantity, 0, array(), $cart_item_data );
												$cart_product_count++;
											}
										}
									} else {

										$product_childrens = $_product->get_children();

										$variation_product    = false;
										$variation_product_id = 0;

										foreach ( $product_childrens as $key => $v_id ) {

											$_var_product = wc_get_product( $v_id );

											if ( $_var_product && $_var_product->is_in_stock() && 'publish' === $_var_product->get_status() ) {
												$variation_product_id = $v_id;
												$variation_product    = $_var_product;
												break;
											}
										}

										if ( $variation_product ) {
											$_product_price = $variation_product->get_price();

											$custom_price = $this->calculate_discount( '', $discount_type, $discount_value, $_product_price );
											if ( ! empty( $custom_price ) ) {
												$cart_item_data['custom_price'] = $custom_price;
											}

											$cart_key = WC()->cart->add_to_cart( $variation_product_id, $quantity, 0, array(), $cart_item_data );
											$cart_product_count++;
										} else {
											echo '<p>' . esc_html__( 'Variations Not set', 'cartflows' ) . '</p>';
										}
									}
								} else {
									$cart_key = WC()->cart->add_to_cart( $product_id, $quantity, 0, array(), $cart_item_data );

									if ( false !== $cart_key ) {
										$cart_product_count++;
									}
								}
							} else {
								$wrong_product_notice = __( 'This product can\'t be purchased', 'cartflows' );
								wc_add_notice( $wrong_product_notice );
							}
						}

						$products_new[ $index ] = array(
							'cart_item_key' => $cart_key,
						);
					}

					/* Set checkout products data */
					wcf()->utils->set_selcted_checkout_products( $checkout_id, $products_new );

					/* Since 1.2.2 */
					do_action( 'cartflows_checkout_after_configure_cart', $checkout_id );
				}

				$this->set_active_checkout_cookie_data( $checkout_id );
			}
		}
	}

	/**
	 * Set the cookie to identify the active checkout.
	 *
	 * @param int $checkout_id Current page ID.
	 *
	 * @return void
	 */
	public function set_active_checkout_cookie_data( $checkout_id ) {

		$cart_data       = WC()->cart->get_cart();
		$expiration_time = 30;
		setcookie( CARTFLOWS_ACTIVE_CHECKOUT, $checkout_id, time() + $expiration_time * MINUTE_IN_SECONDS, '/', COOKIE_DOMAIN, CARTFLOWS_HTTPS, true ); //phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie

		$user_key = WC()->session->get_customer_id();

		set_transient( 'wcf_user_' . $user_key . '_checkout_' . $checkout_id, $cart_data, $expiration_time * MINUTE_IN_SECONDS );
	}

	/**
	 * Load shortcode data.
	 *
	 * @return void
	 */
	public function shortcode_load_data() {
		if ( _is_wcf_checkout_type() ) {

			add_action( 'wp_enqueue_scripts', array( $this, 'shortcode_scripts' ), 21 );

			add_action( 'wp_enqueue_scripts', array( $this, 'compatibility_scripts' ), 101 );

			$this->before_checkout_shortcode_actions();

			global $post;

			$checkout_id = $post->ID;

			do_action( 'cartflows_checkout_before_shortcode', $checkout_id );
		}
	}

	/**
	 * Render checkout ID hidden field.
	 *
	 * @return void
	 */
	public function before_checkout_shortcode_actions() {
		/* Show notices if cart has errors */
		add_action( 'woocommerce_cart_has_errors', 'woocommerce_output_all_notices' );

		// Outputting the hidden field in checkout page.
		add_action( 'woocommerce_after_order_notes', array( $this, 'checkout_shortcode_post_id' ), 99 );
		add_action( 'woocommerce_login_form_end', array( $this, 'checkout_shortcode_post_id' ), 99 );

		// Astra removes this actions so need to add it again.
		add_action( 'woocommerce_checkout_billing', array( WC()->checkout, 'checkout_form_billing' ) );
		add_action( 'woocommerce_checkout_shipping', array( WC()->checkout, 'checkout_form_shipping' ) );

		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form' );

		add_action( 'woocommerce_checkout_order_review', array( $this, 'display_custom_coupon_field' ) );

		add_filter( 'woocommerce_cart_totals_coupon_html', array( $this, 'remove_coupon_text' ) );

		add_filter( 'woocommerce_order_button_text', array( $this, 'place_order_button_text' ), 99, 1 );

		add_filter( 'woocommerce_checkout_fields', array( $this, 'checkout_fields_actions' ), 10, 1 );

		// Auto-check "Ship to a different address?" when shipping URL params are present,
		// so the pre-filled shipping fields are visible on page load.
		add_filter( 'woocommerce_ship_to_different_address_checked', array( $this, 'maybe_check_ship_to_different_address' ) );

		// Add file field type support.
		add_filter( 'woocommerce_form_field_file', array( $this, 'render_file_field' ), 10, 4 );

		$this->update_the_checkout_strings();
		$this->add_customized_shipping_section();
	}

	/**
	 * Render file upload field for checkout.
	 *
	 * @param string $field Field HTML.
	 * @param string $key Field key.
	 * @param array  $args Field arguments.
	 * @param string $value Field value.
	 * @return string
	 */
	public function render_file_field( $field, $key, $args, $value ) {

		$required    = ! empty( $args['required'] ) ? ' <abbr class="required">*</abbr>' : '';
		$label       = isset( $args['label'] ) ? $args['label'] : '';
		$label_class = ! empty( $args['label_class'] ) ? implode( ' ', $args['label_class'] ) : '';
		$field_class = ! empty( $args['class'] ) ? implode( ' ', $args['class'] ) : '';
		$validate    = ! empty( $args['required'] ) ? 'validate-required' : '';

		$attrs = isset( $args['custom_attributes'] ) && is_array( $args['custom_attributes'] )
			? $args['custom_attributes']
			: array();

		$max_size  = ! empty( $attrs['file_size'] ) ? absint( $attrs['file_size'] ) : 5;
		$raw_types = isset( $attrs['accepted_file_types'] ) ? $attrs['accepted_file_types'] : array();

		/**
		 * Master frontend allowlist
		 */
		$master_types = Cartflows_Helper::get_allowed_file_extensions();

		/**
		 * Normalize admin-restricted file types.
		 */
		$restricted = array();

		if ( ! empty( $raw_types ) ) {
			foreach ( (array) $raw_types as $item ) {
				if ( is_array( $item ) && isset( $item['value'] ) ) {
					$restricted[] = strtolower( trim( $item['value'] ) );
				} elseif ( is_string( $item ) ) {
					foreach ( array_map( 'trim', explode( ',', $item ) ) as $ext ) {
						if ( '' !== $ext ) {
							$restricted[] = strtolower( $ext );
						}
					}
				}
			}
		}

		$allowed_types = empty( $restricted )
			? $master_types
			: array_intersect( $master_types, $restricted );

		$accept_parts = array();

		foreach ( $allowed_types as $ext ) {
			$accept_parts[] = '.' . ltrim( $ext, '.' );
		}

		$accept_attr = implode( ',', $accept_parts );

		$field  = '<p class="form-row ' . esc_attr( $field_class . ' ' . $validate ) . '" id="' . esc_attr( $key ) . '_field">';
		$field .= '<label for="' . esc_attr( $key ) . '" class="woocommerce-form__label-for-file ' . esc_attr( $label_class ) . '">';
		$field .= wp_kses_post( $label ) . $required . '</label>';
		$field .= '<span class="woocommerce-input-wrapper wcf-file-input-wrapper">';
		$field .= '<input type="file"
			id="' . esc_attr( $key ) . '_file"
			class="wcf-checkout-file-input"
			data-field-key="' . esc_attr( $key ) . '"
			accept="' . esc_attr( $accept_attr ) . '"
			data-max-size="' . esc_attr( (string) $max_size ) . '" />';
		$field .= '<input type="hidden" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" class="wcf-checkout-file-url" value="' . esc_attr( $value ) . '" />';
		$field .= '<span class="wcf-file-error" id="' . esc_attr( $key ) . '_error"></span>';
		$field .= '</span></p>';

		return $field;
	}

	/**
	 * Add actions to introduced new customized shipping section for all checkout styles.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function add_customized_shipping_section() {

		add_action( 'woocommerce_checkout_after_customer_details', array( $this, 'add_custom_shipping_section' ), 10 );
	}

	/**
	 * Change checkout text.
	 */
	public function update_the_checkout_strings() {

		add_filter( 'cartflows_woo_billling_text', array( $this, 'update_billing_text' ), 10, 1 );
		add_filter( 'cartflows_woo_shipping_text', array( $this, 'update_shipping_text' ), 10, 1 );
		add_filter( 'cartflows_woo_customer_info_text', array( $this, 'update_customer_info_text' ), 10, 1 );
		add_filter( 'cartflows_woo_your_order_text', array( $this, 'update_your_order_text' ), 10, 1 );
		add_filter( 'cartflows_woo_payment_text', array( $this, 'update_payment_text' ), 10, 1 );
	}

	/**
	 * Change Payment text .
	 *
	 * @param string $text Payment.
	 * @return string
	 */
	public function update_payment_text( $text ) {

		$checkout_id = $this->get_checkout_id();

		if ( $checkout_id ) {

			$wcf_payment_text = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-payment-text' );
			if ( ! empty( $wcf_payment_text ) ) {
				$text = $wcf_payment_text;
			}
		}

		return $text;
	}

	/**
	 * Change Your order text.
	 *
	 * @param string $text Your order.
	 * @return string
	 */
	public function update_your_order_text( $text ) {

		$checkout_id = $this->get_checkout_id();

		if ( $checkout_id ) {

			$wcf_your_order_text = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-your-order-text' );
			if ( ! empty( $wcf_your_order_text ) ) {
				$text = $wcf_your_order_text;
			}
		}

		return $text;
	}

	/**
	 * Change ship to diff address text .
	 *
	 * @param string $text ship to diff address.
	 * @return string
	 */
	public function update_shipping_text( $text ) {

		$checkout_id = $this->get_checkout_id();

		if ( $checkout_id ) {

			$wcf_shipping_details_text = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-shipping-details-text' );
			if ( ! empty( $wcf_shipping_details_text ) ) {
				$text = $wcf_shipping_details_text;
			}
		}

		return $text;
	}

	/**
	 * Change billing details text .
	 *
	 * @param string $text billing details.
	 * @return string
	 */
	public function update_billing_text( $text ) {

		$checkout_id = $this->get_checkout_id();

		if ( $checkout_id ) {

			$wcf_billing_details_text = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-billing-details-text' );

			if ( ! empty( $wcf_billing_details_text ) ) {
				$text = $wcf_billing_details_text;
			}
		}

		return $text;
	}

	/**
	 * Change customer information text .
	 *
	 * @param string $text customer information.
	 * @return string
	 */
	public function update_customer_info_text( $text ) {

		$checkout_id = $this->get_checkout_id();

		if ( $checkout_id ) {

			$wcf_customer_info_text = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-customer-info-text' );

			if ( ! empty( $wcf_customer_info_text ) ) {
				$text = $wcf_customer_info_text;
			}
		}

		return $text;
	}

	/**
	 * Get checkout id.
	 */
	public function get_checkout_id() {

		$checkout_id = get_the_ID();

		if ( ! $checkout_id && isset( Cartflows_Woo_Hooks::$ajax_data['_wcf_checkout_id'] ) ) {

			$checkout_id = intval( Cartflows_Woo_Hooks::$ajax_data['_wcf_checkout_id'] );
		}

		if ( ! $checkout_id && isset( $_GET['wcf_checkout_id'] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended

			$checkout_id = intval( $_GET['wcf_checkout_id'] ); //phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return $checkout_id;
	}

	/**
	 * Checkout fields actions.
	 *
	 * @param array $checkout_fields checkout fields.
	 * @since 1.10.0
	 */
	public function checkout_fields_actions( $checkout_fields ) {

		$checkout_fields = Cartflows_Checkout_Fields::get_instance()->add_three_column_layout_fields( $checkout_fields );

		$checkout_fields = $this->prefill_checkout_fields( $checkout_fields );

		return $checkout_fields;
	}

	/**
	 * Prefill the checkout fields if available in url.
	 *
	 * @param array $checkout_fields checkout fields array.
	 */
	public function prefill_checkout_fields( $checkout_fields ) {
		//phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( is_auto_prefill_checkout_fields_enabled() && ! empty( $_GET ) ) {

			$billing_fields  = isset( $checkout_fields['billing'] ) ? $checkout_fields['billing'] : array();
			$shipping_fields = isset( $checkout_fields['shipping'] ) ? $checkout_fields['shipping'] : array();

			foreach ( $billing_fields as $key => $field ) {
				$field_value = $this->get_url_prefill_value( $key );

				if ( ! empty( $field_value ) ) {
					$checkout_fields['billing'][ $key ]['default'] = $field_value;
				}
			}

			foreach ( $shipping_fields as $key => $field ) {
				$field_value = $this->get_url_prefill_value( $key );

				if ( ! empty( $field_value ) ) {
					$checkout_fields['shipping'][ $key ]['default'] = $field_value;
				}
			}

			// WC bakes the country into the state field definition during
			// initialize_checkout_fields(). If that ran before our early-registered
			// woocommerce_checkout_get_value filter could return the URL param country,
			// the wrong country's states would be used. Override it here.
			$billing_country = $this->get_url_prefill_value( 'billing_country' );

			$shipping_country = $this->get_url_prefill_value( 'shipping_country' );

			if ( $billing_country && isset( $checkout_fields['billing']['billing_state'] ) ) {
				$checkout_fields['billing']['billing_state']['country'] = $billing_country;
			}

			if ( $shipping_country && isset( $checkout_fields['shipping']['shipping_state'] ) ) {
				$checkout_fields['shipping']['shipping_state']['country'] = $shipping_country;
			}
		}

		return $checkout_fields;
		//phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Return URL param value for a checkout field so that it takes priority
	 * over saved customer/session data.
	 *
	 * WC_Checkout::get_value() checks this filter before falling back to the
	 * logged-in customer's saved address, so hooking here is the only reliable
	 * way to pre-fill fields for logged-in users via checkout links.
	 *
	 * @since x.x.x
	 * @param mixed  $value The current value (null = not yet set).
	 * @param string $input The field key (e.g. 'billing_first_name').
	 * @return mixed URL param value when present, original $value otherwise.
	 */
	public function prefill_checkout_get_value( $value, $input ) {
		// Only billing and shipping fields, the ones Checkout Links offer, may be taken from the URL.
		if ( ! is_auto_prefill_checkout_fields_enabled() || ( 0 !== strpos( $input, 'billing_' ) && 0 !== strpos( $input, 'shipping_' ) ) ) {
			return $value;
		}

		$prefill_value = $this->get_url_prefill_value( $input );

		return '' !== $prefill_value ? $prefill_value : $value;
	}

	/**
	 * Read a checkout field value from the URL for pre-filling.
	 *
	 * @since x.x.x
	 * @param string $key Checkout field key.
	 * @return string Sanitized value without square brackets, or an empty string when absent.
	 */
	private function get_url_prefill_value( $key ) {
		$value = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; //phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Brackets are dropped so a crafted link cannot plant a shortcode in the rendered form.
		return str_replace( array( '[', ']' ), '', $value );
	}

	/**
	 * Pre-check the "Ship to a different address?" checkbox when any shipping_*
	 * URL parameter has a value to pre-fill, so the pre-filled shipping fields are visible
	 * on page load instead of hidden inside the collapsed section.
	 *
	 * @since x.x.x
	 * @param int $checked 1 if the checkbox should be pre-checked, 0 otherwise.
	 * @return int
	 */
	public function maybe_check_ship_to_different_address( $checked ) {
		//phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( is_auto_prefill_checkout_fields_enabled() ) {
			foreach ( array_keys( $_GET ) as $key ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( 0 === strpos( $key, 'shipping_' ) && '' !== $this->get_url_prefill_value( $key ) ) {
					return 1;
				}
			}
		}
		//phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $checked;
	}

	/**
	 * Render checkout ID hidden field.
	 *
	 * @param array $checkout checkout session data.
	 * @return void
	 */
	public function checkout_shortcode_post_id( $checkout ) {
		global $post;

		$checkout_id = 0;

		if ( _is_wcf_checkout_type() ) {
			$checkout_id = $post->ID;
		}

		$flow_id = get_post_meta( $checkout_id, 'wcf-flow-id', true );

		echo '<input type="hidden" class="input-hidden _wcf_flow_id" name="_wcf_flow_id" value="' . intval( $flow_id ) . '">';
		echo '<input type="hidden" class="input-hidden _wcf_checkout_id" name="_wcf_checkout_id" value="' . intval( $checkout_id ) . '">';
	}

	/**
	 * Enqueue the script that saves and restores the checkout form, with the data it reads.
	 * The checkout and optin templates both depend on it.
	 *
	 * @since 3.4.0
	 * @return void
	 */
	public function enqueue_form_persistence() {
		wp_enqueue_script(
			'wcf-form-persistence',
			Cartflows_Utils::get_instance()->get_js_url( 'form-persistence' ),
			array( 'jquery' ),
			CARTFLOWS_VER,
			true
		);

		$allow_persistence = apply_filters( 'cartflows_allow_persistence', 'yes' );

		wp_localize_script(
			'wcf-form-persistence',
			'cartflows_form_persistence',
			array(
				'allow_persistence' => $allow_persistence,
				'login_token'       => 'yes' === $allow_persistence ? $this->get_login_token() : '',
				'url_prefill'       => is_auto_prefill_checkout_fields_enabled() ? 'yes' : 'no',
			)
		);
	}

	/**
	 * One-way token for the saved checkout form's owner: empty for guests.
	 * It changes with the user and the saved addresses, so an older browser copy is dropped.
	 *
	 * @since 3.4.0
	 * @return string
	 */
	public function get_login_token() {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		$user_id  = get_current_user_id();
		$customer = new WC_Customer( $user_id );

		// The edit context skips the view filters, which may change the address on each request.
		return wp_hash( 'cartflows_checkout_form|' . $user_id . '|' . wp_json_encode( array( $customer->get_billing( 'edit' ), $customer->get_shipping( 'edit' ) ) ) );
	}

	/**
	 * Load shortcode scripts.
	 *
	 * @return void
	 */
	public function shortcode_scripts() {
		wp_enqueue_style( 'wcf-checkout-template', wcf()->utils->get_css_url( 'checkout-template' ), '', CARTFLOWS_VER );

		$this->enqueue_form_persistence();

		wp_enqueue_script(
			'wcf-checkout-template',
			wcf()->utils->get_js_url( 'checkout-template' ),
			array( 'jquery', 'wcf-form-persistence' ),
			CARTFLOWS_VER,
			true
		);

		do_action( 'cartflows_checkout_scripts' );

		$checkout_dynamic_css = apply_filters( 'cartflows_checkout_enable_dynamic_css', true );

		if ( $checkout_dynamic_css ) {

			global $post;

			$checkout_id = $post->ID;

			$style = get_post_meta( $checkout_id, 'wcf-dynamic-css', true );

			$css_version = get_post_meta( $checkout_id, 'wcf-dynamic-css-version', true );

			// Regenerate the dynamic css only when key is not exist or version does not match.
			if ( empty( $style ) || CARTFLOWS_ASSETS_VERSION !== $css_version ) {
				$style = $this->generate_style();
				update_post_meta( $checkout_id, 'wcf-dynamic-css', wp_slash( $style ) );
				update_post_meta( $checkout_id, 'wcf-dynamic-css-version', CARTFLOWS_ASSETS_VERSION );
			}

			CartFlows_Font_Families::render_fonts( $checkout_id );

			wp_add_inline_style( 'wcf-checkout-template', $style );
		}
	}

	/**
	 * Load compatibility scripts.
	 *
	 * @return void
	 */
	public function compatibility_scripts() {
		global $post;

		$checkout_id = 0;

		if ( _is_wcf_checkout_type() ) {
			$checkout_id = $post->ID;
		}

		// Add DIVI Compatibility css if DIVI theme is enabled.
		if (
			Cartflows_Compatibility::get_instance()->is_divi_enabled() ||
			Cartflows_Compatibility::get_instance()->is_divi_builder_enabled( $checkout_id )
		) {
			wp_enqueue_style( 'wcf-checkout-template-divi', wcf()->utils->get_css_url( 'checkout-template-divi' ), '', CARTFLOWS_VER );
		}

		// Add Flatsome Compatibility css if Flatsome theme is enabled.
		if ( Cartflows_Compatibility::get_instance()->is_flatsome_enabled() ) {
			wp_enqueue_style( 'wcf-checkout-template-flatsome', wcf()->utils->get_css_url( 'checkout-template-flatsome' ), '', CARTFLOWS_VER );
		}

		// Add The7 Compatibility css if The7 theme is enabled.
		if ( Cartflows_Compatibility::get_instance()->is_the_seven_enabled() ) {
			wp_enqueue_style( 'wcf-checkout-template-the-seven', wcf()->utils->get_css_url( 'checkout-template-the-seven' ), '', CARTFLOWS_VER );
		}
	}

	/**
	 * Generate styles.
	 *
	 * @return string
	 */
	public function generate_style() {
		global $post;

		$checkout_id = 0;

		if ( _is_wcf_checkout_type() ) {
			$checkout_id = $post->ID;
		}

		/*Output css variable */
		$output = '';

		$flow_id                        = wcf()->utils->is_step_post_type() ? wcf()->utils->get_flow_id() : 0;
		$enable_design_setting          = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-enable-design-settings' );
		$enable_place_order_button_lock = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-place-order-button-lock' );

		if ( 'yes' === $enable_design_setting ) {

			$checkout_layout = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-layout' );

			$primary_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-primary-color' );

			$base_font_family = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-base-font-family' );

			$header_logo_width = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-header-logo-width' );

			$r = '';
			$g = '';
			$b = '';

			$field_tb_padding = '';
			$field_lr_padding = '';

			$field_heading_color  = '';
			$field_color          = '';
			$field_bg_color       = '';
			$field_border_color   = '';
			$field_label_color    = '';
			$submit_tb_padding    = '';
			$submit_lr_padding    = '';
			$hl_bg_color          = '';
			$field_input_size     = '';
			$box_border_color     = '';
			$section_bg_color     = '';
			$submit_button_height = '';
			$submit_color         = '';
			$submit_bg_color      = $primary_color;
			$submit_border_color  = $primary_color;

			$submit_hover_color        = '';
			$submit_bg_hover_color     = $primary_color;
			$submit_border_hover_color = $primary_color;

			$section_heading_color = '';

			$is_advance_option = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-advance-options-fields' );

			$button_font_family  = '';
			$button_font_weight  = '';
			$input_font_family   = '';
			$input_font_weight   = '';
			$heading_font_family = '';
			$heading_font_weight = '';
			$base_font_family    = $base_font_family;

			if ( 'yes' == $is_advance_option ) {

				/**
				 * Get Font Family and Font Weight weight values
				 */
				$section_bg_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-section-bg-color' );

				$heading_font_family   = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-heading-font-family' );
				$heading_font_weight   = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-heading-font-weight' );
				$section_heading_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-heading-color' );
				$button_font_family    = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-button-font-family' );
				$button_font_weight    = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-button-font-weight' );
				$input_font_family     = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-input-font-family' );
				$input_font_weight     = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-input-font-weight' );
				$field_tb_padding      = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-field-tb-padding' );
				$field_lr_padding      = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-field-lr-padding' );
				$field_input_size      = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-input-field-size' );

				$field_heading_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-field-heading-color' );

				$field_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-field-color' );

				$field_bg_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-field-bg-color' );

				$field_border_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-field-border-color' );

				$field_label_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-field-label-color' );

				$submit_tb_padding = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-tb-padding' );

				$submit_lr_padding = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-lr-padding' );

				$submit_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-color' );

				$submit_bg_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-bg-color', $primary_color );

				$submit_border_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-border-color', $primary_color );

				$submit_border_hover_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-border-hover-color', $primary_color );

				$submit_hover_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-hover-color' );

				$submit_bg_hover_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-submit-bg-hover-color', $primary_color );

				$hl_bg_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-hl-bg-color' );

				$box_border_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-box-border-color' );

				$submit_button_height = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-input-button-size' );

				/**
				 * Get font values
				 */

				if ( 'custom' == $submit_button_height ) {
					$submit_button_height = '38px';
				}

				if ( 'custom' == $field_input_size ) {
					$field_input_size = '38px';
				}
			}
			if ( isset( $primary_color ) ) {

				list($r, $g, $b) = sscanf( $primary_color, '#%02x%02x%02x' );
			}

			/** Override the global colors and assign it to the default variables */
			$flow_global_style = ! empty( $flow_id ) ? wcf()->options->get_flow_meta_value( $flow_id, 'wcf-enable-gcp-styling', 'no' ) : false;

			if ( 'yes' === $flow_global_style ) {
				$primary_color         = ! empty( $flow_id ) ? get_post_meta( $flow_id, 'wcf-gcp-primary-color', true ) : '';
				$field_color           = ! empty( $flow_id ) ? get_post_meta( $flow_id, 'wcf-gcp-text-color', true ) : '';
				$section_heading_color = ! empty( $flow_id ) ? get_post_meta( $flow_id, 'wcf-gcp-accent-color', true ) : '';
			}

			/** Override the global colors and assign it to the default variables */

			$submit_btn_bg_color       = ( $submit_bg_color ) ? $submit_bg_color : $primary_color;
			$submit_btn_bg_hover_color = ( $submit_bg_hover_color ) ? $submit_bg_hover_color : $primary_color;

			$output     .= '.cartflows_step-template .select2-container--default .select2-results__option--highlighted[aria-selected], .cartflows_step-template .select2-container--default .select2-results__option--highlighted[data-selected], .wcf-embed-checkout-form { ';
				$output .= ! empty( $primary_color ) ? '--wcf-primary-color: ' . $primary_color . ';' : '';
				$output .= ! empty( $section_heading_color ) ? '--wcf-heading-color: ' . $section_heading_color . ';' : '';
				$output .= ! empty( $submit_btn_bg_color ) ? '--wcf-btn-bg-color: ' . $submit_btn_bg_color . ';' : '';
				$output .= ! empty( $submit_btn_bg_hover_color ) ? '--wcf-btn-bg-hover-color: ' . $submit_btn_bg_hover_color . ';' : '';
				$output .= ! empty( $submit_color ) ? '--wcf-btn-text-color: ' . $submit_color . ';' : '';
				$output .= ! empty( $submit_hover_color ) ? '--wcf-btn-hover-text-color: ' . $submit_hover_color . ';' : '';
				$output .= ! empty( $field_label_color ) ? '--wcf-field-label-color: ' . $field_label_color . ';' : '';
				$output .= ! empty( $field_bg_color ) ? '--wcf-field-bg-color: ' . $field_bg_color . ';' : '';
				$output .= ! empty( $field_border_color ) ? '--wcf-field-border-color:' . $field_border_color . ';' : '';
				$output .= ! empty( $field_color ) ? '--wcf-field-text-color: ' . $field_color . ';' : '';
			$output     .= '}';

			// Add instant layout styles.
			if ( Cartflows_Helper::is_instant_layout_enabled() ) {

				$instant_checkout_left_column_bg_color  = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-instant-checkout-left-side-bg-color' );
				$instant_checkout_right_column_bg_color = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-instant-checkout-right-side-bg-color' );

				$submit_btn_bg_color       = ( $submit_bg_color ) ? $submit_bg_color : $primary_color;
				$submit_btn_bg_hover_color = ( $submit_bg_hover_color ) ? $submit_bg_hover_color : $primary_color;

				$output .= 'body .wcf-embed-checkout-form.wcf-embed-checkout-form-instant-checkout { ';

				$output .= ! empty( $primary_color ) ? '--wcf-primary-color: ' . $primary_color . ';' : '';
				$output .= ! empty( $section_heading_color ) ? '--wcf-heading-color: ' . $section_heading_color . ';' : '';
				$output .= ! empty( $heading_font_weight ) ? '--wcf-heading-font-weight: ' . $heading_font_weight . ';' : '';

				$output .= ! empty( $field_label_color ) ? '--wcf-field-label-color: ' . $field_label_color . ';' : '';
				$output .= ! empty( $field_input_size ) ? '--wcf-field-min-height: ' . $field_input_size . ';' : '';
				$output .= ! empty( $field_bg_color ) ? '--wcf-field-bg-color: ' . $field_bg_color . ';' : '';
				$output .= ! empty( $field_border_color ) ? '--wcf-field-border-color:' . $field_border_color . ';' : '';
				$output .= ! empty( $field_color ) ? '--wcf-field-text-color: ' . $field_color . ';' : '';

				$output .= ! empty( $submit_btn_bg_color ) ? '--wcf-btn-bg-color: ' . $submit_btn_bg_color . ';' : '';
				$output .= ! empty( $submit_btn_bg_hover_color ) ? '--wcf-btn-bg-hover-color: ' . $submit_btn_bg_hover_color . ';' : '';
				$output .= ! empty( $submit_color ) ? '--wcf-btn-text-color: ' . $submit_color . ';' : '';
				$output .= ! empty( $submit_hover_color ) ? '--wcf-btn-hover-text-color: ' . $submit_hover_color . ';' : '';

				$output .= ! empty( $hl_bg_color ) ? '--wcf-payment-section-desc-bg-color: ' . $hl_bg_color . ';' : '';

				$output .= ! empty( $instant_checkout_left_column_bg_color ) ? '--wcf-ic-left-column-bg-color: ' . $instant_checkout_left_column_bg_color . ';' : '';
				$output .= ! empty( $instant_checkout_right_column_bg_color ) ? '--wcf-ic-right-column-bg-color: ' . $instant_checkout_right_column_bg_color . ';' : '';

				$output .= '}';
			}

			if (
				Cartflows_Compatibility::get_instance()->is_divi_enabled() ||
				Cartflows_Compatibility::get_instance()->is_divi_builder_enabled( $checkout_id )
			) {

				include CARTFLOWS_CHECKOUT_DIR . 'includes/checkout-dynamic-divi-css.php';
			} else {
				include CARTFLOWS_CHECKOUT_DIR . 'includes/checkout-dynamic-css.php';
			}
		}


		if ( 'yes' === $enable_place_order_button_lock ) {
			// If enabled then add the below css to show the lock icon on place order button.
			$output .= '
			.wcf-embed-checkout-form .woocommerce #payment #place_order:before{
				content: "\e902";
				font-family: "cartflows-icon" !important;
				margin-right: 10px;
				font-size: 16px;
				font-weight: 500;
				top: 0px;
    			position: relative;
				opacity: 1;
				display: block;
			}';
		}

		return $output;
	}

	/**
	 * Save checkout fields.
	 *
	 * @param int   $order_id order id.
	 * @param array $posted posted data.
	 * @return void
	 */
	public function save_checkout_fields( $order_id, $posted ) {
		$checkout_id = '';
		$flow_id     = '';

		// The posted step counts only when the cart vouches for it; a forged one falls through.
		$meta_data = $this->get_vouched_posted_checkout_id_and_flow_id( $posted );

		if ( null === $meta_data ) {
			$meta_data = $this->get_cartflows_checkout_id_and_flow_id_from_cart();
		}

		// An opt-in order has its own funnel, set by Cartflows_Optin_Markup::save_optin_fields().
		if ( null === $meta_data && ! _is_wcf_doing_optin_ajax() ) {
			$meta_data = $this->get_store_checkout_id_and_flow_id();
		}

		if ( null !== $meta_data ) {
			$checkout_id = $meta_data['checkout_id'];
			$flow_id     = $meta_data['flow_id'];
		}

		$order = wc_get_order( $order_id );
		// Ensure $order is a WC_Order instance.
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$this->store_flow_metadata_on_order( $checkout_id, $flow_id, $order );

		// Save file upload custom field values to order meta.
		if ( $checkout_id ) {
			$this->save_file_field_meta( (int) $checkout_id, $order );
		}
	}

	/**
	 * Save file upload field values to order meta.
	 *
	 * @param int      $checkout_id The checkout step ID.
	 * @param WC_Order $order The order object.
	 * @return void
	 */
	private function save_file_field_meta( $checkout_id, $order ) {

		foreach ( $this->get_file_field_keys( $checkout_id ) as $field_key ) {

			// A field posted as an array cannot hold a URL.
			if ( empty( $_POST[ $field_key ] ) || ! is_string( $_POST[ $field_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				continue;
			}

			$file_url = esc_url_raw( wp_unslash( $_POST[ $field_key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

			// Keep only URLs of files the checkout upload stored, not any URL the shopper posts.
			if ( ! empty( $file_url ) && Cartflows_Checkout_Ajax::get_instance()->is_checkout_upload_url( $file_url ) ) {
				$order->update_meta_data( $field_key, $file_url );
			}
		}

		$order->save();
	}

	/**
	 * Empty the checkout step's posted file fields unless they hold URLs of files the checkout upload stored.
	 *
	 * @since x.x.x
	 *
	 * @param mixed $data Checkout data WooCommerce read from the request.
	 * @return mixed
	 */
	public function keep_only_stored_upload_urls( $data ) {

		if ( ! is_array( $data ) ) {
			return $data;
		}

		// The step WooCommerce's checkout fields were built from, so every file field it saves is checked here.
		$checkout_id = Cartflows_Checkout_Fields::get_instance()->get_conditional_checkout_id();

		if ( ! $checkout_id ) {
			return $data;
		}

		// WooCommerce saves every billing_ and shipping_ field to the order as _<key> and to the customer, so this runs before either save.
		foreach ( $this->get_file_field_keys( (int) $checkout_id ) as $field_key ) {
			if ( ! isset( $data[ $field_key ] ) ) {
				continue;
			}

			$value              = $data[ $field_key ];
			$data[ $field_key ] = is_string( $value ) && '' !== $value && Cartflows_Checkout_Ajax::get_instance()->is_checkout_upload_url( $value ) ? $value : '';
		}

		return $data;
	}

	/**
	 * Keys of the file fields set up on a checkout step.
	 *
	 * @since x.x.x
	 *
	 * @param int $checkout_id The checkout step ID.
	 * @return string[]
	 */
	private function get_file_field_keys( $checkout_id ) {

		$keys = array();

		foreach ( array( 'wcf_field_order_billing', 'wcf_field_order_shipping' ) as $meta_key ) {
			$saved_fields = get_post_meta( $checkout_id, $meta_key, true );

			if ( ! is_array( $saved_fields ) ) {
				continue;
			}

			foreach ( $saved_fields as $field_key => $field_data ) {
				if ( is_array( $field_data ) && isset( $field_data['type'] ) && 'file' === $field_data['type'] ) {
					$keys[] = (string) $field_key;
				}
			}
		}

		return $keys;
	}

	/**
	 * Add the checkout ID and Flow ID to the order meta data.
	 *
	 * @param WC_Order $order The order object.
	 * @return void
	 */
	public function add_order_meta_for_store_api_checkout( $order ) {
		// Ensure $order is a WC_Order instance.
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		
		$checkout_id = '';
		$flow_id     = '';
		$meta_data   = $this->get_cartflows_checkout_id_and_flow_id_from_cart();

		if ( empty( $meta_data ) ) {
			// Store Checkout products carry no cart item meta and express checkout sends no POST data.
			$meta_data = $this->get_store_checkout_id_and_flow_id();
		}

		if ( ! empty( $meta_data ) && is_array( $meta_data ) ) {
			$checkout_id = $meta_data['checkout_id'];
			$flow_id     = $meta_data['flow_id'];
		}

		$this->store_flow_metadata_on_order( $checkout_id, $flow_id, $order );
	}

	/**
	 * Get the posted checkout step and its funnel, if this cart could have come from that step.
	 * The posted ID is shopper input, so it is ignored unless the Store Checkout or the cart vouches for it.
	 *
	 * @param array<string, mixed> $posted Posted checkout data.
	 * @since x.x.x
	 * @return array{checkout_id: string, flow_id: string}|null
	 */
	private function get_vouched_posted_checkout_id_and_flow_id( $posted ) {

		$utils       = Cartflows_Utils::get_instance();
		$checkout_id = $utils->get_checkout_id_from_post_data();

		if ( ! $checkout_id && isset( $posted['_wcf_checkout_id'] ) ) {
			$checkout_id = $posted['_wcf_checkout_id'];
		}

		$checkout_id = is_scalar( $checkout_id ) ? absint( $checkout_id ) : 0;

		if ( ! $this->is_open_checkout_step( $checkout_id ) ) {
			return null;
		}

		$flow_id = absint( $utils->get_flow_id_from_step_id( $checkout_id ) );

		if ( ! $flow_id ) {
			return null;
		}

		$store_checkout = $this->get_store_checkout_id_and_flow_id();
		$is_vouched     = null !== $store_checkout && absint( $store_checkout['flow_id'] ) === $flow_id;

		if ( ! $is_vouched && ! $this->cart_vouches_for_checkout_step( $checkout_id, $flow_id ) ) {
			return null;
		}

		return array(
			'checkout_id' => (string) $checkout_id,
			'flow_id'     => (string) $flow_id,
		);
	}

	/**
	 * Whether a cart line could have been bought through the given checkout step.
	 *
	 * @param int $checkout_id Checkout (step) post ID.
	 * @param int $flow_id     Funnel the step belongs to.
	 * @since x.x.x
	 * @return bool
	 */
	private function cart_vouches_for_checkout_step( $checkout_id, $flow_id ) {

		if ( ! WC()->cart instanceof WC_Cart ) {
			return false;
		}

		$products    = Cartflows_Utils::get_instance()->get_selected_checkout_products( $checkout_id );
		$product_ids = is_array( $products ) ? array_map( 'absint', array_filter( array_column( $products, 'product' ), 'is_scalar' ) ) : array();
		$order_bumps = Cartflows_Default_Meta::get_instance()->get_checkout_meta_value( $checkout_id, 'wcf-order-bumps' );
		$bump_ids    = is_array( $order_bumps ) ? array_map( 'strval', array_filter( array_column( $order_bumps, 'id' ), 'is_scalar' ) ) : array();

		foreach ( WC()->cart->get_cart() as $cart_item ) {

			// The funnel's own product, or one added through its URL, Buy Now popup or landing button.
			$line_flow_id   = isset( $cart_item['wcf_product_data']['wcf_flow_id'] ) ? absint( $cart_item['wcf_product_data']['wcf_flow_id'] ) : 0;
			$linked_flow_id = isset( $cart_item['wcf_linked_flow_id'] ) ? absint( $cart_item['wcf_linked_flow_id'] ) : 0;

			if ( $flow_id === $line_flow_id || $flow_id === $linked_flow_id ) {
				return true;
			}

			// One of the step's order bumps, which can be the only line left when it replaces the main product.
			if ( ! empty( $cart_item['cartflows_bump'] ) && isset( $cart_item['ob_id'] ) && is_scalar( $cart_item['ob_id'] ) && in_array( (string) $cart_item['ob_id'], $bump_ids, true ) ) {
				return true;
			}

			// One of the step's configured products, re-added without its CartFlows data.
			if ( array_intersect( array_filter( array( absint( $cart_item['product_id'] ), absint( $cart_item['variation_id'] ) ) ), $product_ids ) ) {
				return true;
			}

			if ( Cartflows_Wd_Flow_Product_Actions::get_instance()->is_redirected_to_flow( absint( $cart_item['product_id'] ), $flow_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Retrieve the checkout ID and flow ID of the configured Store Checkout.
	 * Returns null when no Store Checkout is set or it has no checkout step.
	 *
	 * @return array{checkout_id: string, flow_id: string}|null
	 */
	private function get_store_checkout_id_and_flow_id() {
		// Switching Store Checkout off keeps its saved funnel ID, so check that it is on.
		$common = Cartflows_Helper::get_common_settings();

		if ( empty( $common['global_checkout'] ) || 'enable' !== $common['override_global_checkout'] ) {
			return null;
		}

		$store_checkout = Cartflows_Helper::get_global_setting( '_cartflows_store_checkout' );
		$flow_id        = is_scalar( $store_checkout ) ? intval( $store_checkout ) : 0;

		if ( empty( $flow_id ) ) {
			return null;
		}

		$steps = get_post_meta( $flow_id, 'wcf-steps', true );

		if ( ! is_array( $steps ) ) {
			return null;
		}

		foreach ( $steps as $step ) {
			if ( isset( $step['id'], $step['type'] ) && 'checkout' === $step['type'] ) {
				return array(
					'checkout_id' => (string) $step['id'],
					'flow_id'     => (string) $flow_id,
				);
			}
		}

		return null;
	}

	/**
	 * Retrieve CartFlows checkout ID and flow ID stored in cart item meta.
	 * If no matching cart item or cart is empty, returns null.
	 *
	 * @return array{checkout_id: string, flow_id: string}|null
	 */
	private function get_cartflows_checkout_id_and_flow_id_from_cart() {
		if ( WC()->cart instanceof WC_Cart ) {
			$checkout_id   = '';
			$flow_id       = '';
			$cart_contents = WC()->cart->get_cart_contents();
			if ( empty( $cart_contents ) ) {
				return null;
			}

			foreach ( $cart_contents as $cart_item ) {
				if ( ! isset( $cart_item['wcf_product_data'] ) ) {
					continue;
				}

				$checkout_id = (string) $cart_item['wcf_product_data']['wcf_checkout_id'];
				$flow_id     = (string) $cart_item['wcf_product_data']['wcf_flow_id'];

				// if both found, stop scanning further items.
				if ( ! empty( $checkout_id ) && ! empty( $flow_id ) ) {
					break;
				}
			}

			if ( ! empty( $flow_id ) && ! empty( $checkout_id ) ) {
				return array(
					'checkout_id' => $checkout_id,
					'flow_id'     => $flow_id,
				);
			}
		}

		return null;
	}

	/**
	 * Add checkout ID and flow ID as order meta on a given order.
	 *
	 * Accepts either a WC_Order object. Validates that
	 * the provided post IDs match the expected post types (CARTFLOWS_FLOW_POST_TYPE
	 * and CARTFLOWS_STEP_POST_TYPE) before saving meta.
	 *
	 * @param int|string    $checkout_id Checkout (step) post ID (or empty).
	 * @param int|string    $flow_id     Flow post ID (or empty).
	 * @param WC_Order|bool $order WC_Order object, or null.
	 * @return void
	 */
	private function store_flow_metadata_on_order( $checkout_id, $flow_id, $order ) {
		if ( empty( $flow_id ) || empty( $checkout_id ) ) {
			// nothing to store.
			return;
		}
		// Ensure $order is a WC_Order instance.
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		// Convert to integers to get post type.
		$checkout_id = absint( $checkout_id );
		$flow_id     = absint( $flow_id );

		// A forged step and flow pair must not set _wcf_flow_id, which the offer guards trust.
		$step_flow_id = absint( wcf()->utils->get_flow_id_from_step_id( $checkout_id ) );

		if ( CARTFLOWS_FLOW_POST_TYPE === get_post_type( $flow_id ) && $step_flow_id === $flow_id ) {
			$order->update_meta_data( '_wcf_flow_id', (string) $flow_id );
		}

		if ( CARTFLOWS_STEP_POST_TYPE === get_post_type( $checkout_id ) ) {
			$order->update_meta_data( '_wcf_checkout_id', (string) $checkout_id );
		}

		$order->save();
	}

	/**
	 * Enable Logo In Header Of Checkout Page
	 *
	 * @return void
	 */
	public function enable_logo_in_header() {
		global $post;

		$checkout_id = 0;

		if ( _is_wcf_checkout_type() ) {
			$checkout_id = $post->ID;
		}

		$header_logo_image = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-header-logo-image' );
		$add_image_markup  = '';

		if ( isset( $header_logo_image ) && ! empty( $header_logo_image ) ) {
			$add_image_markup  = '<div class="wcf-checkout-header-image">';
			$add_image_markup .= '<img src="' . esc_url( $header_logo_image ) . '" />';
			$add_image_markup .= '</div>';
		}

		echo wp_kses_post( $add_image_markup );
	}

	/**
	 * Add text to the bootom of the checkout page.
	 *
	 * @return void
	 */
	public function show_cartflows_copyright_message() {
		$output_string = '';

		$output_string .= '<div class="wcf-footer-primary">';
		$output_string .= '<div class="wcf-footer-content">';
		$output_string .= '<p class="wcf-footer-message">';
		$output_string .= 'Checkout powered by CartFlows';
		$output_string .= '</p>';
		$output_string .= '</div>';
		$output_string .= '</div>';

		echo wp_kses_post( $output_string );
	}

	/**
	 * Redirect users to our checkout if hidden param
	 *
	 * @param string $redirect redirect url.
	 * @param object $user user.
	 * @return string
	 */
	public function after_login_redirect( $redirect, $user ) {
		// We are calling this function on WooCommerce action where nonce is verified.
		//phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['_wcf_checkout_id'] ) ) {

			$checkout_id = intval( $_POST['_wcf_checkout_id'] );

			$redirect = get_permalink( $checkout_id );
		}
		//phpcs:enable WordPress.Security.NonceVerification.Missing

		return $redirect;
	}

	/**
	 * Display coupon code field after review order fields.
	 */
	public function display_custom_coupon_field() {

		if ( ! $this->is_custom_coupon_field_enabled() ) {
			return;
		}

		$coupon_field = array(
			'field_text'  => __( 'Coupon Code', 'cartflows' ),
			'button_text' => __( 'Apply', 'cartflows' ),
			'class'       => '',
		);

		$coupon_field = apply_filters( 'cartflows_coupon_field_options', $coupon_field );

		ob_start();
		do_action( 'cartflows_before_custom_field_html', $coupon_field );
		?>
			<div class="wcf-custom-coupon-field <?php echo esc_attr( $coupon_field['class'] ); ?>" id="wcf_custom_coupon_field">
				<div class="wcf-coupon-col-1">
					<span>
						<input type="text" name="coupon_code" class="input-text wcf-coupon-code-input" placeholder="<?php echo esc_attr( $coupon_field['field_text'] ); ?>" id="coupon_code" value="">
					</span>
				</div>
				<div class="wcf-coupon-col-2">
					<span>
						<button type="button" class="button wcf-submit-coupon wcf-btn-small" name="apply_coupon" value="Apply"><?php echo esc_html( $coupon_field['button_text'] ); ?></button>
					</span>
				</div>
			</div>
		<?php
		do_action( 'cartflows_after_custom_field_html', $coupon_field );
		// wp_kses_post will not work as it removing input tags hence ignoring below rule.
		echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Apply filter to change class of remove coupon field.
	 *
	 * @param string $coupon coupon.
	 * @return string
	 */
	public function remove_coupon_text( $coupon ) {
		$coupon = str_replace( 'woocommerce-remove-coupon', 'wcf-remove-coupon', $coupon );
		return $coupon;
	}
	/**
	 * Apply filter to change the placeholder text of coupon field.
	 *
	 * @return string
	 */
	public function coupon_field_placeholder() {
		return apply_filters( 'cartflows_coupon_field_placeholder', __( 'Coupon Code', 'cartflows' ) );
	}

	/**
	 * Apply filter to change the button text of coupon field.
	 *
	 * @return string
	 */
	public function coupon_button_text() {
		return apply_filters( 'cartflows_coupon_button_text', __( 'Apply', 'cartflows' ) );
	}

	/**
	 * Added ajax nonce to localize variable.
	 *
	 * @param array $vars localize variables.
	 */
	public function add_localize_vars( $vars ) {
		$vars['wcf_validate_coupon_nonce'] = wp_create_nonce( 'wcf-apply-coupon' );

		$vars['wcf_validate_remove_coupon_nonce'] = wp_create_nonce( 'wcf-remove-coupon' );

		$vars['wcf_validate_remove_cart_product_nonce'] = wp_create_nonce( 'wcf-remove-cart-product' );

		$vars['check_email_exist_nonce'] = wp_create_nonce( 'check-email-exist' );

		$vars['woocommerce_login_nonce'] = wp_create_nonce( 'woocommerce-login' );

		$vars['wcf_file_upload_nonce'] = wp_create_nonce( 'wcf-file-upload' );

		$vars['is_logged_in'] = is_user_logged_in();

		$vars['email_validation_msgs'] = array(
			'error_msg'   => __( 'Entered email address is not a valid email.', 'cartflows' ),
			'success_msg' => __( 'This email is already registered. Please enter the password to continue.', 'cartflows' ),
		);
		$vars['field_validation_msgs'] = array(
			'number_field' => __( 'Value must be between ', 'cartflows' ),
		);

		$vars['order_review_toggle_texts'] = array(
			'toggle_show_text' => $this->get_order_review_toggle_texts(),
			'toggle_hide_text' => $this->get_order_review_toggle_texts( 'hide_text' ),
		);

		$checkout_id = _get_wcf_checkout_id();

		$checkout_id = $checkout_id ? $checkout_id : 0;

		$vars['field_validation'] = array(
			'is_enabled' => wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-enable-checkout-field-validation-text' ),
			'error_msg'  => wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-field-validation-text' ),
		);

		// Detect whether any file upload fields exist on checkout.
		$has_file_field = false;
		if ( $checkout_id ) {
			$billing_fields  = get_post_meta( $checkout_id, 'wcf_field_order_billing', true );
			$shipping_fields = get_post_meta( $checkout_id, 'wcf_field_order_shipping', true );
			$all_fields      = array_merge( is_array( $billing_fields ) ? $billing_fields : array(), is_array( $shipping_fields ) ? $shipping_fields : array() );

			foreach ( $all_fields as $field_data ) {
				if ( isset( $field_data['type'] ) && 'file' === $field_data['type'] && ! empty( $field_data['enabled'] ) ) {
					$has_file_field = true;
					break;
				}
			}
		}
		$vars['has_file_field'] = $has_file_field;

		return $vars;
	}

	/**
	 * Calculate discount for product.
	 *
	 * @param string $discount_coupon discount coupon.
	 * @param string $discount_type discount type.
	 * @param int    $discount_value discount value.
	 * @param int    $_product_price product price.
	 * @return int
	 * @since 1.1.5
	 */
	public function calculate_discount( $discount_coupon, $discount_type, $discount_value, $_product_price ) {
		$custom_price = '';

		if ( ! empty( $discount_type ) ) {
			if ( 'discount_percent' === $discount_type ) {

				if ( $discount_value > 0 ) {
					$custom_price = $_product_price - ( ( $_product_price * $discount_value ) / 100 );
				}
			} elseif ( 'discount_price' === $discount_type ) {

				if ( $discount_value > 0 ) {
					$custom_price = $_product_price - $discount_value;
				}
			} elseif ( 'coupon' === $discount_type ) {

				if ( ! empty( $discount_coupon ) ) {
					WC()->cart->add_discount( $discount_coupon );
				}
			}
		}

		return $custom_price;
	}

	/**
	 * Preserve the custom item price added by Variations & Quantity feature
	 *
	 * @param Wc_cart $cart_object cart object.
	 * @since 1.0.0
	 */
	public function custom_price_to_cart_item( $cart_object ) {
		if ( apply_filters( 'cartflows_update_product_custom_price', wp_doing_ajax() ) && ! WC()->session->__isset( 'reload_checkout' ) ) {

			foreach ( $cart_object->cart_contents as $key => $value ) {

				if ( isset( $value['custom_price'] ) ) {

					if ( ! empty( $value['wcf_product_data']['wcf_checkout_id'] ) ) {
						$step_id = absint( $value['wcf_product_data']['wcf_checkout_id'] );
						if ( \Cartflows_Utils::get_instance()->is_step_disabled( $step_id ) || post_password_required( $step_id ) ) {
							continue;
						}
					}

					$custom_price = floatval( $value['custom_price'] );
					$value['data']->set_price( $custom_price );
				}
			}
		}
	}

	/**
	 * Re-validate the cart against the checkout step's configured products at submission.
	 *
	 * The CartFlows checkout applies each configured product's discount as a per-line
	 * custom price. Those prices are only legitimate for the exact product/quantity set
	 * the merchant configured. The cart can be mutated out of band before submission -
	 * through the cart-editing AJAX endpoint or the WooCommerce Store API - to drop a
	 * required full-price product, or to inflate the quantity of a discounted one, and
	 * then check out for a fraction of the real price. This hook fires on every checkout
	 * submission regardless of how the cart was changed, so it is the single place that
	 * can reject such a cart. A missing required product is only treated as tampering when
	 * the step does not allow cart editing; an over-configured discounted quantity (or a
	 * custom price on a product the step never configured) is always tampering.
	 *
	 * @param array<string, mixed> $data   Posted checkout data (unused).
	 * @param WP_Error             $errors Validation errors, added to on mismatch.
	 * @since x.x.x
	 * @return void
	 */
	public function validate_checkout_products_integrity( $data, $errors ) {

		$meta = $this->get_cartflows_checkout_id_and_flow_id_from_cart();

		if ( null === $meta ) {
			// Not a CartFlows checkout cart - leave regular WooCommerce checkouts alone.
			return;
		}

		$checkout_id = absint( $meta['checkout_id'] );

		if ( ! $checkout_id ) {
			return;
		}

		if ( $this->cart_has_checkout_product_tampering( $checkout_id ) && $errors instanceof WP_Error ) {
			$errors->add(
				'wcf_checkout_products_mismatch',
				__( 'Your cart has changed and can no longer be processed at these prices. Please reload the checkout and try again.', 'cartflows' )
			);
		}
	}

	/**
	 * Run the same cart/price-integrity check on the WooCommerce Store API checkout path.
	 *
	 * The woocommerce_after_checkout_validation hook never fires for POST /wc/store/v1/checkout,
	 * so a cart mutated through the Store API (remove-item / update-item) and submitted through the
	 * Blocks or express checkout would skip the classic guard entirely. Adding an error on the
	 * Store API cart-error hook blocks that checkout the same way.
	 *
	 * @param WP_Error $errors Store API cart errors, added to on mismatch.
	 * @since x.x.x
	 * @return void
	 */
	public function validate_store_api_checkout_integrity( $errors ) {

		if ( ! $errors instanceof WP_Error ) {
			return;
		}

		$meta = $this->get_cartflows_checkout_id_and_flow_id_from_cart();

		if ( null === $meta ) {
			return;
		}

		$checkout_id = absint( $meta['checkout_id'] );

		if ( ! $checkout_id ) {
			return;
		}

		if ( $this->cart_has_checkout_product_tampering( $checkout_id ) ) {
			$errors->add(
				'wcf_checkout_products_mismatch',
				__( 'Your cart has changed and can no longer be processed at these prices. Please reload the checkout and try again.', 'cartflows' )
			);
		}
	}

	/**
	 * Decide whether the current cart has been tampered against a checkout step's configuration.
	 *
	 * Shared by the classic (woocommerce_after_checkout_validation) and Store API
	 * (woocommerce_store_api_cart_errors) guards so both paths enforce the same rules. The
	 * CartFlows checkout applies each configured product's discount as a per-line custom price
	 * that is only legitimate for the exact product/quantity set the merchant configured; this
	 * reports a cart where a required product was dropped or a discounted quantity inflated.
	 *
	 * Each cart line is held to the configured row it was added for, matched by the row's
	 * unique_id, so two rows of the same product (say one discounted and one at full price) are
	 * checked separately. Lines that match no row are compared per product, as before.
	 * The step must be a published checkout step, a product that cannot be put in the cart right
	 * now is not required, and a product taken out by the step's own ticked "Replace main
	 * product" order bump is not required while that bump is in the cart. A custom-priced line
	 * tagged with another step is always tampering, since its discount was never configured for
	 * this step.
	 *
	 * @param int $checkout_id Checkout (step) post ID resolved from the cart.
	 * @since x.x.x
	 * @return bool True when the cart no longer matches the configured products.
	 */
	private function cart_has_checkout_product_tampering( $checkout_id ) {

		$checkout_id = absint( $checkout_id );

		// The cart names its step through the lines' tags, and Pro re-adds lines for the step named
		// in the request. Only a step a shopper can open vouches for its discounts: with a draft or
		// deleted step, or a post that is not a checkout step, any discounted line is tampering.
		if ( ! $this->is_open_checkout_step( $checkout_id ) ) {

			foreach ( WC()->cart->get_cart() as $cart_item ) {

				if ( isset( $cart_item['custom_price'] ) ) {
					return true;
				}
			}

			return false;
		}

		$configured = wcf()->utils->get_selected_checkout_products( $checkout_id );

		if ( ! is_array( $configured ) ) {
			return false;
		}

		// Each guard below is relaxed only for the matching merchant-enabled feature, so a
		// store that genuinely lets the shopper edit the cart, pick a subset of products, or
		// change quantities keeps working, while the default configuration stays protected.
		$cart_editing_allowed      = ( 'yes' === wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-remove-product-field' ) );
		$product_selection_allowed = wcf()->utils->is_customer_product_selection_allowed( $checkout_id );
		// Quantity editing is a Pro product-options feature: Pro shows the quantity input only while
		// product options are on, so a quantity setting left on under disabled product options (or on
		// a free-only site) relaxes nothing.
		$quantity_editing_allowed = _is_cartflows_pro()
			&& 'yes' === wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-enable-product-options' )
			&& 'yes' === wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-enable-product-quantity' );

		// The product a ticked "Replace main product" order bump took out of the cart, or 0.
		$replaced_product_id = $this->get_bump_replaced_product_id( $checkout_id, $configured );

		// The configured rows, keyed by position. "Required" = merchant-added to the cart.
		$rows = array();

		foreach ( $configured as $product ) {

			if ( ! is_array( $product ) || empty( $product['product'] ) || ! is_scalar( $product['product'] ) ) {
				continue;
			}

			// A configured variation stores the variation id, but the cart line reports its
			// parent in product_id, so both sides are compared on the parent.
			$configured_id = absint( $product['product'] );
			$quantity      = isset( $product['quantity'] ) && is_scalar( $product['quantity'] ) ? absint( $product['quantity'] ) : 1;
			$quantity      = max( 1, $quantity );

			// WooCommerce caps a sold-individually product at one unit per line (class-wc-cart.php),
			// so the build adds a single unit however many this row configured. A loaded variation
			// inherits the setting from its parent, so one check covers simple products and
			// variations alike. Expect one too: holding the capped line to the configured quantity
			// below would otherwise read as a shortfall and block every order on the step.
			$configured_product = wc_get_product( $configured_id );

			if ( $configured_product instanceof WC_Product && $configured_product->is_sold_individually() ) {
				$quantity = 1;
			}

			$is_required = ! ( empty( $product['add_to_cart'] ) || 'no' === $product['add_to_cart'] );

			// The replace bump removes every cart line whose product or variation id is the replaced
			// product's id, so a row it took out of the cart is not required while the bump is in it.
			if ( $replaced_product_id && ( $replaced_product_id === $configured_id || $replaced_product_id === $this->resolve_parent_product_id( $configured_id ) ) ) {
				$is_required = false;
			}

			// The cart build skips a product it cannot add (deleted, out of stock, short of stock,
			// or a variable product with no variation to pick), so such a row is not required either.
			if ( $is_required && ! $this->can_add_checkout_row( $configured_id, $quantity ) ) {
				$is_required = false;
			}

			$rows[] = array(
				'unique_id'  => isset( $product['unique_id'] ) && is_scalar( $product['unique_id'] ) ? (string) $product['unique_id'] : '',
				'product_id' => $this->resolve_parent_product_id( $configured_id ),
				'quantity'   => $quantity,
				'required'   => $is_required,
				'in_cart'    => 0,
				'discounted' => 0,
				'matched'    => false,
			);
		}

		// Rows sharing a unique_id (a copied row) cannot tell their lines apart, so they are
		// compared per product with the lines that match no row.
		$unique_id_counts = array();

		foreach ( $rows as $row ) {
			$unique_id_counts[ $row['unique_id'] ] = isset( $unique_id_counts[ $row['unique_id'] ] ) ? $unique_id_counts[ $row['unique_id'] ] + 1 : 1;
		}

		foreach ( $rows as $index => $row ) {

			if ( '' !== $row['unique_id'] && $unique_id_counts[ $row['unique_id'] ] > 1 ) {
				$rows[ $index ]['unique_id'] = '';
			}
		}

		// Lines that match no row, per product: their quantity, and the part that carries a custom price.
		// Only the step's own configured products carry wcf_product_data. Order bumps,
		// pre-checkout offers and other add-ons are priced by their own modules (they set a
		// custom price but no wcf_product_data), so they are out of scope here and left alone.
		$loose_qty        = array();
		$loose_discounted = array();

		foreach ( WC()->cart->get_cart() as $cart_item ) {

			if ( ! isset( $cart_item['wcf_product_data'] ) ) {
				continue;
			}

			// A custom price is only trusted on a line tagged with this step. Pro re-adds a line for
			// the step named in the request, so a line tagged with another step carries that step's
			// discount, which this step's configuration cannot vouch for.
			if ( isset( $cart_item['custom_price'] ) && $this->get_line_checkout_id( $cart_item ) !== $checkout_id ) {
				return true;
			}

			$product_id    = absint( $cart_item['product_id'] );
			$item_qty      = isset( $cart_item['quantity'] ) ? absint( $cart_item['quantity'] ) : 0;
			$is_discounted = isset( $cart_item['custom_price'] );
			$row_index     = $this->find_checkout_row_of_line( $rows, $cart_item, $checkout_id );

			if ( null !== $row_index ) {
				$rows[ $row_index ]['matched']     = true;
				$rows[ $row_index ]['in_cart']    += $item_qty;
				$rows[ $row_index ]['discounted'] += $is_discounted ? $item_qty : 0;
				continue;
			}

			$loose_qty[ $product_id ] = isset( $loose_qty[ $product_id ] ) ? $loose_qty[ $product_id ] + $item_qty : $item_qty;

			if ( $is_discounted ) {
				$loose_discounted[ $product_id ] = isset( $loose_discounted[ $product_id ] ) ? $loose_discounted[ $product_id ] + $item_qty : $item_qty;
			}
		}

		// Rows no line matched are compared per product against the lines that matched no row.
		$loose_required   = array();
		$loose_configured = array();

		foreach ( $rows as $row ) {

			if ( $row['matched'] ) {
				continue;
			}

			$product_id = $row['product_id'];

			$loose_configured[ $product_id ] = isset( $loose_configured[ $product_id ] ) ? $loose_configured[ $product_id ] + $row['quantity'] : $row['quantity'];

			if ( $row['required'] ) {
				$loose_required[ $product_id ] = isset( $loose_required[ $product_id ] ) ? $loose_required[ $product_id ] + $row['quantity'] : $row['quantity'];
			}
		}

		// (1) A required product is missing. Legitimate only when the shopper had a sanctioned
		// way to omit it: the step allows cart editing, or it allows customer product selection.
		if ( ! $cart_editing_allowed && ! $product_selection_allowed ) {

			foreach ( $rows as $row ) {

				if ( $row['matched'] && $row['required'] && $row['in_cart'] < $row['quantity'] ) {
					return true;
				}
			}

			foreach ( $loose_required as $product_id => $quantity ) {

				$in_cart = isset( $loose_qty[ $product_id ] ) ? $loose_qty[ $product_id ] : 0;

				if ( $in_cart < $quantity ) {
					return true;
				}
			}
		}

		// (2) A discounted (custom-priced) line carries more units than its row configured,
		// or sits on a product the step never configured. Legitimate only when the step allows
		// the shopper to change quantities; otherwise an inflated discounted quantity is tampering.
		if ( ! $quantity_editing_allowed ) {

			foreach ( $rows as $row ) {

				if ( $row['discounted'] > $row['quantity'] ) {
					return true;
				}
			}

			foreach ( $loose_discounted as $product_id => $quantity ) {

				$allowed = isset( $loose_configured[ $product_id ] ) ? $loose_configured[ $product_id ] : 0;

				if ( $allowed < 1 || $quantity > $allowed ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a step is one a shopper can check out on: a published CartFlows checkout step.
	 *
	 * Someone who can edit the step (an admin previewing a draft) may also check out on it.
	 *
	 * @param int $checkout_id Step post ID.
	 * @since x.x.x
	 * @return bool
	 */
	private function is_open_checkout_step( $checkout_id ) {

		if ( ! $checkout_id || CARTFLOWS_STEP_POST_TYPE !== get_post_type( $checkout_id ) || 'checkout' !== get_post_meta( $checkout_id, 'wcf-step-type', true ) ) {
			return false;
		}

		return 'publish' === get_post_status( $checkout_id ) || current_user_can( 'edit_post', $checkout_id );
	}

	/**
	 * Find the configured row a tagged cart line was added for.
	 *
	 * The cart build and Pro's product options tag each line with its row's unique_id. A line
	 * matches a row when it carries that id, is tagged with this step, and holds the row's
	 * product (or one of its variations).
	 *
	 * @param array<int, array<string, mixed>> $rows        The step's rows, as built by cart_has_checkout_product_tampering().
	 * @param array<string, mixed>             $cart_item   Cart item.
	 * @param int                              $checkout_id Checkout (step) post ID.
	 * @since x.x.x
	 * @return int|null Index of the row in $rows, or null when the line matches none.
	 */
	private function find_checkout_row_of_line( $rows, $cart_item, $checkout_id ) {

		$product_data = isset( $cart_item['wcf_product_data'] ) && is_array( $cart_item['wcf_product_data'] ) ? $cart_item['wcf_product_data'] : array();
		$unique_id    = isset( $product_data['unique_id'] ) && is_scalar( $product_data['unique_id'] ) ? (string) $product_data['unique_id'] : '';

		if ( '' === $unique_id || $this->get_line_checkout_id( $cart_item ) !== $checkout_id ) {
			return null;
		}

		$product_id = isset( $cart_item['product_id'] ) && is_scalar( $cart_item['product_id'] ) ? absint( $cart_item['product_id'] ) : 0;

		foreach ( $rows as $index => $row ) {

			if ( $unique_id === $row['unique_id'] && $product_id === $row['product_id'] ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Whether the cart build can put a configured product in the cart right now.
	 *
	 * Mirrors the build: a variable product adds the variation matching its default attributes,
	 * or else its first published in-stock variation; anything else adds the product itself.
	 * WooCommerce then refuses a product that is not purchasable or is short of stock.
	 *
	 * @param int $product_id Configured product or variation ID.
	 * @param int $quantity   Configured quantity.
	 * @since x.x.x
	 * @return bool
	 */
	private function can_add_checkout_row( $product_id, $quantity ) {

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product || $product->is_type( array( 'grouped', 'external' ) ) ) {
			return false;
		}

		if ( ! $product->is_type( 'variable' ) ) {
			// A configured variation must name a concrete value for every one of its attributes. One
			// left as "Any <attribute>" gives the build no value to add the line with, so WooCommerce
			// refuses it and no line appears; treat it as one the build cannot add, like out of stock.
			if ( $product->is_type( 'variation' ) && ! $this->variation_is_fully_specified( $product ) ) {
				return false;
			}

			return $this->can_buy_quantity( $product, $quantity );
		}

		$default_attributes = $product->get_default_attributes();

		foreach ( $product->get_children() as $variation_id ) {

			$variation = wc_get_product( $variation_id );

			if ( ! $variation instanceof WC_Product ) {
				continue;
			}

			if ( ! empty( $default_attributes ) ) {
				// The same loose comparison the build uses to pick the default variation. The picked
				// variation must also name every attribute concretely, or the build's line is refused.
				if ( $default_attributes == $variation->get_attributes() && $this->variation_is_fully_specified( $variation ) && $this->can_buy_quantity( $variation, $quantity ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual, WordPress.PHP.StrictComparisons.LooseComparison
					return true;
				}
				continue;
			}

			// With no default, the build adds the first published in-stock variation and stops there,
			// even when that one is left as "Any" and WooCommerce refuses it. So the row is required
			// only if that same variation can be added; a later variation is never tried.
			if ( $variation->is_in_stock() && 'publish' === $variation->get_status() ) {
				return $this->variation_is_fully_specified( $variation ) && $this->can_buy_quantity( $variation, $quantity );
			}
		}

		return false;
	}

	/**
	 * Whether WooCommerce lets this product into the cart in this quantity.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param int        $quantity Quantity.
	 * @since x.x.x
	 * @return bool
	 */
	private function can_buy_quantity( $product, $quantity ) {

		return $product->is_purchasable() && $product->is_in_stock() && $product->has_enough_stock( $quantity );
	}

	/**
	 * Whether a variation names a concrete value for every one of its variation attributes.
	 *
	 * A variation attribute left as "Any <attribute>" is stored as an empty value. WooCommerce cannot
	 * add such a variation to the cart without the shopper choosing that attribute, so the build
	 * produces a line it refuses and no line appears. The integrity check mirrors that: a variation
	 * with any "Any" attribute is one the build cannot add, so the row it configures is not required.
	 *
	 * @param WC_Product $variation Variation product.
	 * @since x.x.x
	 * @return bool
	 */
	private function variation_is_fully_specified( $variation ) {

		if ( ! $variation instanceof WC_Product_Variation ) {
			return false;
		}

		foreach ( $variation->get_variation_attributes() as $value ) {

			if ( '' === $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The checkout step a CartFlows cart line is tagged with.
	 *
	 * @param array<string, mixed> $cart_item Cart item.
	 * @since x.x.x
	 * @return int Step ID from the line's wcf_product_data, or 0 when it has none.
	 */
	private function get_line_checkout_id( $cart_item ) {

		$product_data = isset( $cart_item['wcf_product_data'] ) && is_array( $cart_item['wcf_product_data'] ) ? $cart_item['wcf_product_data'] : array();

		return isset( $product_data['wcf_checkout_id'] ) && is_scalar( $product_data['wcf_checkout_id'] ) ? absint( $product_data['wcf_checkout_id'] ) : 0;
	}

	/**
	 * Find the product a ticked "Replace main product" order bump took out of the cart.
	 *
	 * With that CartFlows Pro bump setting on, ticking the bump removes the step's first configured
	 * product from the cart (Pro always replaces the first row, and never on the global checkout).
	 * That is a merchant-configured swap, not tampering, so the integrity check must not then
	 * report the product as missing. Only a bump this step really offers counts: it is looked up
	 * by the cart line's ob_id in the step's own saved order bumps, and must be enabled with
	 * "replace main product" set. Removing the bump line brings the requirement back.
	 *
	 * @param int                                     $checkout_id Checkout (step) post ID.
	 * @param array<int|string, array<string, mixed>> $configured  The step's configured products.
	 * @since x.x.x
	 * @return int Configured product (or variation) id of the replaced row, or 0 when nothing was replaced.
	 */
	private function get_bump_replaced_product_id( $checkout_id, $configured ) {

		$first_product_id = isset( $configured[0]['product'] ) && is_scalar( $configured[0]['product'] ) ? absint( $configured[0]['product'] ) : 0;

		if ( ! $first_product_id ) {
			return 0;
		}

		$common = Cartflows_Helper::get_common_settings();

		if ( isset( $common['global_checkout'] ) && intval( $common['global_checkout'] ) === intval( $checkout_id ) ) {
			return 0;
		}

		$order_bumps = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-order-bumps' );

		if ( ! is_array( $order_bumps ) || empty( $order_bumps ) ) {
			return 0;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {

			if ( empty( $cart_item['cartflows_bump'] ) || ! isset( $cart_item['ob_id'] ) || ! is_scalar( $cart_item['ob_id'] ) ) {
				continue;
			}

			$ob_id = (string) $cart_item['ob_id'];

			foreach ( $order_bumps as $order_bump ) {

				if ( ! is_array( $order_bump ) || ! isset( $order_bump['id'] ) || ! is_scalar( $order_bump['id'] ) || (string) $order_bump['id'] !== $ob_id ) {
					continue;
				}

				$is_enabled = ! ( isset( $order_bump['status'] ) && false === $order_bump['status'] );
				$replaces   = isset( $order_bump['replace_product'] ) && 'yes' === $order_bump['replace_product'];

				if ( $is_enabled && $replaces ) {
					return $first_product_id;
				}
			}
		}

		return 0;
	}

	/**
	 * Resolve a product id to its parent when it is a variation.
	 *
	 * A checkout product can be configured as a specific variation, whose id does not match the
	 * parent product_id a cart line reports. Normalising both to the parent lets the integrity
	 * check compare like with like instead of rejecting every variation checkout.
	 *
	 * @param int $product_id Configured product or variation id.
	 * @since x.x.x
	 * @return int Parent product id for a variation, otherwise the id unchanged.
	 */
	private function resolve_parent_product_id( $product_id ) {

		$product = wc_get_product( $product_id );

		if ( $product && $product->is_type( 'variation' ) ) {
			$parent_id = $product->get_parent_id();

			if ( $parent_id ) {
				return absint( $parent_id );
			}
		}

		return absint( $product_id );
	}

	/**
	 * Get random product for test mode.
	 */
	public function get_random_products() {

		$products = array();

		$args = array(
			'posts_per_page' => 1,
			'orderby'        => 'rand',
			'post_type'      => 'product',
			'meta_query'     => array( //phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				// Exclude out of stock products.
				array(
					'key'     => '_stock_status',
					'value'   => 'outofstock',
					'compare' => 'NOT IN',
				),
			),
			'tax_query'      => array( //phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'simple',
				),
			),
		);

		$random_product = get_posts( $args );

		if ( isset( $random_product[0]->ID ) ) {
			$products = array(
				array(
					'product'     => $random_product[0]->ID,
					'unique_id'   => wcf()->utils->get_unique_id(),
					'add_to_cart' => true,
				),
			);
		}

		return $products;
	}

	/**
	 * Change the Shipping error messages HTML
	 *
	 * @param string $message shipping message.
	 *
	 * @return string
	 */
	public function change_shipping_message_html( $message ) {

		$checkout_id = _get_wcf_checkout_id();

		if ( ! $checkout_id ) {

			$checkout_id = isset( $_GET['wcf_checkout_id'] ) && ! empty( $_GET['wcf_checkout_id'] ) ? intval( wp_unslash( $_GET['wcf_checkout_id'] ) ) : 0; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( empty( $checkout_id ) ) {
			return $message;
		}

		$enabled_custom_shipping_message = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-custom-no-shipping-method-message-toggle' );

		if ( 'yes' === $enabled_custom_shipping_message ) {
			$custom_shipping_message = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-no-shipping-method-message' );

			$message = ! empty( $custom_shipping_message ) ? $custom_shipping_message : $message;

		}
		return "<span class='wcf-shipping-error-msg'>" . $message . '</span>';
	}

	/**
	 * Update cart total on button and order review mobile sction.
	 *
	 * @param string $fragments shipping message.
	 *
	 * @return array $fragments updated Woo fragments.
	 */
	public function add_updated_cart_price( $fragments ) {

		$checkout_id = _get_wcf_checkout_id();

		if ( ! $checkout_id ) {

			$checkout_id = isset( $_GET['wcf_checkout_id'] ) && ! empty( $_GET['wcf_checkout_id'] ) ? intval( wp_unslash( $_GET['wcf_checkout_id'] ) ) : 0; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( empty( $checkout_id ) ) {
			return $fragments;
		}
		ob_start();
		echo "<div class='wcf-customer-shipping'>";
		$this->wcf_cart_totals_shipping_html();
		echo '</div>';
		$wcf_shipping_method_html = ob_get_clean();

		ob_start();
		$this->wcf_order_review();
		$wcf_order_review = ob_get_clean();

		ob_start();
		$this->show_selected_shipping_method();
		$selected_shipping_html = ob_get_clean();

		$fragments['.woocommerce-checkout-review-order-table']               = $wcf_order_review;
		$fragments['.wcf-embed-checkout-form .wcf-shipping-methods-wrapper'] = $wcf_shipping_method_html;
		$fragments['.wcf-embed-checkout-form .woocommerce-checkout-review-order-table .cart-shipping'] = $selected_shipping_html;
		$fragments['.wcf-embed-checkout-form .wcf-customer-shipping']                                  = $wcf_shipping_method_html;
		$fragments['.wcf-embed-checkout-form .wcf-order-review-total']                                 = "<div class='wcf-order-review-total'>" . WC()->cart->get_total() . '</div>';


		return $fragments;
	}

	/**
	 * Array of order review toggler text.
	 *
	 * @param string $text array key to get specific value.
	 *
	 * @return string
	 */
	public function get_order_review_toggle_texts( $text = 'show_text' ) {

		$toggle_texts = apply_filters(
			'cartflows_order_review_toggle_texts',
			array(
				'show_text' => esc_html__( 'Show Order Summary', 'cartflows' ),
				'hide_text' => esc_html__( 'Hide Order Summary', 'cartflows' ),
			)
		);

		return $toggle_texts[ $text ];
	}

	/**
	 * Get WC shipping methods HTML for modern Checkout.
	 */
	public function wcf_cart_totals_shipping_html() {

		// Return if WooCommerce is not active. Also check for wc is exists or not.
		if ( ! wcf()->is_woo_active || ! function_exists( 'WC' ) ) {
			return;
		}

		$packages = WC()->shipping()->get_packages();
		if ( empty( $packages ) ) {
			WC()->cart->calculate_totals();
			$packages = WC()->shipping()->get_packages();
		}
		$first = true;

		foreach ( $packages as $i => $package ) {
			$chosen_method = isset( WC()->session->chosen_shipping_methods[ $i ] ) ? WC()->session->chosen_shipping_methods[ $i ] : '';
			$product_names = array();

			if ( count( $packages ) > 1 ) {
				foreach ( $package['contents'] as $item_id => $values ) {
					$product_names[ $item_id ] = $values['data']->get_name() . ' &times;' . $values['quantity'];
				}
				$product_names = apply_filters( 'woocommerce_shipping_package_details_array', $product_names, $package );
			}

			include CARTFLOWS_CHECKOUT_DIR . 'templates/checkout/shipping-methods.php';
			do_action( 'woocommerce_review_order_after_shipping' );

			$first = false;
		}
	}

	/**
	 * Get WC order review table HTML for modern Checkout.
	 */
	public function wcf_order_review() {

		// Return if Woo is not installed.
		if ( ! wcf()->is_woo_active ) {
			return;
		}

		$checkout_id = _get_wcf_checkout_id();
		
		if ( ! $checkout_id ) {
			$checkout_id = isset( $_GET['wcf_checkout_id'] ) && ! empty( $_GET['wcf_checkout_id'] ) ? intval( wp_unslash( $_GET['wcf_checkout_id'] ) ) : 0; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$checkout_layout               = wcf()->options->get_checkout_meta_value( $checkout_id, 'wcf-checkout-layout' );
		$path_to_order_review_template = apply_filters( 'cartflows_get_order_review_template_path', CARTFLOWS_CHECKOUT_DIR . 'templates/checkout/order-review-table.php', $checkout_layout );
		
		
		include $path_to_order_review_template;
	}

	/**
	 * Check for the CartFlows coupon field is enabled or disabled.
	 */
	public function is_custom_coupon_field_enabled() {

		$enabled = false;

		$coupon_enabled = apply_filters( 'woocommerce_coupons_enabled', true );
		$show_coupon    = apply_filters( 'cartflows_show_coupon_field', true );

		if ( $coupon_enabled && $show_coupon ) {
			$enabled = true;
		}

		return $enabled;
	}

	/**
	 * Add custom shipping method section if not multistep checkout.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function add_custom_shipping_section() {
		// Return if the current page is not a CartFlows Checkout page or if any plugin's styles are set to be skipped.
		if ( ! ( _is_wcf_checkout_type() || _is_wcf_doing_checkout_ajax() ) || ! apply_filters( 'cartflows_should_render_custom_shipping', true ) ) {
			return;
		}
		ob_start();
		echo "<div class='wcf-customer-shipping'>";
		$this->wcf_cart_totals_shipping_html();
		echo '</div>';
		ob_end_flush();
	}

	/**
	 * Render the order review shipping totals as a row that is collapsed by default.
	 * The cost stays visible so the order total reconciles without duplicating the shipping selector.
	 *
	 * @since 3.3.0
	 * @return void
	 */
	public static function collapsible_shipping_totals_html() {

		$packages      = WC()->shipping()->get_packages();
		$package_label = apply_filters( 'wcf_woocommerce_shipping_package_name', esc_html__( 'Shipping', 'cartflows' ) );
		$package_title = wp_strip_all_tags( $package_label );
		$has_rates     = false;

		foreach ( $packages as $package ) {
			if ( ! empty( $package['rates'] ) ) {
				$has_rates = true;
				break;
			}
		}

		if ( ! $has_rates ) {
			?>
			<tr class="woocommerce-shipping-totals shipping">
				<th><?php echo wp_kses_post( $package_label ); ?></th>
				<td data-title="<?php echo esc_attr( $package_title ); ?>">
					<?php echo wp_kses_post( self::get_shipping_unavailable_message() ); ?>
				</td>
			</tr>
			<?php
			return;
		}

		$chosen_methods    = WC()->session->get( 'chosen_shipping_methods' );
		$chosen_methods    = is_array( $chosen_methods ) ? $chosen_methods : array();
		$show_package_name = count( $packages ) > 1;
		?>
		<tr class="woocommerce-shipping-totals shipping wcf-shipping-totals-summary">
			<th>
				<button type="button" class="wcf-shipping-toggle" aria-expanded="false">
					<span class="wcf-shipping-toggle-label"><?php echo wp_kses_post( $package_label ); ?></span>
					<span class="wcf-shipping-toggle-icon cartflows-icon cartflows-cheveron-down" aria-hidden="true"></span>
				</button>
			</th>
			<td data-title="<?php echo esc_attr( $package_title ); ?>">
				<?php echo wp_kses_post( WC()->cart->get_cart_shipping_total() ); ?>
			</td>
		</tr>
		<tr class="wcf-shipping-totals-details" style="display: none;">
			<td colspan="2">
				<?php foreach ( $packages as $index => $package ) : ?>
					<?php
					$chosen_method = isset( $chosen_methods[ $index ] ) ? $chosen_methods[ $index ] : '';
					$destination   = WC()->countries->get_formatted_address( $package['destination'], ', ' );
					?>
					<div class="wcf-shipping-package">
						<?php if ( $show_package_name ) : ?>
							<?php /* translators: %d: shipping package number */ ?>
							<span class="wcf-shipping-package-name"><?php echo esc_html( sprintf( _x( 'Shipping %d', 'shipping packages', 'cartflows' ), $index + 1 ) ); ?></span>
						<?php endif; ?>
						<ul class="wcf-shipping-package-methods">
							<?php foreach ( $package['rates'] as $method ) : ?>
								<li class="<?php echo esc_attr( $method->id === $chosen_method ? 'wcf-shipping-method-chosen' : '' ); ?>">
									<?php echo wp_kses_post( wc_cart_totals_shipping_method_label( $method ) ); ?>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php if ( $destination ) : ?>
							<p class="woocommerce-shipping-destination">
								<?php
								// Translators: %s shipping destination.
								printf( esc_html__( 'Shipping to %s.', 'cartflows' ), '<strong>' . esc_html( $destination ) . '</strong>' );
								?>
							</p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Get the message shown when no shipping rate is available for the cart.
	 *
	 * @since 3.3.0
	 * @return string
	 */
	public static function get_shipping_unavailable_message() {

		$destination = '';

		foreach ( WC()->shipping()->get_packages() as $package ) {
			$destination = WC()->countries->get_formatted_address( $package['destination'], ', ' );
			break;
		}

		if ( ! WC()->customer->has_calculated_shipping() || ! $destination ) {
			return apply_filters( 'woocommerce_shipping_may_be_available_html', __( 'Enter your address to view shipping options.', 'cartflows' ) );
		}

		return apply_filters( 'woocommerce_no_shipping_available_html', __( 'There are no shipping options available. Please ensure that your address has been entered correctly, or contact us if you need any help.', 'cartflows' ) );
	}

	/**
	 * Show Selected Shipping Method in the order review table.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function show_selected_shipping_method() {
		if ( ( _is_wcf_checkout_type() || _is_wcf_doing_checkout_ajax() ) && WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) :
			$shipping_method = WC()->session->get( 'chosen_shipping_methods' );
			$shipping_method = is_array( $shipping_method ) ? sanitize_text_field( $shipping_method[0] ) : '';
			$shipping_cost   = '';
			
			// Use WC_Shipping to get the shipping packages.
			$packages = WC()->shipping()->get_packages();
			if ( ! empty( $packages ) ) {
				foreach ( $packages as $package ) {
					$formatted_destination   = WC()->countries->get_formatted_address( $package['destination'], ', ' );
					$has_calculated_shipping = WC()->customer->has_calculated_shipping(); 
					$available_methods       = $package['rates'];
					if ( ! empty( $available_methods ) && is_array( $available_methods ) && $shipping_method && isset( $available_methods[ $shipping_method ] ) ) {
						$rate          = $available_methods[ $shipping_method ];
						$shipping_cost = wc_cart_totals_shipping_method_label( $rate );
					} elseif ( ! $has_calculated_shipping || ! $formatted_destination ) {
						$shipping_cost = apply_filters( 'woocommerce_shipping_may_be_available_html', __( 'Enter your address to view shipping options.', 'cartflows' ) );
					}
				}
			} else {
				apply_filters( 'woocommerce_no_shipping_available_html', __( 'There are no shipping options available. Please ensure that your address has been entered correctly, or contact us if you need any help.', 'cartflows' ) );
			}

			?>
			<tr class="cart-shipping">
				<th><?php esc_html_e( 'Shipping', 'cartflows' ); ?></th>
				<td>
					<?php
					if ( empty( $shipping_cost ) ) {
						echo wp_kses_post( apply_filters( 'woocommerce_no_shipping_available_html', __( 'There are no shipping options available. Please ensure that your address has been entered correctly, or contact us if you need any help.', 'cartflows' ) ) );
					} else {
						echo wp_kses_post( $shipping_cost );
					}
					?>
				</td>
			</tr>
			<?php
		endif;
	}
}


/**
 *  Kicking this off by calling 'get_instance()' method
 */
Cartflows_Checkout_Markup::get_instance();
