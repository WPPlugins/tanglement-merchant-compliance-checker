<?php
/**
 * Text heuristics: promotional wording, capitals, policy-page completeness, risky claims.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text helpers. Every term list is filterable so a store can tune false positives.
 */
class MCCS_Text {

	/**
	 * Lower-cased plain text.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	public static function plain( $html ) {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $html ) );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		return strtolower( trim( preg_replace( '/\s+/u', ' ', $text ) ) );
	}

	/**
	 * Terms found in a text, matched on word boundaries.
	 *
	 * @param string   $text  Plain text.
	 * @param string[] $terms Terms.
	 * @return string[]
	 */
	public static function find_terms( $text, array $terms ) {
		$text  = strtolower( (string) $text );
		$found = array();
		foreach ( $terms as $term ) {
			$pattern = '/(?<![a-z0-9])' . preg_quote( strtolower( $term ), '/' ) . '(?![a-z0-9])/u';
			if ( preg_match( $pattern, $text ) ) {
				$found[] = $term;
			}
		}
		return $found;
	}

	/**
	 * Share of letters that are capitals, for words of 4+ letters.
	 *
	 * @param string $title Title.
	 * @return bool True when the title is mostly shouting.
	 */
	public static function is_shouting( $title ) {
		$letters = preg_replace( '/[^A-Za-z]/', '', (string) $title );
		if ( strlen( $letters ) < 8 ) {
			return false;
		}
		$upper = strlen( preg_replace( '/[^A-Z]/', '', $letters ) );
		return $upper / strlen( $letters ) > 0.7;
	}

	/**
	 * Promotional wording Google disallows in titles (https://support.google.com/merchants/answer/6324415).
	 *
	 * @return string[]
	 */
	public static function promo_terms() {
		return apply_filters( 'mccs_promo_terms', array( 'free shipping', 'sale', 'on sale', 'best price', 'lowest price', 'cheapest', 'buy now', 'limited time', 'discount', 'clearance', 'hot deal', 'best seller', 'bestseller', '% off', 'promo', 'free gift' ) );
	}

	/**
	 * Promotional terms in a title, including "NN% off".
	 *
	 * @param string $title Title.
	 * @return string[]
	 */
	public static function promo_in_title( $title ) {
		$found = self::find_terms( $title, array_diff( self::promo_terms(), array( '% off' ) ) );
		if ( preg_match( '/\d+\s?%\s?off/i', (string) $title ) ) {
			$found[] = '% off';
		}
		return $found;
	}

	/**
	 * Terms that suggest counterfeit, dangerous or dishonest products. Review flags, not verdicts.
	 *
	 * @return array<string, string[]> Policy key => terms.
	 */
	public static function prohibited_terms() {
		return apply_filters(
			'mccs_prohibited_terms',
			array(
				'counterfeit' => array( 'replica', 'counterfeit', 'knockoff', 'knock-off', '1:1 copy', 'mirror quality', 'aaa quality', 'unbranded copy', 'dupe' ),
				'dangerous'   => array( 'brass knuckles', 'switchblade', 'butterfly knife', 'stun gun', 'taser', 'pepper spray', 'bump stock', 'silencer', 'suppressor', 'gun parts', 'ammunition', 'fireworks', 'explosive' ),
				'dishonest'   => array( 'fake id', 'fake diploma', 'radar jammer', 'gps jammer', 'drug test cheat', 'synthetic urine', 'hacking tool', 'essay writing service', 'pass any drug test' ),
			)
		);
	}

	/**
	 * Claims Google treats as misrepresentation or unreliable (https://support.google.com/merchants/answer/6150127).
	 *
	 * @return string[]
	 */
	public static function claim_terms() {
		return apply_filters( 'mccs_claim_terms', array( 'guaranteed results', '100% guaranteed', 'miracle', 'cures', 'cure for', 'fda approved', 'clinically proven', 'doctor recommended', 'lose weight fast', 'risk-free', 'official store', 'authorized dealer', 'only 1 left', 'only 2 left', 'selling out fast', 'price drops at midnight' ) );
	}

	/**
	 * What a return/refund policy should state, from https://support.google.com/merchants/answer/6363310:
	 * the user's steps, the circumstances, the time frame, and when the refund arrives.
	 *
	 * @param string $html Policy page content.
	 * @return string[] Missing element keys: window|conditions|process|refund_timing.
	 */
	public static function returns_gaps( $html ) {
		$text   = self::plain( $html );
		$checks = array(
			'window'        => '/\b\d{1,3}\s*(?:-|\s)?\s*(?:calendar\s+|business\s+|working\s+)?(day|days|week|weeks|month|months)\b|\bno returns\b|\ball sales are final\b|\bdo not accept returns\b/',
			'conditions'    => '/\b(unused|unworn|original packaging|original condition|same condition|tags attached|damaged|defective|faulty|non-returnable|exempt|final sale)\b/',
			'process'       => '/\b(contact us|email us|e-mail us|send us|return form|rma|return label|start a return|request a return|ship (it|the item|items) back|send (it|the item|items) back)\b|@/',
			'refund_timing' => '/\brefund(s|ed)?\b.{0,80}\b(\d{1,3}\s*(business\s+|working\s+)?days?|within|once|after|when)\b|\b(within|after)\b.{0,40}\brefund/',
		);
		$gaps   = array();
		foreach ( $checks as $key => $re ) {
			if ( ! preg_match( $re, $text ) ) {
				$gaps[] = $key;
			}
		}
		return $gaps;
	}

	/**
	 * Return-policy details Google gives as examples beyond the four core points (answer/10220642:
	 * "the time frame within which you accept returns, the return method, return fees, and so on").
	 * Empty when the policy says returns are not accepted.
	 *
	 * @param string $html Policy page content.
	 * @return string[] Missing keys: method, fees.
	 */
	public static function returns_detail_gaps( $html ) {
		$text = self::plain( $html );
		if ( preg_match( '/\bno returns\b|\ball sales are final\b|\bdo not accept returns\b/', $text ) ) {
			return array();
		}
		$checks = array(
			'method' => '/\b(by (mail|post|courier)|mail (it|the item|items|them) back|post (it|the item|items|them) back|ship (it|the item|items|them) back|send (it|the item|items|them) back|return (address|label)|prepaid label|shipping label|drop[- ]?off|in[- ]store|at (our|any) (store|shop|location)|courier collection|pick[- ]?up)\b/',
			'fees'   => '/\b(return (shipping|postage|fee|fees|costs?)|restocking|free returns?|returns are free|at no (extra |additional )?(cost|charge)|free of charge|(we|you|customer|buyer) (pays?|covers?) (for )?(the )?(return )?(shipping|postage))\b/',
		);
		$gaps   = array();
		foreach ( $checks as $key => $re ) {
			if ( ! preg_match( $re, $text ) ) {
				$gaps[] = $key;
			}
		}
		return $gaps;
	}

	/**
	 * Whether text contains a phone number.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function has_phone( $text ) {
		return (bool) preg_match( '/(?:\+|\b)\d[\d\s().\-]{7,}\d\b/', (string) $text );
	}

	/**
	 * Whether page content embeds a contact form: a form tag, a form plugin's shortcode or block, or an Elementor form widget.
	 *
	 * @param string $content Raw page content.
	 * @return bool
	 */
	public static function has_contact_form( $content ) {
		return (bool) preg_match( '/<form\b|\[[a-z0-9_-]*form[a-z0-9_-]*[\s\]]|<!--\s*wp:[a-z0-9_-]+\/[a-z0-9_-]*form|"widgetType":"form"|wp:fluentfom\/guten-block/i', (string) $content );
	}

	/**
	 * Whether text contains an email address.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function has_email( $text ) {
		return (bool) preg_match( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', (string) $text );
	}
}
