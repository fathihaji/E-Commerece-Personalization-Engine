<?php
namespace Smackcoders\EPE;

class CartNewArrivals {
    private static $instance = null;

    private function __construct() {
        add_action('woocommerce_cart_collaterals', [$this, 'display_new_arrivals_in_cart']);
        add_action('init', [$this, 'handle_ecom_logging_redirect']);
        add_action('wp_head', [$this, 'custom_inline_css']);

        add_action('wp_footer', function() {
            if (is_cart()) {
                $this->display_new_arrivals_in_cart();
            }
        });
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function display_new_arrivals_in_cart() {
        if (get_option('selected_cart_page_feature') !== 'cart_new_arrival' || !is_cart()) {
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
                    'after'     => date('Y-m-d H:i:s', strtotime('-30 days')),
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
                $products[] = [
                    'id'    => get_the_ID(),
                    'title' => get_the_title(),
                    'link'  => get_permalink(),
                    'image' => get_the_post_thumbnail_url(get_the_ID(), 'full')
                ];
                echo '<li>';
                echo '<a href="' . esc_url(get_permalink()) . '">';
                echo get_the_post_thumbnail(get_the_ID(), 'thumbnail');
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
        $json_dir = WP_CONTENT_DIR . '/cart/new_arrivals/';
    
        // Ensure directory exists
        if (!file_exists($json_dir)) {
            if (!wp_mkdir_p($json_dir)) {
                error_log("Failed to create directory: " . $json_dir); 
                return;
            }
        }
    
        $json_file = $json_dir . 'new_arrivals.json';
    
        $json_data = json_encode($products, JSON_PRETTY_PRINT);
        if (file_put_contents($json_file, $json_data) === false) {
            error_log("Failed to write JSON file: " . $json_file); 
        }
    }

    public function handle_ecom_logging_redirect() {
        if (get_option('selected_checkout_page_feature') !== 'cart_new_arrival') {
            return;
        }

        error_log('loggss');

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
    

    public function custom_inline_css() {
        echo '<style>
            .cart-new-arrivals {
                margin: 20px 0;
                padding: 15px;
                background-color: #f9f9f9;
                border: 1px solid #e0e0e0;
                border-radius: 5px;
            }
            .cart-new-arrivals h2 {
                font-size: 1.5em;
                text-align: center;
                margin-bottom: 15px;
            }
            .new-arrivals-wrapper {
                display: flex;
                flex-wrap: wrap;
                gap: 20px;
                justify-content: center;
            }
            .new-arrivals-products {
                list-style: none;
                margin: 0;
                padding: 0;
                display: flex;
                flex-wrap: wrap;
                justify-content: center;
                gap: 15px;
            }
            .new-arrivals-products li {
                flex: 0 1 calc(20% - 15px);
                background-color: #fff;
                padding: 10px;
                border: 1px solid #ddd;
                border-radius: 5px;
                text-align: center;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .new-arrivals-products li a {
                text-decoration: none;
                color: inherit;
                display: block;
            }
            .new-arrivals-products li img {
                max-width: 100%;
                height: auto;
                border-radius: 5px;
                margin-bottom: 10px;
            }
        </style>';
    }
}
