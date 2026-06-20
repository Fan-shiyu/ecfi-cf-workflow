<?php
/**
 * Pending changes review dashboard template.
 *
 * Available variables:
 *   $table  ECFI_CFW_Pending_Changes_List_Table - prepared list table.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$reviewed_action = sanitize_key( $_GET['ecfi_reviewed'] ?? '' );
$reviewed_count  = absint( $_GET['ecfi_count'] ?? 0 );
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Review Changes', 'ecfi-cf-workflow' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( $reviewed_action && $reviewed_count > 0 ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of changes, 2: review action */
						_n( '%1$d change %2$s.', '%1$d changes %2$s.', $reviewed_count, 'ecfi-cf-workflow' ),
						$reviewed_count,
						'approved' === $reviewed_action ? __( 'approved', 'ecfi-cf-workflow' ) : __( 'rejected', 'ecfi-cf-workflow' )
					)
				);
				?>
			</p>
		</div>
	<?php elseif ( $reviewed_action ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'No changes were updated. The selected rows may have already been reviewed.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post">
		<input type="hidden" name="page" value="ecfi-cfw-review">
		<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( $_GET['status'] ?? 'pending' ) ); ?>">
		<?php
		$table->views();
		$table->display();
		?>
	</form>
</div>
