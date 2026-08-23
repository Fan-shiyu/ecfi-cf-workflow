<?php
/**
 * Edit form — shown when a valid ecfi_token + ecfi_foundation are present.
 *
 * Variables from ECFI_CFW_Public::render_edit_form():
 *   $collaborator   stdClass  Authenticated collaborator row.
 *   $token          string    Sanitized token.
 *   $foundation_id  int       Post ID being edited.
 *   $post           WP_Post   The foundation post.
 *   $page_message   string    Optional status key: 'no_changes'.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$foundation_title = get_the_title( $foundation_id );
$back_url         = esc_url( home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) );
$form_action      = esc_url(
	home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) . '&ecfi_foundation=' . $foundation_id
);

// ── Load current field values from the shared registry ───────────────────────
$registry_fields = ECFI_CFW_Field_Registry::get_fields();

$acf = array();
foreach ( $registry_fields as $field ) {
	if ( 'acf' === $field['type'] ) {
		$acf[ $field['name'] ] = (string) get_field( $field['name'], $foundation_id );
	}
}

// Custom field current values are merged into the same $acf array (not a
// separate one) so the existing $render_field call site below needs no
// branching on where $current comes from.
foreach ( $registry_fields as $field ) {
	if ( 'custom' === $field['type'] ) {
		$acf[ $field['name'] ] = ECFI_CFW_Custom_Field_Value::get_value( $foundation_id, $field['name'] );
	}
}

// ── Load taxonomy values ──────────────────────────────────────────────────────
$org_type_terms   = wp_get_object_terms( $foundation_id, 'organisation-type',   array( 'fields' => 'slugs' ) );
$org_status_terms = wp_get_object_terms( $foundation_id, 'organisation-status', array( 'fields' => 'slugs' ) );
$org_type_current   = ( ! is_wp_error( $org_type_terms )   && ! empty( $org_type_terms ) )   ? $org_type_terms[0]   : '';
$org_status_current = ( ! is_wp_error( $org_status_terms ) && ! empty( $org_status_terms ) ) ? $org_status_terms[0] : '';

$org_type_all   = get_terms( array( 'taxonomy' => 'organisation-type',   'hide_empty' => false, 'orderby' => 'name' ) );
$org_status_all = get_terms( array( 'taxonomy' => 'organisation-status', 'hide_empty' => false, 'orderby' => 'name' ) );
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title>ECFI — Edit <?php echo esc_html( $foundation_title ); ?></title>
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

		/* ── Header ── */
		.ecfi-header {
			background: #5B1864;
			color: #fff;
			padding: 20px;
			margin: 0 -20px 32px;
		}

		.ecfi-header-inner { max-width: 700px; margin: 0 auto; }

		.ecfi-site-name {
			font-size: 13px;
			letter-spacing: 0.08em;
			text-transform: uppercase;
			opacity: 0.85;
			margin-bottom: 4px;
		}

		/* ── Foundation title + breadcrumb ── */
		.ecfi-foundation-heading {
			font-size: 24px;
			font-weight: 700;
			margin-bottom: 6px;
		}

		.ecfi-breadcrumb {
			margin-bottom: 28px;
			font-size: 14px;
		}

		.ecfi-breadcrumb a {
			color: #5B1864;
			text-decoration: none;
		}

		.ecfi-breadcrumb a:hover { text-decoration: underline; }

		/* ── Notices ── */
		.ecfi-notice {
			padding: 12px 16px;
			border-radius: 4px;
			margin-bottom: 24px;
			font-size: 14px;
		}

		.ecfi-notice--warning {
			background: #fff8e6;
			border: 1px solid #f0c040;
			color: #7a5600;
		}

		/* ── Form sections ── */
		.ecfi-form-section {
			background: #fff;
			border: 1px solid #e0e0e0;
			border-radius: 5px;
			padding: 24px;
			margin-bottom: 24px;
		}

		.ecfi-section-heading {
			font-size: 14px;
			font-weight: 700;
			text-transform: uppercase;
			letter-spacing: 0.05em;
			color: #5B1864;
			padding-bottom: 12px;
			border-bottom: 1px solid #e8e8e8;
			margin-bottom: 20px;
		}

		/* ── Field rows ── */
		.ecfi-field {
			margin-bottom: 18px;
		}

		.ecfi-field:last-child { margin-bottom: 0; }

		.ecfi-field label {
			display: block;
			font-size: 13px;
			font-weight: 600;
			color: #333;
			margin-bottom: 5px;
		}

		.ecfi-field input,
		.ecfi-field select {
			width: 100%;
			padding: 8px 11px;
			font-size: 15px;
			font-family: inherit;
			border: 1px solid #ccc;
			border-radius: 4px;
			background: #fff;
			color: #1a1a1a;
			outline: none;
		}

		.ecfi-field input:focus,
		.ecfi-field select:focus {
			border-color: #5B1864;
			box-shadow: 0 0 0 2px rgba(91, 24, 100, 0.15);
		}

		.ecfi-field-hint {
			font-size: 12px;
			color: #888;
			margin-top: 4px;
		}

		/* ── Submit area ── */
		.ecfi-submit-area {
			margin-top: 8px;
		}

		.ecfi-submit-btn {
			display: inline-block;
			background: #5B1864;
			color: #fff;
			border: none;
			padding: 12px 32px;
			border-radius: 4px;
			font-size: 16px;
			font-family: inherit;
			font-weight: 600;
			cursor: pointer;
			width: 100%;
		}

		.ecfi-submit-btn:hover { background: #481350; }

		/* Status-definition help icon + tooltip (Organisation Status only) */
		.ecfi-help-wrap {
			position: relative;
			display: inline-block;
			margin-left: 6px;
			vertical-align: middle;
		}

		.ecfi-help-icon {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			width: 17px;
			height: 17px;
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
			top: 24px;
			left: 0;
			width: 280px;
			max-width: 80vw;
			background: #fff;
			border: 1px solid #d8cad9;
			border-radius: 4px;
			box-shadow: 0 4px 14px rgba(0, 0, 0, 0.15);
			padding: 12px 14px;
			font-size: 12px;
			font-weight: normal;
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

		.ecfi-submit-help {
			font-size: 13px;
			color: #888;
			margin-top: 10px;
			text-align: center;
		}

		/* ── Footer ── */
		.ecfi-footer {
			margin-top: 48px;
			padding-top: 20px;
			border-top: 1px solid #e0e0e0;
			font-size: 13px;
			color: #888;
			text-align: center;
		}

		.ecfi-footer a { color: #5B1864; text-decoration: none; }

		@media (max-width: 480px) {
			.ecfi-foundation-heading { font-size: 20px; }
		}
	</style>
</head>
<body>
<div class="ecfi-page">

	<header class="ecfi-header">
		<div class="ecfi-header-inner">
			<p class="ecfi-site-name">Community Foundations</p>
		</div>
	</header>

	<h1 class="ecfi-foundation-heading"><?php echo esc_html( $foundation_title ); ?></h1>

	<p class="ecfi-breadcrumb">
		<a href="<?php echo $back_url; ?>">&larr; Back to your foundations</a>
	</p>

	<?php if ( 'no_changes' === $page_message ) : ?>
		<div class="ecfi-notice ecfi-notice--warning">
			<?php esc_html_e( 'No changes were detected.', 'ecfi-cf-workflow' ); ?>
		</div>
	<?php endif; ?>

	<form method="POST" action="<?php echo $form_action; ?>" id="ecfi-edit-form">
		<input type="hidden" name="ecfi_token"      value="<?php echo esc_attr( $token ); ?>">
		<input type="hidden" name="ecfi_foundation" value="<?php echo absint( $foundation_id ); ?>">
		<input type="hidden" name="ecfi_nonce"      value="<?php echo esc_attr( wp_create_nonce( 'ecfi_cfw_submit_changes' ) ); ?>">

		<?php
		/**
		 * Helper: render one text/email/url input field.
		 *
		 * @param string $name    ACF field name (also used as input name attribute).
		 * @param string $label   Human-readable label.
		 * @param string $current Current value from ACF.
		 * @param string $type    HTML input type.
		 */
		$render_field = static function ( string $name, string $label, string $current, string $type = 'text' ) {
			?>
			<div class="ecfi-field">
				<label for="ecfi-field-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
				<input
					type="<?php echo esc_attr( $type ); ?>"
					id="ecfi-field-<?php echo esc_attr( $name ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					value="<?php echo esc_attr( $current ); ?>"
				>
				<?php if ( '' !== $current ) : ?>
					<p class="ecfi-field-hint">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: current field value */
								__( 'Current: %s', 'ecfi-cf-workflow' ),
								$current
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>
			<?php
		};

		/**
		 * Helper: render a taxonomy select dropdown.
		 *
		 * @param string   $name      Taxonomy slug (also input name attribute).
		 * @param string   $label     Human-readable label.
		 * @param string   $current   Currently assigned term slug.
		 * @param WP_Term[]|WP_Error $terms All available terms.
		 * @param string   $help_html Optional trusted, pre-escaped HTML fragment
		 *                            (e.g. a status-definitions tooltip) shown
		 *                            next to the label. Never derived from user
		 *                            input — only ever a hardcoded call-site value.
		 */
		$render_select = static function ( string $name, string $label, string $current, $terms, string $help_html = '' ) {
			?>
			<div class="ecfi-field">
				<label for="ecfi-field-<?php echo esc_attr( $name ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php echo $help_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</label>
				<select id="ecfi-field-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>">
					<option value=""><?php esc_html_e( '— Select —', 'ecfi-cf-workflow' ); ?></option>
					<?php if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) : ?>
						<?php foreach ( $terms as $term ) : ?>
							<option
								value="<?php echo esc_attr( $term->slug ); ?>"
								<?php selected( $current, $term->slug ); ?>
							><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
				<?php if ( '' !== $current ) : ?>
					<p class="ecfi-field-hint">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: current taxonomy term slug */
								__( 'Current: %s', 'ecfi-cf-workflow' ),
								$current
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>
			<?php
		};

		/**
		 * Helper: render a select dropdown from a flat array of plain string
		 * options (custom dropdown fields — unlike $render_select, which
		 * needs real WP_Term objects, a custom field's options are stored
		 * as literal strings with no separate slug/name distinction).
		 *
		 * @param string   $name    Custom field key (also input name attribute).
		 * @param string   $label   Human-readable label.
		 * @param string   $current Currently stored value.
		 * @param string[] $options All allowed option strings for this field.
		 */
		$render_custom_select = static function ( string $name, string $label, string $current, array $options ) {
			?>
			<div class="ecfi-field">
				<label for="ecfi-field-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
				<select id="ecfi-field-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>">
					<option value=""><?php esc_html_e( '— Select —', 'ecfi-cf-workflow' ); ?></option>
					<?php foreach ( $options as $opt ) : ?>
						<option
							value="<?php echo esc_attr( $opt ); ?>"
							<?php selected( $current, $opt ); ?>
						><?php echo esc_html( $opt ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( '' !== $current ) : ?>
					<p class="ecfi-field-hint">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: current field value */
								__( 'Current: %s', 'ecfi-cf-workflow' ),
								$current
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>
			<?php
		};
		?>

		<?php
		// HTML input type is derived from each field's sanitize type, not
		// stored separately — reproduces today's rendering exactly (e.g.
		// year_of_foundation stays a plain text input despite sanitize:'year').
		// Custom number fields render as a real 'number' input.
		$html_input_type = static function ( array $field ): string {
			if ( 'custom' === $field['type'] && 'number' === ( $field['custom_type'] ?? '' ) ) {
				return 'number';
			}
			return in_array( $field['sanitize'], array( 'email', 'url' ), true ) ? $field['sanitize'] : 'text';
		};

		// organisation-status is the only taxonomy field left in scope — its
		// current value + full term list are preloaded above (not registry-
		// driven; a set of one taxonomy field isn't worth generalizing for).
		$taxonomy_data = array(
			'organisation-status' => array( 'current' => $org_status_current, 'terms' => $org_status_all ),
		);

		// Status-definitions help icon, shown only next to Organisation Status.
		$status_help_html = '
			<span class="ecfi-help-wrap">
				<button type="button" class="ecfi-help-icon" aria-label="Organisation status definitions">?</button>
				<span class="ecfi-help-tooltip" role="tooltip">
					<p><strong>Active CF:</strong> a community foundation that has been formally registered as a legal entity under the relevant national legislation.</p>
					<p><strong>Potential CF:</strong> an organisation that closely follows the community foundation model or plans to adopt it and should therefore remain on our radar.</p>
					<p><strong>Initiative:</strong> a group working towards establishing a community foundation but not yet formally registered as a legal entity.</p>
					<p><strong>Inactive:</strong> a community foundation or initiative that is no longer operating.</p>
				</span>
			</span>
		';

		foreach ( array( 'Basic Information', 'Location', 'Contact & Web', 'Social Media', 'Additional Information' ) as $section ) :
			$section_fields = array_values( array_filter( $registry_fields, static fn( $f ) => $f['section'] === $section ) );

			if ( empty( $section_fields ) ) {
				continue; // e.g. "Additional Information" when no custom fields are active.
			}
			?>
			<section class="ecfi-form-section">
				<h2 class="ecfi-section-heading"><?php echo esc_html( $section ); ?></h2>
				<?php
				foreach ( $section_fields as $field ) :
					$label = __( $field['label'], 'ecfi-cf-workflow' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText

					if ( 'taxonomy' === $field['type'] ) :
						$tax  = $taxonomy_data[ $field['name'] ];
						$help = 'organisation-status' === $field['name'] ? $status_help_html : '';
						$render_select( $field['name'], $label, $tax['current'], $tax['terms'], $help );
					elseif ( 'custom' === $field['type'] && 'dropdown' === ( $field['custom_type'] ?? '' ) ) :
						$render_custom_select( $field['name'], $label, $acf[ $field['name'] ], $field['options'] ?? array() );
					else :
						$render_field( $field['name'], $label, $acf[ $field['name'] ], $html_input_type( $field ) );
					endif;
				endforeach;
				?>
			</section>
			<?php
		endforeach;
		?>

		<div class="ecfi-submit-area">
			<button type="submit" class="ecfi-submit-btn">
				<?php esc_html_e( 'Submit Changes', 'ecfi-cf-workflow' ); ?>
			</button>
			<p class="ecfi-submit-help">
				<?php esc_html_e( 'Your changes will be reviewed by ECFI before they are published.', 'ecfi-cf-workflow' ); ?>
			</p>
		</div>

	</form>

	<footer class="ecfi-footer">
		<a href="https://www.communityfoundations.eu/">communityfoundations.eu</a>
		&nbsp;&middot;&nbsp;
		<a href="https://communityfoundations.eu/privacy-policy/">Privacy policy</a>
	</footer>

</div>
<script>
( function () {
	'use strict';

	// Progressive enhancement: block a second submit (double-click, or a
	// second Enter press) while the first one is in flight. Runs inside the
	// 'submit' event so it only fires on a genuine submission attempt — and
	// by then the browser has already begun serializing the form data, so
	// this never interferes with the request actually going out.
	var form = document.getElementById( 'ecfi-edit-form' );
	if ( ! form ) return;

	form.addEventListener( 'submit', function () {
		var btn = form.querySelector( '.ecfi-submit-btn' );
		if ( ! btn || btn.disabled ) return;
		btn.disabled = true;
		btn.textContent = 'Submitting…';
	} );
}() );
</script>
</body>
</html>
