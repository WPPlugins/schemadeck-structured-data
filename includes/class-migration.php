<?php
/**
 * Legacy Hotel Schema migration.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Migration {
	const LEGACY_OPTION = 'hotel_schema_settings';
	const STATE_OPTION  = 'schemadeck_migration_state';
	const BACKUP_OPTION = 'schemadeck_legacy_backup';

	/**
	 * Runs migrations idempotently.
	 *
	 * @return bool
	 */
	public static function run() {
		$state = get_option( self::STATE_OPTION, array() );
		if ( ! empty( $state['hotel_schema_1_2'] ) ) {
			return true;
		}
		$legacy = get_option( self::LEGACY_OPTION, null );
		if ( ! is_array( $legacy ) || empty( $legacy ) ) {
			update_option( self::STATE_OPTION, array_merge( (array) $state, array( 'hotel_schema_1_2' => 'not_found' ) ), false );
			return true;
		}

		if ( false === get_option( self::BACKUP_OPTION, false ) ) {
			add_option( self::BACKUP_OPTION, $legacy, '', false );
		}
		$current  = Settings::all();
		$migrated = self::convert( $legacy, $current );
		if ( ! update_option( Settings::OPTION, $migrated, false ) && get_option( Settings::OPTION ) !== $migrated ) {
			update_option( self::STATE_OPTION, array_merge( (array) $state, array( 'hotel_schema_1_2' => 'failed' ) ), false );
			return false;
		}
		update_option( 'schemadeck_version', SCHEMADECK_VERSION, false );
		update_option(
			self::STATE_OPTION,
			array_merge(
				(array) $state,
				array(
					'hotel_schema_1_2' => 'complete',
					'completed_at'     => time(),
				)
			),
			false
		);
		return true;
	}

	/**
	 * Converts known 1.2.0 options.
	 *
	 * @param array $legacy Legacy settings.
	 * @param array $target Target settings.
	 * @return array
	 */
	public static function convert( array $legacy, array $target = array() ) {
		$target = array_replace_recursive( Settings::defaults(), $target );
		$b      =& $target['business'];
		$map    = array(
			'hotel_name'            => 'name',
			'hotel_description'     => 'description',
			'business_type'         => 'type',
			'hotel_phone'           => 'telephone',
			'hotel_email'           => 'email',
			'hotel_street'          => 'street_address',
			'hotel_city'            => 'city',
			'hotel_state'           => 'region',
			'hotel_zip'             => 'postal_code',
			'hotel_country'         => 'country',
			'hotel_lat'             => 'latitude',
			'hotel_lng'             => 'longitude',
			'hotel_price_range'     => 'price_range',
			'checkin_time'          => 'checkin_time',
			'checkout_time'         => 'checkout_time',
			'hotel_star_rating'     => 'star_rating',
			'hotel_number_of_rooms' => 'number_of_rooms',
			'menu_url'              => 'menu_url',
			'reservations_url'      => 'reservations_url',
			'accepts_reservations'  => 'accepts_reservations',
			'parent_name'           => 'parent_name',
			'parent_url'            => 'parent_url',
		);
		foreach ( $map as $old => $new ) {
			if ( isset( $legacy[ $old ] ) && ! Field_Mapper::is_empty( $legacy[ $old ] ) ) {
				$b[ $new ] = $legacy[ $old ];
			}
		}
		$b['logo']           = self::media_url( $legacy['logo_url'] ?? '' );
		$b['image']          = self::media_url( $legacy['hotel_schema_image'] ?? '' );
		$b['same_as']        = self::lines( $legacy['same_as_urls'] ?? array(), true );
		$b['opening_hours']  = self::lines( $legacy['opening_hours'] ?? array() );
		$b['amenities']      = self::lines( $legacy['hotel_amenities'] ?? array() );
		$b['serves_cuisine'] = self::lines( $legacy['serves_cuisine'] ?? array() );
		if ( ! in_array( $b['type'], $target['enabled_types'], true ) ) {
			$target['enabled_types'][] = $b['type'];
		}

		$role_types = array(
			'room'  => 'HotelRoom',
			'offer' => 'Offer',
			'event' => 'Event',
			'venue' => 'EventVenue',
		);
		$cpt_map    = array_key_exists( 'cpt_map', $legacy ) && is_array( $legacy['cpt_map'] ) ? $legacy['cpt_map'] : array(
			'accommodations' => 'room',
			'offer'          => 'offer',
		);
		foreach ( $cpt_map as $post_type => $role ) {
			$post_type = sanitize_key( $post_type );
			if ( $post_type && isset( $role_types[ $role ] ) ) {
				$target['post_types'][ $post_type ]     = array(
					'enabled' => true,
					'type'    => $role_types[ $role ],
				);
				$target['field_mappings'][ $post_type ] = self::legacy_fields( $role );
			}
		}
		$custom = Settings::sanitize_json( $legacy['hotel_custom_schema'] ?? '' );
		if ( $custom ) {
			$target['custom_json'] = $custom;
		}
		$target['version'] = SCHEMADECK_VERSION;
		return Settings::sanitize( $target );
	}

	/**
	 * Restores the migration backup to the old option.
	 *
	 * @return bool
	 */
	public static function restore_backup() {
		$backup = get_option( self::BACKUP_OPTION, false );
		return is_array( $backup ) && update_option( self::LEGACY_OPTION, $backup, false );
	}

	/** @return array */
	private static function legacy_fields( $role ) {
		$fields = array();
		if ( 'room' === $role ) {
			$fields = array(
				'description'     => array(
					'source'     => 'meta',
					'key'        => '_schema_description',
					'value_type' => 'text',
				),
				'offers.url'      => array(
					'source'     => 'meta',
					'key'        => '_schema_book_now_url',
					'value_type' => 'url',
				),
				'occupancy.value' => array(
					'source'     => 'meta',
					'key'        => 'occupancy',
					'value_type' => 'number',
				),
			);
		} elseif ( 'event' === $role ) {
			$fields = array(
				'startDate'     => array(
					'source'     => 'meta',
					'key'        => '_schema_event_start',
					'value_type' => 'datetime',
					'required'   => true,
				),
				'endDate'       => array(
					'source'     => 'meta',
					'key'        => '_schema_event_end',
					'value_type' => 'datetime',
				),
				'location.name' => array(
					'source'     => 'meta',
					'key'        => 'event_location',
					'value_type' => 'string',
				),
			);
		} elseif ( 'offer' === $role ) {
			$fields = array(
				'url' => array(
					'source'     => 'meta',
					'key'        => '_schema_external_url',
					'value_type' => 'url',
				),
			);
		} elseif ( 'venue' === $role ) {
			$fields = array(
				'maximumAttendeeCapacity' => array(
					'source'     => 'meta',
					'key'        => 'max_guests',
					'value_type' => 'number',
				),
			);
		}
		return $fields;
	}

	/** @return array */
	private static function lines( $value, $urls = false ) {
		$values = is_array( $value ) ? $value : preg_split( '/\R/', (string) $value );
		$values = array_map( $urls ? 'esc_url_raw' : 'sanitize_text_field', $values );
		return array_values( array_unique( array_filter( $values ) ) );
	}

	/** @return string */
	private static function media_url( $value ) {
		if ( is_numeric( $value ) ) {
			$url = wp_get_attachment_url( (int) $value );
			return $url ? (string) $url : '';
		}
		return esc_url_raw( (string) $value );
	}
}
