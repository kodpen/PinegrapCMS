<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pieces an assistant makes in a person's talk that are drawn
 * in the background (includes/workspace/assistant_talk_pieces.php): the way
 * chosen, a video's limits and frames, the pieces a tab is offered (never
 * another person's, nor one another tab holds), the work list's lines, the
 * day a piece waits, and the browser's parts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_pieces.php');

function assistant_background_piece_test_piece($over = array())
{
	return $over + array('id' => 'a1', 'kind' => 'video', 'channel' => 7, 'request' => 0, 'way' => 'tab', 'state' => 'waiting',
		'made' => 1000000, 'tab_at' => 0, 'done' => 0, 'count' => 300);
}

// The server draws a video whose every part, format, frames and sounds it
// takes; anything else, and every picture it left, is a tab's.
function test_assistant_piece_way()
{
	$all = array('kind' => 'video', 'shapes' => true, 'encoder' => true, 'fits' => true, 'sound' => true);

	pg_assert_same('server', ws_talk_piece_way($all));

	foreach (array('shapes', 'encoder', 'fits', 'sound') as $missing) {
		pg_assert_same('tab', ws_talk_piece_way(array($missing => false) + $all), 'without ' . $missing);
	}

	pg_assert_same('tab', ws_talk_piece_way(array('kind' => 'picture') + $all), 'a picture left by the server');
}

// A video keeps the server's limits on both ways: 450 frames, 30 a second
// while they fit, fewer for a longer one, never under 12.
function test_assistant_piece_video_limits()
{
	$limits = ws_talk_video_limits();

	pg_assert_same(450, $limits['frames']);
	pg_assert_same(200000000, $limits['footage']);
	pg_assert_same(60, $limits['seconds']);
	pg_assert_same(256 * 1024 * 1024, $limits['bytes']);
	pg_assert_same(array('error' => '', 'fps' => 30, 'count' => 300), ws_talk_video_frames(10000));
	pg_assert_same(array('error' => '', 'fps' => 30, 'count' => 450), ws_talk_video_frames(15000));
	pg_assert_same(array('error' => '', 'fps' => 22, 'count' => 440), ws_talk_video_frames(20000));
	pg_assert_same('long', ws_talk_video_frames(40000)['error']);
	pg_assert_same('still', ws_talk_video_frames(0)['error']);

	foreach (array(1000, 10000, 15000, 20000, 37500) as $ms) {
		pg_assert_true(ws_talk_video_frames($ms)['count'] <= $limits['frames'], $ms . ' ms stays within the frames');
	}

	$save = ws_talk_video_save(array('artboard' => array('width' => 1920, 'height' => 1080)), 30, 100);
	pg_assert_same(1280, $save['edge'], 'the long edge brought to 1280');
	pg_assert_same(array('edge' => 600, 'fps' => 24, 'loop' => 0, 'dither' => true, 'sound' => true),
		ws_talk_video_save(array('artboard' => array('width' => 600, 'height' => 600)), 24, 240));

	// 300 frames of 1280 x 720 pass the server's bound; smaller frames fit.
	$save = ws_talk_video_save(array('artboard' => array('width' => 1280, 'height' => 720)), 30, 300);
	$w = $save['edge'];
	$h = (int) round(720 * $w / 1280);
	pg_assert_same(1088, $w);
	pg_assert_true(300 * $w * $h <= 200000000, 'within frames times pixels');
	pg_assert_same(0, $w % 2, 'an even edge');
	pg_assert_same(null, ws_talk_video_save(array(), 30, 10), 'no board');
}

// A tab is offered its talk's waiting pieces left to a tab; not the
// server's, a done one, another talk's, one past its day or one another tab
// holds, unless that tab is the asking one.
function test_assistant_piece_offered()
{
	$now = 1000000 + 60;
	$pieces = array(
		assistant_background_piece_test_piece(),
		assistant_background_piece_test_piece(array('id' => 'b2', 'way' => 'server')),
		assistant_background_piece_test_piece(array('id' => 'c3', 'state' => 'done')),
		assistant_background_piece_test_piece(array('id' => 'd4', 'channel' => 8)),
		assistant_background_piece_test_piece(array('id' => 'e5', 'kind' => 'picture', 'tab_at' => $now - 10)),
		assistant_background_piece_test_piece(array('id' => 'f6', 'kind' => 'picture', 'tab_at' => $now - 31)),
	);

	pg_assert_same(array(array('id' => 'a1', 'kind' => 'video'), array('id' => 'f6', 'kind' => 'picture')), ws_talk_pieces_offered($pieces, 7, $now),
		'held by another tab: not offered; a tab gone quiet for 30 s: offered again');
	pg_assert_same(array('a1', 'e5', 'f6'), array_column(ws_talk_pieces_offered($pieces, 7, $now, 'e5'), 'id'), 'the holding tab keeps its piece');
	pg_assert_same(array(), ws_talk_pieces_offered($pieces, 7, $now + WS_TALK_PIECE_WAIT), 'past the day: none');
}

// Each person's pieces are a file of their own: a tab reads only its
// person's, so another person's piece is never offered.
function test_assistant_piece_own_person()
{
	$mine = 900000001;
	$other = 900000002;

	pg_assert_true(ws_talk_pieces_path($mine) !== ws_talk_pieces_path($other));
	pg_assert_same('', ws_talk_pieces_path(0), 'no person, no file');

	$added = ws_talk_piece_add($other, array('kind' => 'video', 'channel' => 7, 'request' => 0, 'way' => 'tab', 'count' => 10));

	try {
		pg_assert_same(array(), ws_talk_pieces_read($mine), 'nothing of the other person read');
		pg_assert_same(null, ws_talk_piece_open($mine, $added['id']), 'the other person\'s piece is not opened');
		pg_assert_same(array(), ws_talk_pieces_sync($mine, 7, array('piece' => $added['id'], 'done' => 5))['offered']);
		pg_assert_same(0, (int) ws_talk_pieces_read($other)[0]['done'], 'nor changed by another person\'s tab');
		pg_assert_same(1, count(ws_talk_pieces_sync($other, 7, null)['offered']), 'offered to its own person');

		// A video's document is kept under its id before the piece is listed.
		$kept = ws_talk_piece_add($other, array('id' => 'ffff0001', 'kind' => 'video', 'channel' => 9, 'request' => 0, 'way' => 'server', 'count' => 10));
		pg_assert_same('ffff0001', $kept['id'], 'an id given is kept');
		pg_assert_same('waiting', $kept['state']);
	} finally {
		@unlink(ws_talk_pieces_path($other));
	}

	pg_assert_false(is_file(ws_talk_pieces_path($other)));
}

// A piece waits a day; then it is ended and its request's work list says
// "Not drawn: no panel tab was open."
function test_assistant_piece_day()
{
	$piece = assistant_background_piece_test_piece();

	pg_assert_false(ws_talk_piece_expired($piece, 1000000 + WS_TALK_PIECE_WAIT));
	pg_assert_true(ws_talk_piece_expired($piece, 1000000 + WS_TALK_PIECE_WAIT + 1));
	pg_assert_false(ws_talk_piece_expired(array('state' => 'done') + $piece, 1000000 + 2 * WS_TALK_PIECE_WAIT), 'only a waiting piece ends');
	pg_assert_same(86400, WS_TALK_PIECE_WAIT);

	$user = 900000003;
	$request = 900000004;
	ws_talk_pieces_change($user, function () use ($request) {
		return array(assistant_background_piece_test_piece(array('id' => 'ab12', 'request' => $request, 'made' => time() - WS_TALK_PIECE_WAIT - 5)));
	});

	try {
		$sync = ws_talk_pieces_sync($user, 7, null);
		$lines = ws_talk_work_read($request);

		pg_assert_false($sync['waiting'], 'nothing waits once it ended');
		pg_assert_false(is_file(ws_talk_pieces_path($user)), 'the list goes with its last piece');
		pg_assert_same('piece_ended_video', $lines[0]['tool']);
		pg_assert_false($lines[0]['ok']);
		pg_assert_same(lang('Not drawn: no panel tab was open.'), ws_talk_work_rows($lines)[0]['text']);
	} finally {
		@unlink(ws_talk_pieces_path($user));
		@unlink(ws_talk_work_path($request));
	}
}

// The work list's lines: who draws and how far, the waiting line.
function test_assistant_piece_rows()
{
	$now = 1000000 + 60;
	$rows = ws_talk_piece_rows(array(
		assistant_background_piece_test_piece(array('way' => 'server', 'done' => 124)),
		assistant_background_piece_test_piece(array('id' => 'b2', 'done' => 40, 'tab_at' => $now)),
		assistant_background_piece_test_piece(array('id' => 'c3', 'done' => 12)),
		assistant_background_piece_test_piece(array('id' => 'd4')),
		assistant_background_piece_test_piece(array('id' => 'e5', 'channel' => 8)),
	), 7, $now, 'c3');
	$frames = function ($done, $count) {
		return ' · ' . lang(array('string' => '{var:1} / {var:2} frames', 'vars' => array($done, $count)));
	};

	pg_assert_same(4, count($rows), 'another talk\'s piece has no line');
	pg_assert_same(lang('The server is drawing') . $frames(124, 300), $rows[0]['text']);
	pg_assert_true($rows[0]['run']);
	pg_assert_same(lang('Another panel tab is drawing') . $frames(40, 300), $rows[1]['text']);
	pg_assert_same(lang('This tab is drawing') . $frames(12, 300), $rows[2]['text']);
	pg_assert_same(lang('It goes on while the tab stays open.'), $rows[2]['note']);
	pg_assert_same(lang('Waiting for an open panel tab'), $rows[3]['text']);
	pg_assert_true($rows[3]['wait']);
	pg_assert_false($rows[3]['run']);
	pg_assert_same(lang('Not drawn: no panel tab was open.'), ws_talk_work_label('piece_ended_picture'));
	pg_assert_same(lang('Drew a video'), ws_talk_work_label('piece_drawn_video'));
}

// The tool, its routing, the picture left to a tab and the browser's parts.
function test_assistant_piece_places()
{
	$tool = function ($name, $description, $properties, $required) {
		return array('name' => $name, 'properties' => $properties, 'required' => $required);
	};
	$made = ws_talk_video_tool($tool);

	pg_assert_same('make_video', $made['name']);
	pg_assert_same(array('file'), $made['required']);
	pg_assert_same(array('mp4', 'webm'), $made['properties']['format']['enum']);

	$ai = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_true(strpos($ai, "return ws_talk_video_make(\$asker, \$row, (array) \$args);") !== false, 'make_video is routed');
	pg_assert_true(strpos($ai, 'ws_talk_pieces_job(120);') !== false, 'the hourly job carries the pieces');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_picture.php'), 'ws_talk_piece_picture(') !== false,
		'a pending picture is left to a tab');
	pg_assert_true(function_exists('pg_image_editor_action_talk_piece'), 'the video\'s upload action');

	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/pg_assistant.txt');
	pg_assert_true(strpos($list, "assets/js/pg_assistant_pieces.js\nassets/js/pg_assistant_talk.js") !== false, 'bundled before the talk');

	$talk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_true(strpos($talk, 'syncing.drawing = drawing;') !== false, 'the tab\'s word rides the talk\'s own poll');
	pg_assert_true(strpos($talk, 'pieces.take(got.pieces);') !== false);

	$pieces = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_pieces.js');
	pg_assert_false((bool) preg_match('/setTimeout|setInterval/', $pieces), 'no timer of its own');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js'), 'X.makePiece = function') !== false);
}

// A canvas that does not move lasts five seconds all the same: its video is
// refused by what is on it, not by its length. A sound that is heard makes
// one, as in the editor.
function test_assistant_piece_video_of_a_still_canvas()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_frames.php');
	$text = array('id' => 'a', 'type' => 'text', 'text' => 'Sale', 'x' => 10, 'y' => 10, 'w' => 200, 'h' => 60);
	$still = array('artboard' => array('width' => 600, 'height' => 400), 'layers' => array($text));
	$sound = function ($more) use ($still) {
		return $still + array('sounds' => array($more + array('id' => 'm', 'src' => '/files/tune.mp3', 'length' => 4000, 'to' => 4000)));
	};

	pg_assert_same(5000.0, pg_picture_motion_total($still), 'its length says nothing');
	pg_assert_same('still', ws_talk_video_frames(ws_talk_video_total($still))['error']);
	pg_assert_same('still', ws_talk_video_frames(ws_talk_video_total($sound(array('muted' => true))))['error'], 'a muted sound');
	pg_assert_same('', ws_talk_video_frames(ws_talk_video_total($sound(array())))['error'], 'a picture with music');
	pg_assert_same('', ws_talk_video_frames(ws_talk_video_total($sound(array('src' => 'https://example.com/a.mp3'))))['error'], 'a sound the server cannot tell of');

	$moves = array('layers' => array(array('anim' => array('in' => array('kind' => 'fade'))) + $text)) + $still;
	pg_assert_same(array('error' => '', 'fps' => 30, 'count' => 150), ws_talk_video_frames(ws_talk_video_total($moves)));
	pg_assert_same('long', ws_talk_video_frames(ws_talk_video_total(array('motion' => array('duration' => 60000)) + $moves))['error'], 'and a long one is refused as before');

	pg_assert_contains('ws_talk_video_frames(ws_talk_video_total($doc))', pg_test_function_source('ws_talk_video_make'), 'the tool asks it');
}
