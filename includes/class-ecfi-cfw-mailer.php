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
		$collaborator      = ECFI_CFW_Collaborator::get_by_id( $collaborator_id );
		$collaborator_name = $collaborator ? $collaborator->name : 'A collaborator';
		$foundation_title  = get_the_title( $foundation_id ) ?: 'Unknown foundation';

		$subject = $is_new_foundation
			? "New foundation proposed for review \xe2\x80\x94 {$foundation_title}"
			: "New data submission for review \xe2\x80\x94 {$foundation_title}";

		$date       = date_i18n( 'j F Y \a\t H:i', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$review_url = admin_url( 'admin.php?page=ecfi-cfw' );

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

	/**
	 * Sends ONE consolidated notification for a "Submit all changes" batch,
	 * covering every foundation in that batch that had a real save. Used
	 * instead of send_submission_notification() for the bulk button only —
	 * the existing single-row submit paths are untouched and keep sending
	 * their own per-foundation email exactly as before.
	 *
	 * @param int   $collaborator_id Collaborator who ran the batch.
	 * @param array $foundation_lines {title: string, field_count: int}[], one per foundation with a real save.
	 * @return bool True if wp_mail() succeeded.
	 */
	public static function send_bulk_submission_notification( int $collaborator_id, array $foundation_lines ): bool {
		$collaborator      = ECFI_CFW_Collaborator::get_by_id( $collaborator_id );
		$collaborator_name = $collaborator ? $collaborator->name : 'A collaborator';
		$foundation_count  = count( $foundation_lines );

		$subject = sprintf(
			/* translators: %d: number of foundations */
			"New data submissions for review \xe2\x80\x94 %d foundations",
			$foundation_count
		);

		$date       = date_i18n( 'j F Y \a\t H:i', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$review_url = admin_url( 'admin.php?page=ecfi-cfw' );

		$lines = array();
		foreach ( $foundation_lines as $line ) {
			$lines[] = sprintf( '- %s: %d change(s)', $line['title'], $line['field_count'] );
		}

		$body = "Hello,\n\n"
			. "{$collaborator_name} submitted changes to {$foundation_count} foundations for your review:\n"
			. implode( "\n", $lines ) . "\n\n"
			. "Submitted: {$date}\n\n"
			. "Please log in to review and approve or reject the changes:\n"
			. "{$review_url}\n\n"
			. "\xe2\x80\x94\n"
			. 'This is an automated notification from the ECFI Community Foundations data workflow.';

		$to      = 'info@communityfoundations.eu';
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		$result  = wp_mail( $to, $subject, $body, $headers );

		// Audit log — use $wpdb->insert() directly; ECFI_CFW_Audit_Log::log() always
		// sets actor_type='admin' from wp_get_current_user(), which is wrong here.
		global $wpdb;

		$details = array(
			'collaborator_id'   => $collaborator_id,
			'recipient'         => $to,
			'batch'             => true,
			'foundation_count'  => $foundation_count,
		);

		if ( ! $result ) {
			$details['reason'] = 'wp_mail() returned false';
		}

		$wpdb->insert(
			ECFI_CFW_Database::get_table_name( 'audit_log' ),
			array(
				'action'      => $result ? 'email.sent' : 'email.failed',
				'actor_type'  => 'system',
				'actor_id'    => 0,
				'actor_name'  => 'system',
				'target_type' => 'collaborator',
				'target_id'   => $collaborator_id,
				'details'     => wp_json_encode( $details ),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		return $result;
	}

	/**
	 * Sender header shared by every collaborator-facing email in this class.
	 * Deliberately NOT the noreply@ address used for Kamil's internal
	 * notifications above — collaborators may want to reply with questions.
	 *
	 * @return string[]
	 */
	private static function collaborator_headers(): array {
		return array(
			'Content-Type: text/plain; charset=UTF-8',
			'From: ECFI Community Foundations <info@communityfoundations.eu>',
		);
	}

	/**
	 * Builds "- Label: Old → New" lines for every field in a submission.
	 *
	 * Rows in wp_cf_pending_changes can never have old_value === new_value
	 * (both insert() call sites already skip unchanged fields before writing),
	 * so that equality can't be used to hide the organisation-type phantom-
	 * change bug on the Full Form path (it has no HTML input for that field,
	 * so it always submits '' — for any foundation whose real org-type is
	 * non-empty this inserts a genuine-looking, but bogus, row). $exclude_fields
	 * is the actual mechanism for that: the Full Form call site passes
	 * ['organisation-type'] explicitly; Table View (a real, user-driven field
	 * there) does not.
	 *
	 * @param string   $submission_id  UUID for one submission batch.
	 * @param string[] $exclude_fields Field names to omit entirely.
	 * @return string Empty string if nothing to show.
	 */
	private static function format_submission_diffs( string $submission_id, array $exclude_fields = array() ): string {
		$rows  = ECFI_CFW_Pending_Changes::get_by_submission_id( $submission_id );
		$lines = array();

		foreach ( $rows as $row ) {
			if ( in_array( $row->field_name, $exclude_fields, true ) ) {
				continue;
			}

			$label = ECFI_CFW_Pending_Changes::get_field_label( $row->field_name );

			if ( 'taxonomy' === $row->field_type ) {
				$old = ECFI_CFW_Pending_Changes::get_term_display_name( $row->old_value, $row->field_name );
				$new = ECFI_CFW_Pending_Changes::get_term_display_name( $row->new_value, $row->field_name );
			} else {
				$old = $row->old_value;
				$new = $row->new_value;
			}

			$old = '' === $old ? '(empty)' : $old;
			$new = '' === $new ? '(empty)' : $new;

			$lines[] = "- {$label}: {$old} \xe2\x86\x92 {$new}"; // →
		}

		return implode( "\n", $lines );
	}

	/**
	 * Builds the "summary of changes" section of a collaborator confirmation,
	 * including the fallback for when there's nothing left to show (every
	 * field rejected, or — on Full Form — the only "change" was the excluded
	 * organisation-type phantom row).
	 *
	 * @param string   $submission_id  UUID for one submission batch.
	 * @param string[] $exclude_fields Field names to omit entirely.
	 * @return string Always ends with a blank line.
	 */
	private static function build_diff_section( string $submission_id, array $exclude_fields = array() ): string {
		$diffs = self::format_submission_diffs( $submission_id, $exclude_fields );

		if ( '' === $diffs ) {
			return "No changes were detected in this submission.\n\n";
		}

		return "Summary of submitted changes:\n{$diffs}\n\n";
	}

	/**
	 * Builds one "Note: ... Please review and resubmit that field." line per
	 * rejected field, from full {field,label,reason,message} entries (used by
	 * the single-row path, where $rejected is built and trusted server-side
	 * within the same request).
	 *
	 * @param array $rejected {field,label,reason,message}[]
	 * @return string Empty string if nothing rejected.
	 */
	private static function build_rejection_notes( array $rejected ): string {
		if ( empty( $rejected ) ) {
			return '';
		}

		$lines = array();
		foreach ( $rejected as $item ) {
			$lines[] = 'Note: ' . $item['message'] . ' Please review and resubmit that field.';
		}

		return implode( "\n", $lines ) . "\n\n";
	}

	/**
	 * Builds the same rejection notes from bare field-name strings — used by
	 * the bulk path, where the client can only be trusted to say WHICH fields
	 * were rejected (never persisted, so there's no DB row to check free-text
	 * against); the label + message are rebuilt server-side here.
	 *
	 * @param string[] $rejected_fields Field name strings.
	 * @return string Empty string if nothing rejected.
	 */
	private static function build_rejection_notes_from_field_names( array $rejected_fields ): string {
		if ( empty( $rejected_fields ) ) {
			return '';
		}

		$lines = array();
		foreach ( $rejected_fields as $field_name ) {
			$label   = ECFI_CFW_Pending_Changes::get_field_label( $field_name );
			$lines[] = "Note: {$label} was not saved \xe2\x80\x94 invalid value. Please review and resubmit that field.";
		}

		return implode( "\n", $lines ) . "\n\n";
	}

	/**
	 * Sends a confirmation to the collaborator after a single-foundation
	 * submission (Table View single-row, or the classic Full Form).
	 *
	 * @param int      $collaborator_id Collaborator who submitted.
	 * @param int      $foundation_id   Foundation post ID.
	 * @param string   $submission_id   UUID for this submission batch.
	 * @param array    $rejected        {field,label,reason,message}[] — empty for a clean success, or for Full Form (no such granularity there).
	 * @param string[] $exclude_fields  Field names to omit from the diff (Full Form passes ['organisation-type']).
	 * @return bool True if wp_mail() succeeded.
	 */
	public static function send_collaborator_confirmation(
		int    $collaborator_id,
		int    $foundation_id,
		string $submission_id,
		array  $rejected = array(),
		array  $exclude_fields = array()
	): bool {
		$collaborator = ECFI_CFW_Collaborator::get_by_id( $collaborator_id );
		if ( ! $collaborator || empty( $collaborator->email ) ) {
			return false;
		}

		$collaborator_name = $collaborator->name ?: 'Collaborator';
		$foundation_title   = get_the_title( $foundation_id ) ?: 'Unknown foundation';

		$subject = "Your data submission has been received \xe2\x80\x94 {$foundation_title}";

		$body = "Dear {$collaborator_name},\n\n"
			. "Thank you for submitting your updates. We have received your\n"
			. "changes to {$foundation_title} and they are now under review.\n\n"
			. self::build_diff_section( $submission_id, $exclude_fields )
			. self::build_rejection_notes( $rejected )
			. "You will not receive a separate notification once the changes\n"
			. "have been reviewed. If you have any questions, please contact\n"
			. "Kamil at kamil@communityfoundations.eu.\n\n"
			. "Best wishes,\nThe ECFI Team";

		$result = wp_mail( $collaborator->email, $subject, $body, self::collaborator_headers() );

		self::log_collaborator_email( $result, $collaborator_id, $foundation_id, array( 'submission_id' => $submission_id ) );

		return $result;
	}

	/**
	 * Sends ONE consolidated confirmation to the collaborator after a
	 * "Submit all changes" batch, covering every foundation that had a real
	 * save (success or partial) — foundations that were no_changes/error are
	 * never passed in here at all.
	 *
	 * @param int   $collaborator_id    Collaborator who ran the batch.
	 * @param array $foundation_sections {foundation_id: int, submission_id: string, rejected_fields: string[]}[]
	 * @return bool True if wp_mail() succeeded.
	 */
	public static function send_bulk_collaborator_confirmation( int $collaborator_id, array $foundation_sections ): bool {
		$collaborator = ECFI_CFW_Collaborator::get_by_id( $collaborator_id );
		if ( ! $collaborator || empty( $collaborator->email ) ) {
			return false;
		}

		$collaborator_name    = $collaborator->name ?: 'Collaborator';
		$foundation_count     = count( $foundation_sections );

		$subject = sprintf(
			/* translators: %d: number of foundations */
			"Your data submissions have been received \xe2\x80\x94 %d foundations",
			$foundation_count
		);

		$sections = array();
		foreach ( $foundation_sections as $section ) {
			$title      = get_the_title( $section['foundation_id'] ) ?: 'Unknown foundation';
			$sections[] = "{$title}:\n"
				. self::build_diff_section( $section['submission_id'] )
				. self::build_rejection_notes_from_field_names( $section['rejected_fields'] ?? array() );
		}

		$body = "Dear {$collaborator_name},\n\n"
			. "Thank you for submitting your updates. We have received your\n"
			. "changes to {$foundation_count} foundations and they are now under review.\n\n"
			. implode( "\n", $sections )
			. "You will not receive a separate notification once the changes\n"
			. "have been reviewed. If you have any questions, please contact\n"
			. "Kamil at kamil@communityfoundations.eu.\n\n"
			. "Best wishes,\nThe ECFI Team";

		$result = wp_mail( $collaborator->email, $subject, $body, self::collaborator_headers() );

		self::log_collaborator_email(
			$result,
			$collaborator_id,
			$collaborator_id,
			array(
				'batch'            => true,
				'foundation_count' => $foundation_count,
			),
			'collaborator'
		);

		return $result;
	}

	/**
	 * Sends a distinct, simpler "thank you for your proposal" confirmation
	 * for a new-foundation proposal — no diff content (there's no "old value"
	 * for a brand-new foundation).
	 *
	 * @param int $collaborator_id Collaborator who proposed the foundation.
	 * @param int $foundation_id   The new (draft) foundation post ID.
	 * @return bool True if wp_mail() succeeded.
	 */
	public static function send_new_foundation_confirmation( int $collaborator_id, int $foundation_id ): bool {
		$collaborator = ECFI_CFW_Collaborator::get_by_id( $collaborator_id );
		if ( ! $collaborator || empty( $collaborator->email ) ) {
			return false;
		}

		$collaborator_name = $collaborator->name ?: 'Collaborator';
		$foundation_title  = get_the_title( $foundation_id ) ?: 'Unknown foundation';

		$subject = "Your foundation proposal has been received \xe2\x80\x94 {$foundation_title}";

		$body = "Dear {$collaborator_name},\n\n"
			. "Thank you for proposing {$foundation_title} for inclusion in ECFI's database.\n"
			. "We have received your proposal and it is now under review.\n\n"
			. "You will not receive a separate notification once the proposal has been\n"
			. "reviewed. If you have any questions, please contact Kamil at\n"
			. "kamil@communityfoundations.eu.\n\n"
			. "Best wishes,\nThe ECFI Team";

		$result = wp_mail( $collaborator->email, $subject, $body, self::collaborator_headers() );

		self::log_collaborator_email( $result, $collaborator_id, $foundation_id, array() );

		return $result;
	}

	/**
	 * Shared audit-log writer for the 3 collaborator-confirmation methods
	 * above. Mirrors Kamil's existing target_type split: single-foundation
	 * events log against the foundation; the bulk method logs against the
	 * collaborator (pass $target_type = 'collaborator' for that one).
	 *
	 * @param bool   $result      wp_mail() return value.
	 * @param int    $collaborator_id
	 * @param int    $target_id   Foundation ID, or collaborator ID for the bulk method.
	 * @param array  $extra_details Merged into the JSON details blob.
	 * @param string $target_type 'foundation' (default) or 'collaborator'.
	 * @return void
	 */
	private static function log_collaborator_email(
		bool   $result,
		int    $collaborator_id,
		int    $target_id,
		array  $extra_details,
		string $target_type = 'foundation'
	): void {
		global $wpdb;

		$details = array_merge(
			array( 'collaborator_id' => $collaborator_id ),
			$extra_details
		);

		if ( ! $result ) {
			$details['reason'] = 'wp_mail() returned false';
		}

		$wpdb->insert(
			ECFI_CFW_Database::get_table_name( 'audit_log' ),
			array(
				'action'      => $result ? 'collaborator_confirmation.sent' : 'collaborator_confirmation.failed',
				'actor_type'  => 'system',
				'actor_id'    => 0,
				'actor_name'  => 'system',
				'target_type' => $target_type,
				'target_id'   => $target_id,
				'details'     => wp_json_encode( $details ),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);
	}
}
