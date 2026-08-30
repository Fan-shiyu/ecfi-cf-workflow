<?php
/**
 * Ensures the organisation-type taxonomy and its terms exist.
 *
 * organisation-status, organisation-visibility, and (previously)
 * organisation-type have always been registered dynamically by ACF from
 * manually-created ACF Taxonomy definitions — never by this plugin's own
 * code. That's how organisation-type could be entirely absent on a fresh
 * environment (new staging): it only ever existed as ACF Taxonomy-builder
 * UI state on old staging, never captured anywhere as code.
 *
 * This class closes that gap without disturbing environments where ACF
 * already provides the taxonomy (old staging, local): registration only
 * runs when the taxonomy doesn't already exist, and term-seeding only
 * creates terms missing by slug.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers organisation-type (if missing) and seeds its 5 known terms.
 */
class ECFI_CFW_Taxonomy_Setup {

	/**
	 * Taxonomy slug.
	 *
	 * @var string
	 */
	const TAXONOMY = 'organisation-type';

	/**
	 * Post type the taxonomy is attached to.
	 *
	 * @var string
	 */
	const POST_TYPE = 'community-foundation';

	/**
	 * Entry point. Must run on 'init' (taxonomies can't be registered
	 * earlier) at a priority after ACF's own taxonomy registration, so
	 * `taxonomy_exists()` reflects ACF's registration when it exists.
	 * Same priority-20 timing already used by
	 * tools/rename-organisation-status-terms.php and
	 * tools/rename-organisation-type-terms.php for the same reason.
	 *
	 * Safe to call on every request: registration must happen every
	 * request regardless (taxonomy registration doesn't persist across
	 * requests), and the term-existence checks are cheap.
	 *
	 * @return void
	 */
	public static function maybe_register_and_seed(): void {
		if ( ! taxonomy_exists( self::TAXONOMY ) ) {
			register_taxonomy(
				self::TAXONOMY,
				self::POST_TYPE,
				array(
					'label'             => __( 'Organisation Type', 'ecfi-cf-workflow' ),
					'labels'            => array(
						'name'          => __( 'Organisation Types', 'ecfi-cf-workflow' ),
						'singular_name' => __( 'Organisation Type', 'ecfi-cf-workflow' ),
					),
					'public'            => true,
					'show_ui'           => true,
					'show_admin_column' => false,
					'hierarchical'      => false,
					'query_var'         => true,
					'rewrite'           => false,
				)
			);
		}

		self::maybe_seed_terms();
	}

	/**
	 * Creates any of the 5 known terms that don't already exist by slug.
	 * Never touches a term that already exists (by slug) — no renaming,
	 * no duplication — so this is safe to run on an environment where the
	 * taxonomy/terms were created manually with these same slugs (old
	 * staging, local) as well as one where nothing exists yet.
	 *
	 * @return void
	 */
	private static function maybe_seed_terms(): void {
		foreach ( self::get_term_map() as $slug => $label ) {
			$existing = get_term_by( 'slug', $slug, self::TAXONOMY );
			if ( $existing && ! is_wp_error( $existing ) ) {
				continue;
			}

			wp_insert_term( $label, self::TAXONOMY, array( 'slug' => $slug ) );
		}
	}

	/**
	 * The 5 known organisation-type terms. Slug `initiator-group` is kept
	 * (not renamed to `initiative-group`) to match the slug already baked
	 * into includes/class-ecfi-cfw-assignment.php's priority-sort weight
	 * map — only the label changed, per Kamil's correction.
	 *
	 * @return array<string,string> slug => label.
	 */
	private static function get_term_map(): array {
		return array(
			'regular-cf'        => 'Regular CF',
			'cfso'              => 'CFSO',
			'national-champion' => 'National Champion',
			'initiator-group'   => 'Initiative Group',
			'other'             => 'Other',
		);
	}
}
