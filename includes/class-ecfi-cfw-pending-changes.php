<?php
/**
 * Data access layer for the cf_pending_changes table.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static CRUD methods for the wp_cf_pending_changes table.
 */
class ECFI_CFW_Pending_Changes {

	/**
	 * Inserts one pending-change row.
	 *
	 * @param array $data Associative array matching table columns.
	 * @return int|false New row ID on success, false on failure.
	 */
	public static function insert( array $data ): int|false {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'pending_changes' );

		$result = $wpdb->insert(
			$table,
			array(
				'collaborator_id' => (int) $data['collaborator_id'],
				'foundation_id'   => (int) $data['foundation_id'],
				'submission_id'   => (string) $data['submission_id'],
				'field_name'      => (string) $data['field_name'],
				'field_type'      => (string) $data['field_type'],
				'old_value'       => (string) $data['old_value'],
				'new_value'       => (string) $data['new_value'],
				'status'          => 'pending',
				'submitted_at'    => $data['submitted_at'] ?? current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $result ) {
			return false;
		}

		return $wpdb->insert_id;
	}

	/**
	 * Returns all rows belonging to a submission UUID.
	 *
	 * @param string $submission_id UUID generated at submission time.
	 * @return object[]
	 */
	public static function get_by_submission_id( string $submission_id ): array {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'pending_changes' );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE submission_id = %s ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$submission_id
			)
		) ?: array();
	}

	/**
	 * Returns the number of pending (unreviewed) changes for a foundation.
	 *
	 * @param int $foundation_id Post ID of the community-foundation.
	 * @return int
	 */
	public static function count_pending_for_foundation( int $foundation_id ): int {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'pending_changes' );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE foundation_id = %d AND status = 'pending'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$foundation_id
			)
		);
	}

	/**
	 * Returns all pending rows across all foundations (used by the admin review dashboard).
	 *
	 * @return object[]
	 */
	public static function get_all_pending(): array {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'pending_changes' );

		return $wpdb->get_results(
			"SELECT * FROM `{$table}` WHERE status = 'pending' ORDER BY submitted_at DESC" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		) ?: array();
	}
}
