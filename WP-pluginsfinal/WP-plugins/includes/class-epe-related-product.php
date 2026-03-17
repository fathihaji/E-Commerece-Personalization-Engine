<?php

namespace Smackcoders\EPE;

class RelatedProduct {
    private static $instance = null;

    private function __construct() {

        add_action('template_redirect', [$this, 'track_product_views']);

        add_action('woocommerce_after_single_product_summary', [$this, 'conditionally_display_related_products'], 15);

        add_action('woocommerce_before_single_product', [$this, 'save_related_products_on_view']);  

        add_action('wp_ajax_save_related_product_data', [$this, 'save_related_product_data']);

        add_action('woocommerce_add_to_cart', [$this, 'track_add_to_cart'], 10, 6);
        
        add_action('woocommerce_thankyou', [$this, 'track_purchase']);

    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function track_product_views() {
        if (get_option('selected_product_page_feature') !== 'related-product') {
            return; 
        }
    
        if (is_product()) {
            global $post;
            $product_id = $post->ID;
    
            $related_product_ids = wc_get_related_products($product_id, 4);
    
            $related_products_data = [];
            foreach ($related_product_ids as $related_id) {
                $related_product = wc_get_product($related_id);
                if ($related_product) {
                    $related_products_data[] = [
                        'id'          => $related_id,
                        'name'        => $related_product->get_name(),
                        'price'       => $related_product->get_price(),
                        'description' => wp_trim_words($related_product->get_description(), 20),
                        'tags'        => wp_get_post_terms($related_id, 'product_tag', ['fields' => 'names']),
                        'categories'  => wp_get_post_terms($related_id, 'product_cat', ['fields' => 'names']),
                        'image'       => get_the_post_thumbnail_url($related_id, 'thumbnail'),
                        'url'         => get_permalink($related_id),
                    ];
                }
            }
    
            $current_product_data = [
                'timestamp'    => current_time('mysql'),  
                'product_id'   => $product_id,
                'product_name' => get_the_title($product_id),
                'price'        => get_post_meta($product_id, '_price', true),
                'description'  => wp_trim_words(get_the_content(), 20),
                'tags'         => wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']),
                'categories'   => wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']),
                'related_products' => $related_products_data,
            ];
    
            $file_path = WP_CONTENT_DIR . '/products/related_products/shopproducts_history.json';
    
            // Read existing data
            $existing_data = [];
            if (file_exists($file_path)) {
                $existing_content = file_get_contents($file_path);
                $existing_data = json_decode($existing_content, true);
                if (!is_array($existing_data)) {
                    $existing_data = [];
                }
            }
    
            $existing_data[] = $current_product_data;
    
            file_put_contents($file_path, json_encode($existing_data, JSON_PRETTY_PRINT));
        }
    }
    
    public function conditionally_display_related_products() {
        if (get_option('selected_product_page_feature') !== 'related-product') {
            return; 
        }
        
            error_log('Related Products functionality loaded.');
            global $product;
            

    
            $categories = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'ids']);
            $tags = wp_get_post_terms($product->get_id(), 'product_tag', ['fields' => 'ids']);
    
            $args = [
                'post_type' => 'product',
                'posts_per_page' => 4,   
                'post__not_in' => [$product->get_id()],
                'tax_query' => [
                    'relation' => 'OR',
                    ['taxonomy' => 'product_cat', 'field' => 'id', 'terms' => $categories],
                    ['taxonomy' => 'product_tag', 'field' => 'id', 'terms' => $tags],
                ],
            ];
    
            $related_products = new \WP_Query($args);
            $related_products_data = [];

            if ($related_products->have_posts()) {
                echo '<div class="related-products"><h2>Related Products</h2><ul class="products">';
                while ($related_products->have_posts()) {
                    $related_products->the_post();

                    $related_product = wc_get_product(get_the_ID());
                    $related_products_data[] = [
                        'id'          => get_the_ID(),
                        'name'        => get_the_title(),
                        'price'       => $related_product->get_price(),
                        'description' => wp_trim_words($related_product->get_description(), 20),
                        'tags'        => wp_get_post_terms(get_the_ID(), 'product_tag', ['fields' => 'names']),
                        'categories'  => wp_get_post_terms(get_the_ID(), 'product_cat', ['fields' => 'names']),
                        'image'       => get_the_post_thumbnail_url(get_the_ID(), 'thumbnail'),
                        'url'         => get_permalink(get_the_ID()),
                    ];

                    wc_get_template_part('content', 'product');
                }
                echo '</ul></div>';
            } else {
                echo '<p>No related products found.</p>';
            }
    
            wp_reset_postdata();
            $current_product_data = [
                'product_id'   => $product->get_id(),
                'product_name' => $product->get_name(),
                'price'        => $product->get_price(),
                'description'  => wp_trim_words($product->get_description(), 20),
                'tags'         => wp_get_post_terms($product->get_id(), 'product_tag', ['fields' => 'names']),
                'categories'   => wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']),
                'related_products' => $related_products_data,
            ];
            
            $file_path = trailingslashit($this->storage_path) . "product_{$product->get_id()}.json";
            file_put_contents($file_path, json_encode($current_product_data, JSON_PRETTY_PRINT));

       
    }

    public function save_related_products_on_view() { 
        if (get_option('selected_product_page_feature') !== 'related-product') {
            return; 
        }
    
        global $product, $wpdb;
    
        if (!is_object($product) || !$product instanceof \WC_Product) {
            error_log('Invalid product object in save_related_products_on_view.');
            return;
        }
    
        $user_id = get_current_user_id();
        $product_id = $product->get_id();
    
        $wpdb->insert(
            $wpdb->prefix . 'ecom_personalization_interactions',
            [
                'user_id'    => $user_id,
                'product_id' => $product_id,
                'event_type' => 'view',
                'event_time' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s']
        );
    
        if ($wpdb->last_error) {
            error_log('Failed to insert view event: ' . $wpdb->last_error);
        }
    
        $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
        $tags = wp_get_post_terms($product_id, 'product_tag', ['fields' => 'ids']);
    
        $args = [
            'post_type'      => 'product',
            'posts_per_page' => 4,
            'post__not_in'   => [$product_id],
            'tax_query'      => [
                'relation' => 'OR',
                ['taxonomy' => 'product_cat', 'field' => 'id', 'terms' => $categories],
                ['taxonomy' => 'product_tag', 'field' => 'id', 'terms' => $tags],
            ],
        ];
    
        $related_products = new \WP_Query($args);
        $related_products_data = [];
    
        if ($related_products->have_posts()) {
            while ($related_products->have_posts()) {
                $related_products->the_post();
                $related_products_data[] = [
                    'id'    => get_the_ID(),
                    'name'  => get_the_title(),
                    'price' => get_post_meta(get_the_ID(), '_price', true),
                ];
            }
        }
        wp_reset_postdata();
    
        foreach ($related_products_data as $related_product) {
            $wpdb->insert(
                $wpdb->prefix . 'ecom_personalization_recommendations',
                [
                    'user_id'               => $user_id,
                    'recommended_product_id'=> $related_product['id'],
                    'score'                 => rand(1, 10), // Placeholder score (you can update with a better logic)
                    'created_at'            => current_time('mysql'),
                ],
                ['%d', '%d', '%f', '%s']
            );
    
            if ($wpdb->last_error) {
                error_log('Failed to insert related product: ' . $wpdb->last_error);
            }
        }
    }

    public function track_purchase($order_id) {
        if (get_option('selected_product_page_feature') !== 'related-product') {
            return; 
        }
        global $wpdb;
    
        $order = wc_get_order($order_id);
        $user_id = $order->get_user_id();
    
        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
    
            $wpdb->insert(
                $wpdb->prefix . 'ecom_personalization_interactions',
                [
                    'user_id'    => $user_id,
                    'product_id' => $product_id,
                    'event_type' => 'purchase',
                    'event_time' => current_time('mysql'),
                ],
                ['%d', '%d', '%s', '%s']
            );
    
            if ($wpdb->last_error) {
                error_log('Failed to insert purchase event: ' . $wpdb->last_error);
            }
        }
    }

    public function track_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
        if (get_option('selected_product_page_feature') !== 'related-product') {
            return; 
        }
        global $wpdb;
    
        $user_id = get_current_user_id();
        if (!$user_id) {
            $user_id = 0; 
        }
    
        $wpdb->insert(
            $wpdb->prefix . 'ecom_personalization_interactions',
            [
                'user_id'    => $user_id,
                'product_id' => $product_id,
                'event_type' => 'add_to_cart',
                'event_time' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s']
        );
    
        if ($wpdb->last_error) {
            error_log('Failed to insert add_to_cart event: ' . $wpdb->last_error);
        }
    }
    
    
    
    public function save_related_product_data() {
        if (get_option('selected_product_page_feature') !== 'related-product') {
            return; 
        }
         if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'save_product_option_nonce')) {
             wp_send_json_error(['message' => 'Invalid nonce']);
         }
    
        if (!isset($_POST['product_id']) || !isset($_POST['related_product_id'])) {
             wp_send_json_error(['message' => 'Invalid product data']);
        }

    }

    
}



