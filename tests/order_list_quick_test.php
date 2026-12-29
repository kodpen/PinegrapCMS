<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders list's quick filters (includes/fn/order_list.php):
 * each filter's SQL, run on an in-memory SQLite copy of the tables, keeps
 * the same sample orders as the pure rules of one order (the payment rule
 * and the shipping pill of pg_order_view_states()), and the segmented
 * control that offers them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(__DIR__ . '/helpers/shipped_units_columns.php');

/**
 * The sample orders: each order row with its addresses (ship_to_id =>
 * ship_date, delivery_date, lines, parcels as number => status; a number
 * that starts with LBL is a bought label's own).
 */
function _order_list_quick_samples()
{
	$line = function ($quantity, $shipped, $show = 1) {
		return array('quantity' => $quantity, 'shipped_quantity' => $shipped, 'show_shipped_quantity' => $show);
	};
	$address = function ($ship_date, $delivery_date, array $lines, array $parcels = array()) {
		return array('ship_date' => $ship_date, 'delivery_date' => $delivery_date, 'lines' => $lines, 'parcels' => $parcels);
	};
	$order = function ($status, $method, $paid_at, $total, array $addresses, $transaction = '') {
		return array('refund_notes' => array(), 'returned' => array(), 'status' => $status, 'payment_method' => $method, 'transaction_id' => $transaction, 'paid_at' => $paid_at, 'total' => $total, 'addresses' => $addresses);
	};
	$none = '0000-00-00';

	return array(
		1 => $order('complete', 'Offline Payment', 0, 1000, array(11 => $address($none, $none, array($line(1, 0))))),
		2 => $order('complete', 'Credit/Debit Card', 1, 1000, array(21 => $address($none, $none, array($line(1, 0))))),
		3 => $order('complete', 'Credit/Debit Card', 1, 1000, array(31 => $address('2026-11-20', $none, array($line(1, 0))))),
		4 => $order('exported', 'Credit/Debit Card', 1, 1000, array(41 => $address('2026-11-10', '2026-11-12', array($line(1, 0))))),
		5 => $order('complete', 'Credit/Debit Card', 1, 1000, array(
			51 => $address($none, '2026-11-01', array($line(1, 0, 0)), array('T51' => 'delivered')),
			52 => $address($none, $none, array($line(1, 0)), array('T52' => 'in_transit')),
		)),
		6 => $order('complete', 'Credit/Debit Card', 1, 1000, array(
			61 => $address('2026-11-01', $none, array($line(1, 0)), array('T61' => 'in_transit')),
			62 => $address($none, $none, array($line(1, 0))),
		)),
		7 => $order('complete', 'Credit/Debit Card', 1, 1000, array(71 => $address($none, $none, array($line(1, 0)), array('' => 'delivered')))),
		8 => $order('complete', 'Credit/Debit Card', 1, 1000, array(81 => $address($none, $none, array($line(1, 0, 0)), array('A8' => 'delivered', 'B8' => 'delivered')))),
		9 => $order('complete', 'Credit/Debit Card', 1, 1000, array(91 => $address($none, $none, array($line(2, 2), $line(1, 0, 0))))),
		10 => $order('complete', 'Credit/Debit Card', 1, 1000, array(101 => $address($none, $none, array($line(3, 1))))),
		11 => $order('complete', 'Credit/Debit Card', 1, 1000, array()),
		12 => $order('complete', 'Credit/Debit Card', 1, 1000, array(121 => $address('2026-12-01', '2026-12-03', array($line(1, 0))))),
		13 => $order('complete', 'Offline Payment', 0, 0, array(131 => $address($none, $none, array($line(1, 0))))),
		14 => $order('cancelled', 'Credit/Debit Card', 1, 1000, array(141 => $address($none, '2026-11-02', array($line(1, 0))))),
		15 => $order('complete', 'PayPal Checkout', 0, 1000, array(151 => $address($none, $none, array($line(1, 0))))),
		16 => $order('exported', 'Offline Payment', 0, 1000, array(161 => $address($none, $none, array($line(1, 0))))),
		17 => $order('incomplete', '', 0, 0, array(171 => $address($none, $none, array($line(1, 0))))),
		18 => $order('complete', 'Credit/Debit Card', 1, 1000, array(181 => $address($none, $none, array($line(1, 0)), array('X18' => 'mystery')))),
		19 => $order('cancelled', 'Credit/Debit Card', 1, 1000, array(191 => $address($none, $none, array($line(1, 0))))),
		20 => $order('complete', 'Credit/Debit Card', 0, 1000, array(201 => $address($none, $none, array($line(1, 0)))), 'pi_3PqXyZ'),
		21 => $order('complete', 'Credit/Debit Card', 0, 1000, array(211 => $address($none, $none, array($line(1, 0)))), 'ch_1'),
		22 => $order('complete', 'Credit/Debit Card', 0, 1000, array(221 => $address($none, $none, array($line(1, 0)))), null),
		23 => $order('complete', 'Offline Payment', 0, 1000, array(231 => $address('2026-11-10', '2026-11-12', array($line(1, 1)), array('R23' => 'returned')))),
		24 => $order('complete', 'Credit/Debit Card', 1, 1000, array(
			241 => $address('2026-11-10', '2026-11-12', array($line(1, 1)), array('R24' => 'returned')),
			242 => $address('2026-11-10', '2026-11-12', array($line(1, 1)), array('D24' => 'delivered')),
		)),
		25 => $order('complete', 'Credit/Debit Card', 1, 1000, array(251 => $address('2026-11-10', '2026-11-12', array($line(2, 2)), array('R25' => 'returned', 'N25' => 'delivered')))),
		26 => $order('complete', 'Credit/Debit Card', 1, 1000, array(261 => $address('2026-11-22', '2026-11-22', array($line(1, 0, 0))))),
		27 => $order('complete', 'Offline Payment', 0, 1000, array(271 => $address('2026-11-22', '2026-11-22', array($line(1, 0, 0))))),
		28 => $order('complete', 'Credit/Debit Card', 1, 1000, array(281 => $address($none, '2026-11-20', array($line(2, 1)), array('D28' => 'delivered')))),
		29 => $order('complete', 'Credit/Debit Card', 1, 1000, array(291 => $address($none, $none, array($line(2, 2), $line(1, 1))))),
		30 => $order('complete', 'Credit/Debit Card', 1, 1000, array(301 => $address('2026-11-20', '2026-11-21', array($line(2, 2), $line(1, 1)), array('D30' => 'delivered', 'E30' => 'delivered')))),
		31 => $order('cancelled', 'Credit/Debit Card', 1, 1000, array(311 => $address('2026-11-01', '2026-11-02', array($line(2, 1))))),
		// Order 32 and on: a refund by lines, a line's id being its address's
		// id and its place in it (_order_list_quick_line_id()).
		32 => array('refund_notes' => array('points:3 lines:3211=1,-1=1')) + $order('complete', 'Credit/Debit Card', 1, 1000, array(321 => $address($none, $none, array($line(2, 1)), array('D32' => 'delivered')))),
		33 => array('refund_notes' => array('lines:3311=1', 'lines:3311=1')) + $order('complete', 'Credit/Debit Card', 1, 1000, array(331 => $address($none, $none, array($line(2, 0, 0))))),
		34 => array('refund_notes' => array('lines@7:3411=2 points-lines:3412=1')) + $order('complete', 'Credit/Debit Card', 1, 1000, array(341 => $address($none, $none, array($line(2, 2), $line(1, 0, 0))))),
		35 => array('refund_notes' => array('lines@7:3511=2 points-lines:35111=2')) + $order('complete', 'Credit/Debit Card', 1, 1000, array(351 => $address($none, $none, array($line(2, 1))))),
		// The unit refunded by lines came back as a return: it had been sent.
		36 => array('refund_notes' => array('lines:3611=1'), 'returned' => array(3611 => 1)) + $order('complete', 'Credit/Debit Card', 1, 1000, array(361 => $address($none, $none, array($line(2, 1)), array('D36' => 'delivered')))),
		// A quantity stored without its mark counts as typed.
		37 => $order('complete', 'Credit/Debit Card', 1, 1000, array(371 => $address($none, $none, array($line(2, 1, 0)), array('D37' => 'delivered')))),
		// Order 38 and on: a bought label, which has left once it moved.
		38 => $order('complete', 'Credit/Debit Card', 1, 1000, array(381 => $address($none, $none, array($line(3, 0, 0)), array('LBL38' => 'created')))),
		39 => $order('complete', 'Credit/Debit Card', 1, 1000, array(391 => $address($none, $none, array($line(3, 0, 0)), array('LBL39' => 'in_transit')))),
		40 => $order('complete', 'Credit/Debit Card', 1, 1000, array(401 => $address($none, $none, array($line(3, 3)), array('LBL40' => 'created')))),
		41 => $order('complete', 'Credit/Debit Card', 1, 1000, array(411 => $address($none, $none, array($line(3, 0, 0)), array('LBL41' => 'created', 'D41' => 'delivered')))),
		42 => array('refund_notes' => array('lines:4211=2')) + $order('complete', 'Credit/Debit Card', 1, 1000, array(421 => $address($none, $none, array($line(3, 0, 0)), array('LBL42' => 'created')))),
		43 => $order('complete', 'Credit/Debit Card', 1, 1000, array(431 => $address($none, $none, array($line(3, 1)), array('LBL43' => 'mystery')))),
	);
}

/** The source a sample parcel is stored with. */
function _order_list_quick_source($number)
{
	return (strpos((string) $number, 'LBL') === 0) ? 'carrier' : 'panel';
}

/** The pill's words for a sample address's parcels (number => status). */
function _order_list_quick_words(array $parcels)
{
	$words = array();

	foreach (array_diff_key($parcels, array('' => 1)) as $number => $status) {
		$words[] = pg_shipment_pill_word(array('number' => $number, 'status' => $status, 'source' => _order_list_quick_source($number)));
	}

	return $words;
}

/** The units an order's refunds and refunded returns name, by line id. */
function _order_list_quick_refunded(array $order)
{
	$units = array();

	foreach (pg_credit_points_screen_noted($order['refund_notes']) as $id => $quantity) {
		$units[$id] = array('refunded' => $quantity, 'returned' => $order['returned'][$id] ?? 0);
	}

	return $units;
}

/** The id a sample line is stored under. */
function _order_list_quick_line_id($ship_to_id, $index)
{
	return (int) ($ship_to_id . ($index + 1));
}

/**
 * The codes of the quick filters each sample order falls under, by the
 * pure rules of one order.
 */
function _order_list_quick_by_rule(array $orders, $today, $status_ready)
{
	$kept = array();

	foreach ($orders as $id => $order) {
		$addresses = array();

		foreach ($order['addresses'] as $ship_to_id => $address) {
			$parcels = array();

			foreach ($address['parcels'] as $number => $status) {
				$parcels[] = array('ship_to_id' => $ship_to_id, 'number' => (string) $number, 'status' => $status_ready ? $status : '', 'source' => $status_ready ? _order_list_quick_source($number) : '');
			}

			$lines = array();

			foreach ($address['lines'] as $index => $line) {
				$lines[] = $line + array('id' => _order_list_quick_line_id($ship_to_id, $index), 'order_id' => $id, 'ship_to_id' => $ship_to_id, 'ship_date' => $address['ship_date'], 'delivery_date' => $address['delivery_date']);
			}

			$built = pg_order_list_addresses($lines, $parcels);
			$addresses += $built[$id] ?? array();
		}

		$addresses = pg_order_addresses_units($addresses, _order_list_quick_refunded($order));
		$waits = false;
		$owed = false;

		// An address with a unit of its own left to send. These lines keep no
		// record of the stock they took: beside a parcel nobody knows whether
		// the rest is in the shop.
		foreach ($addresses as $address) {
			$gone = (array_diff($address['parcels'], array('label')) !== array());
			$left = pg_order_view_address_units($address, $gone)[1];
			$owed = $owed || $left;
			$waits = $waits || ($left && !$gone);
		}

		$pills = pg_order_view_states($order, $addresses, $today);
		$awaiting = pg_order_awaiting_payment($order) && ($pills['payment'] !== null);
		$codes = array();

		if ($awaiting) {
			$codes[] = 'awaiting_payment';
		}
		if (in_array($order['status'], array('complete', 'exported'), true) && !$awaiting && $waits) {
			$codes[] = 'to_ship';
		}
		if (!$owed && ($pills['shipping'] !== null) && in_array($pills['shipping'][0], array(lang('Shipped'), lang('Returned to sender')), true)) {
			$codes[] = 'shipped';
		}
		if (($pills['shipping'] !== null) && ($pills['shipping'][0] === lang('Delivered'))) {
			$codes[] = 'delivered';
		}

		$kept[$id] = $codes;
	}

	return $kept;
}

/**
 * The sample orders in an in-memory SQLite copy of the tables. Null without
 * pdo_sqlite.
 */
function _order_list_quick_db(array $orders)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	// SQLite has CONCAT() of its own only since 3.44. PHP 8.5 deprecates
	// PDO::sqliteCreateFunction() for the driver class PHP 8.4 brought.
	$concat = function () {
		return implode('', func_get_args());
	};
	$driver_class = 'Pdo\\Sqlite';

	if (class_exists($driver_class)) {
		$db = new $driver_class('sqlite::memory:');
		$db->createFunction('CONCAT', $concat);
		$db->createFunction('UNIX_TIMESTAMP', 'strtotime');
	} else {
		$db = new PDO('sqlite::memory:');
		$db->sqliteCreateFunction('CONCAT', $concat);
		$db->sqliteCreateFunction('UNIX_TIMESTAMP', 'strtotime');
	}

	$db->exec('CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, refunded_at INT)');
	$db->exec('CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)');
	$db->exec('CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT)');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, ship_date TEXT, delivery_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0, shipped_at INT DEFAULT 0)');

	foreach ($orders as $id => $order) {
		$db->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?)')->execute(array($id, $order['status'], $order['payment_method'], $order['transaction_id'], $order['paid_at'], $order['total'], 1000 + $id));

		foreach ($order['addresses'] as $ship_to_id => $address) {
			$db->prepare('INSERT INTO ship_tos VALUES (?, ?, ?)')->execute(array($ship_to_id, $address['ship_date'], $address['delivery_date']));

			foreach ($address['lines'] as $index => $line) {
				$db->prepare('INSERT INTO order_items (id, order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (?, ?, ?, ?, ?, ?)')
					->execute(array(_order_list_quick_line_id($ship_to_id, $index), $id, $ship_to_id, $line['quantity'], $line['shipped_quantity'], $line['show_shipped_quantity']));
			}

			foreach ($address['parcels'] as $number => $status) {
				$db->prepare('INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, source) VALUES (?, ?, ?, ?, ?)')->execute(array($id, $ship_to_id, (string) $number, $status, _order_list_quick_source($number)));
			}
		}

		foreach ($order['refund_notes'] as $note) {
			$db->prepare("INSERT INTO order_refunds (order_id, refund_type, notes) VALUES (?, 'refund', ?)")->execute(array($id, $note));
		}

		foreach ($order['returned'] as $line_id => $quantity) {
			$db->prepare('INSERT INTO order_returns (id, order_id, refunded_at) VALUES (?, ?, 1)')->execute(array($id, $id));
			$db->prepare('INSERT INTO order_return_items VALUES (?, ?, ?)')->execute(array($id, $line_id, $quantity));
		}

		// A line with no address belongs to no address.
		$db->prepare('INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (?, 0, 1, 0, 0)')->execute(array($id));
	}

	pg_test_shipped_units_columns($db);

	return $db;
}

/**
 * The same, by each filter's SQL on SQLite. Null without pdo_sqlite.
 */
function _order_list_quick_by_sql(array $orders, $today, $status_ready)
{
	$db = _order_list_quick_db($orders);

	if ($db === null) {
		return null;
	}

	$kept = array_fill_keys(array_keys($orders), array());

	foreach (array_keys(pg_order_list_quick_filters()) as $code) {
		if ($code === '') {
			continue;
		}

		$st = $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_quick_sql($code, $today, true, $status_ready, null, null, null, true) . ' ORDER BY orders.id');
		pg_assert_true($st !== false, 'the ' . $code . ' filter runs');

		foreach ($st ? $st->fetchAll(PDO::FETCH_COLUMN) : array() as $id) {
			$kept[(int) $id][] = $code;
		}
	}

	$counts = $db->query(pg_order_list_quick_counts_sql('SELECT id FROM orders', $today, true, $status_ready, true));
	pg_assert_true($counts !== false, 'the counts query runs');
	$row = $counts ? $counts->fetch(PDO::FETCH_ASSOC) : array();
	pg_assert_same(count($orders), (int) ($row['n_all'] ?? -1), 'All counts every order');

	foreach (array('awaiting_payment', 'to_ship', 'shipped', 'delivered') as $code) {
		$n = 0;
		foreach ($kept as $codes) {
			$n += in_array($code, $codes, true) ? 1 : 0;
		}
		pg_assert_same($n, (int) ($row['n_' . $code] ?? -1), 'the count of ' . $code . ' is its filter\'s');
	}

	// The main menu's Orders count is the To ship filter's, over every order,
	// with the order date of the oldest of them.
	$to_ship = array_keys(array_filter($kept, function ($codes) {
		return in_array('to_ship', $codes, true);
	}));
	$menu = $db->query(pg_order_to_ship_menu_sql($today, true, $status_ready, true));
	pg_assert_true($menu !== false, 'the menu count query runs');
	$menu_row = $menu ? $menu->fetch(PDO::FETCH_ASSOC) : array();
	pg_assert_same(count($to_ship), (int) ($menu_row['n'] ?? -1), 'the menu counts the orders to ship');
	pg_assert_same($to_ship ? 1000 + min($to_ship) : 0, (int) ($menu_row['oldest'] ?? -1), 'the oldest order to ship');

	return $kept;
}

function test_order_list_quick_sql_keeps_what_the_pills_say()
{
	$orders = _order_list_quick_samples();
	$today = '2026-11-22';

	foreach (array(true, false) as $status_ready) {
		$by_sql = _order_list_quick_by_sql($orders, $today, $status_ready);

		if ($by_sql === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		pg_assert_same(_order_list_quick_by_rule($orders, $today, $status_ready), $by_sql, 'every sample order, parcel status ' . ($status_ready ? 'known' : 'not yet a column'));
	}

	$by_rule = _order_list_quick_by_rule($orders, $today, true);
	pg_assert_same(array('awaiting_payment'), $by_rule[1], 'an unpaid bank transfer awaits payment');
	pg_assert_same(array('to_ship'), $by_rule[2], 'paid, nothing shipped: to ship');
	pg_assert_same(array('to_ship'), $by_rule[3], 'a ship date that has come ships nothing');
	pg_assert_same(array('to_ship'), $by_rule[4], 'nor does a delivery date deliver');
	pg_assert_same(array('to_ship'), $by_rule[26], 'an order placed today with today\'s estimates: to ship');
	pg_assert_same(array('awaiting_payment'), $by_rule[27], 'the same by bank transfer awaits payment only');
	pg_assert_same(array('to_ship'), $by_rule[9], 'a line with nothing typed has still to leave');
	pg_assert_same(array(), $by_rule[28], 'the parcel arrived, a unit is left to ship: neither shipped nor delivered');
	pg_assert_same(array('shipped'), $by_rule[29], 'every line shipped in full, no parcel');
	pg_assert_same(array('delivered'), $by_rule[30], 'every parcel arrived, nothing left');
	pg_assert_same(array('delivered'), $by_rule[32], 'the unit left was refunded: delivered');
	pg_assert_same(array(), $by_rule[33], 'every unit refunded before it was sent: nothing to ship');
	pg_assert_same(array('shipped'), $by_rule[34], 'one line sent, the other refunded: shipped');
	pg_assert_same(array(), $by_rule[36], 'the refunded unit had been sent: one is left');
	pg_assert_same(array(), $by_rule[37], 'a stored quantity counts without its mark');
	pg_assert_same(array('to_ship'), $by_rule[35], 'an invoice line or another line of the note is not this one');
	pg_assert_same(array(), $by_rule[5], 'one address delivered, a typed 0 beside the other\'s parcel: not shipped');
	pg_assert_same(array('to_ship'), $by_rule[6], 'one address of two sent: the other waits');
	pg_assert_same(array('delivered'), $by_rule[8], 'every parcel delivered');
	pg_assert_same(array('to_ship'), $by_rule[10], 'some quantity shipped, no address shipped: still to ship');
	pg_assert_same(array(), $by_rule[11], 'no address, nothing to ship');
	pg_assert_same(array('to_ship'), $by_rule[12], 'a ship date to come is not shipped');
	pg_assert_same(array('awaiting_payment'), $by_rule[15], 'a payment left pending awaits payment');
	pg_assert_same(array('awaiting_payment'), $by_rule[20], 'a Stripe payment still processing awaits payment');
	pg_assert_same(array('to_ship'), $by_rule[21], 'an older card order with paid_at 0 is not unpaid');
	pg_assert_same(array('to_ship'), $by_rule[22], 'nor one without a transaction id');
	pg_assert_same(array('awaiting_payment', 'shipped'), $by_rule[23], 'a parcel that came back is not delivered, whatever the estimate said');
	pg_assert_same(array('shipped'), $by_rule[24], 'one address returned, one delivered: not delivered');
	pg_assert_same(array('shipped'), $by_rule[25], 'a parcel sent again after one came back');
	pg_assert_same(array('shipped'), $by_rule[39], 'nothing typed: the line went with the parcel');
}

// The words the search box finds in the Shipping column are the pills' own.
function test_order_list_shipping_search_says_what_the_pill_says()
{
	_order_list_shipping_search(_order_list_quick_samples());
	_order_list_shipping_search(_order_list_quick_states()[0]);
}

function _order_list_shipping_search(array $orders)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	$db = _order_list_quick_db($orders);

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$search = pg_order_page_list_pill_search(array('today' => '2026-11-22', 'paid_known' => true, 'status_ready' => true, 'refunds_known' => true))[1];
	$st = $db->query('SELECT orders.id, ' . $search['expr'] . ' AS word FROM orders ORDER BY orders.id');
	pg_assert_true($st !== false, 'the word query runs');

	foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : array() as $row) {
		$order = $orders[(int) $row['id']];
		$addresses = array();

		foreach ($order['addresses'] as $ship_to_id => $address) {
			$address['parcels'] = _order_list_quick_words($address['parcels']);

			foreach ($address['lines'] as $index => $line) {
				$address['lines'][$index]['id'] = _order_list_quick_line_id($ship_to_id, $index);
			}

			$addresses[$ship_to_id] = $address;
		}

		$addresses = pg_order_addresses_units($addresses, _order_list_quick_refunded($order));

		$pill = pg_order_view_states($order, $addresses, '2026-11-22')['shipping'];
		pg_assert_same(($pill === null) ? '' : $pill[0], ($row['word'] === '') ? '' : $search['labels'][$row['word']], 'order ' . $row['id']);
	}
}

// The Shipping Report's units agree with the address's state: an address
// with units left is neither Delivered nor, without a parcel, Shipped.
function test_order_line_shipped_units_agree_with_the_address()
{
	$orders = _order_list_quick_samples();
	$db = _order_list_quick_db($orders);

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$st = $db->query('SELECT order_items.ship_to_id, SUM(order_items.quantity) AS units, SUM(' . pg_order_line_shipped_units_sql(true) . ') AS shipped
		FROM order_items WHERE order_items.ship_to_id > 0 GROUP BY order_items.ship_to_id');
	pg_assert_true($st !== false, 'the units query runs');
	$units = array();

	foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : array() as $row) {
		$units[(int) $row['ship_to_id']] = array((int) $row['units'], (int) $row['shipped']);
	}

	foreach ($orders as $order) {
		foreach ($order['addresses'] as $ship_to_id => $address) {
			$address['parcels'] = _order_list_quick_words($address['parcels']);
			list($all, $shipped) = $units[$ship_to_id];
			$gone = array_diff($address['parcels'], array('label')) !== array();
			$sent = 0;

			foreach ($address['lines'] as $line) {
				$sent += pg_units_to_send(array(), array($line + array('id' => 1, 'tracked' => $gone)), 0, 0)[1]['sent'];
			}

			pg_assert_same($sent, $shipped, 'address ' . $ship_to_id . ': the SQL counts what the function counts');
			$state = $order['refund_notes'] ? '' : pg_order_view_address_shipping($address);

			if (($state === 'delivered') || (($state === 'shipped') && !$gone)) {
				pg_assert_same($all, $shipped, 'address ' . $ship_to_id . ' is ' . $state . ': every unit left');
			} elseif ($state === 'none') {
				pg_assert_same(0, $shipped, 'address ' . $ship_to_id . ': no unit left');
			} elseif ($state === 'partial') {
				pg_assert_true((($shipped > 0) || $gone) && ($shipped < $all), 'address ' . $ship_to_id . ': some units left');
			}
		}
	}

	pg_assert_same(array(2, 1), $units[281], 'a typed quantity is kept beside a parcel');
	pg_assert_same(array(1, 1), $units[81], 'nothing typed: the line went with the parcel');
	pg_assert_same(array(3, 0), $units[381], 'a label nothing moved on ships no unit');
	pg_assert_same(array(3, 3), $units[391], 'the carrier scanned it: the line went');
	pg_assert_same(array(1, 0), $units[261], 'the estimates of today ship no unit');

	// Its sums are held equal to it by tests/shipping_report_sum_test.php.
	$report = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php');
	pg_assert_contains('pg_order_line_shipped_units_sql(', $report, 'the report counts by it');
}

// A line with only a tracking number: every count refunded before the parcel
// and after it, returned with money and without, and every time a parcel can
// have. The Shipping Report's SQL counts what the function counts.
function test_order_line_shipped_units_leave_what_was_refunded_before_the_parcel()
{
	$db = _order_list_quick_db(array());

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$parcel = 1800000000;
	$times = array('typed' => array($parcel, $parcel), 'corrected later' => array($parcel + 5000, $parcel), 'not known' => array(0, 0));
	$expected = array();
	$id = 0;

	foreach ($times as $name => $time) {
		for ($mix = 0; $mix < 81; $mix++) {
			list($before, $after, $paid, $recorded) = array($mix % 3, (int) ($mix / 3) % 3, (int) ($mix / 9) % 3, (int) ($mix / 27));
			$id++;
			$db->exec("INSERT INTO order_items VALUES ($id, $id, $id, 3, 0, 0)");
			$db->exec("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, source, created_at, shipped_at) VALUES ($id, $id, 'N', 'created', 'panel', $time[0], $time[1])");
			$notes = array();

			foreach (array(array($before, -60), array($after, 60)) as $refund) {
				if ($refund[0] > 0) {
					$note = 'lines:' . $id . '=' . $refund[0];
					$db->exec("INSERT INTO order_refunds (order_id, refund_type, notes, created_at) VALUES ($id, 'refund', '$note', '" . date('Y-m-d H:i:s', $parcel + $refund[1]) . "')");
					$notes[] = array('at' => $parcel + $refund[1], 'lines' => pg_credit_points_screen_noted(array($note)));
				}
			}

			foreach (array(array($id * 2, $paid, 5), array($id * 2 + 1, $recorded, 0)) as $return) {
				$db->exec("INSERT INTO order_returns (id, order_id, refunded_at, refund_amount) VALUES ($return[0], $id, 1, $return[2])");
				$db->exec("INSERT INTO order_return_items VALUES ($return[0], $id, $return[1])");
			}

			$line = array('id' => $id, 'quantity' => 3, 'tracked' => true, 'refunded' => $before + $after, 'returned' => $paid + $recorded, 'recorded' => $recorded,
				'refunded_before' => pg_units_refunded_before($notes, $id, min($time)));
			$expected[$id] = pg_units_to_send(array(), array($line), 0, 0)[$id]['sent'];

			if (($paid + $recorded === 0) && ($after === 0)) {
				pg_assert_same(($name === 'not known') ? 3 : 3 - $before, $expected[$id], $name . ', ' . $before . ' refunded before');
			}
		}
	}

	$read = array();

	foreach ($db->query('SELECT id, ' . pg_order_line_shipped_units_sql(true, true) . ' AS sent FROM order_items ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$read[(int) $row['id']] = (int) $row['sent'];
	}

	pg_assert_same($expected, $read);
	pg_assert_same(array(3), array_values(array_unique(array_map('intval', $db->query('SELECT ' . pg_order_line_shipped_units_sql(true, false) . ' FROM order_items')->fetchAll(PDO::FETCH_COLUMN)))), 'without the refunds the whole line');
	pg_assert_same(array(0), array_values(array_unique(array_map('intval', $db->query('SELECT ' . pg_order_line_units_to_send_sql(true, true) . ' FROM order_items AS l')->fetchAll(PDO::FETCH_COLUMN)))), 'and nothing is left to send either way');
}

function test_order_list_quick_sql_without_paid_at()
{
	pg_assert_same('(1 = 0)', pg_order_list_quick_sql('awaiting_payment', '2026-11-22', false, true), 'nothing is known to be unpaid before paid_at');
	pg_assert_same('', pg_order_list_quick_sql('', '2026-11-22', true, true), 'All adds nothing');
	pg_assert_same('', pg_order_list_quick_sql('bogus', '2026-11-22', true, true), 'an unknown code adds nothing');
	pg_assert_false(strpos(pg_order_list_quick_sql('delivered', "2026-11-22' OR 1=1 --", true, true), 'OR 1=1') !== false, 'a date that is not one is not written');
	pg_assert_false(strpos(pg_order_list_quick_sql('delivered', '2026-11-22', true, false), 'p.status') !== false, 'no parcel status before its column');
}

function test_order_list_quick_value_and_html()
{
	pg_assert_same('to_ship', pg_order_list_quick_value(' to_ship '));
	pg_assert_same('', pg_order_list_quick_value('nope'), 'an unknown code is All');
	pg_assert_same('', pg_order_list_quick_value(array('to_ship')), 'an array is All');

	$html = pg_order_list_quick_html('shipped', array('n_all' => 40, 'n_awaiting_payment' => 3, 'n_to_ship' => 12, 'n_shipped' => 1234, 'n_delivered' => 9));
	pg_assert_contains('class="pg-seg pg-seg-wrap pg-orders-quick" role="group"', $html, 'the look\'s segmented control');
	pg_assert_contains('<a class="pg-seg-item is-active" aria-current="true" href="view_orders.php?quick=shipped">' . h(lang('Shipped')), $html, 'the chosen filter is marked');
	pg_assert_contains('href="view_orders.php?quick="', $html, 'All clears the filter');
	pg_assert_contains('<span class="pg-seg-count pg-tabular">' . pg_format_number(1234, 0) . '</span>', $html, 'each filter\'s count');
	pg_assert_same(5, substr_count($html, 'pg-seg-item'), 'All and the four filters');
	pg_assert_contains('href="view_orders.php?quick=proof">' . h(lang('Waiting for proof approval')) . ' <span class="pg-seg-count pg-tabular">2<', pg_order_list_quick_html('', array('n_proof' => 2)), 'the proofs\' filter while an order waits');
	pg_assert_contains('is-active" aria-current="true" href="view_orders.php?quick=proof"', pg_order_list_quick_html('proof', array('n_proof' => 0)), 'and while it is on');
	pg_assert_false(strpos(pg_order_list_quick_html('', array('n_proof' => 0)), 'quick=proof') !== false, 'a shop that sends no proofs is not offered it');
	pg_assert_false(strpos(pg_order_list_quick_html('', array()), 'pg-seg-count') !== false, 'no counts, none drawn');
}

function test_order_list_previous_period_has_the_same_length()
{
	$start = mktime(0, 0, 0, 10, 23, 2026);
	$stop = mktime(23, 59, 59, 11, 22, 2026);
	list($before_start, $before_stop) = pg_order_list_previous_period($start, $stop);

	pg_assert_same('2026-09-22 00:00:00', date('Y-m-d H:i:s', $before_start), 'thirty-one days back');
	pg_assert_same('2026-10-22 23:59:59', date('Y-m-d H:i:s', $before_stop), 'it ends the second before the period');

	list($day_start, $day_stop) = pg_order_list_previous_period(mktime(0, 0, 0, 3, 1, 2026), mktime(23, 59, 59, 3, 1, 2026));
	pg_assert_same('2026-02-28 00:00:00 2026-02-28 23:59:59', date('Y-m-d H:i:s', $day_start) . ' ' . date('Y-m-d H:i:s', $day_stop), 'a day: the day before');
}

function test_order_list_change()
{
	pg_assert_same(null, pg_order_list_change(10, 0), 'nothing before, nothing to compare');
	pg_assert_same(25, pg_order_list_change(125, 100));
	pg_assert_same(-33, pg_order_list_change(2, 3), 'rounded to a whole per cent');
	pg_assert_same(0, pg_order_list_change(7, 7));

	pg_assert_same('', pg_order_list_change_html(5, 0), 'no note without a period before');
	$up = pg_order_list_change_html(125, 100);
	pg_assert_contains('class="pg-figure-note pg-tabular is-good"', $up, 'a rise is good');
	pg_assert_contains('>+25%<', $up);
	pg_assert_contains(h(lang('Against the period before, of the same length')), $up, 'what it is compared with, also for a screen reader');
	$down = pg_order_list_change_html(50, 100);
	pg_assert_contains('is-bad', $down, 'a fall is bad');
	pg_assert_contains("\u{2212}50%", $down, 'a true minus sign');
	pg_assert_false(strpos(pg_order_list_change_html(3, 3), 'is-') !== false, 'no change, no ink');
}

function test_order_list_screen_wires_the_quick_filters()
{
	$screen = file_get_contents(dirname(__DIR__) . '/pinegrap/view_orders.php');
	pg_assert_contains('pg_order_list_quick_value($_SESSION[\'software\'][\'ecommerce\'][\'view_orders\'][\'quick\'] ?? \'\')', $screen, 'the choice kept in the session, as the status select\'s');
	pg_assert_contains('pg_order_list_quick_html($quick_filter, $list_figures[\'quick\'], $list_tab)', $screen, 'counted with the figures, over the list without the quick filter');
	$filters = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_page_list.php');
	pg_assert_contains('$filter[\'type\'] .= \' AND \' . $quick;', $filters, 'every query of the list narrowed by it');
	pg_assert_contains('pg_order_list_change_html($filter_totals_minor,', $screen, 'the total\'s change');
	pg_assert_contains('pg_order_list_change_html((int) $number_of_results,', $screen, 'the count\'s change');
}

// The menu's "To ship" entry opens All Orders afresh on the filter; its
// period reaches back to the oldest order to ship only past the default month.
function test_order_to_ship_menu_url()
{
	$now = mktime(12, 0, 0, 11, 28, 2026);
	pg_assert_same('view_orders.php?reset=true&quick=to_ship', pg_order_to_ship_menu_url(0, $now), 'nothing to ship');
	pg_assert_same('view_orders.php?reset=true&quick=to_ship', pg_order_to_ship_menu_url(mktime(9, 0, 0, 11, 20, 2026), $now), 'inside the default month');
	pg_assert_same('view_orders.php?reset=true&quick=to_ship&start_month=03&start_day=05&start_year=2025', pg_order_to_ship_menu_url(mktime(9, 0, 0, 3, 5, 2025), $now), 'older than the default month');
	$start = $now - 2678400;
	pg_assert_same('view_orders.php?reset=true&quick=to_ship', pg_order_to_ship_menu_url($start, $now), 'on the default first day');
}

// The Orders row reads its count from the To ship rule and offers the entry.
function test_order_to_ship_menu_is_wired()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains("\$orders_to_ship = pg_order_to_ship_menu_count();", $source, 'the Orders row reads the count');
	pg_assert_contains('pg_menu_to_ship_entry($orders_to_ship, $output_parent_target)', $source, 'the entry');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/menu_to_ship.php');
	pg_assert_contains("pg_order_to_ship_menu_url(\$to_ship['oldest'], time())", $source, 'the entry opens the filtered list');
	pg_assert_contains("'{var:1} order(s) to ship'", $source, 'the hover sentence');
}

// The quick filters read as one row in the Turkish panel: every label in
// sentence case, no word after the first starting with a capital (#12610).
function test_order_list_quick_labels_share_sentence_case_in_turkish()
{
	$english = array('All', 'Awaiting payment', 'To ship', 'Shipped', 'Delivered');
	foreach ($english as $key) {
		$file = PG_FUNCTIONS_DIR . '/includes/local/tr/' . strtolower($key[0]) . '.json';
		$map = json_decode((string) file_get_contents($file), true);
		$value = (string) ($map[$key] ?? '');
		pg_assert_true($value !== '', $key . ' has a Turkish text');
		pg_assert_same(0, preg_match('/\s\p{Lu}/u', $value), $key . ' is in sentence case: ' . $value);
	}
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');
	foreach ($english as $key) {
		pg_assert_contains("lang('" . $key . "')", $source, 'the quick filter ' . $key . ' is drawn from this key');
	}
}

/**
 * The Orders list's "Delivered date" filter and the dashboard's Delivered
 * box read one condition (pg_order_list_delivered_sql()): over the same
 * period the box counts the orders the filtered list shows. Run on SQLite.
 */
function test_order_list_delivered_date_filter_matches_the_delivered_box()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

	$start = strtotime('2026-11-20 00:00:00');
	$now = strtotime('2026-12-19 15:00:00');
	$stop = strtotime('2026-12-19 23:59:59');
	$in = strtotime('2026-12-01 10:00:00');

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, order_date INT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, delivered_at INT)');

	// order id => parcels as number => delivered_at; the order date is
	// always before the period, as an order delivered in it often is.
	$orders = array(
		1 => array('A1' => $in),
		2 => array('A2' => $in, 'B2' => $in + 86400),
		3 => array('A3' => $start - 1),
		4 => array('A4' => 0),
		5 => array('' => $in),
		6 => array('A6' => $start - 86400, 'B6' => $in),
		7 => array('A7' => $start),
		8 => array(),
	);

	foreach ($orders as $id => $parcels) {
		$db->prepare('INSERT INTO orders VALUES (?, ?, ?)')->execute(array($id, ($id === 7) ? 'cancelled' : 'complete', $start - 30 * 86400));

		foreach ($parcels as $number => $delivered_at) {
			$db->prepare('INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, delivered_at) VALUES (?, ?, ?, ?)')->execute(array($id, $id * 10, (string) $number, $delivered_at));
		}
	}

	// A parcel of an order that is gone is in no list.
	$db->prepare('INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, delivered_at) VALUES (?, ?, ?, ?)')->execute(array(99, 990, 'Z99', $in));

	$list = $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_delivered_sql($start, $stop) . ' ORDER BY orders.id');
	pg_assert_true($list !== false, 'the filter runs');
	$listed = $list ? array_map('intval', $list->fetchAll(PDO::FETCH_COLUMN)) : array();
	pg_assert_same(array(1, 2, 6, 7), $listed, 'orders with a numbered parcel delivered in the period, each once');

	$edges = pg_dashboard_v2_pipeline_window(2, 0, $now)['edges'];
	pg_assert_same($start, $edges[0], 'the box\'s period starts where the list\'s does');
	$box = $db->query(pg_dashboard_v2_pipeline_delivered_sql($edges, $stop));
	pg_assert_true($box !== false, 'the box query runs');
	$row = $box ? $box->fetch(PDO::FETCH_ASSOC) : array();
	$spans = array();
	for ($i = 0; $i < count($edges) - 1; $i++) {
		$spans[] = (int) ($row['s' . $i] ?? 0);
	}
	pg_assert_same(count($listed), array_sum($spans), 'the box counts what the list shows');
	pg_assert_same(1, $spans[0], 'an order counts in the span of its first delivery in the period');

	pg_assert_false(strpos(pg_order_list_delivered_sql("1' OR 1=1 --", 2), 'OR 1=1') !== false, 'a time that is not one is not written');
}

function test_order_list_date_type_value()
{
	pg_assert_same('order_date', pg_order_list_date_type('', true, true));
	pg_assert_same('ship_date', pg_order_list_date_type('ship_date', true, true));
	pg_assert_same('delivered_date', pg_order_list_date_type('delivered_date', true, true));
	pg_assert_same('order_date', pg_order_list_date_type('delivered_date', true, false), 'no delivered date before its column');
	pg_assert_same('order_date', pg_order_list_date_type('ship_date', false, true), 'no ship or delivered date with the advanced filters closed');
	pg_assert_same('order_date', pg_order_list_date_type('bogus', true, true));
}

// The advanced filter "Shipping Status": the goods alone, whatever the
// payment and the status, by the same addresses as the pills.
function test_order_list_shipping_status_reads_the_same_rule()
{
	$orders = _order_list_quick_samples();
	$db = _order_list_quick_db($orders);

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$ids = function ($code) use ($db) {
		return array_map('intval', $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_quick_sql($code, '2026-11-22', true, true, null, null, null, true) . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN));
	};
	$sent = $ids('sent');
	$unshipped = $ids('unshipped');
	$by_rule = array_filter(_order_list_quick_by_rule($orders, '2026-11-22', true), function ($codes) {
		return (bool) array_intersect(array('shipped', 'delivered'), $codes);
	});

	pg_assert_same(array_keys($by_rule), $sent, 'Shipped: every address left, as the pill says');
	pg_assert_same(array(), array_diff($ids('to_ship'), $unshipped), 'every order to ship is unshipped');
	pg_assert_true(in_array(1, $unshipped, true) && in_array(17, $unshipped, true), 'an unpaid order and a cart too');
	pg_assert_same(array(), array_intersect($sent, $unshipped), 'never both');
	pg_assert_false(in_array(39, $unshipped, true), 'a label that moved left the shop');
	pg_assert_true(in_array(38, $unshipped, true), 'a bought label did not');
}

/**
 * Paid orders over every state of an address, alone and beside every other:
 * order id => order, and the two state names of each.
 */
function _order_list_quick_states()
{
	$states = array(
		'nothing' => array('lines' => array(array(2, 0, 0))),
		'typed zero' => array('lines' => array(array(2, 0, 1))),
		'some typed' => array('lines' => array(array(2, 1, 1))),
		'label' => array('lines' => array(array(2, 0, 0)), 'parcels' => array('LBL' => 'created')),
		'number' => array('lines' => array(array(2, 0, 0)), 'parcels' => array('T' => 'created')),
		'number, some typed' => array('lines' => array(array(2, 1, 1)), 'parcels' => array('T' => 'in_transit')),
		'all typed' => array('lines' => array(array(2, 2, 1))),
		'delivered' => array('lines' => array(array(2, 0, 0)), 'parcels' => array('T' => 'delivered')),
		'came back' => array('lines' => array(array(2, 2, 1)), 'parcels' => array('T' => 'returned')),
		'one refunded' => array('lines' => array(array(2, 0, 0)), 'refund' => 1),
		'refunded whole' => array('lines' => array(array(2, 0, 0)), 'refund' => 2),
		'one sent, one refunded' => array('lines' => array(array(2, 1, 1)), 'refund' => 1),
	);
	$orders = array();
	$names = array();
	$id = 1;

	foreach (array_keys($states) as $first) {
		foreach (array_merge(array(''), array_keys($states)) as $second) {
			$addresses = array();
			$notes = array();

			foreach (array_filter(array($first, $second), 'strlen') as $place => $name) {
				$ship_to_id = $id * 10 + $place + 1;
				$lines = array();
				$parcels = array();

				foreach ($states[$name]['lines'] as $line) {
					$lines[] = array('quantity' => $line[0], 'shipped_quantity' => $line[1], 'show_shipped_quantity' => $line[2]);
				}
				foreach ($states[$name]['parcels'] ?? array() as $number => $status) {
					$parcels[$number . $ship_to_id] = $status;
				}
				if (isset($states[$name]['refund'])) {
					$notes[] = 'lines:' . _order_list_quick_line_id($ship_to_id, 0) . '=' . $states[$name]['refund'];
				}

				$addresses[$ship_to_id] = array('ship_date' => '2026-11-10', 'delivery_date' => '2026-11-12', 'lines' => $lines, 'parcels' => $parcels);
			}

			$orders[$id] = array('refund_notes' => $notes, 'returned' => array(), 'status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => '', 'paid_at' => 1, 'total' => 1000, 'addresses' => $addresses);
			$names[$id] = array($first, $second);
			$id++;
		}
	}

	return array($orders, $names);
}

// A paid order with an address is to ship, or has gone, or was refunded
// whole, or waits for the rest of its goods: with two addresses too no other
// one is on no list.
function test_order_list_quick_never_loses_an_order()
{
	list($orders, $names) = _order_list_quick_states();
	$rule = _order_list_quick_by_rule($orders, '2026-11-22', true);
	$sql = _order_list_quick_by_sql($orders, '2026-11-22', true);
	$waits = array('nothing', 'typed zero', 'some typed', 'label', 'one refunded');

	foreach ($orders as $id => $order) {
		$pair = array_filter($names[$id], 'strlen');
		$label = implode(' + ', $pair);

		if (array_intersect($pair, $waits)) {
			$expected = array('to_ship');
		} elseif (!array_diff($pair, array('refunded whole')) || in_array('number, some typed', $pair, true)) {
			// Partially shipped, and nothing says that the rest is in the shop.
			$expected = array();
		} elseif (!array_diff($pair, array('refunded whole', 'delivered'))) {
			$expected = array('delivered');
		} else {
			$expected = array('shipped');
		}

		pg_assert_same($expected, $rule[$id], 'the pill: ' . $label);

		if ($sql !== null) {
			pg_assert_same($expected, $sql[$id], 'the list: ' . $label);
		}
	}
}

// The dashboard's packages: the units still to send of each line in SQL are
// the reader's.
function test_order_line_units_to_send_agree_with_the_reader()
{
	foreach (array(_order_list_quick_samples(), _order_list_quick_states()[0]) as $orders) {
		$db = _order_list_quick_db($orders);

		if ($db === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		$units = array();

		foreach ($db->query('SELECT l.id, ' . pg_order_line_units_to_send_sql(true, true) . ' AS units FROM order_items AS l WHERE l.ship_to_id > 0')->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$units[(int) $row['id']] = (int) $row['units'];
		}

		foreach ($orders as $order) {
			$refunded = _order_list_quick_refunded($order);

			foreach ($order['addresses'] as $ship_to_id => $address) {
				$tracked = (bool) array_diff(_order_list_quick_words($address['parcels']), array('label'));

				foreach ($address['lines'] as $index => $line) {
					$id = _order_list_quick_line_id($ship_to_id, $index);
					$read = pg_units_to_send(array('order_date' => 1), array(array('id' => $id, 'tracked' => $tracked) + $line + ($refunded[$id] ?? array())), 1, 90);
					pg_assert_same($read[$id]['to_send'], $units[$id], 'line ' . $id);
				}
			}
		}
	}
}

// Every count of units sent, refunded by lines and returned: the list and the
// dashboard read what the reader does.
function test_order_list_units_agree_however_many_came_back()
{
	$db = _order_list_quick_db(array());

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$units = array();

	for ($id = 1; $id <= 64; $id++) {
		list($quantity, $sent, $refunded, $returned) = array(3, ($id - 1) % 4, (int) (($id - 1) / 4) % 4, (int) (($id - 1) / 16) % 4);

		$db->exec("INSERT INTO orders VALUES (" . $id . ", 'complete', 'Credit/Debit Card', 't', 1, 100, 1)");
		$db->exec("INSERT INTO order_items VALUES (" . $id . ", " . $id . ", " . $id . ", " . $quantity . ", " . $sent . ", 1)");
		$db->exec("INSERT INTO order_refunds (order_id, refund_type, notes) VALUES (" . $id . ", 'refund', 'lines:" . $id . "=" . $refunded . "')");
		$db->exec("INSERT INTO order_returns (id, order_id, refunded_at) VALUES (" . $id . ", " . $id . ", 1)");
		$db->exec("INSERT INTO order_return_items VALUES (" . $id . ", " . $id . ", " . $returned . ")");
		$line = array('id' => $id, 'quantity' => $quantity, 'shipped_quantity' => $sent, 'show_shipped_quantity' => 1, 'refunded' => $refunded, 'returned' => $returned);
		$units[$id] = pg_units_to_send(array('order_date' => 1), array($line), 1, 90)[$id]['to_send'];
	}

	$read = array();

	foreach ($db->query('SELECT l.id, ' . pg_order_line_units_to_send_sql(true, true) . ' AS units FROM order_items AS l ORDER BY l.id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$read[(int) $row['id']] = (int) $row['units'];
	}

	$listed = $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_quick_sql('unshipped', '2026-11-22', true, true, false, false, false, true, false) . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN);
	pg_assert_same($units, $read, 'the units');
	pg_assert_same(array_keys(array_filter($units)), array_map('intval', $listed), 'the orders with some left');
}

// The same with returns that kept how many of their units had not left the
// shop: with money, without it, and one from before the figure was kept.
function test_order_list_units_agree_with_the_unsent_units_of_the_returns()
{
	$db = _order_list_quick_db(array());

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db->exec('ALTER TABLE order_return_items ADD COLUMN unsent_quantity INT DEFAULT NULL');
	$parcel = 1800000000;
	$lines = array();
	$notes = array();

	// A sent quantity is a typed one; null is a line with only a parcel.
	foreach (array(0, 1, 2, 3, null) as $sent) {
		for ($mix = 0; $mix < 4 * 6 * 3 * 2; $mix++) {
			$id = count($lines) + 1;
			$by_lines = $mix % 4;
			list($paid, $paid_unsent) = array(array(0, 0), array(1, 0), array(1, 1), array(2, 1), array(3, 3), array(3, 2))[intdiv($mix, 4) % 6];
			list($recorded, $recorded_unsent) = array(array(0, 0), array(1, 0), array(1, 1))[intdiv($mix, 24) % 3];
			$old = intdiv($mix, 72);
			$typed = ($sent === null) ? 0 : 1;
			$note = 'lines:' . $id . '=' . $by_lines;
			$db->exec("INSERT INTO orders VALUES ($id, 'complete', 'Credit/Debit Card', 't', 1, 100, 1)");
			$db->exec("INSERT INTO order_items VALUES ($id, $id, $id, 3, " . (int) $sent . ", $typed)");
			$db->exec("INSERT INTO order_refunds (order_id, refund_type, notes, created_at) VALUES ($id, 'refund', '$note', '" . date('Y-m-d H:i:s', $parcel - 60) . "')");

			if (!$typed) {
				$db->exec("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, source, created_at, shipped_at) VALUES ($id, $id, 'N', 'created', 'panel', $parcel, $parcel)");
			}

			foreach (array(array($paid, 5, $paid_unsent), array($recorded, 0, $recorded_unsent), array($old, 5, 'NULL')) as $index => $return) {
				$return_id = $id * 3 + $index;
				$db->exec("INSERT INTO order_returns (id, order_id, refunded_at, refund_amount) VALUES ($return_id, $id, 1, $return[1])");
				$db->exec("INSERT INTO order_return_items (return_id, order_item_id, quantity, unsent_quantity) VALUES ($return_id, $id, $return[0], $return[2])");
			}

			$lines[$id] = array('id' => $id, 'quantity' => 3, 'shipped_quantity' => (int) $sent, 'show_shipped_quantity' => $typed, 'tracked' => !$typed,
				'refunded' => $by_lines, 'refunded_before' => $by_lines, 'returned' => $paid + $recorded + $old, 'recorded' => $recorded, 'unsent' => $paid_unsent + $recorded_unsent, 'apart' => $paid);
		}
	}

	$units = pg_units_to_send(array('order_date' => 1), $lines, 1, 90);
	$read = function ($sql) use ($db) {
		return array_map('intval', $db->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR));
	};

	pg_assert_same(array_combine(array_keys($units), array_column($units, 'to_send')), $read('SELECT l.id, ' . pg_order_line_units_to_send_sql(true, 'unsent') . ' FROM order_items AS l ORDER BY l.id'), 'to send');
	pg_assert_same(array_combine(array_keys($units), array_column($units, 'sent')), $read('SELECT id, ' . pg_order_line_shipped_units_sql(true, 'unsent') . ' FROM order_items ORDER BY id'), 'sent');
	$waiting = array_keys(array_filter(array_combine(array_keys($units), array_column($units, 'to_send'))));
	pg_assert_same($waiting, array_values($read('SELECT orders.id, orders.id FROM orders WHERE ' . pg_order_list_quick_sql('unshipped', '2026-11-22', true, true, false, false, false, 'unsent', false) . ' ORDER BY orders.id')), 'the orders with some left');
	pg_assert_true(count($waiting) > 50, 'both kinds are in it');
}

function test_order_returns_known_keeps_what_it_was_told()
{
	pg_assert_same(array(true, false, 'unsent'), array(pg_order_returns_known(true), pg_order_returns_known(false), pg_order_returns_known('unsent')));
	pg_assert_true(strpos(pg_order_line_units_to_send_sql(true, true) . pg_order_line_shipped_units_sql(true, true) . pg_order_line_units_left_sql('l', true, true), 'unsent_quantity') === false, 'the figure is not asked of a schema without it');
}

// An unpaid cash-on-delivery order is to ship only with a line to ship.
function test_order_list_cod_needs_a_line_to_ship()
{
	$orders = array(1 => _order_list_quick_samples()[1], 2 => array('addresses' => array()) + _order_list_quick_samples()[1]);
	$db = _order_list_quick_db($orders);

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db->exec('ALTER TABLE orders ADD COLUMN erp_on_account INT DEFAULT 0');
	$ids = function ($cod_on) use ($db) {
		return array_map('intval', $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_quick_sql('to_ship', '2026-11-22', true, true, false, $cod_on, true, true))->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1), $ids(true), 'goods paid at the door; a download is not');
	pg_assert_same(array(), $ids(false), 'the event off: both wait for their money');
}

/**
 * The filters over an order's goods as the list asked them before the state
 * of an order was read in one pass: slow, and the answer to keep.
 */
function _order_list_goods_former_sql($code, $status_ready, $refunds_known)
{
	$parcel = "FROM shipping_tracking_numbers AS p WHERE p.order_id = orders.id AND p.ship_to_id = a.ship_to_id AND TRIM(p.number) <> ''";
	$line = "FROM order_items AS l WHERE l.order_id = orders.id AND l.ship_to_id = a.ship_to_id";
	$address = "FROM order_items AS a WHERE a.order_id = orders.id AND a.ship_to_id > 0";
	$left = "l.quantity > l.shipped_quantity" . ($refunds_known
		? " AND l.quantity + " . pg_order_line_returned_sql() . " > l.shipped_quantity + " . pg_order_line_refunded_sql() . " AND l.quantity > " . pg_order_line_returned_sql() . " AND l.quantity > " . pg_order_line_refunded_sql()
		: '');
	$all_are = function ($status) use ($parcel, $status_ready) {
		return $status_ready ? "(EXISTS (SELECT 1 " . $parcel . ") AND NOT EXISTS (SELECT 1 " . $parcel . " AND p.status <> '" . $status . "'))" : '(1 = 0)';
	};
	$delivered = "(" . $all_are('delivered') . " AND NOT EXISTS (SELECT 1 " . $line . " AND (l.show_shipped_quantity <> 0 OR l.shipped_quantity > 0) AND " . $left . "))";
	$gone = "EXISTS (SELECT 1 " . $parcel . " AND " . pg_shipment_left_shop_sql('p', (bool) $status_ready) . ")";
	$shipped = "(" . $gone . " OR (EXISTS (SELECT 1 " . $line . " AND l.shipped_quantity > 0) AND NOT EXISTS (SELECT 1 " . $line . " AND " . $left . ")))";
	// A quantity typed below the line's own waits whatever parcel went.
	$waits = "EXISTS (SELECT 1 " . $line . " AND (l.show_shipped_quantity <> 0 OR l.shipped_quantity > 0 OR NOT " . $gone . ") AND " . $left . ")";
	$unshipped = "EXISTS (SELECT 1 " . $address . " AND " . $waits . ")";
	$sent = "(EXISTS (SELECT 1 " . $address . " AND " . $shipped . ") AND NOT " . $unshipped . ")";
	$every = function ($state) use ($address, $waits, $shipped) {
		return "EXISTS (SELECT 1 " . $address . " AND " . $state . ")"
			. " AND NOT EXISTS (SELECT 1 " . $address . " AND NOT " . $state . " AND (" . $shipped . " OR " . $waits . "))";
	};
	$filters = array(
		'unshipped' => $unshipped,
		'to_ship' => "EXISTS (SELECT 1 " . $address . " AND " . $waits . " AND NOT " . $gone . ")",
		'sent' => $sent,
		'shipped' => $sent . " AND EXISTS (SELECT 1 " . $address . " AND " . $shipped . " AND NOT " . $delivered . ")",
		'delivered' => $every($delivered),
		'returned' => $every($all_are('returned')),
	);

	return $filters[$code];
}

/** Orders of every kind at random, the same ones on each run. */
function _order_list_goods_seeded($count)
{
	$seed = 20261122;
	$pick = function (array $from) use (&$seed) {
		$seed = ($seed * 1103515245 + 12345) % 2147483648;

		return $from[intdiv($seed, 65536) % count($from)];
	};
	$orders = array();

	for ($id = 1; $id <= $count; $id++) {
		$order = array('refund_notes' => array(), 'returned' => array(), 'status' => $pick(array('complete', 'complete', 'exported', 'cancelled', 'incomplete')),
			'payment_method' => $pick(array('Credit/Debit Card', 'Offline Payment')), 'transaction_id' => '', 'paid_at' => $pick(array(0, 1, 1)), 'total' => $pick(array(0, 1000, 1000)), 'addresses' => array());

		for ($place = 1, $places = $pick(array(0, 1, 1, 1, 2, 2, 3)); $place <= $places; $place++) {
			$ship_to_id = $id * 10 + $place;
			$address = array('ship_date' => '0000-00-00', 'delivery_date' => '0000-00-00', 'lines' => array(), 'parcels' => array());

			for ($index = 0, $lines = $pick(array(1, 1, 2, 3)); $index < $lines; $index++) {
				$quantity = $pick(array(0, 1, 1, 2, 3));
				$address['lines'][] = array('quantity' => $quantity, 'shipped_quantity' => $pick(array(0, 0, 0, 1, $quantity, $quantity)), 'show_shipped_quantity' => $pick(array(0, 0, 1)));

				if ($pick(array(0, 0, 0, 1))) {
					$order['refund_notes'][] = $pick(array('lines:', 'points:5 lines:', 'lines@9:3=1 points-lines:')) . _order_list_quick_line_id($ship_to_id, $index) . '=' . $pick(array(1, 1, 2));

					if (!$order['returned'] && $pick(array(0, 1))) {
						$order['returned'][_order_list_quick_line_id($ship_to_id, $index)] = 1;
					}
				}
			}

			for ($parcel = 0, $parcels = $pick(array(0, 0, 1, 1, 2)); $parcel < $parcels; $parcel++) {
				$address['parcels'][$pick(array('T', 'T', 'T', 'LBL', ' ')) . ($pick(array(0, 1, 1, 1)) ? $parcel : '')] = $pick(array('created', 'in_transit', 'delivered', 'delivered', 'delivered', 'returned', 'returned', 'mystery', ''));
			}

			$order['addresses'][$ship_to_id] = $address;
		}

		$orders[$id] = $order;
	}

	return $orders;
}

// The state read in one pass keeps the same orders as the nested questions
// it took the place of.
function test_order_list_goods_filters_keep_the_former_answer()
{
	foreach (array(_order_list_quick_samples(), _order_list_quick_states()[0], _order_list_goods_seeded(600)) as $set => $orders) {
		$db = _order_list_quick_db($orders);

		if ($db === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		$db->exec('CREATE INDEX lines ON order_items (order_id)');
		$db->exec('CREATE INDEX parcels ON shipping_tracking_numbers (order_id, ship_to_id)');
		$db->exec('CREATE INDEX refunds ON order_refunds (order_id)');

		foreach (array(true, false) as $status_ready) {
			foreach (array(true, false) as $refunds_known) {
				foreach (array('unshipped', 'sent', 'shipped', 'delivered', 'returned') as $code) {
					$ids = function ($where) use ($db) {
						return array_map('intval', $db->query('SELECT orders.id FROM orders WHERE ' . $where . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN));
					};
					$kept = $ids(_order_list_goods_former_sql($code, $status_ready, $refunds_known));
					$case = $code . ', set ' . $set . ($status_ready ? '' : ', no parcel status') . ($refunds_known ? '' : ', no refunds');

					pg_assert_same($kept, $ids(pg_order_list_quick_sql($code, '2026-11-22', true, $status_ready, false, false, false, $refunds_known)), $case);

					if (($set === 2) && ($status_ready || !in_array($code, array('delivered', 'returned'), true))) {
						pg_assert_true((count($kept) > 5) && (count($kept) < 560), $case . ': the seeded orders hold both answers');
					}
				}
			}
		}
	}
}

// Each order's lines are walked once for Shipped and Delivered together, and
// a parcel is never asked for by the outer order: over 100,000 orders the
// four counts took eight seconds.
function test_order_list_counts_read_each_order_once()
{
	$sql = pg_order_list_quick_counts_sql('SELECT id FROM orders', '2026-11-22', true, true, true);

	pg_assert_same(1, substr_count($sql, 'SELECT MAX(CASE WHEN NOT '), 'one reading for both');
	pg_assert_contains('GROUP BY orders.id', $sql, 'the reading is kept, not run for each sum');
	pg_assert_same(false, strpos($sql, 'p.order_id = orders.id'), 'no parcel by the outer order');
	pg_assert_same(false, strpos(pg_order_to_ship_menu_sql('2026-11-22', true, true, true), 'p.order_id = orders.id'), 'nor in the menu\'s count');
}

// The list's filter, the line's own question and the menu's count and oldest
// date are one rule: the same orders as the former question, joined by AND.
function test_order_list_to_ship_by_line_is_the_same_rule()
{
	foreach (array(_order_list_quick_samples(), _order_list_quick_states()[0], _order_list_goods_seeded(600)) as $set => $orders) {
		$db = _order_list_quick_db($orders);

		if ($db === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		// A line whose order is gone is no order to ship.
		$db->exec('INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (999999, 9999990, 1, 0, 0)');
		$ids = function ($sql) use ($db) {
			return array_map('intval', $db->query($sql)->fetchAll(PDO::FETCH_COLUMN));
		};

		foreach (array(true, false) as $status_ready) {
			foreach (array(true, false) as $refunds_known) {
				$quick = function ($code) use ($status_ready, $refunds_known) {
					return pg_order_list_quick_sql($code, '2026-11-22', true, $status_ready, false, false, false, $refunds_known, false);
				};
				$case = 'set ' . $set . ($status_ready ? '' : ', no parcel status') . ($refunds_known ? '' : ', no refunds');
				$kept = $ids("SELECT orders.id FROM orders WHERE orders.status IN ('complete', 'exported') AND NOT " . $quick('awaiting_payment')
					. ' AND ' . _order_list_goods_former_sql('to_ship', $status_ready, $refunds_known) . ' ORDER BY orders.id');

				pg_assert_same($kept, $ids('SELECT orders.id FROM orders WHERE ' . $quick('to_ship') . ' ORDER BY orders.id'), $case . ': the list');
				pg_assert_same($kept, $ids('SELECT DISTINCT orders.id FROM order_items AS a LEFT JOIN orders ON orders.id = a.order_id WHERE ' . $quick('to_ship_line') . ' ORDER BY orders.id'), $case . ': by its lines');

				$menu = $db->query(pg_order_to_ship_menu_sql('2026-11-22', true, $status_ready, $refunds_known))->fetch(PDO::FETCH_ASSOC);
				pg_assert_same(count($kept), (int) $menu['n'], $case . ': the menu\'s number');
				pg_assert_same($kept ? 1000 + min($kept) : 0, (int) $menu['oldest'], $case . ': the oldest');
				pg_assert_same(0, (int) $menu['older'], $case . ': none older without a window');

				// The orders before a window are those the list keeps with the date
				// beside its filter; the first moment of the window is inside it.
				foreach ($kept ? array(min($kept), $kept[(int) (count($kept) / 2)], max($kept) + 1) : array(1) as $first) {
					$since = 1000 + $first;
					$older = $ids('SELECT orders.id FROM orders WHERE orders.order_date < ' . $since . ' AND ' . $quick('to_ship'));
					$menu = $db->query(pg_order_to_ship_menu_sql('2026-11-22', true, $status_ready, $refunds_known, $since))->fetch(PDO::FETCH_ASSOC);
					pg_assert_same(array(count($kept), count($older)), array((int) $menu['n'], (int) $menu['older']), $case . ': older than ' . $since);
				}

				if ($set === 2) {
					pg_assert_true((count($kept) > 5) && (count($kept) < 560), $case . ': the seeded orders hold both answers');
				}
			}
		}
	}
}

// Over a million orders the count took 16 seconds on MySQL: it asked the
// refunds and the pre-orders of every line before its parcels.
function test_order_to_ship_asks_the_dear_questions_last()
{
	$menu = pg_order_to_ship_menu_sql('2026-11-22', true, true, true);

	pg_assert_contains('FROM order_items AS a', $menu, 'it starts at the lines');
	pg_assert_contains('LEFT JOIN orders ON', $menu, 'which the server may not turn round');

	$inside = 'a.quantity > a.shipped_quantity AND CASE WHEN a.show_shipped_quantity = 0 AND a.shipped_quantity = 0 AND (a.order_id, a.ship_to_id) IN (';
	$at = function ($sql, $part) {
		$found = strpos($sql, $part);
		pg_assert_true($found !== false, $part . ' is asked');

		return (int) $found;
	};

	foreach (array('to_ship', 'to_ship_line') as $code) {
		$sql = pg_order_list_quick_sql($code, '2026-11-22', true, true, false, false, false, true, true);

		pg_assert_contains($inside, $sql, $code . ': the parcels inside a CASE, whose order the server keeps');
		pg_assert_true($at($sql, $inside) < $at($sql, 'FROM order_refunds'), $code . ': the refunds after the parcels');
		pg_assert_true($at($sql, 'FROM order_refunds') < $at($sql, 'LEFT JOIN products'), $code . ': the pre-orders last');
	}

	$line = pg_order_list_quick_sql('to_ship_line', '2026-11-22', true, true, false, false, false, true, true);
	pg_assert_true($at($line, "CASE WHEN (orders.status IN ('complete', 'exported'))") < $at($line, 'FROM order_refunds'), 'a line of an open cart is not asked for its refunds');
}
