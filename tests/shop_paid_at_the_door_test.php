<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that is paid at the door: what an order still owes once a
 * part of its goods came back on a return invoice, a parcel the carrier
 * brings back, an order found by its parcel's number, and the words asked
 * when the money of a cash-on-delivery order is recorded.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function paid_at_the_door_order(array $over = array())
{
	return array_merge(array(
		'id' => 7,
		'status' => 'complete',
		'payment_method' => 'Offline Payment',
		'erp_on_account' => 0,
		'hands_over' => 1,
		'paid_at' => 0,
		'total' => 41338,
		'refunded_amount' => 0,
		'gift_card_short' => 0,
		'charged_currency' => '',
	), $over);
}

// Two of four units taken: 240.29 collected, 173.09 on a return invoice.
function test_paid_at_the_door_a_return_invoice_leaves_nothing_open()
{
	$marked = paid_at_the_door_order(array('paid_at' => 1798075533));

	pg_assert_same(null, pg_order_part_payment(array('returned' => 17309) + $marked, 24029), 'the return invoice closed the rest');
	pg_assert_same(17309, pg_order_part_payment($marked, 24029)['left'], 'without a return the rest is open');
	pg_assert_same(7309, pg_order_part_payment(array('returned' => 10000) + $marked, 24029)['left'], 'a return of less leaves its rest');
	pg_assert_same(null, pg_order_part_payment(array('returned' => 17309, 'refunded_amount' => 17309) + $marked, 24029), 'the refund of the same goods is counted once');
	pg_assert_same(null, pg_order_part_payment(array('returned' => 5000, 'refunded_amount' => 12309) + $marked, 24029), 'money went back, so the goods kept are covered');
}

function test_paid_at_the_door_a_return_lowers_what_is_still_to_be_paid()
{
	$order = paid_at_the_door_order(array('returned' => 17309));

	pg_assert_same(24029, pg_order_cod_remainder($order), 'what the courier still collects');
	pg_assert_same(14029, pg_order_cod_remainder($order + array('received' => 10000)));
	pg_assert_same(0, pg_order_cod_remainder(array('returned' => 41338) + $order), 'all of it came back');
	pg_assert_same(array('state' => 'waiting', 'received' => 10000, 'left' => 14029), pg_order_part_payment($order, 10000), 'the customer is not asked for the goods that went back');
}

function test_paid_at_the_door_returns_are_read_from_the_orders_invoice()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INT, erp_invoice_id INT)');
	$db->exec('CREATE TABLE erp_invoices (id INT, order_id INT, parent_invoice_id INT, doc_type TEXT, status TEXT, grand_total INT)');
	$db->exec('INSERT INTO orders VALUES (7, 3), (8, 0)');
	$db->exec("INSERT INTO erp_invoices VALUES
		(3, 7, 0, 'invoice', 'paid', 41338),
		(4, 7, 3, 'return', 'issued', 10000),
		(5, 7, 3, 'return', 'issued', 7309),
		(6, 7, 3, 'return', 'cancelled', 9999),
		(9, 0, 0, 'return', 'issued', 500)");

	pg_assert_same(17309, (int) $db->query(pg_order_erp_returned_sql(7))->fetchColumn(), 'cancelled returns are left out');
	pg_assert_same(0, (int) $db->query(pg_order_erp_returned_sql(8))->fetchColumn(), 'an order without an invoice has none');
	pg_assert_contains("'returned' => pg_order_erp_returned(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_part_payment.php'));
}

// The carrier brings the parcel back: neither the checkout's estimate nor the
// ship date makes it a delivery.
function test_paid_at_the_door_a_returned_parcel_is_not_delivered()
{
	$address = array('ship_date' => '2026-12-18', 'delivery_date' => '2026-12-20', 'lines' => array(), 'parcels' => array('returned'));

	pg_assert_same('returned', pg_order_view_address_shipping($address));
	pg_assert_same('shipped', pg_order_view_address_shipping(array('parcels' => array('returned', 'in_transit')) + $address), 'another parcel is on its way: not delivered');
	pg_assert_same('none', pg_order_view_address_shipping(array('parcels' => array()) + $address), 'no parcel: the dates alone say nothing');

	$delivered = array('parcels' => array('delivered')) + $address;
	$to_send = array('ship_date' => '', 'delivery_date' => '', 'lines' => array(), 'parcels' => array());
	$order = paid_at_the_door_order();

	$states = pg_order_view_states($order, array(5 => $address), '2026-12-24');
	pg_assert_same(array(lang('Returned to sender'), 'amber'), $states['shipping']);
	pg_assert_same(array(lang('Returned to sender'), 'amber'), $states['addresses'][5]);
	pg_assert_same(array(lang('Shipped'), 'blue'), pg_order_view_states($order, array(5 => $address, 6 => $delivered), '2026-12-24')['shipping'], 'one of two came back');
	pg_assert_same(array(lang('Partially shipped'), 'amber'), pg_order_view_states($order, array(5 => $address, 6 => $to_send), '2026-12-24')['shipping']);
	pg_assert_same(array(lang('Returned to sender'), 'amber'), pg_order_view_states(array('status' => 'cancelled') + $order, array(5 => $address), '2026-12-24')['shipping'], 'also on the cancelled order');
}

// The carrier's list of collected money names parcels, not orders.
function test_paid_at_the_door_an_order_is_found_by_its_parcels_number()
{
	$search = pg_order_page_list_search(array(
		'paid_known' => true, 'status_ready' => true, 'today' => '2026-12-24',
		'start' => strtotime('2026-11-24'), 'stop' => strtotime('2026-12-24'),
	));
	$parcels = array_values(array_filter($search['columns'], function ($column) {
		return is_array($column) && (strpos(($column['in'] ?? '') . $column['expr'], 'shipping_tracking_numbers') !== false);
	}));

	pg_assert_same(2, count($parcels), 'the search reads the parcels\' numbers, over a short period and over a long one');

	if (!$parcels || !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (order_id INT, number TEXT)');
	$db->exec('INSERT INTO orders VALUES (4), (5), (6)');
	$db->exec("INSERT INTO shipping_tracking_numbers VALUES (4, 'TRK0004'), (5, 'TRK0005'), (5, 'TRK0055')");

	foreach ($parcels as $column) {
		unset($column['can']);
		$find = function ($term) use ($db, $column) {
			$where = pg_list_search_where(array($term), array(isset($column['in']) ? $column : $column['expr']), array(), '');
			$st = $db->prepare('SELECT id FROM orders WHERE ' . $where['sql'] . ' ORDER BY id');
			$st->execute($where['params']);

			return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
		};

		pg_assert_same(array(4), $find('TRK0004'));
		pg_assert_same(array(5), $find('TRK0055'), 'the second parcel as well');
		pg_assert_same(array(), $find('TRK9'));
	}
}

// What Payment Received asks: no transfer is coming for a parcel paid at the
// door, and the amount is the one on the carrier's list.
function test_paid_at_the_door_the_question_names_the_money_collected()
{
	$order = paid_at_the_door_order();
	$question = pg_order_part_payment_question($order, null, true);

	pg_assert_contains(pg_order_money($order, 41338), $question);
	pg_assert_contains('delivery', $question);
	pg_assert_same('', pg_order_part_payment_question($order, null, false), 'a bank transfer keeps its own question');
	pg_assert_same('', pg_order_part_payment_question(array('erp_on_account' => 1) + $order, null, true), 'on the account');
	pg_assert_same('', pg_order_part_payment_question(array('hands_over' => 0) + $order, null, true), 'no goods');
	pg_assert_same('', pg_order_part_payment_question(array('payment_method' => 'PayPal Checkout') + $order, null, true));
	pg_assert_contains(pg_order_money($order, 24029), pg_order_part_payment_question(array('returned' => 17309) + $order, null, true), 'less what went back');

	$part = pg_order_part_payment($order, 10000);
	pg_assert_contains(pg_order_money($order, 31338), pg_order_part_payment_question($order, $part, true), 'a part came: its own question');
}

// The Status filter's row lists both kinds of offline payment.
function test_paid_at_the_door_the_status_filter_is_named_for_what_it_lists()
{
	pg_assert_same(lang('Awaiting Bank Transfer'), pg_order_page_list_awaiting_label(false));
	pg_assert_same(lang('Awaiting payment'), pg_order_page_list_awaiting_label(true));
	pg_assert_contains("'label' => pg_order_page_list_awaiting_label(), 'value' => 'awaiting_transfer'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php'));
}
