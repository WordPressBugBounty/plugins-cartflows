<?php
/**
 * Dynamic flow product actions.
 *
 * @package CartFlows
 */

/**
 * Initialization
 *
 * @since 1.0.0
 */
class Cartflows_Wd_Flow_Product_Actions {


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

		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'redirect_to_next_flow_step' ), 99, 2 );

		// Modern Cart's AJAX add to cart applies its own redirect filter instead of the WooCommerce one.
		add_filter( 'moderncart_woocommerce_add_to_cart_redirect', array( $this, 'redirect_to_next_flow_step' ), 99, 2 );

		add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'change_add_to_cart_button_text' ), 10, 2 );
	}

	/**
	 * Whether adding this product sends the shopper into the given funnel.
	 * Read-only twin of the checks in redirect_to_next_flow_step().
	 *
	 * @param int $product_id Product ID (the parent ID for a variation).
	 * @param int $flow_id    Funnel ID.
	 * @since x.x.x
	 * @return bool
	 */
	public function is_redirected_to_flow( $product_id, $flow_id ) {

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		$redirect_flow_id = $product->get_meta( 'cartflows_redirect_flow_id' );

		return $flow_id > 0
			&& is_scalar( $redirect_flow_id )
			&& intval( $redirect_flow_id ) === $flow_id
			&& 'no' !== $product->get_meta( 'cartflows_redirect_add_to_cart' )
			&& 'publish' === get_post_status( $flow_id );
	}

	/**
	 * Redirect to flow step.
	 *
	 * @param string     $redirect_url Flow URL.
	 * @param WC_Product $product Product.
	 */
	public function redirect_to_next_flow_step( $redirect_url, $product ) {

		// Modern Cart's product lookup is filterable and can pass false, so only act on real products.
		if ( $product instanceof WC_Product ) {

			$flow_id = intval( $product->get_meta( 'cartflows_redirect_flow_id' ) );

			if ( ! empty( $flow_id ) ) {

				$funnel_status = get_post_status( intval( $flow_id ) );

				// Return the default redirect URL if flow is deleted permanently or not published.
				if ( false === $funnel_status || 'publish' !== $funnel_status ) {
					if ( false === $funnel_status ) {
						// Delete the selected flow ID option from the product meta. WooCommerce
						// CRUD only stages the change, so it has to be saved or the stale meta
						// survives and this lookup repeats on every add-to-cart.
						$product->delete_meta_data( 'cartflows_redirect_flow_id' );
						$product->save();
					}
					return $redirect_url;
				}

				// The merchant kept the funnel for other features but switched the redirect off.
				if ( 'no' === $product->get_meta( 'cartflows_redirect_add_to_cart' ) ) {
					return $redirect_url;
				}

				$steps        = get_post_meta( $flow_id, 'wcf-steps', true );
				$next_step_id = false;

				if ( is_array( $steps ) && ! empty( $steps ) && isset( $steps[0]['id'] ) ) {

					$next_step_id = intval( $steps[0]['id'] );
				}

				if ( ! empty( $next_step_id ) ) {

					$redirect_url = add_query_arg(
						array(
							'cf-redirect' => true,
						),
						get_permalink( $next_step_id )
					);

					wc_clear_notices();
				}
			}
		}

		return $redirect_url;
	}

	/**
	 * Change Add to cart text.
	 *
	 * @param string $add_to_cart_text Default text.
	 * @param object $product Product.
	 * @return string $add_to_cart_text Modified button name.
	 */
	public function change_add_to_cart_button_text( $add_to_cart_text, $product ) {

		if ( $product ) {

			$new_text = esc_html( wp_unslash( $product->get_meta( 'cartflows_add_to_cart_text' ) ) );

			if ( ! empty( $new_text ) ) {

				$add_to_cart_text = $new_text;
			}
		}

		return $add_to_cart_text;
	}
}

/**
 *  Kicking this off by calling 'get_instance()' method
 */
Cartflows_Wd_Flow_Product_Actions::get_instance();
