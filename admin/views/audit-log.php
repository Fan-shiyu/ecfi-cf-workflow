<?php
/**
 * Audit Log viewer template.
 *
 * Variables in scope (set by ECFI_CFW_Audit_Log_Page::render()):
 *   $entries              array                    Paginated log entries.
 *   $total                int                      Total matching entries.
 *   $paged                int                      Current page number.
 *   $per_page             int                      Entries per page.
 *   $action_filter        string                   Active action slug filter.
 *   $collaborator_filter  int                      Active collaborator filter.
 *   $search               string                   Active search term.
 *   $action_options       array<string,string>     Slug => label map for the action filter dropdown.
 *   $collaborators        object[]                 Distinct collaborator actors.
 *   $controller           ECFI_CFW_Audit_Log_Page  Helper methods.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$total_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
$start       = $total > 0 ? ( $paged - 1 ) * $per_page + 1 : 0;
$end         = min( $paged * $per_page, $total );

$filter_args = array();
if ( $action_filter ) {
	$filter_args['action_filter'] = $action_filter;
}
if ( 0 !== $collaborator_filter ) {
	$filter_args['collaborator_filter'] = $collaborator_filter;
}
if ( $search ) {
	$filter_args['search'] = $search;
}

$has_filters = ! empty( $filter_args );
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Audit Log', 'ecfi-cf-workflow' ); ?></h1>
	<hr class="wp-header-end">

	<form method="get" class="ecfi-cfw-filter-bar">
		<input type="hidden" name="page" value="ecfi-cfw-audit-log">

		<select name="action_filter">
			<option value=""><?php esc_html_e( 'All actions', 'ecfi-cf-workflow' ); ?></option>
			<?php foreach ( $action_options as $slug => $label ) : ?>
				<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $action_filter, $slug ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<select name="collaborator_filter">
			<option value="0"><?php esc_html_e( 'All collaborators', 'ecfi-cf-workflow' ); ?></option>
			<option value="-1" <?php selected( $collaborator_filter, -1 ); ?>><?php esc_html_e( 'Admin actions', 'ecfi-cf-workflow' ); ?></option>
			<?php foreach ( $collaborators as $collab ) : ?>
				<option value="<?php echo absint( $collab->actor_id ); ?>" <?php selected( $collaborator_filter, (int) $collab->actor_id ); ?>>
					<?php echo esc_html( $collab->actor_name ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<input type="search" name="search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search…', 'ecfi-cf-workflow' ); ?>">

		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'ecfi-cf-workflow' ); ?></button>

		<?php if ( $has_filters ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecfi-cfw-audit-log' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Clear', 'ecfi-cf-workflow' ); ?></a>
		<?php endif; ?>
	</form>

	<p class="ecfi-cfw-entry-count">
		<?php
		if ( 0 === $total ) {
			esc_html_e( 'No entries found.', 'ecfi-cf-workflow' );
		} else {
			/* translators: 1: start entry number, 2: end entry number, 3: total entries */
			echo esc_html(
				sprintf(
					__( 'Showing %1$s–%2$s of %3$s entries', 'ecfi-cf-workflow' ),
					number_format_i18n( $start ),
					number_format_i18n( $end ),
					number_format_i18n( $total )
				)
			);
		}
		?>
	</p>

	<table id="ecfi-cfw-audit-log-table" class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col" style="width:14%"><?php esc_html_e( 'Date/Time', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col" style="width:18%"><?php esc_html_e( 'Action', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col" style="width:18%"><?php esc_html_e( 'Who', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col" style="width:20%"><?php esc_html_e( 'What', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Details', 'ecfi-cf-workflow' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $entries ) ) : ?>
				<tr>
					<td colspan="5"><?php esc_html_e( 'No log entries found.', 'ecfi-cf-workflow' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $entries as $entry ) : ?>
					<?php
					$details = json_decode( $entry->details ?: '[]', true );
					if ( ! is_array( $details ) ) {
						$details = array();
					}
					$summary = $controller->get_details_summary( $entry->action, $details );
					?>
					<tr>
						<td><?php echo esc_html( wp_date( 'd M Y H:i', strtotime( $entry->occurred_at ) ) ); ?></td>
						<td><?php echo esc_html( $controller->get_action_label( $entry->action ) ); ?></td>
						<td><?php echo esc_html( $entry->actor_name ?: '—' ); ?></td>
						<td><?php echo esc_html( $controller->get_target_name( $entry ) ); ?></td>
						<td>
							<?php echo esc_html( $summary ); ?>
							<button type="button" class="ecfi-cfw-toggle-btn" aria-expanded="false">&#9658;</button>
						</td>
					</tr>
					<tr class="ecfi-cfw-details-row" hidden>
						<td colspan="5">
							<pre class="ecfi-cfw-json-pre"><?php echo esc_html( json_encode( $details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
		<tfoot>
			<tr>
				<th scope="col"><?php esc_html_e( 'Date/Time', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Action', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Who', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col"><?php esc_html_e( 'What', 'ecfi-cf-workflow' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Details', 'ecfi-cf-workflow' ); ?></th>
			</tr>
		</tfoot>
	</table>

	<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					/* translators: 1: current page, 2: total pages */
					echo esc_html(
						sprintf(
							__( 'Page %1$s of %2$s', 'ecfi-cf-workflow' ),
							number_format_i18n( $paged ),
							number_format_i18n( $total_pages )
						)
					);
					?>
				</span>
				<?php
				echo paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'total'     => $total_pages,
						'current'   => $paged,
						'prev_text' => '&laquo; ' . __( 'Previous', 'ecfi-cf-workflow' ),
						'next_text' => __( 'Next', 'ecfi-cf-workflow' ) . ' &raquo;',
						'add_args'  => $filter_args,
					)
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>
