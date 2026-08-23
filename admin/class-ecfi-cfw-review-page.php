<?php
/**
 * Controller for the pending changes review dashboard.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles approve/reject actions and renders the admin review dashboard.
 */
class ECFI_CFW_Review_Page {

	/**
	 * Entry point for the Review Changes admin screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ecfi-cf-workflow' ) );
		}

		$table = new ECFI_CFW_Pending_Changes_List_Table();
		$table->prepare_items();

		include ECFI_CF_WORKFLOW_DIR . 'admin/views/pending-changes-list.php';
	}

	/**
	 * Handles approve/reject actions before the admin screen outputs markup.
	 *
	 * Single-row actions arrive via GET (link + nonce URL) to avoid nested-form
	 * collisions with the bulk action POST form that wraps the list table.
	 * Bulk actions arrive via POST.
	 *
	 * @return void
	 */
	public function process_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Single-row GET actions (approve / reject links).
		$action    = sanitize_key( $_GET['action'] ?? '' );
		$change_id = absint( $_GET['change_id'] ?? 0 );

		if ( in_array( $action, array( 'approve', 'reject' ), true ) && $change_id > 0 && isset( $_GET['_wpnonce'] ) ) {
			$status = 'approve' === $action ? 'approved' : 'rejected';
			check_admin_referer( "ecfi_cfw_{$action}_change_{$change_id}" );
			$success = $this->review_change( $change_id, $status );
			$this->redirect_with_result( $status, $success ? 1 : 0 );
		}

		// Bulk POST actions.
		if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$bulk_action = $this->get_posted_action();

			switch ( $bulk_action ) {
				case 'approve':
					$this->handle_bulk_review( 'approved' );
					break;
				case 'reject':
					$this->handle_bulk_review( 'rejected' );
					break;
			}
		}
	}

	/**
	 * Returns the selected bulk action from the POST payload.
	 *
	 * @return string
	 */
	private function get_posted_action(): string {
		$action = sanitize_key( $_POST['action'] ?? '' );

		if ( '-1' === $action || '' === $action ) {
			$action = sanitize_key( $_POST['action2'] ?? '' );
		}

		return '-1' === $action ? '' : $action;
	}

	/**
	 * Handles bulk approve/reject actions.
	 *
	 * @param string $status approved or rejected.
	 * @return void
	 */
	private function handle_bulk_review( string $status ): void {
		check_admin_referer( 'bulk-pending-changes' );

		$ids   = array_map( 'absint', (array) ( $_POST['change_ids'] ?? array() ) );
		$count = 0;

		foreach ( $ids as $id ) {
			if ( $id > 0 && $this->review_change( $id, $status ) ) {
				++$count;
			}
		}

		$this->redirect_with_result( $status, $count );
	}

	/**
	 * Approves or rejects a pending change.
	 *
	 * @param int    $id     Pending change ID.
	 * @param string $status approved or rejected.
	 * @return bool
	 */
	private function review_change( int $id, string $status ): bool {
		$change = ECFI_CFW_Pending_Changes::get_by_id( $id );

		if ( ! $change || 'pending' !== $change->status ) {
			return false;
		}

		if ( 'approved' === $status && ! $this->apply_change( $change ) ) {
			return false;
		}

		if ( 'approved' === $status ) {
			$this->mark_foundation_verified( (int) $change->foundation_id );
		}

		$reviewed = ECFI_CFW_Pending_Changes::mark_reviewed(
			$id,
			$status,
			get_current_user_id()
		);

		if ( $reviewed ) {
			ECFI_CFW_Audit_Log::log(
				'change.' . $status,
				array(
					'change_id'       => $id,
					'submission_id'   => $change->submission_id,
					'collaborator_id' => (int) $change->collaborator_id,
					'field_name'      => $change->field_name,
					'field_type'      => $change->field_type,
					'old_value'       => $change->old_value,
					'new_value'       => $change->new_value,
				),
				(int) $change->foundation_id,
				'foundation'
			);
		}

		return $reviewed;
	}

	/**
	 * Applies an approved value to the foundation.
	 *
	 * @param object $change Pending change row.
	 * @return bool
	 */
	private function apply_change( object $change ): bool {
		$foundation_id = (int) $change->foundation_id;

		if ( 'taxonomy' === $change->field_type ) {
			$foundation_id = (int) $change->foundation_id;
			$taxonomy      = $change->field_name;
			$new_value     = trim( $change->new_value );

			// Clear the taxonomy if new value is empty.
			if ( '' === $new_value ) {
				$result = wp_set_object_terms( $foundation_id, array(), $taxonomy, false );
				return ! is_wp_error( $result );
			}

			// Try to find the term by slug first, then by name as fallback.
			$term = get_term_by( 'slug', $new_value, $taxonomy );
			if ( ! $term || is_wp_error( $term ) ) {
				$term = get_term_by( 'name', $new_value, $taxonomy );
			}

			if ( $term && ! is_wp_error( $term ) ) {
				$result = wp_set_object_terms( $foundation_id, (int) $term->term_id, $taxonomy, false );
				if ( is_wp_error( $result ) ) {
					error_log( 'ECFI apply_change: wp_set_object_terms failed: ' . $result->get_error_message() );
					return false;
				}
				return true;
			}

			// Term not found by slug or name — try passing slug directly as last resort.
			$result = wp_set_object_terms( $foundation_id, array( $new_value ), $taxonomy, false );
			if ( is_wp_error( $result ) ) {
				error_log(
					'ECFI apply_change: direct slug failed: ' . $result->get_error_message() .
					' | taxonomy=' . $taxonomy . ' | value=' . $new_value
				);
				return false;
			}
			$saved_terms = wp_get_object_terms( $foundation_id, $taxonomy );
			if ( ! empty( $saved_terms ) && ! is_wp_error( $saved_terms ) ) {
				return true;
			}
			error_log(
				'ECFI apply_change: term not found by slug or name | taxonomy=' .
				$taxonomy . ' | value=' . $new_value
			);
			return false;
		}

		if ( 'post_field' === $change->field_type ) {
			$result = wp_update_post(
				array(
					'ID'                  => $foundation_id,
					$change->field_name   => $change->new_value,
				),
				true
			);
			return ! is_wp_error( $result );
		}

		if ( 'custom' === $change->field_type ) {
			return ECFI_CFW_Custom_Field_Value::upsert( $foundation_id, $change->field_name, $change->new_value );
		}

		$updated = update_field( $change->field_name, $change->new_value, $foundation_id );

		return false !== $updated || (string) get_field( $change->field_name, $foundation_id ) === (string) $change->new_value;
	}

	/**
	 * Updates verification metadata after a foundation change is approved.
	 *
	 * @param int $foundation_id Foundation post ID.
	 * @return void
	 */
	private function mark_foundation_verified( int $foundation_id ): void {
		$user = wp_get_current_user();

		update_field( 'cf_last_verified_date', date( 'Y-m-d' ), $foundation_id ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
		update_field( 'cf_verified_by', $user->display_name, $foundation_id );
	}

	/**
	 * Redirects back to the current review status tab.
	 *
	 * @param string $action approved or rejected.
	 * @param int    $count  Number of rows handled.
	 * @return void
	 */
	private function redirect_with_result( string $action, int $count ): void {
		$status = sanitize_key( $_REQUEST['status'] ?? 'pending' );
		$url    = admin_url( 'admin.php?page=ecfi-cfw' );

		if ( in_array( $status, array( 'approved', 'rejected' ), true ) ) {
			$url = add_query_arg( 'status', $status, $url );
		}

		wp_redirect(
			add_query_arg(
				array(
					'ecfi_reviewed' => $action,
					'ecfi_count'    => $count,
				),
				$url
			)
		);
		exit;
	}
}
