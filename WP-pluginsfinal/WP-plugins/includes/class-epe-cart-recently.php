<?php
namespace Smackcoders\EPE;

class CartRecentlyViewed {

    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_init', [$this, 'initialize_hooks']);
        add_action('template_redirect', [$this, 'force_display_on_cart']);
        // Hook our interaction handler at init
        add_action('init', [$this, 'handle_interaction_logging']);
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function initialize_hooks() {
        add_action('template_redirect', [$this, 'track_recently_viewed_products']);
        add_action('wp_footer', function() {
            if (is_cart()) {
                self::get_instance()->display_recently_viewed_products_in_cart();
            }
        });
    }

    public function force_display_on_cart() {
        if (is_cart()) {
            add_action('woocommerce_cart_collaterals', [$this, 'display_recently_viewed_products_in_cart']);
            add_action('wp_head', [$this, 'custom_inline_css']);
        }
    }

    public function track_recently_viewed_products() {
        if (get_option('selected_cart_page_feature','') !== 'cart_recently_viewed') {
            return;
        }
        if (!is_singular('product')) {
            return;
        }
    
        if (!WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }
    
        global $post;
        $product_id = $post->ID;
        $timestamp = current_time('mysql');
    
        $viewed_products = WC()->session->get('recently_viewed_products', []);
        if (!is_array($viewed_products)) {
            $viewed_products = [];
        }
        if (($key = array_search($product_id, $viewed_products)) !== false) {
            unset($viewed_products[$key]);
        }
        array_unshift($viewed_products, $product_id);
        $viewed_products = array_slice($viewed_products, 0, 5);
        WC()->session->set('recently_viewed_products', $viewed_products);
        WC()->session->save_data();
    
        $dir = WP_CONTENT_DIR . '/cart/recently_viewed';
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }
    
        $json_file = $dir . '/cartrecently_history.json';
        $new_entry = [
            'user_id'    => get_current_user_id(),
            'product_id' => $product_id,
            'event_type' => 'view',
            'event_time' => $timestamp
        ];
    
        // Load existing JSON data
        $history = [];
        if (file_exists($json_file)) {
            $json_data = file_get_contents($json_file);
            $history = json_decode($json_data, true);
            if (!is_array($history)) {
                $history = [];
            }
        }
    
        $history[] = $new_entry; 
        file_put_contents($json_file, json_encode($history, JSON_PRETTY_PRINT));
    }
    

    public function display_recently_viewed_products_in_cart() {
        global $wpdb; 
        if (get_option('selected_cart_page_feature', '') !== 'cart_recently_viewed') {
            return;
        }
        $user_id = get_current_user_id();
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';
    
        $session_viewed_products = WC()->session->get('recently_viewed_products', []);
        if (!is_array($session_viewed_products)) {
            $session_viewed_products = [];
        }
        $db_viewed_products = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT product_id FROM $table_name WHERE user_id = %d AND event_type = 'view' ORDER BY event_time DESC LIMIT 5",
                $user_id
            )
        );

        $viewed_products = array_unique(array_merge($session_viewed_products, $db_viewed_products));

        $viewed_products = array_slice($viewed_products, 0, 5);
    
        if (empty($viewed_products)) {
            error_log('No recently viewed products found in the database.');
            return;
        }
    
        echo '<div class="cart-recently-viewed">';
        echo '<h3>Recently Viewed Products</h3>';
        echo '<ul class="recently-viewed-products">';
        foreach ($viewed_products as $product_id) {
            $product = wc_get_product($product_id);
            if (!$product) {
                error_log('Invalid product ID: ' . $product_id);
                continue;
            }
            echo '<li>';
            echo '<a href="' . esc_url(get_permalink($product_id)) . '">';
            echo $product->get_image();
            echo '<p>' . esc_html($product->get_name()) . '</p>';
            echo '</a>';
            echo '</li>';
        }
        echo '</ul>';
        echo '</div>';
    }
    
    public function handle_interaction_logging() {
        if ( get_option('selected_cart_page_feature', '') !== 'cart_recently_viewed' ) {
            return;
        }
    
        if ( ! isset($_GET['event_type']) || ! isset($_GET['product_id']) ) {
            return;
        }
    
        $event_type = sanitize_text_field($_GET['event_type']);
        $product_id = absint($_GET['product_id']);
        $allowed_events = ['view', 'click', 'add_to_cart', 'purchase'];
    
        if ( ! in_array($event_type, $allowed_events, true) || ! $product_id ) {
            return;
        }
    
    
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';
        $user_id = get_current_user_id();
    
        $wpdb->insert(
            $table_name,
            [
                'user_id'    => $user_id,
                'product_id' => $product_id,
                'event_type' => $event_type,
                'event_time' => current_time('mysql')
            ],
            [
                '%d',
                '%d',
                '%s',
                '%s'
            ]
        );
        
        $redirect_url = get_permalink($product_id);
        if ( $redirect_url ) {
            wp_redirect($redirect_url);
            exit;
        }
    }
    

    public function custom_inline_css() {
        echo '<style>
            .cart-recently-viewed {
                margin: 20px 0;
                padding: 15px;
                background-color: #f9f9f9;
                border: 1px solid #e0e0e0;
                border-radius: 5px;
            }
            .cart-recently-viewed h3 {
                font-size: 1.5em;
                text-align: center;
                margin-bottom: 15px;
            }
            .cart-recently-viewed .recently-viewed-products {
                list-style: none;
                margin: 0;
                padding: 0;
                display: flex;
                flex-wrap: wrap;
                justify-content: center;
                gap: 15px;
            }
            .cart-recently-viewed .recently-viewed-products li {
                flex: 0 1 calc(20% - 15px);
                background-color: #fff;
                padding: 10px;
                border: 1px solid #ddd;
                border-radius: 5px;
                text-align: center;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .cart-recently-viewed .recently-viewed-products li a {
                text-decoration: none;
                color: inherit;
                display: block;
            }
            .cart-recently-viewed .recently-viewed-products li img {
                max-width: 100%;
                height: auto;
                border-radius: 5px;
                margin-bottom: 10px;
            }
            </style>';
    }

    
   
    
}


