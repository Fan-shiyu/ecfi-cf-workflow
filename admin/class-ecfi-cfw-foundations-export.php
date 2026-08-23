<?php
/**
 * Adds an "Export All Foundations" button to the native Community Foundations
 * admin list screen (edit.php?post_type=community-foundation) — downloads a
 * two-sheet xlsx covering every published community-foundation and
 * support-organisation post, regardless of status/visibility.
 *
 * Unlike the Collaborators screen (a custom plugin admin page with its own
 * load-{hook_suffix} action), this hooks into WordPress's native CPT list
 * screen instead, so it uses the native equivalents: restrict_manage_posts
 * for the button, load-edit.php for the pre-output PRG dispatch. Distinct
 * query-arg/nonce-action/transient-prefix strings from the Collaborators
 * screen's identically-shaped flow avoid any collision between the two.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Controller for the "Export All Foundations" button and download flow.
 */
class ECFI_CFW_Foundations_Export {

	private const POST_TYPE = 'community-foundation';

	/**
	 * Registers hooks.
	 */
	public function __construct() {
		add_action( 'restrict_manage_posts', array( $this, 'render_button' ), 10, 2 );
		add_action( 'load-edit.php', array( $this, 'maybe_handle' ) );
		add_action( 'admin_notices', array( $this, 'maybe_render_notice' ) );
	}

	/**
	 * Renders the export button in the list table's filter bar.
	 *
	 * restrict_manage_posts fires for every post type's list screen, so this
	 * must check $post_type itself; it only ever fires with $which === 'top'
	 * in current WP core, but the check is kept as a defensive no-op guard.
	 *
	 * @param string $post_type Current screen's post type.
	 * @param string $which     'top' or 'bottom'.
	 * @return void
	 */
	public function render_button( string $post_type, string $which ): void {
		if ( self::POST_TYPE !== $post_type || 'top' !== $which ) {
			return;
		}

		$url = wp_nonce_url(
			add_query_arg( 'ecfi_action', 'export_all_foundations', $this->list_url() ),
			'ecfi_export_all_foundations'
		);
		?>
		<a href="<?php echo esc_url( $url ); ?>" class="button" style="margin-left: 6px;">
			<?php esc_html_e( 'Export All Foundations', 'ecfi-cf-workflow' ); ?>
		</a>
		<?php
	}

	/**
	 * Dispatches the export/stream GET actions before any admin output is
	 * sent — the load-edit.php equivalent of a custom page's PRG-intercept
	 * load-{hook_suffix} action.
	 *
	 * @return void
	 */
	public function maybe_handle(): void {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$action = sanitize_key( $_GET['ecfi_action'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'export_all_foundations' === $action ) {
			$this->handle_export_all();
		} elseif ( 'stream_foundations_export' === $action ) {
			$this->handle_stream_export();
		}
	}

	/**
	 * Generates the workbook and stashes it for the follow-up download request.
	 *
	 * @return void
	 */
	private function handle_export_all(): void {
		if ( ! $this->can_export() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ecfi-cf-workflow' ) );
		}

		check_admin_referer( 'ecfi_export_all_foundations' );

		$result = ECFI_CFW_Export::generate_all_foundations();

		$key = wp_generate_password( 16, false );
		set_transient( 'ecfi_fdl_' . $key, $result['path'], 120 );

		wp_redirect(
			add_query_arg(
				array(
					'ecfi_fdl'      => $key,
					'ecfi_cf_count' => $result['cf_count'],
					'ecfi_so_count' => $result['so_count'],
					'_wpnonce'      => wp_create_nonce( 'ecfi_fdl_notice' ),
				),
				$this->list_url()
			)
		);
		exit;
	}

	/**
	 * Streams the previously generated xlsx file to the browser.
	 *
	 * @return void
	 */
	private function handle_stream_export(): void {
		if ( ! $this->can_export() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ecfi-cf-workflow' ) );
		}

		$key = sanitize_key( $_GET['ecfi_fdl'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $key ) {
			wp_die( esc_html__( 'Invalid download key.', 'ecfi-cf-workflow' ) );
		}

		check_admin_referer( 'ecfi_fstream_' . $key );

		$path = get_transient( 'ecfi_fdl_' . $key );
		delete_transient( 'ecfi_fdl_' . $key );

		ECFI_CFW_Export::stream(
			(string) $path,
			'ecfi-all-foundations-export-' . wp_date( 'Y-m-d' ) . '.xlsx'
		);
	}

	/**
	 * Renders the post-export success notice and auto-triggers the download,
	 * mirroring the Collaborators screen's identical notice/auto-click pattern.
	 *
	 * @return void
	 */
	public function maybe_render_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (
			! isset( $_GET['ecfi_fdl'], $_GET['_wpnonce'] ) ||
			! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'ecfi_fdl_notice' )
		) {
			return;
		}

		$key      = sanitize_key( $_GET['ecfi_fdl'] );
		$cf_count = absint( $_GET['ecfi_cf_count'] ?? 0 );
		$so_count = absint( $_GET['ecfi_so_count'] ?? 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$dl_url = wp_nonce_url(
			add_query_arg(
				array(
					'ecfi_action' => 'stream_foundations_export',
					'ecfi_fdl'    => $key,
				),
				$this->list_url()
			),
			'ecfi_fstream_' . $key
		);
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: community foundation row count, 2: support organisation row count */
						__( 'Exported %1$d community foundations and %2$d support organisations.', 'ecfi-cf-workflow' ),
						$cf_count,
						$so_count
					)
				);
				?>
			</p>
		</div>
		<a id="ecfi-foundations-auto-dl" href="<?php echo esc_url( $dl_url ); ?>" style="display:none;" aria-hidden="true"></a>
		<script>
		( function () {
			var link = document.getElementById( 'ecfi-foundations-auto-dl' );
			if ( link ) { setTimeout( function () { link.click(); }, 300 ); }
		}() );
		</script>
		<?php
	}

	/**
	 * Capability gate for the export/download actions. Deliberately NOT
	 * manage_options (that gates this plugin's own custom submenu pages) —
	 * this is a native WP screen, so it matches whatever capability already
	 * governs reaching it at all, no more/less permissive. Flagged in the
	 * report as a decision worth Felicity's confirmation, since this CPT is
	 * registered externally (not in this plugin's code) and its exact
	 * capability configuration isn't visible from here.
	 *
	 * @return bool
	 */
	private function can_export(): bool {
		$post_type_object = get_post_type_object( self::POST_TYPE );
		if ( ! $post_type_object ) {
			return false;
		}
		return current_user_can( $post_type_object->cap->edit_posts );
	}

	/**
	 * Returns the canonical URL for the Community Foundations list screen.
	 *
	 * @return string
	 */
	private function list_url(): string {
		return admin_url( 'edit.php?post_type=' . self::POST_TYPE );
	}
}
