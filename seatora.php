<?php
/**
 * Plugin Name:       Seatora – Restaurant POS, Reservations & Kitchen Display
 * Description:       Run your restaurant floor from wp-admin: table POS, kitchen display, table reservations, customers and sales reports.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Taslim Hossain
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seatora
 * Domain Path:       /languages
 *
 * @package Seatora
 */

defined( 'ABSPATH' ) || exit;

define( 'SEATORA_VERSION', '0.1.0' );
define( 'SEATORA_FILE', __FILE__ );
define( 'SEATORA_PATH', plugin_dir_path( __FILE__ ) );
define( 'SEATORA_URL', plugin_dir_url( __FILE__ ) );

require_once SEATORA_PATH . 'includes/class-autoloader.php';
\Seatora\Autoloader::register();

register_activation_hook( __FILE__, array( '\Seatora\Install\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\Seatora\Install\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\Seatora\Plugin', 'instance' ) );
