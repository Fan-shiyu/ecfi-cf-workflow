<?php
/**
 * AJAX controller for the collaborator table-view editing feature.
 *
 * Registers two nopriv AJAX endpoints:
 *   ecfi_cfw_get_table_page   – paginated, filtered foundation rows
 *   ecfi_cfw_submit_table_row – saves a single row's changed fields
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles AJAX for the table view on the collaborator landing page.
 */
class ECFI_CFW_Table_Controller {

	public function __construct() {
		add_action( 'wp_ajax_nopriv_ecfi_cfw_get_table_page',   array( $this, 'ajax_get_table_page' ) );
		add_action( 'wp_ajax_ecfi_cfw_get_table_page',          array( $this, 'ajax_get_table_page' ) );
		add_action( 'wp_ajax_nopriv_ecfi_cfw_submit_table_row', array( $this, 'ajax_submit_table_row' ) );
		add_action( 'wp_ajax_ecfi_cfw_submit_table_row',        array( $this, 'ajax_submit_table_row' ) );
		add_action( 'wp_ajax_nopriv_ecfi_cfw_submit_bulk_notify', array( $this, 'ajax_submit_bulk_notify' ) );
		add_action( 'wp_ajax_ecfi_cfw_submit_bulk_notify',        array( $this, 'ajax_submit_bulk_notify' ) );
	}

	// -------------------------------------------------------------------------
	// AJAX: paginated foundation rows
	// -------------------------------------------------------------------------

	public function ajax_get_table_page(): void {
		// Auth.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'ecfi_cfw_table' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		$token        = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		$collaborator = ECFI_CFW_Collaborator::get_by_token( $token );
		if ( ! $collaborator || 'active' !== $collaborator->status ) {
			wp_send_json_error( array( 'message' => 'Invalid token.' ), 403 );
		}

		// Params.
		$page     = max( 1, absint( $_POST['page'] ?? 1 ) );
		$per_page = absint( $_POST['per_page'] ?? 50 );
		$per_page = in_array( $per_page, array( 25, 50, 100 ), true ) ? $per_page : 50;
		$search   = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );

		// All assignments — already sorted by org-type priority then title.
		$all = ECFI_CFW_Assignment::get_for_collaborator( (int) $collaborator->id );

		// Search filter.
		if ( '' !== $search ) {
			$q   = strtolower( $search );
			$all = array_values(
				array_filter(
					$all,
					static function ( array $a ) use ( $q ): bool {
						return false !== stripos( $a['title'], $q );
					}
				)
			);
		}

		// Pagination.
		$total       = count( $all );
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$page        = min( $page, $total_pages );
		$offset      = ( $page - 1 ) * $per_page;
		$page_slice  = array_slice( $all, $offset, $per_page );
		$page_ids    = array_column( $page_slice, 'foundation_id' );

		$batch = empty( $page_ids ) ? array() : $this->get_batch_data( array_map( 'intval', $page_ids ) );

		$rows = array();
		foreach ( $page_ids as $fid ) {
			if ( isset( $batch[ (int) $fid ] ) ) {
				$rows[] = $batch[ (int) $fid ];
			}
		}

		wp_send_json_success(
			array(
				'rows'             => $rows,
				'total'            => $total,
				'page'             => $page,
				'per_page'         => $per_page,
				'total_pages'      => $total_pages,
				'page_start_index' => $offset + 1,
			)
		);
	}

	// -------------------------------------------------------------------------
	// AJAX: submit one row
	// -------------------------------------------------------------------------

	public function ajax_submit_table_row(): void {
		// Auth.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'ecfi_cfw_table' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		$token        = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		$collaborator = ECFI_CFW_Collaborator::get_by_token( $token );
		if ( ! $collaborator || 'active' !== $collaborator->status ) {
			wp_send_json_error( array( 'message' => 'Invalid token.' ), 403 );
		}

		$foundation_id = absint( $_POST['foundation_id'] ?? 0 );
		if ( ! $foundation_id ) {
			wp_send_json_error( array( 'message' => 'Missing foundation ID.' ) );
		}

		// Verify the collaborator is assigned to this foundation.
		$assigned_ids = ECFI_CFW_Assignment::get_foundation_ids_for_collaborator( (int) $collaborator->id );
		if ( ! in_array( $foundation_id, $assigned_ids, true ) ) {
			wp_send_json_error( array( 'message' => 'Not authorised.' ), 403 );
		}

		$post = get_post( $foundation_id );
		if ( ! $post || 'community-foundation' !== $post->post_type ) {
			wp_send_json_error( array( 'message' => 'Foundation not found.' ) );
		}

		// Parse submitted fields from JSON.
		$raw_fields = json_decode( wp_unslash( $_POST['fields'] ?? '{}' ), true );
		if ( ! is_array( $raw_fields ) ) {
			wp_send_json_error( array( 'message' => 'Invalid fields data.' ) );
		}

		// True when called as one call in a "Submit all changes" batch — suppresses
		// this row's own notification email in favour of one consolidated email
		// sent separately after the whole batch finishes (ajax_submit_bulk_notify()).
		$is_bulk = filter_var( $_POST['bulk'] ?? '', FILTER_VALIDATE_BOOLEAN );

		// Current ACF values.
		$acf_data = get_fields( $foundation_id ) ?: array();

		// Current taxonomy terms for the editable taxonomies.
		$tax_slugs  = array( 'organisation-type', 'organisation-status' );
		$all_terms  = wp_get_object_terms( $foundation_id, $tax_slugs, array( 'fields' => 'all' ) );
		$curr_terms = array();
		if ( ! is_wp_error( $all_terms ) ) {
			foreach ( $all_terms as $term ) {
				if ( ! isset( $curr_terms[ $term->taxonomy ] ) ) {
					$curr_terms[ $term->taxonomy ] = $term->slug;
				}
			}
		}

		$submission_id = wp_generate_uuid4();

		// Phase 1 — decide what to do with each submitted field. No DB writes yet,
		// so a field that fails validation (rejected) is never confused with one
		// that was never attempted because it was unchanged.
		$to_save  = array();
		$rejected = array();

		foreach ( self::get_table_fields() as $field ) {
			$field_name = $field['name'];
			$field_type = $field['type'];

			if ( ! array_key_exists( $field_name, $raw_fields ) ) {
				continue;
			}

			$new_value = self::sanitize_field( (string) $raw_fields[ $field_name ], $field['sanitize'] );

			// For taxonomy fields, reject slugs that don't exist — prevents new terms being created.
			if ( 'taxonomy' === $field_type && '' !== $new_value ) {
				$term = get_term_by( 'slug', $new_value, $field_name );
				if ( ! $term || is_wp_error( $term ) ) {
					$label      = ECFI_CFW_Pending_Changes::get_field_label( $field_name );
					$rejected[] = array(
						'field'   => $field_name,
						'label'   => $label,
						'reason'  => 'invalid_value',
						/* translators: %s: field label */
						'message' => sprintf( __( '%s was not saved — invalid value.', 'ecfi-cf-workflow' ), $label ),
					);
					continue;
				}
			}

			if ( 'taxonomy' === $field_type ) {
				$old_value = $curr_terms[ $field_name ] ?? '';
			} else {
				$old_value = (string) ( $acf_data[ $field_name ] ?? '' );
			}

			if ( $new_value === $old_value ) {
				continue; // Unchanged — not attempted, not rejected.
			}

			$to_save[] = array(
				'field_name' => $field_name,
				'field_type' => $field_type,
				'old_value'  => $old_value,
				'new_value'  => $new_value,
				'dual_write' => ! empty( $field['dual_write'] ),
			);
		}

		// Phase 2 — attempt the writes decided above.
		$saved_count = 0;
		$db_error    = false;

		foreach ( $to_save as $item ) {
			$row_id = ECFI_CFW_Pending_Changes::insert(
				array(
					'collaborator_id' => (int) $collaborator->id,
					'foundation_id'   => $foundation_id,
					'submission_id'   => $submission_id,
					'field_name'      => $item['field_name'],
					'field_type'      => $item['field_type'],
					'old_value'       => $item['old_value'],
					'new_value'       => $item['new_value'],
					'submitted_at'    => current_time( 'mysql' ),
				)
			);

			if ( false === $row_id ) {
				// Genuine DB-level failure. Known, accepted trade-off: if earlier
				// fields in this same request already inserted successfully above,
				// those rows do remain in the database even though the collaborator
				// is told below that nothing saved. A real DB write failure is rare
				// enough that being honest with the collaborator ("nothing saved,
				// please retry") matters more than perfect bookkeeping for this
				// edge case; adding transactional rollback here would need first
				// confirming the custom tables use an engine that supports it,
				// which is out of scope for this item.
				$db_error = true;
				break;
			}

			++$saved_count;

			// cf_official_name also creates a post_title pending-change row.
			if ( $item['dual_write'] ) {
				$old_title = $post->post_title;
				if ( $item['new_value'] !== $old_title ) {
					$title_id = ECFI_CFW_Pending_Changes::insert(
						array(
							'collaborator_id' => (int) $collaborator->id,
							'foundation_id'   => $foundation_id,
							'submission_id'   => $submission_id,
							'field_name'      => 'post_title',
							'field_type'      => 'post_field',
							'old_value'       => $old_title,
							'new_value'       => $item['new_value'],
							'submitted_at'    => current_time( 'mysql' ),
						)
					);

					if ( false === $title_id ) {
						$db_error = true;
						break;
					}

					++$saved_count;
				}
			}
		}

		if ( $db_error ) {
			wp_send_json_error(
				array(
					'status'      => 'error',
					'message'     => __( 'Something went wrong saving your changes. Please try again.', 'ecfi-cf-workflow' ),
					'field_count' => 0,
				)
			);
		}

		if ( 0 === $saved_count && empty( $rejected ) ) {
			wp_send_json_error(
				array(
					'status'      => 'no_changes',
					'message'     => 'No changes detected.',
					'field_count' => 0,
				)
			);
		}

		// From here, at least one field saved and/or was rejected — something
		// real happened, so it's worth an audit trail entry and (if not part of
		// a bulk batch) a notification, even if every field ended up rejected.
		if ( $saved_count > 0 ) {
			ECFI_CFW_Collaborator::mark_submitted( (int) $collaborator->id );

			// Audit log — write directly so actor_type can be 'collaborator'.
			global $wpdb;
			$wpdb->insert(
				ECFI_CFW_Database::get_table_name( 'audit_log' ),
				array(
					'action'      => 'changes.submitted',
					'actor_type'  => 'collaborator',
					'actor_id'    => (int) $collaborator->id,
					'actor_name'  => $collaborator->name,
					'target_type' => 'foundation',
					'target_id'   => $foundation_id,
					'details'     => wp_json_encode(
						array(
							'submission_id' => $submission_id,
							'field_count'   => $saved_count,
							'source'        => 'table_view',
						)
					),
					'occurred_at' => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
			);

			if ( ! $is_bulk ) {
				ECFI_CFW_Mailer::send_submission_notification(
					(int) $collaborator->id,
					$foundation_id,
					$submission_id,
					$saved_count,
					false
				);
			}
		}

		// Collaborator confirmation: sent on success/partial regardless of
		// $saved_count — even an all-rejected partial (nothing saved) should
		// tell the collaborator their field(s) need resubmitting. This is
		// deliberately outside the $saved_count>0 block above, which gates
		// Kamil's notification and the audit trail on there being something
		// for Kamil to actually review.
		if ( ! $is_bulk ) {
			ECFI_CFW_Mailer::send_collaborator_confirmation(
				(int) $collaborator->id,
				$foundation_id,
				$submission_id,
				$rejected
			);
		}

		if ( empty( $rejected ) ) {
			wp_send_json_success(
				array(
					'status'        => 'success',
					'message'       => 'Changes submitted for review.',
					'field_count'   => $saved_count,
					'submission_id' => $submission_id,
				)
			);
		} else {
			wp_send_json_success(
				array(
					'status'        => 'partial',
					'message'       => __( 'Some changes were submitted for review, but one or more fields were not saved.', 'ecfi-cf-workflow' ),
					'field_count'   => $saved_count,
					'rejected'      => $rejected,
					'submission_id' => $submission_id,
				)
			);
		}
	}

	// -------------------------------------------------------------------------
	// AJAX: consolidated "Submit all changes" notification
	// -------------------------------------------------------------------------

	/**
	 * Sends the two consolidated emails after a "Submit all changes" batch:
	 * one to Kamil (unchanged from Item 5) and one to the collaborator (Item 6).
	 * Called once by the client after its sequential per-row loop finishes.
	 *
	 * The client sends every foundation that ended success/partial (regardless
	 * of field_count) — Kamil's email only cares about foundations with a real
	 * save (field_count>0, exactly as before); the collaborator's confirmation
	 * covers every one of them, since even an all-rejected partial should tell
	 * the collaborator their field needs resubmitting.
	 *
	 * Foundation titles are resolved server-side (not trusted from the client).
	 * submission_id is cross-checked against the DB (confirms the returned rows'
	 * foundation_id/collaborator_id actually match) before being used to build
	 * the collaborator's diff section — defense against a tampered submission_id.
	 * rejected_fields are bare field-name strings only (no free text is ever
	 * trusted from the client here); labels/messages are rebuilt server-side.
	 *
	 * @return void
	 */
	public function ajax_submit_bulk_notify(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'ecfi_cfw_table' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		$token        = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		$collaborator = ECFI_CFW_Collaborator::get_by_token( $token );
		if ( ! $collaborator || 'active' !== $collaborator->status ) {
			wp_send_json_error( array( 'message' => 'Invalid token.' ), 403 );
		}

		$raw = json_decode( wp_unslash( $_POST['foundations'] ?? '[]' ), true );
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => 'Invalid foundations data.' ) );
		}

		$assigned_ids = ECFI_CFW_Assignment::get_foundation_ids_for_collaborator( (int) $collaborator->id );

		$kamil_lines      = array();
		$collab_sections  = array();

		foreach ( $raw as $entry ) {
			$foundation_id   = absint( $entry['foundation_id'] ?? 0 );
			$field_count     = absint( $entry['field_count'] ?? 0 );
			$submission_id   = sanitize_text_field( wp_unslash( $entry['submission_id'] ?? '' ) );
			$rejected_fields = array_map( 'sanitize_text_field', (array) ( $entry['rejected_fields'] ?? array() ) );

			if ( ! $foundation_id || ! in_array( $foundation_id, $assigned_ids, true ) ) {
				continue; // Not assigned to this collaborator — skip entirely.
			}

			if ( $field_count > 0 ) {
				$title = get_the_title( $foundation_id );
				if ( '' !== $title ) {
					$kamil_lines[] = array(
						'title'       => $title,
						'field_count' => $field_count,
					);
				}
			}

			if ( '' === $submission_id ) {
				continue;
			}

			$rows = ECFI_CFW_Pending_Changes::get_by_submission_id( $submission_id );
			$valid_submission = ! empty( $rows )
				&& (int) $rows[0]->foundation_id === $foundation_id
				&& (int) $rows[0]->collaborator_id === (int) $collaborator->id;

			// A submission_id can legitimately have zero rows (an all-rejected
			// partial saved nothing) — that's still a valid, includable section
			// as long as it has rejected_fields to report; only reject entries
			// whose submission_id doesn't match this foundation/collaborator at all.
			if ( ! $valid_submission && ! empty( $rows ) ) {
				continue; // Rows exist but belong to a different foundation/collaborator — spoofed.
			}

			if ( empty( $rows ) && empty( $rejected_fields ) ) {
				continue; // Nothing saved, nothing rejected — nothing to report.
			}

			$collab_sections[] = array(
				'foundation_id'   => $foundation_id,
				'submission_id'   => $submission_id,
				'rejected_fields' => $rejected_fields,
			);
		}

		if ( ! empty( $kamil_lines ) ) {
			ECFI_CFW_Mailer::send_bulk_submission_notification( (int) $collaborator->id, $kamil_lines );
		}

		if ( ! empty( $collab_sections ) ) {
			ECFI_CFW_Mailer::send_bulk_collaborator_confirmation( (int) $collaborator->id, $collab_sections );
		}

		wp_send_json_success( array( 'sent' => ! empty( $kamil_lines ) ) );
	}

	// -------------------------------------------------------------------------
	// Batch data loader
	// -------------------------------------------------------------------------

	/**
	 * Returns one row's data array keyed by foundation_id for each given ID.
	 *
	 * Three taxonomies are resolved in a single wp_get_object_terms() call;
	 * ACF fields still require one get_fields() call per foundation.
	 *
	 * @param int[] $foundation_ids
	 * @return array<int, array>
	 */
	private function get_batch_data( array $foundation_ids ): array {
		global $wpdb;

		if ( empty( $foundation_ids ) ) {
			return array();
		}

		$country_tax = ECFI_CFW_Assignment::country_taxonomy();

		// 1. Post titles — one query.
		$placeholders = implode( ',', array_fill( 0, count( $foundation_ids ), '%d' ) );
		$posts        = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"SELECT ID, post_title FROM {$wpdb->posts} WHERE ID IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				...$foundation_ids
			),
			OBJECT_K
		);

		// 2. ACF fields — one call per foundation (unavoidable with ACF).
		$acf = array();
		foreach ( $foundation_ids as $id ) {
			$acf[ $id ] = get_fields( $id ) ?: array();
		}

		// 3. Taxonomy terms — one wp_get_object_terms() call for all three taxonomies.
		$taxonomies = array( 'organisation-type', 'organisation-status', $country_tax );
		$all_terms  = wp_get_object_terms( $foundation_ids, $taxonomies, array( 'fields' => 'all_with_object_id' ) );
		$term_data  = array();
		if ( ! is_wp_error( $all_terms ) ) {
			foreach ( $all_terms as $term ) {
				$oid = (int) $term->object_id;
				if ( ! isset( $term_data[ $oid ][ $term->taxonomy ] ) ) {
					// Country is a read-only text cell with no client-side slug-to-name
					// lookup (unlike organisation-type/-status, which render as <select>
					// elements whose value IS the slug) — store its display name instead.
					$term_data[ $oid ][ $term->taxonomy ] = ( $country_tax === $term->taxonomy ) ? $term->name : $term->slug;
				}
			}
		}

		// 4. Assemble rows in the order of $foundation_ids.
		$result = array();
		foreach ( $foundation_ids as $id ) {
			$id      = (int) $id;
			$p       = $posts[ $id ] ?? null;
			$a       = $acf[ $id ] ?? array();
			$t       = $term_data[ $id ] ?? array();

			$result[ $id ] = array(
				'foundation_id' => $id,
				'post_title'    => $p ? $p->post_title : '',
				'fields'        => array(
					'cf_official_name'    => (string) ( $a['cf_official_name']    ?? '' ),
					'cf_name_in_english'  => (string) ( $a['cf_name_in_english']  ?? '' ),
					'organisation-type'   => $t['organisation-type']   ?? '',
					'organisation-status' => $t['organisation-status'] ?? '',
					'year_of_foundation'  => (string) ( $a['year_of_foundation']  ?? '' ),
					$country_tax          => $t[ $country_tax ] ?? '',
					'cf_city'             => (string) ( $a['cf_city']             ?? '' ),
					'cf_postal_code'      => (string) ( $a['cf_postal_code']      ?? '' ),
					'cf_street_address'   => (string) ( $a['cf_street_address']   ?? '' ),
					'cf_address_extra'    => (string) ( $a['cf_address_extra']    ?? '' ),
					'contact_email'       => (string) ( $a['contact_email']       ?? '' ),
					'cf_website'          => (string) ( $a['cf_website']          ?? '' ),
					'cf_facebook'         => (string) ( $a['cf_facebook']         ?? '' ),
					'cf_linkedin'         => (string) ( $a['cf_linkedin']         ?? '' ),
					'cf_x'                => (string) ( $a['cf_x']                ?? '' ),
					'cf_youtube'          => (string) ( $a['cf_youtube']          ?? '' ),
					'cf_instagram'        => (string) ( $a['cf_instagram']        ?? '' ),
					'vk'                  => (string) ( $a['vk']                  ?? '' ),
				),
			);
		}

		return $result;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Editable fields for the table row.
	 * Mirrors ECFI_CFW_Public::get_editable_fields() but excludes the country
	 * taxonomy (display-only) and flags cf_official_name for dual-write.
	 *
	 * @return array[]
	 */
	private static function get_table_fields(): array {
		return array(
			array( 'name' => 'cf_official_name',    'type' => 'acf',      'sanitize' => 'text',  'dual_write' => true ),
			array( 'name' => 'cf_name_in_english',  'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'organisation-type',   'type' => 'taxonomy', 'sanitize' => 'key' ),
			array( 'name' => 'organisation-status', 'type' => 'taxonomy', 'sanitize' => 'key' ),
			array( 'name' => 'year_of_foundation',  'type' => 'acf',      'sanitize' => 'year' ),
			array( 'name' => 'cf_city',             'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'cf_postal_code',      'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'cf_street_address',   'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'cf_address_extra',    'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'contact_email',       'type' => 'acf',      'sanitize' => 'email' ),
			array( 'name' => 'cf_website',          'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_facebook',         'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_linkedin',         'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_x',               'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_youtube',          'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_instagram',        'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'vk',                  'type' => 'acf',      'sanitize' => 'url' ),
		);
	}

	/**
	 * Sanitizes one submitted value.
	 *
	 * @param string $raw  Raw string from the JSON payload.
	 * @param string $type One of: text, email, url, key, year.
	 * @return string
	 */
	private static function sanitize_field( string $raw, string $type ): string {
		switch ( $type ) {
			case 'email':
				return sanitize_email( $raw );
			case 'url':
				return esc_url_raw( trim( $raw ) );
			case 'key':
				return sanitize_key( $raw );
			case 'year':
				$raw = trim( $raw );
				return '' === $raw ? '' : (string) absint( $raw );
			default: // 'text'
				return sanitize_text_field( $raw );
		}
	}
}
