<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an assistant reading back a card it made in a talk
 * (includes/workspace/ai_cards.php): the handle and its parse, the told
 * block naming each card by it, the scope (the asker's own talk since its
 * last New conversation), the whole card of each kind, Pinegrap AI's
 * read_card and Claude's route. Reading the rows needs the database and is
 * held in source here.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_ai_cards_handle_and_parse()
{
	pg_assert_same('c12', ws_ai_card_handle('c', 12));
	pg_assert_same('d34.1', ws_ai_card_handle('d', 34, 1));
	pg_assert_same('g7.4', ws_ai_card_handle('g', 7, 4));
	pg_assert_same('', ws_ai_card_handle('c', 0), 'no id, no handle');
	pg_assert_same('', ws_ai_card_handle('d', 34, 0), 'a work card needs its place');
	pg_assert_same('', ws_ai_card_handle('x', 34, 1), 'an unknown letter');

	pg_assert_same(array('letter' => 'c', 'id' => 12, 'n' => 0), ws_ai_card_handle_parse('c12'));
	pg_assert_same(array('letter' => 'p', 'id' => 34, 'n' => 2), ws_ai_card_handle_parse(' P34.2 '));

	foreach (array('', 'c0', 'c', 'd34', 'd34.0', 'c12.1', 'x3.1', 'c12; DROP', 'd34.100', '12', null, array('c1')) as $bad) {
		pg_assert_same(null, ws_ai_card_handle_parse($bad), 'not a handle: ' . json_encode($bad));
	}

	// Every handle made is read back as itself.
	foreach (array(array('c', 5, 0), array('d', 9, 3), array('v', 10, 1)) as $made) {
		$parsed = ws_ai_card_handle_parse(ws_ai_card_handle($made[0], $made[1], $made[2]));
		pg_assert_same(array('letter' => $made[0], 'id' => $made[1], 'n' => $made[2]), $parsed);
	}
}

function test_workspace_ai_cards_scope_is_the_talk_since_new_conversation()
{
	$talk = array('id' => 40, 'created_by' => 5);
	$own = array('channel_id' => 40, 'message_id' => 120, 'requested_by' => 5);

	pg_assert_true(ws_ai_card_in_talk($own, $talk, 100));
	pg_assert_false(ws_ai_card_in_talk($own, $talk, 120), 'made before the last New conversation');
	pg_assert_false(ws_ai_card_in_talk(array('channel_id' => 41) + $own, $talk, 100), 'another channel');
	pg_assert_false(ws_ai_card_in_talk(array('requested_by' => 6) + $own, $talk, 100), 'made for another person');
	pg_assert_false(ws_ai_card_in_talk($own, array('id' => 40, 'created_by' => 0), 100), 'a talk without its person');
	pg_assert_false(ws_ai_card_in_talk($own, array(), 0), 'no talk');
}

function test_workspace_ai_cards_told_block_names_each_card()
{
	$change = ws_talk_card(array('id' => 12, 'record_type' => 'order', 'action' => 'update', 'record_id' => 7, 'status' => 'pending', 'fields' => json_encode(array('status' => 'shipped'))));
	pg_assert_same('c12', $change['handle']);

	$work = ws_ai_card_work_told(34, array(
		'lines'     => array(),
		'documents' => array(array('title' => 'Spring article', 'text' => "# Spring\n\nA long article.")),
		'pictures'  => array(array('file_id' => 90, 'name' => 'cover.png', 'width' => 1200, 'height' => 630, 'pending' => false)),
		'videos'    => array(array('file_id' => 91, 'source' => 90, 'format' => 'mp4')),
	));
	pg_assert_same(array('c12', 'd34.1', 'p34.1', 'v34.1'), array_merge(array($change['handle']), array_column($work, 'handle')));
	pg_assert_same('Document "Spring article"', $work[0]['title']);
	pg_assert_contains('Spring A long article.', $work[0]['rows'][0]);

	$turn = array('id' => 10, 'last' => 11, 'at' => 1700000000, 'place' => '', 'words' => 'Write an article', 'answer' => 'Done.', 'cards' => array_merge(array($change), $work));
	$whole = ws_talk_turn_whole($turn);
	pg_assert_contains('Card "update order #7" (pending) [card c12]', $whole);
	pg_assert_contains('Card "Document "Spring article"" (written, not saved) [card d34.1]', $whole);
	pg_assert_contains('[card p34.1]', ws_talk_turn_line($turn));

	// A card without an id says no handle.
	pg_assert_same('', ws_talk_card_handle_told(ws_talk_card(array('record_type' => 'order', 'action' => 'update'))));

	$told = pg_test_function_source('ws_talk_told_turns');
	pg_assert_contains('ws_ai_card_work_told(', $told, 'work files are told with their handles');
	pg_assert_contains('SELECT id, message_id, requested_by, record_type', $told, 'a change is read with its id');

	$parts = pg_test_function_source('ws_talk_told_parts');
	pg_assert_contains("'read_card (handle) reads it whole'", $parts);
	pg_assert_contains("'/talk/cards/{handle} reads it whole'", $parts, 'Claude is named its route beside the talk route');
}

function test_workspace_ai_cards_whole_card_of_each_kind()
{
	$long = str_repeat('word ', 600);
	$change = ws_ai_card_change_whole(array('id' => 12, 'record_type' => 'product', 'action' => 'update', 'record_id' => 3, 'status' => 'pending', 'reason' => 'Cheaper',
		'fields' => json_encode(array('price' => array('from' => 1000, 'to' => 900), 'description' => $long))));
	pg_assert_same('change', $change['kind']);
	pg_assert_same('Unit Price: ' . ws_money_out(900), $change['rows'][0], 'the label, and an amount as the site writes it');
	pg_assert_same('description: ' . $long, $change['rows'][1], 'a value is given whole, not cut as the told block cuts it');
	pg_assert_same('Cheaper', $change['text']);

	$flow = ws_ai_card_change_whole(array('id' => 13, 'record_type' => 'flow', 'action' => 'draft', 'status' => 'pending',
		'snapshot' => json_encode(array('data' => array('name' => 'Welcome', 'graph' => array('nodes' => array(array('kind' => 'trigger.form', 'label' => 'Form sent'), array('kind' => 'mail.send', 'label' => 'Thank you'))))))), null);
	pg_assert_same('flow', $flow['kind']);
	pg_assert_same('Flow draft "Welcome"', $flow['title']);
	pg_assert_same(array('trigger.form: Form sent', 'mail.send: Thank you'), $flow['rows']);

	$text = "# Spring\n\n" . str_repeat('A sentence. ', 1500);
	$document = ws_ai_card_work_whole('d34.1', 'd', array('title' => 'Spring', 'text' => $text), null, '/');
	pg_assert_same('document', $document['kind']);
	pg_assert_same($text, $document['text'], 'a document is given whole');

	$picture = ws_ai_card_work_whole('p34.1', 'p', array('file_id' => 90, 'width' => 1200, 'height' => 630), array('id' => 90, 'name' => 'cover.png'), '/');
	pg_assert_same(90, $picture['file']['id']);
	pg_assert_same('/cover.png', $picture['file']['url']);
	pg_assert_same('made', $picture['state']);
	pg_assert_same(array('width: 1200', 'height: 630'), $picture['rows']);

	$binned = ws_ai_card_work_whole('p34.1', 'p', array('file_id' => 90), array('id' => 90, 'name' => 'pgbin_90_cover.png'), '/');
	pg_assert_same('Picture "cover.png"', $binned['title'], 'a file in the Recycle Bin, under its own name');
	pg_assert_same('cover.png', $binned['file']['name']);
	pg_assert_same('/pgbin_90_cover.png', $binned['file']['url'], 'the address stays the stored one');

	$gone = ws_ai_card_work_whole('p34.2', 'p', array('file_id' => 91), null, '/');
	pg_assert_same('gone', $gone['state']);
	pg_assert_same(0, $gone['file']['id']);

	$cut = ws_ai_card_view('d1.1', 'document', 'T', 's', str_repeat('x', WS_AI_CARD_TEXT_MAX + 10), array_fill(0, WS_AI_CARD_ROWS_MAX + 5, 'r'));
	pg_assert_same(WS_AI_CARD_TEXT_MAX, mb_strlen($cut['text']));
	pg_assert_same(WS_AI_CARD_ROWS_MAX, count($cut['rows']));
}

function test_workspace_ai_cards_pinegrap_ai_tool()
{
	pg_assert_true(in_array('read_card', ws_ai_tool_names(), true));

	$tool = ws_ai_card_tool(function ($name, $description, $properties, $required) {
		return array('name' => $name, 'properties' => $properties, 'required' => $required);
	});
	pg_assert_same('read_card', $tool['name']);
	pg_assert_same(array('handle'), $tool['required']);

	// Offered wherever read_talk is, and run by its own case.
	$tools = pg_test_function_source('ws_ai_tools');
	pg_assert_same(substr_count($tools, 'ws_talk_read_tool($tool)'), substr_count($tools, 'ws_ai_card_tool($tool)'));
	pg_assert_contains('ws_ai_card_tool_run($row, $asker', pg_test_function_source('ws_ai_tool_run'));

	// The scope refusals: the talk as read_talk finds it, the asker's
	// reading, the handle, then a card of that talk only.
	$run = pg_test_function_source('ws_ai_card_tool_run');
	pg_assert_contains('ws_ai_card_talk_of($row)', $run);
	pg_assert_contains("(\$refused !== '') || !ws_talk_asker_reads(\$asker, \$channel)", $run);
	pg_assert_contains("'The request is no longer open.'", $run);
	pg_assert_contains('ws_ai_card_handle_parse(', $run);

	$talk_of = pg_test_function_source('ws_ai_card_talk_of');
	pg_assert_contains('ws_talk_read_refused($row, $channel)', $talk_of);
	pg_assert_contains('ws_talk_channel_read($row)', $talk_of);

	$read = pg_test_function_source('ws_ai_card_read');
	pg_assert_same(3, substr_count($read, 'ws_ai_card_in_talk('), 'a change, a proposed task and a request are all kept to the talk');
	pg_assert_contains('ws_channel_floor(', $read);
}

function test_workspace_ai_cards_claude_route()
{
	$route = null;

	foreach (ws_claude_api_routes() as $candidate) {
		if ($candidate['id'] === 'workspace.claude.requests.talk.card') {
			$route = $candidate;
		}
	}

	pg_assert_true(is_array($route), 'the route is declared');
	pg_assert_same('GET', $route['method']);
	pg_assert_same('/workspace/claude/requests/{id}/talk/cards/{handle}', $route['path']);
	pg_assert_same(false, $route['mcp'], 'Claude\'s key only, not MCP');
	pg_assert_same('WorkspaceClaudeTalkCard', $route['returns']);
	pg_assert_false(in_array('workspace.claude.requests.talk.card', ws_api_claude_session_routes(), true), 'as the talk route: not the asker\'s session');

	$handler = pg_test_function_source('ws_api_claude_talk_card');
	pg_assert_contains("ws_api_claude_guard('workspace.claude.requests.talk.card')", $handler);
	pg_assert_contains('ws_api_claude_request_for_caller(', $handler);
	pg_assert_contains("array('not_talk', 'not_asker', 'not_remembered')", $handler, '404 outside the asker\'s talk');
	pg_assert_contains("api_fail(409, 'closed'", $handler, '409 once closed');
	pg_assert_contains("api_fail_not_found(lang('Card'))", $handler, '404 for no such card');
	pg_assert_same(array_keys(ws_api_claude_talk_card_schema()), array_merge(array('request_id'), array_keys(ws_ai_card_view('c1', 'change', '', '', '', array())), array('note')));
}

// A tool's answer reaches Pinegrap AI cut at 12,000 characters
// (ws_ai_tool_message()), so a longer card is given in parts that say where
// the next one starts: the end of a long document was lost in silence.
function test_workspace_ai_cards_long_card_is_read_in_parts()
{
	$short = ws_ai_card_view('c1', 'change', 'update product #3', 'pending', 'Cheaper', array('price: 900'));
	pg_assert_same(array('card' => $short), ws_ai_card_answer($short, 0), 'a card that fits is given as it is');

	$text = str_repeat("Çiçek \"açtı\".\n", 1300) . 'The end.';
	$card = ws_ai_card_view('d34.1', 'document', 'Spring', 'written, not saved', $text, array());
	$read = '';
	$from = 0;
	$steps = 0;

	do {
		$answer = ws_ai_card_answer($card, $from);
		$told = ws_ai_tool_message('c1', $answer);
		pg_assert_false(strpos($told['content'], '…[cut]') !== false, 'nothing is lost after a part');
		$read .= $answer['part'];
		$from = (int) ($answer['next_from'] ?? 0);
	} while (($from > 0) && (++$steps < 10));

	pg_assert_same($text, $read, 'the parts together are the whole text');
	pg_assert_same('d34.1', $answer['card']['handle']);

	$rows = ws_ai_card_answer(ws_ai_card_view('c2', 'change', 'T', 'pending', 'Why', array('name: A', 'body: ' . str_repeat('x', 15000))), 0);
	pg_assert_contains("Why\nname: A\nbody: xxx", $rows['part'], 'a long proposal\'s values too');
	pg_assert_true($rows['next_from'] > 0);

	$past = ws_ai_card_answer($card, 999999);
	pg_assert_same('', $past['part'], 'past its end there is nothing');
	pg_assert_false(isset($past['next_from']));

	$tool = ws_ai_card_tool(function ($name, $description, $properties, $required) {
		return array('properties' => $properties);
	});
	pg_assert_same('integer', $tool['properties']['from']['type'], 'the tool takes the place to go on from');
	pg_assert_contains('ws_ai_card_answer($card,', pg_test_function_source('ws_ai_card_tool_run'));
}

// A mail's body or a page's text is a value of more than 4,000 characters:
// it was read back cut, by either assistant, as if it were whole.
function test_workspace_ai_cards_long_value_is_read_whole()
{
	$body = str_repeat('Merhaba dünya. ', 2500);
	$change = ws_ai_card_change_whole(array('id' => 12, 'record_type' => 'campaign', 'action' => 'create', 'status' => 'pending', 'fields' => json_encode(array('body' => $body))));
	pg_assert_same(ws_change_types()['campaign']['fields']['body'][2] . ': ' . $body, $change['rows'][0]);
}
