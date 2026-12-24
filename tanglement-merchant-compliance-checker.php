<?php
/**
 * Plugin Name:       Tanglement Compliance Checker for Google Merchant Center
 * Description:       Scan your WooCommerce store against Google Merchant Center requirements before Google does: policy pages, contact details, HTTPS, product identifiers, images, titles, price and stock, structured data and JavaScript-loaded prices. Every check is free, and every finding links to the Google policy it comes from.
 * Version:           0.2.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Marc Bittner
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tanglement-merchant-compliance-checker
 * WC requires at least: 9.0
 * WC tested up to:   11.1
 *
 * @package MCCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MCCS_VERSION', '0.2.0' );
define( 'MCCS_FILE', __FILE__ );
define( 'MCCS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCCS_URL', plugin_dir_url( __FILE__ ) );

require_once MCCS_DIR . 'includes/class-mccs-policies.php';
require_once MCCS_DIR . 'includes/class-mccs-identifiers.php';
require_once MCCS_DIR . 'includes/class-mccs-text.php';
require_once MCCS_DIR . 'includes/class-mccs-pages.php';
require_once MCCS_DIR . 'includes/class-mccs-structured-data.php';
require_once MCCS_DIR . 'includes/class-mccs-store-checks.php';
require_once MCCS_DIR . 'includes/class-mccs-product-checks.php';
require_once MCCS_DIR . 'includes/class-mccs-rules.php';
require_once MCCS_DIR . 'includes/class-mccs-scanner.php';
require_once MCCS_DIR . 'includes/class-mccs-fixers.php';
require_once MCCS_DIR . 'includes/class-mccs-admin.php';
require_once MCCS_DIR . 'includes/class-mccs-plugin.php';

MCCS_Plugin::boot();
