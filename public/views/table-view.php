<?php
/**
 * Table-view fragment — included inside landing-page.php.
 *
 * Variables injected by ECFI_CFW_Public::maybe_handle_token():
 *   $token        string      Sanitized collaborator token.
 *   $nonce        string      wp_create_nonce( 'ecfi_cfw_table' ).
 *   $org_types    WP_Term[]   Terms for 'organisation-type'.
 *   $org_statuses WP_Term[]   Terms for 'organisation-status'.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

$country_tax = ECFI_CFW_Assignment::country_taxonomy();

// Build select options for the JS config.
$org_status_opts = array();

if ( is_array( $org_statuses ) ) {
	foreach ( $org_statuses as $term ) {
		$org_status_opts[] = array( 'slug' => $term->slug, 'name' => $term->name );
	}
}

// Field definitions passed to JS for cell rendering.
// Order must match the thead column order below.
$js_fields = array(
	array( 'name' => 'cf_official_name',    'label' => 'Official Name',          'input' => 'text' ),
	array( 'name' => 'cf_name_in_english',  'label' => 'Name in English',        'input' => 'text' ),
	array( 'name' => 'organisation-status', 'label' => 'Org Status',             'input' => 'select', 'options' => $org_status_opts ),
	array( 'name' => 'year_of_foundation',  'label' => 'Year',                   'input' => 'text' ),
	array( 'name' => $country_tax,          'label' => 'Country',                'input' => 'text',   'readonly' => true ),
	array( 'name' => 'cf_city',             'label' => 'City',                   'input' => 'text' ),
	array( 'name' => 'cf_postal_code',      'label' => 'Postal Code',            'input' => 'text' ),
	array( 'name' => 'cf_street_address',   'label' => 'Street Address',         'input' => 'text' ),
	array( 'name' => 'cf_address_extra',    'label' => 'Address Extra',          'input' => 'text' ),
	array( 'name' => 'contact_email',       'label' => 'Official contact email', 'input' => 'email' ),
	array( 'name' => 'cf_website',          'label' => 'Website',          'input' => 'url' ),
	array( 'name' => 'cf_facebook',         'label' => 'Facebook',         'input' => 'url' ),
	array( 'name' => 'cf_linkedin',         'label' => 'LinkedIn',         'input' => 'url' ),
	array( 'name' => 'cf_x',               'label' => 'X / Twitter',      'input' => 'url' ),
	array( 'name' => 'cf_youtube',          'label' => 'YouTube',          'input' => 'url' ),
	array( 'name' => 'cf_instagram',        'label' => 'Instagram',        'input' => 'url' ),
	array( 'name' => 'vk',                  'label' => 'VK',               'input' => 'url' ),
);

// Append active custom fields after the fixed columns. Table View's own
// rendering config ($js_fields) is separate from the shared field registry
// (used by the PHP save/read logic) — this is where the two are bridged.
$custom_fields = array_values(
	array_filter(
		ECFI_CFW_Field_Registry::get_fields(),
		static fn( $f ) => 'custom' === $f['type']
	)
);

foreach ( $custom_fields as $cf ) {
	$entry = array(
		'name'  => $cf['name'],
		'label' => $cf['label'],
		'input' => 'dropdown' === $cf['custom_type'] ? 'select' : ( 'number' === $cf['custom_type'] ? 'number' : 'text' ),
	);

	if ( 'dropdown' === $cf['custom_type'] ) {
		$entry['options'] = array_map(
			static fn( $opt ) => array( 'slug' => $opt, 'name' => $opt ),
			$cf['options'] ?? array()
		);
	}

	if ( 'text' === $cf['custom_type'] ) {
		// Soft truncate + tooltip only — the full value is always stored
		// and submitted regardless of display length (see table-view.js).
		$entry['truncate'] = true;
	}

	$js_fields[] = $entry;
}

// Every physical column: sticky #, sticky Foundation name, all of $js_fields
// (fixed + custom), and Actions. Computed rather than hardcoded so it can
// never drift out of sync as columns are added.
$total_columns = 2 + count( $js_fields ) + 1;
?>
<div id="ecfi-table-view" style="display:none;">

	<div id="ecfi-table-status" class="ecfi-table-status"></div>

	<div class="ecfi-table-pagination ecfi-pagination-top" id="ecfi-pagination-top"></div>

	<div class="ecfi-table-toolbar">
		<p class="ecfi-scroll-hint">&#8674; Scroll right to see all fields</p>
		<button id="ecfi-submit-all-btn" class="ecfi-submit-all-btn" disabled>Submit all changes</button>
	</div>

	<div class="ecfi-table-wrapper">
		<table class="ecfi-table" id="ecfi-data-table">
			<thead>
				<tr class="ecfi-thead-groups">
					<th colspan="2" class="ecfi-col-sticky ecfi-col-sticky-group ecfi-th-group ecfi-col-rownum-header"></th>
					<th colspan="4" class="ecfi-th-group">Basic Information</th>
					<th colspan="5" class="ecfi-th-group">Location</th>
					<th colspan="2" class="ecfi-th-group">Contact &amp; Web</th>
					<th colspan="6" class="ecfi-th-group">Social Media</th>
					<?php if ( ! empty( $custom_fields ) ) : ?>
						<th colspan="<?php echo esc_attr( count( $custom_fields ) ); ?>" class="ecfi-th-group">Additional Information</th>
					<?php endif; ?>
					<th colspan="1" class="ecfi-col-sticky ecfi-col-sticky-right ecfi-th-group"></th>
				</tr>
				<tr class="ecfi-thead-cols">
					<th class="ecfi-col-sticky ecfi-col-rownum ecfi-th-col">#</th>
					<th class="ecfi-col-sticky ecfi-col-name ecfi-th-col" title="This column is a read-only preview. To edit the name, use the &#39;Official Name&#39; field in the table.">Foundation</th>
					<th class="ecfi-th-col">Official Name</th>
					<th class="ecfi-th-col">Name in English</th>
					<th class="ecfi-th-col">Org Status
						<span class="ecfi-help-wrap">
							<button type="button" class="ecfi-help-icon" aria-label="Organisation status definitions">?</button>
							<span class="ecfi-help-tooltip" role="tooltip">
								<p><strong>Active CF:</strong> a community foundation that has been formally registered as a legal entity under the relevant national legislation.</p>
								<p><strong>Potential CF:</strong> an organisation that closely follows the community foundation model or plans to adopt it and should therefore remain on our radar.</p>
								<p><strong>Initiative:</strong> a group working towards establishing a community foundation but not yet formally registered as a legal entity.</p>
								<p><strong>Inactive:</strong> a community foundation or initiative that is no longer operating.</p>
							</span>
						</span>
					</th>
					<th class="ecfi-th-col">Year</th>
					<th class="ecfi-th-col ecfi-th-readonly">Country</th>
					<th class="ecfi-th-col">City</th>
					<th class="ecfi-th-col">Postal Code</th>
					<th class="ecfi-th-col">Street Address</th>
					<th class="ecfi-th-col">Address Extra</th>
					<th class="ecfi-th-col">Official contact email</th>
					<th class="ecfi-th-col">Website</th>
					<th class="ecfi-th-col">Facebook</th>
					<th class="ecfi-th-col">LinkedIn</th>
					<th class="ecfi-th-col">X / Twitter</th>
					<th class="ecfi-th-col">YouTube</th>
					<th class="ecfi-th-col">Instagram</th>
					<th class="ecfi-th-col">VK</th>
					<?php foreach ( $custom_fields as $cf ) : ?>
						<th class="ecfi-th-col"><?php echo esc_html( $cf['label'] ); ?></th>
					<?php endforeach; ?>
					<th class="ecfi-col-sticky ecfi-col-sticky-right ecfi-th-col">Actions</th>
				</tr>
			</thead>
			<tbody id="ecfi-table-body">
				<tr class="ecfi-loading-row">
					<td colspan="<?php echo esc_attr( $total_columns ); ?>">Loading&hellip;</td>
				</tr>
			</tbody>
		</table>
	</div>

	<div class="ecfi-table-pagination ecfi-pagination-bottom" id="ecfi-pagination-bottom"></div>

</div>

<script>
window.ecfiTable = <?php echo wp_json_encode( array(
	'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
	'nonce'          => $nonce,
	'token'          => $token,
	'defaultPerPage' => 50,
	'countryTax'     => $country_tax,
	'totalColumns'   => $total_columns,
	'fields'         => $js_fields,
	'strings'        => array(
		'loading'             => 'Loading…',
		'noResults'           => 'No foundations found.',
		'submitSuccess'       => 'Changes submitted for review.',
		'submitError'         => 'An error occurred. Please try again.',
		'noChanges'           => 'No changes detected.',
		'unsavedWarning'      => 'You have unsaved changes. Leave without submitting?',
		'submitAllLabel'      => 'Submit all changes',
		'submitAllConfirm'    => 'Submit changes for %d foundation(s)?',
		'submittingProgress'  => 'Submitting %current% of %total%…',
		'bulkErrorGeneric'    => 'Something went wrong saving your changes. Please try again.',
		'bulkNotifyFailed'    => 'Changes were saved, but the summary notification email may not have been sent.',
	),
) ); ?>;
</script>
