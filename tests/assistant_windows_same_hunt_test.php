<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the assistant does alike in every window it is asked in
 * (includes/workspace/assistant_windows.php): what a talk, a channel, a task
 * and a note tell of a thing that is being made or waits for a press.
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

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

ws_ai_cards_load();

/**
 * A function copied under a prefix, with what it asks of the site answered
 * by the test. Defined once.
 *
 * @param string   $prefix
 * @param string[] $names   the functions under test
 * @param string[] $answers name => body
 */
function assistant_windows_same_copy($prefix, $names, $answers)
{
	if (function_exists($prefix . $names[0])) {
		return;
	}

	$copied = array();

	foreach ($names as $name) {
		$copied[$name] = pg_test_function_source($name);
	}

	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function ' . $prefix . $name . '() { ' . $body . " }\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($names, array_keys($answers))) . ')\(/', $prefix . '$1(', $code . implode("\n", $copied)));
}

// A note's request has no message of its own: what it makes is told of in the
// talk's work list by the line it stands under, also after New conversation.
function test_assistant_windows_same_note_pieces_after_new_conversation()
{
	assistant_windows_same_copy('awsa_', array('ws_talk_pieces_since'), array(
		'ws_channel_floor' => 'return 9;',
		'db_values'        => '$GLOBALS["awsa"] = func_get_arg(0); return array("5");',
		'e'                => 'return func_get_arg(0);',
	));

	$pieces = array(array('id' => 'a1', 'request' => 5), array('id' => 'b2', 'request' => 4));
	$told = awsa_ws_talk_pieces_since($pieces, 1);

	pg_assert_same(array('a1'), array_column($told, 'id'));
	pg_assert_contains("message_id > '9'", $GLOBALS['awsa']);
	pg_assert_contains("(note_id > 0 AND reply_message_id > '9')", $GLOBALS['awsa']);
}

// A note's line in the talk is written with the first thing made; what comes
// under it later is read by an open talk too.
function test_assistant_windows_same_note_line_grows()
{
	assistant_windows_same_copy('awsb_', array('ws_ai_note_line_grows'), array(
		'db_value' => '$GLOBALS["awsb"][] = func_get_arg(0); return $GLOBALS["awsb_id"];',
		'e'        => 'return func_get_arg(0);',
	));

	$GLOBALS['awsb'] = array();
	$GLOBALS['awsb_id'] = '7';
	pg_assert_true(awsb_ws_ai_note_line_grows(3, 'ai'));
	pg_assert_contains("requested_by = '3' AND agent = 'ai'", $GLOBALS['awsb'][0]);
	pg_assert_contains('reply_message_id > 0', $GLOBALS['awsb'][0]);
	$GLOBALS['awsb_id'] = false;
	pg_assert_false(awsb_ws_ai_note_line_grows(3, 'ai'));

	foreach (array('pg_assistant_talk_open', 'pg_assistant_talk_sync') as $name) {
		$text = pg_test_function_text('includes/fn/assistant_panel.php', $name);
		pg_assert_contains('ws_ai_note_line_grows(', $text, $name);
		pg_assert_false(strpos($text, "|| \$pieces['waiting']") !== false, $name . ' keeps reading for a note too');
	}

	pg_assert_contains("(int) \$request['note_id'] > 0) && in_array((string) \$request['status']", pg_test_function_text('includes/workspace/assistant_talk_cards.php', 'ws_talk_extras'));
}

// A tab was open and drew it: what an archived channel refuses says so, and
// never that no tab was there.
function test_assistant_windows_same_channel_closed_meanwhile()
{
	$label = ws_talk_work_label('piece_shut_video');

	pg_assert_same(lang('Not kept: the channel was archived, or the person who asked can no longer write in it.'), $label);
	pg_assert_same($label, ws_talk_work_label('piece_shut_picture'));
	pg_assert_true(ws_ai_made_given_up(array('tool' => 'piece_shut_video')), 'the channel\'s card tells of the video');

	foreach (array('ws_talk_piece_video_keep', 'ws_talk_piece_picture_take') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_contains("'piece_shut'", $source, $name . ' says the channel was closed');
		pg_assert_false(strpos($source, "'piece_ended'"), $name);
	}
}

// A canvas a stopped run left attached to the task, or in the talk of a note,
// still gets its picture: only what has no file yet ends with the run.
function test_assistant_windows_same_stopped_canvas_gets_its_picture()
{
	assistant_windows_same_copy('awsd_', array('ws_ai_task_piece_refusal', 'ws_ai_note_piece_refusal', 'ws_talk_piece_of_canvas'), array(
		'db_item'                  => 'return $GLOBALS["awsd"];',
		'ws_ai_viewer'             => 'return array("id" => 3, "role" => 1);',
		'ws_ai_task_add_refusal'   => 'return $GLOBALS["awsd_right"];',
		'ws_ai_note_talk_refusal'  => 'return $GLOBALS["awsd_right"];',
		'ws_talk_picture_refusal'  => 'return "";',
		'lang'                     => 'return func_get_arg(0);',
	));

	$places = array('awsd_ws_ai_task_piece_refusal' => array('task_id' => 6, 'note_id' => 0), 'awsd_ws_ai_note_piece_refusal' => array('task_id' => 0, 'note_id' => 7));

	foreach ($places as $refusal => $place) {
		$GLOBALS['awsd'] = $place + array('id' => 9, 'status' => 'cancelled');
		$GLOBALS['awsd_right'] = '';
		$piece = array('request' => 9, 'task' => $place['task_id'], 'kind' => 'picture');

		pg_assert_same('', $refusal(3, $piece + array('file_id' => 12)), $refusal . ': the canvas stands there');
		pg_assert_true($refusal(3, $piece + array('file_id' => 0)) !== '', $refusal . ': a picture without a file ends');
		pg_assert_true($refusal(3, array('kind' => 'video', 'file_id' => 12) + $piece) !== '', $refusal . ': a video of a canvas ends');

		$GLOBALS['awsd_right'] = 'You cannot post in that channel.';
		pg_assert_true($refusal(3, $piece + array('file_id' => 12)) !== '', $refusal . ': the right is still asked');
	}
}

// The line of a note's or a task's request, with its cards, is not hidden in
// the folded lines of the Studio that happen to stand before it.
function test_assistant_windows_same_note_line_is_not_folded_away()
{
	$node = array();
	$status = 1;
	@exec('node --version 2>&1', $node, $status);

	if ($status !== 0) {
		return;
	}

	$line = function ($id, $origin, $mine, $quiet = false) {
		return array('id' => $id, 'origin' => $origin, 'place' => ($origin === 'studio') ? 'Studio · Home page' : '', 'mine' => $mine, 'quiet' => $quiet, 'day' => '2026-12-28', 'day_label' => 'Today');
	};
	$lines = array(
		$line(1, 'studio', true),
		$line(2, 'studio', false),
		$line(3, '', false, true),
		$line(4, '', false),
		$line(5, 'studio', true),
		$line(6, '', true),
		$line(7, '', false),
	);
	$file = tempnam(sys_get_temp_dir(), 'pgsame');
	file_put_contents($file, 'var window = {};' . "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js') . "\n"
		. 'console.log(JSON.stringify(window.pgAssistantTalk.rows(' . json_encode($lines) . ', "panel").map(function (r) { return r.fold ? r.lines.map(function (l) { return l.id; }) : r.id; })));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same(0, $status, implode("\n", array_slice($out, 0, 5)));
	pg_assert_same(array(array(1, 2, 3), 4, array(5, 6, 7)), json_decode($out[0] ?? '', true), 'a refusal stays with its question, an answer with the unplaced words before it');
}

// The notes list names the assistant that was asked in the note, not Claude
// for each of them.
function test_assistant_windows_same_note_list_names_the_assistant()
{
	assistant_windows_same_copy('awsf_', array('ws_note_news_map'), array(
		'ws_notes_inbox_ready'   => 'return false;',
		'ws_note_claude_ready'   => 'return true;',
		'ws_ai_schema_ready'     => 'return true;',
		'db_items'               => 'return $GLOBALS["awsf"];',
		'ws_request_waits_line'  => 'return "";',
		'ws_talk_assistant_name' => 'return array("ai" => "Pinegrap AI", "claude" => "Claude", "model:4" => "Helper")[func_get_arg(0)] ?? "";',
	));

	$row = array('error' => '');
	$GLOBALS['awsf'] = array(
		$row + array('id' => 1, 'note_id' => 5, 'status' => 'answered', 'agent' => 'ai'),
		$row + array('id' => 2, 'note_id' => 5, 'status' => 'running', 'agent' => 'claude'),
		$row + array('id' => 3, 'note_id' => 6, 'status' => 'running', 'agent' => 'model:4'),
		$row + array('id' => 4, 'note_id' => 7, 'status' => 'answered', 'agent' => 'claude'),
		$row + array('id' => 5, 'note_id' => 8, 'status' => 'answered', 'agent' => 'model:9'),
	);
	$news = awsf_ws_note_news_map(array('id' => 3), array(5, 6, 7, 8));
	$answered = function ($name) {
		return lang(array('string' => '{var:1} answered', 'vars' => $name));
	};

	pg_assert_same($answered('Pinegrap AI'), $news[5]['says'] ?? null);
	pg_assert_same(lang(array('string' => '{var:1} is on it', 'vars' => 'Helper')), $news[6]['says'] ?? null);
	pg_assert_same($answered('Claude'), $news[7]['says'] ?? null);
	pg_assert_same('', $news[8]['says'] ?? null, 'an assistant that is gone has no name to give');
	pg_assert_contains('note.claude_says ||', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

// The line an applied change writes in the asker's name carries a mark that
// is no place (WS_MESSAGE_UNATTENDED). The Studio's tab drew it as a folded
// row without a name, and a note's line after it went under that row.
function test_assistant_windows_same_studio_folds_no_nameless_place()
{
	$row = array('sender_id' => 3, 'text' => 'x', 'created_at' => 1);
	$lines = pg_design_ai_tab_lines(array(
		$row + array('id' => 1, 'sender_kind' => 'user', 'asked_place' => WS_MESSAGE_UNATTENDED, 'label' => ''),
		$row + array('id' => 2, 'sender_kind' => 'app', 'asked_place' => '', 'label' => ''),
		$row + array('id' => 3, 'sender_kind' => 'user', 'asked_place' => 'panel', 'label' => 'Panel'),
	), 3, 'studio:7', array(), array());

	pg_assert_same(array('', '', 'panel'), array_column($lines, 'place'), 'a mark no screen names is no place');
}
