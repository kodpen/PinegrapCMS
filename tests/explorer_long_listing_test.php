<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A long listing of the File Manager: its rows are sent by column
 * (pg_explorer_rows_packed()) and put together by the screen (unpackRows()),
 * the visits of a long listing's pages are asked apart, and the screen draws
 * the listing in portions (view_folders.php: drawMore(), drawItemAt()). The
 * screen's functions run here in Node against a stand-in for the page.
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

// Runs a script in Node and returns what it printed, null without Node.
function explorer_long_listing_node($script)
{
	@exec('node --version 2>&1', $version, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgx') . '.js';
	file_put_contents($file, $script);
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	@unlink(substr($file, 0, -3));

	return implode("\n", $lines);
}

function explorer_long_listing_rows()
{
	$rows = array();

	for ($id = 1; $id <= 40; $id++) {
		$name = ($id % 7) ? 'file ığ-' . $id . '.jpg' : 'plain-' . $id;
		$time = 1700000000 + $id * 1234;
		$exact = 'Tue "' . $id . '" 5:00';
		$rows[] = array(
			'kind' => 'file',
			'id' => $id,
			'name' => $name,
			'size' => ($id % 2) ? 0 : '0',
			'design' => ($id % 5 === 0),
			'nothing' => null,
			'rare' => ($id === 1) ? 'video' : (($id === 30) ? 0 : ''),
			'impact' => ($id % 3) ? null : $id,
			'label' => ($id % 2) ? 'odd' : 'even',
			'seo' => ($id % 4) ? array('scored' => true, 'labels' => array('a', $id % 3)) : array('scored' => false),
			'timestamp' => ($id === 9) ? 0 : $time,
			'modified' => ($id === 9) ? '—' : '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $time) . '" title="' . htmlspecialchars($exact, ENT_QUOTES) . '">T</time>',
			'modified_exact' => ($id === 9) ? '' : (($id % 2) ? htmlspecialchars($exact, ENT_QUOTES) : $exact),
			'url' => '/' . (($id % 7) ? rawurlencode($name) : $name) . (($id % 14) ? '' : '?from=control_panel'),
			'edit_url' => '/x/view_folders.php?file=' . $id . '&window=1',
		);
	}

	return $rows;
}

function test_explorer_rows_packed_loses_nothing()
{
	$rows = explorer_long_listing_rows();
	$packed = pg_explorer_rows_packed($rows);

	pg_assert_same(array('all' => 'file'), $packed['columns']['kind'], 'what all rows hold is sent once');
	pg_assert_same(array('all' => null), $packed['columns']['nothing'], 'null too');
	pg_assert_same(array('all' => '', 'but' => array(array(0, 'video'), array(29, 0))), $packed['columns']['rare'], 'a value nearly every row holds, once, and the few others');
	pg_assert_same(array('set' => array('odd', 'even'), 'at' => array_slice(array_merge(...array_fill(0, 20, array(0, 1))), 0, 40)), $packed['columns']['label'], 'few values once each');
	pg_assert_same(array('id'), $packed['columns']['edit_url']['of'], 'an address is written around the id');
	pg_assert_same(1, count($packed['columns']['edit_url']['set']), 'once for all rows');

	pg_assert_same(array($rows[0]), pg_explorer_rows_packed(array($rows[0])), 'one row is sent as it is');
	pg_assert_same(array(), pg_explorer_rows_packed(array()), 'and none');

	$other = $rows;
	$other[5]['closed'] = true;
	pg_assert_same($other, pg_explorer_rows_packed($other), 'rows of different columns are sent as they are');

	$printed = explorer_long_listing_node(explorer_long_listing_function('unpackRows')
		. 'console.log(JSON.stringify([unpackRows(' . json_encode($packed) . '), unpackRows([{ id: 1 }]), unpackRows(undefined)]));');

	if ($printed === null) {
		return;
	}

	$back = json_decode($printed, true);
	pg_assert_true(is_array($back), 'the script ran: ' . $printed);
	pg_assert_same(json_decode((string) json_encode($rows), true), $back[0], 'the screen has every row again, of the same types and order');
	pg_assert_same(array(array(array('id' => 1)), array()), array_slice($back, 1), 'rows that came whole stay');
}

function test_explorer_long_lists_are_put_together_by_the_screen_that_asks()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains("type: 'explorer_short_links_list', rows_packed: 1", $screen, 'the screen asks for it');
	pg_assert_contains("type: 'explorer_list', rows_packed: 1", $screen, 'for files and pages too');
	pg_assert_same(3, substr_count($screen, 'unpackRows(response.'), 'and puts the rows together');

	foreach (array('handle_short_links', 'handle_list') as $handler) {
		pg_assert_contains("empty(\$request['rows_packed'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/' . $handler . '.php'), $handler . ': whoever does not ask gets whole rows');
	}
}

function test_explorer_long_lists_ask_the_database_once()
{
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/explorer_long_answer_run.php') . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the helper ran: ' . implode("\n", $lines));

	pg_assert_same(array(false, 1), array($out['draft'], $out['draft_asked']), 'no drafts folder is asked for once');
	pg_assert_same(array(42, array(42, true, false)), array($out['made'], $out['after']), 'one made in the same request is known');

	pg_assert_same(array('views of 200 page'), $out['short_asked'], 'a short listing reads its own visits');
	pg_assert_same(array(array(601, 1), array(null, 0), array(null, 3)), array_map(function ($row) { return array($row['impact'], $row['views']); }, $out['short']), 'and has its figures');
	pg_assert_same(array(201, array(), true), array($out['long'][0], $out['long'][2], $out['long'][1]['visits_wait']), 'a longer one reads none and waits');

	$some = $out['some']['answer'];
	pg_assert_same(array(array(1, 3), array(101, null), array(1, 3)), array($some['ids'], $some['impact'], $some['views']), 'a page never scored has visits and no impact; an unseen folder and one off the map say nothing');
	pg_assert_contains('IN (1,2,3,5,7)', $out['some']['asked'][1], 'numbers only');

	$all = $out['all']['answer'];
	pg_assert_same(array(1, 2, 3), $all['ids'], 'the pages of the folders the person sees');
	pg_assert_contains('JOIN of all page, whole', $out['all']['asked'][0], 'read through once');

	pg_assert_same(array(array(), array()), array($out['none']['answer']['ids'], $out['none']['asked']), 'nothing usable asks nothing');
	pg_assert_same('views of 500 page', $out['most'], 'and no more than 500 at a time');
}

function test_explorer_visits_are_asked_for_what_is_drawn()
{
	$functions = 'var visitsAsked = {}, visitsTimer = null;';

	foreach (array('askPageVisits', 'showPageVisits', 'impactCellHtml') as $name) {
		$body = explorer_long_listing_function($name);
		pg_assert_true($body !== '', $name . '() is found');
		$functions .= $body;
	}

	$printed = explorer_long_listing_node($functions . <<<'JS'

var timers = [], asked = [], renders = 0, loadSeq = 1, L = { views_label: '{0}', views_in_window: '{0}', impact_window_days: 30 };
var window = { clearTimeout: function () { timers = []; }, setTimeout: function (run) { timers.push(run); } };
function run() { var due = timers; timers = []; due.forEach(function (f) { f(); }); }
function esc(text) { return String(text); }
function fmt(text, values) { return String(values[0]); }
function renderContent() { renders++; }
function applySelectionClasses() { }
var state = { sort: { key: 'name' }, items: { pages: [1, 2, 3].map(function (id) { return { kind: 'page', id: id, visits_wait: true, impact: null, views: 0 }; }) } };
function mark(id) { return { id: id, outerHTML: '', getAttribute: function () { return String(id); }, hasAttribute: function () { return false; } }; }
var marks = [mark(1), mark(2)];
var document = { querySelectorAll: function () { return marks.filter(function (m) { return m.outerHTML === ''; }); } };
function api(payload, done, fail) { asked.push(payload.page_visits); api.done = done; api.fail = fail; }
var out = { waits: impactCellHtml(state.items.pages[0]).indexOf('data-visits-of="1"') !== -1 };
askPageVisits(); askPageVisits(); run(); askPageVisits(); run(); out.once = asked.slice();
api.fail(); askPageVisits(); run(); out.again = asked.length;
api.done({ status: 'success', ids: [2], impact: [30], views: [9] });
out.shown = marks.map(function (m) { return m.outerHTML.replace(/<[^>]*>/g, ''); }); out.third = state.items.pages[2].visits_wait;
marks.push(mark(3)); state.sort.key = 'impact'; run(); askPageVisits(); run(); out.sorted = asked.slice(2);
api.done({ status: 'success', ids: [2, 3], impact: [30, 5], views: [9, 4] }); run();
out.end = [renders, state.items.pages.map(function (p) { return p.impact; }), asked.length];
state.sort.key = 'name'; visitsAsked = {}; state.items.pages[0].visits_wait = true; marks = [mark(1)]; askPageVisits(); run(); loadSeq = 2;
api.done({ status: 'success', ids: [1], impact: [77], views: [1] }); out.late = state.items.pages[0].impact;
console.log(JSON.stringify(out));
JS
	);

	if ($printed === null) {
		return;
	}

	$out = json_decode($printed, true);
	pg_assert_true(is_array($out), 'the script ran: ' . $printed);
	pg_assert_true($out['waits'], 'a page without its figures is marked');
	pg_assert_same(array(array(1, 2)), $out['once'], 'the marked pages are asked for once');
	pg_assert_same(2, $out['again'], 'and again after a request that failed');
	pg_assert_same(array('–', '30 · 9'), $out['shown'], 'the figures take the place of the marks');
	pg_assert_true($out['third'], 'a page not drawn still waits');
	pg_assert_same(array('all'), $out['sorted'], 'sorted by impact every page is asked for once');
	pg_assert_same(array(1, array(null, 30, 5), 3), $out['end'], 'the listing is ordered again and nothing more is asked');
	pg_assert_same(null, $out['late'], 'an answer to a listing left is not shown');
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
function askPageVisits() { }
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
