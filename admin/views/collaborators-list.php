<?php
/**
 * Collaborators list view template.
 *
 * Available variables:
 *   $table          ECFI_CFW_Collaborators_List_Table — already had prepare_items() called.
 *   $export_all_url string — nonce-signed URL for "Export all for mail merge".
 *   $export_notice  array|null — {exported, skipped, dl_url} when a download is ready.
 *   $bulk_send_notice array|null — {sent, failed, failed_names} after a bulk invitation send.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Collaborators', 'ecfi-cf-workflow' ); ?></h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecfi-cfw-collaborators&action=add' ) ); ?>" class="page-title-action">
		<?php esc_html_e( 'Add New', 'ecfi-cf-workflow' ); ?>
	</a>
	<hr class="wp-header-end">

	<?php if ( isset( $_GET['ecfi_updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Collaborator saved successfully.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'validation' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'Name and email are required fields.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'email_invalid' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'Please enter a valid email address.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'no_selection' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-warning is-dismissible">
			<p><?php esc_html_e( 'Please select at least one collaborator to export.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_error'] ) && 'no_selection_invite' === $_GET['ecfi_error'] ) : ?>
		<div class="notice notice-warning is-dismissible">
			<p><?php esc_html_e( 'Please select at least one collaborator to send an invitation to.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_invite'] ) && 'sent' === $_GET['ecfi_invite'] ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Invitation email sent.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['ecfi_invite'] ) && 'failed' === $_GET['ecfi_invite'] ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'Could not send the invitation email. Please try again.', 'ecfi-cf-workflow' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $bulk_send_notice ) :
		$bs_sent   = $bulk_send_notice['sent'];
		$bs_failed = $bulk_send_notice['failed'];
	?>
		<div class="notice <?php echo esc_attr( $bs_failed > 0 ? 'notice-warning' : 'notice-success' ); ?> is-dismissible">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number sent, 2: total attempted (sent + failed) */
						__( 'Sent %1$d of %2$d invitations.', 'ecfi-cf-workflow' ),
						$bs_sent,
						$bs_sent + $bs_failed
					)
				);
				if ( $bs_failed > 0 ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: 1: number failed, 2: comma-separated list of names */
							__( '%1$d failed: %2$s', 'ecfi-cf-workflow' ),
							$bs_failed,
							implode( ', ', $bulk_send_notice['failed_names'] )
						)
					);
				}
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $export_notice ) :
		$exported = $export_notice['exported'];
		$skipped  = $export_notice['skipped'];
	?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: count of exported collaborators */
						_n( 'Exported %d collaborator.', 'Exported %d collaborators.', $exported, 'ecfi-cf-workflow' ),
						$exported
					)
				);
				if ( $skipped > 0 ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: %d: count of skipped collaborators */
							_n( '%d skipped — missing email address.', '%d skipped — missing email address.', $skipped, 'ecfi-cf-workflow' ),
							$skipped
						)
					);
				}
				?>
			</p>
		</div>

		<a id="ecfi-auto-dl" href="<?php echo esc_url( $export_notice['dl_url'] ); ?>" style="display:none;" aria-hidden="true"></a>
		<script>
		( function () {
			var link = document.getElementById( 'ecfi-auto-dl' );
			if ( link ) { setTimeout( function () { link.click(); }, 300 ); }
		}() );
		</script>
	<?php endif; ?>

	<p style="margin: 12px 0;">
		<a href="<?php echo esc_url( $export_all_url ); ?>" class="button">
			<?php esc_html_e( 'Export all for mail merge', 'ecfi-cf-workflow' ); ?>
		</a>
	</p>

	<form method="post">
		<input type="hidden" name="page" value="ecfi-cfw-collaborators">
		<?php
		$table->views();
		$table->display();
		?>
	</form>
</div>
