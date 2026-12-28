<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant draws on a task
 * (includes/workspace/assistant_task_cards.php): whose right attaches it, a
 * piece that ends with its sentence and no file, one file for two tabs, the
 * cards each reader sees, and Claude's live page route.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

ws_ai_cards_load();

/**
 * The functions under test copied under the prefix atc_, with what they ask
 * of the site answered from $GLOBALS['atc']. Defined once.
 */
function assistant_task_cards_load()
{
	if (function_exists('atc_ws_ai_task_add_refusal')) {
		return;
	}

	$answers = array(
		'ws_task_file_send_refusal'      => '$GLOBALS["atc"]["sent"][] = func_get_arg(1); return $GLOBALS["atc"]["task"] ? $GLOBALS["atc"]["send"] : "no task";',
		'ws_task'                        => 'return $GLOBALS["atc"]["task"];',
		'ws_channel'                     => 'return (int) func_get_arg(0) > 0 ? array("id" => (int) func_get_arg(0), "kind" => "private") : null;',
		'ws_can_post_channel'            => 'return $GLOBALS["atc"]["post"];',
		'ws_can_see_task'                => 'return $GLOBALS["atc"]["see"];',
		'ws_viewer'                      => 'return array("id" => func_get_arg(0)["id"], "role" => 3, "member" => true);',
		'ws_ai_viewer'                   => 'return $GLOBALS["atc"]["asker"] ? array("id" => func_get_arg(0), "role" => 3, "member" => true) : null;',
		'ws_ai_channel_allowed'          => 'return $GLOBALS["atc"]["ai"];',
		'ws_claude_channel_allowed'      => 'return $GLOBALS["atc"]["claude"];',
		'ws_agent_task_problem'          => 'return $GLOBALS["atc"]["agent"];',
		'ws_claude_app'                  => 'return array("id" => 8);',
		'ws_talk_assistant_app'          => 'return array("id" => (func_get_arg(0) === "claude") ? 8 : 7);',
		'ws_claude_schema_ready'         => 'return true;',
		'ws_task_is_open'                => 'return func_get_arg(0) === "doing";',
		'ws_task_delegation_run_check'   => 'return array("ok" => $GLOBALS["atc"]["run"] === "", "error" => $GLOBALS["atc"]["run"]);',
		'ws_ai_permission_ask_again'     => '$GLOBALS["atc"]["asked"]++; return 55;',
		'ws_task_file_add'               => '$GLOBALS["atc"]["added"][] = func_get_args(); return $GLOBALS["atc"]["add"];',
		'ws_talk_piece_change'           => '$change = func_get_arg(2); return $GLOBALS["atc"]["piece"] = $change($GLOBALS["atc"]["piece"]);',
		'ws_talk_piece_close'            => '$GLOBALS["atc"]["closed"][] = array_slice(func_get_args(), 2); return null;',
		'db_item'                        => 'return $GLOBALS["atc"]["row"];',
		'db_value'                       => 'return 1;',
		'e'                              => 'return addslashes(func_get_arg(0));',
	);
	$copied = pg_test_functions_followed(array('ws_ai_task_channel_problem', 'ws_ai_task_add_refusal', 'ws_ai_task_file_add', 'ws_ai_task_drawing_place', 'ws_ai_task_pieces_waiting', 'ws_ai_task_piece_refusal',
		'ws_ai_task_piece_claim', 'ws_ai_task_piece_refuse', 'ws_ai_task_video_keep', 'ws_ai_made_again_task', 'ws_ai_made_window'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function atc_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge(array_keys($copied), array_keys($answers))) . ')\(/', 'atc_$1(', $code));
}

function assistant_task_cards_site($over = array())
{
	assistant_task_cards_load();
	$GLOBALS['atc'] = $over + array(
		'asker' => true, 'see' => true, 'post' => true, 'send' => '', 'ai' => true, 'claude' => true, 'agent' => '', 'run' => '',
		'asked' => 0, 'sent' => array(), 'added' => array(), 'closed' => array(),
		'add' => array('ok' => true, 'error' => '', 'file_id' => 30, 'message_id' => 40),
		'task' => array('id' => 6, 'channel_id' => 5, 'status' => 'doing'),
		'row' => array('id' => 9, 'task_id' => 6, 'requested_by' => 3, 'status' => 'answered', 'agent' => 'ai', 'channel_id' => 0),
		'piece' => array('id' => 'ab', 'kind' => 'video', 'task' => 6, 'request' => 9, 'file_id' => 0, 'name' => 'Ball', 'format' => 'mp4', 'w' => 64, 'h' => 64, 'ms' => 1000, 'source' => 12),
	);

	return $GLOBALS['atc']['row'];
}

// Every reason a file cannot join the task is a sentence, by the asker's own
// rights, and the assistant's place in the channel.
function test_assistant_task_cards_refusal()
{
	$asker = array('id' => 3);
	$row = assistant_task_cards_site();
	pg_assert_same('', atc_ws_ai_task_add_refusal($asker, $row, 2));
	pg_assert_same(array('task_id' => 6, 'task_files' => 2), $GLOBALS['atc']['sent'][0], 'the files on their way are counted');
	pg_assert_true(atc_ws_ai_task_add_refusal(null, $row) !== '', 'the asker left the team');

	foreach (array(
		'may not change the task, or it is gone' => array('send' => 'You cannot change this task.'),
		'no channel'                             => array('task' => array('id' => 6, 'channel_id' => 0, 'status' => 'doing')),
		'may not post, or the channel is closed' => array('post' => false),
		'the assistant is not allowed there'     => array('ai' => false),
	) as $why => $over) {
		$row = assistant_task_cards_site($over);
		pg_assert_true(strlen(atc_ws_ai_task_add_refusal($asker, $row)) > 10, $why);
		pg_assert_same(false, atc_ws_ai_task_file_add($asker, $row, array('name' => 'a.png', 'bytes' => 'x'))['ok'], $why);
		pg_assert_same(array(), $GLOBALS['atc']['added'], $why . ': nothing is kept');
	}

	$row = assistant_task_cards_site(array('claude' => false));
	pg_assert_same('', atc_ws_ai_task_add_refusal($asker, $row), 'the other assistant\'s switch');
	pg_assert_true(atc_ws_ai_task_add_refusal($asker, array('agent' => 'claude') + $row) !== '');
	$row = assistant_task_cards_site(array('agent' => 'Not in this channel.'));
	pg_assert_same('Not in this channel.', atc_ws_ai_task_add_refusal($asker, array('agent' => 'model:4') + $row));
}

// Attached as the assistant's, by the application that ran the request.
function test_assistant_task_cards_attached_as()
{
	$row = assistant_task_cards_site();
	pg_assert_true(atc_ws_ai_task_file_add(array('id' => 3), $row, array('name' => 'a.png', 'bytes' => 'x'), 'For the window')['ok']);
	pg_assert_same(array('app_id' => 7, 'words' => 'For the window'), $GLOBALS['atc']['added'][0][4]);
	atc_ws_ai_task_file_add(array('id' => 3), array('agent' => 'claude') + $row, array('name' => 'a.png', 'bytes' => 'x'));
	pg_assert_same(8, $GLOBALS['atc']['added'][1][4]['app_id']);

	pg_assert_same('<#task:6>', ws_task_file_words(array('id' => 6), array()));
	pg_assert_same('<#task:6> For the window', ws_task_file_words(array('id' => 6), array('words' => ' For the window ')));
}

// A canvas already there is read and changed by whoever may post where it
// stands; a new one needs the task too.
function test_assistant_task_cards_place()
{
	$asker = array('id' => 3);
	$row = assistant_task_cards_site(array('send' => 'You cannot change this task.'));
	pg_assert_true(atc_ws_ai_task_drawing_place($row, $asker, true)['error'] !== '');
	pg_assert_same(5, atc_ws_ai_task_drawing_place($row, $asker, false)['channel']['id']);

	foreach (array(array('post' => false), array('see' => false), array('task' => null)) as $over) {
		$row = assistant_task_cards_site($over);
		$place = atc_ws_ai_task_drawing_place($row, $asker, false);
		pg_assert_true(($place['error'] !== '') && ($place['channel'] === null));
	}
}

// What was drawn meanwhile is asked for again when it is kept.
function test_assistant_task_cards_piece()
{
	assistant_task_cards_site();
	$piece = $GLOBALS['atc']['piece'];
	pg_assert_same('', atc_ws_ai_task_piece_refusal(3, $piece));

	foreach (array(
		'stopped'      => array('row' => array('id' => 9, 'task_id' => 6, 'status' => 'cancelled', 'agent' => 'ai')),
		'request gone' => array('row' => null),
		'task deleted' => array('task' => null),
		'right lost'   => array('post' => false),
		'asker left'   => array('asker' => false),
	) as $why => $over) {
		assistant_task_cards_site($over);
		pg_assert_true(atc_ws_ai_task_piece_refusal(3, $piece) !== '', $why);
	}

	assistant_task_cards_site();
	atc_ws_ai_task_piece_refuse(3, $piece, 'You cannot post in that channel.');
	pg_assert_same('piece_refused', $GLOBALS['atc']['closed'][0][0]);
	pg_assert_contains('You cannot post in that channel.', $GLOBALS['atc']['closed'][0][2], 'the reason stands under the run');
	atc_ws_ai_task_piece_refuse(3, array('file_id' => 12, 'kind' => 'picture') + $piece, 'x');
	pg_assert_same(array('piece_failed'), $GLOBALS['atc']['closed'][1], 'a canvas the task holds stays attached');
}

// Two tabs that finish one piece attach one file; a refusal ends it.
function test_assistant_task_cards_kept_once()
{
	assistant_task_cards_site();
	pg_assert_true(atc_ws_ai_task_video_keep(3, $GLOBALS['atc']['piece'], 'bytes'));
	pg_assert_true(atc_ws_ai_task_video_keep(3, $GLOBALS['atc']['piece'], 'bytes'));
	pg_assert_same(1, count($GLOBALS['atc']['added']));
	pg_assert_same('Ball.mp4', $GLOBALS['atc']['added'][0][2]['name']);
	pg_assert_same('piece_drawn', $GLOBALS['atc']['closed'][0][0]);
	pg_assert_same(30, $GLOBALS['atc']['closed'][0][1]['file_id']);

	assistant_task_cards_site(array('add' => array('ok' => false, 'error' => 'The file is larger than 8 MB.', 'file_id' => 0, 'message_id' => 0)));
	pg_assert_false(atc_ws_ai_task_video_keep(3, $GLOBALS['atc']['piece'], 'bytes'));
	pg_assert_same('piece_refused', $GLOBALS['atc']['closed'][0][0]);
	pg_assert_contains('larger than 8 MB', $GLOBALS['atc']['closed'][0][2]);
}

// "Draw again" on a task is the asker's, on an open task, one run at a time.
function test_assistant_task_cards_again()
{
	assistant_task_cards_site();
	pg_assert_true(atc_ws_ai_made_again_task(array('id' => 3), 9)['ok']);
	pg_assert_same(1, $GLOBALS['atc']['asked']);

	foreach (array(
		'somebody else'  => array(4, array()),
		'task closed'    => array(3, array('task' => array('id' => 6, 'channel_id' => 5, 'status' => 'done'))),
		'task gone'      => array(3, array('task' => null)),
		'cannot see it'  => array(3, array('see' => false)),
		'a run is going' => array(3, array('run' => 'An assistant is already working on this task.')),
		'a channel\'s'   => array(3, array('row' => array('id' => 9, 'task_id' => 0, 'channel_id' => 5, 'requested_by' => 3))),
	) as $why => $case) {
		assistant_task_cards_site($case[1]);
		$done = atc_ws_ai_made_again_task(array('id' => $case[0]), 9);
		pg_assert_false($done['ok'], $why);
		pg_assert_true($done['error'] !== '', $why . ' is said');
		pg_assert_same(0, $GLOBALS['atc']['asked'], $why);
	}
}

function test_assistant_task_cards_words()
{
	$tab = array('way' => 'tab', 'kind' => 'video');

	pg_assert_contains('Keep this page open', ws_ai_made_waiting_text($tab, true, '', true));
	pg_assert_contains('Maria Rossi', ws_ai_made_waiting_text($tab, false, 'Maria Rossi', true));
	pg_assert_contains('open this task again', ws_ai_made_waiting_text($tab, false, 'Maria Rossi', true));
	pg_assert_false(ws_ai_made_given_up(array('tool' => 'piece_ended_picture')), 'a channel\'s picture says it on its card');
	pg_assert_true(ws_ai_made_given_up(array('tool' => 'piece_ended_picture'), true));
	pg_assert_same(array(4, 5, 6), ws_ai_made_file_ids(array('pictures' => array(array('file_id' => 4)), 'videos' => array(array('file_id' => 5, 'source' => 6)), 'designs' => array(array('file_id' => 6)))));
}

// Both assistants are told where a drawing goes, and Claude has a route for
// each: the channel's own routes refuse a task's request.
function test_assistant_task_cards_told()
{
	$claude = ws_claude_task_made_told(12);

	foreach (array('/picture', '/canvas', '/canvas-photos', '/page', '/document') as $route) {
		pg_assert_contains('/workspace/claude/requests/12' . $route, $claude);
	}

	$rule = ws_ai_task_made_rule('Maria Rossi');

	foreach (array('draw_picture', 'draw_canvas', 'make_video', 'make_live_page', 'write_document', 'Maria Rossi') as $word) {
		pg_assert_contains($word, $rule);
	}

	pg_assert_same(array('name' => 'make_live_page', 'args' => array('html' => '<p>', 'libraries' => array())), ws_api_claude_page_args(array('id' => 9, 'action' => 'make', 'html' => '<p>', 'libraries' => array(), 'message_id' => 4, 'name' => '')));
	pg_assert_same(array('name' => 'read_live_page', 'args' => array('message_id' => 4)), ws_api_claude_page_args(array('action' => 'read', 'message_id' => 4, 'html' => '<p>')));
	pg_assert_same('edit_live_page', ws_api_claude_page_args(array('action' => 'edit', 'message_id' => 4, 'version' => 2, 'html' => '<p>'))['name']);
	pg_assert_same(null, ws_api_claude_page_args(array('action' => 'drop')));
	pg_assert_true(in_array('workspace.claude.requests.page', ws_api_claude_session_routes(), true));
}

// The drawer draws the Assistant's cards and the channel's page card, and
// carries the instruction being written over a drawing of the page.
function test_assistant_task_cards_one_card()
{
	$drawer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_delegate.js');

	pg_assert_contains('window.pgAssistantCards.made(item.made', $drawer);
	pg_assert_contains('h.pageCard(page)', $drawer);
	pg_assert_contains('drafts[task.id]', $drawer);
	pg_assert_contains('pageCard: function', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	pg_assert_contains('ws_ai_made_of($viewer, $row)', pg_test_function_source('ws_task_delegation_detail'));

	foreach (array('ws_talk_piece_video_keep', 'ws_talk_piece_picture_take') as $function) {
		pg_assert_contains('ws_ai_task_piece_refusal(', pg_test_function_source($function), $function . ' asks the right again');
	}
}

// A document stands on its card alone: the next request on the task or in
// the note is given its words.
function test_assistant_task_cards_earlier_documents()
{
	$told = ws_ai_documents_told(array(array('title' => 'New', 'text' => str_repeat('ğ', 900)), array('title' => 'Old', 'text' => str_repeat('b', 900)), array('title' => 'Oldest', 'text' => 'c')), 800);
	pg_assert_same(array('New', 'Old'), array_column($told, 'title'));
	pg_assert_same(array(800, 400), array_map('mb_strlen', array_column($told, 'text')));
	pg_assert_same(array(true, true), array_column($told, 'cut'));
	pg_assert_same(array(array('title' => 'A', 'text' => 'b', 'cut' => false)), ws_ai_documents_told(array(array('title' => 'A', 'text' => 'b')), 4000));

	pg_assert_contains("'documents' => ws_ai_earlier_documents(\$row)", pg_test_function_source('ws_ai_briefing'));
	pg_assert_contains('ws_ai_earlier_documents($row)', pg_test_function_source('ws_ai_note_drawn_parts'));
}
