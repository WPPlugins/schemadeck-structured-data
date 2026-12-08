<?php
/**
 * Plugin Name: SchemaDeck Structured Data
 * Plugin URI:  https://bealpha-digital.com/schemadeck/
 * Description: Structured Data Management for WordPress.
 * Version:     2.2.2
 * Author:      Be Alpha
 * Author URI:  https://bealpha-digital.com/
 * Text Domain: schemadeck-structured-data
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package BeAlpha\SchemaDeck
 */

defined( 'ABSPATH' ) || exit;

define( 'SCHEMADECK_VERSION', '2.2.2' );
define( 'SCHEMADECK_FILE', __FILE__ );
define( 'SCHEMADECK_PATH', plugin_dir_path( __FILE__ ) );
define( 'SCHEMADECK_URL', plugin_dir_url( __FILE__ ) );

require_once SCHEMADECK_PATH . 'includes/class-loader.php';

\BeAlpha\SchemaDeck\Loader::register();

register_activation_hook( __FILE__, array( \BeAlpha\SchemaDeck\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \BeAlpha\SchemaDeck\Deactivator::class, 'deactivate' ) );

/**
 * Returns the SchemaDeck plugin instance.
 *
 * @return \BeAlpha\SchemaDeck\Plugin
 */
function schemadeck() {
	return \BeAlpha\SchemaDeck\Plugin::instance();
}

add_action( 'init', 'schemadeck', 0 );
