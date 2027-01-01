<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Takes one order through the doors that write a line's tax, over an
 * in-memory SQLite database and with the product's own functions, and prints
 * after each step the tax of every line, the named parts beside it and how
 * many queries the step made. The shop, its zones, the order and the steps are
 * the first argument, as JSON; for tests/tax_parts_doors_test.php. A process
 * of its own, because a shop is made of constants.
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
$case += array('include' => 0, 'step' => 1, 'currency' => 'CAD', 'certificates' => array(), 'names' => array(), 'exempt' => 0, 'ship_tos' => array(), 'billing' => array('CA', 'QC'),
	// For tests/order_tax_reason_test.php: a database with the column, further countries (code => their zone's rate, null for none) and products.
	'reason' => 0, 'vat_id' => '', 'by_country' => 0, 'countries' => array(), 'products' => array(), 'tax' => 1);

date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
define('PG_INIT_LOADED', true);
define('PG_TAX_AREA_SHRUNK', 'tax_area_shrunk_at');
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', (bool) $case['tax']);
define('ECOMMERCE_TAX_EXEMPT', true);
define('BASE_CURRENCY_CODE', $case['currency']);
define('ERP_ENABLED', false);

$tables = array(
	'config_text' => 'name, value',
	'countries' => "id INTEGER, code, name DEFAULT '', default_selected INTEGER",
	'states' => 'id INTEGER, country_id INTEGER, code, name',
	'tax_zones' => 'id INTEGER, tax_rate',
	'tax_zones_countries_xref' => 'tax_zone_id INTEGER, country_id INTEGER',
	'tax_zones_states_xref' => 'tax_zone_id INTEGER, state_id INTEGER',
	'tax_zone_taxes' => 'id INTEGER PRIMARY KEY, tax_zone_id INTEGER, name, rate, position INTEGER',
	'order_tax_parts' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, name, rate, amount INTEGER, position INTEGER',
	'contact_tax_exemptions' => 'contact_id INTEGER, country, state, valid_until',
	'orders' => "id INTEGER, user_id INTEGER, contact_id INTEGER, status, type, order_date INTEGER, tax_exempt INTEGER, vat_id, vat_checked_at, vat_request_id, billing_country, billing_state, prices_include_tax INTEGER, transaction_id, payment_method, order_number,
		discount INTEGER DEFAULT 0, tax INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0, refunded_amount INTEGER DEFAULT 0, refund_status DEFAULT '', billing_address_1 DEFAULT '', billing_city DEFAULT '', billing_zip_code DEFAULT ''",
	'ship_tos' => 'id INTEGER, order_id INTEGER, country, state, shipping_cost INTEGER DEFAULT 0, shipping_method_id INTEGER DEFAULT 0',
	'shipping_methods' => 'id INTEGER, stock_location_id INTEGER',
	'products' => 'id INTEGER, taxable INTEGER, tax_rate, tax_class, selection_type, recurring INTEGER, start INTEGER',
	'order_items' => "id INTEGER, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, price INTEGER, quantity INTEGER, tax INTEGER DEFAULT 0, tax_total INTEGER DEFAULT 0, tax_rate, tax_country, recurring_payment_period DEFAULT '', recurring_start_date DEFAULT '', saved_for_later INTEGER DEFAULT 0",
	'applied_gift_cards' => 'order_id INTEGER, code, amount INTEGER, old_balance INTEGER, new_balance INTEGER',
	'order_refunds' => 'order_id INTEGER, amount_cents INTEGER, refund_type, notes',
	'order_returns' => 'id INTEGER, order_id INTEGER, refunded_at INTEGER',
	'order_return_items' => 'id INTEGER PRIMARY KEY, return_id INTEGER, order_item_id INTEGER, quantity INTEGER',
);

if ($case['reason']) {
	$tables['order_items'] .= ", tax_reason DEFAULT ''";
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$statements = 0;

foreach ($tables as $name => $columns) {
	$pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');
}

// A query's rows as a mysqli_result holds them, every value a string.
class doors_rows
{
	public $rows;

	public function __construct($rows)
	{
		$this->rows = array_map(function ($row) {
			return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
		}, $rows);
	}
}

function db_q($sql, array $values = array())
{
	global $pdo, $statements;

	$statements++;
	$statement = $pdo->prepare(str_replace('GREATEST(', 'MAX(', $sql));
	$statement->execute(array_values($values));

	return $statement->columnCount() ? new doors_rows($statement->fetchAll(PDO::FETCH_ASSOC)) : true;
}
function doors_fetch($result) { return array_shift($result->rows); }
function db($sql) { return db_q($sql); }
function db_q_rows($sql, array $params = array()) { return db_q($sql, $params)->rows; }
function db_items($sql) { return db_q($sql)->rows; }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql)
{
	// The shop's charges hold tax.
	if (strpos($sql, 'erp_shipping_tax') !== false) {
		return 'included';
	}

	$row = db_item($sql);

	return $row ? reset($row) : '';
}
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function _eo_default_country() { return ''; }
// The answer above stands in for the express order's file.
function pg_widget_load($family) {}
function pg_config_text($name)
{
	global $case;

	// When a tax zone last lost a place.
	if ($name === 'tax_area_shrunk_at') {
		return (string) ($case['shrunk'] ?? '');
	}

	return ((($name === 'ecommerce_prices_include_tax') && $case['include']) || (($name === 'ecommerce_tax_by_country') && $case['by_country'])) ? '1' : '';
}
function pg_config_text_claim($name, $expected, $value) { return true; }
function pg_market_cart_step($order_id) { global $case; return $case['step']; }
// A cart back from its payment keeps its prices: repricing is another test's.
function pg_payment_is_return_mode($mode) { return true; }
function pg_preview_as_viewer() { return array('signed_in' => true, 'preview' => false, 'contact_id' => 7); }
function pg_schema_has($table, $column = null)
{
	global $tables;

	return isset($tables[$table]) && (($column === null) || (preg_match('/(^|,)\s*' . $column . '\b/', $tables[$table]) === 1));
}

// The functions of a module that read a mysqli_result, reading a doors_rows.
function doors_load($module, $only = null)
{
	$source = str_replace('mysqli_fetch_assoc(', 'doors_fetch(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));

	if ($only !== null) {
		$start = strpos($source, 'function ' . $only[0] . '(');
		$source = "<?php\n" . substr($source, $start, strpos($source, 'function ' . $only[1] . '(') - $start);
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdoors');
	file_put_contents($file, $source);
	require $file;
	unlink($file);
}

foreach (array('tax_inside', 'cart_tax_inside', 'tax_eu_rates', 'tax_shop_rate', 'vat_check', 'vat_checkout', 'tax_exemption', 'charges_untaxed', 'order_currency', 'order_discount_donation', 'tax_parts', 'tax_parts_order', 'tax_parts_lines', 'local_order') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

require_once PG_FUNCTIONS_DIR . '/includes/local_sale.php';

doors_load('ecommerce');
doors_load('forms', array('pg_zone_address_zones', 'generate_order_reference_code'));

function doors_insert($table, $row)
{
	global $pdo;

	$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}

// Quebec in a zone of its own, the rest of Canada in another.
doors_insert('countries', array('id' => 1, 'code' => 'CA', 'default_selected' => 1));
doors_insert('states', array('id' => 1, 'country_id' => 1, 'code' => 'QC', 'name' => 'Quebec'));
doors_insert('states', array('id' => 2, 'country_id' => 1, 'code' => 'ON', 'name' => 'Ontario'));
doors_insert('tax_zones', array('id' => 1, 'tax_rate' => '14.975'));
doors_insert('tax_zones', array('id' => 2, 'tax_rate' => '13.000'));
doors_insert('tax_zones_countries_xref', array('tax_zone_id' => 1, 'country_id' => 1));
doors_insert('tax_zones_countries_xref', array('tax_zone_id' => 2, 'country_id' => 1));
doors_insert('tax_zones_states_xref', array('tax_zone_id' => 1, 'state_id' => 1));
doors_insert('products', array('id' => 1, 'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard', 'selection_type' => '', 'recurring' => 0, 'start' => 0));
doors_insert('products', array('id' => 2, 'taxable' => 1, 'tax_rate' => '12.000', 'tax_class' => 'standard', 'selection_type' => '', 'recurring' => 0, 'start' => 0));
doors_insert('products', array('id' => 3, 'taxable' => 0, 'tax_rate' => null, 'tax_class' => 'standard', 'selection_type' => '', 'recurring' => 0, 'start' => 0));
doors_insert('orders', array('id' => 50, 'user_id' => 3, 'contact_id' => 7, 'status' => 'incomplete', 'type' => 'online', 'order_date' => 1800000000, 'tax_exempt' => $case['exempt'], 'vat_id' => $case['vat_id'],
	'billing_country' => $case['billing'][0], 'billing_state' => $case['billing'][1], 'prices_include_tax' => $case['include'], 'transaction_id' => '', 'payment_method' => '', 'order_number' => ''));

foreach ($case['products'] as $id => $product) {
	doors_insert('products', $product + array('id' => $id, 'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard', 'selection_type' => '', 'recurring' => 0, 'start' => 0));
}

foreach (array_keys($case['countries']) as $number => $code) {
	doors_insert('countries', array('id' => 10 + $number, 'code' => $code, 'default_selected' => 0));

	if ($case['countries'][$code] !== null) {
		doors_insert('tax_zones', array('id' => 10 + $number, 'tax_rate' => $case['countries'][$code]));
		doors_insert('tax_zones_countries_xref', array('tax_zone_id' => 10 + $number, 'country_id' => 10 + $number));
	}
}

foreach ($case['names'] as $zone => $names) {
	foreach (array_keys($names) as $position => $name) {
		doors_insert('tax_zone_taxes', array('tax_zone_id' => $zone, 'name' => $name, 'rate' => sprintf('%.3F', $names[$name]), 'position' => $position));
	}
}

foreach ($case['certificates'] as $place) {
	doors_insert('contact_tax_exemptions', array('contact_id' => 7, 'country' => $place[0], 'state' => $place[1], 'valid_until' => null));
}

foreach ($case['ship_tos'] as $id => $place) {
	doors_insert('ship_tos', array('id' => $id, 'order_id' => 50, 'country' => $place[0], 'state' => $place[1]));
}

// A line: product, price, quantity, recipient.
foreach ($case['lines'] as $id => $line) {
	doors_insert('order_items', array('id' => $id, 'order_id' => 50, 'product_id' => $line[0], 'price' => $line[1], 'quantity' => $line[2] ?? 1, 'ship_to_id' => $line[3] ?? 0));
}

$_GET = array('mode' => 'paid');
$_SESSION = array('ecommerce' => array('order_id' => 50));

$out = array();

foreach ($case['steps'] as $step) {
	$statements = 0;
	$answer = null;

	switch ($step[0]) {
		case 'checkout':
			update_order_item_taxes();
			break;

		// The counter sale and POST /orders write their lines' figures here.
		case 'counter':
			$lines = array();
			$taxed = array();

			foreach ($case['lines'] as $id => $line) {
				$rate = ($line[0] === 3) || $case['exempt'] ? 0.0 : (($line[0] === 2) ? 12.0 : 13.0);
				$taxed[] = array('amount' => $line[1] * ($line[2] ?? 1), 'rate' => $rate);
				$lines[] = array('id' => $id, 'rate' => $rate);
			}

			foreach (pg_tax_lines_by_rule($case['include'], $taxed, pg_local_order_step()) as $key => $tax) {
				$lines[$key]['tax'] = $tax;
				db_q('UPDATE order_items SET tax_total = ?, tax_rate = ? WHERE id = ?', array((int) $tax, $lines[$key]['rate'], $lines[$key]['id']));
			}

			$statements = 0;
			pg_local_order_tax_parts_save(50, $lines);
			break;

		case 'sql':
			db_q($step[1]);
			break;

		// Why the counter sale charges each line no tax, from its own reading of the lines.
		case 'counter reasons':
			$rows = db_items('SELECT order_items.id, order_items.quantity, order_items.price, products.taxable, products.tax_rate FROM order_items LEFT JOIN products ON products.id = order_items.product_id ORDER BY order_items.id');
			$answer = array();

			foreach (pg_local_order_lines($rows, (bool) $case['exempt'], $case['include']) as $line) {
				$answer[$line['id']] = pg_local_order_tax_reason($line, (bool) $case['exempt']);
			}
			break;

		// A renewal of each line, charged at the rate the checkout wrote to it.
		case 'renewal reasons':
			$order = db_item('SELECT * FROM orders');
			$answer = array();

			foreach (db_items('SELECT order_items.*, ship_tos.country, ship_tos.state FROM order_items LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id ORDER BY order_items.id') as $row) {
				$place = ((int) $row['ship_to_id'] > 0) ? array($row['country'], $row['state']) : array($order['billing_country'], $order['billing_state']);
				$answer[$row['id']] = pg_order_tax_reason_renewal($order, $row['product_id'], $row['ship_to_id'], $place, $row['tax_rate'], date('Y-m-d'));
			}
			break;

		// The countries of "No tax: delivered to", for tests/papers_tax_reason_test.php.
		case 'outside':
			$statements = 0;
			$answer = array_keys(pg_vat_order_outside_countries(50));
			break;

		case 'left':
			db_q('DELETE FROM order_items WHERE id = ' . (int) $step[1]);
			pg_tax_parts_lines_left($step[1]);
			break;

		// The order as submit_order() writes it, then its charges' parts.
		case 'placed':
			$tax = pg_order_items_charged_tax(db_values('SELECT id FROM order_items'), $step[1]['discount'] ?? 0);
			$goods = (int) db_value('SELECT SUM(price * quantity) FROM order_items');
			db_q("UPDATE orders SET status = 'complete', discount = ?, tax = ?, shipping = ?, surcharge = ?, total = ? WHERE id = 50", array($step[1]['discount'] ?? 0, $tax, $step[1]['shipping'] ?? 0, $step[1]['surcharge'] ?? 0,
				$goods - ($step[1]['discount'] ?? 0) + ($case['include'] ? 0 : $tax) + ($step[1]['shipping'] ?? 0) + ($step[1]['surcharge'] ?? 0)));
			$statements = 0;
			pg_order_charge_tax_parts_save(50);
			break;

		case 'charged':
			$answer = pg_order_tax_parts_charged(50);
			break;

		// What a page prints: a placed order's lines, an open one's with its discount.
		case 'lines':
			$tax = isset($step[1]) ? pg_order_items_charged_tax(db_values('SELECT id FROM order_items'), $step[1]) : (int) db_value('SELECT tax FROM orders');
			$statements = 0;
			$answer = array('tax' => $tax, 'lines' => pg_order_tax_lines(50, $tax, $step[1] ?? null));
			break;

		case 'list':
			$answer = pg_orders_tax_lines(array(50, 51))[50] ?? null;
			break;

		// The cart page before the checkout's tax pass.
		case 'cart':
			require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php';
			$lines = pg_shop_own_rate_lines(pg_cart_tax_lines_today(db_items('SELECT order_items.price, order_items.quantity, order_items.tax_total, order_items.recurring_start_date, order_items.ship_to_id,
				order_items.tax_rate AS charged_rate, products.taxable, products.tax_rate, products.tax_class, products.recurring, products.start AS start_days, products.selection_type
				FROM order_items LEFT JOIN products ON products.id = order_items.product_id ORDER BY order_items.id'), 50));
			$estimate = array(pg_shop_own_rate(), $step[1] ?? 0, date('Y-m-d'), false, $case['step'], $case['include']);
			$tax = pg_cart_estimate_tax($lines, ...$estimate);
			$statements = 0;
			$answer = array('tax' => $tax, 'lines' => pg_cart_tax_lines(50, $lines, $tax, $estimate));
			break;

		case 'back':
			$answer = pg_order_tax_parts_back(50);
			break;

		case 'return':
			$answer = pg_return_tax_parts($step[1]);
			break;
	}

	$made = $statements;
	$seen = array('queries' => $made, 'answer' => $answer, 'order_tax' => (int) db_value('SELECT tax FROM orders'), 'lines' => array(), 'charges' => array(), 'strays' => 0);

	foreach (db_items('SELECT id, tax_total FROM order_items ORDER BY id') as $row) {
		$seen['lines'][$row['id']] = array('tax' => (int) $row['tax_total'], 'parts' => array());
	}

	foreach (pg_order_tax_parts(50) as $part) {
		if ($part['order_item_id'] === null) {
			$seen['charges'][] = array($part['name'], $part['rate'], $part['amount']);
		} elseif (isset($seen['lines'][$part['order_item_id']])) {
			$seen['lines'][$part['order_item_id']]['parts'][] = array($part['name'], $part['rate'], $part['amount']);
		} else {
			$seen['strays']++;
		}
	}

	$seen['reasons'] = $case['reason'] ? array_column(db_items('SELECT id, tax_reason FROM order_items'), 'tax_reason', 'id') : array();
	$seen['figures'] = db_items('SELECT id, price, quantity, tax, tax_total, tax_rate, tax_country FROM order_items ORDER BY id');
	$out[] = $seen;
}

echo json_encode($out);
