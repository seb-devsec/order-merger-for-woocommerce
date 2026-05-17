<?php
/**
 * Plugin Name: Order Merger for WooCommerce
 * Plugin URI:  https://trifectamarketing.pl
 * Description: Automatically or semi-automatically merges consecutive processing orders from the same customer to optimize shipping costs and logistics.
 * Version:     1.0.0
 * Author:      Sebastian Szydłowski
 * Author URI:  https://trifectamarketing.pl
 * Text Domain: omfw
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * WC requires at least: 7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}


define( 'OMW_VERSION', '1.0.0' );
define( 'OMW_FILE', __FILE__ );
define( 'OMW_PATH', plugin_dir_path( __FILE__ ) );
define( 'OMW_URL', plugin_dir_url( __FILE__ ) );


function run_order_merger_for_woocommerce() {
    require_once OMW_PATH . 'includes/class-omw-core.php';
    \OMW\Core::instance();
}

add_action( 'plugins_loaded', 'run_order_merger_for_woocommerce' );


add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );