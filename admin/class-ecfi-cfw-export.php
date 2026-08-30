<?php
/**
 * xlsx export generator for the mail-merge flow.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Generates and streams the mail-merge xlsx export.
 */
class ECFI_CFW_Export {

	/**
	 * Build an xlsx file from the given collaborator IDs and save it to a temp path.
	 *
	 * @param int[] $collaborator_ids Row IDs to export.
	 * @return array { path: string, exported: int, skipped: int }
	 */
	public static function generate( array $collaborator_ids ): array {
		global $wpdb;

		$collaborator_ids = array_filter( array_map( 'intval', $collaborator_ids ) );

		if ( empty( $collaborator_ids ) ) {
			return array( 'path' => '', 'exported' => 0, 'skipped' => 0 );
		}

		$table       = ECFI_CFW_Database::get_table_name( 'collaborators' );
		$placeholder = implode( ',', array_fill( 0, count( $collaborator_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, email, token, invited_at, last_submitted_at FROM `{$table}` WHERE id IN ({$placeholder}) ORDER BY name ASC",
				...$collaborator_ids
			)
		) ?: array();

		$foundation_map = self::fetch_foundation_names( $collaborator_ids );

		$spreadsheet = new Spreadsheet();
		$sheet       = $spreadsheet->getActiveSheet();

		$headers = array(
			'Collaborator Name',
			'Organisation',
			'Email',
			'Personal Token Link',
			'Date Last Invited',
			'Date Last Submitted',
		);
		$sheet->fromArray( $headers, null, 'A1' );

		$data_rows = array();
		$exported  = 0;
		$skipped   = 0;

		foreach ( $rows as $row ) {
			if ( '' === trim( $row->email ) ) {
				++$skipped;
				continue;
			}

			$token_link  = home_url( '/' ) . '?ecfi_token=' . $row->token;
			$org         = $foundation_map[ (int) $row->id ] ?? '';
			$date_format = get_option( 'date_format' );

			$invited_at        = $row->invited_at ? wp_date( $date_format, strtotime( $row->invited_at ) ) : '';
			$last_submitted_at = $row->last_submitted_at ? wp_date( $date_format, strtotime( $row->last_submitted_at ) ) : '';

			$data_rows[] = array( $row->name, $org, $row->email, $token_link, $invited_at, $last_submitted_at );
			++$exported;
		}

		if ( ! empty( $data_rows ) ) {
			$sheet->fromArray( $data_rows, null, 'A2' );
		}

		$tmp_path = tempnam( sys_get_temp_dir(), 'ecfi_export_' );
		$writer   = new Xlsx( $spreadsheet );
		$writer->save( $tmp_path );

		return array( 'path' => $tmp_path, 'exported' => $exported, 'skipped' => $skipped );
	}

	/**
	 * Fetch assigned foundation names for a set of collaborators in one query.
	 *
	 * @param int[] $collaborator_ids
	 * @return array<int,string>  Maps collaborator_id → comma-joined foundation titles.
	 */
	private static function fetch_foundation_names( array $ids ): array {
		global $wpdb;

		if ( empty( $ids ) ) {
			return array();
		}

		$cf_table    = ECFI_CFW_Database::get_table_name( 'collaborator_foundations' );
		$posts_table = $wpdb->posts;
		$placeholder = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT cf.collaborator_id, p.post_title
				FROM `{$cf_table}` cf
				JOIN `{$posts_table}` p ON p.ID = cf.foundation_id AND p.post_status = 'publish'
				WHERE cf.collaborator_id IN ({$placeholder})
				ORDER BY cf.collaborator_id, p.post_title ASC",
				...$ids
			)
		) ?: array();

		$grouped = array();
		foreach ( $results as $r ) {
			$cid = (int) $r->collaborator_id;
			$grouped[ $cid ][] = $r->post_title;
		}

		$map = array();
		foreach ( $grouped as $cid => $titles ) {
			$map[ $cid ] = implode( ', ', $titles );
		}

		return $map;
	}

	/**
	 * Builds a two-sheet workbook — Community Foundations + Support Organisations —
	 * covering every currently-published post of both types. Unlike generate()
	 * (which is scoped to a caller-supplied collaborator ID list and legitimately
	 * skips generation when given none), this always produces a valid workbook,
	 * even if a sheet ends up headers-only.
	 *
	 * @return array { path: string, cf_count: int, so_count: int }
	 */
	public static function generate_all_foundations(): array {
		$spreadsheet = new Spreadsheet();

		$cf_sheet = $spreadsheet->getActiveSheet();
		$cf_sheet->setTitle( 'Community Foundations' );
		$cf_count = self::build_community_foundations_sheet( $cf_sheet );

		$so_sheet = $spreadsheet->createSheet();
		$so_sheet->setTitle( 'Support Organisations' );
		$so_count = self::build_support_organisations_sheet( $so_sheet );

		$tmp_path = tempnam( sys_get_temp_dir(), 'ecfi_export_' );
		$writer   = new Xlsx( $spreadsheet );
		$writer->save( $tmp_path );

		return array( 'path' => $tmp_path, 'cf_count' => $cf_count, 'so_count' => $so_count );
	}

	/**
	 * Writes the Community Foundations sheet. Column order matches Kamil's
	 * reference Excel exactly. Country/CountryISO2/Status/Type/Visibility are
	 * taxonomy-backed (not ACF fields) — resolved via one batched
	 * wp_get_object_terms() call per taxonomy (not per-post lookups, and not
	 * one combined call across all taxonomies — WordPress fails a combined
	 * call entirely if even one taxonomy is invalid, which would otherwise
	 * silently blank unrelated columns too).
	 * "Comments ECFI" has no WordPress equivalent (verified — no matching
	 * field/meta exists anywhere) and is always left blank, not fabricated.
	 *
	 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet
	 * @return int Number of data rows written.
	 */
	private static function build_community_foundations_sheet( $sheet ): int {
		$headers = array(
			'Official name',
			'Name in English',
			'Website',
			'Facebook',
			'Linkedin',
			'X',
			'Youtube',
			'Instagram',
			'VK',
			'Country',
			'CountryISO2',
			'Street',
			'Postal code',
			'City',
			'Year of foundation',
			'Type of organisation',
			'Status',
			'Visibility',
			'Comments ECFI',
			'Email',
		);

		// One header per active custom field, computed fresh on every export
		// run (not cached) so newly-added or soft-deleted fields are always
		// reflected — same ordered list the per-row filter callback below
		// uses, so headers and values can never drift out of sync.
		foreach ( ECFI_CFW_Field_Registry::get_custom_fields() as $custom_field ) {
			$headers[] = $custom_field['label'];
		}

		$sheet->fromArray( $headers, null, 'A1' );

		$posts = get_posts(
			array(
				'post_type'   => 'community-foundation',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		if ( empty( $posts ) ) {
			return 0;
		}

		$post_ids    = wp_list_pluck( $posts, 'ID' );
		$country_tax = ECFI_CFW_Assignment::country_taxonomy();
		$taxonomies  = array( 'organisation-status', 'organisation-type', 'organisation-visibility', $country_tax );

		// One call per taxonomy (not one combined call across all 4) — still
		// one query per taxonomy for every post, not one lookup per post per
		// taxonomy (985 posts × 4 taxonomies would otherwise be ~4,000
		// separate queries), but a single missing/misconfigured taxonomy now
		// only blanks its own column instead of failing the whole batch.
		$term_names       = array(); // [post_id][taxonomy] => term name.
		$country_term_ids = array(); // [post_id] => country term_id (for the ISO2 lookup below).

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$terms = wp_get_object_terms( $post_ids, $taxonomy, array( 'fields' => 'all_with_object_id' ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				$oid = (int) $term->object_id;
				if ( ! isset( $term_names[ $oid ][ $taxonomy ] ) ) {
					$term_names[ $oid ][ $taxonomy ] = $term->name;
					if ( $country_tax === $taxonomy ) {
						$country_term_ids[ $oid ] = (int) $term->term_id;
					}
				}
			}
		}

		// ISO2 map built once across all ~54 country terms, not per row.
		$iso2_by_term_id = array();
		$country_terms   = get_terms( array( 'taxonomy' => $country_tax, 'hide_empty' => false ) );
		if ( ! is_wp_error( $country_terms ) ) {
			foreach ( $country_terms as $ct ) {
				// Genuinely blank (not fabricated) for the handful of terms with
				// no iso2 term-meta — e.g. "UK Dependency - Guernsey/Jersey".
				$iso2_by_term_id[ $ct->term_id ] = (string) get_term_meta( $ct->term_id, 'iso2', true );
			}
		}

		$rows = array();
		foreach ( $posts as $post ) {
			$id  = $post->ID;
			$acf = get_fields( $id ) ?: array();
			$t   = $term_names[ $id ] ?? array();

			$country_name = $t[ $country_tax ] ?? '';
			$iso2         = isset( $country_term_ids[ $id ] ) ? ( $iso2_by_term_id[ $country_term_ids[ $id ] ] ?? '' ) : '';

			$row = array(
				(string) ( $acf['cf_official_name'] ?? '' ),
				(string) ( $acf['cf_name_in_english'] ?? '' ),
				(string) ( $acf['cf_website'] ?? '' ),
				(string) ( $acf['cf_facebook'] ?? '' ),
				(string) ( $acf['cf_linkedin'] ?? '' ),
				(string) ( $acf['cf_x'] ?? '' ),
				(string) ( $acf['cf_youtube'] ?? '' ),
				(string) ( $acf['cf_instagram'] ?? '' ),
				(string) ( $acf['vk'] ?? '' ),
				$country_name,
				$iso2,
				(string) ( $acf['cf_street_address'] ?? '' ),
				(string) ( $acf['cf_postal_code'] ?? '' ),
				(string) ( $acf['cf_city'] ?? '' ),
				(string) ( $acf['year_of_foundation'] ?? '' ),
				$t['organisation-type'] ?? '',
				$t['organisation-status'] ?? '',
				$t['organisation-visibility'] ?? '',
				'', // Comments ECFI — no WordPress equivalent exists; intentionally always blank.
				(string) ( $acf['contact_email'] ?? '' ),
			);

			/**
			 * Extension seam for Item 9's dynamic custom fields. Hooked in
			 * ecfi-cf-workflow.php to ECFI_CFW_Export::get_custom_field_columns(),
			 * which appends one value per active custom field, in the same
			 * order as the headers appended above.
			 *
			 * @param array $extra_columns Column values to append, in display order.
			 * @param int   $foundation_post_id
			 */
			$extra = apply_filters( 'ecfi_cfw_export_additional_columns', array(), $id );

			$rows[] = array_merge( $row, array_values( $extra ) );
		}

		$sheet->fromArray( $rows, null, 'A2' );

		return count( $rows );
	}

	/**
	 * Filter callback for `ecfi_cfw_export_additional_columns` (Item 9) —
	 * appends one value per active custom field, in the same order as the
	 * headers appended in build_community_foundations_sheet(), keyed by
	 * ECFI_CFW_Field_Registry::get_custom_fields() so the two can never
	 * drift out of sync. A foundation with no stored value for a given
	 * field gets a genuinely blank cell (get_value() already returns '')
	 * rather than an error or placeholder.
	 *
	 * @param array $columns       Existing column values (empty by default).
	 * @param int   $foundation_id Community-foundation post ID.
	 * @return array
	 */
	public static function get_custom_field_columns( array $columns, int $foundation_id ): array {
		foreach ( ECFI_CFW_Field_Registry::get_custom_fields() as $field ) {
			$columns[] = ECFI_CFW_Custom_Field_Value::get_value( $foundation_id, $field['name'] );
		}

		return $columns;
	}

	/**
	 * Writes the Support Organisations sheet. Uses this CPT's real field
	 * structure (verified against live data, not assumed) — deliberately
	 * excludes `so_country` and `type_of_support_organisation`, both
	 * structurally broken ACF fields bound to non-functional taxonomy
	 * bindings (save_terms/load_terms disabled) that are confirmed always
	 * empty; real country comes from the shared `countries` taxonomy instead,
	 * same as the Community Foundations sheet.
	 *
	 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet
	 * @return int Number of data rows written.
	 */
	private static function build_support_organisations_sheet( $sheet ): int {
		$headers = array(
			'Official name',
			'Name in English',
			'Website',
			'Facebook',
			'Linkedin',
			'X',
			'Youtube',
			'Instagram',
			'Phone',
			'Email',
			'Country',
			'Street',
			'Address Extra',
			'Postal code',
			'City',
			'Latitude',
			'Longitude',
			'Year of establishment',
			'Description',
			'Logo URL',
			'Qty',
		);
		$sheet->fromArray( $headers, null, 'A1' );

		$posts = get_posts(
			array(
				'post_type'   => 'support-organisation',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		if ( empty( $posts ) ) {
			return 0;
		}

		$post_ids    = wp_list_pluck( $posts, 'ID' );
		$country_tax = ECFI_CFW_Assignment::country_taxonomy();

		$country_names = array();
		$all_terms     = wp_get_object_terms( $post_ids, $country_tax, array( 'fields' => 'all_with_object_id' ) );
		if ( ! is_wp_error( $all_terms ) ) {
			foreach ( $all_terms as $term ) {
				$oid = (int) $term->object_id;
				if ( ! isset( $country_names[ $oid ] ) ) {
					$country_names[ $oid ] = $term->name;
				}
			}
		}

		$rows = array();
		foreach ( $posts as $post ) {
			$id  = $post->ID;
			$acf = get_fields( $id ) ?: array();

			// so_logo's ACF return_format isn't verified in code (never read
			// anywhere else in this plugin) — normalize defensively so an
			// unexpected shape degrades to a blank cell instead of PhpSpreadsheet
			// writing the literal string "Array" into it.
			$logo = $acf['so_logo'] ?? '';
			if ( is_array( $logo ) ) {
				$logo_url = (string) ( $logo['url'] ?? '' );
			} elseif ( is_numeric( $logo ) ) {
				$logo_url = (string) ( wp_get_attachment_url( (int) $logo ) ?: '' );
			} else {
				$logo_url = (string) $logo;
			}

			$description = wp_strip_all_tags( (string) ( $acf['so_description'] ?? '' ) );

			$rows[] = array(
				(string) ( $acf['so_official_name'] ?? '' ),
				(string) ( $acf['so_name_in_english'] ?? '' ),
				(string) ( $acf['so_website'] ?? '' ),
				(string) ( $acf['so_facebook'] ?? '' ),
				(string) ( $acf['so_linkedin'] ?? '' ),
				(string) ( $acf['so_x'] ?? '' ),
				(string) ( $acf['so_youtube'] ?? '' ),
				(string) ( $acf['so_instagram'] ?? '' ),
				(string) ( $acf['so_phone'] ?? '' ),
				(string) ( $acf['so_email'] ?? '' ),
				$country_names[ $id ] ?? '',
				(string) ( $acf['so_street_address'] ?? '' ),
				(string) ( $acf['so_address_extra'] ?? '' ),
				(string) ( $acf['so_postal_code'] ?? '' ),
				(string) ( $acf['so_city'] ?? '' ),
				// Latitude/longitude/year_of_establishment hold confirmed
				// inconsistent real data (e.g. a malformed "41.318.324", or
				// free-text narrative instead of a clean year) — passed through
				// as plain strings, never numeric-cast, since a numeric cast
				// would silently mangle/truncate exactly that kind of value.
				(string) ( $acf['so_latitude'] ?? '' ),
				(string) ( $acf['so_longitude'] ?? '' ),
				(string) ( $acf['year_of_establishment'] ?? '' ),
				$description,
				$logo_url,
				(string) ( $acf['qty'] ?? '' ),
			);
		}

		$sheet->fromArray( $rows, null, 'A2' );

		return count( $rows );
	}

	/**
	 * Stream a temp xlsx file to the browser and exit.
	 *
	 * @param string $temp_path Absolute path to the xlsx file.
	 * @param string $filename  Filename shown in the browser's save dialog.
	 * @return never
	 */
	public static function stream( string $temp_path, string $filename ): never {
		if ( ! file_exists( $temp_path ) ) {
			wp_die( esc_html__( 'Export file not found or expired. Please generate a new export.', 'ecfi-cf-workflow' ) );
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( $filename ) . '"' );
		header( 'Content-Length: ' . filesize( $temp_path ) );
		header( 'Cache-Control: max-age=0, no-store, no-cache, must-revalidate' );
		header( 'Pragma: public' );

		readfile( $temp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		@unlink( $temp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		exit;
	}
}
