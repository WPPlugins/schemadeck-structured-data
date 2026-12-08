<?php
/**
 * Meta Box integration.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Safely reads and normalizes Meta Box field values.
 */
final class Meta_Box {
	/**
	 * Whether Meta Box is available.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return function_exists( 'rwmb_get_value' ) || class_exists( 'RWMB_Loader' );
	}

	/**
	 * Returns integration status.
	 *
	 * @return array
	 */
	public static function get_status() {
		$version = defined( 'RWMB_VER' ) ? RWMB_VER : ( defined( 'RWMB_VERSION' ) ? RWMB_VERSION : '' );

		return array(
			'active'  => self::is_active(),
			'version' => sanitize_text_field( (string) $version ),
		);
	}

	/**
	 * Gets a Meta Box field and normalizes common return formats.
	 *
	 * The `schemadeck_meta_box_field_value` filter receives the normalized
	 * value, field ID, object ID, raw value, and field arguments.
	 *
	 * @param string $field_id Field ID.
	 * @param int    $object_id Object ID.
	 * @param array  $args      Arguments accepted by rwmb_get_value().
	 * @return mixed|null
	 */
	public static function get_field_value( $field_id, $object_id = 0, $args = array() ) {
		$field_id = sanitize_key( $field_id );
		if ( ! function_exists( 'rwmb_get_value' ) || '' === $field_id ) {
			return null;
		}

		$args      = is_array( $args ) ? $args : array();
		$object_id = absint( $object_id );
		$raw       = rwmb_get_value( $field_id, $args, $object_id ? $object_id : null );
		$value     = self::normalize_value( $raw );

		return apply_filters(
			'schemadeck_meta_box_field_value',
			$value,
			$field_id,
			$object_id,
			$raw,
			$args
		);
	}

	/**
	 * Returns safe field metadata when the Meta Box registry is available.
	 *
	 * @param string $field_id  Field ID.
	 * @param int    $object_id Object ID.
	 * @return array
	 */
	public static function get_field_data( $field_id, $object_id = 0 ) {
		$field_id = sanitize_key( $field_id );
		if ( '' === $field_id || ! function_exists( 'rwmb_get_field_settings' ) ) {
			return array();
		}

		$object_id = absint( $object_id );
		$field     = rwmb_get_field_settings( $field_id, array(), $object_id ? $object_id : null );
		if ( ! is_array( $field ) ) {
			return array();
		}

		return array(
			'id'         => sanitize_key( isset( $field['id'] ) ? $field['id'] : $field_id ),
			'name'       => sanitize_text_field( isset( $field['name'] ) ? $field['name'] : '' ),
			'type'       => sanitize_key( isset( $field['type'] ) ? $field['type'] : '' ),
			'clone'      => ! empty( $field['clone'] ),
			'multiple'   => ! empty( $field['multiple'] ),
			'field_name' => sanitize_key( isset( $field['field_name'] ) ? $field['field_name'] : '' ),
			'std'        => self::normalize_value( isset( $field['std'] ) ? $field['std'] : null ),
			'value'      => self::get_field_value( $field_id, $object_id ),
		);
	}

	/**
	 * Normalizes values without exposing arbitrary objects.
	 *
	 * @param mixed $value Field value.
	 * @return mixed
	 */
	public static function normalize_value( $value ) {
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			$value = wp_check_invalid_utf8( $value );
			return filter_var( $value, FILTER_VALIDATE_URL ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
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
}
