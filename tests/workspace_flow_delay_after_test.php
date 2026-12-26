<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a delay box that waits until a time after a date
 * (includes/workspace/flow_runs.php): its side setting, the moment it waits
 * until with a time of day and over a clock change, a moment that has
 * passed, no date, the longest wait, and a box kept before the setting.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');

// A box's moment, with the site's zone set for the call.
function ws_flow_delay_after_test_date($zone, $now, $at, $amount, $unit, $time = '', $side = 'after')
{
	$saved = date_default_timezone_get();
	date_default_timezone_set($zone);
	$date = ws_flow_delay_until_date(array('mode' => 'until', 'side' => $side, 'at' => $at, 'amount' => $amount, 'unit' => $unit, 'time' => $time), $at, $now);
	date_default_timezone_set($saved);

	return $date;
}

function test_workspace_flow_delay_after_config()
{
	$old = ws_flow_config_normalize('delay', array('mode' => 'until', 'at' => '{{trigger.end_at}}', 'amount' => 1, 'unit' => 'days', 'time' => '', 'passed' => 'go'));

	pg_assert_same('before', $old['side'], 'a box kept without the setting counts back, as before');
	pg_assert_same('after', ws_flow_config_normalize('delay', array('side' => 'after') + $old)['side']);
	pg_assert_same('before', ws_flow_config_normalize('delay', array('side' => 'later') + $old)['side'], 'an unknown side counts back');
	pg_assert_same('before', ws_flow_config_normalize('delay', array('side' => array('after')) + $old)['side'], 'no text');
	pg_assert_same(array('before', 'after'), ws_flow_setting_values()['delay.side'] ?? null, 'the catalogue names the sides');
	pg_assert_same(ws_flow_graph_normalize(array('nodes' => array(array('id' => 'w', 'kind' => 'delay', 'config' => array('amount' => 1, 'unit' => 'days'))))),
		ws_flow_graph_normalize(ws_flow_graph_normalize(array('nodes' => array(array('id' => 'w', 'kind' => 'delay', 'config' => array('amount' => 1, 'unit' => 'days')))))),
		'a flow kept before the setting is not shown as changed');
}

function test_workspace_flow_delay_after_moment()
{
	$now = gmmktime(12, 0, 0, 11, 6, 2026);
	$after = function ($at, $amount, $unit, $time = '') use ($now) {
		return ws_flow_delay_after_test_date('UTC', $now, $at, $amount, $unit, $time);
	};

	pg_assert_same(gmmktime(11, 0, 0, 11, 20, 2026), $after('2026-11-20T09:00:00Z', 2, 'hours')['until'], 'two hours after it');
	pg_assert_same(gmmktime(9, 30, 0, 11, 20, 2026), $after('2026-11-20T09:00:00Z', 30, 'minutes')['until']);
	pg_assert_same(gmmktime(9, 0, 0, 11, 21, 2026), $after('2026-11-20T09:00:00Z', 1, 'days')['until'], 'a day after it');
	pg_assert_same(gmmktime(9, 0, 0, 11, 20, 2026), $after('2026-11-20T09:00:00Z', '', 'days')['until'], 'no length: the date itself');
	pg_assert_same(gmmktime(10, 0, 0, 11, 21, 2026), $after('2026-11-20T09:00:00Z', 1, 'days', '10:00')['until'], 'on to the time of day');
	pg_assert_same(gmmktime(10, 0, 0, 11, 7, 2026), $after('2026-11-05T23:59:59Z', 1, 'days', '10:00')['until'], 'an all-day event\'s end: the next such time');

	$past = $after('2026-11-05T09:00:00Z', 1, 'days');
	pg_assert_same(array($now, true), array($past['until'], $past['passed']), 'past with its length: passed');
	$ahead = $after('2026-11-05T15:00:00Z', 1, 'days');
	pg_assert_same(array(gmmktime(15, 0, 0, 11, 6, 2026), false), array($ahead['until'], $ahead['passed']), 'a date past, its length not: it waits');

	pg_assert_same(0, $after('', 1, 'days')['until'], 'an empty date');
	pg_assert_true($after('', 1, 'days')['error'] !== '', 'and why');
}

// A day after is the same time on the next day, over a clock change too;
// hours are exact, and a day before stays 24 hours for the flows that run.
function test_workspace_flow_delay_after_clock_change()
{
	$now = gmmktime(12, 0, 0, 3, 20, 2027);
	$end = '2027-03-27T17:00:00Z';

	pg_assert_same(gmmktime(16, 0, 0, 3, 28, 2027), ws_flow_delay_after_test_date('Europe/Berlin', $now, $end, 1, 'days')['until'], '18:00 on both days');
	pg_assert_same(gmmktime(17, 0, 0, 3, 28, 2027), ws_flow_delay_after_test_date('Europe/Berlin', $now, $end, 24, 'hours')['until'], '24 hours');
	pg_assert_same(gmmktime(16, 0, 0, 3, 27, 2027), ws_flow_delay_after_test_date('Europe/Berlin', $now, '2027-03-28T16:00:00Z', 1, 'days', '', 'before')['until'], 'a day before stays 24 hours');
	pg_assert_same(gmmktime(16, 0, 0, 3, 28, 2027), ws_flow_delay_after_test_date('Europe/Berlin', $now, $end, 1, 'days', '18:00')['until'], 'with 18:00 it does not slip a day');
}

function test_workspace_flow_delay_after_longest()
{
	$now = gmmktime(17, 0, 0, 9, 1, 2026);

	pg_assert_same(gmmktime(18, 0, 0, 11, 30, 2026), ws_flow_delay_after_test_date('Europe/Berlin', $now, '2026-09-01T17:00:00Z', 90, 'days')['until'], '90 days after an event that ends now, over the clock change');
	pg_assert_same(gmmktime(9, 0, 0, 12, 1, 2026), ws_flow_delay_after_test_date('Europe/Berlin', $now, '2026-09-01T17:00:00Z', 90, 'days', '10:00')['until'], 'and on to a time of day');
	pg_assert_same(0, ws_flow_delay_after_test_date('Europe/Berlin', $now, '2026-09-03T17:00:00Z', 90, 'days')['until'], 'further than 90 days from now');
	pg_assert_same(1, count(ws_flow_delay_problems(array('mode' => 'until', 'side' => 'after', 'at' => '{{trigger.end_at}}', 'amount' => 91, 'unit' => 'days'), 'Wait')), 'a length over 90 days');
	pg_assert_same(array(), ws_flow_delay_problems(array('mode' => 'until', 'side' => 'after', 'at' => '{{trigger.end_at}}', 'amount' => 90, 'unit' => 'days'), 'Wait'));
}

// The canvas says and asks which side of the date the time lies on.
function test_workspace_flow_delay_after_canvas()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$text = substr($js, (int) strpos($js, 'function delayText('), 1600);

	pg_assert_contains("'fl_delay_until_after'", $text, 'the box reads "1 day after ..."');
	pg_assert_contains('config.side = ', substr($js, (int) strpos($js, 'function delayFields('), 6000), 'the settings ask');

	pg_assert_contains('delayText(Object.assign({}, config, { at: valueLabel(node,', $js, 'the card names the value, not its token');

	$texts = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');

	foreach (array('fl_delay_side', 'fl_delay_side_before', 'fl_delay_side_after', 'fl_delay_after', 'fl_delay_until_after') as $key) {
		pg_assert_contains("'" . $key . "'", $texts);
	}
}
