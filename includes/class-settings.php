<?php
/**
 * Settings repository and sanitization.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Settings {
	const OPTION = 'schemadeck_settings';

	/**
	 * Returns default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'version'        => SCHEMADECK_VERSION,
			'global_output'  => true,
			'business'       => array(
				'name'                 => '',
				'legal_name'           => '',
				'description'          => '',
				'type'                 => 'Organization',
				'url'                  => home_url( '/' ),
				'logo'                 => '',
				'image'                => '',
				'telephone'            => '',
				'email'                => '',
				'street_address'       => '',
				'city'                 => '',
				'region'               => '',
				'postal_code'          => '',
				'country'              => '',
				'latitude'             => '',
				'longitude'            => '',
				'opening_hours'        => array(),
				'price_range'          => '',
				'founding_date'        => '',
				'tax_id'               => '',
				'same_as'              => array(),
				'contact_points'       => array(),
				'locations'            => array(),
				'checkin_time'         => '',
				'checkout_time'        => '',
				'star_rating'          => '',
				'number_of_rooms'      => '',
				'amenities'            => array(),
				'serves_cuisine'       => array(),
				'menu_url'             => '',
				'reservations_url'     => '',
				'accepts_reservations' => false,
				'parent_name'          => '',
				'parent_url'           => '',
			),
			'enabled_types'  => array(
				'Organization',
				'WebSite',
				'WebPage',
				'BreadcrumbList',
				'Article',
			),
			'post_types'     => array(
				'post' => array(
					'enabled' => true,
					'type'    => 'Article',
				),
				'page' => array(
					'enabled' => true,
					'type'    => 'WebPage',
				),
			),
			'field_mappings' => array(),
			'compatibility'  => array(
				'yoast'           => 'auto',
				'rank_math'       => 'auto',
				'woocommerce'     => 'auto',
				'events_calendar' => 'auto',
			),
			'integrations'   => array(),
			'custom_json'    => '',
		);
	}

	/**
	 * Gets all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$settings = get_option( self::OPTION, array() );
		return self::merge_recursive( self::defaults(), is_array( $settings ) ? $settings : array() );
	}

	/**
	 * Gets a setting by dot-separated path.
	 *
	 * @param string $path    Setting path.
	 * @param mixed  $fallback Default value.
	 * @return mixed
	 */
	public static function get( $path, $fallback = null ) {
		$value = self::all();
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return $fallback;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * Sanitizes the complete configuration.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			return self::all();
		}

		$output                   = self::defaults();
		$output['version']        = SCHEMADECK_VERSION;
		$output['global_output']  = ! empty( $input['global_output'] );
		$output['business']       = self::sanitize_business( isset( $input['business'] ) ? $input['business'] : array() );
		$output['enabled_types']  = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'sanitize_type' ), (array) ( $input['enabled_types'] ?? array() ) ) ) ) );
		$output['post_types']     = self::sanitize_post_types( $input['post_types'] ?? array() );
		$output['field_mappings'] = Field_Mapper::sanitize_mappings( $input['field_mappings'] ?? array() );
		$output['compatibility']  = self::sanitize_compatibility( $input['compatibility'] ?? array() );
		$output['integrations']   = self::sanitize_deep( $input['integrations'] ?? array() );
		$output['custom_json']    = self::sanitize_json( $input['custom_json'] ?? '' );

		return apply_filters( 'schemadeck_sanitized_settings', $output, $input );
	}

	/**
	 * Sanitizes business information.
	 *
	 * @param mixed $business Raw business data.
	 * @return array
	 */
	private static function sanitize_business( $business ) {
		$business = is_array( $business ) ? $business : array();
		$clean    = self::defaults()['business'];
		$text     = array( 'name', 'legal_name', 'type', 'street_address', 'city', 'region', 'postal_code', 'country', 'price_range', 'tax_id', 'checkin_time', 'checkout_time', 'parent_name' );
		$urls     = array( 'url', 'logo', 'image', 'menu_url', 'reservations_url', 'parent_url' );

		foreach ( $text as $key ) {
			$clean[ $key ] = sanitize_text_field( $business[ $key ] ?? '' );
		}
		$business_type        = self::sanitize_type( $clean['type'] );
		$clean['type']        = $business_type ? $business_type : 'Organization';
		$clean['description'] = sanitize_textarea_field( $business['description'] ?? '' );
		$clean['email']       = sanitize_email( $business['email'] ?? '' );
		$telephone            = sanitize_text_field( $business['telephone'] ?? '' );
		$clean['telephone']   = preg_match( '/^(?=(?:\D*\d){5,})[+0-9().\x20-]{5,30}$/', $telephone ) ? $telephone : '';
		foreach ( $urls as $key ) {
			$clean[ $key ] = esc_url_raw( $business[ $key ] ?? '' );
		}
		$latitude                      = $business['latitude'] ?? '';
		$longitude                     = $business['longitude'] ?? '';
		$clean['latitude']             = is_numeric( $latitude ) && (float) $latitude >= -90 && (float) $latitude <= 90 ? (string) (float) $latitude : '';
		$clean['longitude']            = is_numeric( $longitude ) && (float) $longitude >= -180 && (float) $longitude <= 180 ? (string) (float) $longitude : '';
		$date                          = sanitize_text_field( $business['founding_date'] ?? '' );
		$clean['founding_date']        = preg_match( '/^\d{4}(?:-\d{2}(?:-\d{2})?)?$/', $date ) ? $date : '';
		$clean['same_as']              = array_values( array_filter( array_map( 'esc_url_raw', (array) ( $business['same_as'] ?? array() ) ) ) );
		$clean['opening_hours']        = array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $business['opening_hours'] ?? array() ) ) ) );
		$clean['amenities']            = array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $business['amenities'] ?? array() ) ) ) );
		$clean['serves_cuisine']       = array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $business['serves_cuisine'] ?? array() ) ) ) );
		$clean['accepts_reservations'] = ! empty( $business['accepts_reservations'] );
		$clean['star_rating']          = is_numeric( $business['star_rating'] ?? '' ) && (float) $business['star_rating'] >= 1 && (float) $business['star_rating'] <= 5 ? (float) $business['star_rating'] : '';
		$clean['number_of_rooms']      = is_numeric( $business['number_of_rooms'] ?? '' ) && (int) $business['number_of_rooms'] >= 0 ? (int) $business['number_of_rooms'] : '';
		$contact_points                = $business['contact_points'] ?? array();
		$locations                     = $business['locations'] ?? array();
		$clean['contact_points']       = is_array( $contact_points ) && wp_is_numeric_array( $contact_points ) ? self::sanitize_schema_data( $contact_points ) : array();
		$clean['locations']            = is_array( $locations ) && wp_is_numeric_array( $locations ) ? self::sanitize_schema_data( $locations ) : array();
		return $clean;
	}

	/**
	 * Sanitizes mapped post types.
	 *
	 * @param mixed $mappings Raw mappings.
	 * @return array
	 */
	private static function sanitize_post_types( $mappings ) {
		$clean = array();
		foreach ( (array) $mappings as $post_type => $mapping ) {
			$post_type = sanitize_key( $post_type );
			if ( ! $post_type || ! is_array( $mapping ) ) {
				continue;
			}
			$type = self::sanitize_type( $mapping['type'] ?? '' );
			if ( $type ) {
				$clean[ $post_type ] = array(
					'enabled' => ! empty( $mapping['enabled'] ),
					'type'    => $type,
				);
			}
		}
		return $clean;
	}

	/**
	 * Sanitizes compatibility modes.
	 *
	 * @param mixed $settings Raw settings.
	 * @return array
	 */
	private static function sanitize_compatibility( $settings ) {
		$clean = array();
		foreach ( (array) $settings as $key => $value ) {
			$value                         = sanitize_key( $value );
			$clean[ sanitize_key( $key ) ] = in_array( $value, array( 'auto', 'schemadeck', 'external', 'both' ), true ) ? $value : 'auto';
		}
		return $clean;
	}

	/**
	 * Sanitizes a Schema.org type token.
	 *
	 * @param mixed $type Type.
	 * @return string
	 */
	public static function sanitize_type( $type ) {
		$type = trim( (string) $type );
		return preg_match( '/^[A-Za-z][A-Za-z0-9]*$/', $type ) ? $type : '';
	}

	/**
	 * Sanitizes JSON and rejects non-object roots.
	 *
	 * @param mixed $json JSON string.
	 * @return string
	 */
	public static function sanitize_json( $json ) {
		$json = is_string( $json ) ? wp_unslash( $json ) : '';
		if ( '' === trim( $json ) ) {
			return '';
		}
		$data = json_decode( $json, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) || array() === $data ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'invalid_json', __( 'Custom JSON-LD was not saved because it is not valid JSON.', 'schemadeck-structured-data' ) );
			}
			return '';
		}
		$data = self::sanitize_schema_data( $data );
		if ( ! is_array( $data ) || array() === $data ) {
			return '';
		}
		return wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	}

	/**
	 * Recursively sanitizes integration data without allowing objects.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sanitize_deep( $value ) {
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				$clean[ sanitize_key( $key ) ] = self::sanitize_deep( $item );
			}
			return $clean;
		}
		if ( is_bool( $value ) ) {
			return $value;
		}
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Sanitizes nested Schema.org-shaped data while preserving valid property case.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Recursion depth.
	 * @return mixed
	 */
	public static function sanitize_schema_data( $value, $depth = 0 ) {
		if ( $depth > 12 ) {
			return '';
		}
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				if ( is_int( $key ) || ctype_digit( (string) $key ) ) {
					$clean[] = self::sanitize_schema_data( $item, $depth + 1 );
					continue;
				}
				if ( ! preg_match( '/^(?:@[a-z]+|[A-Za-z][A-Za-z0-9-]*)$/', (string) $key ) ) {
					continue;
				}
				$clean[ $key ] = self::sanitize_schema_data( $item, $depth + 1 );
			}
			return $clean;
		}
		if ( is_bool( $value ) || is_int( $value ) ) {
			return $value;
		}
		if ( is_float( $value ) ) {
			return is_finite( $value ) ? $value : '';
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		if ( strlen( $value ) > 5000 ) {
			$value = substr( $value, 0, 5000 );
		}
		return filter_var( $value, FILTER_VALIDATE_URL ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Recursively merges associative settings while replacing lists.
	 *
	 * @param array $defaults Defaults.
	 * @param array $values   Saved values.
	 * @return array
	 */
	private static function merge_recursive( array $defaults, array $values ) {
		foreach ( $values as $key => $value ) {
			if ( isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && is_array( $value ) && ! wp_is_numeric_array( $value ) ) {
				$defaults[ $key ] = self::merge_recursive( $defaults[ $key ], $value );
			} else {
				$defaults[ $key ] = $value;
			}
		}
		return $defaults;
	}
}
