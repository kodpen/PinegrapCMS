<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a return closed while its parcel was on its way
 * (includes/fn/returns.php, pg_return_can_take_up()): the parcel that comes
 * late is marked received, one that was never sent gives its goods free, and
 * no other closed return may be moved either way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php';

function returns_taken_up_test_row(array $change = array())
{
	return $change + array(
		'id' => 4, 'order_id' => 5, 'ship_to_id' => 9, 'status' => 'closed', 'reason' => 'faulty', 'customer_note' => '', 'decision_note' => '',
		'carrier' => '', 'carrier_code' => '', 'tracking_number' => '', 'items' => array(),
		'requested_at' => '1750000000', 'shipped_at' => '1755000000', 'received_at' => '0', 'refunded_at' => '0', 'closed_at' => '1756000000',
	);
}

function returns_taken_up_test_others()
{
	return array(
		'never sent'  => returns_taken_up_test_row(array('shipped_at' => '0')),
		'received'    => returns_taken_up_test_row(array('received_at' => '1755500000')),
		'refunded'    => returns_taken_up_test_row(array('received_at' => '1755500000', 'refunded_at' => '1755600000')),
		'given back'  => returns_taken_up_test_row(array('received_at' => '1755500000', 'status' => 'given_back')),
		'rejected'    => returns_taken_up_test_row(array('shipped_at' => '0', 'status' => 'rejected')),
	);
}

function returns_taken_up_test_run()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_taken_up_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$out = ($at === false) ? null : json_decode(substr($text, $at + 10), true);
		pg_assert_true(is_array($out), 'the helper ran: ' . substr($text, 0, 800));
		pg_assert_same('', trim(substr($text, 0, (int) $at)), 'without a warning');
	}

	return $out;
}

function test_returns_taken_up_rule()
{
	pg_assert_true(pg_return_can_take_up(returns_taken_up_test_row()));
	pg_assert_false(pg_return_can_take_up(returns_taken_up_test_row(array('status' => 'shipped'))), 'still open: the usual moves');
	pg_assert_false(pg_return_can_take_up(null));

	foreach (returns_taken_up_test_others() as $name => $row) {
		pg_assert_false(pg_return_can_take_up($row), $name);
		pg_assert_false(in_array('received', pg_return_staff_actions($row['status'], $row), true), $name);
	}

	pg_assert_same(array('received'), pg_return_staff_actions('closed', returns_taken_up_test_row()));
	pg_assert_same(array(), pg_return_staff_actions('closed'), 'the status alone cannot tell');
	pg_assert_false(pg_return_can_move('closed', 'received', 'customer'), 'staff say it');
}

function test_returns_taken_up_parcel_arrives()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$done = returns_taken_up_test_run()['received'];

	pg_assert_true($done['ok'], $done['error']);
	pg_assert_same(array('received', 300, true, 0, true), array($done['status'], $done['shipped'], $done['arrived'], $done['closed'], $done['touched']));
	pg_assert_same(array(11 => 1), $done['held']);
	pg_assert_same(array(array('order_return', 1, array('status' => 'closed'), array('status' => 'received'))), $done['audit']);
	pg_assert_same(array(array('order.return.received', 'received')), $done['events']);
	pg_assert_same(0, $done['mails'], 'the buyer is written nothing');

	$again = returns_taken_up_test_run()['closed_again'];
	pg_assert_true($again['ok'] && ($again['closed'] > 400), 'closed as any received return');
	pg_assert_same(array(11 => 1), $again['held']);
}

function test_returns_taken_up_nothing_was_sent()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$done = returns_taken_up_test_run()['not_sent'];

	pg_assert_true($done['ok'], $done['error']);
	pg_assert_same(array('closed', 0, false, 400, true), array($done['status'], $done['shipped'], $done['arrived'], $done['closed'], $done['touched']));
	pg_assert_same(array(), $done['held'], 'its pieces are free');
	pg_assert_same(array(array('order_return', 1, array('parcel' => 'sent'), array('parcel' => 'not_sent'))), $done['audit']);
	pg_assert_same(array(), $done['events']);
	pg_assert_same(0, $done['mails']);
	pg_assert_same('Ann', $done['log'][0][1]);
	pg_assert_same(array('GET', 'RELEASE'), $done['locks'], 'under the order\'s return lock');
	pg_assert_same(array(), returns_taken_up_test_run()['lines']['held'], 'several lines');
}

function test_returns_taken_up_refused_for_every_other()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_taken_up_test_run();
	pg_assert_same(11, count($run['refused']));

	foreach ($run['refused'] as $name => $done) {
		pg_assert_false($done['ok'], $name);
		pg_assert_true($done['error'] !== '', $name);
		pg_assert_same(array(array(), array(), array()), array($done['audit'], $done['events'], $done['log']), $name);
	}

	pg_assert_false($run['customer']);
	pg_assert_false($run['missing']['ok']);
	pg_assert_same('busy', $run['busy']['code']);
	pg_assert_same(300, $run['busy']['shipped']);
}

function test_returns_taken_up_second_person_is_refused()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_taken_up_test_run();

	foreach (array('second_received' => 'closed', 'second_not_sent' => 'received', 'twice_not_sent' => 'closed') as $name => $status) {
		pg_assert_false($run[$name]['ok'], $name);
		pg_assert_same(array('changed', $status), array($run[$name]['code'], $run[$name]['status']), $name);
		pg_assert_same(1, count($run[$name]['audit']), $name . ': the first one alone');
	}
}

function test_returns_taken_up_two_returns_never_hold_one_piece()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = returns_taken_up_test_run();

	pg_assert_false($run['late_after_new']['ok']);
	pg_assert_same(array(11 => 1), $run['late_after_new']['held']);
	pg_assert_same(array('ok' => true, 'held' => array(11 => 1)), $run['new_received']);
	pg_assert_true($run['cancelled']['received']['ok'] && $run['cancelled']['not_sent']['ok'], 'a cancelled order\'s goods arrive too');
}

function test_returns_taken_up_customer_reads()
{
	$back = pg_return_present(returns_taken_up_test_row(array('status' => 'received', 'received_at' => '1757000000', 'closed_at' => '0')), true, null);
	pg_assert_same('received', $back['status']);
	pg_assert_true($back['refund_deadline'] !== '');

	$free = pg_return_present(returns_taken_up_test_row(array('shipped_at' => '0')), true, null);
	pg_assert_same(array('closed', '', false), array($free['status'], $free['refund_deadline'], $free['can_mark_sent']));
}

// The lines of the audit trail that say what no stamp keeps.
function test_returns_taken_up_timeline()
{
	$line = function ($at, $before, $after, $user = '3') {
		return array('created_at' => (string) $at, 'user_id' => $user, 'username' => 'ann', 'before_json' => json_encode($before), 'after_json' => json_encode($after));
	};

	$taken = pg_return_timeline_of(array(
		$line(10, array('status' => 'approved'), array('status' => 'shipped')),
		$line(20, array('status' => 'shipped'), array('status' => 'closed')),
		$line(30, array('status' => 'closed'), array('status' => 'received'), '4'),
		$line(40, array('status' => 'received'), array('status' => 'closed')),
	));
	pg_assert_same(array('at' => 20, 'user_id' => 3, 'username' => 'ann'), $taken['closed_before']);
	pg_assert_same(array('at' => 30, 'user_id' => 4, 'username' => 'ann'), $taken['taken_up']);
	pg_assert_same(null, $taken['not_sent']);

	$free = pg_return_timeline_of(array($line(20, array('status' => 'shipped'), array('status' => 'closed')), $line(30, array('parcel' => 'sent'), array('parcel' => 'not_sent'))));
	pg_assert_same(30, $free['not_sent']['at']);
	pg_assert_same(array(null, null), array($free['closed_before'], $free['taken_up']), 'its own stamp says it');

	pg_assert_same(array('closed_before' => null, 'taken_up' => null, 'not_sent' => null, 'waived' => null), pg_return_timeline_of(array($line(1, array(), array()), array('after_json' => null))));
}

function test_returns_taken_up_hint_names_the_way_on()
{
	pg_assert_same('', pg_return_kept_hint(array(returns_taken_up_test_row(array('shipped_at' => '0')))));
	pg_assert_contains('#4', pg_return_kept_hint(array(returns_taken_up_test_row())));

	$both = pg_return_kept_hint(array(returns_taken_up_test_row(), returns_taken_up_test_row(array('id' => 6, 'received_at' => '1755500000'))));
	pg_assert_contains(lang(array('string' => 'If the goods of a closed return went back to the customer, open that return and record it: {var:1}.', 'vars' => array('#6'))), $both);
	pg_assert_contains(lang(array('string' => 'If the parcel of a closed return has arrived, or was never sent, open that return and record it: {var:1}.', 'vars' => array('#4'))), $both);
}

function test_returns_taken_up_api()
{
	foreach (array('receive' => 'received', 'not_sent' => 'not_sent') as $action => $to) {
		$checked = api_return_action_check(returns_taken_up_test_row(), array('action' => $action));
		pg_assert_same(array(true, $to, 'closed'), array($checked['ok'], $checked['to'], $checked['options']['status_was'] ?? ''), $action);

		foreach (returns_taken_up_test_others() as $name => $row) {
			$checked = api_return_action_check($row, array('action' => $action));
			pg_assert_same(array(false, 'return_not_movable'), array($checked['ok'], $checked['code']), $action . ' ' . $name);
			pg_assert_false(strpos($checked['message'], '""'), $action . ' ' . $name);
		}
	}

	$refused = api_return_action_check(returns_taken_up_test_row(array('status' => 'shipped')), array('action' => 'not_sent'));
	pg_assert_same('return_not_movable', $refused['code'], 'an open return is not closed by it');
	pg_assert_same('validation_failed', api_return_action_check(returns_taken_up_test_row(), array('action' => 'not_sent', 'note' => 'x'))['code']);
}

function test_returns_taken_up_assistant()
{
	pg_assert_true(in_array('not_sent', ws_ai_store_return_statuses(), true));

	$check = function ($row, $to) {
		return ws_ai_store_check(array('id' => 1), 'return', 'update', $row, array('status' => $to));
	};

	pg_assert_same('', $check(returns_taken_up_test_row(), 'received'));
	pg_assert_same('', $check(returns_taken_up_test_row(), 'not_sent'));

	foreach (returns_taken_up_test_others() as $name => $row) {
		pg_assert_true($check($row, 'received') !== '', $name);
		pg_assert_true($check($row, 'not_sent') !== '', $name);
	}

	pg_assert_same(lang('Nothing was sent'), ws_ai_store_show('return', 'status', 'not_sent'));
	pg_assert_same(null, ws_ai_store_show('return', 'status', 'closed'));
}

// The screen's forms carry the token and the status, and its POST passes the
// status on.
function test_returns_taken_up_screen()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_contains('name="action" value="not_sent"', $screen);
	pg_assert_contains("pg_return_not_sent(\$return_id, array('status_was' => \$shown))", $screen);
	pg_assert_true(strpos($screen, 'validate_ecommerce_access($user);') < strpos($screen, 'pg_return_not_sent('));
	pg_assert_true(strpos($screen, 'validate_token_field();') < strpos($screen, 'pg_return_not_sent('));
}
