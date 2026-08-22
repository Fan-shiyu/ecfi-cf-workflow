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

		// Compare and insert.
		$submission_id  = wp_generate_uuid4();
		$inserted_count = 0;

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
					error_log( 'ECFI: invalid taxonomy slug submitted: ' . $new_value . ' for taxonomy: ' . $field_name );
					continue;
				}
			}

			if ( 'taxonomy' === $field_type ) {
				$old_value = $curr_terms[ $field_name ] ?? '';
			} else {
				$old_value = (string) ( $acf_data[ $field_name ] ?? '' );
			}

			if ( $new_value === $old_value ) {
				continue;
			}

			$row_id = ECFI_CFW_Pending_Changes::insert(
				array(
					'collaborator_id' => (int) $collaborator->id,
					'foundation_id'   => $foundation_id,
					'submission_id'   => $submission_id,
					'field_name'      => $field_name,
					'field_type'      => $field_type,
					'old_value'       => $old_value,
					'new_value'       => $new_value,
					'submitted_at'    => current_time( 'mysql' ),
				)
			);

			if ( false !== $row_id ) {
				$inserted_count++;
			}

			// cf_official_name also creates a post_title pending-change row.
			if ( ! empty( $field['dual_write'] ) && false !== $row_id ) {
				$old_title = $post->post_title;
				if ( $new_value !== $old_title ) {
					$title_id = ECFI_CFW_Pending_Changes::insert(
						array(
							'collaborator_id' => (int) $collaborator->id,
							'foundation_id'   => $foundation_id,
							'submission_id'   => $submission_id,
							'field_name'      => 'post_title',
							'field_type'      => 'post_field',
							'old_value'       => $old_title,
							'new_value'       => $new_value,
							'submitted_at'    => current_time( 'mysql' ),
						)
					);
					if ( false !== $title_id ) {
						$inserted_count++;
					}
				}
			}
		}

		if ( 0 === $inserted_count ) {
			wp_send_json_error( array( 'message' => 'No changes detected.' ) );
		}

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
						'field_count'   => $inserted_count,
						'source'        => 'table_view',
					)
				),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		// Email notification.
		error_log( 'ECFI Table: inserted_count=' . $inserted_count . ' class_exists=' . ( class_exists( 'ECFI_CFW_Mailer' ) ? 'yes' : 'no' ) );
		if ( class_exists( 'ECFI_CFW_Mailer' ) ) {
			$mail_result = ECFI_CFW_Mailer::send_submission_notification(
				(int) $collaborator->id,
				$foundation_id,
				$submission_id,
				$inserted_count,
				false
			);
			error_log( 'ECFI Table: mail_result=' . ( $mail_result ? 'true' : 'false' ) );
		} else {
			error_log( 'ECFI Table: Mailer class not found, skipping email' );
		}

		wp_send_json_success(
			array(
				'message'     => 'Changes submitted for review.',
				'field_count' => $inserted_count,
			)
		);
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
					$term_data[ $oid ][ $term->taxonomy ] = $term->slug;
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
