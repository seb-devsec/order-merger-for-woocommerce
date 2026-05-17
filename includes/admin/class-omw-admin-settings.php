<?php
namespace OMW\Admin;
/**
 * @link       
 * @since      1.0.0
 *
 * @package    Wordpress
 * @subpackage Order Merger for WooCommerce\admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Settings {

/**
     * Settings option group name.
     */
    private $option_group = 'omw_settings_group';

    /**
     * Settings option name in database.
     */
    private $option_name = 'omw_settings';

    /**
     * Constructor.
     */
    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_settings_menu' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
    }

    /**
     * Add sub-menu page under WooCommerce.
     */
    public function add_settings_menu() {
        add_submenu_page(
            'woocommerce',
            __( 'Order Merger Settings', 'omfw' ),
            __( 'Order Merger', 'omfw' ),
            'manage_woocommerce',
            'omw-settings',
            [ $this, 'render_settings_page' ]
        );
    }

    /**
     * Register settings, sections and fields.
     */
    public function register_settings() {
        register_setting( $this->option_group, $this->option_name, [ $this, 'sanitize_settings' ] );

        add_settings_section(
            'omw_main_section',
            __( 'Core Merger Configurations', 'omfw' ),
            [ $this, 'render_section_info' ],
            'omw-settings-admin'
        );

        add_settings_field(
            'enabled',
            __( 'Enable Order Merger', 'omfw' ),
            [ $this, 'render_enabled_field' ],
            'omw-settings-admin',
            'omw_main_section'
        );

        add_settings_field(
            'mode',
            __( 'Merging Mode', 'omfw' ),
            [ $this, 'render_mode_field' ],
            'omw-settings-admin',
            'omw_main_section'
        );

        add_settings_field(
            'time_window',
            __( 'Time Buffer (Minutes)', 'omfw' ),
            [ $this, 'render_time_window_field' ],
            'omw-settings-admin',
            'omw_main_section'
        );

        add_settings_field(
            'skip_if_shipped',
            __( 'Shipping Label Protection', 'omfw' ),
            [ $this, 'render_skip_if_shipped_field' ],
            'omw-settings-admin',
            'omw_main_section'
        );

        add_settings_field(
            'checkout_message',
            __( 'Checkout Notice Text', 'omfw' ),
            [ $this, 'render_checkout_message_field' ],
            'omw-settings-admin',
            'omw_main_section'
        );
    }

    /**
     * Render settings page HTML.
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Order Merger for WooCommerce', 'omfw' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( $this->option_group );
                do_settings_sections( 'omw-settings-admin' );
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function render_section_info() {
        esc_html_e( 'Configure how the system behaves when consecutive orders are detected from the same customer.', 'omfw' );
    }

    /**
     * Field Renderers
     */
    public function render_enabled_field() {
        $options = get_option( $this->option_name );
        $val = isset( $options['enabled'] ) ? $options['enabled'] : 'no';
        ?>
        <input type="checkbox" name="<?php echo esc_attr( $this->option_name . '[enabled]' ); ?>" value="yes" <?php checked( $val, 'yes' ); ?> />
        <span class="description"><?php esc_html_e( 'Activate automatic scanning and linking mechanisms.', 'omfw' ); ?></span>
        <?php
    }

    public function render_mode_field() {
        $options = get_option( $this->option_name );
        $val = isset( $options['mode'] ) ? $options['mode'] : 'semi';
        ?>
        <select name="<?php echo esc_attr( $this->option_name . '[mode]' ); ?>">
            <option value="auto" <?php selected( $val, 'auto' ); ?>><?php esc_html_e( 'Automatic (Force merge if addresses match)', 'omfw' ); ?></option>
            <option value="semi" <?php selected(selected( $val, 'semi' ) ); ?>><?php esc_html_e( 'Semi-Automatic (Ask customer at checkout)', 'omfw' ); ?></option>
        </select>
        <?php
    }

    public function render_time_window_field() {
        $options = get_option( $this->option_name );
        $val = isset( $options['time_window'] ) ? absint( $options['time_window'] ) : 60;
        ?>
        <input type="number" name="<?php echo esc_attr( $this->option_name . '[time_window]' ); ?>" value="<?php echo esc_attr( $val ); ?>" min="1" step="1" style="width: 80px;" />
        <span class="description"><?php esc_html_e( 'Maximum allowance time gap (in minutes) between orders to allow combination.', 'omfw' ); ?></span>
        <?php
    }

    public function render_skip_if_shipped_field() {
        $options = get_option( $this->option_name );
        $val = isset( $options['skip_if_shipped'] ) ? $options['skip_if_shipped'] : 'yes';
        ?>
        <input type="checkbox" name="<?php echo esc_attr( $this->option_name . '[skip_if_shipped]' ); ?>" value="yes" <?php checked( $val, 'yes' ); ?> />
        <span class="description"><?php esc_html_e( 'Do NOT merge if the first order already has an active tracking number or integration shipment ID.', 'omfw' ); ?></span>
        <?php
    }


    public function render_checkout_message_field() {
        $options = get_option( $this->option_name );
        $val = ( ! empty( $options['checkout_message'] ) ) ? $options['checkout_message'] : '';
        $placeholder = __( 'We found your recent order #{order_id}! Would you like to combine these items into that shipment and save on shipping costs?', 'omfw' );
        ?>
        <input type="text" name="<?php echo esc_attr( $this->option_name . '[checkout_message]' ); ?>" value="<?php echo esc_attr( $val ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" class="large-text" />
        <span class="description"><?php esc_html_e( 'Custom notification text for semi-automatic mode. Use {order_id} placeholder.', 'omfw' ); ?></span>
        <?php
    }


    /**
     * Sanitize and validate inputs.
     */
    public function sanitize_settings( $input ) {
        $sanitized = [];
        $sanitized['enabled']          = isset( $input['enabled'] ) ? 'yes' : 'no';
        $sanitized['mode']             = in_array( $input['mode'], [ 'auto', 'semi' ], true ) ? $input['mode'] : 'semi';
        $sanitized['time_window']      = isset( $input['time_window'] ) ? absint( $input['time_window'] ) : 60;
        $sanitized['skip_if_shipped']   = isset( $input['skip_if_shipped'] ) ? 'yes' : 'no';
        $sanitized['checkout_message'] = isset( $input['checkout_message'] ) ? sanitize_text_field( $input['checkout_message'] ) : '';

        return $sanitized;
    }
}