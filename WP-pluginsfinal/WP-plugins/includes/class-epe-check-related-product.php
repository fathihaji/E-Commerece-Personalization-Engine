<?php
namespace Smackcoders\EPE;

class CheckoutRelated {
    private static $instance = null;

    private function __construct() {

        add_action('init', [$this, 'handle_ecom_logging_redirect']);
        add_action('template_redirect', [$this, 'force_display_on_checkout']);
        add_action('wp_footer', function() {
            if (is_checkout()) {
                self::get_instance()->display_and_track_related_products();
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
            add_action('woocommerce_before_checkout_form', [$this, 'display_and_track_related_products']);
            add_action('wp_head', [$this, 'custom_inline_css']);
        }
    }

    public function display_and_track_related_products() {
        if (get_option('selected_checkout_page_feature') !== 'checkout_related_product') {
            return;
        }

        if (WC()->cart->is_empty()) {
            return;
        }

        global $wpdb;

        $cart_items = WC()->cart->get_cart();
        $cart_product_ids = [];
        $category_ids = [];
        $tag_ids = [];
        $cart_product_details = [];

        foreach ($cart_items as $cart_item) {
            $prod_id = $cart_item['product_id'];
            $product = wc_get_product($prod_id);
            $cart_product_ids[] = $prod_id;

            $cart_product_details[] = [
                'product_id' => $prod_id,
                'title'      => $product->get_name(),
                'price'      => $product->get_price(),
                'image'      => get_the_post_thumbnail_url($prod_id, 'thumbnail'),
                'url'        => get_permalink($prod_id),
            ];

            $categories = wp_get_post_terms($prod_id, 'product_cat', ['fields' => 'ids']);
            if (!empty($categories)) {
                $category_ids = array_merge($category_ids, $categories);
            }

            $tags = wp_get_post_terms($prod_id, 'product_tag', ['fields' => 'ids']);
            if (!empty($tags)) {
                $tag_ids = array_merge($tag_ids, $tags);
            }
        }

        $category_ids = array_unique($category_ids);
        $tag_ids = array_unique($tag_ids);

        $args = [
            'post_type'      => 'product',
            'posts_per_page' => 4,
            'post__not_in'   => $cart_product_ids,
            'tax_query'      => [
                'relation' => 'OR',
                [
                    'taxonomy' => 'product_cat',
                    'field'    => 'id',
                    'terms'    => $category_ids,
                ],
                [
                    'taxonomy' => 'product_tag',
                    'field'    => 'id',
                    'terms'    => $tag_ids,
                ],
            ],
        ];

        $query = new \WP_Query($args);
        if (!$query->have_posts()) {
            return;
        }

        $related_products = [];
        echo '<div class="checkout-related-products"><h3>Related Products</h3><ul>';

        while ($query->have_posts()) {
            $query->the_post();
            global $product;
            $recommended_id = get_the_ID();
            $prod = [
                'recommended_product_id' => $recommended_id,
                'title'      => get_the_title(),
                'price'      => $product->get_price(),
                'image'      => get_the_post_thumbnail_url($recommended_id, 'thumbnail'),
                'url'        => get_permalink(),
            ];
            $related_products[] = $prod;

            $redirect_url = add_query_arg(
                array(
                    'ecom_log'   => 'click', 
                    'product_id' => $recommended_id,
                    'redirect_to'=> urlencode($prod['url'])
                ),
                site_url()
            );

            echo '<li>';
            echo '<a href="' . esc_url($redirect_url) . '" class="related-product-link" data-product-id="' . esc_attr($recommended_id) . '">';
            echo '<img src="' . esc_url($prod['image']) . '" width="100">';
            echo '<h4>' . esc_html($prod['title']) . '</h4>';
            echo '</a>';
            echo '<span>' . wc_price($prod['price']) . '</span>';
            echo '</li>';
        }
        echo '</ul></div>';
        wp_reset_postdata();

        $recommendations_table = $wpdb->prefix . 'ecom_personalization_recommendations';
        foreach ($cart_product_ids as $cart_pid) {
            foreach ($related_products as $prod) {
                $recommended_pid = $prod['recommended_product_id'];
                $sql = $wpdb->prepare(
                    "INSERT INTO $recommendations_table (product_id, recommended_product_id, score)
                     VALUES (%d, %d, %d)
                     ON DUPLICATE KEY UPDATE score = score + 1",
                    $cart_pid, $recommended_pid, 1
                );
                $wpdb->query($sql);
            }
        }
        
        $user_id = get_current_user_id();
        $timestamp = current_time('mysql');
        
        $checkout_data = [
            'timestamp' => $timestamp,
            'current_cart_products' => $cart_product_details,
            'recommended_products'  => $related_products,
        ];
        
        // Define the JSON file path
        $json_dir  = WP_CONTENT_DIR . '/checkout/related_product/';
        $json_file = $json_dir . 'checkout_history.json';
        
        // Ensure the directory exists
        if (!file_exists($json_dir)) {
            wp_mkdir_p($json_dir);
        }
        
        // Load existing checkout history if available
        $existing_data = [];
        if (file_exists($json_file)) {
            $json_content = file_get_contents($json_file);
            $existing_data = json_decode($json_content, true);
            
            // Ensure it's an array before appending
            if (!is_array($existing_data)) {
                $existing_data = [];
            }
        }
        
        // Append new checkout data
        $existing_data[] = $checkout_data;
        
        // Save the updated data back to JSON file
        file_put_contents($json_file, json_encode($existing_data, JSON_PRETTY_PRINT));
        
    }

    public function handle_ecom_logging_redirect() {
        if ( isset($_GET['ecom_log'], $_GET['product_id'], $_GET['redirect_to']) && !empty($_GET['ecom_log']) ) {
            global $wpdb;
            $user_id    = get_current_user_id();
            $product_id = intval($_GET['product_id']);
            $event_type = sanitize_text_field($_GET['ecom_log']); 
            $redirect_to = urldecode($_GET['redirect_to']);

            $allowed_events = array('view', 'click', 'add_to_cart', 'purchase');
            if ( ! in_array($event_type, $allowed_events) ) {
                wp_safe_redirect(home_url());
                exit;
            }

            $table = $wpdb->prefix . 'ecom_personalization_interactions';
            $wpdb->insert(
                $table,
                array(
                    'user_id'    => $user_id,
                    'product_id' => $product_id,
                    'event_type' => $event_type,
                    'event_time' => current_time('mysql')
                ),
                array('%d', '%d', '%s', '%s')
            );

            wp_safe_redirect($redirect_to);
            exit;
        }
    }

    public function custom_inline_css() {
        echo '<style>
            .checkout-related-products {
                margin-top: 30px;
                padding: 15px;
                background: #f9f9f9;
                border-radius: 8px;
            }
            .checkout-related-products ul {
                list-style: none;
                padding: 0;
                display: flex;
                flex-wrap: wrap;
                justify-content: center;
                gap: 15px;
            }
            .checkout-related-products h3 {
                font-size: 1.5em;
                margin-bottom: 15px;
                text-align: center;
            }
            .checkout-related-products li {
                background: white;
                padding: 10px;
                border-radius: 8px;
                box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
                text-align: center;
                width: 200px;
            }
            .checkout-related-products span {
                font-size: 14px;
                font-weight: bold;
                color: #e60023;
            }
        </style>';
    }
}
