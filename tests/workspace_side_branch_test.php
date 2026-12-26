<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the discussion branch of the Workspace list
 * (assets/js/workspace_side.js): a channel's followed discussions drawn under
 * its row. Run under Node: sideBranch() says which discussions a branch shows
 * and which wait behind its "more" row, sideBranchSum() what a shut branch's
 * channel carries, sideBranchKeeps() whether Unread lists the channel and
 * sideBranchOrder() the rows Alt+Up and Alt+Down walk. Then what the list
 * draws with them: the fold, its words, the touch rule.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_side_branch_test_source($file = 'workspace_side.js')
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

// One function of the script's top level, from its line to the closing
// brace at its own indent; '' when it is not found.
function workspace_side_branch_test_function($name)
{
	$source = workspace_side_branch_test_source();
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    }\n", (int) $start);

	return (string) substr($source, (int) $start, (int) $end - (int) $start) . "\n    }\n";
}

// Runs the pure helpers under Node on the steps given and answers what each
// gave; null when Node is not installed.
function workspace_side_branch_test_run($steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\n";

	foreach (array('sideUnread', 'sideSum', 'sideBranch', 'sideBranchSum', 'sideBranchKeeps', 'sideBranchOrder') as $name) {
		$part = workspace_side_branch_test_function($name);
		pg_assert_true($part !== '', $name . ' is found in workspace_side.js');
		$script .= $part;
	}

	$script .= "\nvar ids = function (rows) { return rows.map(function (row) { return row.id; }); };\n"
		. "var steps = " . json_encode($steps) . ";\n"
		. "console.log(JSON.stringify(steps.map(function (step) {\n"
		. "  if (step[0] === 'branch') { var b = sideBranch(step[1], step[2], step[3], step[4]); return { shown: ids(b.shown), hidden: ids(b.hidden), more: b.more, fold: b.fold }; }\n"
		. "  if (step[0] === 'sum') { return sideBranchSum(step[1], step[2]); }\n"
		. "  if (step[0] === 'keeps') { return sideBranchKeeps(step[1], step[2], step[3], step[4]); }\n"
		. "  if (step[0] === 'order') { return sideBranchOrder(step[1], step[2], step[3]).map(function (row) { return row.key + (row.unread ? '*' : ''); }); }\n"
		. "  return null;\n"
		. "})));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwsbranch');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	$answer = json_decode($printed, true);
	pg_assert_true(is_array($answer), 'Node printed JSON: ' . $printed);

	return is_array($answer) ? $answer : array();
}

// Discussions of one channel as ws_threads_for() sends them: the latest
// activity first.
function workspace_side_branch_test_threads($count, $unread = array())
{
	$rows = array();

	for ($i = 1; $i <= $count; $i++) {
		$rows[] = array('id' => 100 + $i, 'channel_id' => 7, 'unread' => in_array($i, $unread, true) ? 2 : 0, 'notices' => 0);
	}

	return $rows;
}

// Five or fewer: all, in their own order (the open one does not jump to the
// top). Over five: the first four and the rest behind "more"; the open one
// is never behind it; "Show less" shows them all. Unread: only the new ones
// and the open one, no fold and no "more".
function test_workspace_side_branch_order_and_cut()
{
	$five = workspace_side_branch_test_threads(5);
	$seven = workspace_side_branch_test_threads(7, array(2, 6));
	$answer = workspace_side_branch_test_run(array(
		array('branch', $five, 104, false, false),
		array('branch', $seven, 0, false, false),
		array('branch', $seven, 106, false, false),
		array('branch', $seven, 102, false, false),
		array('branch', $seven, 0, false, true),
		array('branch', $seven, 103, true, false),
		array('branch', array(), 0, false, false),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('shown' => array(101, 102, 103, 104, 105), 'hidden' => array(), 'more' => false, 'fold' => true), $answer[0], 'five: all, the open one in place');
	pg_assert_same(array('shown' => array(101, 102, 103, 104), 'hidden' => array(105, 106, 107), 'more' => true, 'fold' => true), $answer[1], 'seven: four, then more');
	pg_assert_same(array('shown' => array(101, 102, 103, 104, 106), 'hidden' => array(105, 107), 'more' => true, 'fold' => true), $answer[2], 'the open one is never behind more');
	pg_assert_same(array('shown' => array(101, 102, 103, 104), 'hidden' => array(105, 106, 107), 'more' => true, 'fold' => true), $answer[3], 'an open one already shown does not move');
	pg_assert_same(array('shown' => array(101, 102, 103, 104, 105, 106, 107), 'hidden' => array(), 'more' => true, 'fold' => true), $answer[4], 'all asked for: Show less stays');
	pg_assert_same(array('shown' => array(102, 103, 106), 'hidden' => array(), 'more' => false, 'fold' => false), $answer[5], 'Unread: the new ones and the open one');
	pg_assert_same(array('shown' => array(), 'hidden' => array(), 'more' => false, 'fold' => true), $answer[6]);
}

// Shut, the channel's row carries its own count and its discussions': every
// notice; the unread of a joined, not muted channel and of every discussion.
function test_workspace_side_branch_shut_sum()
{
	$threads = array(
		array('id' => 1, 'unread' => 3, 'notices' => 0),
		array('id' => 2, 'unread' => '2', 'notices' => '1'),
	);
	$answer = workspace_side_branch_test_run(array(
		array('sum', array('joined' => true, 'notify' => 'all', 'unread' => 4, 'notices' => 0), $threads),
		array('sum', array('joined' => true, 'notify' => 'none', 'unread' => 4, 'notices' => 2), $threads),
		array('sum', array('joined' => false, 'unread' => 9, 'notices' => 0), array($threads[0])),
		array('sum', array('joined' => true, 'notify' => 'all', 'unread' => 0, 'notices' => 0), array()),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('notices' => 1, 'unread' => 9),
		array('notices' => 3, 'unread' => 5),
		array('notices' => 0, 'unread' => 3),
		array('notices' => 0, 'unread' => 0),
	), $answer);
}

// Unread lists a channel that is new itself, open, or holds a new or open
// discussion; a read channel with read discussions goes.
function test_workspace_side_branch_what_unread_keeps()
{
	$read = array('id' => 7, 'joined' => true, 'notify' => 'all', 'unread' => 0, 'notices' => 0);
	$quiet = array(array('id' => 101, 'unread' => 0, 'notices' => 0));
	$fresh = array(array('id' => 101, 'unread' => 0, 'notices' => 0), array('id' => 102, 'unread' => 1, 'notices' => 0));
	$answer = workspace_side_branch_test_run(array(
		array('keeps', $read, $quiet, 0, 0),
		array('keeps', $read, $fresh, 0, 0),
		array('keeps', $read, $quiet, 7, 0),
		array('keeps', $read, $quiet, 0, 101),
		array('keeps', array('id' => 7, 'joined' => true, 'notify' => 'all', 'unread' => 2, 'notices' => 0), array(), 0, 0),
		array('keeps', array('id' => 8, 'joined' => false, 'unread' => 0, 'notices' => 0), $fresh, 0, 0),
		array('keeps', array('id' => 8, 'joined' => false, 'unread' => 0, 'notices' => 0), $quiet, 0, 0),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(false, true, true, true, true, true, false), $answer);
}

// The keys walk a channel, then its discussions in the branch's order; a
// shut branch is passed; a channel not joined is a stop only while it holds
// a notice, its discussions always.
function test_workspace_side_branch_keys_order()
{
	$joined = array('id' => 7, 'joined' => true, 'notify' => 'all', 'unread' => 0, 'notices' => 0);
	$threads = array(
		array('id' => 101, 'channel_id' => 7, 'unread' => 0, 'notices' => 0),
		array('id' => 102, 'channel_id' => 7, 'unread' => 1, 'notices' => 0),
	);
	$answer = workspace_side_branch_test_run(array(
		array('order', $joined, $threads, false),
		array('order', $joined, $threads, true),
		array('order', array('id' => 8, 'joined' => false, 'unread' => 0, 'notices' => 0), $threads, false),
		array('order', array('id' => 8, 'joined' => false, 'unread' => 0, 'notices' => 1), array(), false),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('c:7', 't:101', 't:102*'),
		array('c:7'),
		array('t:101', 't:102*'),
		array('c:8*'),
	), $answer);
}

// The branch replaces "My discussions": its box, the fold beside the row
// (not inside the link), its kept state, its words; no section of its own.
function test_workspace_side_branch_draws_under_the_channel()
{
	$script = workspace_side_branch_test_source();

	pg_assert_true(strpos($script, "t('th_mine')") === false, 'the My discussions section is gone');
	pg_assert_true(strpos($script, 'ws-side-threads') === false, 'no discussions section box');
	pg_assert_contains("el('div', 'ws-side-ch')", $script);
	pg_assert_contains("el('div', 'ws-side-branch')", $script);
	pg_assert_contains("'ws-branch-toggle no-popover'", $script);
	pg_assert_contains("'ws-channel-link ws-branch-link", $script);
	pg_assert_contains("'ws-branch-more no-popover'", $script);
	pg_assert_contains("var BRANCH_KEY = 'ws-branches-closed';", $script);
	pg_assert_contains("toggle.setAttribute('aria-controls', branchBox.id);", $script);

	$keys = ws_side_js_keys();

	pg_assert_false(in_array('th_mine', $keys, true), 'the heading word leaves the list');

	$strings = ws_side_js_strings();

	pg_assert_same(lang('Hide discussions'), $strings['side_branch_hide'] ?? '');
	pg_assert_same(lang('Show discussions'), $strings['side_branch_show'] ?? '');
	pg_assert_same(lang('Show less'), $strings['side_branch_less'] ?? '');
	pg_assert_same(ws_js_template('{var:1} more discussion{suffix:1}', 1), $strings['side_branch_more'] ?? '');
}

// A channel row is dragged with its branch: the channel screen moves the
// row's own box in the part, not the link out of it.
function test_workspace_side_branch_drag_moves_the_box()
{
	$workspace = workspace_side_branch_test_source('workspace.js');

	pg_assert_contains("var moving = sideUnit(box.querySelector('[data-ws-channel=\"' + drag.id + '\"]'));", $workspace);
}

// The fold's look: its rules beside the list's, the touch rule.
function test_workspace_side_branch_rules()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains('.ws-menu-side .ws-branch-toggle {', $css);
	pg_assert_contains('.ws-menu-side .ws-side-branch {', $css);
	pg_assert_contains('.ws-menu-side .ws-branch-more {', $css);
	pg_assert_contains('.ws-menu-side .ws-side-branch > .ws-branch-link', $css);
	pg_assert_true(preg_match('/@media \(hover: none\)[^@]*\.ws-branch-toggle/s', $css) === 1, 'the fold is always shown on a touch screen');
}
