<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the goods that come in and the orders that already wait for them
 * (includes/fn/stock_waiting.php): which lines wait and for how many units,
 * who takes what of the units that are there, the read run on an in-memory
 * SQLite copy of the tables, and a source pin that every writer that brings
 * goods in asks the one function before it announces the product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

// One row as the read gives it.
function _stock_waiting_row($line, $order, $date, $asked, $taken, $per_unit = 1)
{
	return array('row_table' => ($per_unit > 1) ? 'order_item_components' : 'order_items', 'row_id' => (string) $line, 'order_item_id' => (string) $line,
		'order_id' => (string) $order, 'order_number' => '10' . $order, 'order_date' => (string) $date, 'stock_location_id' => '0',
		'product_id' => '4', 'per_unit' => (string) $per_unit, 'asked' => (string) $asked, 'taken' => (string) $taken);
}

function test_stock_waiting_owed_is_what_is_still_to_send_and_not_taken()
{
	$waits = array('sent' => 0, 'to_send' => 5);

	pg_assert_same(5, pg_stock_waiting_owed(5, 0, 1, $waits), 'nothing taken: all of it');
	pg_assert_same(3, pg_stock_waiting_owed(5, 2, 1, $waits), 'a part taken: the rest');
	pg_assert_same(0, pg_stock_waiting_owed(5, 5, 1, $waits), 'taken in full');
	pg_assert_same(0, pg_stock_waiting_owed(5, 0, 1, array('sent' => 5, 'to_send' => 0)), 'sent: nothing waits');
	pg_assert_same(0, pg_stock_waiting_owed(5, 0, 1, array('sent' => 0, 'to_send' => 0)), 'an old order nobody knows of');
	pg_assert_same(0, pg_stock_waiting_owed(5, 2, 1, array('sent' => 0, 'to_send' => 2)), 'three refunded before sending: the two taken are enough');
	pg_assert_same(3, pg_stock_waiting_owed(5, 2, 1, array('sent' => 2, 'to_send' => 3)), 'the two taken were sent, three wait');
	pg_assert_same(2, pg_stock_waiting_owed(5, 0, 1, array('sent' => 3, 'to_send' => 2)), 'three sent without the stock: two wait');
	pg_assert_same(7, pg_stock_waiting_owed(10, 3, 2, $waits), 'a bundle of two each: ten asked, three taken');
	pg_assert_same(0, pg_stock_waiting_owed(5, 0, 1, array()), 'a line that is not in the order');
}

function test_stock_waiting_oldest_line_first()
{
	$state = array('sent' => 0, 'to_send' => 3);
	$lines = pg_stock_waiting_of(
		array(_stock_waiting_row(9, 3, 300, 3, 0), _stock_waiting_row(8, 2, 100, 3, 0), _stock_waiting_row(7, 2, 100, 3, 1), _stock_waiting_row(5, 1, 200, 3, 3)),
		array(3 => array(9 => $state), 2 => array(8 => $state, 7 => $state), 1 => array(5 => $state)));

	pg_assert_same(array(7, 8, 9), array_column($lines, 'row_id'), 'by the order\'s date, then the line; a line taken in full is out');
	pg_assert_same(array(2, 3, 3), array_column($lines, 'owed'), 'each with what it waits for');
}

function test_stock_waiting_units_are_given_once_and_the_rest_is_on_sale()
{
	$line = function ($id, $owed, $location = 0) {
		return array('row_id' => $id, 'owed' => $owed, 'location_id' => $location);
	};
	$given = function ($plan) {
		return array_map(function ($step) {
			return array($step['line']['row_id'], $step['units']);
		}, $plan);
	};

	pg_assert_same(array(array(1, 3), array(2, 3)), $given(pg_stock_waiting_plan(array($line(1, 3), $line(2, 3)), array(0 => 10))), 'ten came: six are given, four stay');
	pg_assert_same(array(array(1, 3), array(2, 1)), $given(pg_stock_waiting_plan(array($line(1, 3), $line(2, 3)), array(0 => 4))), 'four came: the second takes a part');
	pg_assert_same(array(), pg_stock_waiting_plan(array($line(1, 3)), array(0 => 0)), 'nothing there, nothing given');
	pg_assert_same(array(array(2, 2)), $given(pg_stock_waiting_plan(array($line(1, 3, 7), $line(2, 2, 8)), array(8 => 5))), 'an order takes at its own location only');
}

function test_stock_waiting_read_runs()
{
	pg_assert_same('', pg_stock_waiting_sql(array(0), 0, '', true), 'no product, no read');

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INT, status TEXT, type TEXT, order_date INT, stock_location_id INT DEFAULT 0)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, stock_taken INT, saved_for_later INT DEFAULT 0, preorder_date TEXT, show_shipped_quantity INT DEFAULT 0, shipped_quantity INT DEFAULT 0)');
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, product_id INT, quantity INT, stock_taken INT)');

	foreach (array("1, 101, 'complete', 'online', 500", "2, 102, 'exported', 'online', 500", "3, 103, 'complete', 'local', 500", "4, 104, 'cancelled', 'online', 500", "5, 105, 'complete', 'online', 50") as $order) {
		$db->exec('INSERT INTO orders (id, order_number, status, type, order_date) VALUES (' . $order . ')');
	}

	// id, order, delivery, product, quantity, taken, saved for later
	foreach (array('1,1,1,4,7,2,0', '2,2,1,4,3,0,0', '3,3,1,4,9,0,0', '4,4,1,4,9,0,0', '5,5,1,4,9,0,0', '6,1,1,4,9,0,1', '7,1,1,4,9,NULL,0', '8,1,1,4,2,2,0', '9,1,0,4,9,0,0', '10,1,1,9,2,NULL,0') as $item) {
		$db->exec('INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity, stock_taken, saved_for_later) VALUES (' . $item . ')');
	}

	$db->exec('INSERT INTO order_item_components VALUES (1, 1, 10, 4, 3, 1), (2, 1, 10, 5, 1, 2)');

	// Counter lines: a pre-order that waits, one handed over, one sold before
	// the hand-over was kept, and a waiting mark on a line that is no pre-order.
	foreach (array("11,3,0,4,5,1,'2030-01-01',1,0", "12,3,0,4,5,0,'2030-01-01',1,5", "13,3,0,4,5,0,'2030-01-01',0,0", '14,3,0,4,5,0,NULL,1,0') as $item) {
		$db->exec('INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity, stock_taken, preorder_date, show_shipped_quantity, shipped_quantity) VALUES (' . $item . ')');
	}

	$sql = pg_stock_waiting_sql(array(4, '5', 0), 100, ' AND (oi.saved_for_later = 0)', true, true, pg_counter_line_waits_sql('oi', 'o', true));
	$result = $db->query($sql);
	$rows = $result ? $result->fetchAll(PDO::FETCH_ASSOC) : array();
	$seen = array();

	foreach ($rows as $row) {
		$seen[] = $row['row_table'] . ' ' . $row['row_id'] . ': ' . $row['taken'] . '/' . $row['asked'];
	}

	sort($seen);
	pg_assert_same(array('order_item_components 1: 1/6', 'order_items 11: 1/5', 'order_items 1: 2/7', 'order_items 2: 0/3'), $seen,
		'a counter pre-order waits; other counter sales, cancelled, old, saved, unrecorded, full lines and lines with no delivery are out; a bundle waits on its component');
}

function test_stock_waiting_is_said_with_both_figures()
{
	$said = pg_stock_waiting_sentence(array('name' => 'MUG - Blue mug', 'given' => 6, 'orders' => array('101', '102'), 'left' => 4));
	pg_assert_same(array('MUG - Blue mug', '6', '#101, #102', '4'), $said['vars'], 'the units given, to whom, and what is on sale');

	$many = pg_stock_waiting_sentence(array('name' => 'A', 'given' => 12, 'orders' => array_map('strval', range(1, 12)), 'left' => 0));
	pg_assert_contains('#10, …', $many['vars'][2], 'ten numbers at most');
}

// The units leave the stock and reach the line together: cut off anywhere,
// they are in the stock and not on the line, or the other way round.
function test_stock_waiting_take_is_whole_or_not_at_all()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/stock_waiting_take_run.php')), true);
	pg_assert_same(array(2, 3, 2), $out['whole'], 'two of five units');
	pg_assert_same(3, $out['still back'], 'they make up for units a cancel had put back');
	pg_assert_same(array(0, 5, 0), $out['cancelled'], 'an order cancelled meanwhile');
	pg_assert_same(array(0, 5, 0), $out['taken meanwhile'], 'a line another writer changed');
	pg_assert_same(array(0, 0, 0), $out['none there'], 'nothing to give');
	pg_assert_true(count($out['cut']) >= 6, 'cut at each statement');
	pg_assert_same(array('5 0'), array_values(array_unique($out['cut'])), 'no unit is lost');
}

function test_stock_waiting_every_way_goods_come_in_asks_it()
{
	foreach (array(
		'includes/erp/stock.php'                => array('function erp_stock_apply_pending(', "pg_announce('inventory.changed'"),
		'includes/erp/stock_counts.php'         => array('function erp_stock_count_apply(', 'pg_marketplace_product_changed($product_id)'),
		'includes/fn/ecommerce.php'             => array('function pg_product_stock_changed(', 'pg_product_stock_events('),
		'includes/api/resources/inventory.php'  => array('function api_inventory_apply(', "pg_announce('inventory.changed'"),
		'includes/workspace/changes.php'        => array('function ws_change_write_stock(', "pg_announce('inventory.changed'"),
		// Before the queue of the marketplaces, which the end of the file writes.
		'includes/fn/product_import_run.php'    => array('function pg_product_run_give(', 'pg_marketplace_products_changed('),
		'includes/fn/stock_moves.php'           => array('function pg_stock_transfer(', "return array('ok' => true"),
		'includes/fn/stock_locations_closed.php' => array('function pg_stock_closed_announce(', 'pg_product_stock_changed('),
	) as $file => $between) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$from = strpos($source, $between[0]);
		$to = ($from === false) ? false : strpos($source, $between[1], $from);
		pg_assert_true($to !== false, $file . ': the writer and its announcement are found');
		$body = substr($source, (int) $from, (int) $to - (int) $from);
		pg_assert_true((strpos($body, 'pg_stock_give_waiting(') !== false) || (strpos($body, 'pg_stock_waiting_serve(') !== false),
			$file . ': waiting orders take their units before the product is announced');
	}
}

function test_stock_waiting_takes_what_a_cancelled_order_gives_back()
{
	$body = pg_test_function_source('pg_stock_put_back_units');
	$give = strpos($body, 'pg_stock_give_waiting($product_id, $before)');

	pg_assert_true($give !== false, 'the orders that wait are asked');
	pg_assert_true($give > strpos($body, 'pg_stock_put_back_record('), 'after the line says what it gave');
	pg_assert_true($give < strpos($body, 'pg_product_stock_changed('), 'before the product is announced');
	pg_assert_contains("if (\$serves || \$leaves || (\$order && ((string) \$order['status'] === 'cancelled')))", $body, 'an order that still stands takes back its own units only when it needs them no more');
}
