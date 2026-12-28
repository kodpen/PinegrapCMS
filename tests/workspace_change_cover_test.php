<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a canvas set as a post's picture in one step
 * (includes/workspace/change_cover.php, change_picture.php): the value a
 * field takes, the change it makes, that a person presses it every time, the
 * file it becomes, the texts inside a drawing, and what an assistant is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A canvas is named by its message; anything near it is not read as one.
function test_ws_change_cover_value()
{
	$field = array('record_files', array(20), 'Files', '__files');

	pg_assert_same(array('cover' => array('id' => 0, 'name' => '', 'new' => 1, 'canvas' => 12)), ws_cp_value($field, array('cover' => 'canvas:12')), 'named');
	pg_assert_same(12, ws_cp_canvas(array('canvas' => 12)), 'as the change keeps it');

	foreach (array('canvas:', 'canvas:0', 'canvas:-1', 'canvas:1 2', 'canvas:x', "canvas:1\n2") as $value) {
		pg_assert_same(null, ws_cp_value($field, array('cover' => $value)), $value);
	}

	pg_assert_same(0, ws_cp_canvas(12), 'a file');
}

// An empty field that gets a canvas is a change, and a required one is filled.
function test_ws_change_cover_is_a_change()
{
	$field = array('record_files', array(20), 'Files', '__files');
	$to = array('cover' => array('id' => 0, 'name' => '', 'new' => 1, 'canvas' => 12));
	$pair = ws_pf_pair($field, array('cover' => array('id' => 0, 'name' => '')), $to);

	pg_assert_same($to, $pair['to']);
	pg_assert_same('', ws_ai_agenda_form_answers_refusal(array(array('id' => 3, 'name' => 'cover', 'label' => 'Cover', 'type' => 'file upload', 'required' => 1)), array(), true, $to), 'required');
}

// It puts a picture of the Workspace on the site: nothing applies it alone.
function test_ws_change_cover_waits_for_a_person()
{
	$row = function ($name, $to) {
		return array('record_type' => 'form', 'action' => 'update', 'record_id' => 5, 'status' => 'pending', 'fields' => json_encode(array(array('name' => $name, 'from' => null, 'to' => $to))));
	};

	pg_assert_true(ws_change_takes_canvas($row('files', array('cover' => array('id' => 0, 'canvas' => 12)))), 'a canvas');
	pg_assert_true(ws_change_row_asks_always($row('files', array('cover' => array('id' => 0, 'canvas' => 12)))), 'asked every time');
	pg_assert_true(!ws_change_takes_canvas($row('files', array('cover' => array('id' => 9, 'name' => 'a.png')))), 'a file');
	pg_assert_true(!ws_change_takes_canvas($row('answers', array('canvas' => '12'))), 'an answer of that name');

	foreach (array('ws_assist_apply_at_once', 'ws_assist_decide_close', 'ws_talk_leave_row_may') as $name) {
		pg_assert_contains('ws_change_takes_canvas($', pg_test_function_source($name), $name);
	}
}

// Texts of a drawing are counted; text layers, empty and hidden ones not.
function test_ws_change_cover_words_inside()
{
	$svg = function ($markup, $more = array()) {
		return array('type' => 'svg', 'markup' => $markup) + $more;
	};
	$texts = '<g><text x="1">Yaz <tspan>indirimi</tspan></text><text/><text> </text><svg:text>50%</svg:text><textPath>no</textPath></g>';

	pg_assert_same(2, ws_change_cover_words_inside(array('layers' => array($svg($texts), array('type' => 'text', 'text' => 'Title')))));
	pg_assert_same(0, ws_change_cover_words_inside(array('layers' => array($svg($texts, array('hidden' => true)), $svg('<g><path d="M0 0"/></g>')))));
	pg_assert_same(1, ws_change_cover_words_inside(json_decode('{"layers":[{"type":"svg","markup":"<g><text>Ş<\/text><\/g>"}]}')), 'as objects');
	pg_assert_same(0, ws_change_cover_words_inside(null), 'no canvas');
}

// The split an agent's drawing gets leaves nothing the check would find.
function test_ws_change_cover_words_of_a_split_drawing()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="300"><rect width="600" height="300" fill="#224466"/><text x="40" y="120" font-family="Roboto" font-size="48" fill="#ffffff">Summer sale</text></svg>';
	$one = ws_canvas_from_svg($svg, '', false);
	$words = ws_canvas_from_svg($svg, '', 'words');

	pg_assert_same(array('', ''), array($one['error'], $words['error']));
	pg_assert_same(1, ws_change_cover_words_inside($one['doc']), 'one layer');
	pg_assert_same(0, ws_change_cover_words_inside($words['doc']), 'words apart');
}

// The road to a cover, told with the draft that lacks one.
function test_ws_change_cover_draft_told()
{
	$fields = array(array('name' => 'title', 'type' => 'text box'), array('name' => 'pdf', 'type' => 'file upload'), array('name' => 'picture', 'type' => 'file upload', 'role' => 'cover'));
	$told = ws_change_cover_draft_told($fields, array('title' => 'A'), 31);

	pg_assert_contains('"picture"', $told, 'the cover\'s own field');
	pg_assert_contains('id 31', $told);
	pg_assert_contains('layers words', $told);
	pg_assert_same('', ws_change_cover_draft_told($fields, array('picture' => 9), 31), 'it has one');
	pg_assert_same('', ws_change_cover_draft_told(array($fields[0]), array(), 31), 'no field for one');
}

// The canvas is saved before the write and taken away when the write fails;
// a picture that is not drawn yet leaves the card waiting.
function test_ws_change_cover_applied()
{
	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_cover_run.php') . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'it ran: ' . implode("\n", $lines));

	$file = array('id' => 90, 'name' => 'Cover.png', 'new' => 1);
	pg_assert_same(array('cover' => $file, 'second' => $file, 'pdf' => array('id' => 3, 'name' => 'a.pdf', 'new' => 1)), $out['laid']['values']['files'], 'one canvas is saved once');
	pg_assert_same($out['laid']['values']['files'], $out['laid']['fields'][0]['to'], 'the change keeps the file, for its Undo');
	pg_assert_same(array(90 => 'Cover.png'), $out['laid']['covers']);
	pg_assert_contains('Cover.png', $out['laid']['said']);
	pg_assert_same(array('format' => 'png', 'folder' => 4), $out['saved'], 'with its layers, in the open folder');
	pg_assert_same(array(4, 7, 0, 0), $out['folders'], 'open to visitors and the person\'s: the applications\', the form\'s, neither closed nor another\'s');
	pg_assert_true(isset($out['pending']['error']) && !isset($out['pending']['fields']), 'not drawn yet');
	pg_assert_same(1, $out['drawn'], 'the server was asked to draw it');
	pg_assert_same(array('A canvas', 'A canvas. 1 text'), $out['said'], 'told without its name, with the texts of its drawing');
	pg_assert_same(array(90), $out['forgotten'], 'the first file goes when the second cannot be made');

	// A new record, by either kind that makes one.
	foreach (array('form_id', 'form') as $name) {
		foreach (array('both' => array('Uploads', 4), 'uploads' => array('Uploads', 4), 'own' => array('Blog', 7)) as $open => $goes) {
			pg_assert_same(array('check' => '', 'card' => $goes[0], 'save' => '', 'saved' => $goes[1]), $out['new'][$name][$open], $name . ', open: ' . $open);
		}

		$none = $out['new'][$name]['none'];
		pg_assert_contains('There is no folder open to visitors', $none['check'], $name . ': neither folder is open');
		pg_assert_same(array($none['check'], '', 0), array($none['save'], $none['card'], $none['saved']), $name . ': the save refuses as the check does');
	}

	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_contains('ws_change_covers_forget($pictures[\'covers\'])', $apply, 'a write that failed');
	pg_assert_true(strpos($apply, 'ws_change_covers_lay(') < strpos($apply, '$done = ws_change_write('), 'before the write');
}

// 3D asked for by the site's rules alone is told as closed, for a request
// about a post or a picture.
function test_ws_change_cover_rules_name_3d()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php');
	$rules = function () {
		return 'Görsel için 3D özgün çizimler tercih ediyoruz.';
	};

	foreach (array('Bir blog makalesi yaz', 'Kapak resmi hazırla', 'Write a post about coffee') as $words) {
		pg_assert_true(ws_canvas_ai_drawing_by_rules($words, $rules), $words);
	}

	pg_assert_true(!ws_canvas_ai_drawing_by_rules('Siparişleri listele', $rules), 'another request');
	pg_assert_true(!ws_canvas_ai_drawing_by_rules('Bir blog makalesi yaz', function () {
		return 'Kısa yaz.';
	}), 'rules without it');

	$told = implode('', ws_canvas_ai_drawing_closed_told('Bir blog makalesi yaz', 'no licence key', true));
	pg_assert_contains('content rules', $told);
	pg_assert_contains('no licence key', $told);
	pg_assert_contains('flat canvas drawing in its place', $told);
}
