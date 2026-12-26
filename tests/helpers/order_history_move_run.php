<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Prints the totals of an order history while a move of the base currency
 * may be open: as the designed My Account lists them and as the classic one
 * writes them. The rows and the move are
 * the first argument, as JSON; one JSON object is printed for
 * tests/my_account_order_currency_test.php. A process of its own, because
 * the open move is read once a request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

$case = json_decode((string) $argv[1], true);
$queries = 0;

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('BASE_CURRENCY_SYMBOL', '&#8378;');

function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { global $case; return (($name === 'base_currency_move') && isset($case['move'])) ? json_encode($case['move']) : ''; }
function db_items($sql) {
	global $queries;
	$queries++;

	return array(array('code' => 'TRY', 'symbol' => '&#8378;'), array('code' => 'USD', 'symbol' => '$'), array('code' => 'EUR', 'symbol' => '&euro;'));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_order.php');

$answer = array('list' => array(), 'classic' => array());

foreach ($case['orders'] as $order) {
	$answer['list'][] = pg_sw_list_account_order_total($order);
	$answer['classic'][] = html_entity_decode(strip_tags(pg_order_total_html($order)), ENT_QUOTES, 'UTF-8');
}

$answer['queries'] = $queries;
echo json_encode($answer);
