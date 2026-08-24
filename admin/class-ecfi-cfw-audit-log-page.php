<?php
/**
 * Controller for the audit log viewer admin screen.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the read-only audit log viewer.
 */
class ECFI_CFW_Audit_Log_Page {

	/**
	 * Number of log entries per page.
	 *
	 * @var int
	 */
	private int $per_page = 50;

	/**
	 * Entry point for the Audit Log admin screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ecfi-cf-workflow' ) );
		}

		$action_filter       = sanitize_text_field( wp_unslash( $_GET['action_filter'] ?? '' ) );
		// wp_unslash only — sanitize_text_field() runs wp_check_invalid_utf8()
		// which can corrupt valid multibyte characters (ç, ë, ă, ș …).
		// The value is safely handled by $wpdb->esc_like() + prepare() downstream.
		$search              = wp_unslash( $_GET['search'] ?? '' );
		$paged               = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$collaborator_filter = 0;

		if ( isset( $_GET['collaborator_filter'] ) ) {
			$raw                 = $_GET['collaborator_filter'];
			$collaborator_filter = ( '-1' === $raw ) ? -1 : absint( $raw );
		}

		$per_page      = $this->per_page;
		$entries       = ECFI_CFW_Audit_Log::get_entries( $per_page, $paged, $action_filter, $search, $collaborator_filter );
		$total         = ECFI_CFW_Audit_Log::count_entries( $action_filter, $search, $collaborator_filter );
		$collaborators = ECFI_CFW_Audit_Log::get_distinct_collaborators();
		$controller    = $this;

		// Build slug => label map for the action filter dropdown, sorted by label
		// so the option value (slug) and displayed text are always paired together.
		$action_options = array();
		foreach ( ECFI_CFW_Audit_Log::get_distinct_actions() as $slug ) {
			$action_options[ $slug ] = $this->get_action_label( $slug );
		}
		asort( $action_options );

		include ECFI_CF_WORKFLOW_DIR . 'admin/views/audit-log.php';
	}

	/**
	 * Returns a human-readable label for an action slug.
	 *
	 * @param string $action Action slug.
	 * @return string
	 */
	public function get_action_label( string $action ): string {
		$labels = array(
			'collaborator.created'           => 'Collaborator created',
			'collaborator.updated'           => 'Collaborator updated',
			'collaborator.revoked'           => 'Collaborator revoked',
			'collaborator.reactivated'       => 'Collaborator reactivated',
			'collaborator.token_regenerated' => 'Token regenerated',
			'collaborator.link_accessed'     => 'Link accessed',
			'foundation.assigned'            => 'Foundation assigned',
			'foundation.unassigned'          => 'Foundation unassigned',
			'foundation.unassigned_all'      => 'All foundations unassigned',
			'changes.submitted'              => 'Changes submitted',
			'change.approved'                => 'Change approved',
			'change.rejected'                => 'Change rejected',
			'pending_change.approved'        => 'Change approved',
			'pending_change.rejected'        => 'Change rejected',
		);

		return $labels[ $action ] ?? ucfirst( str_replace( array( '.', '_' ), ' ', $action ) );
	}

	/**
	 * Returns a short plain-English summary of a log entry's details.
	 *
	 * @param string $action  Action slug.
	 * @param array  $details Decoded JSON details.
	 * @return string
	 */
	public function get_details_summary( string $action, array $details ): string {
		switch ( $action ) {
			case 'changes.submitted':
				$count = $details['field_count'] ?? '?';
				return $count . ' ' . ( 1 === $count ? 'field' : 'fields' ) . ' changed';

			case 'change.approved':
			case 'change.rejected':
			case 'pending_change.approved':
			case 'pending_change.rejected':
				if ( isset( $details['field_name'] ) ) {
					return 'Field: ' . $details['field_name'];
				}
				$count = $details['field_count'] ?? '?';
				return $count . ' ' . ( 1 === $count ? 'field' : 'fields' );

			case 'foundation.assigned':
			case 'foundation.unassigned':
				return 'Foundation ID: ' . ( $details['foundation_id'] ?? '?' );

			case 'foundation.unassigned_all':
				$count = $details['deleted_count'] ?? '?';
				return $count . ' assignments removed';

			case 'collaborator.created':
			case 'collaborator.updated':
				return $details['name'] ?? '';

			default:
				if ( empty( $details ) ) {
					return '—';
				}
				$n = count( $details );
				return $n . ' detail' . ( 1 === $n ? '' : 's' );
		}
	}

	/**
	 * Returns the human-readable target name for a log entry.
	 *
	 * Relies on foundation_name and collaborator_target_name columns
	 * added by LEFT JOINs in ECFI_CFW_Audit_Log::get_entries().
	 *
	 * @param object $entry Log entry row.
	 * @return string
	 */
	public function get_target_name( object $entry ): string {
		if ( 'foundation' === $entry->target_type ) {
			return $entry->foundation_name ?: 'ID: ' . $entry->target_id;
		}

		if ( 'collaborator' === $entry->target_type ) {
			return $entry->collaborator_target_name ?: 'ID: ' . $entry->target_id;
		}

		return '—';
	}
}
