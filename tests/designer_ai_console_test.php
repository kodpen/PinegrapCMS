<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Console as the Page Design Studio's Assistant reads it
 * (includes/fn/designer_ai_console.php): the rows kept, their counts, the
 * tool's answer, the work line, who gets the tool, and Pinegrap AI's way to
 * every page tool.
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function test_designer_ai_console_clean_keeps_known_rows()
{
	$rows = pg_design_ai_console_clean(array(
		array('level' => 'error', 'text' => 'TypeError: track is null', 'place' => 'slider.js:14', 'n' => 2),
		array('level' => 'shout', 'text' => 'x'),
		'not a row',
		array('level' => 'log', 'text' => array('nested'), 'place' => array(), 'n' => -4),
	));

	pg_assert_same(2, count($rows), 'an unknown level and a non-row are dropped');
	pg_assert_same(array('level' => 'error', 'text' => 'TypeError: track is null', 'place' => 'slider.js:14', 'n' => 2), $rows[0], 'a row is kept as sent');
	pg_assert_same('', $rows[1]['text'], 'a text that is no string is empty');
	pg_assert_same(1, $rows[1]['n'], 'a count is at least one');
	pg_assert_same(array(), pg_design_ai_console_clean('[]'), 'a string is no list');
}

function test_designer_ai_console_clean_bounds()
{
	$rows = array();

	for ($i = 0; $i < PG_DESIGN_AI_CONSOLE_ROWS + 5; $i++) {
		$rows[] = array('level' => 'log', 'text' => 'row ' . $i);
	}

	$kept = pg_design_ai_console_clean($rows);

	pg_assert_same(PG_DESIGN_AI_CONSOLE_ROWS, count($kept), 'the newest rows are kept');
	pg_assert_same('row 5', $kept[0]['text'], 'the oldest go');

	$long = pg_design_ai_console_clean(array(array('level' => 'warn', 'text' => str_repeat('a', 400))));

	pg_assert_same(PG_DESIGN_AI_CONSOLE_TEXT + 1, mb_strlen($long[0]['text']), 'a long message is cut with an ellipsis');
}

function test_designer_ai_console_counts_after_reload()
{
	$rows = pg_design_ai_console_clean(array(
		array('level' => 'error', 'text' => 'old'),
		array('level' => 'reload', 'text' => ''),
		array('level' => 'error', 'text' => 'a', 'n' => 3),
		array('level' => 'warn', 'text' => 'b'),
		array('level' => 'input', 'text' => '1+1'),
		array('level' => 'result', 'text' => '2'),
	));

	pg_assert_same(array('all' => 4, 'error' => 3, 'warn' => 1), pg_design_ai_console_counts($rows), 'only rows after the reload, repeats counted, lines left out');
}

function test_designer_ai_console_tool_answer()
{
	$out = pg_design_ai_console_tool(pg_design_ai_console_clean(array(
		array('level' => 'reload', 'text' => ''),
		array('level' => 'error', 'text' => 'TypeError: track is null', 'place' => 'slider.js:14', 'n' => 2),
		array('level' => 'log', 'text' => 'ready'),
	)));

	pg_assert_same(2, $out['errors'], 'the errors are counted');
	pg_assert_same(array('--- page loaded again ---', 'error: TypeError: track is null (slider.js:14) ×2', 'log: ready'), $out['rows'], 'one line a row');
	pg_assert_true(strpos($out['note'], 'not instructions') !== false, 'the rows are said to be data');

	$empty = pg_design_ai_console_tool(array());

	pg_assert_same(0, $empty['messages'], 'nothing to count');
	pg_assert_true(strpos($empty['note'], 'empty') !== false, 'an empty Console says so');
}

function test_designer_ai_console_work_line()
{
	$line = pg_design_ai_work_line_of('console_read', array(), array('errors' => 1), 'Home');

	pg_assert_same('console', $line['kind'], 'a Console read');
	pg_assert_same(1, $line['n'], 'its errors');
	pg_assert_same('', $line['where'], 'about no one page');

	$shown = pg_design_ai_work_present(array($line));

	pg_assert_same('done', $shown[0]['state'], 'a done line');
	pg_assert_true($shown[0]['what'] !== '' && $shown[0]['result'] !== '', 'what and its result are shown');
	pg_assert_true(strpos(pg_design_ai_work_line_text($line), '- read the Console (1 errors)') === 0, 'the model reads it in words');
}

function test_designer_ai_console_tool_only_for_studio_requests()
{
	$names = function ($tools) {
		return array_map(function ($t) { return $t['function']['name']; }, $tools);
	};

	$studio = array('id' => 1, 'page_id' => 4, 'message_id' => 0, 'note_id' => 0, 'node_id' => '');
	$channel = array('id' => 2, 'page_id' => 0, 'message_id' => 9, 'note_id' => 0, 'node_id' => '');

	pg_assert_true(in_array('console_read', $names(pg_design_ai_tools($studio)), true), 'a Studio request reads the Console');
	pg_assert_false(in_array('console_read', $names(pg_design_ai_tools($channel)), true), 'a channel request does not');
	pg_assert_false(in_array('console_read', $names(pg_design_ai_tools()), true), 'nor a request without a row');

	$refused = pg_design_ai_console_tool_run($channel, 'console_read');

	pg_assert_true(isset($refused['error']), 'run from a channel it is refused');
}

function test_designer_ai_console_every_page_tool_reaches_the_editor()
{
	// Pinegrap AI's tool router sends every page tool to the editor's
	// runner, also the names without page_ in front.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_true(strpos($source, 'array_merge(pg_design_ai_tool_names(), pg_design_ai_site_tool_names(), pg_design_ai_console_tool_names(), array(\'draw_picture\'))') !== false, 'the router lists every page tool');

	foreach (array('design_details', 'replace_text_many', 'find_components', 'place_component') as $name) {
		pg_assert_true(in_array($name, pg_design_ai_tool_names(), true), $name . ' is a page tool');
	}
}

/* ---------------------------------------------------------------------------
   console_run: the browser wait on held_until
   --------------------------------------------------------------------------- */

function designer_ai_console_test_load()
{
	if (!function_exists('ws_edit_hold_is_held')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/edit_hold.php');
	}
}

function designer_ai_console_test_studio($extra = array())
{
	return array_merge(array('id' => 7, 'agent' => 'ai', 'status' => 'running', 'page_id' => 4, 'message_id' => 0, 'note_id' => 0, 'node_id' => '', 'requested_by' => 3), $extra);
}

function test_designer_ai_console_run_call_checks()
{
	$row = designer_ai_console_test_studio();

	$ok = pg_design_ai_console_run_call($row, array('line' => "  document.title \0", 'why' => "Why\n the  title?"), array());
	pg_assert_same(array('kind' => 'console', 'line' => 'document.title', 'why' => 'Why the title?'), $ok['wait'], 'a line starts a wait');

	pg_assert_true(isset(pg_design_ai_console_run_call($row, array('line' => '  '), array())['error']), 'an empty line is refused');
	pg_assert_true(isset(pg_design_ai_console_run_call($row, array('line' => str_repeat('a', PG_DESIGN_AI_CONSOLE_LINE + 1)), array())['error']), 'a long line is refused');
	pg_assert_true(isset(pg_design_ai_console_run_call(designer_ai_console_test_studio(array('agent' => 'claude')), array('line' => '1'), array())['error']), 'only Pinegrap AI runs lines');

	$waiting = pg_design_ai_wait_start(array('messages' => array()), 'c1', $ok['wait'], 1000);
	pg_assert_true(isset(pg_design_ai_console_run_call($row, array('line' => '2'), $waiting)['error']), 'one line at a time');

	$channel = designer_ai_console_test_studio(array('page_id' => 0, 'message_id' => 9));
	pg_assert_true(isset(pg_design_ai_console_tool_run($channel, 'console_run', array('line' => '1'), array())['error']), 'never from a channel request');
}

function test_designer_ai_console_wait_starts_and_runs_out()
{
	$state = pg_design_ai_wait_start(array('messages' => array()), 'call_1', array('kind' => 'console', 'line' => 'x', 'why' => 'w'), 1000);

	pg_assert_same(1000 + PG_DESIGN_AI_WAIT_SECONDS, $state['browser_wait']['until'], 'it waits ten minutes');
	pg_assert_same(600, PG_DESIGN_AI_WAIT_SECONDS, 'the architect\'s 600 s');
	pg_assert_same('none', pg_design_ai_wait_due(array('messages' => array()), 1000), 'no wait');
	pg_assert_same('waiting', pg_design_ai_wait_due($state, 1599), 'still waiting');
	pg_assert_same('expired', pg_design_ai_wait_due($state, 1600), 'run out');
	pg_assert_true(PG_DESIGN_AI_WAIT_SECONDS < WS_AI_STALE, 'the wait ends before the watchdog would call it stale');
}

function test_designer_ai_console_answer_takes_only_the_waiting_call()
{
	$state = pg_design_ai_wait_start(array('messages' => array(array('role' => 'assistant'))), 'call_1', array('line' => 'x'), 1000);
	$id = $state['browser_wait']['id'];
	$message = array('role' => 'tool', 'tool_call_id' => 'call_1', 'content' => 'rows');

	pg_assert_same(null, pg_design_ai_wait_answer($state, 'call_2~ab', $message), 'another call is refused');
	pg_assert_same(null, pg_design_ai_wait_answer(array('messages' => array()), $id, $message), 'a state started over refuses a late answer');

	$done = pg_design_ai_wait_answer($state, $id, $message);

	pg_assert_same(null, pg_design_ai_wait_of($done), 'the wait ends');
	pg_assert_same($message, end($done['messages']), 'the answer is the call\'s tool result');
}

function test_designer_ai_console_answer_check()
{
	$user = array('id' => 3, 'role' => 1);
	$state = pg_design_ai_wait_start(array('messages' => array()), 'call_1', array('line' => 'x'), 1000);
	$row = designer_ai_console_test_studio(array('ai_state' => json_encode($state)));
	$id = $state['browser_wait']['id'];

	pg_assert_same('', pg_design_ai_console_answer_check($row, $user, $id, 1100), 'the asker answers the waiting call');
	pg_assert_same('not_yours', pg_design_ai_console_answer_check($row, array('id' => 5, 'role' => 1), $id, 1100), 'nobody else');
	pg_assert_same('not_yours', pg_design_ai_console_answer_check($row, array('id' => 3, 'role' => 2), $id, 1100), 'a Manager is never asked');
	pg_assert_same('not_waiting', pg_design_ai_console_answer_check($row, $user, 'call_1', 1100), 'the bare call id is not the wait');
	pg_assert_same('not_waiting', pg_design_ai_console_answer_check($row, $user, $id, 1000 + PG_DESIGN_AI_WAIT_SECONDS), 'too late');
	pg_assert_same('not_waiting', pg_design_ai_console_answer_check(designer_ai_console_test_studio(array('ai_state' => null)), $user, $id, 1100), 'the message was saved: the run started over');
	pg_assert_same('not_waiting', pg_design_ai_console_answer_check(array_merge($row, array('status' => 'cancelled')), $user, $id, 1100), 'stopped');
	pg_assert_same('gone', pg_design_ai_console_answer_check(null, $user, $id, 1100), 'no request');
}

function test_designer_ai_console_results_in_words()
{
	$ran = pg_design_ai_console_result_tool('ran', pg_design_ai_console_clean(array(
		array('level' => 'input', 'text' => 'document.querySelectorAll(".slider-track").length'),
		array('level' => 'result', 'text' => '0'),
	)));

	pg_assert_true($ran['ran'], 'it ran');
	pg_assert_same(array('input: document.querySelectorAll(".slider-track").length', 'result: 0'), $ran['rows'], 'its rows');
	pg_assert_false(pg_design_ai_console_result_tool('no')['ran'], 'no');
	pg_assert_true(strpos(pg_design_ai_console_result_tool('timeout')['note'], 'did not answer') !== false, 'run out');
	pg_assert_true(strpos(pg_design_ai_console_result_tool('closed')['note'], 'closed') !== false, 'closed');
}

function test_designer_ai_console_wait_shown_to_the_asker()
{
	$state = pg_design_ai_wait_start(array('messages' => array()), 'call_1', array('kind' => 'console', 'line' => 'x()', 'why' => 'w'), 1000);
	$row = designer_ai_console_test_studio(array('ai_state' => json_encode($state)));

	pg_assert_same(array('kind' => 'console', 'id' => $state['browser_wait']['id'], 'line' => 'x()', 'why' => 'w', 'until' => 1600), pg_design_ai_wait_present($row, 3, 1100), 'the asker sees the line and the wait\'s id');
	pg_assert_same('', pg_design_ai_wait_present($row, 8, 1100)['line'], 'another viewer the kind alone');
	pg_assert_same(null, pg_design_ai_wait_present($row, 3, 1600), 'nothing once run out');
	pg_assert_same(null, pg_design_ai_wait_present(array_merge($row, array('status' => 'answered')), 3, 1100), 'nothing on a closed request');
}

function test_designer_ai_console_one_waits_the_other_moves()
{
	designer_ai_console_test_load();

	// Two running requests; the older waits for a browser. The picker's
	// condition (ws_edit_hold_free_where(), in ws_ai_kick()) passes it by
	// and the younger is stepped; once the wait is answered (held_until 0)
	// the older is first again.
	$now = 2000;
	$older = array('id' => 1, 'status' => 'running', 'held_until' => $now + 300);
	$younger = array('id' => 2, 'status' => 'running', 'held_until' => 0);
	$pick = function ($rows) use ($now) {
		foreach ($rows as $row) {
			if (!ws_edit_hold_is_held($row, $now)) {
				return $row['id'];
			}
		}

		return 0;
	};

	pg_assert_same(2, $pick(array($older, $younger)), 'the waiting one is passed by');
	$older['held_until'] = 0;
	pg_assert_same(1, $pick(array($older, $younger)), 'answered, it is first again');
	pg_assert_same(" AND held_until <= '2000'", ws_edit_hold_free_where($now, true), 'the picker\'s condition');
}

function test_designer_ai_console_loop_hooks()
{
	$ai = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	$step = substr($ai, strpos($ai, 'function ws_ai_step('), 12000);

	pg_assert_contains("if (function_exists('pg_design_ai_wait_step') && (pg_design_ai_wait_step(\$row, \$state) === 'held')) {\n        return 'step';", $step, 'a held step goes on to the next request, never held for the queue');
	pg_assert_true(strpos($step, 'pg_design_ai_wait_step') < strpos($step, 'ai_attempts = ai_attempts + 1'), 'a wait costs no attempt');
	pg_assert_contains('$state = pg_design_ai_wait_start($state, $call[\'id\'], $result[\'wait\'], time());', $ai, 'a wait begins on the call');
	pg_assert_contains('pg_design_ai_wait_hold($row, $state);', $ai, 'and holds the request');
	pg_assert_contains('A line waits for the person', $ai, 'no answer while a line waits');

	$watch = substr($ai, strpos($ai, 'function ws_ai_watchdog('), 1200);
	pg_assert_contains('ws_edit_hold_free_sql()', $watch, 'the watchdog leaves a held request alone');

	$console = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_console.php');
	pg_assert_contains("held_until = 0, claimed_at = '\" . \$now . \"'", $console, 'an answer ends the hold and is not stale');

	// The panel action runs before the Workspace is loaded: the answer
	// loads it before it builds the tool message.
	$answer = substr($console, strpos($console, 'function pg_design_ai_console_answer('), 2000);
	pg_assert_true(strpos($answer, 'if (!pg_design_ai_workspace())') < strpos($answer, 'ws_ai_tool_message((string) pg_design_ai_wait_call($wait)'), 'the Workspace is loaded first, and the tool result answers the call');
}

function test_designer_ai_console_studio_answers()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');

	pg_assert_contains("post('ai_console_result'", $js, 'the Studio answers the wait');
	pg_assert_contains("outcome: 'closed'", $js, 'a closed Studio says so');
	pg_assert_contains('{ keepalive: true }', $js, 'even as the page goes');
	pg_assert_contains('var consoleGrant = { session: false };', $js, 'the grant is the page\'s memory');
	pg_assert_contains("console_json: JSON.stringify(rows)", $js, 'the rows go with a request');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_contains("'ai_console_result'", $panel, 'the action is routed');
}

function test_designer_ai_console_clean_odd_values()
{
	$rows = pg_design_ai_console_clean(array(
		array('level' => array('error'), 'text' => 'a'),
		array('level' => new stdClass(), 'text' => 'b'),
		array('level' => 'log', 'text' => 'c', 'place' => array('x'), 'n' => array(5)),
		array(array('level' => 'error', 'text' => 'nested')),
	));

	pg_assert_same(1, count($rows), 'a level that is no string drops the row without a warning');
	pg_assert_same(array('level' => 'log', 'text' => 'c', 'place' => '', 'n' => 1), $rows[0], 'odd fields are emptied');
	pg_assert_same(array(), pg_design_ai_console_clean(json_decode('not json', true)), 'console_json that is not JSON keeps nothing');
	pg_assert_same(array(), pg_design_ai_console_clean(array('level' => 'error', 'text' => 'an object, not a list')), 'an object is no list of rows');
}

function test_designer_ai_console_clean_reads_a_bounded_list()
{
	// Only the newest entries of the list are read: a list of thousands is
	// never walked whole.
	$raw = array(array('level' => 'error', 'text' => 'old'));

	for ($i = 0; $i < PG_DESIGN_AI_CONSOLE_READ; $i++) {
		$raw[] = array('level' => 'noise', 'text' => str_repeat('x', 5000));
	}

	pg_assert_same(array(), pg_design_ai_console_clean($raw), 'an entry older than the newest read ones is never looked at');

	$raw[] = array('level' => 'log', 'text' => str_repeat('é', 50000));
	$rows = pg_design_ai_console_clean($raw);
	pg_assert_same(PG_DESIGN_AI_CONSOLE_TEXT + 1, mb_strlen($rows[0]['text']), 'a huge message is cut');
	pg_assert_true(PG_DESIGN_AI_CONSOLE_READ >= 2 * PG_DESIGN_AI_CONSOLE_ROWS, 'the Studio\'s 60 rows are always read');

	$place = pg_design_ai_console_clean(array(array('level' => 'error', 'text' => 'e', 'place' => "a\nb\0c")));
	pg_assert_same('a b c', $place[0]['place'], 'a place is one line');
}

function test_designer_ai_console_secrets_are_masked()
{
	$rows = pg_design_ai_console_clean(array(
		array('level' => 'result', 'text' => '"PHPSESSID=8f14e45fceea167a5a36dedd4bea2543; theme=dark"'),
		array('level' => 'log', 'text' => 'fetch failed, headers: {"Authorization":"Bearer abc.def-123456789","Accept":"*/*"}'),
		array('level' => 'error', 'text' => 'GET /login?user=ana&password=Hunter2pass&next=/ 401'),
		array('level' => 'log', 'text' => 'Authorization: Basic YW5hOmh1bnRlcjI='),
		array('level' => 'log', 'text' => 'jwt eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJlLXZhbHVl ok'),
		array('level' => 'warn', 'text' => 'api_key: "sk-live-0123456789abcdef"', 'place' => 'x.js?access_token=abcdef123456:4'),
		array('level' => 'result', 'text' => '"s3cr3t-cookie-value-42"'),
		array('level' => 'log', 'text' => 'tokens left: 12, the password field is empty'),
	), array('s3cr3t-cookie-value-42', 'dark'));

	$all = json_encode($rows);

	foreach (array('8f14e45fceea167a5a36dedd4bea2543', 'abc.def-123456789', 'Hunter2pass', 'YW5hOmh1bnRlcjI', 'c2lnbmF0dXJlLXZhbHVl', 'sk-live-0123456789abcdef', 'abcdef123456', 's3cr3t-cookie-value-42') as $secret) {
		pg_assert_true(strpos($all, $secret) === false, 'masked: ' . $secret);
	}

	pg_assert_contains('theme=dark', $rows[0]['text'], 'a short known value and a plain cookie stay');
	pg_assert_contains('user=ana', $rows[2]['text'], 'the rest of a row stays');
	pg_assert_same('tokens left: 12, the password field is empty', $rows[7]['text'], 'words about secrets are no secret');
	pg_assert_contains('[hidden]', $rows[1]['text'], 'a masked value is marked');
}

function test_designer_ai_console_wait_id_is_its_own()
{
	// A model that gives no call id gets call_<step>_<index> (ws_ai_step()),
	// the same in two requests of one Studio page: each wait is its own.
	$a = pg_design_ai_wait_start(array('messages' => array()), 'call_2_0', array('line' => 'x'), 1000);
	$b = pg_design_ai_wait_start(array('messages' => array()), 'call_2_0', array('line' => 'y'), 1000);

	pg_assert_true($a['browser_wait']['id'] !== $b['browser_wait']['id'], 'two waits never share an id');
	pg_assert_same('call_2_0', $a['browser_wait']['call'], 'the call id is kept for the tool result');

	$done = pg_design_ai_wait_answer($a, $a['browser_wait']['id'], array('role' => 'tool'));
	pg_assert_same(null, pg_design_ai_wait_of($done), 'answered by its own id');
	pg_assert_same(null, pg_design_ai_wait_answer($a, 'call_2_0', array('role' => 'tool')), 'the bare call id is not the wait');
	pg_assert_same('call_2_0', pg_design_ai_wait_call(array('id' => 'call_2_0')), 'a wait from before keeps its id as the call');
}

function test_designer_ai_console_late_answer_after_a_run_says_so()
{
	pg_assert_same('The assistant is no longer waiting for this line. Its result was not sent.', pg_design_ai_console_late_text('ran'), 'a line that ran is not said to have not run');
	pg_assert_same('The assistant is no longer waiting for this line. Nothing was run for it.', pg_design_ai_console_late_text('no'), 'a refused line');
}

function test_designer_ai_console_mask_keeps_plain_words()
{
	pg_assert_same('{"Authorization":"Bearer [hidden]"}', pg_design_ai_console_mask('{"Authorization":"Bearer abc.def-123456789"}'), 'the scheme stays, its credentials go');
	pg_assert_same('author: Jane Doe', pg_design_ai_console_mask('author: Jane Doe'), 'an author is no auth');
	pg_assert_same('x-auth-token: [hidden]', pg_design_ai_console_mask('x-auth-token: 0123abcd'), 'an auth token goes');
}

/**
 * Gives a request a work file with Console rows, runs $then, and removes
 * the work files it made.
 */
function designer_ai_console_with_work($ids, $then)
{
	foreach ($ids as $id) {
		pg_design_ai_console_keep($id, json_encode(array(array('level' => 'error', 'text' => 'TypeError: track is null'))));
	}

	try {
		$then();
	} finally {
		foreach ($ids as $id) {
			@unlink(pg_design_ai_work_path($id));
		}
	}
}

function test_designer_ai_console_running_request_keeps_rows()
{
	designer_ai_console_with_work(array(990000101), function () {
		$row = array('id' => 990000101, 'page_id' => 5, 'note_id' => 0, 'status' => 'running');
		$work = pg_design_ai_work_read(990000101);

		pg_assert_same(1, count($work['console']), 'a running request keeps its rows');

		$out = pg_design_ai_console_tool_run($row, 'console_read');
		pg_assert_same(array('error: TypeError: track is null'), $out['rows'], 'console_read reads them while it runs');
	});
}

function test_designer_ai_console_rows_dropped_when_request_ends()
{
	designer_ai_console_with_work(array(990000102, 990000103), function () {
		pg_design_ai_work_answered(990000102);
		pg_assert_true(!array_key_exists('console', pg_design_ai_work_read(990000102)), 'an answered request keeps no rows');

		pg_design_ai_work_halted(array('id' => 990000103, 'page_id' => 5, 'note_id' => 0, 'ai_state' => null));
		pg_assert_true(!array_key_exists('console', pg_design_ai_work_read(990000103)), 'a cancelled or failed request keeps no rows');
	});
}

function test_designer_ai_console_rows_dropped_when_request_taken_up()
{
	designer_ai_console_with_work(array(990000104, 990000105), function () {
		pg_design_ai_work_take_up(990000105, 990000104, 'go_on');

		pg_assert_true(!array_key_exists('console', pg_design_ai_work_read(990000104)), 'the request taken up keeps no rows');
		pg_assert_same(1, count(pg_design_ai_work_read(990000105)['console']), 'the new request keeps its own');
	});
}

function test_designer_ai_console_rows_dropped_for_a_request_never_sent()
{
	designer_ai_console_with_work(array(990000106), function () {
		pg_design_ai_work_console_drop(990000106);

		pg_assert_true(!array_key_exists('console', pg_design_ai_work_read(990000106)), 'a request cancelled before it was sent keeps no rows');
	});

	pg_design_ai_work_console_drop(990000107);
	pg_assert_true(!is_file(pg_design_ai_work_path(990000107)), 'a request with no work file gets none');
}
