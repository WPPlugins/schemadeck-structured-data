<?php
/**
 * The Events Calendar integration.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Maps The Events Calendar records to Event schema.
 */
final class Events_Calendar {
	/**
	 * Whether The Events Calendar is available.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return function_exists( 'tribe_get_event' )
			|| class_exists( 'Tribe__Events__Main' )
			|| defined( 'TRIBE_EVENTS_FILE' );
	}

	/**
	 * Returns integration status.
	 *
	 * @return array
	 */
	public static function get_status() {
		$version = defined( 'TRIBE_EVENTS_VERSION' ) ? TRIBE_EVENTS_VERSION : '';

		return array(
			'active'  => self::is_active(),
			'version' => sanitize_text_field( (string) $version ),
			'mode'    => self::get_compatibility_mode(),
		);
	}

	/**
	 * Gets the configured Events Calendar compatibility mode.
	 *
	 * @return string
	 */
	public static function get_compatibility_mode() {
		$mode = 'auto';
		if ( class_exists( '\BeAlpha\SchemaDeck\Settings' ) ) {
			$mode = \BeAlpha\SchemaDeck\Settings::get( 'compatibility.events_calendar', 'auto' );
		}
		$mode = sanitize_key( (string) $mode );
		return in_array( $mode, array( 'auto', 'schemadeck', 'external', 'both' ), true ) ? $mode : 'auto';
	}

	/**
	 * Whether SchemaDeck should provide Event schema.
	 *
	 * @param int $event_id Event post ID.
	 * @return bool
	 */
	public static function should_output( $event_id = 0 ) {
		$event_id = absint( $event_id );
		$mode     = self::get_compatibility_mode();
		if ( ! self::is_active() || in_array( $mode, array( 'auto', 'external' ), true ) ) {
			return false;
		}
		if ( 'schemadeck' === $mode ) {
			return true;
		}
		$owner = apply_filters( 'schemadeck_external_schema_owner', false, 'Event', $event_id );
		$owner = apply_filters( 'schemadeck_events_calendar_external_schema_owner', $owner, $event_id );

		return ! $owner;
	}

	/**
	 * Builds a sanitized Event graph node.
	 *
	 * The `schemadeck_events_calendar_event_data` filter receives the generated
	 * data, event ID, and event object.
	 *
	 * @param int|\WP_Post|object $event Event ID or event object.
	 * @return array
	 */
	public static function get_event_data( $event = 0 ) {
		if ( ! self::is_active() ) {
			return array();
		}

		$event_id = is_object( $event ) && isset( $event->ID ) ? absint( $event->ID ) : absint( $event );
		$event_id = $event_id ? $event_id : absint( get_the_ID() );
		if ( ! $event_id || ! self::should_output( $event_id ) ) {
			return array();
		}

		$event_object = function_exists( 'tribe_get_event' ) ? tribe_get_event( $event_id ) : get_post( $event_id );
		if ( ! is_object( $event_object ) ) {
			return array();
		}

		$url  = get_permalink( $event_id );
		$data = array(
			'@type'               => 'Event',
			'@id'                 => esc_url_raw( $url . '#event' ),
			'name'                => sanitize_text_field( get_the_title( $event_id ) ),
			'url'                 => esc_url_raw( $url ),
			'description'         => sanitize_text_field( wp_strip_all_tags( get_post_field( 'post_content', $event_id ) ) ),
			'eventStatus'         => self::get_event_status( $event_id ),
			'eventAttendanceMode' => self::get_attendance_mode( $event_id ),
		);

		if ( function_exists( 'tribe_get_start_date' ) ) {
			$data['startDate'] = sanitize_text_field( tribe_get_start_date( $event_id, false, DATE_W3C ) );
		}
		if ( function_exists( 'tribe_get_end_date' ) ) {
			$data['endDate'] = sanitize_text_field( tribe_get_end_date( $event_id, false, DATE_W3C ) );
		}

		$image = get_the_post_thumbnail_url( $event_id, 'full' );
		if ( $image ) {
			$data['image'] = array( esc_url_raw( $image ) );
		}

		$location = self::get_location( $event_id );
		if ( $location ) {
			$data['location'] = $location;
		}

		$organizer = self::get_organizer( $event_id );
		if ( $organizer ) {
			$data['organizer'] = $organizer;
		}

		$offers = self::get_offer( $event_id );
		if ( $offers ) {
			$data['offers'] = $offers;
		}

		$data = self::remove_empty( $data );
		return (array) apply_filters( 'schemadeck_events_calendar_event_data', $data, $event_id, $event_object );
	}

	/**
	 * Alias for consumers that use a generic integration data method.
	 *
	 * @param int|\WP_Post|object $event Event ID or event object.
	 * @return array
	 */
	public static function get_data( $event = 0 ) {
		return self::get_event_data( $event );
	}

	/**
	 * Builds Place or VirtualLocation data.
	 *
	 * @param int $event_id Event post ID.
	 * @return array
	 */
	private static function get_location( $event_id ) {
		$virtual_url = get_post_meta( $event_id, '_tribe_events_virtual_url', true );
		if ( $virtual_url ) {
			return array(
				'@type' => 'VirtualLocation',
				'url'   => esc_url_raw( $virtual_url ),
			);
		}

		if ( ! function_exists( 'tribe_get_venue_id' ) ) {
			return array();
		}
		$venue_id = absint( tribe_get_venue_id( $event_id ) );
		if ( ! $venue_id ) {
			return array();
		}

		$name  = function_exists( 'tribe_get_venue' ) ? tribe_get_venue( $event_id ) : get_the_title( $venue_id );
		$place = array(
			'@type' => 'Place',
			'name'  => sanitize_text_field( $name ),
			'url'   => esc_url_raw( get_permalink( $venue_id ) ),
		);

		$address = array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => self::call_tribe( 'tribe_get_address', $event_id ),
			'addressLocality' => self::call_tribe( 'tribe_get_city', $event_id ),
			'addressRegion'   => self::call_tribe( 'tribe_get_region', $event_id ),
			'postalCode'      => self::call_tribe( 'tribe_get_zip', $event_id ),
			'addressCountry'  => self::call_tribe( 'tribe_get_country', $event_id ),
		);
		$address = self::remove_empty( $address );
		if ( count( $address ) > 1 ) {
			$place['address'] = $address;
		}

		return self::remove_empty( $place );
	}

	/**
	 * Builds organizer data.
	 *
	 * @param int $event_id Event post ID.
	 * @return array
	 */
	private static function get_organizer( $event_id ) {
		if ( ! function_exists( 'tribe_get_organizer_id' ) ) {
			return array();
		}
		$organizer_id = absint( tribe_get_organizer_id( $event_id ) );
		if ( ! $organizer_id ) {
			return array();
		}

		$name = function_exists( 'tribe_get_organizer' ) ? tribe_get_organizer( $event_id ) : get_the_title( $organizer_id );
		$url  = function_exists( 'tribe_get_organizer_website_url' )
			? tribe_get_organizer_website_url( $event_id )
			: get_permalink( $organizer_id );

		return self::remove_empty(
			array(
				'@type' => 'Organization',
				'name'  => sanitize_text_field( $name ),
				'url'   => esc_url_raw( $url ),
			)
		);
	}

	/**
	 * Builds an Event Offer when a numeric cost is available.
	 *
	 * @param int $event_id Event post ID.
	 * @return array
	 */
	private static function get_offer( $event_id ) {
		if ( ! function_exists( 'tribe_get_cost' ) ) {
			return array();
		}

		$cost = html_entity_decode(
			wp_strip_all_tags( tribe_get_cost( $event_id, false ) ),
			ENT_QUOTES,
			get_bloginfo( 'charset' )
		);
		$cost = preg_replace( '/[^0-9.,-]/', '', $cost );
		if ( '' === $cost && function_exists( 'tribe_is_free_event' ) && tribe_is_free_event( $event_id ) ) {
			$cost = '0';
		}
		$cost = str_replace( ',', '.', $cost );
		if ( ! is_numeric( $cost ) ) {
			return array();
		}

		$currency = get_post_meta( $event_id, '_EventCurrencyCode', true );
		$currency = strtoupper( sanitize_text_field( $currency ) );
		$currency = preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : '';
		$currency = strtoupper(
			sanitize_text_field(
				apply_filters( 'schemadeck_events_calendar_currency', $currency, $event_id )
			)
		);
		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return array();
		}

		return self::remove_empty(
			array(
				'@type'         => 'Offer',
				'url'           => esc_url_raw( get_permalink( $event_id ) ),
				'price'         => (string) (float) $cost,
				'priceCurrency' => sanitize_text_field( $currency ),
				'availability'  => 'https://schema.org/InStock',
				'validFrom'     => get_the_date( DATE_W3C, $event_id ),
			)
		);
	}

	/**
	 * Gets event status.
	 *
	 * @param int $event_id Event post ID.
	 * @return string
	 */
	private static function get_event_status( $event_id ) {
		if ( function_exists( 'tribe_is_event_canceled' ) && tribe_is_event_canceled( $event_id ) ) {
			return 'https://schema.org/EventCancelled';
		}
		if ( function_exists( 'tribe_is_event_postponed' ) && tribe_is_event_postponed( $event_id ) ) {
			return 'https://schema.org/EventPostponed';
		}
		return 'https://schema.org/EventScheduled';
	}

	/**
	 * Gets event attendance mode.
	 *
	 * @param int $event_id Event post ID.
	 * @return string
	 */
	private static function get_attendance_mode( $event_id ) {
		$virtual = (bool) get_post_meta( $event_id, '_tribe_events_virtual_url', true );
		$venue   = function_exists( 'tribe_get_venue_id' ) && tribe_get_venue_id( $event_id );
		if ( $virtual && $venue ) {
			return 'https://schema.org/MixedEventAttendanceMode';
		}
		return $virtual
			? 'https://schema.org/OnlineEventAttendanceMode'
			: 'https://schema.org/OfflineEventAttendanceMode';
	}

	/**
	 * Safely invokes a scalar The Events Calendar template function.
	 *
	 * @param string $callback Function name.
	 * @param int    $event_id Event post ID.
	 * @return string
	 */
	private static function call_tribe( $callback, $event_id ) {
		if ( ! function_exists( $callback ) ) {
			return '';
		}
		$value = call_user_func( $callback, $event_id );
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Recursively removes empty values while preserving zero.
	 *
	 * @param array $data Data.
	 * @return array
	 */
	private static function remove_empty( $data ) {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$value        = self::remove_empty( $value );
				$data[ $key ] = $value;
			}
			if ( '' === $value || null === $value || array() === $value ) {
				unset( $data[ $key ] );
			}
		}
		return $data;
	}
}
