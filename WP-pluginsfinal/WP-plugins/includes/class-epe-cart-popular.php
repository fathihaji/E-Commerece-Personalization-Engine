<?php
namespace Smackcoders\EPE;

class CartMostPopular {

    private static $instance = null;

    private function __construct() {
    
        add_action('init', [$this, 'handle_ecom_logging_redirect']);
        add_action('woocommerce_cart_collaterals', [$this, 'display_most_popular_in_cart']);
        add_action('wp_head', [$this, 'custom_inline_css']);
        add_action('wp_footer', function() {
            if (is_cart()) {
                \Smackcoders\EPE\CartMostPopular::get_instance()->display_most_popular_in_cart();
            }
        });
        add_action('wp_enqueue_scripts', [$this, 'woocommcerce_styles']); 
            
        


    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function display_most_popular_in_cart() {
        if (get_option('selected_cart_page_feature','') !== 'cart_most_popular') {
            return;
        }
        if (!is_cart()) {
            return;
        }
    
        global $wpdb;
    
        echo '<div class="cart-most-popular">';
        echo '<h2>Most Popular Products (By Rating)</h2>';
    
        $args = [
            'post_type'      => 'product',
            'posts_per_page' => 5,
            'meta_key'       => '_wc_average_rating',
            'orderby'        => 'meta_value_num',
            'order'          => 'DESC',
            'meta_query'     => [
                [
                    'key'     => '_wc_review_count',
                    'value'   => 1,
                    'compare' => '>=',
                    'type'    => 'NUMERIC',
                ],
            ],
        ];
    
        $popular_query = new \WP_Query($args);
        $popular_products = [];
    
        if ($popular_query->have_posts()) {
            echo '<ul class="most-popular-products">';
            while ($popular_query->have_posts()) {
                $popular_query->the_post();
                $product_id = get_the_ID();
                $product = wc_get_product($product_id);
                $popular_products[] = get_post($product_id);
    
                $this->store_most_popular_in_db($product_id);
    
                $tracking_url = add_query_arg([
                    'popular_click' => $product_id
                ], get_permalink($product_id));
    
                echo '<li>';
                echo '<a href="' . esc_url($tracking_url) . '">';
                echo get_the_post_thumbnail($product_id, 'thumbnail');
                echo '<p>' . esc_html(get_the_title()) . '</p>';
    
                $average_rating = $product->get_average_rating();
                $rating_html = wc_get_rating_html($average_rating);
                
                if (!empty($rating_html)) {
                    echo $rating_html;
                } else {
                    // fallback in case no rating HTML is returned
                    echo '<div class="star-rating"><span style="width:' . ( ( $average_rating / 5 ) * 100 ) . '%">★★★★★</span></div>';
                }
    
                echo '</a>';
                echo '</li>';
            }
            echo '</ul>';
        } else {
            echo '<p>No highly-rated products found.</p>';
        }
    
        echo '</div>';
    
        wp_reset_postdata();
    
        $this->store_most_popular_json($popular_products);
    }
    

    private function store_most_popular_in_db($product_id) {
       
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_recommendations';
        $user_id = get_current_user_id() ?: -1; 

        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND recommended_product_id = %d",
            $user_id, $product_id
        ));

        if (!$existing) {

            $wpdb->insert(
                $table_name,
                [
                    'user_id'        => $user_id,
                    'recommended_product_id' => $product_id,
                    'score'          => 1, 
                ],
                ['%d', '%d', '%d']
            );
        }
    }

    private function store_most_popular_json($popular_products) {
        $file_path = WP_CONTENT_DIR . '/cart/most_popular/cart_popular_history.json';
    
        if (!file_exists(dirname($file_path))) {
            wp_mkdir_p(dirname($file_path));
        }
    
        $existing_data = [];
        if (file_exists($file_path)) {
            $json_content = file_get_contents($file_path);
            $existing_data = json_decode($json_content, true);
            if (!is_array($existing_data)) {
                $existing_data = [];
            }
        }
    
        $timestamp = current_time('mysql');
    
        foreach ($popular_products as $product) {
            $product_id = $product->ID;
    
            $exists = false;
            foreach ($existing_data as &$entry) {
                if ($entry['ID'] == $product_id) {
                    $exists = true;
                    $entry['last_seen'] = $timestamp; 
                    break;
                }
            }
    
            if (!$exists) {
                $existing_data[] = [
                    'ID'        => $product_id,
                    'title'     => $product->post_title,
                    'url'       => get_permalink($product_id),
                    'timestamp' => $timestamp
                ];
            }
        }
    
        $json_data = json_encode($existing_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json_data !== false) {
            file_put_contents($file_path, $json_data);
        } else {
            error_log('JSON encoding error: ' . json_last_error_msg());
        }
    }
    

    public function handle_ecom_logging_redirect() {
        if (get_option('selected_cart_page_feature','') !== 'cart_most_popular') {
            return;
        }
        error_log('Logging for popular products');
    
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
    
            // Ensure we store guest users as -1
            if ($user_id === 0) {
                $user_id = -1;
            }
    
            $table = $wpdb->prefix . 'ecom_personalization_interactions';
    
            $inserted = $wpdb->insert(
                $table,
                [
                    'user_id'    => $user_id,
                    'product_id' => $product_id,
                    'event_type' => $event_type,
                    'event_time' => current_time('mysql')
                ],
                ['%d', '%d', '%s', '%s']
            );
    
            if ($inserted === false) {
                error_log('Database insert failed: ' . $wpdb->last_error);
            } else {
                error_log('User interaction stored successfully');
            }
    
            wp_safe_redirect($redirect_to);
            exit;
        }
    }
    public function woocommcerce_styles()
        {
            if (function_exists('is_woocommerce') && (is_cart() || is_checkout() || is_shop())) {
                wp_enqueue_style('woocommerce-layout');
                wp_enqueue_style('woocommerce-smallscreen');
                wp_enqueue_style('woocommerce-general');
            }
        }
        
    
    

    public function custom_inline_css() {
        echo '<style>
        .cart-most-popular {
            margin: 20px 0;
            padding: 15px;
            background-color: #f9f9f9;
            border: 1px solid #e0e0e0;
            border-radius: 5px;
        }
        .cart-most-popular h2 {
            font-size: 1.5em;
            text-align: center;
            margin-bottom: 15px;
        }
        .most-popular-products {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            justify-content: center;
        }
        .most-popular-products li {
            flex: 0 1 calc(20% - 15px);
            background-color: #fff;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .most-popular-products li a {
            text-decoration: none;
            color: inherit;
            display: block;
        }
        .most-popular-products li img {
            max-width: 100%;
            height: auto;
            border-radius: 5px;
            margin-bottom: 10px;
        }
        .star-rating {
            display: inline-block;
            overflow: hidden;
            position: relative;
            height: 1em;
            line-height: 1;
            font-size: 1.2em;
            width: 5.4em;
            letter-spacing: 0.1em;
            font-family: star;
        }

        .star-rating::before {
            content: "★★★★★";
            opacity: 0.3;
            position: absolute;
            top: 0;
            left: 0;
        }

        .star-rating span {
            display: block;
            position: absolute;
            top: 0;
            left: 0;
            overflow: hidden;
            white-space: nowrap;
            color: #f5a623;
        }

.star-rating span::before {
    content: "★★★★★";
}

        
        </style>';
    }
}

