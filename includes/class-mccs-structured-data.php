<?php
/**
 * Product structured data: what WooCommerce generates, and what a live product page actually serves.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Structured data helpers.
 */
class MCCS_Structured_Data {

	/**
	 * Pages fetched during this request, by URL.
	 *
	 * @var array<string, string|WP_Error>
	 */
	private static $cache = array();

	/**
	 * Forget fetched pages (start of a scan, tests).
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * Whether HTML is WooCommerce's "Coming soon" placeholder rather than a store page.
	 *
	 * @param string $html Page HTML.
	 * @return bool
	 */
	public static function is_coming_soon_page( $html ) {
		return (bool) preg_match( '/class="[^"]*\bwp-block-woocommerce-coming-soon\b/i', (string) $html );
	}

	/**
	 * Price a shopper sees on the product page: the lowest variation price for variable products.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function display_price( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			return (string) $product->get_variation_price( 'min', true );
		}
		if ( '' === (string) $product->get_price() ) {
			return '';
		}
		return (string) wc_get_price_to_display( $product );
	}

	/**
	 * A price formatted the way the store prints it, as plain text.
	 *
	 * @param string $price Price.
	 * @return string
	 */
	public static function price_text( $price ) {
		$text = html_entity_decode( wp_strip_all_tags( wc_price( (float) $price ) ), ENT_QUOTES, 'UTF-8' );
		return trim( str_replace( "\u{00A0}", ' ', $text ) );
	}

	/**
	 * Whether the price appears in the page's visible markup, ignoring scripts, styles and templates.
	 *
	 * @param string $html  Page HTML.
	 * @param string $price Price.
	 * @return bool
	 */
	public static function price_in_markup( $html, $price ) {
		if ( ! preg_match( '/\d(?:[\d.,\s\x{00A0}\x{202F}\']*\d)?/u', self::price_text( $price ), $m ) ) {
			return true;
		}
		$number = preg_replace( '/[\s\x{00A0}\x{202F}]+/u', ' ', $m[0] );
		$markup = preg_replace( '#<(script|style|noscript|template)\b[^>]*>.*?</\1>|<!--.*?-->#is', ' ', (string) $html );
		$text   = html_entity_decode( wp_strip_all_tags( $markup ), ENT_QUOTES, 'UTF-8' );
		$text   = preg_replace( '/[\s\x{00A0}\x{202F}]+/u', ' ', $text );
		return (bool) preg_match( '/(?<![\d.,])' . preg_quote( $number, '/' ) . '(?![\d]|[.,]\d)/u', (string) $text );
	}

	/**
	 * Product markup WooCommerce would print for a product, or null.
	 *
	 * Built on a constructor-less instance so no output hooks are registered twice.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, mixed>|null
	 */
	public static function generated( $product ) {
		if ( ! class_exists( 'WC_Structured_Data' ) ) {
			return null;
		}
		$sd = ( new ReflectionClass( 'WC_Structured_Data' ) )->newInstanceWithoutConstructor();
		$sd->generate_product_data( $product );
		$data = $sd->get_data();
		if ( ! is_array( $data ) ) {
			return null;
		}
		foreach ( $data as $item ) {
			if ( isset( $item['@type'] ) && 'Product' === $item['@type'] ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Current price, currency and availability from a Product node, or from a ProductGroup's variants.
	 *
	 * @param array<string, mixed> $product Product or ProductGroup node.
	 * @return array{price: string|null, currency: string|null, availability: string|null, offers: int}
	 */
	public static function offer( array $product ) {
		$out    = array(
			'price'        => null,
			'currency'     => null,
			'availability' => null,
			'offers'       => 0,
		);
		$offers = isset( $product['offers'] ) ? self::as_list( $product['offers'] ) : array();
		if ( ! $offers && isset( $product['hasVariant'] ) ) {
			return self::variant_offer( self::as_list( $product['hasVariant'] ), $out );
		}
		if ( ! $offers ) {
			return $out;
		}
		$out['offers'] = count( $offers );
		$offer         = reset( $offers );
		if ( ! is_array( $offer ) ) {
			return $out;
		}
		if ( isset( $offer['priceCurrency'] ) ) {
			$out['currency'] = strtoupper( (string) $offer['priceCurrency'] );
		}
		if ( isset( $offer['price'] ) && '' !== (string) $offer['price'] ) {
			$out['price'] = (string) $offer['price'];
		} elseif ( isset( $offer['lowPrice'] ) ) {
			$out['price'] = (string) $offer['lowPrice'];
		} elseif ( isset( $offer['priceSpecification'] ) && is_array( $offer['priceSpecification'] ) ) {
			foreach ( self::as_list( $offer['priceSpecification'] ) as $spec ) {
				if ( ! is_array( $spec ) || ! isset( $spec['price'] ) ) {
					continue;
				}
				$type = isset( $spec['priceType'] ) ? (string) $spec['priceType'] : '';
				if ( false !== stripos( $type, 'ListPrice' ) || false !== stripos( $type, 'StrikethroughPrice' ) ) {
					continue;
				}
				$out['price'] = (string) $spec['price'];
				if ( null === $out['currency'] && isset( $spec['priceCurrency'] ) ) {
					$out['currency'] = strtoupper( (string) $spec['priceCurrency'] );
				}
				break;
			}
		}
		if ( isset( $offer['availability'] ) ) {
			$out['availability'] = preg_replace( '#^https?://schema\.org/#i', '', (string) $offer['availability'] );
		}
		return $out;
	}

	/**
	 * Lowest price and best availability across a ProductGroup's variant Products, where Google expects the offers
	 * (https://developers.google.com/search/docs/appearance/structured-data/product-variants).
	 *
	 * @param array<int, mixed>    $variants Variant nodes.
	 * @param array<string, mixed> $out      Empty result.
	 * @return array{price: string|null, currency: string|null, availability: string|null, offers: int}
	 */
	private static function variant_offer( array $variants, array $out ) {
		foreach ( $variants as $variant ) {
			if ( ! is_array( $variant ) || ! isset( $variant['offers'] ) ) {
				continue;
			}
			$o = self::offer( $variant );
			if ( ! $o['offers'] ) {
				continue;
			}
			$out['offers'] += $o['offers'];
			if ( null !== $o['price'] && ( null === $out['price'] || (float) $o['price'] < (float) $out['price'] ) ) {
				$out['price']    = $o['price'];
				$out['currency'] = $o['currency'];
			}
			if ( null === $out['availability'] || ( 0 === strcasecmp( (string) $o['availability'], 'InStock' ) ) ) {
				$out['availability'] = $o['availability'];
			}
		}
		return $out;
	}

	/**
	 * A JSON-LD value as a list: a single object (with or without @type) becomes a one-item list.
	 *
	 * @param mixed $value Value.
	 * @return array<int, mixed>
	 */
	private static function as_list( $value ) {
		if ( ! is_array( $value ) || ! $value ) {
			return array();
		}
		return array_keys( $value ) === range( 0, count( $value ) - 1 ) ? $value : array( $value );
	}

	/**
	 * The node describing this product: matched by URL, SKU or name, else the first node with an offer.
	 * Pages can carry several Product nodes (an SEO plugin's next to WooCommerce's, related-product widgets).
	 *
	 * @param array<int, array<string, mixed>> $nodes   Product nodes.
	 * @param WC_Product                       $product Product.
	 * @return array<string, mixed>|null
	 */
	public static function node_for( array $nodes, $product ) {
		if ( ! $nodes ) {
			return null;
		}
		$url  = untrailingslashit( (string) get_permalink( $product->get_id() ) );
		$sku  = (string) $product->get_sku();
		$name = strtolower( wp_strip_all_tags( $product->get_name() ) );
		foreach ( $nodes as $node ) {
			foreach ( array( 'url', '@id' ) as $key ) {
				if ( isset( $node[ $key ] ) && is_string( $node[ $key ] ) && $url && untrailingslashit( preg_replace( '/#.*$/', '', $node[ $key ] ) ) === $url ) {
					return $node;
				}
			}
			if ( '' !== $sku && isset( $node['sku'] ) && (string) $node['sku'] === $sku ) {
				return $node;
			}
			if ( isset( $node['name'] ) && is_string( $node['name'] ) && strtolower( html_entity_decode( $node['name'], ENT_QUOTES, 'UTF-8' ) ) === $name ) {
				return $node;
			}
		}
		foreach ( $nodes as $node ) {
			if ( self::offer( $node )['offers'] ) {
				return $node;
			}
		}
		return $nodes[0];
	}

	/**
	 * Prices that legitimately describe the product: as stored, and with and without tax, because themes and SEO
	 * plugins differ in which one they print and Google wants tax included outside the US and Canada
	 * (https://support.google.com/merchants/answer/6324371).
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function accepted_prices( $product ) {
		$price = (string) $product->get_price();
		if ( '' === $price ) {
			return array();
		}
		$out = array( $price );
		if ( function_exists( 'wc_get_price_including_tax' ) ) {
			$out[] = (string) wc_get_price_including_tax( $product );
			$out[] = (string) wc_get_price_excluding_tax( $product );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a page price matches any accepted price.
	 *
	 * @param string|null $page_price Price on the page.
	 * @param WC_Product  $product    Product.
	 * @return bool
	 */
	public static function price_matches( $page_price, $product ) {
		foreach ( self::accepted_prices( $product ) as $price ) {
			if ( self::same_price( $page_price, $price ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Schema.org availability expected for a product's stock status.
	 *
	 * @param WC_Product $product Product.
	 * @return string InStock|OutOfStock|BackOrder
	 */
	public static function expected_availability( $product ) {
		if ( ! $product->is_in_stock() ) {
			return 'OutOfStock';
		}
		return 'onbackorder' === $product->get_stock_status() ? 'BackOrder' : 'InStock';
	}

	/**
	 * Product nodes in a page's JSON-LD.
	 *
	 * @param string $html Page HTML.
	 * @return array<int, array<string, mixed>>
	 */
	public static function products_in_html( $html ) {
		$found = array();
		if ( ! preg_match_all( '#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', (string) $html, $m ) ) {
			return $found;
		}
		foreach ( $m[1] as $json ) {
			$data = json_decode( html_entity_decode( trim( $json ), ENT_NOQUOTES, 'UTF-8' ), true );
			if ( is_array( $data ) ) {
				self::collect( $data, $found );
			}
		}
		return $found;
	}

	/**
	 * Walk a JSON-LD tree for Product nodes.
	 *
	 * @param array<mixed>                     $node  Node.
	 * @param array<int, array<string, mixed>> $found Accumulator.
	 */
	private static function collect( array $node, array &$found ) {
		$type = isset( $node['@type'] ) ? (array) $node['@type'] : array();
		if ( in_array( 'Product', $type, true ) || in_array( 'ProductGroup', $type, true ) ) {
			$found[] = $node;
			return;
		}
		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				self::collect( $child, $found );
			}
		}
	}

	/**
	 * Fetch a page from this site.
	 *
	 * @param string $url URL.
	 * @return string|WP_Error HTML.
	 */
	public static function fetch( $url ) {
		$url = (string) $url;
		if ( ! array_key_exists( $url, self::$cache ) ) {
			self::$cache[ $url ] = self::fetch_uncached( $url );
		}
		return self::$cache[ $url ];
	}

	/**
	 * Fetch a page from this site without the per-request cache.
	 *
	 * @param string $url URL.
	 * @return string|WP_Error HTML.
	 */
	private static function fetch_uncached( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'sslverify'   => (bool) apply_filters( 'mccs_fetch_sslverify', true ),
				'user-agent'  => 'Mozilla/5.0 (compatible; ComplianceCheckerForGMC/' . MCCS_VERSION . '; +' . home_url( '/' ) . ')',
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code */
			return new WP_Error( 'mccs_http', sprintf( __( 'The page returned HTTP %d.', 'tanglement-merchant-compliance-checker' ), $code ) );
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Same price, compared at the store's decimal precision.
	 *
	 * @param string|null $a Price.
	 * @param string|null $b Price.
	 * @return bool
	 */
	public static function same_price( $a, $b ) {
		if ( null === $a || null === $b || '' === $a || '' === $b ) {
			return false;
		}
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		return round( (float) $a, $decimals ) === round( (float) $b, $decimals );
	}
}
