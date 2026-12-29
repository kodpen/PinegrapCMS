<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A pre-order whose day is still to come is not sold at the counter
 * (pg_preorder_counter_refusal()): neither added, raised nor completed. One
 * whose day has come, or that has none, sells as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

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
$out = array('soon' => $soon, 'later' => $later);

foreach (array_keys($GLOBALS['shop']) as $id) {
	$out['refusal'][$id] = local_sale_product_refusal(shop_product($id));
	// A cart line's own id is not the product's.
	$line = array('id' => 900 + $id, 'product_id' => $id, 'quantity' => 1, 'calendar_event_id' => 0) + shop_product($id);
	$out['complete'][$id] = pg_local_order_line_errors(array($line), array())[900 + $id] ?? '';
}

$out['ticket with its date'] = local_sale_product_refusal(array('id' => 901, 'product_id' => 1, 'calendar_event_id' => 3) + shop_product(1));

$added = local_sale_add_item('', 1, '1');
$out['add'] = array($added['ok'], $added['message'], count($GLOBALS['writes']));

foreach (array('raise' => 3, 'lower' => 1, 'remove' => 0) as $step => $quantity) {
	$GLOBALS['writes'] = array();

	// Removing asks the order's history, which is not read here.
	try {
		$set = local_sale_set_qty(1, (string) $quantity);
	} catch (Throwable $e) {
		$set = array('ok' => true, 'message' => '');
	}

	$out[$step] = array($set['ok'], ($step === 'remove') ? '' : $set['message'], count($GLOBALS['writes']));
}

$set = local_sale_set_qty(3, '3');
$out['raise after its day'] = $set['ok'];

$GLOBALS['ready'] = false;
$out['before the upgrade'] = local_sale_product_refusal(shop_product(1));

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

function counter_sale_preorder_test_text($day)
{
	return 'This is a pre-order that ships from ' . $day . ': it cannot be sold at the counter until that day. It can be ordered on the site.';
}

function test_counter_preorder_is_refused_until_its_day()
{
	if (($run = counter_sale_preorder_test_result()) === null) {
		return;
	}

	$soon = counter_sale_preorder_test_text($run['soon']);

	foreach (array('refusal' => 'added', 'complete' => 'completed') as $key => $when) {
		pg_assert_same($soon, $run[$key][1], 'its day is to come, ' . $when);
		pg_assert_same('', $run[$key][2], 'its day is today, ' . $when);
		pg_assert_same('', $run[$key][3], 'its day has passed, ' . $when);
		pg_assert_same('', $run[$key][4], 'no pre-order, ' . $when);
		pg_assert_same('', $run[$key][5], 'its stock is in, ' . $when);
		pg_assert_same(counter_sale_preorder_test_text($run['later']), $run[$key][6], 'a bundle with a pre-order inside, ' . $when);
	}

	pg_assert_same($soon, $run['ticket with its date']);
	pg_assert_same('', $run['before the upgrade']);
}

function test_counter_preorder_does_not_reach_the_cart()
{
	if (($run = counter_sale_preorder_test_result()) === null) {
		return;
	}

	$soon = counter_sale_preorder_test_text($run['soon']);

	pg_assert_same(array(false, 'Product 1: ' . $soon, 0), $run['add']);
	pg_assert_same(array(false, $soon, 0), $run['raise'], 'a line the cart held before');
	pg_assert_same(array(true, '', 1), $run['lower'], 'is still lowered');
	pg_assert_same(array(true, '', 1), $run['remove'], 'and removed');
	pg_assert_same(true, $run['raise after its day']);
}

// Every road asks the one refusal.
function test_counter_preorder_every_road_asks()
{
	pg_assert_contains('pg_preorder_counter_refusal(', pg_test_function_source('local_sale_product_refusal'));

	foreach (array('pg_counter_event_refusal' => 'counter_sale_event', 'pg_counter_list_read' => 'counter_sale_list', 'pg_counter_required_refusal' => 'counter_sale_required', 'pg_local_order_line_errors' => 'local_order') as $function => $module) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
		pg_assert_contains('local_sale_product_refusal(', pg_test_function_source($function), $function);
	}

	pg_assert_contains("'refusal' => pg_counter_event_refusal(\$row)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_order.php'), 'the search');
	pg_assert_contains('local_sale_product_refusal($product)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php'), 'POST /orders');
}
