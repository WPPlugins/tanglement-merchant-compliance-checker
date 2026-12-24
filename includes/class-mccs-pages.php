<?php
/**
 * Locates the store's policy pages and whether shoppers can reach them.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Policy page lookup.
 */
class MCCS_Pages {

	/**
	 * Slug/title patterns per page kind.
	 */
	const PATTERNS = array(
		'returns'  => '/refund|return/i',
		'shipping' => '/shipping|delivery/i',
		'contact'  => '/contact/i',
		'terms'    => '/terms|conditions/i',
		'privacy'  => '/privacy/i',
		'about'    => '/about/i',
	);

	/**
	 * Cached page list.
	 *
	 * @var WP_Post[]|null
	 */
	private static $pages = null;

	/**
	 * Forget cached lookups (after creating pages).
	 */
	public static function flush() {
		self::$pages = null;
	}

	/**
	 * All candidate pages.
	 *
	 * @return WP_Post[]
	 */
	private static function pages() {
		if ( null === self::$pages ) {
			self::$pages = get_posts(
				array(
					'post_type'        => 'page',
					'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'numberposts'      => 100,
					'orderby'          => 'ID',
					'order'            => 'ASC',
				)
			);
		}
		return self::$pages;
	}

	/**
	 * Page ID configured in WordPress/WooCommerce settings for a kind, or 0.
	 *
	 * @param string $kind Page kind.
	 * @return int
	 */
	private static function configured( $kind ) {
		switch ( $kind ) {
			case 'returns':
				return (int) get_option( 'woocommerce_refund_returns_page_id', 0 );
			case 'terms':
				return function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
			case 'privacy':
				return (int) get_option( 'wp_page_for_privacy_policy', 0 );
		}
		return 0;
	}

	/**
	 * Best page for a kind: the configured one if it exists, else the first published match, else the first match.
	 *
	 * @param string $kind returns|shipping|contact|terms|privacy|about.
	 * @return WP_Post|null
	 */
	public static function find( $kind ) {
		$id = self::configured( $kind );
		if ( $id ) {
			$post = get_post( $id );
			if ( $post && 'page' === $post->post_type && 'trash' !== $post->post_status ) {
				return $post;
			}
		}
		if ( ! isset( self::PATTERNS[ $kind ] ) ) {
			return null;
		}
		$first = null;
		foreach ( self::pages() as $page ) {
			if ( ! preg_match( self::PATTERNS[ $kind ], $page->post_name . ' ' . $page->post_title ) ) {
				continue;
			}
			if ( 'publish' === $page->post_status ) {
				return $page;
			}
			if ( null === $first ) {
				$first = $page;
			}
		}
		return $first;
	}

	/**
	 * Whether a page is published and public.
	 *
	 * @param WP_Post|null $page Page.
	 * @return bool
	 */
	public static function is_live( $page ) {
		return $page instanceof WP_Post && 'publish' === $page->post_status && '' === $page->post_password;
	}

	/**
	 * Whether shoppers can reach the page from a menu, navigation block, template part or widget.
	 *
	 * @param WP_Post $page Page.
	 * @return bool
	 */
	public static function is_linked( $page ) {
		$link  = get_permalink( $page );
		$needs = array_filter( array( $link, '/' . $page->post_name . '/', '"id":' . $page->ID . ',', '"id":' . $page->ID . '}' ) );

		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				if ( (int) $item->object_id === (int) $page->ID && 'page' === $item->object ) {
					return true;
				}
				if ( $link && isset( $item->url ) && untrailingslashit( $item->url ) === untrailingslashit( $link ) ) {
					return true;
				}
			}
		}

		$blobs = array();
		foreach ( array( 'wp_navigation', 'wp_template_part', 'wp_template' ) as $type ) {
			if ( ! post_type_exists( $type ) ) {
				continue;
			}
			foreach ( get_posts(
				array(
					'post_type'        => $type,
					'post_status'      => 'publish',
					'numberposts'      => 100,
				)
			) as $post ) {
				$blobs[] = $post->post_content;
			}
		}
		foreach ( array( 'widget_block', 'widget_text', 'widget_custom_html' ) as $option ) {
			$blobs[] = wp_json_encode( get_option( $option, array() ) );
		}
		foreach ( $blobs as $blob ) {
			$blob = (string) $blob;
			if ( false !== strpos( $blob, 'wp:page-list' ) ) {
				return true;
			}
			foreach ( $needs as $needle ) {
				if ( false !== strpos( $blob, $needle ) || false !== strpos( $blob, str_replace( '/', '\\/', $needle ) ) ) {
					return true;
				}
			}
		}
		return (bool) apply_filters( 'mccs_page_is_linked', self::linked_on_home( $page ), $page );
	}

	/**
	 * Whether the live home page links to the page. Catches what the stored settings cannot show: block-theme
	 * template parts still in theme files, page-builder headers and footers, and navigation fallbacks.
	 *
	 * @param WP_Post $page Page.
	 * @return bool
	 */
	public static function linked_on_home( $page ) {
		if ( 'yes' === get_option( 'woocommerce_coming_soon', 'no' ) ) {
			return false;
		}
		$html = MCCS_Structured_Data::fetch( home_url( '/' ) );
		if ( ! is_string( $html ) || MCCS_Structured_Data::is_coming_soon_page( $html ) ) {
			return false;
		}
		$link = untrailingslashit( (string) get_permalink( $page ) );
		$path = untrailingslashit( (string) wp_parse_url( $link, PHP_URL_PATH ) );
		$pretty = '' === (string) wp_parse_url( $link, PHP_URL_QUERY );
		preg_match_all( '/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/is', $html, $m );
		foreach ( $pretty ? $m[2] : array() as $href ) {
			$href = untrailingslashit( preg_replace( '/[#?].*$/', '', html_entity_decode( trim( $href ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' === $href ) {
				continue;
			}
			if ( $href === $link || preg_replace( '#^https?:#i', '', $href ) === preg_replace( '#^https?:#i', '', $link ) ) {
				return true;
			}
			if ( '' !== $path && '/' === $href[0] && '/' !== substr( $href, 0, 2 ) && $href === $path ) {
				return true;
			}
		}
		return (bool) preg_match( '/href\s*=\s*["\'][^"\']*[?&](?:amp;)?page_id=' . (int) $page->ID . '(?:["\'&#])/i', $html );
	}

	/**
	 * Store address fields from WooCommerce → Settings → General.
	 *
	 * @return array<string, string>
	 */
	public static function store_address() {
		return array(
			'address'  => (string) get_option( 'woocommerce_store_address', '' ),
			'city'     => (string) get_option( 'woocommerce_store_city', '' ),
			'postcode' => (string) get_option( 'woocommerce_store_postcode', '' ),
			'country'  => (string) get_option( 'woocommerce_default_country', '' ),
		);
	}
}
