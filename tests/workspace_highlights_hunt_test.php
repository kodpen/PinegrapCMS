<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in readers' highlights on a message
 * (includes/workspace/highlights.php, assets/js/workspace_highlights.js):
 * a read-only "For everyone" highlight, the note button on the card, the
 * counts of My highlights and a selection that ends in the "edited" mark.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/highlights.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A "For everyone" highlight where its maker may no longer react (an
// archived channel, an earlier version of the conversation) is read-only:
// making it "For me" again would take it away from everyone.
function test_workspace_highlights_hunt_read_only_all_keeps_its_scope()
{
	$base = array(
		'message'    => array('id' => 50, 'channel_id' => 2, 'kind' => 'message', 'deleted_at' => 0),
		'can_read'   => true,
		'can_react'  => false,
		'plain'      => 'the cat saw the dog',
		'quote'      => 'cat',
		'occurrence' => 0,
		'scope'      => 'me',
		'counts'     => array('mine_here' => 1, 'here' => 1, 'mine' => 1),
	);

	$everyone = array('id' => 7, 'quote' => 'cat', 'occurrence' => 0, 'scope' => 'all');
	$refused = ws_highlight_make_check(array('same' => $everyone) + $base);
	pg_assert_same(array(false, 'scope'), array($refused['ok'], $refused['field']), 'his "all" one stays for everyone');

	$own = array('id' => 8, 'quote' => 'cat', 'occurrence' => 0, 'scope' => 'me');
	pg_assert_true(ws_highlight_make_check(array('same' => $own) + $base)['ok'], 'his "me" one may be set again');
	pg_assert_true(ws_highlight_make_check(array('same' => null) + $base)['ok'], 'a new "me" one');
	pg_assert_true(ws_highlight_make_check(array('same' => $everyone, 'can_react' => true) + $base)['ok'], 'where he may react, "all" becomes "me"');
}

// The card offers Add note / Edit note only where the server writes it:
// never on his "For everyone" one where he may no longer react.
function test_workspace_highlights_hunt_card_offers_a_note_only_where_written()
{
	$rows = array(
		array('id' => 1, 'message_id' => 50, 'user_id' => 10, 'scope' => 'all', 'quote' => 'cat', 'occurrence' => 0, 'note' => ''),
		array('id' => 2, 'message_id' => 50, 'user_id' => 10, 'scope' => 'me', 'quote' => 'dog', 'occurrence' => 0, 'note' => ''),
		array('id' => 3, 'message_id' => 51, 'user_id' => 10, 'scope' => 'all', 'quote' => 'cat', 'occurrence' => 0, 'note' => ''),
		array('id' => 4, 'message_id' => 51, 'user_id' => 12, 'scope' => 'all', 'quote' => 'dog', 'occurrence' => 0, 'note' => ''),
	);
	$rights = array(
		50 => array('can_react' => false, 'writer' => false, 'may_delete' => false),
		51 => array('can_react' => true, 'writer' => false, 'may_delete' => false),
	);
	$map = ws_highlights_map_rows($rows, 10, array(), $rights);

	pg_assert_same(array(false, true), array_column($map[50], 'can_note'), 'read-only "all", his own "me"');
	pg_assert_same(array(true, false), array_column($map[51], 'can_note'), 'his "all" where he reacts, another person\'s');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_highlights.js');
	pg_assert_contains('if (one.can_note) {', $script, 'the card reads can_note');
	pg_assert_false(strpos($script, 'if (one.mine) {') !== false, 'not every highlight of his');
}

// My highlights counts only what its list can show: rows on channels he no
// longer reads (his "For everyone" ones stay there when he leaves) are left
// out, so a chip's count and Select all's "Remove n" match the rows.
function test_workspace_highlights_hunt_mine_counts_readable_channels_only()
{
	$rows = array(
		array('channel_id' => 2, 'scope' => 'all', 'n' => '3'),
		array('channel_id' => 2, 'scope' => 'me', 'n' => '1'),
		array('channel_id' => 5, 'scope' => 'all', 'n' => '4'),
		array('channel_id' => 6, 'scope' => 'odd', 'n' => '2'),
	);
	$readable = function ($channel_id) {
		return $channel_id !== 5;
	};

	pg_assert_same(array('every' => 6, 'all' => 3, 'me' => 3), ws_highlights_mine_counts($rows, $readable));
	pg_assert_same(array('every' => 0, 'all' => 0, 'me' => 0), ws_highlights_mine_counts(array(), $readable), 'none');

	$source = pg_test_function_source('ws_highlights_mine');
	pg_assert_contains('GROUP BY h.channel_id, h.scope', $source);
	pg_assert_contains('ws_highlights_mine_counts(', $source);
}

// A selection dragged past the last word of an edited message ends in its
// "edited" mark; the toolbar still comes, with the words up to the text's
// end (the mark is never part of the plain text).
function test_workspace_highlights_hunt_selection_ending_in_the_edited_mark()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_highlights.js');
	pg_assert_false(strpos($script, 'closest(range.endContainer, SKIP)') !== false, 'an end in the mark is not refused');

	if ($code !== 0) {
		pg_assert_true(true, 'Node is not installed here; CI runs this test with it.');

		return;
	}

	$run = "'use strict';\nvar window = {};\n" . $script . "\n" . <<<'JS'
var H = window.PGWsHighlights;
var text = { nodeType: 3, nodeValue: 'done here' };
var mark = { nodeType: 3, nodeValue: ' edited' };
var edited = { nodeType: 1, nodeName: 'SPAN', childNodes: [mark], matches: function () { return true; } };
var root = { nodeType: 1, nodeName: 'DIV', childNodes: [text, edited], matches: function () { return false; } };
var map = H.textMap(root);
var range = { startContainer: text, startOffset: 5, endContainer: mark, endOffset: 4, intersectsNode: function () { return true; } };
var inside = { startContainer: mark, startOffset: 1, endContainer: mark, endOffset: 4, intersectsNode: function (node) { return node === mark; } };
console.log(JSON.stringify([H.spanOf(map, range), H.spanOf(map, inside), map.plain]));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgwshl');
	file_put_contents($file, $run);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_same(array(array('start' => 5, 'end' => 9), null, 'done here'), $answer, implode("\n", $out));
}

// My highlights' chips All, Everyone, Only me stand inside their segmented
// frame, not beside an empty one.
function test_workspace_highlights_hunt_mine_chips_inside_their_frame()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_highlights.js');
	$start = strpos($script, 'function drawChips()');
	$chips = substr($script, $start, strpos($script, 'function placeLabel(', $start) - $start);

	pg_assert_contains('seg.appendChild(chip);', $chips);
	pg_assert_false(strpos($chips, 'chips.appendChild(chip);') !== false, 'not beside the frame');
}
