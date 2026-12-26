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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_ai.php');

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

	$queue = workspace_claude_summary_test_source('ws_claude_summary_wanted');

	pg_assert_contains("status IN ('failed', 'cancelled')", $queue, 'the failed ones are counted apart');
}

// The brief of the summary (GET /workspace/claude/requests/{id}/brief):
// no message asked, so the channel's words and the summary's instruction.
function test_workspace_claude_summary_brief()
{
	$sheet = array(
		ws_digest_sheet_row('waiting', 'orders', 'A refund asked for and not answered: waiting 4 days.', '<#order:12>'),
		ws_digest_sheet_row('broke', 'flows', 'Flow "Welcome" (id 3): 2 runs failed since yesterday.'),
	);
	$parts = ws_claude_summary_brief_parts('the channel lines', 'the people', array('the memory', ''), '', $sheet);
	$text = implode("\n", $parts);

	pg_assert_contains(pg_ai_data_block('channel', 'the channel lines'), $text, 'the channel\'s words');
	pg_assert_contains(pg_ai_data_block('people', 'the people'), $text);
	pg_assert_contains('the memory', $text);
	pg_assert_contains(pg_ai_data_block('request', ws_claude_summary_instruction()), $text, 'the instruction is the request');
	pg_assert_false(strpos($text, 'The request (message') !== false, 'no message asked');
	pg_assert_contains(pg_ai_data_block('digest sheet', ws_digest_sheet_text($sheet)), $text, 'the sheet as a data block');
	pg_assert_true(strpos($text, '<<<digest sheet>>>') > strpos($text, '<<<end request>>>'), 'below the request, not inside it');
	pg_assert_contains('- [waiting] A refund asked for and not answered: waiting 4 days. <#order:12>', $text, 'a row with its kind and tag');

	// Settled after the claim: nothing to write from.
	$empty = implode("\n", ws_claude_summary_brief_parts('c', 'p', array(), '', array()));
	pg_assert_contains('{"no_answer": true}', $empty, 'an empty sheet writes nothing');
	pg_assert_false(strpos($text, 'no_answer') !== false, 'a sheet with rows is answered');

	// ws_ai_briefing() takes the summary before it reads a message.
	$briefing = workspace_claude_summary_test_source('ws_ai_briefing');
	$branch = strpos($briefing, 'ws_claude_is_summary_request($row)');

	pg_assert_true($branch !== false, 'the summary has a branch of its own');
	pg_assert_true($branch < strpos($briefing, "ws_message(\$row['message_id'])"), 'before the message is read');
	pg_assert_contains('ws_claude_summary_brief_parts(', $briefing);
}

// Claude is told what Pinegrap AI is told, from the same lines.
function test_workspace_claude_summary_shares_the_rules()
{
	$claude = ws_claude_summary_instruction();
	$ai = ws_digest_ai_instruction(array(ws_digest_sheet_row('waiting', 'mail', 'x')), ws_ai_language_name());

	foreach (array_merge(ws_digest_ai_ask_lines(), ws_digest_ai_rule_lines(ws_ai_language_name())) as $line) {
		pg_assert_contains($line, $claude, 'Claude');
		pg_assert_contains($line, $ai, 'Pinegrap AI');
	}

	pg_assert_contains('At most ' . WS_DIGEST_AI_LINES . ' lines', $claude);
	pg_assert_contains('never "nothing new"', $claude);
	pg_assert_contains('ends with what to do', $claude);
	pg_assert_contains('/workspace/claude/requests/7/brief', ws_claude_summary_text(7), 'message.text points at the brief');
	pg_assert_false(strpos(ws_claude_summary_text(7), '<#') !== false, 'and holds no tag to resolve');
}

// Nothing on the sheet queues no request, on every try, and the day is
// marked so the sheet is gathered once.
function test_workspace_claude_summary_quiet_day()
{
	$row = ws_digest_sheet_row('waiting', 'mail', 'x');

	pg_assert_same('', ws_digest_claude_nothing(array('topics' => array('mail'), 'rows' => array($row))), 'a row asks');
	pg_assert_same(lang('Nothing needs you today.'), ws_digest_claude_nothing(array('topics' => array('mail'), 'rows' => array())), 'an empty sheet');
	pg_assert_same(lang('None of the digest\'s topics can be read for the owner of Claude\'s application.'), ws_digest_claude_nothing(array('topics' => array(), 'rows' => array())), 'no topic: the reason, not a quiet day');

	pg_assert_contains('ws_digest_sheet_quiet(', workspace_claude_summary_test_source('ws_claude_summary_wanted'), 'a marked day is not wanted');

	$queue = workspace_claude_summary_test_source('ws_claude_summary_queue_write');
	$quiet = strpos($queue, 'ws_claude_summary_wanted(');
	$gather = strpos($queue, 'ws_digest_claude_gather(');
	$mark = strpos($queue, 'ws_digest_sheet_mark_quiet(');
	$insert = strpos($queue, 'INSERT INTO ws_ai_requests');

	pg_assert_true(($quiet !== false) && ($quiet < $gather), 'a marked day gathers nothing');
	pg_assert_true(($gather < $mark) && ($mark < $insert), 'gathered and marked before a request is made, a first one or a retry');

	// A request that waited through a daily limit is looked at again as a
	// run takes it.
	$claim = workspace_claude_summary_test_source('ws_api_claude_claim');
	pg_assert_true(strpos($claim, 'ws_digest_claude_nothing(') < strpos($claim, "SET status = 'running'"), 'before the claim');
}

// What Claude may be told of is asked of Claude's key and channels, not of
// Pinegrap AI's.
function test_workspace_claude_summary_reads_as_claude()
{
	$types = array('order' => array('label' => 'Order'), 'product' => array('label' => 'Product'), 'task' => array('label' => 'Task'));

	pg_assert_same(array('task' => 'Task'), ws_digest_claude_types_held($types, ws_claude_required_scopes()), 'the required scopes read no order');
	pg_assert_same(array('order' => 'Order'), ws_digest_claude_types_held($types, array('orders:read')), 'a key that reads orders');

	$member = array('id' => 1, 'member' => true, 'role' => 0);
	$public = array('id' => 9, 'kind' => 'public', 'claude_access' => 0, 'ai_access' => 2);

	pg_assert_true(ws_digest_claude_channel_reached($member, $public), 'open to Claude, closed to Pinegrap AI');
	pg_assert_false(ws_digest_claude_channel_reached($member, array('claude_access' => 2, 'ai_access' => 1) + $public), 'closed to Claude');
	pg_assert_false(ws_digest_claude_channel_reached($member, array('kind' => 'direct') + $public), 'a direct message');
	pg_assert_false(ws_digest_claude_channel_reached($member, array('kind' => 'mailbox', 'claude_access' => 1) + $public), 'a box\'s own room');
	pg_assert_false(ws_digest_claude_channel_reached($member, null), 'no channel');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/digest_claude.php');
	pg_assert_false((bool) preg_match('/ws_ai_app\(|ws_ai_channel_allowed\(|ws_ai_loop_channel_allowed\(/', $source), 'none of Pinegrap AI\'s gates');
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
	pg_assert_contains('Its brief holds the digest sheet', $prompt);
	pg_assert_contains('write from the sheet', $prompt);
	pg_assert_false(strpos($prompt, 'first three lines') !== false, 'the card shows every line');
}
