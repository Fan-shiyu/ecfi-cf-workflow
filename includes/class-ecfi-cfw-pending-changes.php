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
	 * Converts a taxonomy slug to its human-readable term name.
	 * Falls back to the raw slug if no term is found, or empty string if slug is empty.
	 *
	 * @param string $slug     Term slug stored in the DB.
	 * @param string $taxonomy Taxonomy name (same as field_name for taxonomy rows).
	 * @return string
	 */
	public static function get_term_display_name( string $slug, string $taxonomy ): string {
		if ( '' === $slug ) {
			return '';
		}
		$term = get_term_by( 'slug', $slug, $taxonomy );
		return ( $term && ! is_wp_error( $term ) ) ? $term->name : $slug;
	}

	/**
	 * Converts a field key to a human-readable label.
	 *
	 * @param string $field_name ACF key, taxonomy slug, or post field name.
	 * @return string
	 */
	public static function get_field_label( string $field_name ): string {
		$labels = array(
			'cf_official_name'    => 'Official Name',
			'cf_name_in_english'  => 'Name in English',
			'cf_street_address'   => 'Street Address',
			'cf_address_extra'    => 'Address (Extra)',
			'cf_postal_code'      => 'Postal Code',
			'cf_city'             => 'City',
			'cf_website'          => 'Website',
			'cf_facebook'         => 'Facebook',
			'cf_linkedin'         => 'LinkedIn',
			'cf_x'                => 'X (Twitter)',
			'cf_youtube'          => 'YouTube',
			'cf_instagram'        => 'Instagram',
			'vk'                  => 'VK',
			'contact_email'       => 'Contact Email',
			'year_of_foundation'  => 'Year of Foundation',
			'organisation-status' => 'Organisation Status',
			'organisation-type'   => 'Organisation Type',
			'post_title'          => 'Official Name',
			'countries'           => 'Country',
			'europe-countries'    => 'Country',
		);

		if ( isset( $labels[ $field_name ] ) ) {
			return $labels[ $field_name ];
		}

		// Not a fixed field — check whether it's a custom field, so the
		// real admin-configured label is shown instead of a guess derived
		// from the raw field_key (e.g. a collision-suffixed key like
		// 'board_size_2' would otherwise show as "Board Size 2").
		$custom_field = ECFI_CFW_Custom_Field::get_by_key( $field_name );
		if ( $custom_field ) {
			return $custom_field->label;
		}

		return ucwords( str_replace( array( '-', '_' ), ' ', $field_name ) );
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
