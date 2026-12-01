<?php
/**
 * Plugin Name:       Peerdby
 * Plugin URI:        https://github.com/PeerdBy-org/peerdby-plugin-wordpress/wiki
 * Description:       Shows the Peerdby certification of your posts and pages: the statement, the structured data, the badge and an optional Markdown version.
 * Version:           0.1.0
 * Requires at least: 7.1
 * Requires PHP:      7.4
 * Author:            Peerdby
 * Author URI:        https://www.peerdby.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       peerdby
 * Domain Path:       /languages
 *
 * @package Peerdby
 */

defined( 'ABSPATH' ) || exit;

define( 'PEERDBY_PLUGIN_VERSION', '0.1.0' );
define( 'PEERDBY_PLUGIN_FILE', __FILE__ );
define( 'PEERDBY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once PEERDBY_PLUGIN_DIR . 'src/class-autoloader.php';

\Peerdby\WordPress\Autoloader::register();

register_activation_hook( __FILE__, array( \Peerdby\WordPress\Scheduler::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Peerdby\WordPress\Scheduler::class, 'unschedule' ) );

add_action( 'plugins_loaded', array( \Peerdby\WordPress\Plugin::class, 'boot' ) );
