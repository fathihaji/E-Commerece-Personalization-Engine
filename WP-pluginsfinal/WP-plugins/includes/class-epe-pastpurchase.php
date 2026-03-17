<?php

namespace Smackcoders\EPE;

class Pastpurchase {

    private static $instance = null;

    private function __construct() {
        add_action('init', [$this, 'export_purchase_and_recently_viewed_json']);
        add_action('init', [$this, 'send_json_to_api']);
        add_action('wp', [$this, 'track_recently_viewed_product']);
        add_action('rest_api_init', [$this, 'register_purchase_history_endpoint']);

        // Ensure REST API registration
        if (defined('REST_REQUEST') && REST_REQUEST) {
            error_log("Forcing REST API registration");
            $this->register_purchase_history_endpoint();
        }

        // AJAX handlers for purchase images
        add_action('wp_ajax_get_purchase_images', [$this, 'get_purchase_images']);
        add_action('wp_ajax_nopriv_get_purchase_images', [$this, 'get_purchase_images']);

        add_action('wp_ajax_get_purchase_image_ajax',  [$this,'get_purchase_image_ajax']);
        add_action('wp_ajax_nopriv_get_purchase_image_ajax',  [$this,'get_purchase_image_ajax']);
        add_action('woocommerce_order_status_completed',[$this, 'epe_update_purchase_count']);


        // Schedule cron jobs
        add_action('wp', [$this, 'schedule_cron_jobs']);
        add_action('epe_cron_export_data', [$this, 'export_purchase_and_recently_viewed_json']);
        add_action('epe_cron_send_json', [$this, 'send_json_to_api']);

        add_action('wp_enqueue_scripts', function() {
            wp_enqueue_script('epe-purchase-popup', plugin_dir_url(__FILE__) . 'js/script.js', ['jquery'], null, true);
            wp_localize_script('epe-purchase-popup', 'epePurchaseData', [
                'ajax_url' => admin_url('admin-ajax.php')
            ]);
        });

        add_action('wp_footer',  [$this,'get_purchase_image_shop']);
    }

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function get_all_users_purchase_history() {
        $orders = wc_get_orders([
            'limit'  => -1,
            'status' => ['completed', 'processing'],
        ]);

        $purchase_history = [];

        foreach ($orders as $order) {
            $user_id = $order->get_user_id();
            $billing_email = $order->get_billing_email();
            $actual_user_id = $user_id && $user_id > 0 ? $user_id : 'guest_' . md5($billing_email);

            $items = [];
            foreach ($order->get_items() as $item) {
                $items[] = [
                    'product_id'   => $item->get_product_id(),
                    'product_name' => $item->get_name(),
                    'quantity'     => $item->get_quantity(),
                    'total'        => $item->get_total(),
                ];
            }

            $purchase_history[] = [
                'order_id'   => $order->get_id(),
                'user_id'    => $actual_user_id,
                'order_date' => $order->get_date_created()->date('Y-m-d H:i:s'),
                'items'      => $items,
            ];
        }

        return $purchase_history;
    }

    public function get_recently_viewed_products() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';

        return $wpdb->get_results("SELECT user_id, product_id, event_time AS timestamp FROM $table_name WHERE event_type = 'view' ORDER BY event_time DESC LIMIT 100", ARRAY_A);
    }

    public function track_recently_viewed_product() {
        if (!is_singular('product')) return;

        global $wpdb;
        $table_name = $wpdb->prefix . 'ecom_personalization_interactions';
        $product_id = get_the_ID();
        $user_id = is_user_logged_in() ? get_current_user_id() : 'guest_' . $_SERVER['REMOTE_ADDR'];
        $timestamp = current_time('mysql');

        $wpdb->insert($table_name, [
            'user_id'    => $user_id,
            'product_id' => $product_id,
            'event_type' => 'view',
            'timestamp'  => $timestamp,
        ]);
    }

    public function export_purchase_and_recently_viewed_json() {
        $data = [
            'purchase_history' => $this->get_all_users_purchase_history(),
            'recently_viewed'  => $this->get_recently_viewed_products(),
        ];

        file_put_contents(WP_CONTENT_DIR . '/purchase_history.json', json_encode($data, JSON_PRETTY_PRINT));
    }

    public function register_purchase_history_endpoint() {
        register_rest_route('epe/v1', '/purchase-history/', [
            'methods'             => 'GET',
            'callback'            => [$this, 'serve_json_file'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function serve_json_file() {
        $file_path = WP_CONTENT_DIR . '/purchase_history.json';

        if (!file_exists($file_path)) {
            return new \WP_Error('no_data', 'Purchase history file not found', ['status' => 404]);
        }

        return rest_ensure_response(json_decode(file_get_contents($file_path), true));
    }

    public function send_json_to_api() {
        error_log("send_json_to_api");
        return home_url('/wp-json/epe/v1/purchase-history/');
    }

    public function schedule_cron_jobs() {
        if (!wp_next_scheduled('epe_cron_export_data')) {
            wp_schedule_event(time(), 'hourly', 'epe_cron_export_data');
        }
        if (!wp_next_scheduled('epe_cron_send_json')) {
            wp_schedule_event(time(), 'hourly', 'epe_cron_send_json');
        }
    }


    function epe_update_purchase_count($order_id) {
        if (!$order_id) return;
-
        $order = wc_get_order($order_id);
        if (!$order) return;

        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();

            // Get current purchase count
            $current_count = (int) get_post_meta($product_id, '_purchase_count', true);

            // Increment by quantity purchased
            $new_count = $current_count + $item->get_quantity();

            // Update the meta
            update_post_meta($product_id, '_purchase_count', $new_count);
        }
    }

    
    public function get_purchase_images() {
        error_log('display images');
        $json_path = WP_CONTENT_DIR . '/purchase_history.json';

        if (!file_exists($json_path)) {
            wp_send_json_error('Purchase history not found');
        }


        $data = json_decode(file_get_contents($json_path), true);

        $product_ids = [];
        foreach ($data['purchase_history'] as $order) {
            foreach ($order['items'] as $item) {
                $product_ids[] = $item['product_id'];
            }
        }

        $product_ids = array_unique($product_ids);

        $images = [];
        foreach ($product_ids as $pid) {
            $image_url = get_the_post_thumbnail_url($pid, 'medium');
            if ($image_url) {
                $images[] = [
                    'product_id' => $pid,
                    'image_url'  => $image_url,
                    'title'      => get_the_title($pid),
                ];
            }
        }

        wp_send_json_success($images);
    }

    public function get_purchase_image_ajax() {
        error_log('get_purchase_image_ajax called');

        $json_path = WP_CONTENT_DIR . '/purchase_history.json';
    
        if (!file_exists($json_path)) {
            wp_send_json_error('Purchase history not found');
        }
    
        $data = json_decode(file_get_contents($json_path), true);
        $purchase_counts = [];
    
        // Count frequency of each product
        foreach ($data['purchase_history'] as $order) {
            foreach ($order['items'] as $item) {
                $pid = $item['product_id'];
                $qty = $item['quantity'];
                if (!isset($purchase_counts[$pid])) {
                    $purchase_counts[$pid] = 0;
                }
                $purchase_counts[$pid] += $qty;
            }
        }
    
        // Sort by quantity
        arsort($purchase_counts);
        $top_20 = array_slice(array_keys($purchase_counts), 0, 20);
    
        $html = '<div class="top-purchased-wrapper" style="display: flex; flex-wrap: wrap; gap: 10px;">';
        foreach ($top_20 as $pid) {
            $thumb = get_the_post_thumbnail($pid, 'thumbnail');
            $title = get_the_title($pid);
            $link  = get_permalink($pid);
    
            $html .= '<div class="product" style="text-align:center;">';
            $html .= '<a href="' . esc_url($link) . '">' . $thumb . '</a>';
            $html .= '<p>' . esc_html($title) . '</p>';
            $html .= '</div>';
        }
        $html .= '</div>';
    
        wp_send_json_success(['html' => $html]);
    }

    

    function get_purchase_image_shop() {
        if (is_shop() && isset($_GET['show_purchase_popup'])) {
            ?>
            <div id="purchase-popup-overlay" style="display:none;">
                <div id="purchase-popup-content">
                    <span id="purchase-popup-close">&times;</span>
                    <div id="purchase-popup-body">
                        <!-- AJAX content will be loaded here -->
                    </div>
                </div>
            </div>
            <style>
                #purchase-popup-overlay {
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(0,0,0,0.6);
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    z-index: 9999;
                }
                #purchase-popup-content {
                    background: #fff;
                    padding: 20px;
                    border-radius: 10px;
                    max-width: 800px;
                    width: 90%;
                    max-height: 80vh;
                    overflow-y: auto;
                    position: relative;
                }
                #purchase-popup-close {
                    position: absolute;
                    top: 10px;
                    right: 15px;
                    font-size: 22px;
                    cursor: pointer;
                }
            </style>
            <script>
            jQuery(document).ready(function($) {
                if (window.location.href.includes('show_purchase_popup=true')) {
                    $.ajax({
                        url: epePurchaseData.ajax_url,
                        method: 'POST',
                        data: {
                            action: 'get_purchase_image_ajax'
                        },
                        success: function(response) {
                            if (response.success) {
                                $('#purchase-popup-body').html(response.data.html);
                                $('#purchase-popup-overlay').fadeIn();
                            } else {
                                console.log('Error:', response);
                            }
                        }
                    });

                    // Close popup
                    $(document).on('click', '#purchase-popup-close', function() {
                        $('#purchase-popup-overlay').fadeOut();
                    });
                }
            });
            </script>
            <?php
        }
    }

    
}

// Init the class
Pastpurchase::get_instance();
