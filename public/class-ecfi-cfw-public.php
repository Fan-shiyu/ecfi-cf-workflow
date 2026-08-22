<?php
/**
 * Public-facing controller: handles tokenised collaborator pages.
 *
 * Routes:
 *   GET  /?ecfi_token=…                        → landing page (Phase 1.7)
 *   GET  /?ecfi_token=…&ecfi_foundation=…      → edit form    (Phase 1.8)
 *   POST /?ecfi_token=…&ecfi_foundation=…      → save handler (Phase 1.9, PRG)
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Intercepts requests carrying an ecfi_token query var and renders the
 * appropriate page or handles form submission.
 */
class ECFI_CFW_Public {

	/**
	 * Registers WordPress hooks.
	 */
	public function __construct() {
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_handle_token' ), 1 );
	}

	/**
	 * Registers ecfi_token and ecfi_foundation as recognised WordPress query variables.
	 *
	 * @param string[] $vars Existing registered query vars.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'ecfi_token';
		$vars[] = 'ecfi_foundation';
		return $vars;
	}

	// -------------------------------------------------------------------------
	// Main router
	// -------------------------------------------------------------------------

	/**
	 * Entry point on template_redirect (priority 1).
	 * Validates the token, then routes to the correct handler.
	 *
	 * @return void
	 */
	public function maybe_handle_token(): void {
		$raw_token = get_query_var( 'ecfi_token', '' );

		if ( '' === $raw_token ) {
			return; // Not our request — let WordPress proceed normally.
		}

		// TODO: add rate limiting before production.
		$token = sanitize_text_field( $raw_token );

		// get_by_token() uses $wpdb->prepare() internally — safe against injection.
		$collaborator = ECFI_CFW_Collaborator::get_by_token( $token );

		if ( ! $collaborator || 'active' !== $collaborator->status ) {
			$this->render_error( __( 'Invalid or expired link', 'ecfi-cf-workflow' ) );
		}

		// POST: new foundation proposal.
		if ( 'POST' === $_SERVER['REQUEST_METHOD']
			&& isset( $_POST['ecfi_nonce'] )
			&& 'new_foundation' === ( $_POST['ecfi_action'] ?? '' ) ) {
			$this->handle_new_foundation_submission( $collaborator, $token );
		}

		// POST: existing foundation edit.
		if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['ecfi_nonce'] ) ) {
			$this->handle_form_submission( $collaborator, $token );
		}

		// GET: new foundation form.
		if ( isset( $_GET['ecfi_action'] ) && 'new_foundation' === sanitize_key( $_GET['ecfi_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->render_new_foundation_form( $collaborator, $token );
		}

		$foundation_id = (int) get_query_var( 'ecfi_foundation', 0 );

		if ( $foundation_id > 0 ) {
			$this->render_edit_form( $collaborator, $token, $foundation_id );
		}

		// ── Landing page ──────────────────────────────────────────────────────

		global $wpdb;

		// Record this access.
		$wpdb->update(
			ECFI_CFW_Database::get_table_name( 'collaborators' ),
			array( 'last_used_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $collaborator->id ),
			array( '%s' ),
			array( '%d' )
		);

		// Log with actor_type='collaborator' — ECFI_CFW_Audit_Log::log() always
		// sets actor_type='admin' and reads wp_get_current_user(), so we insert directly.
		$wpdb->insert(
			ECFI_CFW_Database::get_table_name( 'audit_log' ),
			array(
				'action'      => 'collaborator.link_accessed',
				'actor_type'  => 'collaborator',
				'actor_id'    => (int) $collaborator->id,
				'actor_name'  => $collaborator->name,
				'target_type' => 'collaborator',
				'target_id'   => (int) $collaborator->id,
				'details'     => wp_json_encode( array() ),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		$assignments = ECFI_CFW_Assignment::get_for_collaborator( (int) $collaborator->id );

		$nonce        = wp_create_nonce( 'ecfi_cfw_table' );
		$org_types    = get_terms( array( 'taxonomy' => 'organisation-type', 'hide_empty' => false, 'orderby' => 'name' ) );
		$org_statuses = get_terms( array( 'taxonomy' => 'organisation-status', 'hide_empty' => false, 'orderby' => 'name' ) );
		if ( is_wp_error( $org_types ) )    $org_types    = array();
		if ( is_wp_error( $org_statuses ) ) $org_statuses = array();

		include ECFI_CF_WORKFLOW_DIR . 'public/views/landing-page.php';
		exit;
	}

	// -------------------------------------------------------------------------
	// Edit form renderer (Phase 1.8)
	// -------------------------------------------------------------------------

	/**
	 * Validates foundation access and renders the edit form.
	 *
	 * @param object $collaborator Validated collaborator row.
	 * @param string $token        Sanitized token string.
	 * @param int    $foundation_id Post ID to edit.
	 * @return void Never returns — always exits.
	 */
	private function render_edit_form( object $collaborator, string $token, int $foundation_id ): void {
		// Check collaborator is assigned to this foundation.
		$assigned_ids = ECFI_CFW_Assignment::get_foundation_ids_for_collaborator( (int) $collaborator->id );
		if ( ! in_array( $foundation_id, $assigned_ids, true ) ) {
			$this->render_error( __( 'You do not have permission to edit this foundation.', 'ecfi-cf-workflow' ) );
		}

		// Check post exists and is the right type.
		$post = get_post( $foundation_id );
		if ( ! $post || 'community-foundation' !== $post->post_type || 'publish' !== $post->post_status ) {
			$this->render_error( __( 'This foundation could not be found.', 'ecfi-cf-workflow' ) );
		}

		$page_message = sanitize_key( $_GET['ecfi_msg'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include ECFI_CF_WORKFLOW_DIR . 'public/views/edit-form.php';
		exit;
	}

	// -------------------------------------------------------------------------
	// Form submission handler (Phase 1.9)
	// -------------------------------------------------------------------------

	/**
	 * Handles POST form submission. Always redirects (PRG) and exits.
	 *
	 * @param object $collaborator Validated collaborator row.
	 * @param string $token        Sanitized token string.
	 * @return void Never returns — always exits.
	 */
	private function handle_form_submission( object $collaborator, string $token ): void {
		// Verify nonce.
		if ( ! wp_verify_nonce( $_POST['ecfi_nonce'] ?? '', 'ecfi_cfw_submit_changes' ) ) {
			$this->render_error( __( 'Security check failed. Please go back and try again.', 'ecfi-cf-workflow' ) );
		}

		$foundation_id = (int) ( $_POST['ecfi_foundation'] ?? 0 );
		if ( $foundation_id <= 0 ) {
			wp_redirect( home_url( '/?ecfi_token=' . rawurlencode( $token ) ) );
			exit;
		}

		// Re-validate assignment.
		$assigned_ids = ECFI_CFW_Assignment::get_foundation_ids_for_collaborator( (int) $collaborator->id );
		if ( ! in_array( $foundation_id, $assigned_ids, true ) ) {
			$this->render_error( __( 'You do not have permission to edit this foundation.', 'ecfi-cf-workflow' ) );
		}

		// Re-validate post.
		$post = get_post( $foundation_id );
		if ( ! $post || 'community-foundation' !== $post->post_type ) {
			$this->render_error( __( 'This foundation could not be found.', 'ecfi-cf-workflow' ) );
		}

		$submission_id  = wp_generate_uuid4();
		$inserted_count = 0;

		foreach ( self::get_editable_fields() as $field ) {
			$field_name = $field['name'];
			$field_type = $field['type'];

			// Current (old) value.
			if ( 'taxonomy' === $field_type ) {
				$terms     = wp_get_object_terms( $foundation_id, $field_name, array( 'fields' => 'slugs' ) );
				$old_value = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? (string) $terms[0] : '';
			} else {
				$old_value = (string) get_field( $field_name, $foundation_id );
			}

			// Submitted (new) value.
			$new_value = self::sanitize_field(
				(string) ( $_POST[ $field_name ] ?? '' ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$field['sanitize']
			);

			// For taxonomy fields, reject slugs that don't exist — prevents new terms being created.
			if ( 'taxonomy' === $field_type && '' !== $new_value ) {
				$term = get_term_by( 'slug', $new_value, $field_name );
				if ( ! $term || is_wp_error( $term ) ) {
					error_log( 'ECFI: invalid taxonomy slug submitted: ' . $new_value . ' for taxonomy: ' . $field_name );
					continue;
				}
			}

			if ( $new_value === $old_value ) {
				continue; // No change — skip.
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
		}

		// No changes detected.
		if ( 0 === $inserted_count ) {
			wp_redirect(
				home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token )
				. '&ecfi_foundation=' . $foundation_id . '&ecfi_msg=no_changes'
			);
			exit;
		}

		ECFI_CFW_Collaborator::mark_submitted( (int) $collaborator->id );

		// Log the submission.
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
					)
				),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		ECFI_CFW_Mailer::send_submission_notification(
			(int) $collaborator->id,
			$foundation_id,
			$submission_id,
			$inserted_count,
			false
		);

		// Collaborator confirmation. Full Form has no rejected-field granularity
		// (out of scope to add), so $rejected is always empty. organisation-type
		// is excluded from the diff: this template has no input for it, so it is
		// always submitted as '' — for a foundation whose real org-type is
		// non-empty that reads as a genuine change above, which it isn't.
		ECFI_CFW_Mailer::send_collaborator_confirmation(
			(int) $collaborator->id,
			$foundation_id,
			$submission_id,
			array(),
			array( 'organisation-type' )
		);

		// PRG: redirect to landing page with success flag.
		wp_redirect( home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) . '&ecfi_submitted=1' );
		exit;
	}

	// -------------------------------------------------------------------------
	// New foundation form renderer (Phase 1 Item 3)
	// -------------------------------------------------------------------------

	/**
	 * Renders the Add New Foundation form.
	 *
	 * @param object $collaborator Validated collaborator row.
	 * @param string $token        Sanitized token string.
	 * @return void Never returns — always exits.
	 */
	private function render_new_foundation_form( object $collaborator, string $token ): void {
		$country_taxonomy = ECFI_CFW_Assignment::country_taxonomy();
		$countries        = get_terms( array( 'taxonomy' => $country_taxonomy, 'orderby' => 'name', 'hide_empty' => false ) );
		$org_types        = get_terms( array( 'taxonomy' => 'organisation-type', 'hide_empty' => false, 'orderby' => 'name' ) );
		$org_statuses     = get_terms( array( 'taxonomy' => 'organisation-status', 'hide_empty' => false, 'orderby' => 'name' ) );
		$page_error       = sanitize_key( $_GET['ecfi_error'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include ECFI_CF_WORKFLOW_DIR . 'public/views/new-foundation-form.php';
		exit;
	}

	// -------------------------------------------------------------------------
	// New foundation submission handler (Phase 1 Item 3)
	// -------------------------------------------------------------------------

	/**
	 * Handles POST submission for a new foundation proposal.
	 *
	 * Always redirects (PRG) and exits.
	 *
	 * @param object $collaborator Validated collaborator row.
	 * @param string $token        Sanitized token string.
	 * @return void Never returns — always exits.
	 */
	private function handle_new_foundation_submission( object $collaborator, string $token ): void {
		if ( ! wp_verify_nonce( $_POST['ecfi_nonce'] ?? '', 'ecfi_cfw_new_foundation' ) ) {
			$this->render_error( __( 'Security check failed. Please go back and try again.', 'ecfi-cf-workflow' ) );
		}

		$official_name    = sanitize_text_field( $_POST['cf_official_name'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$country_taxonomy = ECFI_CFW_Assignment::country_taxonomy();
		$country_slug     = sanitize_key( $_POST[ $country_taxonomy ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$org_type_slug    = sanitize_key( $_POST['organisation-type'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		// Validate required fields.
		if ( '' === $official_name || '' === $country_slug ) {
			wp_redirect(
				home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token )
				. '&ecfi_action=new_foundation&ecfi_error=missing_required'
			);
			exit;
		}

		// Validate country term exists.
		if ( ! get_term_by( 'slug', $country_slug, $country_taxonomy ) ) {
			wp_redirect(
				home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token )
				. '&ecfi_action=new_foundation&ecfi_error=missing_required'
			);
			exit;
		}

		// Create draft foundation post.
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'community-foundation',
				'post_title'  => $official_name,
				'post_status' => 'draft',
				'post_author' => 1,
			)
		);

		if ( is_wp_error( $post_id ) || 0 === $post_id ) {
			$this->render_error( __( 'Could not create foundation. Please try again.', 'ecfi-cf-workflow' ) );
		}

		$submission_id  = wp_generate_uuid4();
		$inserted_count = 0;

		foreach ( self::get_new_foundation_fields() as $field ) {
			$field_name = '__country__' === $field['name'] ? $country_taxonomy : $field['name'];

			$raw_value = (string) ( $_POST[ $field_name ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$new_value = self::sanitize_field( $raw_value, $field['sanitize'] );

			if ( '' === $new_value ) {
				continue;
			}

			$row_id = ECFI_CFW_Pending_Changes::insert(
				array(
					'collaborator_id' => (int) $collaborator->id,
					'foundation_id'   => $post_id,
					'submission_id'   => $submission_id,
					'field_name'      => $field_name,
					'field_type'      => $field['type'],
					'old_value'       => '',
					'new_value'       => $new_value,
					'submitted_at'    => current_time( 'mysql' ),
				)
			);

			if ( false !== $row_id ) {
				$inserted_count++;
			}
		}

		ECFI_CFW_Collaborator::mark_submitted( (int) $collaborator->id );

		// Audit log (collaborator actor).
		global $wpdb;
		$wpdb->insert(
			ECFI_CFW_Database::get_table_name( 'audit_log' ),
			array(
				'action'      => 'foundation.new_proposed',
				'actor_type'  => 'collaborator',
				'actor_id'    => (int) $collaborator->id,
				'actor_name'  => $collaborator->name,
				'target_type' => 'foundation',
				'target_id'   => $post_id,
				'details'     => wp_json_encode(
					array(
						'submission_id'   => $submission_id,
						'foundation_name' => $official_name,
						'field_count'     => $inserted_count,
					)
				),
				'occurred_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		// Email notification (only available after feature/email-notifications is merged).
		if ( class_exists( 'ECFI_CFW_Mailer' ) ) {
			ECFI_CFW_Mailer::send_submission_notification(
				(int) $collaborator->id,
				$post_id,
				$submission_id,
				$inserted_count,
				true
			);

			ECFI_CFW_Mailer::send_new_foundation_confirmation( (int) $collaborator->id, $post_id );
		}

		wp_redirect( home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) . '&ecfi_new_foundation=1' );
		exit;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Renders the error page and exits. Never returns.
	 *
	 * @param string $error_message Human-readable error shown to the visitor.
	 * @return void
	 */
	private function render_error( string $error_message ): void {
		include ECFI_CF_WORKFLOW_DIR . 'public/views/error-page.php';
		exit;
	}

	/**
	 * Returns the fields collected when proposing a new foundation.
	 *
	 * '__country__' is a sentinel replaced at runtime with country_taxonomy().
	 *
	 * @return array<array{name:string,type:string,sanitize:string}>
	 */
	private static function get_new_foundation_fields(): array {
		return array(
			array( 'name' => 'post_title',          'type' => 'post_field', 'sanitize' => 'text' ),
			array( 'name' => 'cf_official_name',    'type' => 'acf',        'sanitize' => 'text' ),
			array( 'name' => '__country__',         'type' => 'taxonomy',   'sanitize' => 'key'  ),
			array( 'name' => 'organisation-type',   'type' => 'taxonomy',   'sanitize' => 'key'  ),
			array( 'name' => 'cf_name_in_english',  'type' => 'acf',        'sanitize' => 'text' ),
			array( 'name' => 'year_of_foundation',  'type' => 'acf',        'sanitize' => 'year' ),
			array( 'name' => 'organisation-status', 'type' => 'taxonomy',   'sanitize' => 'key'  ),
			array( 'name' => 'cf_street_address',   'type' => 'acf',        'sanitize' => 'text' ),
			array( 'name' => 'cf_address_extra',    'type' => 'acf',        'sanitize' => 'text' ),
			array( 'name' => 'cf_postal_code',      'type' => 'acf',        'sanitize' => 'text' ),
			array( 'name' => 'cf_city',             'type' => 'acf',        'sanitize' => 'text' ),
			array( 'name' => 'contact_email',       'type' => 'acf',        'sanitize' => 'email' ),
			array( 'name' => 'cf_website',          'type' => 'acf',        'sanitize' => 'url'  ),
			array( 'name' => 'cf_facebook',         'type' => 'acf',        'sanitize' => 'url'  ),
			array( 'name' => 'cf_linkedin',         'type' => 'acf',        'sanitize' => 'url'  ),
			array( 'name' => 'cf_x',                'type' => 'acf',        'sanitize' => 'url'  ),
			array( 'name' => 'cf_youtube',          'type' => 'acf',        'sanitize' => 'url'  ),
			array( 'name' => 'cf_instagram',        'type' => 'acf',        'sanitize' => 'url'  ),
			array( 'name' => 'vk',                  'type' => 'acf',        'sanitize' => 'url'  ),
		);
	}

	/**
	 * Returns the canonical list of fields collaborators may propose changes for.
	 *
	 * @return array<array{name:string,type:string,sanitize:string}>
	 */
	private static function get_editable_fields(): array {
		return array(
			// Section 1: Basic Information
			array( 'name' => 'cf_official_name',    'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'cf_name_in_english',  'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'year_of_foundation',  'type' => 'acf',      'sanitize' => 'year' ),
			array( 'name' => 'organisation-type',   'type' => 'taxonomy', 'sanitize' => 'key' ),
			array( 'name' => 'organisation-status', 'type' => 'taxonomy', 'sanitize' => 'key' ),
			// Section 2: Location
			array( 'name' => 'cf_street_address',   'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'cf_address_extra',    'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'cf_postal_code',      'type' => 'acf',      'sanitize' => 'text' ),
			array( 'name' => 'cf_city',             'type' => 'acf',      'sanitize' => 'text' ),
			// Section 3: Contact & Web
			array( 'name' => 'contact_email',       'type' => 'acf',      'sanitize' => 'email' ),
			array( 'name' => 'cf_website',          'type' => 'acf',      'sanitize' => 'url' ),
			// Section 4: Social Media
			array( 'name' => 'cf_facebook',         'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_linkedin',         'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_x',                'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_youtube',          'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'cf_instagram',        'type' => 'acf',      'sanitize' => 'url' ),
			array( 'name' => 'vk',                  'type' => 'acf',      'sanitize' => 'url' ),
		);
	}

	/**
	 * Sanitizes a submitted field value according to its declared type.
	 *
	 * @param string $raw  Raw value from $_POST.
	 * @param string $type One of: text, email, url, key, year.
	 * @return string Sanitized value.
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
