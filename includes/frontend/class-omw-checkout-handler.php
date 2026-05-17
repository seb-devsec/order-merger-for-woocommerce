<?php
namespace OMW\Frontend;
/**
 * @link       
 * @since      1.0.0
 *
 * @package    Wordpress
 * @subpackage Order Merger for WooCommerce\frontend
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Checkout_Handler {

    /**
     * Settings option name.
     */
    private $option_name = 'omw_settings';

    /**
     * Constructor.
     */
    public function __construct() {
        // Render the merge checkbox in checkout
        add_action( 'woocommerce_review_order_before_submit', [ $this, 'display_merge_checkout_option' ] );

        // Handle AJAX checkout update to save checkbox state in session
        add_action( 'woocommerce_checkout_update_order_review', [ $this, 'save_merge_state_to_session' ] );

        // Modify shipping rates dynamically based on checkout choice
        add_filter( 'woocommerce_package_rates', [ $this, 'apply_free_shipping_for_merge' ], 100, 2 );
    }

    /**
     * Display the merge option checkbox at checkout if conditions are met.
     */
    public function display_merge_checkout_option() {
        $options = get_option( $this->option_name );
        
        if ( empty( $options['enabled'] ) || $options['enabled'] !== 'yes' ) {
            return;
        }

        if ( empty( $options['mode'] ) || $options['mode'] !== 'semi' ) {
            return;
        }

        if ( ! is_user_logged_in() ) {
            return;
        }

        // Find eligible recent order
        $recent_order = $this->get_recent_mergeable_order();
        if ( ! $recent_order ) {
            return;
        }

        // Prepare message
       $default_msg = __( 'We found your recent order #{order_id}! Would you like to combine these items into that shipment and save on shipping costs?', 'omfw' );
        $message_template = ! empty( $options['checkout_message'] ) ? $options['checkout_message'] : $default_msg;
        $final_message = str_replace( '{order_id}', $recent_order->get_id(), $message_template );

        // Check current session state to keep checkbox checked/unchecked during AJAX reloads
        $checked_state = WC()->session->get( 'omw_merge_orders' ) ? 'checked="checked"' : '';

        // Render HTML Notice & Checkbox
        ?>
        <div class="omw-merge-notice-container" style="background: #f7f9fa; border-left: 4px solid #007cba; padding: 15px; margin-bottom: 20px; border-radius: 4px;">
            <p style="margin: 0 0 10px 0; font-weight: 500; color: #1d2327;">
                <span class="dashicons dashicons-text-page" style="vertical-align: middle; margin-right: 5px;"></span>
                <?php echo esc_html( $final_message ); ?>
            </p>
            <label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox" style="display: block; cursor: pointer;">
                <input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="omw_merge_checkbox" id="omw_merge_checkbox" value="1" <?php echo $checked_state; ?> />
                <span style="font-weight: normal; font-size: 14px; color: #50575e;">
                    <?php esc_html_e( 'Yes, merge with my previous order (Shipping address will match order #', 'omfw' ); echo $recent_order->get_id(); ?>)
                </span>
            </label>
        </div>

        <script type="text/javascript">
            jQuery(document).ready(function($) {
                // Trigger checkout update when user clicks the checkbox to recalculate shipping costs
                $(document).on('change', '#omw_merge_checkbox', function() {
                    $('body').trigger('update_checkout');
                });
            });
        </script>
        <?php
    }

    /**
     * Intercept AJAX request from checkout to store checkbox state in WooCommerce session.
     */
    public function save_merge_state_to_session( $post_data ) {
        parse_str( $post_data, $results );
        
        if ( isset( $results['omw_merge_checkbox'] ) && $results['omw_merge_checkbox'] == '1' ) {
            WC()->session->set( 'omw_merge_orders', true );
        } else {
            WC()->session->set( 'omw_merge_orders', false );
        }
    }

    /**
     * If user wants to merge, alter shipping rates to 0 (Free Shipping workaround)
     */
    public function apply_free_shipping_for_merge( $rates, $package ) {
        if ( is_admin() && ! wp_doing_ajax() ) {
            return $rates;
        }

        // If checkbox is not ticked in session, return normal rates
        if ( ! WC()->session || ! WC()->session->get( 'omw_merge_orders' ) ) {
            return $rates;
        }

        // Loop through all calculated rates and set their cost to 0
        foreach ( $rates as $rate_id => $rate ) {
            $rates[$rate_id]->cost = 0;
            // Zero taxes for shipping as well
            if ( isset( $rates[$rate_id]->taxes ) && is_array( $rates[$rate_id]->taxes ) ) {
                foreach ( $rates[$rate_id]->taxes as $tax_id => $tax_cost ) {
                    $rates[$rate_id]->taxes[$tax_id] = 0;
                }
            }
            // Label modification to reflect merging
            $rates[$rate_id]->label .= ' (' . __( 'Merged Delivery', 'omfw' ) . ')';
        }

        return $rates;
    }

    /**
     * Helper: Fetch the latest order from the current user eligible for merging.
     */
    private function get_recent_mergeable_order() {
        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            return false;
        }

        $options = get_option( $this->option_name );
        $time_buffer_minutes = isset( $options['time_window'] ) ? absint( $options['time_window'] ) : 60;

        // Query last processing order for this user
        $orders = wc_get_orders( [
            'customer_id' => $user_id,
            'status'      => 'processing',
            'limit'       => 1,
            'orderby'     => 'date',
            'order'       => 'DESC',
        ] );

        if ( empty( $orders ) ) {
            return false;
        }

        $last_order = $orders[0];

        // Safe check for Shipping Label Protection
        if ( isset( $options['skip_if_shipped'] ) && $options['skip_if_shipped'] === 'yes' ) {
            // Check standard tracking/shipment meta keys used by popular plugins (e.g., apaczka, flexible shipping, etc.)
            $has_tracking = $last_order->get_meta( '_tracking_number' ) || 
                            $last_order->get_meta( '_apaczka_shipment_id' ) || 
                            $last_order->get_meta( '_paczkomaty_shipment_id' );

            if ( $has_tracking ) {
                return false;
            }
        }

        // Calculate time boundary
        $order_timestamp = $last_order->get_date_created()->getTimestamp();
        $current_timestamp = current_time( 'timestamp', true ); // UTC timestamp
        $time_diff_minutes = ( $current_timestamp - $order_timestamp ) / 60;

        if ( $time_diff_minutes > $time_buffer_minutes ) {
            return false;
        }

        return $last_order;
    }
}