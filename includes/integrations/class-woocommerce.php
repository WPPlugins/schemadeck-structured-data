<?php
/**
 * WooCommerce integration.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Builds Product and Offer schema from WooCommerce products.
 */
final class WooCommerce {
	/**
	 * Whether WooCommerce is available.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Returns integration status.
	 *
	 * @return array
	 */
	public static function get_status() {
		return array(
			'active'  => self::is_active(),
			'version' => defined( 'WC_VERSION' ) ? sanitize_text_field( (string) WC_VERSION ) : '',
			'mode'    => self::get_compatibility_mode(),
		);
	}

	/**
	 * Gets the configured WooCommerce compatibility mode.
	 *
	 * @return string
	 */
	public static function get_compatibility_mode() {
		$mode = 'auto';
		if ( class_exists( '\BeAlpha\SchemaDeck\Settings' ) ) {
			$mode = \BeAlpha\SchemaDeck\Settings::get( 'compatibility.woocommerce', 'auto' );
		}
		$mode = sanitize_key( (string) $mode );
		return in_array( $mode, array( 'auto', 'schemadeck', 'external', 'both' ), true ) ? $mode : 'auto';
	}

	/**
	 * Gets the external owner of Product schema, if any.
	 *
	 * The `schemadeck_external_schema_owner` filter is shared by integrations.
	 * `schemadeck_woocommerce_external_schema_owner` can override the final
	 * owner for a specific product. A non-empty owner suppresses this adapter.
	 *
	 * @param int $product_id Product ID.
	 * @return string|false
	 */
	public static function get_external_schema_owner( $product_id = 0 ) {
		$product_id = absint( $product_id );
		$owner      = apply_filters( 'schemadeck_external_schema_owner', false, 'Product', $product_id );

		if ( ! $owner && class_exists( __NAMESPACE__ . '\Yoast' ) && Yoast::owns_type( 'Product', $product_id ) ) {
			$owner = 'yoast';
		}
		if ( ! $owner && class_exists( __NAMESPACE__ . '\Rank_Math' ) && Rank_Math::owns_type( 'Product', $product_id ) ) {
			$owner = 'rank-math';
		}

		$owner = apply_filters( 'schemadeck_woocommerce_external_schema_owner', $owner, $product_id );
		return $owner ? sanitize_key( (string) $owner ) : false;
	}

	/**
	 * Whether SchemaDeck should provide Product schema.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function should_output( $product_id = 0 ) {
		$product_id = absint( $product_id );
		$mode       = self::get_compatibility_mode();
		if ( ! self::is_active() || in_array( $mode, array( 'auto', 'external' ), true ) ) {
			$should = false;
		} elseif ( 'schemadeck' === $mode ) {
			$should = true;
		} else {
			$should = ! self::get_external_schema_owner( $product_id );
		}

		return (bool) apply_filters( 'schemadeck_woocommerce_should_output', $should, $product_id );
	}

	/**
	 * Builds a sanitized Product graph node.
	 *
	 * Returns an empty array when WooCommerce is unavailable, the product is
	 * invalid, or another integration owns Product schema.
	 *
	 * @param int|\WC_Product $product Product ID or product object.
	 * @return array
	 */
	public static function get_product_data( $product = 0 ) {
		if ( ! self::is_active() ) {
			return array();
		}

		if ( ! $product instanceof \WC_Product ) {
			$product_id = absint( $product );
			$product    = wc_get_product( $product_id ? $product_id : get_the_ID() );
		}
		if ( ! $product instanceof \WC_Product || ! self::should_output( $product->get_id() ) ) {
			return array();
		}

		$url  = get_permalink( $product->get_id() );
		$data = array(
			'@type'       => 'Product',
			'@id'         => esc_url_raw( $url . '#product' ),
			'name'        => sanitize_text_field( $product->get_name() ),
			'url'         => esc_url_raw( $url ),
			'description' => sanitize_text_field(
				wp_strip_all_tags( $product->get_short_description() ? $product->get_short_description() : $product->get_description() )
			),
			'sku'         => sanitize_text_field( $product->get_sku() ),
		);

		$images = self::get_images( $product );
		if ( $images ) {
			$data['image'] = $images;
		}

		$identifiers = self::get_identifiers( $product );
		$data        = array_merge( $data, $identifiers );

		$brand = self::get_brand( $product );
		if ( $brand ) {
			$data['brand'] = array(
				'@type' => 'Brand',
				'name'  => $brand,
			);
		}

		$categories = wc_get_product_category_list( $product->get_id(), ', ', '', '' );
		if ( $categories ) {
			$data['category'] = sanitize_text_field( wp_strip_all_tags( $categories ) );
		}

		$offers = $product->is_type( 'variable' )
			? self::get_variable_offers( $product )
			: self::get_offer( $product );
		if ( $offers ) {
			$data['offers'] = $offers;
		}

		$review_count = (int) $product->get_review_count();
		$rating       = (float) $product->get_average_rating();
		if ( $review_count > 0 && $rating > 0 ) {
			$data['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (string) $rating,
				'reviewCount' => $review_count,
				'bestRating'  => '5',
				'worstRating' => '1',
			);
		}

		$data = self::remove_empty( $data );

		/**
		 * Filters generated WooCommerce Product schema.
		 *
		 * @param array       $data    Product schema.
		 * @param \WC_Product $product Product object.
		 */
		return (array) apply_filters( 'schemadeck_woocommerce_product_data', $data, $product );
	}

	/**
	 * Alias for consumers that use a generic integration data method.
	 *
	 * @param int|\WC_Product $product Product ID or product object.
	 * @return array
	 */
	public static function get_data( $product = 0 ) {
		return self::get_product_data( $product );
	}

	/**
	 * Builds a single Offer node.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array
	 */
	private static function get_offer( $product ) {
		$price = self::get_display_price( $product );
		if ( '' === $price ) {
			return array();
		}

		$url   = $product->is_type( 'external' ) && method_exists( $product, 'get_product_url' )
			? $product->get_product_url()
			: $product->get_permalink();
		$offer = array(
			'@type'         => 'Offer',
			'url'           => esc_url_raw( $url ),
			'priceCurrency' => sanitize_text_field( get_woocommerce_currency() ),
			'price'         => $price,
			'availability'  => self::get_availability( $product ),
			'itemCondition' => 'https://schema.org/NewCondition',
			'seller'        => array(
				'@type' => 'Organization',
				'name'  => sanitize_text_field( get_bloginfo( 'name' ) ),
				'url'   => esc_url_raw( home_url( '/' ) ),
			),
		);

		$sale_end = $product->get_date_on_sale_to();
		if ( $sale_end ) {
			$offer['priceValidUntil'] = sanitize_text_field( $sale_end->date( 'Y-m-d' ) );
		}

		if ( $product instanceof \WC_Product_Variation ) {
			$offer['sku'] = sanitize_text_field( $product->get_sku() );
			$name         = wc_get_formatted_variation( $product, true, false, false );
			if ( $name ) {
				$offer['name'] = sanitize_text_field( wp_strip_all_tags( $name ) );
			}
		}

		return self::remove_empty( $offer );
	}

	/**
	 * Builds AggregateOffer and child variation offers.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return array
	 */
	private static function get_variable_offers( $product ) {
		$offers = array();
		$prices = array();

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( ! $variation instanceof \WC_Product_Variation || ! $variation->variation_is_visible() ) {
				continue;
			}

			$offer = self::get_offer( $variation );
			if ( ! $offer ) {
				continue;
			}
			$offers[] = $offer;
			$prices[] = (float) $offer['price'];
		}

		if ( ! $offers ) {
			return array();
		}

		return array(
			'@type'         => 'AggregateOffer',
			'url'           => esc_url_raw( get_permalink( $product->get_id() ) ),
			'priceCurrency' => sanitize_text_field( get_woocommerce_currency() ),
			'lowPrice'      => self::format_price( min( $prices ) ),
			'highPrice'     => self::format_price( max( $prices ) ),
			'offerCount'    => count( $offers ),
			'offers'        => $offers,
		);
	}

	/**
	 * Gets product image URLs.
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	private static function get_images( $product ) {
		$ids  = array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		$urls = array();
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $image_id ) {
			$url = wp_get_attachment_image_url( $image_id, 'full' );
			if ( $url ) {
				$urls[] = esc_url_raw( $url );
			}
		}
		return $urls;
	}

	/**
	 * Gets standard product identifiers.
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	private static function get_identifiers( $product ) {
		$data = array();
		$mpn  = $product->get_meta( '_mpn', true );
		if ( $mpn ) {
			$data['mpn'] = sanitize_text_field( $mpn );
		}

		$gtin = method_exists( $product, 'get_global_unique_id' )
			? $product->get_global_unique_id()
			: $product->get_meta( '_global_unique_id', true );
		$gtin = preg_replace( '/[^0-9]/', '', (string) $gtin );
		if ( in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
			$data[ 'gtin' . strlen( $gtin ) ] = $gtin;
		}
		return $data;
	}

	/**
	 * Gets the first configured product brand.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private static function get_brand( $product ) {
		foreach ( array( 'product_brand', 'pwb-brand' ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $product->get_id(), $taxonomy );
			if ( is_array( $terms ) && isset( $terms[0]->name ) ) {
				return sanitize_text_field( $terms[0]->name );
			}
		}
		return '';
	}

	/**
	 * Gets storefront display price.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private static function get_display_price( $product ) {
		$raw = $product->get_price();
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return '';
		}
		$price = function_exists( 'wc_get_price_to_display' ) ? wc_get_price_to_display( $product ) : (float) $raw;
		return self::format_price( $price );
	}

	/**
	 * Formats a schema price.
	 *
	 * @param float $price Price.
	 * @return string
	 */
	private static function format_price( $price ) {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		return number_format( (float) $price, absint( $decimals ), '.', '' );
	}

	/**
	 * Maps WooCommerce stock status to Schema.org.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private static function get_availability( $product ) {
		$map    = array(
			'instock'     => 'https://schema.org/InStock',
			'outofstock'  => 'https://schema.org/OutOfStock',
			'onbackorder' => 'https://schema.org/BackOrder',
		);
		$status = $product->get_stock_status();
		return isset( $map[ $status ] ) ? $map[ $status ] : 'https://schema.org/OutOfStock';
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
