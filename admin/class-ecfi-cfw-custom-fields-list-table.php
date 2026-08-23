<?php
/**
 * WP_List_Table subclass for the Manage Custom Fields admin screen.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Renders the custom fields list table.
 *
 * No checkbox column or bulk actions — this screen has none to offer, and
 * volumes are expected to be small (a handful of Kamil-defined fields).
 */
class ECFI_CFW_Custom_Fields_List_Table extends WP_List_Table {

	/**
	 * @inheritdoc
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'custom_field',
				'plural'   => 'custom_fields',
				'ajax'     => false,
			)
		);
	}

	/**
	 * @inheritdoc
	 */
	public function ajax_user_can(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @inheritdoc
	 */
	public function get_columns(): array {
		return array(
			'label'   => __( 'Label', 'ecfi-cf-workflow' ),
			'type'    => __( 'Type', 'ecfi-cf-workflow' ),
			'options' => __( 'Options', 'ecfi-cf-workflow' ),
		);
	}

	/**
	 * @inheritdoc
	 */
	protected function get_sortable_columns(): array {
		// Deliberately empty — the list is always ordered by sort_order ASC
		// (creation order). There's no reorder UI this session, so exposing
		// clickable sortable headers would imply a persistence that doesn't exist.
		return array();
	}

	/**
	 * @inheritdoc
	 */
	protected function get_default_primary_column_name(): string {
		return 'label';
	}

	/**
	 * @inheritdoc
	 */
	public function prepare_items(): void {
		$this->items = ECFI_CFW_Custom_Field::get_all_active();

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
			$this->get_default_primary_column_name(),
		);
	}

	/**
	 * Label column with row actions.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_label( $item ): string {
		$id       = absint( $item->id );
		$base_url = admin_url( 'admin.php?page=ecfi-cfw-custom-fields' );
		$edit_url = add_query_arg( array( 'action' => 'edit', 'id' => $id ), $base_url );

		$label_html = sprintf(
			'<strong><a href="%s">%s</a></strong>',
			esc_url( $edit_url ),
			esc_html( $item->label )
		);

		$actions = array();

		$actions['edit'] = sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), __( 'Edit', 'ecfi-cf-workflow' ) );

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'            => 'ecfi-cfw-custom-fields',
					'ecfi_row_action' => 'delete',
					'id'              => $id,
				),
				admin_url( 'admin.php' )
			),
			"ecfi_cfw_custom_field_delete_{$id}"
		);

		$actions['delete'] = sprintf(
			'<a href="%s" data-confirm="%s">%s</a>',
			esc_url( $delete_url ),
			esc_attr__( 'Delete this custom field? It will be hidden everywhere but not permanently removed.', 'ecfi-cf-workflow' ),
			__( 'Delete', 'ecfi-cf-workflow' )
		);

		return $label_html . $this->row_actions( $actions );
	}

	/**
	 * Type column.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_type( $item ): string {
		return esc_html( ucfirst( $item->field_type ) );
	}

	/**
	 * Options column — dropdown fields only.
	 *
	 * @param object $item Row data.
	 * @return string
	 */
	public function column_options( $item ): string {
		if ( 'dropdown' !== $item->field_type ) {
			return '&#8212;';
		}

		$options = json_decode( (string) $item->options, true );

		if ( empty( $options ) ) {
			return '&#8212;';
		}

		return esc_html( implode( ', ', $options ) );
	}

	/**
	 * @inheritdoc
	 */
	public function no_items(): void {
		esc_html_e( 'No custom fields defined yet.', 'ecfi-cf-workflow' );
	}
}
