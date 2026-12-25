<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads placed orders over an in-memory SQLite database as a visitor who has
 * picked another currency than the shop's: the currency each order is kept
 * in, an amount of it, its field values and a line's tax. The orders and an
 * open move of the base currency are the first argument, as JSON; one JSON
 * object is printed for tests/order_view_charged_total_test.php. A process of
 * its own, because a visitor's currency is made of constants.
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

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('BASE_CURRENCY_SYMBOL', '&#8378;');
define('VISITOR_CURRENCY_CODE', 'USD');
define('VISITOR_CURRENCY_CODE_FOR_OUTPUT', ' USD');
define('VISITOR_CURRENCY_SYMBOL', '$');
define('VISITOR_CURRENCY_EXCHANGE_RATE', '0.02');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE currencies (id INTEGER, code TEXT, symbol TEXT)");
$pdo->exec("INSERT INTO currencies VALUES (1, 'TRY', '&#8378;'), (2, 'USD', '$'), (3, 'EUR', '&euro;')");
$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT, order_date INTEGER, charged_currency TEXT, charged_rate TEXT, market_id INTEGER, currency_code TEXT, gift_card_discount INTEGER, refunded_amount INTEGER,
	refund_status TEXT, tax_exempt INTEGER)");

foreach ($case['orders'] as $id => $row) {
	$pdo->prepare("INSERT INTO orders VALUES (?, 'complete', ?, ?, '0', ?, 'USD', 2500, 1000, 'refunded', 0)")->execute(array($id, $row['date'] ?? 500, $row['charged'] ?? '', $row['market'] ?? 0));
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return ($table === 'orders') && (($column === '') || in_array($column, array_column(db_items('PRAGMA table_info(orders)'), 'name'), true)); }
function pg_config_text($name) { global $case; return (($name === 'base_currency_move') && isset($case['move'])) ? json_encode($case['move']) : ''; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function pg_vat_order_columns($order_id) { return array(); }
function pg_vat_customer_billing($row, $offered) { return array('note' => '', 'tax_exempt' => false); }
function pg_order_refund_state_of($order_id) { return ''; }
function pg_market_pricing() { return false; }
function pg_visitor_price($amount) { return $amount * 0.02; }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_entity_fields.php');

$answer = array();

foreach (array_keys($case['orders']) as $id) {
	$symbol = (string) ($case['symbol'] ?? '');
	$ctx = array('currency_symbol' => '$', 'order_symbol' => $symbol, 'date_format' => 'Y-m-d');
	$order = pg_sw_entity_values('order', pg_sw_entity_order_read($id), $ctx);
	$line = pg_sw_entity_values('order_line', pg_sw_entity_order_line_event(array('order_id' => $id, 'calendar_event_id' => 0, 'tax_total' => 9275)), $ctx);
	$answer[$id] = array(
		'total' => pg_order_money(pg_order_kept_in($id), 55648, $symbol),
		'gift_card' => $order['__order_gift_card_discount'],
		'refunded' => $order['__order_refunded_amount'],
		'code' => $order['__order_currency'],
		'line_tax' => $line['__item_vat'],
	);
}

echo json_encode($answer);
