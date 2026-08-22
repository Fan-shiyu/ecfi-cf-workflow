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

// ── Load current ACF values ───────────────────────────────────────────────────
$acf = array(
	'cf_official_name'   => (string) get_field( 'cf_official_name',   $foundation_id ),
	'cf_name_in_english' => (string) get_field( 'cf_name_in_english', $foundation_id ),
	'year_of_foundation' => (string) get_field( 'year_of_foundation', $foundation_id ),
	'cf_street_address'  => (string) get_field( 'cf_street_address',  $foundation_id ),
	'cf_address_extra'   => (string) get_field( 'cf_address_extra',   $foundation_id ),
	'cf_postal_code'     => (string) get_field( 'cf_postal_code',     $foundation_id ),
	'cf_city'            => (string) get_field( 'cf_city',            $foundation_id ),
	'contact_email'      => (string) get_field( 'contact_email',      $foundation_id ),
	'cf_website'         => (string) get_field( 'cf_website',         $foundation_id ),
	'cf_facebook'        => (string) get_field( 'cf_facebook',        $foundation_id ),
	'cf_linkedin'        => (string) get_field( 'cf_linkedin',        $foundation_id ),
	'cf_x'               => (string) get_field( 'cf_x',              $foundation_id ),
	'cf_youtube'         => (string) get_field( 'cf_youtube',         $foundation_id ),
	'cf_instagram'       => (string) get_field( 'cf_instagram',       $foundation_id ),
	'vk'                 => (string) get_field( 'vk',                 $foundation_id ),
);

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
		 * @param string   $name    Taxonomy slug (also input name attribute).
		 * @param string   $label   Human-readable label.
		 * @param string   $current Currently assigned term slug.
		 * @param WP_Term[]|WP_Error $terms All available terms.
		 */
		$render_select = static function ( string $name, string $label, string $current, $terms ) {
			?>
			<div class="ecfi-field">
				<label for="ecfi-field-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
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
		?>

		<!-- ── Section 1: Basic Information ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Basic Information', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'cf_official_name',   __( 'Official Name',        'ecfi-cf-workflow' ), $acf['cf_official_name'] ); ?>
			<?php $render_field( 'cf_name_in_english', __( 'Name in English',      'ecfi-cf-workflow' ), $acf['cf_name_in_english'] ); ?>
			<?php $render_field( 'year_of_foundation', __( 'Year of Foundation',   'ecfi-cf-workflow' ), $acf['year_of_foundation'] ); ?>
			<?php $render_select( 'organisation-status', __( 'Organisation Status', 'ecfi-cf-workflow' ), $org_status_current, $org_status_all ); ?>
		</section>

		<!-- ── Section 2: Location ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Location', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'cf_street_address', __( 'Street Address',  'ecfi-cf-workflow' ), $acf['cf_street_address'] ); ?>
			<?php $render_field( 'cf_address_extra',  __( 'Address (Extra)', 'ecfi-cf-workflow' ), $acf['cf_address_extra'] ); ?>
			<?php $render_field( 'cf_postal_code',    __( 'Postal Code',     'ecfi-cf-workflow' ), $acf['cf_postal_code'] ); ?>
			<?php $render_field( 'cf_city',           __( 'City',            'ecfi-cf-workflow' ), $acf['cf_city'] ); ?>
		</section>

		<!-- ── Section 3: Contact & Web ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Contact & Web', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'contact_email', __( 'Official contact email', 'ecfi-cf-workflow' ), $acf['contact_email'], 'email' ); ?>
			<?php $render_field( 'cf_website',    __( 'Website',       'ecfi-cf-workflow' ), $acf['cf_website'],    'url' ); ?>
		</section>

		<!-- ── Section 4: Social Media ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Social Media', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'cf_facebook',  __( 'Facebook',   'ecfi-cf-workflow' ), $acf['cf_facebook'],  'url' ); ?>
			<?php $render_field( 'cf_linkedin',  __( 'LinkedIn',   'ecfi-cf-workflow' ), $acf['cf_linkedin'],  'url' ); ?>
			<?php $render_field( 'cf_x',         __( 'X (Twitter)', 'ecfi-cf-workflow' ), $acf['cf_x'],        'url' ); ?>
			<?php $render_field( 'cf_youtube',   __( 'YouTube',    'ecfi-cf-workflow' ), $acf['cf_youtube'],   'url' ); ?>
			<?php $render_field( 'cf_instagram', __( 'Instagram',  'ecfi-cf-workflow' ), $acf['cf_instagram'], 'url' ); ?>
			<?php $render_field( 'vk',           __( 'VK',         'ecfi-cf-workflow' ), $acf['vk'],           'url' ); ?>
		</section>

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
