<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily digest Pinegrap AI writes
 * (includes/workspace/digest_ai.php) that need no database: when it is due,
 * how its request is told from the others, in whose name it is asked, the
 * tools it may call, the instruction built from the topics and the words
 * as posted.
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

function test_workspace_digest_ai_due()
{
	$digest = ws_digest_normalize(array('on' => true, 'writer' => 'ai', 'hour' => 8, 'channel_id' => 4));

	pg_assert_true(ws_digest_ai_due($digest, 8, false), 'the hour came');
	pg_assert_true(ws_digest_ai_due($digest, 15, false), 'the hour passed and none was asked: a site whose job ran late still gets it');
	pg_assert_false(ws_digest_ai_due($digest, 7, false), 'before the hour');
	pg_assert_false(ws_digest_ai_due($digest, 9, true), 'already asked today');
	pg_assert_false(ws_digest_ai_due(array('on' => false) + $digest, 9, false), 'off');
	pg_assert_false(ws_digest_ai_due(array('writer' => 'claude') + $digest, 9, false), 'Claude writes it');
	pg_assert_false(ws_digest_ai_due(array('channel_id' => 0) + $digest, 9, false), 'no channel');
	pg_assert_false(ws_digest_ai_due(array('topics' => array()) + $digest, 9, false), 'no topic');
	pg_assert_true(ws_digest_ai_due(array('hour' => 0) + $digest, 0, false), 'at midnight');
}

function test_workspace_digest_ai_request_and_asker()
{
	$row = array('channel_id' => 4, 'message_id' => 0, 'note_id' => 0, 'task_id' => 0, 'page_id' => 0, 'note_text' => WS_CLAUDE_SUMMARY_MARK, 'agent' => 'ai');

	pg_assert_true(ws_digest_ai_is_request($row), 'the mark, by Pinegrap AI');
	pg_assert_false(ws_digest_ai_is_request(array('agent' => 'claude') + $row), 'Claude\'s summary');
	pg_assert_false(ws_digest_ai_is_request(array('message_id' => 12) + $row), 'a message that asked');
	pg_assert_false(ws_digest_ai_is_request(array('note_text' => 'daily summary please') + $row), 'no mark');

	pg_assert_same(5, ws_digest_ai_asker_id(array('by' => 5), 2), 'the administrator who switched it on');
	pg_assert_same(2, ws_digest_ai_asker_id(array('by' => 0), 2), 'switched on before that was kept: the owner of the application');
	pg_assert_same(0, ws_digest_ai_asker_id(array(), 0), 'nobody');
}

function test_workspace_digest_ai_tools()
{
	pg_assert_same(array('answer', 'fail', 'search_records', 'read_record', 'read_task', 'read_flow', 'read_flow_runs', 'read_memory'), ws_digest_ai_tool_names(array('mail', 'figures')), 'the sheet counts: no list_mail, no read_report, whatever the topics');

	foreach (ws_digest_ai_tool_names() as $name) {
		pg_assert_true(in_array($name, ws_ai_tool_names(), true), $name . ' is one of Pinegrap AI\'s tools');
		pg_assert_false(strpos($name, 'propose') === 0, $name . ' proposes nothing');
	}

	$make = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => 'x', 'parameters' => array('type' => 'object', 'properties' => (object) array(), 'required' => array())));
	};
	$tools = ws_digest_ai_tools(array($make('answer'), $make('fail'), $make('read_record'), $make('propose_change'), $make('add_task_note'), $make('read_mail_conversation'), $make('list_mail'), $make('read_report'), $make('read_flow_runs')), array('mail', 'figures'));
	$names = array_map(function ($tool) {
		return $tool['function']['name'];
	}, $tools);

	pg_assert_same(array('answer', 'fail', 'read_record', 'read_flow_runs'), $names, 'nothing that writes, proposes, counts mail or reads a report');
	pg_assert_same(array('text'), $tools[0]['function']['parameters']['required'], 'the answer is text only');
}

function test_workspace_digest_ai_instruction()
{
	$rows = array(
		ws_digest_sheet_row('waiting', 'orders', 'Paid and not shipped for over two working days: waiting 4 days.', '<#order:12>'),
		ws_digest_sheet_row('broke', 'flows', 'Flow "Welcome" (id 3): 2 runs failed since yesterday.'),
	);
	$text = ws_digest_ai_instruction($rows, 'Turkish');

	pg_assert_contains('<<<digest sheet', $text, 'the sheet is a data block');
	pg_assert_contains('- [waiting] Paid and not shipped for over two working days: waiting 4 days. <#order:12>', $text, 'a row with its kind and tag');
	pg_assert_contains('- [broke] Flow "Welcome"', $text, 'the broken flow');
	pg_assert_contains('At most 5 lines', $text, 'five lines');
	pg_assert_contains('Rows that are one event become one line', $text, 'rows joined');
	pg_assert_contains('ends with what to do', $text, 'a line ends with what to do');
	pg_assert_contains('Never a line that only counts, never a zero, never "nothing new"', $text, 'no counting line');
	pg_assert_contains('open a row\'s record with your tools', $text, 'a record may be opened for the reason');
	pg_assert_contains('Never a customer\'s name or address', $text, 'the mail rule');
	pg_assert_contains('Mention nobody', $text, 'mentions nobody');
	pg_assert_contains('Propose nothing', $text, 'proposes nothing');
	pg_assert_contains('Write in Turkish.', $text, 'the site\'s language');
	pg_assert_false(strpos($text, 'list_mail') !== false, 'no tool counts');
}

function test_workspace_digest_ai_text()
{
	pg_assert_same("3 new orders <#order:12>\nNo flow failed", ws_digest_ai_text("<@user:5> 3 new orders <#order:12>\n\n  No flow failed  "), 'a mention and empty lines taken out');
	pg_assert_same('Sales team: 4 mails', ws_digest_ai_text('@everyone Sales team: 4 mails <@dept:2>'), '@everyone and a department taken out');
	pg_assert_same('a@everyone.com', ws_digest_ai_text('a@everyone.com'), 'an address is not a mention');

	$lines = implode("\n", array_map(function ($n) {
		return 'line ' . $n;
	}, range(1, 12)));
	pg_assert_same(5, WS_DIGEST_AI_LINES, 'five lines');
	pg_assert_same(5, count(explode("\n", ws_digest_ai_text($lines))), 'at most five lines');
}
