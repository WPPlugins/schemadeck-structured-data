<?php
/**
 * Local schema validation.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Schema_Validator {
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
	 * Validates JSON or a decoded document.
	 *
	 * @param string|array $input Input.
	 * @return array{valid:bool,errors:array,warnings:array,recommendations:array,google:array}
	 */
	public function validate( $input ) {
		$result = array(
			'valid'           => true,
			'errors'          => array(),
			'warnings'        => array(),
			'recommendations' => array(),
			'google'          => array(),
		);
		if ( is_string( $input ) ) {
			$input = json_decode( $input, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				$result['valid'] = false;
				/* translators: %s: JSON parser error. */
				$result['errors'][] = sprintf( __( 'Invalid JSON: %s', 'schemadeck-structured-data' ), json_last_error_msg() );
				return $result;
			}
		}
		if ( ! is_array( $input ) ) {
			$result['valid']    = false;
			$result['errors'][] = __( 'The JSON-LD root must be an object.', 'schemadeck-structured-data' );
			return $result;
		}
		$nodes = isset( $input['@graph'] ) ? $input['@graph'] : array( $input );
		if ( ! is_array( $nodes ) ) {
			$result['valid']    = false;
			$result['errors'][] = __( '@graph must be an array.', 'schemadeck-structured-data' );
			return $result;
		}

		$ids = array();
		foreach ( $nodes as $index => $node ) {
			$this->validate_node( $node, $index, $result, $ids );
		}
		$result['valid'] = empty( $result['errors'] );
		return apply_filters( 'schemadeck_validation_result', $result, $input, $this );
	}

	/**
	 * Validates one graph node.
	 *
	 * @param mixed $node   Node.
	 * @param int   $index  Index.
	 * @param array $result Result by reference.
	 * @param array $ids    IDs by reference.
	 * @return void
	 */
	private function validate_node( $node, $index, array &$result, array &$ids ) {
		/* translators: %d: graph node position. */
		$prefix = sprintf( __( 'Node %d', 'schemadeck-structured-data' ), $index + 1 );
		if ( ! is_array( $node ) ) {
			$result['errors'][] = $prefix . ': ' . __( 'node must be an object.', 'schemadeck-structured-data' );
			return;
		}
		$type = $node['@type'] ?? '';
		if ( ! is_string( $type ) || ! Settings::sanitize_type( $type ) ) {
			$result['errors'][] = $prefix . ': ' . __( 'missing or invalid @type.', 'schemadeck-structured-data' );
			return;
		}
		$schema = $this->registry->get( $type );
		if ( ! $schema ) {
			/* translators: 1: node label, 2: Schema.org type. */
			$result['warnings'][] = sprintf( __( '%1$s: %2$s is not in the local registry. It may still be a valid Schema.org extension.', 'schemadeck-structured-data' ), $prefix, $type );
		}
		if ( isset( $node['@id'] ) ) {
			if ( ! is_string( $node['@id'] ) || ! filter_var( $node['@id'], FILTER_VALIDATE_URL ) ) {
				$result['errors'][] = $prefix . ': ' . __( '@id must be an absolute URL.', 'schemadeck-structured-data' );
			} elseif ( isset( $ids[ $node['@id'] ] ) ) {
				/* translators: 1: node label, 2: duplicate entity ID. */
				$result['errors'][] = sprintf( __( '%1$s: duplicate @id %2$s.', 'schemadeck-structured-data' ), $prefix, $node['@id'] );
			} else {
				$ids[ $node['@id'] ] = true;
			}
		}
		if ( $schema ) {
			foreach ( $schema->required() as $property ) {
				if ( ! array_key_exists( $property, $node ) || Field_Mapper::is_empty( $node[ $property ] ) ) {
					/* translators: 1: node label, 2: Schema.org type, 3: required property. */
					$result['errors'][] = sprintf( __( '%1$s (%2$s): required property %3$s is missing.', 'schemadeck-structured-data' ), $prefix, $type, $property );
				}
			}
			foreach ( $schema->recommended() as $property ) {
				if ( ! array_key_exists( $property, $node ) || Field_Mapper::is_empty( $node[ $property ] ) ) {
					/* translators: 1: node label, 2: Schema.org type, 3: recommended property. */
					$result['recommendations'][] = sprintf( __( '%1$s (%2$s): consider adding %3$s.', 'schemadeck-structured-data' ), $prefix, $type, $property );
				}
			}
			$properties = $schema->properties();
			foreach ( $properties as $property => $expected ) {
				if ( array_key_exists( $property, $node ) && ! $this->valid_type( $node[ $property ], $expected ) ) {
					/* translators: 1: node label, 2: Schema.org type, 3: property, 4: expected value type. */
					$result['errors'][] = sprintf( __( '%1$s (%2$s): %3$s must be %4$s.', 'schemadeck-structured-data' ), $prefix, $type, $property, $expected );
				}
			}
		}
		foreach ( $node as $property => $value ) {
			if ( '' === $property || ( '@' !== $property[0] && ! preg_match( '/^[A-Za-z][A-Za-z0-9-]*$/', $property ) ) ) {
				/* translators: 1: node label, 2: invalid property name. */
				$result['errors'][] = sprintf( __( '%1$s: invalid property name %2$s.', 'schemadeck-structured-data' ), $prefix, $property );
			}
			if ( Field_Mapper::is_empty( $value ) ) {
				/* translators: 1: node label, 2: empty property name. */
				$result['warnings'][] = sprintf( __( '%1$s: empty property %2$s should be removed.', 'schemadeck-structured-data' ), $prefix, $property );
			}
		}
		$this->google_guidance( $type, $node, $prefix, $result );
	}

	/**
	 * Checks a declared value type.
	 *
	 * @param mixed  $value    Value.
	 * @param string $expected Expected type.
	 * @return bool
	 */
	private function valid_type( $value, $expected ) {
		switch ( strtolower( $expected ) ) {
			case 'array':
				return is_array( $value );
			case 'object':
				return is_array( $value ) && ! wp_is_numeric_array( $value );
			case 'number':
				return is_numeric( $value );
			case 'boolean':
				return is_bool( $value );
			case 'url':
				return is_string( $value ) && (bool) filter_var( $value, FILTER_VALIDATE_URL );
			case 'image':
				return ( is_string( $value ) && (bool) filter_var( $value, FILTER_VALIDATE_URL ) )
					|| ( is_array( $value ) && ( ! empty( $value['url'] ) || ! empty( $value['contentUrl'] ) || ! empty( $value['@id'] ) ) );
			case 'date':
				return is_string( $value ) && (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value );
			case 'datetime':
				return is_string( $value ) && false !== strtotime( $value );
			default:
				return is_string( $value ) || is_numeric( $value );
		}
	}

	/**
	 * Adds clearly separate rich-result guidance.
	 *
	 * @param string $type   Type.
	 * @param array  $node   Node.
	 * @param string $prefix Prefix.
	 * @param array  $result Result.
	 * @return void
	 */
	private function google_guidance( $type, array $node, $prefix, array &$result ) {
		$eligible = array( 'Article', 'BlogPosting', 'NewsArticle', 'Product', 'ProductGroup', 'Event', 'JobPosting', 'Course', 'LocalBusiness', 'Restaurant' );
		if ( ! in_array( $type, $eligible, true ) ) {
			return;
		}
		if ( in_array( $type, array( 'Product', 'ProductGroup' ), true ) && empty( $node['offers'] ) && empty( $node['review'] ) && empty( $node['aggregateRating'] ) ) {
			$result['google'][] = $prefix . ': ' . __( 'Product rich-result eligibility generally requires offer, review, or rating information.', 'schemadeck-structured-data' );
		}
		if ( 'Event' === $type && empty( $node['startDate'] ) ) {
			$result['google'][] = $prefix . ': ' . __( 'Google event features require a start date.', 'schemadeck-structured-data' );
		}
	}
}
