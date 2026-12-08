<?php
/**
 * Main plugin orchestrator.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	/** @var self|null */
	private static $instance;
	/** @var array */
	private $services = array();

	/**
	 * Returns the singleton.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initializes plugin services.
	 */
	private function __construct() {
		Migration::run();

		$registry      = new Schema_Registry();
		$entities      = new Entity_Manager();
		$fields        = new Field_Mapper();
		$post_types    = new Post_Type_Mapper( $registry );
		$compatibility = new Compatibility_Manager();
		$manager       = new Schema_Manager( $registry, $entities, $fields, $post_types, $compatibility );
		$validator     = new Schema_Validator( $registry );
		$output        = new Schema_Output( $manager );

		$this->services = compact( 'registry', 'entities', 'fields', 'post_types', 'compatibility', 'manager', 'validator', 'output' );

		$compatibility->register();
		$output->register();
		$this->register_integrations();

		if ( is_admin() ) {
			$this->register_admin();
		}

		do_action( 'schemadeck_loaded', $this );
	}

	/**
	 * Gets a core service.
	 *
	 * @param string $name Service name.
	 * @return object|null
	 */
	public function get( $name ) {
		return $this->services[ $name ] ?? null;
	}

	/**
	 * Registers conditional adapters.
	 *
	 * @return void
	 */
	private function register_integrations() {
		$classes = apply_filters(
			'schemadeck_integrations',
			array(
				'BeAlpha\\SchemaDeck\\Integrations\\ACF',
				'BeAlpha\\SchemaDeck\\Integrations\\Meta_Box',
				'BeAlpha\\SchemaDeck\\Integrations\\WooCommerce',
				'BeAlpha\\SchemaDeck\\Integrations\\Yoast',
				'BeAlpha\\SchemaDeck\\Integrations\\Rank_Math',
				'BeAlpha\\SchemaDeck\\Integrations\\Events_Calendar',
			)
		);
		foreach ( $classes as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}
			try {
				$integration = new $class();
				if ( method_exists( $integration, 'register' ) ) {
					$integration->register();
				} elseif ( method_exists( $integration, 'register_hooks' ) ) {
					$integration->register_hooks();
				}
			} catch ( \Throwable $error ) {
				do_action( 'schemadeck_integration_error', $class, $error );
			}
		}
	}

	/**
	 * Registers admin modules.
	 *
	 * @return void
	 */
	private function register_admin() {
		$classes = array(
			'BeAlpha\\SchemaDeck\\Admin\\Admin',
			'BeAlpha\\SchemaDeck\\Admin\\Metaboxes',
		);
		foreach ( $classes as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$module = new $class( $this );
			if ( method_exists( $module, 'register' ) ) {
				$module->register();
			}
		}
	}
}
