<?php
/**
 * Admin bootstrap.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Admin;

use BeAlpha\SchemaDeck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the SchemaDeck administration experience into WordPress.
 */
final class Admin {
	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'schemadeck';

	/**
	 * Accepts the plugin container used by the core module loader.
	 *
	 * Services are resolved lazily so this remains compatible with standalone
	 * construction in tests and integrations.
	 *
	 * @param object|null $plugin Plugin container.
	 */
	public function __construct( $plugin = null ) {
		unset( $plugin );
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		$page  = new Admin_Page();
		$tools = new Tools();

		add_action( 'admin_menu', array( $page, 'add_menu' ) );
		add_action( 'admin_init', array( $page, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SCHEMADECK_FILE ), array( $this, 'action_links' ) );

		$tools->register();
	}

	/**
	 * Enqueues assets only on SchemaDeck screens and mapped post editors.
	 *
	 * @param string $hook_suffix Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		$is_settings = 'toplevel_page_' . self::PAGE_SLUG === $hook_suffix;
		$is_editor   = in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) && Meta_Boxes::is_mapped_post_type( get_current_screen() ? get_current_screen()->post_type : '' );

		if ( ! $is_settings && ! $is_editor ) {
			return;
		}

		wp_enqueue_style(
			'schemadeck-admin',
			SCHEMADECK_URL . 'assets/css/admin.css',
			array(),
			SCHEMADECK_VERSION
		);
		wp_enqueue_script(
			'schemadeck-admin',
			SCHEMADECK_URL . 'assets/js/admin.js',
			array( 'wp-i18n' ),
			SCHEMADECK_VERSION,
			true
		);
		wp_set_script_translations( 'schemadeck-admin', 'schemadeck-structured-data', SCHEMADECK_PATH . 'languages' );
		wp_localize_script(
			'schemadeck-admin',
			'schemaDeckAdmin',
			array(
				'invalidJson'     => __( 'Enter valid JSON before continuing.', 'schemadeck-structured-data' ),
				'confirmReset'    => __( 'Reset all SchemaDeck settings to their defaults? This cannot be undone.', 'schemadeck-structured-data' ),
				'copied'          => __( 'Copied', 'schemadeck-structured-data' ),
				'mappingSingular' => __( '1 mapping', 'schemadeck-structured-data' ),
				/* translators: %d: number of field mappings. */
				'mappingPlural'   => __( '%d mappings', 'schemadeck-structured-data' ),
			)
		);
	}

	/**
	 * Adds a settings shortcut on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '">' . esc_html__( 'Settings', 'schemadeck-structured-data' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Calls a public core service method without assuming constructor shape.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @param string $method Method name.
	 * @param array  $args   Method arguments.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	public static function call_service( $class_name, $method, array $args = array(), $fallback = null ) {
		if ( ! class_exists( $class_name ) || ! method_exists( $class_name, $method ) ) {
			return $fallback;
		}

		try {
			$services = array(
				'BeAlpha\\SchemaDeck\\Schema_Registry'  => 'registry',
				'BeAlpha\\SchemaDeck\\Post_Type_Mapper' => 'post_types',
				'BeAlpha\\SchemaDeck\\Schema_Manager'   => 'manager',
				'BeAlpha\\SchemaDeck\\Schema_Validator' => 'validator',
				'BeAlpha\\SchemaDeck\\Compatibility_Manager' => 'compatibility',
				'BeAlpha\\SchemaDeck\\Field_Mapper'     => 'fields',
			);
			if ( isset( $services[ $class_name ] ) && function_exists( 'schemadeck' ) ) {
				$plugin  = schemadeck();
				$service = is_object( $plugin ) && method_exists( $plugin, 'get' ) ? $plugin->get( $services[ $class_name ] ) : null;
				if ( is_object( $service ) && is_callable( array( $service, $method ) ) ) {
					return call_user_func_array( array( $service, $method ), $args );
				}
			}

			$reflection = new \ReflectionMethod( $class_name, $method );
			if ( $reflection->isStatic() ) {
				return $reflection->invokeArgs( null, $args );
			}

			$class_ref   = new \ReflectionClass( $class_name );
			$constructor = $class_ref->getConstructor();
			if ( $constructor && $constructor->getNumberOfRequiredParameters() > 0 ) {
				return $fallback;
			}
			$instance = $class_ref->newInstance();
			return $reflection->invokeArgs( $instance, $args );
		} catch ( \Throwable $error ) {
			return $fallback;
		}
	}

	/**
	 * Sanitizes a partial Settings API submission while preserving other tabs.
	 *
	 * @param mixed $submitted Submitted value.
	 * @return array
	 */
	public static function sanitize_partial_settings( $submitted ) {
		if ( ! is_array( $submitted ) ) {
			return Settings::all();
		}

		$current = Settings::all();
		if ( isset( $submitted['field_mappings_present'] ) ) {
			$current['field_mappings'] = array();
			unset( $submitted['field_mappings_present'] );
		}
		if ( isset( $submitted['field_mapping_rows'] ) && is_array( $submitted['field_mapping_rows'] ) ) {
			$current['field_mappings'] = self::mapping_rows( $submitted['field_mapping_rows'] );
			unset( $submitted['field_mapping_rows'] );
		}
		foreach ( $submitted as $key => $value ) {
			$key = sanitize_key( $key );
			if ( 'business' === $key && is_array( $value ) ) {
				if ( isset( $value['email'] ) && '' !== trim( (string) $value['email'] ) && ! is_email( $value['email'] ) ) {
					add_settings_error( Settings::OPTION, 'invalid_email', __( 'The business email was not changed because it is invalid.', 'schemadeck-structured-data' ), 'error' );
					unset( $value['email'] );
				}
				if ( isset( $value['telephone'] ) && '' !== trim( (string) $value['telephone'] ) && ! preg_match( '/^(?=(?:\D*\d){5,})[+0-9().\x20-]{5,30}$/', $value['telephone'] ) ) {
					add_settings_error( Settings::OPTION, 'invalid_telephone', __( 'The telephone was not changed because its format is invalid.', 'schemadeck-structured-data' ), 'error' );
					unset( $value['telephone'] );
				}
				$coordinate_ranges = array(
					'latitude'  => array( -90, 90 ),
					'longitude' => array( -180, 180 ),
				);
				foreach ( $coordinate_ranges as $coordinate => $range ) {
					if ( isset( $value[ $coordinate ] ) && '' !== (string) $value[ $coordinate ] && ( ! is_numeric( $value[ $coordinate ] ) || (float) $value[ $coordinate ] < $range[0] || (float) $value[ $coordinate ] > $range[1] ) ) {
						/* translators: %s: coordinate name, latitude or longitude. */
						add_settings_error( Settings::OPTION, 'invalid_' . $coordinate, sprintf( __( 'The %s was not changed because it is outside the valid range.', 'schemadeck-structured-data' ), $coordinate ), 'error' );
						unset( $value[ $coordinate ] );
					}
				}
				foreach ( array( 'same_as', 'opening_hours', 'amenities', 'serves_cuisine' ) as $line_key ) {
					if ( isset( $value[ $line_key ] ) && is_string( $value[ $line_key ] ) ) {
						$value[ $line_key ] = preg_split( '/\r\n|\r|\n/', $value[ $line_key ] );
					}
				}
				foreach ( array( 'contact_points', 'locations' ) as $json_key ) {
					if ( isset( $value[ $json_key ] ) && is_string( $value[ $json_key ] ) ) {
						$decoded = json_decode( wp_unslash( $value[ $json_key ] ), true );
						if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) && wp_is_numeric_array( $decoded ) ) {
							$value[ $json_key ] = $decoded;
						} else {
							/* translators: %s: business field label. */
							add_settings_error( Settings::OPTION, 'invalid_' . $json_key, sprintf( __( '%s was not changed because it must contain a valid JSON array.', 'schemadeck-structured-data' ), ucwords( str_replace( '_', ' ', $json_key ) ) ), 'error' );
							unset( $value[ $json_key ] );
						}
					}
				}
				$current[ $key ] = self::merge_settings_array( (array) $current[ $key ], $value );
			} elseif ( in_array( $key, array( 'compatibility', 'integrations' ), true ) && is_array( $value ) ) {
				$current[ $key ] = self::merge_settings_array( (array) $current[ $key ], $value );
			} else {
				$current[ $key ] = $value;
			}
		}
		return Settings::sanitize( $current );
	}

	/**
	 * Converts repeatable mapping rows into the core mapping structure.
	 *
	 * @param array $groups Submitted rows grouped by post type.
	 * @return array
	 */
	private static function mapping_rows( array $groups ) {
		$mappings = array();
		foreach ( $groups as $post_type => $rows ) {
			$post_type = sanitize_key( $post_type );
			if ( ! $post_type || ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$property = isset( $row['property'] ) ? (string) $row['property'] : '';
				if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9]*(?:\.[A-Za-z][A-Za-z0-9]*)*$/', $property ) ) {
					continue;
				}
				$mappings[ $post_type ][ $property ] = array(
					'source'     => $row['source'] ?? '',
					'key'        => $row['key'] ?? '',
					'value_type' => $row['value_type'] ?? 'string',
					'default'    => $row['default'] ?? '',
					'required'   => ! empty( $row['required'] ),
				);
			}
		}
		return $mappings;
	}

	/**
	 * Recursively merges an associative settings branch.
	 *
	 * @param array $current Current values.
	 * @param array $values  Submitted values.
	 * @return array
	 */
	private static function merge_settings_array( array $current, array $values ) {
		foreach ( $values as $key => $value ) {
			if ( isset( $current[ $key ] ) && is_array( $current[ $key ] ) && is_array( $value ) && ! wp_is_numeric_array( $value ) ) {
				$current[ $key ] = self::merge_settings_array( $current[ $key ], $value );
			} else {
				$current[ $key ] = $value;
			}
		}
		return $current;
	}
}
