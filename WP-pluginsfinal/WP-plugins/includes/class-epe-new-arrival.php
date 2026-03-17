<?php

namespace Smackcoders\EPE;

class NewArrival {

    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_before_shop_loop', [$this, 'display_new_arrivals_section'], 10);
        add_action('wp', [$this, 'track_product_view']); 
        add_action('woocommerce_add_to_cart', [$this, 'track_add_to_cart'], 10, 2);
        add_action('woocommerce_thankyou', [$this, 'track_purchase'], 10, 1);
        add_action('wp_head', [$this, 'custom_inline_css']);
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function track_product_view() {
        if (get_option('selected_product_page_feature') !== 'new_arrival') {
            return;
        }
        if (!is_product()) {
            return;
        }

        global $wpdb, $post, $current_user;
        wp_get_current_user();
        $user_id = $current_user->ID ? $current_user->ID : 0;
        $product_id = $post->ID;

        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';

        $wpdb->insert(
            $table_name,
            [
                'user_id'    => $user_id,
                'product_id' => $product_id,
                'event_type' => 'view',
                'event_time' => current_time('mysql')
            ],
            ['%d', '%d', '%s', '%s']
        );
    }

    public function track_add_to_cart($cart_item_key, $product_id) {
        if (get_option('selected_product_page_feature') !== 'new_arrival') {
            return;
        }
        global $wpdb, $current_user;
        wp_get_current_user();
        $user_id = $current_user->ID ? $current_user->ID : 0;
    
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';
    
        $existing_entry = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND product_id = %d AND event_type = 'add_to_cart' AND event_time >= %s",
            $user_id, $product_id, date('Y-m-d H:i:s', strtotime('-5 seconds'))
        ));
    
        if ($existing_entry == 0) { 
            $wpdb->insert(
                $table_name,
                [
                    'user_id'    => $user_id,
                    'product_id' => $product_id,
                    'event_type' => 'add_to_cart',
                    'event_time' => current_time('mysql')
                ],
                ['%d', '%d', '%s', '%s']
            );
        }
    }
    

    public function track_purchase($order_id) {
        if (get_option('selected_product_page_feature') !== 'new_arrival') {
            return;
        }
        global $wpdb, $current_user;
        wp_get_current_user();
        $user_id = $current_user->ID ? $current_user->ID : 0;

        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';
        $order = wc_get_order($order_id);

        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();

            $wpdb->insert(
                $table_name,
                [
                    'user_id'    => $user_id,
                    'product_id' => $product_id,
                    'event_type' => 'purchase',
                    'event_time' => current_time('mysql')
                ],
                ['%d', '%d', '%s', '%s']
            );
        }
    }

    public function display_new_arrivals_section() {
        if (get_option('selected_product_page_feature') !== 'new_arrival') {
            return;
        }
        if (!is_shop() && !is_product_category() && !is_product_taxonomy()) {
            return;
        }

        echo '<h2>New Arrivals</h2>';
        echo '<div class="new-arrivals-wrapper">';

        $args = [
            'post_type'      => 'product',
            'posts_per_page' => 4,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'date_query'     => [
                [
                    'after'     => date('Y-m-d', strtotime('-30 days')),
                    'inclusive' => true,
                ],
            ],
        ];

        $new_arrivals_query = new \WP_Query($args);
        $products = [];

        if ($new_arrivals_query->have_posts()) {
            while ($new_arrivals_query->have_posts()) {
                $new_arrivals_query->the_post();
                $products[] = [
                    'id'    => get_the_ID(),
                    'title' => get_the_title(),
                    'link'  => get_permalink(),
                    'image' => get_the_post_thumbnail_url(get_the_ID(), 'full')
                ];
                wc_get_template_part('content', 'product');
            }
        }

        wp_reset_postdata();
        echo '</div>';

        $this->store_new_arrivals_in_json($products);
    }

    private function store_new_arrivals_in_json($products) {
        $json_dir = WP_CONTENT_DIR . '/products/new_arrivals/';
    
        if (!file_exists($json_dir)) {
            wp_mkdir_p($json_dir);
        }
    
        $json_file = $json_dir . 'newarrival_history.json';
    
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
            $product['timestamp'] = $timestamp;
            $existing_data[] = $product;
        }
    
        file_put_contents($json_file, json_encode($existing_data, JSON_PRETTY_PRINT));
    }
    

    public function custom_inline_css() {
        echo '<style>
        .new-arrivals-wrapper {
            display: flex !important;
            flex-wrap: wrap !important;
            justify-content: center !important;
            gap: 20px !important;
            padding: 40px 0 !important;
            margin: 10px auto !important;
            max-width: 1200px !important;
        }
        .new-arrivals-wrapper .product {
            flex: 0 0 calc(25% - 20px) !important;
            max-width: 250px !important;
            text-align: center !important;
            background: #ffffff !important;
            padding: 15px !important;
            border-radius: 8px !important;
            box-shadow: 0px 4px 10px rgba(0, 0, 0, 0.1) !important;
            transition: transform 0.3s ease-in-out !important;
        }
        .new-arrivals-wrapper .product:hover {
            transform: translateY(-5px) !important;
        }
        .new-arrivals-wrapper img {
            width: 100% !important;
            height: auto !important;
            border-radius: 8px !important;
            object-fit: cover !important;
            max-height: 250px !important;
        }
        .new-arrivals-wrapper h2, 
        .new-arrivals-wrapper .woocommerce-loop-product__title {
            font-size: 18px !important;
            font-weight: bold !important;
            color: #333 !important;
            text-align: center !important;
            margin-top: 10px !important;
        }
        @media (max-width: 1024px) {
            .new-arrivals-wrapper .product {
                flex: 0 0 calc(33.33% - 20px) !important;
            }
        }
        @media (max-width: 768px) {
            .new-arrivals-wrapper .product {
                flex: 0 0 calc(50% - 20px) !important;
            }
        }
        @media (max-width: 480px) {
            .new-arrivals-wrapper .product {
                flex: 0 0 100% !important;
            }
        }
        </style>';
    }
}

