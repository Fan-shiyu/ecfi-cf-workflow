<?php
/**
 * Public-facing controller: handles tokenised collaborator landing pages.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Intercepts requests carrying an ecfi_token query var and renders the
 * appropriate collaborator landing page or error page.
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
	 * Registers ecfi_token as a recognised WordPress query variable.
	 *
	 * @param string[] $vars Existing registered query vars.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'ecfi_token';
		return $vars;
	}

	/**
	 * Fires on template_redirect. If ecfi_token is present, validates the token
	 * and renders either the landing page or the error page, then exits.
	 *
	 * @return void
	 */
	public function maybe_handle_token(): void {
		$raw_token = get_query_var( 'ecfi_token', '' );

		if ( '' === $raw_token ) {
			return;
		}

		// TODO: add rate limiting before production.
		$token = sanitize_text_field( $raw_token );

		// get_by_token() uses $wpdb->prepare() internally — safe against injection.
		$collaborator = ECFI_CFW_Collaborator::get_by_token( $token );

		if ( ! $collaborator || 'active' !== $collaborator->status ) {
			include ECFI_CF_WORKFLOW_DIR . 'public/views/error-page.php';
			exit;
		}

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
		usort(
			$assignments,
			static function ( array $a, array $b ): int {
				return strcmp( $a['title'], $b['title'] );
			}
		);

		include ECFI_CF_WORKFLOW_DIR . 'public/views/landing-page.php';
		exit;
	}
}
