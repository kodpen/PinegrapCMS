<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads placed orders over an in-memory SQLite database as a visitor who has
 * picked another currency than the shop's: the currency each order is kept
 * in, an amount of it, its field values and a line's tax; with "pages" also
 * what the classic order pages, a return's mail and refund and the order's
 * text message write. The
 * orders and an open move of the base currency are the first argument, as
 * JSON; one JSON object is printed for tests/order_view_charged_total_test.php
 * and tests/order_pages_base_move_test.php. A process of its own, because a
 * visitor's currency is made of constants.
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
function db_items($sql) { global $pdo, $queries; $queries[] = $sql; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function pg_vat_order_columns($order_id) { return array(); }
function pg_vat_customer_billing($row, $offered) { return array('note' => '', 'tax_exempt' => false); }
function pg_order_refund_state_of($order_id) { return ''; }
function pg_market_pricing() { return false; }
function pg_visitor_price($amount) { return $amount * 0.02; }
function get_currency_amount($amount, $rate) { return $amount * $rate; }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_entity_fields.php');

$answer = array();

// The order display of the classic View Order, the receipt and its mails: an
// amount drawn inside it, and the reads of the orders table it takes.
if (!empty($case['pages'])) {
	define('EMAIL_ADDRESS', 'shop@example.test');
	$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, price INTEGER, quantity INTEGER, tax_total INTEGER, saved_for_later INTEGER)");
	$pdo->exec("CREATE TABLE products (id INTEGER, selection_type TEXT)");

	foreach (array('order_number', 'user_id', 'billing_first_name', 'billing_last_name', 'billing_country', 'billing_phone_number', 'type', 'total', 'payment_method') as $column) {
		$pdo->exec('ALTER TABLE orders ADD COLUMN ' . $column . " TEXT DEFAULT '0'");
	}

	$pdo->exec("UPDATE orders SET total = '55648'");

	// The text message's language and number say nothing of its currency.
	function pg_order_mail_lang($order, $build) { return $build(); }
	function pg_sms_number($input, $country = '') { return $input; }
	function pg_sms_dial($number) { return $number; }
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_messages.php');

	// The three functions alone, in a namespace whose stubs stand for what they
	// call beside the currency.
	$code = 'namespace OrderPages;
	function pg_return_load($id) { return array("id" => $id, "order_id" => $id, "items" => array()); }
	function pg_credit_points_lines_counted($order_id, $except_return_id = 0) { return array(); }
	function pg_return_units_open($quantities, $sold, $counts) { return $quantities; }
	function pg_order_mail_address($order_id) { return "buyer@example.test"; }
	function pg_return_tickets_lines($lines) { return $lines; }
	function pg_return_pieces_lines($items) { return $items; }
	function pg_return_rows_parts($returns) { return $returns; }
	function pg_person_name($first, $last) { return $first; }
	function pg_return_refund_payment_waiting($order) { return false; }
	function pg_return_counter_received($order) { return null; }
	function pg_return_refund_payment_left($total) { return $total; }
	function pg_order_gift_card_owed($order_id) { return 0; }
	function pg_return_refund_quantities($return) { return array(); }
	function pg_return_kept_of_return($order_id, $return_id) { return array("amount" => 0, "whole" => array(), "parts" => array()); }
	function pg_return_later_of_return($order_id, $return_id, $step = 1) { return array("amount" => 0, "lines" => array()); }
	function pg_return_refund_figures($return_id, $order, $quantities) { return array("estimate" => 55648, "lines" => array(), "step" => 1, "source" => null, "map" => null, "erp" => false); }
	function pg_payment_provider_without_keys($order) { return ""; }
	function pg_order_credited_unpaid($order) { return 0; }
	function pg_order_refund_left($order, $left) { return array("left" => $left, "paid_back" => 0); }
	';

	eval($code);
	require_once(__DIR__ . '/function_text.php');
	pg_test_functions_define(array('includes/fn/returns.php' => array('pg_return_money_text', 'pg_return_mail_context', 'pg_return_refund_plan')), 'OrderPages');

	foreach (array_keys($case['orders']) as $id) {
		$queries = array();
		$before = pg_order_display_begin($id);
		$page = html_entity_decode(prepare_price_for_output(55648, false, '', 'plain_text'), ENT_QUOTES, 'UTF-8');
		pg_order_display_end($before);
		$reads = count(preg_grep('/FROM orders/', $queries));
		$queries = array();
		$text = pg_sms_message_order($id)['fields']['total'];
		$text_reads = count(preg_grep('/FROM orders/', $queries));
		$answer[$id] = array(
			'page'  => $page,
			'mail'  => OrderPages\pg_return_money_text(55648, OrderPages\pg_return_mail_context($id)['currency']),
			'plan'  => OrderPages\pg_return_money_text(55648, OrderPages\pg_return_refund_plan(OrderPages\pg_return_load($id))['order']),
			'reads' => $reads,
			'text'  => $text,
			'text_reads' => $text_reads,
		);
	}

	echo json_encode($answer);
	exit;
}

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
