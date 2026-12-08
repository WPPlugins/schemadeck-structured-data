<?php
/**
 * Base schema definition.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Schemas;

use BeAlpha\SchemaDeck\Entity_Manager;
use BeAlpha\SchemaDeck\Field_Mapper;

defined( 'ABSPATH' ) || exit;

abstract class Abstract_Schema {
	/**
	 * Returns the Schema.org type.
	 *
	 * @return string
	 */
	abstract public function type();

	/**
	 * Returns a translated display name.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Returns the schema description.
	 *
	 * @return string
	 */
	public function description() {
		return '';
	}

	/**
	 * Returns property definitions keyed by Schema.org property.
	 *
	 * @return array
	 */
	public function properties() {
		return array();
	}

	/**
	 * Returns required property names.
	 *
	 * @return array
	 */
	public function required() {
		return array( 'name' );
	}

	/**
	 * Returns recommended property names.
	 *
	 * @return array
	 */
	public function recommended() {
		return array( 'description', 'image', 'url' );
	}

	/**
	 * Returns optional plugin dependencies.
	 *
	 * @return array
	 */
	public function dependencies() {
		return array();
	}

	/**
	 * Builds a node from a post and configured mappings.
	 *
	 * @param \WP_Post       $post     Post.
	 * @param array          $mappings Property mappings.
	 * @param Field_Mapper   $mapper   Mapper.
	 * @param Entity_Manager $entities Entity manager.
	 * @return array
	 */
	public function build( $post, array $mappings, Field_Mapper $mapper, Entity_Manager $entities ) {
		$url  = get_permalink( $post );
		$node = array(
			'@type' => $this->type(),
			'@id'   => $entities->id( $this->type(), $url, $post ),
			'name'  => get_the_title( $post ),
			'url'   => $url,
		);

		foreach ( $mappings as $property => $mapping ) {
			$value = $mapper->resolve( $mapping, $post, $property );
			if ( ! Field_Mapper::is_empty( $value ) ) {
				Field_Mapper::set_nested( $node, $property, $value );
			}
		}

		return apply_filters( 'schemadeck_schema_data', $node, $this->type(), $post, $mappings );
	}

	/**
	 * Common property declarations.
	 *
	 * @return array
	 */
	protected function common_properties() {
		return array(
			'name'        => 'string',
			'description' => 'text',
			'url'         => 'url',
			'image'       => 'image',
		);
	}
}
