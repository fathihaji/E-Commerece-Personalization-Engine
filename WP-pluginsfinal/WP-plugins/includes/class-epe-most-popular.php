<?php

namespace Smackcoders\EPE;

use WP_Query; 

class MostPopular {
    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_after_shop_loop', array($this, 'display_most_popular_products'));
        add_action('wp_head', [$this, 'custom_inline_css']);
        if (!wp_next_scheduled('update_most_popular_products_event')) {
            wp_schedule_event(time(), 'hourly', 'update_most_popular_products_event');
        }
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function display_most_popular_products() {
        if (get_option('selected_product_page_feature') !== 'most_popular') {
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'most_popular_products';

        $products = $wpdb->get_results("SELECT product_id, product_name, sales_count 
        FROM $table_name 
        WHERE product_id IN (
            SELECT ID FROM {$wpdb->posts} 
            WHERE post_status = 'publish'
        )
        ORDER BY sales_count DESC LIMIT 5");

        if (empty($products)) {
            echo '<p>No popular products found.</p>';
            return;
        }

        echo '<div class="most-popular-products"><h2>Most Popular Products</h2><ul class="products">';

        foreach ($products as $product) {
            $wc_product = wc_get_product($product->product_id);
            if (!$wc_product || get_post_meta($product->product_id, '_stock_status', true) !== 'instock') {
                continue; 
            }

            echo '<li class="product">';
            echo '<a href="' . esc_url(get_permalink($wc_product->get_id())) . '">';
            echo $wc_product->get_image(); 
            echo '<h2 class="woocommerce-loop-product__title">' . esc_html($wc_product->get_name()) . '</h2>';
            echo '</a>';
            echo '<span class="price">' . $wc_product->get_price_html() . '</span>';
            echo '<p class="sales-count">Total Sales: ' . esc_html($product->sales_count) . '</p>'; 
            echo '</li>';
        }

        echo '</ul></div>';
        wp_reset_postdata();

        $this->store_most_popular_products_json($products);
    }

    private function store_most_popular_products_json($products) {
        if (get_option('selected_product_page_feature') !== 'most_popular') {
            return;
        }
        if (empty($products)) {
            error_log('No products found for JSON storage.');
            return;
        }
    
        $json_dir = WP_CONTENT_DIR . '/products/most_popular/';
    
        if (!file_exists($json_dir)) {
            wp_mkdir_p($json_dir);
        }
    
        $json_file = $json_dir . "popular_history.json";
    
        $existing_data = [];
        if (file_exists($json_file)) {
            $json_content = file_get_contents($json_file);
            $existing_data = json_decode($json_content, true);
            if (!is_array($existing_data)) {
                $existing_data = [];
            }
        }
    
        $timestamp = current_time('mysql');
        foreach ($products as &$product) {
            $product->timestamp = $timestamp;
            $existing_data[] = (array) $product;
        }
    
        file_put_contents($json_file, json_encode($existing_data, JSON_PRETTY_PRINT));
    }
    

    public function store_user_interaction($user_id, $product_id, $event_type) {
        if (get_option('selected_product_page_feature') !== 'most_popular') {
            return;
        }
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';

        // Ensure valid event type
        $valid_events = ['view', 'click', 'add_to_cart', 'purchase'];
        if (!in_array($event_type, $valid_events)) {
            return false;
        }

        $user_id = $user_id ? intval($user_id) : -1;

        $result = $wpdb->insert(
            $table_name,
            [
                'user_id'    => $user_id,
                'product_id' => $product_id,
                'event_type' => $event_type,
                'event_time' => current_time('mysql')
            ],
            ['%d', '%d', '%s', '%s']
        );

        if ($wpdb->last_error) {
            error_log("[ERROR] Failed to store interaction: " . $wpdb->last_error);
        }
        if ($result === false) {
            error_log("[ERROR] Insert failed: " . $wpdb->last_error);
        } else {
            error_log("[SUCCESS] Insert worked!");
        }
        $this->update_product_score($product_id);
        $this->store_product_recommendations($user_id, $recommended_product_id, $score);
    }

    private function update_product_score($product_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_recommendations';
        $interaction_table = $wpdb->prefix . 'ecom_personalization_interactions';

        $score = $wpdb->get_var($wpdb->prepare("SELECT SUM(
                CASE 
                    WHEN event_type = 'view' THEN 0.1
                    WHEN event_type = 'click' THEN 0.3
                    WHEN event_type = 'add_to_cart' THEN 0.6
                    WHEN event_type = 'purchase' THEN 1.0
                END
            ) AS total_score FROM $interaction_table WHERE product_id = %d", $product_id));

        $wpdb->replace(
            $table_name,
            [
                'product_id' => (int) $product_id,
                'score'      => (float) ($score ?: 0),
                'created_at' => current_time('mysql')
            ],
            ['%d', '%f', '%s']
        );
    }


    public function store_product_recommendations($user_id, $recommended_product_id, $score) {
        if (get_option('selected_product_page_feature') !== 'most_popular') {
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_recommendations';

        $result = $wpdb->replace(
            $table_name,
            [
                'user_id' => (int) $user_id,
                'recommended_product_id' => (int) $recommended_product_id,
                'score' => (float) $score,
                'created_at' => current_time('mysql')
            ],
            ['%d', '%d', '%f', '%s']
        );

        if ($wpdb->last_error) {
            error_log("[ERROR] Failed to store recommendation: " . $wpdb->last_error);
        }

        if ($result === false) {
            error_log("[ERROR] Insert failed: " . $wpdb->last_error);
        } else {
            error_log("[SUCCESS] Recommendation stored for User: $user_id, Product: $recommended_product_id, Score: $score");
        }
    }


    public function get_recommendations_for_user($user_id) {
        if (get_option('selected_product_page_feature') !== 'most_popular') {
            return;
        }
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_recommendations';

        return $wpdb->get_results($wpdb->prepare("
            SELECT recommended_product_id, score FROM $table_name 
            WHERE user_id = %d 
            ORDER BY score DESC LIMIT 5",
            $user_id
        ));
    }

    function custom_inline_css() {
        echo '<style>
        .most-popular-products {
            margin: 40px auto;
            padding: 20px;
            max-width: 1200px;
            text-align: center;
        }

        .most-popular-products h2 {
            font-size: 24px;
            margin-bottom: 20px;
            text-align: center;
        }

        .most-popular-products ul.products {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 20px;
            list-style: none;
            padding: 0;
            margin: 0 auto;
        }

        .most-popular-products ul.products li.product {
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            transition: box-shadow 0.3s ease;
            width: 220px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        .most-popular-products ul.products li.product:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        .most-popular-products .woocommerce-loop-product__title {
            font-size: 18px;
            margin: 10px 0;
            color: #333;
        }

        .most-popular-products .price {
            display: block;
            font-size: 16px;
            color: #007cba;
            margin-bottom: 8px;
        }

        .most-popular-products .sales-count {
            font-size: 14px;
            color: #555;
        }

         </style>';
    }

}


