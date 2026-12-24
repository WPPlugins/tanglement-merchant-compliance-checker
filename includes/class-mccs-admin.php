<?php
/**
 * Admin screen: scan button, score, findings grouped by category with Google policy links and fix steps.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen.
 */
class MCCS_Admin {

	const SHOW_PER_RULE = 50;

	/**
	 * Severity labels.
	 *
	 * @return array<string, string>
	 */
	public static function severity_labels() {
		return array(
			'error'   => __( 'Error', 'tanglement-merchant-compliance-checker' ),
			'warning' => __( 'Warning', 'tanglement-merchant-compliance-checker' ),
			'info'    => __( 'Needs review', 'tanglement-merchant-compliance-checker' ),
		);
	}

	/**
	 * Page.
	 */
	public static function render() {
		if ( ! current_user_can( MCCS_Plugin::CAP ) ) {
			return;
		}
		$last  = MCCS_Scanner::last();
		$state = MCCS_Scanner::state();
		echo '<div class="wrap mccs">';
		echo '<h1>' . esc_html__( 'Merchant Center Compliance Scan', 'tanglement-merchant-compliance-checker' ) . '</h1>';
		echo '<p class="mccs-intro">' . esc_html__( 'Checks your store against Google Merchant Center requirements. Each finding links to the Google policy it comes from. A clean scan lowers your risk; it cannot guarantee approval.', 'tanglement-merchant-compliance-checker' ) . '</p>';
		self::message();
		self::review_prompt();
		self::scan_form( $state );
		if ( $last ) {
			self::summary( $last );
			self::results( $last );
		} else {
			echo '<p>' . esc_html__( 'No scan yet. Run your first scan; it reads your settings, pages and products and changes nothing.', 'tanglement-merchant-compliance-checker' ) . '</p>';
		}
		do_action( 'mccs_admin_after_results', $last );
		if ( ! MCCS_Plugin::pro_active() ) {
			self::upsell();
		}
		echo '</div>';
	}

	/**
	 * Result notice from a redirect.
	 */
	private static function message() {
		$msg = isset( $_GET['mccs_msg'] ) ? sanitize_key( wp_unslash( $_GET['mccs_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$n   = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$map = array(
			'scanned'    => array( 'success', __( 'Scan complete.', 'tanglement-merchant-compliance-checker' ) ),
			'fixed'      => array( 'success', __( 'Fix applied and re-checked.', 'tanglement-merchant-compliance-checker' ) ),
			'fix_failed' => array( 'error', __( 'The fix could not be applied.', 'tanglement-merchant-compliance-checker' ) ),
			/* translators: %d: number of products fixed */
			'fixed_all'  => array( 'success', sprintf( _n( '%d item fixed and re-checked.', '%d items fixed and re-checked.', $n, 'tanglement-merchant-compliance-checker' ), $n ) ),
		);
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
		}
	}

	/**
	 * One-time review request.
	 */
	public static function review_prompt() {
		if ( ! MCCS_Plugin::should_ask_review() ) {
			return;
		}
		$base = wp_nonce_url( admin_url( 'admin-post.php?action=mccs_review' ), 'mccs_review' );
		echo '<div class="mccs-review"><p>';
		echo esc_html__( 'You have run several scans. If this scanner helped you get or stay approved in Merchant Center, a short review on WordPress.org helps other store owners find it.', 'tanglement-merchant-compliance-checker' );
		echo '</p><p>';
		printf( '<a class="button button-primary" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a> ', esc_url( add_query_arg( 'choice', 'rate', $base ) ), esc_html__( 'Leave a review', 'tanglement-merchant-compliance-checker' ) );
		printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( add_query_arg( 'choice', 'dismiss', $base ) ), esc_html__( 'No thanks', 'tanglement-merchant-compliance-checker' ) );
		echo '</p></div>';
	}

	/**
	 * Scan button, or progress if a scan is under way.
	 *
	 * @param array<string, mixed>|null $state In-progress state.
	 */
	private static function scan_form( $state ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mccs-scan">';
		echo '<input type="hidden" name="action" value="mccs_scan">';
		wp_nonce_field( 'mccs_scan' );
		if ( $state ) {
			echo '<input type="hidden" name="continue" value="1">';
			/* translators: 1: products scanned, 2: total products */
			echo '<p>' . esc_html( sprintf( __( 'A scan is in progress: %1$d of %2$d products checked.', 'tanglement-merchant-compliance-checker' ), (int) $state['offset'], (int) $state['total'] ) ) . '</p>';
			if ( isset( $_GET['mccs_scanning'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; the continue URL carries its own nonce.
				echo '<meta http-equiv="refresh" content="1;url=' . esc_url( MCCS_Plugin::continue_url() ) . '">';
				echo '<p class="description">' . esc_html__( 'The scan continues automatically. Keep this page open.', 'tanglement-merchant-compliance-checker' ) . '</p>';
			}
			submit_button( __( 'Continue scan', 'tanglement-merchant-compliance-checker' ), 'primary', 'submit', false );
		} else {
			submit_button( __( 'Scan store now', 'tanglement-merchant-compliance-checker' ), 'primary', 'submit', false );
		}
		echo '</form>';
	}

	/**
	 * Score and counts.
	 *
	 * @param array<string, mixed> $last Result.
	 */
	private static function summary( array $last ) {
		$sev    = MCCS_Scanner::severity_counts( $last );
		$labels = self::severity_labels();
		$score  = (int) $last['score'];
		$band   = $score >= 90 ? 'good' : ( $score >= 70 ? 'fair' : 'poor' );
		echo '<div class="mccs-summary">';
		echo '<div class="mccs-score mccs-' . esc_attr( $band ) . '"><span>' . esc_html( (string) $score ) . '</span>/100</div>';
		echo '<ul class="mccs-counts">';
		foreach ( $sev as $key => $count ) {
			echo '<li class="mccs-sev-' . esc_attr( $key ) . '"><strong>' . esc_html( number_format_i18n( $count ) ) . '</strong> ' . esc_html( $labels[ $key ] ) . '</li>';
		}
		echo '</ul><p class="description">';
		/* translators: 1: number of products, 2: date and time */
		echo esc_html( sprintf( __( '%1$s products checked. Last scan: %2$s.', 'tanglement-merchant-compliance-checker' ), number_format_i18n( (int) $last['scanned'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['finished'] ) ) );
		echo '</p>';
		$history = array_slice( MCCS_Scanner::history(), -6 );
		if ( count( $history ) > 1 ) {
			$scores = array();
			foreach ( $history as $h ) {
				$scores[] = (string) (int) $h['score'];
			}
			/* translators: %s: list of scores, oldest first */
			echo '<p class="description">' . esc_html( sprintf( __( 'Recent scores: %s', 'tanglement-merchant-compliance-checker' ), implode( ' → ', $scores ) ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Findings by category, then passed checks.
	 *
	 * @param array<string, mixed> $last Result.
	 */
	private static function results( array $last ) {
		$rules  = MCCS_Rules::all();
		$counts = isset( $last['counts'] ) ? $last['counts'] : array();
		$byrule = array();
		foreach ( $last['issues'] as $issue ) {
			$byrule[ $issue['rule'] ][] = $issue;
		}
		$passed = array();
		foreach ( MCCS_Rules::categories() as $cat => $cat_label ) {
			$failing = array();
			foreach ( $rules as $rule ) {
				if ( $rule['category'] !== $cat || ! in_array( $rule['id'], $last['rules'], true ) ) {
					continue;
				}
				if ( empty( $byrule[ $rule['id'] ] ) ) {
					$passed[] = $rule;
					continue;
				}
				$failing[] = $rule;
			}
			if ( ! $failing ) {
				continue;
			}
			echo '<h2 class="mccs-cat">' . esc_html( $cat_label ) . '</h2>';
			foreach ( $failing as $rule ) {
				$total = isset( $counts[ $rule['id'] ] ) ? (int) $counts[ $rule['id'] ] : count( $byrule[ $rule['id'] ] );
				self::rule_block( $rule, $byrule[ $rule['id'] ], $total );
			}
		}
		if ( $passed ) {
			/* translators: %d: number of checks */
			echo '<details class="mccs-passed"><summary>' . esc_html( sprintf( _n( '%d check passed', '%d checks passed', count( $passed ), 'tanglement-merchant-compliance-checker' ), count( $passed ) ) ) . '</summary><ul>';
			foreach ( $passed as $rule ) {
				echo '<li>' . esc_html( $rule['title'] ) . '</li>';
			}
			echo '</ul></details>';
		}
	}

	/**
	 * One failing rule.
	 *
	 * @param array<string, mixed>             $rule   Rule.
	 * @param array<int, array<string, mixed>> $issues Issues.
	 * @param int                              $total  Total findings, including any beyond the stored cap.
	 */
	private static function rule_block( array $rule, array $issues, $total ) {
		$labels   = self::severity_labels();
		$severity = $rule['severity'];
		$all_info = ! array_filter(
			$issues,
			function ( $i ) {
				return 'info' !== $i['severity'];
			}
		);
		if ( $all_info ) {
			$severity = 'info';
		}
		$fixable = MCCS_Fixers::available( $rule );
		echo '<div class="mccs-rule mccs-sev-' . esc_attr( $severity ) . '" id="mccs-' . esc_attr( $rule['id'] ) . '">';
		echo '<h3><span class="mccs-badge">' . esc_html( $labels[ $severity ] ) . '</span> ' . esc_html( $rule['title'] ) . ' <span class="mccs-n">(' . esc_html( number_format_i18n( $total ) ) . ')</span></h3>';
		if ( $rule['fix'] ) {
			echo '<p class="mccs-fix"><strong>' . esc_html__( 'How to fix:', 'tanglement-merchant-compliance-checker' ) . '</strong> ' . esc_html( $rule['fix'] ) . '</p>';
		}
		$url = MCCS_Policies::url( $rule['policy'] );
		if ( $url ) {
			echo '<p class="mccs-policy">' . esc_html__( 'Google policy:', 'tanglement-merchant-compliance-checker' ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( MCCS_Policies::title( $rule['policy'] ) ) . '</a></p>';
		}
		if ( $fixable && 'store' === $rule['scope'] ) {
			$fix = wp_nonce_url( admin_url( 'admin-post.php?action=mccs_fix&rule=' . rawurlencode( $rule['id'] ) . '&object=0' ), 'mccs_fix_' . $rule['id'] . '_0' );
			echo '<p><a class="button" href="' . esc_url( $fix ) . '">' . esc_html__( 'Fix', 'tanglement-merchant-compliance-checker' ) . '</a></p>';
		} elseif ( $fixable && count( $issues ) > 1 ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mccs_fix_all&rule=' . rawurlencode( $rule['id'] ) ), 'mccs_fix_all_' . $rule['id'] ) ) . '">' . esc_html__( 'Fix all', 'tanglement-merchant-compliance-checker' ) . '</a></p>';
		} elseif ( ! $fixable && ! empty( $rule['fixer'] ) && ! MCCS_Plugin::pro_active() ) {
			echo '<p class="mccs-pro-note">' . esc_html__( 'Pro can fix this in one click.', 'tanglement-merchant-compliance-checker' ) . '</p>';
		}
		echo '<ul class="mccs-items">';
		foreach ( array_slice( $issues, 0, self::SHOW_PER_RULE ) as $issue ) {
			echo '<li>';
			$oid = (int) $issue['object_id'];
			if ( $oid && get_post( $oid ) ) {
				$edit = get_edit_post_link( $oid, 'raw' );
				echo '<a href="' . esc_url( (string) $edit ) . '">' . esc_html( get_the_title( $oid ) ) . '</a>: ';
			}
			echo esc_html( $issue['detail'] );
			if ( $fixable && 'product' === $rule['scope'] ) {
				$fix = wp_nonce_url( admin_url( 'admin-post.php?action=mccs_fix&rule=' . rawurlencode( $rule['id'] ) . '&object=' . $oid ), 'mccs_fix_' . $rule['id'] . '_' . $oid );
				echo ' <a class="button button-small" href="' . esc_url( $fix ) . '">' . esc_html__( 'Fix', 'tanglement-merchant-compliance-checker' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
		if ( $total > self::SHOW_PER_RULE ) {
			/* translators: %d: number of hidden findings */
			echo '<p class="description">' . esc_html( sprintf( __( 'and %d more.', 'tanglement-merchant-compliance-checker' ), $total - self::SHOW_PER_RULE ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * What Pro adds. Shown on this page only.
	 */
	private static function upsell() {
		echo '<div class="mccs-upsell"><h2>' . esc_html__( 'Compliance Checker for Google Merchant Center Pro', 'tanglement-merchant-compliance-checker' ) . '</h2>';
		echo '<p>' . esc_html__( 'Every check above stays free. Pro adds:', 'tanglement-merchant-compliance-checker' ) . '</p><ul>';
		echo '<li>' . esc_html__( 'Scheduled rescans with email alerts when something new goes wrong.', 'tanglement-merchant-compliance-checker' ) . '</li>';
		echo '<li>' . esc_html__( 'A policy-page generator: shipping, returns, refund and contact pages written from your store settings.', 'tanglement-merchant-compliance-checker' ) . '</li>';
		echo '<li>' . esc_html__( 'An appeal pack for suspended accounts: a Merchant Center re-review checklist and an evidence export of what you fixed.', 'tanglement-merchant-compliance-checker' ) . '</li>';
		echo '<li>' . esc_html__( 'Already suspended? A one-time Rescue Pass gives 30 days of Pro.', 'tanglement-merchant-compliance-checker' ) . '</li>';
		echo '</ul>';
		$url = MCCS_Plugin::pro_url();
		if ( $url ) {
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Pro', 'tanglement-merchant-compliance-checker' ) . '</a></p>';
		}
		echo '</div>';
	}
}
