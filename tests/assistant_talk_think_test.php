<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Think deeply" of a talk's writing box
 * (includes/workspace/assistant_talk_think.php): which assistant takes the
 * mark, how a request asks for it, the header a call to Pinegrap AI adds,
 * the answer lines it marks, and where the panel and the box use them.
 * Keeping the mark needs the database and is held in source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_think.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

function test_assistant_talk_think_offered()
{
	pg_assert_true(ws_talk_think_offered('ai'), 'Pinegrap AI takes the mark');
	pg_assert_true(ws_talk_think_offered('claude'), 'Claude takes it through its brief');
	pg_assert_false(ws_talk_think_offered('mcp:3'), 'nobody else');

	$list = pg_assistant_panel_assistants(array(
		'claude' => array('key' => 'claude', 'avatar' => '/c.svg'),
		'ai'     => array('key' => 'ai', 'avatar' => '/a.svg'),
	));

	pg_assert_same(array(true, true), array_column($list, 'think'), 'the box is told which assistant takes it');
}

function test_assistant_talk_think_told()
{
	pg_assert_same(array(), ws_talk_think_told(false), 'nothing without the mark');

	$told = ws_talk_think_told(true);
	pg_assert_same(1, count($told), 'one line');
	pg_assert_true(strpos($told[0], 'The person asked for deep thought') === 0, 'says the person asked for deep thought');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_told.php');
	pg_assert_true(preg_match('/if \(\$claude && function_exists\(\'ws_talk_think_told\'\)\) \{\s*\$parts = array_merge\(\$parts, ws_talk_think_told\(ws_talk_think_of\(\$row\)\)\);/', $source) === 1, 'Claude\'s talk brief tells it; Pinegrap AI has the header');

	$agent = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php');
	pg_assert_true(strpos($agent, '$think = ws_talk_think_told(ws_talk_think_of($row));') !== false, 'an app agent\'s brief tells it');

	$marks = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_think.php');
	pg_assert_false(strpos($marks, "AND agent = 'ai'") !== false, 'the foot for any assistant\'s answer');
}

function test_assistant_talk_think_asked()
{
	foreach (array(1, '1', true, 'true') as $on) {
		pg_assert_true(ws_talk_think_asked(array('think' => $on)), 'on: ' . var_export($on, true));
	}

	foreach (array(0, '0', '', 'yes', 2, array(1), null) as $off) {
		pg_assert_false(ws_talk_think_asked(array('think' => $off)), 'off: ' . var_export($off, true));
	}

	pg_assert_false(ws_talk_think_asked(array()), 'none sent');
	pg_assert_false(ws_talk_think_asked('think'), 'no request');
}

function test_assistant_talk_think_header()
{
	pg_assert_same(array('X-Pinegrap-Think: deep'), ws_ai_think_headers(true));
	pg_assert_same(array(), ws_ai_think_headers(false));

	pg_assert_false(ws_ai_thinking(), 'off by default');
	ws_ai_thinking(true);
	pg_assert_true(ws_ai_thinking(), 'set for one step');
	ws_ai_thinking(false);
	pg_assert_false(ws_ai_thinking(), 'cleared after it');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_true(strpos($source, 'ws_ai_think_headers(ws_ai_thinking())') !== false, 'ws_ai_http() adds the header');
	pg_assert_true(preg_match('/ws_ai_thinking\(ws_talk_think_of\(\$row\)\);\s*\$step = ws_request_carry\(function \(\) use \(\$row\) \{\s*return ws_ai_step\(\$row\);\s*\}\);\s*ws_ai_thinking\(false\);/', $source) === 1, 'set around one step and cleared');
}

function test_assistant_talk_think_lines()
{
	$out = array(
		array('id' => 10, 'mine' => true, 'quiet' => false),
		array('id' => 11, 'mine' => false, 'quiet' => false),
		array('id' => 12, 'mine' => false, 'quiet' => true),
		array('id' => 13, 'mine' => false, 'quiet' => false),
	);
	$marked = ws_talk_think_lines($out, array(10 => true, 11 => true, 12 => true));

	pg_assert_false(isset($marked[0]['thought']), 'never the person\'s own line');
	pg_assert_true(!empty($marked[1]['thought']), 'the answer');
	pg_assert_false(isset($marked[2]['thought']), 'never a quiet line');
	pg_assert_false(isset($marked[3]['thought']), 'an answer asked without it');
	pg_assert_same(array_slice($out, 0, 1), ws_talk_think_marks(array_slice($out, 0, 1)), 'no answer: no query, nothing marked');
}

function test_assistant_talk_think_kept_and_drawn()
{
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
	pg_assert_same(2, substr_count($panel, 'ws_talk_think_keep('), 'a line and a line with a file keep the mark');
	pg_assert_same(2, substr_count($panel, 'ws_talk_think_offered($key) && ws_talk_think_asked($request)'), 'only for an assistant that takes it');

	$words = pg_assistant_panel_words();
	foreach (array('think', 'think_tip', 'think_none', 'thought') as $key) {
		pg_assert_true(($words[$key] ?? '') !== '', 'word ' . $key);
	}

	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_true(strpos($talk, 'pg-icon-button pg-icon-button-sm pg-assistant-think') !== false, 'the look\'s icon toggle');
	pg_assert_true(strpos($talk, '(here === "panel") || (opts.place === "workspace")') !== false, 'in the panel\'s column and the Workspace\'s talk');
	pg_assert_true(strpos($talk, 'request.think = 1;') !== false, 'the line carries the mark');
	pg_assert_true(strpos($talk, 'words.thought') !== false, 'the answer\'s foot');
}
