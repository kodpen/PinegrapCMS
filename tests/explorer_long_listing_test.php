<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A long listing of the File Manager: what the rows of a Short Links answer
 * have alike is sent once (pg_explorer_rows_common()), and the screen draws
 * the listing in portions (view_folders.php: drawMore(), drawItemAt()), run
 * here in Node against a stand-in for the page.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function explorer_long_listing_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	return substr($source, $start, strpos($source, "\n    }\n", $start) + 7 - $start);
}

function test_explorer_rows_common_loses_nothing()
{
	$rows = array(
		array('kind' => 'file', 'id' => 1, 'name' => 'a', 'size' => 0, 'design' => false),
		array('kind' => 'file', 'id' => 2, 'name' => 'b', 'size' => '0', 'design' => false),
		array('kind' => 'file', 'id' => 3, 'name' => 'a', 'size' => 0, 'design' => false),
	);
	$split = pg_explorer_rows_common($rows);

	pg_assert_same(array('kind' => 'file', 'design' => false), $split['common'], 'only what every row holds, of one type');

	foreach ($split['rows'] as $index => $row) {
		$whole = $row + $split['common'];
		ksort($whole);
		ksort($rows[$index]);
		pg_assert_same($rows[$index], $whole, 'row ' . $index . ' is whole again');
	}

	pg_assert_same(array('common' => array(), 'rows' => array($rows[0])), pg_explorer_rows_common(array($rows[0])), 'one row is sent as it is');
	pg_assert_same(array('common' => array(), 'rows' => array()), pg_explorer_rows_common(array()), 'and none');
}

function test_explorer_short_links_are_put_together_by_the_screen_that_asks()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains("type: 'explorer_short_links_list', rows_common: 1", $screen, 'the screen asks for it');
	pg_assert_contains('Object.assign({}, response.files_common, row)', $screen, 'and puts the values back');
	pg_assert_contains("empty(\$request['rows_common'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_short_links.php'), 'a page opened before gets whole rows');
}

// Whatever turns a row's name into a box, or stands the cursor on a row, asks
// for the element through drawnElement(): the row may not be in the page.
function test_explorer_rows_are_reached_through_drawn_element()
{
	foreach (array('beginShortLinkRename', 'beginBackupRename', 'beginRename') as $name) {
		pg_assert_contains('drawnNameElement(item)', explorer_long_listing_function($name), $name);
	}

	pg_assert_contains('drawnElement(item)', explorer_long_listing_function('cursorElement'), 'the cursor');
}

function test_explorer_long_listing_is_drawn_in_portions()
{
	@exec('node --version 2>&1', $version, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'no Node here');
		return;
	}

	$functions = '';

	foreach (array('drawnPartStart', 'drawMore', 'drawAround', 'drawItemAt') as $name) {
		$body = explorer_long_listing_function($name);
		pg_assert_true($body !== '', $name . '() is found');
		$functions .= $body;
	}

	// Every row is 10 px high; the pane shows 500 px.
	$script = <<<'JS'
var DRAW_ITEMS = 200, DRAW_AHEAD = 1200, lastListingKey = 'a', shifts = 0;
var state = { ordered: [], drawnFrom: 0, drawnTo: 0, drawnKey: '', viewType: 'list', filter: '', sort: { key: 'name', dir: 'asc' } };
var shown = [];
var pane = { clientHeight: 500, scrollTop: 0, get scrollHeight() { return shown.length * 10; } };
var host = {
    get firstElementChild() { var n = shown[0]; return { getBoundingClientRect: function () { return { top: shown.indexOf(n) * 10 - pane.scrollTop }; } }; },
    insertAdjacentHTML: function (where, rows) { shown = (where === 'afterbegin') ? rows.concat(shown) : shown.concat(rows); },
    set innerHTML(rows) { shown = rows; }
};
var document = { getElementById: function () { return pane; } };
function itemsHost() { return host; }
function itemsHtml(from, to) { return state.ordered.slice(from, to); }
function gridColumns() { return 7; }
function activeFilters() { return []; }
function armThumbLoader() { }
function hideRowTips() { }
function marqueeGrown(shift) { shifts += shift; }
function render() { var kept = drawnPartStart(pane); shown = itemsHtml(state.drawnFrom, state.drawnTo); if (!kept) { pane.scrollTop = 0; } drawAround(); }
function whole() { return shown.length === state.drawnTo - state.drawnFrom && shown.every(function (n, i) { return n === state.drawnFrom + i; }); }
FUNCTIONS
var out = {};
for (var i = 0; i < 20000; i++) { state.ordered.push(i); }
render(); out.open = [state.drawnFrom, state.drawnTo, whole()];
pane.scrollTop = 1400; drawAround(); out.scrolled = [state.drawnFrom, state.drawnTo, whole()];
render(); out.redrawn = [state.drawnFrom, state.drawnTo, pane.scrollTop];
drawItemAt(19999); out.end = [state.drawnTo, shown.length < 600, whole(), shown.indexOf(19999) !== -1];
pane.scrollTop = 1300; var at = shown[130]; drawAround(); pane.scrollTop = 1100; at = shown[110]; shifts = 0; drawAround();
out.above = [shown[pane.scrollTop / 10] === at, shifts, whole(), (19999 - state.drawnFrom) > 300];
drawItemAt(0); out.home = [state.drawnFrom, shown.length < 600, whole()];
drawItemAt(250); out.near = [state.drawnFrom, state.drawnTo, whole()];
pane.scrollTop = 900; state.sort.dir = 'desc'; render(); out.sorted = [state.drawnFrom, state.drawnTo, pane.scrollTop];
pane.clientHeight = 0; state.drawnKey = ''; pane.scrollTop = 0; render(); out.hidden = [state.drawnTo];
pane.clientHeight = 500; state.ordered = [0, 1, 2]; render(); out.short = [state.drawnFrom, state.drawnTo, whole()];
console.log(JSON.stringify(out));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgx') . '.js';
	file_put_contents($file, str_replace('FUNCTIONS', $functions, $script));
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	@unlink(substr($file, 0, -3));

	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the script ran: ' . implode("\n", $lines));

	pg_assert_same(array(0, 200, true), $out['open'], 'the first portion only');
	pg_assert_same(array(0, 400, true), $out['scrolled'], 'one more near its end');
	pg_assert_same(array(0, 400, 1400), $out['redrawn'], 'a redraw of the same listing keeps the part and the place');
	pg_assert_same(array(20000, true, true, true), $out['end'], 'a jump to the end draws the part around it, not the listing');
	pg_assert_same(array(true, 2030, true, true), $out['above'], 'rows added above in whole rows of tiles move nothing on screen');
	pg_assert_same(array(0, true, true), $out['home'], 'and back');
	pg_assert_same(array(0, 400, true), $out['near'], 'a near row makes the part grow');
	pg_assert_same(array(0, 200, 0), $out['sorted'], 'another order opens at its top');
	pg_assert_same(array(200), $out['hidden'], 'a pane that is not shown waits');
	pg_assert_same(array(0, 3, true), $out['short'], 'a short listing is drawn whole');
}
