<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the counter sale's stock limit on a site with stock locations
 * (includes/local_sale.php): the limit and the cart line's "In stock" count
 * the units at the default location, where completion takes the sale, not
 * the total of every location; a site without locations counts the total.
 * The limit of a product with a form per piece asks the same count.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs local_sale.php with the stock location modules in a PHP process of
// their own, against a fake db layer that answers by matching the SQL.
// Null when PHP cannot be started again.
function local_sale_location_stock_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsaleloc');

	if ($file === false) {
		return $result = null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

$GLOBALS['fake_locations'] = array();
$GLOBALS['fake_rows'] = array();

function pg_schema_has($table, $column = null) { return true; }

function db_value($sql)
{
	if (preg_match('/SELECT COUNT\(\*\) FROM stock_locations/', $sql)) {
		return count($GLOBALS['fake_locations']);
	}
	return null;
}
function db_item($sql) { return null; }
function db_values($sql) { return array(); }
function db_items($sql)
{
	if (preg_match('/FROM stock_locations/', $sql)) {
		return $GLOBALS['fake_locations'];
	}
	if (preg_match('/FROM product_stock WHERE product_id IN \(([\d,]+)\)/', $sql, $m) && in_array('7', explode(',', $m[1]), true)) {
		return array_map(function ($row) { return array('product_id' => 7) + $row; }, $GLOBALS['fake_rows']);
	}
	if (preg_match('/FROM products\s+WHERE \(id IN \((\d+)\)\)/', $sql, $m)) {
		return array(array('id' => $m[1], 'name' => 'CUP', 'short_description' => 'Cup', 'form' => '1', 'form_quantity_type' => 'One Form per Quantity',
			'selection_type' => 'checkbox', 'maximum_quantity' => '0', 'inventory' => '1', 'inventory_quantity' => '500', 'backorder' => '0'));
	}
	return array();
}
function db($sql) { return true; }
function pg_tr_data_text($text) { return $text; }
function pg_product_store_name($title, $code) { return ($title !== '') ? $title : $code; }
function pg_preorder_wanted_refusal($product_id, $wanted) { return ''; }

// Product 9 is a bundle whose parts at the default location make 3.
function pg_bundles_ready() { return false; }
function pg_bundles_quantity_at(array $ids, $location_id) { return (in_array(9, $ids, true) && ((int) $location_id === 4)) ? array(9 => 3) : array(); }

function lang($text)
{
	if (is_array($text)) {
		$string = $text['string'];
		foreach (array_values((array) $text['vars']) as $index => $var) {
			$string = str_replace('{var:' . ($index + 1) . '}', (string) $var, $string);
		}
		return $string;
	}
	return $text;
}

require $pg_dir . '/includes/fn/stock_locations.php';
require $pg_dir . '/includes/fn/stock_sales.php';
require $pg_dir . '/includes/fn/stock_location_screens.php';
require $pg_dir . '/includes/local_sale.php';
require_once $pg_dir . '/includes/fn/product_form_pieces.php';

// What the counter says to 150 pieces of a product with a form per piece, of
// which the shop holds 500: the form's sentence, or that of the stock.
function form_piece_answer($product_id)
{
	$form = pg_product_form_quantity_refusals(array(array('product_id' => $product_id, 'quantity' => 150)), 'staff')[0] ?? '';

	return ($form !== '') ? 'form' : local_sale_stock_error(array('id' => $product_id, 'inventory' => 1, 'inventory_quantity' => 500), 150);
}

$product = array('id' => 7, 'enabled' => 1, 'inventory' => 1, 'inventory_quantity' => 12);
$line = array('id' => 11, 'product_id' => 7, 'quantity' => 5, 'inventory' => 1, 'inventory_quantity' => 12);

$out = array();

// No locations: the total of 12 counts.
$out['plain'] = array(
	'add_5' => local_sale_stock_error($product, 5),
	'complete_5' => local_sale_stock_error($line, 5, true),
	'stock' => local_sale_product_stock($line),
);
$out['form'] = array('plain' => form_piece_answer(7));

// Warehouse (default) holds 2, Shop holds 10: the till sells from the Warehouse.
$GLOBALS['fake_locations'] = array(
	array('id' => 4, 'name' => 'Warehouse', 'enabled' => 1, 'is_default' => 1),
	array('id' => 6, 'name' => 'Shop', 'enabled' => 1, 'is_default' => 0),
);
$GLOBALS['fake_rows'] = array(array('location_id' => 4, 'quantity' => 2), array('location_id' => 6, 'quantity' => 10));
pg_stock_has_locations(true);

// The list the cart and the search read at once, as each row read alone.
$many = array(
	5 => $line,
	'bundle' => array('id' => 9, 'inventory_quantity' => 40, 'bundle' => 1),
	'plain' => array('id' => 7, 'inventory_quantity' => 12, 'bundle' => 0),
	'no_rows' => array('id' => 8, 'inventory_quantity' => 6, 'bundle' => 0),
	'again' => $line,
	'no_product' => array('inventory_quantity' => 3),
);
$out['many'] = array(local_sale_products_stock($many), array_map('local_sale_product_stock', $many), local_sale_products_stock(array()));

$out['located'] = array(
	'add_5' => local_sale_stock_error($product, 5),
	'add_2' => local_sale_stock_error($product, 2),
	'complete_5' => local_sale_stock_error($line, 5, true),
	'stock' => local_sale_product_stock($line),
);

// The default location holds none, the Shop still holds 10.
$GLOBALS['fake_rows'] = array(array('location_id' => 4, 'quantity' => 0), array('location_id' => 6, 'quantity' => 10));
$out['default_empty'] = local_sale_stock_error($product, 1);


// A form per piece: 10 of the 500 at the default, then 200 there.
$GLOBALS['fake_rows'] = array(array('location_id' => 4, 'quantity' => 10), array('location_id' => 6, 'quantity' => 490));
$out['form']['short'] = form_piece_answer(7);
$out['form']['bundle'] = form_piece_answer(9);
$GLOBALS['fake_rows'] = array(array('location_id' => 4, 'quantity' => 200), array('location_id' => 6, 'quantity' => 300));
$out['form']['enough'] = form_piece_answer(7);

// The marked default is closed to sale: the Shop is the till's location, and
// the closed one's 200 are not counted.
$GLOBALS['fake_locations'][0]['closed_to_sale'] = 1;
$GLOBALS['fake_locations'][1]['closed_to_sale'] = 0;
$GLOBALS['fake_rows'] = array(array('location_id' => 4, 'quantity' => 200), array('location_id' => 6, 'quantity' => 20));
pg_stock_has_locations(true);
$out['form']['closed'] = form_piece_answer(7);

echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$decoded = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($decoded) || !isset($decoded['plain'])) {
		return $result = array('error' => implode("\n", $lines));
	}

	return $result = $decoded;
}

function local_sale_location_stock_test_result($key)
{
	$result = local_sale_location_stock_test_run();

	if ($result === null) {
		return null;
	}

	pg_assert_true(!isset($result['error']), 'the script ran: ' . ($result['error'] ?? ''));

	return $result[$key] ?? null;
}

function test_local_sale_location_stock_units()
{
	pg_assert_same(12, local_sale_stock_units(12, null), 'no locations: the total');
	pg_assert_same(2, local_sale_stock_units(12, 2), 'with locations: the units there');
	pg_assert_same(0, local_sale_stock_units(12, -3), 'never below 0');
}

function test_local_sale_location_stock_without_locations_counts_the_total()
{
	$plain = local_sale_location_stock_test_result('plain');

	if ($plain === null) {
		return;
	}

	pg_assert_same('', $plain['add_5'], 'adding 5 of 12 is allowed');
	pg_assert_same('', $plain['complete_5'], 'completing 5 of 12 is allowed');
	pg_assert_same(12, $plain['stock'], 'the line shows the total');
}

function test_local_sale_location_stock_many_rows_at_once()
{
	$many = local_sale_location_stock_test_result('many');

	if ($many === null) {
		return;
	}

	pg_assert_same(array(5 => 2, 'bundle' => 3, 'plain' => 2, 'no_rows' => 6, 'again' => 2, 'no_product' => 3), $many[0], 'each row under its own key');
	pg_assert_same($many[1], $many[0], 'as each row read alone');
	pg_assert_same(array(), $many[2], 'no row, no read');
}

// Issue #10815: the cart allowed 12 while completion took 2 from the
// default location, leaving the stock 3 units too high.
function test_local_sale_location_stock_counts_the_default_location()
{
	$located = local_sale_location_stock_test_result('located');

	if ($located === null) {
		return;
	}

	pg_assert_same('Only 2 in stock; no more can be added.', $located['add_5'], 'adding 5 is refused: the default holds 2');
	pg_assert_same('', $located['add_2'], 'adding 2 is allowed');
	pg_assert_same('Only 2 in stock; lower the quantity.', $located['complete_5'], 'completing 5 is refused');
	pg_assert_same(2, $located['stock'], 'the line shows the default location\'s units');
	pg_assert_same('This product is out of stock.', local_sale_location_stock_test_result('default_empty'), 'another location\'s units are not sold');
}

// The product search under the product box shows the units the cart may
// take (local_sale_products_stock()), not the total of every location: a
// product with none at the default location was listed "In stock: 5" and
// then refused as out of stock.
function test_local_sale_location_stock_search_list()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/add_order.php');

	pg_assert_contains("'inventory_quantity' => \$stocks[\$key] ?? 0,", $source, 'the search counts what the till sells');
}

// The form's own limit read the total of every location: 150 pieces were
// answered "put the rest on a second order" where the till had 10.
function test_local_sale_location_stock_form_per_piece()
{
	$form = local_sale_location_stock_test_result('form');

	if ($form === null) {
		return;
	}

	pg_assert_same('form', $form['plain'], 'no locations: 500 are there, the forms speak');
	pg_assert_same('Only 10 in stock; no more can be added.', $form['short'], 'the till\'s location holds 10');
	pg_assert_same('Only 3 in stock; no more can be added.', $form['bundle'], 'a bundle: what its parts there make');
	pg_assert_same('form', $form['enough'], 'enough at the till: the forms speak');
	pg_assert_same('Only 20 in stock; no more can be added.', $form['closed'], 'a location closed to sale is not counted');
}

// Both readers of the limit hand the product's id to the count.
function test_local_sale_location_stock_form_limit_reads_the_id()
{
	pg_assert_contains('"SELECT products.id, products.name, products.short_description, products.gift_card, products.form,', file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php'));
	pg_assert_contains('return local_sale_product_stock($product) < $forms;', file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/product_form_pieces.php'));
}
