<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the leave a person gives the assistant of their talk for one
 * job (includes/workspace/assistant_talk_leave.php): every kind of change
 * classed as applied under a leave or always asked, a change that cannot be
 * undone still asked, each choice of the card, the leave taken back, ended
 * with the job, another person's request never under it, "Go on" tying a
 * request to its job, and the work file keeping its list beside the leave.
 * What reads the requests and changes needs the database and is held in
 * source here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The kinds ws_change_types() writes in its own list, whether or not this
// installation keeps them (it drops the ERP's and the notes' without their
// tables), read from its source.
function assistant_job_leave_test_source_kinds()
{
	$source = pg_test_function_source('ws_change_types');
	preg_match_all("/^        '([a-z_0-9]+)' +=> array\\(/m", $source, $matches);

	return $matches[1];
}

function test_assistant_job_leave_every_kind_classed()
{
	$kinds = ws_talk_leave_kinds();
	$all = array_unique(array_merge(array_keys(ws_change_types()), assistant_job_leave_test_source_kinds()));

	pg_assert_true(count(assistant_job_leave_test_source_kinds()) >= 10, 'the catalogue\'s own list is read');

	foreach ($all as $kind) {
		// A store setting the list does not name is asked, as any kind it
		// does not name (ws_talk_leave_may()).
		if (!isset($kinds[$kind]) && ws_ai_setting_is($kind)) {
			pg_assert_false(ws_talk_leave_may($kind, 'update', array('name')), $kind . ' is asked while it is not classed');
			continue;
		}

		pg_assert_true(isset($kinds[$kind]), 'the kind ' . $kind . ' is classed for a leave');
	}

	foreach ($kinds as $kind => $class) {
		pg_assert_true(in_array($class, array('may', 'asks'), true), $kind . ' is classed may or asks');
	}
}

function test_assistant_job_leave_always_asks()
{
	$types = ws_change_types();

	// Every action of every kind: an "asks" kind is never applied under a
	// leave, nor a tier 3 change of a "may" kind.
	foreach ($types as $kind => $info) {
		foreach ((array) ($info['actions'] ?? array()) as $action) {
			$fields = array_keys((array) ($info['fields'] ?? array()));
			$may = ws_talk_leave_may($kind, $action, $fields, $types);

			if ((ws_talk_leave_kinds()[$kind] ?? 'asks') === 'asks') {
				pg_assert_same(false, $may, $kind . ' ' . $action . ' always asks');
			}

			if (ws_change_tier($kind, $action, $fields, $types) >= WS_TIER_IRREVERSIBLE) {
				pg_assert_same(false, $may, $kind . ' ' . $action . ' cannot be undone, so it asks');
			}
		}
	}

	pg_assert_same(true, ws_talk_leave_may('product', 'update', array('name'), $types), 'a product\'s name is applied under a leave');
	pg_assert_same(true, ws_talk_leave_may('task', 'update', array('title', 'due_date'), $types), 'a task\'s fields too');
	pg_assert_same(false, ws_talk_leave_may('product', 'delete', array(), $types), 'a deletion asks');
	pg_assert_same(false, ws_talk_leave_may('product', 'update', array('name', 'price'), $types), 'a money field asks');
	pg_assert_same(false, ws_talk_leave_may('product', 'update', array('no_such_field'), $types), 'a field it does not know asks');
	pg_assert_same(false, ws_talk_leave_may('order', 'update', array('po_number'), $types), 'an order\'s fields reach the customer: asked');
	pg_assert_same(false, ws_talk_leave_may('comment', 'update', array('reply'), $types), 'a reply to a visitor is sent: asked');
	pg_assert_same(false, ws_talk_leave_may('page_publish', 'update', array('published'), $types), 'a page published goes out: asked');
	pg_assert_same(false, ws_talk_leave_may('user', 'update', array('role'), $types), 'a person\'s role asks');
	pg_assert_same(false, ws_talk_leave_may('no_such_kind', 'update', array(), $types), 'a kind not classed asks');

	$row = array('record_type' => 'product', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'name', 'value' => 'Mug'))));
	pg_assert_same(true, ws_talk_leave_row_may($row, $types), 'a change row is read by its fields');
	$row['fields'] = json_encode(array(array('name' => 'price', 'value' => 100)));
	pg_assert_same(false, ws_talk_leave_row_may($row, $types), 'and a money field in it asks');
}

function test_assistant_job_leave_kept()
{
	pg_assert_same(null, ws_talk_leave_clean(null), 'no leave');
	pg_assert_same(null, ws_talk_leave_clean(array('choice' => 'once', 'by' => 5)), '"This time" is never kept');
	pg_assert_same(null, ws_talk_leave_clean(array('choice' => 'job', 'by' => 0)), 'a leave names who gave it');
	pg_assert_same(array('choice' => 'job', 'by' => 5, 'at' => 10, 'back_at' => 0), ws_talk_leave_clean(array('choice' => 'job', 'by' => '5', 'at' => '10')));

	$given = ws_talk_leave_clean(array('choice' => 'job', 'by' => 5, 'at' => 10));
	$back = ws_talk_leave_clean(array('choice' => 'job', 'by' => 5, 'at' => 10, 'back_at' => 20));
	$no = ws_talk_leave_clean(array('choice' => 'no', 'by' => 5, 'at' => 10));

	pg_assert_same(true, ws_talk_leave_stands($given, 5, 5), '"For this job" stands for the job\'s person');
	pg_assert_same(false, ws_talk_leave_stands($back, 5, 5), 'taken back, it stands no more');
	pg_assert_same(false, ws_talk_leave_stands($no, 5, 5), '"No" is no leave');
	pg_assert_same(false, ws_talk_leave_stands(null, 5, 5), 'nothing chosen is no leave');
	pg_assert_same(false, ws_talk_leave_stands($given, 5, 6), 'another person\'s request is never under it');
	pg_assert_same(false, ws_talk_leave_stands($given, 6, 6), 'a leave somebody else wrote in the file is ignored');
}

function test_assistant_job_leave_card_state()
{
	$given = ws_talk_leave_clean(array('choice' => 'job', 'by' => 5, 'at' => 10));

	pg_assert_same('ask', ws_talk_leave_state(null, 2, false, 2), 'two changes ask');
	pg_assert_same('ask', ws_talk_leave_state(null, 1, true, 1), 'more steps that follow ask');
	pg_assert_same('ask', ws_talk_leave_state(null, 0, true, 0), 'even before a change comes');
	pg_assert_same('none', ws_talk_leave_state(null, 1, false, 1), 'one change keeps its own card');
	pg_assert_same('none', ws_talk_leave_state(null, 3, false, 0), 'nothing left to decide asks nothing');
	pg_assert_same('given', ws_talk_leave_state($given, 3, false, 0), 'the quiet line once given');
	pg_assert_same('back', ws_talk_leave_state(ws_talk_leave_clean(array('choice' => 'job', 'by' => 5, 'back_at' => 9)), 3, true, 2), 'and once taken back');
	pg_assert_same('none', ws_talk_leave_state(ws_talk_leave_clean(array('choice' => 'no', 'by' => 5)), 3, true, 2), '"No" leaves the proposals as they are');
}

function test_assistant_job_leave_job()
{
	pg_assert_same(array(7), ws_talk_job_ids(7, array()), 'a request alone is its job');
	pg_assert_same(array(7, 9, 12), ws_talk_job_ids(7, array('job' => array(9, '12', 9, 0, 7))), 'the requests "Go on" asked, each once');

	$answered = array('status' => 'answered');

	pg_assert_same(true, ws_talk_job_can_go_on($answered, array('more' => true), 0), '"Go on" under an answer with more to do');
	pg_assert_same(false, ws_talk_job_can_go_on($answered, array(), 0), 'not when the work is done');
	pg_assert_same(false, ws_talk_job_can_go_on(array('status' => 'running'), array('more' => true), 0), 'not before the answer');
	pg_assert_same(false, ws_talk_job_can_go_on($answered, array('more' => true, 'continued_by' => 8), 0), 'taken up once only');
	pg_assert_same(false, ws_talk_job_can_go_on($answered, array('more' => true), WS_TALK_JOB_MOST), 'nor past the job\'s most');

	// A line the person types asks a request with no job before it: a new
	// job, so the leave of the one before does not reach it.
	$id = 999999901;
	$path = ws_talk_work_path($id);
	@unlink($path);

	pg_assert_same($id, ws_talk_job_first_of(array('id' => $id, 'channel_id' => 3, 'requested_by' => 5)), 'a typed line is a new job');

	// The work file keeps its list beside what the leave writes.
	ws_talk_work_file_change($id, function ($file) {
		$file['lines'] = ws_talk_work_append((array) ($file['lines'] ?? array()), array('tool' => 'read_record', 'ok' => true, 'report' => '', 'at' => 1));

		return $file;
	});
	ws_talk_work_file_change($id, function ($file) {
		$file['leave'] = array('choice' => 'job', 'by' => 5, 'at' => 2, 'back_at' => 0);

		return $file;
	});

	pg_assert_same(1, count(ws_talk_work_read($id)), 'the list stays');
	pg_assert_same('job', ws_talk_work_file($id)['leave']['choice'], 'beside the leave');

	@unlink($path);
}

function test_assistant_job_leave_wired()
{
	$apply = pg_test_function_source('ws_talk_leave_apply');
	pg_assert_contains("ws_change_apply(\$viewer, (int) \$row['id'], 'assist')", $apply, 'applied through the approval route, marked assist');
	pg_assert_contains('ws_talk_leave_row_may(', $apply, 'only what may be applied under a leave');

	// Only the card's buttons write a leave.
	pg_assert_contains("\$file['leave'] = \$given", pg_test_function_source('ws_talk_leave_decide'));
	pg_assert_contains("\$file['leave']['back_at'] = \$now", pg_test_function_source('ws_talk_leave_decide'));

	foreach (array('ws_talk_job_answered', 'ws_talk_job_continue', 'ws_talk_work_tool', 'ws_talk_leave_lines') as $name) {
		pg_assert_true(strpos(pg_test_function_source($name), "\$file['leave']") === false, $name . ' writes no leave');
	}

	$decide = pg_test_function_source('ws_talk_leave_decide');
	pg_assert_contains('ws_talk_leave_request($viewer, $talk, $request_id)', $decide, 'a job of the person\'s own talk');
	pg_assert_contains('ws_talk_job_first_of($row) !== (int) $row[\'id\']', $decide, 'decided on the job\'s first request');

	$request = pg_test_function_source('ws_talk_leave_request');
	pg_assert_contains("(int) \$row['requested_by'] !== (int) \$viewer['id']", $request, 'another person\'s request is refused');

	pg_assert_contains('ws_talk_find($viewer, $key)', pg_test_function_source('pg_assistant_talk_leave'), 'behind the talk\'s gate');
	pg_assert_contains('ws_talk_job_go_on_check($viewer, $talk, $continues)', pg_test_function_source('pg_assistant_talk_send'), '"Go on" is checked before its line is sent');

	$actions = pg_panel_actions();
	pg_assert_same(array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_leave', 'exempt' => true, 'token' => true, 'write' => true), $actions['assistant_talk_leave'] ?? null);

	pg_assert_contains('ws_talk_job_answered($row, !empty($call[\'args\'][\'more\']))', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'), 'Pinegrap AI\'s answer');
	pg_assert_contains('ws_talk_job_answered($row, !empty($params[\'more\']))', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php'), 'Claude\'s answer');

	$cards = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	pg_assert_contains('words.leave_ask', $cards);
	pg_assert_contains('act("job", all)', $cards);
	pg_assert_contains('act("back", [back])', $cards);
	pg_assert_contains('action: "assistant_talk_leave"', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js'));
}
