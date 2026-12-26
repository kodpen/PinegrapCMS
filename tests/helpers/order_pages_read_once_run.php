<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what the shipping method step, the order preview and the receipt ask
 * and write for each line of an order over an in-memory SQLite database, for
 * argv[1] lines, and prints the answers with their statements as JSON. The
 * functions are the product's own, read from its files; mysqli_*() and what a
 * line's tax is worked out from are replaced. A process of its own, because
 * the test runner has the real db_*().
 *
 * Not a test file.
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

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class db { public static $con = true; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = array();

function lines_query($connection, $sql)
{
	global $pdo, $ran;

	$ran[] = (string) preg_replace('/\s+/', ' ', trim($sql));
	$statement = $pdo->query($sql);

	return $statement->columnCount() ? new ArrayIterator(array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $statement->fetchAll(PDO::FETCH_ASSOC))) : true;
}

function lines_assoc($rows)
{
	$row = $rows->current();
	$rows->next();

	return $row;
}

function lines_row($rows)
{
	$row = lines_assoc($rows);

	return is_array($row) ? array_values($row) : $row;
}

function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }

// A shop with every column, or one whose database has none of the later ones.
$old = false;
function pg_schema_has($table, $column = null) { return !$GLOBALS['old']; }

// What the tax of a line is worked out from: Texas at 8.25 %, Germany at 19 %.
function pg_order_tax_addresses($addresses) {}
function pg_cart_prices_settle($order_id, $addresses) {}
function pg_checkout_exempt_places($mode, $order_id) { return null; }
function pg_tax_rate_for_buyer_address($country, $state, $date, &$list) { $list = ''; return ($country === 'DE') ? 19.0 : 8.25; }
function pg_tax_mode_at($mode, $places, $country, $state) { return $mode; }
function pg_buyer_line_tax_rate($line, $mode, $ship_to_id, $country, $site, $zone, $list, $date, $on) { return $line['taxable'] ? $zone : 0.0; }
function pg_tax_switched_on() { return true; }
function pg_tax_line_country($on, $exempt, $country, $date) { return ($country === 'DE') ? 'DE' : ''; }
function pg_order_line_charged_today() { return true; }
function pg_order_money_step($order_id) { return 1; }
function pg_order_include_tax($order_id) { return 0; }
function pg_order_line_taxes($lines) { return array_map(function ($line) { return (int) round($line['amount'] * $line['rate'] / 100); }, $lines); }
function pg_order_line_tax_parts_save() {}

// The functions $names of a file, from its own text.
function lines_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$code = '';

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		$code .= $found[0] . "\n";
	}

	eval(str_replace(array('mysqli_query(', 'mysqli_fetch_assoc(', 'mysqli_fetch_row('), array('lines_query(', 'lines_assoc(', 'lines_row('), $code));
}

define('PG_DB_KEPT_MAX', 500);
lines_load('includes/fn/core.php', array('pg_db_counters', 'pg_db_run', 'pg_db_bind', 'db_q', 'pg_db_kept', 'pg_db_is_keeping', 'pg_db_keeping',
	'pg_db_keepable', 'pg_db_written_words', 'pg_db_kept_drop', 'pg_db_keep', 'pg_db_kept_answer', 'db_q_rows', 'db_value', 'db_values', 'db_item', 'db_items'));
lines_load('includes/fn/forms.php', array('pg_zone_address_zones', 'pg_zone_address_zone_ids'));
lines_load('includes/fn/ecommerce.php', array('pg_product_shipping_zones_sql', 'pg_product_shipping_zone_ids', 'pg_product_shipping_zones_keep',
	'get_valid_zones_for_destination', 'validate_product_for_destination', 'pg_products_for_destination', 'pg_order_line_tax_held', 'update_order_item_taxes'));
lines_load('includes/fn/product_form_pieces.php', array('pg_product_form_pieces', 'pg_product_form_order_pieces', 'pg_product_form_order_answered'));

foreach (array(
	'CREATE TABLE countries (id INTEGER, code)',
	"INSERT INTO countries VALUES (1, 'US'), (2, 'DE')",
	'CREATE TABLE states (id INTEGER, code, name, country_id INTEGER)',
	"INSERT INTO states VALUES (10, 'TX', 'Texas', 1)",
	'CREATE TABLE zones_countries_xref (zone_id INTEGER, country_id INTEGER)',
	'INSERT INTO zones_countries_xref VALUES (1, 1), (3, 2)',
	'CREATE TABLE zones_states_xref (zone_id INTEGER, state_id INTEGER)',
	'INSERT INTO zones_states_xref VALUES (1, 10)',
	'CREATE TABLE products_zones_xref (product_id INTEGER, zone_id INTEGER)',
	'CREATE TABLE products (id INTEGER, taxable INTEGER, tax_rate, tax_class, recurring INTEGER, start INTEGER)',
	'CREATE TABLE orders (id INTEGER, billing_state, billing_country, tax_exempt INTEGER)',
	"INSERT INTO orders VALUES (7, 'TX', 'US', 0)",
	'CREATE TABLE ship_tos (id INTEGER, state, country)',
	"INSERT INTO ship_tos VALUES (1, 'TX', 'US'), (2, '', 'DE')",
	'CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, price INTEGER, quantity INTEGER, recurring_start_date, saved_for_later INTEGER DEFAULT 0,
		tax INTEGER DEFAULT 0, tax_total INTEGER DEFAULT 0, tax_rate, tax_country, tax_reason DEFAULT \'\')',
	'CREATE TABLE form_data (order_item_id INTEGER, quantity_number INTEGER)',
) as $sql) {
	$pdo->exec($sql);
}

$products = array(999);

for ($i = 1; $i <= (int) $argv[1]; $i++) {
	$products[] = 100 + $i;
	$pdo->exec('INSERT INTO products VALUES (' . (100 + $i) . ', ' . (($i % 4) ? 1 : 0) . ", NULL, 'standard', 0, 0)");
	$pdo->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, price, quantity) VALUES ($i, 7, " . ($i % 3) . ', ' . (100 + $i) . ', ' . (1000 + $i) . ', ' . (1 + $i % 3) . ')');

	if ($i % 5) {
		$pdo->exec('INSERT INTO products_zones_xref VALUES (' . (100 + $i) . ', ' . (($i % 2) ? 1 : 3) . ')');
	}

	if ($i % 3 === 0) {
		$pdo->exec("INSERT INTO form_data VALUES ($i, 1), ($i, " . (1 + $i % 4) . ')');
	}
}

$_SESSION['ecommerce']['order_id'] = 7;
$answer = array();
$counted = function ($work) use (&$ran) {
	$ran = array();
	$list = $work();

	return array('list' => $list, 'ran' => $ran);
};

foreach (array('US' => 'TX', 'DE' => '', 'XX' => '') as $country => $state) {
	$answer['alone'][$country] = array_combine($products, array_map(function ($id) use ($country, $state) { return validate_product_for_destination($id, $country, $state); }, $products));
	$answer['together'][$country] = $counted(function () use ($products, $country, $state) { return pg_products_for_destination(array_merge($products, array('101')), $country, $state); });
}

$lines = range(1, (int) $argv[1]);
$answer['pieces alone'] = array_map(function ($id) { return pg_product_form_order_pieces($id, 'One Form per Quantity', 3); }, $lines);
$answer['pieces'] = $counted(function () use ($lines) {
	$answered = pg_product_form_order_answered(7);

	return array_map(function ($id) use ($answered) { return pg_product_form_order_pieces($id, 'One Form per Quantity', 3, $answered); }, $lines);
});

$rows = function () use ($pdo) { return $pdo->query('SELECT id, tax, tax_total, tax_rate, tax_country, tax_reason FROM order_items ORDER BY id')->fetchAll(PDO::FETCH_NUM); };
$taxes = function () { update_order_item_taxes(); return null; };

$answer['taxes'] = $counted($taxes) + array('rows' => $rows());
$answer['taxes again'] = $counted($taxes) + array('rows' => $rows());

// One line each differs: its quantity, the old unit tax, the rate, the country, the reason.
foreach (array('quantity = quantity + 1', 'tax = 5', 'tax_rate = NULL', "tax_country = 'FR'", 'tax_country = NULL', "tax_reason = 'no_zone'", 'tax_reason = NULL', 'tax_total = tax_total - 1') as $change) {
	$pdo->exec("UPDATE order_items SET $change WHERE id = 2");
	$answer['changed'][$change] = $counted($taxes) + array('rows' => $rows());
}

$old = true;
$answer['old database'] = $counted($taxes);

echo json_encode($answer);
