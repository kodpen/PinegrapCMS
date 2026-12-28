<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The list table driver's selection model and sort clicks
 * (assets/js/pg_list_table.js, window.PGListTable) run in Node: a plain
 * click, Ctrl and Shift clicks, Ctrl+A with exceptions, the undo of a
 * replaced selection, the payload pg_list_table_selection_parse() reads,
 * and the sort levels after a heading click. Skipped where Node cannot run.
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

// Runs the script after the driver (both sources of its bundle) in Node and answers what it printed as
// JSON; null when Node cannot run.
function list_table_js_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pglt');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js')
		. "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table_edit.js')
		. "\nvar T = window.PGListTable;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_list_table_js_clicks()
{
	$result = list_table_js_test_node(<<<'JS'
var s = new T.Selection(), out = {};
var order = ['10', '9', '8', '7', '6'];
s.only(9); out.only = s.payload({});
s.toggle('7'); out.toggle = s.payload({}).ids.sort();
s.toggle(9); out.untoggle = s.payload({}).ids;
s.only('9'); s.range(order, '6', false); out.range = s.payload({}).ids.sort();
s.only('10'); s.range(order, '8', false); s.range(order, '6', true); out.additive = s.payload({}).ids.sort();
s.clear(); s.range(order, '7', false); out.noAnchor = s.payload({}).ids;
s.range(order, 'gone', false); out.unknown = s.payload({}).ids;
out.has = [s.has(7), s.has('8')];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('ids' => array('9')), $result['only']);
	pg_assert_same(array('7', '9'), $result['toggle']);
	pg_assert_same(array('7'), $result['untoggle']);
	pg_assert_same(array('6', '7', '8', '9'), $result['range'], 'from the anchor down');
	pg_assert_same(array('10', '6', '7', '8', '9'), $result['additive'], 'Ctrl+Shift keeps the first range');
	pg_assert_same(array('7'), $result['noAnchor'], 'no anchor: the row alone');
	pg_assert_same(array('7'), $result['unknown'], 'a row not on screen changes nothing');
	pg_assert_same(array(true, false), $result['has']);
}

function test_list_table_js_select_all_with_exceptions()
{
	$result = list_table_js_test_node(<<<'JS'
var s = new T.Selection(), out = {};
s.selectAll(1700000000.7);
s.toggle('4'); s.toggle('5'); s.toggle('5');
out.payload = s.payload({ search: 'bag', params: { filter: 'all' } });
out.count = s.count(250);
out.has = [s.has('4'), s.has('5'), s.has('999')];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	$payload = array('condition' => array('search' => 'bag', 'params' => array('filter' => 'all')), 'except' => array('4'), 'as_of' => 1700000000);

	pg_assert_same($payload, $result['payload']);
	pg_assert_same(249, $result['count'], 'rows not loaded yet count too');
	pg_assert_same(array(false, true, true), $result['has']);

	// The server reads the same payload.
	$selection = pg_list_table_selection_parse($result['payload'], 1800000000);
	pg_assert_same(array(4), $selection['except']);
	pg_assert_same(1700000000, $selection['as_of']);
	pg_assert_same('bag', $selection['search']);
}

// Select all is a moment on the server's clock: rows created after it are
// left out (created <= as_of), so a computer whose clock runs behind would
// leave out the newest rows the list shows. The driver keeps the offset of
// the list's printed time (data-pg-list-now) from the browser's clock.
function test_list_table_js_select_all_moment_on_server_clock()
{
	$result = list_table_js_test_node(<<<'JS'
var out = {};
out.behind = T.clockOffset(1700000600, 1700000000.4);
out.ahead = T.clockOffset(1700000000, 1700000090);
out.missing = [T.clockOffset(NaN, 1700000000), T.clockOffset(0, 1700000000), T.clockOffset(undefined, 5)];
var s = new T.Selection();
s.selectAll(1700000000.4 + out.behind);
out.payload = s.payload({ search: '', params: {} });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(599.6, round($result['behind'], 1), 'a clock 10 minutes behind');
	pg_assert_same(-90, $result['ahead'], 'a clock ahead');
	pg_assert_same(array(0, 0, 0), $result['missing'], 'no printed time: the browser clock');
	pg_assert_same(1700000600, $result['payload']['as_of'], 'the moment on the server clock');

	$html = pg_list_table_html(pg_list_table_source(array('list' => 'items', 'id' => 'item.id', 'from' => 'item')), array('rows' => array(), 'next' => null, 'total' => 0), 'Items');
	pg_assert_true((bool) preg_match('/ data-pg-list-now="(\d+)"/', $html, $match), 'the list carries the server time');
	pg_assert_true(abs((int) $match[1] - time()) <= 5, 'the server time now');
}

function test_list_table_js_undo_of_replaced_selection()
{
	$result = list_table_js_test_node(<<<'JS'
var s = new T.Selection(), out = {};
s.only('1');
out.single = s.replaced(10, function () { this.only('2'); });
s.toggle('3');
var before = s.replaced(10, function () { this.clear(); });
out.before = before.ids.sort();
out.cleared = s.count(10);
s.restore(before);
out.restored = s.payload({}).ids.sort();
s.selectAll(5);
var all = s.replaced(10, function () { this.only('1'); });
s.restore(all);
out.all = s.payload({ search: '' });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(null, $result['single'], 'one row replaced: no undo');
	pg_assert_same(array('2', '3'), $result['before']);
	pg_assert_same(0, $result['cleared']);
	pg_assert_same(array('2', '3'), $result['restored']);
	pg_assert_same(array('condition' => array('search' => ''), 'except' => array(), 'as_of' => 5), $result['all'], 'a whole-list selection comes back');
}

function test_list_table_js_sort_clicks_and_texts()
{
	$result = list_table_js_test_node(<<<'JS'
var out = {};
var levels = T.sortParse('name:asc,price:desc');
out.parse = levels;
out.plainNew = T.sortAfterClick(levels, 'price', false);
out.plainTurn = T.sortAfterClick(levels, 'name', false);
out.shiftTurn = T.sortAfterClick(levels, 'name', true);
out.shiftDrop = T.sortAfterClick(levels, 'price', true);
out.shiftAdd = T.sortAfterClick(levels, 'folder', true);
out.shiftOnly = T.sortAfterClick([{ sort: 'name', order: 'desc' }], 'name', true);
out.value = T.sortValue(levels);
out.text = T.text('%n seçili', 3);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('sort' => 'name', 'order' => 'asc'), array('sort' => 'price', 'order' => 'desc')), $result['parse']);
	pg_assert_same(array(array('sort' => 'price', 'order' => 'asc')), $result['plainNew']);
	pg_assert_same(array(array('sort' => 'name', 'order' => 'desc')), $result['plainTurn']);
	pg_assert_same(array(array('sort' => 'name', 'order' => 'desc'), array('sort' => 'price', 'order' => 'desc')), $result['shiftTurn']);
	pg_assert_same(array(array('sort' => 'name', 'order' => 'asc')), $result['shiftDrop'], 'a descending level leaves');
	pg_assert_same('folder', $result['shiftAdd'][2]['sort']);
	pg_assert_same(array(array('sort' => 'name', 'order' => 'asc')), $result['shiftOnly'], 'the only level turns back');
	pg_assert_same('name:asc,price:desc', $result['value']);
	pg_assert_same('3 seçili', $result['text']);
}

function test_list_table_js_sort_menu_edits_and_marks()
{
	$result = list_table_js_test_node(<<<'JS'
var out = {};
var levels = T.sortParse('name:asc,price:desc');
out.reverse = T.sortEdit(levels, 'reverse', 1);
out.remove = T.sortEdit(levels, 'remove', 0);
out.removeLast = T.sortEdit([{ sort: 'name', order: 'asc' }], 'remove', 0);
out.add = T.sortEdit(levels, 'add', -1, 'folder', 'desc');
out.addAgain = T.sortEdit(levels, 'add', -1, 'price', 'asc');
out.untouched = levels;
out.marksOne = T.sortMarks([{ sort: 'name', order: 'desc' }]);
out.marksTwo = T.sortMarks(levels);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('sort' => 'name', 'order' => 'asc'), array('sort' => 'price', 'order' => 'asc')), $result['reverse']);
	pg_assert_same(array(array('sort' => 'price', 'order' => 'desc')), $result['remove'], 'the lead level leaves, the next one leads');
	pg_assert_same(array(array('sort' => 'name', 'order' => 'asc')), $result['removeLast'], 'the last level stays');
	pg_assert_same(array('sort' => 'folder', 'order' => 'desc'), $result['add'][2]);
	pg_assert_same(2, count($result['addAgain']), 'a column already sorted by is not added twice');
	pg_assert_same('asc', $result['untouched'][0]['order'], 'the levels given are not changed');
	pg_assert_same(array('name' => array('level' => 1, 'order' => 'desc', 'numbered' => false)), $result['marksOne']);
	pg_assert_same(array('level' => 2, 'order' => 'desc', 'numbered' => true), $result['marksTwo']['price']);
}

function test_list_table_js_select_all_button_state()
{
	$result = list_table_js_test_node(<<<'JS'
var s = new T.Selection(), out = {};
out.none = T.allSelected(s, ['1', '2']);
s.selectIds(['1', '2']);
out.shownAll = T.allSelected(s, ['1', '2']);
out.serverIds = T.allSelected(s, null);
s.toggle('2');
out.shownSome = T.allSelected(s, ['1', '2']);
out.emptyList = T.allSelected(new T.Selection(), []);
s.selectAll(1700000000);
s.toggle('5');
out.condition = T.allSelected(s, null);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(false, $result['none']);
	pg_assert_same(true, $result['shownAll'], 'every shown row of a list printed whole');
	pg_assert_same(false, $result['serverIds'], 'loaded rows of a server list are not all of it');
	pg_assert_same(false, $result['shownSome']);
	pg_assert_same(false, $result['emptyList']);
	pg_assert_same(true, $result['condition'], 'the whole condition, exceptions or not');
}

function test_list_table_js_title_counts_the_rows_outside_a_page()
{
	$result = list_table_js_test_node('console.log(JSON.stringify([T.headTotal(2000, 2000, 4999), T.headTotal(12, 2000, 4999), T.headTotal(12, 12, 0)]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(6999, 12, 12), $result, 'the whole view, what a search found, a list printed whole');
}

function test_list_table_js_rows_drawn_before_their_count()
{
	$result = list_table_js_test_node(<<<'JS'
function list(uncounted) {
	var d = Object.create(T.Driver.prototype), heard = null;
	d.uncounted = uncounted; d.total = 0; d.painted = 0; d.whole = 0;
	d.root = { addEventListener: function (name, run) { heard = (name === 'pg-list-table:counted') ? run : null; } };
	d.paint = function () { d.painted++; };
	d.replace = function () { d.whole++; };
	d.countLater();
	d.say = function (detail) { if (heard) { heard({ detail: detail }); } };
	return d;
}
var out = {}, d = list(true);
d.selectAll(); out.before = d.whole;
d.say({}); out.nothing = d.uncounted;
d.say({ total: 1187, now: 1700000000 });
out.after = [d.total, d.counted, d.uncounted, d.painted];
d.selectAll(); out.whole = d.whole;
d = list(true);
d.setTotal(12, 1700000005, 7);
d.say({ total: 1187, now: 1700000000 });
out.searched = [d.total, d.newest, d.painted];
d = list(false);
d.say({ total: 5, now: 1 }); out.known = d.total;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(0, $result['before'], 'no Select all of rows nobody counted');
	pg_assert_same(true, $result['nothing'], 'an answer without a number is no count');
	pg_assert_same(array(1187, 1700000000, false, 1), $result['after'], 'the number and its moment');
	pg_assert_same(1, $result['whole'], 'Select all from then on');
	pg_assert_same(array(12, 7, 0), $result['searched'], 'a search that came first keeps its own count');
	pg_assert_same(0, $result['known'], 'a counted list does not listen');
}

function test_list_table_js_lazy_columns()
{
	$result = list_table_js_test_node(<<<'JS'
var a = [{ key: 'name' }, { key: 'a1', lazy: true, hidden: true }, { key: 'a2', lazy: true, hidden: true }, { key: 'date' }];
var b = [{ key: 'name' }, { key: 'b1', lazy: true, hidden: true }, { key: 'date' }];
var out = {}, s = T.prefsClean(null);
out.first = T.lazyShown(T.columnsView(a, s));
s = T.columnsToggle(a, s, 'a2');
out.shown = T.lazyShown(T.columnsView(a, s));
s = T.columnsMove(a, s, 'a2', -1);
s = T.columnsMove(b, s, 'date', -1);
out.other = T.columnsView(b, s).map(function (c) { return c.key; });
out.back = T.columnsView(a, s).map(function (c) { return c.key; });
out.still = T.lazyShown(T.columnsView(a, s));
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(), $result['first'], 'hidden at first: nothing is asked for');
	pg_assert_same(array('a2'), $result['shown']);
	pg_assert_same(array('name', 'date', 'b1'), $result['other']);
	pg_assert_same(array('name', 'a2', 'a1', 'date'), $result['back'], 'moving a column of one form keeps the order of another form\'s answers');
	pg_assert_same(array('a2'), $result['still']);
}

function test_list_table_js_column_preferences()
{
	$result = list_table_js_test_node(<<<'JS'
var cols = [
	{ key: 'name', hideable: false, hidden: false },
	{ key: 'folder', hideable: true, hidden: false },
	{ key: 'style', hideable: true, hidden: true },
	{ key: 'type', hideable: true, hidden: false },
	{ key: 'actions', hideable: false, hidden: false }
];
function view(state) { return T.columnsView(cols, state).map(function (c) { return c.key + (c.hidden ? '-' : ''); }).join(','); }
var out = {}, s = T.prefsClean(null);
out.plain = view(s);
s = T.columnsToggle(cols, s, 'style'); out.shown = view(s);
s = T.columnsToggle(cols, s, 'folder'); out.hidden = view(s);
out.name = view(T.columnsToggle(cols, s, 'name'));
out.actions = view(T.columnsToggle(cols, s, 'actions'));
s = T.columnsMove(cols, s, 'type', -2); out.moved = view(s);
out.notFirst = view(T.columnsMove(cols, s, 'type', -1));
out.nameStays = view(T.columnsMove(cols, s, 'name', 1));
out.order = s.order;
out.stored = view(T.prefsClean(JSON.parse(JSON.stringify(s))));
out.newColumn = T.columnsView(cols.concat([{ key: 'late', hideable: true }]).slice(0, 3).concat([{ key: 'late', hideable: true }], cols.slice(3)), s).map(function (c) { return c.key; }).join(',');
out.gone = view({ order: ['gone', 'type'], hidden: { gone: true, name: true }, details: false });
out.junk = T.prefsClean({ order: 'x', hidden: { a: 1, b: true }, details: 'yes' });
s.details = true; out.reset = T.columnsReset(s);
out.key = T.prefsKey(7, 'view_pages');
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('name,folder,style-,type,actions', $result['plain'], 'a column the model hides starts hidden');
	pg_assert_same('name,folder,style,type,actions', $result['shown']);
	pg_assert_same('name,folder-,style,type,actions', $result['hidden']);
	pg_assert_same($result['hidden'], $result['name'], 'the name never hides');
	pg_assert_same($result['hidden'], $result['actions'], 'a column that is not hideable stays');
	pg_assert_same('name,type,folder-,style,actions', $result['moved']);
	pg_assert_same($result['moved'], $result['notFirst'], 'nothing moves before the name');
	pg_assert_same($result['moved'], $result['nameStays'], 'the name does not move');
	pg_assert_same(array('type', 'folder', 'style', 'actions'), $result['order']);
	pg_assert_same($result['moved'], $result['stored'], 'stored and read back');
	pg_assert_same('name,type,folder,style,late,actions', $result['newColumn'], 'a new column comes after its model neighbour');
	pg_assert_same('name,folder,style-,type,actions', $result['gone'], 'a stored key the list lost is dropped; the name is never hidden');
	pg_assert_same(array('order' => array(), 'hidden' => array('b' => true), 'details' => false), $result['junk']);
	pg_assert_same(array('order' => array(), 'hidden' => array(), 'details' => true), $result['reset']);
	pg_assert_same('pg.list.7.view_pages', $result['key']);
}

// A list printed whole keeps the rows whose filtered cell carries the
// value, beside the search words; a server list sends the filter with its
// parameters and asks again.
function test_list_table_js_filter()
{
	$result = list_table_js_test_node(<<<'JS'
function row(text, type) {
    return { childNodes: [{ nodeType: 3, nodeValue: text }], hidden: false, querySelector: function (selector) {
        return (selector === 'td[data-pg-col="type"]') ? { getAttribute: function () { return type; } } : null;
    } };
}
var rows = [row('saved page', 'site'), row('PHP Warning', 'warn'), row('PHP Fatal', 'error')];
var list = { browser: true, search: '', filters: {}, params: {}, selection: new T.Selection(), tbody: { rows: rows }, paint: function () {}, holdWidth: function () {}, showHere: T.Driver.prototype.showHere };
var out = {};
function shown() { return rows.filter(function (r) { return !r.hidden; }).length; }
T.Driver.prototype.setFilter.call(list, 'type', 'error');
out.error = [shown(), list.total];
list.search = 'php';
T.Driver.prototype.setFilter.call(list, 'type', '');
out.all = shown();
list.search = 'saved';
T.Driver.prototype.showHere.call(list);
out.searched = shown();
var server = { browser: false, filters: {}, params: { start_time: '1' }, selection: new T.Selection(), loads: 0, load: function () { this.loads++; }, holdWidth: function () {} };
T.Driver.prototype.setFilter.call(server, 'type', 'warn');
T.Driver.prototype.setFilter.call(server, 'type', 'warn');
out.server = [server.params.type, server.loads];
T.Driver.prototype.setFilter.call(server, 'type', '');
out.cleared = [server.params.hasOwnProperty('type'), server.loads];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(1, 1), $result['error'], 'only the error row, counted');
	pg_assert_same(2, $result['all'], 'every type, the search words still apply');
	pg_assert_same(1, $result['searched']);
	pg_assert_same(array('warn', 1), $result['server'], 'sent with the parameters, asked once');
	pg_assert_same(array(false, 2), $result['cleared']);
}

// A cell may stand in several groups of the same buttons: its values are
// separated by spaces, and a filter keeps it when one of them is the value.
function test_list_table_js_filter_several_values()
{
	$result = list_table_js_test_node(<<<'JS'
console.log(JSON.stringify([
    T.filterHas('active code incomplete', 'code'),
    T.filterHas('active code', 'incomplete'),
    T.filterHas('error', 'error'),
    T.filterHas('error', 'err'),
    T.filterHas(null, 'active')
]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, false, true, false, false), $result);
}

// The details panel's sections: the name first, then the buttons, the
// pictures, the label/value lines and last the fragment a cell names (the
// SEO analysis); an empty cell is left out.
function test_list_table_js_details_sections()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
var cols = [{ key: 'name' }, { key: 'pic', kind: 'image' }, { key: 'price', kind: 'money' }, { key: 'note' }, { key: 'actions', kind: 'actions' }, { key: 'seo', kind: 'badge' }];
var filled = { name: 1, pic: 1, price: 1, actions: 1, seo: 1 };
var out = {};
out.full = T.detailsSections(cols, function (key) { return !!filled[key]; });
out.seo = T.detailsSections(cols, function (key) { return !!filled[key]; }, function (key) { return key === 'seo'; });
out.bare = T.detailsSections(cols, function () { return false; }, function () { return true; });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('title' => 'name', 'actions' => array('actions'), 'pictures' => array('pic'), 'fields' => array('price', 'seo'), 'load' => null), $result['full'], 'in the user\'s order, the empty note left out');
	pg_assert_same(array('title' => 'name', 'actions' => array('actions'), 'pictures' => array('pic'), 'fields' => array('price'), 'load' => 'seo'), $result['seo'], 'the SEO column is the last section, not a line');
	pg_assert_same(array('title' => 'name', 'actions' => array(), 'pictures' => array(), 'fields' => array(), 'load' => null), $result['bare'], 'the name always leads');
}

// A cell showing only a dash is left out of the details panel; a dash beside
// a picture or a link is a value.
function test_list_table_js_cell_dash()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
function cell(text, media) { return { textContent: text, querySelector: function () { return media ? {} : null; } }; }
console.log(JSON.stringify([
    T.cellDash(cell(' - ')), T.cellDash(cell('–')), T.cellDash(cell('—')),
    T.cellDash(cell('-', true)), T.cellDash(cell('-5')), T.cellDash(cell(''))
]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, true, true, false, false, false), $result);
}

// Row and bulk buttons take the look's classes; the hooks a screen's script
// reads stay, the Bootstrap drawing classes and outer margins go.
function test_list_table_js_button_look()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
console.log(JSON.stringify([
    T.buttonLook('btn btn-sm btn-outline theme-primary me-1 no-submit', 'pg-icon-button pg-icon-button-sm'),
    T.buttonLook('pg-icon-button pg-icon-button-sm pg-order-cancel', 'pg-button pg-button-sm'),
    T.buttonLook('btn btn-solid theme-danger mb-auto', 'pg-button pg-button-ghost pg-button-sm is-deleting'),
    T.buttonLook('', 'pg-button')
]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		'no-submit pg-icon-button pg-icon-button-sm',
		'pg-order-cancel pg-button pg-button-sm',
		'pg-button pg-button-ghost pg-button-sm is-deleting',
		'pg-button',
	), $result);
}

// The details panel follows the kept switch on a wide window. Below 1024 px
// it is a sheet over the list: a switch a desktop left on does not open it,
// the switch pressed on the page does once a row is picked (#9031).
function test_list_table_js_details_open()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
var out = [];
out.push(T.detailsOpen(true, false, false, false));
out.push(T.detailsOpen(false, false, true, true));
out.push(T.detailsOpen(true, true, false, true));
out.push(T.detailsOpen(true, true, true, false));
out.push(T.detailsOpen(false, true, true, true));
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false, true), $result, 'wide: kept switch; narrow: switch pressed on the page and a picked row');
}

// Below 768 px a cell with no value is left out of the card (data-pg-empty):
// white space and an empty wrapper are empty, which CSS :empty misses; the
// name, the row's buttons and a quick edit field never are.
function test_list_table_js_cell_empty_mark()
{
	$result = list_table_js_test_node(<<<'JS'
function cell(text, attrs, media, quick) {
    var node = { textContent: text, getAttribute: function (name) { return (attrs && (name in attrs)) ? attrs[name] : null; }, querySelector: function () { return media ? {} : null; } };
    if (quick) { node.pgQuick = {}; }
    return node;
}
var out = {};
out.blank = T.cellEmpty(cell('  \n ', { 'data-pg-col': 'note' }), false);
out.wrapper = T.cellEmpty(cell('', { 'data-pg-col': 'note' }), false);
out.text = T.cellEmpty(cell(' 12 ', { 'data-pg-col': 'price' }), false);
out.picture = T.cellEmpty(cell('', { 'data-pg-col': 'pic' }, true), false);
out.name = T.cellEmpty(cell('', { 'data-pg-col': 'name' }), true);
out.actions = T.cellEmpty(cell('', { 'data-pg-col': 'actions' }), false);
out.quick = T.cellEmpty(cell('', { 'data-pg-col': 'price' }, false, true), false);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('blank' => true, 'wrapper' => true, 'text' => false, 'picture' => false, 'name' => false, 'actions' => false, 'quick' => false), $result, 'empty only for a cell with nothing to show');
}

// The observers that load rows and pictures watch the window below 768 px,
// where the page scrolls, and the rows' box from 768 px.
function test_list_table_js_watch_root()
{
	$result = list_table_js_test_node(<<<'JS'
var box = { box: true };
console.log(JSON.stringify([T.watchRoot(true, box), T.watchRoot(false, box)]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(null, array('box' => true)), $result, 'phone: the window; wide: the rows\' box');
}

// The frame's height is measured from where the list starts while at least
// half the window is left below it; a list drawn below other content (the
// Firewall's Recent Events under its cards and charts) is measured from the
// sticky top bar, so it no longer falls to the 16rem floor.
function test_list_table_js_fit_top()
{
	$result = list_table_js_test_node(<<<'JS'
console.log(JSON.stringify([T.fitTop(180.4, 900, 50), T.fitTop(450, 900, 50), T.fitTop(451, 900, 50), T.fitTop(1400, 900, 50), T.fitTop(-3, 900, 50), T.fitTop(1400, 900, 0)]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(180, 450, 50, 50, 0, 0), $result, 'first screen: its own top; below other content: the top bar');
}

// The search words are matched against what a person reads in a row: an
// icon font's mark reads as its label ("Evet"), never its ligature word
// ("task_alt", which kept every checked row for "alt"); a quick edit field
// reads as its value, a choice list as its choice, not every option.
function test_list_table_js_search_text()
{
	$result = list_table_js_test_node(<<<'JS'
function el(tag, attrs, kids, extra) {
    var node = { nodeType: 1, tagName: tag, childNodes: kids || [], getAttribute: function (name) { return (attrs && (name in attrs)) ? attrs[name] : null; } };
    for (var key in (extra || {})) { node[key] = extra[key]; }
    return node;
}
function txt(value) { return { nodeType: 3, nodeValue: value }; }
function clean(text) { return text.replace(/\s+/g, ' ').trim(); }
var out = {};
var check = el('TD', {}, [el('SPAN', { 'class': 'material-icons', role: 'img', 'aria-label': 'Evet' }, [txt('task_alt')])]);
var row = el('TR', {}, [el('TD', {}, [txt('Merhaba dünya')]), check, el('TD', {}, [el('SPAN', { 'class': 'material-symbols-outlined' }, [txt('close')])])]);
out.check = clean(T.searchText(row));
out.drawn = clean(T.searchText(el('TD', {}, [el('svg', { role: 'img', 'aria-label': 'Hayır' }, [el('text', {}, [txt('x')])])])));
out.hiddenWord = clean(T.searchText(el('TD', {}, [el('SPAN', { 'class': 'visually-hidden' }, [txt('Kaldırıldı: ')]), txt('Toplantı')])));
var select = el('SELECT', {}, [], { options: [{ selected: false, textContent: 'Ana' }, { selected: true, textContent: 'Taslaklar' }, { selected: false, textContent: 'Arşiv' }] });
var fields = el('TR', {}, [
    el('TD', {}, [el('INPUT', { type: 'text' }, [], { value: 'pg-test-alt' })]),
    el('TD', {}, [el('INPUT', {}, [], { value: 'typeless' })]),
    el('TD', {}, [el('INPUT', { type: 'checkbox' }, [], { value: 'on' })]),
    el('TD', {}, [select]),
    el('TD', {}, [el('TEXTAREA', {}, [], { value: 'satır' })]),
    el('TD', {}, [el('SCRIPT', {}, [txt('var hidden;')]), el('TEMPLATE', {}, [txt('şablon')])])
]);
out.fields = clean(T.searchText(fields));
out.cells = clean(T.searchText(el('TR', {}, [el('TD', {}, [txt('(kaydedildi)')]), el('TD', {}, [txt('11 gün önce')])])));
out.held = T.heldWidth(2050.4, 0);
out.heldOpen = T.heldWidth(2050.4, 320);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('Merhaba dünya Evet', $result['check'], 'the check mark reads Evet, the bare icon nothing');
	pg_assert_same('Hayır', $result['drawn'], 'a drawn mark reads its label');
	pg_assert_same('Kaldırıldı: Toplantı', $result['hiddenWord'], 'visually hidden words are text');
	pg_assert_same('pg-test-alt typeless Taslaklar satır', $result['fields'], 'field values and the chosen option only');
	pg_assert_same('(kaydedildi) 11 gün önce', $result['cells'], 'two cells are two words');
	pg_assert_same('2051px', $result['held'], 'the box keeps its width');
	pg_assert_same('1731px', $result['heldOpen'], 'an open details panel is not part of the kept width');
}

// A list printed whole sorts in the browser by what its cells show. In quick
// edit mode a cell holds its field: an input's text is not in textContent and
// a select's textContent is every option it offers, so a click on an editable
// column's heading left the rows where they were. A cell reads as the value
// its field holds, as the search reads it.
function test_list_table_js_sort_value_of_a_field()
{
	$result = list_table_js_test_node(<<<'JS'
function el(tag, attrs, kids, extra) {
    var node = { nodeType: 1, tagName: tag, childNodes: kids || [],
        getAttribute: function (name) { return (attrs && (name in attrs)) ? attrs[name] : null; },
        hasAttribute: function (name) { return !!attrs && (name in attrs); } };
    for (var key in (extra || {})) { node[key] = extra[key]; }
    return node;
}
function txt(value) { return { nodeType: 3, nodeValue: value }; }
function select(chosen) {
    var names = ['Ana', 'Bahçe', 'Çatı'];
    return el('SELECT', {}, [], { options: names.map(function (name) { return { selected: name === chosen, textContent: name }; }),
        textContent: names.join('') });
}
var out = {};
out.select = T.sortCellValue(el('TD', {}, [select('Bahçe')]));
out.input = T.sortCellValue(el('TD', {}, [el('INPUT', { type: 'text' }, [], { value: ' 42 ' })]));
out.text = T.sortCellValue(el('TD', {}, [txt('  Kırmızı   kalem ')]));
out.sortValue = T.sortCellValue(el('TD', { 'data-pg-sort-value': '1700000000' }, [txt('dün')]));
var rows = ['Çatı', 'Ana', 'Bahçe'].map(function (name, i) {
    return { id: String(i + 1), values: { folder: T.sortCellValue(el('TD', {}, [select(name)])) } };
});
out.sorted = T.sortRows(rows, [{ sort: 'folder', order: 'asc' }], new Intl.Collator('tr', { numeric: true, sensitivity: 'base' }));
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('Bahçe', $result['select'], 'a select reads as its choice');
	pg_assert_same('42', $result['input'], 'a text box reads as its value');
	pg_assert_same('Kırmızı kalem', $result['text']);
	pg_assert_same('1700000000', $result['sortValue'], 'a sort value the server gave wins');
	pg_assert_same(array('2', '3', '1'), $result['sorted'], 'the rows sort by their fields\' choices');
}

// Below 768 px a card shows the name, the first four shown columns in the
// user's order (a picture and the SEO score count) and the row's buttons;
// while quick edit is on, every shown column. Which ones depends only on
// the order, the hidden set and the count, never on a row's values.
function test_list_table_js_card_columns()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
var model = [{ key: 'name' }, { key: 'pic', kind: 'image' }, { key: 'sku' }, { key: 'price', kind: 'money' }, { key: 'stock' }, { key: 'seo', kind: 'badge' }, { key: 'note' }, { key: 'actions', kind: 'actions' }];
function card(state, quick, cols) {
    var on = T.cardColumns(T.columnsView(cols || model, T.prefsClean(state)), quick);
    return Object.keys(on).filter(function (key) { return on[key]; }).sort().join(',');
}
var out = {};
out.count = T.CARD_COLUMNS;
out.model = card({}, false);
out.moved = card({ order: ['note', 'pic', 'sku', 'price', 'stock', 'seo', 'actions'] }, false);
out.hidden = card({ hidden: { pic: true, sku: true } }, false);
out.few = card({}, false, [{ key: 'name' }, { key: 'date' }, { key: 'actions', kind: 'actions' }]);
out.quick = card({ hidden: { note: true } }, true);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(4, $result['count'], 'four columns, one constant');
	pg_assert_same('actions,name,pic,price,sku,stock', $result['model'], 'the model order: the picture counts, the buttons always show');
	pg_assert_same('actions,name,note,pic,price,sku', $result['moved'], 'a column moved up comes onto the card');
	pg_assert_same('actions,name,note,price,seo,stock', $result['hidden'], 'a hidden column is skipped, the next shown ones fill the four');
	pg_assert_same('actions,date,name', $result['few'], 'fewer than four columns: all of them');
	pg_assert_same('actions,name,pic,price,seo,sku,stock', $result['quick'], 'quick edit: every shown column, a hidden one stays off');
}

// A list names its card's columns with 'card'. The marks hold while the
// person keeps the list's own order; a moved or hidden column gives the
// card back to the Columns menu's order.
function test_list_table_js_card_columns_the_list_names()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
var model = [{ key: 'number' }, { key: 'date', card: true }, { key: 'customer', card: true }, { key: 'status', card: true }, { key: 'payment' }, { key: 'items' }, { key: 'total', card: true }, { key: 'profit', hidden: true }, { key: 'actions', kind: 'actions' }];
function card(state, quick, cols) {
    cols = cols || model;
    var on = T.cardColumns(T.columnsView(cols, T.prefsClean(state)), quick, cols);
    return Object.keys(on).filter(function (key) { return on[key]; }).sort().join(',');
}
var own = ['date', 'customer', 'status', 'payment', 'items', 'total', 'profit', 'actions'];
var many = model.map(function (column) { return { key: column.key, kind: column.kind, card: true }; });
var off = model.map(function (column) { return { key: column.key, kind: column.kind, card: column.card, hidden: column.key === 'total' }; });
console.log(JSON.stringify({
    own: card({}),
    ownStored: card({ order: own, hidden: { payment: false, profit: true } }),
    shown: card({ hidden: { profit: false } }),
    moved: card({ order: ['items'].concat(own.filter(function (key) { return key !== 'items'; })) }),
    hidOther: card({ hidden: { items: true } }),
    hidMarked: card({ hidden: { total: true } }),
    many: card({}, false, many),
    modelHides: card({}, false, off),
    quick: card({}, true),
    noModel: Object.keys(T.cardColumns(T.columnsView(model, T.prefsClean({})), false)).sort().join(',')
}));
JS
	);

	if ($result === null) {
		return;
	}

	$marked = 'actions,customer,date,number,status,total';
	$first = 'actions,customer,date,number,payment,status';

	pg_assert_same($marked, $result['own'], 'the columns the list names');
	pg_assert_same($marked, $result['ownStored'], 'a stored choice that is the list\'s own order');
	pg_assert_same($marked, $result['shown'], 'a further column shown is neither moved nor hidden');
	pg_assert_same('actions,customer,date,items,number,status', $result['moved'], 'a moved column: the menu\'s order');
	pg_assert_same($first, $result['hidOther'], 'a hidden column: the menu\'s order');
	pg_assert_same($first, $result['hidMarked'], 'a hidden marked column never shows');
	pg_assert_same($first, $result['many'], 'never more than four');
	pg_assert_same('actions,customer,date,number,status', $result['modelHides'], 'a mark never shows a hidden column, and nothing fills its place');
	pg_assert_same('actions,customer,date,items,number,payment,status,total', $result['quick'], 'quick edit: every shown column');
	pg_assert_same($first, $result['noModel'], 'without the list\'s own columns: the first four');
}

// "Details" is drawn on a card when the row has a value the card does not
// show (a hidden column's too, as the details sheet lists it); an empty
// column off the card and the row's buttons do not count.
function test_list_table_js_card_more()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
var cols = T.columnsView([{ key: 'name' }, { key: 'a' }, { key: 'b' }, { key: 'c' }, { key: 'd' }, { key: 'e' }, { key: 'f', hidden: true }, { key: 'actions', kind: 'actions' }], T.prefsClean({}));
var on = T.cardColumns(cols, false);
function more(filled, onCard) {
    return T.cardMore(cols, onCard || on, function (key) { return filled.indexOf(key) >= 0; });
}
var out = {};
out.allOnCard = more(['name', 'a', 'b', 'c', 'd', 'actions']);
out.fifth = more(['name', 'a', 'e']);
out.hiddenValue = more(['name', 'f']);
out.emptyOff = more(['name', 'a', 'b']);
out.quick = more(['name', 'e'], T.cardColumns(cols, true));
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('allOnCard' => false, 'fifth' => true, 'hiddenValue' => true, 'emptyOff' => false, 'quick' => false), $result, 'Details only for a value the card leaves out');
}

// Closing the details sheet a card's "Details" opened gives focus back to
// that button while it is on the page, else to the bar's Details switch.
function test_list_table_js_details_return()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
var button = { name: 'card', isConnected: true };
var gone = { name: 'gone', isConnected: false };
var bar = { name: 'switch' };
console.log(JSON.stringify({
    card: T.detailsReturn(button, bar).name,
    removed: T.detailsReturn(gone, bar).name,
    none: T.detailsReturn(null, bar).name
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('card' => 'card', 'removed' => 'switch', 'none' => 'switch'), $result, 'focus goes back to the card button that opened the sheet');
}

// The details panel copies the row's buttons by their markup, so the
// question a row button asks (data-confirm-content, bound at page load in
// backend.src.js) never reached the copy: Delete in the Backup Manager's
// panel removed a backup unasked. The panel asks it itself.
function test_list_table_js_details_copy_asks_the_question()
{
	$result = list_table_js_test_node(<<<'JS'
var T = window.PGListTable;
function button(question, classes) {
    return {
        getAttribute: function (name) { return (name === 'data-confirm-content') ? question : null; },
        classList: { contains: function (c) { return (classes || '').split(' ').indexOf(c) !== -1; } }
    };
}
function event() { return { stopped: false, preventDefault: function () { this.stopped = true; } }; }
var asked = [];
var host = { pgConfirmClick: function (el, e) { asked.push('panel'); e.preventDefault(); return false; } };
var plain = { confirm: function (q) { asked.push('browser:' + q); return false; } };
var e1 = event(), e2 = event(), e3 = event(), e4 = event();
var out = [
    T.detailsAsk(button('Delete the backup x permanently?'), e1, host), e1.stopped,
    T.detailsAsk(button(''), e2, host), e2.stopped,
    T.detailsAsk(button('Remove?', 'btn no-submit'), e3, host), e3.stopped,
    T.detailsAsk(button('Delete?'), e4, plain), e4.stopped
];
console.log(JSON.stringify({ out: out, asked: asked }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(false, true, true, false, true, false, false, true), $result['out']);
	pg_assert_same(array('panel', 'browser:Delete?'), $result['asked']);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js');
	pg_assert_contains("actions.querySelectorAll('[data-confirm-content]')", $js, 'the panel binds its copies');
}

// A focused part of a row or heading is scrolled clear of the columns and
// the heading that stick over the rows; one in the clear, or larger than the
// clear space, stays.
function test_list_table_js_cover_shift()
{
	$result = list_table_js_test_node(<<<'JS'
var clear = { left: 100, right: 500, top: 40, bottom: 300 };
function at(left, right, top, bottom) { return T.coverShift({ left: left, right: right, top: top, bottom: bottom }, clear); }
console.log(JSON.stringify([at(480, 540, 50, 70), at(60, 120, 50, 70), at(200, 260, 20, 50), at(200, 260, 290, 320), at(200, 260, 50, 70), at(0, 900, 50, 70)]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('x' => 40, 'y' => 0),
		array('x' => -40, 'y' => 0),
		array('x' => 0, 'y' => -20),
		array('x' => 0, 'y' => 20),
		array('x' => 0, 'y' => 0),
		array('x' => 0, 'y' => 0),
	), $result, 'under the buttons column, the name column, the heading, the foot; in the clear; a whole row');
}

// The phone's heading row is not drawn: its sort buttons take no Tab stop.
function test_list_table_js_phone_heading_stops()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js');

	if (preg_match('/Driver\.prototype\.headingStops = (function \(\) \{.*?\n    \});/s', $js, $match) !== 1) {
		pg_assert_true(false, 'the driver has headingStops()');

		return;
	}

	$result = list_table_js_test_node('var stops = ' . $match[1] . ";\n" . <<<'JS'
var button = { tabIndex: 0, removeAttribute: function () { this.tabIndex = 0; } };
var table = { tHead: { querySelectorAll: function () { return [button]; } } };
var seen = [];
[true, false].forEach(function (phone) {
    stops.call({ table: table, phone: function () { return phone; } });
    seen.push(button.tabIndex);
});
console.log(JSON.stringify(seen));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(-1, 0), $result, 'out of the Tab order on a phone, in it on a wide window');
	pg_assert_same(2, substr_count($js, 'self.headingStops();') + substr_count($js, 'this.headingStops();'), 'set as the list starts and when the width crosses 768 px');
}

// A finger has no Ctrl key: after a long press its taps add and take out
// rows, a mouse keeps the plain click, a scroll is no long press.
function test_list_table_js_touch_multi_selection()
{
	$result = list_table_js_test_node(<<<'JS'
var s = new T.Selection(), out = {};
out.empty = T.holdHintDue('touch', s, '1', false, null);
s.only('1');
out.same = T.holdHintDue('touch', s, '1', false, null);
out.second = T.holdHintDue('touch', s, '2', false, null);
out.third = T.holdHintDue('touch', s, '2', false, '2');
out.often = T.holdHintDue('touch', s, '2', false, '3');
out.told = T.holdHintDue('touch', s, '2', true, null);
out.mouse = T.holdHintDue('mouse', s, '2', false, null);
s.toggle('2');
out.several = T.holdHintDue('touch', s, '3', false, null);
out.taps = [T.tapToggles('touch', true), T.tapToggles('touch', false), T.tapToggles('mouse', true), T.tapToggles('', true)];
out.slip = [T.holdSlipped({ x: 10, y: 10 }, 14, 6), T.holdSlipped({ x: 10, y: 10 }, 10, 30), T.holdSlipped({ x: 10, y: 10 }, 30, 10)];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false), $result['taps'], 'only a finger after a long press toggles');
	pg_assert_same(array(false, true, true), $result['slip'], 'a finger that moves away is scrolling');
	pg_assert_same(true, $result['second'], 'the second row tapped names the long press');
	pg_assert_same(true, $result['third'], 'a third time in this browser too');

	foreach (array('empty', 'same', 'often', 'told', 'mouse', 'several') as $case) {
		pg_assert_same(false, $result[$case], 'no line: ' . $case);
	}
}
