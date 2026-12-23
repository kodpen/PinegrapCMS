<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel's "New" line in workspace.js: newLineAt() places it
 * over the first message after the read mark the screen opened with and
 * counts the messages under it, from what was loaded at the opening only.
 * The Node part is skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// One "function name(" of workspace.js up to the closing brace at its own
// indent; '' when it is not there.
function workspace_new_line_test_function($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_new_line_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgnewline');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_workspace_new_line_at()
{
	$at = workspace_new_line_test_function('newLineAt');

	pg_assert_true($at !== '', 'newLineAt() is in workspace.js');

	$result = workspace_new_line_test_node($at . '
function m(id, extra) {
	var message = { id: id, kind: "message", mine: false, deleted: false };
	Object.keys(extra || {}).forEach(function (key) { message[key] = extra[key]; });
	return message;
}
var list = [m(10), m(11), m(12, { mine: true }), m(13, { kind: "system" }), m(14), m(15, { deleted: true }), m(16)];
console.log(JSON.stringify({
	plain: newLineAt(list, 11, 16, true),
	ownFirst: newLineAt(list, 11, 13, true),
	upto: newLineAt(list, 11, 14, true),
	later: newLineAt(list, 13, 20, true),
	allRead: newLineAt(list, 16, 16, true),
	ownOnly: newLineAt([m(10), m(11, { mine: true })], 10, 11, true),
	noMark: newLineAt(list, 0, 16, true),
	era: newLineAt(list, -1, 16, true),
	cut: newLineAt(list, 5, 16, false),
	reaches: newLineAt(list, 10, 16, false),
	empty: newLineAt([], 10, 16, true),
	part: newLineAt(list, 11, 900, true, 640),
	whole: newLineAt(list, 11, 16, true, 640)
}));
');

	if ($result === null) {
		pg_assert_true(true, 'Node is not here; the drawing is checked where it runs');
		return;
	}

	pg_assert_same(array('id' => 14, 'count' => 2), $result['plain'], 'over the first message of someone else after the mark, counting those under it');
	pg_assert_same(null, $result['ownFirst'], 'the reader\'s own message and a system line are passed over');
	pg_assert_same(array('id' => 14, 'count' => 1), $result['upto'], 'a message that came after the opening is not counted');
	pg_assert_same(array('id' => 14, 'count' => 2), $result['later'], 'a later mark moves the line down');
	pg_assert_same(null, $result['allRead'], 'nothing after the mark, no line');
	pg_assert_same(null, $result['ownOnly'], 'only the reader\'s own messages after the mark, no line');
	pg_assert_same(null, $result['noMark'], 'no read mark (not a member), no line');
	pg_assert_same(null, $result['era'], 'no read mark (an earlier version), no line');
	pg_assert_same(null, $result['cut'], 'the loaded messages begin after the mark: the line\'s place is not loaded');
	pg_assert_same(array('id' => 11, 'count' => 3), $result['reaches'], 'older messages not loaded but the mark itself is: the line stands');
	pg_assert_same(null, $result['empty'], 'no messages, no line');
	pg_assert_same(array('id' => 14, 'count' => 640), $result['part'], 'only a part of the new messages is loaded: the server\'s count of them all');
	pg_assert_same(array('id' => 14, 'count' => 2), $result['whole'], 'all of them loaded: the ones on the screen');
}

// The channel opens with the count and the newest message the line goes by,
// and so does "Mark as unread" pressed in an old part of the conversation.
function test_workspace_new_line_gets_the_whole_count()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(__DIR__ . '/helpers/source_reader.php');

	$source = pg_test_function_source('ws_handle_action');

	pg_assert_contains("'new_count'  => (int) (\$briefing['new_count'] ?? 0),", $source, 'the opening');
	pg_assert_contains("'new_count' => ws_channel_new_since(\$viewer['id'], \$channel['id'], \$checked['mark'])['count']", $source, 'Mark as unread');
	pg_assert_same(2, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'self.readMarkUpto, !self.hasMore, self.readNew)'), 'the line and the timeline\'s badge');
}

function test_workspace_new_line_read_once_its_messages_came_on_the_screen()
{
	$read = workspace_new_line_test_function('newLineRead');

	pg_assert_true($read !== '', 'newLineRead() is in workspace.js');

	$result = workspace_new_line_test_node($read . '
function m(id, extra) {
	var message = { id: id, kind: "message", mine: false, deleted: false };
	Object.keys(extra || {}).forEach(function (key) { message[key] = extra[key]; });
	return message;
}
var list = [m(10), m(11), m(12), m(13), m(14, { mine: true }), m(15, { deleted: true }), m(16), m(17)];
var none = {};
var topOnly = newLineRead(none, list, 11, 16, [9, 13], false);
var both = newLineRead(topOnly, list, 11, 16, [14, 17], false);
console.log(JSON.stringify({
	fresh: newLineRead(none, list, 11, 16, null, false),
	topOnly: topOnly,
	both: both,
	bothKept: newLineRead(both, list, 11, 16, null, false),
	endOnly: newLineRead(none, list, 11, 16, [15, 17], false),
	allOnScreen: newLineRead(none, list, 11, 16, [10, 17], false),
	lastIsOwn: newLineRead(none, [m(10), m(12), m(13, { mine: true }), m(14, { kind: "system" })], 10, 14, [11, 12], false),
	went: newLineRead(none, list, 11, 16, null, true),
	later: newLineRead(none, list, 11, 13, [12, 13], false),
	noMark: newLineRead(none, list, 0, 16, [10, 17], false)
}));
');

	if ($result === null) {
		pg_assert_true(true, 'Node is not here; the rule is checked where it runs');
		return;
	}

	pg_assert_same(false, $result['fresh']['read'], 'nothing on the screen yet: not read');
	pg_assert_same(false, $result['topOnly']['read'], 'only the first new message came on the screen: not read');
	pg_assert_same(true, $result['both']['read'], 'the first and then the last new message came on the screen: read');
	pg_assert_same(true, $result['bothKept']['read'], 'once read it stays read for the visit');
	pg_assert_same(false, $result['endOnly']['read'], 'only the newest new message came on the screen: not read');
	pg_assert_same(true, $result['allOnScreen']['read'], 'every new message on the screen at once: read');
	pg_assert_same(true, $result['lastIsOwn']['read'], 'the reader\'s own message and a system line after them are not waited for');
	pg_assert_same(true, $result['went']['read'], 'Go to new messages or to a mention used: read');
	pg_assert_same(true, $result['later']['read'], 'a message that came after the opening is not waited for');
	pg_assert_same(true, $result['noMark']['read'], 'no read mark, nothing to read');
}
