<?php
/**
 * Standalone, reusable label-rename tool for the organisation-status taxonomy.
 *
 * Renames ONLY wp_terms.name (and wp_term_taxonomy.description, if — and only
 * if — the description was auto-duplicating the old name). Never touches
 * slug, term_id, or any post-term relationship, so none of the underlying
 * foundation posts' term assignments change.
 *
 * NOT part of the plugin's runtime — not require()'d, hooked, or loaded by
 * ecfi-cf-workflow.php. This is a one-off utility meant to be run once per
 * target environment, with $mapping edited for that environment first.
 *
 * Idempotent: a term already at its target name is skipped, not re-written.
 *
 * Usage:
 *   1. WP-CLI (needs shell access to the target environment):
 *        wp eval-file tools/rename-organisation-status-terms.php
 *   2. Code Snippets "run once" (browser-only access, no shell/WP-CLI):
 *        Paste this whole file's contents into a new snippet, run once,
 *        read the output, then deactivate/delete the snippet — it is not
 *        meant to stay active.
 *
 * Before running: edit $mapping below for the target environment. Do not
 * add a 'merged' entry until that mapping is actually confirmed for that
 * environment (staging has no 'merged' term; production does but its target
 * name is provisional, unconfirmed by Kamil as of Item 7 Run 1).
 *
 * @package ECFI_CF_Workflow
 */

if ( ! function_exists( 'add_action' ) ) {
	die( "This script must run inside a WordPress bootstrap (WP-CLI eval-file, or an admin-side PHP runner such as Code Snippets \"run once\").\n" );
}

/**
 * Deferred to 'init' at a low priority (after the standard priority-10
 * taxonomy registration most plugins/themes use) — running this at
 * top-level file scope is NOT safe: some execution vehicles (e.g. Code
 * Snippets' default hook) fire before custom taxonomies are registered,
 * which makes every get_term_by() call silently return false and the
 * script wrongly report every term as "not found." Confirmed empirically
 * against staging on the first attempt of this run.
 */
add_action( 'init', 'ecfi_rename_organisation_status_terms', 20 );

function ecfi_rename_organisation_status_terms(): void {
	$taxonomy = 'organisation-status';

	// EDIT PER ENVIRONMENT — current term name => target term name.
	// Staging (Item 7 Run 1): 4 real terms + the duplicate-slug term, both
	// duplicate-slug terms mapped to the SAME target name ("Potential CF") per
	// the spec's explicit "rename both labels, don't consolidate" instruction —
	// true consolidation is a separate decision, not made by this script.
	$mapping = array(
		'ACTIVE'             => 'Active CF',
		'INACTIVE'           => 'Inactive',
		'INITIATIVE'         => 'Initiative',
		'ACTIVE- NOT CF'     => 'Potential CF',
		'ACTIVE - not a cf'  => 'Potential CF', // duplicate-slug term (active-not-a-cf) — see report. NB: plain hyphen, not en-dash — confirmed via REST API (wp-admin renders it visually like an en-dash, but the stored byte is 0x2D).
	);

	foreach ( $mapping as $current_name => $target_name ) {
		$term = get_term_by( 'name', $current_name, $taxonomy );

		if ( ! $term || is_wp_error( $term ) ) {
			error_log( "ECFI rename-status-terms SKIP (not found): {$current_name}" );
			continue;
		}

		if ( $term->name === $target_name ) {
			error_log( "ECFI rename-status-terms SKIP (already renamed): {$current_name} (term_id {$term->term_id})" );
			continue;
		}

		$args = array( 'name' => $target_name );

		// Only touch description if it was auto-duplicating the OLD name —
		// never clobber a real, hand-written description.
		if ( $term->description === $current_name ) {
			$args['description'] = $target_name;
		}

		$result = wp_update_term( $term->term_id, $taxonomy, $args );

		if ( is_wp_error( $result ) ) {
			error_log( "ECFI rename-status-terms ERROR renaming {$current_name} (term_id {$term->term_id}): " . $result->get_error_message() );
		} else {
			error_log( "ECFI rename-status-terms RENAMED: {$current_name} -> {$target_name} (term_id {$term->term_id})" );
		}
	}
}
