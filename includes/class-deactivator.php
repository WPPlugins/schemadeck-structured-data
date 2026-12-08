<?php
/**
 * Deactivation routines.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Deactivator {
	/**
	 * Deactivates the plugin without deleting user data.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'schemadeck_background_validation' );
		flush_rewrite_rules( false );
	}
}
