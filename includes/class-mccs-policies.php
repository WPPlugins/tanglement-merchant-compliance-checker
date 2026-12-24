<?php
/**
 * Google policy pages each rule cites. Titles are the page titles as fetched 2026-10-03.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Policy reference table.
 */
class MCCS_Policies {

	const PAGES = array(
		'misrepresentation'   => array( 'https://support.google.com/merchants/answer/6150127', 'Misrepresentation' ),
		'guidelines'          => array( 'https://support.google.com/merchants/answer/6363310', 'Follow Merchant Center guidelines to keep your account approved' ),
		'shopping_policies'   => array( 'https://support.google.com/merchants/answer/6149970', "Google's Shopping ads and listings policies" ),
		'checkout'            => array( 'https://support.google.com/merchants/answer/9158778', 'Checkout requirements and best practices' ),
		'returns'             => array( 'https://support.google.com/merchants/answer/10220642', 'Set up your return policies for Shopping ads and free listings' ),
		'shipping'            => array( 'https://support.google.com/merchants/answer/6069284', 'Set up shipping settings for an entire account' ),
		'product_data'        => array( 'https://support.google.com/merchants/answer/7052112', 'Product data specification' ),
		'gtin'                => array( 'https://support.google.com/merchants/answer/6324461', 'GTIN [gtin]' ),
		'brand'               => array( 'https://support.google.com/merchants/answer/6324351', 'Brand [brand]' ),
		'mpn'                 => array( 'https://support.google.com/merchants/answer/6324482', 'MPN [mpn]' ),
		'identifier_exists'   => array( 'https://support.google.com/merchants/answer/6324478', 'Identifier exists [identifier_exists]' ),
		'image'               => array( 'https://support.google.com/merchants/answer/6324350', 'Image link [image_link]' ),
		'price_mismatch'      => array( 'https://support.google.com/merchants/answer/6098334', 'How to fix: Mismatched product price' ),
		'price'               => array( 'https://support.google.com/merchants/answer/6324371', 'Price [price]' ),
		'sale_price'          => array( 'https://support.google.com/merchants/answer/6324471', 'Sale price [sale_price]' ),
		'availability'        => array( 'https://support.google.com/merchants/answer/6324448', 'Availability [availability]' ),
		'title'               => array( 'https://support.google.com/merchants/answer/6324415', 'Title [title] and structured title [structured_title]' ),
		'description'         => array( 'https://support.google.com/merchants/answer/6324468', 'Description [description] and structured description [structured_description]' ),
		'counterfeit'         => array( 'https://support.google.com/merchants/answer/6149993', 'Counterfeit products' ),
		'dangerous'           => array( 'https://support.google.com/merchants/answer/6150004', 'Dangerous products' ),
		'dishonest'           => array( 'https://support.google.com/merchants/answer/6150005', 'Products that enable dishonest behavior' ),
		'unsupported'         => array( 'https://support.google.com/merchants/answer/6150006', 'Unsupported Shopping content' ),
		'structured_data'     => array( 'https://developers.google.com/search/docs/appearance/structured-data/merchant-listing', 'Merchant listing (Product, Offer) structured data' ),
		'structured_snippets' => array( 'https://developers.google.com/search/docs/appearance/structured-data/product-snippet', 'Product snippet structured data' ),
	);

	/**
	 * URL for a policy key.
	 *
	 * @param string $key Policy key.
	 * @return string
	 */
	public static function url( $key ) {
		return isset( self::PAGES[ $key ] ) ? self::PAGES[ $key ][0] : '';
	}

	/**
	 * Title for a policy key.
	 *
	 * @param string $key Policy key.
	 * @return string
	 */
	public static function title( $key ) {
		return isset( self::PAGES[ $key ] ) ? self::PAGES[ $key ][1] : '';
	}
}
