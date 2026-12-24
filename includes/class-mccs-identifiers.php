<?php
/**
 * Product identifiers (GTIN, MPN, brand) read from WooCommerce core and common feed/barcode plugins.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Identifier lookup and GTIN validation.
 */
class MCCS_Identifiers {

	/**
	 * Meta keys used by popular GTIN/feed plugins, checked after WooCommerce's own field.
	 *
	 * @return array<string, string[]>
	 */
	public static function meta_keys() {
		return apply_filters(
			'mccs_identifier_meta_keys',
			array(
				'gtin'  => array( '_wpm_gtin_code', '_alg_ean', '_ts_gtin', 'hwp_product_gtin', '_woosea_gtin', '_wpfm_product_gtin', '_gtin', '_ean', '_upc', '_barcode', 'gtin', 'ean', 'upc' ),
				'mpn'   => array( '_wpm_mpn', '_ts_mpn', 'hwp_product_mpn', '_woosea_mpn', '_wpfm_product_mpn', '_mpn', 'mpn' ),
				'brand' => array( 'hwp_product_brand', '_woosea_brand', '_wpfm_product_brand', '_brand', 'brand' ),
			)
		);
	}

	/**
	 * Brand taxonomies: WooCommerce Brands (core since 9.6), Perfect Brands, YITH Brands, and a "brand" attribute.
	 *
	 * @return string[]
	 */
	public static function brand_taxonomies() {
		return apply_filters( 'mccs_brand_taxonomies', array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'pa_brand' ) );
	}

	/**
	 * First non-empty meta value of a kind on the product, falling back to the parent for variations.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $kind    gtin|mpn|brand.
	 * @param bool       $inherit Fall back to the parent product.
	 * @return string
	 */
	private static function meta( $product, $kind, $inherit = true ) {
		$keys = self::meta_keys();
		foreach ( isset( $keys[ $kind ] ) ? $keys[ $kind ] : array() as $key ) {
			$value = $product->get_meta( $key, true );
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return trim( (string) $value );
			}
		}
		if ( $inherit && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				return self::meta( $parent, $kind, false );
			}
		}
		return '';
	}

	/**
	 * GTIN (UPC/EAN/JAN/ISBN). Variations do not inherit: Google wants one per variant.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function gtin( $product ) {
		if ( method_exists( $product, 'get_global_unique_id' ) ) {
			$core = trim( (string) $product->get_global_unique_id() );
			if ( '' !== $core ) {
				return $core;
			}
		}
		return self::meta( $product, 'gtin', false );
	}

	/**
	 * MPN.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function mpn( $product ) {
		return self::meta( $product, 'mpn', false );
	}

	/**
	 * Brand from a brand taxonomy, an attribute, or meta.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function brand( $product ) {
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		foreach ( self::brand_taxonomies() as $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}
			$terms = get_the_terms( $id, $tax );
			if ( is_array( $terms ) && $terms ) {
				return $terms[0]->name;
			}
		}
		$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( $parent ) {
			$attr = $parent->get_attribute( 'brand' );
			if ( '' !== trim( (string) $attr ) ) {
				return trim( (string) $attr );
			}
		}
		return self::meta( $product, 'brand' );
	}

	/**
	 * Digits only, or '' if the value contains anything but digits, spaces and dashes.
	 *
	 * @param string $gtin Raw value.
	 * @return string
	 */
	public static function normalize( $gtin ) {
		$clean = str_replace( array( ' ', '-' ), '', (string) $gtin );
		return preg_match( '/^\d+$/', $clean ) ? $clean : '';
	}

	/**
	 * GS1 check digit for the digits before it.
	 *
	 * @param string $body Digits without the check digit.
	 * @return int
	 */
	public static function check_digit( $body ) {
		$sum    = 0;
		$weight = 3;
		for ( $i = strlen( $body ) - 1; $i >= 0; $i-- ) {
			$sum   += (int) $body[ $i ] * $weight;
			$weight = 3 === $weight ? 1 : 3;
		}
		return ( 10 - ( $sum % 10 ) ) % 10;
	}

	/**
	 * Problem with a GTIN, or '' when it is valid. Rules from https://support.google.com/merchants/answer/6324461.
	 *
	 * @param string $gtin Raw value.
	 * @return string format|length|check_digit|restricted|coupon|''
	 */
	public static function gtin_problem( $gtin ) {
		$digits = self::normalize( $gtin );
		if ( '' === $digits ) {
			return 'format';
		}
		if ( ! in_array( strlen( $digits ), array( 8, 12, 13, 14 ), true ) ) {
			return 'length';
		}
		if ( self::check_digit( substr( $digits, 0, -1 ) ) !== (int) substr( $digits, -1 ) ) {
			return 'check_digit';
		}
		if ( 8 === strlen( $digits ) ) {
			return '';
		}
		$gtin13 = substr( str_pad( $digits, 14, '0', STR_PAD_LEFT ), 1 );
		if ( 0 === strpos( $gtin13, '02' ) || 0 === strpos( $gtin13, '04' ) || 0 === strpos( $gtin13, '2' ) ) {
			return 'restricted';
		}
		if ( 0 === strpos( $gtin13, '05' ) || 0 === strpos( $gtin13, '98' ) || 0 === strpos( $gtin13, '99' ) ) {
			return 'coupon';
		}
		return '';
	}
}
