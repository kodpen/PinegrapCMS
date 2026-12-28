<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for looking at the screen again while a request runs
 * (includes/workspace/ai_screen.php): the switch's stamp for the process
 * that runs a request, the reasons the screen cannot be seen, the ask and
 * the column's sync answering it, the tool and Claude's route beside it,
 * and the column's script sending the text when a look waits.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen_view.php');

if (!function_exists('pg_ai_data_block')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');
}

// A person no site has, so the stamps written here meet no one's.
function assistant_screen_look_test_user()
{
	return 987654321;
}

function assistant_screen_look_test_clean()
{
	foreach (array('watch', 'look') as $what) {
		$file = ws_ai_screen_path(assistant_screen_look_test_user(), $what);

		if (($file !== '') && is_file($file)) {
			@unlink($file);
		}
	}
}

function assistant_screen_look_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The files live beside the column's open stamp; none for no person.
function test_assistant_screen_look_paths()
{
	pg_assert_same('', ws_ai_screen_path(0, 'watch'));
	pg_assert_same('', ws_ai_screen_path(5, 'other'));
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/assistant_watch_5', ws_ai_screen_path(5, 'watch'));
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/assistant_look_5', ws_ai_screen_path(5, 'look'));
}

// The switch's stamp holds for WS_AI_SCREEN_WATCH_TTL, never from the future.
function test_assistant_screen_look_watch_fresh()
{
	pg_assert_false(ws_ai_screen_watch_fresh(0, 1000));
	pg_assert_true(ws_ai_screen_watch_fresh(1000, 1000));
	pg_assert_true(ws_ai_screen_watch_fresh(1000 - WS_AI_SCREEN_WATCH_TTL, 1000));
	pg_assert_false(ws_ai_screen_watch_fresh(999 - WS_AI_SCREEN_WATCH_TTL, 1000));
	pg_assert_false(ws_ai_screen_watch_fresh(1100, 1000), 'a stamp from the future');
}

// The switch first, then the column.
function test_assistant_screen_look_refused()
{
	pg_assert_same('off', ws_ai_screen_refused(false, true));
	pg_assert_same('off', ws_ai_screen_refused(false, false));
	pg_assert_same('shut', ws_ai_screen_refused(true, false));
	pg_assert_same('', ws_ai_screen_refused(true, true));

	pg_assert_contains('"Watch my screen"', ws_ai_screen_refusal('off'));
	pg_assert_contains('Only their own press turns it on, so never ask them to in words', ws_ai_screen_refusal('off'));
	pg_assert_contains('ask_to_watch_screen', ws_ai_screen_refusal('off'));
	pg_assert_contains('column is shut', ws_ai_screen_refusal('shut'));
	pg_assert_contains('did not answer in time', ws_ai_screen_refusal('late'));
	pg_assert_same(ws_ai_screen_refusal('off'), ws_ai_screen_refusal('anything'));
}

// An ask wants a text until it is answered or WS_AI_SCREEN_ASK_TTL passes.
function test_assistant_screen_look_ask_wanted()
{
	pg_assert_same(array('asked' => 0.0, 'request' => 0, 'answered' => 0.0, 'text' => '', 'picture' => ''), ws_ai_screen_ask_of('not json'));

	$ask = ws_ai_screen_ask_of(json_encode(array('asked' => 100.5, 'request' => 7, 'answered' => 0, 'text' => '')));
	pg_assert_same(7, $ask['request']);
	pg_assert_true(ws_ai_screen_ask_wanted($ask, 101.0));
	pg_assert_false(ws_ai_screen_ask_wanted($ask, 101.0 + WS_AI_SCREEN_ASK_TTL), 'an old ask');
	pg_assert_false(ws_ai_screen_ask_wanted(ws_ai_screen_ask_of(null), 101.0), 'no ask');

	$ask['answered'] = 102.0;
	pg_assert_false(ws_ai_screen_ask_wanted($ask, 103.0), 'an answered ask');
}

// The switch stamped on and taken away; turning it on in the session
// stamps it for the process that runs a request.
function test_assistant_screen_look_switch_stamp()
{
	$user = assistant_screen_look_test_user();

	if (!is_dir(dirname(ws_ai_screen_path($user, 'watch')))) {
		return;
	}

	$kept = $_SESSION['pg_assistant_panel_watch'] ?? null;
	assistant_screen_look_test_clean();

	try {
		pg_assert_false(ws_ai_screen_watching($user), 'off for everybody');
		ws_talk_screen_view_keep_switch(true, $user);
		pg_assert_true(ws_ai_screen_watching($user));
		ws_ai_screen_ask_write($user, array('asked' => microtime(true), 'request' => 3, 'answered' => microtime(true), 'text' => 'Screen: Orders'));
		ws_talk_screen_view_keep_switch(false, $user);
		pg_assert_false(ws_ai_screen_watching($user));
		pg_assert_false(is_file(ws_ai_screen_path($user, 'look')), 'the last look\'s text goes with the switch');

		// Opening a talk or sending a line refreshes it only while on.
		ws_ai_screen_keep($user);
		pg_assert_false(ws_ai_screen_watching($user), 'never turned on by a keep');
	} finally {
		assistant_screen_look_test_clean();

		if ($kept === null) {
			unset($_SESSION['pg_assistant_panel_watch']);
		} else {
			$_SESSION['pg_assistant_panel_watch'] = $kept;
		}
	}
}

// A sync while the switch is on says a look waits; the sync after it,
// carrying the text, answers it cleaned. Off, the sync says nothing.
function test_assistant_screen_look_sync_answers()
{
	$user = assistant_screen_look_test_user();

	if (!is_dir(dirname(ws_ai_screen_path($user, 'look')))) {
		return;
	}

	$kept = $_SESSION['pg_assistant_panel_watch'] ?? null;
	assistant_screen_look_test_clean();

	try {
		ws_ai_screen_ask_write($user, array('asked' => microtime(true), 'request' => 3, 'answered' => 0, 'text' => ''));

		$_SESSION['pg_assistant_panel_watch'] = 0;
		pg_assert_false(ws_ai_screen_sync($user, array()), 'off: no look is answered');

		$_SESSION['pg_assistant_panel_watch'] = 1;
		pg_assert_true(ws_ai_screen_sync($user, array()), 'a look waits');
		pg_assert_true(ws_ai_screen_watching($user), 'the sync stamps the switch');

		pg_assert_false(ws_ai_screen_sync($user, array('look' => "Screen:  Orders \n\nButton: Save")));
		$ask = ws_ai_screen_ask_read($user);
		pg_assert_same("Screen: Orders\nButton: Save", $ask['text']);
		pg_assert_true($ask['answered'] > 0);
		pg_assert_false(ws_ai_screen_sync($user, array()), 'answered once');
	} finally {
		assistant_screen_look_test_clean();

		if ($kept === null) {
			unset($_SESSION['pg_assistant_panel_watch']);
		} else {
			$_SESSION['pg_assistant_panel_watch'] = $kept;
		}
	}
}

// Off or shut, a look answers at once and leaves no ask.
function test_assistant_screen_look_refuses_without_switch()
{
	$user = assistant_screen_look_test_user();
	assistant_screen_look_test_clean();

	$look = ws_ai_screen_look(array('id' => 1, 'requested_by' => $user), 0);
	pg_assert_false($look['seen']);
	pg_assert_same('off', $look['why']);
	pg_assert_false(is_file(ws_ai_screen_path($user, 'look')), 'no ask is left');
}

// Never offered on a note's, a task's, a flow job's or an MCP server's request.
function test_assistant_screen_look_offered_only_in_talk()
{
	$asker = array('id' => assistant_screen_look_test_user());

	pg_assert_false(ws_ai_screen_offered(array('note_id' => 4, 'requested_by' => $asker['id']), $asker));
	pg_assert_false(ws_ai_screen_offered(array('task_id' => 4, 'requested_by' => $asker['id']), $asker));
	pg_assert_false(ws_ai_screen_offered(array('assist_job_id' => 4, 'requested_by' => $asker['id']), $asker));
	pg_assert_false(ws_ai_screen_offered(array('mcp_server_id' => 4, 'requested_by' => $asker['id']), $asker));
	pg_assert_false(ws_ai_screen_offered(array('channel_id' => 4), null));
}

// The tool, Claude's route and the brief's sentence are wired, both ways.
function test_assistant_screen_look_wired()
{
	pg_assert_true(in_array('look_at_screen', ws_ai_screen_tool_names(), true));

	$ai = assistant_screen_look_test_source('includes/workspace/ai.php');
	pg_assert_contains('ws_ai_screen_tool_names()', $ai);
	pg_assert_contains('ws_ai_screen_tools($tool, $row, $asker)', $ai);
	pg_assert_contains('return ws_ai_screen_tool_run($row, $asker, $state);', $ai);

	$claude = assistant_screen_look_test_source('includes/workspace/api_claude.php');
	pg_assert_contains("'workspace.claude.requests.screen'", $claude);
	pg_assert_contains("'/workspace/claude/requests/{id}/screen'", $claude);
	pg_assert_contains("'WorkspaceClaudeScreen'   => 'ws_api_claude_screen_schema'", assistant_screen_look_test_source('includes/workspace/api.php'));

	pg_assert_contains('ws_ai_screen_told($row, $claude)', assistant_screen_look_test_source('includes/workspace/assistant_talk_told.php'));
	pg_assert_contains('ws_ai_screen_sync((int) $viewer[\'id\'], $request)', assistant_screen_look_test_source('includes/fn/assistant_panel.php'));
	pg_assert_contains("(int) \$user['id']", assistant_screen_look_test_source('includes/panel/assistant.php'));
}

// The column sends the text with the sync after one that says a look
// waits, at once; only the panel's column gives the text.
function test_assistant_screen_look_column_sends()
{
	$talk = assistant_screen_look_test_source('assets/js/pg_assistant_talk.js');
	pg_assert_contains('lookWanted = looksNow(got.look);', $talk);
	pg_assert_contains('syncing.look = opts.look() || "";', $talk);
	pg_assert_contains('later(lookWanted);', $talk);

	$switch = assistant_screen_look_test_source('assets/js/pg_assistant_watch_switch.js');
	pg_assert_contains("return text ? {text: text, form: screenForm()} : \"\";", $switch);
	pg_assert_contains('look: watch.look', assistant_screen_look_test_source('assets/js/pg_assistant_panel.js'));
}

// The same talk open in two tabs: the one in front answers a look at once,
// one behind lets two rounds pass first, and still answers when no tab in
// front did.
function test_assistant_screen_look_the_tab_in_front_answers()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_same(1, preg_match('/\n        function looksNow\(.*?\n        \}\n/s', $script, $match));
	pg_assert_contains('lookWanted = looksNow(got.look);', $script);

	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pglook');
	file_put_contents($file, 'var document = {hidden: false}, opts = {look: function () {}}, lookPassed = 0;' . $match[0]
		. 'var front = [looksNow(true), looksNow(false), looksNow(true)]; looksNow(false); document.hidden = true;'
		. 'console.log(JSON.stringify({front: front, behind: [looksNow(true), looksNow(true), looksNow(true)], next: [looksNow(false), looksNow(true)]}));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array('front' => array(true, false, true), 'behind' => array(false, false, true), 'next' => array(false, false)), json_decode(implode('', $out), true));
}
