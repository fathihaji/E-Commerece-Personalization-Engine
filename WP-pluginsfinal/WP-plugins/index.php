<?php

namespace Smackcoders\EPE;

/*
Plugin Name: Personalization Engine
Description: A custom plugin to create a dashboard with Home page, Product Page, Cart Page and checkout page tabs.
Version: 1.0
Author: M.Fathima Hajira
*/




use Smackcoders\EPE\Connector;

if (!defined('ABSPATH')) {
    exit;
}

define('SMACK_EPE_PLUGIN_FILE', __FILE__);
 
define('SMACK_EPE_PLUGIN_URL', plugin_dir_url(__FILE__));

define('SMACK_EPE_PLUGIN_PATH', plugin_dir_path(__FILE__)); 

define('SMACK_EPE_PLUGIN_PATH_DIR', plugin_dir_path(__DIR__));

require_once SMACK_EPE_PLUGIN_PATH. 'includes/class-epe-connector.php';

register_activation_hook(__FILE__, ['Smackcoders\EPE\InstallDB', 'activate']);



Connector::get_instance();


