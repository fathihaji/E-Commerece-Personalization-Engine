<?php

namespace Smackcoders\EPE;

if(!defined('SMACK_EPE_PLUGIN_PATH')) {
    define('SMACK_EPE_PLUGIN_PATH' , plugin_dir_path(__FILE__));
}

require_once SMACK_EPE_PLUGIN_PATH . 'includes/helper/functions.php';
require_once SMACK_EPE_PLUGIN_PATH. 'includes/installation/install.php';
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-related-product.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-recently-viewed.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-new-arrival.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-most-popular.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-frequently-bought-together.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-cart-related.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-cart-recently.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-cart-newarrival.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-cart-popular.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-cart-boughttogether.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-check-related-product.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-check-recently-viewed.php'; 
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-check-newarrival.php';
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-check-popular.php';
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-check-boughttogether.php';
require_once SMACK_EPE_PLUGIN_PATH_DIR . 'WP-plugins/includes/class-epe-pastpurchase.php'; 







class Connector {
    private static $instance = null;

    // Component instances
    private static $Install_DB_instance = null;
    private static $Related_Product_instance = null;
    private static $Recently_Viewed_instance = null;
    private static $NewArrival_instance = null;
    private static $MostPopular_instance = null;
    private static $BoughtTogether_instance = null;
    private static $Cart_Related_instance = null;
    private static $Cart_RecentlyViewed_instance = null;
    private static $Cart_NewArrivals_instance = null;
    private static $Cart_MostPopular_instance = null;
    private static $Cart_bought_instance = null;
    private static $Checkout_Related_instance = null;
    private static $Checkout_Recently_instance = null;
    private static $Checkout_NewArrival_instance = null; 
    private static $Checkout_popular_instance = null;   
    private static $Checkout_boughttogether_instance = null;
    private static $Pastpurchase_instance = null; 
    private static $Functions_instance = null;


    private function __construct() {
        add_action('admin_menu', [self::class, 'custom_dashboard_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_dashboard_scripts']);

        // AJAX for products
        add_action('wp_ajax_handle_product_option_selection', [self::class,'handle_product_option_selection']);
        add_action('wp_ajax_nopriv_handle_product_option_selection', [self::class,'handle_product_option_selection']);
        add_action('wp_ajax_reset_product_option', [self::class, 'reset_product_option']);
        add_action('wp_ajax_nopriv_reset_product_option', [self::class, 'reset_product_option']);

        // AJAX for cart 
        add_action('wp_ajax_handle_cart_option_selection', [self::class,'handle_cart_option_selection']);
        add_action('wp_ajax_nopriv_handle_cart_option_selection', [self::class, 'handle_cart_option_selection']);
        add_action('wp_ajax_reset_cart_option', [self::class, 'reset_cart_option']);
        add_action('wp_ajax_nopriv_reset_cart_option', [self::class, 'reset_cart_option']);

        // AJAX for checkout
        add_action('wp_ajax_handle_checkout_option_selection', [self::class,'handle_checkout_option_selection']);
        add_action('wp_ajax_nopriv_handle_checkout_option_selection', [self::class, 'handle_checkout_option_selection']);
        add_action('wp_ajax_reset_checkout_option', [self::class, 'reset_checkout_option']);
        add_action('wp_ajax_nopriv_reset_checkout_option', [self::class, 'reset_checkout_option']);

        add_action('wp_ajax_load_feature_content', [$this, 'load_feature_content']);
        add_action('wp_ajax_nopriv_load_feature_content', [$this, 'load_feature_content']);
        
    
    }

    public static function get_instance() {
        if (Connector::$instance === null) {
            Connector::$instance = new Connector();

            Connector::$Install_DB_instance         = InstallDB::get_instance();
            Connector::$Related_Product_instance    = RelatedProduct::get_instance();
            Connector::$Recently_Viewed_instance     = RecentlyViewed::get_instance();
            Connector::$NewArrival_instance          = NewArrival::get_instance();
            Connector::$MostPopular_instance         = MostPopular::get_instance();
            Connector::$BoughtTogether_instance      = BoughtTogether::get_instance();
            Connector::$Cart_Related_instance        = CartRelated::get_instance();
            Connector::$Cart_RecentlyViewed_instance = CartRecentlyViewed::get_instance();
            Connector::$Cart_NewArrivals_instance    = CartNewArrivals::get_instance();
            Connector::$Cart_MostPopular_instance    = CartMostPopular::get_instance();
            Connector::$Cart_bought_instance         = Cartbought::get_instance();
            Connector::$Checkout_Related_instance    = CheckoutRelated::get_instance();
            Connector::$Checkout_Recently_instance = CheckoutRecently::get_instance(); 
            Connector::$Checkout_NewArrival_instance = CheckoutNewArrival::get_instance(); 
            Connector::$Checkout_popular_instance = CheckoutMostPopular::get_instance(); 
            Connector::$Checkout_boughttogether_instance = CheckoutBoughttogether::get_instance();
            Connector::$Pastpurchase_instance = Pastpurchase::get_instance();
            Connector::$Functions_instance         = Functions::get_instance();
        }
        return Connector::$instance;
    }
    
    public static function custom_dashboard_menu() {
        add_menu_page(
            'Custom Dashboard',
            'Personalization Engine',
            'manage_options',
            'custom-dashboard',
            [self::class, 'custom_dashboard_page'],
            'dashicons-admin-generic'
        );
    }

    public static function custom_dashboard_page() {
        include SMACK_EPE_PLUGIN_PATH. 'admin/views/dashboard.html';
    }

    public static function enqueue_dashboard_scripts() {
        // Enqueue dashboard JS and CSS
        wp_enqueue_script(
            'custom-dashboard-script',
            plugin_dir_url(__FILE__) . '../assets/js/script.js',
            ['jquery'],
            '1.0.0',
            true
        );
        wp_enqueue_style(
            'custom-dashboard-style',
            plugin_dir_url(__FILE__) . '../assets/css/style.css',
            [],
            '1.0.0'
        );
    
        wp_localize_script('custom-dashboard-script', 'dashboardAjax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'product_security' => wp_create_nonce('activate_product_class_nonce'),
            'cart_security' => wp_create_nonce('activate_cart_class_nonce'),
            'checkout_security' => wp_create_nonce('activate_checkout_class_nonce'),
        ]);
    
        // Enqueue shop popup scripts & styles ONLY on shop page
        if (is_shop()) {
            wp_enqueue_script(
                'epe-shop-popup',
                plugin_dir_url(__FILE__) . '../assets/js/script.js',
                ['jquery'],
                '1.0.0',
                true
            );
            wp_localize_script('epe-shop-popup', 'epePurchaseData', [
                'ajax_url' => admin_url('admin-ajax.php'),
            ]);
            wp_enqueue_style(
                'epe-popup-style',
                plugin_dir_url(__FILE__) . '../assets/css/style.css',
                [],
                '1.0.0'
            );
        }
    }
    

    public static function handle_product_option_selection() {
        check_ajax_referer('activate_product_class_nonce', 'security');

        update_option('selected_cart_page_feature', '');
        update_option('selected_checkout_page_feature', '');

        $option = isset($_POST['product_option']) ? sanitize_text_field($_POST['product_option']) : '';
    
        switch ($option) {
            case 'related-product':
                update_option('selected_product_page_feature', 'related-product');
                wp_send_json_success(['message' => 'Related Product content loaded.']);
                break;
            case 'recently_viewed':
                update_option('selected_product_page_feature', 'recently_viewed');
                wp_send_json_success(['message' => 'Recently Viewed Product content loaded.']);
                break;
            case 'new_arrival':
                update_option('selected_product_page_feature', 'new_arrival');
                wp_send_json_success(['message' => 'New Arrival Product content loaded.']);
                break;
            case 'most_popular':
                update_option('selected_product_page_feature', 'most_popular');
                wp_send_json_success(['message' => 'Most Popular Product content loaded.']);
                break;
            case 'frequently_bought_together':
                update_option('selected_product_page_feature', 'frequently_bought_together');
                wp_send_json_success(['message' => 'frequently bought together Product content loaded.']);
                break;
            
            
            default:
                wp_send_json_error(['message' => 'Invalid selection.']);
                return;
        }
    }

    public static function reset_product_option() {
        if (!check_ajax_referer('activate_product_class_nonce', 'security', false)) {
            wp_send_json_error(['message' => 'Nonce verification failed!']);
            return;
        }
    
        update_option('selected_product_page_feature', '');
        wp_send_json_success(['message' => 'Product option reset successfully.']);
    }
    

    public static function handle_cart_option_selection() {
        check_ajax_referer('activate_cart_class_nonce', 'security');

        update_option('selected_product_page_feature', '');
        update_option('selected_checkout_page_feature', '');
    
        $option = isset($_POST['cart_option']) ? sanitize_text_field($_POST['cart_option']) : '';
    
        switch ($option) {
            case 'cart_related_product':
                update_option('selected_cart_page_feature', 'cart_related_product');
                wp_send_json_success(['message' => 'Related Product content loaded on Cart Page.']);
                break;
            case 'cart_recently_viewed':
                update_option('selected_cart_page_feature', 'cart_recently_viewed');
                wp_send_json_success(['message' => 'Recently Viewed Product content loaded on Cart Page.']);
                break;
            case 'cart_new_arrival':
                update_option('selected_cart_page_feature', 'cart_new_arrival');
                wp_send_json_success(['message' => 'New Arrival Product content loaded on Cart Page.']);
                break;
            case 'cart_most_popular':
                update_option('selected_cart_page_feature', 'cart_most_popular');
                wp_send_json_success(['message' => 'Most Popular Product content loaded on Cart Page.']);
                break;
            case 'cart_frequently_bought_together':
                update_option('selected_cart_page_feature', 'cart_frequently_bought_together');
                wp_send_json_success(['message' => 'Frequently Bought Together content loaded on Cart Page.']);
                break;
            default:
                wp_send_json_error(['message' => 'Invalid selection.']);
                return;
        }
    }  
    
    public static function reset_cart_option() {
        check_ajax_referer('activate_cart_class_nonce', 'security');
    
        update_option('selected_cart_page_feature', '');
    
        wp_send_json_success(['message' => 'Cart option reset successfully.']);
    }

    public static function handle_checkout_option_selection() {
        check_ajax_referer('activate_checkout_class_nonce', 'security');

        update_option('selected_product_page_feature', '');
        update_option('selected_cart_page_feature', '');
    
        $option = isset($_POST['checkout_option']) ? sanitize_text_field($_POST['checkout_option']) : '';
    
        switch ($option) {
            case 'checkout_related_product':
                update_option('selected_checkout_page_feature', 'checkout_related_product');
                wp_send_json_success(['message' => 'Related Product content loaded on Checkout Page.']);
                break;
            case 'checkout_recently_viewed':
                update_option('selected_checkout_page_feature', 'checkout_recently_viewed');
                wp_send_json_success(['message' => 'Recently Viewed Product content loaded on Checkout Page.']);
                break;
            case 'checkout_new_arrival':
                update_option('selected_checkout_page_feature', 'checkout_new_arrival');
                wp_send_json_success(['message' => 'New Arrival Product content loaded on Checkout Page.']);
                break;
            case 'checkout_most_popular':
                update_option('selected_checkout_page_feature', 'checkout_most_popular');
                wp_send_json_success(['message' => 'Most Popular Product content loaded on Checkout Page.']);
                break;
            case 'checkout_frequently_bought_together':
                update_option('selected_checkout_page_feature', 'checkout_frequently_bought_together');
                wp_send_json_success(['message' => 'Frequently Bought Together content loaded on Checkout Page.']);
                break;
            default:
                wp_send_json_error(['message' => 'Invalid selection.']);
                return;
        }
    } 

    public static function reset_checkout_option() {
        check_ajax_referer('activate_checkout_class_nonce', 'security');
    
        update_option('selected_checkout_page_feature', '');
    
        wp_send_json_success(['message' => 'Checkout option reset successfully.']);
    }
    
    public function load_feature_content() {
        if (!isset($_POST['feature'])) {
            wp_die();
        }
        error_log('workinggggg');
    
        $feature = sanitize_text_field($_POST['feature']);
        $feature_path = plugin_dir_path(__FILE__) . "features/{$feature}.php";
    
        if (file_exists($feature_path)) {
            include $feature_path; // Load the selected feature's PHP file
        } else {
            echo "<p>Feature not found.</p>";
        }
    
        wp_die();
    }
}

Connector::get_instance();
