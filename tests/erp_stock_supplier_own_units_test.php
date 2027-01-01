<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop's own goods of a product that follows a supplier feed
 * (includes/fn/stock_supplier_held.php): the feed's units lie at the default
 * stock location, those at the other locations are worth what they cost.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/**
 * What each reader says of a shop: the costed products as the accountant's
 * pack reads them, the query under the stock screen's total, the value at the
 * closed locations and the moves that are not the supplier's. A product costs
 * 1.00 and is sold at 1.00.
 *
 * @param array $locations rows of stock_locations
 * @param array $products  id => array(total, array(location id => units))
 * @param int[] $followed  the products that follow a feed
 * @return array|null
 */
function erp_stock_supplier_own_units_shop(array $locations, array $products, array $followed)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$answer = pg_test_php_run('$shop = ' . var_export(array('locations' => $locations, 'products' => $products, 'followed' => $followed), true) . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
require $pg_dir . '/../tests/helpers/sqlite.php';
require $pg_dir . '/../tests/helpers/file_alone.php';
$GLOBALS['db'] = pg_test_sqlite();
function db_items($sql) { return $GLOBALS['db']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows[0] ?? null; }
function db_values($sql) { return array_map("current", db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function pg_schema_has($table, $column = '') { return substr($column, -5) !== '_fine'; }
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function pg_bundles_ready() { return true; }
function pg_catalog_bin_live_sql() { return ''; }
require $pg_dir . '/includes/fn/stock_locations.php';
require $pg_dir . '/includes/fn/stock_closed_report.php';
require $pg_dir . '/includes/fn/stock_cost.php';
require $pg_dir . '/includes/fn/stock_supplier_held.php';
require $pg_dir . '/includes/erp/money.php';
pg_test_file_alone($pg_dir . '/includes/erp/stock.php');
pg_test_file_alone($pg_dir . '/includes/fn/erp_stock_list.php');

$db->exec('CREATE TABLE stock_locations (id INTEGER, name TEXT, address TEXT, enabled INTEGER, is_default INTEGER, sort_order INTEGER, closed_to_sale INTEGER)');
$db->exec('CREATE TABLE product_stock (product_id INTEGER, location_id INTEGER, quantity INTEGER)');
$db->exec('CREATE TABLE stock_moves (product_id INTEGER, location_id INTEGER)');
$db->exec('CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, inventory INTEGER, inventory_quantity INTEGER, price INTEGER, enabled INTEGER, bundle INTEGER)');
$db->exec('CREATE TABLE erp_product_costs (product_id INTEGER, avg_cost INTEGER, costed_quantity INTEGER, last_cost INTEGER, last_cost_date TEXT)');
$db->exec('CREATE TABLE supplier_feed_items (product_id INTEGER, active INTEGER, dismissed INTEGER)');

foreach ($shop['locations'] as $row) {
	$db->exec('INSERT INTO stock_locations VALUES (' . $row['id'] . ", 'L', '', " . ($row['enabled'] ?? 1) . ', ' . ($row['is_default'] ?? 0) . ', 0, ' . ($row['closed_to_sale'] ?? 0) . ')');
}

foreach ($shop['products'] as $id => $product) {
	$db->exec('INSERT INTO products VALUES (' . $id . ", 'P', '', 1, " . $product[0] . ', 100, 1, 0)');
	$db->exec('INSERT INTO erp_product_costs VALUES (' . $id . ", 100, 0, 100, '2026-01-01')");

	foreach ($product[1] as $location => $units) {
		$db->exec('INSERT INTO product_stock VALUES (' . $id . ', ' . $location . ', ' . $units . ')');
		$db->exec('INSERT INTO stock_moves VALUES (' . $id . ', ' . $location . ')');
	}
}

// Two feeds may name one product.
foreach ($shop['followed'] as $id) {
	$db->exec('INSERT INTO supplier_feed_items VALUES (' . $id . ', 1, 0), (' . $id . ', 1, 0), (' . $id . ', 0, 0)');
}

$rows = array();
foreach (erp_stock_costed_products() as $row) {
	$worth = erp_stock_worth($row);
	$rows[$row['product_id']] = array($worth['sale'], $worth['closed'], $worth['total']);
}

$figures = db_item(pg_erp_stock_list_figures_sql(pg_erp_stock_list_tables(true), pg_stock_cost_sql('avg_cost', 'c'),
	pg_stock_supplier_held_where('c.product_id'), pg_stock_own_units_sql('c.product_id', 'p.inventory_quantity'), pg_erp_stock_list_closed_from()));

echo json_encode(array(
	'rows' => $rows,
	'screen' => array_map('intval', $figures),
	'dashboard' => (int) db_value('SELECT SUM(products.price * ' . pg_stock_own_units_sql() . ') FROM products') + pg_stock_closed_sum()['value'],
	'moves' => db_values('SELECT m.product_id || \'@\' || m.location_id FROM stock_moves m WHERE NOT ' . pg_stock_supplier_held_where('m.product_id', 'm.location_id') . ' ORDER BY m.product_id, m.location_id'),
));
PHP
	);
	pg_assert_false(isset($answer['error']), (string) ($answer['error'] ?? ''));

	// The screen's total, the dashboard's and the products' own add up alike.
	$sum = array_sum(array_column($answer['rows'], 2));
	pg_assert_same(array($sum, $sum), array($answer['screen']['total'], $answer['dashboard']), 'every reader gives one figure');

	return $answer;
}

function erp_stock_supplier_own_units_locations()
{
	return array(array('id' => 1, 'is_default' => 1), array('id' => 2), array('id' => 3, 'closed_to_sale' => 1), array('id' => 4, 'enabled' => 0));
}

function test_erp_stock_supplier_own_units_elsewhere_are_the_shops()
{
	$products = array(
		1 => array(11, array(1 => 8, 2 => 3)),
		2 => array(8, array(1 => 8)),
		3 => array(8, array()),
		4 => array(5, array(2 => 5)),
		5 => array(8, array(1 => 8, 3 => 2)),
		6 => array(10, array(1 => 8, 4 => 2)),
		7 => array(3, array(1 => 0, 2 => 3)),
		8 => array(11, array(1 => 8, 2 => 3, 3 => 1)),
	);
	$shop = erp_stock_supplier_own_units_shop(erp_stock_supplier_own_units_locations(), $products, array(1, 2, 3, 4, 5, 6, 7));

	if ($shop === null) {
		return;
	}

	pg_assert_same(array(300, 0, 300), $shop['rows'][1], '8 by the feed, 3 at the shop');
	pg_assert_same(array(0, 0, 0), $shop['rows'][2], 'nothing elsewhere');
	pg_assert_same(array(0, 0, 0), $shop['rows'][3], 'no row yet: the total is at the default location');
	pg_assert_same(array(500, 0, 500), $shop['rows'][4], 'rows elsewhere alone');
	pg_assert_same(array(0, 200, 200), $shop['rows'][5], 'at a location closed to sale they are the shop\'s too');
	pg_assert_same(array(200, 0, 200), $shop['rows'][6], 'and at one turned off');
	pg_assert_same(array(300, 0, 300), $shop['rows'][7], 'the supplier has none');
	pg_assert_same(array(1100, 100, 1200), $shop['rows'][8], 'no feed: all of it');
	pg_assert_same(7, $shop['screen']['supplier'], 'a product two feeds name is one');
	pg_assert_same(array('1@2', '4@2', '5@3', '6@4', '7@2', '8@1', '8@2', '8@3'), $shop['moves'], 'a move at the default location alone is the supplier\'s');

	$shop = erp_stock_supplier_own_units_shop(erp_stock_supplier_own_units_locations(), array(1 => $products[1]), array());
	pg_assert_same(array(1100, 0, 1100), $shop['rows'][1], 'the feed taken off');
}

function test_erp_stock_supplier_own_units_with_one_location_or_none()
{
	foreach (array(array(), array(array('id' => 1, 'is_default' => 1))) as $locations) {
		$shop = erp_stock_supplier_own_units_shop($locations, array(1 => array(8, $locations ? array(1 => 8) : array()), 2 => array(5, $locations ? array(1 => 5) : array())), array(1));

		if ($shop === null) {
			return;
		}

		pg_assert_same(array(array(0, 0, 0), array(500, 0, 500)), array($shop['rows'][1], $shop['rows'][2]), 'the whole count is the supplier\'s');
		pg_assert_same($locations ? array('2@1') : array(), $shop['moves']);
	}
}

function test_erp_stock_supplier_own_units_are_shown()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_stock_list.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');

	$row = array('product_id' => '7', 'product_name' => 'Vase', 'product_sku' => 'V-7', 'inventory' => '1', 'inventory_quantity' => '11', 'closed_quantity' => 0, 'avg_cost' => '100', 'last_cost' => '0', 'last_cost_date' => '0000-00-00', 'supplier_held' => true, 'own_quantity' => 3);
	$cells = pg_erp_stock_list_rows(array($row), false, 1)[0]['cells'];
	pg_assert_contains(h(lang(array('string' => 'At the supplier: {var:1}', 'vars' => '8'))), $cells['stock']['html']);
	pg_assert_same('300', $cells['value']['attributes']['data-pg-sort-value']);

	$pack = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
	pg_assert_contains("max(0, (int) \$product['inventory_quantity'] - (int) \$product['own_quantity'])", $pack, 'the supplier\'s units on their sheet');
	pg_assert_contains("\$tracked ? (int) \$product['own_quantity'] : ''", $pack, 'the shop\'s own beside their value');
	pg_assert_same(5, pg_stock_own_units(array(7 => 5), '7', '11'));
	pg_assert_same(11, pg_stock_own_units(array(8 => 5), '7', '11'));
}
