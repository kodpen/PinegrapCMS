<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A list on the list table driver, on paper: the line that says how many of
 * how many rows the print holds (assets/js/pg_list_table.js, paperWords()
 * and Driver.paperNote()), run in Node. Skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(__DIR__ . '/list_table_js_test.php');

// What the paper says for each state of a list: array(state => words or
// null for no line). A state may name the state before it by its key.
function list_table_paper_note_test_run(array $states)
{
	return list_table_js_test_node('var texts = { paper: "%n of %t", paperMore: "%n and on" };' . "\n" . <<<'JS'
var document = { documentElement: { lang: 'en' }, createElement: function () { return { parentNode: null }; } };
var root = { list: [], get firstChild() { return this.list[0] || null; },
    insertBefore: function (el, before) { this.removeChild(el); this.list.unshift(el); el.parentNode = this; },
    removeChild: function (el) { this.list = this.list.filter(function (one) { return one !== el; }); el.parentNode = null; } };
var list = Object.create(T.Driver.prototype), out = {};
list.root = root; list.texts = texts;
JS
		. "\nvar states = " . json_encode($states) . ";\n" . <<<'JS'
Object.keys(states).forEach(function (name) {
    var s = states[name], rows = [];
    for (var i = 0; i < s.rows; i++) {
        rows.push({ hidden: i < (s.hidden || 0), getAttribute: function () { return '1'; } });
    }
    list.tbody = { rows: rows };
    list.total = s.total; list.next = s.next || null; list.uncounted = !!s.uncounted; list.outside = s.outside;
    list.paperNote();
    out[name] = root.list.length ? root.list.map(function (el) { return el.className.split(' ')[0] + ': ' + el.textContent; }).join('|') : null;
});
console.log(JSON.stringify(out));
JS
	);
}

function test_list_table_paper_note_rows_missing()
{
	$said = list_table_paper_note_test_run(array(
		'first' => array('rows' => 100, 'total' => 1256, 'next' => 'c'),
		'scrolled' => array('rows' => 200, 'total' => 1256, 'next' => 'c'),
		'searched' => array('rows' => 100, 'total' => 140, 'next' => 'c'),
		'whole' => array('rows' => 140, 'total' => 140),
		'one deleted since' => array('rows' => 139, 'total' => 140),
		'none' => array('rows' => 0, 'total' => 0),
	));

	if ($said === null) {
		return;
	}

	pg_assert_same(array(
		'first' => 'pg-paper-note: 100 of 1,256',
		'scrolled' => 'pg-paper-note: 200 of 1,256',
		'searched' => 'pg-paper-note: 100 of 140',
		'whole' => null,
		'one deleted since' => null,
		'none' => null,
	), $said);
}

function test_list_table_paper_note_total_unknown()
{
	$said = list_table_paper_note_test_run(array(
		'not counted yet' => array('rows' => 100, 'total' => 0, 'next' => 'c', 'uncounted' => true),
		'more came than were counted' => array('rows' => 200, 'total' => 200, 'next' => 'c'),
		'not counted, all there' => array('rows' => 40, 'total' => 0, 'uncounted' => true),
	));

	if ($said === null) {
		return;
	}

	pg_assert_same(array(
		'not counted yet' => 'pg-paper-note: 100 and on',
		'more came than were counted' => 'pg-paper-note: 200 and on',
		'not counted, all there' => null,
	), $said);
}

// A list printed a page at a time (All Duplicate Contacts) and one printed
// whole, both searched in the browser.
function test_list_table_paper_note_browser_mode()
{
	$said = list_table_paper_note_test_run(array(
		'page' => array('rows' => 2000, 'total' => 2000, 'outside' => 4999),
		'page searched' => array('rows' => 2000, 'hidden' => 1988, 'total' => 12, 'outside' => 4999),
		'whole searched' => array('rows' => 50, 'hidden' => 38, 'total' => 12, 'outside' => 0),
	));

	if ($said === null) {
		return;
	}

	pg_assert_same(array(
		'page' => 'pg-paper-note: 2,000 of 6,999',
		'page searched' => 'pg-paper-note: 12 and on',
		'whole searched' => null,
	), $said);
}

function test_list_table_paper_note_is_asked_and_worded()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js');
	pg_assert_contains("window.addEventListener('beforeprint', function () { self.paperNote(); });", $js);

	$texts = pg_list_table_texts();
	pg_assert_contains('%n', $texts['paper']);
	pg_assert_contains('%t', $texts['paper']);
	pg_assert_contains('%n', $texts['paperMore']);
}
