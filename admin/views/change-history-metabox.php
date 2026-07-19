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

/**
 * Converts a taxonomy slug to its human-readable term name.
 * Falls back to the raw slug if no term is found.
 *
 * @param string $slug     Term slug stored in the DB.
 * @param string $taxonomy Taxonomy slug (same as field_name for taxonomy rows).
 * @return string
 */
function ecfi_cfw_term_display( string $slug, string $taxonomy ): string {
	if ( '' === $slug ) {
		return __( '(empty)', 'ecfi-cf-workflow' );
	}
	$term = get_term_by( 'slug', $slug, $taxonomy );
	return ( $term && ! is_wp_error( $term ) ) ? $term->name : $slug;
}

if ( empty( $history ) ) :
	?>
	<p><?php esc_html_e( 'No changes have been submitted for this foundation yet.', 'ecfi-cf-workflow' ); ?></p>
	<?php
	return;
endif;

$field_labels = array(
	'cf_official_name'    => 'Official Name',
	'cf_name_in_english'  => 'Name in English',
	'cf_street_address'   => 'Street Address',
	'cf_address_extra'    => 'Address (Extra)',
	'cf_postal_code'      => 'Postal Code',
	'cf_city'             => 'City',
	'cf_website'          => 'Website',
	'cf_facebook'         => 'Facebook',
	'cf_linkedin'         => 'LinkedIn',
	'cf_x'                => 'X (Twitter)',
	'cf_youtube'          => 'YouTube',
	'cf_instagram'        => 'Instagram',
	'vk'                  => 'VK',
	'contact_email'       => 'Contact Email',
	'year_of_foundation'  => 'Year of Foundation',
	'organisation-status' => 'Organisation Status',
	'organisation-type'   => 'Organisation Type',
	'post_title'          => 'Official Name (title)',
	'countries'           => 'Country',
	'europe-countries'    => 'Country',
);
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
					$label = $field_labels[ $change->field_name ] ?? $change->field_name;
					if ( 'taxonomy' === $change->field_type ) {
						$old_value = ecfi_cfw_term_display( (string) $change->old_value, $change->field_name );
						$new_value = ecfi_cfw_term_display( (string) $change->new_value, $change->field_name );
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
