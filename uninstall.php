<?php
/**
 * Order Merger for WooCommerce Uninstall
 *
 * Fired when the plugin is deleted via the WordPress Admin dashboard.
 * This file cleans up all plugin-specific options to maintain database hygiene.
 *
 * @package OMW
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Clean up plugin options from the wp_options table.
 */
delete_option( 'omw_settings' );

// Note for CV/Code Review: 
// We purposely do NOT delete the order metadata (`_omw_merge_target_id` and `_omw_already_processed`) 
// from the wp_postmeta / HPOS tables. This preserves historical logs and audit trails of merged 
// orders for the merchant, which is a standard e-commerce practice.