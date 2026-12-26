<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a commission paid out before the shop moved to another base
 * currency and set back later (pg_commission_status_save()): its amount is
 * converted by every move since, once; what the record of a move keeps of the
 * ones before it (includes/fn/base_move_past.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');

function _commission_set_back_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/commission_set_back_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// $9.99 at 0.5 is 5.00 EUR (4.995 rounded), at 40 it is 200.00 TRY.
function test_commission_set_back_is_converted_by_every_move_since()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _commission_set_back_run();

	pg_assert_same(20000, $run['before both']['amount'], 'two moves, in their order, each rounded');
	pg_assert_same(array('paid', 'payable', 3000), array($run['before both']['before'], $run['before both']['status'], $run['before both']['time']));
	pg_assert_same(array(20000, 20000), array($run['sum before'], $run['sum after']), 'the totals counted it at that figure before');
	pg_assert_same(array('paid > payable 20000'), $run['before both']['said']['event'], 'the webhook names the amount now due');
	pg_assert_same(1, count($run['before both']['said']['log']));
	pg_assert_contains('ann: Commission (C1)', $run['before both']['said']['log'][0]);
	pg_assert_contains('9.99 USD', $run['before both']['said']['log'][0]);
	pg_assert_contains('200.00 TRY', $run['before both']['said']['log'][0]);

	pg_assert_same(39960, $run['between']['amount'], '9.99 EUR: the second move alone');
	pg_assert_contains('9.99 EUR', $run['between']['said']['log'][0]);
	pg_assert_same(999, $run['after both']['amount'], 'paid in today\'s base');
	pg_assert_false(isset($run['after both']['said']['log']));
	pg_assert_same(array(20000, 39960), array($run['on the second of the first']['amount'], $run['a second after the first']['amount']));
	pg_assert_same(999, $run['never moved']['amount']);
	pg_assert_false(isset($run['never moved']['said']['log']));
}

function test_commission_set_back_twice_is_converted_once()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _commission_set_back_run();

	pg_assert_same(20000, $run['paid again'][0], 'paid again: in today\'s base');
	pg_assert_same(20000, $run['paid again'][1]['amount']);

	// Any status but Paid ends what told its base.
	foreach (array('pending', 'ineligible') as $status) {
		pg_assert_same(array(20000, 20000), array($run[$status][0]['amount'], $run[$status][1]['amount']), $status);
	}

	pg_assert_same(array(999, 999), array($run['paid on the second'][0]['amount'], $run['paid on the second'][1]['amount']), 'converted by the move, then paid in its very second');
	pg_assert_same(2001, $run['paid on the second'][0]['time']);
}

function test_commission_set_back_leaves_the_others_alone()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _commission_set_back_run();

	pg_assert_same(array(999, 900, array()), array($run['paid as it was']['amount'], $run['paid as it was']['time'], $run['paid as it was']['said']), 'saved as Paid: its time still tells its base');
	pg_assert_same(999, $run['not paid']['amount'], 'the move converted it');
	pg_assert_same(array('referral', 999), array($run['referral']['error'], $run['referral']['amount']));
}

function test_commission_set_back_while_the_next_move_runs()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _commission_set_back_run();

	pg_assert_same(array('changed', 'paid', 999), array($run['next opened']['error'], $run['next opened']['status'], $run['next opened']['amount']), 'which base it is in is not settled: try again');
	pg_assert_true($run['next opened']['dropped'] > 0, 'a move whose save died is taken back');
	pg_assert_same(20000, $run['next opened']['sum'], 'read in the base that still stands');
	pg_assert_same(array(500, 500), array($run['next at work']['sum'], $run['next at work']['amount']), 'three moves');
}

// The next move replaces the record: it takes the ones before it along.
function test_base_move_past_keeps_the_moves_before()
{
	$first = array('finished' => 1010, 'done' => array('balances' => array('cards' => 2))) + pg_base_move_record('USD', 'EUR', '0.5', 1000, array());
	$second = array('finished' => 2010, 'earlier' => pg_base_move_past_kept($first, 'EUR')) + pg_base_move_record('EUR', 'TRY', '40', 2000, array());

	pg_assert_same(array(), pg_base_move_past_kept(null, 'USD'), 'the first move');
	pg_assert_same(array(), pg_base_move_past_kept($first, 'GBP'), 'the base was changed without a move since');
	pg_assert_same(array('USD', 'EUR'), array_column(pg_base_move_past_kept($second, 'TRY'), 'old'));
	pg_assert_same(array(), array_filter(array_column(pg_base_move_past_kept($second, 'TRY'), 'earlier')), 'one list, not one in the other');

	// A move given up leaves the record as it was.
	$back = pg_base_move_past_before(array('earlier' => pg_base_move_past_kept($second, 'TRY')) + pg_base_move_record('TRY', 'USD', '0.025', 3000, array()));
	pg_assert_same(array('EUR', 'TRY', 2010, 'USD'), array($back['old'], $back['new'], $back['finished'], $back['earlier'][0]['old']));
	pg_assert_same(array('cards' => 2), pg_base_move_past_before($second)['done']['balances']);
	pg_assert_same(null, pg_base_move_past_before($first));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/base_move.php');
	pg_assert_contains('pg_base_move_past_kept(', $source, 'the opening keeps them');
	pg_assert_contains('pg_base_move_past_before(', $source, 'giving up puts them back');
}

// Edit Commission says the new figure before the save and after it.
function test_edit_commission_says_what_a_set_back_makes()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_commission.php');

	pg_assert_contains('its amount becomes {var:1}', $source);
	pg_assert_contains('Its amount was converted from {var:1} to {var:2}.', $source);
}
