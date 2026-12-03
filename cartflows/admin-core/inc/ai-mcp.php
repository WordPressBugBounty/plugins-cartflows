<?php
/**
 * CartFlows AI / MCP settings: fields, saved values and connection status for the tab that
 * controls the CartFlows abilities AI clients reach through MCP.
 *
 * @package CartFlows
 */

namespace CartflowsAdmin\AdminCore\Inc;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AiMcp.
 *
 * @since 3.4.0
 */
class AiMcp {

	/**
	 * MCP Adapter plugin file, relative to the plugins folder.
	 *
	 * @var string
	 */
	const MCP_ADAPTER_PLUGIN = 'mcp-adapter/mcp-adapter.php';

	/**
	 * MCP Adapter listing on WordPress.org, for manual installs.
	 *
	 * @var string
	 */
	const MCP_ADAPTER_URL = 'https://wordpress.org/plugins/mcp-adapter/';

	/**
	 * Options behind the tab's switches. Pro's write switch is listed only while CartFlows Pro
	 * is active, so it is neither shown nor saved without it.
	 *
	 * @since 3.4.0
	 * @return array<int, string>
	 */
	public static function get_switch_options() {

		$options = array(
			'cartflows_abilities_api_enabled',
			'cartflows_abilities_api_edit',
			'cartflows_abilities_api_write',
		);

		if ( _is_cartflows_pro() ) {
			$options[] = 'cartflows_pro_abilities_api_write';
		}

		return $options;
	}

	/**
	 * Settings fields for the AI / MCP tab.
	 *
	 * @since 3.4.0
	 * @return array<string, mixed>
	 */
	public static function get_settings_fields() {

		$tab = array(
			'title'       => '',
			'description' => __( 'Control what AI assistants like Claude and Cursor can do in CartFlows through MCP.', 'cartflows' ),
			'fields'      => array(),
		);

		// Without the Abilities API the switches would save but do nothing; the tab explains why instead.
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return $tab;
		}

		$when_enabled = array(
			'fields' => array(
				array(
					'name'     => 'cartflows_abilities_api_enabled',
					'operator' => '===',
					'value'    => 'enable',
				),
			),
		);

		$fields = array(
			'abilities-enabled' => array(
				'type'     => 'toggle',
				'name'     => 'cartflows_abilities_api_enabled',
				'label'    => __( 'Let AI assistants use CartFlows', 'cartflows' ),
				'backComp' => true,
				'desc'     => __( 'Lets AI assistants connected through MCP read your funnels, steps, settings and analytics. Turn this off to hide every CartFlows ability, including CartFlows Pro abilities.', 'cartflows' ),
			),
			'abilities-edit'    => array(
				'type'       => 'toggle',
				'name'       => 'cartflows_abilities_api_edit',
				'label'      => __( 'Allow funnel management', 'cartflows' ),
				'backComp'   => true,
				'desc'       => __( 'Publish, unpublish, clone, rename, reorder, trash and restore funnels and steps. Cloning creates new funnels and steps.', 'cartflows' ),
				'conditions' => $when_enabled,
			),
			'abilities-write'   => array(
				'type'       => 'toggle',
				'name'       => 'cartflows_abilities_api_write',
				'label'      => __( 'Allow creating funnels from scratch or templates, and changing settings', 'cartflows' ),
				'backComp'   => true,
				'desc'       => __( 'Create funnels and steps from scratch or from templates, and change checkout, thank you, opt-in, permalink, email report and general settings. Cloning is covered by "Allow funnel management".', 'cartflows' ),
				'conditions' => $when_enabled,
			),
		);

		if ( _is_cartflows_pro() ) {
			$fields['abilities-pro-write'] = array(
				'type'       => 'toggle',
				'name'       => 'cartflows_pro_abilities_api_write',
				'label'      => __( 'Allow CartFlows Pro changes', 'cartflows' ),
				'backComp'   => true,
				'desc'       => __( 'Change order bumps, upsell and downsell offers, pre-checkout offers, A/B tests and Instant Checkout, and reset funnel analytics.', 'cartflows' ),
				'conditions' => $when_enabled,
			);

			// An older Pro ignores the main switch, so its own switch must stay reachable.
			if ( self::pro_ignores_main_switch() ) {
				unset( $fields['abilities-pro-write']['conditions'] );
			}
		}

		// A filter that forces abilities on keeps every write registered, so the sub-switches must stay reachable.
		if ( self::abilities_forced_on() ) {
			foreach ( array_keys( $fields ) as $key ) {
				unset( $fields[ $key ]['conditions'] );
			}
		}

		$tab['fields'] = $fields;

		return $tab;
	}

	/**
	 * Whether the active CartFlows Pro registers abilities without following the main switch
	 * (releases before the switch was added).
	 *
	 * @since 3.4.0
	 * @return bool
	 */
	private static function pro_ignores_main_switch() {

		return class_exists( 'Cartflows_Pro_Ability_Runtime' ) && ! is_callable( array( 'Cartflows_Pro_Ability_Runtime', 'abilities_enabled' ) );
	}

	/**
	 * Whether the cartflows_abilities_api_enabled filter turns abilities on while the saved main switch is off.
	 *
	 * @since 3.4.0
	 * @return bool
	 */
	private static function abilities_forced_on() {

		return ! self::is_switch_on( 'cartflows_abilities_api_enabled' ) && class_exists( '\Cartflows_Abilities_Loader' ) && \Cartflows_Abilities_Loader::abilities_enabled();
	}

	/**
	 * Whether a switch is on, read the same way the abilities code reads it.
	 *
	 * @since 3.4.0
	 * @param string $option Option name.
	 * @return bool
	 */
	private static function is_switch_on( $option ) {

		if ( class_exists( '\Cartflows_Abilities_Loader' ) ) {
			return \Cartflows_Abilities_Loader::is_switch_on( $option );
		}

		return (bool) get_option( $option, true );
	}

	/**
	 * Current switch values in the toggle field's 'enable' / 'disable' form.
	 *
	 * @since 3.4.0
	 * @return array<string, string>
	 */
	public static function get_toggle_values() {

		$values = array();

		foreach ( self::get_switch_options() as $option ) {
			$values[ $option ] = self::is_switch_on( $option ) ? 'enable' : 'disable';
		}

		return $values;
	}

	/**
	 * Save the posted 'enable' / 'disable' switches as '1' / '0': update_option() skips a boolean
	 * false for an option that does not exist yet. Switches missing from the request are left as they are.
	 *
	 * @since 3.4.0
	 * @param array<string, mixed> $posted Unslashed request values.
	 * @return void
	 */
	public static function save_switches( $posted ) {

		foreach ( self::get_switch_options() as $option ) {
			if ( isset( $posted[ $option ] ) && is_string( $posted[ $option ] ) ) {
				$is_on = 'enable' === sanitize_text_field( $posted[ $option ] );
				AdminHelper::update_admin_settings_option( $option, $is_on ? '1' : '0', false );
			}
		}
	}

	/**
	 * Connection status and client setup data for the tab, served by its own REST route because
	 * get_plugins() reads every plugin's header.
	 *
	 * @since 3.4.0
	 * @return array<string, mixed>
	 */
	public static function get_status() {

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$user      = wp_get_current_user();
		$plugins   = get_plugins();
		$switch_on = self::is_switch_on( 'cartflows_abilities_api_enabled' );
		$effective = class_exists( '\Cartflows_Abilities_Loader' ) ? \Cartflows_Abilities_Loader::abilities_enabled() : $switch_on;

		// WooCommerce can serve this endpoint with its bundled copy of the adapter.
		$endpoint_live = isset( rest_get_server()->get_routes()['/mcp/mcp-adapter-default-server'] );

		return array(
			'abilities_api_available'  => function_exists( 'wp_register_ability' ),
			'abilities_enabled'        => $effective,
			'filter_override'          => $switch_on !== $effective,
			'pro_ignores_main_switch'  => self::pro_ignores_main_switch(),
			'wp_version'               => get_bloginfo( 'version' ),
			'mcp_adapter'              => array(
				'installed'    => $endpoint_live || isset( $plugins[ self::MCP_ADAPTER_PLUGIN ] ),
				'active'       => $endpoint_live || is_plugin_active( self::MCP_ADAPTER_PLUGIN ),
				'can_install'  => current_user_can( 'install_plugins' ),
				'can_activate' => current_user_can( 'activate_plugins' ),
				'url'          => self::MCP_ADAPTER_URL,
			),
			'endpoint'                 => rest_url( 'mcp/mcp-adapter-default-server' ),
			'username'                 => $user->user_login,
			'app_passwords_available'  => wp_is_application_passwords_available_for_user( $user ),
			'app_passwords_need_https' => ! wp_is_application_passwords_supported(),
			'app_passwords_url'        => admin_url( 'profile.php#application-passwords-section' ),
		);
	}
}
