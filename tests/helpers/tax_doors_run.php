<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One cart rung up at every door of one shop, through the shipped readers:
 * the web checkout, the counter sale (its cart read from an in-memory SQLite
 * database and priced again there) and POST /orders; beside them the prices a
 * marketplace is sent and the renewals told on the saved card. The shop
 * (country, its zone's rate, the currency, whether its prices hold their
 * tax), its products and the cases are the first argument, as JSON; one JSON
 * object is printed for tests/prices_with_tax_doors_test.php. A process of its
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

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('PG_API_PANEL', true);
define('PG_ERP_ENTRY', true);
define('DB_CONNECTED', true);
define('ECOMMERCE_TAX', true);
define('BASE_CURRENCY_CODE', $shop['currency']);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)");
$pdo->exec("CREATE TABLE countries (id INTEGER, code TEXT, default_selected INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT, prices_include_tax INTEGER, charged_currency TEXT)");
$pdo->exec("CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, image_name TEXT, enabled INTEGER, required_product INTEGER DEFAULT 0, recycled INTEGER DEFAULT 0, inventory INTEGER, inventory_quantity INTEGER,
	backorder INTEGER, taxable INTEGER, tax_rate TEXT, tax_class TEXT, gift_card INTEGER, selection_type TEXT, form INTEGER DEFAULT 0, price INTEGER,
	grant_private_access INTEGER DEFAULT 0, private_folder INTEGER DEFAULT 0, private_days INTEGER DEFAULT 0, membership_renewal INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, product_name TEXT, quantity INTEGER, price INTEGER, added_by_offer INTEGER, offer_id INTEGER, saved_for_later INTEGER, calendar_event_id INTEGER, recurrence_number INTEGER)");
$pdo->exec("INSERT INTO countries VALUES (1, '" . $shop['country'] . "', 1)");
$pdo->exec("INSERT INTO orders VALUES (50, 'incomplete', 0, '')");

if ($shop['include']) {
	$pdo->exec("INSERT INTO config_text VALUES ('ecommerce_prices_include_tax', '1')");
}

function pg_schema_has($table, $column = '') { return ($table !== 'product_bundle_items') && ($column !== 'product_title'); }
function waf_table_has_column($table, $column) { return false; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { global $shop; return (($name === 'ecommerce_tax_by_country') && !empty($shop['by_country'])) ? '1' : ''; }

function db_items($sql)
{
	global $pdo;

	return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }

// SQLite has no UPDATE with a JOIN: the order's status is asked apart.
function db($sql)
{
	global $pdo;

	if (preg_match("/^UPDATE order_items oi\s+INNER JOIN orders o ON o\.id = oi\.order_id\s+SET oi\.price = '(-?\d+)'\s+WHERE oi\.id = '(\d+)'/", $sql, $match)) {
		$sql = "UPDATE order_items SET price = '" . $match[1] . "' WHERE id = '" . $match[2] . "'";
	}

	return $pdo->exec($sql) !== false;
}

function get_tax_rate_for_address($country, $state)
{
	global $shop;

	return ($country === $shop['country']) ? $shop['zone'] : false;
}

foreach (array('tax_inside', 'cart_tax_inside', 'ecommerce', 'order_completion', 'tax_eu_rates', 'tax_shop_rate', 'order_currency', 'bundles',
	'local_order', 'marketplace_pricing', 'marketplace_pricing_settings') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

require_once PG_FUNCTIONS_DIR . '/includes/erp/money.php';
require_once PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php';
require_once PG_FUNCTIONS_DIR . '/includes/erp/storefront.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php';

$include = pg_prices_include_tax() ? 1 : 0;
$step = pg_currency_minor_step(BASE_CURRENCY_CODE);
$products = array();

foreach ($shop['products'] as $id => $product) {
	$products[$id] = $product + array('id' => $id, 'name' => 'P' . $id, 'short_description' => 'Product ' . $id, 'image_name' => '', 'enabled' => 1, 'inventory' => 0,
		'inventory_quantity' => 0, 'backorder' => 0, 'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard', 'gift_card' => 0, 'selection_type' => 'checkbox');
	$columns = array('id', 'name', 'short_description', 'image_name', 'enabled', 'inventory', 'inventory_quantity', 'backorder', 'taxable', 'tax_rate', 'tax_class', 'gift_card', 'selection_type', 'price');
	$pdo->prepare('INSERT INTO products (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')')
		->execute(array_map(function ($column) use ($products, $id) { return $products[$id][$column]; }, $columns));
}

$zone_rate = pg_tax_rate_for_buyer_address($shop['country'], '', date('Y-m-d'), $list_country);
$out = array('cases' => array(), 'marketplace' => array());

foreach ($shop['cases'] as $name => $case) {
	$exempt = !empty($case['exempt']);
	$terms = empty($case['discount_rate']) ? null : array('price' => 0, 'discount_rate' => $case['discount_rate'], 'source' => 'general');

	// The web checkout: update_order_item_prices() and
	// update_order_item_taxes(), then submit_order()'s total.
	$web = array();

	foreach ($case['cart'] as $id => $quantity) {
		$product = $products[$id];
		$price = ($terms === null) ? (int) $product['price'] : (int) erp_storefront_price((int) $product['price'], $terms, null)['price'];
		$price = (int) pg_round_to_step($price, $step);
		$rate = $exempt ? 0.0 : pg_tax_class_line_rate(true, $product['taxable'], $product['tax_rate'], $zone_rate, $list_country, $product['tax_class'], date('Y-m-d'));

		if ($include) {
			$price = pg_price_without_tax($price, pg_cart_line_untaxed_rate(array('today_known' => true, 'today_rate' => $rate) + $product, pg_shop_own_tax_state()), $step);
		}

		$web[$id] = array('amount' => $price * $quantity, 'rate' => $rate, 'alone' => false);
	}

	$taxes = pg_order_line_taxes($web, $step, $include);
	$tax = array_sum($taxes);
	$subtotal = array_sum(array_column($web, 'amount'));

	$out['cases'][$name]['web'] = array('subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + pg_order_tax_added($include, $tax), 'include' => $include);

	// The counter: every line first stands at the product's typed price, as a
	// scan writes it, and is priced again when the cart is read.
	$pdo->exec('DELETE FROM order_items');
	$rows = array();

	foreach ($case['cart'] as $id => $quantity) {
		$pdo->exec("INSERT INTO order_items VALUES (" . (100 + $id) . ", 50, " . $id . ", 'P" . $id . "', " . $quantity . ", " . (int) $products[$id]['price'] . ", 0, 0, 0, 0, 0)");
		$rows[] = array_merge($products[$id], array('id' => count($rows) + 1, 'product_id' => $id, 'quantity' => $quantity));
	}

	$figures = function ($lines) {
		$totals = local_sale_totals($lines);

		foreach ($lines as $line) {
			if ($line['net'] + $line['tax'] !== $line['gross']) {
				throw new Exception('a line does not add up');
			}
		}

		return array('subtotal' => $totals['amount'], 'tax' => $totals['tax'], 'total' => $totals['gross'], 'include' => $totals['include_tax']);
	};

	if ($terms === null) {
		$lines = local_sale_lines(50, 0, $exempt);
		$out['cases'][$name]['till'] = $figures($lines);
		$out['cases'][$name]['shown'] = array_map(function ($line) {
			return array($line['unit_net'], $line['unit_gross'], $line['net'], $line['gross']);
		}, $lines);
		$out['cases'][$name]['held'] = array_map('intval', db_values('SELECT price FROM order_items ORDER BY id'));

		// Read again, and once more after the switch went off: no price drifts.
		local_sale_lines(50, 0, $exempt);
		$out['cases'][$name]['held again'] = array_map('intval', db_values('SELECT price FROM order_items ORDER BY id'));
		local_sale_lines(50, 0, false);
		$out['cases'][$name]['held taxed'] = array_map('intval', db_values('SELECT price FROM order_items ORDER BY id'));
	}

	// POST /orders, the rehearsal's figures and the ones written.
	$out['cases'][$name]['api'] = $figures(pg_local_order_lines(api_local_sale_priced_rows($rows, ($terms === null) ? array() : array_fill_keys(array_keys($case['cart']), $terms), $exempt, $include), $exempt, $include));
}

foreach ($products as $id => $product) {
	$out['marketplace'][$id] = array(mp_product_price($product), mp_product_vat_rate($product));
}

$out['key'] = mp_pricing_tax_key(mp_shop_tax_state());

echo json_encode($out);
