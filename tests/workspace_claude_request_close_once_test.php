<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that Claude's request routes and Pinegrap AI's in-site fail close a
 * request before they write anything under it (includes/workspace/
 * api_claude.php, ai.php), so a second answer or fail, or one racing a
 * Cancel, the day's expiry or a clear, writes nothing and answers 409 closed.
 * They read the functions' source and need no database.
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

// A function's source without its comment lines.
function workspace_claude_close_once_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

// Asserts that $source closes with $update (a conditional status update)
// before $write, and answers 409 closed when no row changed.
function workspace_claude_close_once_test_order($source, $update, $write, $label)
{
	$close = strpos($source, $update);
	$at = strpos($source, $write);
	$checked = ($close === false) ? false : strpos($source, 'mysqli_affected_rows(db::$con) < 1', $close);

	pg_assert_true(($close !== false) && ($at !== false) && ($close < $at), $label . ': closed before it writes');
	pg_assert_contains("AND status IN ('queued', 'sent', 'running')", (string) substr($source, (int) $close, 400), $label . ': only an open request is closed');
	pg_assert_true(($checked !== false) && ($checked < $at), $label . ': a request closed meanwhile is caught before the write');
	pg_assert_true(strrpos(substr($source, 0, (int) $close), 'api_dry_run_stop(') !== false, $label . ': a dry run stops before the close');

	return (int) $checked;
}

function test_workspace_claude_answer_in_channel_closes_before_writing()
{
	$answer = workspace_claude_close_once_test_source('ws_api_claude_answer');
	$channel = (string) substr($answer, (int) strpos($answer, '$place = ws_api_claude_channel('));
	$closes = strpos($channel, "\$options['closes'] = array(");
	$write = strpos($channel, 'ws_talk_answer_send($');

	pg_assert_true(($closes !== false) && ($write !== false) && ($closes < $write), 'closed in the transaction that writes its message');
	pg_assert_true(strrpos(substr($channel, 0, (int) $closes), 'api_dry_run_stop(') !== false, 'a dry run stops before the close');
	pg_assert_contains("api_fail(409, 'closed'", (string) substr($channel, (int) $write), 'a second answer gets 409 closed');
	pg_assert_contains('ws_api_claude_cards_store(', (string) substr($channel, (int) $closes, $write - $closes), 'its drafts and cards are written with it');
}

function test_workspace_claude_answer_in_note_closes_once()
{
	$answer = workspace_claude_close_once_test_source('ws_api_claude_answer');
	$start = (int) strpos($answer, "(int) (\$row['note_id'] ?? 0) > 0");
	$note = (string) substr($answer, $start, (int) strpos($answer, "(int) (\$row['task_id'] ?? 0) > 0") - $start);
	$close = strpos($note, 'ws_ai_note_answer($row, ');
	$checked = strpos($note, "if (!\$kept['closed'])");

	pg_assert_true(($close !== false) && ($checked !== false) && ($close < $checked) && ($checked < strpos($note, 'ws_notify(')), 'closed, then asked whether this call closed it, then told');
	pg_assert_true(strrpos(substr($note, 0, (int) $close), 'api_dry_run_stop(') !== false, 'a dry run stops before the close');
	pg_assert_contains("api_fail(409, 'closed'", (string) substr($note, (int) $checked, 200), 'a second answer gets 409 closed');

	// The one close of both assistants: under a lock, only an open request,
	// and the cards go to the talk before the note's words are kept.
	$one = workspace_claude_close_once_test_source('ws_ai_note_answer');
	pg_assert_true(strpos($one, 'GET_LOCK(') < strpos($one, 'SELECT status FROM ws_ai_requests'), 'read again under the lock');
	pg_assert_true(strpos($one, 'SELECT status FROM ws_ai_requests') < strpos($one, 'ws_ai_note_talk_post('), 'before anything is written');
	pg_assert_true(strpos($one, 'ws_ai_note_talk_post(') < strpos($one, "UPDATE ws_ai_requests SET status = 'answered'"), 'the note is never answered without its link');
	pg_assert_contains("AND status IN ('queued', 'sent', 'running')", $one, 'only an open request is closed');
}

function test_workspace_claude_answer_no_answer_closes_once()
{
	$close = workspace_claude_close_once_test_source('ws_api_claude_close_unanswered');
	$checked = workspace_claude_close_once_test_order($close, "UPDATE ws_ai_requests SET status = 'answered'", 'ws_claude_react(', 'no answer needed');

	pg_assert_contains("api_fail(409, 'closed'", (string) substr($close, $checked, 200), 'a second close gets 409 closed');
}

function test_workspace_claude_fail_closes_before_writing()
{
	$fail = workspace_claude_close_once_test_source('ws_api_claude_fail');
	$channel = (string) substr($fail, (int) strpos($fail, '$told = '));
	$checked = workspace_claude_close_once_test_order($channel, "UPDATE ws_ai_requests SET status = 'failed'", 'ws_talk_answer_send(', 'a fail');

	pg_assert_contains("api_fail(409, 'closed'", (string) substr($channel, $checked, 200), 'a second fail gets 409 closed');
	pg_assert_true(strpos($channel, "ws_task_delegation_told(\$row, 'failed')") > $checked, 'the task\'s asker is told once');
}

function test_workspace_ai_finish_fail_closes_before_writing()
{
	$fail = workspace_claude_close_once_test_source('ws_ai_finish_fail');
	$close = strpos($fail, "UPDATE ws_ai_requests SET status = 'failed'");
	$write = strpos($fail, 'ws_talk_answer_send(');
	$checked = ($close === false) ? false : strpos($fail, '$closed = (mysqli_affected_rows(db::$con) > 0);', $close);

	pg_assert_true(($close !== false) && ($write !== false) && ($close < $write), 'closed before the reason is written');
	pg_assert_contains("AND status IN ('queued', 'sent', 'running')", (string) substr($fail, (int) $close, 400), 'only an open request is closed');
	pg_assert_true(($checked !== false) && ($checked < $write), 'the close is read before the write');
	pg_assert_contains('if ($closed && $writer)', (string) substr($fail, (int) $checked, $write - (int) $checked), 'a request closed meanwhile gets no line');
	pg_assert_contains('return $closed;', $fail, 'it says whether it closed the request');
}
