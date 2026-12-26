<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A scheduled action whose step completes a submitted form asks the person
 * who set it up, once, and the press does what is due then
 * (includes/workspace/scheduled_ask.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What tests/helpers/scheduled_ask_run.php answers, null where PHP cannot be
// started.
function workspace_scheduled_ask_run($events, $row = array())
{
	$lines = array();
	$code = 0;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/scheduled_ask_run.php') . ' ' . escapeshellarg(base64_encode(json_encode(array('events' => $events, 'row' => (object) $row)))) . ' 2>&1', $lines, $code);

	if (!$lines) {
		return null;
	}

	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), implode("\n", $lines));

	return $out;
}

function test_scheduled_ask_two_hours_leave_one_request()
{
	$out = workspace_scheduled_ask_run(array('hour', 'hour'));

	if ($out === null) {
		return;
	}

	pg_assert_same(1, count($out['requests']));
	pg_assert_same(1, $out['told'], 'told once');
	pg_assert_same(array('scheduled', 9, array(1)), array($out['requests'][0]['record_type'], $out['requests'][0]['record_id'], $out['requests'][0]['approvers']), 'the one who set it up is the only approver');
	pg_assert_contains('Scheduled action “Close it” proposes this change and waits for Ada', $out['requests'][0]['text']);
	pg_assert_same(array(
		'skipped: proposed the change for approval in #general',
		'skipped: its earlier request still waits for an answer, so none was added',
	), $out['runs']);
	pg_assert_same(array(), $out['written'], 'nothing is completed at its hour');
	pg_assert_same(array(true, true), $out['waits']);
}

function test_scheduled_ask_press_does_what_is_due_then()
{
	$out = workspace_scheduled_ask_run(array('hour', 'hour', 'approved by 1', 'hour'));

	if ($out === null) {
		return;
	}

	pg_assert_same(array('change, approved'), $out['written'], 'written once, by the press');
	pg_assert_same('done: changed', $out['runs'][2]);
	pg_assert_same(array(true, true, false, true), $out['waits'], 'a later hour asks anew');
	pg_assert_same(2, count($out['requests']));
}

function test_scheduled_ask_person_who_lost_the_right()
{
	$asked = workspace_scheduled_ask_run(array('right lost', 'hour'));

	if ($asked === null) {
		return;
	}

	pg_assert_same(array(array(), array('failed: You may not change a record of this kind.'), array(false, false)), array($asked['requests'], $asked['runs'], $asked['waits']), 'nobody is asked, and the row says why');

	$pressed = workspace_scheduled_ask_run(array('hour', 'right lost', 'approved by 1'));
	pg_assert_same(array(), $pressed['written']);
	pg_assert_same('failed: You may not change a record of this kind.', $pressed['runs'][1]);

	$empty = workspace_scheduled_ask_run(array('city emptied', 'hour'));
	pg_assert_same(array(array(), array('failed: City is required.')), array($empty['requests'], $empty['runs']), 'nor for a submission that is not filled in');
}

function test_scheduled_ask_any_other_end_writes_nothing()
{
	foreach (array('rejected by 1', 'expired by 0', 'withdrawn by 1', 'approved by 7') as $end) {
		$out = workspace_scheduled_ask_run(array('hour', $end));

		if ($out === null) {
			return;
		}

		pg_assert_same(array(array(), 'skipped: The change was not approved, so nothing was changed.'), array($out['written'], $out['runs'][1]), $end);
	}

	$out = workspace_scheduled_ask_run(array('hour', 'cancelled', 'approved by 1'));
	pg_assert_same(array(), $out['written']);
	pg_assert_same('skipped: The action was cancelled or changed since it asked, so nothing was changed.', $out['runs'][1]);
}

function test_scheduled_ask_follow_up_is_done_alone()
{
	$complete = array('type' => 'change', 'record' => 'form', 'action' => 'update', 'id' => 4, 'fields' => array('complete' => true));
	$row = array('action' => array('type' => 'post', 'body' => 'x'), 'follow' => array(array('on' => 'failed', 'do' => array('type' => 'post')), array('on' => 'done', 'do' => $complete)));
	$out = workspace_scheduled_ask_run(array('follow', 'follow', 'approved by 1'), $row);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 'scheduled:1'), array(count($out['requests']), $out['requests'][0]['record_type']));
	pg_assert_same(array('change, approved'), $out['written'], 'the first step is not done again');
}

function test_scheduled_ask_names_its_step()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_ask.php');

	pg_assert_same(-1, ws_scheduled_asked_step(array('record_type' => 'scheduled')));
	pg_assert_same(2, ws_scheduled_asked_step(array('record_type' => 'scheduled:2')));

	foreach (array(null, array(), array('record_type' => ''), array('record_type' => 'task'), array('record_type' => 'scheduled:'), array('record_type' => 'scheduled:x')) as $other) {
		pg_assert_same(null, ws_scheduled_asked_step($other));
	}

	// A step that no longer completes a form is not done by an old request.
	pg_assert_same(null, ws_scheduled_asked_action(array('action' => array('type' => 'post'), 'follow' => array()), -1));
	pg_assert_same(null, ws_scheduled_asked_action(array('action' => array('type' => 'post'), 'follow' => array()), 1));
}

function test_scheduled_ask_run_waits_for_the_press()
{
	$run = pg_test_function_source('ws_scheduled_execute');

	pg_assert_contains("\$row['action'], \$fill, -1, \$approved)", $run);
	pg_assert_contains("\$item['do'], \$fill, \$place, false)", $run, 'a follow-up asks by itself, whatever was approved');
	pg_assert_contains("foreach (\$waits ? array() : array_values((array) \$row['follow'])", $run, 'no follow-up before the press');
	pg_assert_contains('!$waits && ws_scheduled_run_news(', $run, 'the request itself is the news');

	// The press asks the conditions about records and counts again, not the
	// hours the action may start in by itself.
	$rules = array(array('type' => 'at'), array('type' => 'hours'), array('type' => 'weekdays'), array('type' => 'workday'), array('type' => 'record'), array('type' => 'metric'));
	pg_assert_same(array('at', 'record', 'metric'), array_column(ws_scheduled_rules_at_press($rules), 'type'));

	pg_assert_contains("'status_label' => \$waits ? lang('Waits for a person')", pg_test_function_source('ws_scheduled_present'));
	pg_assert_contains("ws_approval_settle(ws_scheduled_asked_open(\$row['id']), 'withdrawn'", pg_test_function_source('ws_scheduled_set_status'), 'a cancelled action asks nothing');
}

function test_scheduled_ask_is_a_person_s_to_answer()
{
	$request = array('id' => 1, 'record_type' => 'scheduled', 'record_id' => 9);

	pg_assert_true(ws_approval_scheduled($request));
	pg_assert_same(false, ws_approval_scheduled(array('record_type' => 'task')));
	pg_assert_same(false, ws_approval_scheduled(null));
	pg_assert_true(ws_step_change_asks_person($request));
	pg_assert_contains('ws_scheduled_asked_settled($approval, $outcome', pg_test_function_source('ws_approval_settle'));

	// Nothing that is sent names the action a request belongs to.
	pg_assert_same(false, strpos(pg_test_function_source('ws_approval_create'), "'scheduled"));
}

// An action with a completing step, its own or a follow-up, is told from every
// other: the conversion into a flow leaves it as it is.
function test_scheduled_ask_tells_a_completing_step()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php';

	$change = function ($complete) {
		return array('type' => 'change', 'record' => 'form', 'action' => 'update', 'id' => 4, 'fields' => array('complete' => $complete));
	};

	pg_assert_true(ws_scheduled_completes_any(array('action' => $change(true))));
	pg_assert_true(ws_scheduled_completes_any(array('action' => array('type' => 'post'), 'follow' => array(array('on' => 'done', 'do' => $change(true))))));
	pg_assert_false(ws_scheduled_completes_any(array('action' => $change(false), 'follow' => array(array('on' => 'done', 'do' => array('type' => 'post'))))), 'back to incomplete is converted');
	pg_assert_false(ws_scheduled_completes_any(array()));
}

// The card of a request keeps whose request it is: its owner reads the change
// they are to approve on it.
function test_scheduled_ask_card_knows_the_action_asks()
{
	foreach (array('scheduled', 'scheduled:1') as $type) {
		$row = ws_approval_shown_row(array('title' => lang(array('string' => 'Approve the change: {var:1}', 'vars' => 'Form #4')), 'record_type' => $type, 'record_id' => 9));

		pg_assert_true(ws_approval_scheduled($row), $type);
		pg_assert_same('', ws_approval_record($row)['record_type'], 'the action is told to nobody as a record');
	}

	pg_assert_contains('ws_approval_shown_row($row)', pg_test_function_source('ws_approvals_map'));
}
