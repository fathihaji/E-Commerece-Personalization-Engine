<?php

namespace Smackcoders\EPE;

class CheckoutRecently {

    private static $instance = null;

    private function __construct() {
        add_action('template_redirect', [$this, 'force_display_on_checkout']);
        add_action('wp_head', [$this, 'custom_inline_css']);
        add_action('init', [$this, 'handle_ecom_logging_redirect']);
        add_action('wp_footer', function() {
            if (is_checkout()) {
                self::get_instance()->display_recently_viewed_products_checkout();
            }
        });
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function force_display_on_checkout() {
        if (is_checkout()) {
            add_action('woocommerce_before_checkout_form', [$this, 'display_recently_viewed_products_checkout']);
        }
    }

    public function display_recently_viewed_products_checkout() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_recently_viewed') {
            return;
        }
        error_log("display the  recently viewed products....");
        
        global $wpdb;
    
        $user_id = get_current_user_id();
        if (!$user_id) {
            return; 
        }
    
        $recently_viewed = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT product_id FROM {$wpdb->prefix}ecom_personalization_interactions 
             WHERE user_id = %d AND event_type = 'view' 
             ORDER BY event_time DESC 
             LIMIT 10", 
            $user_id
        ));
    
        $recently_viewed = array_slice(array_unique($recently_viewed), 0, 5);
    

        if (!empty($recently_viewed)) {

            $this->store_recently_viewed_in_file($recently_viewed);

            echo '<div class="woocommerce-recently-viewed-products"><h3>Recently Viewed Products</h3><ul class="products">';
    
            foreach ($recently_viewed as $product_id) {
                $product = wc_get_product($product_id);
                if ($product) {
                    echo '<li class="product">
                            <a href="' . get_permalink($product_id) . '">
                                ' . $product->get_image() . '
                                <h2>' . $product->get_name() . '</h2>
                                <span class="price">' . $product->get_price_html() . '</span>
                            </a>
                          </li>';
                }
            }
    
            echo '</ul></div>';
        } 
    }

    private function store_recently_viewed_in_file($recently_viewed) {
        if (empty($recently_viewed)) {
            return;
        }
    
        $upload_dir = WP_CONTENT_DIR . '/checkout/recently_viewed/';
        if (!file_exists($upload_dir)) {
            wp_mkdir_p($upload_dir);
        }
    
        $file_path = $upload_dir . 'checkout_history.json';
    
        $existing_data = [];
        if (file_exists($file_path)) {
            $json_content = file_get_contents($file_path);
            $existing_data = json_decode($json_content, true);
            if (!is_array($existing_data)) {
                $existing_data = []; 
            }
        }
    
        $timestamp = current_time('mysql');
        $new_entry = [
            'timestamp' => $timestamp,
            'products' => [],
        ];
    
        foreach ($recently_viewed as $product_id) {
            $product = wc_get_product($product_id);
            if ($product) {
                $new_entry['products'][] = [
                    'id' => $product_id,
                    'name' => $product->get_name(),
                    'price' => $product->get_price(),
                    'image' => wp_get_attachment_url($product->get_image_id()),
                    'url' => get_permalink($product_id),
                ];
            }
        }
    
        $existing_data[] = $new_entry;
    
        file_put_contents($file_path, json_encode($existing_data, JSON_PRETTY_PRINT));
    }
    
    public function handle_ecom_logging_redirect() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_recently_viewed') {
            return;
        }

        if (isset($_GET['ecom_log'], $_GET['product_id'], $_GET['redirect_to']) && !empty($_GET['ecom_log'])) {
            global $wpdb;
            $user_id    = get_current_user_id();
            $product_id = intval($_GET['product_id']);
            $event_type = sanitize_text_field($_GET['ecom_log']);
            $redirect_to = urldecode($_GET['redirect_to']);

            $allowed_events = ['view', 'click', 'add_to_cart', 'purchase'];
            if (!in_array($event_type, $allowed_events)) {
                wp_safe_redirect(home_url());
                exit;
            }

            $table = $wpdb->prefix . 'ecom_personalization_interactions';
            $wpdb->insert(
                $table,
                [
                    'user_id'    => $user_id,
                    'product_id' => $product_id,
                    'event_type' => $event_type,
                    'event_time' => current_time('mysql') 
                ],
                ['%d', '%d', '%s', '%s']
            );

            wp_safe_redirect($redirect_to);
            exit;
        }
    }

    public function custom_inline_css() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_recently_viewed') {
            return;
        }
        echo '<style>
        .woocommerce-recently-viewed-products {
            display: flex !important;
            flex-wrap: wrap !important;
            gap: 20px !important;
            justify-content: center !important;
            margin-top: 20px; /* Adds spacing above */
        }

        .woocommerce-recently-viewed-products h3 {
            width: 100%;
            text-align: center;
            font-size: 23px;
            margin-bottom: 15px;
        }
        
        .woocommerce-recently-viewed-products h2 {
            width: 100%;
            text-align: center;
            font-size: 17px;
            margin-bottom: 15px;
        }

        .woocommerce-recently-viewed-products ul.products {
            display: flex;
            flex-wrap: wrap;
            list-style: none;
            padding: 0;
            justify-content: center;
        }

        .woocommerce-recently-viewed-products li.product {
            list-style-type: none;
            text-align: center;
            max-width: 200px;
            margin: 10px;
            border: 1px solid #ddd;
            padding: 10px;
            border-radius: 8px;
            background: #fff;
            box-shadow: 2px 2px 10px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .woocommerce-recently-viewed-products li.product:hover {
            transform: scale(1.05);
        }

        .woocommerce-recently-viewed-products li a {
            display: block;
            text-decoration: none;
            color: inherit;
        }

        .woocommerce-recently-viewed-products li img {
            width: 100%;
            height: auto;
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .woocommerce-recently-viewed-products li a:hover {
            opacity: 0.8;
        }

        .woocommerce-recently-viewed-products .price {
            font-size: 15px;
            font-weight: bold;
            color: #333;
        }

        </style>';
    }
}
