<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The task menu as a bottom sheet under 576 px (taskMenu() and
 * menuSheet() in assets/js/workspace.js): how a menu's rows split into
 * the sheet's title, status tiles, rows and the copy pair, run in Node,
 * and the marks taskMenu() gives them. The Node part is skipped where
 * Node cannot run.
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

// One "function name(" of workspace.js up to its closing brace at its indent.
function workspace_task_menu_sheet_function($name)
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace.js';
	$source = is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';

	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without Node.
function workspace_task_menu_sheet_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgmenusheet');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_task_menu_sheet_parts()
{
	$parts = workspace_task_menu_sheet_function('menuSheetParts');

	pg_assert_true($parts !== '', 'menuSheetParts() is in workspace.js');

	$result = workspace_task_menu_sheet_node($parts . '
function names(list) { return list.map(function (item) { return item === "-" ? "-" : item.label; }); }
function split(list) { var p = menuSheetParts(list); return { title: p.title, steps: names(p.steps), rows: names(p.rows), pair: names(p.pair) }; }
console.log(JSON.stringify({
	todo: split([
		{ header: "T-1 · Write", sheet: true },
		{ label: "open" }, "-", { label: "cover" }, { label: "labels" }, "-",
		{ label: "start", step: true }, { label: "waiting", step: true }, { label: "done", step: true }, "-",
		{ label: "day", step: true }, { label: "week", step: true }, "-",
		{ label: "duplicate" }, { label: "number", pair: true }, { label: "link", pair: true }
	]),
	open: split([
		{ header: "T-2 · Read", sheet: true },
		"-", { label: "done", step: true }, "-", { label: "fields" }, "-",
		{ label: "duplicate" }, { label: "number", pair: true }, { label: "link", pair: true }
	]),
	plain: split([{ header: "T-3", sheet: true }, { label: "reopen", step: true }, "-", { label: "duplicate" }, "-"])
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same('T-1 · Write', $result['todo']['title'], 'the header is the title');
	pg_assert_same(array('start', 'waiting', 'done', 'day'), $result['todo']['steps'], 'the first four status steps are tiles');
	pg_assert_same(array('week', 'open', '-', 'cover', 'labels', '-', 'duplicate'), $result['todo']['rows'], 'a fifth step leads the rows; the dividers left between groups only');
	pg_assert_same(array('number', 'link'), $result['todo']['pair'], 'the copy pair is the last line');
	pg_assert_same(array('done'), $result['open']['steps']);
	pg_assert_same(array('fields', '-', 'duplicate'), $result['open']['rows'], 'no divider leads the rows');
	pg_assert_same(array('reopen'), $result['plain']['steps'], 'a finished task\'s "Open it again" is a tile');
	pg_assert_same(array('duplicate'), $result['plain']['rows'], 'no divider ends the rows');
	pg_assert_same(array(), $result['plain']['pair']);
}

// taskMenu() asks for the sheet in its header and marks its rows; ctxMenu()
// hands such a menu to the sheet only under 576 px; the task opened to read
// leaves out "Open the task".
function test_workspace_task_menu_sheet_marks()
{
	$menu = workspace_task_menu_sheet_function('taskMenu');
	$ctx = workspace_task_menu_sheet_function('ctxMenu');
	$read = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');

	pg_assert_true(strpos($menu, 'task.title, sheet: true }') !== false, 'the task menu asks for the sheet');
	pg_assert_same(6, substr_count($menu, 'step: true'), 'start, waiting, done, a day, a week and reopen are steps');
	pg_assert_same(2, substr_count($menu, 'pair: true'), 'the two copy rows are the pair');
	pg_assert_true(strpos($menu, "if (!(opts && opts.isOpen)) {\n            items.push({ icon: 'bi-box-arrow-up-right'") !== false, '"Open the task" is left out where the task is open');
	pg_assert_true(strpos($ctx, 'list[0].sheet && MENU_PHONE && MENU_PHONE.matches') !== false, 'ctxMenu() draws the sheet on a phone only');
	pg_assert_true(strpos($read, '{ noEase: true, isOpen: true }') !== false, 'the open task\'s "⋯" leaves out "Open the task"');
}
