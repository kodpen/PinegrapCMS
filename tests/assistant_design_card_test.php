<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a design the assistant draws in a person's talk and its
 * Download (includes/workspace/assistant_talk_design.php): the canvas
 * tools offered in a talk and reaching only its canvases, the design's line
 * and card, the Download menu's rows by scenes and motion, the document's
 * PDF, the action's gate and the cards' script.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_design.php');

function assistant_design_card_test_source($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

function assistant_design_card_test_js($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

	return preg_match('/\n    function ' . preg_quote($name, '/') . '\(.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// The canvas tools are offered in a talk as in a channel: nothing keeps a
// talk out, its writer is its one person, and read and edit reach only a
// canvas of the request's own channel, so never one of another talk.
function test_assistant_design_tools_in_a_talk()
{
	$offered = assistant_design_card_test_source('includes/workspace/canvas_ai.php', 'ws_canvas_ai_offered');

	pg_assert_true($offered !== '');
	pg_assert_true(strpos($offered, 'is_assistant_talk') === false, 'a talk is not left out');
	pg_assert_contains('ws_assistant_writer(ws_canvas_ai_owner($app), $asker, $channel)', $offered);
	pg_assert_contains('return ws_talk_answer_writer($asker, $channel);', assistant_design_card_test_source('includes/workspace/messages.php', 'ws_assistant_writer'));

	$target = assistant_design_card_test_source('includes/workspace/canvas_ai.php', 'ws_canvas_ai_target');

	pg_assert_contains("((int) \$message['channel_id'] !== (int) \$channel['id'])", $target, 'another channel or talk is refused');

	$run = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

	pg_assert_contains('ws_talk_design_kept($row, $message, (int) $asker[\'id\']);', $run, 'a drawn canvas is named for its card');
	pg_assert_contains('ws_talk_design_pending($row, $message, (int) $asker[\'id\']);', $run, 'an edit is drawn again');
}

// The design's own line stands as its card: an answer's canvas under the
// request is left out; the person's own file line and a decision are not.
function test_assistant_design_line_left_out()
{
	$design = array('mine' => false, 'parent_id' => 40, 'sender_kind' => 'app', 'file' => array('name' => 'poster.png'), 'html' => '', 'kind' => 'message');

	pg_assert_true(ws_talk_design_line($design));
	pg_assert_true(ws_talk_line_left_out($design));
	pg_assert_true(!ws_talk_design_line(array('mine' => true) + $design), 'the person\'s own');
	pg_assert_true(!ws_talk_design_line(array('parent_id' => 0) + $design), 'an answer, not a reply');
	pg_assert_true(!ws_talk_design_line(array('file' => null) + $design), 'words only');
	pg_assert_true(!ws_talk_design_line(array('sender_kind' => 'user') + $design));
}

// The menu: picture and PDF always, the PDF's hint; a presentation with
// two scenes or more; a video while something moves.
function test_assistant_design_rows()
{
	$kinds = function ($rows) {
		return array_map(function ($r) { return $r['kind']; }, $rows);
	};

	pg_assert_same(array('png', 'pdf'), $kinds(ws_talk_design_rows(1, false)));
	pg_assert_same(array('png', 'pdf', 'video'), $kinds(ws_talk_design_rows(1, true)));
	pg_assert_same(array('png', 'pdf', 'pptx', 'video'), $kinds(ws_talk_design_rows(4, true)));

	$one = ws_talk_design_rows(1, false);
	$four = ws_talk_design_rows(4, true);

	pg_assert_same('', $one[0]['hint']);
	pg_assert_same('The first scene only.', $four[0]['hint']);
	pg_assert_same('Each page is a picture: its text cannot be selected.', $one[1]['hint']);
	pg_assert_same('Presentation (.pptx)', $four[2]['label']);
	pg_assert_same('Video (MP4)', $four[3]['label']);
}

// What moves: a layer's entrance, loop, exit or keys in any scene, the
// board's move, two scenes.
function test_assistant_design_moves()
{
	$still = array('artboard' => array('width' => 800, 'height' => 600), 'layers' => array(array('id' => 'l0', 'type' => 'text')));

	pg_assert_true(!ws_talk_design_moves($still));
	pg_assert_true(ws_talk_design_moves(array('layers' => array(array('anim' => array('in' => array('kind' => 'fade'))))) + $still));
	pg_assert_true(ws_talk_design_moves(array('layers' => array(array('keys' => array(array('t' => 0))))) + $still));
	pg_assert_true(!ws_talk_design_moves(array('layers' => array(array('anim' => array('in' => array('kind' => ''))))) + $still), 'an empty entrance');
	pg_assert_true(ws_talk_design_moves(array('motion' => array('base' => 'zoomin')) + $still));
	pg_assert_true(ws_talk_design_moves(array('layers' => array(array('type' => 'video', 'loop3d' => 'l0'))) + $still), 'the loop of a 3D drawing');
	pg_assert_true(ws_talk_design_moves(array('scenes' => array(array('layers' => array()), array('layers' => array()))) + $still));
	pg_assert_true(ws_talk_design_moves(array('scenes' => array(array('layers' => array(array('anim' => array('loop' => array('kind' => 'pulse'))))))) + $still), 'in a scene');
}

// The card: the version in the picture's address, the size and pages,
// pending, the addresses; nothing for a file that is gone.
function test_assistant_design_card()
{
	$doc = array('artboard' => array('width' => 1920, 'height' => 1080), 'layers' => array(), 'picture' => 'pending',
		'scenes' => array(array('layers' => array()), array('layers' => array()), array('layers' => array()), array('layers' => array())));
	$card = ws_talk_design_card(array('file_id' => 7, 'message_id' => 41), 'deck.png', $doc, 3, '/pg/', '/');

	pg_assert_same(7, $card['file_id']);
	pg_assert_same('/deck.png?v=3p', $card['url'], 'the blank still to be drawn has an address of its own');
	pg_assert_same('1920 × 1080 · 4 pages', $card['size']);
	pg_assert_same(4, $card['scenes']);
	pg_assert_true($card['pending']);
	pg_assert_same('/pg/view_folders.php?file=7&canvas=1', $card['open']);
	pg_assert_same('/pg/view_folders.php?file=7&send=1', $card['send']);
	pg_assert_same(4, count($card['rows']));

	unset($doc['scenes'], $doc['picture']);

	$one = ws_talk_design_card(array('file_id' => 7), 'banner.png', $doc, 1, '/pg/', '/');

	pg_assert_same('1920 × 1080', $one['size']);
	pg_assert_true(!$one['pending']);
	pg_assert_same('deck.png', ws_talk_design_card(array('file_id' => 7), 'pgbin_7_deck.png', $doc, 1, '/pg/', '/')['name'], 'a file in the Recycle Bin, under its own name');
	pg_assert_same(null, ws_talk_design_card(array('file_id' => 7), '', $doc, 1, '/pg/', '/'), 'the file is gone');
	pg_assert_same(null, ws_talk_design_card(array('file_id' => 7), 'x.png', null, 1, '/pg/', '/'), 'no canvas');
}

// A document's PDF: its title and text in the HTML, the charset first; a
// PDF written by dompdf; the download's file name.
function test_assistant_design_document_pdf()
{
	$html = ws_talk_document_pdf_html('Q4 <report>', '<p>Sales up.</p><!-- x -->');

	pg_assert_same(0, strpos($html, '<meta charset="utf-8">'));
	pg_assert_contains('<h1>Q4 &lt;report&gt;</h1>', $html);
	pg_assert_contains('<p>Sales up.</p>', $html);
	pg_assert_true(strpos($html, '<!--') === false);

	$pdf = ws_talk_document_pdf(array('title' => 'Monthly report', 'text' => "# Sales\nUp 4% in İzmir."));

	pg_assert_true(is_string($pdf) && (strncmp($pdf, '%PDF-', 5) === 0), 'a PDF');

	pg_assert_same('Monthly report.pdf', ws_talk_download_name('Monthly report', 'pdf'));
	pg_assert_same('a b.pdf', ws_talk_download_name('a/b', 'pdf'));
	pg_assert_same('document.pdf', ws_talk_download_name(' .. ', 'pdf'));
}

// The action: a panel action for every role that checks its own gate; a
// file is reached only through a talk the person reads, a document only
// through an answer of one.
function test_assistant_design_download_gate()
{
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	pg_assert_contains("'assistant_talk_download' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_download', 'exempt' => true, 'token' => true", $actions);

	$reach = assistant_design_card_test_source('includes/workspace/assistant_talk_design.php', 'ws_talk_design_reach');

	pg_assert_contains('!ws_can_read_channel($viewer, $channel)', $reach, 'a talk is read by its person alone, a channel by its readers');
	pg_assert_contains('ws_message_in_past($message)', $reach, 'not a channel\'s earlier conversation');

	$download = assistant_design_card_test_source('includes/workspace/assistant_talk_design.php', 'ws_talk_download');

	pg_assert_contains('ws_talk_design_reach($viewer,', $download);
	pg_assert_contains('!ws_can_read_channel($viewer, $channel)', $download, 'a document asks the read gate too');
	pg_assert_contains('!ws_can_see_task($viewer, ws_task($task_id))', $download, 'a run\'s document, whoever may see the task');
	pg_assert_true(strpos($download, 'ws_store_file') === false && strpos($download, 'db_query') === false, 'nothing is written');
}

// The script: the design's foot in its order, the menu from the server's
// rows, the status line; a video's Download, a document's PDF.
function test_assistant_design_cards_script()
{
	$design = assistant_design_card_test_js('pg_assistant_cards.js', 'design');

	pg_assert_true($design !== '');
	pg_assert_true(strpos($design, 'words.open') < strpos($design, 'words.download') && strpos($design, 'words.download') < strpos($design, 'foot.appendChild(send)'), 'Open, Download, Send to channel');
	pg_assert_contains('"data-bs-toggle", "menu"', $design);
	pg_assert_contains('data.rows.forEach', $design);
	pg_assert_contains('pieces.download(data.file_id, row.kind', $design);
	pg_assert_contains('words.download_failed', $design);
	pg_assert_contains('save.download = data.name;', assistant_design_card_test_js('pg_assistant_cards.js', 'video'));
	pg_assert_contains('words.download_pdf', assistant_design_card_test_js('pg_assistant_cards.js', 'documentCard'));
	pg_assert_contains('pieces.documentPdf(item.id || {request_id: item.request}, index)', assistant_design_card_test_js('pg_assistant_cards.js', 'results'));

	$pieces = assistant_design_card_test_js('pg_assistant_pieces.js', 'download');

	pg_assert_contains('kind: "open"', $pieces);
	pg_assert_contains('E.parts.makeDownload(', $pieces);
	pg_assert_contains('kind: "pptx", slides: made', $pieces);

	$editor = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js');

	pg_assert_contains('X.makeDownload = function (doc, kind, sourceId, name, watch)', $editor);
	pg_assert_contains('painter.pdfJob(', $editor);
	pg_assert_contains('painter.drawSlides()', $editor);
	pg_assert_contains('count = Math.max(1, M.sceneCount(doc))', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_present.js'), 'a canvas of one scene is one page');

	$words = pg_assistant_panel_words();

	foreach (array('download', 'download_pdf', 'download_busy', 'download_done', 'download_failed') as $key) {
		pg_assert_true(isset($words[$key]) && ($words[$key] !== ''), $key);
	}
}

// An edit of a talk's design is named in its own request as redrawn, so its
// answer brings the design as it is now; one drawn and edited by the same
// request is named once, among the drawn.
function test_assistant_design_redrawn_named()
{
	$run = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

	pg_assert_contains("ws_ai_task_made_kept(\$row, \$message, \$task ? 'designs' : 'redrawn');", $run);

	$named = ws_talk_designs_named(array(
		'designs' => array(array('file_id' => 7, 'message_id' => 41)),
		'redrawn' => array(array('file_id' => 7, 'message_id' => 41), array('file_id' => 9, 'message_id' => 43)),
	));

	pg_assert_same(array(7, 9), array_column($named, 'file_id'));
	pg_assert_same(array(false, true), array_column($named, 'redrawn'));
	pg_assert_same(array(), ws_talk_designs_named(array('lines' => array())));

	$extras = assistant_design_card_test_source('includes/workspace/assistant_talk_cards.php', 'ws_talk_extras');

	pg_assert_contains("!empty(\$file['redrawn'])", $extras, 'an answer that only edited a design has its card read');
	pg_assert_same(1, substr_count($extras, 'ws_talk_design_cards('), 'the files are asked for once');
}

// The newest card of a design goes on every line that holds it, and only
// there: what came in now beats what was held, no line gains a card, and
// lines without a change are the same objects.
function test_assistant_design_newest_on_every_line()
{
	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		pg_skip('node is not installed');
	}

	$code = assistant_design_card_test_js('pg_assistant_talk.js', 'designsNow');

	pg_assert_true($code !== '');

	$file = tempnam(sys_get_temp_dir(), 'pg_designs_now');
	file_put_contents($file, $code . '
var card = function (id, url, left) { return {file_id: id, url: url, left: left || ""}; };
var held = [
	{id: 1, mine: true},
	{id: 2, designs: [card(7, "a?v=2"), card(8, "b?v=1")]},
	{id: 4, designs: [card(9, "c?v=1")]},
	{id: 6, designs: [], redrawn: [card(7, "a?v=3p")]}
];
var edit = {id: 8, designs: [], redrawn: [card(7, "a?v=4s", "one thing")]};
var after = designsNow(held.concat([edit]), [edit]);
var urls = function (lines) { return lines.map(function (l) { return (l.designs || []).map(function (d) { return d.url; }).join(" "); }); };
var opened = designsNow(held, held);
// The drawn picture comes in on the answer read again, the older one first.
var again = {id: 8, designs: [], redrawn: [card(7, "a?v=4")]};
var drawn = designsNow([after[0], after[1], after[2], after[3], again], [again]);
// Read again after an undo: the first answer alone says it.
var undone = {id: 2, designs: [card(7, "a?v=5"), card(8, "b?v=1")]};
console.log(JSON.stringify({
	after: urls(after), left: after[1].designs[0].left, held: urls(held), same: after[2] === held[2] && after[0] === held[0],
	opened: urls(opened)[1], drawn: urls(drawn)[1], undone: urls(designsNow([undone, drawn[2], drawn[3], drawn[4]], [undone]))[0],
	nothing: designsNow(held, []).every(function (line, i) { return line === held[i]; })
}));
');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	$told = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($told), implode("\n", $out));
	pg_assert_same(array('', 'a?v=4s b?v=1', 'c?v=1', '', ''), $told['after'], 'the card where it stood, no second one');
	pg_assert_same('one thing', $told['left']);
	pg_assert_same(array('', 'a?v=2 b?v=1', 'c?v=1', ''), $told['held']);
	pg_assert_true($told['same'], 'a line without a change is kept');
	pg_assert_same('a?v=3p b?v=1', $told['opened']);
	pg_assert_same('a?v=4 b?v=1', $told['drawn'], 'the picture drawn a moment later');
	pg_assert_same('a?v=5 b?v=1', $told['undone']);
	pg_assert_true($told['nothing']);
}

// Every reading of the talk puts the newest card on its lines, and a
// reading of what is open reads the designs again without a request of
// their own.
function test_assistant_design_newest_in_every_reading()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_contains('var lines = designsNow(data.lines || [], data.lines || []);', $source);
	pg_assert_contains('lines = designsNow(got.lines || [], got.lines || []);', $source);
	pg_assert_contains('lines = designsNow(merge(lines, got.lines || []), got.lines || []);', $source);
	pg_assert_contains('lines = designsNow(merge(got.lines || [], lines), got.lines || []);', $source);
	pg_assert_contains('var after = designsNow(merge(brought, lines), brought);', $source);
	pg_assert_contains('again: again.concat(drawnOn(again)).join(",")', $source);
	pg_assert_contains('(!open.length && !always && !behind()', $source, 'a drawn design alone asks nothing');
}

// Which answers are read again with the open ones: one for each design, the
// last that spoke of it, twenty with the open ones at most.
function test_assistant_design_read_again()
{
	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		pg_skip('node is not installed');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_same(1, preg_match('/\n        function drawnOn\(.*?\n        \}\n/s', $source, $code));

	$file = tempnam(sys_get_temp_dir(), 'pg_drawn_on');
	file_put_contents($file, $code[0] . '
var lines = [{id: 1}, {id: 2, designs: [{file_id: 7}]}, {id: 4, designs: [{file_id: 8}]}, {id: 6, redrawn: [{file_id: 7}]}, {id: 8, redrawn: [{file_id: 7}]}, {id: 9}];
var all = [drawnOn([]), drawnOn([8]), drawnOn([2]), drawnOn([9])];
lines = [];
for (var i = 1; i < 31; i++) { lines.push({id: i, designs: [{file_id: i}]}); }
all.push([drawnOn([1, 2]).length, drawnOn(lines.slice(0, 20).map(function (l) { return l.id; })).length]);
console.log(JSON.stringify(all));
');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same('[[8,4],[4],[4],[8,4],[18,0]]', implode("\n", $out));
}

// Closed with the file written, the canvas has the page's column read once,
// also when its own talk was never opened.
function test_assistant_design_canvas_closed()
{
	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		pg_skip('node is not installed');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js');

	pg_assert_same(1, preg_match('/    Editor\.prototype\.onDialogClosed = function \(\) \{.*?\n    \};\n/s', $source, $code));

	$file = tempnam(sys_get_temp_dir(), 'pg_closed');
	file_put_contents($file, '
var told = [], window = {pgAssistantPanel: {catchUp: function (key) { told.push(key); }}};
function Editor() {}
var closed = function () {};
' . $code[0] . '
function close(state) {
	told = [];
	var editor = Object.assign(new Editor(), state);
	editor.onDialogClosed();
	return told;
}
var talk = {leave: function () { told.push("left"); }};
console.log(JSON.stringify([
	close({finished: true}),
	close({finished: true, savedResult: {}}),
	close({finished: true, restoredFile: {}}),
	close({finished: true, savedResult: {}, assistTalk: talk}),
	close({finished: false, savedResult: {}})
]));
');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same('[[],[""],[""],["left"],[]]', implode("\n", $out));
}
