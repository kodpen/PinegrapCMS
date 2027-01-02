<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refund attempts of an order
 * (includes/fn/order_refund_attempts.php): the row written before the payment
 * service is asked, what an open one holds back, how it is settled, once, by
 * the service or a manager, and what a refund that came back leaves. Also the
 * used gift card the refund box of an amount and the cancel box name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/order_refund_rights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

// The stories of tests/helpers/order_refund_attempts_run.php, null without SQLite.
function order_refund_attempts_test_run()
{
	static $run = null;

	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($run === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_refund_attempts_run.php') . ' 2>&1');
		$run = json_decode((string) substr((string) strstr($text, '@@RESULT@@'), 10), true);
		pg_assert_true(is_array($run) && (strpos($text, '@@RESULT@@') === 0), 'the helper ran: ' . substr($text, 0, 600));
	}

	return $run;
}

function test_refund_attempt_is_written_before_the_service_is_asked()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	$row = $run['before']['row'];
	pg_assert_same(array('asked', '300', 'bank', 'order', '9', '0'), array($row['status'], $row['amount'], $row['payment_service'], $row['source'], $row['user_id'], $row['order_refund_id']));
	pg_assert_same(false, $run['before']['in_transaction'], 'and committed');
	pg_assert_same(1, preg_match('/^[0-9a-f]{40}$/', $row['attempt_key']));
	pg_assert_same(array($row['attempt_key']), $run['done_key'], 'the service is given its name');

	pg_assert_same(array('done', 're', '1', null), array($run['done_row']['status'], $run['done_row']['reference'], $run['done_row']['order_refund_id'], $run['done_row']['details']), 'the answer ends it, tied to the booked row');
	pg_assert_same(array(300, array(300), 30, 30, array('', 300, -1)), array($run['done']['refunded'], $run['done']['amounts'], $run['done']['lessons'], $run['done']['member'], $run['done']['cards']));

	pg_assert_same(array('refused', 'Card closed', null), array($run['refused']['row']['status'], $run['refused']['row']['message'], $run['refused']['row']['details']));
	pg_assert_same(array('refused', 'done'), $run['refused_then_sent']['attempts'], 'a refusal holds nothing back');

	pg_assert_same(array('not_written', 0), array($run['not_written']['code'], $run['not_written']['calls']), 'what cannot be written down is not sent');
}

function test_refund_attempt_holds_back_every_other_one()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array('unclear', 'Timed out'), array($run['unclear']['row']['status'], $run['unclear']['row']['message']));
	pg_assert_same(array('refund_unclear', 1, '1'), array($run['held']['code'], $run['held']['calls'], (string) $run['held']['attempt']));
	pg_assert_contains('Refund attempt 1 of this order, 1.00 through Bank', $run['held']['error'], 'the refusal names it');
	pg_assert_same('refund_unclear', $run['held_dry'], 'a dry run says so too');

	pg_assert_same('refund_busy', $run['second_locked'], 'pressed at the same moment');
	pg_assert_same('refund_unclear', $run['second_past_the_lock'][0], 'and without the lock the row stops it');
	pg_assert_contains('is being sent', $run['second_past_the_lock'][1]);
	pg_assert_same('sending', $run['settle_while_sending'], 'nobody settles one that is being sent');
	pg_assert_same(array(1, array('done')), array($run['first']['calls'], $run['first']['attempts']));
}

// A return's refund that came back goes out again for less: the return reads it.
function test_refund_attempt_of_a_return_sent_again_for_less()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	list($ok, $text, $refunded, $on_return) = $run['short_again_return'];
	pg_assert_same(array(true, 180, 280), array($ok, $refunded, $on_return), 'sent again for less, the return reads it too');
	pg_assert_contains('can be refunded again', $text);
}

function test_refund_attempt_outlives_a_process_that_ends()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('', 300, -1), 'refund_unclear', array('asked'), 'sending'), array($run['died']['cards'], $run['died']['held'], $run['died']['attempts'], $run['died']['soon']));

	foreach (array('refunded', 'amounts', 'notes', 'lessons', 'member', 'cards') as $key) {
		pg_assert_same($run['sent'][$key], $run['died_paid'][$key], $key . ' as after a clear answer: one card stops, not two');
	}

	pg_assert_same(array(0, array('', 300, ''), 60), array($run['died_not_paid']['refunded'], $run['died_not_paid']['cards'], $run['died_not_paid']['lessons']), 'the card has its date again');

	pg_assert_same(array(false, 'unclear', 0, array(), array('asked')), array($run['not_booked']['ok'], $run['not_booked']['code'], $run['not_booked']['refunded'], $run['not_booked']['amounts'], $run['not_booked']['attempts']), 'the money, its row and the end of the attempt are one write');
	pg_assert_same(array(true, 100, array(100)), array($run['not_booked_settled']['ok'], $run['not_booked_settled']['refunded'], $run['not_booked_settled']['amounts']));
}

function test_refund_attempt_settled_by_a_manager()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	$paid = $run['paid'];
	pg_assert_same(array(true, 1), array($paid['ok'], $paid['calls']), 'the service is not asked');

	foreach (array('refunded', 'amounts', 'notes', 'lessons', 'patterns', 'member', 'cards') as $key) {
		pg_assert_same($run['sent'][$key], $paid[$key], $key . ' as after a clear answer');
	}

	pg_assert_same(array('checked', '2', '1', null), array($paid['row']['status'], $paid['row']['checked_user_id'], $paid['row']['order_refund_id'], $paid['row']['details']));
	pg_assert_same(array(array(300, array(11, 12, 13), 'Sorry.')), $paid['mails'], 'the buyer is told as the refund window asked');
	pg_assert_contains('staff found that the money went out', $paid['log']);
	pg_assert_same(array('settled', 300), array($run['paid_twice']['code'], $run['paid_twice']['refunded']), 'once');
	pg_assert_same('settled', $run['paid_then_not']['code']);

	pg_assert_same(array(true, 0, array(), 60, '0'), array($run['not_paid']['ok'], $run['not_paid']['refunded'], $run['not_paid']['amounts'], $run['not_paid']['lessons'], $run['not_paid']['row']['order_refund_id']));
	pg_assert_same(array(true, 300), array($run['not_paid_then_sent']['ok'], $run['not_paid_then_sent']['refunded']));

	pg_assert_same(array('cancelled', array(array(9, true))), array($run['whole']['status'], $run['whole']['cancels']), 'all of the money cancels the order, with its booking');
	pg_assert_same(array(array(-1, -1, ''), 300), array($run['card_used_since']['cards'], $run['card_used_since']['refunded']), 'a card used since goes on');
	pg_assert_same(array(100000, 1235), array($run['yen']['refunded'], $run['dinar']['refunded']));
}

function test_refund_attempt_of_an_order_cancelled_meanwhile()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(300, true, 'manual_required', array('lines:11=1,12=1,13=1')), array($run['cancelled_part']['refunded'], $run['cancelled_part']['untouched'], $run['cancelled_part']['refund_status'], $run['cancelled_part']['notes']), 'the money alone; the rest is still owed');
	pg_assert_same(array(9000, 'refunded', array()), array($run['cancelled_whole']['refunded'], $run['cancelled_whole']['refund_status'], $run['cancelled_whole']['cancels']));

	pg_assert_same(array('refunded', 'pi', array()), array($run['void_paid']['order']['refund_status'], $run['void_paid']['order']['refund_reference'], $run['void_paid']['amounts']), 'a void writes no refunded amount');
	pg_assert_same('manual_required', $run['void_not_paid']['order']['refund_status']);
}

function test_refund_attempt_settled_by_asking_the_service()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	$ask = $run['ask'];

	foreach ($ask as $name => $story) {
		if (isset($story['sent'])) {
			pg_assert_same(0, $story['sent'], $name . ': nothing is sent');
		}
	}

	pg_assert_same(array('refunded', 300, 'done', 're_later', '0', $run['sent']['cards']), array($ask['refunded']['found'], $ask['refunded']['refunded'], $ask['refunded']['row']['status'], $ask['refunded']['row']['reference'], $ask['refunded']['row']['checked_user_id'], $ask['refunded']['cards']));
	pg_assert_same(array(100, 'done'), array($ask['pending']['refunded'], $ask['pending']['row']['status']));
	pg_assert_same(array(0, 'refused'), array($ask['failed']['refunded'], $ask['failed']['row']['status']));
	pg_assert_same(array(0, 'refused'), array($ask['none']['refunded'], $ask['none']['row']['status']));
	pg_assert_same(array('not_listed', 'unclear'), array($ask['none_soon']['code'], $ask['none_soon']['row']['status']), 'a report may list a refund late');
	pg_assert_same(array('unknown', 'unclear', 'HTTP 502', 'Nobody knows.'), array($ask['unknown']['code'], $ask['unknown']['row']['status'], $ask['unknown']['row']['message'], $ask['unknown']['error']));
}

function test_refund_attempts_scheduled_run()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, array('key1', 'key2')), $run['run'][0], 'a few a round');
	pg_assert_same(array(0, array()), $run['run'][1], 'not every tick');
	pg_assert_same(array(0, array('key3', 'key1')), $run['run'][2], 'the next ones first');
	pg_assert_same(array(1, 100, array('done')), array($run['run_settles'][0], $run['run_settles']['refunded'], $run['run_settles']['attempts']));

	foreach (array('run_old', 'run_sending', 'run_cannot') as $case) {
		pg_assert_same(array(0, array()), $run[$case], $case);
	}
}

function test_refund_attempt_that_came_back()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	$back = $run['back'];
	pg_assert_same(array(0, array(0), array('refused'), true), array($back['refunded'], $back['amounts'], $back['attempts'], $back['untouched']), 'the money is the store\'s again; what the lines gave is not touched');
	pg_assert_same(array('300', 'lost_or_stolen_card', '1'), array($back['row']['amount'], $back['row']['message'], $back['row']['order_refund_id']), 'the attempt keeps its sum');
	pg_assert_contains('lines:11=1,12=1,13=1', $back['notes'][0], 'and the row its lines');
	pg_assert_contains('The return invoice RI-7 stays.', $back['told']);
	pg_assert_same(null, $run['back_again']['told'], 'told once');

	pg_assert_same(1, $run['back_offered']);
	pg_assert_same(array(true, 300, array(300), array('refused', 'done'), true, null), array($run['again']['ok'], $run['again']['refunded'], $run['again']['amounts'], $run['again']['attempts'], $run['again']['untouched'], $run['again']['offered']), 'sent again: the same row has its amount back');
	pg_assert_same('not_again', $run['again_twice']);
	pg_assert_same(array(true, false, false, false, false), $run['back_return'], 'the return of that refund alone, until it is sent again');
	pg_assert_same('re', $run['back_return_names'], 'and it names the refund that arrived');
	pg_assert_same(array('refused', 0, 1), array($run['again_refused']['code'], $run['again_refused']['refunded'], $run['again_refused']['offered']));
	pg_assert_same(array('unclear', 'refund_unclear', 100, array(100)), array($run['again_unclear']['code'], $run['again_unclear_held'], $run['again_unclear_paid']['refunded'], $run['again_unclear_paid']['amounts']));

	pg_assert_same(0, $run['back_by_key']['refunded']);
	pg_assert_same(array(null, 100), array($run['back_of_others']['told'], $run['back_of_others']['refunded']), 'another shop\'s refund');
	pg_assert_same(array(null, 'refused', 'declined'), array($run['back_while_open']['told'], $run['back_while_open']['row']['status'], $run['back_while_open']['row']['message']), 'for an open one the message is its answer');
	pg_assert_same(array('manual_required', 'refunded', 9000), array($run['back_cancelled']['refund_status'], $run['back_cancelled_again']['refund_status'], $run['back_cancelled_again']['refunded']), 'a cancelled order waits for its refund again');
	pg_assert_same(array(1, null), array($run['back_waits'], $run['back_given_another_way']));
	pg_assert_same(array(1, 0, 1), $run['back_exchanged'], 'what an exchange order holds of the money is not sent');
}

function test_refund_attempts_go_with_their_order_and_their_buyer()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1, 0), $run['deleted']);
	pg_assert_contains('pg_refund_attempts_delete_for_order($order[\'id\'])', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/delete_order.php'));
	pg_assert_same(array('', array('11' => 1, '12' => 1, '13' => 1)), array($run['forgotten']['message'], $run['forgotten']['lines']), 'an erasure takes the sentence and leaves the lines');
}

// Every door that gives an order's money back looks for an open attempt under
// the lock its refund is sent under.
function test_refund_attempt_is_asked_for_at_every_door()
{
	foreach (array(
		'pg_order_refund_plan' => 'View Order and the Site API',
		'pg_return_refund' => 'a return, by any method',
		'pg_order_cancel_settle' => 'what a cancel says beforehand',
		'process_order_cancellation_locked' => 'a cancellation\'s void',
		'pg_order_restore_cancelled_locked' => 'a restore',
	) as $function => $door) {
		pg_assert_contains('pg_refund_attempt_open(', pg_test_function_source($function), $door);
	}

	foreach (array('order_refund_processed' => 'pg_order_refund_mark_processed_locked', 'store_credit_refunds' => 'pg_credit_refund_cancelled_order_locked') as $file => $function) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
		pg_assert_same(1, preg_match('/^function ' . $function . '\(.*?^}$/ms', $source, $found), $function);
		pg_assert_contains('pg_refund_attempt_open(', $found[0], $function);
	}

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');
	pg_assert_contains('api_fail(409, \'refund_unclear\', $plan[\'error\'], null, null, (int)$plan[\'attempt\'][\'id\'])', $api, 'the API answers with its id');
	pg_assert_true(strpos($api, 'confirm_unclear') === false, 'and no longer after an hour');
}

function test_refund_attempt_of_a_return()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_without_goods_run.php') . ' 2>&1');
	$run = json_decode((string) substr((string) strstr($text, '@@RESULT@@'), 10), true);
	pg_assert_true(is_array($run), 'the helper ran: ' . substr($text, 0, 800));
	$waits = $run['waits'];

	$asked = $waits['asked'];
	pg_assert_same(array('unclear', 'refunded', 1), array($asked['code'], $asked['status'], $asked['unclear']), 'the return reads refunded, not confirmed');
	pg_assert_same(array(0, array(), array(), array(), array()), array($asked['refunded'], $asked['refunds'], $asked['mails'], $asked['events'], $asked['followed']), 'nothing is booked, mailed or announced');
	pg_assert_same(array(array('status' => 'unclear', 'order_refund_id' => '0', 'return_id' => '1', 'source' => 'return')), $asked['attempts']);

	foreach ($waits['held'] as $method => $held) {
		pg_assert_same(array(false, array()), array($held['ok'], $held['refunds']), $method);
	}

	$paid = $waits['paid'];
	pg_assert_same(array(true, 'refunded', 0, 2259, array(array(2259, 'return'))), array($paid['ok'], $paid['status'], $paid['unclear'], $paid['refunded'], $paid['refunds']));
	pg_assert_same($run['refund']['driver']['followed'], $paid['followed'], 'what the lines gave goes back as after a clear answer');
	pg_assert_same(array(1, 1), array(count($paid['mails']), count($paid['events'])));
	pg_assert_same(array(array('status' => 'checked', 'order_refund_id' => '1', 'return_id' => '1', 'source' => 'return')), $paid['attempts']);
	pg_assert_same(array(false, 2259, 1), array($waits['paid_twice']['ok'], $waits['paid_twice']['refunded'], count($waits['paid_twice']['mails'])), 'once');
	pg_assert_same(array(2259, array()), array($waits['paid_quietly']['refunded'], $waits['paid_quietly']['mails']), 'the tick was off');

	pg_assert_same(array('received', 0, 0, array(), array(), true), array($waits['not_paid']['status'], $waits['not_paid']['unclear'], $waits['not_paid']['refunded'], $waits['not_paid']['refunds'], $waits['not_paid']['events'], $waits['not_paid']['refundable']), 'back where it was');
	pg_assert_same(array('approved', true), array($waits['not_paid_without_goods']['status'], $waits['not_paid_without_goods']['refundable']));
	pg_assert_same(array(2259, array('points' => array(11 => 2), 'receipt' => 5)), array($waits['paid_after_cancel']['refunded'], $waits['paid_after_cancel']['followed']), 'the cancellation left the points of this return to its refund');

	$freed = $run['freed'];
	$stood = array('refunded', '1000', 'manual', 'By hand', '0', '77');
	pg_assert_same(array('refunded', '3259', 'driver', '', '1', '77'), $freed['asked'], 'an exchange order was cancelled: the rest is asked for beside what went back before');
	pg_assert_same(array(2259, array(array(2259, 'return')), array('refunded', '3259', 'driver')), array($freed['paid']['refunded'], $freed['paid']['refunds'], array_slice($freed['paid']['wrote'], 0, 3)), 'the rest alone is booked');
	pg_assert_same('0', $freed['paid']['wrote'][5], 'the cancelled order is let go');
	pg_assert_same(array('refunded', '2259', 'manual', 'By hand', '0', '0'), $freed['first_refund'], 'a first refund lets it go as well: its money is not owed any more');
	pg_assert_same(array(), array_diff_key($freed['paid']['followed'], array('referral' => 0, 'receipt' => 0)), 'the lines gave theirs back the first time');
	pg_assert_same(array($stood, true, 0, array()), array($freed['not_paid']['wrote'], $freed['not_paid']['refundable'], $freed['not_paid']['refunded'], $freed['not_paid']['refunds']), 'it did not go out: as the first refund left it');
	pg_assert_same(array($stood, true), array($freed['closed_not_paid']['wrote'], $freed['closed_not_paid']['refundable']), 'also when somebody closed it meanwhile');
}

function test_order_refund_used_cards_are_named()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['spent']['none']);
	pg_assert_same(1, count($run['spent']['one']));
	pg_assert_contains('****-****-****-0003', $run['spent']['one'][0]);
	pg_assert_contains('10.00 was spent from it', $run['spent']['one'][0]);
	pg_assert_same(true, $run['spent']['whole']['ok'], 'and the whole amount is not held back by it');

	$effects = pg_order_cancel_effects(array('gift_cards' => 3, 'gift_cards_spent' => array(array('string' => 'Card A'), array('string' => 'Card B'))));
	$lines = array_values(array_filter($effects, function ($effect) {
		return $effect['key'] === 'gift_card_spent';
	}));
	pg_assert_same(array(array('string' => 'Card A'), array('string' => 'Card B')), array_column($lines, 'text'));
	pg_assert_same('warning', $lines[0]['tone']);
}


function test_refund_attempt_and_the_services_message()
{
	$answer = array('success' => true, 'status' => 'refunded', 'transaction_id' => 'pi_1', 'order_reference' => '5', 'amount' => 300, 'installments' => 0,
		'log' => array('Stripe reports a refund'), 'raw' => array('currency' => 'USD'));
	$order = array('id' => '5', 'status' => 'complete', 'transaction_id' => 'pi_1', 'payment_method' => 'Credit/Debit Card', 'total' => '9000', 'paid_at' => '1761600000', 'refunded_amount' => '300');

	pg_assert_same('nothing', pg_payment_notify_outcome('stripe', $answer, $order, 'USD')['status'], 'a refund the order records is known');

	$order['refunded_amount'] = '0';
	$outcome = pg_payment_notify_outcome('stripe', $answer, $order, 'USD');
	pg_assert_same('alerted', $outcome['status']);

	$said = pg_payment_notify_open_attempt($outcome, array('id' => 8));
	pg_assert_contains('refund attempt 8', $said['alert']);
	pg_assert_contains('refund attempt 8', end($said['log']));
	pg_assert_same($outcome, pg_payment_notify_open_attempt($outcome, null), 'nothing is said of it without one');
}

function test_refund_attempt_given_back_in_part()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, 180, 180, array(180), '180'), array($run['short']['ok'], $run['short']['cents'], $run['short']['refunded'], $run['short']['amounts'], $run['short']['row']['amount']), 'what the service gave back is booked, not what was asked');
	pg_assert_contains('lines:11=1,12=1,13=1', $run['short']['notes'][0], 'for the lines chosen');
	pg_assert_contains('can be refunded again', $run['short']['text']);
	pg_assert_same('', $run['not_short']);
	pg_assert_same(array(0, 180), array($run['short_came_back'], $run['short_again']['refunded']), 'and it comes back and goes again as that sum');
}

function test_order_refund_given_sum()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');

	$given = function ($said, $step = 1) { return pg_order_refund_given(4330, $said, $step); };
	pg_assert_same(array(2165, 4329, 4330, 4330), array_map($given, array(2165, 4329, 4330, 9999)));
	pg_assert_same(array(4330, 4330, 4330), array_map($given, array(null, 0, -5)), 'a service that names no sum gave what was asked');
	pg_assert_same(array(4330, 4200), array($given(4300, 100), $given(4200, 100)), 'the part of a yen no service counts is no difference');
}

function test_refund_attempt_whose_order_is_cancelled_meanwhile_leaves_no_gift_card()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	foreach (array('refused', 'unclear', 'died') as $how) {
		pg_assert_same(array(), array_values(array_filter($run['meanwhile'][$how]['cards'], function ($days) { return ($days === '') || ($days >= 0); })), $how . ': no card of a cancelled order can be spent');
	}

	pg_assert_contains('because order #1005 was cancelled. Its expiration date was', implode('', $run['meanwhile']['refused']['card_notes']), 'a restore reads the day it had');
}

function test_refund_whose_order_is_cancelled_before_the_service_answers()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	$whole = $run['meanwhile']['whole'];
	pg_assert_same(array(9000, 'refunded', array()), array($whole['refunded'], $whole['refund_status'], $whole['cancels']), 'all of it is back: the cancelled order asks for no refund');
	pg_assert_same(array(null, 1), array($whole['followed']['cancelled'], count($whole['mails'])), 'and the buyer hears of the money, which the cancellation\'s e-mail could not tell');

	$part = $run['meanwhile']['part'];
	pg_assert_same(array(300, 'manual_required', 1), array($part['refunded'], $part['refund_status'], count($part['mails'])), 'the rest of a part is still owed');
	pg_assert_same(array(false, false), array(strpos((string) $part['notes'][0], 'Reward points'), strpos((string) $whole['notes'][0], 'Reward points')), 'the cancellation took the rest back already');
}

function test_refund_sent_again_that_gives_the_last_money_back_cancels_the_order()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	foreach (array('again_last', 'again_last_settled') as $how) {
		pg_assert_same(array(9000, 'cancelled', 1), array($run[$how]['refunded'], $run[$how]['status'], count($run[$how]['cancels'])), $how . ': as every refund of all that is left');
	}

	foreach (array('again_cards_goods' => array(200, 'complete', 0), 'again_cards_empty' => array(1000, 'cancelled', 1)) as $how => $left) {
		pg_assert_same($left, array($run[$how]['refunded'], $run[$how]['status'], count($run[$how]['cancels'])), $how . ': its row names the lines, as the first time');
	}

	pg_assert_same(array(7000, 'complete'), array($run['again_last_short']['refunded'], $run['again_last_short']['status']), 'money is left');
	pg_assert_same(array(), $run['again']['cancels'], 'a part sent again cancels nothing');
}

function test_refund_of_a_void_leaves_the_part_gift_cards_paid_owed()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	$read = function ($story) use ($run) {
		$order = $run[$story]['order'];

		return array((int) $order['refunded_amount'], $order['refund_status'], $order['refund_reference']);
	};

	pg_assert_same(array(9000, 'manual_required', ''), $read('void_cards_paid'), 'a void settled as paid: the payment is back, the cards\' part waits');
	pg_assert_same(array(array(9000), '1'), array($run['void_cards_paid']['amounts'], $run['void_cards_paid']['row']['order_refund_id']), 'with a row the attempt names');
	pg_assert_same(array(0, 'manual_required', ''), $read('void_cards_back'), 'given up by the service later, the payment is owed again');
	pg_assert_same(array(0), $run['void_cards_back']['amounts']);
	pg_assert_same(array(0, 'manual_required', ''), $read('void_cards_not_paid'), 'one that did not go out changes nothing');

	pg_assert_same(array(true, false), array($run['void_cards_at_once'][0], $run['void_cards_at_once'][1]), 'written once');
	pg_assert_same(array(9000, 'manual_required', ''), $read('void_cards_at_once'), 'the same where the void was answered at once');
	pg_assert_same(array(array('amount_cents' => '9000', 'refund_type' => 'refund', 'transaction_id' => 're_void')), $run['void_cards_at_once']['refunds']);

	pg_assert_same(false, $run['void_no_cards'][0], 'an order no card paid keeps what the void wrote');
	pg_assert_same(array(0, 'refunded', 're_void'), $read('void_no_cards'));
}

function test_refund_credit_offer_of_the_cancel_box_beside_a_void()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_settled.php');
	$owed = array('payment' => 4000, 'gift_card' => 8000, 'total' => 12000, 'sent' => 0);

	pg_assert_same(array('payment' => 0, 'total' => 8000), pg_order_cancel_credit_owed(array('action' => 'void'), $owed), 'a voided payment is not offered again');
	pg_assert_same(array('payment' => 4000, 'total' => 12000), pg_order_cancel_credit_owed(array('action' => 'manual'), $owed));
	pg_assert_same(array('payment' => 0, 'total' => 0), pg_order_cancel_credit_owed(array('action' => 'void'), array('gift_card' => 0) + $owed));
}

function test_refund_of_a_void_is_written_by_the_cancellation()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$cancel = (string) strstr($source, 'function process_order_cancellation_locked(');
	$status = strpos($cancel, 'refund_reference = \'" . escape($refund_reference)');
	$void = strpos($cancel, 'pg_order_void_beside_cards($order_id,');

	pg_assert_true(($status !== false) && ($void > $status) && ($void < strpos($cancel, 'pg_payment_refund_locks_release(array($void_lock))')), 'after the refund status, under the refund lock');
}

function test_refund_recorded_beside_a_restore_waits_for_it()
{
	$run = order_refund_attempts_test_run();

	if ($run !== null) {
		pg_assert_same(array('', 'cancelled', 'refunded'), $run['marked']['alone']);
		pg_assert_same(array('not_waiting', 'complete', ''), $run['marked']['restored_first'], 'the order was taken back: nothing is recorded');
		pg_assert_same(array('order_busy', 'cancelled', 'manual_required'), $run['marked']['busy'], 'a restore still under way');
	}

	// The same for a refund given as store credit, before any card is written.
	$source = (string) strstr(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_refunds.php'), 'function pg_credit_refund_cancelled_order(');
	$lock = strpos($source, 'pg_order_cancel_lock(');
	pg_assert_true(($lock !== false) && ($lock < strpos($source, 'pg_payment_refund_locks_take(')), 'the cancel lock first, then the refund lock');
	pg_assert_same(2, substr_count((string) substr($source, 0, (int) strpos($source, "\n}")), 'pg_order_cancel_unlock('), 'let go on both ways out');
}

function test_refund_of_all_that_was_owed_ends_the_wait_of_an_order_cancelled_meanwhile()
{
	$run = order_refund_attempts_test_run();

	if ($run !== null) {
		pg_assert_same(array(9000, 'refunded', 're'), $run['cancelled_while_sent']['all'], 'nothing is owed any more, also where the cancellation writes its wait last');
		pg_assert_same(array(100, 'manual_required', ''), $run['cancelled_while_sent']['part'], 'the rest still is');
	}

	$book = pg_test_function_source('pg_return_refund_book');
	$release = strpos($book, '$release();' . "\n\n    // The order was cancelled while");
	pg_assert_true(($release !== false) && (strpos($book, 'pg_order_cancelled_paid_back(', $release) !== false), 'a return\'s refund asks it too, its locks let go');
}

// Every outcome this file reads is checked in the helper: the amounts of the
// order.refunded events told until then add up to the refunded amount.
function test_refund_attempts_tell_what_the_order_gave_back()
{
	$run = order_refund_attempts_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['told_off'], 'line, told, refunded amount, events');
	pg_assert_same(array(array(300, 300), array(-300, 0)), array_map(function ($event) { return array($event['amount'], $event['refunded_amount']); }, $run['back_told']), 'came back, told a second time by the service');
	pg_assert_same($run['back_told'][0]['items'], $run['back_told'][1]['items'], 'the lines of its refund');
	pg_assert_same(array(300, 7, array(array('order_item_id' => 12, 'quantity' => 2))), array($run['again_told'][2]['amount'], $run['again_told'][2]['return_id'], $run['again_told'][2]['items']), 'sent again for its return');
	pg_assert_same(3, count($run['again_told']), 'a second press tells nothing');
}
