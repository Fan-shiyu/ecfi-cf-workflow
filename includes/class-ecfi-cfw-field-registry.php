<?php
/**
 * Shared field registry — the single source of truth for both the fixed
 * community-foundation fields and Kamil-defined active custom fields that
 * Table View and Full Form render, validate, and save.
 *
 * Deliberately excludes Organisation Type — collaborators cannot edit it on
 * an existing foundation (a decision made in Item 2).
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static registry of the collaborator-editable foundation fields — the 16
 * fixed fields plus any active custom fields defined via the Manage Custom
 * Fields admin screen.
 */
class ECFI_CFW_Field_Registry {

	/**
	 * Returns the canonical field list: the 16 fixed fields, then any active
	 * custom fields appended after them.
	 *
	 * Each entry: name (ACF field name, taxonomy slug, or custom field_key),
	 * label (raw, untranslated — wrap in __() at render time), type
	 * ('acf'|'taxonomy'|'custom'), sanitize ('text'|'email'|'url'|'year'|
	 * 'key'|'number'), dual_write (bool, only true for cf_official_name —
	 * consumed only by Table View's save logic), section (group heading,
	 * consumed only by Full Form's render loop — Table View ignores it).
	 * Custom entries additionally carry custom_type ('text'|'number'|
	 * 'dropdown', mirrors wp_cf_custom_fields.field_type) and options
	 * (string[]|null, only for dropdown).
	 *
	 * @return array<int, array{name:string,label:string,type:string,sanitize:string,dual_write?:bool,section:string,custom_type?:string,options?:array|null}>
	 */
	public static function get_fields(): array {
		return array_merge( self::get_fixed_fields(), self::get_custom_fields() );
	}

	/**
	 * Returns just the 16 fixed fields' labels — used to block a custom
	 * field from being saved with a label that collides with a fixed field.
	 *
	 * @return string[]
	 */
	public static function get_fixed_labels(): array {
		return array_column( self::get_fixed_fields(), 'label' );
	}

	/**
	 * Returns just the 16 fixed fields' names — used to block a custom
	 * field's generated field_key from colliding with a fixed field's ACF
	 * name or taxonomy slug.
	 *
	 * @return string[]
	 */
	public static function get_fixed_names(): array {
		return array_column( self::get_fixed_fields(), 'name' );
	}

	/**
	 * The 16 fixed fields.
	 *
	 * @return array<int, array{name:string,label:string,type:string,sanitize:string,dual_write?:bool,section:string}>
	 */
	private static function get_fixed_fields(): array {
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

	/**
	 * Active custom fields, mapped into the shared registry entry shape.
	 * Public (not just an internal get_fields() helper) so other consumers —
	 * e.g. Item 8's export, for header labels and per-row values — can use
	 * this exact same ordered list as their single source of truth, rather
	 * than re-deriving their own and risking it drifting out of sync.
	 *
	 * @return array<int, array{name:string,label:string,type:string,sanitize:string,section:string,custom_type:string,options:array|null}>
	 */
	public static function get_custom_fields(): array {
		$fields = array();

		foreach ( ECFI_CFW_Custom_Field::get_all_active() as $row ) {
			$options = null;

			if ( 'dropdown' === $row->field_type ) {
				$options = json_decode( (string) $row->options, true ) ?: array();
			}

			$fields[] = array(
				'name'        => $row->field_key,
				'label'       => $row->label,
				'type'        => 'custom',
				'custom_type' => $row->field_type,
				'options'     => $options,
				'sanitize'    => 'number' === $row->field_type ? 'number' : 'text',
				'section'     => 'Additional Information',
			);
		}

		return $fields;
	}
}
