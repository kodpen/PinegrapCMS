<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a return whose goods are not wanted back
 * (includes/fn/returns.php, pg_return_waive_goods()): the customer is told
 * that nothing has to be sent, the refund follows without the goods, and the
 * return is told apart from one whose goods came back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php';

function returns_without_goods_test_row(array $change = array())
{
	return $change + array(
		'id' => 4, 'order_id' => 5, 'ship_to_id' => 9, 'status' => 'approved', 'reason' => 'faulty', 'customer_note' => '', 'decision_note' => '',
		'carrier' => 'aras', 'carrier_code' => 'RC-1', 'tracking_number' => '', 'items' => array(), 'goods_waived_at' => 0,
		'requested_at' => '1750000000', 'decided_at' => '1750100000', 'shipped_at' => '0', 'received_at' => '0', 'refunded_at' => '0', 'closed_at' => '0',
	);
}

function returns_without_goods_test_run()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_without_goods_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$out = ($at === false) ? null : json_decode(substr($text, $at + 10), true);
		pg_assert_true(is_array($out), 'the helper ran: ' . substr($text, 0, 800));
		pg_assert_same('', trim(substr($text, 0, (int) $at)), 'without a warning');
	}

	return $out;
}

// Told apart with what the return keeps: no status, no column.
function test_returns_without_goods_rule()
{
	$waived = returns_without_goods_test_row(array('goods_waived_at' => 1750200000));

	pg_assert_false(pg_return_without_goods(returns_without_goods_test_row()), 'approved the usual way');
	pg_assert_true(pg_return_without_goods($waived), 'staff said so');
	pg_assert_true(pg_return_without_goods(array('status' => 'refunded', 'refunded_at' => '1750300000', 'goods_waived_at' => 0) + $waived), 'the stamps say it once the money went back');
	pg_assert_true(pg_return_without_goods(array('status' => 'closed', 'refunded_at' => '1750300000') + $waived), 'closed after it');
	pg_assert_false(pg_return_without_goods(array('status' => 'received', 'received_at' => '1750250000') + $waived), 'the parcel came all the same');
	pg_assert_false(pg_return_without_goods(array('status' => 'refunded', 'received_at' => '1750250000', 'refunded_at' => '1750300000') + $waived), 'and was refunded then');
	pg_assert_false(pg_return_without_goods(array('status' => 'closed') + $waived), 'closed before any money went back');

	pg_assert_true(pg_return_can_refund($waived));
	pg_assert_true(pg_return_can_refund(returns_without_goods_test_row(array('status' => 'received', 'received_at' => '1750250000'))));
	pg_assert_false(pg_return_can_refund(returns_without_goods_test_row()));

	foreach (array('requested' => true, 'approved' => true, 'shipped' => false, 'received' => false, 'refunded' => false, 'rejected' => false, 'closed' => false, 'given_back' => false) as $status => $may) {
		pg_assert_same($may, pg_return_can_waive_goods(returns_without_goods_test_row(array('status' => $status))), $status);
	}

	pg_assert_false(pg_return_can_waive_goods($waived), 'once');
}

function test_returns_without_goods_with_the_approval()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$done = returns_without_goods_test_run()['approved'];

	pg_assert_true($done['ok'], $done['error']);
	pg_assert_same(array('approved', 'Sorry for that.', '', true, true), array($done['status'], $done['note'], $done['carrier'], $done['without'], $done['refundable']));
	pg_assert_same(array(array('status' => 'approved', 'decision_note' => 'Sorry for that.', 'goods' => 'not_wanted')), $done['audit'], 'one line of history');
	pg_assert_same(array(array('order.return.approved', 'approved', true)), $done['events']);
	pg_assert_same(array('received', 'closed'), $done['actions'], 'nothing is recorded as sent back');
	pg_assert_same(array(11 => 2), $done['held']);
	pg_assert_true($done['due'] > date('Y-m-d'), 'the refund falls due');

	pg_assert_same(1, count($done['mails']));
	$mail = $done['mails'][0][1];
	pg_assert_contains(h(pg_return_nothing_to_send_text()), $mail);

	foreach (array('Tulip Street', 'You pay for', 'return code', 'send the goods back now', 'Once the parcel') as $asks) {
		pg_assert_false(strpos($mail, $asks), 'the mail does not say: ' . $asks);
	}
}

function test_returns_without_goods_after_the_usual_approval()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_without_goods_test_run();

	pg_assert_same(array(false, true, 'RC-1'), array($run['usual']['without'], $run['usual']['customer']['can_mark_sent'], $run['usual']['customer']['how']['code']), 'before');

	$done = $run['changed'];
	pg_assert_true($done['ok'], $done['error']);
	pg_assert_same(array(array('goods' => 'not_wanted')), $done['audit']);
	pg_assert_same(array(), $done['events'], 'the approval was announced before');
	pg_assert_same(array('approved', 'Leave it at the door.', true), array($done['status'], $done['note'], $done['touched']));
	pg_assert_same('Nothing to send back for order #1042', $done['mails'][0][0]);
	pg_assert_same('', $run['note'], 'a note sent replaces the one that says where to send them');
	pg_assert_true($run['timeline']['waived']['at'] > 0);

	// The customer's page, and one opened before.
	pg_assert_same(array('text' => pg_return_nothing_to_send_text(), 'code' => ''), $done['customer']['how']);
	pg_assert_same(array(false, ''), array($done['customer']['can_mark_sent'], $done['customer']['label_url']));
	pg_assert_true($done['customer']['refund_deadline'] !== '');
	pg_assert_false(isset($done['customer']['shipping']), 'nobody pays a way back');
	pg_assert_same(array(false, 'approved', lang('Nothing has to be sent back for this return.')), array($run['customer_sends']['ok'], $run['customer_sends']['status'], $run['customer_sends']['error']));
	pg_assert_same(lang('Nothing has to be sent back for this return.'), $run['label'], 'no label is bought');
}

function test_returns_without_goods_refused()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_without_goods_test_run();
	pg_assert_same(6, count($run['refused']));

	foreach ($run['refused'] as $name => $done) {
		pg_assert_same(array(false, $name), array($done['ok'], $done['status']), $name);
		pg_assert_same(array(array(), array(), array()), array($done['audit'], $done['mails'], $done['log']), $name);
	}

	pg_assert_same(array('changed', 'changed', 'busy'), array($run['received_first']['code'], $run['sent_first']['code'], $run['busy']['code']));
	pg_assert_same(array('received', 'shipped'), array($run['received_first']['status'], $run['sent_first']['status']), 'the first one alone');
	pg_assert_false($run['second']['ok'], 'two people at once');
	pg_assert_same(1, count($run['second']['mails']), 'one mail');
	pg_assert_same(array(false, 'requested', 0), array($run['not_kept']['ok'], $run['not_kept']['status'], count($run['not_kept']['mails'])), 'without its line of history nothing stands');
	pg_assert_same(array('order_cancelled', 0), array($run['cancelled']['code'], count($run['cancelled']['mails'])), 'no refund is promised');
	pg_assert_same('order_cancelled', $run['cancelled_after']['code']);
}

function test_returns_without_goods_refund()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_without_goods_test_run();
	pg_assert_same('not_received', $run['too_soon']['code'], 'an approval alone is no refund');

	foreach (array('manual' => 'return_manual', 'credit' => 'return_credit', 'driver' => 'return') as $method => $type) {
		$done = $run['refund'][$method];
		pg_assert_true($done['ok'], $method . ': ' . $done['error']);
		pg_assert_same(array('refunded', array(false, false, true), true, ''), array($done['status'], $done['stamps'], $done['without'], $done['due']), $method);
		pg_assert_same(array(array(2259, $type)), $done['refunds'], $method);
		pg_assert_same(array(array('order.return.refunded', 'refunded', true)), $done['events'], $method);
		pg_assert_same(array(11 => 2), $done['held'], 'refunded once');
		pg_assert_false(strpos($done['mails'][0][1], 'We received the items'), $method);
		pg_assert_contains('You do not need to send anything back.', $done['mails'][0][1]);
	}

	pg_assert_true($run['closed_after']['without'], 'closed after the refund');

	$refused = $run['service_refused'];
	pg_assert_same(array(false, 'approved', true, array(), array(false, false, false)), array($refused['ok'], $refused['status'], $refused['refundable'], $refused['refunds'], $refused['stamps']), 'back where it was');
	pg_assert_contains('still approved', end($refused['log']));
}

// What the payment service gave back is booked and told, not what it was asked.
function test_return_refund_books_what_the_service_gave()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_without_goods_test_run()['given'];
	$less = $run['less'];

	pg_assert_same(array(true, 2000, '20.00', 2000, 2000, array('amount' => '2000', 'status' => 'done')),
		array($less['ok'], $less['amount'], $less['amount_text'], $less['refunded'], $less['on_return'], $less['attempt']), 'the order, the return and the attempt hold the sum the service named');
	pg_assert_same(array(array(2000, 'return')), $less['refunds']);
	pg_assert_contains('gave back 20.00 of the 50.00 asked for', $less['short']);
	pg_assert_contains($less['short'], end($less['log']), 'the log tells it too');
	pg_assert_contains('20.00', implode(' ', $less['mails'][0]), 'and the customer reads it');
	pg_assert_false(strpos(implode(' ', $less['mails'][0]), '50.00'));
	pg_assert_false(in_array('commissions', $less['followed'], true), 'the order still holds money');

	foreach (array('same', 'more', 'unnamed') as $said) {
		pg_assert_same(array(5000, 5000, 5000, ''), array($run[$said]['amount'], $run[$said]['refunded'], $run[$said]['on_return'], $run[$said]['short']), $said);
		pg_assert_true(in_array('commissions', $run[$said]['followed'], true), $said . ': all of the money went back');
	}

	pg_assert_same(2500, $run['freed'], 'beside what went back before');
}

// Money paid back by hand before the first refund.
function test_returns_without_goods_first_refund_beside_a_payment_by_hand()
{
	$run = returns_without_goods_test_run()['paid_by_hand'];

	pg_assert_same(array(false, 'amount_exceeds', 'received', array(), 0), array($run['driver 3501']['ok'], $run['driver 3501']['code'], $run['driver 3501']['status'], $run['driver 3501']['refunds'], $run['driver 3501']['attempts']), 'the service is not asked');
	pg_assert_contains('15.00 of this order was paid back by hand', $run['driver 3501']['error']);
	pg_assert_same(array(true, array(array(3500, 'return'))), array($run['driver 3500']['ok'], $run['driver 3500']['refunds']));
	pg_assert_true(in_array('commissions', $run['driver 3500']['followed'], true), 'the last of the order\'s money');
	pg_assert_same(array(true, array(array(5000, 'return_manual'))), array($run['manual 5000']['ok'], $run['manual 5000']['refunds']), 'only recorded: as ever');

	pg_assert_same(array(false, 'amount_exceeds', 'received', array()), array($run['credit 3501']['ok'], $run['credit 3501']['code'], $run['credit 3501']['status'], $run['credit 3501']['refunds']), 'no card is written');
	pg_assert_contains('At most 35.00 can be given as store credit.', $run['credit 3501']['error']);
	pg_assert_same(array(true, array(array(3500, 'return_credit'))), array($run['credit 3500']['ok'], $run['credit 3500']['refunds']));
	pg_assert_true(in_array('commissions', $run['credit 3500']['followed'], true), 'the last of the order\'s money');
}

// A refund that gave less than the goods are worth is followed by one for the
// rest: the money is booked again and nothing else, never more than the rest.
function test_return_refund_gives_the_rest()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_without_goods_test_run()['rest'];

	$first = $run['first'];
	pg_assert_true($first['refundable'], 'the rest can go back');
	pg_assert_contains('another refund on the return', $first['short']);
	pg_assert_same(array('given' => 2000, 'asked' => 5000, 'owed' => 3000), $first['fell_short']);
	pg_assert_same('{"asked":5000,"ceiling":true}', $first['details'], 'the settled attempt keeps the sum asked for, and that it asked what was left, alone');

	pg_assert_same(array(false, array('refunded', '400', '2000', 'driver', 'R-2000', '0')), array($run['more']['ok'], $run['more']['row']), 'more than the rest');
	pg_assert_contains('at most 30.00', $run['more']['error']);
	pg_assert_same(false, $run['nothing']['ok']);

	$second = $run['second'];
	pg_assert_same(array(true, 5000, array(array(2000, 'return'), array(3000, 'return'))), array($second['ok'], $second['refunded'], $second['refunds']));
	pg_assert_same(array('refunded', '400', '5000', 'driver', 'R-3000', '0'), $second['row'], 'the day of its first refund stays');
	pg_assert_same(array('commissions', 'receipt', 'referral'), (function ($names) { sort($names); return $names; })(array_keys($second['followed'])), 'no points, access, tickets or stock a second time');
	pg_assert_contains('30.00', implode(' ', $second['mails'][0]), 'the customer reads the sum given now');
	pg_assert_same(array(1, null, false), array(count($second['events']), $second['fell_short'], $second['refundable']));
	pg_assert_same(false, $run['third']['ok']);

	$by_hand = $run['by_hand'];
	pg_assert_same(array(false, false, '2000'), array($by_hand['ok'], $by_hand['refundable'], $by_hand['row'][2]), 'nothing goes out beside a payment by hand');
	pg_assert_contains('15.00 of this order was paid back by hand', $by_hand['error']);
	pg_assert_same(array(true, ''), $run['beside_by_hand'], 'a refund that leaves the till by itself is told from that payment');
	pg_assert_same($by_hand['error'], $by_hand['text'], 'every door says the same');
	pg_assert_true($run['by_hand_cancelled'], 'open again');

	pg_assert_same(array(null, true), $run['typed'], 'less asked for by staff is no debt, and can be added to');
	pg_assert_same(2000, $run['on_the_order'], 'an amount given on the order since may be the rest, lines are not');
	pg_assert_same(array('closed', '400', '5000', 'driver', '', '1'), $run['closed_open']['row']);
	pg_assert_same(false, $run['closed_open']['refundable'], 'nothing while the answer is not clear');
	pg_assert_same(array('closed', '400', '2000', 'driver', 'R-2000', '0'), $run['closed_not_paid']['row'], 'as the first refund left it, and closed');
}

/**
 * The units that never left: counted before the return counts as refunded,
 * put back once the refund stands and its locks are free, and forgotten when
 * the money did not go out.
 */
function test_returns_without_goods_units_that_never_left()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_without_goods_test_run()['unsent'];
	$counted = 'counted while received';
	$put = 'put back while refunded, kept ["1",null], the refund\'s locks free';

	foreach (array('left_out', 'on') as $said) {
		pg_assert_same(array(1, array(array($counted, $put), array('1', null))), $run[$said], $said);
		pg_assert_same(array(array($put), array('1', null)), $run[$said . '_paid'], $said . ': an answer that came later');
	}

	pg_assert_same(array(0, array(array($counted), array('1', null))), $run['off'], 'the figure is kept, the stock left as it is');
	pg_assert_same(array(array(), array('1', null)), $run['off_paid'], 'said when it was asked');
	pg_assert_same(array('1', null), $run['waits'], 'while the service has not answered');

	foreach (array('left_out_not_paid', 'on_not_paid', 'off_not_paid') as $said) {
		pg_assert_same(array(array(), array(null, null)), $run[$said], $said);
	}

	pg_assert_same(array(array($counted), array(null, null)), $run['refused']);
	pg_assert_same(array('2', null), $run['said_refused'], 'what staff said before stands again');
	pg_assert_same(array('2', null), $run['said_not_paid'], 'also where the answer came later');
	pg_assert_same(array('1', null), $run['said_paid'], 'the refund has the last word');
	pg_assert_same(array('never_left', 'approved', true, array('2'), true), $run['said_moves'], 'nothing can be sent back, and the mail says why');
	pg_assert_same(array(null), $run['said_received'], 'goods that are here had left');
	pg_assert_same(array(array(), array('2')), $run['freed_paid'], 'its goods were settled by the first refund');
	pg_assert_same(array(array(), array('2')), $run['freed_not_paid']);
}

function test_returns_without_goods_parcel_comes_all_the_same()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_without_goods_test_run();
	pg_assert_same(array('received', false, true), array($run['came']['status'], $run['came']['without'], $run['came']['refundable']));
	pg_assert_contains('We received the items', $run['came_refund']['mails'][0][1]);
	pg_assert_same(array('closed', array()), array($run['closed']['status'], $run['closed']['held']), 'closed before the refund: nothing was sent');
}

function test_returns_without_goods_api()
{
	pg_assert_true(api_return_action_check(returns_without_goods_test_row(array('status' => 'requested')), array('action' => 'without_goods', 'note' => 'x'))['ok']);

	$checked = api_return_action_check(returns_without_goods_test_row(), array('action' => 'without_goods'));
	pg_assert_same(array(true, array('status_was' => 'approved')), array($checked['ok'], $checked['options']), 'the note it has stays');

	foreach (array('shipped', 'received', 'refunded', 'closed', 'rejected') as $status) {
		pg_assert_same('return_not_movable', api_return_action_check(returns_without_goods_test_row(array('status' => $status)), array('action' => 'without_goods'))['code'], $status);
	}

	pg_assert_same('refund_order_cancelled', api_return_action_check(returns_without_goods_test_row(), array('action' => 'without_goods'), array('order_open' => false))['code']);
	pg_assert_same('validation_failed', api_return_action_check(returns_without_goods_test_row(), array('action' => 'without_goods', 'carrier' => 'aras'))['code']);

	$plan = array('plan' => array('driver' => '', 'remaining' => 5000, 'gift_card_owed' => 0, 'order' => array('status' => 'complete', 'charged_currency' => '')));
	$refund = array('action' => 'refund', 'amount' => 2259, 'method' => 'manual');
	$waived = returns_without_goods_test_row(array('goods_waived_at' => 1750200000));
	pg_assert_same(pg_return_not_refundable_text(), api_return_action_check(returns_without_goods_test_row(), $refund, $plan)['message']);
	pg_assert_true(api_return_action_check($waived, $refund, $plan)['ok']);
	pg_assert_same('return_not_movable', api_return_action_check($waived, array('action' => 'ship'))['code']);
	pg_assert_same('boolean', api_order_return_schema()['without_goods']);
}

function test_returns_without_goods_assistant()
{
	$check = function ($row, $values) {
		return ws_ai_store_check(array('id' => 1), 'return', 'update', $row, $values);
	};
	$waived = returns_without_goods_test_row(array('goods_waived_at' => 1750200000));

	pg_assert_same('', $check(returns_without_goods_test_row(array('status' => 'requested')), array('status' => 'without_goods', 'note' => 'Sorry')));
	pg_assert_same('', $check(returns_without_goods_test_row(), array('status' => 'without_goods')));
	pg_assert_same(pg_return_waive_text(), $check(returns_without_goods_test_row(array('status' => 'shipped')), array('status' => 'without_goods')));
	pg_assert_same(pg_return_waive_text(), $check($waived, array('status' => 'without_goods')));
	pg_assert_same(pg_return_not_refundable_text(), $check(returns_without_goods_test_row(), array('status' => 'refunded', 'method' => 'manual')));
	pg_assert_same(lang('The refund amount must be greater than 0.'), $check($waived, array('status' => 'refunded', 'method' => 'manual')), 'only its amount is missing');
	pg_assert_same(lang('Approved without the goods'), ws_ai_store_show('return', 'status', 'without_goods'));
}

// Beside what came back, never in it.
function test_returns_without_goods_in_the_figures()
{
	$goods = pg_return_goods_fold(array('came' => 3, 'unsaid' => 0), array(), array());

	pg_assert_same('', pg_return_goods_not_back_cell(array(), true, '$'));
	pg_assert_false(strpos(pg_return_goods_cells($goods, true, '$'), lang('Refunded without the goods')));

	$cells = pg_return_goods_cells($goods + array('not_back' => array('units' => 2, 'lost' => 1200, 'uncosted' => 0, 'lines' => array())), true, '$');
	pg_assert_contains(lang('Refunded without the goods'), $cells);
	pg_assert_contains('12.00', $cells);
	pg_assert_false(strpos(pg_return_goods_not_back_cell(array('units' => 2, 'lost' => 1200, 'uncosted' => 0), false, '$'), '12.00'), 'no cost for who may not see costs');
}

function test_returns_without_goods_screen()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_same(2, substr_count($screen, 'name="action" value="without_goods"'));
	pg_assert_true(strpos($screen, 'validate_ecommerce_access($user);') < strpos($screen, 'pg_return_waive_goods('));
	pg_assert_true(strpos($screen, 'validate_token_field();') < strpos($screen, 'pg_return_waive_goods('));
}
