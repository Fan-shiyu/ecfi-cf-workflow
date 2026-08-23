<?php
/**
 * Data access layer for the cf_custom_fields table.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static CRUD methods for the wp_cf_custom_fields table.
 */
class ECFI_CFW_Custom_Field {

	/**
	 * Returns all active custom field definitions, in display order.
	 *
	 * @return object[]
	 */
	public static function get_all_active(): array {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		return $wpdb->get_results(
			"SELECT * FROM `{$table}` WHERE is_active = 1 ORDER BY sort_order ASC, id ASC" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		) ?: array();
	}

	/**
	 * Returns a single custom field by primary key, or null if not found.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	public static function get_by_id( int $id ): ?object {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			)
		) ?: null;
	}

	/**
	 * Returns a single custom field by its field_key, or null if not found.
	 * Used to resolve a custom field's real admin-configured label from a
	 * raw field_key (e.g. for the rejected-field message and change-history
	 * display), rather than falling back to a guessed label.
	 *
	 * @param string $field_key Field key.
	 * @return object|null
	 */
	public static function get_by_key( string $field_key ): ?object {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE field_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$field_key
			)
		) ?: null;
	}

	/**
	 * Checks whether a field_key is already in use, across ALL rows
	 * (active and inactive) — a soft-deleted field's key must not be reused,
	 * to avoid a new field colliding with orphaned stored values.
	 *
	 * @param string $field_key  Candidate key.
	 * @param int    $exclude_id Row ID to exclude (for edit-time checks). 0 = none.
	 * @return bool
	 */
	public static function field_key_exists( string $field_key, int $exclude_id = 0 ): bool {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		if ( $exclude_id > 0 ) {
			$count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM `{$table}` WHERE field_key = %s AND id != %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$field_key,
					$exclude_id
				)
			);
		} else {
			$count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM `{$table}` WHERE field_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$field_key
				)
			);
		}

		return (int) $count > 0;
	}

	/**
	 * Returns the next sort_order value to append a new field at the end.
	 *
	 * @return int
	 */
	public static function next_sort_order(): int {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		return (int) $wpdb->get_var( "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM `{$table}`" ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			?: 1;
	}

	/**
	 * Creates a new custom field definition and returns the new row ID, or false on failure.
	 *
	 * @param array $data Keys: field_key, label, field_type, options (array|null), sort_order.
	 * @return int|false
	 */
	public static function create( array $data ): int|false {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		$options = $data['options'] ?? null;

		$result = $wpdb->insert(
			$table,
			array(
				'field_key'  => $data['field_key'] ?? '',
				'label'      => $data['label'] ?? '',
				'field_type' => $data['field_type'] ?? 'text',
				'options'    => null !== $options ? wp_json_encode( $options ) : null,
				'is_active'  => 1,
				'sort_order' => $data['sort_order'] ?? 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
		);

		return $result !== false ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Updates a custom field's label and options only. Never accepts or
	 * writes field_key or field_type — those are permanent once set, and
	 * enforcing that here (not just in the admin UI) means even a tampered
	 * request can't change them.
	 *
	 * @param int        $id      Row ID.
	 * @param string     $label   New label.
	 * @param array|null $options New options array (dropdown fields only), or null.
	 * @return bool
	 */
	public static function update_label_and_options( int $id, string $label, ?array $options ): bool {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		return $wpdb->update(
			$table,
			array(
				'label'   => $label,
				'options' => null !== $options ? wp_json_encode( $options ) : null,
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		) !== false;
	}

	/**
	 * Soft-deletes a custom field by setting is_active = 0. Never removes the
	 * row or touches any stored values for it.
	 *
	 * @param int $id Row ID.
	 * @return bool
	 */
	public static function soft_delete( int $id ): bool {
		global $wpdb;

		$table = ECFI_CFW_Database::get_table_name( 'custom_fields' );

		return $wpdb->update(
			$table,
			array( 'is_active' => 0 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		) !== false;
	}
}
