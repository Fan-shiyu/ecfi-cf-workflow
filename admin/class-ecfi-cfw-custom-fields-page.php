<?php
/**
 * Controller for the Manage Custom Fields admin page.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles form submissions, row actions, and view rendering for the
 * Manage Custom Fields screen.
 */
class ECFI_CFW_Custom_Fields_Page {

	/**
	 * Dispatches POST/GET actions before the admin header is sent (called via load- hook).
	 * Nonce checks happen inside each private handler.
	 *
	 * @return void
	 */
	public function handle_early_post(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Single-row GET action (Delete link). Uses a nonce'd GET link rather
		// than a POST form, since the list table doesn't need bulk actions but
		// still benefits from the same no-nested-forms pattern used elsewhere.
		$row_action = sanitize_key( $_GET['ecfi_row_action'] ?? '' );
		$row_id     = absint( $_GET['id'] ?? 0 );

		if ( 'delete' === $row_action && $row_id > 0 ) {
			$this->handle_delete( $row_id );
			return;
		}

		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		$action = sanitize_key( $_POST['action'] ?? '' );

		if ( 'save_custom_field' === $action ) {
			$this->handle_save();
		}
	}

	/**
	 * Entry point — called directly by the add_submenu_page() callback.
	 *
	 * POST actions are handled earlier via the load- hook (PRG pattern).
	 * This method only renders GET views.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ecfi-cf-workflow' ) );
		}

		$get_action = sanitize_key( $_GET['action'] ?? '' );

		switch ( $get_action ) {
			case 'add':
				$this->render_form( null );
				break;
			case 'edit':
				$this->render_form( absint( $_GET['id'] ?? 0 ) );
				break;
			default:
				$this->render_list();
				break;
		}
	}

	// -------------------------------------------------------------------------
	// POST handlers
	// -------------------------------------------------------------------------

	/**
	 * Handles create and update form submissions.
	 *
	 * @return void
	 */
	private function handle_save(): void {
		check_admin_referer( 'ecfi_cfw_custom_field_form' );

		$id    = absint( $_POST['field_id'] ?? 0 );
		$label = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );

		if ( '' === $label ) {
			wp_redirect( add_query_arg( 'ecfi_error', 'validation', $this->list_url() ) );
			exit;
		}

		// Block a label that exactly matches (case-insensitive) one of the
		// 16 fixed fields' labels — prevents a confusing duplicate-looking
		// field, and also protects against the label's slugified field_key
		// colliding with a fixed field's own name (see generate_unique_field_key()).
		$fixed_labels = array_map( 'strtolower', ECFI_CFW_Field_Registry::get_fixed_labels() );

		if ( in_array( strtolower( $label ), $fixed_labels, true ) ) {
			wp_redirect(
				add_query_arg(
					array(
						'ecfi_error' => 'label_reserved',
						'ecfi_label' => rawurlencode( $label ),
					),
					$this->list_url()
				)
			);
			exit;
		}

		if ( $id > 0 ) {
			$this->handle_update( $id, $label );
		} else {
			$this->handle_create( $label );
		}
	}

	/**
	 * Handles creating a brand-new custom field.
	 *
	 * @param string $label Validated, non-empty label.
	 * @return void
	 */
	private function handle_create( string $label ): void {
		$field_type = sanitize_key( $_POST['field_type'] ?? '' );

		if ( ! in_array( $field_type, array( 'text', 'number', 'dropdown' ), true ) ) {
			wp_redirect( add_query_arg( 'ecfi_error', 'invalid_type', $this->list_url() ) );
			exit;
		}

		$options = null;

		if ( 'dropdown' === $field_type ) {
			$options = $this->parse_options( $_POST['options'] ?? '' );

			if ( empty( $options ) ) {
				wp_redirect( add_query_arg( 'ecfi_error', 'dropdown_options_required', $this->list_url() ) );
				exit;
			}
		}

		$field_key = $this->generate_unique_field_key( $label );

		$new_id = ECFI_CFW_Custom_Field::create(
			array(
				'field_key'  => $field_key,
				'label'      => $label,
				'field_type' => $field_type,
				'options'    => $options,
				'sort_order' => ECFI_CFW_Custom_Field::next_sort_order(),
			)
		);

		if ( $new_id ) {
			ECFI_CFW_Audit_Log::log(
				'custom_field.created',
				array(
					'field_key'  => $field_key,
					'label'      => $label,
					'field_type' => $field_type,
				),
				$new_id,
				'custom_field'
			);
		}

		wp_redirect( add_query_arg( 'ecfi_updated', '1', $this->list_url() ) );
		exit;
	}

	/**
	 * Handles updating an existing custom field's label and (for dropdowns) options.
	 *
	 * field_type is intentionally never read from POST here — it's locked
	 * after creation, and the value used below always comes from the existing
	 * DB row, so a tampered request can't change it.
	 *
	 * @param int    $id    Existing field ID.
	 * @param string $label Validated, non-empty label.
	 * @return void
	 */
	private function handle_update( int $id, string $label ): void {
		$existing = ECFI_CFW_Custom_Field::get_by_id( $id );

		if ( ! $existing ) {
			wp_die( esc_html__( 'Custom field not found.', 'ecfi-cf-workflow' ) );
		}

		$options = null;

		if ( 'dropdown' === $existing->field_type ) {
			$new_options      = $this->parse_options( $_POST['options'] ?? '' );
			$existing_options = json_decode( (string) $existing->options, true ) ?: array();

			if ( empty( $new_options ) ) {
				wp_redirect( add_query_arg( 'ecfi_error', 'dropdown_options_required', $this->list_url() ) );
				exit;
			}

			$removed = array_diff( $existing_options, $new_options );

			foreach ( $removed as $removed_option ) {
				$count = ECFI_CFW_Custom_Field_Value::count_by_field_and_value( $existing->field_key, $removed_option );

				if ( $count > 0 ) {
					wp_redirect(
						add_query_arg(
							array(
								'ecfi_error'     => 'option_in_use',
								'ecfi_option'    => rawurlencode( $removed_option ),
								'ecfi_use_count' => $count,
							),
							$this->list_url()
						)
					);
					exit;
				}
			}

			$options = $new_options;
		}

		ECFI_CFW_Custom_Field::update_label_and_options( $id, $label, $options );
		ECFI_CFW_Audit_Log::log(
			'custom_field.updated',
			array(
				'label'   => $label,
				'options' => $options,
			),
			$id,
			'custom_field'
		);

		wp_redirect( add_query_arg( 'ecfi_updated', '1', $this->list_url() ) );
		exit;
	}

	/**
	 * Handles the Delete row action — soft-delete only.
	 *
	 * @param int $id Field ID.
	 * @return void
	 */
	private function handle_delete( int $id ): void {
		check_admin_referer( "ecfi_cfw_custom_field_delete_{$id}" );

		ECFI_CFW_Custom_Field::soft_delete( $id );
		ECFI_CFW_Audit_Log::log( 'custom_field.deleted', array(), $id, 'custom_field' );

		wp_redirect( add_query_arg( 'ecfi_updated', '1', $this->list_url() ) );
		exit;
	}

	// -------------------------------------------------------------------------
	// View renderers
	// -------------------------------------------------------------------------

	/**
	 * Renders the custom fields list view.
	 *
	 * @return void
	 */
	private function render_list(): void {
		$table = new ECFI_CFW_Custom_Fields_List_Table();
		$table->prepare_items();

		include ECFI_CF_WORKFLOW_DIR . 'admin/views/custom-fields-list.php';
	}

	/**
	 * Renders the add/edit form.
	 *
	 * @param int|null $id Field ID for edit mode, or null for add mode.
	 * @return void
	 */
	private function render_form( ?int $id ): void {
		$field = null;

		if ( $id > 0 ) {
			$field = ECFI_CFW_Custom_Field::get_by_id( $id );
			if ( ! $field ) {
				wp_die( esc_html__( 'Custom field not found.', 'ecfi-cf-workflow' ) );
			}
		}

		include ECFI_CF_WORKFLOW_DIR . 'admin/views/custom-field-form.php';
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Parses the newline-separated options textarea into a clean, deduped array.
	 *
	 * @param string $raw Raw textarea value.
	 * @return string[]
	 */
	private function parse_options( string $raw ): array {
		$raw   = wp_unslash( $raw );
		$lines = array_map( 'sanitize_text_field', array_map( 'trim', explode( "\n", $raw ) ) );
		$lines = array_filter( $lines, static fn( $line ) => '' !== $line );

		return array_values( array_unique( $lines ) );
	}

	/**
	 * Generates a field_key from a label, appending _2, _3, ... on collision.
	 * Checked against ALL rows (active + inactive) to avoid a re-created
	 * field colliding with, or silently reusing, a soft-deleted field's key.
	 * Also checked against the 16 fixed fields' names (ACF field names /
	 * taxonomy slugs) — a label like "cf_website" would otherwise slugify
	 * to the exact ACF field name "cf_website" and silently produce two
	 * registry entries sharing one name (the label-collision check in
	 * handle_save() only catches this when the LABEL itself matches a fixed
	 * field's label, which "cf_website" vs. "Website" does not).
	 *
	 * @param string $label Field label.
	 * @return string
	 */
	private function generate_unique_field_key( string $label ): string {
		$base = sanitize_title( $label );

		if ( '' === $base ) {
			$base = 'field';
		}

		$fixed_names = ECFI_CFW_Field_Registry::get_fixed_names();
		$candidate   = $base;
		$suffix      = 2;

		while ( ECFI_CFW_Custom_Field::field_key_exists( $candidate ) || in_array( $candidate, $fixed_names, true ) ) {
			$candidate = $base . '_' . $suffix;
			++$suffix;
		}

		return $candidate;
	}

	/**
	 * Returns the canonical URL for the custom fields list screen.
	 *
	 * @return string
	 */
	private function list_url(): string {
		return admin_url( 'admin.php?page=ecfi-cfw-custom-fields' );
	}
}
