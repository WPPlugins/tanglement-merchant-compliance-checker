<?php
/**
 * Wiring: admin menu, admin-post handlers, review request.
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap.
 */
class MCCS_Plugin {

	const SLUG             = 'mccs';
	const CAP              = 'manage_woocommerce';
	const REVIEW_OPTION    = 'mccs_review_prompt';
	const REVIEW_AFTER     = 2;
	const REVIEW_URL       = 'https://wordpress.org/support/plugin/tanglement-merchant-compliance-checker/reviews/#new-post';
	const PRO_URL          = '';
	const BATCH            = 50;
	const REQUEST_BUDGET_S = 15;

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_mccs_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_mccs_fix', array( __CLASS__, 'handle_fix' ) );
		add_action( 'admin_post_mccs_fix_all', array( __CLASS__, 'handle_fix_all' ) );
		add_action( 'admin_post_mccs_review', array( __CLASS__, 'handle_review' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MCCS_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compat' ) );
	}

	/**
	 * Declare HPOS compatibility (the scanner reads products only, never orders).
	 */
	public static function declare_compat() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MCCS_FILE, true );
		}
	}

	/**
	 * Admin page URL.
	 *
	 * @param array<string, mixed> $args Extra query args.
	 * @return string
	 */
	public static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Where to buy Pro, or '' until a checkout URL is configured.
	 *
	 * @return string
	 */
	public static function pro_url() {
		return (string) apply_filters( 'mccs_pro_url', self::PRO_URL );
	}

	/**
	 * Whether Pro is installed and licensed.
	 *
	 * @return bool
	 */
	public static function pro_active() {
		return (bool) apply_filters( 'mccs_pro_active', false );
	}

	/**
	 * Submenu under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Merchant Center Compliance Scan', 'tanglement-merchant-compliance-checker' ),
			__( 'Merchant Center Scan', 'tanglement-merchant-compliance-checker' ),
			self::CAP,
			self::SLUG,
			array( 'MCCS_Admin', 'render' )
		);
	}

	/**
	 * Stylesheet on this plugin's page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'mccs-admin', MCCS_URL . 'assets/admin.css', array(), MCCS_VERSION );
	}

	/**
	 * "Scan now" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Scan now', 'tanglement-merchant-compliance-checker' ) . '</a>' );
		return $links;
	}

	/**
	 * Run scan batches until done or the request budget is spent.
	 *
	 * @param bool $resume Continue an existing scan.
	 * @return bool Done.
	 */
	public static function scan_request( $resume ) {
		if ( ! $resume || ! MCCS_Scanner::state() ) {
			MCCS_Scanner::start();
		}
		$t0 = microtime( true );
		do {
			$done = MCCS_Scanner::step( self::BATCH );
		} while ( ! $done && microtime( true ) - $t0 < self::REQUEST_BUDGET_S );
		return $done;
	}

	/**
	 * Admin-post: start or continue a scan.
	 */
	public static function handle_scan() {
		self::guard( 'mccs_scan' );
		$resume = isset( $_REQUEST['continue'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		if ( self::scan_request( $resume ) ) {
			self::redirect( self::page_url( array( 'mccs_msg' => 'scanned' ) ) );
		}
		self::redirect( self::page_url( array( 'mccs_scanning' => 1 ) ) );
	}

	/**
	 * URL that runs the next part of a scan in progress. The admin page follows it with a refresh, not a chain of
	 * redirects, because browsers stop after about 20 redirects and a large catalogue needs more requests than that.
	 *
	 * @return string
	 */
	public static function continue_url() {
		return add_query_arg(
			array(
				'action'   => 'mccs_scan',
				'continue' => 1,
				'_wpnonce' => wp_create_nonce( 'mccs_scan' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Admin-post: one-click fix for one finding.
	 */
	public static function handle_fix() {
		$rule   = isset( $_REQUEST['rule'] ) ? sanitize_key( wp_unslash( $_REQUEST['rule'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		$object = isset( $_REQUEST['object'] ) ? absint( $_REQUEST['object'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		self::guard( 'mccs_fix_' . $rule . '_' . $object );
		$r = MCCS_Fixers::apply( $rule, $object );
		if ( $r['ok'] && $r['redirect'] ) {
			self::redirect( $r['redirect'] );
		}
		self::redirect( self::page_url( array( 'mccs_msg' => $r['ok'] ? 'fixed' : 'fix_failed' ) ) );
	}

	/**
	 * Admin-post: fix every finding of a rule.
	 */
	public static function handle_fix_all() {
		$rule = isset( $_REQUEST['rule'] ) ? sanitize_key( wp_unslash( $_REQUEST['rule'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		self::guard( 'mccs_fix_all_' . $rule );
		$r = MCCS_Fixers::apply_all( $rule );
		self::redirect(
			self::page_url(
				array(
					'mccs_msg' => 'fixed_all',
					'n'        => $r['fixed'],
				)
			)
		);
	}

	/**
	 * Whether to show the one-time review request: after a few completed scans, until answered.
	 *
	 * @return bool
	 */
	public static function should_ask_review() {
		return current_user_can( self::CAP )
			&& false === get_option( self::REVIEW_OPTION, false )
			&& count( MCCS_Scanner::history() ) >= self::REVIEW_AFTER;
	}

	/**
	 * Store the review choice; the request never shows again either way.
	 *
	 * @param string $choice rate|dismiss.
	 * @return string Where to send the admin.
	 */
	public static function record_review_choice( $choice ) {
		$rated = 'rate' === $choice;
		update_option( self::REVIEW_OPTION, $rated ? 'rated' : 'dismissed', false );
		return $rated ? self::REVIEW_URL : self::page_url();
	}

	/**
	 * Admin-post: review buttons.
	 */
	public static function handle_review() {
		self::guard( 'mccs_review' );
		$choice = isset( $_REQUEST['choice'] ) ? sanitize_key( wp_unslash( $_REQUEST['choice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		$url    = self::record_review_choice( $choice );
		if ( self::REVIEW_URL === $url ) {
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL.
			exit;
		}
		self::redirect( $url );
	}

	/**
	 * Capability and nonce check.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tanglement-merchant-compliance-checker' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect and stop.
	 *
	 * @param string $url URL.
	 */
	private static function redirect( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
