<?php
/**
 * Plugin Name: API Key Management
 * Description: Building a SASS on WordPress and need something to manage your API keys? - Here it is!
 * Version: 1.0.0
 * Author: Souptik Datta
 * Author URI: https://profiles.wordpress.org/souptik/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: api-key-management
 *
 * @package api-key-management
 */

namespace Souptik\APIKeyManagement;

define( 'SD_API_KEY_MANAGEMENT_PATH', untrailingslashit( __DIR__ ) );

// Load plugin files.
require_once SD_API_KEY_MANAGEMENT_PATH . '/inc/namespace.php';
