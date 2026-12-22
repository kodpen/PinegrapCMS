<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Data table screen (workspace_wtables.php): an offset past the last
 * row steps back to the last page that has rows, and New row takes out the
 * day a calendar "+" wrote, never a date the person chose. The script part
 * is skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function ws_wtable_last_page_test_screen()
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php'));
}

function test_workspace_wtable_last_page_offset()
{
	$found = preg_match('/\$offset_with_rows = (function \(.*?\n    \});/s', ws_wtable_last_page_test_screen(), $match);
	pg_assert_same(1, $found, 'the screen steps an offset back');

	if (!$found) {
		return;
	}

	$step = eval('return ' . $match[1] . ';');

	pg_assert_same(0, $step(0, 0, 100), 'an empty table');
	pg_assert_same(0, $step(300, 0, 100));
	pg_assert_same(0, $step(100, 100, 100), 'the only row of the second page deleted');
	pg_assert_same(100, $step(200, 200, 100), 'the only row of the third page deleted');
	pg_assert_same(200, $step(200, 201, 100), 'a page with a row stays');
	pg_assert_same(200, $step(300, 205, 100));
	pg_assert_same(150, $step(150, 205, 100), 'an offset inside the rows stays');
}

// Each view steps back before its page is cut and before its address is
// made; the shared page function keeps answering an empty page past the end.
function test_workspace_wtable_last_page_views()
{
	$screen = ws_wtable_last_page_test_screen();
	$order = array(
		'$from = $offset_with_rows($from, count($query_rows), 100);',
		'ws_wtable_query_page($query_rows, $from, 100)',
		'$last_from = $offset_with_rows(count($all_rows), count($all_rows), 100);',
		'$page_qs = $query_qs . ($query_on',
		'$gallery_from = $offset_with_rows($gallery_from, $gallery_count, WS_WTABLE_GALLERY_CARDS);',
		'$page_qs = $query_qs . $gallery_qs',
		'ws_wtable_query_page($gallery_rows, $gallery_from, WS_WTABLE_GALLERY_CARDS)',
	);
	$at = 0;

	foreach ($order as $part) {
		$next = strpos($screen, $part, $at);
		pg_assert_true($next !== false, $part);
		$at = ($next === false) ? $at : $next;
	}

	pg_assert_same(array('rows' => array(), 'next' => null), ws_wtable_query_page(array(1, 2), 100, 100), 'the API and the site still get an empty page');
}

// Runs the screen's New row handler over a small stand-in of the page and
// answers what the steps in $steps logged; null without Node.
function ws_wtable_new_row_test_run($type, $search, $default, $steps)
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

	$screen = ws_wtable_last_page_test_screen();
	$start = strpos($screen, '    // New row opens the drawer in place');
	$end = strpos($screen, '    // "More" in a calendar day', (int) $start);
	$handler = substr($screen, (int) $start, (int) $end - (int) $start);
	$file = tempnam(sys_get_temp_dir(), 'pgwtnew');

	file_put_contents($file, 'var log = [], events = [], press;
var field = { type: ' . json_encode($type) . ', value: ' . json_encode($default) . ', defaultValue: ' . json_encode($default) . ', dispatchEvent: function (e) { events.push(e.type); } };
var drawer = { hasAttribute: function () { return true; }, querySelector: function () { return null; } };
var window = { location: { search: ' . json_encode($search) . ' }, pgUI: { drawer: { show: function () { return Promise.resolve(); } } } };
var document = {
	getElementById: function (id) { return { "ws-wt-row-form": drawer, "ws-wt-calendar": { dataset: { wsWtCalField: "day" } }, day: field }[id] || null; },
	addEventListener: function (name, run) { press = run; }
};
function Event(type) { this.type = type; }
function click(date) {
	var link = { dataset: date ? { wsWtDate: date } : {}, closest: function () { return null; } };
	events = [];
	press({ target: { closest: function () { return link; } }, preventDefault: function () {} });
	log.push(field.value);
}
' . $handler . $steps . '
console.log(JSON.stringify(log));');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : $out;
}

function test_workspace_wtable_new_row_day()
{
	$result = ws_wtable_new_row_test_run('date', '?id=5&view=calendar', '', 'click("2026-12-10"); click(""); log.push(events.join()); click(""); log.push(events.join());');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('2026-12-10', '', 'input,change', '', ''), $result, 'New row takes out the day of the "+", once');

	pg_assert_same(array('2026-12-10T09:00', ''),
		ws_wtable_new_row_test_run('datetime-local', '?id=5&view=calendar', '', 'click("2026-12-10"); click("");'), 'a column with a time');

	pg_assert_same(array('2026-12-10', '2026-12-24', '2026-12-24'),
		ws_wtable_new_row_test_run('date', '?id=5&view=calendar', '', 'click("2026-12-10"); field.value = "2026-12-24"; click(""); click("");'), 'a date typed over it stays');

	pg_assert_same(array('2026-12-10', '2026-12-11', ''),
		ws_wtable_new_row_test_run('date', '?id=5&view=calendar', '', 'click("2026-12-10"); click("2026-12-11"); click("");'), 'another "+" writes its own day');

	pg_assert_same(array(''),
		ws_wtable_new_row_test_run('date', '?id=5&view=calendar&new=2026-12-10', '2026-12-10', 'click("");'), 'the "+" opened as a link');

	pg_assert_same(array('2026-12-10'),
		ws_wtable_new_row_test_run('date', '?id=5&view=calendar', '2026-12-10', 'click("");'), 'the values of a refused save stay');
}
