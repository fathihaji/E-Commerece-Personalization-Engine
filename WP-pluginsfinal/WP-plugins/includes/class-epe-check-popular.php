<?php

namespace Smackcoders\EPE;

class CheckoutMostPopular {

    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_review_order_before_submit', [$this, 'display_most_popular_products_checkout']);
        add_action('wp_head', [$this, 'custom_inline_css']);
        add_action('wp_footer', function() {
            if (is_checkout()) {
                $this->display_most_popular_products_checkout();
            }
        });

        // adding the cron ....
        add_action('init', [$this, 'schedule_popular_products_update']);
        add_action('update_popular_products', [$this, 'store_most_popular_products']);
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function schedule_popular_products_update() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_most_popular') {
            return;
        }
        error_log('cronss');
        if (!wp_next_scheduled('update_popular_products')) {
            wp_schedule_event(time(), 'hourly', 'update_popular_products');
        }
    }

    public function store_most_popular_products() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_most_popular') {
            return;
        }

        error_log('Running: store_most_popular_products()');

        global $wpdb;

        $popular_products = $wpdb->get_results("
            SELECT product_id, COUNT(*) as total_count 
            FROM {$wpdb->prefix}ecom_personalization_interactions
            WHERE event_type IN ('purchase', 'add_to_cart', 'view')
            GROUP BY product_id
            ORDER BY total_count DESC
            LIMIT 5
        ");

        if (empty($popular_products)) {
            error_log('No popular products found.');
            return;
        }

        $popular_products_data = [];
        foreach ($popular_products as $product) {
            $product_id = $product->product_id;
            $score = intval($product->total_count);

            $wpdb->query($wpdb->prepare("
                INSERT INTO {$wpdb->prefix}ecom_personalization_recommendations (product_id, recommended_product_id, score)
                VALUES (%d, %d, %d)
                ON DUPLICATE KEY UPDATE score = VALUES(score)
            ", $product_id, $product_id, $score));

            $product_obj = wc_get_product($product_id);
            if ($product_obj) {
                $popular_products_data[$product_id] = [ 
                    'product_id' => $product_id,
                    'name'       => $product_obj->get_name(),
                    'image'      => wp_get_attachment_url($product_obj->get_image_id()),
                    'url'        => get_permalink($product_id),
                    'score'      => $score
                ];
            }
        }
        
        $this->store_checkout_history($popular_products_data);
        
    }

    public function store_checkout_history($checkout_products_data) {
        error_log('hlo');
        $upload_dir = WP_CONTENT_DIR . '/checkout/most_popular';
    
        // Ensure the directory exists
        if (!file_exists($upload_dir)) {
            if (!wp_mkdir_p($upload_dir)) {
                error_log('Failed to create directory: ' . $upload_dir);
                return;
            }
        } else {
            error_log('Directory exists: ' . $upload_dir);
        }
    
        $file_path = $upload_dir . '/checkout_history.json';
    
        // Read existing data if the file exists
        $existing_data = [];
        if (file_exists($file_path)) {
            $json_content = file_get_contents($file_path);
            if ($json_content === false) {
                error_log("Failed to read existing JSON file: $file_path");
            } else {
                $existing_data = json_decode($json_content, true) ?? [];
            }
        }
    
        // Append new checkout session with timestamp
        $new_entry = [
            'timestamp' => current_time('mysql'),
            'products'  => array_values($checkout_products_data) // FIX: Corrected variable name
        ];
    
        $existing_data[] = $new_entry;
    
        // Save updated data
        $json_data = json_encode($existing_data, JSON_PRETTY_PRINT);
        if ($json_data === false) {
            error_log('JSON encoding failed: ' . json_last_error_msg());
            return;
        }
    
        if (file_put_contents($file_path, $json_data) === false) {
            error_log('Failed to write JSON file: ' . $file_path);
        } else {
            error_log('Checkout history updated successfully in: ' . $file_path);
        }
    }
    
    
    public function display_most_popular_products_checkout() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_most_popular') {
            return;
        }

        global $wpdb;
        $popular_products = $wpdb->get_results("
            SELECT DISTINCT recommended_product_id, MAX(score) as score 
            FROM {$wpdb->prefix}ecom_personalization_recommendations
            GROUP BY recommended_product_id
            ORDER BY score DESC
            LIMIT 5
        ");

        if (empty($popular_products)) {
            return;
        }

        echo '<div class="checkout-popular-products">';
        echo '<h3>Most Popular Products</h3><ul>';

        $displayed_products = [];
        foreach ($popular_products as $product) {
            $product_id = $product->recommended_product_id;

            if (in_array($product_id, $displayed_products)) {
                continue; 
            }

            $product_obj = wc_get_product($product_id);
            if ($product_obj) {
                echo '<li>';
                echo '<a href="' . get_permalink($product_id) . '">';
                echo $product_obj->get_image();
                echo '<span>' . esc_html($product_obj->get_name()) . '</span>';
                echo '</a>';
                echo '</li>';

                $displayed_products[] = $product_id;
            }
        }

        echo '</ul></div>';
    }

    public function custom_inline_css() {
        echo '<style>
            .checkout-popular-products {
                margin-top: 20px;
                padding: 15px;
                background: #f9f9f9;
                border-radius: 5px;
                border: 1px solid #ddd;
            }
            .checkout-popular-products h3 {
                text-align: center;
                font-size: 20px;
                font-weight: bold;
            }
            .checkout-popular-products ul {
                display: flex;
                flex-wrap: wrap;
                gap: 15px;
                justify-content: center;
                list-style: none;
                padding: 0;
                margin: 0;
            }
            .checkout-popular-products li {
                display: flex;
                flex-direction: column;
                align-items: center;
                text-align: center;
                background: white;
                padding: 10px;
                border-radius: 5px;
                border: 1px solid #ddd;
                width: 150px;
                transition: transform 0.2s;
            }
            .checkout-popular-products li:hover {
                transform: scale(1.05);
            }
            .checkout-popular-products img {
                width: 80px;
                height: 80px;
                object-fit: cover;
                border-radius: 5px;
            }
            .checkout-popular-products a {
                text-decoration: none;
                color: #333;
                font-size: 14px;
                font-weight: bold;
                margin-top: 8px;
            }
            .checkout-popular-products a:hover {
                color: #0073aa;
            }
        </style>';
    }

}

