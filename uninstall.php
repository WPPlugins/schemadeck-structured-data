<?php
/**
 * SchemaDeck uninstall routine.
 *
 * @package BeAlpha\SchemaDeck
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes SchemaDeck options for the current site.
 *
 * Content metadata is intentionally retained because it may be useful if the
 * plugin is installed again.
 *
 * @return void
 */
function schemadeck_uninstall_site() {
	delete_option( 'schemadeck_settings' );
	delete_option( 'schemadeck_version' );
	delete_option( 'schemadeck_db_version' );
	delete_option( 'schemadeck_migration_lock' );
	delete_option( 'schemadeck_migration_state' );
	delete_option( 'schemadeck_legacy_backup' );
	delete_transient( 'schemadeck_validation_summary' );
	wp_clear_scheduled_hook( 'schemadeck_background_validation' );
}

if ( is_multisite() ) {
	$schemadeck_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $schemadeck_site_ids as $schemadeck_site_id ) {
		switch_to_blog( (int) $schemadeck_site_id );
		schemadeck_uninstall_site();
		restore_current_blog();
	}

	delete_site_option( 'schemadeck_version' );
} else {
	schemadeck_uninstall_site();
}
