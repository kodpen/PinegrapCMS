<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an order says of a bank transfer that never came
 * (includes/fn/transfer_payment_known.php): no payment received after a
 * cancel, nothing on an order placed before the store's first recorded
 * payment, and the same answer from the SQL of the lists.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

/** The limit the samples are read with. */
const TRANSFER_PAYMENT_KNOWN_LIMIT = 1700000000;

/** Runs the assertions with a limit and puts the unset one back. */
function _transfer_payment_known_with($limit, callable $run)
{
	pg_transfer_payment_limit($limit);

	try {
		$run();
	} finally {
		pg_transfer_payment_limit(0);
	}
}

function _transfer_payment_known_order(array $changes = array())
{
	return $changes + array('status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0,
		'total' => 1000, 'refunded_amount' => 0, 'erp_on_account' => 0, 'gift_card_short' => 0, 'order_date' => TRANSFER_PAYMENT_KNOWN_LIMIT + 60);
}

/** The samples: id => order, the order's payment word, whether it is awaited. */
function _transfer_payment_known_samples()
{
	$old = array('order_date' => 1430000000);
	$paid = array('paid_at' => TRANSFER_PAYMENT_KNOWN_LIMIT + 90);

	return array(
		1 => array(_transfer_payment_known_order(), 'offline', true),
		2 => array(_transfer_payment_known_order($old), '', false),
		3 => array(_transfer_payment_known_order(array('status' => 'exported') + $old), '', false),
		4 => array(_transfer_payment_known_order(array('status' => 'cancelled')), 'not_received', false),
		5 => array(_transfer_payment_known_order(array('status' => 'cancelled') + $old), '', false),
		6 => array(_transfer_payment_known_order(array('status' => 'cancelled') + $paid), 'paid', false),
		7 => array(_transfer_payment_known_order($paid), 'paid', false),
		8 => array(_transfer_payment_known_order(array('status' => 'cancelled', 'payment_method' => 'PayPal Checkout')), 'not_received', false),
		9 => array(_transfer_payment_known_order(array('status' => 'cancelled', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1')), 'paid', false),
		10 => array(_transfer_payment_known_order(array('payment_method' => 'PayPal Checkout') + $old), 'paypal', true),
		11 => array(_transfer_payment_known_order(array('status' => 'cancelled', 'erp_on_account' => 1)), 'account', false),
		12 => array(_transfer_payment_known_order(array('order_date' => TRANSFER_PAYMENT_KNOWN_LIMIT)), 'offline', true),
		13 => array(_transfer_payment_known_order(array('status' => 'cancelled', 'total' => 0)), '', false),
		14 => array(_transfer_payment_known_order(array('refunded_amount' => 1000) + $old), 'refunded', false),
	);
}

function _transfer_payment_known_word(array $order)
{
	$payment = pg_order_view_states($order, array(), '2026-12-23')['payment'];

	return ($payment === null) ? '' : $payment[0];
}

function _transfer_payment_known_label($word)
{
	$labels = array('' => '', 'offline' => lang('Awaiting bank transfer'), 'paypal' => lang('Payment pending on PayPal'), 'not_received' => lang('No payment received'),
		'account' => lang('Put on account'), 'refunded' => lang('Refunded'), 'paid' => lang('Paid'));

	return $labels[$word];
}

function test_transfer_payment_known_pills()
{
	_transfer_payment_known_with(TRANSFER_PAYMENT_KNOWN_LIMIT, function () {
		foreach (_transfer_payment_known_samples() as $id => $sample) {
			pg_assert_same(_transfer_payment_known_label($sample[1]), _transfer_payment_known_word($sample[0]), 'the pill of ' . $id);
			pg_assert_same($sample[2], pg_order_awaiting_payment($sample[0]), 'awaited ' . $id);
		}
	});
}

function test_transfer_payment_known_without_a_limit()
{
	$old = _transfer_payment_known_order(array('order_date' => 1430000000));

	pg_assert_true(pg_order_awaiting_payment($old), 'while no limit is stored every order reads as before');
	pg_assert_same('', pg_transfer_payment_unknown_sql(), 'and no condition is added');

	_transfer_payment_known_with(TRANSFER_PAYMENT_KNOWN_LIMIT, function () use ($old) {
		unset($old['order_date']);
		pg_assert_true(pg_order_awaiting_payment($old), 'a row without its date reads as before');
	});
}

function test_transfer_payment_known_gift_card_part_still_waits()
{
	_transfer_payment_known_with(TRANSFER_PAYMENT_KNOWN_LIMIT, function () {
		pg_assert_true(pg_order_awaiting_payment(_transfer_payment_known_order(array('order_date' => 1430000000, 'gift_card_short' => 300))));
	});
}

function test_transfer_payment_known_timeline_has_no_paid_step()
{
	_transfer_payment_known_with(TRANSFER_PAYMENT_KNOWN_LIMIT, function () {
		$order = _transfer_payment_known_order(array('order_date' => 1430000000, 'transaction_id' => 'EFT-1'));

		pg_assert_same(0, pg_sw_order_paid_step_ts($order, true), 'nobody knows when it was paid');
		pg_assert_same(0, pg_sw_order_paid_step_ts(array('status' => 'cancelled') + $order, true), 'nor on a cancelled one');
	});
}

function test_transfer_payment_known_sql_keeps_what_the_pills_say()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	_transfer_payment_known_with(TRANSFER_PAYMENT_KNOWN_LIMIT, function () {
		$samples = _transfer_payment_known_samples();
		$columns = array_keys(_transfer_payment_known_order());
		// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
		$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
		$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
		$db = new $class('sqlite::memory:');
		$db->$define('GREATEST', 'max', 2);
		$db->exec('CREATE TABLE applied_gift_cards (order_id INT, amount INT)');
		$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, refunded_amount INT, erp_on_account INT, gift_card_short INT, order_date INT)');

		foreach ($samples as $id => $sample) {
			$values = array($id);
			foreach ($columns as $column) {
				$values[] = $sample[0][$column];
			}
			$db->prepare('INSERT INTO orders VALUES (?' . str_repeat(', ?', count($columns)) . ')')->execute($values);
		}

		$ids = function ($where) use ($db) {
			return array_map('intval', $db->query('SELECT id FROM orders WHERE ' . $where . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
		};

		$awaited = array_keys(array_filter($samples, function ($sample) {
			return $sample[2];
		}));

		pg_assert_same($awaited, $ids(pg_order_list_quick_sql('awaiting_payment', '2026-12-23', true, true, true)), 'the quick filter');
		pg_assert_same(array(1, 12), $ids('(1 = 1) ' . pg_order_page_list_status_sql('awaiting_transfer', true, true, true)), 'the Status filter');
		pg_assert_same(array(2, 3, 7, 14), $ids(pg_review_bought_sql()), 'the reviews\' verified mark');
		pg_assert_same(array(2, 3, 7, 14), $ids("orders.status IN ('complete', 'exported') AND " . pg_pick_payment_ready_sql(false, true, true)), 'the waves and Pack');

		$words = array();
		foreach ($db->query('SELECT id, ' . pg_order_page_list_payment_word_sql(true, 'orders.erp_on_account', pg_order_refund_state_sql(array('refunded_amount' => true, 'paid_at' => true)), '(1 = 0)',
			pg_order_list_quick_sql('awaiting_payment', '2026-12-23', true, true, false)) . ' AS word FROM orders') as $row) {
			$words[(int) $row['id']] = $row['word'];
		}
		foreach ($samples as $id => $sample) {
			pg_assert_same($sample[1], $words[$id], 'the search word of ' . $id);
		}
	});
}
