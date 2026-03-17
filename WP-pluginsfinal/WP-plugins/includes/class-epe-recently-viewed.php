<?php 
namespace Smackcoders\EPE; 

class RecentlyViewed {

    private static $instance = null;

    private function __construct() {
        add_action('template_redirect', [$this, 'track_recently_viewed_product']);

        add_action('woocommerce_after_shop_loop', [$this, 'display_recently_viewed_products']);

        add_action('wp_head', [$this, 'custom_inline_css']);
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function track_recently_viewed_product() {
        if (get_option('selected_product_page_feature') !== 'recently_viewed') {
            return;
        }
        error_log('recently');
    
        if (!is_product()) {
            return;
        }

        global $post, $wpdb, $current_user;
        wp_get_current_user();
    
        if (!$post) {
            return;
        }
    
        $user_id = $current_user->ID ? $current_user->ID : 0;
        $product_id = $post->ID;
        $product_name = $post->post_title;
        $product_url = get_permalink($product_id);
        $product_image = get_the_post_thumbnail_url($product_id, 'thumbnail');
    
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';

        if (!isset($_SESSION)) {
            session_start();
        }
        $session_key = "viewed_product_" . $product_id;
        if (isset($_SESSION[$session_key])) {
            return;
        }
        $_SESSION[$session_key] = true;

        $wpdb->insert($table_name, [
            'user_id'    => $user_id,
            'product_id' => $product_id,
            'event_type' => 'view',
            'event_time' => current_time('mysql')
        ], ['%d', '%d', '%s', '%s']);
    
        // Store in JSON file
        $this->store_recently_viewed_in_json($user_id, $product_id, $product_name, $product_url, $product_image);
    }
    
    private function store_recently_viewed_in_json($user_id, $product_id, $product_name, $product_url, $product_image) {
        $dir = WP_CONTENT_DIR . '/products/recently_viewed/';
        $file_path = $dir . 'recently_history.json';
    
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }
    
        $product = wc_get_product($product_id);
        $categories = [];
        $tags = [];
    
        if ($product) {
            $category_terms = get_the_terms($product_id, 'product_cat');
            if (!empty($category_terms) && !is_wp_error($category_terms)) {
                foreach ($category_terms as $category) {
                    $categories[] = $category->name;
                }
            }
    
            $tag_terms = get_the_terms($product_id, 'product_tag');
            if (!empty($tag_terms) && !is_wp_error($tag_terms)) {
                foreach ($tag_terms as $tag) {
                    $tags[] = $tag->name;
                }
            }
        }
    
        // Load existing data if available
        $data = [];
        if (file_exists($file_path)) {
            $json_content = file_get_contents($file_path);
            $data = json_decode($json_content, true);
            if (!is_array($data)) {
                $data = [];
            }
        }
    
        $new_entry = [
            'user_id'      => $user_id,
            'product_id'   => $product_id,
            'product_name' => $product_name,
            'product_url'  => $product_url,
            'product_image'=> $product_image,
            'categories'   => $categories,
            'tags'         => $tags,
            'viewed_at'    => current_time('mysql')
        ];
    
        $data[] = $new_entry;
    
        file_put_contents($file_path, json_encode($data, JSON_PRETTY_PRINT));
    }
    

    public function display_recently_viewed_products() {
        if (get_option('selected_product_page_feature') !== 'recently_viewed') {
            return;
        }

        if (!is_shop() && !is_product_category() && !is_product_tag()) {
            return;
        }

        global $wpdb, $current_user;
        wp_get_current_user();

        $user_id = $current_user->ID ? $current_user->ID : 0;
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';

        $recently_viewed = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT product_id FROM $table_name WHERE user_id = %d AND event_type = 'view' ORDER BY event_time DESC LIMIT 5",
                $user_id
            )
        );

        if (!empty($recently_viewed)) {
            echo '<h2>Recently Viewed Products</h2>';
            echo '<ul class="recently-viewed-products">';

            foreach ($recently_viewed as $product) {
                $product_id = $product->product_id;
                $product_obj = wc_get_product($product_id);

                if ($product_obj) {
                    echo '<li>';
                    echo '<a href="' . get_permalink($product_id) . '">' . $product_obj->get_image() . '</a>';
                    echo '<a href="' . get_permalink($product_id) . '">' . esc_html($product_obj->get_name()) . '</a>';
                    echo '</li>';
                }
            }
            echo '</ul>';
        } else {
            echo '<p>No recently viewed products found.</p>';
        }
    }

    function custom_inline_css() {
        echo '<style>
        .recently-viewed-products {
            display: flex !important;
            flex-wrap: wrap !important;
            gap: 20px !important;
            justify-content: center !important;
        }
          
        .recently-viewed-products li {
            list-style-type: none;
            text-align: center;
            max-width: 200px;
            margin: 10px;
        }
          
        .recently-viewed-products li a {
            display: block;
            text-decoration: none;
            color: inherit;
        }
          
        .recently-viewed-products li img {
            width: 100%;
            height: auto;
            border-radius: 8px;
            margin-bottom: 10px;
        }
          
        .recently-viewed-products li a:hover {
            opacity: 0.8;
        }
        </style>';
    }
}


