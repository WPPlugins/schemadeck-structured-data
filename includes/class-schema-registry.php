<?php
/**
 * Schema type registry.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

use BeAlpha\SchemaDeck\Schemas\Abstract_Schema;
use BeAlpha\SchemaDeck\Schemas\Configurable_Schema;

defined( 'ABSPATH' ) || exit;

final class Schema_Registry {
	/** @var array<string,Abstract_Schema> */
	private $types = array();

	/**
	 * Registers built-in and third-party types.
	 */
	public function __construct() {
		foreach ( $this->builtins() as $definition ) {
			$this->register( new Configurable_Schema( $definition ) );
		}
		do_action( 'schemadeck_register_schema_types', $this );
		$this->types = apply_filters( 'schemadeck_registered_schema_types', $this->types, $this );
	}

	/**
	 * Registers a schema definition.
	 *
	 * @param Abstract_Schema $schema Schema instance.
	 * @return bool
	 */
	public function register( Abstract_Schema $schema ) {
		$type = Settings::sanitize_type( $schema->type() );
		if ( ! $type ) {
			return false;
		}
		$this->types[ $type ] = $schema;
		return true;
	}

	/**
	 * Registers an array definition for simpler integrations.
	 *
	 * @param array $definition Definition with type and label.
	 * @return bool
	 */
	public function register_definition( array $definition ) {
		if ( empty( $definition['type'] ) || empty( $definition['label'] ) ) {
			return false;
		}
		return $this->register( new Configurable_Schema( $definition ) );
	}

	/**
	 * Gets a schema type.
	 *
	 * @param string $type Type.
	 * @return Abstract_Schema|null
	 */
	public function get( $type ) {
		return $this->types[ $type ] ?? null;
	}

	/**
	 * Returns all registered schemas.
	 *
	 * @return array
	 */
	public function all() {
		return $this->types;
	}

	/**
	 * Returns type => label choices.
	 *
	 * @return array
	 */
	public function choices() {
		$choices = array();
		foreach ( $this->types as $type => $schema ) {
			$choices[ $type ] = $schema->label();
		}
		asort( $choices );
		return $choices;
	}

	/**
	 * Whether a type is registered.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public function has( $type ) {
		return isset( $this->types[ $type ] );
	}

	/**
	 * Built-in type metadata. Generation remains in each schema object.
	 *
	 * @return array
	 */
	private function builtins() {
		$defs = array(
			array(
				'type'        => 'Organization',
				'label'       => __( 'Organization', 'schemadeck-structured-data' ),
				'description' => __( 'A company, institution, or other organization.', 'schemadeck-structured-data' ),
				'properties'  => array(
					'legalName'    => 'string',
					'logo'         => 'image',
					'sameAs'       => 'array',
					'contactPoint' => 'array',
					'foundingDate' => 'date',
					'taxID'        => 'string',
				),
			),
			array(
				'type'       => 'EducationalOrganization',
				'label'      => __( 'Educational Organization', 'schemadeck-structured-data' ),
				'properties' => array(
					'address'   => 'object',
					'telephone' => 'string',
					'email'     => 'string',
				),
			),
			array(
				'type'       => 'LocalBusiness',
				'label'      => __( 'Local Business', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'Hotel',
				'label'      => __( 'Hotel', 'schemadeck-structured-data' ),
				'properties' => $this->lodging_properties(),
			),
			array(
				'type'       => 'Resort',
				'label'      => __( 'Resort', 'schemadeck-structured-data' ),
				'properties' => $this->lodging_properties(),
			),
			array(
				'type'       => 'LodgingBusiness',
				'label'      => __( 'Lodging Business', 'schemadeck-structured-data' ),
				'properties' => $this->lodging_properties(),
			),
			array(
				'type'       => 'BedAndBreakfast',
				'label'      => __( 'Bed and Breakfast', 'schemadeck-structured-data' ),
				'properties' => $this->lodging_properties(),
			),
			array(
				'type'       => 'HotelRoom',
				'label'      => __( 'Hotel Room', 'schemadeck-structured-data' ),
				'properties' => array(
					'bed'              => 'object',
					'occupancy'        => 'object',
					'floorSize'        => 'object',
					'amenityFeature'   => 'array',
					'containedInPlace' => 'object',
					'offers'           => 'object',
				),
			),
			array(
				'type'       => 'Accommodation',
				'label'      => __( 'Accommodation', 'schemadeck-structured-data' ),
				'properties' => array(
					'occupancy'      => 'object',
					'floorSize'      => 'object',
					'amenityFeature' => 'array',
					'offers'         => 'object',
				),
			),
			array(
				'type'       => 'Restaurant',
				'label'      => __( 'Restaurant', 'schemadeck-structured-data' ),
				'properties' => $this->food_properties(),
			),
			array(
				'type'       => 'FoodEstablishment',
				'label'      => __( 'Food Establishment', 'schemadeck-structured-data' ),
				'properties' => $this->food_properties(),
			),
			array(
				'type'       => 'CafeOrCoffeeShop',
				'label'      => __( 'Café or Coffee Shop', 'schemadeck-structured-data' ),
				'properties' => $this->food_properties(),
			),
			array(
				'type'       => 'BarOrPub',
				'label'      => __( 'Bar or Pub', 'schemadeck-structured-data' ),
				'properties' => $this->food_properties(),
			),
			array(
				'type'       => 'Store',
				'label'      => __( 'Store', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'ProfessionalService',
				'label'      => __( 'Professional Service', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'MedicalBusiness',
				'label'      => __( 'Medical Business', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'Dentist',
				'label'      => __( 'Dentist', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'LegalService',
				'label'      => __( 'Legal Service', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'RealEstateAgent',
				'label'      => __( 'Real Estate Agent', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'AutomotiveBusiness',
				'label'      => __( 'Automotive Business', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'SportsActivityLocation',
				'label'      => __( 'Sports Activity Location', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'HealthAndBeautyBusiness',
				'label'      => __( 'Health and Beauty Business', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'DaySpa',
				'label'      => __( 'Day Spa', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'GolfCourse',
				'label'      => __( 'Golf Course', 'schemadeck-structured-data' ),
				'properties' => $this->business_properties(),
			),
			array(
				'type'       => 'EventVenue',
				'label'      => __( 'Event Venue', 'schemadeck-structured-data' ),
				'properties' => array(
					'address'                 => 'object',
					'containedInPlace'        => 'object',
					'maximumAttendeeCapacity' => 'number',
				),
			),
			array(
				'type'       => 'TouristAttraction',
				'label'      => __( 'Tourist Attraction', 'schemadeck-structured-data' ),
				'properties' => array(
					'address'             => 'object',
					'touristType'         => 'array',
					'isAccessibleForFree' => 'boolean',
				),
			),
			array(
				'type'        => 'Product',
				'label'       => __( 'Product', 'schemadeck-structured-data' ),
				'properties'  => $this->product_properties(),
				'recommended' => array( 'image', 'description', 'sku', 'brand', 'offers' ),
			),
			array(
				'type'       => 'ProductGroup',
				'label'      => __( 'Product Group', 'schemadeck-structured-data' ),
				'properties' => array_merge(
					$this->product_properties(),
					array(
						'hasVariant'     => 'array',
						'variesBy'       => 'array',
						'productGroupID' => 'string',
					)
				),
			),
			array(
				'type'       => 'Offer',
				'label'      => __( 'Offer', 'schemadeck-structured-data' ),
				'properties' => array(
					'price'         => 'number',
					'priceCurrency' => 'string',
					'availability'  => 'url',
					'itemCondition' => 'url',
					'validFrom'     => 'dateTime',
					'itemOffered'   => 'object',
				),
			),
			array(
				'type'       => 'AggregateOffer',
				'label'      => __( 'Aggregate Offer', 'schemadeck-structured-data' ),
				'properties' => array(
					'lowPrice'      => 'number',
					'highPrice'     => 'number',
					'priceCurrency' => 'string',
					'offerCount'    => 'number',
					'offers'        => 'array',
				),
			),
			array(
				'type'       => 'AggregateRating',
				'label'      => __( 'Aggregate Rating', 'schemadeck-structured-data' ),
				'properties' => array(
					'ratingValue' => 'number',
					'ratingCount' => 'number',
					'reviewCount' => 'number',
					'bestRating'  => 'number',
					'worstRating' => 'number',
				),
			),
			array(
				'type'       => 'Review',
				'label'      => __( 'Review', 'schemadeck-structured-data' ),
				'properties' => array(
					'author'        => 'object',
					'reviewBody'    => 'text',
					'reviewRating'  => 'object',
					'itemReviewed'  => 'object',
					'datePublished' => 'date',
				),
			),
			array(
				'type'       => 'Service',
				'label'      => __( 'Service', 'schemadeck-structured-data' ),
				'properties' => array(
					'serviceType'    => 'string',
					'provider'       => 'object',
					'areaServed'     => 'object',
					'offers'         => 'object',
					'termsOfService' => 'url',
				),
			),
			array(
				'type'       => 'Event',
				'label'      => __( 'Event', 'schemadeck-structured-data' ),
				'properties' => $this->event_properties(),
				'required'   => array( 'name', 'startDate', 'location' ),
			),
			array(
				'type'        => 'Article',
				'label'       => __( 'Article', 'schemadeck-structured-data' ),
				'properties'  => $this->article_properties(),
				'recommended' => array( 'headline', 'author', 'publisher', 'datePublished', 'dateModified', 'image' ),
			),
			array(
				'type'       => 'BlogPosting',
				'label'      => __( 'Blog Posting', 'schemadeck-structured-data' ),
				'properties' => $this->article_properties(),
			),
			array(
				'type'       => 'NewsArticle',
				'label'      => __( 'News Article', 'schemadeck-structured-data' ),
				'properties' => $this->article_properties(),
			),
			array(
				'type'       => 'WebSite',
				'label'      => __( 'WebSite', 'schemadeck-structured-data' ),
				'properties' => array(
					'publisher'       => 'object',
					'inLanguage'      => 'string',
					'potentialAction' => 'object',
				),
			),
			array(
				'type'       => 'WebPage',
				'label'      => __( 'WebPage', 'schemadeck-structured-data' ),
				'properties' => array(
					'isPartOf'      => 'object',
					'about'         => 'object',
					'primaryEntity' => 'object',
					'breadcrumb'    => 'object',
					'datePublished' => 'dateTime',
					'dateModified'  => 'dateTime',
					'inLanguage'    => 'string',
				),
			),
			array(
				'type'       => 'BreadcrumbList',
				'label'      => __( 'Breadcrumb List', 'schemadeck-structured-data' ),
				'properties' => array( 'itemListElement' => 'array' ),
				'required'   => array( 'itemListElement' ),
			),
			array(
				'type'       => 'Person',
				'label'      => __( 'Person', 'schemadeck-structured-data' ),
				'properties' => array(
					'givenName'  => 'string',
					'familyName' => 'string',
					'jobTitle'   => 'string',
					'worksFor'   => 'object',
					'sameAs'     => 'array',
				),
			),
			array(
				'type'       => 'Course',
				'label'      => __( 'Course', 'schemadeck-structured-data' ),
				'properties' => array(
					'provider'          => 'object',
					'courseCode'        => 'string',
					'hasCourseInstance' => 'array',
					'offers'            => 'object',
				),
			),
			array(
				'type'       => 'JobPosting',
				'label'      => __( 'Job Posting', 'schemadeck-structured-data' ),
				'properties' => array(
					'datePosted'                    => 'date',
					'validThrough'                  => 'dateTime',
					'employmentType'                => 'array',
					'hiringOrganization'            => 'object',
					'jobLocation'                   => 'object',
					'baseSalary'                    => 'object',
					'applicantLocationRequirements' => 'object',
				),
				'required'   => array( 'title', 'description', 'datePosted', 'hiringOrganization' ),
			),
		);
		return apply_filters( 'schemadeck_builtin_schema_definitions', $defs );
	}

	/** @return array */
	private function business_properties() {
		return array(
			'address'            => 'object',
			'geo'                => 'object',
			'telephone'          => 'string',
			'email'              => 'string',
			'openingHours'       => 'array',
			'priceRange'         => 'string',
			'sameAs'             => 'array',
			'parentOrganization' => 'object',
		);
	}

	/** @return array */
	private function lodging_properties() {
		return array_merge(
			$this->business_properties(),
			array(
				'checkinTime'    => 'string',
				'checkoutTime'   => 'string',
				'starRating'     => 'object',
				'numberOfRooms'  => 'number',
				'amenityFeature' => 'array',
				'containsPlace'  => 'array',
			)
		);
	}

	/** @return array */
	private function food_properties() {
		return array_merge(
			$this->business_properties(),
			array(
				'servesCuisine'       => 'array',
				'hasMenu'             => 'url',
				'acceptsReservations' => 'boolean',
			)
		);
	}

	/** @return array */
	private function product_properties() {
		return array(
			'sku'             => 'string',
			'gtin'            => 'string',
			'mpn'             => 'string',
			'brand'           => 'object',
			'offers'          => 'object',
			'aggregateRating' => 'object',
			'review'          => 'array',
			'category'        => 'string',
		);
	}

	/** @return array */
	private function event_properties() {
		return array(
			'startDate'           => 'dateTime',
			'endDate'             => 'dateTime',
			'eventStatus'         => 'url',
			'eventAttendanceMode' => 'url',
			'location'            => 'object',
			'organizer'           => 'object',
			'performer'           => 'array',
			'offers'              => 'object',
		);
	}

	/** @return array */
	private function article_properties() {
		return array(
			'headline'         => 'string',
			'author'           => 'object',
			'publisher'        => 'object',
			'datePublished'    => 'dateTime',
			'dateModified'     => 'dateTime',
			'mainEntityOfPage' => 'object',
			'articleSection'   => 'string',
		);
	}
}
