<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for finding something old in the Workspace: a search that holds more
 * than it shows says so and reads on; words over a line end, an archived
 * channel, a task's number and the decisions of who has left are found; an
 * address whose message is gone says so.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/search_window_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A group cut to the lines asked for says that others follow.
function test_workspace_find_old_group_says_others_follow()
{
	$head = array('title' => 'Messages', 'icon' => 'bi-x');

	pg_assert_same(array('key' => 'messages', 'title' => 'Messages', 'icon' => 'bi-x', 'items' => array(1, 2), 'more' => true), ws_palette_group('messages', $head, array(1, 2, 3), 2));
	pg_assert_same(false, ws_palette_group('messages', $head, array(1, 2), 2)['more'], 'as many as asked for: all of them');

	$source = pg_test_function_source('ws_palette_search');

	pg_assert_contains('$read_limit = $limit + 1;', $source, 'one line more is read than shown');
	pg_assert_same(0, preg_match('/ws_palette_\w+\([^;]*, \$limit\)[;,]/', preg_replace('/\$items, \$limit\);|ws_palette_message_rows\([^\n]*/', '', preg_replace('/ws_palette_group\([^\n]*/', '', $source))), 'by every group');
}

// The messages are read without the decisions, which have a group of their
// own: fifty new decisions holding the word hid every message.
function test_workspace_find_old_messages_leave_no_place_to_decisions()
{
	$source = pg_test_function_source('ws_palette_search');

	pg_assert_contains("\$messages(\"kind <> 'decision'\", ", $source);
	pg_assert_false(strpos($source, 'ws_message_search('), 'not the newest fifty with the decisions among them');
}

// "Show more" under a group asks for that group alone, further down; a line
// already on the screen is not drawn twice, and the end says what to do.
function test_workspace_find_old_box_reads_on()
{
	$kit = '
		const ws = { asked: [], waiting: [] };
		window.localStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
		window.PGWsKit = { cfg: { me: 7 }, t: (key) => key, here: () => ({ id: 4, name: "general", canPost: true }),
			api: (action, data) => { ws.asked.push(data); return new Promise((resolve) => ws.waiting.push(resolve)); } };
		const settle = () => new Promise((resolve) => setTimeout(resolve, 0));
		const lines = (from, to) => { const out = []; for (let i = from; i >= to; i--) { out.push({ type: "message", id: i, title: "m" + i }); } return out; };
		const found = (items, more) => { ws.waiting.pop()({ mode: "all", query: "", groups: [{ key: "messages", title: "Messages", icon: "bi-x", items: items, more: more }] }); return settle(); };';

	$got = search_window_run('
		window.PGWsPalette.open({ scope: "here" });
		await panel.answer({ status: "success", results: [], actions: [] });
		panel.type("price"); await found(lines(900, 893), true);
		var out = { head: panel.lines()[0], first: ws.asked[0], said: panel.lines().slice(-1)[0] };
		panel.key("ArrowUp"); panel.key("Enter");
		out.next = ws.asked[1];
		await found(lines(901, 844), true);
		out.lines = panel.lines().length; out.twice = panel.lines().filter((text) => text === "m900").length;
		panel.key("ArrowUp"); out.asked = ws.asked.length;
		panel.type("price2"); await found(lines(9, 8), false); out.whole = panel.lines();
		return out;', file_get_contents(__DIR__ . '/js/panel_search_page.js') . "\n" . $kit, array('assets/js/pg_panel_search.js', 'assets/js/workspace_palette.js'));

	if ($got === null) {
		return;
	}

	pg_assert_same('Messages8+', $got['head'], 'eight are shown, not all there is');
	pg_assert_same('pal_more', $got['said']);
	pg_assert_same(array(array(), 8, 4), array($got['first']['types'], $got['first']['limit'], $got['first']['channel_id']));
	pg_assert_same(array(array('messages'), 58, 4, 'price'), array($got['next']['types'], $got['next']['limit'], $got['next']['channel_id'], $got['next']['q']), 'the group alone, in the same place');
	pg_assert_same(1, $got['twice'], 'a line that moved down is drawn once');
	pg_assert_same(60, $got['lines'], 'the heading, 58 messages and the line for more');
	pg_assert_same(array('Messages2', 'm9', 'm8'), $got['whole'], 'nothing more, nothing said');
}

// Words that stand together on the screen are found together, whatever the
// text holds between them: a line end, two blanks, a bold mark.
function test_workspace_find_old_words_over_a_line_end()
{
	pg_assert_same(array('body'), ws_palette_text_columns('body', 'price'), 'one word: the column alone');
	pg_assert_same(array('body'), ws_palette_text_columns('body', ' price '), 'blanks around it are no second word');

	$columns = ws_palette_text_columns('body', 'agreed price');

	pg_assert_same(2, count($columns));
	pg_assert_same('body', $columns[0], 'the text as written stays');

	foreach (array("'**', ''", "CHAR(13), ' '", "CHAR(10), ' '", "'  ', ' '") as $part) {
		pg_assert_contains($part, $columns[1]);
	}

	$sql = ws_search_phrase_sql('agreed price', array(array('sql' => 'body', 'text' => true)), array(), '');

	pg_assert_same("((((body LIKE '%agreed price%') OR (" . $columns[1] . " LIKE '%agreed price%'))))", $sql);
	pg_assert_contains("array('sql' => 'n.body', 'text' => true", pg_test_function_source('ws_notes_filter_sql'), 'the notes too');
	pg_assert_contains("array('sql' => 'body', 'text' => true", pg_test_function_source('ws_timeline_where'), 'and the decisions screen');
	pg_assert_contains('ws_search_message_fields()', pg_test_function_source('ws_message_search'), 'the # list of messages');
}

// An archived channel is found by its name, after the open ones, and says
// what it is.
function test_workspace_find_old_archived_channel()
{
	$got = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir); define("OUTPUT_PATH", "/"); define("OUTPUT_SOFTWARE_DIRECTORY", "p"); define("WS_SIDE_UNREAD_CAP", 100);
function lang($text) { return $text; }
function ws_time_label($time) { return ""; }
function pg_list_search_fold($text) { return mb_strtolower($text, "UTF-8"); }
function pg_list_search_bare($text) { return $text; }
function pg_list_search_spellings($text) { return array($text); }
function row($id, $name, $topic) { return array("id" => $id, "name" => $name, "topic" => $topic, "last_message_at" => 0, "icon" => "", "icon_badge" => "", "joined" => true); }
function ws_channels_for($viewer, $archived = false) { return $archived ? array(row(2, "north 2024", "The fair")) : array(row(5, "north", "")); }
require $pg_dir . "/includes/workspace/search_words.php";
require $pg_dir . "/includes/workspace/palette.php";
echo json_encode(array_map(function ($item) { return array($item["id"], $item["title"], $item["sub"]); }, ws_palette_channels(array("id" => 1), "north", 8)));');

	pg_assert_same(array(array(5, 'north', ''), array(2, 'north 2024', 'Archived channel · The fair')), $got);
}

// A task is found by the number its card and every line about it shows, in
// the letter of whichever language it was copied from.
function test_workspace_find_old_task_by_number()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_numbers.php');

	foreach (array('T-41', 't-41', ' G-41 ', 'A-41') as $typed) {
		pg_assert_same(41, ws_task_number_asked($typed), $typed);
	}

	foreach (array('41', 'T-0', 'T-', 'T-41 pallet', 'XT-41', 'teklif-41', '') as $typed) {
		pg_assert_same(0, ws_task_number_asked($typed), json_encode($typed) . ' is no task number');
	}

	$source = pg_test_function_source('ws_palette_tasks');

	pg_assert_contains("'ids'        => array(\$number),", $source, 'the search box asks for it, through the list that keeps hidden tasks out');
	pg_assert_contains("\$tasks += array_column(ws_tasks_list(", $source, 'once, when its title holds the number too');
}

// The Tasks group reads on past the tasks the person may not see.
function test_workspace_find_old_tasks_read_past_hidden_ones()
{
	$source = pg_test_function_source('ws_palette_tasks');

	pg_assert_contains("'after'      => \$after,", $source);
	pg_assert_contains('while (!empty($after) && (count($tasks) < $limit));', $source);
}

// An address whose message is gone: the conversation stands where the message
// was and says so. A file drawn inside its group's message is not gone.
function test_workspace_find_old_gone_message_says_so()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("} else {\n                        self.messageGone(messageId);", $source, 'the channel opened at it asks');

	if (!function_exists('exec') || !preg_match('/\n        messageGone: function (\([^)]*\) \{\n.*?\n        \}),\n/s', $source, $match)) {
		pg_assert_true(!function_exists('exec'), 'messageGone() is found');
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pggone');
	file_put_contents($file, 'var said = [], stood = [];
function t(key) { return key; }
function toast(text) { said.push(text); }
var gone = function ' . $match[1] . ';
var screen = { messages: [{ id: 3 }, { id: 5 }, { id: 7, deleted: true }, { id: 9 }, { id: 11 }], leaveEnd: function () {},
	findMessage: function (id) { return this.messages.filter(function (m) { return m.id === id; })[0] || null; },
	center: { querySelector: function (path) { var id = parseInt(path.replace(/\D/g, ""), 10); return ([3, 5, 9].indexOf(id) !== -1) ? { scrollIntoView: function () { stood.push(id); } } : null; } } };
gone.call(screen, 7); gone.call(screen, 11); gone.call(screen, 10); gone.call(screen, 1);
console.log(JSON.stringify([said.length, stood]));');

	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code === 127) {
		return;
	}

	pg_assert_same(array(3, array(5, 9)), json_decode(implode("\n", $out), true), 'deleted, not there and before the first one are said; a drawn-inside one is not');
}

// The Decisions screen's Person filter holds who has left the team: their
// decisions are the ones looked for a year later.
function test_workspace_find_old_decisions_of_who_left()
{
	$got = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$asked = array();
function db_values($sql) { global $asked; $asked[] = $sql; return (strpos($sql, "marked_by >") !== false) ? array("4", "9") : array("4", "7", "8"); }
function ws_marks_kind_ready() { return true; }
function ws_team_members() { return array(array("id" => 4, "name" => "In")); }
function ws_people($ids) { $all = array(7 => array("id" => 7, "name" => "Zoe"), 8 => array("id" => 8, "name" => "Former member", "gone" => true), 9 => array("id" => 9, "name" => "Ali")); return array_intersect_key($all, array_flip($ids)); }
function pg_geo_sort_by_label($rows, $key) { usort($rows, function ($a, $b) use ($key) { return strcmp($a[$key], $b[$key]); }); return $rows; }
require $pg_dir . "/includes/workspace/timeline.php";
echo json_encode(array(ws_timeline_left_people(array(3, "5")), ws_timeline_left_people(array()), substr_count($asked[0], "channel_id IN (3,5)"), count($asked)));');

	pg_assert_same(array(array(array('id' => 9, 'name' => 'Ali'), array('id' => 7, 'name' => 'Zoe')), array(), 1, 2), $got, 'by name, without a deleted account and without the team');
	pg_assert_contains("ws_timeline_left_people(array_keys(\$result['channels']))", pg_test_function_source('ws_timeline_page'), 'of the channels the reader may read');
	pg_assert_contains('drawLeftPeople(data.left_people || []);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}
