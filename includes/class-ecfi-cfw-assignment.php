<?php
/**
 * Data access layer for the cf_collaborator_foundations table.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static CRUD and query methods for foundation assignments.
 */
class ECFI_CFW_Assignment {

	// -------------------------------------------------------------------------
	// Taxonomy helper
	// -------------------------------------------------------------------------

	/**
	 * Returns the registered slug for the country taxonomy.
	 *
	 * Detects whichever slug is actually registered so the code works regardless
	 * of how the taxonomy was originally set up in this install.
	 *
	 * @return string
	 */
	public static function country_taxonomy(): string {
		return taxonomy_exists( 'countries' ) ? 'countries' : 'europe-countries';
	}

	// -------------------------------------------------------------------------
	// Read methods
	// -------------------------------------------------------------------------

	/**
	 * Returns all assignments for a collaborator, enriched with foundation data.
	 *
	 * @param int $collaborator_id
	 * @return array<array{id:int,foundation_id:int,foundation_title:string,country:string,city:string,assigned_at:string}>
	 */
	public static function get_for_collaborator( int $collaborator_id ): array {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'collaborator_foundations' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, foundation_id, assigned_at FROM `{$table}` WHERE collaborator_id = %d ORDER BY assigned_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$collaborator_id
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$result = array();
		foreach ( $rows as $row ) {
			$enriched                = self::enrich_foundation( (int) $row->foundation_id );
			$enriched['id']          = (int) $row->id;
			$enriched['assigned_at'] = $row->assigned_at;
			$result[]                = $enriched;
		}

		// Bulk-fetch organisation-type for all foundations in one query.
		$foundation_ids = array_column( $result, 'foundation_id' );
		$priority_map   = array();
		if ( ! empty( $foundation_ids ) && taxonomy_exists( 'organisation-type' ) ) {
			$terms = wp_get_object_terms(
				$foundation_ids,
				'organisation-type',
				array( 'fields' => 'all_with_object_id' )
			);
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$priority_map[ (int) $term->object_id ] = $term->slug;
				}
			}
		}

		// Attach org_type slug to each row for use by the table view.
		foreach ( $result as &$foundation ) {
			$foundation['org_type'] = $priority_map[ $foundation['foundation_id'] ] ?? '';
		}
		unset( $foundation );

		// Sort by priority tier, then alphabetically within each tier.
		$weights = array(
			'cfso'              => 1,
			'national-champion' => 1,
			'regular-cf'        => 2,
			'initiator-group'   => 3,
			'other'             => 3,
		);

		usort(
			$result,
			static function ( array $a, array $b ) use ( $weights ): int {
				$pa = $weights[ $a['org_type'] ] ?? 3;
				$pb = $weights[ $b['org_type'] ] ?? 3;
				if ( $pa !== $pb ) {
					return $pa - $pb;
				}
				return strcasecmp( $a['title'], $b['title'] );
			}
		);

		return $result;
	}

	/**
	 * Returns only the foundation post IDs assigned to a collaborator.
	 *
	 * @param int $collaborator_id
	 * @return int[]
	 */
	public static function get_foundation_ids_for_collaborator( int $collaborator_id ): array {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'collaborator_foundations' );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT foundation_id FROM `{$table}` WHERE collaborator_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$collaborator_id
			)
		);

		return array_map( 'intval', $ids ?: array() );
	}

	/**
	 * Returns the number of foundations assigned to a collaborator.
	 *
	 * @param int $collaborator_id
	 * @return int
	 */
	public static function count_for_collaborator( int $collaborator_id ): int {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'collaborator_foundations' );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE collaborator_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$collaborator_id
			)
		);
	}

	// -------------------------------------------------------------------------
	// Write methods
	// -------------------------------------------------------------------------

	/**
	 * Assigns a single foundation to a collaborator.
	 *
	 * Returns false if already assigned (UNIQUE KEY constraint) or on DB error.
	 *
	 * @param int $collaborator_id
	 * @param int $foundation_id
	 * @param int $assigned_by WP user ID.
	 * @return bool
	 */
	public static function assign( int $collaborator_id, int $foundation_id, int $assigned_by ): bool {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'collaborator_foundations' );

		$result = $wpdb->insert(
			$table,
			array(
				'collaborator_id' => $collaborator_id,
				'foundation_id'   => $foundation_id,
				'assigned_by'     => $assigned_by,
			),
			array( '%d', '%d', '%d' )
		);

		if ( $result === false ) {
			return false;
		}

		ECFI_CFW_Audit_Log::log(
			'foundation.assigned',
			array( 'foundation_id' => $foundation_id ),
			$collaborator_id,
			'collaborator'
		);

		return true;
	}

	/**
	 * Assigns multiple foundations to a collaborator in one call.
	 *
	 * @param int   $collaborator_id
	 * @param int[] $foundation_ids
	 * @param int   $assigned_by
	 * @return array{added:int,skipped:int}
	 */
	public static function assign_many( int $collaborator_id, array $foundation_ids, int $assigned_by ): array {
		$added   = 0;
		$skipped = 0;

		foreach ( $foundation_ids as $foundation_id ) {
			if ( self::assign( $collaborator_id, (int) $foundation_id, $assigned_by ) ) {
				++$added;
			} else {
				++$skipped;
			}
		}

		return array( 'added' => $added, 'skipped' => $skipped );
	}

	/**
	 * Removes a single foundation assignment.
	 *
	 * @param int $collaborator_id
	 * @param int $foundation_id
	 * @return bool True if a row was actually deleted.
	 */
	public static function unassign( int $collaborator_id, int $foundation_id ): bool {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'collaborator_foundations' );

		$result = $wpdb->delete(
			$table,
			array(
				'collaborator_id' => $collaborator_id,
				'foundation_id'   => $foundation_id,
			),
			array( '%d', '%d' )
		);

		if ( $result === false || $result === 0 ) {
			return false;
		}

		ECFI_CFW_Audit_Log::log(
			'foundation.unassigned',
			array( 'foundation_id' => $foundation_id ),
			$collaborator_id,
			'collaborator'
		);

		return true;
	}

	/**
	 * Removes all foundation assignments for a collaborator.
	 *
	 * @param int $collaborator_id
	 * @return int Number of rows deleted.
	 */
	public static function unassign_all( int $collaborator_id ): int {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'collaborator_foundations' );

		$result = $wpdb->delete(
			$table,
			array( 'collaborator_id' => $collaborator_id ),
			array( '%d' )
		);

		$count = ( $result !== false ) ? (int) $result : 0;

		ECFI_CFW_Audit_Log::log(
			'foundation.unassigned_all',
			array( 'deleted_count' => $count ),
			$collaborator_id,
			'collaborator'
		);

		return $count;
	}

	// -------------------------------------------------------------------------
	// WP_Query / post helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns IDs of all published community-foundation posts tagged with a given country.
	 *
	 * @param string $country_slug Term slug from the country taxonomy.
	 * @return int[]
	 */
	public static function get_foundations_by_country( string $country_slug ): array {
		$query = new WP_Query(
			array(
				'post_type'      => 'community-foundation',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array(
					array(
						'taxonomy' => self::country_taxonomy(),
						'field'    => 'slug',
						'terms'    => $country_slug,
					),
				),
			)
		);

		return array_map( 'intval', $query->posts ?: array() );
	}

	/**
	 * Searches community-foundation posts by title.
	 *
	 * Uses a direct LIKE query against wp_posts to avoid CPT search visibility issues.
	 *
	 * @param string $query      Partial title to match.
	 * @param int[]  $exclude_ids Foundation IDs to exclude from results.
	 * @param int    $limit      Max results to return.
	 * @return array<array{id:int,title:string,country:string,city:string}>
	 */
	public static function search_foundations( string $query, array $exclude_ids = array(), int $limit = 20 ): array {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $query ) . '%';
		$args = array( 'community-foundation', 'publish', $like );

		$not_in_sql = '';
		if ( ! empty( $exclude_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $exclude_ids ), '%d' ) );
			$not_in_sql   = "AND ID NOT IN ({$placeholders})";
			foreach ( $exclude_ids as $id ) {
				$args[] = (int) $id;
			}
		}

		$args[] = $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title FROM `{$wpdb->posts}`
				 WHERE post_type = %s
				   AND post_status = %s
				   AND post_title LIKE %s
				   {$not_in_sql}
				 ORDER BY post_title ASC
				 LIMIT %d",
				...$args
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$result = array();
		foreach ( $rows as $row ) {
			$enriched         = self::enrich_foundation( (int) $row->ID );
			$enriched['title'] = get_the_title( (int) $row->ID ); // use filtered title
			$result[]         = $enriched;
		}

		return $result;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Fetches display data for a single community-foundation post.
	 *
	 * @param int $post_id
	 * @return array{id:int,foundation_id:int,title:string,country:string,city:string}
	 */
	private static function enrich_foundation( int $post_id ): array {
		$terms   = get_the_terms( $post_id, self::country_taxonomy() );
		$country = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';

		// City from post meta. ACF stores field values as post meta using the field name.
		// TODO: confirm the exact ACF field key used for city in this dataset.
		$city = (string) get_post_meta( $post_id, 'city', true );
		if ( '' === $city && function_exists( 'get_field' ) ) {
			$city = (string) get_field( 'city', $post_id );
		}

		return array(
			'id'            => $post_id,
			'foundation_id' => $post_id,
			'title'         => get_the_title( $post_id ),
			'country'       => $country,
			'city'          => $city,
		);
	}
}
