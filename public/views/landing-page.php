<?php
/**
 * Collaborator landing page — shown when a valid ecfi_token is present.
 *
 * Variables available from ECFI_CFW_Public::maybe_handle_token():
 *   $collaborator  stdClass  The authenticated collaborator row.
 *   $assignments   array     Foundation assignments, sorted alphabetically by title.
 *   $token         string    The sanitized token (used to build edit links).
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$count    = count( $assignments );
$has_meta = ! empty( $collaborator->position ) || ! empty( $collaborator->organisation_name );

$meta_parts = array_filter(
	array(
		$collaborator->position          ?? '',
		$collaborator->organisation_name ?? '',
	)
);
$meta_line = implode( ' · ', $meta_parts );
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title>ECFI — Your Foundations</title>
	<style>
		*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

		body {
			font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
			font-size: 16px;
			line-height: 1.5;
			color: #1a1a1a;
			background: #f7f7f7;
			min-height: 100vh;
		}

		.ecfi-page {
			max-width: 700px;
			margin: 0 auto;
			padding: 0 20px 60px;
		}

		/* Header */
		.ecfi-header {
			background: #5B1864;
			color: #fff;
			padding: 20px 0;
			margin: 0 -20px 40px;
			padding-left: 20px;
			padding-right: 20px;
		}

		.ecfi-header-inner {
			max-width: 700px;
			margin: 0 auto;
		}

		.ecfi-site-name {
			font-size: 13px;
			letter-spacing: 0.08em;
			text-transform: uppercase;
			opacity: 0.85;
			margin-bottom: 12px;
		}

		.ecfi-welcome {
			font-size: 26px;
			font-weight: 700;
			margin-bottom: 4px;
		}

		.ecfi-meta {
			font-size: 14px;
			opacity: 0.85;
		}

		/* Content */
		.ecfi-section-title {
			font-size: 13px;
			font-weight: 600;
			text-transform: uppercase;
			letter-spacing: 0.06em;
			color: #5B1864;
			margin-bottom: 14px;
		}

		.ecfi-count {
			font-size: 15px;
			color: #555;
			margin-bottom: 20px;
		}

		/* Search */
		.ecfi-search {
			width: 100%;
			padding: 9px 12px;
			font-size: 15px;
			font-family: inherit;
			border: 1px solid #ccc;
			border-radius: 4px;
			margin-bottom: 16px;
			outline: none;
		}

		.ecfi-search:focus {
			border-color: #5B1864;
			box-shadow: 0 0 0 2px rgba(91, 24, 100, 0.15);
		}

		/* Foundation list */
		.ecfi-foundation-list {
			list-style: none;
			border: 1px solid #e0e0e0;
			border-radius: 5px;
			background: #fff;
			max-height: 480px;
			overflow-y: auto;
		}

		.ecfi-foundation-item {
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 12px;
			padding: 12px 16px;
			border-bottom: 1px solid #f0f0f0;
		}

		.ecfi-foundation-item:last-child {
			border-bottom: none;
		}

		.ecfi-foundation-info {
			flex: 1;
			min-width: 0;
		}

		.ecfi-foundation-name {
			font-weight: 600;
			font-size: 15px;
			display: block;
			white-space: nowrap;
			overflow: hidden;
			text-overflow: ellipsis;
		}

		.ecfi-foundation-location {
			font-size: 13px;
			color: #666;
			margin-top: 2px;
		}

		.ecfi-edit-btn {
			display: inline-block;
			background: #5B1864;
			color: #fff;
			text-decoration: none;
			padding: 5px 12px;
			border-radius: 3px;
			font-size: 13px;
			font-weight: 500;
			white-space: nowrap;
			flex-shrink: 0;
		}

		.ecfi-edit-btn:hover {
			background: #481350;
		}

		.ecfi-no-match {
			padding: 16px;
			color: #666;
			font-style: italic;
			text-align: center;
		}

		/* Empty state */
		.ecfi-empty {
			background: #fff;
			border: 1px solid #e0e0e0;
			border-radius: 5px;
			padding: 32px 24px;
			text-align: center;
			color: #555;
		}

		/* Footer */
		.ecfi-footer {
			margin-top: 48px;
			padding-top: 20px;
			border-top: 1px solid #e0e0e0;
			font-size: 13px;
			color: #888;
			text-align: center;
		}

		.ecfi-footer a {
			color: #5B1864;
			text-decoration: none;
		}

		@media (max-width: 480px) {
			.ecfi-welcome { font-size: 22px; }
			.ecfi-foundation-item { flex-direction: column; align-items: flex-start; gap: 8px; }
		}

		.ecfi-add-foundation-btn {
			display: inline-block;
			border: 1px solid #5B1864;
			color: #5B1864;
			background: #fff;
			text-decoration: none;
			padding: 6px 14px;
			border-radius: 3px;
			font-size: 13px;
			font-weight: 500;
			margin-bottom: 16px;
		}
		.ecfi-add-foundation-btn:hover { background: #f9f4fa; }

		/* Full welcome / instructions panel */
		.ecfi-welcome-panel {
			background: #faf7fb;
			border: 1px solid #e3d9e6;
			border-radius: 5px;
			margin: 0 0 20px;
		}

		.ecfi-welcome-panel-header {
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 12px;
			padding: 10px 16px;
		}

		.ecfi-welcome-panel-title {
			font-size: 13px;
			font-weight: 700;
			text-transform: uppercase;
			letter-spacing: 0.05em;
			color: #5B1864;
		}

		.ecfi-welcome-toggle {
			background: none;
			border: 1px solid #c9b8ce;
			border-radius: 3px;
			color: #5B1864;
			font-size: 12px;
			font-family: inherit;
			font-weight: 600;
			padding: 4px 10px;
			cursor: pointer;
			white-space: nowrap;
		}

		.ecfi-welcome-toggle:hover {
			background: #f0e6f2;
		}

		.ecfi-welcome-panel-body {
			padding: 0 16px 16px;
			font-size: 14px;
			color: #444;
		}

		.ecfi-welcome-panel-body p {
			margin: 0 0 10px;
		}

		.ecfi-welcome-panel-body p:last-child {
			margin-bottom: 0;
		}

		.ecfi-welcome-panel-body a {
			color: #5B1864;
		}

		/* Status-definition help icon + tooltip (shared visual pattern,
		   used both above the Table View column header and in Full Form) */
		.ecfi-help-wrap {
			position: relative;
			display: inline-block;
			margin-left: 4px;
			vertical-align: middle;
		}

		.ecfi-help-icon {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			width: 16px;
			height: 16px;
			border-radius: 50%;
			border: 1px solid #999;
			background: #fff;
			color: #666;
			font-size: 11px;
			font-family: inherit;
			line-height: 1;
			cursor: pointer;
			padding: 0;
		}

		.ecfi-help-icon:hover,
		.ecfi-help-icon:focus {
			border-color: #5B1864;
			color: #5B1864;
		}

		.ecfi-help-tooltip {
			display: none;
			position: absolute;
			z-index: 20;
			top: 22px;
			left: 0;
			width: 260px;
			background: #fff;
			border: 1px solid #d8cad9;
			border-radius: 4px;
			box-shadow: 0 4px 14px rgba(0, 0, 0, 0.15);
			padding: 12px 14px;
			font-size: 12px;
			font-weight: normal;
			text-transform: none;
			letter-spacing: normal;
			line-height: 1.5;
			color: #333;
			white-space: normal;
		}

		.ecfi-help-tooltip p {
			margin: 0 0 8px;
		}

		.ecfi-help-tooltip p:last-child {
			margin-bottom: 0;
		}

		.ecfi-help-wrap:hover .ecfi-help-tooltip,
		.ecfi-help-wrap:focus-within .ecfi-help-tooltip {
			display: block;
		}

		.ecfi-data-note {
			font-size: 13px;
			color: #666;
			margin: 14px 0 0;
			line-height: 1.5;
		}
	</style>
	<link rel="stylesheet" href="<?php echo esc_url( ECFI_CF_WORKFLOW_URL . 'assets/table-view.css' ); ?>?ver=<?php echo esc_attr( ECFI_CF_WORKFLOW_VERSION ); ?>">
</head>
<body>
<div class="ecfi-page">

	<header class="ecfi-header">
		<div class="ecfi-header-inner">
			<p class="ecfi-site-name">Community Foundations</p>
			<h1 class="ecfi-welcome">Welcome, <?php echo esc_html( $collaborator->name ); ?></h1>
			<?php if ( $meta_line ) : ?>
				<p class="ecfi-meta"><?php echo esc_html( $meta_line ); ?></p>
			<?php endif; ?>
		</div>
	</header>

	<main>

		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['ecfi_submitted'] ) && '1' === $_GET['ecfi_submitted'] ) : ?>
			<div style="background:#d4edda;border:1px solid #c3e6cb;color:#155724;padding:14px 18px;border-radius:4px;margin-bottom:24px;font-size:15px;">
				<?php esc_html_e( 'Your changes have been submitted and are waiting for review. Thank you!', 'ecfi-cf-workflow' ); ?>
			</div>
		<?php endif; ?>

		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['ecfi_new_foundation'] ) && '1' === $_GET['ecfi_new_foundation'] ) : ?>
			<div style="background:#d4edda;border:1px solid #c3e6cb;color:#155724;padding:14px 18px;border-radius:4px;margin-bottom:24px;font-size:15px;">
				<?php esc_html_e( 'Your new foundation has been submitted for review. ECFI will add it to the database once approved. You can submit another foundation below.', 'ecfi-cf-workflow' ); ?>
			</div>
		<?php endif; ?>

		<a href="<?php echo esc_url( home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) . '&ecfi_action=new_foundation' ); ?>"
		   class="ecfi-add-foundation-btn">+ Add new community foundation</a>

		<?php if ( $count > 0 ) : ?>

			<p class="ecfi-count">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of foundations */
						_n( '%d foundation assigned to you', '%d foundations assigned to you', $count, 'ecfi-cf-workflow' ),
						$count
					)
				);
				?>
			</p>

			<input
				type="text"
				id="ecfi-search"
				class="ecfi-search"
				placeholder="Filter foundations…"
				autocomplete="off"
				aria-label="Filter foundations"
			>

			<div class="ecfi-view-controls">
				<div class="ecfi-view-toggle">
					<button class="ecfi-view-btn" data-view="table">Table</button>
					<button class="ecfi-view-btn" data-view="card">Card</button>
				</div>
				<div class="ecfi-per-page">
					Show:
					<button class="ecfi-per-page-btn" data-size="25">25</button>
					<button class="ecfi-per-page-btn" data-size="50">50</button>
					<button class="ecfi-per-page-btn" data-size="100">100</button>
				</div>
			</div>

			<div class="ecfi-welcome-panel" id="ecfi-welcome-panel">
				<div class="ecfi-welcome-panel-header">
					<span class="ecfi-welcome-panel-title">Instructions</span>
					<button type="button" class="ecfi-welcome-toggle" id="ecfi-welcome-toggle" aria-expanded="true" aria-controls="ecfi-welcome-panel-body">Hide instructions</button>
				</div>
				<div class="ecfi-welcome-panel-body" id="ecfi-welcome-panel-body">
					<p>Welcome <?php echo esc_html( $collaborator->name ); ?>,</p>
					<p>thank you for taking the time to review and update the information about community foundations and related initiatives in your country.</p>
					<p>You can edit the individual fields and submit each amended record separately. Alternatively, once you have reviewed and amended all records, you can submit everything together by clicking &#8220;Submit all changes&#8221;.</p>
					<p>Scroll to the right to see all available fields. If you have any questions, please contact Kamil at <a href="mailto:kamil@communityfoundations.eu">kamil@communityfoundations.eu</a>.</p>
					<p>Please use the following organisation statuses:</p>
					<p><strong>Active CF:</strong> a community foundation that has been formally registered as a legal entity under the relevant national legislation.</p>
					<p><strong>Potential CF:</strong> an organisation that closely follows the community foundation model or plans to adopt it and should therefore remain on our radar.</p>
					<p><strong>Initiative:</strong> a group working towards establishing a community foundation but not yet formally registered as a legal entity.</p>
					<p><strong>Inactive:</strong> a community foundation or initiative that is no longer operating.</p>
				</div>
			</div>

			<?php include ECFI_CF_WORKFLOW_DIR . 'public/views/table-view.php'; ?>

			<div id="ecfi-card-view">
				<ul class="ecfi-foundation-list" id="ecfi-foundation-list">
					<?php foreach ( $assignments as $a ) :
						$location_parts = array_filter( array( $a['city'] ?? '', $a['country'] ?? '' ) );
						$location       = implode( ', ', $location_parts );
						$edit_url       = home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) . '&ecfi_foundation=' . absint( $a['foundation_id'] );
					?>
						<li
							class="ecfi-foundation-item"
							data-name="<?php echo esc_attr( strtolower( $a['title'] ) ); ?>"
							data-city="<?php echo esc_attr( strtolower( $a['city'] ?? '' ) ); ?>"
						>
							<div class="ecfi-foundation-info">
								<span class="ecfi-foundation-name"><?php echo esc_html( $a['title'] ); ?></span>
								<?php if ( $location ) : ?>
									<div class="ecfi-foundation-location"><?php echo esc_html( $location ); ?></div>
								<?php endif; ?>
							</div>
							<a href="<?php echo esc_url( $edit_url ); ?>" class="ecfi-edit-btn">Edit &rarr;</a>
						</li>
					<?php endforeach; ?>
				</ul>

				<p class="ecfi-no-match" id="ecfi-no-match" hidden>No foundations match your search.</p>
			</div>

			<p class="ecfi-data-note">The organisational information submitted through this form will be used to update ECFI's database, Atlas and Directory and may be published on the ECFI website.</p>

		<?php else : ?>

			<div class="ecfi-empty">
				<p>No foundations have been assigned to you yet.</p>
				<p style="margin-top:8px;font-size:14px;color:#888;">Please contact ECFI if you think this is a mistake.</p>
			</div>

		<?php endif; ?>

	</main>

	<footer class="ecfi-footer">
		<a href="https://www.communityfoundations.eu/">communityfoundations.eu</a>
		&nbsp;&middot;&nbsp;
		<a href="https://communityfoundations.eu/privacy-policy/">Privacy policy</a>
	</footer>

</div>

<?php if ( $count > 0 ) : ?>
<script src="<?php echo esc_url( ECFI_CF_WORKFLOW_URL . 'assets/table-view.js' ); ?>?ver=<?php echo esc_attr( ECFI_CF_WORKFLOW_VERSION ); ?>"></script>
<script>
( function () {
	var searchInput = document.getElementById( 'ecfi-search' );
	var list        = document.getElementById( 'ecfi-foundation-list' );
	var noMatch     = document.getElementById( 'ecfi-no-match' );
	var timer       = null;

	if ( ! searchInput || ! list ) {
		return;
	}

	searchInput.addEventListener( 'input', function () {
		clearTimeout( timer );
		timer = setTimeout( filterList, 300 );
	} );

	function filterList() {
		var query = searchInput.value.trim().toLowerCase();
		var items = list.querySelectorAll( '.ecfi-foundation-item' );
		var visibleCount = 0;

		items.forEach( function ( item ) {
			var name = item.getAttribute( 'data-name' ) || '';
			var city = item.getAttribute( 'data-city' ) || '';
			var match = query === '' || name.indexOf( query ) !== -1 || city.indexOf( query ) !== -1;

			item.style.display = match ? '' : 'none';
			if ( match ) {
				visibleCount++;
			}
		} );

		noMatch.hidden = visibleCount > 0;
	}
}() );
</script>
<script>
( function () {
	'use strict';

	// Expanded by default on every fresh page load — deliberately not
	// persisted (no localStorage/cookie), so the instructions are never
	// silently skipped on a repeat visit. Toggle only affects this view.
	var toggleBtn = document.getElementById( 'ecfi-welcome-toggle' );
	var panelBody = document.getElementById( 'ecfi-welcome-panel-body' );

	if ( ! toggleBtn || ! panelBody ) {
		return;
	}

	toggleBtn.addEventListener( 'click', function () {
		var willHide = ! panelBody.hidden;
		panelBody.hidden = willHide;
		toggleBtn.textContent = willHide ? 'Show instructions' : 'Hide instructions';
		toggleBtn.setAttribute( 'aria-expanded', willHide ? 'false' : 'true' );
	} );
}() );
</script>
<?php endif; ?>
</body>
</html>
