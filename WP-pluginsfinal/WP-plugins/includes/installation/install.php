<?php

namespace Smackcoders\EPE;

class InstallDB {
    private static $instance = null;

    private function __construct() {
        
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function activate() {
        self::create_ecom_personalization_interactions_table();
        self::create_ecom_personalization_recommendations_table();
        self::create_ecom_personalization_settings_table();
        
    }

    public static function create_ecom_personalization_interactions_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';
    
        $charset_collate = $wpdb->get_charset_collate();
    
        $sql = "CREATE TABLE $table_name (
            interaction_id INT(11) NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            product_id BIGINT(20) UNSIGNED NOT NULL,
            event_type ENUM('view', 'click', 'add_to_cart', 'purchase') NOT NULL,
            event_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (interaction_id),
            KEY user_id (user_id),
            KEY product_id (product_id)
        ) $charset_collate;";
    
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    
        if (!empty($wpdb->last_error)) {
            error_log('[ERROR] Failed to create ecom_personalization_interactions table: ' . $wpdb->last_error);
        }
    }
    

    
    public static function create_ecom_personalization_recommendations_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_recommendations';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id BIGINT UNSIGNED NOT NULL,
            recommended_product_id BIGINT UNSIGNED NOT NULL,
            score INT NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY unique_pair (product_id, recommended_product_id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

    
        if (!empty($wpdb->last_error)) {
            error_log('[ERROR] Failed to create ecom_personalization_recommendations table: ' . $wpdb->last_error);
        }
    }

    public static function create_ecom_personalization_settings_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_settings';
    
        $charset_collate = $wpdb->get_charset_collate();
    
        $sql = "CREATE TABLE $table_name (
            setting_key VARCHAR(50) NOT NULL,
            setting_value VARCHAR(255) NOT NULL,
            PRIMARY KEY (setting_key)
        ) $charset_collate;";
    
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    
        if (!empty($wpdb->last_error)) {
            error_log('[ERROR] Failed to create ecom_personalization_settings table: ' . $wpdb->last_error);
        }
    }

     
        

}

// Initialize the class to follow the Singleton pattern
InstallDB::get_instance();