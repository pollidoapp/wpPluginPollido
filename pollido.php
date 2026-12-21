<?php
/**
 * Plugin Name: Pollido
 * Plugin URI: https://pollido.com
 * Description: Pollido kampanyalarını WordPress sitelerinde göstermek, yönetmek ve etkileşimleri ölçmek için entegrasyon eklentisi.
 * Version: 0.3.2
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Pollido
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pollido
 * Domain Path: /languages
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POLLIDO_WP_VERSION', '0.3.2' );
define( 'POLLIDO_WP_FILE', __FILE__ );
define( 'POLLIDO_WP_DIR', plugin_dir_path( __FILE__ ) );
define( 'POLLIDO_WP_URL', plugin_dir_url( __FILE__ ) );

require_once POLLIDO_WP_DIR . 'includes/class-pollido-security.php';
require_once POLLIDO_WP_DIR . 'includes/class-pollido-storage.php';
require_once POLLIDO_WP_DIR . 'includes/class-pollido-plugin.php';
require_once POLLIDO_WP_DIR . 'includes/class-pollido-standard-events.php';
require_once POLLIDO_WP_DIR . 'includes/class-pollido-rest.php';
require_once POLLIDO_WP_DIR . 'includes/class-pollido-admin.php';

register_activation_hook( POLLIDO_WP_FILE, array( 'Pollido_Plugin', 'activate' ) );

Pollido_Plugin::instance()->init();
