<?php
/**
 * Post type schema mapping.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Post_Type_Mapper {
	/** @var Schema_Registry */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param Schema_Registry $registry Registry.
	 */
	public function __construct( Schema_Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Public post types available for mapping.
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	public function available() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Gets the effective mapping.
	 *
	 * @param string   $post_type Post type.
	 * @param int|null $post_id   Optional post ID.
	 * @return array|null
	 */
	public function mapping( $post_type, $post_id = null ) {
		$mappings = Settings::get( 'post_types', array() );
		$mapping  = $mappings[ $post_type ] ?? null;

		if ( $post_id ) {
			if ( get_post_meta( $post_id, '_schemadeck_disable', true ) ) {
				return null;
			}
			$override = Settings::sanitize_type( get_post_meta( $post_id, '_schemadeck_type', true ) );
			$enabled  = Settings::get( 'enabled_types', array() );
			if ( $override && $this->registry->has( $override ) && in_array( $override, $enabled, true ) ) {
				$mapping = array(
					'enabled' => true,
					'type'    => $override,
				);
			}
		}

		if ( ! is_array( $mapping ) || empty( $mapping['enabled'] ) || ! $this->registry->has( $mapping['type'] ?? '' ) ) {
			return null;
		}

		return apply_filters( 'schemadeck_post_type_mapping', $mapping, $post_type, $post_id );
	}

	/**
	 * Gets configured field mappings for a post.
	 *
	 * @param string $post_type Post type.
	 * @param int    $post_id   Post ID.
	 * @return array
	 */
	public function fields( $post_type, $post_id = 0 ) {
		$all    = Settings::get( 'field_mappings', array() );
		$fields = $all[ $post_type ] ?? array();
		if ( $post_id ) {
			$overrides = get_post_meta( $post_id, '_schemadeck_overrides', true );
			if ( is_array( $overrides ) ) {
				foreach ( $overrides as $property => $value ) {
					if ( is_array( $value ) && isset( $value['source'] ) ) {
						$fields[ $property ] = $value;
						continue;
					}
					$type = 'string';
					if ( is_bool( $value ) ) {
						$type = 'boolean';
					} elseif ( is_numeric( $value ) ) {
						$type = 'number';
					} elseif ( is_array( $value ) ) {
						$type = wp_is_numeric_array( $value ) ? 'array' : 'object';
					}
					$fields[ $property ] = array(
						'source'     => 'constant',
						'default'    => $value,
						'value_type' => $type,
					);
				}
			}
		}
		return $fields;
	}
}
