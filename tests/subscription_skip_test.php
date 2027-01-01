<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for leaving out the next delivery of a subscription
 * (includes/fn/subscription_skip.php): which row is offered it, the date the
 * charge moves to, one skip until the next charge, the number of payments
 * and a told price change that stay, the row read again inside the lock, the
 * skip taken back while its day is ahead, the day the form showed, and the
 * same moves from My Account and the Subscriptions screen.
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

function subscription_skip_test_now()
{
	return (int) mktime(9, 0, 0, 2, 10, 2097);
}

function subscription_skip_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '1000', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 2, 28, 2097), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => '', 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2097), 'cancelled_at' => '0', 'ended_at' => '0',
		'skip_ship_to_id' => '31', 'recurring_start_date' => '', 'skip_last_kind' => '', 'skip_last_detail' => '', 'skip_charge_sent' => '0', 'told' => array(), 'skip_ends' => array(),
	), $over);
}

function subscription_skip_test_io(array &$store, array &$calls)
{
	return array(
		'read' => function ($id) use (&$store) {
			return ((int) $id === (int) $store['id']) ? $store : null;
		},
		'skip_move' => function ($id, $from, $to, $now) use (&$store, &$calls) {
			if (((int) $store['next_charge_at'] !== (int) $from) || ($store['status'] !== 'active')) {
				return false;
			}
			$store['next_charge_at'] = (string) $to;
			$calls[] = array('move', date('Y-m-d H:i', $to));
			return true;
		},
		'event' => function ($id, $kind, $detail) use (&$store, &$calls) {
			$store['skip_last_kind'] = $kind;
			$store['skip_last_detail'] = $detail;
			$calls[] = array('event', $kind, $detail);
			return 1;
		},
		'announce' => function ($id, $kind, $before, $after, $order_id, $beside) use (&$calls) {
			$calls[] = array('announce', $kind, $beside['skipped_date']);
			return true;
		},
		'set_status' => function () use (&$calls) {
			$calls[] = array('set_status');
			return true;
		},
		'card_shared' => function () {
			return true;
		},
		'lock' => function ($id, $wait = 0) use (&$calls) {
			$calls[] = array('lock');
			return true;
		},
		'unlock' => function ($id) use (&$calls) {
			$calls[] = array('unlock');
		},
		'mail' => function ($id, $day) use (&$calls) {
			$calls[] = array('mail', $day);
		},
	);
}

function test_subscription_skip_refusals()
{
	$now = subscription_skip_test_now();
	$why = function (array $over) use ($now) {
		return pg_subscription_skip_refusal(subscription_skip_test_row($over), $now);
	};

	pg_assert_same('', $why(array()), 'running, delivered, not yet charged again');
	pg_assert_same('', $why(array('skip_last_kind' => 'renewed')), 'after a charge');
	pg_assert_same('skipped', $why(array('skip_last_kind' => 'skipped')), 'one at a time');
	pg_assert_same('paused', $why(array('status' => 'paused')));
	pg_assert_same('closed', $why(array('status' => 'cancelled')));
	pg_assert_same('closed', $why(array('status' => 'ended')));
	pg_assert_same('due', $why(array('status' => 'past_due', 'retry_count' => '1')), 'a payment is tried again');
	pg_assert_same('due', $why(array('next_charge_at' => '0')), 'held for an outcome');
	pg_assert_same('due', $why(array('skip_charge_sent' => '1')), 'a charge was sent, its outcome is not known');
	pg_assert_same('', $why(array('skip_last_kind' => 'skip_taken_back')), 'may be skipped again');
	pg_assert_same('today', $why(array('next_charge_at' => (string) mktime(23, 0, 0, 2, 10, 2097))), 'the charge day, whatever the hour');
	pg_assert_same('today', $why(array('next_charge_at' => (string) mktime(10, 0, 0, 2, 1, 2097))), 'a due row that waits');
	pg_assert_same('', $why(array('next_charge_at' => (string) mktime(0, 0, 1, 2, 11, 2097))), 'the day before');
	pg_assert_same('not_sent', $why(array('skip_ship_to_id' => '0')), 'a digital product');

	$later = array('recurring_start_date' => '2097-02-28');
	pg_assert_same('first', $why($later), 'its first box is not paid yet');
	pg_assert_same('', $why($later + array('skip_last_kind' => 'renewed')), 'once it was charged');

	// Read without the facts: never offered.
	pg_assert_same('not_sent', pg_subscription_skip_refusal(array('status' => 'active', 'next_charge_at' => (string) mktime(10, 0, 0, 2, 28, 2097)), $now));

	foreach (array('closed', 'paused', 'due', 'today', 'not_sent', 'first', 'skipped') as $code) {
		pg_assert_true(pg_subscription_skip_refusal_text($code) !== '', $code);
	}
}

function test_subscription_skip_keeps_the_billing_day()
{
	$day = function (array $over) {
		return date('Y-m-d H:i', pg_subscription_skip_date(subscription_skip_test_row($over)));
	};

	pg_assert_same('2097-03-31 10:00', $day(array()), 'the month end comes back');
	pg_assert_same('2097-02-28 10:00', $day(array('period' => 'every_two_weeks', 'next_charge_at' => (string) mktime(10, 0, 0, 2, 14, 2097))));
	pg_assert_same('2097-04-15 00:00', substr($day(array('recurring_start_date' => '2097-02-15', 'next_charge_at' => (string) mktime(0, 0, 1, 3, 15, 2097))), 0, 16), 'the series of a later start');

	// The charge after the moved one follows the series too.
	$row = subscription_skip_test_row();
	$row['next_charge_at'] = (string) pg_subscription_skip_date($row);
	$plan = pg_subscription_renewal_plan($row, 'paid', array(), (int) $row['next_charge_at']);
	pg_assert_same('2097-04-30', date('Y-m-d', $plan['fields']['next_charge_at']));
}

function test_subscription_skip_keeps_payments_and_a_told_price()
{
	$row = subscription_skip_test_row();
	$item = array('recurring_number_of_payments' => 3);
	$moved = array('next_charge_at' => (string) pg_subscription_skip_date($row)) + $row;

	pg_assert_same(2, pg_subscription_renewal_payments_left($row, $item, 0));
	pg_assert_same(2, pg_subscription_renewal_payments_left($moved, $item, 0), 'the number stays, the end moves');

	$told = array(array('amount' => 1200, 'detail' => '2097-02-28'));
	pg_assert_same(1200, pg_subscription_price_due($moved, $told, (int) $moved['next_charge_at'], 'TRY'), 'told for the date left out, charged at the next');
	$line = array('price' => 1000, 'quantity' => 1, 'tax_total' => 0);
	pg_assert_same(null, pg_subscription_price_notice_plan($moved, $line, 1200, 1200, subscription_skip_test_now(), 'TRY', $told), 'no second notice');
}

function test_subscription_skip_from_my_account_once()
{
	$store = subscription_skip_test_row();
	$calls = array();
	$io = subscription_skip_test_io($store, $calls);

	pg_assert_true(in_array('skip', pg_subscription_customer_actions($store), true), 'offered');
	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'skip', '', $io, '2097-02-28')['result']);
	pg_assert_same(array(array('lock'), array('move', '2097-03-31 10:00'), array('event', 'skipped', '2097-02-28 customer'), array('announce', 'skipped', '2097-02-28'), array('unlock')), $calls,
		'inside the lock, no status, no service called');

	$calls = array();
	pg_assert_false(in_array('skip', pg_subscription_customer_actions($store), true), 'not offered again');
	pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'skip', '', $io, '2097-02-28')['result'], 'a second press');
	pg_assert_same(array(), $calls);
	pg_assert_same('not_found', pg_subscription_customer_action(18, 7, 'skip', '', $io, '2097-02-28')['result'], 'another customer\'s');
}

// The row moved between the caller's read and the lock.
function test_subscription_skip_lost_to_another_move()
{
	$row = subscription_skip_test_row();

	foreach (array(
		'charged'  => array('next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2097), 'skip_last_kind' => 'renewed'),
		'skipped'  => array('skip_last_kind' => 'skipped'),
		'past_due' => array('status' => 'past_due', 'retry_count' => '1'),
	) as $name => $over) {
		$store = subscription_skip_test_row($over);
		$calls = array();
		pg_assert_false(pg_subscription_store_move($row, 'skip', 'customer', subscription_skip_test_io($store, $calls)), $name);
		pg_assert_same(array(array('lock'), array('unlock')), $calls, $name . ': nothing written');
	}

	$store = subscription_skip_test_row();
	$calls = array();
	$io = subscription_skip_test_io($store, $calls);
	$io['skip_move'] = function () {
		return false;
	};
	pg_assert_false(pg_subscription_store_move($row, 'skip', 'customer', $io), 'the write found another row');
	pg_assert_same(array(array('lock'), array('unlock')), $calls, 'no event');

	$io = subscription_skip_test_io($store, $calls);
	$io['event'] = function () {
		return 0;
	};
	$calls = array();
	pg_assert_true(pg_subscription_store_move($row, 'skip', 'customer', $io));
	pg_assert_false(in_array('announce', array_column($calls, 0), true), 'an event that was not written is not announced');
}

function test_subscription_skip_by_staff_and_its_history()
{
	$store = subscription_skip_test_row();
	$calls = array();
	$io = subscription_skip_test_io($store, $calls);
	$user = array('id' => 3, 'username' => 'ayse');

	pg_assert_same('done', pg_subscription_operator_action($user, 7, 'skip', $io, '2097-02-28')['result']);
	pg_assert_same(array('event', 'skipped', '2097-02-28 operator: ayse (#3)'), $calls[2]);

	$again = pg_subscription_operator_action($user, 7, 'skip', $io, '2097-02-28');
	pg_assert_same('refused', $again['result']);
	pg_assert_same(pg_subscription_skip_refusal_text('skipped'), $again['reason']);

	$date = function ($time) {
		return date('j/n/Y', $time);
	};
	pg_assert_same('28/2/2097. ' . lang(array('string' => 'Staff: {var:1}', 'vars' => array('ayse'))),
		pg_subscription_operator_event_detail('skipped', '2097-02-28 operator: ayse (#3)', $date));
	pg_assert_same('28/2/2097. ' . lang('Customer'), pg_subscription_operator_event_detail('skipped', '2097-02-28 customer', $date));
	pg_assert_same(lang('Delivery skipped'), pg_subscription_operator_event_label('skipped'));
	pg_assert_same('', pg_subscription_mail_action('skipped', 'active', 'active'), 'no mail, as for a pause');
}

function test_subscription_skip_says_whose_it_is()
{
	$is = function ($detail, $kind = 'skipped') {
		return pg_subscription_skip_is_customers(array('skip_last_kind' => $kind, 'skip_last_detail' => $detail));
	};

	pg_assert_true($is('2097-02-28 customer'));
	pg_assert_true($is('2097-02-28 ') && $is(''), 'nobody named: counted as the customer\'s');
	pg_assert_false($is('2097-02-28 operator: ayse (#3)'));
	pg_assert_false($is('2097-02-28 api: ERP (#4)'));
	pg_assert_false($is('2097-02-28 customer', 'skip_taken_back'), 'none stands');

	// A mail sent while the shop's own skip stood named the later day.
	$heard = function ($detail, $told, $kind = 'skipped') {
		return pg_subscription_skip_customer_heard(array('skip_last_kind' => $kind, 'skip_last_detail' => $detail, 'skip_told' => $told));
	};
	pg_assert_true($heard('2097-02-28 customer', '0'));
	pg_assert_true($heard('2097-02-28 operator: ayse (#3)', '1') && $heard('2097-02-28 api: ERP (#4)', '1'));
	pg_assert_false($heard('2097-02-28 operator: ayse (#3)', '0'));
	pg_assert_false($heard('2097-02-28 operator: ayse (#3)', '1', 'skip_taken_back'), 'none stands');
	pg_assert_same('subscription_updated', pg_subscription_mail_action('charge_moved', 'active', 'active'));
	pg_assert_same('', pg_subscription_webhook_event('charge_moved', 'active', 'active'), 'the take back\'s own webhook has gone out');
}

function test_subscription_skip_is_asked_with_both_dates()
{
	$html = pg_subscription_customer_actions_html(subscription_skip_test_row(), '/s', '/account', 'tok');

	pg_assert_contains('<details class="pg-sw-subscription-skip">', $html);
	pg_assert_contains('name="action" value="skip"', $html);
	$back = pg_subscription_skip_back_shop_question(subscription_skip_test_row(), function ($time) {
		return date('Y-m-d', $time);
	});
	pg_assert_contains(date('Y-m-d', (int) subscription_skip_test_row()['next_charge_at']), $back, 'the shop reads the day the customer has seen');

	$asked = pg_subscription_skip_question(subscription_skip_test_row(), function ($time) {
		return date('j/n/Y', $time);
	});
	pg_assert_true((strpos($asked, '28/2/2097') !== false) && (strpos($asked, '31/3/2097') !== false), $asked);

	// An amount told stays with its day: the question says what the new day takes.
	$date = function ($time) { return date('Y-m-d', $time); };
	$figure = function ($amount) { return pg_money_figure($amount, 'USD') . ' USD'; };
	$row = array('amount' => '2000', 'currency' => 'USD', 'told' => array(array('amount' => 3000, 'detail' => '2097-03-31; stands'), array('amount' => 2500, 'detail' => '2097-02-28; stands'))) + subscription_skip_test_row();
	pg_assert_contains($figure(30), pg_subscription_skip_question($row, $date), 'told for the day after the skip');
	pg_assert_contains($figure(20), pg_subscription_skip_question(array('told' => array()) + $row, $date), 'nothing told');
	$row = array('next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2097), 'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-28 customer') + $row;
	pg_assert_contains($figure(25), pg_subscription_skip_back_question($row, $date), 'the day it goes back to');
	pg_assert_same(false, strpos(pg_subscription_customer_actions_html(subscription_skip_test_row(array('skip_last_kind' => 'skipped')), '/s', '/account', 'tok'), 'pg-sw-subscription-skip'));
}

function test_subscription_skip_taken_back_while_its_day_is_ahead()
{
	$now = subscription_skip_test_now();
	$skipped = subscription_skip_test_row(array('next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2097),
		'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-28 customer'));
	$can = function (array $over, $at = null) use ($skipped, $now) {
		return pg_subscription_skip_can_take_back(array_merge($skipped, $over), ($at === null) ? $now : $at);
	};

	pg_assert_same('2097-02-28 10:00', date('Y-m-d H:i', pg_subscription_skip_back_date($skipped)), 'the series\' own hour');
	pg_assert_true($can(array()));
	pg_assert_true($can(array(), mktime(23, 59, 59, 2, 27, 2097)), 'the end of the day before');
	pg_assert_false($can(array(), mktime(0, 0, 1, 2, 28, 2097)), 'the day itself');
	pg_assert_false($can(array(), mktime(9, 0, 0, 3, 10, 2097)), 'after it');
	pg_assert_false($can(array('skip_last_kind' => 'renewed', 'skip_last_detail' => '')), 'charged since');
	pg_assert_false($can(array('skip_last_kind' => 'skip_taken_back')), 'taken back already');
	pg_assert_false($can(array('status' => 'paused')));
	pg_assert_false($can(array('status' => 'past_due')));
	pg_assert_false($can(array('skip_charge_sent' => '1')));
	pg_assert_false($can(array('next_charge_at' => '0')), 'held');
	pg_assert_false(pg_subscription_skip_can_take_back(subscription_skip_test_row(), $now), 'nothing skipped');
}

function test_subscription_skip_taken_back_and_skipped_again()
{
	$store = subscription_skip_test_row();
	$calls = array();
	$io = subscription_skip_test_io($store, $calls);
	$press = function ($action, $day) use ($io) {
		return pg_subscription_customer_action(17, 7, $action, '', $io, $day)['result'];
	};

	pg_assert_false(in_array('unskip', pg_subscription_customer_actions($store), true));
	pg_assert_same('refused', $press('unskip', '2097-02-28'), 'nothing to take back');
	pg_assert_same('done', $press('skip', '2097-02-28'));
	pg_assert_true(in_array('unskip', pg_subscription_customer_actions($store), true));
	pg_assert_contains('name="day" value="2097-02-28"', pg_subscription_customer_actions_html($store, '/s', '/account', 'tok'));

	$calls = array();
	pg_assert_same('done', $press('unskip', '2097-02-28'));
	pg_assert_same(array(array('lock'), array('move', '2097-02-28 10:00'), array('event', 'skip_taken_back', '2097-02-28 customer'), array('announce', 'skip_taken_back', '2097-02-28'), array('unlock')), $calls);
	pg_assert_same('refused', $press('unskip', '2097-02-28'), 'a second press');
	pg_assert_same('done', $press('skip', '2097-02-28'), 'skipped again');
	pg_assert_same('done', pg_subscription_operator_action(array('id' => 3, 'username' => 'ayse'), 7, 'unskip', $io, '2097-02-28')['result'], 'staff take it back');
	pg_assert_same(array(array('unlock'), array('mail', '2097-03-31')), array_slice($calls, -2), 'the customer hears that the day told has moved, with the lock let go');

	$staff = array('id' => 3, 'username' => 'ayse');
	pg_assert_same('done', pg_subscription_operator_action($staff, 7, 'skip', $io, '2097-02-28')['result'], 'staff skip');
	pg_assert_same('done', pg_subscription_operator_action($staff, 7, 'unskip', $io, '2097-02-28')['result'], 'and take their own back');
	pg_assert_same(array('unlock'), end($calls), 'no mail about it');

	pg_assert_same('done', pg_subscription_operator_action($staff, 7, 'skip', $io, '2097-02-28')['result'], 'staff skip again');
	$store['skip_told'] = '1';
	pg_assert_same('done', pg_subscription_operator_action($staff, 7, 'unskip', $io, '2097-02-28')['result'], 'and take it back after a mail');
	pg_assert_same(array(array('unlock'), array('mail', '2097-03-31')), array_slice($calls, -2), 'the mail named the later day, so another one names the earlier');
	$store['skip_told'] = '0';
	pg_assert_same(lang('Skip taken back'), pg_subscription_operator_event_label('skip_taken_back'));
	pg_assert_same('28/2/2097. ' . lang('Customer'), pg_subscription_operator_event_detail('skip_taken_back', '2097-02-28 customer', function ($time) {
		return date('j/n/Y', $time);
	}));
}

// The form was drawn before the row moved on: its day is no longer the row's.
function test_subscription_skip_refuses_another_day_than_the_form_showed()
{
	$user = array('id' => 3, 'username' => 'ayse');

	foreach (array('2097-01-31', '', null, array('2097-02-28')) as $shown) {
		$store = subscription_skip_test_row();
		$calls = array();
		$io = subscription_skip_test_io($store, $calls);
		pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'skip', '', $io, $shown)['result']);
		pg_assert_same('refused', pg_subscription_operator_action($user, 7, 'skip', $io, $shown)['result']);
		pg_assert_same(array(), $calls);
	}

	pg_assert_true(pg_subscription_skip_shown_fits(subscription_skip_test_row(), 'pause', null), 'the other moves send none');
}

// Taken back between the caller's read and the lock.
function test_subscription_skip_take_back_lost_to_another_move()
{
	$row = subscription_skip_test_row(array('next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2097),
		'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-28 customer'));
	$store = array('skip_last_kind' => 'renewed', 'skip_last_detail' => '') + $row;
	$calls = array();

	pg_assert_false(pg_subscription_store_move($row, 'unskip', 'customer', subscription_skip_test_io($store, $calls)));
	pg_assert_same(array(array('lock'), array('unlock')), $calls);
}

// Both are read from one list: the first of a name shared would stand for the
// other, and a customer's new card at another service would never be taken.
function test_subscription_skip_hides_no_step_of_a_card_move()
{
	$source = pg_test_function_source('pg_subscription_customer_io');

	foreach (array_keys(pg_subscription_card_move_io()) as $name) {
		pg_assert_same(false, strpos($source, "'" . $name . "' =>"), $name . ' is the card move\'s alone');
	}
}

// A request that ends between the two would leave a moved day no one skipped.
function test_subscription_skip_and_its_history_are_written_as_one()
{
	$row = subscription_skip_test_row();
	$store = $row;
	$calls = array();
	$io = subscription_skip_test_io($store, $calls);
	$io['together'] = function ($write) use (&$calls) {
		$calls[] = array('begin');
		$answer = $write();
		$calls[] = array('commit');

		return $answer;
	};
	$order = array('lock', 'begin', 'move', 'event', 'commit', 'announce', 'unlock');

	pg_assert_true(pg_subscription_store_move($row, 'skip', 'customer', $io));
	pg_assert_same($order, array_column($calls, 0));

	$row = subscription_skip_test_row(array('next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2097),
		'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-28 customer'));
	$store = $row;
	$calls = array();
	pg_assert_true(pg_subscription_store_move($row, 'unskip', 'customer', $io));
	pg_assert_same($order, array_column($calls, 0));

	pg_assert_same('pg_subscription_transaction', pg_subscription_customer_io()['together']);
	pg_assert_same('pg_subscription_transaction', pg_subscription_change_io()['together']);
}
