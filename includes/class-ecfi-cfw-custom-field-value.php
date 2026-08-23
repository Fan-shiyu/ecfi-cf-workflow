<?php
/**
 * Data access layer for the cf_custom_field_values table.
 *
 * Session 1 only needs a read query to support the dropdown-option-removal
 * guard on the Manage Custom Fields screen. Writing/reading actual foundation
 * values is out of scope until a later Item 9 session wires up Table
 * View / Full Form.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static read methods for the wp_cf_custom_field_values table.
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
}
