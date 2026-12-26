<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the main menu's To ship request (pg_panel_menu_to_ship_count()) while
 * the number is a kept one, and prints its answer. A process of its own, as a
 * request is: only what the handler loads is there. Without a database the
 * number is kept in the session, which is where this one is put.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('PG_PANEL_ACTIONS', true);
define('ECOMMERCE', true);
define('ECOMMERCE_SHIPPING', $argv[1] === '1');
define('USER_MANAGE_ECOMMERCE', true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_counts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');

function validate_token() { return true; }

$now = time();
$_SESSION = array('software' => array('menu_counts' => array('to_ship' => pg_menu_count_text(
	array('count' => 7, 'oldest' => $now - 90 * 86400, 'older' => 3, 'at' => $now, 'tried' => $now)))));

$loaded = function_exists('pg_dashboard_ops_shipping_scope');
$answer = pg_panel_menu_to_ship_count(array(), 'menu_to_ship_count');

echo '@@RESULT@@' . json_encode(array('loaded_before' => $loaded, 'answer' => $answer));
