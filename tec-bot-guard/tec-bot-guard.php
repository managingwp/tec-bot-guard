<?php
/**
 * Plugin Name: TEC Bot Guard
 * Description: Companion plugin for The Events Calendar that limits server resource usage from AI and scraping bots hitting dynamic event archive URLs. Blocks, caches, and rate-limits bot traffic before the full WordPress + TEC init runs.
 * Version: 1.0.0
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: TEC Bot Guard Contributors
 * Author URI: https://github.com/managingwp/tec-bot-guard
 * Text Domain: tec-bot-guard
 * Domain Path: /lang
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package TEC_Bot_Guard
 */

/*
Copyright 2026 TEC Bot Guard Contributors

This program is free software; you can redistribute it and/or
modify it under the terms of the GNU General Public License
as published by the Free Software Foundation; either version 2
of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
*/

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

define( 'TEC_BOT_GUARD_VERSION', '1.0.0' );
define( 'TEC_BOT_GUARD_FILE', __FILE__ );
define( 'TEC_BOT_GUARD_DIR', __DIR__ );
define( 'TEC_BOT_GUARD_URL', plugin_dir_url( __FILE__ ) );

// Load the autoloader.
require_once TEC_BOT_GUARD_DIR . '/src/autoload.php';

/**
 * Boot the plugin.
 *
 * @return void
 */
function tec_bot_guard_boot() {
	\TEC_Bot_Guard\Plugin::instance();
}
add_action( 'plugins_loaded', 'tec_bot_guard_boot', 5 );

// Activation / deactivation hooks.
register_activation_hook( __FILE__, [ '\TEC_Bot_Guard\Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ '\TEC_Bot_Guard\Activator', 'deactivate' ] );
