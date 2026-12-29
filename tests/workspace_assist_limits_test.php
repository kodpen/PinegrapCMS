<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Limits and approval tab of the flow box "Complete with an
 * assistant": the limits kept as the box's settings with their defaults
 * and bounds, a box saved before the tab, the stop of each limit, the
 * token budget, the hours changes may be applied and the gate's line
 * eight, Skip this time and Queue this run, the live card and the quiet
 * card. Read from the source where a function runs a query.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_assist_limits_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

function test_workspace_assist_limits_saved_before()
{
	// A box saved before the tab runs with the limits it ran with.
	$old = ws_step_assist_normalize(array('assistant' => 'ai', 'mode' => 'single', 'instruction' => 'x', 'channel_id' => 3));

	pg_assert_same(WS_ASSIST_CHANGES_DEFAULT, $old['changes_max']);
	pg_assert_same(WS_ASSIST_TIME, $old['time']);
	pg_assert_same(WS_ASSIST_STEPS_SINGLE, $old['steps']);
	pg_assert_same(WS_ASSIST_STEPS_RECORD, ws_step_assist_normalize(array('mode' => 'list'))['steps'], 'a list\'s turns are a record\'s');
	pg_assert_same(array('kind' => 'none', 'value' => 0), $old['tokens'], 'no budget of its own');
	pg_assert_same('skip', $old['overlap'], 'a run behind an open job starts none, as before');
	pg_assert_true(ws_step_assist_hours_open($old['hours'], strtotime('2026-12-12 03:17')), 'every day, all day');
	pg_assert_true($old['live']);
	pg_assert_false($old['quiet_nothing']);
	pg_assert_same(3, $old['channel_id'], 'Report to keeps its key');

	// A job written before the tab keeps no new key: the card reads it live.
	pg_assert_contains("!array_key_exists('live', \$config)", workspace_assist_limits_test_source('ws_assist_card_live'));
	pg_assert_contains("array_key_exists('live', \$config) && empty(\$config['live'])", workspace_assist_limits_test_source('ws_assist_card_data'));
}

function test_workspace_assist_limits_bounds()
{
	$high = ws_step_assist_normalize(array('changes_max' => 9999, 'time' => 999999, 'steps' => 99, 'per_run' => 999, 'closes_in' => 9999));

	pg_assert_same(WS_ASSIST_CHANGES_MAX, $high['changes_max']);
	pg_assert_same(WS_ASSIST_TIME_MAX, $high['time']);
	pg_assert_same(WS_ASSIST_STEPS_SINGLE, $high['steps']);
	pg_assert_same(WS_ASSIST_RECORDS_MAX, $high['per_run']);
	pg_assert_same(WS_ASSIST_CLOSES_MAX, $high['closes_in']);

	$low = ws_step_assist_normalize(array('changes_max' => 0, 'time' => 5, 'steps' => 1));

	pg_assert_same(1, $low['changes_max']);
	pg_assert_same(WS_ASSIST_TIME_MIN, $low['time']);
	pg_assert_same(2, $low['steps']);
	pg_assert_same(7, ws_step_assist_normalize(array('changes_max' => '7'))['changes_max'], 'digits as kept by the canvas');
	pg_assert_same(WS_ASSIST_CHANGES_DEFAULT, ws_step_assist_normalize(array('changes_max' => true))['changes_max'], 'a wrong type is the default');
	pg_assert_same('queue', ws_step_assist_normalize(array('overlap' => 'queue'))['overlap']);
	pg_assert_same('skip', ws_step_assist_normalize(array('overlap' => 'wait'))['overlap']);
	pg_assert_false(ws_step_assist_normalize(array('live' => false))['live']);
	pg_assert_true(ws_step_assist_normalize(array('quiet_nothing' => true))['quiet_nothing']);
}

function test_workspace_assist_limits_tokens()
{
	pg_assert_same(array('kind' => 'share', 'value' => 30), ws_step_assist_tokens_normalize(array('kind' => 'share', 'value' => '30')));
	pg_assert_same(array('kind' => 'share', 'value' => 100), ws_step_assist_tokens_normalize(array('kind' => 'share', 'value' => 400)));
	pg_assert_same(array('kind' => 'number', 'value' => WS_ASSIST_TOKENS_MAX), ws_step_assist_tokens_normalize(array('kind' => 'number', 'value' => WS_ASSIST_TOKENS_MAX + 5)));
	pg_assert_same(array('kind' => 'none', 'value' => 0), ws_step_assist_tokens_normalize(array('kind' => 'share', 'value' => 0)));
	pg_assert_same(array('kind' => 'none', 'value' => 0), ws_step_assist_tokens_normalize(array('kind' => 'all', 'value' => 5)));
	pg_assert_same(array('kind' => 'none', 'value' => 0), ws_step_assist_tokens_normalize('30%'));

	$quota = array('enabled' => true, 'limit' => 100000, 'used' => 0);
	$share = array('kind' => 'share', 'value' => 30);
	$number = array('kind' => 'number', 'value' => 5000);

	pg_assert_same(30000, ws_step_assist_tokens_budget($share, 'ai', $quota), 'a share of Pinegrap AI\'s day');
	pg_assert_same(0, ws_step_assist_tokens_budget($share, 'ai', array('enabled' => false, 'limit' => 100000)), 'no allowance, no share');
	pg_assert_same(0, ws_step_assist_tokens_budget($share, 'ai', null));
	pg_assert_same(5000, ws_step_assist_tokens_budget($number, 'ai', $quota), 'a number holds Pinegrap AI too');
	pg_assert_same(0, ws_step_assist_tokens_budget(array('kind' => 'none', 'value' => 0), 'ai', $quota), 'a box without a budget has none');
	pg_assert_same(5000, ws_step_assist_tokens_budget($number, 'model:4', null), 'a number for another assistant');
	pg_assert_same(0, ws_step_assist_tokens_budget($share, 'model:4', $quota));
	pg_assert_same(0, ws_step_assist_tokens_budget(array('kind' => 'none', 'value' => 0), 'model:4', null));

	// Fixed as the job is written, read between records.
	pg_assert_contains("'token_budget' => ws_step_assist_tokens_budget(", workspace_assist_limits_test_source('ws_assist_job_start'));
	pg_assert_contains("(int) (\$config['token_budget'] ?? 0)", workspace_assist_limits_test_source('ws_assist_job_advance'));
}

function test_workspace_assist_limits_each_stop()
{
	// Records a run: the first per_run after the cursor.
	pg_assert_contains('(int) $config[\'per_run\']', workspace_assist_limits_test_source('ws_assist_list_start'));

	// Longest time, Most changes, Token budget, in that order.
	pg_assert_same('time', ws_assist_advance_verdict(3, false, 600, 600, 0, 20, 0, 0));
	pg_assert_same('changes', ws_assist_advance_verdict(3, false, 10, 600, 5, 5, 0, 0));
	pg_assert_same('budget', ws_assist_advance_verdict(3, false, 10, 600, 1, 5, 3000, 3000));
	pg_assert_same('next', ws_assist_advance_verdict(3, false, 10, 600, 1, 5, 2999, 3000));
	pg_assert_same('next', ws_assist_advance_verdict(3, false, 10, 600, 1, 5, 99999, 0), 'no budget of its own');
	pg_assert_same('end', ws_assist_advance_verdict(0, false, 10, 600, 1, 5, 99999, 1));
	pg_assert_contains("array('time', 'changes', 'budget', 'tokens')", workspace_assist_limits_test_source('ws_assist_job_advance'));

	// Each stop is named on the card and in the record.
	pg_assert_same(lang('The job reached its token budget.'), ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => array('why' => 'budget')))));
	pg_assert_same(lang('The job reached its limit of changes.'), ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => array('why' => 'changes')))));
	pg_assert_same(lang('The job\'s time ran out.'), ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => array('why' => 'time')))));
	pg_assert_same('partial', ws_assist_outcome(array('applied' => 0, 'questions' => 0, 'proposed' => 2, 'stopped' => true)), 'left unfinished');

	// The longest time is the box's: the hourly look reads it from the job.
	$job = array('status' => 'running', 'started_at' => 1000, 'decide_until' => 0, 'config' => json_encode(array('time' => 120)));
	pg_assert_same('wait', ws_assist_recheck_verdict($job, array('status' => 'running'), 1100));
	pg_assert_same('time', ws_assist_recheck_verdict($job, array('status' => 'running'), 1120));

	// Turns: the box's, at most twelve.
	pg_assert_contains("min(WS_ASSIST_STEPS_SINGLE, (int) (\$config['steps']", workspace_assist_limits_test_source('ws_assist_turns'));
}

function test_workspace_assist_limits_site_day()
{
	// The site's changes a day count across every box.
	pg_assert_same(20, ws_assist_changes_cap_of(20, 0, 200));
	pg_assert_same(5, ws_assist_changes_cap_of(20, 2, 3), 'what it proposed and what the day has left');
	pg_assert_same(2, ws_assist_changes_cap_of(20, 2, 0), 'the day is spent: nothing more');
	pg_assert_same(2, ws_assist_changes_cap_of(20, 2, -4));
	pg_assert_same(0, ws_assist_changes_cap_of(20, 0, 0));
	pg_assert_contains('ws_assist_changes_day_sql(', workspace_assist_limits_test_source('ws_assist_changes_day_left'));
	pg_assert_contains('ws_assist_changes_cap(', workspace_assist_limits_test_source('ws_assist_start'));
	pg_assert_contains('ws_assist_changes_cap(', workspace_assist_limits_test_source('ws_assist_job_advance'));
}

// The site's day and the box's own limit are told apart, in one sentence each.
function test_workspace_assist_limits_site_day_is_named()
{
	pg_assert_same(array('of' => 'day', 'day' => 200), ws_assist_changes_stop(20, 3, 200), 'the day left it less than its box allows');
	pg_assert_same(array(), ws_assist_changes_stop(20, 20, 200), 'the box\'s own limit');
	pg_assert_same(array(), ws_assist_changes_stop(20, 0, 0), 'none is ever allowed, so nothing goes on tomorrow');

	$said = function ($values) {
		return ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => array('why' => 'changes') + $values)));
	};
	$day = ws_assist_day_used_said(1234);
	pg_assert_same($day, $said(array('of' => 'day', 'day' => 1234)));
	pg_assert_contains(ws_assist_card_number(1234), $day, 'the figure of the setting');
	pg_assert_same(lang('The job reached its limit of changes.'), $said(array()));

	// Whatever met the limit, the log tells the two apart.
	pg_assert_contains('ws_assist_changes_stop_now(', workspace_assist_limits_test_source('ws_assist_log'));
}

function test_workspace_assist_limits_site_day_skips_trials()
{
	// A trial writes nothing, so its kept proposals use none of the day.
	$sql = ws_assist_changes_day_sql(1765152000);
	pg_assert_contains('FROM ws_ai_changes', $sql);
	pg_assert_contains('LEFT JOIN ws_assist_jobs j ON j.id = c.assist_job_id', $sql, 'one query: the job is joined, not read per row');
	pg_assert_contains('c.assist_job_id > 0', $sql);
	pg_assert_contains('COALESCE(j.trial, 0) = 0', $sql, 'trial jobs are not counted; a deleted job still is');
	pg_assert_contains("c.created_at >= '1765152000'", $sql, 'since midnight');
	pg_assert_contains("c.created_at >= '0'", ws_assist_changes_day_sql('x'), 'the time is a number');
}

function test_workspace_assist_limits_hours()
{
	$monday = strtotime('2026-12-07 10:00');
	$weekdays = array('days' => array(1, 2, 3, 4, 5), 'from' => '08:00', 'to' => '19:00');

	pg_assert_same('1', date('N', $monday), 'a Monday');
	pg_assert_true(ws_step_assist_hours_open($weekdays, $monday));
	pg_assert_false(ws_step_assist_hours_open($weekdays, strtotime('2026-12-07 07:59')), 'before the window');
	pg_assert_false(ws_step_assist_hours_open($weekdays, strtotime('2026-12-07 19:00')), 'its end is outside');
	pg_assert_false(ws_step_assist_hours_open($weekdays, strtotime('2026-12-12 10:00')), 'a Saturday');

	// Over midnight: the window belongs to the day it starts on.
	$nights = array('days' => array(5), 'from' => '22:00', 'to' => '06:00');
	pg_assert_true(ws_step_assist_hours_open($nights, strtotime('2026-12-11 23:00')), 'Friday night');
	pg_assert_true(ws_step_assist_hours_open($nights, strtotime('2026-12-12 05:59')), 'Saturday morning, Friday\'s window');
	pg_assert_false(ws_step_assist_hours_open($nights, strtotime('2026-12-12 23:00')), 'Saturday night');
	pg_assert_false(ws_step_assist_hours_open($nights, strtotime('2026-12-11 05:00')), 'Friday morning is Thursday\'s');

	// Kept shapes.
	pg_assert_same(array('days' => array(1, 3), 'from' => '00:00', 'to' => '08:30'), ws_step_assist_hours_normalize(array('days' => array('3', 1, 9, 3, 'x'), 'from' => '24:00', 'to' => '08:30')));
	pg_assert_same(array(), ws_step_assist_hours_normalize(array('days' => array()))['days'], 'no day: never applied at once');
	pg_assert_false(ws_step_assist_hours_open(array('days' => array()), $monday));
}

function test_workspace_assist_limits_gate_line_eight()
{
	$facts = array('may_read' => true, 'may_change' => true, 'never' => false, 'kind_level' => 'apply', 'action_level' => 'apply',
		'inside' => true, 'ceiling' => 'apply', 'action' => 'update', 'tier' => WS_TIER_REVERSIBLE, 'tier3_box' => false, 'tier3_site' => false);

	pg_assert_same('apply', ws_assist_gate_answer($facts), 'no hours given: open');
	pg_assert_same('apply', ws_assist_gate_answer($facts + array('hours_open' => true)));
	pg_assert_same('propose', ws_assist_gate_answer($facts + array('hours_open' => false)), 'outside the hours it waits as a proposal');
	pg_assert_same('read', ws_assist_gate_answer(array('action_level' => 'read') + $facts + array('hours_open' => false)), 'it only lowers');
	pg_assert_same('read', ws_assist_gate_answer(array('action' => 'read') + $facts + array('hours_open' => false)), 'a read is never held');
	pg_assert_contains("'hours_open'   => !\$change || ws_step_assist_hours_open(\$config['hours'], time())", workspace_assist_limits_test_source('ws_assist_gate'));
}

function test_workspace_assist_limits_overlap()
{
	$start = workspace_assist_limits_test_source('ws_assist_job_start');

	pg_assert_contains("if (\$busy && (\$config['overlap'] !== 'queue'))", $start, 'Skip this time ends on nothing to do');
	pg_assert_true(strpos($start, 'ws_assist_busy_settlement()') < strpos($start, 'INSERT INTO ws_assist_jobs'), 'and writes no job');
	pg_assert_contains("\$busy ? 'queued' : 'running'", $start, 'Queue this run writes a queued job');
	pg_assert_contains("\$busy ? 0 : \$now", $start, 'whose time starts when it begins');
	pg_assert_true(strpos($start, "ws_assist_log(\$job_id, 'queued')") < strpos($start, 'ws_assist_job_begin('), 'with no card until then');

	$next = workspace_assist_limits_test_source('ws_assist_queue_next');
	pg_assert_contains('ws_assist_job_holds_box(', $next, 'only once the box is free');
	pg_assert_contains("ORDER BY j.id", $next, 'the oldest first');
	pg_assert_contains("AND status = 'queued'\");", $next, 'claimed once');
	pg_assert_contains('continue;', $next, 'one that cannot begin lets the next go');

	pg_assert_contains('ws_assist_queue_next(', workspace_assist_limits_test_source('ws_assist_job_settle'), 'a job that ends frees the box');
	pg_assert_contains('ws_assist_queue_next(', workspace_assist_limits_test_source('ws_assist_jobs_end_with_run'), 'so does a cancelled run');
	pg_assert_contains('ws_assist_queue_next(', workspace_assist_limits_test_source('ws_assist_recheck'), 'and the hourly look');
	pg_assert_contains("if ((string) \$job['status'] === 'queued') {\n        return false;", workspace_assist_limits_test_source('ws_assist_job_settle'), 'a queued job is not settled');
	pg_assert_contains("case 'queued':", workspace_assist_limits_test_source('ws_assist_record_sentence'), 'the record names the wait');
}

function test_workspace_assist_limits_report()
{
	// Show progress live: off, a record read does not redraw the card.
	pg_assert_contains("in_array((string) \$kind, array('record_read', 'skipped', 'memory_read', 'looked'), true)", workspace_assist_limits_test_source('ws_assist_log'));
	pg_assert_contains('if ($progress && !ws_assist_card_live($job_id))', workspace_assist_limits_test_source('ws_assist_card_touch'));

	$job = array('id' => 4, 'status' => 'running', 'mode' => 'list', 'outcome' => '', 'config' => json_encode(array('live' => false)));
	$items = array(array('id' => 1, 'record_type' => 'form', 'record_id' => 9, 'status' => 'running', 'title' => 'Post', 'note' => '', 'question' => ''),
		array('id' => 2, 'record_type' => 'form', 'record_id' => 10, 'status' => 'queued', 'title' => 'Next', 'note' => '', 'question' => ''));
	$card = ws_assist_card_data($job, $items, array(), array(), array('sees' => array('form' => true), 'may_stop' => true), 0);
	pg_assert_same(null, $card['progress'], 'no bar');
	pg_assert_same(lang('The assistant is at work on the job.'), $card['line']);
	pg_assert_true($card['foot']['stop'], 'Stop stays');

	$job['config'] = json_encode(array());
	pg_assert_same(1, ws_assist_card_data($job, $items, array(), array(), array('sees' => array('form' => true)), 0)['progress']['done'] + 1, 'a job of before shows its bar');

	// No card when there is nothing to do: a quiet list posts after it finds a record;
	// a job that ended on nothing takes its card away.
	pg_assert_contains("if ((\$outcome === 'nothing') && !empty(ws_assist_job_settings(\$job)['quiet_nothing'])", workspace_assist_limits_test_source('ws_assist_job_settle'));
	pg_assert_contains('&& (ws_assist_card_unsaved(', workspace_assist_limits_test_source('ws_assist_job_settle'), 'a card that says why a made file was not saved stays');
	pg_assert_contains('deleted_at', workspace_assist_limits_test_source('ws_assist_card_remove'));
}
