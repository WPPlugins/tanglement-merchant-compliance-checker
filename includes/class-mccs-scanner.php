<?php
/**
 * Resumable scanner: store rules once, product rules in batches, results and history in options.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scanner.
 */
class MCCS_Scanner {

	const STATE_OPTION   = 'mccs_scan_state';
	const RESULT_OPTION  = 'mccs_last_scan';
	const HISTORY_OPTION = 'mccs_scan_history';
	const HISTORY_SIZE   = 30;
	const MAX_PER_RULE   = 1000;

	/**
	 * Begin a scan: run store rules and count products.
	 *
	 * @return array<string, mixed> State.
	 */
	public static function start() {
		MCCS_Structured_Data::flush();
		$rules = MCCS_Rules::all();
		$state = array(
			'started'  => time(),
			'offset'   => 0,
			'total'    => self::product_total(),
			'scanned'  => 0,
			'issues'   => array(),
			'counts'   => array(),
			'rules'    => array_keys( $rules ),
			'pro'      => (bool) apply_filters( 'mccs_pro_active', false ),
			'version'  => MCCS_VERSION,
			'finished' => 0,
		);
		foreach ( $rules as $rule ) {
			if ( 'store' === $rule['scope'] ) {
				foreach ( self::run_store_rule( $rule ) as $finding ) {
					self::add( $state, $rule, $finding );
				}
			}
		}
		update_option( self::STATE_OPTION, $state, false );
		return $state;
	}

	/**
	 * Scan the next batch of products.
	 *
	 * @param int $limit Batch size.
	 * @return bool True when the scan is complete.
	 */
	public static function step( $limit = 100 ) {
		$state = get_option( self::STATE_OPTION );
		if ( ! is_array( $state ) ) {
			$state = self::start();
		}
		$ids   = self::product_ids( (int) $state['offset'], max( 1, (int) $limit ) );
		$rules = array_filter(
			MCCS_Rules::all(),
			function ( $rule ) use ( $state ) {
				return 'product' === $rule['scope'] && in_array( $rule['id'], $state['rules'], true );
			}
		);
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			MCCS_Product_Checks::remember( $product );
			foreach ( $rules as $rule ) {
				foreach ( self::run_product_rule( $rule, $product ) as $finding ) {
					self::add( $state, $rule, $finding );
				}
			}
			MCCS_Product_Checks::forget();
			++$state['scanned'];
		}
		$state['offset'] += count( $ids );
		if ( count( $ids ) < $limit || $state['offset'] >= $state['total'] ) {
			self::finish( $state );
			return true;
		}
		update_option( self::STATE_OPTION, $state, false );
		return false;
	}

	/**
	 * Whole scan in one call (cron, CLI, tests).
	 *
	 * @param int $limit Batch size.
	 * @return array<string, mixed> Result.
	 */
	public static function run_all( $limit = 100 ) {
		self::start();
		$guard = 0;
		while ( ! self::step( $limit ) && $guard < 100000 ) {
			++$guard;
		}
		return self::last();
	}

	/**
	 * Scan in progress, if any.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function state() {
		$state = get_option( self::STATE_OPTION );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Last completed scan, if any.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function last() {
		$last = get_option( self::RESULT_OPTION );
		return is_array( $last ) ? $last : null;
	}

	/**
	 * Summaries of past scans, newest last.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function history() {
		$h = get_option( self::HISTORY_OPTION, array() );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * Run one store rule safely.
	 *
	 * @param array<string, mixed> $rule Rule.
	 * @return array<int, array<string, mixed>>
	 */
	public static function run_store_rule( array $rule ) {
		try {
			$found = call_user_func( $rule['check'] );
		} catch ( Throwable $e ) {
			/* translators: %s: error message */
			$found = array( MCCS_Store_Checks::finding( sprintf( __( 'This check could not run: %s', 'tanglement-merchant-compliance-checker' ), $e->getMessage() ), 0, 'info' ) );
		}
		$out = array();
		foreach ( (array) $found as $f ) {
			if ( is_string( $f ) ) {
				$f = MCCS_Store_Checks::finding( $f );
			}
			if ( is_array( $f ) && isset( $f['detail'] ) ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	/**
	 * Run one product rule safely.
	 *
	 * @param array<string, mixed> $rule    Rule.
	 * @param WC_Product           $product Product.
	 * @return array<int, array<string, mixed>>
	 */
	public static function run_product_rule( array $rule, $product ) {
		if ( $product->is_type( 'external' ) !== (bool) $rule['external'] ) {
			return array();
		}
		try {
			$found = call_user_func( $rule['check'], $product );
		} catch ( Throwable $e ) {
			/* translators: %s: error message */
			$found = array( sprintf( __( 'This check could not run: %s', 'tanglement-merchant-compliance-checker' ), $e->getMessage() ) );
		}
		$out = array();
		foreach ( (array) $found as $f ) {
			if ( is_string( $f ) ) {
				$f = array( 'detail' => $f );
			}
			if ( is_array( $f ) && isset( $f['detail'] ) ) {
				$f['object_id'] = $product->get_id();
				$out[]          = $f;
			}
		}
		return $out;
	}

	/**
	 * Re-run one rule for one object after a fix, and update the stored result.
	 *
	 * @param string $rule_id   Rule.
	 * @param int    $object_id Product ID, or 0 for store rules.
	 * @return int Findings left for that rule and object.
	 */
	public static function recheck( $rule_id, $object_id ) {
		$rule = MCCS_Rules::get( $rule_id );
		$last = self::last();
		if ( ! $rule || ! $last ) {
			return 0;
		}
		if ( 'store' === $rule['scope'] ) {
			$found          = self::run_store_rule( $rule );
			$last['issues'] = array_values(
				array_filter(
					$last['issues'],
					function ( $i ) use ( $rule_id ) {
						return $i['rule'] !== $rule_id;
					}
				)
			);
		} else {
			$product        = wc_get_product( $object_id );
			$found          = $product ? self::run_product_rule( $rule, $product ) : array();
			$last['issues'] = array_values(
				array_filter(
					$last['issues'],
					function ( $i ) use ( $rule_id, $object_id ) {
						return ! ( $i['rule'] === $rule_id && (int) $i['object_id'] === (int) $object_id );
					}
				)
			);
		}
		foreach ( $found as $f ) {
			$last['issues'][] = self::issue( $rule, $f );
		}
		$last['counts'] = self::counts( $last['issues'] );
		$last['score']  = self::score( $last );
		update_option( self::RESULT_OPTION, $last, false );
		return count( $found );
	}

	/**
	 * Issue record.
	 *
	 * @param array<string, mixed> $rule    Rule.
	 * @param array<string, mixed> $finding Finding.
	 * @return array<string, mixed>
	 */
	private static function issue( array $rule, array $finding ) {
		$severity = isset( $finding['severity'] ) && in_array( $finding['severity'], MCCS_Rules::SEVERITIES, true ) ? $finding['severity'] : $rule['severity'];
		return array(
			'rule'      => $rule['id'],
			'object_id' => isset( $finding['object_id'] ) ? (int) $finding['object_id'] : 0,
			'detail'    => (string) $finding['detail'],
			'severity'  => $severity,
		);
	}

	/**
	 * Append a finding, capped per rule.
	 *
	 * @param array<string, mixed> $state   State.
	 * @param array<string, mixed> $rule    Rule.
	 * @param array<string, mixed> $finding Finding.
	 */
	private static function add( array &$state, array $rule, array $finding ) {
		$id                     = $rule['id'];
		$state['counts'][ $id ] = isset( $state['counts'][ $id ] ) ? $state['counts'][ $id ] + 1 : 1;
		if ( $state['counts'][ $id ] <= self::MAX_PER_RULE ) {
			$state['issues'][] = self::issue( $rule, $finding );
		}
	}

	/**
	 * Findings per rule.
	 *
	 * @param array<int, array<string, mixed>> $issues Issues.
	 * @return array<string, int>
	 */
	public static function counts( array $issues ) {
		$counts = array();
		foreach ( $issues as $i ) {
			$counts[ $i['rule'] ] = isset( $counts[ $i['rule'] ] ) ? $counts[ $i['rule'] ] + 1 : 1;
		}
		return $counts;
	}

	/**
	 * Findings per severity.
	 *
	 * @param array<string, mixed> $result Result.
	 * @return array<string, int>
	 */
	public static function severity_counts( array $result ) {
		$out = array_fill_keys( MCCS_Rules::SEVERITIES, 0 );
		foreach ( $result['issues'] as $i ) {
			++$out[ $i['severity'] ];
		}
		return $out;
	}

	/**
	 * Deterministic 0–100 score. Store rules cost a fixed amount; product rules scale with the share of products affected.
	 *
	 * @param array<string, mixed> $result Result.
	 * @return int
	 */
	public static function score( array $result ) {
		$rules    = MCCS_Rules::all();
		$products = max( 1, (int) $result['scanned'] );
		$by_rule  = array();
		foreach ( $result['issues'] as $i ) {
			if ( 'info' === $i['severity'] ) {
				continue;
			}
			$by_rule[ $i['rule'] ][ (int) $i['object_id'] ] = $i['severity'];
		}
		$penalty = 0.0;
		foreach ( $by_rule as $rule_id => $objects ) {
			$error = in_array( 'error', $objects, true );
			$scope = isset( $rules[ $rule_id ] ) ? $rules[ $rule_id ]['scope'] : 'store';
			if ( 'store' === $scope ) {
				$penalty += $error ? 12 : 4;
			} else {
				$share    = min( 1, count( $objects ) / $products );
				$penalty += $error ? 3 + 25 * $share : 1 + 8 * $share;
			}
		}
		return (int) max( 0, min( 100, round( 100 - $penalty ) ) );
	}

	/**
	 * Close a scan: store result, append history, clear state.
	 *
	 * @param array<string, mixed> $state State.
	 */
	private static function finish( array $state ) {
		$state['finished'] = time();
		$state['score']    = self::score( $state );
		update_option( self::RESULT_OPTION, $state, false );
		delete_option( self::STATE_OPTION );

		$history   = self::history();
		$history[] = array(
			'finished'   => $state['finished'],
			'score'      => $state['score'],
			'scanned'    => $state['scanned'],
			'severities' => self::severity_counts( $state ),
		);
		update_option( self::HISTORY_OPTION, array_slice( $history, -self::HISTORY_SIZE ), false );
		do_action( 'mccs_scan_finished', $state );
	}

	/**
	 * Published product count.
	 *
	 * @return int
	 */
	public static function product_total() {
		$res = wc_get_products(
			array(
				'status'   => 'publish',
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);
		return is_object( $res ) ? (int) $res->total : 0;
	}

	/**
	 * Published product IDs for a batch.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 * @return int[]
	 */
	public static function product_ids( $offset, $limit ) {
		return array_map(
			'intval',
			wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => $limit,
					'offset'  => $offset,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'ids',
				)
			)
		);
	}

	/**
	 * Issue key used to compare scans: rule + object + detail.
	 *
	 * @param array<string, mixed> $issue Issue.
	 * @return string
	 */
	public static function key( array $issue ) {
		return $issue['rule'] . ':' . (int) $issue['object_id'] . ':' . md5( $issue['detail'] );
	}

	/**
	 * What changed between two scans.
	 *
	 * @param array<string, mixed>|null $before Previous result.
	 * @param array<string, mixed>      $after  New result.
	 * @return array{new: array<int, array<string, mixed>>, resolved: array<int, array<string, mixed>>}
	 */
	public static function diff( $before, array $after ) {
		$old = array();
		foreach ( $before ? $before['issues'] : array() as $i ) {
			$old[ self::key( $i ) ] = $i;
		}
		$new = array();
		foreach ( $after['issues'] as $i ) {
			$k = self::key( $i );
			if ( isset( $old[ $k ] ) ) {
				unset( $old[ $k ] );
			} else {
				$new[] = $i;
			}
		}
		return array(
			'new'      => $new,
			'resolved' => array_values( $old ),
		);
	}

	/**
	 * Remove all scan data.
	 */
	public static function reset() {
		delete_option( self::STATE_OPTION );
		delete_option( self::RESULT_OPTION );
		delete_option( self::HISTORY_OPTION );
	}
}
