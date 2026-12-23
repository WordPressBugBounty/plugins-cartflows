<?php
/**
 * CARTFLOWS Helper.
 *
 * @package CARTFLOWS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Cartflows_Helper.
 */
class Cartflows_Helper {

	/**
	 * Instance
	 *
	 * @since 1.0.0
	 * @var object Class object.
	 * @access private
	 */
	private static $instance;

	/**
	 * Initiator
	 *
	 * @since 1.0.0
	 * @return object initialized object of class.
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Common global data
	 *
	 * @var zapier
	 */
	private static $common = null;

	/**
	 * Common Debug data
	 *
	 * @var debug_data
	 */
	private static $debug_data = null;


	/**
	 * Permalink settings
	 *
	 * @var permalink_setting
	 */
	private static $permalink_setting = null;

	/**
	 * Google Analytics Settings
	 *
	 * @var permalink_setting
	 */
	private static $google_analytics_settings = null;

	/**
	 * Installed Plugins
	 *
	 * @since 1.1.4
	 *
	 * @access private
	 * @var array Installed plugins list.
	 */
	private static $installed_plugins = null;

	/**
	 * Checkout Fields
	 *
	 * @var checkout_fields
	 */
	private static $checkout_fields = null;

	/**
	 * Facebook pixel global data
	 *
	 * @var faceboook
	 */
	private static $facebook = null;

	/**
	 * Facebook pixel global data
	 *
	 * @var tiktok
	 */
	private static $tiktok = null;

	/**
	 * Pinterest tag global data
	 *
	 * @var tiktok
	 */
	private static $pinterest = null;

	/**
	 * Google Ads settings
	 *
	 * @since 2.1.0
	 * @var array|null
	 */
	private static $google_ads_settings = null;

	/**
	 * Snapchat pixel global data
	 *
	 * @since 2.1.0
	 * @var array|null
	 */
	private static $snapchat = null;

	/**
	 * Returns an option from the database for the admin settings page.
	 *
	 * Note: Note: Use this function to access any properties to front-end of the website.
	 *
	 * @param  string  $key     The option key.
	 * @param  mixed   $default Option default value if option is not available.
	 * @param  boolean $network_override Whether to allow the network admin setting to be overridden on subsites.
	 * @return string           Return the option value
	 */
	public static function get_admin_settings_option( $key, $default = false, $network_override = false ) {

		// Get the site-wide option if we're in the network admin.
		if ( $network_override && is_multisite() ) {
			$value = get_site_option( $key, $default );
		} else {
			$value = get_option( $key, $default );
		}

		return $value;
	}

	/**
	 * Updates an option from the admin settings page.
	 *
	 * Note: Use this function to access any properties to front-end of the website.
	 *
	 * @param string $key       The option key.
	 * @param mixed  $value     The value to update.
	 * @param bool   $network   Whether to allow the network admin setting to be overridden on subsites.
	 * @return mixed
	 */
	public static function update_admin_settings_option( $key, $value, $network = false ) {

		// Update the site-wide option since we're in the network admin.
		if ( $network && is_multisite() ) {
			update_site_option( $key, $value );
		} else {
			update_option( $key, $value );
		}
	}

	/**
	 * Get single setting
	 *
	 * @since 1.1.4
	 *
	 * @param  string $key Option key.
	 * @param  string $default Option default value if not exist.
	 * @return mixed
	 */
	public static function get_common_setting( $key = '', $default = '' ) {
		$settings = self::get_common_settings();

		if ( $settings && array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return $default;
	}

	/**
	 * This function retrieves global option from database
	 *
	 * @param string $key option meta_key.
	 * @return mixed
	 * @since X.X.X
	 */
	public static function get_global_setting( $key ) {
		$default_global = apply_filters(
			'cartflows_global_settings_default',
			array(
				'_cartflows_store_checkout' => false,
			)
		);

		$value = get_option( $key, false );

		// A store checkout removed outside CartFlows leaves a dangling ID; treat it as unset.
		if ( '_cartflows_store_checkout' === $key && is_numeric( $value ) && ! self::is_live_flow( (int) $value ) ) {
			// Heal, once and in admin only, a site whose option dangled before the cleanup hooks existed.
			if ( is_admin() ) {
				self::clear_store_checkout( (int) $value );
			}

			$value = false;
		}

		if ( empty( $value ) && isset( $default_global[ $key ] ) ) {
			$value = $default_global[ $key ];
		}

		return $value;
	}

	/**
	 * Whether the given ID is an existing, non-trashed flow.
	 *
	 * @param int $flow_id Flow ID.
	 * @return bool
	 */
	public static function is_live_flow( $flow_id ) {
		$flow = get_post( $flow_id );

		return $flow instanceof WP_Post && CARTFLOWS_FLOW_POST_TYPE === $flow->post_type && 'trash' !== $flow->post_status;
	}

	/**
	 * Unset the store checkout when the given flow is the store checkout.
	 *
	 * @param int  $flow_id  Flow ID being trashed or deleted.
	 * @param bool $remember Keep the settings on the flow so restoring it from the trash brings them back.
	 * @return void
	 */
	public static function clear_store_checkout( $flow_id, $remember = false ) {
		$store_checkout_id = get_option( '_cartflows_store_checkout', false );

		if ( ! is_numeric( $store_checkout_id ) || (int) $store_checkout_id !== (int) $flow_id ) {
			return;
		}

		$common_settings = self::get_common_settings();

		if ( $remember ) {
			update_post_meta(
				$flow_id,
				'wcf-store-checkout-backup',
				array(
					'old_global_checkout'      => get_option( '_cartflows_old_global_checkout', false ),
					'global_checkout'          => $common_settings['global_checkout'] ?? '',
					'override_global_checkout' => $common_settings['override_global_checkout'] ?? 'disable',
				)
			);
		}

		delete_option( '_cartflows_store_checkout' );
		delete_option( '_cartflows_old_global_checkout' );

		$common_settings['global_checkout']          = '';
		$common_settings['override_global_checkout'] = 'disable';
		self::update_admin_settings_option( '_cartflows_common', $common_settings, false );
	}

	/**
	 * Make a flow restored from the trash the store checkout again, if it was one and the slot is still free.
	 *
	 * @param int $flow_id Flow ID restored from the trash.
	 * @return void
	 */
	public static function restore_store_checkout( $flow_id ) {
		$backup = get_post_meta( $flow_id, 'wcf-store-checkout-backup', true );

		delete_post_meta( $flow_id, 'wcf-store-checkout-backup' );

		if ( ! is_array( $backup ) || ! empty( self::get_global_setting( '_cartflows_store_checkout' ) ) ) {
			return;
		}

		update_option( '_cartflows_store_checkout', $flow_id );

		if ( ! empty( $backup['old_global_checkout'] ) ) {
			update_option( '_cartflows_old_global_checkout', $backup['old_global_checkout'] );
		}

		$common_settings                             = self::get_common_settings();
		$common_settings['global_checkout']          = $backup['global_checkout'] ?? '';
		$common_settings['override_global_checkout'] = $backup['override_global_checkout'] ?? 'disable';
		self::update_admin_settings_option( '_cartflows_common', $common_settings, false );
	}

	/**
	 * Copy a post's meta to a freshly cloned post in one query, then drop the clone's meta cache.
	 * Skips `_wp_old_slug` and keys the clone already has, which wp_insert_post() hooks may have written.
	 *
	 * @param int $from_id Source post ID.
	 * @param int $to_id   Clone post ID.
	 * @return void
	 */
	public static function copy_post_meta( $from_id, $to_id ) {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d", $from_id )
		);

		// Read from the database, not the cache, which may be stale at this point.
		$existing = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT DISTINCT meta_key FROM $wpdb->postmeta WHERE post_id = %d", $to_id )
		);

		$skip   = array_flip( array_merge( array( '_wp_old_slug' ), $existing ) );
		$values = array();

		foreach ( $rows as $row ) {
			if ( isset( $skip[ $row->meta_key ] ) ) {
				continue;
			}

			$values[] = $wpdb->prepare( '( %d, %s, %s )', $to_id, $row->meta_key, $row->meta_value );
		}

		if ( ! empty( $values ) ) {
			$wpdb->query( "INSERT INTO $wpdb->postmeta (post_id, meta_key, meta_value) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		}

		// The raw insert skips the meta cache that wp_insert_post() hooks may have primed, so drop it.
		wp_cache_delete( $to_id, 'post_meta' );
	}

	/**
	 * Repoint the step IDs stored in a cloned funnel's routing meta to the cloned steps.
	 * IDs outside the map are left alone; the two filters below supply the single-ID and list-of-rows meta keys.
	 *
	 * @since x.x.x
	 * @param array<int,int>                 $step_id_map    Origin step ID => cloned step ID.
	 * @param array<int,array<string,mixed>> $new_flow_steps Cloned steps, each carrying an 'id'.
	 * @return void
	 */
	public static function remap_cloned_step_ids( $step_id_map, $new_flow_steps ) {

		if ( ! is_array( $step_id_map ) || empty( $step_id_map ) || ! is_array( $new_flow_steps ) || empty( $new_flow_steps ) ) {
			return;
		}

		// Empty in free; the offer module (Pro) contributes the keys for both shapes.
		$flat_keys = apply_filters( 'cartflows_clone_flow_step_id_meta_keys', array() );
		$flat_keys = is_array( $flat_keys ) ? $flat_keys : array();

		$nested_keys = apply_filters( 'cartflows_clone_flow_step_id_nested_meta_keys', array() );
		$nested_keys = is_array( $nested_keys ) ? $nested_keys : array();

		if ( empty( $flat_keys ) && empty( $nested_keys ) ) {
			return;
		}

		foreach ( $new_flow_steps as $cloned_step ) {

			$id_raw         = isset( $cloned_step['id'] ) && is_scalar( $cloned_step['id'] ) ? $cloned_step['id'] : 0;
			$cloned_step_id = absint( $id_raw );

			if ( ! $cloned_step_id ) {
				continue;
			}

			// Scalar routing meta.
			foreach ( $flat_keys as $meta_key ) {

				if ( ! is_string( $meta_key ) || '' === $meta_key ) {
					continue;
				}

				$stored     = get_post_meta( $cloned_step_id, $meta_key, true );
				$old_target = is_scalar( $stored ) ? absint( $stored ) : 0;

				if ( $old_target && isset( $step_id_map[ $old_target ] ) ) {
					update_post_meta( $cloned_step_id, $meta_key, absint( $step_id_map[ $old_target ] ) );
				}
			}

			// Nested routing meta: a list of rows, each an array whose named sub-fields hold step IDs.
			foreach ( $nested_keys as $meta_key => $sub_fields ) {

				if ( ! is_string( $meta_key ) || '' === $meta_key || ! is_array( $sub_fields ) || empty( $sub_fields ) ) {
					continue;
				}

				$rows = get_post_meta( $cloned_step_id, $meta_key, true );

				if ( ! is_array( $rows ) || empty( $rows ) ) {
					continue;
				}

				$changed = false;

				foreach ( $rows as $row_index => $row ) {

					if ( ! is_array( $row ) ) {
						continue;
					}

					foreach ( $sub_fields as $sub_field ) {

						if ( ! is_string( $sub_field ) || ! isset( $row[ $sub_field ] ) || ! is_scalar( $row[ $sub_field ] ) ) {
							continue;
						}

						$old_target = absint( $row[ $sub_field ] );

						if ( $old_target && isset( $step_id_map[ $old_target ] ) ) {
							// Keep the stored type, so strict comparisons still match.
							$rows[ $row_index ][ $sub_field ] = is_string( $row[ $sub_field ] )
								? (string) absint( $step_id_map[ $old_target ] )
								: absint( $step_id_map[ $old_target ] );
							$changed                          = true;
						}
					}
				}

				if ( $changed ) {
					update_post_meta( $cloned_step_id, $meta_key, $rows );
				}
			}
		}
	}

	/**
	 * Get single debug options
	 *
	 * @since 1.1.4
	 *
	 * @param  string $key Option key.
	 * @param  string $default Option default value if not exist.
	 * @return mixed
	 */
	public static function get_debug_setting( $key = '', $default = '' ) {
		$debug_data = self::get_debug_settings();

		if ( $debug_data && array_key_exists( $key, $debug_data ) ) {
			return $debug_data[ $key ];
		}

		return $default;
	}

	/**
	 * Get required plugins for page builder
	 *
	 * @since 1.1.4
	 *
	 * @param  string $page_builder_slug Page builder slug.
	 * @param  string $default Default page builder.
	 * @return array selected page builder required plugins list.
	 */
	public static function get_required_plugins_for_page_builder( $page_builder_slug = '', $default = 'elementor' ) {
		$plugins = self::get_plugins_groupby_page_builders();

		if ( array_key_exists( $page_builder_slug, $plugins ) ) {
			return $plugins[ $page_builder_slug ];
		}

		return $plugins[ $default ];
	}

	/**
	 * Get Plugins list by page builder.
	 *
	 * @since 1.1.4
	 *
	 * @return array Required Plugins list.
	 */
	public static function get_plugins_groupby_page_builders() {

		$divi_status  = self::get_plugin_status( 'divi-builder/divi-builder.php' );
		$theme_status = 'not-installed';
		if ( $divi_status ) {
			if ( true === Cartflows_Compatibility::get_instance()->is_divi_theme_installed() ) {
				$theme_status = 'installed';
				if ( false === Cartflows_Compatibility::get_instance()->is_divi_enabled() ) {
					$theme_status = 'deactivate';
					$divi_status  = 'activate';
				} else {
					$divi_status = '';
				}
			}
		}

		$plugins = array(
			'elementor'      => array(
				'title'   => 'Elementor',
				'plugins' => array(
					array(
						'slug'   => 'elementor', // For download from wp.org.
						'init'   => 'elementor/elementor.php',
						'status' => self::get_plugin_status( 'elementor/elementor.php' ),
					),
				),
			),
			'gutenberg'      => array(
				'title'   => 'Spectra',
				'plugins' => array(
					array(
						'slug'   => 'ultimate-addons-for-gutenberg', // For download from wp.org.
						'init'   => 'ultimate-addons-for-gutenberg/ultimate-addons-for-gutenberg.php',
						'status' => self::get_plugin_status( 'ultimate-addons-for-gutenberg/ultimate-addons-for-gutenberg.php' ),
					),
				),
			),
			'divi'           => array(
				'title'         => 'Divi',
				'theme-status'  => $theme_status,
				'plugin-status' => $divi_status,
				'plugins'       => array(
					array(
						'slug'   => 'divi-builder', // For download from wp.org.
						'init'   => 'divi-builder/divi-builder.php',
						'status' => $divi_status,
					),
				),
			),
			'beaver-builder' => array(
				'title'   => 'Beaver Builder',
				'plugins' => array(),
			),
		);

		// Check Pro Exist.
		if ( file_exists( WP_PLUGIN_DIR . '/bb-plugin/fl-builder.php' ) && ! is_plugin_active( 'beaver-builder-lite-version/fl-builder.php' ) ) {
			$plugins['beaver-builder']['plugins'][] = array(
				'slug'   => 'bb-plugin',
				'init'   => 'bb-plugin/fl-builder.php',
				'status' => self::get_plugin_status( 'bb-plugin/fl-builder.php' ),
			);
		} else {
			$plugins['beaver-builder']['plugins'][] = array(
				'slug'   => 'beaver-builder-lite-version', // For download from wp.org.
				'init'   => 'beaver-builder-lite-version/fl-builder.php',
				'status' => self::get_plugin_status( 'beaver-builder-lite-version/fl-builder.php' ),
			);
		}

		if ( file_exists( WP_PLUGIN_DIR . '/bb-ultimate-addon/bb-ultimate-addon.php' ) && ! is_plugin_active( 'ultimate-addons-for-beaver-builder-lite/bb-ultimate-addon.php' ) ) {
			$plugins['beaver-builder']['plugins'][] = array(
				'slug'   => 'bb-ultimate-addon',
				'init'   => 'bb-ultimate-addon/bb-ultimate-addon.php',
				'status' => self::get_plugin_status( 'bb-ultimate-addon/bb-ultimate-addon.php' ),
			);
		} else {
			$plugins['beaver-builder']['plugins'][] = array(
				'slug'   => 'ultimate-addons-for-beaver-builder-lite', // For download from wp.org.
				'init'   => 'ultimate-addons-for-beaver-builder-lite/bb-ultimate-addon.php',
				'status' => self::get_plugin_status( 'ultimate-addons-for-beaver-builder-lite/bb-ultimate-addon.php' ),
			);
		}

		return $plugins;
	}

	/**
	 * Determine the status of a given plugin.
	 *
	 * Returns 'install' if the plugin is not installed,
	 * 'activate' if installed but not active,
	 * 'inactive' if installed and active but $send_active is not true,
	 * or 'active' if installed and active and $send_active is true.
	 *
	 * @since 1.1.4
	 *
	 * @param  string $plugin_init_file Plugin init file (e.g., 'plugin-folder/plugin-file.php').
	 * @param  bool   $send_active      If true, returns 'active' for active plugins; otherwise returns 'inactive'.
	 * @return string  The status: 'install', 'activate', 'inactive', or 'active'.
	 */
	public static function get_plugin_status( $plugin_init_file, $send_active = false ) {

		if ( null == self::$installed_plugins ) {
			self::$installed_plugins = get_plugins();
		}

		if ( $send_active && is_plugin_active( $plugin_init_file ) ) {
			return 'active';
		}

		$plugin_status = '';

		if ( ! isset( self::$installed_plugins[ $plugin_init_file ] ) ) {
			$plugin_status = 'install';
		} elseif ( ! is_plugin_active( $plugin_init_file ) ) {
			$plugin_status = 'activate';
		} else {
			$plugin_status = 'inactive';
		}

		return $plugin_status;
	}

	/**
	 * Get zapier settings.
	 *
	 * @return array
	 */
	public static function get_common_settings() {

		if ( null === self::$common ) {

			$common_default = apply_filters(
				'cartflows_common_settings_default',
				array(
					'global_checkout'          => '',
					'override_global_checkout' => 'enable',
					'override_store_order_pay' => 'disable',
					'disallow_indexing'        => 'disable',
					'default_page_builder'     => 'elementor',
				)
			);

			$common = self::get_admin_settings_option( '_cartflows_common', false, false );

			$common = wp_parse_args( $common, $common_default );

			if ( ! did_action( 'wp' ) ) {
				return $common;
			} else {
				self::$common = $common;
			}
		}

		return self::$common;
	}

	/**
	 * Get debug settings data.
	 *
	 * @return array
	 */
	public static function get_debug_settings() {

		if ( null === self::$debug_data ) {

			$debug_data_default = apply_filters(
				'cartflows_debug_settings_default',
				array(
					'allow_minified_files' => 'disable',
				)
			);

			$debug_data = self::get_admin_settings_option( '_cartflows_debug_data', false, false );

			$debug_data = wp_parse_args( $debug_data, $debug_data_default );

			if ( ! did_action( 'wp' ) ) {
				return $debug_data;
			} else {
				self::$debug_data = $debug_data;
			}
		}

		return self::$debug_data;
	}


	/**
	 * Get debug settings data.
	 *
	 * @return  array.
	 */
	public static function get_permalink_settings() {

		if ( null === self::$permalink_setting ) {

			$permalink_default = apply_filters(
				'cartflows_permalink_settings_default',
				array(
					'permalink'           => CARTFLOWS_STEP_PERMALINK_SLUG,
					'permalink_flow_base' => CARTFLOWS_FLOW_PERMALINK_SLUG,
					'permalink_structure' => '',

				)
			);

			$permalink_data = self::get_admin_settings_option( '_cartflows_permalink', false, false );

			$permalink_data = wp_parse_args( $permalink_data, $permalink_default );

			if ( ! did_action( 'wp' ) ) {
				return $permalink_data;
			} else {
				self::$permalink_setting = $permalink_data;
			}
		}

		return self::$permalink_setting;
	}


	/**
	 * Get debug settings data.
	 *
	 * @return  array.
	 */
	public static function get_google_analytics_settings() {

		if ( null === self::$google_analytics_settings ) {

			$google_analytics_settings_default = apply_filters(
				'cartflows_google_analytics_settings_default',
				array(
					'enable_google_analytics'          => 'disable',
					'enable_google_analytics_for_site' => 'disable',
					'google_analytics_id'              => '',
					'enable_begin_checkout'            => 'enable',
					'enable_add_to_cart'               => 'enable',
					'enable_optin_lead'                => 'enable',
					'enable_add_payment_info'          => 'enable',
					'enable_purchase_event'            => 'enable',
				)
			);

			$google_analytics_settings_data = self::get_admin_settings_option( '_cartflows_google_analytics', false, true );

			$google_analytics_settings_data = wp_parse_args( $google_analytics_settings_data, $google_analytics_settings_default );

			if ( ! did_action( 'wp' ) ) {
				return $google_analytics_settings_data;
			} else {
				self::$google_analytics_settings = $google_analytics_settings_data;
			}
		}

		return self::$google_analytics_settings;
	}

	/**
	 * Get Checkout field.
	 *
	 * @param string $key Field key.
	 * @param int    $post_id Post id.
	 * @return array.
	 */
	public static function get_checkout_fields( $key, $post_id ) {

		$saved_fields = get_post_meta( $post_id, 'wcf_fields_' . $key, true );

		if ( ! $saved_fields ) {
			$saved_fields = array();
		}

		$fields = array_filter( $saved_fields );

		if ( empty( $fields ) ) {
			if ( 'billing' === $key || 'shipping' === $key ) {

				$fields = WC()->countries->get_address_fields( WC()->countries->get_base_country(), $key . '_' );

				update_post_meta( $post_id, 'wcf_fields_' . $key, $fields );
			}
		}

		return $fields;
	}

	/**
	 * Get Optin fields.
	 *
	 * @return array.
	 */
	public static function get_optin_default_fields() {

		$optin_fields = array(
			'billing_first_name' => array(
				'label'        => __( 'First name', 'cartflows' ),
				'required'     => true,
				'class'        => array(
					'form-row-first',
				),
				'autocomplete' => 'given-name',
				'priority'     => 10,
			),
			'billing_last_name'  => array(
				'label'        => __( 'Last name', 'cartflows' ),
				'required'     => true,
				'class'        => array(
					'form-row-last',
				),
				'autocomplete' => 'family-name',
				'priority'     => 20,
			),
			'billing_email'      => array(
				'label'        => __( 'Email address', 'cartflows' ),
				'required'     => true,
				'type'         => 'email',
				'class'        => array(
					'form-row-wide',
				),
				'validate'     => array(
					'email',
				),
				'autocomplete' => 'email username',
				'priority'     => 30,
			),
		);

		return $optin_fields;
	}

	/**
	 * Get Optin field.
	 *
	 * @param string $key Field key.
	 * @param int    $post_id Post id.
	 * @return array.
	 */
	public static function get_optin_fields( $key, $post_id ) {

		$saved_fields = get_post_meta( $post_id, 'wcf_fields_' . $key, true );

		if ( ! $saved_fields ) {
			$saved_fields = array();
		}

		$fields = array_filter( $saved_fields );

		if ( empty( $fields ) ) {
			if ( 'billing' === $key ) {

				$fields = self::get_optin_default_fields();

				update_post_meta( $post_id, 'wcf_fields_' . $key, $fields );
			}
		}

		return $fields;
	}

	/**
	 * Get meta options
	 *
	 * @since 1.0.0
	 * @param  int    $post_id     Product ID.
	 * @param  string $key      Meta Key.
	 * @param  string $default      Default value.
	 * @return string           Meta Value.
	 */
	public static function get_meta_option( $post_id, $key, $default = '' ) {

		$value = get_post_meta( $post_id, $key, true );

		if ( ! $value ) {
			$value = $default;
		}

		return $value;
	}

	/**
	 * Check if Elementor page builder is installed
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 */
	public static function is_elementor_installed() {
		$path    = 'elementor/elementor.php';
		$plugins = get_plugins();

		return isset( $plugins[ $path ] );
	}

	/**
	 * Check if Step has product assigned.
	 *
	 * @since 1.0.0
	 * @param int $step_id step ID.
	 *
	 * @access public
	 */
	public static function has_product_assigned( $step_id ) {

		$step_type = get_post_meta( $step_id, 'wcf-step-type', true );

		$has_product_assigned = false;

		if ( 'checkout' === $step_type ) {
			$product = get_post_meta( $step_id, 'wcf-checkout-products', true );

			if ( ! empty( $product ) && isset( $product[0]['product'] ) ) {
				$has_product_assigned = true;
			}
		} elseif ( 'optin' === $step_type ) {
			$product = get_post_meta( $step_id, 'wcf-optin-product', true );
			if ( ! empty( $product ) && ! empty( $product[0] ) ) {
				$has_product_assigned = true;
			}
		} else {
			$product = get_post_meta( $step_id, 'wcf-offer-product', true );
			if ( ! empty( $product ) && ! empty( $product[0] ) ) {
				$has_product_assigned = true;
			}
		}

		return $has_product_assigned;
	}

	/**
	 * Get attributes for cartflows wrap.
	 *
	 * @since 1.1.4
	 *
	 * @access public
	 */
	public static function get_cartflows_container_atts() {

		$attributes  = apply_filters(
			'cartflows_container_atts',
			array()
		);
		$atts_string = '';

		foreach ( $attributes as $key => $value ) {

			if ( ! $value ) {
				continue;
			}

			if ( true === $value ) {
				$atts_string .= esc_html( $key ) . ' ';
			} else {
				$atts_string .= sprintf( '%s="%s" ', esc_html( $key ), esc_attr( $value ) );
			}
		}

		return $atts_string;
	}

	/**
	 * Get facebook pixel settings.
	 *
	 * @return  facebook array.
	 */
	public static function get_facebook_settings() {

		if ( null === self::$facebook ) {

			$facebook_default = array(
				'facebook_pixel_id'                => '',
				'facebook_pixel_view_content'      => 'enable',
				'facebook_pixel_add_to_cart'       => 'enable',
				'facebook_pixel_initiate_checkout' => 'enable',
				'facebook_pixel_add_payment_info'  => 'enable',
				'facebook_pixel_purchase_complete' => 'enable',
				'facebook_pixel_optin_lead'        => 'enable',
				'facebook_pixel_tracking'          => 'disable',
				'facebook_pixel_tracking_for_site' => 'disable',
			);

			$facebook = self::get_admin_settings_option( '_cartflows_facebook', false, false );

			$facebook = wp_parse_args( $facebook, $facebook_default );

			self::$facebook = apply_filters( 'cartflows_facebook_settings_default', $facebook );

		}

		return self::$facebook;
	}

	/**
	 * Get tiktok pixel settings.
	 *
	 * @return tiktok tiktok settings array.
	 */
	public static function get_tiktok_settings() {

		if ( null === self::$tiktok ) {

			$tiktok_default = array(
				'tiktok_pixel_id'                => '',
				'enable_tiktok_begin_checkout'   => 'disable',
				'enable_tiktok_add_to_cart'      => 'disable',
				'enable_tiktok_view_content'     => 'disable',
				'enable_tiktok_add_payment_info' => 'disable',
				'enable_tiktok_purchase_event'   => 'disable',
				'enable_tiktok_optin_lead'       => 'disable',
				'tiktok_pixel_tracking'          => 'disable',
				'tiktok_pixel_tracking_for_site' => 'disable',
			);

			$tiktok = self::get_admin_settings_option( '_cartflows_tiktok', false, false );

			$tiktok = wp_parse_args( $tiktok, $tiktok_default );

			self::$tiktok = apply_filters( 'cartflows_tiktok_settings_default', $tiktok );

		}

		return self::$tiktok;
	}

	/**
	 * Get pinterest tag settings.
	 *
	 * @return pinterest pinterest settings array.
	 */
	public static function get_pinterest_settings() {

		if ( null === self::$pinterest ) {

			$pinterest_default = array(
				'pinterest_tag_id'                  => '',
				'enable_pinterest_consent'          => 'disable',
				'enable_pinterest_begin_checkout'   => 'disable',
				'enable_pinterest_add_to_cart'      => 'disable',
				'enable_pinterest_add_payment_info' => 'disable',
				'enable_pinterest_purchase_event'   => 'disable',
				'enable_pinterest_signup'           => 'disable',
				'enable_pinterest_optin_lead'       => 'disable',
				'pinterest_tag_tracking'            => 'disable',
				'pinterest_tag_tracking_for_site'   => 'disable',
			);

			$pinterest = self::get_admin_settings_option( '_cartflows_pinterest', false, false );

			$pinterest = wp_parse_args( $pinterest, $pinterest_default );

			self::$pinterest = apply_filters( 'cartflows_pinterest_settings_default', $pinterest );

		}

		return self::$pinterest;
	}

	/**
	 * Get debug settings data.
	 *
	 * @since 2.1.0
	 * @return array $google_ads_settings The Google Ads settings array.
	 */
	public static function get_google_ads_settings() {

		if ( null === self::$google_ads_settings ) {


			$google_ads_settings_default = apply_filters(
				'cartflows_google_ads_settings_default',
				array(
					'google_ads_id'                      => '',
					'google_ads_label'                   => '',
					'enable_google_ads_begin_checkout'   => 'disable',
					'enable_google_ads_add_to_cart'      => 'disable',
					'enable_google_ads_view_content'     => 'disable',
					'enable_google_ads_add_payment_info' => 'disable',
					'enable_google_ads_purchase_event'   => 'disable',
					'enable_google_ads_optin_lead'       => 'disable',
					'google_ads_tracking'                => 'disable',
					'google_ads_for_site'                => 'disable',
				)
			);

			$google_ads_settings_data = self::get_admin_settings_option( '_cartflows_google_ads', false, true );

			$google_ads_settings_data = wp_parse_args( $google_ads_settings_data, $google_ads_settings_default );

			// Trim so the tag and every event use the same ID and label.
			$google_ads_settings_data['google_ads_id']    = trim( (string) $google_ads_settings_data['google_ads_id'] );
			$google_ads_settings_data['google_ads_label'] = trim( (string) $google_ads_settings_data['google_ads_label'] );

			// Without a Conversion ID there is no tag to load or send events to, so treat tracking as off everywhere (PHP, localized JS, Pro).
			if ( '' === $google_ads_settings_data['google_ads_id'] ) {
				$google_ads_settings_data['google_ads_tracking'] = 'disable';
			}

			if ( ! did_action( 'wp' ) ) {
				return $google_ads_settings_data;
			} else {
				self::$google_ads_settings = $google_ads_settings_data;
			}
		}

		return self::$google_ads_settings;
	}

	/**
	 * Get snapchat pixel settings.
	 *
	 * @return snapchat snapchat settings array.
	 */
	public static function get_snapchat_settings() {

		if ( null === self::$snapchat ) {

			$snapchat_default = array(
				'snapchat_pixel_id'               => '',
				'enable_snapchat_begin_checkout'  => 'disable',
				'enable_snapchat_add_to_cart'     => 'disable',
				'enable_snapchat_view_content'    => 'disable',
				'enable_snapchat_purchase_event'  => 'disable',
				'enable_snapchat_optin_lead'      => 'disable',
				'enable_snapchat_subscribe_event' => 'disable',
				'snapchat_pixel_tracking'         => 'disable',
				'snapchat_pixel_for_site'         => 'disable',
			);

			$snapchat = self::get_admin_settings_option( '_cartflows_snapchat', false, false );

			$snapchat = wp_parse_args( $snapchat, $snapchat_default );

			self::$snapchat = apply_filters( 'cartflows_snapchat_settings_default', $snapchat );

		}

		return self::$snapchat;
	}

	/**
	 * Get the image url of size.
	 *
	 * @param int    $post_id post id.
	 * @param array  $key key.
	 * @param string $size image size.
	 *
	 * @return array
	 */
	public static function get_image_url( $post_id, $key, $size = false ) {

		$url     = get_post_meta( $post_id, $key, true );
		$img_obj = get_post_meta( $post_id, $key . '-obj', true );

		if ( is_array( $img_obj ) && ! empty( $img_obj ) && false !== $size ) {

			$url = ! empty( $img_obj['url'][ $size ] ) ? $img_obj['url'][ $size ] : $url;
		}

		return $url;
	}

	/**
	 * Download File Into Uploads Directory
	 *
	 * @since 1.6.15
	 *
	 * @param  string $file Download File URL.
	 * @param  array  $overrides Upload file arguments.
	 * @param  int    $timeout_seconds Timeout in downloading the XML file in seconds.
	 * @return array        Downloaded file data.
	 */
	public static function download_file( $file = '', $overrides = array(), $timeout_seconds = 300 ) {

		// Gives us access to the download_url() and wp_handle_sideload() functions.
		require_once ABSPATH . 'wp-admin/includes/file.php';

		// Download file to temp dir.
		$temp_file = download_url( $file, $timeout_seconds );

		// WP Error.
		if ( is_wp_error( $temp_file ) ) {
			return array(
				'success' => false,
				'data'    => $temp_file->get_error_message(),
			);
		}

		// Array based on $_FILE as seen in PHP file uploads.
		$file_args = array(
			'name'     => basename( $file ),
			'tmp_name' => $temp_file,
			'error'    => 0,
			'size'     => filesize( $temp_file ),
		);

		$defaults = array(

			// Tells WordPress to not look for the POST form
			// fields that would normally be present as
			// we downloaded the file from a remote server, so there
			// will be no form fields
			// Default is true.
			'test_form'   => false,

			// Setting this to false lets WordPress allow empty files, not recommended.
			// Default is true.
			'test_size'   => true,

			// A properly uploaded file will pass this test. There should be no reason to override this one.
			'test_upload' => true,

			'mimes'       => array(
				'xml'  => 'text/xml',
				'json' => 'text/plain',
			),
		);

		$overrides = wp_parse_args( $overrides, $defaults );

		// Move the temporary file into the uploads directory.
		$results = wp_handle_sideload( $file_args, $overrides );

		if ( isset( $results['error'] ) ) {
			return array(
				'success' => false,
				'data'    => $results,
			);
		}

		// Success.
		return array(
			'success' => true,
			'data'    => $results,
		);
	}

	/**
	 * Get an instance of WP_Filesystem_Direct.
	 *
	 * @since 1.6.15
	 * @return object A WP_Filesystem_Direct instance.
	 */
	public static function get_filesystem() {
		global $wp_filesystem;

		require_once ABSPATH . '/wp-admin/includes/file.php';

		WP_Filesystem();

		return $wp_filesystem;
	}

	/**
	 * Get all flow and steps
	 *
	 * @since 1.6.15
	 * @return array
	 */
	public function get_all_flows_and_steps() {
		$all_flows = array(
			'elementor'      => array(),
			'divi'           => array(),
			'gutenberg'      => array(),
			'beaver-builder' => array(),
		);
		foreach ( $all_flows as $slug => $value ) {
			$all_flows[ $slug ] = $this->get_flows_and_steps( $slug );
		}

		return $all_flows;
	}

	/**
	 * Get flow and steps
	 *
	 * @since 1.6.15
	 *
	 * @param  string $page_builder_slug Page builder slug.
	 * @param string $templates templates category to fetch.
	 *
	 * @return array
	 */
	public function get_flows_and_steps( $page_builder_slug = '', $templates = '' ) {
		$page_builder_slug = ( ! empty( $page_builder_slug ) ) ? $page_builder_slug : wcf()->get_site_slug();

		$suffix = 'store-checkout' === $templates ? 'store-checkout-' : '';

		$pages_count = get_site_option( 'cartflows-' . $suffix . $page_builder_slug . '-requests', 0 );

		$flows = array();
		if ( $pages_count ) {
			for ( $page_no = 1; $page_no <= $pages_count; $page_no++ ) {

				$data = get_site_option( 'cartflows-' . $suffix . $page_builder_slug . '-flows-and-steps-' . $page_no, '' );

				if ( ! empty( $data ) ) {

					$data = 'string' === gettype( $data ) ? json_decode( $data ) : $data;

					foreach ( $data as $key => $flow ) {
						$flows[] = $flow;
					}
				} else {
					// Return store templates from JSON files if no data found.
					$flows = $this->get_stored_page_builder_templates( $page_builder_slug );
				}
			}
		} else {
			// All flows.
			$flows = $this->get_stored_page_builder_templates( $page_builder_slug );
		}

		return $flows;
	}

	/**
	 * Get page builder name
	 *
	 * @since 1.1.4
	 *
	 * @param  string $page_builder Page builder slug.
	 * @return mixed
	 */
	public static function get_page_builder_name( $page_builder = '' ) {

		$pb_data = array(
			'elementor'      => 'Elementor',
			'gutenberg'      => 'Spectra',
			'beaver-builder' => 'Beaver Builder',
			'divi'           => 'Divi',
			'bricks-builder' => 'Bricks',
		);

		if ( isset( $pb_data[ $page_builder ] ) ) {

			return $pb_data[ $page_builder ];
		}

		return '';
	}

	/**
	 * Create Edit page link for the widgets.
	 *
	 * @since 1.6.15
	 * @param string $tab The Tab which has to display.
	 * @access public
	 */
	public static function get_current_page_edit_url( $tab ) {

		$url = add_query_arg(
			array(
				'wcf-tab' => $tab,
			),
			get_edit_post_link()
		);

		return $url;
	}

	/**
	 * Get product price.
	 *
	 * @param object $product product data.
	 */
	public static function get_product_original_price( $product ) {

		$custom_price = '';
		$product_id   = 0;

		if ( $product->is_type( 'variable' ) ) {

			$default_attributes = $product->get_default_attributes();

			if ( ! empty( $default_attributes ) ) {

				foreach ( $product->get_children() as $c_in => $variation_id ) {

					if ( 0 === $c_in ) {
						$product_id = $variation_id;
					}

					$single_variation = new \WC_Product_Variation( $variation_id );

					if ( $default_attributes == $single_variation->get_attributes() ) {

						$product_id = $variation_id;
						break;
					}
				}
			} else {

				$product_childrens = $product->get_children();

				if ( is_array( $product_childrens ) && ! empty( $product_childrens ) ) {

					foreach ( $product_childrens  as $c_in => $c_id ) {

						$_child_product = wc_get_product( $c_id );

						if ( $_child_product->is_in_stock() && 'publish' === $_child_product->get_status() ) {
							$product_id = $c_id;
							break;
						}
					}
				} else {

					// Return if no childrens found.
					return;
				}
			}

			$product = wc_get_product( $product_id );
		}

		if ( $product && $product->is_type( 'bundle' ) && method_exists( $product, 'get_bundle_price' ) ) {
			/*
			 * A bundle's own price is only its container base price, which is 0 or empty as soon
			 * as the bundled items are priced individually — leaving the step showing just a
			 * currency symbol. Use the bundle's minimum price instead: the "from" price the
			 * customer would pay, mirroring how a variable product resolves to a variation price
			 * above. Kept scalar because callers run discount maths on this value.
			 */
			return $product->get_bundle_price( 'min', false );
		}

		if ( $product ) {
			$custom_price = $product->get_price( 'edit' );
		}

		return $custom_price;
	}

	/**
	 * Get flows from json files.
	 *
	 * @param string $page_builder_slug Selected page builder slug.
	 */
	public function get_stored_page_builder_templates( $page_builder_slug ) {
		$flows = array();

		$dir        = CARTFLOWS_DIR . 'admin-core/assets/importer-data';
		$list_files = \list_files( $dir );
		if ( ! empty( $list_files ) ) {
			$list_files = array_map( 'basename', $list_files );
			foreach ( $list_files as $file_key => $file_name ) {
				if ( false !== strpos( $file_name, 'cartflows-' . $page_builder_slug . '-flows-and-steps' ) ) {
					// file_get_contents is fine for local files. https://github.com/WordPress/WordPress-Coding-Standards/pull/1374/files#diff-400e43bc09c24262b43f26fce487fdabR43-R52.
					$data = json_decode( file_get_contents( $dir . '/' . $file_name ), true ); //phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					if ( ! empty( $data ) ) {
						/*
						Commented.
							// $option_name = str_replace( '.json', '', $file_name );
							// update_site_option( $option_name, json_decode( $data, true ) );
						*/
						foreach ( $data as $key => $flow ) {
							$flows[] = $flow;
						}
					}
				}
			}
		}

		return $flows;
	}

	/**
	 * Get meta keys to exclude.
	 *
	 * @param int $step_id post id.
	 */
	public function get_meta_keys_to_exclude_from_import( $step_id = 0 ) {

		$meta_keys = array(
			'_wp_old_slug',
			'wcf-checkout-products',
			'wcf-optin-product',
			'wcf-testing',
			// Generated raw-CSS caches; regenerated on render, never import them.
			'wcf-dynamic-css',
			'wcf-dynamic-css-version',
			'wcf-pro-dynamic-css',
			// Built from the font settings on render; an imported one would load another host's stylesheet.
			'wcf-field-google-font-url',
			// Elementor prints its CSS cache raw; it rebuilds all three from _elementor_data.
			'_elementor_css',
			'_elementor_page_assets',
			'_elementor_element_cache',
		);

		if ( $step_id && 'yes' === get_post_meta( $step_id, 'cartflows_imported_step', true ) ) {

			$meta_keys = array_merge(
				$meta_keys,
				array(
					'wcf_fields_billing',
					'wcf_fields_shipping',
				)
			);
		}

		return apply_filters(
			'cartflows_admin_exclude_import_meta_keys',
			$meta_keys
		);
	}

	/**
	 * Get allowed meta key prefixes for import.
	 *
	 * Security: Only meta keys matching these prefixes are permitted during template import.
	 * This prevents supply-chain attacks from writing arbitrary meta keys.
	 *
	 * @since 2.2.2
	 * @return array List of allowed meta key prefixes.
	 */
	public function get_allowed_import_meta_key_prefixes() {
		$prefixes = array(
			'wcf-',
			'wcf_',
			'cartflows_',
			'_wcf-',
			'_wcf_',
			'_cartflows_',
			'_elementor_',
			'_fl_builder_',
			'_wp_page_template',
			'_thumbnail_id',
		);

		return apply_filters( 'cartflows_allowed_import_meta_key_prefixes', $prefixes );
	}

	/**
	 * Check if a meta key is allowed for import.
	 *
	 * @since 2.2.2
	 * @param string $meta_key The meta key to check.
	 * @return bool True if the meta key is allowed.
	 */
	public function is_meta_key_allowed_for_import( $meta_key ) {

		// Exact keys the export writes that match no allowed prefix (e.g. instant-layout-style).
		if ( in_array( $meta_key, $this->get_allowed_import_meta_keys(), true ) ) {
			return true;
		}

		$allowed_prefixes = $this->get_allowed_import_meta_key_prefixes();

		foreach ( $allowed_prefixes as $prefix ) {
			if ( 0 === strpos( $meta_key, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Exact meta keys allowed for import although they have no `wcf-` or `cartflows_` prefix.
	 *
	 * @since x.x.x
	 * @return array<int, string> Exact meta keys allowed for import.
	 */
	public function get_allowed_import_meta_keys() {
		return apply_filters(
			'cartflows_allowed_import_meta_keys',
			array(
				'instant-layout-style',
			)
		);
	}

	/**
	 * Import meta keys printed without escaping, so importing them needs `unfiltered_html`.
	 *
	 * @since x.x.x
	 * @return array<int, string> Meta keys that require `unfiltered_html` to import.
	 */
	public function get_script_import_meta_keys() {
		$keys = array(
			'wcf-custom-script',
			'wcf-step-custom-js',
			'wcf-step-custom-css',
			'wcf-flow-custom-js',
			'wcf-flow-custom-css',
			'wcf-flow-custom-script',
			// CartFlows Pro offer scripts (saved as script fields on offer steps).
			'wcf-offer-accept-script',
			'wcf-offer-reject-script',
			'_elementor_data',
			'_elementor_draft',
			'_elementor_page_settings',
			'_fl_builder_data',
			'_fl_builder_draft',
			'_fl_builder_data_settings',
		);

		return apply_filters( 'cartflows_script_import_meta_keys', $keys );
	}

	/**
	 * Flow meta keys never accepted from imported JSON.
	 * The importer rebuilds `wcf-steps` itself; an imported value could point the flow at any post.
	 *
	 * @since x.x.x
	 * @return array<int, string> Flow meta keys blocked from import.
	 */
	public function get_blocked_flow_import_meta_keys() {
		$keys = array(
			'wcf-steps',
			'wcf-steps-backup',
		);

		return apply_filters( 'cartflows_blocked_flow_import_meta_keys', $keys );
	}

	/**
	 * Keep only the custom attributes the field editor produces.
	 * WooCommerce prints each name as is, so a name such as `onfocus` would run as an event handler.
	 *
	 * @since x.x.x
	 * @param mixed $attributes Raw custom_attributes (expected associative array).
	 * @return array<string, mixed> Sanitized attributes limited to the allow-list.
	 */
	public static function sanitize_checkout_field_custom_attributes( $attributes ) {

		if ( ! is_array( $attributes ) ) {
			return array();
		}

		$sanitized = array();

		foreach ( $attributes as $attr_key => $attr_value ) {

			switch ( $attr_key ) {
				case 'min':
				case 'max':
					// An empty value is kept, because the editor stores it.
					if ( is_scalar( $attr_value ) ) {
						$value = sanitize_text_field( (string) $attr_value );
						if ( '' === $value || self::is_number_date_time_value( $value ) ) {
							$sanitized[ $attr_key ] = $value;
						}
					}
					break;

				case 'file_size':
					if ( is_scalar( $attr_value ) && '' !== (string) $attr_value ) {
						$sanitized[ $attr_key ] = absint( $attr_value );
					}
					break;

				case 'accepted_file_types':
					$sanitized[ $attr_key ] = self::sanitize_accepted_file_types( is_scalar( $attr_value ) ? (string) $attr_value : '' );
					break;

				default:
					// Any other attribute name (e.g. event handlers like onfocus) is dropped.
					break;
			}
		}

		return $sanitized;
	}

	/**
	 * Whether a string is a plain number, date or time token (for min/max attributes).
	 *
	 * Covers number, date, time, datetime-local, month and week input values.
	 *
	 * @since x.x.x
	 * @param string $value Value to test.
	 * @return bool
	 */
	public static function is_number_date_time_value( $value ) {
		// The field editor stores datetime-local with a space instead of the HTML "T".
		return 1 === preg_match(
			'/^(?:-?\d+(?:\.\d+)?|\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?)?|\d{2}:\d{2}(?::\d{2})?|\d{4}-\d{2}|\d{4}-W\d{2})$/',
			$value
		);
	}

	/**
	 * Whether a meta key stores checkout/opt-in field definitions.
	 *
	 * @since x.x.x
	 * @param string $meta_key Meta key.
	 * @return bool
	 */
	public static function is_field_definition_meta_key( $meta_key ) {
		return 0 === strpos( $meta_key, 'wcf_fields_' )
			|| 0 === strpos( $meta_key, 'wcf_field_order_' )
			|| 0 === strpos( $meta_key, 'wcf-optin-fields-' );
	}

	/**
	 * Clean the custom attributes and class lists of every field in an imported field definition.
	 *
	 * @since x.x.x
	 * @param mixed $value Field-definition meta value (associative array of field configs).
	 * @return mixed Sanitized value (unchanged when not an array).
	 */
	public static function sanitize_imported_field_definition_meta( $value ) {

		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $field_key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			if ( isset( $field['custom_attributes'] ) ) {
				$value[ $field_key ]['custom_attributes'] = self::sanitize_checkout_field_custom_attributes( $field['custom_attributes'] );
			}

			// WooCommerce prints a radio field's label_class unescaped, so a quoted value is stored XSS.
			foreach ( $field as $meta_key => $meta_value ) {
				if ( 'class' === $meta_key || ( is_string( $meta_key ) && '_class' === substr( $meta_key, -6 ) ) ) {
					$value[ $field_key ][ $meta_key ] = self::sanitize_checkout_field_class_list( $meta_value );
				}
			}
		}

		return $value;
	}

	/**
	 * Drop the custom attributes of a rendered field that could run or restyle something.
	 * WooCommerce escapes the rest, so data-*, pattern, maxlength and similar stay.
	 *
	 * @since x.x.x
	 * @param array<int|string, mixed> $attributes Attribute values by name.
	 * @return array<int|string, mixed>
	 */
	public static function remove_unsafe_field_attributes( $attributes ) {

		foreach ( $attributes as $name => $value ) {
			if ( ! is_scalar( $value ) || ! preg_match( '/^(?!on|style$)[a-z][a-z0-9_:.-]*$/i', (string) $name ) ) {
				unset( $attributes[ $name ] );
			}
		}

		return $attributes;
	}

	/**
	 * Reduce a field's class value to safe CSS class tokens, because WooCommerce prints a radio label's class unescaped.
	 * An array stays an array and a string stays a string.
	 *
	 * @since x.x.x
	 * @param mixed $classes Class value from a field definition (array or string).
	 * @return array<int, string>|string Sanitized class tokens.
	 */
	public static function sanitize_checkout_field_class_list( $classes ) {

		$was_string = is_string( $classes );

		if ( $was_string ) {
			$parts   = preg_split( '/\s+/', trim( $classes ) );
			$classes = is_array( $parts ) ? $parts : array();
		}

		if ( ! is_array( $classes ) ) {
			return $was_string ? '' : array();
		}

		$sanitized = array();

		foreach ( $classes as $class ) {
			if ( ! is_scalar( $class ) ) {
				continue;
			}

			// A single entry may still hold several space-separated tokens; keep each safe one.
			$tokens = preg_split( '/\s+/', trim( (string) $class ) );

			if ( ! is_array( $tokens ) ) {
				continue;
			}

			foreach ( $tokens as $token ) {
				// Like sanitize_html_class(), but keeps the characters utility classes such as md:w-1/2 use.
				$token = (string) preg_replace( '/[^A-Za-z0-9_:\/\[\].%-]/', '', $token );

				if ( '' !== $token ) {
					$sanitized[] = $token;
				}
			}
		}

		return $was_string ? implode( ' ', $sanitized ) : $sanitized;
	}

	/**
	 * Maybe update flow step order.
	 *
	 * @param int   $flow_id flow id.
	 * @param array $flow_steps step list.
	 *
	 * @return array flow_steps step list.
	 */
	public function maybe_update_flow_steps( $flow_id, $flow_steps ) {

		if ( absint( self::get_global_setting( '_cartflows_store_checkout' ) ) === $flow_id ) {
			$key = array_search( 'thankyou', wp_list_pluck( $flow_steps, 'type' ), true );
			if ( ! $key ) {
				return $flow_steps;
			} else {
				$thankyou     = array_splice( $flow_steps, intval( $key ), 1 );
				$flow_steps[] = $thankyou[0];
			}
		}

		return $flow_steps;
	}

	/**
	 * Prepare cusom field settings array
	 *
	 * @param array  $data_array field array.
	 * @param string $key field key.
	 * @param array  $field_args field args.
	 * @param array  $fields_type field type.
	 * @param string $step_type step type.
	 *
	 * @return array field data array.
	 */
	public function prepare_custom_field_settings( $data_array, $key, $field_args, $fields_type, $step_type = 'checkout' ) {

		if ( 'checkout' === $step_type ) {
			$name = 'billing' === $fields_type ? 'wcf_field_order_billing[' . $key . ']' : 'wcf_field_order_shipping[' . $key . ']';
		} else {
			$name = 'wcf-optin-fields-billing[' . $key . ']';
		}

		$type            = $field_args['type'];
		$is_checkbox     = 'checkbox' == $type ? true : false;
		$is_radiobutton  = 'radio' == $type ? true : false;
		$is_select       = 'select' == $type ? true : false;
		$is_file         = 'file' == $type ? true : false;
		$is_custom_field = isset( $field_args['custom'] ) && true === (bool) $field_args['custom'] ? true : false;

		$data_array['field_options'] = array(
			'enable-field'  => array(
				'label' => __( 'Enable Field', 'cartflows' ),
				'name'  => $name . '[enabled]',
				'value' => $field_args['enabled'],
			),
			'select-width'  => array(
				'type'    => 'select',
				'label'   => __( 'Field Width', 'cartflows' ),
				'name'    => $name . '[width]',
				'value'   => $field_args['width'],
				'options' => array(
					array(
						'value' => '33',
						'label' => esc_html__( '33%', 'cartflows' ),
					),
					array(
						'value' => '50',
						'label' => esc_html__( '50%', 'cartflows' ),
					),
					array(
						'value' => '100',
						'label' => esc_html__( '100%', 'cartflows' ),
					),
				),

			),
			'field-label'   => array(
				'type'  => 'text',
				'label' => __( 'Field Label', 'cartflows' ),
				'name'  => $name . '[label]',
				'value' => $field_args['label'],
			),
			'field-name'    => array(
				'label'    => __( 'Field ID', 'cartflows' ),
				'name'     => $name . '[key]',
				'value'    => $field_args['key'],
				'readonly' => true,
				'tooltip'  => __( 'Copy this field id to use in Order Custom Field rule of dynamic offers.', 'cartflows' ),
			),

			'field-default' => $is_checkbox ?
				array(
					'type'    => 'select',
					'label'   => __( 'Default', 'cartflows' ),
					'name'    => $name . '[default]',
					'value'   => $field_args['default'],
					'options' => array(
						array(
							'value' => '1',
							'label' => esc_html__( 'Checked', 'cartflows' ),
						),
						array(
							'value' => '0',
							'label' => esc_html__( 'Un-Checked', 'cartflows' ),
						),
					),
				) :

				array(
					'type'  => 'text',
					'label' => __( 'Default', 'cartflows' ),
					'name'  => $name . '[default]',
					'value' => $field_args['default'],
				),
		);

		if ( $is_select || $is_radiobutton ) {

			$data_array['field_options']['select-options'] = array(
				'type'  => 'text',
				'label' => __( 'Options', 'cartflows' ),
				'name'  => $name . '[options]',
				'value' => $field_args['options'],
			);
		}

		if ( in_array( $field_args['type'], array( 'datetime-local', 'date', 'time' ), true ) ) {

			switch ( $field_args['type'] ) {
				case 'datetime-local':
					$date_placeholder = 'yyyy-mm-dd hh:mm';
					break;
				case 'date':
					$date_placeholder = 'yyyy-mm-dd';
					break;
				case 'time':
					$date_placeholder = 'hh:mm';
					break;
				default:
					$date_placeholder = 'yyyy-mm-dd hh:mm';
			}

			$data_array['field_options']['field-min-date'] = array(
				'type'        => 'text',
				'label'       => __( 'Min Date', 'cartflows' ),
				'name'        => $name . '[custom_attributes][min]',
				'value'       => $field_args['custom_attributes']['min'],
				'placeholder' => $date_placeholder,
			);
			$data_array['field_options']['field-max-date'] = array(
				'type'        => 'text',
				'label'       => __( 'Max Date', 'cartflows' ),
				'name'        => $name . '[custom_attributes][max]',
				'value'       => $field_args['custom_attributes']['max'],
				'placeholder' => $date_placeholder,
			);

			$data_array['field_options']['field-default']['placeholder'] = $date_placeholder;
		}

		if ( ! in_array( $type, array( 'checkbox', 'select', 'radio', 'datetime-local', 'date', 'time', 'number', 'file' ), true ) ) {
			$data_array['field_options']['field-placeholder'] = array(
				'type'  => 'text',
				'label' => __( 'Placeholder', 'cartflows' ),
				'name'  => $name . '[placeholder]',
				'value' => $field_args['placeholder'],
			);
		}

		if ( 'number' === $type ) {
			$data_array['field_options']['field-min'] = array(
				'type'  => 'number',
				'label' => __( 'Min Number', 'cartflows' ),
				'name'  => $name . '[custom_attributes][min]',
				'value' => $field_args['custom_attributes']['min'],
			);
			$data_array['field_options']['field-max'] = array(
				'type'  => 'number',
				'label' => __( 'Max Number', 'cartflows' ),
				'name'  => $name . '[custom_attributes][max]',
				'value' => $field_args['custom_attributes']['max'],
			);
		}

		// Remove default field option for file type as files cannot have default values.
		if ( $is_file ) {
			unset( $data_array['field_options']['field-default'] );

			$data_array['field_options']['field-file-size'] = array(
				'type'    => 'number',
				'label'   => __( 'File Size (MB)', 'cartflows' ),
				'name'    => $name . '[custom_attributes][file_size]',
				'value'   => isset( $field_args['custom_attributes']['file_size'] ) ? $field_args['custom_attributes']['file_size'] : 5,
				'min'     => 0,
				'tooltip' => __( 'Enter maximum file size allowed. Default is 5MB.', 'cartflows' ),
			);

			// Normalize stored value: could be a comma-separated string or an array of {value, label} objects from a previous Select2Field save.
			$stored_types = isset( $field_args['custom_attributes']['accepted_file_types'] )
				? $field_args['custom_attributes']['accepted_file_types']
				: '';

			$normalized_value = self::sanitize_accepted_file_types( $stored_types );

			$data_array['field_options']['field-accepted-file-types'] = array(
				'type'    => 'text',
				'label'   => __( 'Accepted File Types', 'cartflows' ),
				'name'    => $name . '[custom_attributes][accepted_file_types]',
				'value'   => $normalized_value,
				'tooltip' => __( 'Enter comma-separated file extensions (e.g. jpg, png, pdf).', 'cartflows' ),
			);
		}

		if ( $is_custom_field ) {
			$data_array['field_options']['show-in-email'] = array(
				'type'  => 'checkbox',
				'label' => __( 'Show In Email', 'cartflows' ),
				'name'  => $name . '[show_in_email]',
				'value' => $field_args['show_in_email'],
			);
		}

		$data_array['field_options']['required-field'] = array(
			'label' => __( 'Required', 'cartflows' ),
			'name'  => $name . '[required]',
			'value' => $field_args['required'],
		);

		if ( 'checkout' === $step_type ) {
			$data_array['field_options']['collapsed-field'] = array(
				'type'  => 'checkbox',
				'label' => __( 'Collapsible', 'cartflows' ),
				'name'  => $name . '[optimized]',
				'value' => $field_args['optimized'],
			);
		}

		return $data_array;
	}

	/**
	 * Get step edit link.
	 *
	 * @param int $step_id Step id.
	 */
	public static function get_page_builder_edit_link( $step_id ) {

		$edit_step         = get_edit_post_link( $step_id, 'edit' );
		$view_step         = get_permalink( $step_id );
		$page_builder      = self::get_common_setting( 'default_page_builder' );
		$page_builder_edit = $edit_step;

		switch ( $page_builder ) {
			case 'beaver-builder':
				if ( is_plugin_active( 'beaver-builder-lite-version/fl-builder.php' ) ) {
					$page_builder_edit = strpos( $view_step, '?' ) ? $view_step . '&fl_builder' : $view_step . '?fl_builder';
				}
				break;
			case 'elementor':
				if ( is_plugin_active( 'elementor/elementor.php' ) ) {
					$page_builder_edit = admin_url( 'post.php?post=' . $step_id . '&action=elementor' );
				}
				break;
			case 'bricks-builder':
				if ( Cartflows_Compatibility::is_bricks_enabled() ) {
					$page_builder_edit = strpos( $view_step, '?' ) ? $view_step . '&bricks=run' : $view_step . '?bricks=run';
				}
				break;
		}

		return $page_builder_edit;
	}

	/**
	 * Get CartFlows Global Color Pallet CSS_Vars data.
	 *
	 * @since 2.0.0.
	 * @return array Array of GCP vars slugs and label,
	 */
	public static function get_gcp_vars() {
		return array(
			'wcf-gcp-primary-color'   => __( 'CartFlows Primary Color', 'cartflows' ),
			'wcf-gcp-secondary-color' => __( 'CartFlows Secondary Color', 'cartflows' ),
			'wcf-gcp-text-color'      => __( 'CartFlows Text Color', 'cartflows' ),
			'wcf-gcp-accent-color'    => __( 'CartFlows Heading/Accent Color', 'cartflows' ),
		);
	}

	/**
	 * Generate GCP styles CSS and assign the colors to the GCP CSS VARs.
	 *
	 * @param int $flow_id The current flow ID.
	 * @return array $gcp_vars Array of generated CSS.
	 *
	 * @since 2.0.0
	 */
	public static function generate_gcp_css_style( $flow_id = 0 ) {

		$gcp_vars = '';

		if ( empty( $flow_id ) ) {
			return $gcp_vars;
		}

		$gcp_vars_array = array_keys( self::get_gcp_vars() );

		foreach ( $gcp_vars_array as $slug ) {
			// Gather value of global color VAR.
			$color_value = wcf()->options->get_flow_meta_value( $flow_id, $slug, '' );

			if ( empty( $color_value ) ) {
				continue;
			}

			// Convert it into the CSS var.
			$gcp_vars .= '--' . $slug . ': ' . $color_value . '; ';
		}

		return $gcp_vars;
	}

	/**
	 * Generate the array of CSS vars to add in the Gutenberg color pallet.
	 *
	 * @param int    $flow_id The current Flow ID.
	 * @param string $builder The current page builder.
	 * @return array $new_color_palette Prepared array of CSS vars.
	 *
	 * @since 2.0.0
	 */
	public static function generate_css_var_array( $flow_id = 0, $builder = 'gutenberg' ) {

		if ( empty( $flow_id ) ) {
			$flow_id = wcf()->utils->get_flow_id();
		}
		$new_color_palette = array();
		// Default Color Pallet used as a separator.
		if ( 'gutenberg' === $builder ) {
			$new_color_palette[] = array(
				'name'  => 'CartFlows Separator',
				'slug'  => 'wcf-gcp-separator',
				'color' => '#ff0000',
			);
		} elseif ( 'elementor' === $builder ) {
			$new_color_palette['wcfgcpseparator'] = array(
				'id'    => 'wcfgcpseparator',
				'title' => 'CartFlows Separator',
				'value' => '#ff0000',
			);
		}

		$cf_gcp_data = self::get_gcp_vars();

		// Prepare new colors css vars.
		foreach ( $cf_gcp_data as $slug => $label ) {

			$color_value = get_post_meta( $flow_id, $slug, true );

			if ( empty( $color_value ) ) {
				continue;
			}

			// Add CartFlows Global Color Pallets CSS vars options.
			if ( 'gutenberg' === $builder ) {
				$new_color_palette[] = array(
					'name'  => $label,
					'slug'  => $slug,
					'color' => $color_value,
				);
			} elseif ( 'elementor' === $builder ) {
				$slug                       = str_replace( '-', '', $slug );
				$new_color_palette[ $slug ] = array(
					'id'    => $slug,
					'title' => $label,
					'value' => $color_value,
				);
			}
		}

		return $new_color_palette;
	}

	/**
	 * Check is the Global Color pallet is enabled or not.
	 *
	 * @param int $flow_id Current flow id.
	 * @return boolean
	 */
	public static function is_gcp_styling_enabled( $flow_id ) {

		if ( empty( $flow_id ) ) {
			return false;
		}

		return 'yes' === wcf()->options->get_flow_meta_value( $flow_id, 'wcf-enable-gcp-styling', 'no' );
	}

	/**
	 * Function to check to show the products tab in the store checkout or not.
	 *
	 * @return bool
	 * @since 2.0.4
	 */
	public static function display_product_tab_in_store_checkout() {
		return apply_filters( 'cartflows_show_store_checkout_product_tab', false );
	}

	/**
	 * Common UTM defaults shared across PHP and JS — single source of truth.
	 *
	 * @return array<string,string>
	 */
	public static function get_utm_defaults() {
		return array(
			'source' => 'dashboard',
			'medium' => 'free-cartflows',
		);
	}

	/**
	 * Build a cartflows.com URL with the common UTM parameters appended.
	 * Single source of truth for utm_source and utm_medium defaults.
	 *
	 * @param string               $base_url Destination URL.
	 * @param array<string,string> $args     Optional UTM overrides (utm_source, utm_medium, utm_campaign, utm_content, utm_term).
	 * @return string The final URL — UTM-stamped, partner-aware, BSF-referer-aware.
	 */
	public static function get_utm_url( $base_url, $args = array() ) {

		$partner_id = get_option( 'cartflows_partner_url_param', '' );
		$partner_id = is_string( $partner_id ) ? sanitize_text_field( $partner_id ) : '';

		if ( ! empty( $partner_id ) ) {
			return esc_url( add_query_arg( array( 'cf' => $partner_id ), $base_url ) );
		}

		$defaults = self::get_utm_defaults();
		$utm_args = wp_parse_args(
			$args,
			array(
				'utm_source' => $defaults['source'],
				'utm_medium' => $defaults['medium'],
			)
		);

		$url = add_query_arg( $utm_args, $base_url );

		// BSF analytics overrides utm_source when a cross-product referer is set; no-op otherwise.
		if ( class_exists( '\BSF_UTM_Analytics' ) && is_callable( '\BSF_UTM_Analytics::get_utm_ready_link' ) ) {
			$url = \BSF_UTM_Analytics::get_utm_ready_link( $url, 'cartflows' );
		}

		return esc_url( $url );
	}

	/**
	 * Build a CartFlows upgrade-to-pro / pricing URL with UTM params.
	 * Thin wrapper around get_utm_url() with utm_campaign defaulted to 'go-pro'.
	 *
	 * @param string               $page       Page slug appended to the domain (used when $custom_url is empty).
	 * @param string               $custom_url Optional full URL to use instead of building from $page.
	 * @param array<string,string> $args       Optional UTM overrides.
	 * @return string The modified URL.
	 */
	public static function get_upgrade_to_pro_link( $page = 'pricing', $custom_url = '', $args = array() ) {

		$base_url = CARTFLOWS_DOMAIN_URL . $page . '/';
		$url      = empty( $custom_url ) ? $base_url : $custom_url;

		$args = wp_parse_args( $args, array( 'utm_campaign' => 'go-pro' ) );

		return self::get_utm_url( $url, $args );
	}

	/**
	 * Build a CartFlows knowledgebase / docs URL with UTM params.
	 * Thin wrapper around get_utm_url() with utm_campaign defaulted to 'docs'.
	 *
	 * @param string               $base_url Destination docs URL.
	 * @param array<string,string> $args     Optional UTM overrides.
	 * @return string The modified URL.
	 */
	public static function get_kb_doc_link( $base_url, $args = array() ) {

		$args = wp_parse_args( $args, array( 'utm_campaign' => 'docs' ) );

		return self::get_utm_url( $base_url, $args );
	}

	/**
	 * Get current page's template
	 *
	 * @param int $post_id The current page id.
	 * @return string
	 *
	 * @since 2.1.0
	 */
	public static function get_current_page_template( $post_id = 0 ) {

		if ( empty( $post_id ) ) {
			$post_id = _get_wcf_step_id();
		}

		return apply_filters( 'cartflows_page_template', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * Check the Instant layout is enabled or not.
	 *
	 * @param int $flow_id Current flow id.
	 * @return boolean Returns true if instant layout is enabled, false otherwise.
	 */
	public static function is_instant_layout_enabled( $flow_id = 0 ) {

		// Get the flow ID if not set.
		if ( empty( $flow_id ) ) {
			$flow_id = wcf()->utils->get_flow_id();
		}

		// Return false if flow ID is not set.
		if ( empty( $flow_id ) ) {
			return false;
		}

		// Return false if wcf()->options is not set.
		if ( ! isset( wcf()->options ) || ! is_object( wcf()->options ) || ! is_callable( array( wcf()->options, 'get_flow_meta_value' ) ) ) {
			return false;
		}

		// Return true or false based on the instant layout style.
		return 'yes' === wcf()->options->get_flow_meta_value( $flow_id, 'instant-layout-style', 'no' );
	}

	/**
	 * Get Rollback versions.
	 *
	 * @since 2.1.6
	 * @return array
	 * @access public
	 */
	public static function get_rollback_versions() {

		$rollback_versions = get_transient( 'cartflows_rollback_versions_' . CARTFLOWS_VER );

		if ( empty( $rollback_versions ) ) {

			$max_versions = 10;

			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

			$plugin_information = plugins_api(
				'plugin_information',
				array(
					'slug' => 'cartflows',
				)
			);

			if ( empty( $plugin_information->versions ) || ! is_array( $plugin_information->versions ) ) {
				return array();
			}

			krsort( $plugin_information->versions );

			$rollback_versions = array();

			foreach ( $plugin_information->versions as $version => $download_link ) {

				$lowercase_version = strtolower( $version );

				$is_valid_rollback_version = ! preg_match( '/(trunk|beta|rc|dev)/i', $lowercase_version );

				if ( ! $is_valid_rollback_version ) {
					continue;
				}

				if ( version_compare( $version, CARTFLOWS_VER, '>=' ) ) {
					continue;
				}

				$rollback_versions[] = $version;
			}

			usort( $rollback_versions, array( __CLASS__, 'sort_rollback_versions' ) );

			$rollback_versions = array_slice( $rollback_versions, 0, $max_versions, true );

			set_transient( 'cartflows_rollback_versions_' . CARTFLOWS_VER, $rollback_versions, WEEK_IN_SECONDS );
		}

		return (array) $rollback_versions;
	}
	/**
	 * Sort Rollback versions.
	 *
	 * @since 2.1.6
	 * @param string $prev Previous Version.
	 * @param string $next Next Version.
	 *
	 * @return int
	 */
	public static function sort_rollback_versions( $prev, $next ) {

		if ( version_compare( $prev, $next, '==' ) ) {
			return 0;
		}

		if ( version_compare( $prev, $next, '>' ) ) {
			return -1;
		}

		return 1;
	}

	/**
	 * Get Rollback versions.
	 *
	 * @since 2.1.6
	 * @return array
	 * @access public
	 */
	public static function get_rollback_versions_options() {

		$rollback_versions = self::get_rollback_versions();

		$rollback_versions_options = array();

		foreach ( $rollback_versions as $version ) {

			$version = array(
				'label' => $version,
				'value' => $version,

			);

			$rollback_versions_options[] = $version;
		}

		return $rollback_versions_options;
	}

	/**
	 * Get the master allowlist of file extensions for checkout file uploads.
	 *
	 * @return array<string> Allowed file extensions.
	 */
	public static function get_allowed_file_extensions() {
		return array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'mp3', 'm4a', 'wav', 'mp4', 'm4v', 'mov' );
	}

	/**
	 * Sanitize accepted file types input against the master allowlist.
	 *
	 * Strips any extensions not in the allowlist and returns a clean comma-separated string.
	 *
	 * @param string $raw_types Comma-separated file extensions from user input.
	 * @return string Sanitized comma-separated file extensions.
	 */
	public static function sanitize_accepted_file_types( $raw_types ) {
		if ( empty( $raw_types ) ) {
			return '';
		}

		$allowed   = self::get_allowed_file_extensions();
		$input     = array_map( 'trim', explode( ',', sanitize_text_field( $raw_types ) ) );
		$validated = array();

		foreach ( $input as $ext ) {
			$ext = strtolower( $ext );
			if ( ! empty( $ext ) && in_array( $ext, $allowed, true ) ) {
				$validated[] = $ext;
			}
		}

		return implode( ', ', array_unique( $validated ) );
	}

	/**
	 * Get the script migration status.
	 *
	 * Returns the current status of the custom script migration from old textarea
	 * fields to new CodeMirror editor fields.
	 *
	 * @since 2.2.3
	 * @return string Migration status: 'pending', 'accepted', 'completed', or 'skipped'.
	 */
	public static function get_script_migration_status() {
		return get_option( 'cartflows_script_migration_status', 'pending' );
	}

	/**
	 * Set an analytics flag in the consolidated cf_analytics_flags option.
	 *
	 * Stores all analytics milestone flags in a single wp_options row.
	 * Skips the update if the flag is already set (one-time events).
	 *
	 * @since 2.2.4
	 * @param string $key   Flag key (e.g. 'first_checkout_configured').
	 * @param mixed  $value Flag value. Default true.
	 * @param bool   $force Whether to overwrite an existing value. Default false.
	 * @return bool True if the flag was set, false if it already existed.
	 */
	public static function set_analytics_flag( $key, $value = true, $force = false ) {
		return self::set_analytics_flags( array( $key => $value ), $force );
	}

	/**
	 * Record that Instant Layout was turned on for a funnel.
	 *
	 * Sets the first_instant_layout_enabled analytics flag. The funnel's "Enable Instant Layout" toggle also hides
	 * the "try Instant Checkout" notice for the funnel and the site; creating a funnel from scratch does not.
	 *
	 * @since 3.4.0
	 * @param int  $flow_id     Funnel ID.
	 * @param bool $hide_notice Whether to hide the "try Instant Checkout" notice, as the toggle does. Default true.
	 * @return void
	 */
	public static function record_instant_layout_enabled( $flow_id, $hide_notice = true ) {
		if ( $hide_notice ) {
			update_post_meta( $flow_id, 'wcf-instant-checkout-notice-skipped', 'yes' );
			update_option( 'wcf-instant-checkout-notice-skipped', 'yes' );
		}

		self::set_analytics_flag( 'first_instant_layout_enabled' );
	}

	/**
	 * Set several analytics flags with a single read and write of cf_analytics_flags.
	 *
	 * Without $force, keys that already hold a value are left untouched.
	 *
	 * @since x.x.x
	 * @param array<string, mixed> $values Flag key => value pairs.
	 * @param bool                 $force  Whether to overwrite existing values. Default false.
	 * @return bool True if the option was updated, false if nothing changed.
	 */
	public static function set_analytics_flags( $values, $force = false ) {
		$flags = get_option( 'cf_analytics_flags', array() );
		if ( ! is_array( $flags ) ) {
			$flags = array();
		}

		$changed = false;
		foreach ( $values as $key => $value ) {
			if ( ! $force && ! empty( $flags[ $key ] ) ) {
				continue;
			}
			$flags[ $key ] = $value;
			$changed       = true;
		}

		if ( $changed ) {
			update_option( 'cf_analytics_flags', $flags, false );
		}
		return $changed;
	}

	/**
	 * Get an analytics flag from the consolidated cf_analytics_flags option.
	 *
	 * @since 2.2.4
	 * @param string $key     Flag key (e.g. 'first_checkout_configured').
	 * @param mixed  $default Default value if key not found. Default false.
	 * @return mixed
	 */
	public static function get_analytics_flag( $key, $default = false ) {
		$flags = get_option( 'cf_analytics_flags', array() );
		if ( ! is_array( $flags ) ) {
			return $default;
		}
		return isset( $flags[ $key ] ) ? $flags[ $key ] : $default;
	}

	/**
	 * Escape rendered HTML so a later the_content do_shortcode() pass cannot run shortcodes from customer data.
	 * Text and attributes get encoded brackets; script and style keep their code with only shortcode openers escaped.
	 *
	 * @since x.x.x
	 * @param string $html Rendered HTML.
	 * @return string
	 */
	public static function escape_shortcode_brackets( $html ) {

		if ( ! is_string( $html ) ) {
			return $html;
		}

		// A builder's own do_shortcode() turns &#91; and &#93; back into brackets, so pad them first as core does.
		if ( false !== strpos( $html, '&#9' ) ) {
			$html = strtr(
				$html,
				array(
					'&#91;' => '&#091;',
					'&#93;' => '&#093;',
				)
			);
		}

		if ( false === strpbrk( $html, '[]' ) ) {
			return $html;
		}

		// The zero-padded form survives do_shortcode(), which turns &#91; and &#93; back into brackets.
		$brackets = array(
			'[' => '&#091;',
			']' => '&#093;',
		);

		$escaped = '';
		$pos     = 0;
		$from    = 0;
		$raw_end = 0;

		// One split of the whole string, as do_shortcode() makes it, decides what is a comment; odd parts are tags.
		foreach ( wp_html_split( $html ) as $i => $part ) {
			$start = $pos;
			$pos  += strlen( $part );

			// Text and ordinary tags are escaped in bulk, as is the rest of a tag that a script or style closes inside.
			if ( 0 === $i % 2 || $start < $raw_end || ! isset( $part[1] ) || ( '!' !== $part[1] && 's' !== $part[1] && 'S' !== $part[1] ) ) {
				continue;
			}

			// do_shortcode() never runs shortcodes in comments or CDATA, and browsers do not decode entities there.
			if ( 0 === strpos( $part, '<!--' ) || 0 === strpos( $part, '<![CDATA[' ) ) {
				$escaped .= strtr( substr( $html, $from, $start - $from ), $brackets ) . $part;
				$from     = $pos;
				continue;
			}

			if ( ! preg_match( '/^<(script|style)(?=[\s\/>]|$)/i', $part, $raw ) ) {
				continue;
			}

			// Script and style text runs to the closing tag a browser would see, and entities are not decoded in it.
			$raw_end  = preg_match( '#</' . $raw[1] . '(?=[\s/>]|$)#i', $html, $close, PREG_OFFSET_CAPTURE, $pos ) ? $close[0][1] : strlen( $html );
			$escaped .= strtr( substr( $html, $from, $pos - $from ), $brackets ) . self::escape_shortcode_openers( substr( $html, $pos, $raw_end - $pos ), 'script' === strtolower( $raw[1] ) ? '\\u005b' : '\5b ' );
			$from     = $raw_end;
		}

		return $escaped . strtr( substr( $html, $from ), $brackets );
	}

	/**
	 * Replace each "[" that opens a registered shortcode, using the tag-name boundary of get_shortcode_regex().
	 *
	 * @since x.x.x
	 * @param string $text        Script or style text.
	 * @param string $replacement JavaScript or CSS escape for "[".
	 * @return string
	 */
	private static function escape_shortcode_openers( $text, $replacement ) {
		global $shortcode_tags;

		if ( false === strpos( $text, '[' ) || empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) {
			return $text;
		}

		// Same shortcut as do_shortcode(): only registered tags that appear in the text are looked for.
		preg_match_all( '@\[([^<>&/\[\]\x00-\x20=]++)@', $text, $found );
		$tagnames = array();
		foreach ( array_intersect( array_keys( $shortcode_tags ), $found[1] ) as $tagname ) {
			$tagnames[] = preg_quote( (string) $tagname, '/' );
		}

		if ( empty( $tagnames ) ) {
			return $text;
		}

		return (string) preg_replace_callback(
			'/\[(?=(?:' . implode( '|', $tagnames ) . ')(?![\w-]))/',
			function () use ( $replacement ) {
				return $replacement;
			},
			$text
		);
	}

	/**
	 * Build a same-origin base path for the WooCommerce AJAX endpoint from the current request.
	 * Only the request path is kept so a protocol-relative "//host" target can't send the step's AJAX off-site (Patchstack 39296).
	 *
	 * @since x.x.x
	 * @return string Relative, same-site path beginning with exactly one slash.
	 */
	public static function get_ajax_endpoint_base_path() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; only the path is used, never trusted request data.
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		$path = wp_parse_url( $request_uri, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			$path = '/';
		}

		// Force one leading slash so a "//host" authority (or back-slash variant) can't make the endpoint off-origin.
		return '/' . ltrim( $path, "/\\ \t\r\n" );
	}
}
