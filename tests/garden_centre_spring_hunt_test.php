<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that sells plants months before their season: an advance
 * order older than the days the lists look back, a pre-order ended by hand,
 * goods that came early and are given to their orders, the estimated dates of
 * an advance order, and the day its legal documents name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php');

/**
 * An SQLite database with these tables, or null where the runner has none.
 *
 * @param string[] $statements
 * @return PDO|null
 */
function garden_centre_db(array $statements)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach ($statements as $statement) {
		$db->exec($statement);
	}

	return $db;
}

// The plants came and the shop took the pre-order off Edit Product: the
// product keeps no day, the order lines do, and the lists still look back a
// year for them.
function test_garden_centre_pre_order_ended_by_hand_is_still_looked_for()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	// SQLite joins in the order written without being told.
	$sql = str_replace('STRAIGHT_JOIN', 'INNER JOIN', pg_preorder_lines_out_sql(90, 90, $now));
	$old = mktime(12, 0, 0, 1, 5, 2027);
	$db = garden_centre_db(array(
		'CREATE TABLE orders (id INT, status TEXT, order_date INT)',
		'CREATE TABLE order_items (order_id INT, preorder_date TEXT)',
	));

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$found = function ($order_date, $day, $status = 'complete') use ($db, $sql) {
		$db->exec('DELETE FROM orders');
		$db->exec('DELETE FROM order_items');
		$db->exec("INSERT INTO orders VALUES (1, '" . $status . "', " . (int) $order_date . ")");
		$db->exec("INSERT INTO order_items VALUES (1, " . (($day === null) ? 'NULL' : "'" . $day . "'") . ")");

		return (bool) $db->query($sql)->fetchColumn();
	};

	pg_assert_true($found($old, '2027-04-10'), 'sold in January for April');
	pg_assert_false($found($old, null), 'an old order from stock');
	pg_assert_false($found($old, '2027-01-10'), 'its day passed long ago');
	pg_assert_false($found($old, '2027-04-10', 'cancelled'), 'a cancelled order');
	pg_assert_false($found(mktime(12, 0, 0, 3, 5, 2027), '2027-04-10'), 'a recent order is found by its own date');
	pg_assert_false($found(mktime(12, 0, 0, 1, 5, 2026), '2027-04-10'), 'older than the year looked back');

	foreach (array('pg_preorder_order_days', 'pg_preorder_order_waiting_since_sql') as $name) {
		pg_assert_contains('pg_preorder_out_lately(', pg_test_function_source($name), $name);
	}
}

// Nothing recorded on an order of January: its hydrangeas, out since
// 10 April, wait to be sent; what it bought from stock is not known any more.
function test_garden_centre_advance_line_waits_from_its_own_day()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	$line = array('id' => 1, 'quantity' => 2, 'shipped_quantity' => 0);
	$state = function ($order_date, $day, $moved = 0) use ($line, $now) {
		return pg_units_to_send(array('type' => 'online', 'order_date' => $order_date), array($line + array('preorder_date' => $day, 'moved' => $moved)), $now, 90)[1];
	};
	$january = mktime(12, 0, 0, 1, 5, 2027);

	pg_assert_same(array(2, true), array($state($january, '2027-04-10')['to_send'], $state($january, '2027-04-10')['known']), 'out ten days ago');
	pg_assert_same(2, $state($january, '2027-05-10')['to_send'], 'not out yet');
	pg_assert_same(0, $state($january, null)['to_send'], 'bought from stock');
	pg_assert_same(0, $state($january, '2027-01-10')['to_send'], 'out a hundred days ago');
	pg_assert_same(0, $state(mktime(12, 0, 0, 1, 5, 2026), '2027-04-10')['to_send'], 'placed more than a year ago');
	pg_assert_same(array(2, true), array($state($january, '2027-01-10', 1)['to_send'], $state($january, '2027-01-10', 1)['known']), 'put off since the sale: it still waits');
	pg_assert_same(0, $state(mktime(12, 0, 0, 1, 5, 2026), '2026-04-10', 1)['to_send'], 'put off, but placed more than a year ago');
	pg_assert_contains('order_items.preorder_date', pg_test_function_source('pg_orders_units_to_send'), 'the read brings the day');
	pg_assert_contains('pg_preorder_line_moved_sql(', pg_test_function_source('pg_orders_units_to_send'), 'and whether it was moved');
}

// Which lines the stock that comes in is given to, a shelf count's held units
// and the packed boxes' units are read over.
function test_garden_centre_old_advance_lines_are_read()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	$db = garden_centre_db(array(
		'CREATE TABLE orders (id INT, order_date INT)',
		'CREATE TABLE order_items (id INT, order_id INT, product_id INT, preorder_date TEXT, ship_to_id INT)',
		'CREATE TABLE order_item_components (order_item_id INT, product_id INT)',
		'CREATE TABLE products (id INT, preorder_date TEXT)',
		'CREATE TABLE ship_tos (id INT, arrival_date TEXT)',
		'INSERT INTO orders VALUES (1, ' . mktime(12, 0, 0, 1, 5, 2027) . '), (2, ' . mktime(12, 0, 0, 1, 5, 2027) . '), (3, ' . mktime(12, 0, 0, 3, 5, 2027) . '), (4, ' . mktime(12, 0, 0, 1, 5, 2026) . '),
			(5, ' . mktime(12, 0, 0, 1, 5, 2027) . '), (6, ' . mktime(12, 0, 0, 1, 5, 2027) . '), (7, ' . mktime(12, 0, 0, 1, 5, 2027) . ')',
		"INSERT INTO products VALUES (1, '2027-04-10'), (2, NULL), (3, '2027-01-10')",
		// 5 and 6 (a set) were sold for 10 January and put off to April; 7 was not.
		"INSERT INTO order_items VALUES (1, 1, 1, '2027-04-10', 1), (2, 2, 1, NULL, 2), (3, 3, 2, NULL, 3), (4, 4, 1, '2027-04-10', 4), (5, 5, 1, '2027-01-10', 5), (6, 6, 2, '2027-01-10', 6), (7, 7, 3, '2027-01-10', 7)",
		'INSERT INTO order_item_components VALUES (6, 1), (6, 2)',
	));

	foreach (array('pg_stock_waiting_lines', 'pg_stock_count_held_read') as $name) {
		pg_assert_contains('pg_preorder_line_recent_sql(', pg_test_function_source($name), $name);
	}

	if ($db === null) {
		return;
	}

	$ids = function ($ready, $parts = true) use ($db, $now) {
		return array_map('intval', $db->query('SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE '
			. pg_preorder_line_recent_sql(90, $now, 'o', 'oi', $ready, $parts) . ' ORDER BY o.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1, 3, 5, 6), $ids(true), 'the advance orders of January, two of them put off since, and the recent one');
	pg_assert_same(array(1, 3, 5), $ids(true, false), 'a store without sets');
	pg_assert_same(array(3), $ids(false), 'before the upgrade the order date alone');
}

// The plants came three weeks early and all of them were owed: the product
// stands at 0 again and its day is still ahead, but these lines have theirs.
function test_garden_centre_a_line_that_has_its_goods_does_not_wait()
{
	$db = garden_centre_db(array(
		'CREATE TABLE products (id INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT)',
		'CREATE TABLE order_items (id INT, ship_to_id INT, product_id INT, quantity INT, stock_taken INT, preorder_date TEXT)',
		'CREATE TABLE order_item_components (order_item_id INT, product_id INT, quantity INT, stock_taken INT)',
		"INSERT INTO products VALUES (1, 1, 0, 1, '2027-04-10'), (2, 0, 0, 1, '2027-04-10'), (3, 0, 0, 0, NULL)",
		"INSERT INTO order_items VALUES (1, 11, 1, 2, 2, '2027-04-10'), (2, 12, 1, 2, 1, '2027-04-10'), (3, 13, 1, 2, NULL, '2027-04-10'),
			(4, 14, 2, 1, 0, '2027-04-10'), (5, 15, 3, 2, NULL, '2027-04-10'), (6, 16, 3, 2, NULL, '2027-04-10')",
		'INSERT INTO order_item_components VALUES (5, 1, 3, 6), (6, 1, 3, 5)',
	));

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$waiting = function ($taken) use ($db) {
		return array_map('intval', $db->query('SELECT order_items.id FROM order_items LEFT JOIN products ON products.id = order_items.product_id
			WHERE ' . pg_preorder_line_waits_sql('2027-03-20', true, $taken) . ' ORDER BY order_items.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(2, 3, 4, 6), $waiting(true), 'a part, nothing recorded, an untracked product and a set short of one still wait');
	pg_assert_same(array(1, 2, 3, 4, 5, 6), $waiting(false), 'before the upgrade the day alone');
}

// The days an address's goods are there: a plant for April beside secateurs
// leaves in two parts, the first today.
function test_garden_centre_days_of_an_address()
{
	$plant = array('preorder' => 1, 'preorder_date' => '2027-04-10', 'inventory' => 1, 'inventory_quantity' => 0);
	$rose = array('preorder_date' => '2027-05-01') + $plant;
	$tool = array('preorder' => 0, 'preorder_date' => null, 'inventory' => 1, 'inventory_quantity' => 9);

	pg_assert_same(array('first' => '2027-04-10', 'last' => '2027-04-10'), pg_preorder_days_of(array($plant), '2027-02-12'));
	pg_assert_same(array('first' => '2027-04-10', 'last' => '2027-05-01'), pg_preorder_days_of(array($rose, $plant), '2027-02-12'));
	pg_assert_same(array('first' => '', 'last' => '2027-04-10'), pg_preorder_days_of(array($plant, $tool), '2027-02-12'), 'the tool leaves now');
	pg_assert_same(array('first' => '', 'last' => ''), pg_preorder_days_of(array($plant), '2027-04-10'), 'out on its day');
	pg_assert_same(array('first' => '', 'last' => ''), pg_preorder_days_of(array(), '2027-02-12'));
}

// Handling starts when the goods are there: Saturday 10 April, one handling
// day from Monday to Friday, shipped the day after it.
function test_garden_centre_ship_date_counts_from_the_day()
{
	require_once(PG_FUNCTIONS_DIR . '/shipping.php');

	$method = array('id' => 1, 'handle_days' => 1, 'end_of_day' => '16:00:00');

	foreach (array('mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun') as $day) {
		$method['handle_' . $day] = $method['ship_' . $day] = in_array($day, array('sat', 'sun'), true) ? 0 : 1;
	}

	$year = (int) date('Y') + 1;
	$saturday = date('Y-m-d', strtotime('second saturday of april ' . $year));
	$ship = function ($from, $days = 1) use ($method) {
		return get_ship_date(array('preparation_time' => 0, 'shipping_method' => array('handle_days' => $days) + $method, 'excluded_transit_dates' => array(), 'from' => $from))['ship_date'];
	};

	pg_assert_same(date('Y-m-d', strtotime($saturday . ' +3 days')), $ship($saturday), 'handled on Monday, shipped on Tuesday');
	pg_assert_same(date('Y-m-d', strtotime($saturday . ' +2 days')), $ship($saturday, 0), 'no handling: the first shipping day');
	list($none, $passed) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($ship) {
		return array($ship(''), $ship('2020-01-01'));
	});
	pg_assert_same($none, $passed, 'a day that has passed changes nothing');
}

function test_garden_centre_dates_read_the_pre_order()
{
	require_once(PG_FUNCTIONS_DIR . '/shipping.php');
	$source = pg_test_function_source('pg_order_complete_ship_dates');

	pg_assert_contains('pg_preorder_address_days(', pg_test_function_source('pg_order_complete_preorder_days'), 'a new order\'s two dates');
	pg_assert_contains("'from' => \$waits['last']", $source, 'the delivery is over when the last goods came');
	pg_assert_contains('pg_preorder_address_days(', pg_test_function_source('get_delivery_date'), 'the day a method is checked against');
}

// The contract says that delivery takes thirty days at most; a plant sold in
// February for April says its day beside its name.
function test_garden_centre_legal_documents_name_the_day()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
	$source = pg_test_function_source('pg_legal_documents_for_order');

	pg_assert_contains('pg_preorder_labels(', $source, 'the running pre-orders of its products are read');
	pg_assert_contains("pg_preorder_list_text(\$preorders[(int) \$item['product_id']] ?? '')", $source, 'and stand behind the name');
	pg_assert_same(' - Pre-order, ships from 10/4/2027', pg_preorder_list_text('Pre-order, ships from 10/4/2027'));
}
