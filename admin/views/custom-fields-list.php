<?php
/**
 * Manage Custom Fields list view template.
 *
 * Available variables:
 *   $table ECFI_CFW_Custom_Fields_List_Table — already had prepare_items() called.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Manage Custom Fields', 'ecfi-cf-workflow' ); ?></h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecfi-cfw-custom-fields&action=add' ) ); ?>" class="page-title-action">
		<?php esc_html_e( 'Add New', 'ecfi-cf-workflow' ); ?>
	</a>
	<hr class="wp-header-end">

	<p class="description">
		<?php esc_html_e( 'Define custom text, number, or dropdown fields for community foundations.', 'ecfi-cf-workflow' ); ?>
	</p>

	<?php if ( isset( $_GET['ecfi_updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Custom field saved successfully.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'validation' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'Label is required.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'invalid_type' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'Please choose a valid field type.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'dropdown_options_required' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'A dropdown field needs at least one option.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'option_in_use' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p>
				<?php
				printf(
					/* translators: 1: option label, 2: number of foundations currently using it */
					esc_html__( 'Cannot remove the option "%1$s" — %2$d foundation(s) currently use it.', 'ecfi-cf-workflow' ),
					esc_html( rawurldecode( wp_unslash( $_GET['ecfi_option'] ?? '' ) ) ),
					absint( $_GET['ecfi_use_count'] ?? 0 )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'label_reserved' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p>
				<?php
				printf(
					/* translators: %s: the label that was rejected */
					esc_html__( 'A field called "%s" already exists.', 'ecfi-cf-workflow' ),
					esc_html( rawurldecode( wp_unslash( $_GET['ecfi_label'] ?? '' ) ) )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php $table->display(); ?>
</div>
