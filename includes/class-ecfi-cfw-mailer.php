<?php
/**
 * Email notification helper for submission events.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends notification emails and records the outcome in the audit log.
 */
class ECFI_CFW_Mailer {

	/**
	 * Sends a submission notification to the ECFI review inbox.
	 *
	 * @param int    $collaborator_id Collaborator who submitted.
	 * @param int    $foundation_id   Foundation post ID (draft or published).
	 * @param string $submission_id   UUID for this submission batch.
	 * @param int    $field_count     Number of fields submitted.
	 * @param bool   $is_new_foundation True when proposing a brand-new foundation.
	 * @return bool True if wp_mail() succeeded.
	 */
	public static function send_submission_notification(
		int    $collaborator_id,
		int    $foundation_id,
		string $submission_id,
		int    $field_count,
		bool   $is_new_foundation = false
	): bool {
		error_log( 'ECFI Mailer: called with collaborator_id=' . $collaborator_id . ' foundation_id=' . $foundation_id . ' field_count=' . $field_count );

		$collaborator      = ECFI_CFW_Collaborator::get_by_id( $collaborator_id );
		$collaborator_name = $collaborator ? $collaborator->name : 'A collaborator';
		$foundation_title  = get_the_title( $foundation_id ) ?: 'Unknown foundation';

		$subject = $is_new_foundation
			? "New foundation proposed for review \xe2\x80\x94 {$foundation_title}"
			: "New data submission for review \xe2\x80\x94 {$foundation_title}";

		$date       = date_i18n( 'j F Y \a\t H:i', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$review_url = admin_url( 'admin.php?page=ecfi-cfw-review' );

		if ( $is_new_foundation ) {
			$body = "Hello,\n\n"
				. "{$collaborator_name} has proposed a new foundation for inclusion in the database: {$foundation_title}.\n\n"
				. "Submitted: {$date}\n\n"
				. "Please log in to review and approve or reject the proposal:\n"
				. "{$review_url}\n\n"
				. "\xe2\x80\x94\n"
				. 'This is an automated notification from the ECFI Community Foundations data workflow.';
		} else {
			$body = "Hello,\n\n"
				. "{$collaborator_name} has submitted {$field_count} change(s) to {$foundation_title} for your review.\n\n"
				. "Submitted: {$date}\n\n"
				. "Please log in to review and approve or reject the changes:\n"
				. "{$review_url}\n\n"
				. "\xe2\x80\x94\n"
				. 'This is an automated notification from the ECFI Community Foundations data workflow.';
		}

		$to      = 'info@communityfoundations.eu';
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		error_log( 'ECFI Mailer: calling wp_mail to=' . $to . ' subject=' . $subject );
		$result  = wp_mail( $to, $subject, $body, $headers );

		// Audit log — use $wpdb->insert() directly; ECFI_CFW_Audit_Log::log() always
		// sets actor_type='admin' from wp_get_current_user(), which is wrong here.
		global $wpdb;

		if ( $result ) {
			$action  = 'email.sent';
			$details = array(
				'submission_id'     => $submission_id,
				'collaborator_id'   => $collaborator_id,
				'recipient'         => $to,
				'is_new_foundation' => $is_new_foundation,
			);
		} else {
			$action  = 'email.failed';
			$details = array(
				'submission_id'     => $submission_id,
				'collaborator_id'   => $collaborator_id,
				'reason'            => 'wp_mail() returned false',
				'is_new_foundation' => $is_new_foundation,
			);
		}

		$wpdb->insert(
			ECFI_CFW_Database::get_table_name( 'audit_log' ),
			array(
				'action'      => $action,
				'actor_type'  => 'system',
				'actor_id'    => 0,
				'actor_name'  => 'system',
				'target_type' => 'foundation',
				'target_id'   => $foundation_id,
				'details'     => wp_json_encode( $details ),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		return $result;
	}
}
