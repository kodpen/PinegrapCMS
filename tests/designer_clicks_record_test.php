<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The record choice of the designer's "Clicks" layer: a record's written
 * form, what the editor's address asks, the period, whose rows a read takes
 * (includes/panel/designer_clicks.php, includes/fn/page_clicks.php), and the
 * layer's own side (assets/js/style_designer_clicks.js): what it asks, the
 * list with its keys, a late answer dropped, the words for a record that is
 * lost or has no clicks. The layer runs in Node; skipped where Node cannot.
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
require_once(__DIR__ . '/designer_clicks_part_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/designer_clicks.php');

function test_designer_clicks_record_written_form()
{
	pg_assert_same(array('type' => 'form', 'id' => 55), pg_designer_clicks_record('form.55'));
	pg_assert_same(array('type' => 'product_group', 'id' => 7), pg_designer_clicks_record('product_group.7'));

	foreach (array('', 'form', 'form.0', 'form.-1', 'form.05', 'form.5x', "form.5\n", 'page.5', "form.5' OR '1'='1", 'FORM.5', array('form.5'), null, 5) as $bad) {
		pg_assert_same(0, pg_designer_clicks_record($bad)['id'], json_encode($bad));
	}
}

function test_designer_clicks_record_of_the_address()
{
	pg_assert_same('', pg_designer_clicks_open(''), 'not asked');
	pg_assert_same('', pg_designer_clicks_open('0'));
	pg_assert_same('', pg_designer_clicks_open(array('1')));
	pg_assert_same('1', pg_designer_clicks_open('1'), 'all records');
	pg_assert_same('form.55', pg_designer_clicks_open('form.55'));
	pg_assert_same('x', pg_designer_clicks_open('<b>'), 'an address that names none opens the layer, which says so');
}

function test_designer_clicks_record_period()
{
	$now = strtotime('2026-12-29 12:00:00');

	pg_assert_same(array('2026-11-30', '2026-12-29'), pg_page_clicks_designer_window($now));
	pg_assert_same(array('2026-12-23', '2026-12-29'), pg_page_clicks_designer_window($now, 7));
	pg_assert_same(array('2026-12-23', '2026-12-29'), pg_page_clicks_designer_window($now, '7'));

	foreach (array(0, 400, 'x', array(7), null) as $other) {
		pg_assert_same(array('2026-11-30', '2026-12-29'), pg_page_clicks_designer_window($now, $other), json_encode($other));
	}

	pg_assert_same("'2026-03-01','2026-02-28','2026-02-27'", pg_designer_clicks_days_sql('2026-03-01', 3));
	pg_assert_same(30, count(array_unique(explode(',', pg_designer_clicks_days_sql('2026-11-01', 30)))), 'no day twice where the clock changes');
}

// One record's rows in place of the page's own, never beside them.
function test_designer_clicks_record_rows()
{
	pg_assert_same(" AND item_type = 'form' AND item_id = 55", pg_page_clicks_item_sql(array('type' => 'form', 'id' => 55)));
	pg_assert_same(" AND item_type = '' AND item_id = 0", pg_page_clicks_item_sql(array('type' => "form' OR 1", 'id' => 55)), 'an unknown kind reads the page\'s own');

	foreach (array('includes/fn/page_clicks.php', 'includes/fn/page_trouble.php') as $file) {
		pg_assert_contains('($item ? pg_page_clicks_item_sql($item) : pg_page_clicks_own_sql())', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The list and one record's answer ask the one rule on who is told a name.
function test_designer_clicks_record_is_told_by_the_one_rule()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer_clicks.php');

	pg_assert_same(1, substr_count($source, '= pg_content_named('), 'asked in one place');
	preg_match('/\nfunction pg_designer_clicks_told\(.*?\n\}\n/s', $source, $told);
	pg_assert_true(strpos($told[0], 'SELECT') === false, 'no condition of its own');

	foreach (array('pg_designer_clicks_one' => 'pg_designer_clicks_told(', 'pg_designer_clicks_records' => 'pg_designer_clicks_told_keys(', 'pg_designer_clicks_told_keys' => 'pg_designer_clicks_told(') as $name => $call) {
		preg_match('/\nfunction ' . $name . '\(.*?\n\}\n/s', $source, $body);
		pg_assert_contains($call, isset($body[0]) ? $body[0] : '', $name);
	}

	pg_assert_contains("'panel', array(), null, \$shop ? null : false)", $source, 'the barcodes are the shop\'s own');
	preg_match('/\nfunction pg_designer_clicks_records\(.*?\n\}\n/s', $source, $body);
	pg_assert_true(strpos($body[0], 'pg_designer_clicks_told_keys(') < strpos($body[0], 'array_slice($kept'), 'judged before the cut');
}

// The layer over a page with records, its posts kept in `posts` and answered
// by `answer(name, asked)`. `press()` and `key()` stand for the person;
// `after()` runs steps one after another and prints `out` at the end.
function designer_clicks_record_test_run($steps)
{
	$prelude = str_replace(
		'pages: { get: function () { return []; } }, activeKey: { get: function () { return ""; } }',
		'pages: { get: function () { return [{ key: "p7", page_id: 7 }, { key: "p8", page_id: 8 }]; } }, activeKey: { get: function () { return ACTIVE; } }',
		designer_clicks_part_test_prelude(array('visitors' => true, 'features' => true, 'on' => true, 'ready' => true)));

	return page_clicks_script_test_node('var ACTIVE = "p7", posts = [], heard = {}, print = console.log; console.log = function () {};
var document = { activeElement: null };
' . $prelude . '
var figures = { views: 9, reach: [], elements: [], other: 0, trouble: [] };
var answer = function (name, asked) {
	if (name === "page_clicks_records") {
		return { status: "success", more: !asked.q, rows: asked.q === "none" ? [] : [{ key: "form.5", name: "First <b>", detail: "Blog", views: 40 }, { key: "form.6", name: "Second", detail: "Blog", views: 9 }] };
	}
	return { status: "success", on: true, page: figures, records: true, record: asked.record ? { key: asked.record, name: "N " + asked.record } : null, record_missing: false, since: "" };
};
K._pgApiPost = function (name, asked) { posts.push([name, asked]); return Promise.resolve(answer(name, asked)); };
var panel = { innerHTML: "", addEventListener: function (t, f) { heard[t] = f; }, removeEventListener: function (t) { delete heard[t]; } };
function press(name, value) { heard.click({ target: { closest: function (s) { return s === "[" + name + "]" ? { getAttribute: function () { return value; } } : null; } } }); }
function key(k) { var e = { key: k, stopped: false, target: { hasAttribute: function (n) { return n === "data-sd-clicks-find"; } }, preventDefault: function () {}, stopPropagation: function () { e.stopped = true; } }; heard.keydown(e); return e.stopped; }
function type(v) { heard.input({ target: { value: v, hasAttribute: function () { return true; } } }); }
function after(steps) { var i = 0; (function next() { if (i === steps.length) { print(JSON.stringify(out)); process.exit(0); } var wait = steps[i++](); setTimeout(next, wait || 5); })(); }', 'out = {}; ' . $steps);
}

function test_designer_clicks_record_asks()
{
	$out = page_clicks_script_test_node(designer_clicks_part_test_prelude(), 'out = [api.ask(7, "", 30, ""), api.ask(7, "mobile", 7, "form.5"), api.ask(7, "", 9, "")];');

	if ($out !== null) {
		pg_assert_same(array(array('page_id' => 7), array('page_id' => 7, 'device' => 'mobile', 'days' => 7, 'record' => 'form.5'), array('page_id' => 7)), $out);
	}
}

function test_designer_clicks_record_choice_and_its_keys()
{
	$out = designer_clicks_record_test_run('after([
		function () { api.open({ panel: panel }); },
		function () { out.closed = panel.innerHTML; press("data-sd-clicks-open"); },
		function () { api.refresh(); out.open = panel.innerHTML; out.up = key("ArrowUp"); key("Enter"); },
		function () { out.picked = posts[posts.length - 1]; out.after = panel.innerHTML; press("data-sd-clicks-days", "7"); },
		function () { out.week = posts[posts.length - 1]; press("data-sd-clicks-open"); },
		function () { out.escape = key("Escape"); out.shut = panel.innerHTML.indexOf("sd-clicks-menu") < 0; out.pass = key("Escape"); ACTIVE = "p8"; api.reload(); },
		function () { out.other = posts[posts.length - 1]; }
	]);');

	if ($out === null) {
		return;
	}

	pg_assert_contains('All records', $out['closed'], 'opened on all records');
	pg_assert_contains('aria-expanded="false"', $out['closed']);
	pg_assert_true(strpos($out['closed'], 'sd-clicks-menu') === false, 'the records are not read before the list opens');
	pg_assert_same(3, substr_count($out['open'], 'role="option"'), 'all records and the two');
	pg_assert_contains('First &lt;b&gt;', $out['open'], 'a title is text');
	pg_assert_contains('Type to find the others.', $out['open']);
	pg_assert_true($out['up'], 'Up from the first goes round to the last');
	pg_assert_same(array('page_clicks', array('page_id' => 7, 'record' => 'form.6')), $out['picked']);
	pg_assert_contains('N form.6', $out['after'], 'named as the server names it');
	pg_assert_contains('No clicks were counted on this record', $out['after']);
	pg_assert_same(array('page_id' => 7, 'days' => 7, 'record' => 'form.6'), $out['week'][1]);
	pg_assert_true($out['escape'] && $out['shut'], 'Escape closes the list alone');
	pg_assert_false($out['pass'], 'and is left to the editor when the list is closed');
	pg_assert_same(array('page_id' => 8, 'days' => 7), $out['other'][1], 'another page starts at all of its records');
}

function test_designer_clicks_record_search()
{
	$out = designer_clicks_record_test_run('after([
		function () { api.open({ panel: panel }); },
		function () { press("data-sd-clicks-open"); },
		function () { type("sec"); key("Enter"); out.early = posts.length; type("none"); return 300; },
		function () { api.refresh(); out.asked = posts.slice(2); out.none = panel.innerHTML; answer = function () { throw 0; }; type("x");
			K._pgApiPost = function () { return Promise.reject(new Error("down")); }; return 300; },
		function () { api.refresh(); out.down = panel.innerHTML; }
	]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(2, $out['early'], 'Enter before the answer picks nothing');
	pg_assert_same(array(array('page_clicks_records', array('page_id' => 7, 'q' => 'none'))), $out['asked'], 'one ask once the typing rests');
	pg_assert_contains('No record matches “none”.', $out['none']);
	pg_assert_contains('The records could not be read.', $out['down']);
}

function test_designer_clicks_record_lost_or_without_records()
{
	$lost = designer_clicks_record_test_run('answer = function () { return { status: "success", on: true, page: figures, records: true, record: null, record_missing: true, since: "" }; };
		after([function () { api.open({ panel: panel, record: "form.99" }); }, function () { out.asked = posts[0][1]; out.html = panel.innerHTML; api.reload(); }, function () { out.next = posts[1][1]; }]);');
	$since = designer_clicks_record_test_run('answer = function () { return { status: "success", on: true, page: figures, records: true, record: { key: "form.5", name: "A" }, record_missing: false, since: "9 Dec" }; };
		after([function () { api.open({ panel: panel, record: "form.5" }); }, function () { out = panel.innerHTML; }]);');
	$plain = designer_clicks_record_test_run('answer = function () { return { status: "success", on: true, page: figures, records: false, record: null, record_missing: false, since: "" }; };
		after([function () { api.open({ panel: panel }); }, function () { out = panel.innerHTML; }]);');

	if ($lost === null) {
		return;
	}

	pg_assert_same(array('page_id' => 7, 'record' => 'form.99'), $lost['asked'], 'opened on the record of the address');
	pg_assert_contains('This record could not be shown. These are the clicks of all records.', $lost['html']);
	pg_assert_same(array('page_id' => 7), $lost['next'], 'not asked again');
	pg_assert_contains('Records are counted on this page since 9 Dec.', $since);
	pg_assert_true(strpos($plain, 'data-sd-clicks-open') === false, 'a page without counted records has no choice');
}

// A row the canvas holds no part for says so; a text is never marked.
function test_designer_clicks_record_parts_not_on_the_canvas()
{
	$out = page_clicks_script_test_node(designer_clicks_part_test_prelude(), 'var row = function (role) { return { kind: "rage", area: "main", role: role, url: "/a", label: role, share: 0.1 }; };
		var there = row("link"), gone = row("button"), text = row("text");
		out = { with: [there, gone, text].map(function (r) { return api.stuckList([r], [there]).indexOf("not on the canvas now") >= 0; }), list: api.list([row("link")], 0) };');

	if ($out !== null) {
		pg_assert_same(array(false, true, false), $out['with']);
		pg_assert_contains('No part of the canvas has the same address and words now.', $out['list']);
	}
}

function test_designer_clicks_record_is_wired()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("record: record || ''", $core, 'the core hands the record to the part');
	pg_assert_contains("u.searchParams.delete('clicks')", $core, 'a reload opens the canvas');
	pg_assert_contains("'openClicks'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'));
}
