<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant makes when it is asked in the Page Design
 * Studio: a canvas, a video, a document and a live page
 * (includes/workspace/assistant_studio_records.php). When their tools come,
 * what stands under the request's card and for whom, who draws what the
 * server cannot (assets/js/designer_ai.js), and the shortcuts of the tab's
 * writing box on a keyboard without Latin letters.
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/designer_overview_move_test.php');

ws_ai_cards_load();

// A piece on the person's list that waits for a tab.
function assistant_studio_made_piece($kind, $file_id = 0, $request = 9)
{
	return array('id' => 'a1', 'kind' => $kind, 'request' => $request, 'file_id' => $file_id, 'state' => 'waiting', 'way' => 'tab', 'made' => 1000);
}

// A request about the page is not sent these tools; load_tools names them,
// and brings each group by itself.
function test_assistant_studio_made_tools()
{
	$tools = array_map(function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => ''));
	}, array('answer', 'page_set', 'find_photos', 'draw_picture', 'draw_canvas', 'read_canvas', 'edit_canvas', 'make_video', 'write_document', 'make_live_page', 'read_live_page', 'edit_live_page'));
	$names = function ($list) {
		return array_map(function ($tool) {
			return $tool['function']['name'];
		}, $list);
	};
	$own = array('answer', 'page_set', 'find_photos', 'draw_picture');
	$first = ws_ai_studio_tools_pick($tools, array());

	pg_assert_same(array_merge($own, array('load_tools')), $names($first));

	foreach (array('draw_canvas', 'make_video', 'write_document', 'make_live_page') as $name) {
		pg_assert_contains($name, $first[4]['function']['description'], $name . ' is named');
		pg_assert_false(ws_assistant_window_refuses($name, 'studio'), $name . ' runs there');
	}

	pg_assert_same(array_merge($own, array('draw_canvas', 'read_canvas', 'edit_canvas', 'load_tools')), $names(ws_ai_studio_tools_pick($tools, array('canvas'))));
	pg_assert_same(array_merge($own, array('make_video', 'load_tools')), $names(ws_ai_studio_tools_pick($tools, array('picture'))));
	pg_assert_same(array_merge($own, array('write_document', 'load_tools')), $names(ws_ai_studio_tools_pick($tools, array('document'))));

	// draw_3d draws for the page there: the canvas tools name no draft of it.
	pg_assert_contains("empty(\$row['from_studio']) && pg_drawing_3d_offered()", pg_test_function_source('ws_ai_tools'));
}

// What stands under the request's card: what was made, what waits for a tab
// and what was given up.
function test_assistant_studio_made_of()
{
	$row = array('id' => 9);
	$design = array('file_id' => 5, 'pending' => true);

	pg_assert_same(null, ws_ai_studio_made($row, array(), array(), array('lines' => array(array('tool' => 'page_set', 'ok' => true))), 2000), 'a page change alone');

	$made = ws_ai_studio_made($row, array('designs' => array($design), 'documents' => array(array('title' => 'Plan')), 'links' => array(1)), array(assistant_studio_made_piece('picture', 5)), array(), 2000);
	pg_assert_same(array(array($design), array(array('title' => 'Plan')), true, array()), array($made['designs'], $made['documents'], $made['drawing'], $made['lines']), 'the canvas\'s own card says that it is drawn');
	pg_assert_true(!isset($made['links']), 'the link buttons stay left out');

	$video = ws_ai_studio_made($row, array(), array(assistant_studio_made_piece('video')), array(), 2000);
	pg_assert_same(array(true, array(lang('Your open tab draws it. Keep this page open: it appears here when it is done.'))), array($video['drawing'], $video['lines']));

	$edited = ws_ai_studio_made($row, array(), array(assistant_studio_made_piece('picture', 5)), array(), 2000);
	pg_assert_same(true, $edited['drawing'], 'a canvas of an earlier answer, changed: this tab still draws it');

	pg_assert_same(null, ws_ai_studio_made($row, array(), array(assistant_studio_made_piece('video', 0, 8)), array(), 2000), 'another request\'s piece');
	pg_assert_same(null, ws_ai_studio_made($row, array(), array(assistant_studio_made_piece('video')), array(), 1001 + WS_TALK_PIECE_WAIT), 'past its day');

	$ended = ws_ai_studio_made($row, array(), array(), array('lines' => array(array('tool' => 'piece_ended_video', 'ok' => false))), 2000);
	pg_assert_same(array(false, array(lang('Not drawn: no panel tab was open.'))), array($ended['drawing'], $ended['lines']));

	pg_assert_true(is_array(ws_ai_studio_made($row, array(), array(), array('lines' => array(array('tool' => 'edit_canvas', 'ok' => true))), 2000)), 'a change alone is not told as nothing proposed');
	pg_assert_same(null, ws_ai_studio_made($row, array(), array(), array('lines' => array(array('tool' => 'edit_canvas', 'ok' => false))), 2000), 'a refused one is');
}

// The person who asked alone is shown the cards, for a request that failed
// after it made something too.
function test_assistant_studio_made_tab()
{
	$row = array('id' => 0, 'requested_by' => 3, 'reply_message_id' => 40, 'channel_id' => 6);
	$line = array('cards' => array(), 'documents' => array(array('title' => 'Plan')));

	pg_assert_same(array(array('title' => 'Plan')), pg_design_ai_tab_records($row, 3, $line)['documents']);
	pg_assert_same(null, pg_design_ai_tab_records($row, 4, $line), 'another designer');
	pg_assert_contains("in_array(\$status, array('answered', 'failed'), true) ? pg_design_ai_tab_records(", pg_test_function_source('pg_design_ai_request_present'));

	pg_assert_same('1 design · 1 live page', pg_design_ai_tab_pieces_text(array('designs' => 1, 'pages' => 1)), 'asked elsewhere: named');
	pg_assert_contains('ws_talk_design_line(', pg_test_function_source('pg_design_ai_tab_page'), 'a canvas\'s own line is not drawn as a file\'s name');
}

// Claude's routes run the Studio's request as its talk's, and its brief names
// them, without the talk's work list, which the Studio does not take.
function test_assistant_studio_made_claude()
{
	pg_assert_same(array('page_id' => 0, 'from_studio' => 1), array_intersect_key(ws_api_claude_made_row(array('id' => 1, 'page_id' => 4)), array('page_id' => 1, 'from_studio' => 1)));
	pg_assert_same(array('id' => 1, 'page_id' => 0), ws_api_claude_made_row(array('id' => 1, 'page_id' => 0)), 'any other window\'s as it is');

	$told = ws_claude_talk_tools_told(7, true);

	foreach (array('/document', '/canvas (', '/canvas-photos', '/page (', '/picture') as $route) {
		pg_assert_contains('/workspace/claude/requests/7' . $route, $told);
	}

	pg_assert_false(strpos($told, '/work '), 'its own list is not the talk\'s');
	pg_assert_contains('/work (', ws_claude_talk_tools_told(7));
}

// The tab draws what the server leaves to a browser, reads the cards again
// when it is in, and keeps the cards that did not change.
function test_assistant_studio_made_script()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	$sources = pg_designer_part_files()['ai']['sources'];

	pg_assert_true(array_search('assets/js/pg_assistant_pieces.js', $sources, true) < array_search('assets/js/designer_ai.js', $sources, true));
	pg_assert_contains('cards.watch({ channel_id: waits.talk_id }, readMade, readMade)', $js);
	pg_assert_contains('place.parentNode.replaceChild(kept[id].node, place)', $js);
	pg_assert_contains('watch: watch}', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js'));

	$words = array_keys(pg_design_ai_tab_card_words());

	foreach (array('open', 'download', 'drawing', 'draw_again_video_text', 'save_note', 'doc_title', 'page_open') as $key) {
		pg_assert_true(in_array($key, $words, true), $key);
	}
}

// Ctrl+J and Ctrl+U in the box: the letter as the editor's other shortcuts
// read it, by the key's place on a keyboard without Latin letters.
function test_assistant_studio_made_keys()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');

	pg_assert_same(0, preg_match("/e\\.key[^\\n]*toLowerCase\\(\\)/", $js), 'no letter is compared by itself');
	pg_assert_contains("ctrlLetter(e) === 'u'", $js);
	pg_assert_contains("ctrlLetter(e) === 'j'", $js);
	pg_assert_contains('keyLetter: _sdKeyLetter', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));

	pg_assert_same(1, preg_match('/function ctrlLetter\(e\) \{.*?\n    \}/s', $js, $match));
	$got = designer_overview_move_run('style_designer.src.js', array('_sdKeyLetter'), 'function bridge() { return { keyLetter: _sdKeyLetter }; }' . "\n" . $match[0] . "\n" . <<<'JS'
console.log(JSON.stringify([
    ctrlLetter({ key: 'j', code: 'KeyJ', ctrlKey: true }), ctrlLetter({ key: 'J', code: 'KeyJ', ctrlKey: true }), ctrlLetter({ key: 'о', code: 'KeyJ', ctrlKey: true }),
    ctrlLetter({ key: 'г', code: 'KeyU', metaKey: true }), ctrlLetter({ key: 'ü', code: 'KeyU', ctrlKey: true }), ctrlLetter({ key: 'j', code: 'KeyJ' }),
    ctrlLetter({ key: 'j', code: 'KeyJ', ctrlKey: true, altKey: true }), ctrlLetter({ key: 'J', code: 'KeyJ', ctrlKey: true, shiftKey: true })
]));
JS
	);

	if ($got !== null) {
		pg_assert_same(array(array('j', 'j', 'j', 'u', '', '', '', '')), $got);
	}
}

// Escape closes the window in front, not the column behind it.
function test_assistant_studio_made_escape()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_same(1, preg_match("/if \\(document\\.querySelector\\('dialog\\[open\\]'\\)\\) return;\\s+var b = _sdDockBody\\(\\);/", $js));
}
