<?php

namespace Smackcoders\EPE;

class BoughtTogether {

    private static $instance = null;

    private function __construct() {
        remove_action('woocommerce_after_single_product_summary', [$this, 'display_bought_together_products'], 15);
        add_action('woocommerce_after_single_product_summary', [$this, 'display_bought_together_products'], 15);
        add_action('wp', [$this, 'schedule_bought_together_update']);
        add_action('update_bought_together_products_hourly', [$this, 'update_bought_together_products']);
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function display_bought_together_products() {
        if (get_option('selected_product_page_feature') !== 'frequently_bought_together') {
            return;
        }
        static $already_called = false;
        if ($already_called) return; 
        $already_called = true;

        global $product, $wpdb;

        if (is_product()) {
            $product_id = $product ? $product->get_id() : 0;
        } else {
            return;
        }

        if (!$product_id) {
            return;
        }

        $table_name = $wpdb->prefix . 'ecom_personalization_recommendations';

        $related_products = $wpdb->get_results($wpdb->prepare(
            "SELECT recommended_product_id FROM $table_name WHERE product_id = %d ORDER BY score DESC LIMIT 3",
            $product_id
        ));

        if (!empty($related_products)) {
            echo '<div class="bought-together">';
            echo '<h4>Frequently Bought Together</h4>';
            echo '<ul style="list-style: none; padding: 0; margin: 0;">';

            foreach ($related_products as $related) {
                $related_id = $related->recommended_product_id;
                $related_name = get_the_title($related_id);
                $product_link = get_permalink($related_id);
                $image_url = get_the_post_thumbnail_url($related_id, 'thumbnail') ?: wc_placeholder_img_src();

                echo '<li style="display: flex; align-items: center; margin-bottom: 8px;">';
                echo '<a href="' . esc_url($product_link) . '" style="display: flex; align-items: center; text-decoration: none;">';
                echo '<img src="' . esc_url($image_url) . '" alt="' . esc_attr($related_name) . '" style="width: 50px; height: 50px; margin-right: 10px; border-radius: 5px;">';
                echo '<span>' . esc_html($related_name) . '</span>';
                echo '</a>';
                echo '</li>';
            }

            echo '</ul>';
            echo '</div>';
        } else {
            echo '<p>No frequently bought products found.</p>';
        }

        $event_type = 'view'; 
        $user_id = get_current_user_id();
        $this->store_user_interaction($user_id, $product_id, $event_type);
    }

    public function store_user_interaction($user_id, $product_id, $event_type) {
        if (get_option('selected_product_page_feature') !== 'frequently_bought_together') {
            return;
        }
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';

        if (!$product_id || !is_numeric($product_id)) {
            error_log("[ERROR] Invalid product_id: " . $product_id);
            return false;
        }

        $valid_events = ['view', 'click', 'add_to_cart', 'purchase'];
        if (!in_array($event_type, $valid_events)) {
            error_log("[ERROR] Invalid event type: " . $event_type);
            return false;
        }

        $user_id = $user_id ? intval($user_id) : -1;

        $wpdb->insert(
            $table_name,
            [
                'user_id'    => $user_id,
                'product_id' => intval($product_id),
                'event_type' => sanitize_text_field($event_type),
                'event_time' => current_time('mysql')
            ],
            ['%d', '%d', '%s', '%s']
        );


        if ($wpdb->last_error) {
            error_log("[ERROR] Failed to store interaction: " . $wpdb->last_error);
        } else {
            error_log("[SUCCESS] Interaction stored - User: $user_id, Product: $product_id, Event: $event_type");
        }
    }

    public function update_bought_together_products() {
        if (get_option('selected_product_page_feature') !== 'frequently_bought_together') {
            return;
        }

        if (!class_exists('WooCommerce')) {
            error_log("[ERROR] WooCommerce is not active. Skipping update.");
            return;
        }

        global $wpdb;
        if (!function_exists('wc_get_orders')) {
            include_once WC_ABSPATH . 'includes/wc-order-functions.php';
        }

        $args = [
            'status' => 'completed',
            'limit'  => -1,
        ];
        $orders = wc_get_orders($args);
        if (!$orders) return;

        $product_combinations = [];

        foreach ($orders as $order) {
            $items = $order->get_items();
            $product_ids = [];

            foreach ($items as $item) {
                $product_ids[] = $item->get_product_id();
            }

            foreach ($product_ids as $product_id) {
                foreach ($product_ids as $related_id) {
                    if ($product_id != $related_id) {
                        $key = "{$product_id}_{$related_id}";
                        if (!isset($product_combinations[$key])) {
                            $product_combinations[$key] = 1;
                        } else {
                            $product_combinations[$key]++;
                        }
                    }
                }
            }
        }

        $recommendations_table = $wpdb->prefix . 'ecom_personalization_recommendations';
        $json_data = [];

        foreach ($product_combinations as $key => $count) {
            list($product_id, $related_id) = explode('_', $key);
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $recommendations_table WHERE product_id = %d AND recommended_product_id = %d",
                $product_id, $related_id
            ));

            if ($existing) {
                $wpdb->update(
                    $recommendations_table,
                    ['score' => $count],
                    ['id' => $existing],
                    ['%d'],
                    ['%d']
                );
            } else {
                $wpdb->insert(
                    $recommendations_table,
                    [
                        'product_id' => $product_id,
                        'recommended_product_id' => $related_id,
                        'score' => $count
                    ],
                    ['%d', '%d', '%d']
                );
            }

            $json_data[] = [
                'product_id' => (int) $product_id,
                'related_product_id' => (int) $related_id,
                'purchase_count' => $count
            ];
        }

        $this->save_bought_together_to_json($json_data);
    }

    private function save_bought_together_to_json($json_data) {
        $json_dir = WP_CONTENT_DIR . '/products/frequently_bought_together/';
        
        if (!file_exists($json_dir)) {
            if (!wp_mkdir_p($json_dir)) {
                error_log("[ERROR] Failed to create directory: " . $json_dir);
                return;
            } else {
                error_log("[SUCCESS] Directory created: " . $json_dir);
            }
        }
    
        $file_path = $json_dir . 'fbt_history.json';
    
        $existing_data = [];
        if (file_exists($file_path)) {
            $json_content = file_get_contents($file_path);
            $existing_data = json_decode($json_content, true);
            if (!is_array($existing_data)) {
                $existing_data = [];
            }
        }
    
        global $wpdb;
    
        foreach ($json_data as &$entry) {
            $product_id = $entry['product_id'];
            $related_id = $entry['related_product_id'];
            $purchase_count = $entry['purchase_count'];
            $timestamp = current_time('mysql');
    
            $product_details = $this->get_product_details($product_id);
            $related_product_details = $this->get_product_details($related_id);
    
            $existing_data[] = [
                'timestamp' => $timestamp,
                'product' => $product_details,
                'frequently_bought_together' => $related_product_details,
                'purchase_count' => $purchase_count
            ];
        }
    
        // Save the JSON file
        $result = file_put_contents($file_path, json_encode($existing_data, JSON_PRETTY_PRINT));
    
        if ($result === false) {
            error_log("[ERROR] Failed to write JSON file: " . $file_path);
        } else {
            error_log("[SUCCESS] JSON file written: " . $file_path);
        }
    }
    
    private function get_product_details($product_id) {
        $product = wc_get_product($product_id);
        if (!$product) return [];
    
        return [
            'id' => $product_id,
            'name' => $product->get_name(),
            'price' => $product->get_price(),
            'tags' => wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']),
            'categories' => wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names'])
        ];
    }
    

    public function schedule_bought_together_update() {
        if (!wp_next_scheduled('update_bought_together_products_hourly')) {
            wp_schedule_event(time(), 'hourly', 'update_bought_together_products_hourly');
        }
    }

}

