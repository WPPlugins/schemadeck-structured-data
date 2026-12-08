<?php
/**
 * Advanced Custom Fields integration.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Safely reads and normalizes ACF field values.
 */
final class ACF {
	/**
	 * Whether ACF is available.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return function_exists( 'get_field' ) && ( class_exists( 'ACF' ) || defined( 'ACF_VERSION' ) );
	}

	/**
	 * Returns integration status.
	 *
	 * @return array
	 */
	public static function get_status() {
		return array(
			'active'  => self::is_active(),
			'version' => defined( 'ACF_VERSION' ) ? sanitize_text_field( (string) ACF_VERSION ) : '',
		);
	}

	/**
	 * Gets an ACF field and converts common return formats to scalar/array data.
	 *
	 * The `schemadeck_acf_field_value` filter receives the normalized value,
	 * field selector, object ID, raw ACF value, and format flag.
	 *
	 * @param string     $selector     Field name or key.
	 * @param int|string $object_id    Post ID or another ACF object identifier.
	 * @param bool       $format_value Whether ACF should format the value.
	 * @return mixed|null
	 */
	public static function get_field_value( $selector, $object_id = false, $format_value = true ) {
		$selector = sanitize_key( $selector );
		if ( ! self::is_active() || '' === $selector ) {
			return null;
		}

		$raw   = get_field( $selector, $object_id, (bool) $format_value );
		$value = self::normalize_value( $raw );

		return apply_filters(
			'schemadeck_acf_field_value',
			$value,
			$selector,
			$object_id,
			$raw,
			(bool) $format_value
		);
	}

	/**
	 * Returns safe field metadata when ACF exposes it.
	 *
	 * @param string     $selector  Field name or key.
	 * @param int|string $object_id Post ID or another ACF object identifier.
	 * @return array
	 */
	public static function get_field_data( $selector, $object_id = false ) {
		$selector = sanitize_key( $selector );
		if ( ! self::is_active() || ! function_exists( 'get_field_object' ) || '' === $selector ) {
			return array();
		}

		$field = get_field_object( $selector, $object_id, true, true );
		if ( ! is_array( $field ) ) {
			return array();
		}

		return array(
			'key'           => sanitize_key( isset( $field['key'] ) ? $field['key'] : '' ),
			'name'          => sanitize_key( isset( $field['name'] ) ? $field['name'] : '' ),
			'label'         => sanitize_text_field( isset( $field['label'] ) ? $field['label'] : '' ),
			'type'          => sanitize_key( isset( $field['type'] ) ? $field['type'] : '' ),
			'return_format' => sanitize_key( isset( $field['return_format'] ) ? $field['return_format'] : '' ),
			'value'         => self::normalize_value( isset( $field['value'] ) ? $field['value'] : null ),
		);
	}

	/**
	 * Normalizes values returned by ACF without leaking arbitrary objects.
	 *
	 * @param mixed $value Field value.
	 * @return mixed
	 */
	public static function normalize_value( $value ) {
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			return self::sanitize_string( $value );
		}

		if ( $value instanceof \WP_Post ) {
			return array(
				'id'    => (int) $value->ID,
				'title' => sanitize_text_field( get_the_title( $value ) ),
				'url'   => esc_url_raw( get_permalink( $value ) ),
			);
		}

		if ( $value instanceof \WP_Term ) {
			$link = get_term_link( $value );
			return array(
				'id'   => (int) $value->term_id,
				'name' => sanitize_text_field( $value->name ),
				'url'  => is_wp_error( $link ) ? '' : esc_url_raw( $link ),
			);
		}

		if ( $value instanceof \WP_User ) {
			return array(
				'id'   => (int) $value->ID,
				'name' => sanitize_text_field( $value->display_name ),
				'url'  => esc_url_raw( get_author_posts_url( $value->ID ) ),
			);
		}

		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				$clean[ is_int( $key ) ? $key : sanitize_key( $key ) ] = self::normalize_value( $item );
			}
			return $clean;
		}

		return null;
	}

	/**
	 * Sanitizes a scalar ACF string while preserving valid URLs.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function sanitize_string( $value ) {
		$value = wp_check_invalid_utf8( $value );
		if ( filter_var( $value, FILTER_VALIDATE_URL ) ) {
			return esc_url_raw( $value );
		}

		return sanitize_text_field( $value );
	}
}
