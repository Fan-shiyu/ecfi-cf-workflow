<?php
/**
 * Data access layer for the cf_audit_log table.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes structured audit log entries to wp_cf_audit_log.
 */
class ECFI_CFW_Audit_Log {

	/**
	 * Inserts an audit log entry.
	 *
	 * @param string $action      Action identifier, e.g. 'collaborator.created'.
	 * @param array  $details     Arbitrary key/value context, JSON-encoded in storage.
	 * @param int    $target_id   Primary key of the affected row.
	 * @param string $target_type Table/entity type, default 'collaborator'.
	 * @return bool True on success.
	 */
	public static function log(
		string $action,
		array $details,
		int $target_id,
		string $target_type = 'collaborator'
	): bool {
		global $wpdb;

		$user  = wp_get_current_user();
		$table = ECFI_CFW_Database::get_table_name( 'audit_log' );

		$result = $wpdb->insert(
			$table,
			array(
				'action'      => $action,
				'actor_type'  => 'admin',
				'actor_id'    => $user->ID ?: null,
				'actor_name'  => $user->display_name ?: null,
				'target_type' => $target_type,
				'target_id'   => $target_id,
				'details'     => wp_json_encode( $details ),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		return $result !== false;
	}

	/**
	 * Returns paginated audit log entries with optional filters.
	 *
	 * @param int    $per_page            Entries per page.
	 * @param int    $page                Current page (1-based).
	 * @param string $action_filter       Exact action slug, or empty for all.
	 * @param string $search              Free-text search across actor_name and details.
	 * @param int    $collaborator_filter -1 = admin only, 0 = all, N = collaborator actor_id.
	 * @return array
	 */
	public static function get_entries(
		int $per_page = 50,
		int $page = 1,
		string $action_filter = '',
		string $search = '',
		int $collaborator_filter = 0
	): array {
		global $wpdb;

		$audit_log_table     = ECFI_CFW_Database::get_table_name( 'audit_log' );
		$collaborators_table = ECFI_CFW_Database::get_table_name( 'collaborators' );

		[ $where, $params ] = self::build_where( $action_filter, $search, $collaborator_filter );

		$params[] = $per_page;
		$params[] = ( $page - 1 ) * $per_page;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare(
			"SELECT al.*,
			        p.post_title AS foundation_name,
			        c.name       AS collaborator_target_name
			 FROM   {$audit_log_table} al
			 LEFT JOIN {$wpdb->posts} p
			        ON al.target_type = 'foundation' AND p.ID = al.target_id
			 LEFT JOIN {$collaborators_table} c
			        ON al.target_type = 'collaborator' AND c.id = al.target_id
			 WHERE  {$where}
			 ORDER  BY al.occurred_at DESC
			 LIMIT  %d OFFSET %d",
			...$params
		);
		// phpcs:enable

		return $wpdb->get_results( $sql ) ?: array();
	}

	/**
	 * Counts total log entries matching the given filters.
	 *
	 * @param string $action_filter       Exact action slug, or empty for all.
	 * @param string $search              Free-text search across actor_name and details.
	 * @param int    $collaborator_filter -1 = admin only, 0 = all, N = collaborator actor_id.
	 * @return int
	 */
	public static function count_entries(
		string $action_filter = '',
		string $search = '',
		int $collaborator_filter = 0
	): int {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'audit_log' );

		[ $where, $params ] = self::build_where( $action_filter, $search, $collaborator_filter );

		if ( empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} al WHERE {$where}" );
		} else {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$table} al WHERE {$where}", ...$params )
			);
			// phpcs:enable
		}

		return (int) $result;
	}

	/**
	 * Returns distinct action slugs present in the log.
	 *
	 * @return string[]
	 */
	public static function get_distinct_actions(): array {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'audit_log' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col( "SELECT DISTINCT action FROM {$table} ORDER BY action ASC" ) ?: array();
	}

	/**
	 * Returns distinct collaborator actors present in the log.
	 *
	 * @return object[]
	 */
	public static function get_distinct_collaborators(): array {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'audit_log' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			"SELECT DISTINCT actor_id, actor_name FROM {$table} WHERE actor_type = 'collaborator' ORDER BY actor_name ASC"
		) ?: array();
	}

	/**
	 * Builds the WHERE clause and parameter list for log queries.
	 *
	 * @param string $action_filter       Action slug filter.
	 * @param string $search              Free-text search term.
	 * @param int    $collaborator_filter Actor filter value.
	 * @return array{0: string, 1: array<int|string>}
	 */
	private static function build_where( string $action_filter, string $search, int $collaborator_filter ): array {
		global $wpdb;

		$where_clauses = array( '1=1' );
		$params        = array();

		if ( $action_filter ) {
			$where_clauses[] = 'al.action = %s';
			$params[]        = $action_filter;
		}

		if ( -1 === $collaborator_filter ) {
			$where_clauses[] = "al.actor_type = 'admin'";
		} elseif ( $collaborator_filter > 0 ) {
			$where_clauses[] = "al.actor_type = 'collaborator' AND al.actor_id = %d";
			$params[]        = $collaborator_filter;
		}

		if ( $search ) {
			$like            = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$where_clauses[] = "(al.actor_name LIKE %s OR al.details LIKE %s OR al.target_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE %s AND post_type = 'community-foundation'))";
			$params[]        = $like;
			$params[]        = $like;
			$params[]        = $like;
		}

		return array( implode( ' AND ', $where_clauses ), $params );
	}
}
