<?php
/**
 * CartFlows
 * Delete Plugin Data.
 *
 * @package CartFlows
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}


global $wpdb;


$is_delete = get_option( 'cartflows_delete_plugin_data', false );

if ( 'enable' === $is_delete ) {

	$options = array(
		'cartflows-version',
		'wcf_setup_complete',
		'cartflows-divi-flows-and-steps-1',
		'cartflows-gutenberg-flows-and-steps-1',
		'cartflows-elementor-flows-and-steps-1',
		'cartflows-beaver-builder-flows-and-steps-1',
		'cartflows-last-export-checksums-latest',
		'cartflows-batch-status-string',
		'cartflows-elementor-requests',
		'cartflows-fresh-site',
		'cartflows-batch-is-complete',

		'cartflows-old-ui-user',
		'cartflows-legacy-admin',
		'cartflows-legacy-meta-show-design-options',
		'cartflows-assets-version',
		'cartflows-kb-failed-actions-cleaned',
		'cartflows-kb-docs-immediate-start',
		'cartflows_docs_data',

		'_cartflows_common',
		'_cartflows_permalink',
		'_cartflows_facebook',
		'_cartflows_google_analytics',
		'_cartflows_offer_global_settings',

		'cf_analytics_installed_time',
		'cf_usage_optin',
		'cartflows_delete_plugin_data',

		// AI / MCP switches; the Pro one is saved from the CartFlows settings tab.
		'cartflows_abilities_api_enabled',
		'cartflows_abilities_api_edit',
		'cartflows_abilities_api_write',
		'cartflows_pro_abilities_api_write',

		'wcf-instant-checkout-notice-skipped',
		'nps-survey-cartflows',

		// AI credits connection: holds the account_ref, a credential.
		'cartflows_auth',
	);

	foreach ( $options as $index => $key ) {
		delete_option( $key );
	}

	// Clean up per-user "new UI available" notice dismissal flags set by the
	// legacy admin's soft-promo notice. The fourth arg ($delete_all = true)
	// removes the meta for every user in one query.
	delete_metadata( 'user', 0, 'cartflows-switch-to-new-ui-notice', '', true );

	// AI connection: the success-banner transient and the keys of unfinished connect flows.
	delete_transient( 'cartflows_auth_connected_notice' );
	delete_metadata( 'user', 0, '_cartflows_ai_pending_key', '', true );

	// Black Friday 2026 nudge dismissals (Dashboard bar and widget box), for every user.
	delete_metadata( 'user', 0, 'cartflows_bf_2026_dismissed_bar', '', true );
	delete_metadata( 'user', 0, 'cartflows_bf_2026_dismissed_widget', '', true );

	if ( function_exists( 'as_unschedule_all_actions' ) ) {

		$scheduled_hooks = array(
			'cartflows_send_report_summary_email',
			'cartflows_update_knowledge_base_data',
			'cartflows_cleanup_failed_knowledge_base_actions',
		);

		foreach ( $scheduled_hooks as $scheduled_hook ) {
			as_unschedule_all_actions( $scheduled_hook );
		}
	}
}
