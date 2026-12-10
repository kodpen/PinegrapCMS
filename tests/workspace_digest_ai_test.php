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
	pg_assert_same(array('answer', 'fail', 'search_records', 'read_record', 'read_task', 'list_mail'), ws_digest_ai_tool_names(array('mail', 'orders')), 'reading tools of the topics chosen');
	pg_assert_same(array('answer', 'fail', 'search_records', 'read_record', 'read_task', 'read_flow_runs', 'read_flow'), ws_digest_ai_tool_names(array('flows')), 'a flow is found before its runs are read');

	foreach (ws_digest_ai_tool_names(array_keys(ws_digest_topics())) as $name) {
		pg_assert_true(in_array($name, ws_ai_tool_names(), true), $name . ' is one of Pinegrap AI\'s tools');
		pg_assert_false(strpos($name, 'propose') === 0, $name . ' proposes nothing');
	}

	$make = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => 'x', 'parameters' => array('type' => 'object', 'properties' => (object) array(), 'required' => array())));
	};
	$tools = ws_digest_ai_tools(array($make('answer'), $make('fail'), $make('read_record'), $make('propose_change'), $make('add_task_note'), $make('read_mail_conversation'), $make('list_mail')), array('mail'));
	$names = array_map(function ($tool) {
		return $tool['function']['name'];
	}, $tools);

	pg_assert_same(array('answer', 'fail', 'read_record', 'list_mail'), $names, 'nothing that writes, proposes or reads a mail\'s words');
	pg_assert_same(array('text'), $tools[0]['function']['parameters']['required'], 'the answer is text only');
}

function test_workspace_digest_ai_instruction()
{
	$text = ws_digest_ai_instruction(array('figures', 'mail'), 'Turkish');

	pg_assert_contains('list_mail', $text, 'the mail topic');
	pg_assert_contains('read_report', $text, 'the figures topic');
	pg_assert_false(strpos($text, 'list_waiting') !== false, 'a topic not chosen is not asked');
	pg_assert_true(strpos($text, 'list_mail') < strpos($text, 'read_report'), 'in the topics\' order');
	pg_assert_contains('At most 8 lines', $text, 'eight lines');
	pg_assert_contains('Never a customer\'s address', $text, 'no customer address or mail text');
	pg_assert_contains('Mention nobody', $text, 'mentions nobody');
	pg_assert_contains('Propose nothing', $text, 'proposes nothing');
	pg_assert_contains('Write in Turkish.', $text, 'the site\'s language');
}

function test_workspace_digest_ai_text()
{
	pg_assert_same("3 new orders <#order:12>\nNo flow failed", ws_digest_ai_text("<@user:5> 3 new orders <#order:12>\n\n  No flow failed  "), 'a mention and empty lines taken out');
	pg_assert_same('Sales team: 4 mails', ws_digest_ai_text('@everyone Sales team: 4 mails <@dept:2>'), '@everyone and a department taken out');
	pg_assert_same('a@everyone.com', ws_digest_ai_text('a@everyone.com'), 'an address is not a mention');

	$lines = implode("\n", array_map(function ($n) {
		return 'line ' . $n;
	}, range(1, 12)));
	pg_assert_same(8, count(explode("\n", ws_digest_ai_text($lines))), 'at most eight lines');
}
