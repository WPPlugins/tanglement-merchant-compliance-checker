<?php
/**
 * Product-level checks. Each takes a WC_Product and returns a list of finding texts.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product checks.
 */
class MCCS_Product_Checks {

	const MIN_IMAGE         = 100;
	const MIN_IMAGE_APPAREL = 250;
	const MIN_IMAGE_2027    = 500;
	const IMAGE_2027_FROM   = '2027-01-31';
	const TITLE_MAX         = 150;
	const DESCRIPTION_MAX   = 5000;
	const DESCRIPTION_MIN   = 50;
	const EXTREME_DISCOUNT  = 0.8;

	/**
	 * Current time, filterable for tests.
	 *
	 * @return int
	 */
	public static function now() {
		return (int) apply_filters( 'mccs_now', time() );
	}

	/**
	 * Whether Google's 500 × 500 minimum is enforced (from 31 January 2027, https://support.google.com/merchants/answer/6324350).
	 *
	 * @return bool
	 */
	public static function image_2027_enforced() {
		return self::now() >= strtotime( self::IMAGE_2027_FROM . ' 00:00:00 UTC' );
	}

	/**
	 * Product being scanned and its loaded units, so each rule does not reload every variation.
	 *
	 * @var array{0: WC_Product, 1: WC_Product[]|null}|null
	 */
	private static $memo = null;

	/**
	 * Reuse units for this product object until forget() (the scanner wraps each product's rules in this).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function remember( $product ) {
		self::$memo = array( $product, null );
	}

	/**
	 * Stop reusing units.
	 */
	public static function forget() {
		self::$memo = null;
	}

	/**
	 * Sellable units: the product itself, or its published variations. Grouped products have none.
	 *
	 * @param WC_Product $product Product.
	 * @return WC_Product[]
	 */
	public static function units( $product ) {
		if ( null !== self::$memo && self::$memo[0] === $product ) {
			if ( null === self::$memo[1] ) {
				self::$memo[1] = self::load_units( $product );
			}
			return self::$memo[1];
		}
		return self::load_units( $product );
	}

	/**
	 * Units, freshly loaded.
	 *
	 * @param WC_Product $product Product.
	 * @return WC_Product[]
	 */
	private static function load_units( $product ) {
		if ( $product->is_type( 'grouped' ) ) {
			return array();
		}
		if ( ! $product->is_type( 'variable' ) ) {
			return array( $product );
		}
		$units = array();
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( $child && 'publish' === $child->get_status() ) {
				$units[] = $child;
			}
		}
		return $units;
	}

	/**
	 * Label for a unit in a finding.
	 *
	 * @param WC_Product $unit Product or variation.
	 * @return string
	 */
	public static function label( $unit ) {
		if ( $unit->is_type( 'variation' ) ) {
			$attrs = wc_get_formatted_variation( $unit, true, false, false );
			/* translators: 1: variation ID, 2: attributes */
			return sprintf( __( 'Variation #%1$d (%2$s)', 'tanglement-merchant-compliance-checker' ), $unit->get_id(), $attrs ? $attrs : '-' );
		}
		return __( 'Product', 'tanglement-merchant-compliance-checker' );
	}

	/**
	 * Every sellable unit has a price.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function price_missing( $product ) {
		$out = array();
		foreach ( self::units( $product ) as $unit ) {
			if ( '' === (string) $unit->get_price() ) {
				/* translators: %s: product or variation label */
				$out[] = sprintf( __( '%s has no price.', 'tanglement-merchant-compliance-checker' ), self::label( $unit ) );
			}
		}
		if ( $product->is_type( 'variable' ) && ! self::units( $product ) ) {
			$out[] = __( 'Variable product has no published variations.', 'tanglement-merchant-compliance-checker' );
		}
		return $out;
	}

	/**
	 * A main image is set.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function image_missing( $product ) {
		$id = (int) $product->get_image_id();
		if ( ! $id || ! get_post( $id ) ) {
			return array( __( 'No product image.', 'tanglement-merchant-compliance-checker' ) );
		}
		return array();
	}

	/**
	 * GTINs have a valid length and check digit.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function gtin_invalid( $product ) {
		$out    = array();
		$labels = array(
			'format'      => __( 'contains characters other than digits', 'tanglement-merchant-compliance-checker' ),
			'length'      => __( 'is not 8, 12, 13 or 14 digits long', 'tanglement-merchant-compliance-checker' ),
			'check_digit' => __( 'has a wrong check digit', 'tanglement-merchant-compliance-checker' ),
		);
		foreach ( array_merge( array( $product ), $product->is_type( 'variable' ) ? self::units( $product ) : array() ) as $unit ) {
			$gtin = MCCS_Identifiers::gtin( $unit );
			if ( '' === $gtin ) {
				continue;
			}
			$problem = MCCS_Identifiers::gtin_problem( $gtin );
			if ( isset( $labels[ $problem ] ) ) {
				/* translators: 1: product label, 2: GTIN, 3: problem */
				$out[] = sprintf( __( '%1$s: GTIN %2$s %3$s.', 'tanglement-merchant-compliance-checker' ), self::label( $unit ), $gtin, $labels[ $problem ] );
			}
		}
		return $out;
	}

	/**
	 * At least one of GTIN or MPN on the product or every variation.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function identifiers_missing( $product ) {
		if ( $product->is_type( 'grouped' ) ) {
			return array();
		}
		if ( '' !== MCCS_Identifiers::gtin( $product ) || '' !== MCCS_Identifiers::mpn( $product ) ) {
			return array();
		}
		$missing = array();
		$units   = $product->is_type( 'variable' ) ? self::units( $product ) : array( $product );
		foreach ( $units as $unit ) {
			if ( '' === MCCS_Identifiers::gtin( $unit ) && '' === MCCS_Identifiers::mpn( $unit ) ) {
				$missing[] = $unit;
			}
		}
		if ( ! $missing ) {
			return array();
		}
		if ( count( $missing ) === count( $units ) ) {
			return array( __( 'No GTIN or MPN. If the manufacturer assigned a barcode, add it; for custom or own-brand goods, send identifier_exists = no in your feed.', 'tanglement-merchant-compliance-checker' ) );
		}
		/* translators: %d: number of variations */
		return array( sprintf( _n( '%d variation has no GTIN or MPN.', '%d variations have no GTIN or MPN.', count( $missing ), 'tanglement-merchant-compliance-checker' ), count( $missing ) ) );
	}

	/**
	 * A brand is set.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function brand_missing( $product ) {
		if ( '' === MCCS_Identifiers::brand( $product ) ) {
			return array( __( 'No brand (WooCommerce Brands, a "Brand" attribute, or your feed plugin\'s brand field).', 'tanglement-merchant-compliance-checker' ) );
		}
		return array();
	}

	/**
	 * Stock status agrees with the stock quantity.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function stock_mismatch( $product ) {
		$out = array();
		foreach ( self::units( $product ) as $unit ) {
			$problem = self::stock_problem( $unit );
			if ( $problem ) {
				$out[] = self::label( $unit ) . ': ' . $problem;
			}
		}
		return $out;
	}

	/**
	 * Stock inconsistency for one unit, or ''.
	 *
	 * @param WC_Product $unit Product or variation.
	 * @return string
	 */
	public static function stock_problem( $unit ) {
		if ( ! $unit->managing_stock() ) {
			return '';
		}
		$qty    = (int) $unit->get_stock_quantity();
		$status = $unit->get_stock_status();
		if ( $qty <= 0 && 'instock' === $status && ! $unit->backorders_allowed() ) {
			/* translators: %d: stock quantity */
			return sprintf( __( 'marked in stock but the stock quantity is %d and backorders are off.', 'tanglement-merchant-compliance-checker' ), $qty );
		}
		if ( $qty > 0 && 'outofstock' === $status ) {
			/* translators: %d: stock quantity */
			return sprintf( __( 'marked out of stock but the stock quantity is %d.', 'tanglement-merchant-compliance-checker' ), $qty );
		}
		return '';
	}

	/**
	 * Sale price is lower than the regular price.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function sale_not_lower( $product ) {
		$out = array();
		foreach ( self::units( $product ) as $unit ) {
			$sale    = (string) $unit->get_sale_price( 'edit' );
			$regular = (string) $unit->get_regular_price( 'edit' );
			if ( '' !== $sale && '' !== $regular && (float) $sale >= (float) $regular ) {
				/* translators: 1: label, 2: sale price, 3: regular price */
				$out[] = sprintf( __( '%1$s: sale price %2$s is not lower than the regular price %3$s.', 'tanglement-merchant-compliance-checker' ), self::label( $unit ), $sale, $regular );
			}
		}
		return $out;
	}

	/**
	 * External/affiliate products cannot be promoted in Shopping.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function external( $product ) {
		if ( $product->is_type( 'external' ) ) {
			return array( __( 'External/affiliate product: Shopping only allows products bought directly in your store. Exclude it from your feed.', 'tanglement-merchant-compliance-checker' ) );
		}
		return array();
	}

	/**
	 * Width and height of a product's main image, or null.
	 *
	 * @param WC_Product $product Product.
	 * @return array{0: int, 1: int}|null
	 */
	public static function image_dims( $product ) {
		$id = (int) $product->get_image_id();
		if ( ! $id ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $id );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return null;
		}
		return array( (int) $meta['width'], (int) $meta['height'] );
	}

	/**
	 * Whether the product is apparel, by category name.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function is_apparel( $product ) {
		$terms = get_the_terms( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(), 'product_cat' );
		$names = is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();
		return (bool) preg_match( '/apparel|cloth|fashion|shirt|dress|jacket|coat|trouser|pants|jeans|skirt|shoe|sneaker|boot|hoodie|sweater|lingerie|swimwear/i', implode( ' ', $names ) );
	}

	/**
	 * Minimum image size before 2027: 100 × 100, or 250 × 250 for apparel (Google image_link page as archived 2026-01-14: https://web.archive.org/web/20260114232352/https://support.google.com/merchants/answer/6324350).
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function image_size( $product ) {
		$dims = self::image_dims( $product );
		if ( ! $dims ) {
			return array();
		}
		$min = self::is_apparel( $product ) ? self::MIN_IMAGE_APPAREL : self::MIN_IMAGE;
		if ( $dims[0] < $min || $dims[1] < $min ) {
			/* translators: 1: width, 2: height, 3: minimum */
			return array( sprintf( __( 'Main image is %1$d × %2$d pixels; the minimum is %3$d × %3$d.', 'tanglement-merchant-compliance-checker' ), $dims[0], $dims[1], $min ) );
		}
		return array();
	}

	/**
	 * 500 × 500 from 2027-01-31: a warning before that date, an error after.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, string|array<string, string>>
	 */
	public static function image_2027( $product ) {
		$dims = self::image_dims( $product );
		if ( ! $dims ) {
			return array();
		}
		$min = self::is_apparel( $product ) ? self::MIN_IMAGE_APPAREL : self::MIN_IMAGE;
		if ( $dims[0] < $min || $dims[1] < $min ) {
			return array();
		}
		if ( $dims[0] < self::MIN_IMAGE_2027 || $dims[1] < self::MIN_IMAGE_2027 ) {
			if ( self::image_2027_enforced() ) {
				return array(
					array(
						/* translators: 1: width, 2: height */
						'detail'   => sprintf( __( 'Main image is %1$d × %2$d pixels; Google requires at least 500 × 500 since 31 January 2027.', 'tanglement-merchant-compliance-checker' ), $dims[0], $dims[1] ),
						'severity' => 'error',
					),
				);
			}
			/* translators: 1: width, 2: height */
			return array( sprintf( __( 'Main image is %1$d × %2$d pixels; Google requires at least 500 × 500 from 31 January 2027.', 'tanglement-merchant-compliance-checker' ), $dims[0], $dims[1] ) );
		}
		return array();
	}

	/**
	 * Placeholder image.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function image_placeholder( $product ) {
		$id = (int) $product->get_image_id();
		if ( ! $id ) {
			return array();
		}
		$placeholder = (int) get_option( 'woocommerce_placeholder_image', 0 );
		$file        = basename( (string) get_attached_file( $id ) );
		if ( $id === $placeholder || preg_match( '/placeholder|no[-_ ]?image|image[-_ ]coming|coming[-_ ]soon|default[-_ ]product/i', $file . ' ' . get_the_title( $id ) ) ) {
			return array( __( 'The main image is a placeholder.', 'tanglement-merchant-compliance-checker' ) );
		}
		return array();
	}

	/**
	 * Title length, capitals and promotional text.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function title_quality( $product ) {
		$title = wp_strip_all_tags( $product->get_name() );
		$out   = array();
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
		if ( $len > self::TITLE_MAX ) {
			/* translators: %d: character count */
			$out[] = sprintf( __( 'Title is %d characters; Google allows 150.', 'tanglement-merchant-compliance-checker' ), $len );
		}
		if ( MCCS_Text::is_shouting( $title ) ) {
			$out[] = __( 'Title is mostly capital letters.', 'tanglement-merchant-compliance-checker' );
		}
		$promo = MCCS_Text::promo_in_title( $title );
		if ( $promo ) {
			/* translators: %s: terms */
			$out[] = sprintf( __( 'Title contains promotional text: %s.', 'tanglement-merchant-compliance-checker' ), implode( ', ', $promo ) );
		}
		return $out;
	}

	/**
	 * Description presence and length.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function description( $product ) {
		$text = MCCS_Text::plain( $product->get_description() );
		if ( '' === $text ) {
			$text = MCCS_Text::plain( $product->get_short_description() );
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		if ( 0 === $len ) {
			return array( __( 'No description.', 'tanglement-merchant-compliance-checker' ) );
		}
		if ( $len < self::DESCRIPTION_MIN ) {
			return array(
				array(
					/* translators: %d: character count */
					'detail'   => sprintf( __( 'Description is only %d characters. Google sets no minimum, but a short description gives it little to match searches against.', 'tanglement-merchant-compliance-checker' ), $len ),
					'severity' => 'info',
				),
			);
		}
		if ( $len > self::DESCRIPTION_MAX ) {
			/* translators: %d: character count */
			return array( sprintf( __( 'Description is %d characters; Google allows 5,000.', 'tanglement-merchant-compliance-checker' ), $len ) );
		}
		return array();
	}

	/**
	 * Units whose sale ended but whose sale price is still set.
	 *
	 * @param WC_Product $product Product.
	 * @return WC_Product[]
	 */
	public static function expired_sale_units( $product ) {
		$out = array();
		foreach ( self::units( $product ) as $unit ) {
			$to = $unit->get_date_on_sale_to( 'edit' );
			if ( '' !== (string) $unit->get_sale_price( 'edit' ) && $to && $to->getTimestamp() < time() ) {
				$out[] = $unit;
			}
		}
		return $out;
	}

	/**
	 * Expired sale still set.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function sale_expired( $product ) {
		$out = array();
		foreach ( self::expired_sale_units( $product ) as $unit ) {
			/* translators: 1: label, 2: date */
			$out[] = sprintf( __( '%1$s: sale ended %2$s but the sale price is still set.', 'tanglement-merchant-compliance-checker' ), self::label( $unit ), wc_format_datetime( $unit->get_date_on_sale_to( 'edit' ) ) );
		}
		return $out;
	}

	/**
	 * Discounts of 80% or more.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function extreme_discount( $product ) {
		$out = array();
		foreach ( self::units( $product ) as $unit ) {
			$regular = (float) $unit->get_regular_price();
			$sale    = (string) $unit->get_sale_price();
			if ( $regular <= 0 || '' === $sale || (float) $sale >= $regular ) {
				continue;
			}
			$pct = ( $regular - (float) $sale ) / $regular;
			if ( $pct >= self::EXTREME_DISCOUNT ) {
				/* translators: 1: label, 2: percent */
				$out[] = sprintf( __( '%1$s: %2$d%% off.', 'tanglement-merchant-compliance-checker' ), self::label( $unit ), (int) round( $pct * 100 ) );
			}
		}
		return $out;
	}

	/**
	 * Restricted and coupon GTIN ranges.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function gtin_restricted( $product ) {
		$out   = array();
		$units = array_merge( array( $product ), $product->is_type( 'variable' ) ? self::units( $product ) : array() );
		foreach ( $units as $unit ) {
			$gtin    = MCCS_Identifiers::gtin( $unit );
			$problem = '' === $gtin ? '' : MCCS_Identifiers::gtin_problem( $gtin );
			if ( 'restricted' === $problem ) {
				/* translators: 1: label, 2: GTIN */
				$out[] = sprintf( __( '%1$s: GTIN %2$s is in a restricted (in-store) range.', 'tanglement-merchant-compliance-checker' ), self::label( $unit ), $gtin );
			} elseif ( 'coupon' === $problem ) {
				/* translators: 1: label, 2: GTIN */
				$out[] = sprintf( __( '%1$s: GTIN %2$s is in a coupon range.', 'tanglement-merchant-compliance-checker' ), self::label( $unit ), $gtin );
			}
		}
		return $out;
	}

	/**
	 * Variations with "Any" attributes or identical attribute values.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function variations_distinct( $product ) {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( self::units( $product ) as $unit ) {
			$attrs = $unit->get_variation_attributes( false );
			if ( in_array( '', array_map( 'strval', $attrs ), true ) ) {
				/* translators: %d: variation ID */
				$out[] = sprintf( __( 'Variation #%d uses "Any …" for an attribute.', 'tanglement-merchant-compliance-checker' ), $unit->get_id() );
			}
			ksort( $attrs );
			$key = wp_json_encode( $attrs );
			if ( isset( $seen[ $key ] ) ) {
				/* translators: 1: variation ID, 2: variation ID */
				$out[] = sprintf( __( 'Variations #%1$d and #%2$d have the same attribute values.', 'tanglement-merchant-compliance-checker' ), $seen[ $key ], $unit->get_id() );
			} else {
				$seen[ $key ] = $unit->get_id();
			}
		}
		return $out;
	}

	/**
	 * Wording that suggests counterfeit, dangerous or dishonest products.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function prohibited_terms( $product ) {
		$text = MCCS_Text::plain( $product->get_name() . ' ' . $product->get_short_description() . ' ' . $product->get_description() );
		$out  = array();
		foreach ( MCCS_Text::prohibited_terms() as $policy => $terms ) {
			$found = MCCS_Text::find_terms( $text, $terms );
			if ( $found ) {
				/* translators: 1: terms, 2: policy title, 3: policy URL */
				$out[] = sprintf( __( 'Mentions %1$s. See "%2$s": %3$s', 'tanglement-merchant-compliance-checker' ), '"' . implode( '", "', $found ) . '"', MCCS_Policies::title( $policy ), MCCS_Policies::url( $policy ) );
			}
		}
		return $out;
	}

	/**
	 * Unreliable claims and false urgency.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public static function claims( $product ) {
		$text  = MCCS_Text::plain( $product->get_name() . ' ' . $product->get_short_description() . ' ' . $product->get_description() );
		$found = MCCS_Text::find_terms( $text, MCCS_Text::claim_terms() );
		if ( $found ) {
			/* translators: %s: phrases */
			return array( sprintf( __( 'Contains %s.', 'tanglement-merchant-compliance-checker' ), '"' . implode( '", "', $found ) . '"' ) );
		}
		return array();
	}
}
