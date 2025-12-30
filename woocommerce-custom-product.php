<?php
/**
 * Plugin Name: WooCommerce Custom Product Image Upload
 * Description: Allows customers to upload custom images for products and attaches them to cart, orders, emails, and backend.
 * Requires Plugins: woocommerce
 * Author: Meet Raj
 * Author URI: https://meetraj093.wordpress.com/
 * Version: 1.0.0
 * License: GPL2 or later
 * Text Domain: woocommerce-custom-product
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Check WooCommerce dependency
 */
add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="error"><p><strong>' .
                esc_html__( 'WooCommerce Custom Product Image Upload requires WooCommerce.', 'woocommerce-custom-product' ) .
                '</strong></p></div>';
        } );
    }
});

class WC_Custom_Product_Image_Upload {

    public function __construct() {
        add_action( 'woocommerce_before_add_to_cart_button', [ $this, 'upload_field' ] );
        add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'validate_upload' ], 10, 3 );
        add_filter( 'woocommerce_add_cart_item_data', [ $this, 'save_to_cart' ], 10, 2 );
        add_filter( 'woocommerce_get_item_data', [ $this, 'display_cart_images' ], 10, 2 );
        add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'add_to_order' ], 10, 4 );
        add_action( 'woocommerce_admin_order_data_after_order_details', [ $this, 'admin_order_images' ] );
        add_filter( 'woocommerce_email_attachments', [ $this, 'email_attachments' ], 10, 3 );
    }

    /* =============================
     * FRONTEND FIELD + NONCE
     * ============================= */
    public function upload_field() {
        wp_nonce_field( 'wc_cpiu_upload', 'wc_cpiu_nonce' );
        ?>
        <div class="wc-custom-image-upload">
            <label>
                <strong><?php esc_html_e( 'Upload Image(s) *', 'woocommerce-custom-product' ); ?></strong>
            </label>
            <input type="file"
                   name="custom_product_images[]"
                   multiple
                   accept="image/jpeg,image/png,image/gif" />
            <small><?php esc_html_e( 'JPEG, PNG, GIF only', 'woocommerce-custom-product' ); ?></small>
        </div>
        <?php
    }

    /* =============================
     * VALIDATION
     * ============================= */
    public function validate_upload( $passed, $product_id, $qty ) {

        if (
            ! isset( $_POST['wc_cpiu_nonce'] ) ||
            ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wc_cpiu_nonce'] ) ), 'wc_cpiu_upload' )
        ) {
            wc_add_notice( __( 'Security check failed.', 'woocommerce-custom-product' ), 'error' );
            return false;
        }

        if (
            empty( $_FILES['custom_product_images'] ) ||
            empty( $_FILES['custom_product_images']['name'] ) ||
            empty( $_FILES['custom_product_images']['name'][0] )
        ) {
            wc_add_notice( __( 'Please upload at least one image.', 'woocommerce-custom-product' ), 'error' );
            return false;
        }

        $allowed_types = [ 'image/jpeg', 'image/png', 'image/gif' ];

        if ( isset( $_FILES['custom_product_images']['type'] ) ) {
            foreach ( $_FILES['custom_product_images']['type'] as $type ) {
                if ( ! in_array( sanitize_mime_type( $type ), $allowed_types, true ) ) {
                    wc_add_notice( __( 'Only JPEG, PNG and GIF images are allowed.', 'woocommerce-custom-product' ), 'error' );
                    return false;
                }
            }
        }

        return $passed;
    }

    /* =============================
     * SAVE TO CART
     * ============================= */
    public function save_to_cart( $cart_item_data, $product_id ) {

        if ( empty( $_FILES['custom_product_images']['name'][0] ) ) {
            return $cart_item_data;
        }

        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $uploaded_images = [];
        $files           = $_FILES['custom_product_images'];

        foreach ( $files['name'] as $key => $name ) {

            if ( empty( $name ) ) {
                continue;
            }

            $file = [
                'name'     => sanitize_file_name( $files['name'][ $key ] ),
                'type'     => sanitize_mime_type( $files['type'][ $key ] ),
                'tmp_name' => $files['tmp_name'][ $key ],
                'error'    => (int) $files['error'][ $key ],
                'size'     => (int) $files['size'][ $key ],
            ];

            $upload = wp_handle_upload(
                $file,
                [
                    'test_form' => false,
                    'mimes'     => [
                        'jpg|jpeg' => 'image/jpeg',
                        'png'      => 'image/png',
                        'gif'      => 'image/gif',
                    ],
                ]
            );

            if ( isset( $upload['url'] ) ) {
                $uploaded_images[] = esc_url_raw( $upload['url'] );
            }
        }

        if ( $uploaded_images ) {
            $cart_item_data['custom_images'] = $uploaded_images;
            $cart_item_data['unique_key']    = md5( wp_json_encode( $uploaded_images ) . time() );
        }

        return $cart_item_data;
    }

    /* =============================
     * DISPLAY IN CART / CHECKOUT
     * ============================= */
    public function display_cart_images( $item_data, $cart_item ) {

        if ( empty( $cart_item['custom_images'] ) ) {
            return $item_data;
        }

        foreach ( $cart_item['custom_images'] as $index => $img ) {
            $item_data[] = [
                'name'  => sprintf( esc_html__( 'Uploaded Image %d', 'woocommerce-custom-product' ), $index + 1 ),
                'value' => '<img class="wc-custom-uploaded-image" src="' . esc_url( $img ) . '" />',
            ];
        }

        return $item_data;
    }

    /* =============================
     * SAVE TO ORDER
     * ============================= */
    public function add_to_order( $item, $cart_item_key, $values, $order ) {
        if ( ! empty( $values['custom_images'] ) ) {
            $item->add_meta_data( 'Custom Images', $values['custom_images'], true );
        }
    }

    /* =============================
     * ADMIN ORDER VIEW
     * ============================= */
    public function admin_order_images( $order ) {

        echo '<h3>' . esc_html__( 'Custom Uploaded Images', 'woocommerce-custom-product' ) . '</h3>';

        foreach ( $order->get_items() as $item ) {
            $images = $item->get_meta( 'Custom Images' );

            if ( ! empty( $images ) ) {
                foreach ( $images as $img ) {
                    echo '<img src="' . esc_url( $img ) . '" style="width:100px;margin:5px;" />';
                }
            }
        }
    }

    

    /* =============================
     * EMAIL ATTACHMENTS
     * ============================= */
    public function email_attachments( $attachments, $email_id, $order ) {

        if ( ! is_a( $order, 'WC_Order' ) ) {
            return $attachments;
        }

        $upload_dir = wp_upload_dir();

        foreach ( $order->get_items() as $item ) {
            $images = $item->get_meta( 'Custom Images' );

            if ( empty( $images ) ) {
                continue;
            }

            foreach ( $images as $img ) {
                $relative = str_replace( $upload_dir['baseurl'], '', $img );
                $path     = $upload_dir['basedir'] . $relative;

                if ( file_exists( $path ) ) {
                    $attachments[] = $path;
                }
            }
        }

        return $attachments;
    }
}

new WC_Custom_Product_Image_Upload();
