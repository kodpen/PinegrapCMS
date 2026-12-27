<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An open list or edit screen shows what an assistant has just changed: the
 * records a decided card names (change_open_records.php), the rows read
 * again by their ids through the list's own source, and in Node the shared
 * listener with a list's rows and a form's fields (pg_record_follow.js,
 * Driver.prototype.again()). Skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/list_table_js_test.php');

// Kinds as ws_change_types() names them, without the database.
function open_screen_follows_types()
{
	return array(
		'product' => array('tag' => 'product', 'fields' => array('price' => array('money', 1, 'Price', 'price'))),
		'stock' => array('tag' => 'product', 'fields' => array()),
		'setting' => array('tag' => '', 'fields' => array()),
		'product_group' => array('tag' => 'product_group', 'fields' => array(), 'members' => array('product_ids' => array('ids', 'product', 'Products', ''))),
	);
}

function open_screen_follows_row($row)
{
	return $row + array('record_type' => 'product', 'record_id' => 12, 'action' => 'update', 'status' => 'applied', 'snapshot' => null,
		'fields' => json_encode(array(array('name' => 'price', 'from' => 100, 'to' => 98765))));
}

function test_open_screen_records_of_a_change()
{
	$types = open_screen_follows_types();
	$of = function ($row) use ($types) { return ws_change_open_records(open_screen_follows_row($row), $types); };

	pg_assert_same(array(array('kind' => 'product', 'id' => 12)), $of(array()), 'kind and id, no value of the change');
	pg_assert_same(array(array('kind' => 'product', 'id' => 12)), $of(array('record_type' => 'stock')), 'named by the tag its screens know');
	pg_assert_same(array(array('kind' => 'product', 'id' => 12)), $of(array('status' => 'undone')), 'taken back is a change too');
	pg_assert_same(array(array('kind' => 'product', 'id' => 12, 'gone' => true)), $of(array('action' => 'delete')), 'a deletion says so');
	pg_assert_same(array(array('kind' => 'product', 'id' => 12, 'gone' => true)), $of(array('action' => 'create', 'status' => 'undone')), 'so does the undo of a new record');
	pg_assert_same(array(array('kind' => 'product', 'id' => 12)), $of(array('action' => 'create')));

	foreach (array('pending', 'applying', 'dismissed', 'failed', 'stale') as $status) {
		pg_assert_same(array(), $of(array('status' => $status)), $status . ' wrote nothing');
	}

	pg_assert_same(array(), $of(array('record_type' => 'mcp_call')), 'a kind without a record');
	pg_assert_same(array(), $of(array('record_id' => 0)));

	$bulk = array('action' => 'bulk', 'record_id' => 0, 'fields' => json_encode(array('type' => 'product', 'action' => 'update', 'field' => 'price')), 'snapshot' => json_encode(array('ids' => array(3, 4, 5))));
	pg_assert_same(array(3, 4, 5), array_column($of($bulk), 'id'), 'every record of a bulk change');
	$bulk['fields'] = json_encode(array('type' => 'product', 'action' => 'delete'));
	pg_assert_same(array(true, true, true), array_column($of($bulk), 'gone'));

	$members = $of(array('record_type' => 'product_group', 'action' => 'add', 'record_id' => 9, 'fields' => json_encode(array(array('name' => 'product_ids', 'from' => array(), 'to' => array(3, 4))))));
	pg_assert_same(array('product:3', 'product:4', 'product_group:9'), array_map(function ($one) { return $one['kind'] . ':' . $one['id']; }, $members), 'the products put into a group');
}

function test_open_screen_cards_name_their_records()
{
	$cards = ws_change_cards_open_records(array(array('id' => 5), array('id' => 6), array('id' => 'design:5')), array(5 => array(array('kind' => 'page', 'id' => 1))));

	pg_assert_same(array(array('kind' => 'page', 'id' => 1)), $cards[0]['changed']);
	pg_assert_same(false, isset($cards[1]['changed']) || isset($cards[2]['changed']), 'no other card names one');

	$source = pg_test_function_source('ws_change_open_records_of');
	pg_assert_contains("empty(\$change['hidden'])", $source, 'a card whose record the reader may not see names none');
	pg_assert_contains('WS_CHANGE_OPEN_SECONDS', $source, 'only what was decided a moment ago');
	pg_assert_same(array(), ws_change_open_records_of(array(array('id' => 1, 'status' => 'pending'), array('id' => 2, 'status' => 'applied', 'hidden' => true))), 'and nothing is asked of the database for them');
	pg_assert_contains('ws_change_cards_open_records(', pg_test_function_source('ws_talk_answer_cards'));
	pg_assert_contains('ws_change_cards_open_records(', pg_test_function_source('ws_talk_extras'));
}

function test_open_screen_rows_read_again()
{
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/list_rows_again_run.php') . ' 2>&1', $out);
	$got = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($got), 'the helper runs: ' . implode("\n", array_slice($out, 0, 5)));

	foreach (array('plain', 'joined') as $name) {
		pg_assert_same(array(12, 3), array_map('intval', $got[$name]['ids']), $name . ': only rows the list shows this person: not another shop\'s, the bin\'s or one that is not there');
		pg_assert_same('0.05', $got[$name]['price'], $name . ': the value as it is now, in the list\'s own form');
		pg_assert_same(array('name', 'price', 'brand'), $got[$name]['keys'], $name . ': the list\'s own columns');
		pg_assert_same(array('status', 'rows'), $got[$name]['more'], $name . ': no cursor and no count, the list keeps its own');
		pg_assert_same(35, $got[$name]['many'], $name . ': many rows at once');
		pg_assert_true($got[$name]['queries'] <= 2, $name . ': by the batch\'s own queries, not one a row: ' . $got[$name]['queries']);
		pg_assert_same('S12', $got[$name]['score'], $name . ': a lazy column that is shown');
		pg_assert_same(array(), $got[$name]['none']);
	}

	pg_assert_true($got['attribute'], 'the table says which records it shows');
	pg_assert_contains('pg_list_table_again_answer($source, $ids)', file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/lists.php'), 'behind the rows action\'s own gate');
}

function test_open_screen_screens_joined()
{
	foreach (array('product_list' => 'product', 'order_page_list' => 'order', 'contact_list' => 'contact', 'page_list' => 'page') as $file => $kind) {
		pg_assert_contains("'records' => '" . $kind . "'", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'), $file);
	}

	foreach (array('product_builder' => 'product', 'view_order' => 'order', 'edit_contact' => 'contact', 'edit_page' => 'page') as $file => $kind) {
		pg_assert_contains("pg_record_form_attributes('" . $kind . "', ", file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php'), $file);
	}

	pg_assert_same(' data-pg-records="page:4"', pg_record_form_attributes('page', '4'));
	pg_assert_same(' data-pg-records="page:4" data-pg-records-typed', pg_record_form_attributes('page', 4, true));
	pg_assert_same('', pg_record_form_attributes('page"', 4) . pg_record_form_attributes('page', 0));
	pg_assert_true(in_array('assets/js/pg_record_follow.js', pg_js_bundles()['assets/js/backend.min.js'], true), 'the listener is in the panel\'s shared script');
}

function test_open_screen_list_draws_rows_in_place()
{
	$got = list_table_js_test_node(<<<'JS'
var CustomEvent = function (type) { this.type = type; };
var document = {activeElement: null, createElement: function () { return {setAttribute: function (n, v) { this[n] = v; }}; }};
function Row(id) { this.id = String(id); this.marks = []; this.told = null; }
Row.prototype = {getAttribute: function () { return this.id; }, contains: function (el) { return !!el && el.row === this.id; }, querySelector: function () { return this.told; },
	cells: null};
function list(ids, answer) {
	var log = {asked: [], drawn: [], said: [], painted: 0};
	var self = Object.create(T.Driver.prototype);
	self.tbody = {rows: ids.map(function (id) { var row = new Row(id); row.cells = [{appendChild: function (pill) { row.told = {getAttribute: function (n) { return pill[n]; }, parentNode: {removeChild: function () {}}}; row.pill = pill; }}]; return row; })};
	self.texts = {rowOne: 'one', rowMany: '%n rows', changed: 'Changed', gone: 'Deleted', changedHint: 'c', goneHint: 'g'};
	self.rowsAgain = function (ids) { log.asked.push(ids); return Promise.resolve(answer(ids)); };
	self.redraw = function (old, data) { log.drawn.push(data.id); return !data.same; };
	self.paint = function () { log.painted++; };
	self.showDetails = function () {};
	self.say = function (text) { log.said.push(text); };
	self.root = {dispatchEvent: function (event) { log.told = event.type; }};
	self.log = log;
	return self;
}
var range = function (n) { var out = []; for (var i = 1; i <= n; i++) { out.push(String(i)); } return out; };
var all = function (ids) { return ids.map(function (id) { return {id: id}; }); };
var out = {};
(async function () {
	var one = list(range(60), all);
	await one.again(range(40), []); out.many = [one.log.asked.length, one.log.asked[0].length, one.log.drawn.length, one.log.said, one.log.painted, one.log.told];
	var none = list(range(5), all);
	await none.again(['70', '71'], []); out.none = [none.log.asked.length, none.log.said.length];
	var left = list(range(5), function (ids) { return all(ids).filter(function (row) { return row.id !== '2'; }); });
	await left.again(['2', '3', '4'], ['4']); out.left = [left.log.asked[0], left.log.drawn, left.tbody.rows[1].pill['data-pg-row-told'], left.tbody.rows[3].pill['data-pg-row-told'], left.tbody.rows[3].pill.textContent, left.log.said];
	await left.again(['2'], []); out.again = left.log.said.length;
	var same = list(range(3), function (ids) { return ids.map(function (id) { return {id: id, same: true}; }); });
	await same.again(['1'], []); out.same = same.log.said.length;
	var typing = list(range(3), all);
	document.activeElement = {tagName: 'INPUT', row: '1'};
	await typing.again(['1', '2'], []); out.typing = [typing.log.drawn, typing.tbody.rows[0].pill['data-pg-row-told']];
	document.activeElement = null;
	var lost = list(range(3), function () { return null; });
	await lost.again(['1'], []); out.lost = lost.tbody.rows[0].pill['data-pg-row-told'];
	console.log(JSON.stringify(out));
}());
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1, 40, 40, array('40 rows'), 1, 'pg-list-table:again'), $got['many'], 'forty changes are one request, drawn and told once');
	pg_assert_same(array(0, 0), $got['none'], 'no row of theirs on the screen: nothing is asked');
	pg_assert_same(array(array('2', '3'), array('3'), 'changed', 'gone', 'Deleted', array('3 rows')), $got['left'], 'a row out of the filter stays marked, a deleted one says so and is not asked');
	pg_assert_same(1, $got['again'], 'the same mark is not told twice');
	pg_assert_same(0, $got['same'], 'a row that says the same is not told');
	pg_assert_same(array(array('2'), 'changed'), $got['typing'], 'a row somebody types in is not drawn over');
	pg_assert_same('changed', $got['lost'], 'no answer: the row does not pass for the new one');
}

// A page with one form in Node, the script run over it, then $script; $first
// runs before it.
function open_screen_follows_form($script, $first = '')
{
	@exec('node --version 2>&1', $version, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgfollow') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, <<<'JS'
function Field(name, value, more) { Object.assign(this, {tagName: 'INPUT', type: 'text', name: name, id: '', value: value, defaultValue: value, checked: false, defaultChecked: false, isConnected: true}, more || {}); }
Field.prototype = {closest: function (what) { return what === 'main' ? this.main || null : null; }, hasAttribute: function () { return false; }};
function Form(fields, more) { this.elements = fields; this.scripts = []; this.lines = []; this.heard = []; Object.assign(this, more || {}); var self = this; this.parentNode = {insertBefore: function (bar) { self.lines.push(bar); bar.isConnected = true; bar.parentNode = {removeChild: function () {}}; }}; }
Form.prototype = {getAttribute: function (n) { return n === 'data-pg-records' ? 'product:12' : null; }, hasAttribute: function (n) { return n === 'data-pg-records-typed' && !!this.typed; }, closest: function () { return null; },
	contains: function () { return true; }, querySelector: function () { return this.dialog || null; }, querySelectorAll: function (what) { return what.indexOf('script') === 0 ? this.scripts : []; }, dispatchEvent: function (event) { this.heard.push(event.type); }};
function El(tag) { this.tag = tag; this.children = []; this.attrs = {}; }
El.prototype = {setAttribute: function (n, v) { this.attrs[n] = v; }, getAttribute: function (n) { return this.attrs[n]; }, appendChild: function (c) { this.children.push(c); }, addEventListener: function (n, f) { this[n] = f; }};
var hears = {}, said = [], put = [], fetched = 0, fresh = null, live = null, views = [], sent = [];
var CustomEvent = function (type, more) { this.type = type; this.detail = more && more.detail; };
var DOMParser = function () { this.parseFromString = function () { return {title: 'New', querySelector: function () { return fresh; }}; }; };
var document = {get forms() { return live ? [live] : []; }, readyState: 'complete', hidden: false, title: 'Old', querySelectorAll: function (what) { return ((live && (what.indexOf('-view') < 0)) ? [live] : []).concat((what.indexOf('form[') < 0) ? views : []); }, addEventListener: function (n, f) { (hears[n] = hears[n] || []).push(f); },
	dispatchEvent: function (event) { (hears[event.type] || []).forEach(function (f) { f(event); }); }, createElement: function (tag) { return new El(tag); }};
var window = {location: {pathname: '/edit_product.php', search: '?id=12', replace: function () {}}, setTimeout: setTimeout, clearTimeout: clearTimeout, addEventListener: function () {},
	BroadcastChannel: function (name) { this.postMessage = function (data) { sent.push([name, data]); }; window.other = this; },
	path: '/', software_directory: 'pinegrap', pgLang: function (t) { return t; }, pgAnnounce: function (t) { said.push(t); },
	fetch: function () { fetched++; return Promise.resolve({ok: true, redirected: false, text: function () { return ''; }}); },
	// As pg_form_keeper.js answers: what the form holds against its baseline.
	pgFormKeeper: {changed: function (form) { return form.base !== undefined && form.base !== window.pgFormKeeper.read(form); }, saved: function (form) { form.base = window.pgFormKeeper.read(form); }, read: function (form) { return form.elements.map(function (el) { return el.value; }).join('|'); }},
	pgAssistantFill: {still: function () { return function () {}; }, put: function (el, from) { put.push(el.name); el.value = from.value; return Promise.resolve(window.refuse === el.name ? 'value' : ''); }}};
var wait = function (ms) { return new Promise(function (done) { setTimeout(done, ms); }); };

JS
		. "live = new Form([new Field('price', '1.234,50'), new Field('name', 'Mug'), new Field('price_was', '1234,50', {type: 'hidden'}), new Field('token', 'a', {type: 'hidden'})]);\nif (typeof before === 'function') { before(); }\n" . $first
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_record_follow.js') . "\n"
		. "var tell = function (records) { window.pgRecordsChanged(records); return wait(260); };\n"
		. "var out = function () { return {values: live.elements.map(function (el) { return el.value; }), put: put, fetched: fetched, said: said, lines: live.lines.map(function (bar) { return [bar.attrs.role, bar.attrs['data-pg-records-line'], bar.children.length]; }), heard: live.heard}; };\n"
		. "fresh = new Form([new Field('price', '1.500,00'), new Field('name', 'Mug'), new Field('price_was', '1500,00', {type: 'hidden'}), new Field('token', 'b', {type: 'hidden'})]);\n"
		. '(async function () {' . $script . '}());');
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($lines, 0, 8)));

	return json_decode((string) end($lines), true);
}

function test_open_screen_form_takes_new_values()
{
	$got = open_screen_follows_form(<<<'JS'
		await tell([{kind: 'order', id: 12}, {kind: 'product', id: 13}]);
		var other = fetched;
		window.pgRecordsChanged([{kind: 'product', id: 12}]); await tell([{kind: 'product', id: 12}]);
		var first = JSON.parse(JSON.stringify(out()));
		await tell([{kind: 'product', id: 12}]);
		console.log(JSON.stringify({other: other, first: first, second: out(), sent: sent, title: document.title}));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(0, $got['other'], 'another record asks for nothing');
	pg_assert_same(array('1.500,00', 'Mug', '1500,00', 'a'), $got['first']['values'], 'the box in the form the server writes it, the opened value with it, the page\'s own token kept');
	pg_assert_same(array('price'), $got['first']['put'], 'only what differs, by the field\'s own setter');
	pg_assert_same(1, $got['first']['fetched'], 'changes that follow one another are one reading');
	pg_assert_same(1, count($got['first']['said']), 'told once');
	pg_assert_same(array(), $got['first']['lines']);
	pg_assert_same(array('pg-record-followed'), $got['first']['heard'], 'the screen\'s own script hears it');
	pg_assert_same(1, count($got['second']['said']), 'the same change told again says nothing');
	pg_assert_same(array(), $got['second']['lines'], 'and the values taken do not count as typed');
	pg_assert_same('New', $got['title']);
	pg_assert_same(array('pg_records:/pinegrap', array(array('kind' => 'order', 'id' => 12, 'gone' => false), array('kind' => 'product', 'id' => 13, 'gone' => false))), $got['sent'][0], 'the other tabs hear kind and id, nothing else');
}

function test_open_screen_form_keeps_what_was_typed()
{
	$typed = open_screen_follows_form(<<<'JS'
		window.pgFormKeeper.saved(live);
		live.elements[1].value = 'Typed';
		await tell([{kind: 'product', id: 12}]); await tell([{kind: 'product', id: 12}]);
		console.log(JSON.stringify(out()));
JS
	);

	if ($typed === null) {
		return;
	}

	pg_assert_same(array('1.234,50', 'Typed', '1234,50', 'a'), $typed['values'], 'nothing is overwritten, the opened values neither: the save knows what was not touched');
	pg_assert_same(array(array('alert', 'This record has changed.', 3)), $typed['lines'], 'one line, with its button');
	pg_assert_same(array(0, array()), array($typed['fetched'], $typed['said']));

	$back = open_screen_follows_form(<<<'JS'
		window.pgFormKeeper.saved(live);
		live.elements[1].value = 'Typed'; await tell([{kind: 'product', id: 12}]);
		var bar = live.lines[0], gone = 0; bar.parentNode = {removeChild: function () { gone++; bar.isConnected = false; }};
		live.elements[1].value = 'Mug'; await tell([{kind: 'product', id: 12}]);
		console.log(JSON.stringify({gone: gone, values: out().values}));
JS
	);
	pg_assert_same(array(1, '1.500,00'), array($back['gone'], $back['values'][0]), 'what was typed is taken back: the next change is followed and the line goes');

	$meanwhile = open_screen_follows_form(<<<'JS'
		window.pgFormKeeper.saved(live);
		var send = window.fetch; window.fetch = function () { live.elements[1].value = 'Typed'; return send(); };
		await tell([{kind: 'product', id: 12}]);
		console.log(JSON.stringify(out()));
JS
	);
	pg_assert_same(array(array(), 1), array($meanwhile['put'], count($meanwhile['lines'])), 'typed while the page was read');

	$refused = open_screen_follows_form("window.pgRecordFollow.forms[0].typed = true; await tell([{kind: 'product', id: 12}]); console.log(JSON.stringify(out()));");
	pg_assert_same(array(array(), 1), array($refused['put'], count($refused['lines'])), 'a form drawn again after a refused save holds what was typed');
}

function test_open_screen_form_that_cannot_follow()
{
	$cases = array(
		'a row more' => "fresh.elements.push(new Field('extra', '1'));",
		'a row less' => "fresh.elements.splice(1, 1);",
		'other data for its scripts' => "fresh.scripts.push({textContent: 'rows = [1]', closest: function () { return null; }});",
		'a hidden value a script may keep' => "fresh.elements.push(new Field('rows', '0', {type: 'hidden'})); live.elements.push(new Field('rows', '6', {type: 'hidden'})); window.pgRecordFollow.forms[0].was = Object.assign(window.pgRecordFollow.forms[0].was, {'rows~1': {el: live.elements[4], name: 'rows', was: '6'}});",
		'no page' => 'fresh = null;',
	);

	foreach ($cases as $name => $change) {
		$got = open_screen_follows_form($change . " await tell([{kind: 'product', id: 12}]); console.log(JSON.stringify(out()));");

		if ($got === null) {
			return;
		}

		pg_assert_same(array('1.234,50', 'Mug', '1234,50', 'a'), array_slice($got['values'], 0, 4), $name . ': nothing is written, not in part either');
		pg_assert_same(1, count($got['lines']), $name . ': the line says so');
	}

	$got = open_screen_follows_form("window.refuse = 'price'; await tell([{kind: 'product', id: 12}]); console.log(JSON.stringify(out()));");
	pg_assert_same('1234,50', $got['values'][2], 'a field that would not take its value: the opened values stay');
	pg_assert_same(1, count($got['lines']));

	$got = open_screen_follows_form("var save = new Field('submit_save', 'Save', {type: 'submit', classList: {add: function () {}}}); live.elements.push(save); await tell([{kind: 'product', id: 12, gone: true}]); console.log(JSON.stringify(Object.assign(out(), {save: [save.disabled, save.hidden]})));");
	pg_assert_same(array(true, true), $got['save'], 'Save is not offered for a record that is gone');
	pg_assert_same(array(array('alert', 'This record was deleted or put in the Recycle Bin.', 2)), $got['lines'], 'a deleted record says so, with nothing to reload');
	pg_assert_same(0, $got['fetched']);
}

function test_open_screen_background_tab_waits()
{
	$got = open_screen_follows_form(<<<'JS'
		document.hidden = true; window.other.onmessage({data: [{kind: 'product', id: 12}, {kind: 'x"', id: 1}, null]}); await wait(260);
		var hidden = fetched;
		document.hidden = false; hears.visibilitychange[0](); await wait(260);
		console.log(JSON.stringify({hidden: hidden, shown: fetched, sent: sent.length, values: out().values}));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(0, 1, 0), array($got['hidden'], $got['shown'], $got['sent']), 'read once it is looked at, and not passed on again');
	pg_assert_same('1.500,00', $got['values'][0]);
}

function test_open_screen_only_new_decisions_are_told()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	$from = strpos($source, '    function told(before, after) {');
	$got = list_table_js_test_node(substr($source, $from, strpos($source, '    // The cards of a talk\'s lines', $from) - $from) . <<<'JS'
var heard = [], run = function (before, after) { heard = []; told(before, after); return heard; };
window.pgRecordsChanged = function (records) { heard.push(records.map(function (one) { return one.id; })); };
var card = function (id, status, record) { return {id: id, status: status, changed: record ? [{kind: 'product', id: record}] : undefined}; };
console.log(JSON.stringify({
	all: run([card(1, 'pending'), card(2, 'pending'), card(3, 'pending')], [card(1, 'applied', 11), card(2, 'applied', 12), card(3, 'failed')]),
	back: run([card(1, 'applied', 11)], [card(1, 'undone', 11)]),
	seen: run([card(1, 'applied', 11)], [card(1, 'applied', 11)]),
	came: run([], [card(4, 'applied', 14)])
}));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('all' => array(array(11, 12)), 'back' => array(array(11)), 'seen' => array(), 'came' => array(array(14))), $got,
		'Apply all is one telling, "Take it back" is told, a card known as applied is not told again, one that came applied is');
}

function test_open_screen_every_road_tells()
{
	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_same(5, substr_count($talk, 'cards.told('), 'Apply, Apply all, a leave, an answer applied as it came, a talk read again');
	pg_assert_contains('window.pgAssistantCards.told(', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js'), 'the Studio\'s own tab');
	pg_assert_contains('window.pgRecordsChanged(json.data.changed)', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'a channel\'s card');
	pg_assert_same(6, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), 'ws_action_changed(') - 1, 'apply, a bulk change\'s last slice, a job\'s Approve all, its undo, one undo, the step of a chain');
}
