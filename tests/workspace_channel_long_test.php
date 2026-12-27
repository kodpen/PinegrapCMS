<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Workspace channel of many thousands of messages: a screen
 * opened on an old message holds that part of the conversation and reads on
 * from its end, the message just sent is shown, a message that comes while
 * another tab is open is kept, and the counts, the search, the Decisions tab
 * and a discussion's own message reach past the newest page.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// One "name: function (" method of the channel screen, as a plain function.
function workspace_channel_long_test_method($name)
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	return preg_match('/\n        ' . $name . ': function (\([^)]*\) \{\n.*?\n        \}),\n/s', $source, $match)
		? 'function ' . $name . $match[1] . "\n" : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_channel_long_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pglong');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A channel in memory: ws_messages_window() read with a database that holds
// the ids 1 to $count.
function workspace_channel_long_test_window($count, $message_id)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$count = ' . (int) $count . ';
function e($text) { return $text; }
function ws_channel_floor($id) { return 0; }
function ws_file_group_whole($rows, $after = 0) { return $rows; }
function held($sql) {
	global $count;
	preg_match("/id > \'(\d+)\'/", $sql, $after);
	preg_match("/id <= \'(\d+)\'/", $sql, $upto);
	preg_match("/LIMIT (\d+)/", $sql, $limit);
	$ids = range(max(1, isset($after[1]) ? $after[1] + 1 : 1), min($count, isset($upto[1]) ? (int) $upto[1] : $count));
	if (isset($after[1]) && ((int) $after[1] >= $count)) { $ids = array(); }
	if (strpos($sql, "DESC") !== false) { $ids = array_reverse($ids); }
	return array_slice($ids, 0, (int) $limit[1]);
}
function db_items($sql) { return array_map(function ($id) { return array("id" => $id, "channel_id" => 1); }, held($sql)); }
function db_value($sql) { return count(held($sql)); }
require $pg_dir . "/includes/workspace/messages.php";
$window = ws_messages_window(1, ' . (int) $message_id . ');
echo json_encode(array($window["rows"][0]["id"], $window["rows"][count($window["rows"]) - 1]["id"], count($window["rows"]), $window["has_newer"]));');
}

function test_workspace_channel_long_opens_a_window_around_an_old_message()
{
	$old = workspace_channel_long_test_window(20000, 5000);

	if ($old === null) {
		return;
	}

	pg_assert_same(array(4971, 5030, 60, true), $old, 'the messages around it alone, and that more follow');
	pg_assert_same(array(4971, 5230, 260, false), workspace_channel_long_test_window(5230, 5000), 'up to the newest one when it is near');
	pg_assert_same(array(4971, 5030, 60, true), workspace_channel_long_test_window(5231, 5000), 'one more than that is a window');
	pg_assert_same(array(4971, 5000, 30, false), workspace_channel_long_test_window(5000, 5000), 'the newest message itself');
}

// A look at a window of the conversation never brings the messages after it:
// they came 200 at a time under the reader, counted as new ones.
function test_workspace_channel_long_look_leaves_a_window_alone()
{
	$source = pg_test_function_source('ws_handle_action');

	pg_assert_contains("(int) (\$request['era_id'] ?? 0) <= 0) && empty(\$request['window'])", $source, 'the look asks for no new message');
	pg_assert_contains('window: self.hasNewer ? 1 : 0,', workspace_channel_long_test_method('sync'), 'the screen says it holds a window');
}

// The answers of one screen method, run with a faked server.
function workspace_channel_long_test_screen($method, $answer, $meanwhile = '')
{
	return workspace_channel_long_test_node(workspace_channel_long_test_method($method) . '
var asked = null, drawn = 0, ended = 0, left = 0, settle;
function fail() {}
function api(action, data) { asked = [action, data.after_id, data.read]; return new Promise(function (resolve) { settle = resolve; }); }
var screen = { channel: { id: 1 }, era: null, tab: "messages", lastId: 50, hasNewer: true, hasMore: true, messages: [{ id: 49 }, { id: 50 }], pane: { scrollTop: 7 },
	leaveEnd: function () { left++; }, scrollToEnd: function () { ended++; }, drawMessages: function () { drawn++; this.pane.scrollTop = 0; } };
' . $method . '.call(screen, { disabled: false });
' . $meanwhile . '
settle(' . $answer . ');
setTimeout(function () { console.log(JSON.stringify({ asked: asked, ids: screen.messages.map(function (m) { return m.id; }), last: screen.lastId, newer: screen.hasNewer, top: screen.pane.scrollTop, drawn: drawn, ended: ended, left: left })); }, 5);');
}

function test_workspace_channel_long_reads_on_from_the_window()
{
	$answer = '{ messages: [{ id: 51 }, { id: 52 }], last_id: 52, has_newer: false }';
	$next = workspace_channel_long_test_screen('loadNewer', $answer);

	if ($next === null) {
		return;
	}

	pg_assert_same(array('asked' => array('ws_messages_after', 50, 1), 'ids' => array(49, 50, 51, 52), 'last' => 52, 'newer' => false, 'top' => 7, 'drawn' => 1, 'ended' => 0, 'left' => 1), $next, 'under the ones shown, the place kept');

	$late = workspace_channel_long_test_screen('loadNewer', $answer, 'screen.messages = [{ id: 90 }]; screen.lastId = 90;');
	pg_assert_same(array(90), $late['ids'], 'an answer for a part no longer on the screen is left unused');
}

function test_workspace_channel_long_goes_to_the_newest_page()
{
	$newest = workspace_channel_long_test_screen('showNewest', '{ messages: [{ id: 900 }], last_id: 900, has_newer: false, has_more: true }');

	if ($newest === null) {
		return;
	}

	pg_assert_same(array('asked' => array('ws_messages_after', 0, 1), 'ids' => array(900), 'last' => 900, 'newer' => false, 'top' => 0, 'drawn' => 1, 'ended' => 1, 'left' => 0), $newest, 'the newest page in place of the old part');
	pg_assert_contains("if (self.hasNewer) {\n                    self.showNewest();", workspace_channel_long_test_method('jumpButton'), 'the arrow goes there');
}

// An earlier version of the conversation opened on one of its messages reads
// on to its own last message.
function test_workspace_channel_long_earlier_version_reads_on()
{
	$source = pg_test_function_source('ws_handle_action');

	pg_assert_contains('ws_messages_era_after($era, $after, 50)', $source);
	pg_assert_contains("'has_newer' => !empty(\$rows) && ws_era_has_newer(\$era,", $source);
}

// A message sent from an old part of the conversation is shown: the newest
// page takes its place, where the message is. Without it the message sent
// did not appear at all.
function test_workspace_channel_long_sent_message_is_shown()
{
	$result = workspace_channel_long_test_node(workspace_channel_long_test_method('sync') . '
var calls = [];
function screen(newer, busy) {
	return { channel: { id: 1 }, hasNewer: newer, syncing: busy, showNewest: function () { calls.push("newest"); }, schedule: function () { calls.push("timer"); } };
}
sync.call(screen(true, false), true);
sync.call(screen(true, true), true);
sync.call(screen(false, true), true);
console.log(JSON.stringify(calls));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('newest', 'timer', 'newest', 'timer'), $result, 'sent in a window: the newest page, and the looks go on');
}

// A message that comes while Files, Decisions or the board is open is kept
// for the conversation: the look marks it read and asks after it from then
// on, so it never came again.
function test_workspace_channel_long_message_on_another_tab_is_kept()
{
	$source = workspace_channel_long_test_method('sync');
	$result = workspace_channel_long_test_node($source . '
var settle, document = { hasFocus: function () { return true; } }, window = {}, CFG = { me: 1 }, BOOT = {};
function api() { return new Promise(function (resolve) { settle = resolve; }); }
function soundOn() { return false; }
function summaryLookDue() { return false; }
var screen = { channel: { id: 1, pin: null }, tab: "files", lastId: 50, messages: [{ id: 50 }], answersShown: [], sideKey: "",
	typingMark: function () {}, drawTyping: function () {}, drawSide: function () {}, refreshDirectHead: function () {}, openThreadId: function () { return 0; }, afterSync: function () {},
	questionsAsked: function () {}, questionsLook: function () {}, memoryTold: function () {},
	findMessage: function (id) { return this.messages.filter(function (m) { return m.id === id; })[0] || null; } };
sync.call(screen, false, true);
settle({ messages: [{ id: 50, file_group: 50 }, { id: 51 }], now: 1, channels: [] });
setTimeout(function () { console.log(JSON.stringify([screen.messages.map(function (m) { return m.id; }), screen.messages[0].file_group || 0, screen.lastId])); }, 5);');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array(50, 51), 50, 51), $result, 'the message is in the conversation the tab goes back to');
}

// The page after is a read like the page before: known to the panel's
// endpoint and allowed in a direct message.
function test_workspace_channel_long_reading_on_is_a_known_action()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	pg_assert_same(pg_panel_action('ws_messages_before'), pg_panel_action('ws_messages_after'), 'the same gate as the page before');
	pg_assert_same('message', ws_direct_action_classes()['ws_messages_after'], 'offered in a direct message');
}

// Everything written since the last visit is counted: the line said
// "500 new messages" of any number above it.
function test_workspace_channel_long_new_messages_are_all_counted()
{
	$result = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$asked = "";
function ws_file_group_counted_sql() { return " AND head"; }
function ws_unread_hidden_sql($id) { return " AND shown"; }
function db_items($sql) { global $asked; $asked = $sql; return array(
	array("sender_kind" => "user", "sender_id" => "4", "written" => "900", "first_id" => "31", "newest_id" => "2000"),
	array("sender_kind" => "user", "sender_id" => "9", "written" => "236", "first_id" => "20", "newest_id" => "1999"),
	array("sender_kind" => "app", "sender_id" => "4", "written" => "10", "first_id" => "25", "newest_id" => "2010")); }
require $pg_dir . "/includes/workspace/briefing.php";
echo json_encode(array(ws_channel_new_since(7, 1, 19), strpos($asked, "LIMIT") === false, strpos($asked, " AND head AND shown") !== false));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('count' => 1146, 'first' => 20, 'newest' => 2010, 'by' => array(4 => 900, 9 => 236),
		'rows' => array(array('sender_kind' => 'user', 'sender_id' => '4', 'written' => '900'), array('sender_kind' => 'user', 'sender_id' => '9', 'written' => '236'), array('sender_kind' => 'app', 'sender_id' => '4', 'written' => '10'))), true, true),
		$result, 'the whole count, its first and newest message, who wrote how many, and every sender for the recap');
}

// The newest 200 hits may all be in channels the person cannot read: the
// search reads on past them instead of answering that nothing was found.
function test_workspace_channel_long_search_reads_past_unreadable_hits()
{
	$result = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$asked = array();
function ws_channel($id) { return array("id" => $id); }
function ws_can_read_channel($viewer, $channel) { return $channel["id"] !== 5; }
function ws_channel_is_mailbox($channel) { return false; }
function db_items($sql) {
	global $asked;
	$asked[] = $sql;
	preg_match("/id < \'(\d+)\'/", $sql, $before);
	$rows = array();
	for ($id = 1000; ($id > 0) && (count($rows) < 200); $id--) {
		// 501 to 1000 in the private channel 5, but for 700; the rest in 1.
		$channel = (($id > 500) && ($id !== 700)) ? 5 : 1;
		if ((isset($before[1]) && ($id >= (int) $before[1])) || (($channel === 5) && (strpos($sql, "NOT IN (5)") !== false))) { continue; }
		$rows[] = array("id" => $id, "channel_id" => $channel, "body" => "a");
	}
	return $rows;
}
function ws_rows_as_read($viewer, $rows) { return $rows; }
require $pg_dir . "/includes/workspace/messages.php";
$found = ws_message_readable_rows(array("id" => 7), "body LIKE \'%a%\'", 50);
echo json_encode(array(count($found), $found[0]["id"], $found[1]["id"], $found[0]["_channel"]["id"], count($asked), strpos($asked[0], "NOT IN") === false));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(50, 700, 500, 1, 2, true), $result, 'the newest readable ones, the unreadable channel left out of the second read');
	pg_assert_contains('ws_message_readable_rows(', pg_test_function_source('ws_message_search'), 'the search');
	pg_assert_contains('ws_message_readable_rows(', pg_test_function_source('ws_palette_message_rows'), 'the decisions and files of the search box');
}

// Decisions past the first 300 are read too, a page at a time: the tab's
// count said how many there are while the oldest could not be reached, and
// the export left them out without a word.
function test_workspace_channel_long_every_decision_is_reached()
{
	$result = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
function db_items($sql) {
	preg_match("/LIMIT (\d+)/", $sql, $limit);
	$rows = array();
	for ($id = 750; ($id > 0) && (count($rows) < (int) $limit[1]); $id--) { $rows[] = array("id" => $id, "marked_at" => $id); }
	return $rows;
}
require $pg_dir . "/includes/workspace/messages.php";
$out = array();
foreach (array(array(0, 301), array(300, 301), array(600, 301), array(0, 5000)) as $ask) {
	$rows = ws_channel_decision_rows(array(1), $ask[0], $ask[1]);
	$out[] = array(count($rows), $rows[0]["id"], $rows[count($rows) - 1]["id"]);
}
echo json_encode($out);');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array(301, 750, 450), array(301, 450, 150), array(150, 150, 1), array(750, 750, 1)), $result, 'three pages, one row more telling that older ones are left, and the whole list for the export');
	pg_assert_contains('WS_DECISIONS_PAGE + 1)', pg_test_function_source('ws_channel_decisions_page'), 'the page asks for that one more');
	pg_assert_contains('WS_CHANNEL_EXPORT_MAX', (string) strstr(pg_test_function_source('ws_channel_export_collect'), 'ws_channel_decisions('), 'the export reads up to its own limit');
	pg_assert_contains("params.from = next;", workspace_channel_long_test_method('loadList'), 'the tab asks for the next page');
}

// A discussion opened from the bell, a link or the list says which message
// it is about though the channel beside it has not loaded that message, and
// that it was deleted when it was: it repeated the discussion's name.
function test_workspace_channel_long_discussion_brings_its_message()
{
	pg_assert_contains("'about'      => ws_channel_is_thread(\$channel) ? ws_thread_about(\$viewer, \$channel) : null,", pg_test_function_source('ws_handle_action'), 'sent with the discussion');
	pg_assert_contains("array('hidden_as_deleted' => true, 'words' => true)", pg_test_function_source('ws_thread_about'), 'one deleted for oneself reads as deleted');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('var about = main.findMessage(thread.message_id) || self.about;', $source, 'drawn from the channel, else from the discussion\'s own answer');
	pg_assert_contains("source.appendChild(el('div', 'small fg-secondary', t('message_deleted')));", $source, 'a deleted one is said in words');
}
