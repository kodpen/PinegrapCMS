<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the video's and the document's cards in a person's talk with an
 * assistant (includes/workspace/assistant_talk_results.php): write_document
 * and what it keeps, a document's first lines and card, a video's length
 * and card, the answer's extras, the source kept with a video, and the
 * cards' script: its buttons, their order and the actions they run only
 * from the window's last button.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_results.php');

function assistant_result_cards_test_source($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

function assistant_result_cards_test_js_function($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');

	return preg_match('/\n    function ' . preg_quote($name, '/') . '\(.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// Pinegrap AI's tool: a title and the text, both required, the limit named.
function test_assistant_result_document_tool()
{
	$tool = function ($name, $description, $properties, $required) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => $description,
			'parameters' => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required)));
	};
	$made = ws_talk_document_tool($tool);

	pg_assert_same('write_document', $made['function']['name']);
	pg_assert_same(array('title', 'text'), $made['function']['parameters']['required']);
	pg_assert_contains((string) WS_TALK_DOCUMENT_MAX, $made['function']['description']);
	pg_assert_contains('Nothing is saved before they press a button there.', $made['function']['description']);

	$ai = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains('$tools[] = ws_talk_document_tool($tool);', $ai, 'offered in a talk');
	pg_assert_contains('return ws_talk_document_write($row, (array) $args);', $ai, 'routed');
	pg_assert_same('Wrote a document', ws_talk_work_label('write_document'));
	pg_assert_same('Read a card', ws_talk_work_label('read_card'));
}

// What the work file keeps: the text trimmed with \n line ends, the title
// cut, the first line when none; nothing for an empty or too long text.
function test_assistant_result_document_clean()
{
	$kept = ws_talk_document_clean(array('title' => "  Monthly\n report ", 'text' => "\r\n# Sales\r\nUp 4%.\r\n"));

	pg_assert_same(array('title' => 'Monthly report', 'text' => "# Sales\nUp 4%."), $kept);

	$untitled = ws_talk_document_clean(array('text' => "## Order list\n- Mugs"));

	pg_assert_same('Order list', $untitled['title'], 'the first line without its marks');

	$long = ws_talk_document_clean(array('title' => str_repeat('a', 300), 'text' => 'x'));

	pg_assert_same(WS_TALK_DOCUMENT_TITLE_MAX, mb_strlen($long['title']));
	pg_assert_same(null, ws_talk_document_clean(array('title' => 'T', 'text' => "  \n ")));
	pg_assert_same(null, ws_talk_document_clean(array('title' => 'T', 'text' => str_repeat('b', WS_TALK_DOCUMENT_MAX + 1))));
	pg_assert_same(null, ws_talk_document_clean(array('title' => 'T', 'text' => array('x'))), 'a text that is not a string');
}

// The first lines: Markdown marks off, joined, cut with an ellipsis.
function test_assistant_result_document_lines()
{
	pg_assert_same('Sales Up 4%: Mugs Plates First', ws_talk_document_lines("# Sales\n\nUp 4%:\n- Mugs\n* [x] Plates\n1. First"), 'list and heading marks off');
	pg_assert_same('Sales Up 4%. Quoted', ws_talk_document_lines("### Sales\n**Up** `4%`.\n> Quoted"));

	$cut = ws_talk_document_lines(str_repeat('word ', 100), 40);

	pg_assert_same(40, mb_strlen($cut));
	pg_assert_true(mb_substr($cut, -1) === '…', 'an ellipsis past the limit');
}

// A document's card: title, first lines, the text, its markup and the
// notes screen's address; "Document" for a missing title, none for no text.
function test_assistant_result_document_card()
{
	$render = function ($text) {
		return '<p>' . htmlspecialchars($text) . '</p>';
	};
	$card = ws_talk_document_card(array('title' => 'Letter', 'text' => "Dear Ayşe,\nThanks."), $render, '/pinegrap/');

	pg_assert_same('Letter', $card['title']);
	pg_assert_same('Dear Ayşe, Thanks.', $card['lines']);
	pg_assert_same("Dear Ayşe,\nThanks.", $card['text']);
	pg_assert_same("<p>Dear Ayşe,\nThanks.</p>", $card['html']);
	pg_assert_same('/pinegrap/workspace_notes.php?note=', $card['notes']);
	pg_assert_same('Document', ws_talk_document_card(array('title' => '', 'text' => 'x'), $render, '/')['title']);
	pg_assert_same(null, ws_talk_document_card(array('title' => 'T', 'text' => ''), $render, '/'));
}

// A request keeps its newest documents only; nothing is written as a file.
function test_assistant_result_document_write_keeps_newest()
{
	$source = assistant_result_cards_test_source('includes/workspace/assistant_talk_results.php', 'ws_talk_document_write');

	pg_assert_contains("if (ws_ai_made_window(\$row) === '')", $source, 'only in a talk or a channel');
	pg_assert_contains('ws_talk_documents_add(', $source, 'the newest kept');
	pg_assert_false(strpos($source, 'ws_store_file_bytes') !== false, 'never a file');
	pg_assert_false(strpos($source, 'INSERT') !== false, 'no row');
}

// A video's length and card: its meta line, Open on the canvas it was made
// of while that is there, else the video's own window; Send's address.
function test_assistant_result_video_card()
{
	pg_assert_same('0:00', ws_talk_video_length(0));
	pg_assert_same('0:12', ws_talk_video_length(12400));
	pg_assert_same('1:05', ws_talk_video_length(64600));

	$video = array('file_id' => 31, 'width' => 1088, 'height' => 612, 'ms' => 10000, 'size' => 1572864, 'format' => 'mp4', 'source' => 7);
	$card = ws_talk_video_card($video, 'spring sale.mp4', true, '/pinegrap/', '/');

	pg_assert_same(31, $card['file_id']);
	pg_assert_same('spring sale.mp4', $card['name']);
	pg_assert_contains('/spring', $card['url']);
	pg_assert_same(1088, $card['width']);
	pg_assert_true(strpos($card['meta'], '0:10 · ') === 0, 'the length first');
	pg_assert_same('0:10 · 1.5 MB · MP4', $card['meta'], 'length, size, format');
	pg_assert_same('/pinegrap/view_folders.php?file=7&canvas=1', $card['open']);
	pg_assert_same('/pinegrap/view_folders.php?file=31&send=1', $card['send']);

	$gone = ws_talk_video_card($video, 'spring sale.mp4', false, '/pinegrap/', '/');

	pg_assert_same('/pinegrap/view_folders.php?file=31&window=1', $gone['open'], 'the canvas gone');
	pg_assert_same('sale.mp4', ws_talk_video_card($video, 'pgbin_31_sale.mp4', true, '/', '/')['name'], 'a file in the Recycle Bin, under its own name');
	pg_assert_same('/pgbin_31_sale.mp4', ws_talk_video_card($video, 'pgbin_31_sale.mp4', true, '/', '/')['url'], 'the address stays the stored one');
	pg_assert_same(null, ws_talk_video_card($video, '', true, '/', '/'), 'the video gone');
	pg_assert_same(null, ws_talk_video_card(array('file_id' => 0), 'x.mp4', false, '/', '/'));
}

// The answer carries both lists; the video keeps the canvas it came from.
function test_assistant_result_extras_and_source()
{
	$extras = assistant_result_cards_test_source('includes/workspace/assistant_talk_cards.php', 'ws_talk_extras');

	pg_assert_contains("\$lines[\$index]['videos']", $extras);
	pg_assert_contains("\$lines[\$index]['documents']", $extras);
	pg_assert_contains('ws_talk_result_cards($made)', $extras, 'only work files that hold any');

	$keep = assistant_result_cards_test_source('includes/workspace/assistant_talk_pieces.php', 'ws_talk_piece_video_keep');

	pg_assert_contains("'source' => (int) \$piece['source']", $keep);

	$bootstrap = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	pg_assert_contains('/includes/workspace/assistant_talk_results.php', $bootstrap);
}

// The cards' script: the buttons in their order and look; Save and Send
// write only from their window's last button, through the Workspace's own
// actions; the talk hands the cards its post().
function test_assistant_result_cards_script()
{
	$video = assistant_result_cards_test_js_function('video');

	pg_assert_true(strpos($video, 'words.open') < strpos($video, 'words.send_channel') && strpos($video, 'words.send_channel') < strpos($video, 'words.draw_again'), 'Open, Send, Draw again');
	pg_assert_contains('"pg-button pg-button-sm pg-button-fill", words.open', $video);
	pg_assert_contains('player.preload = "metadata"', $video, 'the first frame only');
	pg_assert_contains('words.draw_again_video_text', $video);

	$doc = assistant_result_cards_test_js_function('documentCard');

	pg_assert_true(strpos($doc, 'button("pg-button-fill", words.save_note)') < strpos($doc, 'button("pg-button-quiet", words.send_channel)'), 'Save first, Send second');
	pg_assert_contains('button("pg-button-ghost pg-assistant-card-dismiss", words.open)', $doc, 'Open is the ghost at the right');
	pg_assert_false(strpos($doc, 'post({') !== false, 'the card itself writes nothing');

	$save = assistant_result_cards_test_js_function('saveDocument');
	$send = assistant_result_cards_test_js_function('sendDocument');

	pg_assert_contains('action: "ws_note_save", note_id: 0', $save);
	pg_assert_contains('action: "ws_note_channel_write"', $send);
	pg_assert_contains('action: "ws_library_channels"', $send, 'the channels the person may write in');
	pg_assert_contains('docFoot(', $save);
	pg_assert_contains('docFoot(', $send);

	$foot = assistant_result_cards_test_js_function('docFoot');

	pg_assert_contains('go.addEventListener("click"', $foot, 'run only from the last button');
	pg_assert_contains('pgUI.dialog.hide(parts.root).then(', $foot, 'the toast once the window has closed');

	$talk = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_contains('{leave: leave, goOn: closed ? null : goOn, again: again, post: post,', $talk);
}

// The words the cards draw come from the server, translated.
function test_assistant_result_words()
{
	$words = pg_assistant_panel_words();

	foreach (array('open', 'save_note', 'send_channel', 'draw_again', 'draw_again_video_text', 'doc_title', 'doc_channel', 'doc_saved', 'doc_sent', 'doc_open_note', 'doc_no_channel', 'doc_send_line', 'doc_note_line', 'send', 'cancel') as $key) {
		pg_assert_true(isset($words[$key]) && ($words[$key] !== ''), $key . ' is given');
	}
}

// An answer carries four documents: a fifth took the first one's place while
// the assistant was told only that the new one is shown.
function test_assistant_result_cards_a_document_left_out_is_told()
{
	$kept = array();

	foreach (array('One', 'Two', 'Three', 'Four') as $title) {
		$added = ws_talk_documents_add($kept, array('title' => $title, 'text' => 'x'));
		$kept = $added['documents'];
		pg_assert_same(array(), $added['left'], $title . ' fits');
	}

	$fifth = ws_talk_documents_add($kept, array('title' => 'Five', 'text' => 'x'));
	pg_assert_same(array('Two', 'Three', 'Four', 'Five'), array_column($fifth['documents'], 'title'));
	pg_assert_same(array('One'), $fifth['left']);

	pg_assert_same('Shown under your answer as "Five". Do not repeat its text.', ws_talk_document_note('Five', array()));
	pg_assert_contains('"One" is no longer shown', ws_talk_document_note('Five', array('One')));
	pg_assert_contains('ws_talk_document_note(', assistant_result_cards_test_source('includes/workspace/assistant_talk_results.php', 'ws_talk_document_write'));
}
