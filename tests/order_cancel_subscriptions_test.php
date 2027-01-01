<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what cancelling an order does to the subscription it started
 * (includes/fn/order_cancel_subscriptions.php): the move is the
 * Subscriptions screen's, a renewal at the same moment, a payment service
 * that does not answer, the cancel window's switch, the notices, and what
 * each caller of process_order_cancellation() asks for.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
}

function order_cancel_subscriptions_test_row($id, array $over = array())
{
	return array_merge(array(
		'id' => (string) $id, 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => (string) (9000 + $id),
		'driver' => 'iyzico', 'status' => 'active', 'period' => 'monthly', 'amount' => '120000', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 2, 10, 2099), 'retry_count' => '0', 'card_last4' => '4242', 'card_ref' => '',
		'created_at' => (string) mktime(10, 0, 0, 1, 10, 2027), 'cancelled_at' => '0', 'ended_at' => '0', 'product_name' => 'Monthly coffee ' . $id,
	), $over);
}

// Stand-ins for the database and the payment service. $on_lock runs when a
// row's lock is asked for (a renewal that ended meanwhile) and answers
// whether the lock was had.
function order_cancel_subscriptions_test_io(array &$rows, array &$calls, $service = true, $on_lock = null)
{
	return array(
		'of_order' => function ($order_id) use (&$rows) {
			return array_values(array_filter($rows, function ($row) use ($order_id) {
				return ((int) $row['order_id'] === (int) $order_id) && in_array($row['status'], array('active', 'past_due', 'paused'), true);
			}));
		},
		'read' => function ($id) use (&$rows) {
			return $rows[(int) $id] ?? null;
		},
		'set_status' => function ($id, $to, $detail, $from = '') use (&$rows, &$calls) {
			if (((string) $from !== '') && ($rows[(int) $id]['status'] !== (string) $from)) {
				return false;
			}
			$fields = pg_subscription_transition_fields($rows[(int) $id], $to, 1000);
			if ($fields === null) {
				return false;
			}
			$rows[(int) $id] = array_merge($rows[(int) $id], $fields);
			$calls[] = 'status ' . $id . ' ' . $to . ' ' . $detail;
			return true;
		},
		'call' => function ($driver, $operation, $driver_row) use (&$calls, $service) {
			$calls[] = $driver . ' ' . $operation;
			if ($service === 'throws') {
				throw new RuntimeException('no answer');
			}
			return array('success' => $service);
		},
		'card_shared' => function ($row) {
			return false;
		},
		'log' => function ($message) use (&$calls) {
			$calls[] = 'log';
		},
		'lock' => function ($id, $wait = 0) use (&$rows, &$calls, $on_lock) {
			$calls[] = 'lock ' . $id . ' ' . $wait;
			return ($on_lock === null) ? true : $on_lock($rows, $id);
		},
		'unlock' => function ($id) use (&$calls) {
			$calls[] = 'unlock ' . $id;
		},
	);
}

function test_order_cancel_subscriptions_makes_the_screens_move()
{
	$rows = array(7 => order_cancel_subscriptions_test_row(7));
	$calls = array();
	$done = pg_order_subscriptions_cancel(501, 'operator: ayse (#3)', order_cancel_subscriptions_test_io($rows, $calls));

	pg_assert_same(array(7), array_map('intval', array_column($done['cancelled'], 'id')));
	pg_assert_same(array(), $done['left']);
	pg_assert_same('cancelled', $rows[7]['status']);
	pg_assert_same(array('lock 7 10', 'status 7 cancelled operator: ayse (#3)', 'iyzico subscription_cancel', 'unlock 7'), $calls, 'the move of the Subscriptions screen');
}

// Every running subscription of the order goes; a cancelled one, and one
// another order started (a renewal order starts none), stay as they are.
function test_order_cancel_subscriptions_takes_the_orders_own()
{
	$rows = array(
		7 => order_cancel_subscriptions_test_row(7),
		8 => order_cancel_subscriptions_test_row(8, array('status' => 'paused')),
		9 => order_cancel_subscriptions_test_row(9, array('status' => 'past_due', 'retry_count' => '1')),
		10 => order_cancel_subscriptions_test_row(10, array('status' => 'ended')),
		11 => order_cancel_subscriptions_test_row(11, array('order_id' => '777')),
	);
	$calls = array();
	$done = pg_order_subscriptions_cancel(501, 'customer', order_cancel_subscriptions_test_io($rows, $calls));

	pg_assert_same(array(7, 8, 9), array_map('intval', array_column($done['cancelled'], 'id')));
	pg_assert_same(array('cancelled', 'cancelled', 'cancelled', 'ended', 'active'), array_column($rows, 'status'));

	$calls = array();
	$none = pg_order_subscriptions_cancel(888, 'customer', order_cancel_subscriptions_test_io($rows, $calls));
	pg_assert_same(array('cancelled' => array(), 'left' => array(), 'kept' => array()), $none, 'a renewal order');
	pg_assert_same(array(), $calls, 'nothing asked');
}

// The payment service does not forget the card, or throws: the subscription
// is cancelled all the same.
function test_order_cancel_subscriptions_service_does_not_answer()
{
	foreach (array(false, 'throws') as $service) {
		$rows = array(7 => order_cancel_subscriptions_test_row(7));
		$calls = array();
		$done = pg_order_subscriptions_cancel(501, 'customer', order_cancel_subscriptions_test_io($rows, $calls, $service));

		pg_assert_same(1, count($done['cancelled']), 'cancelled');
		pg_assert_same(0, count($done['left']), 'not left running');
		pg_assert_true(in_array('unlock 7', $calls, true), 'the lock is let go');
		pg_assert_true(in_array('log', $calls, true), 'and it is logged');
	}
}

// A renewal charging at that moment.
function test_order_cancel_subscriptions_beside_a_renewal()
{
	// Its lock is not let go in time: the row stays and is named.
	$rows = array(7 => order_cancel_subscriptions_test_row(7));
	$calls = array();
	$done = pg_order_subscriptions_cancel(501, 'customer', order_cancel_subscriptions_test_io($rows, $calls, true, function () {
		return false;
	}));
	pg_assert_same(1, count($done['left']), 'left running');
	pg_assert_same('active', $rows[7]['status']);
	pg_assert_same(array('lock 7 10'), $calls, 'waited for once');

	// It failed and moved the row to past_due while the cancel waited: read
	// again and cancelled.
	$rows = array(7 => order_cancel_subscriptions_test_row(7));
	$calls = array();
	$done = pg_order_subscriptions_cancel(501, 'customer', order_cancel_subscriptions_test_io($rows, $calls, true, function (&$rows, $id) {
		if ($rows[$id]['status'] === 'active') {
			$rows[$id]['status'] = 'past_due';
		}
		return true;
	}));
	pg_assert_same(1, count($done['cancelled']), 'cancelled at the second look');
	pg_assert_same('cancelled', $rows[7]['status']);

	// It ended the row (its last payment): nothing runs, nothing to say.
	$rows = array(7 => order_cancel_subscriptions_test_row(7));
	$calls = array();
	$done = pg_order_subscriptions_cancel(501, 'customer', order_cancel_subscriptions_test_io($rows, $calls, true, function (&$rows, $id) {
		$rows[$id]['status'] = 'ended';
		return true;
	}));
	pg_assert_same(array('cancelled' => array(), 'left' => array(), 'kept' => array()), $done);
}

// The order's lock is always the outer one: nothing that holds a
// subscription's lock cancels or restores an order.
function test_order_cancel_subscriptions_locks_never_cross()
{
	foreach (array('subscriptions.php', 'subscriptions_account.php', 'subscriptions_operator.php', 'subscription_renewal.php') as $module) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $module);
		foreach (array('process_order_cancellation(', 'pg_order_restore_cancelled(', 'pg_order_cancel_lock(') as $call) {
			pg_assert_false(strpos($source, $call) !== false, $module . ' does not call ' . $call);
		}
	}
}

// After the guarded status write, before the payment refund lock and the
// mail; false keeps, anything else cancels.
function test_order_cancel_subscriptions_step_of_the_cancel()
{
	$cancel = pg_test_function_source('process_order_cancellation_locked');
	$step = strpos($cancel, 'pg_order_subscriptions_cancel_step(');

	pg_assert_true($step !== false, 'the cancel takes the step');
	pg_assert_true($step > strpos($cancel, 'mysqli_affected_rows(db::$con) < 1'), 'once, after the guarded write');
	pg_assert_true($step < strpos($cancel, 'pg_payment_refund_lock_name('), 'not inside the refund lock');
	pg_assert_contains("'subscriptions'  => \$subscriptions", $cancel, 'the answer names them');
	pg_assert_contains('$cancel_subscriptions = null, $money_elsewhere = null,', $cancel, 'seventh parameter, default null');
	pg_assert_contains('$put_stock_back, $cancel_subscriptions, $money_elsewhere,', pg_test_function_source('process_order_cancellation'), 'handed on');
	pg_assert_contains('$cancel_subscriptions !== false', pg_test_function_source('pg_order_subscriptions_cancel_step'), 'only false keeps them');
}

function test_order_cancel_subscriptions_switch()
{
	$date = function ($timestamp) {
		return date('Y-m-d', $timestamp);
	};
	pg_assert_same(null, pg_order_subscriptions_switch(array(), $date), 'no subscription: no switch');

	$one = pg_order_subscriptions_switch(array(order_cancel_subscriptions_test_row(7)), $date);
	pg_assert_same('Also cancel the subscription', $one['title']['string']);
	pg_assert_same(array('{var:1}, next charge on {var:2}.'), array_column($one['lines'], 'string'));
	pg_assert_same(array('Monthly coffee 7', '2099-02-10'), $one['lines'][0]['vars']);
	pg_assert_same('Switched off, it goes on as it is.', $one['off']['string']);

	$two = pg_order_subscriptions_switch(array(
		order_cancel_subscriptions_test_row(7, array('status' => 'paused')),
		order_cancel_subscriptions_test_row(8, array('next_charge_at' => '0', 'product_name' => '')),
	), $date);
	pg_assert_same('Also cancel the subscriptions', $two['title']['string']);
	pg_assert_same(array('{var:1}, paused.', '{var:1}, a payment is being settled.'), array_column($two['lines'], 'string'));
	pg_assert_same(array('#8'), $two['lines'][1]['vars'], 'a deleted product goes by the number');
}

// What staff read after a cancel; the words are HTML, the names escaped.
function test_order_cancel_subscriptions_notices()
{
	pg_assert_same(array(), pg_order_subscriptions_cancel_notices(array()), 'an answer without the key');

	$notices = pg_order_subscriptions_cancel_notices(array(
		'cancelled' => array(order_cancel_subscriptions_test_row(7, array('product_name' => 'Tea <b>'))),
		'left' => array(order_cancel_subscriptions_test_row(8)),
		'kept' => array(order_cancel_subscriptions_test_row(9)),
	));
	pg_assert_same(array(false, true, false), array_column($notices, 'warning'));
	pg_assert_contains('Tea &lt;b&gt;', $notices[0]['html']);
	pg_assert_contains('view_subscriptions.php?id=8', $notices[1]['html'], 'the way to cancel it');
	pg_assert_contains('view_subscriptions.php?id=9', $notices[2]['html']);
}

function test_order_cancel_subscriptions_callers()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$view = pg_test_read_source($root . 'view_order.php');
	pg_assert_contains('name="cancel_subscriptions"', $view, 'the window draws the switch');
	pg_assert_contains("pg_order_cancel_stock_asked(\$liveform->get_field_value('cancel_subscriptions_shown'), \$liveform->get_field_value('cancel_subscriptions'))", $view, 'and reads it');
	pg_assert_same(2, substr_count($view, "pg_order_subscriptions_cancel_notices(\$response['subscriptions'] ?? array())"), 'the cancel and the full refund tell it');

	// A partial refund cancels nothing, so nothing before the notices loaded
	// the module: the refund branch loads it itself.
	$refund = substr($view, (int) strpos($view, 'pg_order_refund_follow($refund_done'));
	$notices = strpos($refund, 'pg_order_subscriptions_cancel_notices(');
	$module = strpos($refund, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');");
	pg_assert_true(($module !== false) && ($notices !== false) && ($module < $notices), 'loaded before the refund branch reads it');

	pg_assert_contains("pg_order_subscriptions_cancel_notices(\$result['subscriptions'] ?? array())", pg_test_read_source($root . 'cancel_order.php'));
	pg_assert_contains("pg_order_subscriptions_cancel_notices(\$res['subscriptions'] ?? array())", pg_test_read_source($root . 'edit_orders.php'));

	$api = pg_test_read_source($root . 'includes/api/resources/orders.php');
	pg_assert_contains('$put_stock_back, $cancel_subscriptions, ', $api);
	pg_assert_true(strpos($api, 'api_orders_cancel_subscriptions($id, $cancel_subscriptions)') < strpos($api, 'process_order_cancellation($id'), 'the dry run names them');
	pg_assert_contains("array('name' => 'cancel_subscriptions', 'in' => 'body', 'type' => 'bool'", pg_test_read_source($root . 'includes/api/schema.php'));
}

// A restore opens no subscription, and its question says so.
function test_order_cancel_subscriptions_restore_says_so()
{
	pg_assert_false(strpos(pg_test_function_source('pg_order_restore_cancelled_locked'), 'pg_subscription') !== false, 'the restore moves none');
	pg_assert_contains('is not started again', pg_order_subscriptions_not_restarted_text(1));
	pg_assert_contains('are not started again', pg_order_subscriptions_not_restarted_text(2));
	pg_assert_same('', pg_order_subscriptions_not_restarted_text(0), 'no subscription: nothing said');
	pg_assert_contains('pg_order_subscriptions_not_restarted_text(pg_order_subscriptions_stopped_count($order_id))', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php'));
}

function test_order_cancel_subscriptions_return_screen()
{
	$return = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php');
	pg_assert_contains('pg_order_subscriptions_running(', $return);
	pg_assert_false(strpos($return, 'pg_order_subscriptions_cancel(') !== false, 'a return cancels none');
}
