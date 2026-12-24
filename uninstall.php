<?php
/**
 * Remove scan results and settings.
 *
 * @package MCCS
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'mccs_scan_state', 'mccs_last_scan', 'mccs_scan_history', 'mccs_review_prompt' ) as $mccs_option ) {
	delete_option( $mccs_option );
}
