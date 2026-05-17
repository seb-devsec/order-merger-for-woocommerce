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


class OMW_Autoload {

    public static function register() {
        spl_autoload_register( [ __CLASS__, 'autoload' ] );
    }

    /**
     * Autoload classes based on namespace.
     *
     * @param string $class_name Class name to load.
     */
    public static function autoload( $class_name ) {
        $namespace_root = 'OMW\\';
        $base_dir       = OMW_PATH . 'includes/';

        if ( strpos( $class_name, $namespace_root ) !== 0 ) {
            return;
        }

        $relative_class = substr( $class_name, strlen( $namespace_root ) );
        $path_parts     = explode( '\\', $relative_class );

        $class_file = 'class-omw-' . str_replace( '_', '-', strtolower( array_pop( $path_parts ) ) ) . '.php';
        $sub_path   = implode( DIRECTORY_SEPARATOR, $path_parts );

        $full_path = $base_dir . ( $sub_path ? $sub_path . DIRECTORY_SEPARATOR : '' ) . $class_file;

        if ( file_exists( $full_path ) ) {
            require_once $full_path;
        }
    }
}