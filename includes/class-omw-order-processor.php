<?php
namespace OMW;
/**
 * @link       
 * @since      1.0.0
 *
 * @package    Wordpress
 * @subpackage Order Merger for WooCommerce
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Order_Processor {

    /**
     * Settings option name.
     */
    private $option_name = 'omw_settings';

    /**
     * Constructor.
     */
    public function __construct() {
        // Step 1: Save merge target ID to order metadata during checkout creation
        add_action( 'woocommerce_checkout_create_order', [ $this, 'save_merge_metadata' ], 10, 2 );

        // Step 2: Perform the actual merging process when the order hits 'processing' status
        add_action( 'woocommerce_order_status_processing', [ $this, 'process_order_merge' ], 10, 1 );
    }

    /**
     * Look at the session and save the target order ID into the new order's meta.
     * This acts as a permanent record before the payment gateway redirect.
     *
     * @param \WC_Order $order New order object.
     * @param array     $data  Posted checkout data.
     */
    public function save_merge_metadata( $order, $data ) {
        $options = get_option( $this->option_name );
        if ( empty( $options['enabled'] ) || $options['enabled'] !== 'yes' ) {
            return;
        }

        // Only for semi-automatic mode where user explicitly consents
        if ( isset( $options['mode'] ) && $options['mode'] === 'semi' ) {
            if ( WC()->session && WC()->session->get( 'omw_merge_orders' ) ) {
                $target_order = $this->find_eligible_order_for_user( get_current_user_id() );
                if ( $target_order ) {
                    $order->update_meta_data( '_omw_merge_target_id', $target_order->get_id() );
                }
            }
        }
    }

    /**
     * The core logic engine. Merges items, recalculates weight, and voids the duplicate order.
     *
     * @param int $order_id The ID of the newly paid/processing order.
     */
    public function process_order_merge( $order_id ) {
        $options = get_option( $this->option_name );
        if ( empty( $options['enabled'] ) || $options['enabled'] !== 'yes' ) {
            return;
        }

        $new_order = wc_get_order( $order_id );
        if ( ! $new_order || $new_order->get_meta( '_omw_already_processed' ) ) {
            return;
        }

        $target_order_id = null;
        $mode = isset( $options['mode'] ) ? $options['mode'] : 'semi';

        if ( $mode === 'semi' ) {
            // Read the saved metadata intent
            $target_order_id = $new_order->get_meta( '_omw_merge_target_id' );
        } else {
            // Automatic mode: scan on the fly based on billing email/user ID
            $customer_id = $new_order->get_customer_id();
            $target_order = $this->find_eligible_order_for_user( $customer_id, $new_order );
            if ( $target_order ) {
                $target_order_id = $target_order->get_id();
            }
        }

        if ( ! $target_order_id ) {
            return;
        }

        $old_order = wc_get_order( $target_order_id );
        if ( ! $old_order || $old_order->get_status() !== 'processing' ) {
            return;
        }

        // Double check shipping label protection just before heavy operations
        if ( isset( $options['skip_if_shipped'] ) && $options['skip_if_shipped'] === 'yes' ) {
            $has_tracking = $old_order->get_meta( '_tracking_number' ) || 
                            $old_order->get_meta( '_apaczka_shipment_id' ) || 
                            $old_order->get_meta( '_paczkomaty_shipment_id' );
            if ( $has_tracking ) {
                $new_order->add_order_note( __( 'OMFW Notice: Merge skipped because the target order already has a generated shipping label.', 'omfw' ) );
                return;
            }
        }

        // Prevent infinite loops or double triggers
        $new_order->update_meta_data( '_omw_already_processed', 'yes' );
        $new_order->save();

        // --- THE MERGE OPERATION ---
        
        // 1. Copy items from new order to old order
        foreach ( $new_order->get_items() as $item_id => $item ) {
            $product_id   = $item->get_product_id();
            $variation_id = $item->get_variation_id();
            $quantity     = $item->get_quantity();
            
            // Check if product variation already exists in the target order to consolidate quantities
            $existing_item_id = $this->find_existing_product_in_order( $old_order, $product_id, $variation_id );
            
            if ( $existing_item_id ) {
                $old_items = $old_order->get_items();
                $old_items[$existing_item_id]->set_quantity( $old_items[$existing_item_id]->get_quantity() + $quantity );
            } else {
                $old_order->add_product( 
                    wc_get_product( $variation_id ? $variation_id : $product_id ), 
                    $quantity, 
                    [ 'variation' => $item->get_changes()['variation'] ?? [] ] 
                );
            }
        }

        // 2. Recalculate totals and taxes on the primary order natively
        $old_order->calculate_totals();
        
        // 3. Add system logs/notes to both orders for customer service visibility
        $old_order->add_order_note( 
            sprintf( __( 'Order #%d was successfully merged into this shipment. Items consolidated and totals recalculated.', 'omfw' ), $new_order->get_id() ) 
        );
        
        $old_order->save();

        // 4. Void the duplicate secondary order using native cancelled status
        $new_order->update_status( 
            'cancelled', 
            sprintf( __( 'Order automatically cancelled and merged into order #%d.', 'omfw' ), $old_order->get_id() ) 
        );
    }

    /**
     * Helper: Scan database for a mergeable target order.
     */
    private function find_eligible_order_for_user( $user_id, $current_order = null ) {
        if ( ! $user_id && $current_order ) {
            // If guest checkout, try to look up via billing email
            $billing_email = $current_order->get_billing_email();
            if ( ! $billing_email ) return false;
            
            $orders = wc_get_orders( [
                'billing_email' => $billing_email,
                'status'        => 'processing',
                'limit'         => 1,
                'orderby'       => 'date',
                'order'         => 'DESC',
            ] );
        } else {
            if ( ! $user_id ) return false;
            
            $orders = wc_get_orders( [
                'customer_id' => $user_id,
                'status'      => 'processing',
                'limit'       => 1,
                'orderby'     => 'date',
                'order'       => 'DESC',
            ] );
        }

        if ( empty( $orders ) ) {
            return false;
        }

        $target_order = $orders[0];

        // Ensure we don't try to merge an order with itself
        if ( $current_order && $target_order->get_id() === $current_order->get_id() ) {
            return false;
        }

        // Check time buffers
        $options = get_option( $this->option_name );
        $time_buffer_minutes = isset( $options['time_window'] ) ? absint( $options['time_window'] ) : 60;

        $order_timestamp = $target_order->get_date_created()->getTimestamp();
        $current_timestamp = current_time( 'timestamp', true );
        $time_diff_minutes = ( $current_timestamp - $order_timestamp ) / 60;

        if ( $time_diff_minutes > $time_buffer_minutes ) {
            return false;
        }

        return $target_order;
    }

    /**
     * Helper: Scan target order to check if a product is already inside to group quantities.
     */
    private function find_existing_product_in_order( $order, $product_id, $variation_id ) {
        foreach ( $order->get_items() as $item_id => $item ) {
            if ( $item->get_product_id() == $product_id && $item->get_variation_id() == $variation_id ) {
                return $item_id;
            }
        }
        return false;
    }
}