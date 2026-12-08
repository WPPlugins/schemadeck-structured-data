<?php
/**
 * Configurable schema type definition.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Schemas;

defined( 'ABSPATH' ) || exit;

final class Configurable_Schema extends Abstract_Schema {
	/** @var array */
	private $definition;

	/**
	 * Constructor.
	 *
	 * @param array $definition Definition.
	 */
	public function __construct( array $definition ) {
		$this->definition = $definition;
	}

	/** @inheritDoc */
	public function type() {
		return $this->definition['type'];
	}

	/** @inheritDoc */
	public function label() {
		return $this->definition['label'];
	}

	/** @inheritDoc */
	public function description() {
		return $this->definition['description'] ?? '';
	}

	/** @inheritDoc */
	public function properties() {
		return array_merge( $this->common_properties(), $this->definition['properties'] ?? array() );
	}

	/** @inheritDoc */
	public function required() {
		return $this->definition['required'] ?? parent::required();
	}

	/** @inheritDoc */
	public function recommended() {
		return $this->definition['recommended'] ?? parent::recommended();
	}

	/** @inheritDoc */
	public function dependencies() {
		return $this->definition['dependencies'] ?? array();
	}
}
