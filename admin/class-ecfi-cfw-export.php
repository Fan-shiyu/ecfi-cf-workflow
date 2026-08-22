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
