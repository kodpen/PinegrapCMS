<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose card nobody has charged yet
 * (includes/fn/card_charge.php): which orders wait, that the lists' SQL gives
 * the same answer as the pills, what is left alone, and Payment Received.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/invoice_order_form.php');

/** The limit the samples are read with. */
const CARD_TO_BE_CHARGED_SINCE = 1700000000;

/** Runs the assertions with a limit and puts the unset one back. */
function _card_to_be_charged_with($since, callable $run)
{
	pg_card_charge_since($since);

	try {
		$run();
	} finally {
		pg_card_charge_since(0);
	}
}

function _card_to_be_charged_order(array $changes = array())
{
	return $changes + array('status' => 'complete', 'type' => 'online', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => '', 'paid_at' => 0,
		'total' => 1000, 'refunded_amount' => 0, 'erp_on_account' => 0, 'gift_card_short' => 0, 'order_date' => CARD_TO_BE_CHARGED_SINCE + 60);
}

/** The samples: id => order, its payment word, whether it is awaited, whether its card is uncharged. */
function _card_to_be_charged_samples()
{
	$cancelled = array('status' => 'cancelled');
	$marked = array('paid_at' => CARD_TO_BE_CHARGED_SINCE + 900);

	return array(
		1 => array(_card_to_be_charged_order(), 'card', true, true),
		2 => array(_card_to_be_charged_order(array('status' => 'exported')), 'card', true, true),
		3 => array(_card_to_be_charged_order($marked), 'paid', false, false),
		// Placed before the limit: not known, read as before.
		4 => array(_card_to_be_charged_order(array('order_date' => CARD_TO_BE_CHARGED_SINCE - 1)), 'paid', false, false),
		5 => array(_card_to_be_charged_order(array('order_date' => CARD_TO_BE_CHARGED_SINCE)), 'card', true, true),
		// A gateway's charge, before and after paid_at was kept.
		6 => array(_card_to_be_charged_order(array('transaction_id' => 'ch_1')), 'paid', false, false),
		7 => array(_card_to_be_charged_order(array('transaction_id' => '40012', 'paid_at' => CARD_TO_BE_CHARGED_SINCE + 60)), 'paid', false, false),
		// A Stripe payment still processing.
		8 => array(_card_to_be_charged_order(array('transaction_id' => 'pi_1')), 'stripe', true, false),
		9 => array(_card_to_be_charged_order(array('total' => 0)), '', false, false),
		10 => array(_card_to_be_charged_order(array('payment_method' => 'Offline Payment')), 'offline', true, false),
		11 => array(_card_to_be_charged_order(array('payment_method' => 'Offline Payment', 'erp_on_account' => 1)), 'account_waits', true, false),
		12 => array(_card_to_be_charged_order(array('type' => 'marketplace', 'payment_method' => '')), 'paid', false, false),
		13 => array(_card_to_be_charged_order(array('type' => 'local')), 'paid', false, false),
		14 => array(_card_to_be_charged_order($cancelled), 'not_received', false, true),
		15 => array(_card_to_be_charged_order($cancelled + $marked), 'paid', false, false),
		16 => array(_card_to_be_charged_order(array('status' => 'incomplete')), '', false, true),
		17 => array(_card_to_be_charged_order(array('payment_method' => 'PayPal Express Checkout')), 'paid', false, false),
	);
}

function _card_to_be_charged_label($word)
{
	$labels = array('' => '', 'card' => lang('Card to be charged'), 'offline' => lang('Awaiting bank transfer'), 'account_waits' => lang('On account'),
		'stripe' => lang('Payment pending on Stripe'), 'not_received' => lang('No payment received'), 'paid' => lang('Paid'));

	return $labels[$word];
}

function test_card_to_be_charged_state_and_pill()
{
	_card_to_be_charged_with(CARD_TO_BE_CHARGED_SINCE, function () {
		foreach (_card_to_be_charged_samples() as $id => $sample) {
			$payment = pg_order_view_states($sample[0], array(), '2026-12-23')['payment'];

			pg_assert_same($sample[3], pg_order_card_uncharged($sample[0]), 'the state of ' . $id);
			pg_assert_same($sample[2], pg_order_awaiting_payment($sample[0]), 'awaited ' . $id);
			pg_assert_same(_card_to_be_charged_label($sample[1]), ($payment === null) ? '' : $payment[0], 'the pill of ' . $id);
		}

		pg_assert_same('amber', pg_order_view_states(_card_to_be_charged_order(), array(), '2026-12-23')['payment'][1]);
		pg_assert_contains(lang('Awaiting Payment'), pg_order_list_status_html(_card_to_be_charged_order(), true), 'the badge beside the status');
	});
}

function test_card_to_be_charged_no_order_is_judged_without_a_limit()
{
	pg_assert_false(pg_order_card_uncharged(_card_to_be_charged_order()));
	pg_assert_false(pg_order_awaiting_payment(_card_to_be_charged_order()));
	pg_assert_same('(1 = 0)', pg_order_card_uncharged_sql());

	_card_to_be_charged_with(CARD_TO_BE_CHARGED_SINCE, function () {
		foreach (array('order_date', 'transaction_id', 'paid_at') as $column) {
			$order = _card_to_be_charged_order();
			unset($order[$column]);
			pg_assert_false(pg_order_card_uncharged($order), 'a row without ' . $column . ' cannot tell');
		}
	});
}

function test_card_to_be_charged_limit()
{
	$placed = CARD_TO_BE_CHARGED_SINCE + 60;
	$limit = pg_card_charge_limit($placed);

	pg_assert_same(CARD_TO_BE_CHARGED_SINCE, $limit, 'a minute before the order that writes it');
	pg_assert_false(pg_card_charge_judged($limit - 1, $limit), 'the second before');
	pg_assert_true(pg_card_charge_judged($limit, $limit), 'the limit');
	pg_assert_true(pg_card_charge_judged($limit + 1, $limit), 'the second after');
	pg_assert_true(pg_card_charge_judged($placed, $limit), 'the order that writes it');
	pg_assert_false(pg_card_charge_judged(0, $limit), 'no date yet');
	pg_assert_false(pg_card_charge_judged(null, $limit));
	pg_assert_false(pg_card_charge_judged($placed, 0), 'no limit yet');
	pg_assert_same(0, pg_card_charge_limit(0));
}

function test_card_to_be_charged_payment_received_ends_the_wait()
{
	_card_to_be_charged_with(CARD_TO_BE_CHARGED_SINCE, function () {
		pg_assert_same('payment', pg_order_record_payment_plan(_card_to_be_charged_order()));
		pg_assert_same('', pg_order_record_payment_plan(_card_to_be_charged_order(array('paid_at' => CARD_TO_BE_CHARGED_SINCE + 900))));

		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
		$body = (string) substr($source, (int) strpos($source, 'function pg_order_record_payment('), 900);
		foreach (array('payment_method', 'transaction_id', 'paid_at', 'order_date', 'type') as $column) {
			pg_assert_contains($column, $body, 'the row it reads carries ' . $column);
		}
	});
}

function test_card_to_be_charged_payment_received_is_taken_back()
{
	_card_to_be_charged_with(CARD_TO_BE_CHARGED_SINCE, function () {
		$marked = _card_to_be_charged_order(array('paid_at' => CARD_TO_BE_CHARGED_SINCE + 900));
		$none = lang('This order has no bank transfer recorded as received.');

		pg_assert_same('', pg_order_payment_undo_refusal($marked));
		pg_assert_same($none, pg_order_payment_undo_refusal(array('transaction_id' => 'ch_1') + $marked), 'a gateway charged it');
		pg_assert_same($none, pg_order_payment_undo_refusal(array('paid_at' => $marked['order_date']) + $marked), 'a gateway charged it and named no transaction');
		pg_assert_same(0, pg_order_payment_undo_cancel_days($marked, 7, CARD_TO_BE_CHARGED_SINCE + 90 * 86400), 'the sweep never takes it');
	});
}

function test_card_to_be_charged_owes_no_refund()
{
	_card_to_be_charged_with(CARD_TO_BE_CHARGED_SINCE, function () {
		$owed = function ($changes) {
			return pg_order_cancel_refund_owed(array('gift_card_owed' => 0) + _card_to_be_charged_order($changes + array('status' => 'cancelled')))['payment'];
		};

		pg_assert_same(0, $owed(array()), 'nobody charged it');
		pg_assert_same(1000, $owed(array('paid_at' => CARD_TO_BE_CHARGED_SINCE + 900)), 'marked paid');
		pg_assert_same(1000, $owed(array('order_date' => CARD_TO_BE_CHARGED_SINCE - 1)), 'an older order, as before');
		pg_assert_same('none', pg_order_cancel_payment_plan(1000, 0, 'Credit/Debit Card', '', '', true, 0, true)['action']);
		pg_assert_same('manual', pg_order_cancel_payment_plan(1000, 0, 'Credit/Debit Card', '', '', true, 0)['action'], 'an older order');
	});
}

function test_card_to_be_charged_buyer_and_invoice_words()
{
	_card_to_be_charged_with(CARD_TO_BE_CHARGED_SINCE, function () {
		pg_assert_contains('has not been charged yet', pg_order_payment_confirming_note(_card_to_be_charged_order()));
		pg_assert_same('', pg_order_payment_confirming_note(_card_to_be_charged_order(array('paid_at' => 5))));
		pg_assert_same('', pg_order_payment_confirming_note(_card_to_be_charged_order(array('status' => 'cancelled'))));
		pg_assert_contains('being confirmed', pg_order_payment_confirming_note(_card_to_be_charged_order(array('transaction_id' => 'pi_1'))));
		pg_assert_contains('card of this order', pg_invoice_order_form_created_notice(_card_to_be_charged_order()));
		pg_assert_same(0, pg_sw_order_paid_step_ts(_card_to_be_charged_order(), true), 'no Payment Received step');
	});
}

function test_card_to_be_charged_gateway_answers()
{
	$charged = function ($status, $gateway = 'stripe', $authorize = false, $due = true, $method = 'Credit/Debit Card') {
		return pg_order_card_was_charged($method, $due, $gateway, $status, $authorize);
	};

	pg_assert_true($charged('paid'), 'a driver');
	pg_assert_true($charged('', 'Sage'), 'a legacy gateway');
	pg_assert_false($charged('', 'Sage', true), 'a legacy gateway that only authorizes');
	pg_assert_false($charged('authorized'));
	pg_assert_false($charged('pending'));
	pg_assert_false($charged('saved'));
	pg_assert_false($charged('', ''), 'no gateway: the store charges the card');
	pg_assert_false($charged('paid', 'stripe', false, false), 'nothing to charge now');
	pg_assert_false($charged('', 'Sage', false, true, 'Offline Payment'));

	$checkout = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$open = strpos($checkout, 'pg_card_charge_open(');
	pg_assert_true(($open !== false) && ($open < strpos($checkout, '$order_number = pg_order_complete(')), 'the limit is kept before the order completes and mails go out');
	pg_assert_contains('pg_order_card_was_charged(', $checkout);
}

function test_card_to_be_charged_transfer_sweep_leaves_it()
{
	pg_assert_contains("(orders.payment_method = 'Offline Payment')", pg_offline_payment_cancel_sql(CARD_TO_BE_CHARGED_SINCE + 900, true, 50));
}

function test_card_to_be_charged_sql_keeps_what_the_pills_say()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	_card_to_be_charged_with(CARD_TO_BE_CHARGED_SINCE, function () {
		$samples = _card_to_be_charged_samples();
		$columns = array_keys(_card_to_be_charged_order());
		$db = new PDO('sqlite::memory:');
		$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, refunded_amount INT, erp_on_account INT, gift_card_short INT, order_date INT, last_modified_timestamp INT)');
		$db->exec('CREATE TABLE order_items (order_id INT, ship_to_id INT)');

		foreach ($samples as $id => $sample) {
			$values = array($id);
			foreach ($columns as $column) {
				$values[] = $sample[0][$column];
			}
			$db->prepare('INSERT INTO orders VALUES (?' . str_repeat(', ?', count($columns)) . ', 0)')->execute($values);
			$db->exec('INSERT INTO order_items VALUES (' . (int) $id . ', 1)');
		}

		$ids = function ($where) use ($db) {
			return array_map('intval', $db->query('SELECT id FROM orders WHERE ' . $where . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
		};
		$keys = function ($place) use ($samples) {
			return array_keys(array_filter($samples, function ($sample) use ($place) {
				return $sample[$place];
			}));
		};

		pg_assert_same($keys(3), $ids(pg_order_card_uncharged_sql()), 'the state');
		pg_assert_same($keys(2), $ids(pg_order_list_quick_sql('awaiting_payment', '2026-12-23', true, true, true)), 'the quick filter');
		pg_assert_same(array(), array_intersect(array(1, 2, 5), $ids("orders.status IN ('complete', 'exported')" . pg_dashboard_ops_shipping_paid_sql(true, true, true))), 'the dashboard\'s To ship');
		pg_assert_same(array(), array_intersect(array(1, 2, 5), $ids(pg_review_bought_sql())), 'the reviews\' verified mark');
		pg_assert_same(array(), array_intersect(array(1, 2, 5), $ids(pg_pick_payment_ready_sql(true, true, true))), 'the waves and Pack');
		pg_assert_same(array(3, 4, 6, 7, 12, 13, 17), $ids("orders.status = 'complete' AND orders.total > 0 AND orders.payment_method <> 'Offline Payment'" . pg_dashboard_ops_shipping_paid_sql(true, true, true) . ' AND id <> 8'), 'every other order ships as before');

		foreach ($db->query('SELECT id, ' . pg_order_page_list_payment_word_sql(true, 'orders.erp_on_account', 'orders.refunded_amount', '(1 = 0)',
			pg_order_list_quick_sql('awaiting_payment', '2026-12-23', true, true, false)) . ' AS word FROM orders') as $row) {
			pg_assert_same($samples[(int) $row['id']][1], $row['word'], 'the search word of ' . $row['id']);
		}

		$db->exec(str_replace(array('orders.', 'UNIX_TIMESTAMP()'), array('', '0'), pg_order_unmark_paid_sql(3)));
		$db->exec(str_replace(array('orders.', 'UNIX_TIMESTAMP()'), array('', '0'), pg_order_unmark_paid_sql(7)));
		pg_assert_same(array(3), $ids('id IN (3, 7) AND paid_at = 0'), 'only a card charged by hand is put back');
	});
}
