<?php
/**
 * Plugin Name: ECFI CF Workflow
 * Plugin URI:  https://github.com/felicityfan/ecfi-cf-workflow
 * Description: Collaborative data update workflow for the ECFI Atlas community foundation directory.
 * Version:     0.2.1
 * Author:      Fan Shiyu
 * Author URI:  https://github.com/felicityfan
 * License:     MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: ecfi-cf-workflow
 * Domain Path: /languages
 *
 * @package ECFI_CF_Workflow
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants.
define( 'ECFI_CF_WORKFLOW_VERSION', '0.2.1' );
define( 'ECFI_CF_WORKFLOW_DIR', plugin_dir_path( __FILE__ ) );
define( 'ECFI_CF_WORKFLOW_URL', plugin_dir_url( __FILE__ ) );

require_once ECFI_CF_WORKFLOW_DIR . 'vendor/autoload.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-database.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-activator.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-collaborator.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-audit-log.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-mailer.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-invitation-email.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-assignment.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-custom-field.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-custom-field-value.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-taxonomy-setup.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-admin.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-review-page.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-audit-log-page.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-pending-changes-list-table.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-export.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-foundations-export.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-collaborators-page.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-collaborators-list-table.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-custom-fields-page.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-custom-fields-list-table.php';
require_once ECFI_CF_WORKFLOW_DIR . 'admin/class-ecfi-cfw-assignment-ajax.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-pending-changes.php';
require_once ECFI_CF_WORKFLOW_DIR . 'includes/class-ecfi-cfw-field-registry.php';
require_once ECFI_CF_WORKFLOW_DIR . 'public/class-ecfi-cfw-table-controller.php';
require_once ECFI_CF_WORKFLOW_DIR . 'public/class-ecfi-cfw-public.php';

/**
 * Runs on plugin activation.
 *
 * @return void
 */
function ecfi_cf_workflow_activate(): void {
	ECFI_CFW_Activator::activate();
}
register_activation_hook( __FILE__, 'ecfi_cf_workflow_activate' );

/**
 * Runs on plugin deactivation.
 *
 * @return void
 */
function ecfi_cf_workflow_deactivate(): void {
	// Data is intentionally preserved on deactivation.
}
register_deactivation_hook( __FILE__, 'ecfi_cf_workflow_deactivate' );

add_action(
	'plugins_loaded',
	static function () {
		ECFI_CFW_Database::maybe_upgrade();
		new ECFI_CFW_Admin();
	}
);

// Item 9: append one export column per active custom field.
add_filter( 'ecfi_cfw_export_additional_columns', array( 'ECFI_CFW_Export', 'get_custom_field_columns' ), 10, 2 );

// Instantiate on init so query_vars filter fires before parse_request.
add_action(
	'init',
	static function () {
		new ECFI_CFW_Table_Controller();
		new ECFI_CFW_Public();
	}
);

// Priority 20 so this runs after ACF's own taxonomy registration on 'init'
// (same timing already proven by tools/rename-organisation-*-terms.php) —
// taxonomy_exists() must reflect ACF's registration, when it exists, before
// this decides whether to register organisation-type itself.
add_action( 'init', array( 'ECFI_CFW_Taxonomy_Setup', 'maybe_register_and_seed' ), 20 );
