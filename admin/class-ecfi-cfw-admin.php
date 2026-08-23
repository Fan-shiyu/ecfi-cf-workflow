<?php
/**
 * Top-level admin class: menu registration and asset enqueueing.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the CF Workflow admin menu and enqueues admin-only assets.
 */
class ECFI_CFW_Admin {

	/**
	 * Hook suffix returned by add_submenu_page() for the Collaborators screen.
	 *
	 * @var string
	 */
	private string $collaborators_hook = '';

	/**
	 * Hook suffix returned by add_submenu_page() for the Manage Custom Fields screen.
	 *
	 * @var string
	 */
	private string $custom_fields_hook = '';

	/**
	 * Hook suffix returned by add_submenu_page() for the Review Changes screen.
	 *
	 * @var string
	 */
	private string $review_hook = '';

	/**
	 * Hook suffix returned by add_submenu_page() for the Audit Log screen.
	 *
	 * @var string
	 */
	private string $audit_log_hook = '';

	/**
	 * Sets up WordPress hooks. AJAX hooks are registered unconditionally;
	 * menu and asset hooks are admin-only.
	 */
	public function __construct() {
		// Register AJAX hooks before is_admin() guard — admin-ajax.php sets
		// is_admin()=true, but placing this outside the guard makes intent clear.
		ECFI_CFW_Assignment_Ajax::register_hooks();

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_metaboxes' ) );

		// Registers its own hooks (restrict_manage_posts / load-edit.php) —
		// unlike the other admin controllers above, these must be wired up
		// unconditionally on every admin request, not lazily per-screen, since
		// restrict_manage_posts fires for every post type's list screen.
		new ECFI_CFW_Foundations_Export();
	}

	/**
	 * Registers the top-level CF Workflow menu and the Collaborators submenu.
	 *
	 * @return void
	 */
	public function register_menus(): void {
		add_menu_page(
			__( 'CF Workflow', 'ecfi-cf-workflow' ),
			__( 'CF Workflow', 'ecfi-cf-workflow' ),
			'manage_options',
			'ecfi-cfw',
			'',
			'dashicons-update',
			30
		);

		$this->review_hook = add_submenu_page(
			'ecfi-cfw',
			__( 'Review Changes', 'ecfi-cf-workflow' ),
			__( 'Review Changes', 'ecfi-cf-workflow' ),
			'manage_options',
			'ecfi-cfw',
			array( $this, 'render_review_page' )
		);
		add_action( 'load-' . $this->review_hook, array( $this, 'handle_review_actions' ) );

		$this->audit_log_hook = add_submenu_page(
			'ecfi-cfw',
			__( 'Audit Log', 'ecfi-cf-workflow' ),
			__( 'Audit Log', 'ecfi-cf-workflow' ),
			'manage_options',
			'ecfi-cfw-audit-log',
			array( $this, 'render_audit_log_page' )
		);

		$this->collaborators_hook = add_submenu_page(
			'ecfi-cfw',
			__( 'Collaborators', 'ecfi-cf-workflow' ),
			__( 'Collaborators', 'ecfi-cf-workflow' ),
			'manage_options',
			'ecfi-cfw-collaborators',
			array( $this, 'render_collaborators_page' )
		);
		add_action( 'load-' . $this->collaborators_hook, array( $this, 'handle_collaborators_actions' ) );

		$this->custom_fields_hook = add_submenu_page(
			'ecfi-cfw',
			__( 'Manage Custom Fields', 'ecfi-cf-workflow' ),
			__( 'Custom Fields', 'ecfi-cf-workflow' ),
			'manage_options',
			'ecfi-cfw-custom-fields',
			array( $this, 'render_custom_fields_page' )
		);
		add_action( 'load-' . $this->custom_fields_hook, array( $this, 'handle_custom_fields_actions' ) );
	}

	/**
	 * Instantiates the review page controller and renders it.
	 *
	 * @return void
	 */
	public function render_review_page(): void {
		( new ECFI_CFW_Review_Page() )->render();
	}

	/**
	 * Instantiates the audit log page controller and renders it.
	 *
	 * @return void
	 */
	public function render_audit_log_page(): void {
		( new ECFI_CFW_Audit_Log_Page() )->render();
	}

	/**
	 * Handles Review Changes POST actions before the admin header is sent.
	 *
	 * @return void
	 */
	public function handle_review_actions(): void {
		( new ECFI_CFW_Review_Page() )->process_actions();
	}

	/**
	 * Handles Collaborators page POST actions before the admin header is sent.
	 *
	 * @return void
	 */
	public function handle_collaborators_actions(): void {
		( new ECFI_CFW_Collaborators_Page() )->handle_early_post();
	}

	/**
	 * Instantiates the collaborators page controller and renders it.
	 *
	 * @return void
	 */
	public function render_collaborators_page(): void {
		( new ECFI_CFW_Collaborators_Page() )->render();
	}

	/**
	 * Instantiates the custom fields page controller and renders it.
	 *
	 * @return void
	 */
	public function render_custom_fields_page(): void {
		( new ECFI_CFW_Custom_Fields_Page() )->render();
	}

	/**
	 * Handles Manage Custom Fields POST actions before the admin header is sent.
	 *
	 * @return void
	 */
	public function handle_custom_fields_actions(): void {
		( new ECFI_CFW_Custom_Fields_Page() )->handle_early_post();
	}

	/**
	 * Registers the Change History metabox on the community-foundation edit screen.
	 *
	 * @return void
	 */
	public function register_metaboxes(): void {
		add_meta_box(
			'ecfi_cfw_change_history',
			__( 'Change History', 'ecfi-cf-workflow' ),
			array( $this, 'render_change_history_metabox' ),
			'community-foundation',
			'normal',
			'low'
		);
	}

	/**
	 * Renders the Change History metabox.
	 *
	 * @param WP_Post $post The current post.
	 * @return void
	 */
	public function render_change_history_metabox( WP_Post $post ): void {
		$history = ECFI_CFW_Pending_Changes::get_history_for_foundation( $post->ID );
		include ECFI_CF_WORKFLOW_DIR . 'admin/views/change-history-metabox.php';
	}

	/**
	 * Enqueues admin CSS and JS on the Collaborators screen and CF post edit screens.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		$screen     = get_current_screen();
		$is_cf_edit = $screen
			&& in_array( $hook, array( 'post.php', 'post-new.php' ), true )
			&& 'community-foundation' === ( $screen->post_type ?? '' );

		$plugin_hooks = array( $this->collaborators_hook, $this->review_hook, $this->audit_log_hook, $this->custom_fields_hook );

		if ( ! $is_cf_edit && ! in_array( $hook, $plugin_hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'ecfi-cfw-admin',
			ECFI_CF_WORKFLOW_URL . 'assets/admin.css',
			array(),
			ECFI_CF_WORKFLOW_VERSION
		);

		wp_enqueue_script(
			'ecfi-cfw-admin',
			ECFI_CF_WORKFLOW_URL . 'assets/admin.js',
			array(),
			ECFI_CF_WORKFLOW_VERSION,
			true
		);

		wp_localize_script(
			'ecfi-cfw-admin',
			'ecfiCfwAdmin',
			array(
				'editBaseUrl'        => home_url( '/' ),
				'confirmRevoke'      => __( 'Are you sure you want to revoke this collaborator?', 'ecfi-cf-workflow' ),
				'confirmRegen'       => __( 'Are you sure? All existing share links for this collaborator will stop working immediately.', 'ecfi-cf-workflow' ),
				'copiedText'         => __( 'Copied!', 'ecfi-cf-workflow' ),
				'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
				'assignmentNonce'    => wp_create_nonce( 'ecfi_cfw_assignments' ),
				'confirmUnassign'    => __( 'Remove this foundation from the collaborator\'s assignments?', 'ecfi-cf-workflow' ),
				'confirmUnassignAll' => __( 'Remove ALL foundation assignments for this collaborator? This cannot be undone.', 'ecfi-cf-workflow' ),
				'confirmBulkCountry' => __( 'Assign all foundations from the selected country to this collaborator?', 'ecfi-cf-workflow' ),
				'confirmApprove'     => __( 'Approve this change and update the foundation?', 'ecfi-cf-workflow' ),
				'confirmReject'      => __( 'Reject this proposed change?', 'ecfi-cf-workflow' ),
				/* translators: %d is replaced client-side with the number of collaborators. */
				'confirmBulkSendEmail' => __( 'Send invitation email to %d collaborator(s)?', 'ecfi-cf-workflow' ),
			)
		);
	}
}
