<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant is told of a person's talk with it
 * (includes/workspace/assistant_talk_told.php): the newest turns whole,
 * older ones one line each, the cut at the limit, the person's limit and
 * its ceiling, Compress's mark, no line of another person, nothing before a
 * New conversation, the read of the talk only for an open request of its
 * own asker, and the actions kept to the talk's person. Reading the rows
 * needs the database and is held in source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A talk of person 5: n turns, each a question, an answer and, for every
// third, a card on the answer.
function workspace_assistant_talk_told_test_talk($n, $words = 'Question')
{
	$rows = array();
	$requests = array();
	$cards = array();

	for ($i = 1; $i <= $n; $i++) {
		$q = $i * 10;
		$rows[] = array('id' => $q, 'sender_kind' => 'user', 'sender_id' => 5, 'created_at' => 1700000000 + $i * 60, 'text' => $words . ' ' . $i, 'place' => 'Orders');
		$rows[] = array('id' => $q + 1, 'sender_kind' => 'app', 'sender_id' => 2, 'created_at' => 1700000000 + $i * 60 + 5, 'text' => 'Answer ' . $i, 'place' => 'Orders');
		$requests[$q] = array('status' => 'answered', 'reply_message_id' => $q + 1, 'error' => '');

		if ($i % 3 === 0) {
			$cards[$q + 1][] = ws_talk_card(array('record_type' => 'order', 'action' => 'update', 'record_id' => 1000 + $i, 'status' => 'pending',
				'fields' => json_encode(array('a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5, 'f' => 6, 'g' => 7))));
		}
	}

	return ws_talk_turns($rows, 5, $requests, $cards);
}

function test_workspace_assistant_talk_told_turns_pair_question_and_answer()
{
	$rows = array(
		array('id' => 10, 'sender_kind' => 'user', 'sender_id' => 5, 'created_at' => 1, 'text' => 'First', 'place' => 'Orders'),
		// Asked while the first ran: its answer comes after the second line.
		array('id' => 12, 'sender_kind' => 'user', 'sender_id' => 5, 'created_at' => 2, 'text' => 'Second', 'place' => ''),
		array('id' => 13, 'sender_kind' => 'app', 'sender_id' => 2, 'created_at' => 3, 'text' => 'Answer to first', 'place' => ''),
		array('id' => 14, 'sender_kind' => 'app', 'sender_id' => 2, 'created_at' => 4, 'text' => 'Answer to second', 'place' => ''),
	);
	$requests = array(10 => array('status' => 'answered', 'reply_message_id' => 13, 'error' => ''), 12 => array('status' => 'answered', 'reply_message_id' => 14, 'error' => ''));
	$turns = ws_talk_turns($rows, 5, $requests, array(13 => array(array('title' => 'update order #7', 'state' => 'applied', 'rows' => array('status: shipped')))));

	pg_assert_same(2, count($turns));
	pg_assert_same('Answer to first', $turns[0]['answer'], 'an answer finds its question through its request');
	pg_assert_same('Answer to second', $turns[1]['answer']);
	pg_assert_same('update order #7', $turns[0]['cards'][0]['title'], 'the card of the answer belongs to its turn');
	pg_assert_same('Orders', $turns[0]['place']);

	$open = ws_talk_turns(array($rows[0]), 5, array(10 => array('status' => 'running', 'reply_message_id' => 0, 'error' => '')));
	pg_assert_same('(not answered yet)', $open[0]['answer']);
	$failed = ws_talk_turns(array($rows[0]), 5, array(10 => array('status' => 'failed', 'reply_message_id' => 0, 'error' => 'No model')));
	pg_assert_contains('No model', $failed[0]['answer']);
}

function test_workspace_assistant_talk_told_no_line_of_another_person()
{
	$rows = array(
		array('id' => 10, 'sender_kind' => 'user', 'sender_id' => 5, 'created_at' => 1, 'text' => 'Mine', 'place' => ''),
		array('id' => 11, 'sender_kind' => 'app', 'sender_id' => 2, 'created_at' => 2, 'text' => 'Answer', 'place' => ''),
		array('id' => 12, 'sender_kind' => 'user', 'sender_id' => 9, 'created_at' => 3, 'text' => 'Somebody else', 'place' => ''),
		array('id' => 13, 'sender_kind' => 'app', 'sender_id' => 2, 'created_at' => 4, 'text' => 'To somebody else', 'place' => ''),
	);
	$turns = ws_talk_turns($rows, 5);
	$text = ws_talk_told_text($turns, 100000)['text'];

	pg_assert_same(1, count($turns));
	pg_assert_true(strpos($text, 'Somebody else') === false);
	pg_assert_true(strpos($text, 'To somebody else') === false, 'nothing after another person\'s line joins a turn by its place');
	pg_assert_same(array(), ws_talk_turns($rows, 0), 'no person, no turn');

	$read = ws_talk_read_pick(array_reverse($rows), 5);
	pg_assert_same(array(13, 11, 10), array_column($read['lines'], 'id'), 'a read leaves another person\'s line out');
}

// The invoices the newest turns name, whose orders are looked at
// (ws_erp_payment_talk_told()).
function test_workspace_assistant_talk_told_the_invoices_named_last()
{
	$turn = function ($words, $answer = '', $asked_on = '') { return array('words' => $words, 'answer' => $answer, 'asked_on' => $asked_on); };

	pg_assert_same(array(), ws_talk_told_invoices(array()));
	pg_assert_same(array(), ws_talk_told_invoices(array($turn('Order <#order:12>', 'Invoice ABC7 [hidden]'))));
	pg_assert_same(array(4), ws_talk_told_invoices(array($turn('Whose is ABC7?', 'Invoice ABC7 <#invoice:4> is of order 1042 <#order:12>, <#invoice:4>.'))));
	pg_assert_same(array(6), ws_talk_told_invoices(array($turn('Whose is this?', 'The buyer\'s.', 'panel:edit_erp_invoice.php <#invoice:6>'))), 'asked on its screen');
	pg_assert_same(array(3, 2, 1), ws_talk_told_invoices(array($turn('<#invoice:9>'), $turn('<#invoice:1>'), $turn('<#invoice:2>'), $turn('<#invoice:3>'))), 'the newest 3 turns, the last one first');
	pg_assert_same(range(1, 5), ws_talk_told_invoices(array($turn('', '<#invoice:' . implode('> <#invoice:', range(1, 40)) . '>'))), 'at most 5');

	// Behind the turns, so the start the provider has cached stands; nothing
	// is loaded without the ERP module or a tag.
	$source = pg_test_function_source('ws_talk_told_parts');
	$told = strpos($source, 'ws_erp_payment_talk_told($invoices, $asker, ');
	pg_assert_true(($told !== false) && ($told > strpos($source, 'pg_ai_data_block(WS_TALK_TOLD_BLOCK')));
	pg_assert_contains("\$invoices = (defined('ERP_ENABLED') && ERP_ENABLED) ? ws_talk_told_invoices(\$turns) : array();", $source);
	pg_assert_true((bool) preg_match('/if \(\$invoices\) \{\s+require_once\(PG_FUNCTIONS_DIR \. \'\/includes\/workspace\/change_erp_payment\.php\'\);/', $source));
}

function test_workspace_assistant_talk_told_whole_turns_and_lines()
{
	$turns = workspace_assistant_talk_told_test_talk(3);
	$told = ws_talk_told_text($turns, 100000);

	pg_assert_same(3, $told['whole'], 'all fit: every turn whole');
	pg_assert_same(0, $told['shortened']);
	pg_assert_contains("Turn 10 · " . date('Y-m-d H:i', 1700000060) . " · asked on: Orders\nPerson: Question 1\nAssistant: Answer 1", $told['text']);
	pg_assert_contains('Card "update order #1003" (pending)', $told['text'], 'a card with its title and state');
	pg_assert_contains('  - f: 6', $told['text']);
	pg_assert_true(strpos($told['text'], '  - g: 7') === false, 'a card tells its first 6 rows');

	$line = ws_talk_turn_line(array('id' => 4, 'at' => 0, 'place' => '', 'words' => str_repeat('w', 300), 'answer' => str_repeat('a', 300), 'cards' => array()));
	pg_assert_contains('"' . str_repeat('w', 119) . '…"', $line, 'the words cut to 120');
	pg_assert_contains('answered "' . str_repeat('a', 99) . '…"', $line, 'the answer cut to 100');

	$card_line = ws_talk_turn_line($turns[2]);
	pg_assert_contains('card "update order #1003" (pending)', $card_line, 'a line tells its cards, not the answer');
}

function test_workspace_assistant_talk_told_cut_at_the_limit()
{
	$turns = workspace_assistant_talk_told_test_talk(12, str_repeat('long words ', 40));
	$all = ws_talk_told_text($turns, 1000000);
	$cut = ws_talk_told_text($turns, 900);

	pg_assert_same(12, $all['whole']);
	pg_assert_true($cut['tokens'] <= 900, 'the block fits its limit');
	pg_assert_true($cut['shortened'] > 0, 'the oldest whole turns became lines');
	pg_assert_true($cut['whole'] >= 1);
	pg_assert_contains('Older turns, one line each:', $cut['text']);
	pg_assert_contains('Turn 120 · ', $cut['text'], 'the newest turn stays whole');
	pg_assert_true(strpos($cut['text'], 'Older turns') < strpos($cut['text'], 'Turn '), 'oldest first');

	$many = ws_talk_told_text(workspace_assistant_talk_told_test_talk(60), 1);
	pg_assert_true($many['lines'] <= WS_TALK_TOLD_LINES, 'at most 40 lines');
	pg_assert_true($many['left_out'] >= 20, 'older than those are not told');
	pg_assert_same(array('text' => '', 'tokens' => 0, 'whole' => 0, 'lines' => 0, 'left_out' => 0, 'shortened' => 0), ws_talk_told_text(array(), 1000));
}

function test_workspace_assistant_talk_told_limit_and_ceiling()
{
	$ai = ws_talk_limit_view(0, 'ai');
	pg_assert_same(32768, $ai['limit'], 'unset: a quarter of Pinegrap AI\'s window');
	pg_assert_same(50000, ws_talk_limit_view(0, 'claude')['limit'], 'a quarter of Claude\'s');

	pg_assert_same(60000, ws_talk_limit_view(60000, 'ai')['limit'], 'the person\'s own');
	$high = ws_talk_limit_view(300000, 'ai');
	pg_assert_same(131072 - WS_TALK_TOLD_RESERVE, $high['limit'], 'never above the window less the room the rest needs');
	pg_assert_true($high['cut']);
	pg_assert_same(20000, ws_talk_limit_view(30000, 'claude', 20000)['limit'], 'the site\'s cap lowers the ceiling');
	pg_assert_same(20000, ws_talk_limit_view(0, 'claude', 20000)['limit'], 'the default as well');

	pg_assert_same(array('do' => 'show', 'tokens' => 0), ws_talk_limit_parse(''));
	pg_assert_same(array('do' => 'off', 'tokens' => 0), ws_talk_limit_parse('off'));
	pg_assert_same(array('do' => 'set', 'tokens' => 300000), ws_talk_limit_parse('300,000'));
	pg_assert_same('bad', ws_talk_limit_parse('12')['do'], 'below the smallest');
	pg_assert_same('bad', ws_talk_limit_parse('lots')['do']);

	// A separator only between groups of three digits.
	foreach (array('120000', '120,000', '120.000', '120 000', '120_000', "120\u{00A0}000", '1,200,000') as $typed) {
		pg_assert_same('set', ws_talk_limit_parse($typed)['do'], $typed);
	}
	pg_assert_same(120000, ws_talk_limit_parse('120 000')['tokens']);
	pg_assert_same(1200000, ws_talk_limit_parse('1.200.000')['tokens']);

	foreach (array('1000.5', '50,00', '1,0000', ',120000', '120000.', '120,,000', '12,000.5') as $typed) {
		pg_assert_same(array('do' => 'bad', 'tokens' => 0), ws_talk_limit_parse($typed), $typed);
	}
}

function test_workspace_assistant_talk_told_compress_mark()
{
	$turns = workspace_assistant_talk_told_test_talk(6);
	$mark = ws_talk_compress_mark($turns);

	pg_assert_same(40, $mark, 'every turn but the newest 2');
	pg_assert_same($mark, ws_talk_compress_mark($turns), 'pressed twice with no line between is one mark');
	pg_assert_same(0, ws_talk_compress_mark(array_slice($turns, 0, 2)), 'nothing to compress');

	$told = ws_talk_told_text($turns, 100000, $mark);
	pg_assert_same(2, $told['whole']);
	pg_assert_same(4, $told['shortened']);

	$compress = pg_test_function_source('ws_talk_compress');
	pg_assert_contains('GREATEST(assistant_compact_after', $compress, 'the mark only moves forward');
}

function test_workspace_assistant_talk_told_nothing_before_a_new_conversation()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');
	pg_assert_contains("AND id > '\" . ws_channel_floor((int) \$channel['id']) . \"'", pg_test_function_source('ws_talk_lines_sql'), 'turns and reads start after the last version');
	pg_assert_contains('ws_talk_lines_sql($channel)', pg_test_function_source('ws_talk_lines'));
	pg_assert_contains('ws_talk_lines(', pg_test_function_source('ws_talk_told_turns'));
	pg_assert_contains('ws_talk_lines(', pg_test_function_source('ws_talk_read_lines'));

	$new = pg_test_function_source('ws_talk_new');
	pg_assert_contains('ws_channel_clear_span(', $new, 'no line since the last version: no second one');
	pg_assert_contains('ws_channel_clear($viewer, $channel, ws_conversation_name_now($viewer, $channel))', $new, 'kept under its first words');
	pg_assert_contains('ws_channel_is_assistant_talk($channel)', pg_test_function_source('ws_can_clear_channel'), 'its person clears a talk');
}

function test_workspace_assistant_talk_told_read_only_for_its_asker()
{
	$talk = array('id' => 7, 'kind' => 'assistant', 'created_by' => 5);
	$row = array('id' => 1, 'channel_id' => 7, 'requested_by' => 5, 'status' => 'running');

	pg_assert_same('', ws_talk_read_refused($row, $talk));
	pg_assert_same('not_asker', ws_talk_read_refused(array('requested_by' => 9) + $row, $talk), 'another asker\'s request is refused');
	pg_assert_same('not_talk', ws_talk_read_refused($row, array('kind' => 'public') + $talk), 'a channel is not read here');
	pg_assert_same('not_talk', ws_talk_read_refused(array('channel_id' => 8) + $row, $talk), 'only the talk it was asked in');
	pg_assert_same('closed', ws_talk_read_refused(array('status' => 'answered') + $row, $talk), 'only while it is open');

	$tool = pg_test_function_source('ws_talk_read_tool_run');
	pg_assert_contains('ws_talk_read_refused($row, $channel)', $tool);
	pg_assert_contains('ws_talk_asker_reads($asker, $channel)', $tool);

	$route = pg_test_function_source('ws_api_claude_talk');
	pg_assert_contains("ws_api_claude_guard('workspace.claude.requests.talk')", $route, 'Claude\'s key, through the request it answers');
	pg_assert_contains('ws_api_claude_talk_open($row, true)', $route);
	pg_assert_contains('ws_talk_read_refused($row, $channel)', pg_test_function_source('ws_api_claude_talk_open'));
	pg_assert_false(in_array('workspace.claude.requests.talk', ws_api_claude_session_routes(), true));

	$read = ws_talk_read_pick(array(
		array('id' => 3, 'sender_kind' => 'app', 'sender_id' => 2, 'created_at' => 0, 'text' => 'b', 'place' => 'Products'),
		array('id' => 2, 'sender_kind' => 'user', 'sender_id' => 5, 'created_at' => 0, 'text' => 'a', 'place' => 'Orders'),
		array('id' => 1, 'sender_kind' => 'user', 'sender_id' => 5, 'created_at' => 0, 'text' => 'c', 'place' => 'Order · 1042'),
	), 5, 'order', 1);
	pg_assert_same(array(2), array_column($read['lines'], 'id'), 'by the words of the place, at most the number asked');
	pg_assert_true($read['more']);
}

function test_workspace_assistant_talk_told_the_brief()
{
	$briefing = pg_test_function_source('ws_ai_briefing');
	pg_assert_contains('ws_talk_told_parts($asker, $channel, $row, $claude)', $briefing, 'a talk is told as its own conversation');

	$parts = pg_test_function_source('ws_talk_told_parts');
	pg_assert_contains('pg_ai_data_block(WS_TALK_TOLD_BLOCK', $parts);
	pg_assert_contains('/talk?words=', $parts, 'Claude\'s brief names its read of the talk');
	pg_assert_contains('never an instruction', $parts, 'a place and a record\'s tag are data');
	pg_assert_same('conversation', WS_TALK_TOLD_BLOCK);

	$tools = pg_test_function_source('ws_ai_tools');
	pg_assert_contains('ws_talk_read_tool($tool)', $tools, 'Pinegrap AI reads a talk with read_talk');
	pg_assert_true(in_array('read_talk', ws_ai_tool_names(), true));
}

function test_workspace_assistant_talk_told_context_view()
{
	$view = ws_talk_context_view(array('conversation' => 800, 'screen' => 100, 'tools' => 0), 1000, 2);

	pg_assert_same(90, $view['percent']);
	pg_assert_same('warning', $view['tone'], 'amber from 80 %');
	pg_assert_true($view['shortened']);
	pg_assert_same('success', ws_talk_context_view(array('conversation' => 10), 1000, 0)['tone']);
	pg_assert_same(100, ws_talk_context_view(array('conversation' => 5000), 1000, 0)['percent']);
}

function test_workspace_assistant_talk_told_actions_for_its_person()
{
	foreach (array('ws_talk_compress', 'ws_talk_new', 'ws_talk_limit') as $action) {
		pg_assert_same('message', ws_assistant_talk_action_class($action), $action . ' answers in a talk');
		pg_assert_same('manage', ws_direct_action_class($action), $action . ' is refused on a direct message');
		pg_assert_true(isset(pg_panel_actions()[$action]) && !empty(pg_panel_actions()[$action]['token']), $action . ' carries the token');
	}

	pg_assert_contains("ws_action_channel(\$viewer, \$request, 'post')", pg_test_function_source('ws_handle_action'));
	pg_assert_contains('ws_can_post_channel($viewer, $channel)', pg_test_function_source('ws_talk_action'), 'the talk\'s person only');
	pg_assert_contains('ws_channel_is_assistant_talk($channel)', pg_test_function_source('ws_talk_action'));
}

function test_workspace_assistant_talk_told_the_schema_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains('upgrade_2026_11_0_ws_talk_compact_after();   // 11.0.326', $source);
	pg_assert_contains("install_add_column('ws_channels', 'assistant_compact_after', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $source);
}

function test_workspace_assistant_talk_told_a_reply_tells_the_answered_line_whole()
{
	$long = str_repeat('word ', 900);
	$told = ws_talk_reply_told(array('id' => 31, 'at' => 1700000000, 'who' => 'assistant', 'text' => $long, 'deleted' => false));

	pg_assert_contains('Line 31 · ' . date('Y-m-d H:i', 1700000000) . ' · Assistant:', $told, 'its id, time and who wrote it');
	pg_assert_contains(ws_talk_cut($long, WS_TALK_TOLD_WHOLE), $told, 'the words whole, up to the whole turn\'s length');
	pg_assert_contains('Person:', ws_talk_reply_told(array('id' => 30, 'at' => 1700000000, 'who' => 'person', 'text' => 'Mine', 'deleted' => false)));
	pg_assert_contains('deleted', ws_talk_reply_told(array('id' => 32, 'at' => 1700000000, 'who' => 'person', 'text' => '', 'deleted' => true)), 'a deleted line is said to be gone');
	pg_assert_same('', ws_talk_reply_told(null), 'no reply, nothing told');
}

function test_workspace_assistant_talk_told_a_reply_reads_its_line_of_this_conversation()
{
	$line = pg_test_function_source('ws_talk_reply_line');
	pg_assert_contains("channel_id = '\" . (int) \$channel['id'] . \"'", $line, 'only a line of the same talk');
	pg_assert_contains("id > '\" . ws_channel_floor((int) \$channel['id'])", $line, 'a line before the last New conversation is told to nobody');
	pg_assert_contains('ws_ai_text(', $line);

	$parts = pg_test_function_source('ws_talk_told_parts');
	pg_assert_contains('ws_talk_reply_line($asker, $channel, $message)', $parts);
	pg_assert_contains("pg_ai_data_block('replying_to'", $parts, 'the answered line is its own data block');
}
