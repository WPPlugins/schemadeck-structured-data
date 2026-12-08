<?php
/**
 * Universal field mapping.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Field_Mapper {
	/**
	 * Available data sources.
	 *
	 * @return array
	 */
	public function sources() {
		$sources = array(
			'title'          => __( 'WordPress title', 'schemadeck-structured-data' ),
			'content'        => __( 'WordPress content', 'schemadeck-structured-data' ),
			'excerpt'        => __( 'Excerpt', 'schemadeck-structured-data' ),
			'featured_image' => __( 'Featured image', 'schemadeck-structured-data' ),
			'permalink'      => __( 'Permalink', 'schemadeck-structured-data' ),
			'author'         => __( 'Author', 'schemadeck-structured-data' ),
			'published'      => __( 'Publication date', 'schemadeck-structured-data' ),
			'modified'       => __( 'Modified date', 'schemadeck-structured-data' ),
			'meta'           => __( 'Custom post metadata', 'schemadeck-structured-data' ),
			'taxonomy'       => __( 'Taxonomy values', 'schemadeck-structured-data' ),
			'option'         => __( 'Site option', 'schemadeck-structured-data' ),
			'business'       => __( 'Business setting', 'schemadeck-structured-data' ),
			'constant'       => __( 'Default value', 'schemadeck-structured-data' ),
			'acf'            => __( 'Advanced Custom Fields', 'schemadeck-structured-data' ),
			'meta_box'       => __( 'Meta Box', 'schemadeck-structured-data' ),
		);
		return apply_filters( 'schemadeck_field_sources', $sources );
	}

	/**
	 * Resolves one mapping.
	 *
	 * @param array|string  $mapping  Mapping.
	 * @param \WP_Post|null $post     Post.
	 * @param string        $property Schema property.
	 * @return mixed
	 */
	public function resolve( $mapping, $post = null, $property = '' ) {
		if ( is_string( $mapping ) ) {
			$mapping = array( 'source' => $mapping );
		}
		if ( ! is_array( $mapping ) ) {
			return null;
		}

		$source = sanitize_key( $mapping['source'] ?? 'constant' );
		$key    = sanitize_text_field( $mapping['key'] ?? '' );
		$value  = null;
		$post   = $post instanceof \WP_Post ? $post : null;

		switch ( $source ) {
			case 'title':
				$value = $post ? get_the_title( $post ) : '';
				break;
			case 'content':
				$value = $post ? wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) : '';
				break;
			case 'excerpt':
				$value = '';
				if ( $post ) {
					$value = $post->post_excerpt ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 55 );
				}
				break;
			case 'featured_image':
				$value = $post ? get_the_post_thumbnail_url( $post, 'full' ) : '';
				break;
			case 'permalink':
				$value = $post ? get_permalink( $post ) : home_url( '/' );
				break;
			case 'author':
				$value = $post ? get_the_author_meta( 'display_name', $post->post_author ) : '';
				break;
			case 'published':
				$value = $post && 'publish' === $post->post_status ? get_post_time( 'c', true, $post ) : '';
				break;
			case 'modified':
				$value = $post ? get_post_modified_time( 'c', true, $post ) : '';
				break;
			case 'meta':
				$value = $post && $key ? get_post_meta( $post->ID, $key, true ) : null;
				break;
			case 'taxonomy':
				$value = $post && $key ? wp_get_post_terms( $post->ID, $key, array( 'fields' => 'names' ) ) : null;
				break;
			case 'option':
				$value = $key && in_array( $key, $this->allowed_options(), true ) ? get_option( $key ) : null;
				break;
			case 'business':
				$value = $key ? Settings::get( 'business.' . $key ) : null;
				break;
			case 'acf':
				$value = $this->integration_value( 'acf', $key, $post );
				break;
			case 'meta_box':
				$value = $this->integration_value( 'meta_box', $key, $post );
				break;
			case 'constant':
			default:
				$value = $mapping['default'] ?? '';
				break;
		}

		if ( self::is_empty( $value ) && array_key_exists( 'default', $mapping ) ) {
			$value = $mapping['default'];
		}
		if ( self::is_empty( $value ) ) {
			return apply_filters( 'schemadeck_field_value', null, $mapping, $post, $property );
		}

		$value = $this->convert( $value, $mapping['value_type'] ?? 'string' );
		return apply_filters( 'schemadeck_field_value', $value, $mapping, $post, $property );
	}

	/**
	 * Converts mapped values to safe data types.
	 *
	 * @param mixed  $value Value.
	 * @param string $type  Value type.
	 * @return mixed
	 */
	public function convert( $value, $type ) {
		switch ( sanitize_key( $type ) ) {
			case 'text':
				return sanitize_textarea_field( wp_strip_all_tags( (string) $value ) );
			case 'url':
			case 'image':
				if ( is_numeric( $value ) ) {
					$value = wp_get_attachment_url( (int) $value );
				}
				return esc_url_raw( (string) $value );
			case 'number':
				return is_numeric( $value ) ? (float) $value : null;
			case 'boolean':
				return filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			case 'date':
				return $this->date( $value, false );
			case 'datetime':
				return $this->date( $value, true );
			case 'array':
				if ( is_string( $value ) ) {
					$value = preg_split( '/[\r\n,]+/', $value );
				}
				return is_array( $value ) ? array_values(
					array_filter(
						array_map( array( $this, 'sanitize_recursive' ), $value ),
						static function ( $item ) {
							return ! self::is_empty( $item );
						}
					)
				) : array();
			case 'object':
				return is_array( $value ) ? $this->sanitize_recursive( $value ) : null;
			case 'string':
			default:
				return sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		}
	}

	/**
	 * Sanitizes mapping configuration.
	 *
	 * @param mixed $mappings Raw mappings.
	 * @return array
	 */
	public static function sanitize_mappings( $mappings ) {
		$clean   = array();
		$sources = array( 'title', 'content', 'excerpt', 'featured_image', 'permalink', 'author', 'published', 'modified', 'meta', 'taxonomy', 'option', 'business', 'constant', 'acf', 'meta_box' );
		$types   = array( 'string', 'text', 'url', 'image', 'number', 'boolean', 'date', 'datetime', 'array', 'object' );

		foreach ( (array) $mappings as $post_type => $properties ) {
			$post_type = sanitize_key( $post_type );
			if ( ! $post_type || ! is_array( $properties ) ) {
				continue;
			}
			foreach ( $properties as $property => $mapping ) {
				$property = self::sanitize_property_path( $property );
				if ( ! $property || ! is_array( $mapping ) ) {
					continue;
				}
				$source = sanitize_key( $mapping['source'] ?? '' );
				$type   = sanitize_key( $mapping['value_type'] ?? 'string' );
				if ( ! in_array( $source, $sources, true ) ) {
					continue;
				}
				$clean[ $post_type ][ $property ] = array(
					'source'     => $source,
					'key'        => sanitize_text_field( $mapping['key'] ?? '' ),
					'value_type' => in_array( $type, $types, true ) ? $type : 'string',
					'default'    => self::sanitize_default( $mapping['default'] ?? '' ),
					'required'   => ! empty( $mapping['required'] ),
				);
			}
		}
		return $clean;
	}

	/**
	 * Sets a dot-separated nested property safely.
	 *
	 * @param array  $target Target.
	 * @param string $path   Property path.
	 * @param mixed  $value  Value.
	 * @return void
	 */
	public static function set_nested( array &$target, $path, $value ) {
		$path = self::sanitize_property_path( $path );
		if ( ! $path ) {
			return;
		}
		$cursor =& $target;
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! isset( $cursor[ $part ] ) || ! is_array( $cursor[ $part ] ) ) {
				$cursor[ $part ] = array();
			}
			$cursor =& $cursor[ $part ];
		}
		$cursor = $value;
	}

	/**
	 * Detects values that should not be emitted.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_empty( $value ) {
		return null === $value || '' === $value || ( is_array( $value ) && empty( $value ) );
	}

	/**
	 * Recursively removes empty values.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function remove_empty( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$clean = array();
		foreach ( $value as $key => $item ) {
			$item = self::remove_empty( $item );
			if ( ! self::is_empty( $item ) ) {
				$clean[ $key ] = $item;
			}
		}
		return $clean;
	}

	/** @return array */
	private function allowed_options() {
		return apply_filters( 'schemadeck_allowed_option_sources', array( 'blogname', 'blogdescription', 'siteurl', 'home', 'admin_email', 'timezone_string', 'date_format', 'time_format' ) );
	}

	/** @return mixed */
	private function integration_value( $integration, $key, $post ) {
		if ( ! $post || ! $key ) {
			return null;
		}
		$class = 'BeAlpha\\SchemaDeck\\Integrations\\' . ( 'acf' === $integration ? 'ACF' : 'Meta_Box' );
		return class_exists( $class ) && is_callable( array( $class, 'get_field_value' ) ) ? $class::get_field_value( $key, $post->ID ) : null;
	}

	/** @return string */
	private function date( $value, $with_time ) {
		$value = sanitize_text_field( (string) $value );
		if ( preg_match( '/^\d{8}$/', $value ) ) {
			$value = substr( $value, 0, 4 ) . '-' . substr( $value, 4, 2 ) . '-' . substr( $value, 6, 2 );
		}
		try {
			$date = new \DateTimeImmutable( $value, wp_timezone() );
		} catch ( \Exception $exception ) {
			return '';
		}
		return $with_time ? $date->format( DATE_W3C ) : $date->format( 'Y-m-d' );
	}

	/** @return mixed */
	private function sanitize_recursive( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( $this, 'sanitize_recursive' ), $value );
		}
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/** @return string */
	private static function sanitize_property_path( $property ) {
		$property = (string) $property;
		return preg_match( '/^[A-Za-z][A-Za-z0-9]*(?:\.[A-Za-z][A-Za-z0-9]*)*$/', $property ) ? $property : '';
	}

	/** @return mixed */
	private static function sanitize_default( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'sanitize_default' ), $value );
		}
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}
}
