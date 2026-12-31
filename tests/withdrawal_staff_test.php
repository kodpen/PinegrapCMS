<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the shop does with a statement of withdrawal: who is told,
 * the return opened from it, the other answers and what two people at once
 * leave, the reminders, the list's gate, and the page of a shop that is
 * switched off. The stories run over SQLite in
 * tests/helpers/withdrawal_staff_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

function _withdrawal_staff_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/withdrawal_staff_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_withdrawal_staff_are_told()
{
	$run = _withdrawal_staff_run();

	pg_assert_same(array('log: A buyer stated a withdrawal from order 1005 online (statement 1).', 'event: order.withdrawal.received', 'bell: order_withdrawal 1 stated', 'mail: orders@example.test Withdrawal from order #1005'), $run['told']);
	pg_assert_contains('https://shop.example.test/pinegrap/view_withdrawal.php?id=1', $run['body']);
	pg_assert_contains('2 × Mug', $run['body']);
	pg_assert_contains('24/12/2026', $run['body'], 'the money is due 14 days after the 10th');
}

function test_withdrawal_opens_its_return()
{
	$run = _withdrawal_staff_run();

	pg_assert_same(array('cancel' => false, 'refuse' => true, 'returns' => array(), 'deliveries' => array(9 => array(true, array(2)))), $run['before']);
	pg_assert_same(array(true, '', 1, true, true), $run['opened'], 'opened, approved, and the statement handled');
	pg_assert_same(array(array('1', 'approved', 'withdrawal', '1', '11', '2')), $run['row'], 'the two pieces stated, not the three ordered');
	pg_assert_same(array('R1', '7', '7', 'changed_mind'), $run['approval']);
	pg_assert_same('mail: return 1', $run['said'][6], 'the approval\'s own mail');
	pg_assert_same(array(array(false, 'changed', 0, null, false), 'handled', 1), $run['again'], 'pressed twice');
	pg_assert_same('changed', $run['refused after']);
	pg_assert_same(array(array(false, 'approval_note', 0, null, false), 0, true), $run['needs a note'], 'nothing is written while the buyer would not learn where to send the goods');
	pg_assert_same(array(array(true, '', 1, true, true), array(true, '', 2, true, true), array('1', '2')), $run['two statements'], 'two statements of one line');
	pg_assert_same(array('withdrawal_missing', 'lines'), $run['without a statement'], 'a return of this source takes nothing without its statement');
}

function test_withdrawal_return_closed_frees_its_pieces()
{
	pg_assert_same(array(array(1, 1), array(1, 1), array(3, 3), array(1, 1)), _withdrawal_staff_run()['answered by its return'],
		'held by the open return and by a closed one whose parcel left; free once it is closed with nothing sent; held where staff answered with a note');
}

function test_withdrawal_two_people_at_once()
{
	$run = _withdrawal_staff_run();

	pg_assert_same(array(array(false, 'changed', 0, null, false), 1, 'handled'), $run['at once'], 'one return, whoever was first');
	pg_assert_same(array(array(false, 'changed', 0, null, false), 0, 'refused'), $run['refused meanwhile'], 'no return of a statement refused meanwhile');
}

function test_withdrawal_of_two_addresses()
{
	$run = _withdrawal_staff_run();

	pg_assert_same(array(9 => array(true, array(3, 1)), 10 => array(false, array())), $run['two addresses']['deliveries'], 'what was not sent cannot come back');
	pg_assert_false($run['two addresses']['cancel'], 'a part has left');
	pg_assert_same(array(array(true, '', 1, true, false), array(false, 'changed', 0, null, false), 'received'), array_slice($run['two opened'], 0, 3), 'it waits for the rest');
	pg_assert_same(array('note', true, 'changed', 'Rest refunded'), $run['handled'], 'a note is asked for; the second answer changes nothing');
	pg_assert_same(array(array('cancel' => false, 'refuse' => true, 'returns' => array(), 'deliveries' => array(array(false, array(2)))), array(true, '', 1, null, true), array('received'), 'handled'), $run['no address'], 'what went to no address is received at once');
}

function test_withdrawal_return_takes_only_what_was_sent()
{
	$run = _withdrawal_staff_run();

	pg_assert_same(array(array(array(11 => 1), array(11 => 2, 12 => 1)), array(true, '', 1, true, false), array('11', '1'), 'received', array(array(), array(11 => 2, 12 => 1)), 'changed', array(array(11 => 2), array(12 => 1))),
		$run['sent in part'], 'the mug that left, and the rest once it left too; the statement waits meanwhile');
	pg_assert_same(array(array(array(), array(11 => 2, 12 => 1)), 'changed', 0, array(array(11 => 1), array()), false, true), $run['what stayed first'], 'pieces that stayed are the ones withdrawn first, of an earlier statement before a later one, and their money waits for no goods');
}

function test_withdrawal_cancellation_answers_it()
{
	$run = _withdrawal_staff_run();

	pg_assert_true($run['not sent']['cancel']);
	pg_assert_false($run['some of it not sent'], 'the buyer keeps the rest of the order');
	pg_assert_same(array('changed', 1, 'handled', 0), $run['cancelled'], 'no return of a cancelled order; answered once');
	pg_assert_same(array(true, 'received', 0, 'received'), $run['a part elsewhere'], 'a part refunded or sent back of an order that stands');
	pg_assert_contains('pg_withdrawals_order_cancelled($order_id, $user_id);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'), 'from every door of the cancellation');
}

function test_withdrawal_restore_lets_it_wait_again()
{
	$run = _withdrawal_staff_run()['restored'];

	pg_assert_same(array(array(0, 'handled'), ''), array($run[1], $run[2]), 'answered before this cancellation: it stays');
	pg_assert_same(array(1, 'received'), $run[3]);
	pg_assert_same(array('0', '0', ''), array_map('strval', $run[4]));
	pg_assert_same(array('audit: update order_withdrawal 1', 'log: Withdrawal 1 from order 1005 waits for an answer again: the order was restored.'), $run[5], 'no event: the buyer stated nothing new');
	pg_assert_same(array($run[0], true, array(0, 'received')), $run[6], 'the money is due from the first statement');
	pg_assert_same(array(0, 'handled'), $run[7], 'what a person answered stays');

	foreach (array('includes/fn/ecommerce.php' => 'pg_withdrawals_order_restored($order_id, $cancelled_order[\'cancelled_at\'] ?? 0);', 'includes/fn/order_restore_said.php' => 'pg_withdrawal_restored_text($order_id)', 'includes/workspace/changes.php' => 'pg_withdrawal_restored_text((int) $record[\'id\'])') as $file => $call) {
		pg_assert_contains($call, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));
	}
}

function test_withdrawal_refused()
{
	$run = _withdrawal_staff_run();

	pg_assert_same('reason', $run['no reason']);
	pg_assert_same(array(true, true, array(
		'audit: update order_withdrawal 1', 'log: Withdrawal 1 from order 1005 was refused.', 'event: order.withdrawal.refused',
		'mail: zoe@example.com About your withdrawal from order #1005', 'mail: home@example.com About your withdrawal from order #1005'), true, 3), $run['refused'], 'mailed why, and its pieces can be named again');
	pg_assert_same(array('home@example.com'), $run['erased'], 'nothing is mailed to an erased address');
}

function test_withdrawal_reminders()
{
	$run = _withdrawal_staff_run();

	pg_assert_same(array(array(), array('bell: order_withdrawal 2 waits_3', 'bell: order_withdrawal 1 waits_3'), array(), true, array('bell: order_withdrawal 1 waits_10'), array()), $run['reminded'], 'once each, and none for the one answered');
	pg_assert_same(array('bell: order_withdrawal 1 waits_10'), $run['reminded late'], 'a job that stood still rings once');
	pg_assert_same(array(array(), array('bell: order_withdrawal 1 waits_3'), array()), $run['two runs'], 'the run that was overtaken rings nothing');
	pg_assert_same(array(array('bell: order_withdrawal 1 waits_3'), array('bell: order_withdrawal 2 waits_3')), $run['made at the bell'], 'one made meanwhile is not passed over');
}

function test_withdrawal_page_while_the_shop_is_off()
{
	$run = _withdrawal_staff_run();

	pg_assert_same(array(true, false, ''), $run['shop on'], 'no order is asked while the shop is on');
	pg_assert_same(array(array(false, true), array(false, true)), $run['off, none'], 'no order in its period');
	pg_assert_same(array(false, true, false, true, false, true), $run['off, kept no'], 'kept, and looked for again after the period, a new order and a delivery date changed');
	pg_assert_same(array(100, 0), $run['a hundred with nothing left']);
	pg_assert_same(true, $run['one more than asked'], 'never no while orders were not asked');
	pg_assert_same(0, $run['donations alone'], 'not taken as open, however many');
	pg_assert_true($run['purchases at a typed amount'], 'marked as a purchase, they are open');
	pg_assert_same(array(false, true, false, false), $run['off, the last day'], 'kept for the hour, then open on the last day, and closed the day after');
	pg_assert_same(array(false, false, array(false, false, '')), array($run['off, no right'], $run['off, a marketplace'], $run['off, switch off']));
}

function test_withdrawal_bell_and_list_gate()
{
	$row = array('action' => 'order_withdrawal', 'title' => '1005', 'form_id' => 4, 'order_id' => 5, 'order_total' => 'waits_3');

	pg_assert_same('view_withdrawal.php?id=4', pg_notification_display($row)['url']);
	pg_assert_false(pg_notification_visible($row, array('id' => 1, 'role' => 3, 'manage_ecommerce' => false)), 'not for somebody without the right');
	pg_assert_false(pg_notification_visible($row, array('id' => 1, 'role' => 3, 'manage_ecommerce' => true, 'orders_read' => false)), 'nor for an app without orders:read');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_panel.php');
	pg_assert_same(null, pg_withdrawal_list_source(array('role' => 3, 'manage_ecommerce' => false), array()));
	pg_assert_same('In time: the last day is 24/12/2026.', str_replace('12/24/2026', '24/12/2026', pg_withdrawal_timing_text(array('until' => '2026-12-24', 'estimated' => false, 'late' => false))));

	foreach (array('view_withdrawal.php', 'view_returns.php') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_true((strpos($source, 'validate_ecommerce_access($user);') < strpos($source, 'withdrawal_panel.php')) && (strpos($source, "pg_shop_part_refuse('returns');") !== false), $screen);
	}
}

// An order paid by bank transfer has no refund on its screen, so nobody is
// sent there for one.
function test_withdrawal_unsent_goods_name_a_refund_that_exists()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_panel.php');

	pg_assert_contains('refund them on the order\'s screen, then mark', pg_withdrawal_unsent_text(true, true));
	pg_assert_contains('or cancel the order', pg_withdrawal_unsent_text(true, false), 'nothing of the address left');

	foreach (array(true, false) as $sent) {
		$text = pg_withdrawal_unsent_text(false, $sent);
		pg_assert_false(strpos($text, 'refund them on the order\'s screen'), 'not a refund that is not there');
		pg_assert_contains('give the money back by hand', $text);
	}

	pg_assert_true(pg_payment_refund_on_order_screen(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_1')));
	pg_assert_false(pg_payment_refund_on_order_screen(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => '')), 'no payment was taken');
	pg_assert_false(pg_payment_refund_on_order_screen(array('payment_method' => 'Offline Payment', 'transaction_id' => '')));
}
