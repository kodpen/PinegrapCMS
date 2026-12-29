<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for another rhythm that the Site keeper proposes for a duty of its
 * own (includes/workspace/site_keeper_rhythm.php): what may be asked, what
 * the card says it costs, whose press sets it, and that nothing sets it by
 * itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/site_keeper_notebook_run.php');

/**
 * The notebook's run with the rhythm's file; duty_of() is a duty as the plan
 * keeps it, record() the flow 11 with it, sent() what a call asks for.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_rhythm_test_run($script)
{
	return site_keeper_notebook_run(<<<'PHP'
function pg_format_number($number, $decimals = 0) { return number_format($number, $decimals, '.', ','); }
function ws_change_viewer_for_id($id) { return $GLOBALS['people'][$id] ?? array('id' => 0, 'role' => 3); }
$people = array(1 => $admin, 2 => $manager);
require_once $pg_dir . '/includes/workspace/site_keeper_rhythm.php';
ws_keeper_rhythm_load();
function duty_of($set = array()) { return ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(duty('stock', $set))))['duties'][0]; }
function record($set = array()) { $duty = duty_of($set); return array('id' => 11, '__duty' => $duty, '__duty_name' => $duty['name'], '__rhythm' => array('wakes' => $duty['wakes'], 'of' => ws_keeper_rhythm_mark($duty))); }
function sent($rhythm, $set = array()) { $sent = ws_keeper_rhythm_sent(record($set), array('rhythm' => $rhythm)); return ($sent['error'] !== '') ? 'refused' : $sent['fields']['rhythm']['wakes']; }
PHP
		. "\n" . $script);
}

function test_site_keeper_rhythm_is_only_what_was_asked()
{
	$out = site_keeper_rhythm_test_run(<<<'PHP'
$out['weekly'] = sent(array('repeat' => 'weekly', 'days' => array(1, 4)));
$out['text'] = sent('{"repeat":"daily","time":"07:30"}');
$out['bad'] = array_map('sent', array(array(), array('repeat' => 'yearly'), array('repeat' => 'weekly'), array('repeat' => 'weekly', 'days' => array(1, 9)), array('repeat' => 'monthly'), array('repeat' => 'monthly', 'day' => 40),
	array('repeat' => 'daily', 'time' => '25:00'), array('repeat' => 'minutes', 'every' => 1), array('type' => 'event', 'event' => 'order_new')));
$gone = ws_keeper_rhythm_sent(array('__duty' => null), array('rhythm' => array('repeat' => 'daily')));
$out['gone'] = $gone['error'];
$out['value'] = array(ws_keeper_rhythm_value(array('wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'time' => '08:00')), 'of' => 'x')) !== null, ws_keeper_rhythm_value(array('wakes' => array(), 'of' => 'x')), ws_keeper_rhythm_value('daily'));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('type' => 'at', 'repeat' => 'weekly', 'every' => 1, 'time' => '08:00', 'days' => array(1, 4))), $out['weekly'], 'the hour left out is the one it has');
	pg_assert_same('07:30', $out['text'][0]['time']);
	pg_assert_same(array_fill(0, 9, 'refused'), $out['bad'], 'nothing is put in for a part that is missing or wrong');
	pg_assert_same('The Site keeper no longer has this duty.', $out['gone']);
	pg_assert_same(array(true, null, null), $out['value']);
}

function test_site_keeper_rhythm_mark_moves_with_the_duty_and_not_with_its_rhythm()
{
	$out = site_keeper_rhythm_test_run(<<<'PHP'
$mark = ws_keeper_rhythm_mark(duty_of());
$out['rhythm'] = ws_keeper_rhythm_mark(duty_of(array('wakes' => array(array('type' => 'at', 'repeat' => 'hourly'))))) === $mark;
$out['words'] = ws_keeper_rhythm_mark(duty_of(array('text' => 'Another thing to do.'))) === $mark;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('rhythm' => true, 'words' => false), $out);
}

function test_site_keeper_rhythm_card_says_the_cost_of_both()
{
	$out = site_keeper_rhythm_test_run(<<<'PHP'
$plan = ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(duty('stock'))));
$daily = ws_keeper_rhythm_cost($plan, 'stock', $plan['duties'][0]['wakes'], 0);
$hourly = ws_keeper_rhythm_cost($plan, 'stock', array(ws_keeper_wake(array('type' => 'at', 'repeat' => 'hourly', 'every' => 1, 'time' => ''))), 0);
$out['times'] = $hourly['most'] / $daily['most'];
$out['month'] = $hourly['month'] > $daily['month'];
$out['daily'] = ws_keeper_rhythm_show('keeper_rhythm', 'cost', array('least' => 5000, 'most' => 5000, 'month' => 150000, 'fits' => true));
$out['ends'] = ws_keeper_rhythm_show('keeper_rhythm', 'cost', array('least' => 0, 'most' => 5000, 'month' => 150000, 'fits' => true));
$out['other'] = ws_keeper_rhythm_show('page', 'cost', 5);
$fields = array(array('name' => 'rhythm', 'from' => 'Every day 08:00', 'to' => 'Every hour'), array('name' => 'cost', 'from' => 'a', 'to' => 'b'));
$out['told'] = array(ws_keeper_rhythm_told(array('fields' => $fields)), ws_keeper_rhythm_told(array('fields' => $fields, 'hidden' => true)), ws_keeper_rhythm_told(array()));
$over = array(array('name' => 'cost', 'to' => array('fits' => false)));
$out['outside'] = ws_keeper_rhythm_warning(array('snapshot' => '{"outside":1}'), array());
$out['over'] = ws_keeper_rhythm_warning(array('snapshot' => null), $over);
$out['none'] = ws_keeper_rhythm_warning(array('snapshot' => null), array(array('name' => 'cost', 'to' => array('fits' => true))));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(24, (int) $out['times']);
	pg_assert_true($out['month']);
	pg_assert_same('Up to 5,000 tokens on a day it wakes, about 150,000 a month', $out['daily']);
	pg_assert_same('0 tokens a day when it finds nothing, up to 5,000 when it does; at most about 150,000 a month', $out['ends']);
	pg_assert_same(null, $out['other']);
	pg_assert_same(array('Every day 08:00 → Every hour · b', '', ''), $out['told'], 'the row of the work card');
	pg_assert_contains('words from outside the team', $out['outside']);
	pg_assert_contains('share of the day', $out['over']);
	pg_assert_same('', $out['none']);
}

function test_site_keeper_rhythm_is_written_for_the_administrator_who_pressed()
{
	$out = site_keeper_rhythm_test_run(<<<'PHP'
$keeper = array('id' => PG_SITE_KEEPER_ID, 'role' => 0, 'member' => true);
$only = 'Only an administrator sets up or changes the Site keeper.';
$write = function ($viewer, $by) use ($only) { ws_keeper_rhythm_pressed($by); return ws_change_write_keeper_rhythm($viewer, 'update', array('id' => 11), array())['error'] === $only; };
$out['nobody pressed'] = $write($keeper, 0);
$out['a manager pressed'] = $write($keeper, 2);
$out['an administrator pressed'] = $write($keeper, 1);
$out['a manager asked'] = $write($manager, 1);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('nobody pressed' => true, 'a manager pressed' => true, 'an administrator pressed' => false, 'a manager asked' => true), $out);

	$decide = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders.php');
	pg_assert_contains('ws_keeper_rhythm_pressed((int) $by);', $decide);
	pg_assert_contains('ws_keeper_rhythm_pressed(0);', $decide, 'nobody pressed what comes after');
}

function test_site_keeper_rhythm_reason_may_stand_on_a_card()
{
	$out = site_keeper_rhythm_test_run(<<<'PHP'
function refused($args) { return ws_keeper_rhythm_call_refused(ws_assist_job(job('orders')), $args + array('type' => 'keeper_rhythm')) !== ''; }
$out['good'] = refused(array('reason' => 'Two of the last fourteen runs found a late order.'));
$out['none'] = refused(array());
$out['long'] = refused(array('reason' => str_repeat('late ', 100)));
$out['address'] = refused(array('reason' => 'Write to jo.doe@shop-mail.de about it.'));
$out['chain'] = refused(array('type' => 'task', 'chain' => array(array('type' => 'keeper_rhythm'))));
$out['other'] = refused(array('type' => 'page'));
$out['person'] = ws_keeper_rhythm_args(ws_assist_job(job('orders', array(), array('actor_id' => 5))), array('repeat' => 'daily'));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_true(isset($out['person']['error']), 'a person\'s job proposes none');
	unset($out['person']);
	pg_assert_same(array('good' => false, 'none' => true, 'long' => true, 'address' => true, 'chain' => true, 'other' => false), $out);
}
