<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Workspace list (assets/js/workspace_side.js) does when a
 * screen read what a tools dock cell counted (PGWsSide.notices(key, count,
 * menuCount)): the cell, the list's sum and the menu's Workspace row fall at
 * once, on a Workspace screen whose list is kept by the channel screen
 * (hooks.data()) as on a panel page that asked for it itself. Run under Node.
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

// One function of the script's top level, from its line to the closing
// brace at its own indent; '' when it is not found.
function workspace_side_cell_notices_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    }\n", (int) $start);

	return (string) substr($source, (int) $start, (int) $end - (int) $start) . "\n    }\n";
}

// Runs the list's own functions on a stubbed page: $setup is JavaScript that
// fills state and BOOT, $calls what is done; prints what the menu row showed
// last, the sum the list holds and the screen's BOOT. Null without Node.
function workspace_side_cell_notices_test_run($setup, $calls)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\nvar state = {};\nvar BOOT = null;\nvar painted = [];\n"
		. "function paintRowBadge(count) { painted.push(count); }\n"
		// draw() ends by painting the menu row from what the list holds.
		. "function draw() { paintRowBadge(rowSum(current())); }\n"
		. "function refresh() {}\n";

	foreach (array('rowSum', 'current', 'cellNotices', 'setCellNotices') as $name) {
		$part = workspace_side_cell_notices_test_function($name);
		pg_assert_true($part !== '', $name . ' is found in workspace_side.js');
		$script .= $part;
	}

	$script .= $setup . "\n" . $calls . "\n"
		. "console.log(JSON.stringify({ row: painted.length ? painted[painted.length - 1] : null, sum: current().notices, boot: BOOT }));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwscell');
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

// The Workspace screens: the channel screen keeps the list's data (BOOT,
// through the hooks of workspace.js). Two tasks with a notification and three
// more on the channels: opening one task, then the other, leaves 3 on the
// menu row, and the screen's own sum says 3 too, so the next draw keeps it.
function test_workspace_side_cell_notices_on_a_workspace_screen()
{
	$setup = "BOOT = { channels: [], groups: [], threads: [], notices: 5, tool_notices: { tasks: 2, notes: 0 }, tasks_due: 0, directs: { rows: [], unread: 1 } };\n"
		. "state.data = { nav: { tools: [] }, notices: 5 };\n"
		. "state.hooks = {\n"
		. "  data: function () { return { channels: BOOT.channels, groups: BOOT.groups, threads: BOOT.threads, notices: BOOT.notices || 0, tool_notices: BOOT.tool_notices || null, tasks_due: BOOT.tasks_due, directs: BOOT.directs || null }; },\n"
		. "  notices: function (count) { BOOT.notices = count; }\n"
		. "};";

	$answer = workspace_side_cell_notices_test_run($setup, "setCellNotices('tasks', 1, 9); setCellNotices('tasks', 0, 9);");

	if ($answer === null) {
		return;
	}

	pg_assert_same(3, $answer['sum'] ?? null, 'the list holds 3');
	pg_assert_same(4, $answer['row'] ?? null, 'the menu row: 3 and the direct message');
	pg_assert_same(3, $answer['boot']['notices'] ?? null, 'the screen keeps the sum');
	pg_assert_same(0, $answer['boot']['tool_notices']['tasks'] ?? null, 'the cell is 0');
}

// workspace.js gives the list the hook that writes the sum back.
function test_workspace_side_cell_notices_hook_on_the_channel_screen()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($source, 'sideHooks: function () {');
	pg_assert_true($start !== false, 'sideHooks() is found');

	$body = (string) substr($source, (int) $start, 2000);
	pg_assert_contains('notices: function (count) {', $body, 'a hook that writes the sum');
	pg_assert_contains('BOOT.notices = count;', $body, 'into BOOT');
}

// A panel page whose list asked for itself (no hooks): the same fall.
function test_workspace_side_cell_notices_on_a_panel_page()
{
	$setup = "state.data = { nav: { tools: [{ key: 'notes', notices: 1 }, { key: 'tasks', notices: 2 }] }, notices: 4, directs: null, chat: { unread: 2 } };";

	$answer = workspace_side_cell_notices_test_run($setup, "setCellNotices('notes', 0, 9);");

	if ($answer === null) {
		return;
	}

	pg_assert_same(3, $answer['sum'] ?? null, 'the list holds 3');
	pg_assert_same(5, $answer['row'] ?? null, 'the menu row: 3 and the chat');
}

// A panel page whose list was never asked for (the menu folded to its rail):
// the menu row holds the direct messages and the chat beside the
// notifications, so a bell read or a screen's read paints the row's whole
// count the answer gives (menu_notices), never the notifications alone.
function test_workspace_side_cell_notices_list_not_loaded()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$part = workspace_side_cell_notices_test_function('setNotices');
	pg_assert_true($part !== '', 'setNotices is found in workspace_side.js');

	foreach (array(
		array("setNotices(2, 5);", 5),
		array("setNotices(2);", 2),
		array("setCellNotices('tasks', 0, 6);", 6),
	) as $case) {
		$answer = workspace_side_cell_notices_test_run($part, $case[0]);
		pg_assert_same($case[1], $answer['row'] ?? null, $case[0]);
	}
}

// The answers that carry the row's whole count: the bell's read and delete,
// and every screen's read through ws_notice_menu_count().
function test_workspace_side_cell_notices_menu_count_is_the_row()
{
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
	pg_assert_same(2, substr_count($panel, "'menu_notices' => pg_notification_menu_count(\$user['id'])"), 'the bell answers the row');

	$backend = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains('window.PGWsSide.notices(response.notices, response.menu_notices);', $backend, 'the bell passes it on');

	$places = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');
	$start = strpos($places, 'function ws_notice_menu_count(');
	pg_assert_contains('ws_notice_row_rest(', (string) substr($places, (int) $start, 600), 'a screen answers the row');
}
