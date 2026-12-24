<?php
/**
 * Store-level checks. Each returns a list of findings: array{detail: string, object_id?: int}.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store checks.
 */
class MCCS_Store_Checks {

	const LIVE_SAMPLE = 5;

	/**
	 * One finding.
	 *
	 * @param string $detail    Text.
	 * @param int    $object_id Related post ID.
	 * @param string $severity  Overrides the rule's severity ('info' = needs manual review).
	 * @return array{detail: string, object_id: int, severity?: string}
	 */
	public static function finding( $detail, $object_id = 0, $severity = '' ) {
		$out = array(
			'detail'    => $detail,
			'object_id' => (int) $object_id,
		);
		if ( '' !== $severity ) {
			$out['severity'] = $severity;
		}
		return $out;
	}

	/**
	 * Site and checkout served over HTTPS.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function https() {
		$out = array();
		foreach ( array( 'home', 'siteurl' ) as $label ) {
			$url = (string) get_option( $label );
			if ( 0 !== strpos( strtolower( $url ), 'https://' ) ) {
				/* translators: 1: setting name, 2: URL */
				$out[] = self::finding( sprintf( __( 'The %1$s URL is not HTTPS: %2$s', 'tanglement-merchant-compliance-checker' ), $label, $url ) );
			}
		}
		$checkout = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '';
		if ( $checkout && 0 !== strpos( strtolower( $checkout ), 'https://' ) ) {
			/* translators: %s: URL */
			$out[] = self::finding( sprintf( __( 'Checkout is served without HTTPS: %s', 'tanglement-merchant-compliance-checker' ), $checkout ) );
		}
		return $out;
	}

	/**
	 * A published checkout page exists.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function checkout_page() {
		$id   = (int) wc_get_page_id( 'checkout' );
		$page = $id > 0 ? get_post( $id ) : null;
		if ( ! $page || 'trash' === $page->post_status ) {
			return array( self::finding( __( 'No checkout page is set in WooCommerce → Settings → Advanced.', 'tanglement-merchant-compliance-checker' ) ) );
		}
		if ( ! MCCS_Pages::is_live( $page ) ) {
			return array( self::finding( __( 'The checkout page is not published.', 'tanglement-merchant-compliance-checker' ), $id ) );
		}
		return array();
	}

	/**
	 * A published return/refund policy page that is not WooCommerce's sample text.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function returns_policy() {
		$page = MCCS_Pages::find( 'returns' );
		if ( ! $page ) {
			return array( self::finding( __( 'No refund and returns policy page was found.', 'tanglement-merchant-compliance-checker' ) ) );
		}
		if ( ! MCCS_Pages::is_live( $page ) ) {
			/* translators: %s: page title */
			return array( self::finding( sprintf( __( '"%s" exists but is not published, so shoppers and Google cannot see it.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID ) );
		}
		if ( false !== stripos( $page->post_content, 'This is a sample page' ) ) {
			/* translators: %s: page title */
			return array( self::finding( sprintf( __( '"%s" still contains WooCommerce\'s sample text. Replace it with your real policy.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID ) );
		}
		if ( strlen( MCCS_Text::plain( $page->post_content ) ) < 200 ) {
			/* translators: %s: page title */
			return array( self::finding( sprintf( __( '"%s" is too short to explain how returns and refunds work.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID ) );
		}
		return array();
	}

	/**
	 * Store address set and a contact page published.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function contact_info() {
		$out     = array();
		$address = MCCS_Pages::store_address();
		$missing = array_keys( array_filter( $address, array( __CLASS__, 'is_blank' ) ) );
		if ( $missing ) {
			/* translators: %s: comma-separated field names */
			$out[] = self::finding( sprintf( __( 'Store address fields are empty in WooCommerce → Settings → General: %s.', 'tanglement-merchant-compliance-checker' ), implode( ', ', $missing ) ) );
		}
		$page = MCCS_Pages::find( 'contact' );
		if ( ! $page ) {
			$out[] = self::finding( __( 'No contact page was found.', 'tanglement-merchant-compliance-checker' ) );
		} elseif ( ! MCCS_Pages::is_live( $page ) ) {
			/* translators: %s: page title */
			$out[] = self::finding( sprintf( __( '"%s" is not published.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID );
		}
		return $out;
	}

	/**
	 * Blank value.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_blank( $value ) {
		return '' === trim( (string) $value );
	}

	/**
	 * A published privacy policy.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function privacy_policy() {
		$page = MCCS_Pages::find( 'privacy' );
		if ( ! $page ) {
			return array( self::finding( __( 'No privacy policy page is set in Settings → Privacy.', 'tanglement-merchant-compliance-checker' ) ) );
		}
		if ( ! MCCS_Pages::is_live( $page ) ) {
			return array( self::finding( __( 'The privacy policy page is not published.', 'tanglement-merchant-compliance-checker' ), $page->ID ) );
		}
		return array();
	}

	/**
	 * At least one enabled shipping method in some zone, unless every product is virtual.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function shipping_methods() {
		if ( ! wc_shipping_enabled() ) {
			$shippable = wc_get_products(
				array(
					'status'  => 'publish',
					'virtual' => false,
					'limit'   => 1,
					'return'  => 'ids',
				)
			);
			return $shippable ? array( self::finding( __( 'Shipping is disabled in WooCommerce → Settings → General, but the store sells physical products.', 'tanglement-merchant-compliance-checker' ) ) ) : array();
		}
		$zones   = WC_Shipping_Zones::get_zones();
		$zones[] = array( 'zone_id' => 0 );
		foreach ( $zones as $zone ) {
			$zone_obj = WC_Shipping_Zones::get_zone( (int) $zone['zone_id'] );
			if ( $zone_obj && $zone_obj->get_shipping_methods( true ) ) {
				return array();
			}
		}
		return array( self::finding( __( 'No shipping zone has an enabled shipping method, so shoppers cannot see a shipping cost.', 'tanglement-merchant-compliance-checker' ) ) );
	}

	/**
	 * WooCommerce "Coming soon" mode is off.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function coming_soon() {
		if ( 'yes' === get_option( 'woocommerce_coming_soon', 'no' ) ) {
			return array( self::finding( __( 'WooCommerce "Coming soon" mode is on, so Google sees a placeholder instead of your store.', 'tanglement-merchant-compliance-checker' ) ) );
		}
		return array();
	}

	/**
	 * WordPress environment type (production, staging, development, local).
	 *
	 * @return string
	 */
	public static function environment() {
		return (string) apply_filters( 'mccs_environment_type', function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production' );
	}

	/**
	 * Search engines are allowed to crawl the site.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function search_visibility() {
		if ( '0' !== (string) get_option( 'blog_public', '1' ) ) {
			return array();
		}
		$env = self::environment();
		if ( 'production' !== $env ) {
			/* translators: %s: environment type */
			return array( self::finding( sprintf( __( '"Discourage search engines from indexing this site" is ticked, and WordPress reports this is a %s site, where that is normal. On the live store it must be unticked.', 'tanglement-merchant-compliance-checker' ), $env ), 0, 'info' ) );
		}
		return array( self::finding( __( '"Discourage search engines from indexing this site" is ticked in Settings → Reading.', 'tanglement-merchant-compliance-checker' ) ) );
	}

	/**
	 * Newest published simple and variable products whose live pages are read.
	 *
	 * @return int[]
	 */
	public static function live_sample() {
		return array_map(
			'intval',
			wc_get_products(
				array(
					'status'     => 'publish',
					'visibility' => 'visible',
					'type'       => array( 'simple', 'variable' ),
					'limit'      => max( 1, (int) apply_filters( 'mccs_live_sample', self::LIVE_SAMPLE ) ),
					'orderby'    => 'date',
					'order'      => 'DESC',
					'return'     => 'ids',
				)
			)
		);
	}

	/**
	 * Why live product pages cannot be read as Google reads them, or ''.
	 *
	 * @param string|null $html A fetched product page, if any.
	 * @return string
	 */
	public static function live_blocker( $html = null ) {
		if ( 'yes' === get_option( 'woocommerce_coming_soon', 'no' ) ) {
			return __( 'WooCommerce "Coming soon" mode is on, so Google and logged-out visitors get a placeholder instead of your product pages. This could not be checked; turn "Coming soon" off and scan again.', 'tanglement-merchant-compliance-checker' );
		}
		if ( is_string( $html ) && MCCS_Structured_Data::is_coming_soon_page( $html ) ) {
			return __( 'The product page returned WooCommerce\'s "Coming soon" placeholder, so this could not be checked. Turn "Coming soon" off and scan again.', 'tanglement-merchant-compliance-checker' );
		}
		return '';
	}

	/**
	 * Live product pages, fetched as a logged-out visitor.
	 *
	 * @param array<int, array<string, mixed>> $out Findings; a review item is added when pages cannot be read.
	 * @return array<int, array{0: WC_Product, 1: string}> Product and HTML.
	 */
	public static function live_pages( array &$out ) {
		$blocker = self::live_blocker();
		if ( $blocker ) {
			$out[] = self::finding( $blocker, 0, 'info' );
			return array();
		}
		$pages = array();
		foreach ( self::live_sample() as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$html = MCCS_Structured_Data::fetch( get_permalink( $id ) );
			if ( is_wp_error( $html ) ) {
				/* translators: %s: error message */
				$out[] = self::finding( sprintf( __( 'Could not load a product page to check it (%s). Check it with Google\'s Rich Results Test.', 'tanglement-merchant-compliance-checker' ), $html->get_error_message() ), $id, 'info' );
				break;
			}
			$blocker = self::live_blocker( $html );
			if ( $blocker ) {
				$out[] = self::finding( $blocker, $id, 'info' );
				break;
			}
			$pages[] = array( $product, $html );
		}
		return $pages;
	}

	/**
	 * A live product page serves Product structured data with an Offer.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function structured_data_live() {
		$out   = array();
		$pages = self::live_pages( $out );
		if ( ! $pages ) {
			return $out;
		}
		list( $product, $html ) = $pages[0];
		$node                   = MCCS_Structured_Data::node_for( MCCS_Structured_Data::products_in_html( $html ), $product );
		if ( ! $node ) {
			return array( self::finding( __( 'The product page has no Product structured data (JSON-LD). A theme or plugin may have removed WooCommerce\'s markup.', 'tanglement-merchant-compliance-checker' ), $product->get_id() ) );
		}
		if ( ! MCCS_Structured_Data::offer( $node )['offers'] ) {
			return array( self::finding( __( 'The product page\'s structured data has no Offer (price and availability).', 'tanglement-merchant-compliance-checker' ), $product->get_id() ) );
		}
		return array();
	}

	/**
	 * Currency of the structured data on a page when it differs from the store currency, else ''.
	 *
	 * @param string     $html    Page HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function foreign_currency( $html, $product ) {
		$node     = MCCS_Structured_Data::node_for( MCCS_Structured_Data::products_in_html( $html ), $product );
		$currency = $node ? MCCS_Structured_Data::offer( $node )['currency'] : null;
		$store    = function_exists( 'get_woocommerce_currency' ) ? strtoupper( (string) get_woocommerce_currency() ) : '';
		return $currency && $store && $currency !== $store ? $currency : '';
	}

	/**
	 * Review item for a page served in another currency (a multi-currency or geolocation plugin), whose prices cannot be compared.
	 *
	 * @param string     $currency Page currency.
	 * @param WC_Product $product  Product.
	 * @return array<string, mixed>
	 */
	public static function currency_review( $currency, $product ) {
		/* translators: 1: page currency, 2: store currency */
		return self::finding( sprintf( __( 'The product page was served in %1$s while the store currency is %2$s, so its prices could not be compared. A currency switcher or geolocation plugin is probably converting prices for visitors. Make sure the currency Google crawls matches the currency in your product feed for each target country.', 'tanglement-merchant-compliance-checker' ), $currency, get_woocommerce_currency() ), $product->get_id(), 'info' );
	}

	/**
	 * Hint appended to a mismatch when a page cache is active.
	 *
	 * @return string
	 */
	public static function cache_hint() {
		if ( ! ( defined( 'WP_CACHE' ) && WP_CACHE ) ) {
			return '';
		}
		return ' ' . __( 'A page cache is active: Google reads the cached page, so purge it after changing prices or stock.', 'tanglement-merchant-compliance-checker' );
	}

	/**
	 * Prices are present in the HTML the server returns, not inserted later by JavaScript.
	 *
	 * Googlebot "crawls the data present in the HTML returned from your web server" and prices
	 * "passed dynamically with JavaScript after the page is loaded" trigger an error
	 * (https://support.google.com/merchants/answer/6098334).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function js_prices() {
		$out = array();
		foreach ( self::live_pages( $out ) as $page ) {
			list( $product, $html ) = $page;
			$price                  = MCCS_Structured_Data::display_price( $product );
			if ( '' === $price || self::foreign_currency( $html, $product ) ) {
				continue;
			}
			if ( ! MCCS_Structured_Data::price_in_markup( $html, $price ) ) {
				/* translators: %s: formatted price */
				$out[] = self::finding( sprintf( __( 'The price %s is not in the page\'s HTML, so it is probably added by JavaScript after the page loads. Google reads only the HTML your server returns and will report a price mismatch.', 'tanglement-merchant-compliance-checker' ), MCCS_Structured_Data::price_text( $price ) ), $product->get_id() );
			}
		}
		return $out;
	}

	/**
	 * Return policy elements.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function returns_completeness() {
		$page = MCCS_Pages::find( 'returns' );
		if ( ! MCCS_Pages::is_live( $page ) ) {
			return array();
		}
		$names = array(
			'window'        => __( 'the return window (for example "30 days"), or that you do not accept returns', 'tanglement-merchant-compliance-checker' ),
			'conditions'    => __( 'which items qualify and in what condition', 'tanglement-merchant-compliance-checker' ),
			'process'       => __( 'how to start a return (contact details or a form)', 'tanglement-merchant-compliance-checker' ),
			'refund_timing' => __( 'when the refund is paid', 'tanglement-merchant-compliance-checker' ),
		);
		$out = array();
		foreach ( MCCS_Text::returns_gaps( $page->post_content ) as $gap ) {
			/* translators: %s: missing element */
			$out[] = self::finding( sprintf( __( 'The policy does not state %s.', 'tanglement-merchant-compliance-checker' ), $names[ $gap ] ), $page->ID );
		}
		$details = array(
			'method' => __( 'how items are sent back (by mail with a return address or label, at a drop-off point, or in store)', 'tanglement-merchant-compliance-checker' ),
			'fees'   => __( 'who pays for return shipping and whether any return or restocking fee applies', 'tanglement-merchant-compliance-checker' ),
		);
		foreach ( MCCS_Text::returns_detail_gaps( $page->post_content ) as $gap ) {
			/* translators: %s: missing detail */
			$out[] = self::finding( sprintf( __( 'The policy does not say %s. Google gives the return method and return fees as examples of what the policy should make clear; check that the page covers them.', 'tanglement-merchant-compliance-checker' ), $details[ $gap ] ), $page->ID, 'info' );
		}
		return $out;
	}

	/**
	 * Live policy pages reachable from navigation.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function policy_links() {
		$out = array();
		foreach ( array( 'returns', 'shipping', 'contact', 'privacy', 'terms' ) as $kind ) {
			$page = MCCS_Pages::find( $kind );
			if ( MCCS_Pages::is_live( $page ) && ! MCCS_Pages::is_linked( $page ) ) {
				/* translators: %s: page title */
				$out[] = self::finding( sprintf( __( '"%s" is not in any menu, navigation block, footer template or widget.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID );
			}
		}
		return $out;
	}

	/**
	 * Shipping policy page.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function shipping_page() {
		if ( ! wc_shipping_enabled() ) {
			return array();
		}
		$page = MCCS_Pages::find( 'shipping' );
		if ( ! $page ) {
			return array( self::finding( __( 'No shipping policy page was found.', 'tanglement-merchant-compliance-checker' ) ) );
		}
		if ( ! MCCS_Pages::is_live( $page ) ) {
			/* translators: %s: page title */
			return array( self::finding( sprintf( __( '"%s" is not published.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID ) );
		}
		return array();
	}

	/**
	 * Terms page.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function terms_page() {
		$page = MCCS_Pages::find( 'terms' );
		if ( ! $page ) {
			return array( self::finding( __( 'No terms and conditions page was found.', 'tanglement-merchant-compliance-checker' ) ) );
		}
		if ( ! MCCS_Pages::is_live( $page ) ) {
			/* translators: %s: page title */
			return array( self::finding( sprintf( __( '"%s" is not published.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID ) );
		}
		return array();
	}

	/**
	 * Email, phone or contact form on the contact page. Google accepts any of them, as well as social links
	 * (https://support.google.com/merchants/answer/6363310).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function contact_details() {
		$page = MCCS_Pages::find( 'contact' );
		if ( ! MCCS_Pages::is_live( $page ) ) {
			return array();
		}
		$builder = str_replace( array( '\\/', '\\u0040' ), array( '/', '@' ), (string) get_post_meta( $page->ID, '_elementor_data', true ) );
		$raw     = $page->post_content . ' ' . $builder;
		$text    = wp_strip_all_tags( do_blocks( $page->post_content ) ) . ' ' . wp_strip_all_tags( $builder );
		if ( ! MCCS_Text::has_email( $text ) && ! MCCS_Text::has_phone( $text ) && ! MCCS_Text::has_contact_form( $raw ) ) {
			/* translators: %s: page title */
			return array( self::finding( sprintf( __( '"%s" shows no email address, phone number or contact form.', 'tanglement-merchant-compliance-checker' ), $page->post_title ), $page->ID ) );
		}
		return array();
	}

	/**
	 * Site title is a real business name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function business_name() {
		$name     = trim( (string) get_option( 'blogname', '' ) );
		$defaults = array( '', 'my wordpress blog', 'my wordpress website', 'my wordpress site', 'wordpress', 'site title', 'my blog', 'my store', 'my shop', 'my site', 'test', 'staging' );
		if ( in_array( strtolower( $name ), $defaults, true ) ) {
			/* translators: %s: site title */
			return array( self::finding( sprintf( __( 'The site title is "%s".', 'tanglement-merchant-compliance-checker' ), $name ) ) );
		}
		return array();
	}

	/**
	 * GTINs used by more than one product or variation. Reads identifier meta in one query per key instead of
	 * loading every product, so it stays fast on large catalogues.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function duplicate_gtin() {
		global $wpdb;
		$keys    = MCCS_Identifiers::meta_keys();
		$keys    = array_merge( array( '_global_unique_id' ), isset( $keys['gtin'] ) ? (array) $keys['gtin'] : array() );
		$values  = array();
		$parents = array();
		foreach ( array_values( array_unique( $keys ) ) as $rank => $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one aggregate read per scan; caching would hold the whole catalogue's identifiers.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_parent, p.post_type, pm.meta_value FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
					LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent
					WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_status = 'publish'
					AND ( p.post_type = 'product' OR ( p.post_type = 'product_variation' AND parent.post_type = 'product' AND parent.post_status = 'publish' ) )",
					$key
				)
			);
			foreach ( (array) $rows as $row ) {
				$id    = (int) $row->ID;
				$value = trim( (string) $row->meta_value );
				if ( '' === $value || isset( $values[ $id ] ) ) {
					continue;
				}
				$values[ $id ] = $value;
				if ( 'product_variation' === $row->post_type ) {
					$parents[ $id ] = (int) $row->post_parent;
				}
			}
		}
		$grouped = array_flip(
			wc_get_products(
				array(
					'status' => 'publish',
					'type'   => 'grouped',
					'limit'  => -1,
					'return' => 'ids',
				)
			)
		);
		$has_variant_gtin = array();
		foreach ( $parents as $id => $parent ) {
			if ( '' !== MCCS_Identifiers::normalize( $values[ $id ] ) ) {
				$has_variant_gtin[ $parent ] = true;
			}
		}
		$seen = array();
		foreach ( $values as $id => $value ) {
			$gtin = MCCS_Identifiers::normalize( $value );
			if ( '' === $gtin ) {
				continue;
			}
			$owner = isset( $parents[ $id ] ) ? $parents[ $id ] : $id;
			if ( isset( $grouped[ $owner ] ) || ( ! isset( $parents[ $id ] ) && isset( $has_variant_gtin[ $id ] ) ) ) {
				continue;
			}
			$seen[ ltrim( $gtin, '0' ) ][] = array( $owner, $id );
		}

		$out = array();
		foreach ( $seen as $gtin => $owners ) {
			$products = array_unique( wp_list_pluck( $owners, 0 ) );
			if ( count( $owners ) < 2 ) {
				continue;
			}
			foreach ( $products as $pid ) {
				/* translators: 1: GTIN, 2: number of items */
				$out[] = self::finding( sprintf( __( 'GTIN %1$s is used by %2$d products or variations.', 'tanglement-merchant-compliance-checker' ), str_pad( (string) $gtin, 8, '0', STR_PAD_LEFT ), count( $owners ) ), $pid );
			}
		}
		return $out;
	}

	/**
	 * Price and availability on live pages agree with WooCommerce, for a sample of recent products.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function structured_data_prices() {
		$out = array();
		foreach ( self::live_pages( $out ) as $page ) {
			list( $product, $html ) = $page;
			$id                     = $product->get_id();
			$node                   = MCCS_Structured_Data::node_for( MCCS_Structured_Data::products_in_html( $html ), $product );
			if ( ! $node || '' === (string) $product->get_price() ) {
				continue;
			}
			$currency = self::foreign_currency( $html, $product );
			if ( $currency ) {
				$out[] = self::currency_review( $currency, $product );
				continue;
			}
			$offer = MCCS_Structured_Data::offer( $node );
			if ( null !== $offer['price'] && ! MCCS_Structured_Data::price_matches( $offer['price'], $product ) ) {
				/* translators: 1: page price, 2: WooCommerce price */
				$out[] = self::finding( sprintf( __( 'The page\'s structured data says %1$s; WooCommerce says %2$s.', 'tanglement-merchant-compliance-checker' ), $offer['price'], $product->get_price() ) . self::cache_hint(), $id );
			}
			$expected = MCCS_Structured_Data::expected_availability( $product );
			if ( null !== $offer['availability'] && 0 !== strcasecmp( $offer['availability'], $expected ) ) {
				/* translators: 1: page availability, 2: WooCommerce availability */
				$out[] = self::finding( sprintf( __( 'The page\'s structured data says %1$s; WooCommerce says %2$s.', 'tanglement-merchant-compliance-checker' ), $offer['availability'], $expected ) . self::cache_hint(), $id );
			}
		}
		return $out;
	}
}
