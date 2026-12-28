<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an assistant makes in a channel (includes/workspace/
 * assistant_channel_cards.php): where it may, the reader's buttons, the
 * line of a piece still to be drawn, whose press "Draw again" is, and what
 * becomes of a piece whose channel was closed meanwhile.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The file does not come with the module.
ws_ai_cards_load();

require_once(__DIR__ . '/helpers/function_text.php');

/**
 * The gates copied beside a site of their own: acc_ in front of each name.
 */
function assistant_channel_cards_load()
{
	if (function_exists('acc_ws_ai_made_again')) {
		return;
	}

	$answers = array(
		'ws_viewer'                      => 'return array("id" => func_get_arg(0)["id"], "role" => 3, "member" => true);',
		'ws_ai_viewer'                   => 'return $GLOBALS["acc"]["asker"] ? array("id" => func_get_arg(0), "role" => 3, "member" => true) : null;',
		'ws_message'                     => 'return $GLOBALS["acc"]["messages"][func_get_arg(0)] ?? null;',
		'ws_channel'                     => 'return $GLOBALS["acc"]["channels"][func_get_arg(0)] ?? null;',
		'ws_can_read_channel'            => 'return $GLOBALS["acc"]["read"];',
		'ws_can_post_channel'            => 'return $GLOBALS["acc"]["post"];',
		'ws_claude_schema_ready'         => 'return true;',
		'ws_agent_request_message_check' => 'return $GLOBALS["acc"]["message"];',
		'ws_ai_permission_ask_again'     => '$GLOBALS["acc"]["asked"]++; return 55;',
		'db_item'                        => 'return $GLOBALS["acc"]["row"];',
		'db_value'                       => '$GLOBALS["acc"]["sql"][] = func_get_arg(0); return 1;',
		'e'                              => 'return addslashes(func_get_arg(0));',
	);
	$copied = pg_test_functions_followed(array('ws_ai_made_again', 'ws_ai_made_may_keep', 'ws_ai_made_window'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function acc_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge(array_keys($copied), array_keys($answers))) . ')\(/', 'acc_$1(', $code));
}

function assistant_channel_cards_site($over = array())
{
	assistant_channel_cards_load();
	$GLOBALS['acc'] = $over + array(
		'asker' => true, 'read' => true, 'post' => true, 'message' => '', 'asked' => 0, 'sql' => array(),
		'messages' => array(20 => array('id' => 20, 'channel_id' => 5, 'deleted_at' => 0)),
		'channels' => array(5 => array('id' => 5, 'kind' => 'private'), 6 => array('id' => 6, 'kind' => 'assistant', 'assistant' => 'ai')),
		'row' => array('id' => 9, 'channel_id' => 5, 'requested_by' => 3, 'message_id' => 11, 'reply_message_id' => 20),
	);
}

function test_assistant_channel_cards_window()
{
	$row = array('channel_id' => 5);

	foreach (array('public', 'private', 'thread', 'direct', 'guest', 'mailbox') as $kind) {
		pg_assert_same('channel', ws_ai_made_window($row, array('id' => 5, 'kind' => $kind)), $kind);
	}

	pg_assert_same('talk', ws_ai_made_window($row, array('id' => 6, 'kind' => 'assistant', 'assistant' => 'ai')));

	pg_assert_same('task', ws_ai_made_window(array('task_id' => 4, 'channel_id' => 0)));
	pg_assert_same('', ws_ai_made_window(array('task_id' => 4, 'mcp_server_id' => 2)), 'an MCP server\'s run on a task');

	foreach (array('note_id', 'page_id', 'assist_job_id', 'mcp_server_id') as $other) {
		pg_assert_same('', ws_ai_made_window(array($other => 4) + $row, array('id' => 5, 'kind' => 'public')), $other);
	}

	pg_assert_same('', ws_ai_made_window(array('note_id' => 4)), 'no channel at all');
}

function test_assistant_channel_cards_buttons()
{
	$picture = array('name' => 'a.png', 'url' => '/a.png', 'edit' => '/pinegrap/edit?id=4', 'send' => '/pinegrap/send?id=4');
	$video = array('name' => 'a.mp4', 'url' => '/a.mp4', 'open' => '/pinegrap/canvas?id=3', 'send' => '/pinegrap/send?id=5');

	$edits = ws_ai_made_card_for($picture, true, true);
	pg_assert_same('/pinegrap/edit?id=4', $edits['edit']);
	pg_assert_false($edits['no_edit']);
	pg_assert_same('', $edits['send'], 'a channel\'s file is not sent on');

	$reads = ws_ai_made_card_for($picture, false, true);
	pg_assert_same('', $reads['edit'], 'no button without the right');
	pg_assert_true($reads['no_edit'], 'a sentence in its place');

	$outside = ws_ai_made_card_for($picture, true, false);
	pg_assert_same('', $outside['edit']);
	pg_assert_false($outside['no_edit'], 'somebody outside the team reads nothing of the canvas');

	pg_assert_same('/pinegrap/canvas?id=3', ws_ai_made_card_for($video, true, true)['open']);
	pg_assert_same('/a.mp4', ws_ai_made_card_for($video, false, true)['open'], 'the video itself, not its canvas');
}

function test_assistant_channel_cards_waiting()
{
	$tab = array('way' => 'tab', 'kind' => 'video');

	pg_assert_contains('Keep this channel open', ws_ai_made_waiting_text($tab, true, ''));
	pg_assert_contains('Maria Rossi', ws_ai_made_waiting_text($tab, false, 'Maria Rossi'));
	pg_assert_contains('within a day', ws_ai_made_waiting_text($tab, false, 'Maria Rossi'), 'what happens when the tab was closed');
	pg_assert_contains('server', ws_ai_made_waiting_text(array('way' => 'server') + $tab, false, 'Maria Rossi'));
	pg_assert_same('It is being drawn and appears here when it is done.', ws_ai_made_waiting_text($tab, false, ''), 'no name for somebody outside');
	pg_assert_true(ws_ai_made_given_up(array('tool' => 'piece_ended_video')));
	pg_assert_false(ws_ai_made_given_up(array('tool' => 'piece_drawn_video')));
}

// "Draw again" is the asker's alone and asked on the server each time.
function test_assistant_channel_cards_again()
{
	assistant_channel_cards_site();
	pg_assert_true(acc_ws_ai_made_again(array('id' => 3), 20)['ok']);
	pg_assert_same(1, $GLOBALS['acc']['asked']);
	pg_assert_contains('GET_LOCK', $GLOBALS['acc']['sql'][0]);
	pg_assert_contains('RELEASE_LOCK', $GLOBALS['acc']['sql'][1]);

	assistant_channel_cards_site();
	pg_assert_false(acc_ws_ai_made_again(array('id' => 4), 20)['ok'], 'somebody else');
	pg_assert_same(0, $GLOBALS['acc']['asked']);

	$refused = array(
		'cannot read'     => array('read' => false),
		'cannot post now' => array('post' => false),
		'question gone'   => array('message' => 'The message was deleted.'),
		'answer deleted'  => array('messages' => array(20 => array('id' => 20, 'channel_id' => 5, 'deleted_at' => 1))),
		'no request'      => array('row' => null),
	);

	foreach ($refused as $why => $over) {
		assistant_channel_cards_site($over);
		$done = acc_ws_ai_made_again(array('id' => 3), 20);
		pg_assert_false($done['ok'], $why);
		pg_assert_true($done['error'] !== '', $why . ' is said');
		pg_assert_same(0, $GLOBALS['acc']['asked'], $why);
	}
}

// A finished piece is kept only while the person who asked may add files
// there and their answer stands.
function test_assistant_channel_cards_keep()
{
	$piece = array('channel' => 5, 'request' => 9);

	assistant_channel_cards_site();
	pg_assert_true(acc_ws_ai_made_may_keep(3, $piece));
	assistant_channel_cards_site(array('post' => false));
	pg_assert_false(acc_ws_ai_made_may_keep(3, $piece), 'closed, or the asker left');
	pg_assert_true(acc_ws_ai_made_may_keep(3, array('channel' => 6) + $piece), 'a talk keeps its own rule');
	assistant_channel_cards_site(array('asker' => false));
	pg_assert_false(acc_ws_ai_made_may_keep(3, $piece));
	assistant_channel_cards_site(array('messages' => array(20 => array('id' => 20, 'channel_id' => 5, 'deleted_at' => 1))));
	pg_assert_false(acc_ws_ai_made_may_keep(3, $piece), 'the answer was deleted');
	assistant_channel_cards_site(array('row' => array('message_id' => 11, 'reply_message_id' => 0)));
	pg_assert_true(acc_ws_ai_made_may_keep(3, $piece), 'not answered yet');
}

function test_assistant_channel_cards_wired()
{
	$tools = array_map(function ($tool) {
		return $tool['name'];
	}, ws_ai_made_tools(function ($name) {
		return array('name' => $name);
	}));
	pg_assert_true(in_array('write_document', $tools, true));

	foreach (array('ws_talk_piece_video_keep', 'ws_talk_piece_picture_take') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_ai_made_may_keep(', $source);
	}

	foreach (array('ws_talk_picture_draw', 'ws_talk_video_make') as $function) {
		pg_assert_contains('ws_can_post_channel($asker, $channel)', pg_test_function_source($function), $function . ' asks the asker\'s right first');
	}

	pg_assert_contains('window.pgAssistantCards.made(message.made)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	pg_assert_contains("ws_guest_quote_reached(", pg_test_function_source('ws_guest_file_send'));
}

// PHP looks a called function up before it runs the call's arguments: the
// gate, which loads the Workspace module, runs on a line of its own.
function test_assistant_channel_cards_gate_first()
{
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/assistant.php');

	foreach (array('sync', 'again') as $action) {
		$source = substr($file, (int) strpos($file, 'function pg_panel_assistant_channel_' . $action . '('), 500);
		$gate = strpos($source, '$user = pg_panel_assistant_gate();');
		pg_assert_true(($gate !== false) && ($gate < strpos($source, 'ws_ai_made_' . $action . '($user')), $action);
	}
}

// The header prints the cards' script for whoever may use the assistants;
// the Channels screen and a record's conversation ask for it for every
// reader.
function test_assistant_channel_cards_script_for_every_reader()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');
	pg_assert_same(2, substr_count($screen, 'ws_ai_made_script()'));
	pg_assert_contains("pg_js_bundle_tags_once('assets/js/pg_assistant.min.js')", pg_test_function_source('ws_ai_made_script'));
}

// A picture nobody drew leaves a blank file: a guest reads that it was not
// drawn and is sent no file, and the API marks it.
function test_assistant_channel_cards_never_drawn()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

	if (!function_exists('Pgacn\\ws_ai_made_guest_map')) {
		eval('namespace Pgacn; const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "example.com";
			function ws_ai_cards_load() {}
			function ws_file_kind($name) { return "image"; }
			function ws_ai_made_map($viewer, $ids) { return array(20 => $GLOBALS["acn"]); } '
			. pg_test_function_source('ws_ai_made_guest_map') . "\n" . pg_test_function_source('ws_ai_made_guest_file') . "\n" . pg_test_function_source('ws_api_message_made'));
	}

	$card = array('file_id' => 4, 'name' => 'sun.png', 'url' => '/sun.png', 'pending' => false, 'failed' => false, 'size' => '200 × 200');
	$blank = array('file_id' => 5, 'name' => 'moon.png', 'url' => '/moon.png', 'failed' => true, 'size' => 'Not drawn: no panel tab was open.') + $card;
	$GLOBALS['acn'] = array('pictures' => array($card, $blank), 'videos' => array(), 'documents' => array(), 'lines' => array('A line.'));

	$guest = \Pgacn\ws_ai_made_guest_map(array(20), '/guest')[20];
	pg_assert_same(array('sun.png'), array_column($guest['files'], 'name'));
	pg_assert_same(array('A line.', 'moon.png · Not drawn: no panel tab was open.'), $guest['lines']);
	pg_assert_same('sun.png', \Pgacn\ws_ai_made_guest_file(20, 4));
	pg_assert_same('', \Pgacn\ws_ai_made_guest_file(20, 5), 'no blank is sent');

	$told = \Pgacn\ws_api_message_made(array('id' => 3), array('id' => 20, 'sender_kind' => 'app', 'deleted_at' => 0));
	pg_assert_same(array(false, true), array_column($told, 'failed'));
	pg_assert_same(array_keys(ws_api_message_made_schema()), array_keys($told[0]), 'as the description says');
}

// The channel an assistant reads tells what its earlier answers made: a
// document stands on the card alone, and "make it shorter" needs its words.
function test_assistant_channel_cards_told_to_the_next_request()
{
	$long = str_repeat('a', WS_AI_MADE_TOLD_MAX + 50);
	$map = array(
		20 => array('pictures' => array(array('name' => 'sun.png', 'file_id' => 4), array('name' => 'moon.png', 'file_id' => 5, 'failed' => true)), 'videos' => array(array('name' => 'clip.mp4', 'file_id' => 6)),
			'documents' => array(array('title' => 'Old', 'text' => $long))),
		21 => array('pictures' => array(), 'videos' => array(), 'documents' => array(array('title' => 'Plan', 'text' => $long))),
		22 => array('pictures' => array(), 'videos' => array(), 'documents' => array(), 'lines' => array('It is being drawn.')),
	);

	$told = ws_ai_answers_made_lines($map, 400, false);
	pg_assert_same(array(21, 20), array_keys($told));
	pg_assert_contains('(it made the picture sun.png, file 4)', $told[20]);
	pg_assert_contains('(it made the picture moon.png, file 5, never drawn)', $told[20]);
	pg_assert_contains('(it made the video clip.mp4, file 6)', $told[20]);
	pg_assert_contains("(it wrote the document \"Plan\":\n" . str_repeat('a', 400) . "…\n", $told[21]);
	pg_assert_contains('read_channel reads more', $told[21]);

	$told = ws_ai_answers_made_lines($map, 800, true);
	pg_assert_same(WS_AI_MADE_TOLD_MAX, substr_count(explode('":', $told[21])[1], "a") - substr_count("\n(end of the document, cut here))", 'a'), 'the newest one whole but for its limit');
	pg_assert_true(mb_strlen($told[20]) < 1200, 'an older one by its start');

	pg_assert_same(array(), ws_ai_answers_made_told(array('id' => 3), array(array('id' => 1, 'sender_kind' => 'user', 'deleted_at' => 0), array('id' => 2, 'sender_kind' => 'app', 'deleted_at' => 5)), 400, false), 'nothing is read for people\'s words');
	pg_assert_contains('ws_ai_answers_made_told($viewer, $rows, $per, $rest !== null)', pg_test_function_source('ws_ai_channel_context'));
}
