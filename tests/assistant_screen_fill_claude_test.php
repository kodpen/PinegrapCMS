<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Claude reading and filling the open screen from the panel's
 * talk (includes/workspace/ai_screen_fill_claude.php): which request may,
 * what a `fill` has to look like, what is told of one refused in part, the
 * brief with the switch on and off, and the order of the answer's writes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function assistant_screen_fill_claude_test_refused($row = array(), $channel = array(), $place = 'panel:edit_contact.php <#contact:5>', $reach = '')
{
	return ws_claude_fill_refused(
		$row + array('id' => 9, 'channel_id' => 4, 'message_id' => 3, 'requested_by' => 7, 'status' => 'running'),
		$channel + array('id' => 4, 'kind' => 'assistant', 'assistant' => 'claude', 'created_by' => 7),
		$place,
		$reach
	);
}

function assistant_screen_fill_claude_test_look($screen = 'edit_contact.php')
{
	return json_encode(array('look' => 'abcdef12-1', 'screen' => $screen, 'title' => 'Edit Contact', 'fields' => array(
		array('key' => 'first_name', 'label' => 'First Name', 'type' => 'text'),
		array('key' => 'affiliate_approved', 'label' => 'E-mail', 'type' => 'checkbox'),
		array('key' => 'country', 'label' => 'Country', 'type' => 'select', 'choices' => array(array('TR', 'Turkey'))),
		array('key' => 'pass', 'label' => 'Password', 'type' => 'password'),
	)));
}

// A request whose work file holds a look, for as long as $run runs.
function assistant_screen_fill_claude_test_with_look($run, $screen = 'edit_contact.php')
{
	$id = 987654321;
	$path = ws_talk_work_path($id);

	try {
		ws_talk_work_file_change($id, function ($file) use ($screen) {
			$file['screen_form'] = ws_ai_fill_look_clean(assistant_screen_fill_claude_test_look('edit_contact.php'));
			// A screen that was closed after the look was taken.
			$file['screen_form']['screen'] = $screen;

			return $file;
		});
		$run(array('id' => $id));
	} finally {
		if (($path !== '') && is_file($path)) {
			unlink($path);
		}
	}
}

// Only a claimed, open request.
function test_assistant_screen_fill_claude_claimed_and_open()
{
	pg_assert_same('', assistant_screen_fill_claude_test_refused());
	pg_assert_same('not_claimed', assistant_screen_fill_claude_test_refused(array('status' => 'queued')));
	pg_assert_same('not_claimed', assistant_screen_fill_claude_test_refused(array('status' => 'sent')));

	foreach (array('answered', 'failed', 'cancelled') as $status) {
		pg_assert_same('closed', assistant_screen_fill_claude_test_refused(array('status' => $status)), $status);
	}

	// Another run's request, or one of the asker's own session, is refused
	// before either route comes to the screen.
	foreach (array('ws_api_claude_screen' => 'ws_ai_screen_look(', 'ws_api_claude_answer' => 'ws_api_claude_fill_input(') as $handler => $step) {
		$source = pg_test_function_source($handler);
		pg_assert_true(strpos($source, 'ws_api_claude_request_for_caller(') < strpos($source, $step), $handler);
	}

	pg_assert_contains("api_fail(409, 'not_claimed'", pg_test_function_source('ws_api_claude_screen'));
}

// The screen of the person who asked: never a colleague's, and nothing in
// the body names whose.
function test_assistant_screen_fill_claude_own_screen_only()
{
	pg_assert_same('not_talk', assistant_screen_fill_claude_test_refused(array(), array('created_by' => 8)), 'a colleague\'s talk');
	pg_assert_same('not_talk', assistant_screen_fill_claude_test_refused(array('requested_by' => 8)), 'asked by somebody else');
	pg_assert_same('not_talk', assistant_screen_fill_claude_test_refused(array(), array('kind' => 'public')), 'a channel');
	pg_assert_contains("ws_ai_screen_reach((int) (\$row['requested_by']", pg_test_function_source('ws_claude_fill_refused_now'));

	$item = array('key' => 'first_name', 'value' => 'Ada');
	pg_assert_same('', ws_claude_fill_shape(array($item)));
	pg_assert_true(ws_claude_fill_shape(array($item + array('user_id' => 8))) !== '', 'names a person');
	pg_assert_true(ws_claude_fill_shape(array($item + array('screen' => 'edit_user.php'))) !== '', 'names a screen');
}

// Only while the switch is on and the column open.
function test_assistant_screen_fill_claude_switch_on()
{
	pg_assert_same('off', assistant_screen_fill_claude_test_refused(array(), array(), 'panel', 'off'));
	pg_assert_same('shut', assistant_screen_fill_claude_test_refused(array(), array(), 'panel', 'shut'));

	$user = 987654321;
	$file = ws_ai_screen_path($user, 'watch');

	if (is_dir(dirname($file))) {
		try {
			pg_assert_same('off', ws_ai_screen_reach($user));
			ws_ai_screen_watch_mark($user, true);
			pg_assert_same('shut', ws_ai_screen_reach($user));
			pg_assistant_panel_mark($user, true);
			pg_assert_same('', ws_ai_screen_reach($user));
			ws_ai_screen_watch_mark($user, false);
			pg_assert_same('off', ws_ai_screen_reach($user));
		} finally {
			ws_ai_screen_watch_mark($user, false);
			pg_assistant_panel_mark($user, false);
		}
	}

	pg_assert_same('off', ws_ai_screen_reach(0), 'nobody\'s screen');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php')", pg_test_function_source('ws_ai_screen_reach'), 'the API loads the column\'s module');
}

// No road to the Workspace's talk, the Studio, the canvas, a note, a task,
// a flow job or an MCP server's request.
function test_assistant_screen_fill_claude_panel_only()
{
	foreach (array('workspace', 'studio:5', 'canvas:5', 'dashboard', '', 'nowhere') as $place) {
		pg_assert_same('not_panel', assistant_screen_fill_claude_test_refused(array(), array(), $place), $place);
	}

	pg_assert_same('not_panel', assistant_screen_fill_claude_test_refused(array('page_id' => 5)), 'the Studio\'s request');

	foreach (array('note_id', 'task_id', 'assist_job_id', 'mcp_server_id') as $other) {
		pg_assert_same('not_talk', assistant_screen_fill_claude_test_refused(array($other => 5)), $other);
	}
}

// Wrong in shape: refused whole.
function test_assistant_screen_fill_claude_shape()
{
	$item = array('key' => 'first_name', 'value' => 'Ada');

	foreach (array('text', array(), array('first_name' => 'Ada'), $item, array($item, 'junk'), array($item, array('key' => 'affiliate_approved')), array(array('key' => 5, 'value' => 'x')), array(array('key' => 'affiliate_approved', 'value' => null))) as $index => $wrong) {
		pg_assert_contains('Nothing was posted', ws_claude_fill_shape($wrong), 'shape ' . $index);
	}
}

// Only keys of the last look; what is refused in part is named with its
// reason, by the check fill_screen makes.
function test_assistant_screen_fill_claude_partly_refused()
{
	assistant_screen_fill_claude_test_with_look(function ($row) {
		$checked = ws_claude_fill_check($row, array(
			array('key' => 'first_name', 'value' => 'Ada'),
			array('key' => 'pass', 'value' => 'x'),
			array('key' => 'affiliate_approved', 'value' => 'maybe'),
			array('key' => 'country', 'value' => 'FR'),
		));

		pg_assert_same('', $checked['error']);
		pg_assert_same(2, $checked['told']['fields']);
		pg_assert_same(array('pass', 'affiliate_approved'), array_column($checked['told']['not_written'], 'key'));
		pg_assert_contains('is no field of the last look at the screen (the nearest: ', $checked['told']['not_written'][0]['why']);
		pg_assert_same('takes on or off', $checked['told']['not_written'][1]['why']);
		pg_assert_same('country', $checked['told']['unsure'][0]['key']);
		pg_assert_true(empty(ws_talk_work_file($row['id'])['screen_fill']), 'the check writes nothing');

		$none = ws_claude_fill_check($row, array(array('key' => 'pass', 'value' => 'x')));
		pg_assert_contains('pass is no field of the last look', $none['error'], 'nothing left to write refuses the answer');

		$long = array_fill(0, WS_AI_FILL_MOST + 1, array('key' => 'first_name', 'value' => 'x'));
		pg_assert_true(ws_claude_fill_check($row, $long)['error'] !== '');
	});

	pg_assert_true(ws_claude_fill_check(array('id' => 987654321), array(array('key' => 'first_name', 'value' => 'Ada')))['error'] !== '', 'no look, no field');
}

// The closed screens and settings stay closed on this road.
function test_assistant_screen_fill_claude_closed_screens()
{
	foreach (array('edit_user.php', 'api_settings.php', 'settings_firewall.php', 'settings_security.php') as $screen) {
		assistant_screen_fill_claude_test_with_look(function ($row) use ($screen) {
			pg_assert_true(ws_claude_fill_check($row, array(array('key' => 'first_name', 'value' => 'Ada')))['error'] !== '', $screen);
			pg_assert_same(null, ws_ai_fill_look_of($row['id']));
		}, $screen);
	}
}

// Kept for the answer's line as fill_screen keeps it, and taken back whole.
function test_assistant_screen_fill_claude_kept_and_taken_back()
{
	assistant_screen_fill_claude_test_with_look(function ($row) {
		$told = ws_claude_fill_keep($row, array(array('key' => 'first_name', 'value' => 'Ada')));
		pg_assert_true(!empty($told['ok']));
		$line = ws_ai_fill_line($row['id'], ws_talk_work_file($row['id']));
		pg_assert_same('Ada', $line['fields'][0]['value']);

		ws_claude_fill_take_back($row['id']);
		$file = ws_talk_work_file($row['id']);
		pg_assert_same(null, ws_ai_fill_line($row['id'], $file));
		pg_assert_true(!empty($file['screen_form']), 'the look stays for the next answer');
	});
}

// Refused before anything is written, kept once the request is closed and
// before its line is.
function test_assistant_screen_fill_claude_answer_order()
{
	$source = pg_test_function_source('ws_api_claude_answer');
	$last = -1;

	foreach (array('ws_api_claude_fill_input($row, $params)', "SET status = 'answered', reply_message_id = 0", 'ws_claude_fill_keep($row, $params[\'fill\'])', '$sent = ws_talk_answer_send(') as $step) {
		$at = strpos($source, $step);
		pg_assert_true(($at !== false) && ($at > $last), $step);
		$last = (int) $at;
	}

	pg_assert_contains('ws_claude_fill_take_back(', $source);
	pg_assert_contains('ws_ai_fill_check(', pg_test_function_source('ws_claude_fill_check'));
	pg_assert_contains('ws_ai_fill_run(', pg_test_function_source('ws_claude_fill_keep'));
}

// Off, the brief says nothing of either road.
function test_assistant_screen_fill_claude_brief_off()
{
	pg_assert_same(array(), ws_ai_screen_told(array('id' => 9, 'requested_by' => 987654321), true));
	pg_assert_contains('$claude ? ws_claude_fill_told($row)', pg_test_function_source('ws_ai_screen_told'));

	// The other texts of a talk's brief name neither.
	pg_assert_false(strpos(ws_claude_talk_tools_told(9), 'fill') !== false);
}

// Both routes say it, with their bodies declared.
function test_assistant_screen_fill_claude_routes()
{
	$fill = null;

	foreach (ws_claude_api_routes() as $route) {
		if ($route['id'] === 'workspace.claude.requests.answer') {
			$fill = array_column($route['params'], null, 'name')['fill'] ?? null;
		}

		if ($route['id'] === 'workspace.claude.requests.screen') {
			pg_assert_contains('fields holds the fields', $route['description']);
			pg_assert_false($route['mcp']);
		}
	}

	pg_assert_same(WS_AI_FILL_MOST, $fill['max_items']);

	foreach (array_keys(ws_ai_fill_types()) as $type) {
		pg_assert_contains($type . ': ', $fill['description']);
	}

	pg_assert_same('string', ws_api_claude_screen_schema()['fields']);
	pg_assert_same(array_keys(ws_claude_fill_schema()), array_keys(ws_claude_fill_present(null)));
	pg_assert_same(ws_claude_fill_schema(), ws_api_claude_request_schema()['fill']);
}
