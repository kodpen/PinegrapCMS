<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily summary Claude writes for the Assistant card
 * (includes/workspace/claude.php) that need no database: when it is due,
 * how its request is told from the others, and what the routine is told
 * about it. Its hour and channel are the daily digest's
 * (tests/workspace_digest_test.php).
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function test_workspace_claude_summary_due()
{
	pg_assert_true(ws_claude_summary_due(9, 4, 9, false), 'the hour came');
	pg_assert_true(ws_claude_summary_due(9, 4, 15, false), 'the hour passed and none was asked: a site whose job ran late still gets it');
	pg_assert_false(ws_claude_summary_due(9, 4, 8, false), 'before the hour');
	pg_assert_false(ws_claude_summary_due(9, 4, 10, true), 'already asked today');
	pg_assert_false(ws_claude_summary_due(WS_CLAUDE_SUMMARY_OFF, 4, 23, false), 'off');
	pg_assert_false(ws_claude_summary_due(0, 0, 12, false), 'no channel');
}

// A summary that failed is asked again the same day, a bounded number of
// times; one waiting or answered is not asked twice.
function test_workspace_claude_summary_due_after_a_failure()
{
	pg_assert_true(ws_claude_summary_due(9, 4, 10, false, 1), 'one failed today: asked again');
	pg_assert_true(ws_claude_summary_due(9, 4, 10, false, WS_CLAUDE_SUMMARY_TRIES - 1), 'the last try');
	pg_assert_false(ws_claude_summary_due(9, 4, 10, false, WS_CLAUDE_SUMMARY_TRIES), 'every try failed: the next day');
	pg_assert_false(ws_claude_summary_due(9, 4, 10, true, 1), 'a later one waits or was answered');

	$queue = workspace_claude_summary_test_source('ws_claude_summary_queue');

	pg_assert_contains("status IN ('failed', 'cancelled')", $queue, 'the failed ones are counted apart');
}

// The brief of the summary (GET /workspace/claude/requests/{id}/brief):
// no message asked, so the channel's words and the summary's instruction.
function test_workspace_claude_summary_brief()
{
	$parts = ws_claude_summary_brief_parts('the channel lines', 'the people', array('the memory', ''));
	$text = implode("\n", $parts);

	pg_assert_contains(pg_ai_data_block('channel', 'the channel lines'), $text, 'the channel\'s words');
	pg_assert_contains(pg_ai_data_block('people', 'the people'), $text);
	pg_assert_contains('the memory', $text);
	pg_assert_contains(pg_ai_data_block('request', ws_claude_summary_instruction()), $text, 'the instruction is the request');
	pg_assert_false(strpos($text, 'The request (message') !== false, 'no message asked');

	// ws_ai_briefing() takes the summary before it reads a message.
	$briefing = workspace_claude_summary_test_source('ws_ai_briefing');
	$branch = strpos($briefing, 'ws_claude_is_summary_request($row)');

	pg_assert_true($branch !== false, 'the summary has a branch of its own');
	pg_assert_true($branch < strpos($briefing, "ws_message(\$row['message_id'])"), 'before the message is read');
	pg_assert_contains('ws_claude_summary_brief_parts(', $briefing);
}

// The routine is told only of calls its key may make.
function test_workspace_claude_summary_routine_scopes()
{
	$prompt = ws_claude_routine_prompt('https://shop.example/pinegrap/integration.php');

	pg_assert_false(strpos($prompt, 'GET /meta') !== false, 'the key holds no meta:read');
	pg_assert_false(in_array('meta:read', ws_claude_required_scopes(), true));
}

function workspace_claude_summary_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

function test_workspace_claude_is_summary_request()
{
	$row = array('channel_id' => 4, 'message_id' => 0, 'note_id' => 0, 'task_id' => 0, 'note_text' => WS_CLAUDE_SUMMARY_MARK);

	pg_assert_true(ws_claude_is_summary_request($row));
	pg_assert_false(ws_claude_is_summary_request(array('message_id' => 7) + $row), 'somebody asked in a message');
	pg_assert_false(ws_claude_is_summary_request(array('note_id' => 2) + $row), 'asked in a note');
	pg_assert_false(ws_claude_is_summary_request(array('task_id' => 2) + $row), 'a run on a task');
	pg_assert_false(ws_claude_is_summary_request(array('page_id' => 2) + $row), 'asked about a page');
	pg_assert_false(ws_claude_is_summary_request(array('note_text' => 'daily summary please') + $row), 'words, not the mark');
	pg_assert_false(ws_claude_is_summary_request(array('channel_id' => 0) + $row), 'no channel');
}

function test_workspace_claude_summary_in_the_instructions()
{
	$prompt = ws_claude_routine_prompt('https://shop.example/pinegrap/integration.php');

	pg_assert_contains('"summary": true', $prompt);
	pg_assert_contains('nobody mentioned', $prompt);
	pg_assert_contains('exactly three lines', ws_claude_summary_instruction());
}
