<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units a stock plan product owes on back order
 * (includes/erp/stock_plan.php): what a sale asked less what it really took
 * from stock, on deliveries whose goods have not left, counter sales and
 * lines with no record left out; the batch's read run on an in-memory
 * SQLite copy of the tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');

// One row as the owed read gives it.
function _erp_stock_plan_owed_row($product_id, $asked, $taken, $parcels = 0, $shipped = 0, $ship_date = '0000-00-00')
{
	return array('product_id' => $product_id, 'asked' => $asked, 'taken' => $taken, 'parcels' => $parcels, 'shipped' => $shipped, 'ship_date' => $ship_date);
}

// The sum: asked less taken, only while the goods of the delivery have not left.
function test_erp_stock_plan_owed_sum()
{
	$today = '2026-12-18';
	$owed = erp_stock_plan_owed(array(
		_erp_stock_plan_owed_row(4, 7, 2),
		_erp_stock_plan_owed_row(4, 3, 1),
		_erp_stock_plan_owed_row(4, 2, 2),
		_erp_stock_plan_owed_row(5, 6, 0, 1),
		_erp_stock_plan_owed_row(5, 6, 0, 0, 2),
		_erp_stock_plan_owed_row(5, 6, 0, 0, 0, '2026-12-18'),
		_erp_stock_plan_owed_row(5, 4, 1, 0, 0, '2026-12-20'),
		_erp_stock_plan_owed_row(6, 4, null),
	), $today);

	pg_assert_same(7, $owed[4], '5 + 2 owed, a line taken in full owes nothing');
	pg_assert_same(3, $owed[5], 'a tracking number, a shipped quantity or a ship date come: the goods left; a later ship date still owes');
	pg_assert_false(isset($owed[6]), 'a line with no record is not counted');
	pg_assert_same(array(), erp_stock_plan_owed(array(), $today), 'nothing read, nothing owed');
}

// The batch's read on SQLite: plain lines and bundle components, complete or
// exported orders of the last 90 days, counter sales and saved lines left out.
function test_erp_stock_plan_owed_sql_runs()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, shipped_quantity INT DEFAULT 0, stock_taken INT, saved_for_later INT DEFAULT 0)');
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, product_id INT, quantity INT, stock_taken INT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, ship_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT)');

	$today = '2026-12-18';
	$now = erp_stock_plan_day_bounds($today)[0];
	$old = erp_stock_plan_day_bounds('2026-09-01')[0];
	$none = '0000-00-00';

	// order id, status, type, date, ship_date
	foreach (array(
		array(1, 'complete', 'online', $now, $none),
		array(2, 'exported', 'online', $now, $none),
		array(3, 'complete', 'local', $now, $none),
		array(4, 'cancelled', 'online', $now, $none),
		array(5, 'complete', 'online', $old, $none),
		array(6, 'complete', 'online', $now, $none),
		array(7, 'incomplete', 'online', $now, $none),
	) as $o) {
		$db->prepare('INSERT INTO orders (id, status, type, order_date) VALUES (?, ?, ?, ?)')->execute(array($o[0], $o[1], $o[2], $o[3]));
		$db->prepare('INSERT INTO ship_tos (id, order_id, ship_date) VALUES (?, ?, ?)')->execute(array($o[0] * 10, $o[0], $o[4]));
	}

	// line id, order, product, quantity, taken, saved for later
	foreach (array(
		array(11, 1, 4, 7, 2, 0),
		array(12, 1, 4, 3, 3, 0),
		array(13, 1, 9, 5, 0, 0),
		array(14, 1, 4, 5, 0, 1),
		array(21, 2, 4, 2, 0, 0),
		array(22, 2, 50, 3, 3, 0),
		array(31, 3, 4, 9, 0, 0),
		array(41, 4, 4, 9, 0, 0),
		array(51, 5, 4, 9, 0, 0),
		array(61, 6, 4, 9, 0, 0),
		array(62, 6, 4, 1, null, 0),
		array(71, 7, 4, 9, 0, 0),
	) as $l) {
		$db->prepare('INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity, stock_taken, saved_for_later) VALUES (?, ?, ?, ?, ?, ?, ?)')
			->execute(array($l[0], $l[1], $l[1] * 10, $l[2], $l[3], $l[4], $l[5]));
	}

	// Bundle 50 = 2 × product 5: 3 bundles ask 6, the sale took 1.
	$db->exec('INSERT INTO order_item_components (order_id, order_item_id, product_id, quantity, stock_taken) VALUES (2, 22, 5, 2, 1)');
	// Order 6's delivery has a tracking number: its goods left.
	$db->exec("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number) VALUES (6, 60, 'TR1')");

	$sql = erp_stock_plan_owed_sql(array(4, '5', 0), erp_stock_plan_owed_since($today), ' AND (oi.saved_for_later = 0)', true);
	$result = $db->query($sql);
	pg_assert_true($result !== false, 'the read runs');

	$owed = erp_stock_plan_owed($result ? $result->fetchAll(PDO::FETCH_ASSOC) : array(), $today);
	ksort($owed);
	pg_assert_same(array(4 => 7, 5 => 5), $owed, 'order 1 owes 5 and order 2 owes 2 of product 4; the bundle owes 5 of product 5');

	$plain = erp_stock_plan_owed_sql(array(4, 5), erp_stock_plan_owed_since($today), '', false);
	pg_assert_false(strpos($plain, 'order_item_components') !== false, 'no component read before bundles');
	pg_assert_same('', erp_stock_plan_owed_sql(array(0), 0, '', true), 'no product, no read');
}

// The forecast is handed the stock less the owed units and orders them.
function test_erp_stock_plan_owed_reaches_the_quantity()
{
	$settings = array('safety' => 7, 'cover' => 30, 'dead' => 90);
	$in = array('speed' => 1.0, 'season' => 1.0, 'stock' => 0 - 5, 'open' => 4, 'lead' => 10, 'today' => '2026-12-18');

	pg_assert_same(48, erp_stock_plan_forecast($in, $settings)['quantity'], '47 − 4 open + 5 owed');
	pg_assert_same(90, ERP_STOCK_PLAN_OWED_DAYS, 'orders of the last 90 days');
	pg_assert_same(erp_stock_plan_day_bounds('2026-09-19')[0], erp_stock_plan_owed_since('2026-12-18'), 'from the start of the day 90 days back');
}
