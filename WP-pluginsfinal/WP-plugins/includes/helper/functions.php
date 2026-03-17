<?php

namespace Smackcoders\EPE;

class Functions {

    private static $instance = null;

    private function __construct() {
        
        // add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_script']);
        add_action('wp_ajax_load_feature_content', [$this, 'load_feature_content']);
        add_action('wp_ajax_nopriv_load_feature_content', [$this, 'load_feature_content']);
        
        
    
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    // function enqueue_admin_script() {
    //     wp_enqueue_script('custom-admin-script', plugin_dir_url(__FILE__) . '../assets/js/script.js', ['jquery'], null, true);
    //     wp_localize_script('custom-admin-script', 'ajax_object', [
    //         'ajaxurl' => admin_url('admin-ajax.php'),
    //         'nonce'   => wp_create_nonce('nonce'),
    //     ]);
    // }

   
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


