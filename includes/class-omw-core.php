<?php
namespace OMW;
/**
 * @link       
 * @since      1.0.0
 *
 * @package    Wordpress
 * @subpackage Order Merger for WooCommerce\core
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Core {

    /**
     * Singleton instance.
     *
     * @var Core|null
     */
    private static $instance = null;

    /**
     * Main plugin instance indicator.
     */
    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Core constructor.
     */
    private function __construct() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', [ $this, 'missing_woocommerce_notice' ] );
            return;
        }

        $this->boot_autoloader();
        $this->init_components();
    }

    /**
     * Boot up the custom autoloader.
     */
    private function boot_autoloader() {
        require_once OMW_PATH . 'includes/class-omw-autoload.php';
        OMW_Autoload::register();
    }

    /**
     * Initialize plugin components (Admin, Checkout, Core Logic).
     */
    private function init_components() {
        if ( is_admin() ) {
            new \OMW\Admin\Admin_Settings();
        }

        new \OMW\Frontend\Checkout_Handler();
        new \OMW\Order_Processor();
    }

    /**
     * Render admin notice if WooCommerce is missing.
     */
    public function missing_woocommerce_notice() {
        ?>
        <div class="notice notice-error is-dismissible">
            <p>
                <strong><?php esc_html_e( 'Order Merger for WooCommerce:', 'omfw' ); ?></strong> 
                <?php esc_html_e( 'This plugin requires WooCommerce to be installed and active.', 'omfw' ); ?>
            </p>
        </div>
        <?php
    }
}