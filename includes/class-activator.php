<?php
/**
 * Activation routines.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Activator {
	/**
	 * Activates the plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( plugin_basename( SCHEMADECK_FILE ) );
			wp_die( esc_html__( 'SchemaDeck requires PHP 7.4 or newer.', 'schemadeck-structured-data' ) );
		}

		add_option( 'schemadeck_version', SCHEMADECK_VERSION );
		add_option( 'schemadeck_settings', Settings::defaults() );
		Migration::run();
		flush_rewrite_rules( false );
	}
}
