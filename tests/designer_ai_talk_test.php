<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Studio's Assistant tab shows the person's one talk with an assistant
 * (includes/fn/designer_ai_talk.php, assets/js/designer_ai.js): a request
 * asked in the tab is a line of the talk and stays a request from the
 * editor, the tab lists only the talk's person and its assistant, a line
 * asked on the page is its card, lines asked elsewhere fold under their
 * place, the mark of a New conversation, and the Context row's figures.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(__DIR__ . '/designer_ai_earlier_test.php');

function designer_ai_talk_test_row($id, $kind, $sender, $place, $text = '')
{
	return array('id' => $id, 'sender_kind' => $kind, 'sender_id' => $sender, 'text' => ($text !== '') ? $text : 'line ' . $id,
		'asked_place' => $place, 'label' => $place, 'created_at' => 1765500000 + $id);
}

// A request asked in the tab carries its line of the talk and is still the
// editor's; a note's request never is.
function test_designer_ai_talk_request_with_its_line_is_the_editors()
{
	$row = array('page_id' => 7, 'message_id' => 0, 'note_id' => 0, 'node_id' => '');

	pg_assert_true(pg_design_ai_is_design_request($row), 'asked before the tab joined the talk');
	pg_assert_true(pg_design_ai_is_design_request(array_merge($row, array('message_id' => 40, 'channel_id' => 9))), 'asked as a line of the talk');
	pg_assert_false(pg_design_ai_is_design_request(array_merge($row, array('note_id' => 5))), 'a note');
	pg_assert_false(pg_design_ai_is_design_request(array_merge($row, array('page_id' => 0, 'message_id' => 40))), 'a channel message');
	pg_assert_true(pg_design_ai_is_site_request(array_merge($row, array('message_id' => 40, 'node_id' => PG_DESIGN_AI_SITE))), 'a request for the whole site');
}

// The talk shown is the chosen assistant's while it is ready.
function test_designer_ai_talk_agent_and_place()
{
	$agents = array(array('agent' => 'claude', 'ready' => false), array('agent' => 'ai', 'ready' => true));

	pg_assert_same('ai', pg_design_ai_tab_agent($agents, 'ai'), 'the chosen one');
	pg_assert_same('ai', pg_design_ai_tab_agent($agents, 'claude'), 'not ready: the first ready one');
	pg_assert_same('', pg_design_ai_tab_agent(array(), 'ai'), 'none');
	pg_assert_same('studio:7', pg_design_ai_tab_place(7));
	pg_assert_same('studio', pg_design_ai_tab_place(0));
}

// The lines as the tab draws them: another person's line is never listed,
// a line of the page with a request is its card, its answer is the card's,
// a line elsewhere is plain, the mark is a system line after a kept version.
function test_designer_ai_talk_lines()
{
	$rows = array(
		designer_ai_talk_test_row(10, 'user', 3, 'panel:orders.php'),
		designer_ai_talk_test_row(11, 'app', 50, 'panel:orders.php'),
		designer_ai_talk_test_row(12, 'system', 0, ''),
		designer_ai_talk_test_row(13, 'user', 4, 'studio:7', 'another person'),
		designer_ai_talk_test_row(14, 'user', 3, 'studio:7'),
		designer_ai_talk_test_row(15, 'app', 50, 'studio:7'),
		designer_ai_talk_test_row(16, 'user', 3, 'studio:8'),
	);
	$lines = pg_design_ai_tab_lines($rows, 3, 'studio:7', 11, array(14 => 90, 16 => 91), array(15), array(12));
	$ids = array_map(function ($line) {
		return $line['id'];
	}, $lines);

	pg_assert_same(array(10, 11, 12, 14, 16), $ids, 'another person\'s line and the card\'s answer are left out');
	pg_assert_true($lines[0]['past'] && !$lines[0]['here'], 'before the New conversation: past, never here');
	pg_assert_same('ai', $lines[1]['from'], 'the assistant\'s line');
	pg_assert_true($lines[2]['mark'], 'the system line after the kept version is the mark');
	pg_assert_same('note', $lines[2]['from']);
	pg_assert_same(90, $lines[3]['request'], 'asked on the page: its card');
	pg_assert_true($lines[3]['here']);
	pg_assert_same(0, $lines[4]['request'], 'asked on another page: a plain line, no card');
	pg_assert_false($lines[4]['here']);
}

// In Node: the page's lines are cards under their place line, a run asked
// elsewhere folds with its count, a line with no place stays in the run, a
// card no line names comes last, the previous conversation is drawn flat.
function test_designer_ai_talk_js_rows()
{
	$res = designer_ai_earlier_test_node('var here = { id: 9, here: "studio:7", here_label: "Studio · Home" };'
		. ' var lines = [{ id: 1, mark: true, at: 5 },'
		. ' { id: 2, place: "panel:orders.php", label: "Orders" }, { id: 3, place: "panel:orders.php", label: "Orders" }, { id: 4, place: "", label: "" },'
		. ' { id: 5, here: true, place: "studio:7", label: "Studio · Home", request: 70 },'
		. ' { id: 7, place: "studio:8", label: "Studio · Shop" }];'
		. ' var reqs = [{ id: 72, talk_id: 9, message_id: 9 }, { id: 71, talk_id: 2, message_id: 3 }, { id: 70, talk_id: 9, message_id: 5 }];'
		. ' var rows = L.talk(lines, reqs, here, false);'
		. ' var flat = L.talk(lines.slice(1), reqs, here, true);'
		. ' out = [rows.map(function (r) { return r.kind + ":" + (r.request || r.count || r.label || ""); }),'
		. ' flat.map(function (r) { return r.kind; })];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('mark:', 'fold:3', 'place:Studio · Home', 'card:70', 'fold:1', 'place:Studio · Home', 'card:72', 'card:71'), $res[0],
		'the mark, the run of Orders (with the line of no place), the page\'s card, the other page folded, the new card, the channel\'s card');
	pg_assert_same(array('place', 'line', 'line', 'line', 'place', 'line', 'place', 'line'), $res[1], 'flat: plain lines under their place lines, no card');
}

// In Node: Conversation is the talk's against the window; the other kinds
// are the newest card's, none for a card asked before the New conversation.
function test_designer_ai_talk_js_context()
{
	$res = designer_ai_earlier_test_node('var talk = { floor: 50, window: 1000, context: { kinds: { conversation: 200 }, shortened: false } };'
		. ' var req = { message_id: 60, context: { kinds: { conversation: 5, pages: 10, recipes: 1, tools: 4 }, summarised: false } };'
		. ' var a = L.context(req, talk), b = L.context({ message_id: 40, context: req.context }, talk), c = L.context(null, null);'
		. ' out = [a.kinds, a.percent, b.kinds.pages, b.percent, b.fresh, c.percent];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('conversation' => 20, 'pages' => 10, 'recipes' => 1, 'tools' => 4, 'rules' => 0), $res[0], 'the talk\'s Conversation, the card\'s others');
	pg_assert_same(35, $res[1]);
	pg_assert_same(0, $res[2], 'a card from before the New conversation counts nothing');
	pg_assert_same(20, $res[3]);
	pg_assert_true($res[4]);
	pg_assert_same(0, $res[5], 'nothing asked: 0 %');
}

// The pieces an answer asked elsewhere made are named in the tab, each kind
// once, one or many, in a fixed order; none gives no words.
function test_designer_ai_talk_pieces_text()
{
	pg_assert_same('', pg_design_ai_tab_pieces_text(array()));
	pg_assert_same('', pg_design_ai_tab_pieces_text(array('pictures' => 0, 'links' => -2)));
	pg_assert_same('1 picture', pg_design_ai_tab_pieces_text(array('pictures' => 1)));
	pg_assert_same('2 pictures · 1 document · 3 links', pg_design_ai_tab_pieces_text(array('links' => 3, 'documents' => 1, 'pictures' => 2)));
	pg_assert_same('1 video · 4 designs', pg_design_ai_tab_pieces_text(array('designs' => 4, 'videos' => '1')));
}

// A line keeps the words of its pieces; a line without any has none.
function test_designer_ai_talk_lines_carry_pieces()
{
	$rows = array(
		designer_ai_talk_test_row(20, 'user', 3, 'workspace'),
		array_merge(designer_ai_talk_test_row(21, 'app', 0, 'workspace'), array('pieces' => '1 picture')),
		designer_ai_talk_test_row(22, 'app', 0, 'workspace'),
	);
	$lines = pg_design_ai_tab_lines($rows, 3, 'studio:7', 0, array(), array(), array());

	pg_assert_same('1 picture', $lines[1]['pieces']);
	pg_assert_same('', $lines[2]['pieces']);
}
