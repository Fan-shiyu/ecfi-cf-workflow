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

	const ALLOWED_ORDERBY = array( 'submitted_at', 'foundation_title', 'collaborator_name', 'field_name' );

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
	 * Returns one pending-change row by ID.
	 *
	 * @param int $id Pending change ID.
	 * @return object|null
	 */
	public static function get_by_id( int $id ): ?object {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'pending_changes' );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			)
		);

		return $row ?: null;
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

	/**
	 * Counts pending changes matching an optional status filter.
	 *
	 * @param string $status pending, approved, rejected, or all.
	 * @return int
	 */
	public static function count_all( string $status = 'pending' ): int {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'pending_changes' );

		if ( in_array( $status, array( 'pending', 'approved', 'rejected' ), true ) ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM `{$table}` WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$status
				)
			);
		}

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Returns review rows with collaborator and foundation display data.
	 *
	 * @param array $args Query args: status, orderby, order, per_page, paged.
	 * @return object[]
	 */
	public static function get_for_review( array $args = array() ): array {
		global $wpdb;

		$pending      = ECFI_CFW_Database::get_table_name( 'pending_changes' );
		$collaborator = ECFI_CFW_Database::get_table_name( 'collaborators' );
		$posts        = $wpdb->posts;

		$status   = in_array( $args['status'] ?? 'pending', array( 'pending', 'approved', 'rejected' ), true ) ? $args['status'] : 'pending';
		$order    = strtoupper( $args['order'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';
		$per_page = max( 1, absint( $args['per_page'] ?? 20 ) );
		$paged    = max( 1, absint( $args['paged'] ?? 1 ) );
		$offset   = ( $paged - 1 ) * $per_page;

		$orderby_map = array(
			'submitted_at'      => 'pc.submitted_at',
			'foundation_title'  => 'p.post_title',
			'collaborator_name' => 'c.name',
			'field_name'        => 'pc.field_name',
		);
		$orderby_key = in_array( $args['orderby'] ?? '', self::ALLOWED_ORDERBY, true ) ? $args['orderby'] : 'submitted_at';
		$orderby     = $orderby_map[ $orderby_key ];

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pc.*, c.name AS collaborator_name, c.email AS collaborator_email, p.post_title AS foundation_title
				FROM `{$pending}` pc
				LEFT JOIN `{$collaborator}` c ON c.id = pc.collaborator_id
				LEFT JOIN `{$posts}` p ON p.ID = pc.foundation_id
				WHERE pc.status = %s
				ORDER BY {$orderby} {$order}
				LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status,
				$per_page,
				$offset
			)
		) ?: array();
	}

	/**
	 * Returns all change history for a foundation, grouped by submission.
	 *
	 * Groups are ordered newest-first (DESC submitted_at). Within each group,
	 * rows are ordered by id ASC (insertion order).
	 *
	 * @param int $foundation_id The foundation post ID.
	 * @return array Array of submission groups, each with keys:
	 *               submission_id, submitted_at, collaborator_name,
	 *               reviewed_by_name, reviewed_at, overall_status, changes[].
	 */
	public static function get_history_for_foundation( int $foundation_id ): array {
		global $wpdb;

		$pending      = ECFI_CFW_Database::get_table_name( 'pending_changes' );
		$collaborator = ECFI_CFW_Database::get_table_name( 'collaborators' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pc.*, c.name AS collaborator_name
				FROM `{$pending}` pc
				LEFT JOIN `{$collaborator}` c ON c.id = pc.collaborator_id
				WHERE pc.foundation_id = %d
				ORDER BY pc.submitted_at DESC, pc.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$foundation_id
			)
		) ?: array();

		$groups = array();
		$order  = array();

		foreach ( $rows as $row ) {
			$sid = $row->submission_id;

			if ( ! isset( $groups[ $sid ] ) ) {
				$groups[ $sid ] = array(
					'submission_id'     => $sid,
					'submitted_at'      => $row->submitted_at,
					'collaborator_name' => $row->collaborator_name ?: '',
					'reviewed_by_name'  => '',
					'reviewed_at'       => '',
					'overall_status'    => '',
					'changes'           => array(),
				);
				$order[] = $sid;
			}

			$groups[ $sid ]['changes'][] = $row;

			// Capture review info from the first reviewed row in this group.
			if ( empty( $groups[ $sid ]['reviewed_at'] ) && ! empty( $row->reviewed_at ) ) {
				$groups[ $sid ]['reviewed_at'] = $row->reviewed_at;
				if ( ! empty( $row->reviewed_by ) ) {
					$reviewer = get_userdata( (int) $row->reviewed_by );
					if ( $reviewer ) {
						$groups[ $sid ]['reviewed_by_name'] = $reviewer->display_name;
					}
				}
			}
		}

		// Derive overall_status for each group.
		foreach ( $order as $sid ) {
			$statuses = array_unique( array_column( $groups[ $sid ]['changes'], 'status' ) );

			if ( in_array( 'pending', $statuses, true ) ) {
				$groups[ $sid ]['overall_status'] = 'pending';
			} elseif ( 1 === count( $statuses ) ) {
				$groups[ $sid ]['overall_status'] = $statuses[0];
			} else {
				$groups[ $sid ]['overall_status'] = 'mixed';
			}
		}

		return array_values( array_map( fn( $sid ) => $groups[ $sid ], $order ) );
	}

	/**
	 * Marks a pending-change row as approved or rejected.
	 *
	 * @param int    $id          Pending change ID.
	 * @param string $status      approved or rejected.
	 * @param int    $reviewed_by WordPress user ID.
	 * @param string $review_note Optional review note.
	 * @return bool
	 */
	public static function mark_reviewed( int $id, string $status, int $reviewed_by, string $review_note = '' ): bool {
		global $wpdb;

		if ( ! in_array( $status, array( 'approved', 'rejected' ), true ) ) {
			return false;
		}

		$table = ECFI_CFW_Database::get_table_name( 'pending_changes' );

		$result = $wpdb->update(
			$table,
			array(
				'status'      => $status,
				'reviewed_at' => current_time( 'mysql' ),
				'reviewed_by' => $reviewed_by,
				'review_note' => $review_note,
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);

		return false !== $result;
	}
}
