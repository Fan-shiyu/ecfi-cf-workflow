<?php
/**
 * Data access layer for the cf_custom_field_values table.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static CRUD methods for the wp_cf_custom_field_values table.
 */
class ECFI_CFW_Custom_Field_Value {

	/**
	 * Counts how many foundations currently hold a given value for a field.
	 * Used to block removing/renaming a dropdown option that's still in use.
	 *
	 * @param string $field_key Field key.
	 * @param string $value     Option value to check.
	 * @return int
	 */
	public static function count_by_field_and_value( string $field_key, string $value ): int {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_field_values' );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE field_key = %s AND value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$field_key,
				$value
			)
		);
	}

	/**
	 * Returns one foundation's current value for one custom field, or ''
	 * if no row exists yet.
	 *
	 * @param int    $foundation_id Post ID.
	 * @param string $field_key     Custom field key.
	 * @return string
	 */
	public static function get_value( int $foundation_id, string $field_key ): string {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_field_values' );

		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT value FROM `{$table}` WHERE foundation_id = %d AND field_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$foundation_id,
				$field_key
			)
		);

		return null === $value ? '' : (string) $value;
	}

	/**
	 * Returns current custom-field values for a batch of foundations in one
	 * query, keyed by foundation_id then field_key — mirrors the batching
	 * pattern already used for ACF/taxonomy data in get_batch_data().
	 *
	 * @param int[] $foundation_ids Post IDs.
	 * @return array<int, array<string, string>>
	 */
	public static function get_batch_values( array $foundation_ids ): array {
		global $wpdb;

		if ( empty( $foundation_ids ) ) {
			return array();
		}

		$table        = ECFI_CFW_Database::get_table_name( 'custom_field_values' );
		$placeholders = implode( ',', array_fill( 0, count( $foundation_ids ), '%d' ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT foundation_id, field_key, value FROM `{$table}` WHERE foundation_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				...array_map( 'intval', $foundation_ids )
			)
		);

		$result = array();

		foreach ( $rows as $row ) {
			$result[ (int) $row->foundation_id ][ $row->field_key ] = (string) $row->value;
		}

		return $result;
	}

	/**
	 * Inserts or updates a foundation's value for a custom field, keyed on
	 * the table's UNIQUE KEY (foundation_id, field_key).
	 *
	 * @param int    $foundation_id Post ID.
	 * @param string $field_key     Custom field key.
	 * @param string $value         New value.
	 * @return bool
	 */
	public static function upsert( int $foundation_id, string $field_key, string $value ): bool {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_field_values' );

		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (foundation_id, field_key, value) VALUES (%d, %s, %s) " . // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'ON DUPLICATE KEY UPDATE value = VALUES(value)',
				$foundation_id,
				$field_key,
				$value
			)
		);

		return false !== $result;
	}
}
