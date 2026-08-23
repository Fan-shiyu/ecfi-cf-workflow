<?php
/**
 * Shared field registry — the single source of truth for the fixed
 * community-foundation fields that both Table View and Full Form render,
 * validate, and save.
 *
 * Deliberately excludes Organisation Type — collaborators cannot edit it on
 * an existing foundation (a decision made in Item 2). It does NOT yet
 * include custom fields (wp_cf_custom_fields) — that's a later Item 9
 * session's job.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static registry of the fixed, collaborator-editable foundation fields.
 */
class ECFI_CFW_Field_Registry {

	/**
	 * Returns the canonical field list.
	 *
	 * Each entry: name (ACF field name or taxonomy slug), label (raw,
	 * untranslated — wrap in __() at render time), type ('acf'|'taxonomy'),
	 * sanitize ('text'|'email'|'url'|'year'|'key'), dual_write (bool, only
	 * true for cf_official_name — consumed only by Table View's save logic,
	 * Full Form ignores it), section (one of 4 group headings, consumed
	 * only by Full Form's render loop — Table View ignores it).
	 *
	 * @return array<int, array{name:string,label:string,type:string,sanitize:string,dual_write?:bool,section:string}>
	 */
	public static function get_fields(): array {
		return array(
			array( 'name' => 'cf_official_name',    'label' => 'Official Name',          'type' => 'acf',      'sanitize' => 'text',  'dual_write' => true, 'section' => 'Basic Information' ),
			array( 'name' => 'cf_name_in_english',  'label' => 'Name in English',        'type' => 'acf',      'sanitize' => 'text',  'section' => 'Basic Information' ),
			array( 'name' => 'year_of_foundation',  'label' => 'Year of Foundation',     'type' => 'acf',      'sanitize' => 'year',  'section' => 'Basic Information' ),
			array( 'name' => 'organisation-status', 'label' => 'Organisation Status',    'type' => 'taxonomy', 'sanitize' => 'key',   'section' => 'Basic Information' ),
			array( 'name' => 'cf_street_address',   'label' => 'Street Address',         'type' => 'acf',      'sanitize' => 'text',  'section' => 'Location' ),
			array( 'name' => 'cf_address_extra',    'label' => 'Address (Extra)',        'type' => 'acf',      'sanitize' => 'text',  'section' => 'Location' ),
			array( 'name' => 'cf_postal_code',      'label' => 'Postal Code',            'type' => 'acf',      'sanitize' => 'text',  'section' => 'Location' ),
			array( 'name' => 'cf_city',             'label' => 'City',                   'type' => 'acf',      'sanitize' => 'text',  'section' => 'Location' ),
			array( 'name' => 'contact_email',       'label' => 'Official contact email', 'type' => 'acf',      'sanitize' => 'email', 'section' => 'Contact & Web' ),
			array( 'name' => 'cf_website',          'label' => 'Website',                'type' => 'acf',      'sanitize' => 'url',   'section' => 'Contact & Web' ),
			array( 'name' => 'cf_facebook',         'label' => 'Facebook',               'type' => 'acf',      'sanitize' => 'url',   'section' => 'Social Media' ),
			array( 'name' => 'cf_linkedin',         'label' => 'LinkedIn',               'type' => 'acf',      'sanitize' => 'url',   'section' => 'Social Media' ),
			array( 'name' => 'cf_x',                'label' => 'X (Twitter)',            'type' => 'acf',      'sanitize' => 'url',   'section' => 'Social Media' ),
			array( 'name' => 'cf_youtube',          'label' => 'YouTube',                'type' => 'acf',      'sanitize' => 'url',   'section' => 'Social Media' ),
			array( 'name' => 'cf_instagram',        'label' => 'Instagram',              'type' => 'acf',      'sanitize' => 'url',   'section' => 'Social Media' ),
			array( 'name' => 'vk',                  'label' => 'VK',                     'type' => 'acf',      'sanitize' => 'url',   'section' => 'Social Media' ),
		);
	}
}
