<?php
/**
 * Assigned Foundations section — included inside the collaborator edit form.
 *
 * Available variables (from collaborator-form.php scope):
 *   $collaborator  stdClass  The collaborator row being edited.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$collaborator_id  = absint( $collaborator->id );
$assignment_count = ECFI_CFW_Assignment::count_for_collaborator( $collaborator_id );
$assignments      = ECFI_CFW_Assignment::get_for_collaborator( $collaborator_id );

// Country terms, alphabetical, with counts.
$country_terms = get_terms(
	array(
		'taxonomy'   => ECFI_CFW_Assignment::country_taxonomy(),
		'hide_empty' => false,
		'orderby'    => 'name',
		'order'      => 'ASC',
	)
);
?>

<div class="ecfi-cfw-assignments-section" data-collaborator-id="<?php echo $collaborator_id; ?>">

	<h2><?php esc_html_e( 'Assigned Foundations', 'ecfi-cf-workflow' ); ?></h2>

	<p class="ecfi-cfw-assignment-count">
		<span id="ecfi-cfw-foundation-count"><?php echo absint( $assignment_count ); ?></span>
		<?php esc_html_e( 'foundations currently assigned', 'ecfi-cf-workflow' ); ?>
	</p>

	<hr>

	<?php /* ---- A: Bulk assign by country ---- */ ?>
	<div class="ecfi-cfw-assignment-subsection">
		<h3><?php esc_html_e( 'Assign by Country', 'ecfi-cf-workflow' ); ?></h3>
		<div class="ecfi-cfw-country-assign-row">
			<select id="ecfi-cfw-country-select">
				<option value=""><?php esc_html_e( 'Select a country to bulk-assign…', 'ecfi-cf-workflow' ); ?></option>
				<?php if ( ! is_wp_error( $country_terms ) && ! empty( $country_terms ) ) : ?>
					<?php foreach ( $country_terms as $term ) : ?>
						<option value="<?php echo esc_attr( $term->slug ); ?>">
							<?php echo esc_html( $term->name ); ?>
							(<?php echo absint( $term->count ); ?>)
						</option>
					<?php endforeach; ?>
				<?php endif; ?>
			</select>
			<button type="button" class="button button-secondary" id="ecfi-cfw-bulk-assign-btn">
				<?php esc_html_e( 'Assign All', 'ecfi-cf-workflow' ); ?>
			</button>
		</div>
		<p class="description">
			<?php esc_html_e( 'Foundations already assigned will be skipped.', 'ecfi-cf-workflow' ); ?>
		</p>
	</div>

	<?php /* ---- B: Individual foundation search ---- */ ?>
	<div class="ecfi-cfw-assignment-subsection">
		<h3><?php esc_html_e( 'Add Individual Foundation', 'ecfi-cf-workflow' ); ?></h3>
		<div class="ecfi-cfw-search-wrapper">
			<input
				type="text"
				id="ecfi-cfw-foundation-search"
				class="regular-text"
				placeholder="<?php esc_attr_e( 'Search foundations by name…', 'ecfi-cf-workflow' ); ?>"
				autocomplete="off"
			>
			<div id="ecfi-cfw-search-dropdown" class="ecfi-cfw-search-dropdown" hidden></div>
		</div>
	</div>

	<?php /* ---- C: Currently assigned list ---- */ ?>
	<div class="ecfi-cfw-assignment-subsection">
		<h3><?php esc_html_e( 'Currently Assigned', 'ecfi-cf-workflow' ); ?></h3>

		<ul id="ecfi-cfw-assignment-list" class="ecfi-cfw-assignment-list">
			<?php if ( empty( $assignments ) ) : ?>
				<li class="ecfi-cfw-assignment-empty">
					<em><?php esc_html_e( 'No foundations assigned yet. Use the options above to add some.', 'ecfi-cf-workflow' ); ?></em>
				</li>
			<?php else : ?>
				<?php foreach ( $assignments as $a ) : ?>
					<?php
					$edit_url   = get_edit_post_link( $a['foundation_id'] ) ?: '#';
					$meta_parts = array_filter( array( $a['country'], $a['city'] ) );
					$meta       = implode( ', ', $meta_parts );
					?>
					<li class="ecfi-cfw-assignment-row" data-foundation-id="<?php echo absint( $a['foundation_id'] ); ?>">
						<span class="ecfi-cfw-assignment-title">
							<a href="<?php echo esc_url( $edit_url ); ?>" target="_blank">
								<?php echo esc_html( $a['title'] ); ?>
							</a>
						</span>
						<?php if ( $meta ) : ?>
							<span class="ecfi-cfw-assignment-meta"><?php echo esc_html( $meta ); ?></span>
						<?php endif; ?>
						<button
							type="button"
							class="button-link ecfi-cfw-unassign-btn"
							data-foundation-id="<?php echo absint( $a['foundation_id'] ); ?>"
							data-foundation-title="<?php echo esc_attr( $a['title'] ); ?>"
						>&#x2715; <?php esc_html_e( 'Remove', 'ecfi-cf-workflow' ); ?></button>
					</li>
				<?php endforeach; ?>
			<?php endif; ?>
		</ul>

		<div class="ecfi-cfw-assignment-footer"<?php echo $assignment_count === 0 ? ' style="display:none"' : ''; ?> id="ecfi-cfw-unassign-all-wrapper">
			<button type="button" class="button-link button-link-delete" id="ecfi-cfw-unassign-all-btn">
				<?php esc_html_e( 'Remove All Assignments', 'ecfi-cf-workflow' ); ?>
			</button>
		</div>
	</div>

	<?php /* JS-driven notice placeholder */ ?>
	<div id="ecfi-cfw-assignment-notice" class="notice" style="display:none;margin-top:10px;"></div>

</div>
