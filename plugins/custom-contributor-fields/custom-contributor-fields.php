<?php
/*
Plugin Name: Custom Contributor Fields
Plugin URI:  https://github.com/aharonium/open-content-license-generator-plugin
Description: Adds custom fields to user profile edit screens for data relevant to contributor/author record-keeping (e.g. birth and death dates, for Public Domain calculations and dating works). Built as a generic field registry so new fields can be added without duplicating render/save logic. Stores as standard WordPress user meta — no ACF dependency, works with ACF Free or no ACF at all.
Version:     1.3.0
Author:      Aharon Varady (for the Open Siddur Project)
Author URI:  http://aharon.varady.net/omphalos
License:     LGPL3
License URI: https://www.gnu.org/licenses/lgpl-3.0.html
*/

/**
 * File: custom-contributor-fields.php
 * Version: 1.3.0
 *
 * Renders and saves a set of fields on both the "edit your own
 * profile" screen (profile.php) and the "edit another user" screen
 * (user-edit.php) — WordPress fires different hooks for each, so both
 * are wired to the same render/save functions. Driven entirely by the
 * registry in ccf_get_field_definitions() below — adding a new field
 * means adding one entry there; the render/save functions loop over
 * the registry generically and don't need to change.
 *
 * Fields are text inputs (or a box with one value per line, 'lines'), stored as standard WordPress user
 * meta (get_user_meta() / update_user_meta()), under the meta key
 * given as each entry's array key — no ACF dependency, so this works
 * identically whether or not ACF is active, and needs no ACF Pro
 * features (ACF Free doesn't support User-location field groups,
 * which is why this exists as its own small plugin instead).
 *
 * Any code (CCG or otherwise) can read a field's value directly with:
 *   get_user_meta( $user_id, '<field_key>', true )
 * — no dependency on this plugin's own functions required, since
 * every field is just standard WordPress user meta under a known key.
 */

if ( ! defined( 'ABSPATH' ) ) exit; // No direct access.

add_action( 'show_user_profile', 'ccf_render_fields' );
add_action( 'edit_user_profile', 'ccf_render_fields' );
add_action( 'personal_options_update', 'ccf_save_fields' );
add_action( 'edit_user_profile_update', 'ccf_save_fields' );

/**
 * Registry of fields shown on both user-edit screens. Add a
 * new field by adding an entry here — nothing else needs to change.
 *
 *   'pattern'     — regex the submitted value must match to be saved
 *                   (fail-closed: a non-matching value is silently
 *                   dropped rather than stored malformed); omit (null)
 *                   to accept any non-empty string as-is.
 *   'label'       — field label shown on the edit screen
 *   'type'        — 'text' (default), 'url' (only http and https
 *                   addresses are saved) or 'lines' (one value per line)
 *   'placeholder' — example text shown in the empty input
 *   'description' — help text shown below the input
 */
function ccf_get_field_definitions() {
	return array(
		'birth_date' => array(
			'label'       => __( 'Birth Date', 'ccg-domain' ),
			'placeholder' => 'e.g. 1900-00-00',
			'description' => __( 'Same YYYY-MM-DD format as Death Date. For an organization, the year it was founded. Used, with the death date, to bound the source dates of this contributor\'s works.', 'ccg-domain' ),
			'pattern'     => '/^-?\d{1,4}-\d{2}-\d{2}$/',
		),
		'death_date' => array(
			'label'       => __( 'Death Date', 'ccg-domain' ),
			'placeholder' => 'e.g. 1972-00-00',
			'description' => __( 'Format: YYYY-MM-DD, using 00 for an unknown month or day (e.g. "1972-00-00" for a known year only). Leading "-" for BCE years. Leave blank if unknown. Used for the 70-years-after-death Public Domain calculation.', 'ccg-domain' ),
			// Same approximate-date shape as the project's other date
			// fields (date_src_start, etc.): YYYY-MM-DD, optional
			// leading '-' for BCE, '00' allowed for unknown month/day.
			'pattern'     => '/^-?\d{1,4}-\d{2}-\d{2}$/',
		),
		'aliases' => array(
			'label'       => __( 'Also Known As', 'ccg-domain' ),
			'type'        => 'lines',
			'placeholder' => 'e.g. Philip Birnbaum',
			'description' => __( 'Other names and spellings, one per line, in any script: as printed in their books, or as catalogs list them. Goes into contributors_by_id.json as "aliases". If the same person has several accounts here (transcription, translation…), filling in one is enough.', 'ccg-domain' ),
		),
		'donation_link' => array(
			'label'       => __( 'Donation Link', 'ccg-domain' ),
			'type'        => 'url',
			'placeholder' => 'https://',
			'description' => __( 'The page where this contributor prefers to receive donations, if they gave one. Goes into contributors_by_id.json as "donation_link". For Wikipedia or a personal website, use the Website field above.', 'ccg-domain' ),
		),
		// Add future fields here.
	);
}

/**
 * Render every registered field as a row in its own form-table section
 * — on both the "edit your own profile" and "edit another user"
 * screens (see the two add_action() calls above). Only rendered for
 * users who can actually save it (current_user_can('edit_users')) —
 * showing an editable-looking field to someone who can't save it would
 * just silently fail on submit, which is worse than not showing it.
 */
function ccf_render_fields( $user ) {

	if ( ! current_user_can( 'edit_users' ) ) return;

	$fields = ccf_get_field_definitions();
	if ( empty( $fields ) ) return;
	?>
	<h2><?php esc_html_e( 'Contributor Record', 'ccg-domain' ); ?></h2>
	<table class="form-table">
		<?php foreach ( $fields as $key => $def ) :
			$value = get_user_meta( $user->ID, $key, true );
			?>
			<tr>
				<th><label for="ccf_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $def['label'] ); ?></label></th>
				<td>
					<?php $type = isset( $def['type'] ) ? $def['type'] : 'text'; ?>
					<?php if ( 'lines' === $type ) : ?>
						<textarea name="ccf_<?php echo esc_attr( $key ); ?>" id="ccf_<?php echo esc_attr( $key ); ?>"
							rows="4" class="regular-text" dir="auto" placeholder="<?php echo esc_attr( $def['placeholder'] ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
					<?php else : ?>
						<input type="<?php echo 'url' === $type ? 'url' : 'text'; ?>" name="ccf_<?php echo esc_attr( $key ); ?>" id="ccf_<?php echo esc_attr( $key ); ?>"
							value="<?php echo esc_attr( $value ); ?>"
							class="regular-text" placeholder="<?php echo esc_attr( $def['placeholder'] ); ?>" />
					<?php endif; ?>
					<?php if ( ! empty( $def['description'] ) ) : ?>
						<p class="description"><?php echo esc_html( $def['description'] ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
	<?php wp_nonce_field( 'ccf_save_fields', 'ccf_fields_nonce' ); ?>
	<?php
}

/**
 * Save every registered field, each validated against its own
 * 'pattern' (if set). A blank submission deletes the meta key
 * entirely; a non-matching non-blank value is silently ignored (the
 * field just shows its previous value again on reload) rather than
 * stored malformed — same fail-closed convention as the rest of the
 * project's sanitizers (see ccg_sanitize_year() in ccg-fields.php).
 */
function ccf_save_fields( $user_id ) {

	if ( ! current_user_can( 'edit_users' ) ) return;
	if ( ! isset( $_POST['ccf_fields_nonce'] ) ) return;
	if ( ! wp_verify_nonce( $_POST['ccf_fields_nonce'], 'ccf_save_fields' ) ) return;

	foreach ( ccf_get_field_definitions() as $key => $def ) {

		$post_key = 'ccf_' . $key;
		if ( ! isset( $_POST[ $post_key ] ) ) continue;

		$raw = trim( wp_unslash( $_POST[ $post_key ] ) );

		$type = isset( $def['type'] ) ? $def['type'] : 'text';
		if ( 'lines' === $type ) {
			$raw = ccf_clean_lines( $raw );
		} elseif ( 'url' === $type && $raw !== '' ) {
			$raw = esc_url_raw( $raw, array( 'http', 'https' ) );
			if ( $raw === '' ) continue; // not a web address: keep the previous value
		}

		if ( $raw === '' ) {
			delete_user_meta( $user_id, $key );
			continue;
		}

		if ( empty( $def['pattern'] ) || preg_match( $def['pattern'], $raw ) ) {
			update_user_meta( $user_id, $key, wp_slash( $raw ) );
		}
	}
}

/** One value per line: trimmed, without tags, blank lines or repeats. */
function ccf_clean_lines( $text ) {
	$lines = array_map( 'sanitize_text_field', preg_split( '/\R/u', (string) $text ) );
	return implode( "\n", array_unique( array_filter( $lines, 'strlen' ) ) );
}

/**
 * Hide the social media fields that other plugins (such as Yoast SEO) add
 * to the profile screens. Only the fields are hidden: WordPress saves just
 * the contact fields it shows, so anything already stored in them stays.
 * To show them again, remove this filter.
 */
add_filter( 'user_contactmethods', function ( $methods ) {
	return is_admin() ? array() : $methods;
}, 999 );

/**
 * wp opensiddur import-aliases <file.csv> [--dry-run]
 *
 * Fills in "Also Known As" from a CSV file with the columns user_id and
 * aliases (names separated by semicolons). Skips accounts that already have
 * something in the field, and rows with no aliases.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'opensiddur import-aliases', function ( $args, $assoc ) {
		$file = is_readable( $args[0] ) ? fopen( $args[0], 'r' ) : false;
		if ( ! $file ) {
			WP_CLI::error( "Can't read {$args[0]}" );
		}
		$head = array_map( function ( $h ) {
			return strtolower( trim( $h, "\xEF\xBB\xBF \"" ) );
		}, (array) fgetcsv( $file, 0, ',', '"', '' ) );
		if ( array_diff( array( 'user_id', 'aliases' ), $head ) ) {
			WP_CLI::error( 'The first row must name the columns user_id and aliases, separated by commas.' );
		}
		$dry  = ! empty( $assoc['dry-run'] );
		$done = $kept = $missing = 0;
		while ( false !== ( $row = fgetcsv( $file, 0, ',', '"', '' ) ) ) {
			$row     = array_combine( $head, array_slice( array_pad( $row, count( $head ), '' ), 0, count( $head ) ) );
			$id      = (int) $row['user_id'];
			$aliases = ccf_clean_lines( str_replace( ';', "\n", $row['aliases'] ) );
			if ( ! $id || '' === $aliases ) {
				continue;
			}
			if ( ! get_userdata( $id ) ) {
				WP_CLI::warning( "No account has the ID $id" );
				$missing++;
			} elseif ( '' !== (string) get_user_meta( $id, 'aliases', true ) ) {
				$kept++;
			} else {
				$dry || update_user_meta( $id, 'aliases', wp_slash( $aliases ) );
				$done++;
			}
		}
		fclose( $file );
		WP_CLI::success( sprintf( '%s %d; already filled in, left alone: %d; no such account: %d.', $dry ? 'Would fill in' : 'Filled in', $done, $kept, $missing ) );
	} );
}
