<?php

namespace Smackcoders\EPE;

class Checkoutboughttogether {

    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_review_order_after_order_total', [$this, 'display_fbt_products_at_checkout']);
        add_action('init', [$this, 'handle_ecom_logging_redirect']);
        add_action('update_recommendations_hourly', [$this, 'populate_recommendations_from_past_orders']);

        if (!wp_next_scheduled('update_recommendations_hourly')) {
            wp_schedule_event(time(), 'hourly', 'update_recommendations_hourly');
        }

        add_action('wp_footer', function() {
            if (is_checkout()) {
                $this->display_fbt_products_at_checkout();
            }
        });
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function get_fbt_products_from_past_orders($cart_product_ids) {
        if (get_option('selected_checkout_page_feature') !== 'checkout_frequently_bought_together') {
            return ;
        }

        error_log('fbt');

        global $wpdb;
        $table_recommendations = $wpdb->prefix . 'ecom_personalization_recommendations';

        $recommended_products = [];

        foreach ($cart_product_ids as $product_id) {
            $results = $wpdb->get_results($wpdb->prepare(
                "SELECT recommended_product_id FROM $table_recommendations WHERE product_id = %d ORDER BY score DESC LIMIT 5",
                $product_id
            ));

            foreach ($results as $row) {
                $recommended_products[] = $row->recommended_product_id;
            }
        }

        return array_unique($recommended_products);
    }

    public function populate_recommendations_from_past_orders() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_frequently_bought_together') {
            return;
        }
        error_log('past purchase');

        global $wpdb;
        $table_recommendations = $wpdb->prefix . 'ecom_personalization_recommendations';

        $orders = wc_get_orders(['limit' => -1, 'status' => ['wc-completed', 'wc-processing']]);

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

    public function display_fbt_products_at_checkout() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_frequently_bought_together') {
            return;
        }

        error_log('display');
        if (!is_checkout()) return;

        global $woocommerce;
        $cart_items = $woocommerce->cart->get_cart();
        $cart_product_ids = [];

        foreach ($cart_items as $item) {
            $cart_product_ids[] = $item['product_id'];
        }

        if (empty($cart_product_ids)) return;

        // retrieve products from past purchases 
        $fbt_products = $this->get_fbt_products_from_past_orders($cart_product_ids);

        // If the product in checkout doesnot have past purchase then it display the products based on the tags & category.
        if (empty($fbt_products)) {
            $fbt_products = $this->get_related_products_by_category_and_tags($cart_product_ids);
        }
        $checkout_products = $cart_product_ids;

        $this->save_checkout_products_to_json($checkout_products, $fbt_products);

        if (!empty($fbt_products)) {
            echo '<div class="fbt-products"><h3>Frequently Bought Together</h3><ul>';
            foreach ($fbt_products as $product_id) {
                $product = wc_get_product($product_id);
                if ($product) {
                    echo '<li><a href="' . get_permalink($product_id) . '">' . $product->get_image() . $product->get_name() . '</a></li>';
                }
            }
            echo '</ul></div>';
        }
    }

    private function get_product_details($product_ids) {
        $products = [];
    
        foreach ($product_ids as $product_id) {
            $product = wc_get_product($product_id);
            if ($product) {
                $products[] = [
                    'id'        => $product_id,
                    'name'      => $product->get_name(),
                    'price'     => $product->get_price(),
                    'categories'=> wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']),
                    'tags'      => wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']),
                    'url'       => get_permalink($product_id),
                    'image'     => wp_get_attachment_url($product->get_image_id())
                ];
            }
        }
    
        return $products;
    }
    

    public function save_checkout_products_to_json($checkout_products, $fbt_products) {
        $json_folder = WP_CONTENT_DIR . '/checkout/bought_together';
        
        if (!file_exists($json_folder)) {
            wp_mkdir_p($json_folder);
        }
    
        $json_file = $json_folder . '/checkout_history.json';
    
        // Load existing data if the file exists
        $existing_data = [];
        if (file_exists($json_file)) {
            $existing_data = json_decode(file_get_contents($json_file), true);
        }
    
        $timestamp = current_time('mysql');
    
        // Prepare the new session data
        $new_entry = [
            'timestamp' => $timestamp,
            'checkout_products' => [],
            'frequently_bought_together' => []
        ];
    
        foreach ($checkout_products as $product_id) {
            $product = wc_get_product($product_id);
            if ($product) {
                $new_entry['checkout_products'][] = [
                    'product_id' => $product_id,
                    'name' => $product->get_name(),
                    'price' => $product->get_price(),
                    'categories' => wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']),
                    'tags' => wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names'])
                ];
            }
        }
    
        foreach ($fbt_products as $product_id) {
            $product = wc_get_product($product_id);
            if ($product) {
                $new_entry['frequently_bought_together'][] = [
                    'product_id' => $product_id,
                    'name' => $product->get_name(),
                    'price' => $product->get_price(),
                    'categories' => wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']),
                    'tags' => wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names'])
                ];
            }
        }
    
        $existing_data[] = $new_entry;
    
        file_put_contents($json_file, json_encode($existing_data, JSON_PRETTY_PRINT));
    
        return $json_file;
    }
    
    public function get_related_products_by_category_and_tags($cart_product_ids) {
        if (get_option('selected_checkout_page_feature') !== 'checkout_frequently_bought_together') {
            return ;
        }

        $related_products = [];
        foreach ($cart_product_ids as $product_id) {
            $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
            $tags = wp_get_post_terms($product_id, 'product_tag', ['fields' => 'ids']);

            $args = [
                'post_type'      => 'product',
                'posts_per_page' => 5,
                'post__not_in'   => $cart_product_ids,
                'tax_query'      => [
                    'relation' => 'OR',
                    [
                        'taxonomy' => 'product_cat',
                        'field'    => 'id',
                        'terms'    => $categories,
                    ],
                    [
                        'taxonomy' => 'product_tag',
                        'field'    => 'id',
                        'terms'    => $tags,
                    ],
                ],
            ];

            $query = new \WP_Query($args);
            foreach ($query->posts as $post) {
                $related_products[] = $post->ID;
            }
        }
        return array_unique($related_products);
    }

    public function handle_ecom_logging_redirect() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_frequently_bought_together') {
            return;
        }
        error_log('loggg');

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
}


