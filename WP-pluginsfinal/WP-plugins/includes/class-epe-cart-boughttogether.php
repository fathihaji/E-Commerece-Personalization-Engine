<?php
namespace Smackcoders\EPE;

class Cartbought {
    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_init', [$this, 'initialize_hooks']);
        add_action('template_redirect', [$this, 'force_display_on_cart']);
        add_action('update_recommendations_hourly', [$this, 'update_recommendations_cron']);

        if (!wp_next_scheduled('update_recommendations_hourly')) {
            wp_schedule_event(time(), 'hourly', 'update_recommendations_hourly');
        }
        add_action('init', [$this, 'populate_recommendations_from_past_orders']);

    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function initialize_hooks() {
        add_action('woocommerce_thankyou', [$this, 'log_purchase_interaction']);
        add_action('wp_head', [$this, 'custom_inline_css']);
        add_action('woocommerce_thankyou', function($order_id) {
            error_log('woocommerce_thankyou hook triggered for Order ID: ' . $order_id);
        });
        
        add_action('wp_footer', function() {
            if (is_cart()) {
                $this->display_recommendations_in_cart();
            }
        });
    }

    public function force_display_on_cart() {
        if (is_cart()) {
            add_action('woocommerce_cart_collaterals', [$this, 'display_recommendations_in_cart'], 15);
        }
    }

    public function log_purchase_interaction($order_id) {
        if (get_option('selected_cart_page_feature') !== 'cart_frequently_bought_together') {
            return;
        }
        
        error_log('log_purchase_interaction triggered for Order ID: ' . $order_id);

        global $wpdb;
        $table_interactions = $wpdb->prefix . 'ecom_personalization_interactions';
        $table_recommendations = $wpdb->prefix . 'ecom_personalization_recommendations';

        $order = wc_get_order($order_id);
        if (!$order) {
            error_log("Order not found for ID: " . $order_id);
            return;
        }
            
        $user_id = $order->get_user_id() ?: 0;
        $product_ids = [];
        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
            $product_ids[] = $product_id;
            error_log("Logging purchase interaction for Product ID: $product_id, User ID: $user_id");
            
            $wpdb->insert($table_interactions, [
                'user_id'    => $user_id,
                'product_id' => $product_id,
                'event_type' => 'purchase',
                'event_time' => current_time('mysql')
            ]);
            if (!empty($wpdb->last_error)) {
                error_log("DB Insert Error (interactions): " . $wpdb->last_error);
            }
        }

        if (count($product_ids) > 1) {
            foreach ($product_ids as $product_id) {
                $related_products = array_diff($product_ids, [$product_id]);
                foreach ($related_products as $recommended_id) {
                    $existing_score = $wpdb->get_var($wpdb->prepare(
                        "SELECT score FROM $table_recommendations WHERE product_id = %d AND recommended_product_id = %d",
                        $product_id, $recommended_id
                    ));
    
                    if ($existing_score !== null) {
                        $wpdb->update(
                            $table_recommendations,
                            ['score' => $existing_score + 1],
                            ['product_id' => $product_id, 'recommended_product_id' => $recommended_id]
                        );
                    } else {
                        $wpdb->insert(
                            $table_recommendations,
                            ['product_id' => $product_id, 'recommended_product_id' => $recommended_id, 'score' => 1]
                        );
                    }
                }
            }
        }
        if (!empty($wpdb->last_error)) {
            error_log("DB Insert Error (recommendations): " . $wpdb->last_error);
        }
    }

    public function display_recommendations_in_cart() {
        if (get_option('selected_cart_page_feature') !== 'cart_frequently_bought_together' || !is_cart()) {
            return;
        }
        error_log('display_recommendations_in_cart called');
        global $wpdb;
        $table_recommendations = $wpdb->prefix . 'ecom_personalization_recommendations';
        $cart = WC()->cart->get_cart();
        $cart_product_ids = array_map(fn($item) => $item['product_id'], $cart);
    
        $structured_data = [];
        $displayed_products = []; // Track displayed product IDs to ensure uniqueness
    
        foreach ($cart_product_ids as $cart_product_id) {
            $results = $wpdb->get_results($wpdb->prepare(
                "SELECT recommended_product_id, score FROM $table_recommendations WHERE product_id = %d ORDER BY score DESC LIMIT 5",
                $cart_product_id
            ));
    
            foreach ($results as $row) {
                $recommended_product_id = $row->recommended_product_id;
    
                // Check if this product was already displayed
                if (isset($displayed_products[$recommended_product_id])) {
                    continue;
                }
    
                $product = wc_get_product($recommended_product_id);
                if ($product) {
                    $displayed_products[$recommended_product_id] = true; 
                    $structured_data[] = [
                        'id'         => $recommended_product_id,
                        'name'       => $product->get_name(),
                        'permalink'  => get_permalink($recommended_product_id),
                        'thumbnail'  => get_the_post_thumbnail_url($recommended_product_id, 'thumbnail'),
                        'score'      => $row->score,
                    ];
                }
            }
        }
    
        $this->save_recommendations_to_json($structured_data);
    
        if (empty($structured_data)) return;
    
        echo '<div class="fbt-products"><h3>Recommended for You</h3><ul>';
        foreach ($structured_data as $rec) {
            echo '<li style="text-align: center;">';
            echo '<a href="' . esc_url($rec['permalink']) . '"><img src="' . esc_url($rec['thumbnail']) . '" alt="' . esc_attr($rec['name']) . '"></a><br>';
            echo '<a href="' . esc_url($rec['permalink']) . '">' . esc_html($rec['name']) . '</a>';
            echo '</li>';
        }
        echo '</ul></div>';
    }
    
    
    private function save_recommendations_to_json($data) {
        $json_dir = WP_CONTENT_DIR . '/cart/bought_together/';
    
        if (!file_exists($json_dir)) {
            if (!wp_mkdir_p($json_dir)) {
                error_log("Failed to create directory: " . $json_dir);
                return;
            }
        }
    
        $json_file = $json_dir . 'bought_together.json';
    
        $json_data = json_encode($data, JSON_PRETTY_PRINT);
        if ($json_data === false) {
            error_log('json_encode error: ' . json_last_error_msg());
        }
        if (file_put_contents($json_file, $json_data) === false) {
            error_log("Failed to write JSON file: " . $json_file);
        } else {
            error_log("Recommendations JSON saved to $json_file");
        }
    }


    public function populate_recommendations_from_past_orders() {
        if (get_option('selected_cart_page_feature') !== 'cart_frequently_bought_together') {
            return;
        }
        global $wpdb;
        $table_recommendations = $wpdb->prefix . 'ecom_personalization_recommendations';
        
        $orders = wc_get_orders(['limit' => -1, 'status' => ['completed', 'processing']]);
        foreach ($orders as $order) {
            $product_ids = [];
            foreach ($order->get_items() as $item) {
                $product_ids[] = $item->get_product_id();
            }
            
            if (count($product_ids) > 1) {
                foreach ($product_ids as $product_id) {
                    $related_products = array_diff($product_ids, [$product_id]);
                    foreach ($related_products as $recommended_id) {
                        $existing_score = $wpdb->get_var($wpdb->prepare(
                            "SELECT score FROM $table_recommendations WHERE product_id = %d AND recommended_product_id = %d",
                            $product_id, $recommended_id
                        ));
    
                        if ($existing_score !== null) {
                            $wpdb->update(
                                $table_recommendations,
                                ['score' => $existing_score + 1],
                                ['product_id' => $product_id, 'recommended_product_id' => $recommended_id]
                            );
                        } else {
                            $wpdb->insert(
                                $table_recommendations,
                                ['product_id' => $product_id, 'recommended_product_id' => $recommended_id, 'score' => 1]
                            );
                        }
                    }
                }
            }
        }
    }

    public function update_recommendations_cron() {
        global $wpdb;
        $table_recommendations = $wpdb->prefix . 'ecom_personalization_recommendations';
        $wpdb->query("DELETE FROM $table_recommendations WHERE score < 1");
    }


    public function custom_inline_css() {
        echo '<style>
    .fbt-products {
        margin-top: 20px;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 10px;
        background: #f9f9f9;
    }
    .fbt-products h3 {
        font-size: 1.5em;
        margin-bottom: 15px;
        text-align:center;
    }
    .fbt-products ul {
        list-style: none;
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        padding: 0;
        justify-content: center;
    }
    .fbt-products li {
        text-align: center;
        max-width: 120px;
    }
    .fbt-products li a {
        text-decoration: none;
        color: #333;
        font-weight: bold;
        display: block;
        margin-top: 8px;
    }
    .fbt-products li img {
        width: 100px;
        height: auto;
        border-radius: 5px;
        transition: transform 0.3s ease-in-out;
    }
    .fbt-products li img:hover {
        transform: scale(1.1);
    }
          </style>';
    }
}

Cartbought::get_instance();
