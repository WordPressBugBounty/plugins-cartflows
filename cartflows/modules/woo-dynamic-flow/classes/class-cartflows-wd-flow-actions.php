<?php
/**
 * Dyanamic Flow Actions
 *
 * @package CartFlows
 */

/**
 * Initialization
 *
 * @since 1.0.0
 */
class Cartflows_Wd_Flow_Actions {

	/**
	 * Member Variable
	 *
	 * @var instance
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

		add_filter( 'cartflows_skip_configure_cart', array( $this, 'skip_cf_cart_configuration' ), 10, 2 );

		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'add_cf_hidden_fields' ) );
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'redirect_to_next_flow_step' ), 10, 2 );

		// Modern Cart's AJAX add to cart applies its own redirect filter instead of the WooCommerce one.
		add_filter( 'moderncart_woocommerce_add_to_cart_redirect', array( $this, 'redirect_to_next_flow_step' ), 10, 2 );

		// Before WC_Cart::calculate_totals() at 20, which saves the cart to the session.
		add_action( 'woocommerce_add_to_cart', array( $this, 'link_landing_product_to_flow' ), 10, 2 );
	}

	/**
	 * Skip Configure Cart Data.
	 *
	 * @param bool $skip_cart is skip cart.
	 * @param int  $checkout_id checkout id..
	 */
	public function skip_cf_cart_configuration( $skip_cart, $checkout_id ) {

		if ( isset( $_GET['cf-redirect'] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$skip_cart = true;
		}

		return $skip_cart;
	}

	/**
	 * Add hidden fields.
	 */
	public function add_cf_hidden_fields() {

		global $post, $wcf_step, $product;

		if ( $post && $wcf_step ) {

			$flow_id = $wcf_step->get_flow_id();
			$step_id = $wcf_step->get_step_id();

			echo '<input type="hidden" name="wcf-flow-id" value="' . absint( $flow_id ) . '"/>';
			echo '<input type="hidden" name="wcf-step-id" value="' . absint( $step_id ) . '"/>';

			if ( $product instanceof WC_Product ) {
				echo '<input type="hidden" name="wcf-step-token" value="' . esc_attr( $this->get_landing_form_token( absint( $step_id ), $product->get_id() ) ) . '"/>';
			}
		}
	}

	/**
	 * Link a product added with a landing step's button to that step's funnel.
	 * The order is tagged with the funnel only if the shopper then checks out on it.
	 *
	 * @param string $cart_item_key Cart item key.
	 * @param int    $product_id    Added product ID.
	 * @since x.x.x
	 * @return void
	 */
	public function link_landing_product_to_flow( $cart_item_key, $product_id ) {

		//phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token ties the step to the product.
		$step_id         = isset( $_REQUEST['wcf-step-id'] ) ? absint( $_REQUEST['wcf-step-id'] ) : 0;
		$form_product_id = isset( $_REQUEST['add-to-cart'] ) ? absint( $_REQUEST['add-to-cart'] ) : 0;
		$token           = isset( $_REQUEST['wcf-step-token'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['wcf-step-token'] ) ) : '';
		//phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $step_id || ! $form_product_id || ! hash_equals( $this->get_landing_form_token( $step_id, $form_product_id ), $token ) ) {
			return;
		}

		$product_id = absint( $product_id );

		// A grouped form adds its child products, so accept those as well as the form's own product.
		if ( $product_id !== $form_product_id ) {
			$form_product = wc_get_product( $form_product_id );

			if ( ! $form_product instanceof WC_Product_Grouped || ! in_array( $product_id, array_map( 'absint', $form_product->get_children() ), true ) ) {
				return;
			}
		}

		$flow_id = absint( Cartflows_Utils::get_instance()->get_flow_id_from_step_id( $step_id ) );

		// Set on the stored line, not as cart item data, so it still merges with the same product.
		if ( $flow_id && isset( WC()->cart->cart_contents[ $cart_item_key ] ) ) {
			WC()->cart->cart_contents[ $cart_item_key ]['wcf_linked_flow_id'] = $flow_id;
		}
	}

	/**
	 * Sign the step and product of a landing form, so neither can be swapped in the request.
	 *
	 * @param int $step_id    Landing step ID.
	 * @param int $product_id Product the form adds.
	 * @since x.x.x
	 * @return string
	 */
	private function get_landing_form_token( $step_id, $product_id ) {

		return wp_hash( 'wcf-landing-form|' . $step_id . '|' . $product_id );
	}

	/**
	 * Redirect to flow next step.
	 *
	 * @param string $redirect_url next step URL.
	 * @param string $product Product adding in cart.
	 */
	public function redirect_to_next_flow_step( $redirect_url, $product ) {

		if ( isset( $_REQUEST['wcf-step-id'] ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Recommended

			$step_id = intval( $_REQUEST['wcf-step-id'] ); //phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( CARTFLOWS_STEP_POST_TYPE !== get_post_type( $step_id ) ) {
				return $redirect_url;
			}

			$wcf_step_obj = wcf_get_step( $step_id );
			$next_step_id = $wcf_step_obj->get_direct_next_step_id();

			if ( $next_step_id ) {

				$redirect_url = add_query_arg(
					array(
						'cf-redirect' => true,
					),
					get_permalink( $next_step_id )
				);

				wc_clear_notices();
			}
		}

		return $redirect_url;
	}
}

/**
 *  Kicking this off by calling 'get_instance()' method
 */
Cartflows_Wd_Flow_Actions::get_instance();
