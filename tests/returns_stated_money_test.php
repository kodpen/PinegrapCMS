<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a return opened from a buyer's statement of withdrawal: it came in
 * time when the statement did, and its money is due on the statement's day,
 * which may wait until the goods are back or sent (includes/fn/returns.php,
 * includes/fn/withdrawal_staff.php). The stories run over SQLite in
 * tests/helpers/withdrawal_money_run.php.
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

function _withdrawal_money_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/withdrawal_money_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_returns_stated_money_day_cases()
{
	// status, sent, received, not wanted => the day, whether it may wait
	$cases = array(
		'nothing sent'                    => array('approved', '', '', '', '2026-12-24', true),
		'not approved yet'                => array('requested', '', '', '', '2026-12-24', true),
		'sent before the day'             => array('shipped', '2026-12-12', '', '', '2026-12-24', false),
		'sent on the day'                 => array('shipped', '2026-12-24', '', '', '2026-12-24', false),
		'sent the day after'              => array('shipped', '2026-12-25', '', '', '2026-12-25', false),
		'sent long after'                 => array('shipped', '2027-01-20', '', '', '2027-01-20', false),
		'sent before it, received after'  => array('received', '2026-12-20', '2026-12-28', '', '2026-12-24', false),
		'sent after it, received later'   => array('received', '2026-12-26', '2026-12-30', '', '2026-12-26', false),
		'received, sending never told'    => array('received', '', '2026-12-29', '', '2026-12-29', false),
		'not wanted, before the day'      => array('approved', '', '', '2026-12-11', '2026-12-24', false),
		'not wanted, after the day'       => array('approved', '', '', '2026-12-27', '2026-12-27', false),
		'paid'                            => array('refunded', '2026-12-12', '2026-12-14', '', '', false),
		'rejected'                        => array('rejected', '', '', '', '', false),
		'closed'                          => array('closed', '', '', '', '', false),
	);
	$at = function ($day) { return ($day === '') ? '0' : (string) strtotime($day . ' 15:00:00'); };

	foreach ($cases as $name => $case) {
		$return = array('status' => $case[0], 'shipped_at' => $at($case[1]), 'received_at' => $at($case[2]), 'goods_waived_at' => (int) $at($case[3]), 'withdrawal_id' => '4', 'stated_at' => strtotime('2026-12-10 09:00:00'));
		pg_assert_same($case[4], pg_return_refund_due($return, 'complete', 1000), $name);
		pg_assert_same($case[5], pg_return_refund_waits($return), $name . ', may wait');
		pg_assert_same('', pg_return_refund_due($return, 'cancelled', 1000), $name . ', the order cancelled');
		pg_assert_same('', pg_return_refund_due($return, 'complete', 0), $name . ', no money taken');
		pg_assert_same($case[5] ? '' : $case[4], pg_return_present($return + array('id' => 1, 'requested_at' => 0, 'reason' => '', 'carrier' => '', 'carrier_code' => '', 'tracking_number' => '', 'customer_note' => '', 'decision_note' => ''), true, null)['refund_deadline'], $name . ', the buyer is told no day that may wait');
	}

	$own = array('status' => 'shipped', 'shipped_at' => $at('2026-12-12'), 'received_at' => '0', 'withdrawal_id' => '0');
	pg_assert_same('2026-12-26', pg_return_refund_due($own, 'complete', 1000), 'a return of its own: 14 days after the parcel');
	pg_assert_same('2026-12-26', pg_return_refund_due(array('withdrawal_id' => '4', 'stated_at' => 0) + $own, 'complete', 1000), 'its statement is gone');
	pg_assert_same('', pg_return_refund_due(array('status' => 'approved', 'goods_waived_at' => 0) + $own, 'complete', 1000), 'nothing sent of a return of its own');
}

function test_returns_stated_period_cases()
{
	$recorded = pg_return_window(array('delivered' => '2026-12-01'), '2026-12-27');
	$estimated = pg_return_window(array('ship_date' => '2026-12-01'), '2026-12-27');
	$in_time = array('until' => '', 'estimated' => false, 'late' => false);
	$late = array('until' => '2026-12-15', 'estimated' => false, 'late' => true);

	// window, asked on, statement => in time, estimated
	$cases = array(
		'estimated, after it, stated in time' => array($estimated, '2026-12-27', $in_time, true, true),
		'estimated, after it, no statement'   => array($estimated, '2026-12-27', null, false, true),
		'recorded, stated before the return was opened' => array($recorded, '2026-12-27', $in_time, true, false),
		'recorded, stated late'               => array($recorded, '2026-12-27', $late, false, false),
		'recorded, no statement'              => array($recorded, '2026-12-27', null, false, false),
		'recorded, on the last day'           => array($recorded, '2026-12-15', null, true, false),
	);

	foreach ($cases as $name => $case) {
		$timing = pg_return_timing($case[0], $case[1], $case[2]);
		pg_assert_same(array($case[3], $case[4]), array($timing['in_time'], $timing['estimated']), $name);
	}

	pg_assert_same(array(false, true, null, null), _withdrawal_money_run()['period'], 'no arrival recorded; one recorded; the order cancelled; no statement');
}

function test_returns_stated_money_day_by_day()
{
	$run = _withdrawal_money_run();

	pg_assert_same(array(
		'10' => array('12-24', true, '12-24', array()), '22' => array('12-24', true, '12-24', array()), '27' => array('12-24', true, '12-24', array()),
		'28' => array('12-28', false, '12-28', array('refund_due')), '29' => array('12-28', false, '12-28', array('refund_overdue')), '30' => array('12-28', false, '12-28', array()),
		'31' => array('', false, '', array()),
	), $run['late goods'], 'no bell while the shop may wait, then due the day the goods left');
	pg_assert_same(array(
		'12' => array('12-24', false, '12-24', array()), '21' => array('12-24', false, '12-24', array('refund_due')), '24' => array('12-24', false, '12-24', array()), '25' => array('12-24', false, '12-24', array('refund_overdue')),
	), $run['early goods'], 'the statement\'s day, not 14 days after the parcel');
	pg_assert_same(array(array('', false, null, array()), array('12-26', false, null, array())), $run['own']);
	pg_assert_same(array(array('12-24', true, '12-24', array()), array('12-19', false, '12-19', array())), $run['two statements'], 'each return has its own statement\'s day');
}

function test_returns_stated_money_of_a_statement()
{
	$run = _withdrawal_money_run();

	pg_assert_same(array(array('day' => '2026-12-24', 'waits' => true), array('day' => '2026-12-24', 'waits' => false), array('day' => '2026-12-24', 'waits' => false), array('day' => '', 'waits' => false)), $run['part answered']);
	pg_assert_same($run['queries'][0], $run['queries'][1], 'as many for two statements as for one');
	pg_assert_same(array(1, 0, 1), array_slice($run['queries'], 2), 'one query for a list, none without a statement, none a row');
}

// Each reader takes the day, whether it waits and the verdict from the same
// functions, and the lists read the statements before their rows.
function test_returns_stated_readers()
{
	$source = function ($file) { return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file); };

	foreach (array('view_return.php', 'view_returns.php', 'includes/api/resources/orders.php', 'includes/fn/withdrawal_staff.php') as $file) {
		pg_assert_contains('pg_return_refund_waits($', $source($file), $file);
	}

	foreach (array('includes/api/resources/returns.php', 'includes/workspace/record_ai_site.php') as $file) {
		pg_assert_contains('pg_return_rows_stated(pg_return_rows_waived(', $source($file), $file);
	}

	foreach (array('pg_return_load', 'pg_returns_of_order', 'pg_returns_panel_rows', 'pg_return_remind_refunds') as $name) {
		pg_assert_contains('pg_return_rows_stated(', pg_test_function_source($name), $name);
	}

	foreach (array('view_return.php', 'add_return.php') as $file) {
		pg_assert_contains("\$timing['estimated'] ? lang('after the return period (estimated)')", $source($file), $file);
	}
}
