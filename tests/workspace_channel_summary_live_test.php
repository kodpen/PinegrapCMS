<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel's Summary tab taking a changed summary while the
 * screen is open (assets/js/workspace.js): when a sync's answer reads the
 * channel again, what the screen's channel takes from it, the tab's mark,
 * and the open Edit summary box left alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of workspace.js.
function workspace_summary_live_test_source()
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

// One "function name(" of workspace.js up to the closing brace at its own
// indent; '' when it is not there.
function workspace_summary_live_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_summary_live_test_source(), $match) ? $match[0] : '';
}

// One "name: function" method of the app object; '' when it is not there.
function workspace_summary_live_test_method($name)
{
	return preg_match('/\n        ' . $name . ': function \([^)]*\) \{\n.*?\n        \},?\n/s', workspace_summary_live_test_source(), $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_summary_live_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgsumjs');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_workspace_summary_live_look_due()
{
	$due = workspace_summary_live_test_function('summaryLookDue');

	pg_assert_true($due !== '', 'summaryLookDue() is in workspace.js');

	$result = workspace_summary_live_test_node($due . '
console.log(JSON.stringify({
	none: summaryLookDue([], undefined, { summary: false }),
	words: summaryLookDue([{ kind: "user" }], undefined, { summary: false }),
	line: summaryLookDue([{ kind: "user" }, { kind: "system" }], undefined, null),
	gone: summaryLookDue([{ kind: "system", deleted: true }], undefined, null),
	on: summaryLookDue([], { summary: true }, { summary: false }),
	off: summaryLookDue([], { summary: false }, { summary: true }),
	same: summaryLookDue([], { summary: true, files: 3 }, { summary: true, files: 2 }),
	first: summaryLookDue([], { summary: true }, null)
}));');

	if ($result === null) {
		return;
	}

	pg_assert_false($result['none'], 'nothing new: no reading');
	pg_assert_false($result['words'], 'a member\'s message alone: no reading');
	pg_assert_true($result['line'], 'a system line ("changed the channel\'s summary") reads the channel again');
	pg_assert_false($result['gone'], 'a deleted line does not');
	pg_assert_true($result['on'], 'the tab\'s mark turning on reads it again');
	pg_assert_true($result['off'], 'and turning off');
	pg_assert_false($result['same'], 'other counts moving do not');
	pg_assert_false($result['first'], 'the first counts, with none known, do not');
}

function test_workspace_summary_live_take()
{
	$take = workspace_summary_live_test_function('summaryTake');

	pg_assert_true($take !== '', 'summaryTake() is in workspace.js');

	$result = workspace_summary_live_test_node($take . '
var channel = { id: 5, name: "Sales", summary: "", summary_html: "", summary_labels: {}, summary_updated: "", tab_counts: { summary: false, files: 2 } };
var fresh = { id: 5, name: "Renamed", summary: "The plan", summary_html: "<p>The plan</p>", summary_labels: { "<@user:1>": "Ada" }, summary_updated: "Updated by Ada, now" };
var took = summaryTake(channel, fresh);
var again = summaryTake(channel, { summary: "The plan", summary_updated: "Updated by Ada, 1 min" });
var cleared = { summary: "Old", summary_html: "<p>Old</p>", tab_counts: { summary: true } };
var clearTook = summaryTake(cleared, { summary: "", summary_html: "", summary_labels: {}, summary_updated: "Updated by Bo, now" });
console.log(JSON.stringify({
	took: took,
	channel: channel,
	again: again,
	cleared: cleared,
	clearTook: clearTook,
	none: summaryTake(channel, null),
	unread: summaryTake(channel, { name: "x" })
}));');

	if ($result === null) {
		return;
	}

	pg_assert_true($result['took'], 'a new text is taken');
	pg_assert_same('The plan', $result['channel']['summary'], 'the text');
	pg_assert_same('<p>The plan</p>', $result['channel']['summary_html'], 'its drawing');
	pg_assert_same('Ada', $result['channel']['summary_labels']['<@user:1>'], 'the names of its tags');
	pg_assert_same('Updated by Ada, now', $result['channel']['summary_updated'], 'who changed it and when');
	pg_assert_true($result['channel']['tab_counts']['summary'], 'the tab\'s dot turns on');
	pg_assert_same(2, $result['channel']['tab_counts']['files'], 'other marks stay');
	pg_assert_same('Sales', $result['channel']['name'], 'nothing else of the channel is taken');
	pg_assert_false($result['again'], 'the same text again: nothing to draw');
	pg_assert_same('Updated by Ada, now', $result['channel']['summary_updated'], 'not even its time line');
	pg_assert_true($result['clearTook'], 'a cleared summary is taken');
	pg_assert_false($result['cleared']['tab_counts']['summary'], 'the dot turns off');
	pg_assert_false($result['none'], 'no channel read: nothing');
	pg_assert_false($result['unread'], 'an answer without the summary: nothing');
}

function test_workspace_summary_live_wiring()
{
	$source = workspace_summary_live_test_source();
	$refresh = workspace_summary_live_test_method('refreshSummary');

	pg_assert_contains('summaryLookDue(data.messages, data.tab_counts, self.channel.tab_counts)', $source, 'the sync asks before it takes the new counts');
	pg_assert_true(strpos($source, 'summaryLookDue(data.messages') < strpos($source, 'self.channel.tab_counts = data.tab_counts;'), 'the known counts are those before the answer');
	pg_assert_true($refresh !== '', 'refreshSummary() is a method of the screen');
	pg_assert_contains("api('ws_channel_get', { channel_id: channel.id })", $refresh, 'the channel is read again');
	pg_assert_contains('(self.channel !== channel) || !summaryTake(channel, data.channel)', $refresh, 'only for the channel still open, only when the text changed');
	pg_assert_contains('self.drawTabMarks();', $refresh, 'the tab\'s dot follows');
	pg_assert_contains("!self.pane.querySelector('.ws-summary-field')", $refresh, 'an open Edit summary box is not drawn over');
	pg_assert_contains("var wrap = el('div', 'ws-note-compose ws-summary-field');", $source, 'the Edit summary box carries the class the check looks for');
}
