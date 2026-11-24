<?php
/**
 * CartFlows Black Friday 2026 dashboard nudges.
 *
 * Adds a dismissible deal bar to the top of the WordPress Dashboard and a
 * dismissible deal box to the Funnel Performance dashboard widget. Both
 * link to the CartFlows pricing page and stop showing after 5 December 2026.
 *
 * @package CartFlows
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cartflows_Black_Friday_Nudge.
 *
 * @since x.x.x
 */
class Cartflows_Black_Friday_Nudge {

	/**
	 * Local date-time (site timezone) the nudges stop showing: they show through 5 December 2026.
	 *
	 * @var string
	 */
	const END_DATE = '2026-12-06 00:00:00';

	/**
	 * Dismissible placements, each stored as its own user meta key.
	 *
	 * @var array<int, string>
	 */
	const PLACEMENTS = array( 'bar', 'widget' );

	/**
	 * User meta prefix holding the dismissal timestamp of one placement.
	 *
	 * @var string
	 */
	const DISMISS_META_PREFIX = 'cartflows_bf_2026_dismissed_';

	/**
	 * AJAX action (and nonce action) that dismisses one placement.
	 *
	 * @var string
	 */
	const AJAX_ACTION = 'cartflows_dismiss_bf_nudge';

	/**
	 * Shared filter that CartFlows, Cart Abandonment Recovery, Modern Cart and Power Coupons each add
	 * themselves to while their bar applies. Only the highest-priority plugin in the list shows a bar.
	 *
	 * @var string
	 */
	const BAR_CANDIDATES_FILTER = 'bsf_bf_2026_dashboard_bar_candidates';

	/**
	 * This plugin's key in the shared candidates list.
	 *
	 * @var string
	 */
	const BAR_SLUG = 'cartflows';

	/**
	 * Priority in the shared candidates list, lowest wins: CartFlows 10, Cart Abandonment Recovery 20,
	 * Modern Cart 30, Power Coupons 40.
	 *
	 * @var int
	 */
	const BAR_PRIORITY = 10;

	/**
	 * Instance.
	 *
	 * @access private
	 * @var self|null Class instance.
	 */
	private static $instance;

	/**
	 * Whether the shared styles and dismiss script were already printed on this request.
	 *
	 * @var bool
	 */
	private $assets_printed = false;

	/**
	 * Initiator.
	 *
	 * @since x.x.x
	 * @return self Initialised object of class.
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since x.x.x
	 */
	public function __construct() {
		// After the admin bar (priority 0), before the Screen Options tabs and admin notices.
		add_action( 'in_admin_header', array( $this, 'render_bar' ), 20 );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'dismiss' ) );
		add_filter( self::BAR_CANDIDATES_FILTER, array( $this, 'add_bar_candidate' ) );
	}

	/**
	 * Whether the Black Friday sale is still running.
	 *
	 * @since x.x.x
	 * @return bool
	 */
	public function is_sale_running() {

		$end = new DateTimeImmutable( self::END_DATE, wp_timezone() );

		/**
		 * Filters the Unix time the Black Friday nudges stop showing.
		 *
		 * @since x.x.x
		 * @param int $end_timestamp Unix timestamp. Defaults to the start of 6 December 2026 in the site timezone.
		 */
		$end_timestamp = (int) apply_filters( 'cartflows_bf_nudge_end_timestamp', $end->getTimestamp() );

		return time() < $end_timestamp;
	}

	/**
	 * Whether the current user is in the audience for the nudges, ignoring dismissals:
	 * administrators who do not already have the CartFlows Pro plan (the same
	 * audience that sees the locked cards in the dashboard widget), while the sale is running.
	 *
	 * @since x.x.x
	 * @return bool
	 */
	public function is_audience() {

		if ( ! $this->is_sale_running() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return ! ( _is_cartflows_pro() && is_wcf_pro_plan() );
	}

	/**
	 * Whether the current user dismissed a placement.
	 *
	 * @since x.x.x
	 * @param string $placement One of self::PLACEMENTS.
	 * @return bool
	 */
	public function is_dismissed( $placement ) {
		return ! empty( get_user_meta( get_current_user_id(), self::DISMISS_META_PREFIX . $placement, true ) );
	}

	/**
	 * Whether the current user should see a placement: in the audience and not dismissed.
	 *
	 * @since x.x.x
	 * @param string $placement One of self::PLACEMENTS.
	 * @return bool
	 */
	public function is_eligible( $placement ) {
		return in_array( $placement, self::PLACEMENTS, true ) && $this->is_audience() && ! $this->is_dismissed( $placement );
	}

	/**
	 * Add this plugin to the shared list of plugins that could show a Black Friday bar.
	 *
	 * @since x.x.x
	 * @param mixed $candidates Candidates keyed by plugin slug, each with a priority and a dismissed flag.
	 * @return array<string, array{priority: int, dismissed: bool}>
	 */
	public function add_bar_candidate( $candidates ) {

		$candidates = is_array( $candidates ) ? $candidates : array();

		if ( $this->is_audience() ) {
			$candidates[ self::BAR_SLUG ] = array(
				'priority'  => self::BAR_PRIORITY,
				'dismissed' => $this->is_dismissed( 'bar' ),
			);
		}

		return $candidates;
	}

	/**
	 * Whether this plugin's bar shows: it has the highest priority among the plugins whose bar applies,
	 * and the user has not dismissed it. The winner keeps the slot after a dismissal, so no other bar replaces it.
	 *
	 * @since x.x.x
	 * @return bool
	 */
	public function should_render_bar() {

		$candidates = apply_filters( self::BAR_CANDIDATES_FILTER, array() );

		if ( ! is_array( $candidates ) || empty( $candidates[ self::BAR_SLUG ] ) ) {
			return false;
		}

		$winner        = '';
		$best_priority = PHP_INT_MAX;

		foreach ( $candidates as $slug => $candidate ) {
			$priority = is_array( $candidate ) && isset( $candidate['priority'] ) ? (int) $candidate['priority'] : PHP_INT_MAX;

			// Ties go to the alphabetically first slug so every plugin picks the same winner.
			if ( $priority < $best_priority || ( $priority === $best_priority && strcmp( (string) $slug, $winner ) < 0 ) ) {
				$best_priority = $priority;
				$winner        = (string) $slug;
			}
		}

		return self::BAR_SLUG === $winner && empty( $candidates[ self::BAR_SLUG ]['dismissed'] );
	}

	/**
	 * Render the deal bar at the top of the WordPress Dashboard.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function render_bar() {

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'dashboard' !== $screen->id ) {
			return;
		}

		// One bar per site: only the highest-priority plugin among CartFlows, Cart Abandonment Recovery, Modern Cart and Power Coupons shows it.
		if ( ! $this->should_render_bar() ) {
			return;
		}

		$this->print_assets();

		$message = sprintf(
			/* translators: 1: opening strong tag, 2: closing strong tag, 3: product name, 4: discount, e.g. "56% OFF". */
			__( '%1$sBlack Friday Deal:%2$s Get %3$s for up to %4$s before it’s gone.', 'cartflows' ),
			'<strong>',
			'</strong>',
			'<strong>CartFlows Pro</strong>',
			'<span class="wcf-bf-off">' . esc_html__( '56% OFF', 'cartflows' ) . '</span>'
		);
		?>
		<div class="wcf-bf-bar" data-wcf-bf-placement="bar" data-wcf-bf-nonce="<?php echo esc_attr( wp_create_nonce( self::AJAX_ACTION ) ); ?>">
			<p class="wcf-bf-bar__text">
				<?php echo wp_kses( '<span class="wcf-bf-emoji" aria-hidden="true">🔥&nbsp;</span>' . $message . '<span class="wcf-bf-emoji" aria-hidden="true">&nbsp;🔥</span>', $this->allowed_message_html() ); ?>
			</p>
			<?php $this->render_cta( 'bfcm-dashboard-bar' ); ?>
			<?php $this->render_close_button(); ?>
		</div>
		<?php
	}

	/**
	 * Render the deal box inside the Funnel Performance dashboard widget.
	 *
	 * @since x.x.x
	 * @return bool True when the box was printed, so the widget can drop its own upgrade button.
	 */
	public function render_widget_box() {

		if ( ! $this->is_eligible( 'widget' ) ) {
			return false;
		}

		$this->print_assets();

		$title = sprintf(
			/* translators: 1: product name, 2: discount, e.g. "56% OFF". */
			__( 'Black Friday Deal: Get %1$s for up to %2$s', 'cartflows' ),
			'CartFlows Pro',
			'<span class="wcf-bf-off">' . esc_html__( '56% OFF', 'cartflows' ) . '</span>'
		);
		?>
		<div class="wcf-bf-box" data-wcf-bf-placement="widget" data-wcf-bf-nonce="<?php echo esc_attr( wp_create_nonce( self::AJAX_ACTION ) ); ?>">
			<?php $this->render_close_button(); ?>
			<p class="wcf-bf-box__title">
				<?php echo wp_kses( '<span class="wcf-bf-emoji" aria-hidden="true">🔥&nbsp;</span>' . $title . '<span class="wcf-bf-emoji" aria-hidden="true">&nbsp;🔥</span>', $this->allowed_message_html() ); ?>
			</p>
			<p class="wcf-bf-box__text"><?php esc_html_e( 'Grow every order with CartFlows Pro. Unlock order bumps, one-click upsells, A/B testing and more, before the deal is gone.', 'cartflows' ); ?></p>
			<?php $this->render_cta( 'bfcm-dashboard-widget' ); ?>
		</div>
		<?php

		return true;
	}

	/**
	 * AJAX handler: hide one placement for the current user.
	 *
	 * @since x.x.x
	 * @return void
	 */
	public function dismiss() {

		check_ajax_referer( self::AJAX_ACTION, 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartflows' ) ), 403 );
		}

		$placement = isset( $_POST['placement'] ) ? sanitize_key( wp_unslash( $_POST['placement'] ) ) : '';

		if ( ! in_array( $placement, self::PLACEMENTS, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown placement.', 'cartflows' ) ), 400 );
		}

		update_user_meta( get_current_user_id(), self::DISMISS_META_PREFIX . $placement, time() );

		wp_send_json_success();
	}

	/**
	 * Render the "Claim Offer" button.
	 *
	 * @since x.x.x
	 * @param string $utm_campaign UTM campaign naming the placement.
	 * @return void
	 */
	private function render_cta( $utm_campaign ) {

		$url = \Cartflows_Helper::get_upgrade_to_pro_link(
			'pricing',
			'',
			array(
				'utm_source'   => 'plugin-page',
				'utm_campaign' => $utm_campaign,
			)
		);
		?>
		<a class="wcf-bf-cta" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'Claim Offer', 'cartflows' ); ?>
			<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 8h10M9 4l4 4-4 4"/></svg>
		</a>
		<?php
	}

	/**
	 * Render the dismiss button.
	 *
	 * @since x.x.x
	 * @return void
	 */
	private function render_close_button() {
		?>
		<button type="button" class="wcf-bf-close" aria-label="<?php esc_attr_e( 'Dismiss this Black Friday offer', 'cartflows' ); ?>">
			<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M3 3l10 10M13 3L3 13"/></svg>
		</button>
		<?php
	}

	/**
	 * Tags allowed in the translated deal copy.
	 *
	 * @since x.x.x
	 * @return array<string, array<string, array<mixed>>>
	 */
	private function allowed_message_html() {
		return array(
			'strong' => array(),
			'span'   => array(
				'class'       => array(),
				'aria-hidden' => array(),
			),
		);
	}

	/**
	 * Print the styles and the dismiss script once per request.
	 *
	 * @since x.x.x
	 * @return void
	 */
	private function print_assets() {

		if ( $this->assets_printed ) {
			return;
		}

		$this->assets_printed = true;

		$config = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'action'  => self::AJAX_ACTION,
		);
		?>
		<style>
			.wcf-bf-bar { position: relative; display: flex; align-items: center; justify-content: center; gap: 14px; margin-inline-start: -20px; padding: 10px 52px; overflow: hidden; background: #fcf1ec; border-bottom: 1px solid #f7dccf; color: #3c434a; }
			.wcf-bf-bar::before, .wcf-bf-bar::after, .wcf-bf-box::before, .wcf-bf-box::after { content: ""; position: absolute; width: 200px; height: 200px; border-radius: 50%; background: radial-gradient(circle, rgba(240, 99, 53, .13) 0%, rgba(240, 99, 53, 0) 70%); pointer-events: none; }
			.wcf-bf-bar::before { left: -70px; top: -110px; }
			.wcf-bf-bar::after { right: -50px; bottom: -120px; }
			.wcf-bf-bar__text { position: relative; margin: 0; font-size: 14px; line-height: 1.5; color: #3c434a; }
			.wcf-bf-bar__text strong { color: #1d2327; font-weight: 600; }
			.wcf-bf-off { color: #f06335; font-weight: 700; }
			.wcf-bf-emoji { white-space: nowrap; }
			.wcf-bf-cta { position: relative; display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 4px; background: #f06335; box-shadow: 0 1px 2px rgba(217, 80, 31, .25); color: #fff; font-size: 13px; font-weight: 600; line-height: 1.4; text-decoration: none; white-space: nowrap; transition: background .15s ease, box-shadow .15s ease; }
			.wcf-bf-cta:hover, .wcf-bf-cta:focus { background: #d9501f; box-shadow: 0 3px 8px rgba(217, 80, 31, .3); color: #fff; }
			.wcf-bf-cta:focus-visible { outline: 2px solid #1d2327; outline-offset: 2px; }
			.wcf-bf-cta svg { flex: 0 0 auto; transition: transform .15s ease; }
			.wcf-bf-cta:hover svg { transform: translateX(2px); }
			.wcf-bf-close { position: absolute; inset-inline-end: 12px; top: 50%; transform: translateY(-50%); margin: 0; padding: 6px; border: 0; border-radius: 4px; background: none; color: #8c8f94; line-height: 0; cursor: pointer; }
			.wcf-bf-close:hover, .wcf-bf-close:focus { background: rgba(0, 0, 0, .05); color: #1d2327; }
			.wcf-bf-close:focus-visible { outline: 2px solid #1d2327; outline-offset: 1px; }
			.wcf-bf-box { position: relative; overflow: hidden; margin-bottom: 14px; padding: 20px 36px 22px; border: 1px solid #f7dccf; border-radius: 8px; background: #fcf1ec; text-align: center; }
			.wcf-bf-box::before, .wcf-bf-box::after { width: 180px; height: 180px; background: radial-gradient(circle, rgba(240, 99, 53, .16) 0%, rgba(240, 99, 53, 0) 70%); }
			.wcf-bf-box::before { left: -70px; top: -90px; }
			.wcf-bf-box::after { right: -70px; bottom: -100px; }
			.wcf-bf-box__title { position: relative; margin: 0 0 6px; font-size: 16px; font-weight: 700; line-height: 1.4; color: #1d2327; }
			.wcf-bf-box__text { position: relative; max-width: 440px; margin: 0 auto 16px; font-size: 13.5px; line-height: 1.55; color: #3c434a; }
			.wcf-bf-box .wcf-bf-cta { padding: 10px 22px; border-radius: 6px; font-size: 14px; }
			.wcf-bf-box .wcf-bf-close { top: 10px; inset-inline-end: 10px; transform: none; z-index: 1; }
			@media screen and (max-width: 960px) {
				.wcf-bf-bar { flex-wrap: wrap; gap: 10px; padding: 12px 40px; text-align: center; }
				.wcf-bf-bar__text { flex-basis: 100%; }
				.wcf-bf-bar .wcf-bf-close { top: 8px; transform: none; }
			}
			@media screen and (max-width: 782px) {
				.wcf-bf-bar { margin-inline-start: -10px; }
			}
			/* Below 600px core clears the admin bar with #wpbody padding, so shift the bar into that space. */
			@media screen and (max-width: 600px) {
				.wcf-bf-bar { top: 46px; }
			}
		</style>
		<script>
			( function ( config ) {
				document.addEventListener( 'click', function ( event ) {
					var button = event.target && event.target.closest ? event.target.closest( '.wcf-bf-close' ) : null;
					var nudge = button ? button.closest( '[data-wcf-bf-placement]' ) : null;

					if ( ! nudge ) {
						return;
					}

					var data = new window.FormData();
					data.append( 'action', config.action );
					data.append( 'security', nudge.getAttribute( 'data-wcf-bf-nonce' ) );
					data.append( 'placement', nudge.getAttribute( 'data-wcf-bf-placement' ) );

					// Once the widget's deal box is gone, the widget's "Upgrade to Pro" button takes its place again.
					var fallback = 'widget' === nudge.getAttribute( 'data-wcf-bf-placement' ) && nudge.parentNode ? nudge.parentNode.querySelector( '[data-wcf-bf-fallback]' ) : null;
					var setDismissed = function ( dismissed ) {
						nudge.style.display = dismissed ? 'none' : '';

						if ( fallback ) {
							fallback.hidden = ! dismissed;
						}
					};

					// Hide it right away, and bring it back if the dismissal is not saved so the user can try again.
					var restore = function () {
						setDismissed( false );
					};

					setDismissed( true );

					window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } )
						.then( function ( response ) {
							return response.ok ? response.json() : null;
						} )
						.then( function ( result ) {
							if ( ! result || ! result.success ) {
								restore();
							}
						} )
						.catch( restore );
				} );
			} )( <?php echo wp_json_encode( $config ); ?> );
		</script>
		<?php
	}
}

Cartflows_Black_Friday_Nudge::get_instance();
