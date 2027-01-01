<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A pre-order whose day is still to come is sold at the counter like any
 * other product; its line waits for the hand-over (pg_counter_line_wait()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

// Runs the till's own functions in a PHP process of their own over a small
// shop. Null when a second PHP is not there.
function counter_sale_preorder_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcpre');

	if ($file === false) {
		return $result = null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('BARCODE_ENABLED', false);

$soon = date('Y-m-d', strtotime('+10 days'));
$later = date('Y-m-d', strtotime('+20 days'));
$plain = array('preorder' => 0, 'preorder_date' => null, 'preorder_parts_date' => null, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 1);
$GLOBALS['shop'] = array(
	1 => array('preorder' => 1, 'preorder_date' => $soon) + $plain,
	2 => array('preorder' => 1, 'preorder_date' => date('Y-m-d')) + $plain,
	3 => array('preorder' => 1, 'preorder_date' => date('Y-m-d', strtotime('-1 day'))) + $plain,
	4 => $plain,
	5 => array('preorder' => 1, 'preorder_date' => $soon, 'inventory' => 1, 'inventory_quantity' => 4) + $plain,
	6 => array('preorder_parts_date' => $later) + $plain,
);
$GLOBALS['ready'] = true;
$GLOBALS['held'] = 2;
$GLOBALS['writes'] = array();

function shop_product($id) { return array('id' => $id, 'name' => 'P-' . $id, 'short_description' => 'Product ' . $id, 'enabled' => 1, 'gift_card' => 0, 'selection_type' => 'checkbox', 'price' => 500) + $GLOBALS['shop'][$id]; }

function db_items($sql)
{
	if (!preg_match('/products\.id IN \(([\d, ]+)\)\s+AND \(products\.preorder = 1/', $sql, $found)) {
		return array();
	}

	return array_map('shop_product', array_map('intval', explode(',', $found[1])));
}

function db_item($sql)
{
	if (preg_match("/FROM order_items oi\s+LEFT JOIN products p .*WHERE oi\.id = '(\d+)'/s", $sql, $found)) {
		return array('id' => (int) $found[1], 'product_id' => (int) $found[1], 'product_name' => 'P', 'quantity' => $GLOBALS['held']) + shop_product((int) $found[1]);
	}

	return preg_match("/FROM products WHERE id = '(\d+)'/", $sql, $found) ? shop_product((int) $found[1]) : null;
}

function db_value($sql) { return (strpos($sql, 'SELECT status FROM orders') === 0) ? 'incomplete' : 0; }
function db($sql) { $GLOBALS['writes'][] = $sql; return true; }
function pg_schema_has($table, $column = null) { return $GLOBALS['ready'] && ($table === 'products') && in_array($column, array('preorder', 'preorder_date'), true); }
function pg_bundles_ready() { return true; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function pg_order_item_quantity_refusal() { return ''; }
function escape($value) { return addslashes((string) $value); }
function e($value) { return addslashes((string) $value); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $index => $var) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $var, $text['string']);
	}

	return $text['string'];
}

require $pg_dir . '/includes/fn/preorder.php';
require $pg_dir . '/includes/local_sale.php';

$_SESSION['ecommerce']['local_sale_order_id'] = 50;
$out = array();

foreach (array_keys($GLOBALS['shop']) as $id) {
	$out['refusal'][$id] = local_sale_product_refusal(shop_product($id));
	// A cart line's own id is not the product's.
	$line = array('id' => 900 + $id, 'product_id' => $id, 'quantity' => 1, 'calendar_event_id' => 0) + shop_product($id);
	$out['complete'][$id] = pg_local_order_line_errors(array($line), array())[900 + $id] ?? '';
}

foreach (array('raise' => 3, 'lower' => 1) as $step => $quantity) {
	$GLOBALS['writes'] = array();
	$set = local_sale_set_qty(1, (string) $quantity);
	$out[$step] = array($set['ok'], $set['message'], count($GLOBALS['writes']));
}

echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	$decoded = json_decode(implode("\n", $lines), true);

	return $result = is_array($decoded) ? $decoded : array('error' => implode("\n", $lines));
}

function counter_sale_preorder_test_result()
{
	$run = counter_sale_preorder_test_run();

	if ($run === null) {
		pg_assert_true(true, 'no second PHP here');

		return null;
	}

	pg_assert_same('', $run['error'] ?? '', 'the till runs');

	return $run;
}

function test_counter_preorder_is_sold()
{
	if (($run = counter_sale_preorder_test_result()) === null) {
		return;
	}

	$names = array(1 => 'its day is to come', 2 => 'its day is today', 3 => 'its day has passed', 4 => 'no pre-order', 5 => 'its stock is in', 6 => 'a bundle with a pre-order inside');

	foreach (array('refusal' => 'added', 'complete' => 'completed') as $key => $when) {
		foreach ($names as $id => $name) {
			pg_assert_same('', $run[$key][$id], $name . ', ' . $when);
		}
	}

	pg_assert_same(array(true, '', 1), $run['raise']);
	pg_assert_same(array(true, '', 1), $run['lower']);
}

// The sale of a pre-order writes that its goods wait, and only the counter's.
function test_counter_preorder_line_is_marked()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$at = strpos($source, 'pg_counter_line_wait(');
	pg_assert_true($at !== false);
	pg_assert_true(strpos($source, 'pg_preorder_line_store(') < $at, 'the line has its day by then');
}

// A line as the counter reads it: 1 piece of 2 taken, on pre-order until a day
// ahead of 2026-12-31.
function _counter_short_line(array $line = array())
{
	return $line + array('quantity' => '2', 'taken' => '1', 'inventory' => '1', 'preorder' => '1', 'preorder_date' => '2027-01-20');
}

function test_counter_preorder_sold_past_the_shelf_waits_for_the_rest()
{
	$today = '2026-12-31';
	$none = array('day' => '', 'handed' => 2);

	pg_assert_same(array('day' => '2027-01-20', 'handed' => 1), pg_counter_line_short(_counter_short_line(), array(), $today), '1 there, 2 sold');
	pg_assert_same(array('day' => '2027-01-20', 'handed' => 0), pg_counter_line_short(_counter_short_line(array('taken' => '0')), array(), $today), 'none at the till\'s location');
	pg_assert_same($none, pg_counter_line_short(_counter_short_line(array('taken' => '2')), array(), $today), '2 there, 2 sold');
	pg_assert_same('', pg_counter_line_short(_counter_short_line(array('preorder' => '0')), array(), $today)['day'], 'plain back order');
	pg_assert_same('', pg_counter_line_short(_counter_short_line(array('preorder_date' => $today)), array(), $today)['day'], 'the day has come');
	pg_assert_same('', pg_counter_line_short(_counter_short_line(array('preorder_date' => null)), array(), $today)['day']);
	pg_assert_same($none, pg_counter_line_short(_counter_short_line(array('inventory' => '0', 'taken' => '0')), array(), $today), 'no stock kept');
	pg_assert_same($none, pg_counter_line_short(_counter_short_line(array('taken' => null)), array(), $today), 'nothing recorded');
}

function test_counter_set_is_handed_over_when_every_part_was_taken()
{
	$today = '2026-12-31';
	$set = _counter_short_line(array('quantity' => '3', 'taken' => null, 'preorder' => '0', 'preorder_date' => null));
	$part = function ($per_unit, $taken, array $more = array()) {
		return $more + array('per_unit' => (string) $per_unit, 'taken' => (string) $taken, 'inventory' => '1', 'preorder' => '0', 'preorder_date' => null);
	};
	$soon = array('preorder' => '1', 'preorder_date' => '2027-01-20');

	pg_assert_same(array('day' => '2027-01-20', 'handed' => 1), pg_counter_line_short($set, array($part(2, 3, $soon), $part(1, 3)), $today), '3 of 6 pieces make one set');
	pg_assert_same(array('day' => '2027-01-20', 'handed' => 1), pg_counter_line_short($set, array($part(1, 2, $soon), $part(1, 1)), $today), 'the part that misses the most sets decides');
	pg_assert_same('', pg_counter_line_short($set, array($part(1, 3, $soon), $part(1, 1)), $today)['day'], 'only a part on plain back order is missing');
	pg_assert_same('', pg_counter_line_short($set, array($part(1, 3, $soon), $part(1, 0, array('inventory' => '0'))), $today)['day'], 'a part without stock kept misses nothing');
	pg_assert_same(array('day' => '2027-02-01', 'handed' => 2), pg_counter_line_short(array('preorder' => '1', 'preorder_date' => '2027-02-01') + $set, array($part(1, 2, $soon)), $today), 'the later day of the set and its part');
}

// What the sale writes on the line, and that nothing is written else.
function test_counter_short_line_is_marked()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$line = array();
$parts = array();
$asked = array();
$writes = array();
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_bundles_ready() { return true; }
function pg_return_counter_goods_sql($shipping_on) { return '(goods)'; }
function db_item($sql) { $GLOBALS['asked'][] = $sql; return $GLOBALS['line']; }
function db_items($sql) { $GLOBALS['asked'][] = $sql; return $GLOBALS['parts']; }
function db($sql) { $GLOBALS['writes'][] = trim(preg_replace('/\s+/', ' ', $sql)); return true; }
class db { public static $con = null; }
require $pg_dir . '/includes/fn/stock_sales.php';
require $pg_dir . '/includes/fn/preorder.php';
require $pg_dir . '/includes/fn/counter_handover.php';
$sold = array('quantity' => '2', 'taken' => '1', 'inventory' => '1', 'preorder' => '1', 'preorder_date' => '2027-01-20');
$out = array();

foreach (array('short' => array(), 'whole' => array('taken' => '2'), 'off' => array('preorder' => '0'), 'past' => array('preorder_date' => '2026-12-30')) as $name => $change) {
	$line = $change + $sold;
	$writes = array();
	$out[$name] = array(pg_counter_line_wait_short(9, '2026-12-31'), $writes);
}

$line = array();
$writes = array();
$out['none'] = array(pg_counter_line_wait_short(9, '2026-12-31'), $writes);
$out['asked'] = $asked[0];
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_true(!isset($run['error']), (string) ($run['error'] ?? ''));
	pg_assert_same('2027-01-20', $run['short'][0]);
	pg_assert_same(1, count($run['short'][1]));

	foreach (array('show_shipped_quantity = 1', 'shipped_quantity = 1', "preorder_date = '2027-01-20'", "order_items.id = '9'") as $part) {
		pg_assert_contains($part, $run['short'][1][0]);
	}

	foreach (array("orders.type = 'local'", 'order_items.preorder_date IS NULL', 'order_items.calendar_event_id = 0', '(goods)') as $part) {
		pg_assert_contains($part, $run['asked'], 'which line is asked');
	}

	foreach (array('whole', 'off', 'past', 'none') as $name) {
		pg_assert_same(array('', array()), $run[$name], $name);
	}
}

// One of two was handed over: a unit that comes in later is set aside for it.
function test_counter_short_line_gets_the_unit_that_comes_in()
{
	$sold = time() - 86400;
	$short = pg_counter_line_short(_counter_short_line(array('preorder_date' => date('Y-m-d', time() + 20 * 86400))), array(), date('Y-m-d'));
	$line = array('id' => 9, 'quantity' => 2, 'shipped_quantity' => $short['handed'], 'show_shipped_quantity' => 1, 'preorder_date' => $short['day']);
	$units = pg_units_to_send(array('type' => 'local', 'order_date' => $sold), array($line), time(), 90);
	$row = array('row_id' => '9', 'order_item_id' => '9', 'order_id' => '3', 'order_date' => (string) $sold, 'stock_location_id' => '0', 'product_id' => '4', 'per_unit' => '1', 'asked' => '2', 'taken' => '1');
	$plan = pg_stock_waiting_plan(array(array('location_id' => 0) + pg_stock_waiting_of(array($row), array(3 => $units))[0]), array(0 => 5));

	pg_assert_same(1, $units[9]['to_send'], 'one unit waits');
	pg_assert_same(array(1), array_column($plan, 'units'), 'of five that came in');
}

function test_counter_short_line_is_asked_once_after_the_stock()
{
	$lines = pg_test_function_source('pg_order_complete_lines');
	pg_assert_same(1, substr_count($lines, 'pg_counter_line_wait_short('));
	pg_assert_true(strpos($lines, 'pg_order_complete_line_stock(') < strpos($lines, 'pg_counter_line_wait_short('), 'of what the line took');
	pg_assert_true(strpos($lines, 'pg_counter_line_wait_short(') < strpos($lines, 'pg_preorder_line_access_waits('), 'its access waits as any pre-order\'s');
}

// The till says the day before the sale is made.
function test_counter_cart_says_the_day_of_a_unit_not_in_the_shop()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$reads = 0;
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function e($text) { return $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_bundles_ready() { return true; }
function pg_return_counter_goods_sql($shipping_on) { return '(goods)'; }
function pg_stock_quantities_at($totals, $location_id) { return array(); }
function pg_stock_default_location() { return 0; }
function pg_stock_taken_short($taken, $asked, $tracked = true) { return $tracked && ((int) $taken < (int) $asked); }
function db_items($sql) {
	$GLOBALS['reads']++;

	if (strpos($sql, 'product_bundle_items.quantity AS per_unit') !== false) {
		return array(array('bundle_id' => '6', 'product_id' => '4', 'per_unit' => '2', 'inventory' => '1', 'inventory_quantity' => '3', 'preorder' => '1', 'preorder_date' => '2027-01-20'));
	}

	preg_match('/products\.id IN \(([\d, ]+)\)/', $sql, $ids);

	return array_values(array_filter(array(
		array('id' => '4', 'preorder' => '1', 'preorder_date' => '2027-01-20', 'preorder_ships' => '1'),
		array('id' => '5', 'preorder' => '0', 'preorder_date' => null, 'preorder_ships' => '1'),
		array('id' => '6', 'preorder' => '0', 'preorder_date' => null, 'preorder_ships' => '0'),
	), function ($row) use ($ids) { return in_array($row['id'], explode(', ', $ids[1]), true); }));
}
require $pg_dir . '/includes/fn/preorder.php';
require $pg_dir . '/includes/fn/counter_handover.php';
$line = function ($product_id, $quantity, $inventory = 1) { return array('product_id' => (string) $product_id, 'quantity' => (string) $quantity, 'inventory' => (string) $inventory); };
$out = array('short' => array_keys(pg_counter_cart_labels(array($line(4, 2), $line(5, 2), $line(6, 2)), array(1, 1, 1), '2026-12-31')));
$out['text'] = pg_counter_cart_labels(array($line(4, 2)), array(1), '2026-12-31')[4];
$out['set'] = pg_counter_cart_labels(array($line(6, 2)), array(1), '2026-12-31')[6];
$reads = 0;
$out['enough'] = array(pg_counter_cart_labels(array($line(4, 1), $line(5, 9, 0)), array(1), '2026-12-31'), $reads);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_true(!isset($run['error']), (string) ($run['error'] ?? ''));
	pg_assert_same(array(4, 6), $run['short'], 'the product and the set that holds it; not the plain back order');
	pg_assert_contains('Pre-order, ships from', $run['text']);
	pg_assert_contains('Pre-order, available from', $run['set'], 'a set nothing of which is shipped');
	pg_assert_same(array(array(), 0), $run['enough'], 'a cart met from the shelf reads nothing');
	pg_assert_contains('+= pg_counter_cart_labels($lines, $stocks, ', pg_test_function_text('includes/local_sale.php', 'local_sale_render_rows'));
}

// Every road asks the one refusal of the counter.
function test_counter_every_road_asks()
{
	foreach (array('pg_counter_event_refusal' => 'counter_sale_event', 'pg_counter_list_read' => 'counter_sale_list', 'pg_counter_required_refusal' => 'counter_sale_required', 'pg_local_order_line_errors' => 'local_order') as $function => $module) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
		pg_assert_contains('local_sale_product_refusal(', pg_test_function_source($function), $function);
	}

	pg_assert_contains("'refusal' => pg_counter_event_refusal(\$row)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_order.php'), 'the search');
	pg_assert_contains('local_sale_product_refusal($product)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php'), 'POST /orders');
}
