<?php
/**
 * One-click fix registry. Fixers are registered through `mccs_fixers` (the Pro add-on registers its own).
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fixers.
 */
class MCCS_Fixers {

	/**
	 * Registered fixers: id => callable( int $object_id ): true|string|WP_Error. A string is a URL to send the admin to.
	 *
	 * @return array<string, callable>
	 */
	public static function all() {
		$fixers = apply_filters( 'mccs_fixers', array() );
		return is_array( $fixers ) ? array_filter( $fixers, 'is_callable' ) : array();
	}

	/**
	 * Whether a rule has a registered fixer.
	 *
	 * @param array<string, mixed> $rule Rule.
	 * @return bool
	 */
	public static function available( array $rule ) {
		return ! empty( $rule['fixer'] ) && isset( self::all()[ $rule['fixer'] ] );
	}

	/**
	 * Apply a rule's fixer to one object and re-check it.
	 *
	 * @param string $rule_id   Rule.
	 * @param int    $object_id Product ID or 0.
	 * @return array{ok: bool, message: string, redirect: string, remaining: int}
	 */
	public static function apply( $rule_id, $object_id ) {
		$rule = MCCS_Rules::get( $rule_id );
		$out  = array(
			'ok'        => false,
			'message'   => '',
			'redirect'  => '',
			'remaining' => 0,
		);
		if ( ! $rule || ! self::available( $rule ) ) {
			$out['message'] = __( 'No one-click fix is available for this check.', 'tanglement-merchant-compliance-checker' );
			return $out;
		}
		if ( 'product' === $rule['scope'] && ! wc_get_product( $object_id ) ) {
			$out['message'] = __( 'Product not found.', 'tanglement-merchant-compliance-checker' );
			return $out;
		}
		$result = call_user_func( self::all()[ $rule['fixer'] ], (int) $object_id );
		if ( is_wp_error( $result ) ) {
			$out['message'] = $result->get_error_message();
			return $out;
		}
		MCCS_Pages::flush();
		$out['ok']        = true;
		$out['redirect']  = is_string( $result ) ? $result : '';
		$out['remaining'] = MCCS_Scanner::recheck( $rule_id, (int) $object_id );
		$out['message']   = $out['remaining'] ? __( 'Done. Review the result and finish the remaining step.', 'tanglement-merchant-compliance-checker' ) : __( 'Fixed.', 'tanglement-merchant-compliance-checker' );
		return $out;
	}

	/**
	 * Apply a product rule's fixer to every product it flagged in the last scan.
	 *
	 * @param string $rule_id Rule.
	 * @return array{fixed: int, failed: int}
	 */
	public static function apply_all( $rule_id ) {
		$last  = MCCS_Scanner::last();
		$done  = array();
		$count = array(
			'fixed'  => 0,
			'failed' => 0,
		);
		foreach ( $last ? $last['issues'] : array() as $issue ) {
			if ( $issue['rule'] !== $rule_id || isset( $done[ $issue['object_id'] ] ) ) {
				continue;
			}
			$done[ $issue['object_id'] ] = true;
			$r                           = self::apply( $rule_id, (int) $issue['object_id'] );
			++$count[ $r['ok'] ? 'fixed' : 'failed' ];
		}
		return $count;
	}
}
