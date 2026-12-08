<?php
/**
 * Plugin-facing metabox module.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Adapts the editor module to the plugin's admin module convention.
 */
final class Metaboxes {
	/**
	 * Accepts the plugin container used by the core module loader.
	 *
	 * @param object|null $plugin Plugin container.
	 */
	public function __construct( $plugin = null ) {
		unset( $plugin );
	}

	/**
	 * Registers metabox hooks.
	 *
	 * @return void
	 */
	public function register() {
		$module = new Meta_Boxes();
		$module->register();
	}
}
