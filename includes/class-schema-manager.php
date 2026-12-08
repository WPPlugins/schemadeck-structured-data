<?php
/**
 * Schema graph generation.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Schema_Manager {
	/** @var Schema_Registry */
	private $registry;
	/** @var Entity_Manager */
	private $entities;
	/** @var Field_Mapper */
	private $fields;
	/** @var Post_Type_Mapper */
	private $post_types;
	/** @var Compatibility_Manager */
	private $compatibility;

	/**
	 * Constructor.
	 *
	 * @param Schema_Registry       $registry      Registry.
	 * @param Entity_Manager        $entities      Entity manager.
	 * @param Field_Mapper          $fields        Field mapper.
	 * @param Post_Type_Mapper      $post_types    Post type mapper.
	 * @param Compatibility_Manager $compatibility Compatibility manager.
	 */
	public function __construct( Schema_Registry $registry, Entity_Manager $entities, Field_Mapper $fields, Post_Type_Mapper $post_types, Compatibility_Manager $compatibility ) {
		$this->registry      = $registry;
		$this->entities      = $entities;
		$this->fields        = $fields;
		$this->post_types    = $post_types;
		$this->compatibility = $compatibility;
	}

	/**
	 * Builds the current request graph.
	 *
	 * @param \WP_Post|null $post Optional post (used by previews/tests).
	 * @return array
	 */
	public function graph( $post = null ) {
		if ( ! Settings::get( 'global_output', true ) ) {
			return array();
		}
		if ( null === $post && is_404() ) {
			return array();
		}
		if ( null === $post && is_singular() ) {
			$queried = get_queried_object();
			$post    = $queried instanceof \WP_Post ? $queried : null;
		}
		if ( $post && get_post_meta( $post->ID, '_schemadeck_disable', true ) ) {
			return array();
		}

		$graph = array();
		foreach ( array( 'Organization', 'WebSite' ) as $type ) {
			if ( $this->enabled( $type, $post ) ) {
				$node = 'Organization' === $type ? $this->organization() : $this->website();
				if ( $node ) {
					$graph[] = $node;
				}
			}
		}

		$business = $this->business();
		if ( $business && $this->enabled( $business['@type'], $post ) ) {
			$graph[] = $business;
			foreach ( $this->location_nodes() as $location ) {
				$graph[] = $location;
			}
		}

		$page_url = $post ? get_permalink( $post ) : $this->current_url();
		if ( $page_url && $this->enabled( 'BreadcrumbList', $post ) ) {
			$graph[] = $this->breadcrumb( $post );
		}
		if ( $page_url && $this->enabled( 'WebPage', $post ) ) {
			$graph[] = $this->webpage( $post );
		}

		if ( $post ) {
			$mapped = $this->mapped_node( $post );
			if ( $mapped ) {
				$graph[] = $mapped;
			}
			foreach ( $this->custom_nodes( get_post_meta( $post->ID, '_schemadeck_custom_json', true ) ) as $node ) {
				$graph[] = $node;
			}
		}
		foreach ( $this->custom_nodes( Settings::get( 'custom_json', '' ) ) as $node ) {
			$graph[] = $node;
		}

		$graph = $this->entities->deduplicate( Field_Mapper::remove_empty( $graph ) );
		return apply_filters( 'schemadeck_graph', $graph, $post, $this );
	}

	/**
	 * Builds the JSON-LD document.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return array
	 */
	public function document( $post = null ) {
		$graph = $this->graph( $post );
		return $graph ? array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		) : array();
	}

	/**
	 * Main organization node.
	 *
	 * @return array
	 */
	public function organization() {
		$business = Settings::get( 'business', array() );
		$name     = $business['name'] ? $business['name'] : get_bloginfo( 'name' );
		$node     = array(
			'@type' => 'Organization',
			'@id'   => $this->entities->organization_id(),
			'name'  => $name,
			'url'   => $business['url'] ? $business['url'] : home_url( '/' ),
		);
		$map      = array(
			'legalName'    => 'legal_name',
			'description'  => 'description',
			'email'        => 'email',
			'telephone'    => 'telephone',
			'foundingDate' => 'founding_date',
			'taxID'        => 'tax_id',
			'sameAs'       => 'same_as',
			'contactPoint' => 'contact_points',
		);
		foreach ( $map as $property => $key ) {
			if ( ! Field_Mapper::is_empty( $business[ $key ] ?? null ) ) {
				$node[ $property ] = $business[ $key ];
			}
		}
		if ( ! empty( $business['logo'] ) ) {
			$node['logo']  = $this->image_object( $business['logo'], 'logo' );
			$node['image'] = $this->entities->reference( $node['logo']['@id'] );
		}
		return apply_filters( 'schemadeck_schema_data', Field_Mapper::remove_empty( $node ), 'Organization', null, array() );
	}

	/**
	 * Primary business node.
	 *
	 * @return array
	 */
	public function business() {
		$b    = Settings::get( 'business', array() );
		$type = Settings::sanitize_type( $b['type'] ?? '' );
		if ( ! $type || 'Organization' === $type || ! $this->registry->has( $type ) ) {
			return array();
		}
		$node    = array(
			'@type'              => $type,
			'@id'                => $this->entities->id( $type, home_url( '/' ) ),
			'name'               => $b['name'] ? $b['name'] : get_bloginfo( 'name' ),
			'url'                => $b['url'] ? $b['url'] : home_url( '/' ),
			'description'        => $b['description'],
			'telephone'          => $b['telephone'],
			'email'              => $b['email'],
			'priceRange'         => $b['price_range'],
			'openingHours'       => $b['opening_hours'],
			'parentOrganization' => $this->entities->reference( $this->entities->organization_id() ),
		);
		$address = $this->address( $b );
		if ( $address ) {
			$node['address'] = $address;
		}
		if ( '' !== (string) $b['latitude'] && '' !== (string) $b['longitude'] ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $b['latitude'],
				'longitude' => (float) $b['longitude'],
			);
		}
		if ( ! empty( $b['image'] ) ) {
			$node['image'] = esc_url_raw( $b['image'] );
		}
		if ( ! empty( $b['amenities'] ) ) {
			$node['amenityFeature'] = array_map(
				static function ( $name ) {
					return array(
						'@type' => 'LocationFeatureSpecification',
						'name'  => $name,
						'value' => true,
					);
				},
				$b['amenities']
			);
		}
		if ( in_array( $type, array( 'Hotel', 'Resort', 'LodgingBusiness', 'BedAndBreakfast' ), true ) ) {
			$node['checkinTime']   = $b['checkin_time'];
			$node['checkoutTime']  = $b['checkout_time'];
			$node['numberOfRooms'] = $b['number_of_rooms'];
			if ( $b['star_rating'] ) {
				$node['starRating'] = array(
					'@type'       => 'Rating',
					'ratingValue' => $b['star_rating'],
					'bestRating'  => 5,
					'worstRating' => 1,
				);
			}
		}
		if ( in_array( $type, array( 'Restaurant', 'FoodEstablishment', 'CafeOrCoffeeShop', 'BarOrPub' ), true ) ) {
			$node['servesCuisine']       = $b['serves_cuisine'];
			$node['hasMenu']             = $b['menu_url'];
			$node['acceptsReservations'] = $b['reservations_url'] ? $b['reservations_url'] : $b['accepts_reservations'];
		}
		if ( in_array( $type, array( 'Hotel', 'Resort', 'LodgingBusiness', 'BedAndBreakfast' ), true ) && ! empty( $b['reservations_url'] ) ) {
			$node['potentialAction'] = array(
				'@type'  => 'ReserveAction',
				'target' => esc_url_raw( $b['reservations_url'] ),
			);
		}
		if ( ! empty( $b['parent_name'] ) ) {
			$node['containedInPlace'] = array(
				'@type' => 'Place',
				'name'  => $b['parent_name'],
				'url'   => $b['parent_url'],
			);
		}
		return apply_filters( 'schemadeck_schema_data', Field_Mapper::remove_empty( $node ), $type, null, array() );
	}

	/**
	 * Website node.
	 *
	 * @return array
	 */
	public function website() {
		$url = home_url( '/' );
		return array(
			'@type'           => 'WebSite',
			'@id'             => $this->entities->website_id(),
			'url'             => $url,
			'name'            => get_bloginfo( 'name' ),
			'publisher'       => $this->entities->reference( $this->entities->organization_id() ),
			'inLanguage'      => get_bloginfo( 'language' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => add_query_arg( 's', '{search_term_string}', $url ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);
	}

	/**
	 * Web page node.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return array
	 */
	public function webpage( $post = null ) {
		$url           = $post ? get_permalink( $post ) : $this->current_url();
		$business_type = Settings::get( 'business.type', 'Organization' );
		$business_on   = 'Organization' !== $business_type && in_array( $business_type, Settings::get( 'enabled_types', array() ), true );
		$about_id      = $business_on ? $this->entities->id( $business_type, home_url( '/' ) ) : $this->entities->organization_id();
		$node          = array(
			'@type'      => 'WebPage',
			'@id'        => $this->entities->id( 'WebPage', $url, $post ),
			'url'        => $url,
			'name'       => $post ? get_the_title( $post ) : $this->document_title(),
			'isPartOf'   => $this->entities->reference( $this->entities->website_id() ),
			'about'      => $this->entities->reference( $about_id ),
			'breadcrumb' => $this->entities->reference( $this->entities->id( 'BreadcrumbList', $url, $post ) ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( $post ) {
			$published = get_post_time( 'c', true, $post );
			$modified  = get_post_modified_time( 'c', true, $post );
			if ( $published ) {
				$node['datePublished'] = $published;
			}
			if ( $modified ) {
				$node['dateModified'] = $modified;
			}
			$mapping = $this->post_types->mapping( $post->post_type, $post->ID );
			if ( $mapping ) {
				$node['primaryEntity'] = $this->entities->reference( $this->entities->id( $mapping['type'], $url, $post ) );
			}
		}
		return Field_Mapper::remove_empty( $node );
	}

	/**
	 * Breadcrumb list.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return array
	 */
	public function breadcrumb( $post = null ) {
		$url   = $post ? get_permalink( $post ) : $this->current_url();
		$items = array(
			array(
				'@type'    => 'ListItem',
				'position' => 1,
				'name'     => __( 'Home', 'schemadeck-structured-data' ),
				'item'     => home_url( '/' ),
			),
		);
		if ( $post && ! is_front_page() ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => get_the_title( $post ),
				'item'     => $url,
			);
		} elseif ( ! $post && home_url( '/' ) !== $url ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => $this->document_title(),
				'item'     => $url,
			);
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $this->entities->id( 'BreadcrumbList', $url, $post ),
			'itemListElement' => $items,
		);
	}

	/**
	 * Builds a mapped post node.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	public function mapped_node( $post ) {
		$product = $this->adapter_node(
			$post,
			'Product',
			'product',
			'BeAlpha\\SchemaDeck\\Integrations\\WooCommerce',
			'is_active',
			'get_product_data'
		);
		if ( null !== $product ) {
			return $product;
		}
		$event = $this->adapter_node(
			$post,
			'Event',
			'tribe_events',
			'BeAlpha\\SchemaDeck\\Integrations\\Events_Calendar',
			'is_active',
			'get_event_data'
		);
		if ( null !== $event ) {
			return $event;
		}
		$mapping = $this->post_types->mapping( $post->post_type, $post->ID );
		if ( ! $mapping || ! $this->compatibility->should_output( $mapping['type'], $post ) ) {
			return array();
		}
		$schema = $this->registry->get( $mapping['type'] );
		$fields = $this->post_types->fields( $post->post_type, $post->ID );
		$fields = array_merge( $this->default_fields( $mapping['type'] ), $fields );
		$node   = $schema->build( $post, $fields, $this->fields, $this->entities );
		$node   = Field_Mapper::remove_empty( $this->relationships( $node, $post ) );
		foreach ( $schema->required() as $property ) {
			if ( ! isset( $node[ $property ] ) || Field_Mapper::is_empty( $node[ $property ] ) ) {
				do_action( 'schemadeck_skipped_invalid_node', $mapping['type'], $property, $post );
				return array();
			}
		}
		return $node;
	}

	/**
	 * Builds an integration node only when that plugin owns the request and compatibility allows it.
	 *
	 * Returns null when the adapter does not apply, so generic mapping can continue.
	 * Returns an array (possibly empty) when the adapter applies, including when compatibility suppresses it.
	 *
	 * @param \WP_Post $post          Post.
	 * @param string   $type          Schema.org type.
	 * @param string   $post_type     Post type the adapter handles.
	 * @param string   $adapter_class Adapter class.
	 * @param string   $active_method Active check.
	 * @param string   $data_method   Data builder.
	 * @return array|null
	 */
	private function adapter_node( $post, $type, $post_type, $adapter_class, $active_method, $data_method ) {
		if ( $post_type !== $post->post_type || ! in_array( $type, Settings::get( 'enabled_types', array() ), true ) ) {
			return null;
		}
		if ( ! class_exists( $adapter_class ) || ! is_callable( array( $adapter_class, $active_method ) ) || ! is_callable( array( $adapter_class, $data_method ) ) || ! $adapter_class::$active_method() ) {
			return null;
		}
		if ( ! $this->compatibility->should_output( $type, $post ) ) {
			return array();
		}
		$node = $adapter_class::$data_method( $post->ID );
		if ( ! is_array( $node ) || array() === $node ) {
			return array();
		}
		return Field_Mapper::remove_empty( $node );
	}

	/** @return bool */
	private function enabled( $type, $post ) {
		return in_array( $type, Settings::get( 'enabled_types', array() ), true ) && $this->compatibility->should_output( $type, $post );
	}

	/** @return array */
	private function address( array $b ) {
		$address = array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $b['street_address'],
			'addressLocality' => $b['city'],
			'addressRegion'   => $b['region'],
			'postalCode'      => $b['postal_code'],
			'addressCountry'  => $b['country'],
		);
		$address = Field_Mapper::remove_empty( $address );
		return count( $address ) > 1 ? $address : array();
	}

	/** @return array */
	private function image_object( $url, $fragment ) {
		return array(
			'@type'      => 'ImageObject',
			'@id'        => trailingslashit( home_url( '/' ) ) . '#/schema/' . sanitize_title( $fragment ) . '/',
			'url'        => esc_url_raw( $url ),
			'contentUrl' => esc_url_raw( $url ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
	}

	/** @return array */
	private function default_fields( $type ) {
		$fields = array(
			'description' => array(
				'source'     => 'excerpt',
				'value_type' => 'text',
			),
			'image'       => array(
				'source'     => 'featured_image',
				'value_type' => 'image',
			),
		);
		if ( in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) {
			$fields += array(
				'headline'      => array( 'source' => 'title' ),
				'datePublished' => array(
					'source'     => 'published',
					'value_type' => 'datetime',
				),
				'dateModified'  => array(
					'source'     => 'modified',
					'value_type' => 'datetime',
				),
			);
		} elseif ( 'JobPosting' === $type ) {
			$fields += array(
				'title'      => array( 'source' => 'title' ),
				'datePosted' => array(
					'source'     => 'published',
					'value_type' => 'date',
				),
			);
		}
		return $fields;
	}

	/** @return array */
	private function relationships( array $node, $post ) {
		$type = $node['@type'];
		if ( in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) {
			$author_url               = get_author_posts_url( $post->post_author );
			$node['author']           = array(
				'@type' => 'Person',
				'@id'   => $this->entities->id( 'Person', $author_url, $post ),
				'name'  => get_the_author_meta( 'display_name', $post->post_author ),
				'url'   => $author_url,
			);
			$node['publisher']        = $this->entities->reference( $this->entities->organization_id() );
			$node['mainEntityOfPage'] = $this->entities->reference( $this->entities->id( 'WebPage', get_permalink( $post ), $post ) );
		} elseif ( 'Service' === $type ) {
			$node['provider'] = $this->entities->reference( $this->entities->organization_id() );
		} elseif ( 'Event' === $type ) {
			$node['organizer'] = $this->entities->reference( $this->entities->organization_id() );
			if ( empty( $node['location'] ) ) {
				$business_type    = Settings::get( 'business.type', 'LocalBusiness' );
				$node['location'] = $this->entities->reference( $this->entities->id( $business_type, home_url( '/' ) ) );
			}
		} elseif ( 'JobPosting' === $type ) {
			$node['hiringOrganization'] = $this->entities->reference( $this->entities->organization_id() );
		} elseif ( 'Course' === $type ) {
			$node['provider'] = $this->entities->reference( $this->entities->organization_id() );
		} elseif ( 'Offer' === $type ) {
			$node['itemOffered'] = array(
				'@type'    => 'Service',
				'@id'      => $this->entities->id( 'Service', get_permalink( $post ), $post ),
				'name'     => get_the_title( $post ),
				'provider' => $this->entities->reference( $this->entities->organization_id() ),
			);
		} elseif ( in_array( $type, array( 'HotelRoom', 'Accommodation' ), true ) ) {
			$business_type            = Settings::get( 'business.type', 'Hotel' );
			$node['containedInPlace'] = $this->entities->reference( $this->entities->id( $business_type, home_url( '/' ) ) );
		}
		return $node;
	}

	/** @return array */
	private function custom_nodes( $json ) {
		if ( ! is_string( $json ) || '' === trim( $json ) ) {
			return array();
		}
		$data = json_decode( $json, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return array();
		}
		$nodes = isset( $data['@graph'] ) && is_array( $data['@graph'] ) ? $data['@graph'] : array( $data );
		$clean = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$node = Settings::sanitize_schema_data( $node );
			if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
				$clean[] = $node;
			}
		}
		return $clean;
	}

	/**
	 * Returns the canonical URL for the current non-singular request.
	 *
	 * @return string
	 */
	private function current_url() {
		if ( is_404() ) {
			return '';
		}
		if ( is_search() ) {
			return get_search_link();
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$link = get_term_link( get_queried_object() );
			return is_wp_error( $link ) ? '' : $link;
		}
		if ( is_author() ) {
			return get_author_posts_url( get_queried_object_id() );
		}
		if ( is_day() ) {
			return get_day_link( get_query_var( 'year' ), get_query_var( 'monthnum' ), get_query_var( 'day' ) );
		}
		if ( is_month() ) {
			return get_month_link( get_query_var( 'year' ), get_query_var( 'monthnum' ) );
		}
		if ( is_year() ) {
			return get_year_link( get_query_var( 'year' ) );
		}
		if ( is_post_type_archive() ) {
			$link = get_post_type_archive_link( get_query_var( 'post_type' ) );
			return $link ? $link : home_url( '/' );
		}
		if ( is_home() ) {
			$page_for_posts = (int) get_option( 'page_for_posts' );
			return $page_for_posts ? get_permalink( $page_for_posts ) : home_url( '/' );
		}
		return home_url( '/' );
	}

	/**
	 * Returns a plain-text document title for schema values.
	 *
	 * @return string
	 */
	private function document_title() {
		return html_entity_decode( wp_strip_all_tags( wp_get_document_title() ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );
	}

	/**
	 * Builds optional additional business locations.
	 *
	 * @return array
	 */
	private function location_nodes() {
		$business  = Settings::get( 'business', array() );
		$locations = $business['locations'] ?? array();
		$nodes     = array();
		foreach ( (array) $locations as $index => $location ) {
			if ( ! is_array( $location ) || empty( $location['name'] ) ) {
				continue;
			}
			$type = Settings::sanitize_type( $location['@type'] ?? $business['type'] ?? 'LocalBusiness' );
			if ( ! $this->registry->has( $type ) ) {
				$type = 'LocalBusiness';
			}
			$url     = ! empty( $location['url'] ) ? esc_url_raw( $location['url'] ) : home_url( '/' );
			$node    = array_merge(
				$location,
				array(
					'@type'              => $type,
					'@id'                => strtok( $url, '#' ) . '#location-' . ( $index + 1 ),
					'url'                => $url,
					'parentOrganization' => $this->entities->reference( $this->entities->organization_id() ),
				)
			);
			$nodes[] = Field_Mapper::remove_empty( $node );
		}
		return $nodes;
	}
}
