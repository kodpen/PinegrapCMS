<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant makes when it is asked in a note
 * (includes/workspace/assistant_note_cards.php): the asker's own talk it is
 * kept in, whose right it needs at the request and at the keep, what may be
 * read and changed from a note, the note's one line, and the address of a
 * picture still to be drawn.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

ws_ai_cards_load();

/**
 * The functions under test copied under the prefix anc_, with what they ask
 * of the site answered from $GLOBALS['anc']. Defined once.
 */
function assistant_note_cards_load()
{
	if (function_exists('anc_ws_ai_note_made_run')) {
		return;
	}

	$answers = array(
		'ws_talk_ready'              => 'return true;',
		'ws_talk_assistant_on'       => 'return $GLOBALS["anc"]["on"];',
		'ws_user_may_use_assistants' => 'return $GLOBALS["anc"]["use"];',
		'ws_note_for'                => '$GLOBALS["anc"]["need"][] = func_get_arg(2); return $GLOBALS["anc"]["note"];',
		'ws_note_locked_by_owner'    => 'return $GLOBALS["anc"]["locked"];',
		'ws_ai_viewer'               => 'return $GLOBALS["anc"]["asker"];',
		'no_acl_check'               => 'return $GLOBALS["anc"]["upload"];',
		'ws_talk_open'               => 'return array("ok" => true, "channel_id" => 70);',
		'ws_channel'                 => 'return array("id" => (int) func_get_arg(0), "kind" => "assistant");',
		'ws_message'                 => 'return array("id" => func_get_arg(0), "file_id" => 31);',
		'ws_ai_note_line_open'       => '$GLOBALS["anc"]["lines"]++; return $GLOBALS["anc"]["line"];',
		'ws_ai_note_drawn'           => 'return array(array("name" => "a.png", "file" => 31, "message_id" => 81));',
		'ws_talk_answering'          => '$GLOBALS["anc"]["reach"] = func_get_arg(0)["id"]; $work = func_get_arg(1); return $work();',
		'ws_talk_work_tool'          => '$GLOBALS["anc"]["work"][] = array(func_get_arg(0)["channel_id"], func_get_arg(1)); return null;',
		'db_item'                    => 'return $GLOBALS["anc"]["row"];',
		'db_value'                   => 'return $GLOBALS["anc"]["row"]["status"];',
	);
	$copied = pg_test_functions_followed(array('ws_ai_note_talk_refusal', 'ws_ai_note_made_refusal', 'ws_ai_note_piece_refusal', 'ws_ai_note_made_run'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function anc_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge(array_keys($copied), array_keys($answers))) . ')\(/', 'anc_$1(', $code));
}

function assistant_note_cards_site($over = array())
{
	assistant_note_cards_load();
	$GLOBALS['anc'] = $over + array(
		'on' => true, 'use' => true, 'note' => array('id' => 8), 'locked' => false, 'upload' => true, 'line' => 90, 'lines' => 0, 'need' => array(), 'work' => array(), 'reach' => 0,
		'asker' => array('id' => 3, 'role' => 3, 'member' => true),
		'row' => array('id' => 9, 'note_id' => 8, 'task_id' => 0, 'channel_id' => 0, 'message_id' => 0, 'requested_by' => 3, 'status' => 'running', 'agent' => 'ai'),
	);

	return $GLOBALS['anc']['row'];
}

// Everything a talk's request makes is made for a note too, and only what
// makes something new needs the talk's line.
function test_assistant_note_cards_tools()
{
	$abilities = ws_assistant_abilities();
	$tools = array_merge($abilities['picture'], $abilities['video'], $abilities['document'], $abilities['canvas'], $abilities['live_page']);
	$listed = array_keys(ws_ai_note_made_tools());
	sort($tools);
	sort($listed);

	pg_assert_same($tools, $listed);
	pg_assert_same(array('read_canvas', 'edit_canvas', 'read_live_page', 'edit_live_page'), array_keys(array_filter(ws_ai_note_made_tools(), function ($new) {
		return !$new;
	})));
}

// The tool runs as the asker's talk's: its channel, its line as the question,
// no note; a request asked elsewhere runs as it is.
function test_assistant_note_cards_in_the_talk()
{
	$row = assistant_note_cards_site();
	$asker = $GLOBALS['anc']['asker'];
	$ran = array();
	$run = function ($asked) use (&$ran) {
		$ran[] = $asked;

		return array('ok' => true, 'message_id' => 82);
	};

	$result = anc_ws_ai_note_made_run($row, $asker, 'draw_canvas', array('svg' => '<svg>'), $run);

	pg_assert_same(array(0, 70, 90, 9), array($ran[0]['note_id'], $ran[0]['channel_id'], $ran[0]['message_id'], $ran[0]['id']));
	pg_assert_same(70, $GLOBALS['anc']['reach'], 'inside the talk\'s answer reach');
	pg_assert_same(31, $result['file'], 'the file, for a video of it');
	pg_assert_same(array(array(70, 'draw_canvas')), $GLOBALS['anc']['work'], 'a row of the talk\'s work list');

	anc_ws_ai_note_made_run(array('note_id' => 0, 'channel_id' => 5) + $row, $asker, 'draw_canvas', array(), $run);
	pg_assert_same(5, $ran[1]['channel_id'], 'a channel\'s request stays its own');
	pg_assert_same(1, $GLOBALS['anc']['lines']);

	$row = assistant_note_cards_site(array('line' => 0));
	pg_assert_true(isset(anc_ws_ai_note_made_run($row, $asker, 'write_document', array(), $run)['error']), 'no line, nothing is made');
	pg_assert_same(2, count($ran));
}

// Others read the note's answer: the rest of the private talk is not opened.
function test_assistant_note_cards_only_its_own()
{
	$row = assistant_note_cards_site();
	$run = function () {
		return array('ok' => true);
	};

	pg_assert_same(array('ok' => true), anc_ws_ai_note_made_run($row, $GLOBALS['anc']['asker'], 'read_canvas', array('message_id' => '81'), $run));
	pg_assert_same(array(), $GLOBALS['anc']['work'], 'a read is no step');
	pg_assert_same(0, $GLOBALS['anc']['lines'], 'nor does it write a line');

	foreach (array('read_canvas', 'edit_canvas', 'read_live_page', 'edit_live_page') as $name) {
		foreach (array(array('message_id' => 82), array()) as $args) {
			pg_assert_contains('not a canvas or a live page made from this note', anc_ws_ai_note_made_run($row, $GLOBALS['anc']['asker'], $name, $args, $run)['error']);
		}
	}
}

// Every reason nothing can be made, before anything is.
function test_assistant_note_cards_refusal()
{
	$row = assistant_note_cards_site();
	pg_assert_same('', anc_ws_ai_note_made_refusal($row, $GLOBALS['anc']['asker']));
	pg_assert_same(array('view'), $GLOBALS['anc']['need'], 'the note is asked as the asker reads it');

	foreach (array(
		'the right to use the assistants is taken back' => array('use' => false),
		'the assistant is off'                          => array('on' => false),
		'the asker left the team'                       => array('asker' => null),
		'the note is deleted or no longer shared'       => array('note' => null),
		'the note is locked'                            => array('locked' => true),
	) as $why => $over) {
		$row = assistant_note_cards_site($over);
		$ran = false;
		$result = anc_ws_ai_note_made_run($row, $GLOBALS['anc']['asker'], 'draw_picture', array(), function () use (&$ran) {
			$ran = true;

			return array('ok' => true);
		});
		pg_assert_true(isset($result['error']) && !$ran, $why);
		pg_assert_same(0, $GLOBALS['anc']['lines'], $why . ': no line in the talk');
	}

	foreach (array('answered', 'failed', 'cancelled') as $status) {
		$row = assistant_note_cards_site();
		$GLOBALS['anc']['row']['status'] = $status;
		pg_assert_true(anc_ws_ai_note_made_refusal($row, $GLOBALS['anc']['asker']) !== '', $status);
	}
}

// Asked again when a tab or the server brings the piece. What was made is the
// asker's own: the note may be gone by then.
function test_assistant_note_cards_piece()
{
	$piece = array('request' => 9, 'kind' => 'video');

	assistant_note_cards_site(array('note' => null));
	$GLOBALS['anc']['row']['status'] = 'answered';
	pg_assert_same('', anc_ws_ai_note_piece_refusal(3, $piece));

	foreach (array('use' => array('use' => false), 'left' => array('asker' => null), 'files' => array('upload' => false)) as $why => $over) {
		assistant_note_cards_site($over);
		pg_assert_true(anc_ws_ai_note_piece_refusal(3, $piece) !== '', $why);
	}

	assistant_note_cards_site(array('upload' => false));
	pg_assert_same('', anc_ws_ai_note_piece_refusal(3, array('kind' => 'picture') + $piece), 'the picture of a canvas already in the talk');

	assistant_note_cards_site();
	$GLOBALS['anc']['row']['status'] = 'cancelled';
	pg_assert_true(anc_ws_ai_note_piece_refusal(3, $piece) !== '', 'a stopped run');
	$GLOBALS['anc']['row']['note_id'] = 0;
	pg_assert_same('', anc_ws_ai_note_piece_refusal(3, $piece), 'another request\'s piece is not judged here');

	foreach (array('ws_talk_piece_video_keep', 'ws_talk_piece_picture_take') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_ai_note_piece_refusal(', $source, $function . ' asks');
		pg_assert_contains("'piece_refused'", $source, $function . ' says why');
	}

	pg_assert_true(ws_talk_work_label('piece_refused_video') !== ws_talk_work_label('piece_ended_video'));
	pg_assert_same(ws_talk_work_label('piece_refused_video'), ws_talk_work_label('piece_refused_picture'));
}

// The note's line names what stands in the talk, a video on its way too.
function test_assistant_note_cards_line()
{
	$file = array('pictures' => array(array('pending' => true)), 'documents' => array(array(), array()), 'pages' => array(array()));
	$pieces = array(
		array('request' => 9, 'kind' => 'picture', 'state' => 'waiting'),
		array('request' => 9, 'kind' => 'video', 'state' => 'waiting'),
		array('request' => 4, 'kind' => 'video', 'state' => 'waiting'),
	);

	pg_assert_same(5, ws_ai_note_made_count($file, $pieces, 9), 'the picture that waits is counted once');
	pg_assert_same(0, ws_ai_note_made_count(array('lines' => array()), array(), 9));

	$source = pg_test_function_source('ws_ai_note_answer');
	pg_assert_contains('ws_ai_note_made_of($row) > 0', $source, 'something made has its line');
	pg_assert_contains('ws_ai_note_line_drop($row)', $source, 'a line under which nothing was made goes');
	pg_assert_contains('ws_ai_note_made_of($row)', pg_test_function_source('ws_ai_note_failed'), 'a run given up shows what it made');
	pg_assert_contains("ws_note_for(\$asker, (int) \$row['note_id'], 'view')", pg_test_function_source('ws_ai_note_talk_post'), 'a note the asker reads no more is not named');
}

// The brief of both assistants says where it goes.
function test_assistant_note_cards_told()
{
	$rule = ws_ai_note_made_rule('Maria Rossi');

	foreach (array('draw_picture', 'draw_canvas', 'make_video', 'make_live_page', 'write_document', 'Maria Rossi') as $word) {
		pg_assert_contains($word, $rule);
	}

	$told = ws_claude_note_made_told(41);

	foreach (array('picture', 'canvas', 'canvas-photos', 'page', 'document') as $route) {
		pg_assert_contains('/workspace/claude/requests/41/' . $route, $told);
	}

	pg_assert_false(strpos($told, 'video') !== false, 'Claude makes none');
}

// Claude's routes run a note's request the same way, after the dry run.
function test_assistant_note_cards_claude()
{
	foreach (array('ws_api_claude_picture', 'ws_api_claude_canvas', 'ws_api_claude_page', 'ws_api_claude_document') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_true(strpos($source, 'ws_ai_note_made_run(') > strpos($source, 'api_dry_run_stop('), $function);
	}

	pg_assert_contains('ws_api_claude_note_guard($row, $asker)', pg_test_function_source('ws_api_claude_talk_request'), 'refused before a dry run ends');
	pg_assert_contains('ws_api_claude_note_guard($row, $asker)', pg_test_function_source('ws_api_claude_picture'));
}

// A blank still to be drawn has an address of its own, so the browser asks
// again for the picture that came in.
function test_assistant_note_cards_picture_address()
{
	$doc = array('artboard' => array('width' => 40, 'height' => 30));
	$design = array('file_id' => 31, 'message_id' => 81);
	$drawn = ws_talk_design_card($design, 'a.png', $doc, 2, '/p/', '/')['url'];
	$waits = ws_talk_design_card($design, 'a.png', $doc + array('picture' => 'pending'), 2, '/p/', '/')['url'];
	$server = ws_talk_design_card($design, 'a.png', $doc + array('picture' => 'server'), 2, '/p/', '/')['url'];

	pg_assert_same('/a.png?v=2', $drawn);
	pg_assert_same(3, count(array_unique(array($drawn, $waits, $server))));

	$picture = array('file_id' => 31, 'width' => 40, 'height' => 30);
	pg_assert_same('/a.png', ws_talk_picture_card($picture, 'a.png', '/p/', '/')['url']);
	pg_assert_true(ws_talk_picture_card(array('pending' => true) + $picture, 'a.png', '/p/', '/')['url'] !== '/a.png');

	$talk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_contains('lines.some(waits)', $talk, 'an open talk reads the answer again once its piece is drawn');
	pg_assert_contains("['drawing'] =", pg_test_function_source('ws_talk_extras'));
}

// A basic member only reads their own talk's folder: the picture of a canvas
// they asked for there is still theirs to finish.
function test_assistant_note_cards_basic_member()
{
	pg_assert_contains('$picture, $task || is_array($channel))', pg_test_function_source('ws_talk_piece_picture_take'));
}
