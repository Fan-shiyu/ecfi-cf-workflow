<?php
/**
 * Change History metabox template.
 *
 * Variables available from ECFI_CFW_Admin::render_change_history_metabox():
 *   $history  array  Grouped submission history from get_history_for_foundation().
 *   $post     WP_Post  The current community-foundation post.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $history ) ) :
	?>
	<p><?php esc_html_e( 'No changes have been submitted for this foundation yet.', 'ecfi-cf-workflow' ); ?></p>
	<?php
	return;
endif;
?>
<div class="ecfi-cfw-history">
	<?php foreach ( $history as $group ) :
		$overall = $group['overall_status'];
	?>
	<div class="ecfi-cfw-history-group">

		<div class="ecfi-cfw-history-header">
			<span class="ecfi-cfw-history-date">
				<?php echo esc_html( date_i18n( 'j M Y \a\t H:i', strtotime( $group['submitted_at'] ) ) ); ?>
			</span>
			<span class="ecfi-cfw-history-collaborator">
				<?php echo esc_html( $group['collaborator_name'] ?: __( '(unknown)', 'ecfi-cf-workflow' ) ); ?>
			</span>
			<span class="ecfi-cfw-status-badge ecfi-cfw-status-badge--<?php echo esc_attr( $overall ); ?>">
				<?php echo esc_html( strtoupper( $overall ) ); ?>
			</span>
			<?php if ( 'pending' !== $overall && ! empty( $group['reviewed_by_name'] ) ) : ?>
				<span class="ecfi-cfw-history-reviewed">
					<?php
					printf(
						/* translators: 1: reviewer name, 2: review date */
						esc_html__( 'Reviewed by %1$s on %2$s', 'ecfi-cf-workflow' ),
						esc_html( $group['reviewed_by_name'] ),
						esc_html( date_i18n( 'j M Y', strtotime( $group['reviewed_at'] ) ) )
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<table class="ecfi-cfw-history-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Field', 'ecfi-cf-workflow' ); ?></th>
					<th><?php esc_html_e( 'Old value', 'ecfi-cf-workflow' ); ?></th>
					<th><?php esc_html_e( 'New value', 'ecfi-cf-workflow' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $group['changes'] as $change ) :
					$label = ECFI_CFW_Pending_Changes::get_field_label( $change->field_name );
					if ( 'taxonomy' === $change->field_type ) {
						$old_display = ECFI_CFW_Pending_Changes::get_term_display_name( (string) $change->old_value, $change->field_name );
						$new_display = ECFI_CFW_Pending_Changes::get_term_display_name( (string) $change->new_value, $change->field_name );
						$old_value   = '' === $old_display ? __( '(empty)', 'ecfi-cf-workflow' ) : $old_display;
						$new_value   = '' === $new_display ? __( '(empty)', 'ecfi-cf-workflow' ) : $new_display;
					} else {
						$old_value = '' === (string) $change->old_value ? __( '(empty)', 'ecfi-cf-workflow' ) : $change->old_value;
						$new_value = '' === (string) $change->new_value ? __( '(empty)', 'ecfi-cf-workflow' ) : $change->new_value;
					}
				?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<td class="ecfi-cfw-history-old"><?php echo esc_html( $old_value ); ?></td>
						<td class="ecfi-cfw-history-new"><?php echo esc_html( $new_value ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

	</div>
	<?php endforeach; ?>
</div>
