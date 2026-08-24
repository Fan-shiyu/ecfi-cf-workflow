<?php
/**
 * AJAX handlers for foundation assignment operations.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles all wp_ajax_ecfi_cfw_* endpoints related to foundation assignments.
 */
class ECFI_CFW_Assignment_Ajax {

	/**
	 * Registers all assignment AJAX action hooks.
	 *
	 * Must be called before any is_admin() guard so it fires on admin-ajax.php requests.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		$actions = array(
			'ecfi_cfw_search_foundations',
			'ecfi_cfw_assign_foundation',
			'ecfi_cfw_unassign_foundation',
			'ecfi_cfw_bulk_assign_country',
			'ecfi_cfw_unassign_all',
		);

		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( static::class, 'handle_' . $action ) );
		}
	}

	// -------------------------------------------------------------------------
	// AJAX handlers
	// -------------------------------------------------------------------------

	/**
	 * Searches community-foundation posts by title, excluding already-assigned ones.
	 *
	 * GET: query, collaborator_id, nonce
	 *
	 * @return void
	 */
	public static function handle_ecfi_cfw_search_foundations(): void {
		self::verify_request();

		$query           = sanitize_text_field( wp_unslash( $_GET['query'] ?? '' ) );
		$collaborator_id = absint( $_GET['collaborator_id'] ?? 0 );

		if ( strlen( $query ) < 2 ) {
			wp_send_json_success( array() );
		}

		$exclude = ECFI_CFW_Assignment::get_foundation_ids_for_collaborator( $collaborator_id );
		$results = ECFI_CFW_Assignment::search_foundations( $query, $exclude, 20 );

		wp_send_json_success( $results );
	}

	/**
	 * Assigns a single foundation to a collaborator.
	 *
	 * POST: collaborator_id, foundation_id, nonce
	 *
	 * @return void
	 */
	public static function handle_ecfi_cfw_assign_foundation(): void {
		self::verify_request();

		$collaborator_id = absint( $_POST['collaborator_id'] ?? 0 );
		$foundation_id   = absint( $_POST['foundation_id'] ?? 0 );

		if ( ! $collaborator_id || ! $foundation_id ) {
			wp_send_json_error( array( 'message' => 'Invalid IDs.' ), 400 );
		}

		$ok = ECFI_CFW_Assignment::assign( $collaborator_id, $foundation_id, get_current_user_id() );

		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => 'Already assigned or could not save.' ) );
		}

		$foundation = self::get_foundation_data( $foundation_id );
		$new_count  = ECFI_CFW_Assignment::count_for_collaborator( $collaborator_id );

		wp_send_json_success(
			array(
				'new_count' => $new_count,
				'html_row'  => self::render_assignment_row( $foundation ),
			)
		);
	}

	/**
	 * Removes a single foundation assignment.
	 *
	 * POST: collaborator_id, foundation_id, nonce
	 *
	 * @return void
	 */
	public static function handle_ecfi_cfw_unassign_foundation(): void {
		self::verify_request();

		$collaborator_id = absint( $_POST['collaborator_id'] ?? 0 );
		$foundation_id   = absint( $_POST['foundation_id'] ?? 0 );

		ECFI_CFW_Assignment::unassign( $collaborator_id, $foundation_id );

		$new_count = ECFI_CFW_Assignment::count_for_collaborator( $collaborator_id );

		wp_send_json_success( array( 'new_count' => $new_count ) );
	}

	/**
	 * Bulk-assigns all foundations from a given country to a collaborator.
	 *
	 * POST: collaborator_id, country_slug, nonce
	 *
	 * @return void
	 */
	public static function handle_ecfi_cfw_bulk_assign_country(): void {
		self::verify_request();

		$collaborator_id = absint( $_POST['collaborator_id'] ?? 0 );
		$country_slug    = sanitize_key( $_POST['country_slug'] ?? '' );

		if ( ! $collaborator_id || ! $country_slug ) {
			wp_send_json_error( array( 'message' => 'Invalid parameters.' ), 400 );
		}

		$foundation_ids = ECFI_CFW_Assignment::get_foundations_by_country( $country_slug );

		if ( empty( $foundation_ids ) ) {
			wp_send_json_error( array( 'message' => 'No foundations found for that country.' ) );
		}

		$result    = ECFI_CFW_Assignment::assign_many( $collaborator_id, $foundation_ids, get_current_user_id() );
		$new_count = ECFI_CFW_Assignment::count_for_collaborator( $collaborator_id );
		$html_list = self::render_assignment_list( $collaborator_id );

		wp_send_json_success(
			array(
				'added'     => $result['added'],
				'skipped'   => $result['skipped'],
				'html_list' => $html_list,
				'new_count' => $new_count,
			)
		);
	}

	/**
	 * Removes all foundation assignments for a collaborator.
	 *
	 * POST: collaborator_id, nonce
	 *
	 * @return void
	 */
	public static function handle_ecfi_cfw_unassign_all(): void {
		self::verify_request();

		$collaborator_id = absint( $_POST['collaborator_id'] ?? 0 );

		if ( ! $collaborator_id ) {
			wp_send_json_error( array( 'message' => 'Invalid collaborator ID.' ), 400 );
		}

		$deleted_count = ECFI_CFW_Assignment::unassign_all( $collaborator_id );

		wp_send_json_success( array( 'deleted_count' => $deleted_count ) );
	}

	// -------------------------------------------------------------------------
	// HTML renderers
	// -------------------------------------------------------------------------

	/**
	 * Renders a single assignment list row.
	 *
	 * @param array{id:int,foundation_id:int,title:string,country:string,city:string} $foundation
	 * @return string HTML for one <li>.
	 */
	public static function render_assignment_row( array $foundation ): string {
		$foundation_id = absint( $foundation['foundation_id'] ?? $foundation['id'] ?? 0 );
		$title         = $foundation['title'] ?? '';
		$country       = $foundation['country'] ?? '';
		$city          = $foundation['city'] ?? '';
		$edit_url      = get_edit_post_link( $foundation_id ) ?: '#';

		$meta_parts = array_filter( array( $country, $city ) );
		$meta       = implode( ', ', $meta_parts );

		ob_start();
		?>
		<li class="ecfi-cfw-assignment-row" data-foundation-id="<?php echo absint( $foundation_id ); ?>">
			<span class="ecfi-cfw-assignment-title">
				<a href="<?php echo esc_url( $edit_url ); ?>" target="_blank"><?php echo esc_html( $title ); ?></a>
			</span>
			<?php if ( $meta ) : ?>
				<span class="ecfi-cfw-assignment-meta"><?php echo esc_html( $meta ); ?></span>
			<?php endif; ?>
			<button
				type="button"
				class="button-link ecfi-cfw-unassign-btn"
				data-foundation-id="<?php echo absint( $foundation_id ); ?>"
				data-foundation-title="<?php echo esc_attr( $title ); ?>"
			>&#x2715; <?php esc_html_e( 'Remove', 'ecfi-cf-workflow' ); ?></button>
		</li>
		<?php
		return ob_get_clean();
	}

	/**
	 * Renders the inner HTML of the assignment list for a collaborator.
	 *
	 * @param int $collaborator_id
	 * @return string HTML for all <li> items (empty string if none).
	 */
	public static function render_assignment_list( int $collaborator_id ): string {
		$assignments = ECFI_CFW_Assignment::get_for_collaborator( $collaborator_id );

		if ( empty( $assignments ) ) {
			ob_start();
			?>
			<li class="ecfi-cfw-assignment-empty">
				<em><?php esc_html_e( 'No foundations assigned yet. Use the options above to add some.', 'ecfi-cf-workflow' ); ?></em>
			</li>
			<?php
			return ob_get_clean();
		}

		$html = '';
		foreach ( $assignments as $foundation ) {
			$html .= self::render_assignment_row( $foundation );
		}
		return $html;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Verifies nonce and capability. Dies on failure.
	 *
	 * @return void
	 */
	private static function verify_request(): void {
		$nonce = $_REQUEST['nonce'] ?? '';
		if ( ! wp_verify_nonce( $nonce, 'ecfi_cfw_assignments' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden.' ), 403 );
		}
	}

	/**
	 * Returns enriched foundation data array for a single post ID.
	 *
	 * @param int $foundation_id
	 * @return array{id:int,foundation_id:int,title:string,country:string,city:string}
	 */
	private static function get_foundation_data( int $foundation_id ): array {
		$terms   = get_the_terms( $foundation_id, ECFI_CFW_Assignment::country_taxonomy() );
		$country = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';

		$city = (string) get_post_meta( $foundation_id, 'city', true );
		if ( '' === $city && function_exists( 'get_field' ) ) {
			$city = (string) get_field( 'city', $foundation_id );
		}

		return array(
			'id'            => $foundation_id,
			'foundation_id' => $foundation_id,
			'title'         => get_the_title( $foundation_id ),
			'country'       => $country,
			'city'          => $city,
		);
	}
}
