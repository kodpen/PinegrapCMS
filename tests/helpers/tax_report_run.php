<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the Tax Report of a period from an in-memory SQLite database with the
 * product's own functions and prints its table, its CSV and the sum of the
 * orders' tax. The rows of each table and the period are the first argument,
 * as JSON; for tests/tax_report_test.php. With 'oss' it reads the One-Stop
 * Shop Report instead, for tests/tax_oss_report_test.php. A process of its
 * own, because a shop is made of constants.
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

date_default_timezone_set($case['zone'] ?? 'America/Toronto');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('BASE_CURRENCY_CODE', 'CAD');
define('ERP_ENABLED', false);

$tables = array(
	'orders' => "id INTEGER, status DEFAULT 'complete', order_date INTEGER, billing_country DEFAULT 'CA', tax_exempt INTEGER DEFAULT 0, discount INTEGER DEFAULT 0, tax INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0,
		surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0, refunded_amount INTEGER DEFAULT 0, prices_include_tax INTEGER DEFAULT 0, charged_currency DEFAULT '', charged_rate,
		refund_status DEFAULT '', refunded_at INTEGER DEFAULT 0, type DEFAULT 'online', cancelled_at INTEGER DEFAULT 0,
		follows_order_id INTEGER DEFAULT 0, follows_kind DEFAULT '', return_paid INTEGER DEFAULT 0, gift_card_short INTEGER DEFAULT 0",
	'order_items' => "id INTEGER, order_id INTEGER, ship_to_id INTEGER DEFAULT 0, product_id INTEGER DEFAULT 1, price INTEGER, quantity INTEGER DEFAULT 1, tax INTEGER DEFAULT 0, tax_total INTEGER DEFAULT 0, tax_rate,
		tax_country, recurring_payment_period DEFAULT '', recurring_start_date DEFAULT '0000-00-00', saved_for_later INTEGER DEFAULT 0",
	'order_tax_parts' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, name, rate, amount INTEGER, position INTEGER DEFAULT 0',
	'ship_tos' => 'id INTEGER, order_id INTEGER, country, shipping_cost INTEGER DEFAULT 0',
	'products' => "id INTEGER, start INTEGER DEFAULT 0, selection_type DEFAULT '', taxable INTEGER DEFAULT 1, tax_rate, shippable INTEGER DEFAULT 1",
	'config' => 'erp_shipping_tax',
	'countries' => 'id INTEGER, code, default_selected INTEGER',
	'applied_gift_cards' => 'order_id INTEGER, code, amount INTEGER, old_balance INTEGER, new_balance INTEGER',
	'order_refunds' => "id INTEGER PRIMARY KEY, order_id INTEGER, amount_cents INTEGER, refund_type DEFAULT 'refund', notes, created_at",
	'order_refund_attempts' => "id INTEGER PRIMARY KEY, order_id INTEGER, order_refund_id INTEGER DEFAULT 0, amount INTEGER DEFAULT 0, status DEFAULT 'done'",
	'order_returns' => 'id INTEGER PRIMARY KEY, order_id INTEGER, exchange_order_id INTEGER DEFAULT 0',
	'order_return_items' => 'id INTEGER PRIMARY KEY, return_id INTEGER, order_item_id INTEGER, quantity INTEGER',
);

$case += array('config' => array(array('erp_shipping_tax' => 'included')), 'countries' => array(array('id' => 1, 'code' => 'CA', 'default_selected' => 1)));

// A site whose update has not run yet: columns it does not have.
foreach ($case['without'] ?? array() as $table => $columns) {
	foreach ($columns as $column) {
		$tables[$table] = preg_replace('/,\s*' . $column . '\b[^,]*/', '', $tables[$table]);
	}
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = 0;

foreach ($tables as $name => $columns) {
	$pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');

	foreach ($case[$name] ?? array() as $row) {
		$pdo->prepare('INSERT INTO ' . $name . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
	}
}

function db_items($sql)
{
	global $pdo, $queries;

	$queries++;

	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $pdo->query(str_replace(array('GREATEST(', 'LEAST('), array('MAX(', 'MIN('), $sql))->fetchAll(PDO::FETCH_ASSOC));
}
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { global $case; return (string) ($case['texts'][$name] ?? ''); }
function pg_schema_has($table, $column = null)
{
	global $tables;

	return isset($tables[$table]) && (($column === null) || (preg_match('/(^|,)\s*' . $column . '\b/', $tables[$table]) === 1));
}

foreach (array('tax_inside', 'tax_parts', 'tax_eu_rates', 'tax_shop_rate', 'order_currency', 'order_discount_donation', 'store_credit_points', 'tax_exemption', 'charges_untaxed', 'order_list', 'ecommerce', 'tax_oss_report', 'tax_report') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

// The CSV's guard alone: the rest of its module needs the running site.
foreach (array('pg_csv_formula_signs', 'pg_csv_formula_starts', 'pg_csv_formula_guard') as $name) {
	preg_match('/^function ' . $name . '\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php')), $found);
	eval($found[0]);
}

if ($case['oss'] ?? false) {
	$queries = 0;
	$report = pg_oss_report_read($case['from'], $case['to']);
	echo json_encode(array('queries' => $queries, 'stored' => pg_oss_report_rows($report['stored'], 1.0), 'apart' => pg_oss_report_rows($report['apart'], 1.0)));
	exit;
}

$queries = 0;
$report = pg_tax_report_read($case['from'], $case['to']);
$made = $queries;
$table = pg_tax_report_rows($report);

$one = array('charged' => array(), 'back' => array());

// The names of each order asked for alone, for the case that compares.
foreach (($case['alone'] ?? false) ? array_column($case['orders'], 'id') : array() as $id) {
	foreach (array('charged' => pg_order_tax_parts_charged($id), 'back' => pg_order_tax_parts_back($id)) as $side => $parts) {
		foreach ($parts as $part) {
			$name = 'CA ' . $part['name'] . ' ' . $part['rate'];
			$one[$side][$name] = ($one[$side][$name] ?? 0) + $part['amount'];
		}
	}
}

// The tax of the charges as the order's placing works it out.
$written = null;

if ($case['written'] ?? false) {
	$sale = pg_orders_tax_parts_sales(array(1))[1];
	$written = array_sum(array_column(pg_order_charge_tax_parts(pg_order_charge_taxes($sale['lines'], pg_order_charges_with_tax($sale['order'], $sale['lines']), $sale['step']), $sale['lines'], $sale['step']), 'amount'));
}

// Each order's shipping kept apart, asked for together and one by one.
$apart = null;

if ($case['apart'] ?? false) {
	$lines = array();

	foreach ($case['order_items'] as $line) {
		$lines[$line['order_id']][$line['id']] = array('rate' => $line['tax_rate']);
	}

	$apart = array('many' => pg_orders_shipping_apart($lines), 'alone' => array());

	foreach ($lines as $id => $of_order) {
		$apart['alone'][$id] = pg_order_shipping_apart($id, $of_order);
	}
}

echo json_encode(array(
	'apart' => $apart,
	'written' => $written,
	'one' => $one,
	'queries' => $made,
	'orders' => $report['orders'],
	'rows' => $table['rows'],
	'total' => $table['total'],
	'unnamed' => $table['unnamed'] ?? null,
	'csv' => pg_tax_report_csv_rows($table, array('unnamed' => 'The line about VAT', 'country' => 'Country', 'name' => 'Name', 'rate' => 'Rate', 'taxable' => 'Taxable', 'tax' => 'Tax', 'charges' => 'Charges', 'back' => 'Back', 'rest' => 'Left', 'word' => 'VAT', 'total' => 'Total')),
));
