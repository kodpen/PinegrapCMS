<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an address whose first parcel left with a part of its goods: a
 * line of 60 of which 36 went reads Partially shipped, and its order is To
 * ship again once a unit of the rest is in the shop (pg_units_rest_here_sql()
 * in pg_order_list_quick_sql()), run on an in-memory SQLite copy of the
 * tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');
require_once(__DIR__ . '/order_list_quick_test.php');

/**
 * One order a case: the lines as quantity, shipped quantity (null for none
 * typed), units taken from the stock (null for no record) and product, the
 * parcels as number => status, the units refunded of the first line, and
 * what is expected: the pill, and whether the order is to ship.
 */
function _partially_shipped_cases()
{
	$moving = array('T' => 'in_transit');
	$partial = lang('Partially shipped');

	// Product 1 tracks its stock, 2 does not, 3 is a pre-order not out yet, 4
	// one that tracks no stock, 5 a set of two of product 1.
	return array(
		'36 of 60 went, the rest is not in' => array(array(array(60, 36, 36, 1)), $moving, 0, $partial, false),
		'the rest came in' => array(array(array(60, 36, 60, 1)), $moving, 0, $partial, true),
		'a part of the rest came in' => array(array(array(60, 36, 40, 1)), $moving, 0, $partial, true),
		'the first parcel arrived' => array(array(array(60, 36, 36, 1)), array('T' => 'delivered'), 0, $partial, false),
		'it arrived and the rest came in' => array(array(array(60, 36, 60, 1)), array('T' => 'delivered'), 0, $partial, true),
		'the rest was refunded' => array(array(array(60, 36, 36, 1)), $moving, 24, lang('Shipped'), false),
		'refunded, and the parcel arrived' => array(array(array(60, 36, 36, 1)), array('T' => 'delivered'), 24, lang('Delivered'), false),
		'no quantity typed' => array(array(array(60, null, 60, 1)), $moving, 0, lang('Shipped'), false),
		'an order from before the stock was kept' => array(array(array(60, 36, null, 1)), array('T' => 'delivered'), 0, $partial, false),
		'a product without stock' => array(array(array(60, 36, 0, 2)), $moving, 0, $partial, true),
		'no parcel: as before' => array(array(array(60, 36, 36, 1)), array(), 0, $partial, true),
		'a bought label that did not move' => array(array(array(60, 36, 36, 1)), array('LBL' => 'created'), 0, $partial, true),
		'a pre-order beside a sent line' => array(array(array(3, null, 3, 1), array(10, 0, 0, 3)), $moving, 0, $partial, false),
		'the pre-order came in early' => array(array(array(3, null, 3, 1), array(10, 0, 10, 3)), $moving, 0, $partial, true),
		'a pre-order without stock, not out' => array(array(array(3, null, 3, 1), array(10, 0, 0, 4)), $moving, 0, $partial, false),
		'a set, no whole one of the rest here' => array(array(array(5, 3, 7, 5)), $moving, 0, $partial, false),
		'a set, one more here' => array(array(array(5, 3, 8, 5)), $moving, 0, $partial, true),
		'the parcel came back, the rest is here' => array(array(array(60, 36, 60, 1)), array('T' => 'returned'), 0, lang('Returned to sender'), true),
		'the parcel came back, the rest is not in' => array(array(array(60, 36, 36, 1)), array('T' => 'returned'), 0, lang('Returned to sender'), false),
	);
}

function test_partially_shipped_reads_the_same_everywhere()
{
	$cases = _partially_shipped_cases();
	$orders = array();
	$names = array_keys($cases);

	foreach ($names as $index => $name) {
		$id = $index + 1;
		$lines = array();

		foreach ($cases[$name][0] as $line) {
			$lines[] = array('quantity' => $line[0], 'shipped_quantity' => (int) $line[1], 'show_shipped_quantity' => ($line[1] === null) ? 0 : 1);
		}

		$orders[$id] = array(
			'refund_notes' => $cases[$name][2] ? array('lines:' . _order_list_quick_line_id($id * 10, 0) . '=' . $cases[$name][2]) : array(), 'returned' => array(),
			'status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => '', 'paid_at' => 1, 'total' => 1000,
			'addresses' => array($id * 10 => array('ship_date' => '2026-11-10', 'delivery_date' => '2026-11-12', 'lines' => $lines, 'parcels' => $cases[$name][1])),
		);
	}

	foreach (_order_list_quick_by_rule($orders, '2026-11-22', true) as $id => $codes) {
		$address = $orders[$id]['addresses'][$id * 10];
		$address['parcels'] = _order_list_quick_words($address['parcels']);

		foreach (array_keys($address['lines']) as $index) {
			$address['lines'][$index]['id'] = _order_list_quick_line_id($id * 10, $index);
		}

		$addresses = pg_order_addresses_units(array($id * 10 => $address), _order_list_quick_refunded($orders[$id]));
		pg_assert_same($cases[$names[$id - 1]][3], pg_order_view_states($orders[$id], $addresses, '2026-11-22')['shipping'][0], $names[$id - 1]);
	}

	$db = _order_list_quick_db($orders);

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db->exec('CREATE TABLE products (id INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT)');
	$db->exec("INSERT INTO products VALUES (1, 1, 0, 0, NULL), (2, 0, 0, 0, NULL), (3, 1, 0, 1, '2027-03-01'), (4, 0, 0, 1, '2027-03-01'), (5, 0, 0, 0, NULL)");
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT, stock_taken INT)');

	foreach (array('product_id INT', 'preorder_date TEXT', 'stock_taken INT') as $column) {
		$db->exec('ALTER TABLE order_items ADD COLUMN ' . $column);
	}

	foreach ($names as $index => $name) {
		foreach ($cases[$name][0] as $place => $line) {
			$id = _order_list_quick_line_id(($index + 1) * 10, $place);
			$set = ($line[3] === 5);
			$db->prepare('UPDATE order_items SET product_id = ?, preorder_date = ?, stock_taken = ? WHERE id = ?')
				->execute(array($line[3], in_array($line[3], array(3, 4), true) ? '2027-03-01' : null, $set ? 0 : $line[2], $id));

			if ($set) {
				$db->prepare('INSERT INTO order_item_components (order_item_id, product_id, quantity, stock_taken) VALUES (?, 1, 2, ?)')->execute(array($id, $line[2]));
			}
		}
	}

	$kept = function ($code, $lines = false) use ($db) {
		$sql = pg_order_list_quick_sql($code, '2026-11-22', true, true, false, false, false, true, true, true);
		$from = $lines ? 'order_items AS a LEFT JOIN orders ON orders.id = a.order_id' : 'orders';

		return array_map('intval', $db->query('SELECT DISTINCT orders.id FROM ' . $from . ' WHERE ' . $sql . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN));
	};
	$expected = function ($keep) use ($cases, $names) {
		return array_values(array_map(function ($name) use ($names) {
			return array_search($name, $names, true) + 1;
		}, array_keys(array_filter($cases, $keep))));
	};

	pg_assert_same($expected(function ($case) { return $case[4]; }), $kept('to_ship'), 'To ship');
	pg_assert_same($kept('to_ship'), $kept('to_ship_line', true), 'the menu\'s count asks the same of each line');
	$owes = $expected(function ($case) { return in_array($case[3], array(lang('Partially shipped'), lang('Returned to sender')), true); });
	pg_assert_same($owes, $kept('unshipped'), 'Unshipped: every order that owes units, in the shop or not');
	pg_assert_same($expected(function ($case) { return $case[3] === lang('Shipped'); }), $kept('shipped'), 'Shipped');
	pg_assert_same($expected(function ($case) { return $case[3] === lang('Delivered'); }), $kept('delivered'), 'Delivered');
	pg_assert_same(array(), array_intersect($owes, $kept('sent')), 'none of them counts as sent');
	pg_assert_same($expected(function ($case) { return $case[3] === lang('Returned to sender'); }), $kept('returned'), 'Returned to sender');

	// Before the update that keeps the units taken nothing says that a rest is
	// in the shop.
	$before = $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_quick_sql('to_ship', '2026-11-22', true, true, false, false, false, true, true, false))->fetchAll(PDO::FETCH_COLUMN);
	pg_assert_same(array(array_search('no parcel: as before', $names, true) + 1, array_search('a bought label that did not move', $names, true) + 1), array_map('intval', $before), 'without the column');
}

// Two addresses: what one still owes is the order's word.
function test_partially_shipped_with_a_second_address()
{
	$typed = function ($sent, array $parcels) {
		return array('lines' => array(array('id' => 1, 'quantity' => 60, 'shipped_quantity' => $sent, 'show_shipped_quantity' => 1)), 'parcels' => $parcels);
	};
	$pill = function (array $addresses) {
		return pg_order_view_states(array('status' => 'complete', 'total' => 1000), $addresses, '2026-11-22')['shipping'][0];
	};

	pg_assert_same(lang('Partially shipped'), $pill(array($typed(36, array('in_transit')), $typed(60, array('delivered')))));
	pg_assert_same(lang('Partially shipped'), $pill(array($typed(36, array('returned')), $typed(60, array('delivered')))), 'the parcel came back and 24 were never sent');
	pg_assert_same(lang('Shipped'), $pill(array($typed(60, array('returned')), $typed(60, array('delivered')))), 'all of it had been sent');
}

// Delivered two years ago, 2 ordered and 1 typed as shipped: its line keeps no
// record of the stock it took, so the update brings it into no list of work.
function test_partially_shipped_an_old_order_stays_out_of_to_ship()
{
	$orders = array(1 => array(
		'refund_notes' => array(), 'returned' => array(), 'status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => '', 'paid_at' => 1, 'total' => 1000,
		'addresses' => array(10 => array('ship_date' => '2024-11-10', 'delivery_date' => '2024-11-12', 'lines' => array(array('quantity' => 2, 'shipped_quantity' => 1, 'show_shipped_quantity' => 1)), 'parcels' => array('T' => 'delivered'))),
	));
	$db = _order_list_quick_db($orders);

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db->exec('CREATE TABLE products (id INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT)');
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT, stock_taken INT)');

	foreach (array('product_id INT DEFAULT 1', 'preorder_date TEXT', 'stock_taken INT') as $column) {
		$db->exec('ALTER TABLE order_items ADD COLUMN ' . $column);
	}

	$found = function ($code) use ($db) {
		return $db->query('SELECT COUNT(*) FROM orders WHERE ' . pg_order_list_quick_sql($code, '2026-11-22', true, true, false, false, false, true, true, true))->fetchColumn();
	};

	// A product with stock on the shelf, one without, one that tracks none, one
	// deleted since.
	foreach (array('(1, 1, 50, 0, NULL)', '(1, 1, 0, 0, NULL)', '(1, 0, 0, 0, NULL)', '') as $product) {
		$db->exec('DELETE FROM products');
		$db->exec($product ? 'INSERT INTO products VALUES ' . $product : 'SELECT 1');
		pg_assert_same(0, (int) $found('to_ship'), 'not to ship: ' . $product);
	}

	pg_assert_same(array(1, 0, 0), array((int) $found('unshipped'), (int) $found('shipped'), (int) $found('delivered')), 'its own record says that a unit was not sent');

	// A set sold before the record: its components have none.
	$db->exec('INSERT INTO products VALUES (1, 1, 50, 0, NULL)');
	$db->exec('INSERT INTO order_item_components (order_item_id, product_id, quantity) SELECT id, 1, 2 FROM order_items WHERE ship_to_id = 10');
	pg_assert_same(0, (int) $found('to_ship'), 'nor a set');
}
