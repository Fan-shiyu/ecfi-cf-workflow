<?php
/**
 * Controller for the Collaborators admin page.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles form submissions, row/bulk actions, and view rendering for the
 * Collaborators screen.
 */
class ECFI_CFW_Collaborators_Page {

	/**
	 * Dispatches POST actions before the admin header is sent (called via load- hook).
	 * Also handles GET-based actions that must run before output (export_all, stream_export).
	 * Nonce checks happen inside each private handler.
	 *
	 * @return void
	 */
	public function handle_early_post(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// GET-based actions that must fire before any output.
		$get_ecfi_action = sanitize_key( $_GET['ecfi_action'] ?? '' );

		if ( 'export_all' === $get_ecfi_action ) {
			$this->handle_export_all();
			return;
		}

		if ( 'stream_export' === $get_ecfi_action ) {
			$this->handle_stream_export();
			return;
		}

		// Single-row GET actions (Revoke / Reactivate / Regenerate Token links).
		// These use a nonce'd GET link rather than a POST form, because the list
		// table already sits inside a POST form for bulk actions — nesting a
		// <form> per row inside it is invalid HTML and causes browsers to
		// mis-associate fields between the two forms.
		$row_action = sanitize_key( $_GET['ecfi_row_action'] ?? '' );
		$row_id     = absint( $_GET['id'] ?? 0 );

		if ( $row_action && $row_id > 0 ) {
			switch ( $row_action ) {
				case 'revoke':
					$this->handle_status_change( 'revoked', $row_id );
					break;
				case 'reactivate':
					$this->handle_status_change( 'active', $row_id );
					break;
				case 'regenerate_token':
					$this->handle_regenerate_token( $row_id );
					break;
				case 'send_email':
					$this->handle_send_email( $row_id );
					break;
			}
			return;
		}

		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		$action = sanitize_key( $_POST['action'] ?? '' );
		if ( '-1' === $action || '' === $action ) {
			$action = sanitize_key( $_POST['action2'] ?? '' );
		}

		switch ( $action ) {
			case 'save_collaborator':
				$this->handle_save();
				break;
			case 'bulk_revoke':
				$this->handle_bulk_revoke();
				break;
			case 'export_mail_merge':
				$this->handle_bulk_export();
				break;
			case 'send_invite_email':
				$this->handle_bulk_send_email();
				break;
		}
	}

	/**
	 * Entry point — called directly by the add_submenu_page() callback.
	 *
	 * POST actions are handled earlier via the load- hook (PRG pattern).
	 * This method only renders GET views.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ecfi-cf-workflow' ) );
		}

		// GET dispatch.
		$get_action = sanitize_key( $_GET['action'] ?? '' );

		switch ( $get_action ) {
			case 'add':
				$this->render_form( null );
				break;
			case 'edit':
				$this->render_form( absint( $_GET['id'] ?? 0 ) );
				break;
			default:
				$this->render_list();
				break;
		}
	}

	// -------------------------------------------------------------------------
	// POST handlers
	// -------------------------------------------------------------------------

	/**
	 * Handles create and update form submissions.
	 *
	 * @return void
	 */
	private function handle_save(): void {
		check_admin_referer( 'ecfi_cfw_collaborator_form' );

		$id        = absint( $_POST['collaborator_id'] ?? 0 );
		$name      = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$email_raw = trim( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );

		if ( '' === $name || '' === $email_raw ) {
			wp_redirect(
				add_query_arg(
					'ecfi_error',
					'validation',
					$this->list_url()
				)
			);
			exit;
		}

		// Check format on the raw input — sanitize_email() reduces anything
		// without an '@' to '', which would otherwise make an invalid address
		// look like a blank one and report the wrong error.
		if ( ! is_email( $email_raw ) ) {
			wp_redirect(
				add_query_arg(
					'ecfi_error',
					'email_invalid',
					$this->list_url()
				)
			);
			exit;
		}

		$email = sanitize_email( $email_raw );

		$data = array(
			'name'              => $name,
			'email'             => $email,
			'position'          => sanitize_text_field( wp_unslash( $_POST['position'] ?? '' ) ),
			'organisation_name' => sanitize_text_field( wp_unslash( $_POST['organisation_name'] ?? '' ) ),
			'notes'             => sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ),
		);

		if ( $id > 0 ) {
			ECFI_CFW_Collaborator::update( $id, $data );
			ECFI_CFW_Audit_Log::log( 'collaborator.updated', $data, $id );
		} else {
			$data['created_by'] = get_current_user_id();
			$new_id             = ECFI_CFW_Collaborator::create( $data );
			if ( $new_id ) {
				ECFI_CFW_Audit_Log::log( 'collaborator.created', $data, $new_id );
			}
		}

		wp_redirect( add_query_arg( 'ecfi_updated', '1', $this->list_url() ) );
		exit;
	}

	/**
	 * Handles revoke and reactivate row actions.
	 *
	 * @param string $status 'revoked' or 'active'.
	 * @param int    $id     Collaborator ID.
	 * @return void
	 */
	private function handle_status_change( string $status, int $id ): void {
		check_admin_referer( "ecfi_cfw_{$status}_{$id}" );

		ECFI_CFW_Collaborator::set_status( $id, $status );

		$action = 'revoked' === $status ? 'collaborator.revoked' : 'collaborator.reactivated';
		ECFI_CFW_Audit_Log::log( $action, array(), $id );

		wp_redirect( add_query_arg( 'ecfi_updated', '1', $this->list_url() ) );
		exit;
	}

	/**
	 * Handles token regeneration row action.
	 *
	 * @param int $id Collaborator ID.
	 * @return void
	 */
	private function handle_regenerate_token( int $id ): void {
		check_admin_referer( "ecfi_cfw_regen_{$id}" );

		ECFI_CFW_Collaborator::regenerate_token( $id );
		ECFI_CFW_Audit_Log::log( 'collaborator.token_regenerated', array(), $id );

		wp_redirect( add_query_arg( 'ecfi_updated', '1', $this->list_url() ) );
		exit;
	}

	/**
	 * Handles the "Send Email" row action — sends the invitation email
	 * immediately via wp_mail() and records invited_at only on success.
	 *
	 * @param int $id Collaborator ID.
	 * @return void
	 */
	private function handle_send_email( int $id ): void {
		check_admin_referer( "ecfi_cfw_send_email_{$id}" );

		$collaborator = ECFI_CFW_Collaborator::get_by_id( $id );

		if ( ! $collaborator || ! ECFI_CFW_Invitation_Email::send( $collaborator ) ) {
			wp_redirect( add_query_arg( 'ecfi_invite', 'failed', $this->list_url() ) );
			exit;
		}

		ECFI_CFW_Collaborator::mark_invited( $id );
		ECFI_CFW_Audit_Log::log( 'collaborator.invited', array(), $id );

		wp_redirect( add_query_arg( 'ecfi_invite', 'sent', $this->list_url() ) );
		exit;
	}

	/**
	 * Handles bulk revoke action from the list table.
	 *
	 * @return void
	 */
	private function handle_bulk_revoke(): void {
		check_admin_referer( 'bulk-collaborators' );

		$ids   = array_map( 'absint', (array) ( $_POST['collaborator_ids'] ?? array() ) );
		$count = 0;

		foreach ( $ids as $id ) {
			if ( $id > 0 ) {
				ECFI_CFW_Collaborator::set_status( $id, 'revoked' );
				ECFI_CFW_Audit_Log::log( 'collaborator.revoked', array(), $id );
				++$count;
			}
		}

		wp_redirect( add_query_arg( 'ecfi_updated', $count, $this->list_url() ) );
		exit;
	}

	/**
	 * Handles the "Export for mail merge" bulk action (selected rows).
	 *
	 * @return void
	 */
	private function handle_bulk_export(): void {
		check_admin_referer( 'bulk-collaborators' );

		$ids = array_filter( array_map( 'absint', (array) ( $_POST['collaborator_ids'] ?? array() ) ) );

		if ( empty( $ids ) ) {
			wp_redirect( add_query_arg( 'ecfi_error', 'no_selection', $this->list_url() ) );
			exit;
		}

		$result = ECFI_CFW_Export::generate( $ids );
		$this->redirect_with_download( $result );
	}

	/**
	 * Handles the "Send invitation email" bulk action. Sends sequentially,
	 * continuing past individual failures rather than aborting the batch.
	 * Revoked collaborators in the selection are skipped entirely (neither
	 * sent nor counted as failed) since their token link is already dead.
	 *
	 * @return void
	 */
	private function handle_bulk_send_email(): void {
		check_admin_referer( 'bulk-collaborators' );

		$ids = array_filter( array_map( 'absint', (array) ( $_POST['collaborator_ids'] ?? array() ) ) );

		if ( empty( $ids ) ) {
			wp_redirect( add_query_arg( 'ecfi_error', 'no_selection_invite', $this->list_url() ) );
			exit;
		}

		$sent         = 0;
		$failed       = 0;
		$failed_names = array();

		foreach ( $ids as $id ) {
			$collaborator = ECFI_CFW_Collaborator::get_by_id( $id );

			if ( ! $collaborator || 'active' !== $collaborator->status ) {
				continue; // Skipped — not counted as sent or failed.
			}

			if ( ECFI_CFW_Invitation_Email::send( $collaborator ) ) {
				ECFI_CFW_Collaborator::mark_invited( $id );
				ECFI_CFW_Audit_Log::log( 'collaborator.invited', array(), $id );
				++$sent;
			} else {
				++$failed;
				$failed_names[] = $collaborator->name;
			}
		}

		$key = wp_generate_password( 16, false );
		set_transient(
			'ecfi_bulksend_' . $key,
			array(
				'sent'         => $sent,
				'failed'       => $failed,
				'failed_names' => $failed_names,
			),
			120
		);

		wp_redirect(
			add_query_arg(
				array(
					'ecfi_bulksend' => $key,
					'_wpnonce'      => wp_create_nonce( 'ecfi_bulksend_notice' ),
				),
				$this->list_url()
			)
		);
		exit;
	}

	// -------------------------------------------------------------------------
	// GET handlers (fire before output via load- hook)
	// -------------------------------------------------------------------------

	/**
	 * Handles the "Export all for mail merge" GET action.
	 *
	 * @return void
	 */
	private function handle_export_all(): void {
		check_admin_referer( 'ecfi_export_all' );

		$ids = ECFI_CFW_Collaborator::get_all_ids();

		if ( empty( $ids ) ) {
			wp_redirect( add_query_arg( 'ecfi_error', 'no_collaborators', $this->list_url() ) );
			exit;
		}

		$result = ECFI_CFW_Export::generate( $ids );
		$this->redirect_with_download( $result );
	}

	/**
	 * Streams a previously generated xlsx temp file to the browser.
	 *
	 * @return never
	 */
	private function handle_stream_export(): never {
		$dl_key = sanitize_key( $_GET['ecfi_dl'] ?? '' );

		if ( ! $dl_key ) {
			wp_die( esc_html__( 'Invalid download key.', 'ecfi-cf-workflow' ) );
		}

		check_admin_referer( 'ecfi_stream_' . $dl_key );

		$path = get_transient( 'ecfi_dl_' . $dl_key );
		delete_transient( 'ecfi_dl_' . $dl_key );

		ECFI_CFW_Export::stream(
			(string) $path,
			'ecfi-mailmerge-export-' . wp_date( 'Y-m-d' ) . '.xlsx'
		);
	}

	/**
	 * Stores the generated file in a transient and redirects to the list page
	 * with query params that trigger the notice + auto-download JS.
	 *
	 * @param array $result Return value of ECFI_CFW_Export::generate().
	 * @return never
	 */
	private function redirect_with_download( array $result ): never {
		$dl_key = wp_generate_password( 16, false );
		set_transient( 'ecfi_dl_' . $dl_key, $result['path'], 120 );

		wp_redirect(
			add_query_arg(
				array(
					'ecfi_dl'       => $dl_key,
					'ecfi_exported' => $result['exported'],
					'ecfi_skipped'  => $result['skipped'],
					'_wpnonce'      => wp_create_nonce( 'ecfi_dl_notice' ),
				),
				$this->list_url()
			)
		);
		exit;
	}

	// -------------------------------------------------------------------------
	// View renderers
	// -------------------------------------------------------------------------

	/**
	 * Renders the collaborators list view.
	 *
	 * @return void
	 */
	private function render_list(): void {
		$table = new ECFI_CFW_Collaborators_List_Table();
		$table->prepare_items();

		$export_all_url = wp_nonce_url(
			add_query_arg( 'ecfi_action', 'export_all', $this->list_url() ),
			'ecfi_export_all'
		);

		$export_notice = null;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (
			isset( $_GET['ecfi_dl'], $_GET['_wpnonce'] ) &&
			wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'ecfi_dl_notice' )
		) {
			$dl_key        = sanitize_key( $_GET['ecfi_dl'] );
			$export_notice = array(
				'exported' => absint( $_GET['ecfi_exported'] ?? 0 ),
				'skipped'  => absint( $_GET['ecfi_skipped'] ?? 0 ),
				'dl_url'   => wp_nonce_url(
					add_query_arg(
						array(
							'ecfi_action' => 'stream_export',
							'ecfi_dl'     => $dl_key,
						),
						$this->list_url()
					),
					'ecfi_stream_' . $dl_key
				),
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$bulk_send_notice = null;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (
			isset( $_GET['ecfi_bulksend'], $_GET['_wpnonce'] ) &&
			wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'ecfi_bulksend_notice' )
		) {
			$bulksend_key     = sanitize_key( $_GET['ecfi_bulksend'] );
			$stored           = get_transient( 'ecfi_bulksend_' . $bulksend_key );
			delete_transient( 'ecfi_bulksend_' . $bulksend_key );
			if ( is_array( $stored ) ) {
				$bulk_send_notice = $stored;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		include ECFI_CF_WORKFLOW_DIR . 'admin/views/collaborators-list.php';
	}

	/**
	 * Renders the add/edit form.
	 *
	 * @param int|null $id Collaborator ID for edit mode, or null for add mode.
	 * @return void
	 */
	private function render_form( ?int $id ): void {
		$collaborator = null;

		if ( $id > 0 ) {
			$collaborator = ECFI_CFW_Collaborator::get_by_id( $id );
			if ( ! $collaborator ) {
				wp_die( esc_html__( 'Collaborator not found.', 'ecfi-cf-workflow' ) );
			}
		}

		include ECFI_CF_WORKFLOW_DIR . 'admin/views/collaborator-form.php';
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns the canonical URL for the collaborators list screen.
	 *
	 * @return string
	 */
	private function list_url(): string {
		return admin_url( 'admin.php?page=ecfi-cfw-collaborators' );
	}
}
