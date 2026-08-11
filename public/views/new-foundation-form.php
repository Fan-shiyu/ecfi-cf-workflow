<?php
/**
 * Add New Foundation form.
 *
 * Variables from ECFI_CFW_Public::render_new_foundation_form():
 *   $collaborator      stdClass    Authenticated collaborator row.
 *   $token             string      Sanitized token.
 *   $country_taxonomy  string      'countries' or 'europe-countries'.
 *   $countries         WP_Term[]   All country terms.
 *   $org_types         WP_Term[]   All organisation-type terms.
 *   $org_statuses      WP_Term[]   All organisation-status terms.
 *   $page_error        string      'missing_required' or ''.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$back_url    = esc_url( home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) );
$form_action = esc_url( home_url( '/' ) . '?ecfi_token=' . rawurlencode( $token ) . '&ecfi_action=new_foundation' );
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title>ECFI — Add New Community Foundation</title>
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

		.ecfi-notice--error {
			background: #fde8e8;
			border: 1px solid #f5c6cb;
			color: #721c24;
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

		.ecfi-field-required {
			color: #b32d2e;
			margin-left: 2px;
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

		.ecfi-cancel-link {
			display: block;
			text-align: center;
			margin-top: 16px;
			font-size: 14px;
			color: #5B1864;
			text-decoration: none;
		}

		.ecfi-cancel-link:hover { text-decoration: underline; }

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

	<h1 class="ecfi-foundation-heading"><?php esc_html_e( 'Add new community foundation', 'ecfi-cf-workflow' ); ?></h1>

	<p class="ecfi-breadcrumb">
		<a href="<?php echo $back_url; ?>">&larr; Back to your foundations</a>
	</p>

	<?php if ( 'missing_required' === $page_error ) : ?>
		<div class="ecfi-notice ecfi-notice--error">
			<?php esc_html_e( 'Please fill in all required fields (Official Name and Country).', 'ecfi-cf-workflow' ); ?>
		</div>
	<?php endif; ?>

	<form method="POST" action="<?php echo $form_action; ?>">
		<input type="hidden" name="ecfi_token"  value="<?php echo esc_attr( $token ); ?>">
		<input type="hidden" name="ecfi_action" value="new_foundation">
		<input type="hidden" name="ecfi_nonce"  value="<?php echo esc_attr( wp_create_nonce( 'ecfi_cfw_new_foundation' ) ); ?>">

		<?php
		/**
		 * Helper: render one text/email/url input field.
		 */
		$render_field = static function ( string $name, string $label, string $type = 'text', bool $required = false ) {
			?>
			<div class="ecfi-field">
				<label for="ecfi-field-<?php echo esc_attr( $name ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( $required ) : ?><span class="ecfi-field-required" aria-hidden="true">*</span><?php endif; ?>
				</label>
				<input
					type="<?php echo esc_attr( $type ); ?>"
					id="ecfi-field-<?php echo esc_attr( $name ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					value=""
					<?php if ( $required ) : ?>required<?php endif; ?>
				>
			</div>
			<?php
		};

		/**
		 * Helper: render a taxonomy select dropdown.
		 */
		$render_select = static function ( string $name, string $label, $terms, bool $required = false ) {
			?>
			<div class="ecfi-field">
				<label for="ecfi-field-<?php echo esc_attr( $name ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( $required ) : ?><span class="ecfi-field-required" aria-hidden="true">*</span><?php endif; ?>
				</label>
				<select
					id="ecfi-field-<?php echo esc_attr( $name ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					<?php if ( $required ) : ?>required<?php endif; ?>
				>
					<option value=""><?php esc_html_e( '— Select —', 'ecfi-cf-workflow' ); ?></option>
					<?php if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) : ?>
						<?php foreach ( $terms as $term ) : ?>
							<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</div>
			<?php
		};
		?>

		<!-- ── Section 1: Required ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Required information', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'cf_official_name', __( 'Official Name', 'ecfi-cf-workflow' ), 'text', true ); ?>
			<?php $render_select( $country_taxonomy, __( 'Country', 'ecfi-cf-workflow' ), $countries, true ); ?>
			<?php $render_select( 'organisation-type', __( 'Organisation Type', 'ecfi-cf-workflow' ), $org_types ); ?>
		</section>

		<!-- ── Section 2: Additional Information ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Additional information', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'cf_name_in_english', __( 'Name in English',    'ecfi-cf-workflow' ) ); ?>
			<?php $render_field( 'year_of_foundation', __( 'Year of Foundation', 'ecfi-cf-workflow' ) ); ?>
			<?php $render_select( 'organisation-status', __( 'Organisation Status', 'ecfi-cf-workflow' ), $org_statuses ); ?>
		</section>

		<!-- ── Section 3: Location ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Location', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'cf_street_address', __( 'Street Address',  'ecfi-cf-workflow' ) ); ?>
			<?php $render_field( 'cf_address_extra',  __( 'Address (Extra)', 'ecfi-cf-workflow' ) ); ?>
			<?php $render_field( 'cf_postal_code',    __( 'Postal Code',     'ecfi-cf-workflow' ) ); ?>
			<?php $render_field( 'cf_city',           __( 'City',            'ecfi-cf-workflow' ) ); ?>
		</section>

		<!-- ── Section 4: Contact & Web ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Contact & Web', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'contact_email', __( 'Contact Email', 'ecfi-cf-workflow' ), 'email' ); ?>
			<?php $render_field( 'cf_website',    __( 'Website',       'ecfi-cf-workflow' ), 'url' ); ?>
		</section>

		<!-- ── Section 5: Social Media ── -->
		<section class="ecfi-form-section">
			<h2 class="ecfi-section-heading"><?php esc_html_e( 'Social Media', 'ecfi-cf-workflow' ); ?></h2>
			<?php $render_field( 'cf_facebook',  __( 'Facebook',    'ecfi-cf-workflow' ), 'url' ); ?>
			<?php $render_field( 'cf_linkedin',  __( 'LinkedIn',    'ecfi-cf-workflow' ), 'url' ); ?>
			<?php $render_field( 'cf_x',         __( 'X (Twitter)', 'ecfi-cf-workflow' ), 'url' ); ?>
			<?php $render_field( 'cf_youtube',   __( 'YouTube',     'ecfi-cf-workflow' ), 'url' ); ?>
			<?php $render_field( 'cf_instagram', __( 'Instagram',   'ecfi-cf-workflow' ), 'url' ); ?>
			<?php $render_field( 'vk',           __( 'VK',          'ecfi-cf-workflow' ), 'url' ); ?>
		</section>

		<div class="ecfi-submit-area">
			<button type="submit" class="ecfi-submit-btn">
				<?php esc_html_e( 'Submit for Review', 'ecfi-cf-workflow' ); ?>
			</button>
			<p class="ecfi-submit-help">
				<?php esc_html_e( 'Your submission will be reviewed by ECFI before the foundation is added to the database.', 'ecfi-cf-workflow' ); ?>
			</p>
			<a href="<?php echo $back_url; ?>" class="ecfi-cancel-link">&larr; Back to your foundations</a>
		</div>

	</form>

	<footer class="ecfi-footer">
		<a href="https://www.communityfoundations.eu/">communityfoundations.eu</a>
		&nbsp;&middot;&nbsp;
		<a href="https://communityfoundations.eu/privacy-policy/">Privacy policy</a>
	</footer>

</div>
</body>
</html>
