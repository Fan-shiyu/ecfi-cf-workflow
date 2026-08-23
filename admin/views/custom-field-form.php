<?php
/**
 * Add/Edit custom field form template.
 *
 * Available variables:
 *   $field  stdClass|null — populated row for edit mode, null for add mode.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$is_edit = $field !== null;
$title   = $is_edit
	? __( 'Edit Custom Field', 'ecfi-cf-workflow' )
	: __( 'Add Custom Field', 'ecfi-cf-workflow' );

$current_type = $is_edit ? $field->field_type : ( sanitize_key( $_GET['type'] ?? '' ) ?: 'text' );
$options_text = '';

if ( $is_edit && 'dropdown' === $field->field_type ) {
	$options      = json_decode( (string) $field->options, true ) ?: array();
	$options_text = implode( "\n", $options );
}
?>
<div class="wrap">
	<h1><?php echo esc_html( $title ); ?></h1>

	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecfi-cfw-custom-fields' ) ); ?>">
			&larr; <?php esc_html_e( 'Back to Custom Fields', 'ecfi-cf-workflow' ); ?>
		</a>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=ecfi-cfw-custom-fields' ) ); ?>">
		<?php wp_nonce_field( 'ecfi_cfw_custom_field_form' ); ?>
		<input type="hidden" name="action" value="save_custom_field">
		<input type="hidden" name="field_id" value="<?php echo $is_edit ? absint( $field->id ) : 0; ?>">

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="ecfi-label">
						<?php esc_html_e( 'Label', 'ecfi-cf-workflow' ); ?>
						<span class="required" aria-hidden="true">*</span>
					</label>
				</th>
				<td>
					<input
						type="text"
						id="ecfi-label"
						name="label"
						class="regular-text"
						value="<?php echo $is_edit ? esc_attr( $field->label ) : ''; ?>"
						required
					>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Type', 'ecfi-cf-workflow' ); ?></th>
				<td>
					<?php foreach ( array( 'text' => __( 'Text', 'ecfi-cf-workflow' ), 'number' => __( 'Number', 'ecfi-cf-workflow' ), 'dropdown' => __( 'Dropdown', 'ecfi-cf-workflow' ) ) as $type_key => $type_label ) : ?>
						<label style="margin-right: 16px;">
							<input
								type="radio"
								name="field_type"
								value="<?php echo esc_attr( $type_key ); ?>"
								class="ecfi-field-type-radio"
								<?php checked( $current_type, $type_key ); ?>
								<?php disabled( $is_edit ); ?>
							>
							<?php echo esc_html( $type_label ); ?>
						</label>
					<?php endforeach; ?>

					<?php if ( $is_edit ) : ?>
						<p class="description">
							<?php esc_html_e( 'Type cannot be changed after creation — delete and recreate this field if you need a different type.', 'ecfi-cf-workflow' ); ?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr class="ecfi-field-options-row" style="<?php echo 'dropdown' === $current_type ? '' : 'display:none;'; ?>">
				<th scope="row">
					<label for="ecfi-options"><?php esc_html_e( 'Options', 'ecfi-cf-workflow' ); ?></label>
				</th>
				<td>
					<textarea
						id="ecfi-options"
						name="options"
						class="large-text"
						rows="6"
						placeholder="<?php esc_attr_e( 'One option per line', 'ecfi-cf-workflow' ); ?>"
					><?php echo esc_textarea( $options_text ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'One option per line. Existing options can only be removed if no foundations currently use them.', 'ecfi-cf-workflow' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php
		submit_button(
			$is_edit
				? __( 'Update Custom Field', 'ecfi-cf-workflow' )
				: __( 'Add Custom Field', 'ecfi-cf-workflow' )
		);
		?>
	</form>
</div>
<?php if ( ! $is_edit ) : ?>
<script>
( function () {
	var radios     = document.querySelectorAll( '.ecfi-field-type-radio' );
	var optionsRow = document.querySelector( '.ecfi-field-options-row' );

	function toggleOptions() {
		var selected = document.querySelector( '.ecfi-field-type-radio:checked' );
		optionsRow.style.display = selected && selected.value === 'dropdown' ? '' : 'none';
	}

	radios.forEach( function ( radio ) {
		radio.addEventListener( 'change', toggleOptions );
	} );
} )();
</script>
<?php endif; ?>
