<?php
/**
 * Rule registry. Every check is free; other plugins may append rules through `mccs_rules`.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rules.
 */
class MCCS_Rules {

	const SEVERITIES = array( 'error', 'warning', 'info' );

	/**
	 * Category labels, in display order.
	 *
	 * @return array<string, string>
	 */
	public static function categories() {
		return array(
			'visibility'      => __( 'Crawling and visibility', 'tanglement-merchant-compliance-checker' ),
			'checkout'        => __( 'Checkout and HTTPS', 'tanglement-merchant-compliance-checker' ),
			'policies'        => __( 'Return, shipping and legal pages', 'tanglement-merchant-compliance-checker' ),
			'contact'         => __( 'Business identity and contact', 'tanglement-merchant-compliance-checker' ),
			'price_stock'     => __( 'Price and availability', 'tanglement-merchant-compliance-checker' ),
			'identifiers'     => __( 'Product identifiers (GTIN, MPN, brand)', 'tanglement-merchant-compliance-checker' ),
			'images'          => __( 'Images', 'tanglement-merchant-compliance-checker' ),
			'content'         => __( 'Titles, descriptions and claims', 'tanglement-merchant-compliance-checker' ),
			'prohibited'      => __( 'Prohibited and restricted content', 'tanglement-merchant-compliance-checker' ),
			'structured_data' => __( 'Structured data', 'tanglement-merchant-compliance-checker' ),
		);
	}

	/**
	 * Built-in rules.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function free() {
		return array(
			array(
				'id'       => 'store_https',
				'scope'    => 'store',
				'category' => 'checkout',
				'severity' => 'error',
				'policy'   => 'checkout',
				'title'    => __( 'Site and checkout use HTTPS', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Install an SSL certificate (most hosts offer a free one), then change both URLs in Settings → General to https://.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'https' ),
			),
			array(
				'id'       => 'store_checkout_page',
				'scope'    => 'store',
				'category' => 'checkout',
				'severity' => 'error',
				'policy'   => 'guidelines',
				'title'    => __( 'Checkout page is set and published', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Set a published page as the checkout page in WooCommerce → Settings → Advanced → Page setup, then place a test order.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'checkout_page' ),
			),
			array(
				'id'       => 'store_returns_policy',
				'scope'    => 'store',
				'category' => 'policies',
				'severity' => 'error',
				'policy'   => 'returns',
				'title'    => __( 'Refund and returns policy is published', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Publish a page that says how to start a return, which items qualify, the return window in days and when the refund is paid. Even if you do not accept returns, say so explicitly. Link it from your footer.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'returns_policy' ),
				'fixer'    => 'create_returns_page',
			),
			array(
				'id'       => 'store_contact_info',
				'scope'    => 'store',
				'category' => 'contact',
				'severity' => 'error',
				'policy'   => 'misrepresentation',
				'title'    => __( 'Business address and contact page', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Fill in the store address in WooCommerce → Settings → General and publish a contact page with an email address or phone number. The details must match what you entered in Merchant Center.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'contact_info' ),
				'fixer'    => 'create_contact_page',
			),
			array(
				'id'       => 'store_privacy_policy',
				'scope'    => 'store',
				'category' => 'policies',
				'severity' => 'warning',
				'policy'   => 'guidelines',
				'title'    => __( 'Privacy policy is published', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Choose or create a privacy policy page in Settings → Privacy and publish it.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'privacy_policy' ),
			),
			array(
				'id'       => 'store_shipping_methods',
				'scope'    => 'store',
				'category' => 'policies',
				'severity' => 'error',
				'policy'   => 'shipping',
				'title'    => __( 'Shipping costs are configured', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Add a shipping zone with at least one enabled method in WooCommerce → Settings → Shipping, and mirror the same costs in Merchant Center shipping settings.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'shipping_methods' ),
			),
			array(
				'id'       => 'store_coming_soon',
				'scope'    => 'store',
				'category' => 'visibility',
				'severity' => 'error',
				'policy'   => 'guidelines',
				'title'    => __( 'Store is not in "Coming soon" mode', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Turn off "Coming soon" in WooCommerce → Settings → Site visibility before submitting products.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'coming_soon' ),
				'fixer'    => 'disable_coming_soon',
			),
			array(
				'id'       => 'store_search_visibility',
				'scope'    => 'store',
				'category' => 'visibility',
				'severity' => 'error',
				'policy'   => 'guidelines',
				'title'    => __( 'Search engines may crawl the site', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Untick "Discourage search engines from indexing this site" in Settings → Reading. Google must be able to crawl your product and policy pages.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'search_visibility' ),
				'fixer'    => 'allow_indexing',
			),
			array(
				'id'       => 'store_structured_data_live',
				'scope'    => 'store',
				'category' => 'structured_data',
				'severity' => 'warning',
				'policy'   => 'structured_data',
				'title'    => __( 'Product pages serve Product structured data', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'WooCommerce prints Product markup by default. If it is missing, a theme, page builder or SEO plugin has removed or replaced it; re-enable it there, then confirm with Google\'s Rich Results Test.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'structured_data_live' ),
			),
			array(
				'id'       => 'product_price_missing',
				'scope'    => 'product',
				'category' => 'price_stock',
				'severity' => 'error',
				'policy'   => 'price',
				'title'    => __( 'Every product has a price', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Enter a regular price for the product or each variation.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'price_missing' ),
			),
			array(
				'id'       => 'product_sale_not_lower',
				'scope'    => 'product',
				'category' => 'price_stock',
				'severity' => 'error',
				'policy'   => 'sale_price',
				'title'    => __( 'Sale price is below the regular price', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Lower the sale price or clear it. A "sale" that is not cheaper is a misleading price.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'sale_not_lower' ),
				'fixer'    => 'clear_invalid_sale',
			),
			array(
				'id'       => 'product_stock_mismatch',
				'scope'    => 'product',
				'category' => 'price_stock',
				'severity' => 'error',
				'policy'   => 'availability',
				'title'    => __( 'Stock status matches stock quantity', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Correct the stock quantity or the stock status. A product shown in stock that cannot be bought is a common misrepresentation trigger.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'stock_mismatch' ),
				'fixer'    => 'sync_stock_status',
			),
			array(
				'id'       => 'product_image_missing',
				'scope'    => 'product',
				'category' => 'images',
				'severity' => 'error',
				'policy'   => 'image',
				'title'    => __( 'Every product has an image', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Set a product image that shows the actual item on a plain background, with no text or watermarks.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'image_missing' ),
			),
			array(
				'id'       => 'product_gtin_invalid',
				'scope'    => 'product',
				'category' => 'identifiers',
				'severity' => 'error',
				'policy'   => 'gtin',
				'title'    => __( 'GTINs are valid', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Copy the barcode number from the packaging or your supplier. Never invent one; if the product has no GTIN, leave the field empty.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'gtin_invalid' ),
			),
			array(
				'id'       => 'product_identifiers_missing',
				'scope'    => 'product',
				'category' => 'identifiers',
				'severity' => 'warning',
				'policy'   => 'identifier_exists',
				'title'    => __( 'Products have a GTIN or MPN', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Add the GTIN in the product\'s Inventory tab (WooCommerce 9.2+) or your feed plugin. For handmade, custom or own-brand goods, tell your feed plugin to send identifier_exists = no.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'identifiers_missing' ),
			),
			array(
				'id'       => 'product_brand_missing',
				'scope'    => 'product',
				'category' => 'identifiers',
				'severity' => 'warning',
				'policy'   => 'brand',
				'title'    => __( 'Products have a brand', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Assign a brand in Products → Brands. For your own products, use your store name as the brand.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'brand_missing' ),
			),
			array(
				'id'       => 'product_external',
				'scope'    => 'product',
				'category' => 'price_stock',
				'severity' => 'warning',
				'policy'   => 'guidelines',
				'title'    => __( 'No affiliate (external) products in Shopping', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Exclude external/affiliate products from your Merchant Center feed.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'external' ),
				'external' => true,
			),
			array(
				'id'       => 'store_returns_completeness',
				'scope'    => 'store',
				'category' => 'policies',
				'severity' => 'warning',
				'policy'   => 'guidelines',
				'title'    => __( 'Return policy covers what Google asks for', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Google asks the policy to state what the shopper must do, under what circumstances returns and refunds are offered, the time frame, and when the refund arrives. It also gives the return method and return fees as examples.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'returns_completeness' ),
			),
			array(
				'id'       => 'store_policy_links',
				'scope'    => 'store',
				'category' => 'policies',
				'severity' => 'warning',
				'policy'   => 'misrepresentation',
				'title'    => __( 'Policy and contact pages are linked from the site', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Add the pages to your footer or main menu so shoppers and Google\'s crawler can find them from any page.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'policy_links' ),
			),
			array(
				'id'       => 'store_shipping_policy_page',
				'scope'    => 'store',
				'category' => 'policies',
				'severity' => 'warning',
				'policy'   => 'misrepresentation',
				'title'    => __( 'Shipping policy page is published', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Publish a page with your shipping costs, delivery times and the countries you ship to. Google treats not disclosing all applicable shipping costs as misrepresentation, and your Merchant Center shipping settings should match it.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'shipping_page' ),
				'fixer'    => 'create_shipping_page',
			),
			array(
				'id'       => 'store_terms_page',
				'scope'    => 'store',
				'category' => 'policies',
				'severity' => 'warning',
				'policy'   => 'guidelines',
				'title'    => __( 'Terms and conditions are published', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Publish terms of sale and select the page in WooCommerce → Settings → Advanced → Terms and conditions.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'terms_page' ),
			),
			array(
				'id'       => 'store_contact_details',
				'scope'    => 'store',
				'category' => 'contact',
				'severity' => 'warning',
				'policy'   => 'guidelines',
				'title'    => __( 'Contact page shows an email address, phone number or contact form', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Show an email address, a phone number or a contact form on the contact page. Google accepts any of them.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'contact_details' ),
			),
			array(
				'id'       => 'store_business_name',
				'scope'    => 'store',
				'category' => 'contact',
				'severity' => 'warning',
				'policy'   => 'misrepresentation',
				'title'    => __( 'Site title is your business name', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Set Settings → General → Site Title to the business name you use in Merchant Center.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'business_name' ),
			),
			array(
				'id'       => 'store_duplicate_gtin',
				'scope'    => 'store',
				'category' => 'identifiers',
				'severity' => 'error',
				'policy'   => 'gtin',
				'title'    => __( 'No two products share a GTIN', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Each product and each variant has its own GTIN. Correct the copied value; if unsure, leave the field empty.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'duplicate_gtin' ),
			),
			array(
				'id'       => 'store_structured_data_prices',
				'scope'    => 'store',
				'category' => 'structured_data',
				'severity' => 'error',
				'policy'   => 'structured_data',
				'title'    => __( 'Live product pages show the same price and availability as WooCommerce', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'A caching, currency or SEO plugin is serving different values. Clear caches, then check the plugin that outputs your Product markup.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'structured_data_prices' ),
			),
			array(
				'id'       => 'product_image_size',
				'scope'    => 'product',
				'category' => 'images',
				'severity' => 'error',
				'policy'   => 'image',
				'title'    => __( 'Images meet Google\'s minimum size', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Upload a larger original: at least 100 × 100 pixels, or 250 × 250 for apparel.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'image_size' ),
			),
			array(
				'id'       => 'product_image_2027',
				'scope'    => 'product',
				'category' => 'images',
				'severity' => 'warning',
				'policy'   => 'image',
				'title'    => __( 'Images are at least 500 × 500 (required from 31 January 2027)', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Google\'s image_link page: "new image size requirements of at least 500 x 500 pixels for all products beginning January 31, 2027". Replace smaller images before then; Google recommends 1500 × 1500 or more. From that date this is reported as an error.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'image_2027' ),
			),
			array(
				'id'       => 'product_image_placeholder',
				'scope'    => 'product',
				'category' => 'images',
				'severity' => 'error',
				'policy'   => 'image',
				'title'    => __( 'No placeholder images', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Replace the placeholder with a photo of the actual product.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'image_placeholder' ),
			),
			array(
				'id'       => 'product_title_quality',
				'scope'    => 'product',
				'category' => 'content',
				'severity' => 'warning',
				'policy'   => 'title',
				'title'    => __( 'Titles are not promotional, all caps or over 150 characters', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Describe the product (brand, type, key attribute). Move offers like "free shipping" or "20% off" out of the title.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'title_quality' ),
			),
			array(
				'id'       => 'product_description',
				'scope'    => 'product',
				'category' => 'content',
				'severity' => 'warning',
				'policy'   => 'description',
				'title'    => __( 'Descriptions exist and fit Google\'s limit', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Write a description of the product itself (what it is, materials, size, compatibility), up to 5,000 characters.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'description' ),
			),
			array(
				'id'       => 'product_sale_expired',
				'scope'    => 'product',
				'category' => 'price_stock',
				'severity' => 'warning',
				'policy'   => 'sale_price',
				'title'    => __( 'No sale prices left after their end date', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Clear the sale price or set a new schedule. A stale sale can make your feed and page disagree.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'sale_expired' ),
				'fixer'    => 'clear_expired_sale',
			),
			array(
				'id'       => 'product_extreme_discount',
				'scope'    => 'product',
				'category' => 'price_stock',
				'severity' => 'warning',
				'policy'   => 'misrepresentation',
				'title'    => __( 'No implausible discounts', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'A regular price far above what you have actually charged reads as a fake discount. Use a regular price the product really sold at.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'extreme_discount' ),
			),
			array(
				'id'       => 'product_gtin_restricted',
				'scope'    => 'product',
				'category' => 'identifiers',
				'severity' => 'error',
				'policy'   => 'gtin',
				'title'    => __( 'GTINs are not in restricted or coupon ranges', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Numbers starting 02, 04 or 2 are for in-store use, and 05, 98 or 99 are coupons. Use the manufacturer\'s GTIN, or leave it empty.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'gtin_restricted' ),
			),
			array(
				'id'       => 'product_variations_distinct',
				'scope'    => 'product',
				'category' => 'identifiers',
				'severity' => 'warning',
				'policy'   => 'product_data',
				'title'    => __( 'Variations can be told apart', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Give every variation a specific value for each attribute (no "Any …"), and no two variations the same values.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'variations_distinct' ),
			),
			array(
				'id'       => 'product_prohibited_terms',
				'scope'    => 'product',
				'category' => 'prohibited',
				'severity' => 'warning',
				'policy'   => 'shopping_policies',
				'title'    => __( 'No wording that suggests prohibited products', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Review the product against the linked policy. If it is allowed, reword the listing; if not, exclude it from your feed.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'prohibited_terms' ),
			),
			array(
				'id'       => 'product_claims',
				'scope'    => 'product',
				'category' => 'content',
				'severity' => 'warning',
				'policy'   => 'misrepresentation',
				'title'    => __( 'No unreliable claims or false urgency', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Remove guarantees, health claims and countdown-style urgency you cannot substantiate.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Product_Checks', 'claims' ),
			),
			array(
				'id'       => 'store_js_prices',
				'scope'    => 'store',
				'category' => 'price_stock',
				'severity' => 'error',
				'policy'   => 'price_mismatch',
				'title'    => __( 'Prices are in the page HTML, not added by JavaScript', 'tanglement-merchant-compliance-checker' ),
				'fix'      => __( 'Google reads only the HTML your server returns; a price added by JavaScript after the page loads causes a price mismatch. A currency switcher, geolocation pricing, a cache plugin or a page builder is usually responsible: set it to print prices on the server, or exclude product pages from it.', 'tanglement-merchant-compliance-checker' ),
				'check'    => array( 'MCCS_Store_Checks', 'js_prices' ),
			),
		);
	}

	/**
	 * All active rules, validated. Malformed rules from filters are dropped.
	 *
	 * @return array<string, array<string, mixed>> Keyed by rule ID.
	 */
	public static function all() {
		$rules = array();
		foreach ( self::free() as $rule ) {
			$rule['tier'] = 'free';
			$rules[]      = $rule;
		}
		$rules = apply_filters( 'mccs_rules', $rules );
		$out   = array();
		foreach ( (array) $rules as $rule ) {
			$rule = self::normalize( $rule );
			if ( $rule && ! isset( $out[ $rule['id'] ] ) ) {
				$out[ $rule['id'] ] = $rule;
			}
		}
		return $out;
	}

	/**
	 * Rule with defaults, or null if it is unusable.
	 *
	 * @param mixed $rule Candidate.
	 * @return array<string, mixed>|null
	 */
	public static function normalize( $rule ) {
		if ( ! is_array( $rule ) || empty( $rule['id'] ) || ! is_string( $rule['id'] ) || empty( $rule['check'] ) || ! is_callable( $rule['check'] ) ) {
			return null;
		}
		$rule = array_merge(
			array(
				'scope'    => 'product',
				'category' => 'content',
				'severity' => 'warning',
				'policy'   => 'shopping_policies',
				'title'    => $rule['id'],
				'fix'      => '',
				'fixer'    => '',
				'tier'     => 'pro',
				'external' => false,
			),
			$rule
		);
		if ( ! in_array( $rule['scope'], array( 'store', 'product' ), true ) || ! in_array( $rule['severity'], self::SEVERITIES, true ) ) {
			return null;
		}
		if ( ! isset( self::categories()[ $rule['category'] ] ) ) {
			$rule['category'] = 'content';
		}
		return $rule;
	}

	/**
	 * One rule.
	 *
	 * @param string $id Rule ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}
}
