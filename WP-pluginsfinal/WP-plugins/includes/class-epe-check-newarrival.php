<?php

namespace Smackcoders\EPE;

class CheckoutNewArrival {
    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_cart_collaterals', [$this, 'display_new_arrivals_in_checkout']);
        add_action('init', [$this, 'handle_ecom_logging_redirect']);
        // add_action('wp_head', [$this, 'custom_inline_css']);

        add_action('wp_footer', function() {
            if (is_checkout()) {
                $this->display_new_arrivals_in_checkout();
            }
        });
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function display_new_arrivals_in_checkout() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_new_arrival') {
            return;
        }
    
        echo '<div class="cart-new-arrivals">';
        echo '<h2>New Arrivals</h2>';
    
        $args = [
            'post_type'      => 'product',
            'posts_per_page' => 4,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'date_query'     => [
                [
                    'after'     => date('Y-m-d H:i:s', strtotime('-60 days')),
                    'inclusive' => true,
                ],
            ],
        ];
    
        $new_arrivals_query = new \WP_Query($args);
        $products = [];
    
        if ($new_arrivals_query->have_posts()) {
            echo '<div class="new-arrivals-wrapper">';
            echo '<ul class="new-arrivals-products">';
            while ($new_arrivals_query->have_posts()) {
                $new_arrivals_query->the_post();
                $product_id = get_the_ID();
                $product = wc_get_product($product_id);
    
                if (!$product) {
                    continue; 
                }

                $price = $product->get_price() ? (float) $product->get_price() : 'N/A';

                $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']);
                $categories = !empty($categories) ? implode(', ', $categories) : 'N/A';
    
                $tags = wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']);
                $tags = !empty($tags) ? implode(', ', $tags) : 'N/A';
    
                $products[] = [
                    'id'         => $product_id,
                    'title'      => get_the_title(),
                    'link'       => get_permalink(),
                    'image'      => get_the_post_thumbnail_url($product_id, 'full'),
                    'price'      => $price,
                    'categories' => $categories,
                    'tags'       => $tags
                ];
    
                echo '<li>';
                echo '<a href="' . esc_url(get_permalink()) . '">';
                echo get_the_post_thumbnail($product_id, 'thumbnail');
                echo '<p>' . get_the_title() . '</p>';
                echo '</a>';
                echo '</li>';
            }
            echo '</ul>';
            echo '</div>';
        }
    
        wp_reset_postdata();
        echo '</div>';
    
        $this->store_new_arrivals_in_json($products);
    }
    

    private function store_new_arrivals_in_json($products) {
        $json_dir = WP_CONTENT_DIR . '/checkout/new_arrivals/';
    
        if (!file_exists($json_dir)) {
            if (!wp_mkdir_p($json_dir)) {
                error_log("Failed to create directory: " . $json_dir);
                return;
            }
        }
    
        $json_file = $json_dir . 'checkout_history.json';
    
        // Read existing data
        $existing_data = [];
        if (file_exists($json_file)) {
            $existing_json = file_get_contents($json_file);
            $existing_data = json_decode($existing_json, true);
            if (!is_array($existing_data)) {
                $existing_data = []; 
            }
        }
    
        $session_data = [
            'timestamp' => current_time('mysql'),
            'products'  => $products
        ];
        
        $existing_data[] = $session_data;
    
        $json_data = json_encode($existing_data, JSON_PRETTY_PRINT);
        if (file_put_contents($json_file, $json_data) === false) {
            error_log("Failed to write JSON file: " . $json_file);
        }
    }
    
    public function handle_ecom_logging_redirect() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_new_arrival') {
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


}