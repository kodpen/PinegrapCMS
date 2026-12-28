<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Board tab's "Timeline" view: the pure parts of
 * assets/js/workspace_board_timeline.js run in Node (the scale's day and
 * week widths, the 8 px minimum bar, the rows grouped by column, the
 * "starts too early" rule, the phone list's weeks, a move's days, keys and
 * save), the links the board
 * puts on its cards (ws_channel_board_with_links()) and the third view in
 * the toolbar.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');

// Runs `$code` in Node with window.PGWsTimeline loaded as T; its `out`
// comes back decoded. Null when Node cannot run.
function workspace_board_timeline_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {};\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_timeline.js') . "\n"
		. "var T = window.PGWsTimeline, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pgtl');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_board_timeline_scale_widths()
{
	$out = workspace_board_timeline_node("out = [T.dayWidth('week'), T.dayWidth('month'), Math.round(T.dayWidth('quarter') * 7), T.dayWidth('nonsense'), T.scaleOf('year')];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(75, 30, 80, 30, 'month'), $out, 'a day is 75 px on Week, 30 on Month; a week 80 on Quarter; an unknown scale is Month');
}

function test_workspace_board_timeline_bar_box()
{
	$code = "var d = T.dayNumber('2026-11-25');\n"
		. "out = [T.barBox({ start: d, end: d + 3 }, d, 30), T.barBox({ start: d, end: d }, d, 80 / 7), T.MIN_BAR];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('left' => 2, 'width' => 116), $out[0], 'four days of 30 px: 2 px free at both ends');
	pg_assert_same(8, $out[1]['width'], 'a one-day bar on Quarter is drawn 8 px wide');
	pg_assert_same(8, $out[2], 'the minimum is 8 px');
}

function test_workspace_board_timeline_span_and_week()
{
	$code = "out = [T.span({ start_date: '2026-11-25', due_date: '2026-11-28' }), T.span({ due_date: '2026-11-30' }), T.span({ start_date: '2026-11-24', due_date: null }), T.span({ due_date: '0000-00-00' }),\n"
		. "T.weekStart(T.dayNumber('2026-11-26')) === T.dayNumber('2026-11-23'), T.weekStart(T.dayNumber('2026-11-23')) === T.dayNumber('2026-11-23'), T.weekStart(T.dayNumber('2026-11-29')) === T.dayNumber('2026-11-23')];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(false, $out[0]['one'], 'both dates: a bar');
	pg_assert_same(3, $out[0]['end'] - $out[0]['start'], 'from start to due');
	pg_assert_same(true, $out[1]['one'], 'a due date alone: a diamond');
	pg_assert_same($out[1]['start'], $out[1]['end'], 'on that day');
	pg_assert_same(true, $out[2]['one'], 'a start date alone: a diamond');
	pg_assert_same(null, $out[3], 'a 0000-00-00 date is none');
	pg_assert_same(array(true, true, true), array_slice($out, 4), 'a week starts on Monday, Sunday belongs to it');
}

function test_workspace_board_timeline_rows_by_column()
{
	$code = "var cols = [\n"
		. "  { key: 'todo', items: [{ id: 3, due_date: '2026-12-01' }, { id: 1, start_date: '2026-11-25', due_date: '2026-11-28' }, { id: 2 }] },\n"
		. "  { key: 'doing', items: [{ id: 5 }] },\n"
		. "  { key: 'waiting', items: [{ id: 6, start_date: '2026-11-20', due_date: '2026-11-30' }, { id: 4, start_date: '2026-11-20', due_date: '2026-11-22' }] }\n"
		. "];\n"
		. "var r = T.rows(cols);\n"
		. "out = { groups: r.groups.map(function (g) { return [g.column.key, g.rows.map(function (x) { return x.item.id; })]; }), undated: r.undated.map(function (x) { return [x.column.key, x.item.id]; }) };";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('todo', array(3, 1)), array('waiting', array(6, 4))), $out['groups'], 'a group a column with dated tasks, in the column\'s own order; a column without one is left out');
	pg_assert_same(array(array('todo', 2), array('doing', 5)), $out['undated'], 'the tasks without a date wait apart, in the columns\' order');
}

function test_workspace_board_timeline_starts_too_early()
{
	$code = "var by = {\n"
		. "  138: { id: 138, start_date: '2026-11-20', due_date: '2026-11-27' },\n"
		. "  150: { id: 150, due_date: '2026-11-30' }\n"
		. "};\n"
		. "out = [\n"
		. "  !!T.tooEarly({ start_date: '2026-11-24', due_date: '2026-12-01', blocked_by: [138] }, by),\n"
		. "  !!T.tooEarly({ start_date: '2026-11-27', due_date: '2026-12-01', blocked_by: [138] }, by),\n"
		. "  !!T.tooEarly({ start_date: '2026-11-28', due_date: '2026-12-01', blocked_by: [138] }, by),\n"
		. "  !!T.tooEarly({ start_date: '2026-11-24', due_date: '2026-12-01', blocked_by: [999] }, by),\n"
		. "  !!T.tooEarly({ due_date: '2026-11-30', blocked_by: [150] }, by),\n"
		. "  !!T.tooEarly({ blocked_by: [138] }, by)\n"
		. "];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, true, false), $out, 'starting on or before the due day of the task waited for is too early; a task not on the board or no date is not');
}

function test_workspace_board_timeline_phone_weeks()
{
	// Today Thursday 26 November 2026.
	$code = "var today = T.dayNumber('2026-11-26');\n"
		. "function e(id, s, d, open) { var item = { id: id, start_date: s, due_date: d, open: open !== false }; return { item: item, span: T.span(item) }; }\n"
		. "var w = T.weeks([e(1, '2026-11-25', '2026-11-28'), e(2, null, '2026-12-01'), e(3, '2026-11-14', '2026-11-24'), e(4, '2026-11-10', '2026-11-18', false), e(5, '2026-12-08', null), e(6, '2026-11-20', '2026-11-26')], today);\n"
		. "out = w.map(function (x) { return [x.kind, x.rows.map(function (r) { return r.item.id; })]; });";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('last', array(4)),
		array('this', array(3, 6, 1)),
		array('next', array(2)),
		array('', array(5)),
	), $out, 'by the week of the due date (the start without one); a late open task in this week, a finished one in its own; weeks in time order');
}

// "This week" of the phone list ends where the figure "Due this week" does:
// by the board's first_day, on the last day of the week too.
function test_workspace_board_timeline_phone_weeks_by_the_language()
{
	$code = "function e(id, d) { var item = { id: id, due_date: d, open: true }; return { item: item, span: T.span(item) }; }\n"
		. "function kinds(today, first) { return T.weeks([e(1, '2026-11-28'), e(2, '2026-11-29'), e(3, '2026-11-30')], T.dayNumber(today), first).map(function (x) { return [x.kind, x.rows.map(function (r) { return r.item.id; })]; }); }\n"
		. "out = [kinds('2026-11-28', 0), kinds('2026-11-28', 1), kinds('2026-11-29', 0), kinds('2026-11-29', 1), T.weekStart(T.dayNumber('2026-11-27'), 6) === T.dayNumber('2026-11-21')];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('this', array(1)), array('next', array(2, 3))), $out[0], 'a Saturday ends the week that starts on Sunday');
	pg_assert_same(array(array('this', array(1, 2)), array('next', array(3))), $out[1], 'and not the one that starts on Monday');
	pg_assert_same(array(array('this', array(1, 2, 3))), $out[2], 'on a Sunday the week has only begun; a late task stands in it');
	pg_assert_same(array(array('this', array(1, 2)), array('next', array(3))), $out[3], 'or it is its last day');
	pg_assert_same(true, $out[4], 'a week may start on Saturday');
	pg_assert_contains("'first_day' => pg_list_period_week_first_day(),", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php'), 'the board says the day');
	pg_assert_contains('weeks(entries, ctx.today, ctx.data.first_day)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_timeline.js'), 'the list reads it');
}

function test_workspace_board_timeline_links_on_cards()
{
	$columns = array(
		array('key' => 'todo', 'items' => array(array('id' => 1), array('id' => 2))),
		array('key' => 'doing', 'items' => array(array('id' => 3))),
	);
	$links = array(
		1 => array('blocked_by' => array(), 'blocks' => array(3)),
		2 => array('blocked_by' => array(77), 'blocks' => array()),
		3 => array('blocked_by' => array(1, 77), 'blocks' => array()),
	);
	$out = ws_channel_board_with_links($columns, $links);

	pg_assert_same(array(), $out[0]['items'][0]['blocked_by'], 'a task waiting for nothing');
	pg_assert_same(array(), $out[0]['items'][1]['blocked_by'], 'a task waited for that is not on the board draws no arrow');
	pg_assert_same(array(1), $out[1]['items'][0]['blocked_by'], 'only the tasks on the board are kept');

	$card = ws_channel_board_task_card(array('id' => 9, 'number' => 'T-9', 'title' => 'x', 'status' => 'todo', 'status_label' => 'To do', 'priority' => 'normal', 'open' => true, 'start_date' => '2026-11-25', 'due_date' => '2026-11-28'), '2026-11-26', array());

	pg_assert_same('2026-11-25', $card['start_date'], 'the card carries its start date for the bar');
}

function test_workspace_board_timeline_toolbar()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace_board_channel.txt');
	$strings = ws_channel_board_js_strings();

	pg_assert_true(strpos($js, "['timeline', t('cb_view_timeline')]") !== false, 'the Segmented control holds a third view');
	pg_assert_true(strpos($js, "VIEWS = ['board', 'list', 'timeline']") !== false, 'the kept view may be Timeline');
	pg_assert_true(strpos($js, "SCALE_KEY = 'ws-board-scale'") !== false, 'the scale is kept per browser');
	pg_assert_true(strpos($list, "workspace_board_timeline.js\nassets/js/workspace_board_channel.js") !== false, 'the timeline script is bundled before the board');

	foreach (array('cb_view_timeline', 'cb_tl_scale_week', 'cb_tl_scale_month', 'cb_tl_scale_quarter', 'cb_tl_no_date', 'cb_tl_empty', 'cb_tl_early', 'cb_tl_week_this') as $key) {
		pg_assert_true(isset($strings[$key]), 'the board has the word ' . $key);
	}
}

function test_workspace_board_timeline_drag_snaps_to_days()
{
	$out = workspace_board_timeline_node("out = [T.snapDays(0, 30), T.snapDays(14, 30), T.snapDays(16, 30), T.snapDays(-16, 30), T.snapDays(-14, 30), T.snapDays(160, 80 / 7), T.snapDays(151, 75)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, 0, 1, -1, 0, 14, 2), $out, 'a drag moves by whole days: half a day or more is a day, on each scale');
}

function test_workspace_board_timeline_moved_days()
{
	$code = "var d = { start: 10, end: 13, one: false }, one = { start: 20, end: 20, one: true };\n"
		. "out = [T.moved(d, 'bar', 2), T.moved(d, 'end', 2), T.moved(d, 'start', -1), T.moved(d, 'end', -9), T.moved(d, 'start', 9), T.moved(one, 'end', -3), T.moved(one, 'bar', 1)];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('start' => 12, 'end' => 15, 'one' => false), $out[0], 'the bar moves both dates and keeps its length');
	pg_assert_same(array('start' => 10, 'end' => 15, 'one' => false), $out[1], 'a pulled end changes the due date only');
	pg_assert_same(array('start' => 9, 'end' => 13, 'one' => false), $out[2], 'a pulled start changes the start date only');
	pg_assert_same(array('start' => 10, 'end' => 10, 'one' => false), $out[3], 'the due date never passes the start: the bar stays a day long');
	pg_assert_same(array('start' => 13, 'end' => 13, 'one' => false), $out[4], 'the start never passes the due date');
	pg_assert_same(array('start' => 17, 'end' => 17, 'one' => true), $out[5], 'a diamond moves its one date whatever is pulled');
	pg_assert_same(array('start' => 21, 'end' => 21, 'one' => true), $out[6], 'a diamond moves a day');
}

function test_workspace_board_timeline_keys()
{
	$out = workspace_board_timeline_node("out = [T.keyMove('ArrowLeft', false, false), T.keyMove('ArrowRight', true, false), T.keyMove('ArrowLeft', false, true), T.keyMove('ArrowRight', true, true), T.keyMove('ArrowUp', false, false), T.keyMove('Enter', false, false)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('mode' => 'bar', 'delta' => -1), $out[0], 'Left moves the bar a day back');
	pg_assert_same(array('mode' => 'end', 'delta' => 1), $out[1], 'Shift moves the due date');
	pg_assert_same(array('mode' => 'start', 'delta' => -1), $out[2], 'Alt moves the start date');
	pg_assert_same('end', $out[3]['mode'], 'Shift wins over Alt');
	pg_assert_same(null, $out[4], 'Up moves nothing');
	pg_assert_same(null, $out[5], 'Enter is not a move');
}

function test_workspace_board_timeline_may_move()
{
	$out = workspace_board_timeline_node("out = [T.mayMove({ id: 1, kind: 'task', can_edit: true }), T.mayMove({ id: 1, can_edit: true }), T.mayMove({ id: 1, kind: 'task', can_edit: false }), T.mayMove({ id: 1, kind: 'task' }), T.mayMove({ id: 1, kind: 'row', can_edit: true }), T.mayMove(null)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, false, false), $out, 'only who may change the task gets grips, a drag and the keys');
}

function test_workspace_board_timeline_move_request()
{
	$code = "var bar = { id: 7, start_date: '2026-11-25', due_date: '2026-11-28' }, d = T.span(bar);\n"
		. "var due = { id: 8, due_date: '2026-11-30', series_latest: true }, dd = T.span(due);\n"
		. "var start = { id: 9, start_date: '2026-11-24', due_date: '0000-00-00' }, sd = T.span(start);\n"
		. "out = [T.moveRequest(bar, d, 'bar', T.moved(d, 'bar', 2)), T.moveRequest(bar, d, 'end', T.moved(d, 'end', 2)), T.moveRequest(bar, d, 'start', T.moved(d, 'start', -1)),"
		. " T.moveRequest(due, dd, 'bar', T.moved(dd, 'bar', -1)), T.moveRequest(start, sd, 'bar', T.moved(sd, 'bar', 3)), T.moveRequest(bar, d, 'bar', T.moved(d, 'bar', 0)),"
		. " T.moveRequest(bar, d, 'end', T.moved(d, 'end', -9)), T.dayDate(T.dayNumber('2026-12-31') + 1)];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('action' => 'ws_task_move', 'series' => false, 'data' => array('task_id' => 7, 'date' => '2026-11-30')), $out[0], 'the bar moved: the new due date through ws_task_move, which moves the start the same days');
	pg_assert_same(array('action' => 'ws_task_save', 'series' => false, 'data' => array('task_id' => 7, 'due_date' => '2026-11-30')), $out[1], 'the end pulled: the due date through the task update');
	pg_assert_same(array('action' => 'ws_task_save', 'series' => false, 'data' => array('task_id' => 7, 'start_date' => '2026-11-24')), $out[2], 'the start pulled: the start date through the task update');
	pg_assert_same(array('action' => 'ws_task_move', 'series' => true, 'data' => array('task_id' => 8, 'date' => '2026-11-29')), $out[3], 'a diamond of a due date moves as the board moves it, the newest copy asking about the others');
	pg_assert_same(array('action' => 'ws_task_save', 'series' => false, 'data' => array('task_id' => 9, 'start_date' => '2026-11-27')), $out[4], 'a diamond of a lone start moves the start: ws_task_move would clear it');
	pg_assert_same(null, $out[5], 'dropped where it was: nothing is saved');
	pg_assert_same(array('action' => 'ws_task_save', 'series' => false, 'data' => array('task_id' => 7, 'due_date' => '2026-11-25')), $out[6], 'an end pulled past the other stops on the start day');
	pg_assert_same('2027-01-01', $out[7], 'a day number back to Y-m-d');
}

function test_workspace_board_timeline_moving_wired()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$kit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$strings = ws_channel_board_js_strings();

	pg_assert_true(preg_match('/k\.moveTask\(request\.data, false, function \(\) \{\s*saved\(\);\s*reload\(\);\s*\}, request\.action, null, putBack\);/', $js) === 1, 'a moved bar is saved by the board\'s move, with its clash question, and goes back when not saved');
	pg_assert_true(strpos($kit, 'function moveTask(move, force, onDone, action, notice, onOff) {') !== false, 'the move tells when nothing was saved');

	foreach (array('cb_tl_start', 'cb_tl_keys', 'cb_tl_keys_one', 'cb_tl_keys_row', 'cb_tl_lifted') as $key) {
		pg_assert_true(isset($strings[$key]), 'the board has the word ' . $key);
	}
}

// A small DOM for the drawing parts: elements with classes, styles,
// attributes, children and listeners; fire() calls a listener.
function workspace_board_timeline_fake_dom()
{
	return "function El(tag, cls, text) { this.tag = tag; this.className = cls || ''; this.textContent = text || ''; this.style = {}; this.attrs = {}; this.children = []; this.on = {}; var self = this;\n"
		. "  this.classList = { add: function (c) { if (!self.classList.contains(c)) { self.className = (self.className + ' ' + c).trim(); } }, remove: function (c) { self.className = self.className.split(' ').filter(function (x) { return x !== c; }).join(' '); }, contains: function (c) { return self.className.split(' ').indexOf(c) !== -1; }, toggle: function () {} }; }\n"
		. "El.prototype.appendChild = function (c) { this.children.push(c); c.parent = this; return c; };\n"
		. "El.prototype.insertBefore = function (c) { this.children.unshift(c); c.parent = this; return c; };\n"
		. "El.prototype.remove = function () { if (this.parent) { var i = this.parent.children.indexOf(this); if (i >= 0) { this.parent.children.splice(i, 1); } } };\n"
		. "El.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };\n"
		. "El.prototype.getAttribute = function (k) { return this.attrs.hasOwnProperty(k) ? this.attrs[k] : null; };\n"
		. "El.prototype.hasAttribute = function (k) { return this.attrs.hasOwnProperty(k); };\n"
		. "El.prototype.removeAttribute = function (k) { delete this.attrs[k]; };\n"
		. "El.prototype.addEventListener = function (n, f) { (this.on[n] = this.on[n] || []).push(f); };\n"
		. "El.prototype.fire = function (n, e) { e = e || {}; e.preventDefault = function () {}; e.target = e.target || this; (this.on[n] || []).forEach(function (f) { f(e); }); };\n"
		. "El.prototype.setPointerCapture = function () {};\n"
		. "El.prototype.focus = function () { document.activeElement = this; };\n"
		. "El.prototype.find = function (cls) { var out = []; (function walk(n) { n.children.forEach(function (c) { if (c.classList && c.classList.contains(cls)) { out.push(c); } if (c.children) { walk(c); } }); }(this)); return out; };\n"
		. "var document = { activeElement: null, addEventListener: function () {}, removeEventListener: function () {}, createTextNode: function (t) { return { text: t, children: [] }; } };\n"
		. "window.setTimeout = function () { return 0; }; window.clearTimeout = function () {};\n"
		. "var k = { el: function (tag, cls, text) { return new El(tag, cls, text); }, icon: function (name) { return new El('i', 'bi ' + name); } };\n"
		. "var fmt = { format: function (d) { return d.toISOString().slice(0, 10); } };\n"
		. "var ctx = { k: k, t: function (key, a) { return key + (a === undefined ? '' : ':' + a); }, fmt: { short: fmt }, byId: {}, state: T.freshState(), live: new El('div'), open: function () {}, still: function () {}, today: Date.parse('2026-12-14T00:00:00Z') / 86400000 };";
}

function test_workspace_board_timeline_move_waits_for_its_save()
{
	$code = workspace_board_timeline_fake_dom() . "\n"
		. "var item = { id: 5, kind: 'task', can_edit: true, start_date: '2026-12-14', due_date: '2026-12-15', title: 'x' };\n"
		. "var row = { item: item, span: T.span(item), column: { title: 'To do' } };\n"
		. "var sent = []; ctx.move = function (request) { sent.push(request.data.date); };\n"
		. "var bar = new El('span', 'ws-btl-bar'), lane = new El('div'), root = new El('div');\n"
		. "lane.appendChild(bar); bar.focus();\n"
		. "T.steer(ctx, root, lane, { row: row, bar: bar, box: { left: 0, width: 56 } }, row.span.start - 10, 30);\n"
		. "['ArrowRight', 'ArrowRight', 'ArrowRight', 'Enter', 'ArrowRight', 'Enter'].forEach(function (key) { bar.fire('keydown', { key: key }); });\n"
		. "out = sent;";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('2026-12-18'), $out, 'a key pressed while the move is being saved sends no second move from the old dates');
}

function test_workspace_board_timeline_short_bar_keeps_its_width()
{
	$code = workspace_board_timeline_fake_dom() . "\n"
		. "function mark(start, due, w) { var item = { id: 1, kind: 'task', can_edit: true, status: 'todo', start_date: start, due_date: due, title: 'x' }; var row = { item: item, span: T.span(item), column: { title: 'To do' } }; var bar = T.barNode(ctx, row, row.span.start, w).bar; return [bar.style.width, bar.classList.contains('has-title'), bar.find('ws-btl-grip').length]; }\n"
		. "out = [mark('2026-12-16', '2026-12-16', 80 / 7), mark('2026-12-14', '2026-12-15', 30), mark('2026-12-01', '2026-12-10', 30)];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('8px', false, 0), $out[0], 'a day on Quarter: an 8 px bar with no title inside and no grips covering its body');
	pg_assert_same(array('56px', false, 2), $out[1], 'two days on Month: the title stays after the bar, the grips fit');
	pg_assert_same(array('296px', true, 2), $out[2], 'a long bar holds its title and its grips');

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_true(preg_match('/\.ws-btl-bar \{[^}]*padding: 0;/', $css) === 1, 'a bar has no side padding, which would widen a short bar past its days');
	pg_assert_true(strpos($css, ".ws-btl-bar.is-movable.has-title {\n  padding: 0 16px;") !== false, 'the padding is for a title inside the bar');
}

function test_workspace_board_timeline_no_date_folds_in_the_empty_view()
{
	$code = "var s = T.freshState();\n"
		. "var first = [T.noDateShown(s, true), T.noDateShown(s, false)];\n"
		. "s.noDateOpen = !T.noDateShown(s, true);\n"
		. "out = first.concat([T.noDateShown(s, true)]);";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, false), $out, '"No date" is open at first in the empty view, closed beside the grid, and its fold closes it in the empty view too');
}

function test_workspace_board_timeline_same_day_reads_one_date()
{
	$code = workspace_board_timeline_fake_dom() . "\n"
		. "function text(start, due) { var item = { start_date: start, due_date: due }; return T.daysText(ctx, item, T.span(item)); }\n"
		. "out = [text('2026-12-16', '2026-12-16'), text('2026-12-14', '2026-12-15'), text(null, '2026-12-13'), text('2026-12-18', null)];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same('cb_tl_due:2026-12-16', $out[0], 'a task starting the day it is due reads its due day once, not "16 Dec – 16 Dec"');
	pg_assert_same('2026-12-14 – 2026-12-15', $out[1], 'two days read as a span');
	pg_assert_same('cb_tl_due:2026-12-13', $out[2], 'a lone due date reads "Due"');
	pg_assert_same('2026-12-18', $out[3], 'a lone start date reads its day');
}

// A day of another year than the reader's says its year; a span inside one
// year says it once, at the place the language puts it.
function test_workspace_board_timeline_another_year_says_its_year()
{
	$code = workspace_board_timeline_fake_dom() . "\n"
		. "function at(date) { return Date.parse(date + 'T00:00:00Z') / 86400000; }\n"
		. "function words(lang, today, start, end) { document.documentElement = { getAttribute: function () { return lang; } };\n"
		. "  var c = { today: at(today), t: ctx.t, fmt: { short: new Intl.DateTimeFormat(lang, { day: 'numeric', month: 'short', timeZone: 'UTC' }) } };\n"
		. "  return end ? T.spanText(c, at(start), at(end)) : T.dayText(c, at(start)); }\n"
		. "out = {\n"
		. "  now: words('en-GB', '2026-12-28', '2026-12-21', '2026-12-27'),\n"
		. "  turn: words('en-GB', '2026-12-28', '2026-12-28', '2027-01-03'),\n"
		. "  next: words('en-GB', '2026-12-28', '2027-01-25', '2027-02-07'),\n"
		. "  back: words('en-GB', '2027-01-02', '2026-12-28', '2027-01-03'),\n"
		. "  past: words('en-GB', '2027-01-02', '2026-11-23', '2026-12-06'),\n"
		. "  tr: words('tr', '2026-12-28', '2026-12-28', '2027-01-03'),\n"
		. "  us: words('en', '2026-12-28', '2026-12-28', '2027-01-03'),\n"
		. "  de: words('de', '2026-12-28', '2026-12-28', '2027-01-03'),\n"
		. "  day: words('en-GB', '2026-12-28', '2027-01-15'),\n"
		. "  dayTr: words('tr', '2026-12-28', '2027-01-15'),\n"
		. "  dayNow: words('en-GB', '2026-12-28', '2026-12-31')\n"
		. "};";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'now' => '21 Dec – 27 Dec',
		'turn' => '28 Dec 2026 – 3 Jan 2027',
		'next' => '25 Jan – 7 Feb 2027',
		'back' => '28 Dec 2026 – 3 Jan 2027',
		'past' => '23 Nov – 6 Dec 2026',
		'tr' => '28 Ara 2026 – 3 Oca 2027',
		'us' => 'Dec 28, 2026 – Jan 3, 2027',
		'de' => '28. Dez. 2026 – 3. Jan. 2027',
		'day' => '15 Jan 2027',
		'dayTr' => '15 Oca 2027',
		'dayNow' => '31 Dec',
	), $out);
}

// The week's head and the line under a task's title on the phone, a mark's
// card and the pill of a moving end all write their days with those two.
function test_workspace_board_timeline_every_day_written_may_say_its_year()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_timeline.js');

	pg_assert_contains('var dates = spanText(ctx, week.start, week.start + 6);', $js, 'the head of a week');
	pg_assert_same(1, substr_count($js, 'ctx.fmt.short'), 'a day is written by dayText(), or in a span of this year');
}

function test_workspace_board_timeline_first_pixels_decide()
{
	$out = workspace_board_timeline_node("out = [T.dragWay(3, 3, false, true), T.dragWay(2, -5, false, true), T.dragWay(6, 5, false, true), T.dragWay(5, 5, false, true), T.dragWay(1, 9, true, true), T.dragWay(-6, 9, true, true), T.dragWay(1, 9, false, false), T.dragWay(5, 9, false, false)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('', 'row', 'days', 'days'), array_slice($out, 0, 4), 'a press; up or down takes the row; sideways, and as much of both, moves the dates');
	pg_assert_same(array('', 'days'), array_slice($out, 4, 2), 'an end held moves sideways only');
	pg_assert_same(array('', 'days'), array_slice($out, 6), 'where the row may not be moved');
}

// Two groups of 3 and 2 rows with a folded one between: rows 40 px, heads 36.
function workspace_board_timeline_groups()
{
	return "var g = [{ top: 36, count: 3, folded: false }, { top: 192, count: 4, folded: true }, { top: 228, count: 2, folded: false }];\n";
}

function test_workspace_board_timeline_where_a_row_lands()
{
	$out = workspace_board_timeline_node(workspace_board_timeline_groups()
		. "out = [-50, 50, 60, 155, 190, 211, 240, 999].map(function (y) { var s = T.rowSpot(g, y); return [s.group, s.index]; });");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(0, 0), array(0, 0), array(0, 1), array(0, 3)), array_slice($out, 0, 4), 'between the nearest two rows, first above them all');
	pg_assert_same(array(0, 3), $out[4], 'a folded group takes nothing');
	pg_assert_same(array(array(2, 0), array(2, 0), array(2, 2)), array_slice($out, 5), 'from the half of the next head on, the next group; last under them all');
}

function test_workspace_board_timeline_keys_choose_the_place()
{
	$out = workspace_board_timeline_node(workspace_board_timeline_groups()
		. "function walk(step, spot) { var seen = []; while (spot) { seen.push([spot.group, T.spotPlace(spot, 0, 1)]); spot = T.nextSpot(g, 0, 1, spot, step); } return seen; }\n"
		. "out = [walk(1, { group: 0, index: 1 }), walk(-1, { group: 2, index: 2 })];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(0, 1), array(0, 2), array(2, 0), array(2, 1), array(2, 2)), $out[0], 'down: each place once, then the next open group\'s');
	pg_assert_same(array(array(2, 2), array(2, 1), array(2, 0), array(0, 2), array(0, 1), array(0, 0)), $out[1], 'and up again to the first');
}

function test_workspace_board_timeline_drop_sends_its_neighbours()
{
	// Cards 9 and 8 have no date: the Timeline does not draw them.
	$out = workspace_board_timeline_node("var items = [{ id: 9 }, { id: 1 }, { id: 8 }, { id: 2 }, { id: 3 }], ids = [1, 2, 3];\n"
		. "out = [T.dropBetween(items, ids, 3, 1), T.dropBetween(items, ids, 3, 0), T.dropBetween(items, ids, 1, 2), T.dropBetween(items, ids, 2, 1), T.dropBetween(items, ids, 7, 0), T.dropBetween(items, ids, 7, 3)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('after' => 1, 'before' => 8), $out[0], 'directly under the row above it, over the card without a date');
	pg_assert_same(array('after' => 9, 'before' => 1), $out[1], 'the first row: directly over the row below it');
	pg_assert_same(array('after' => 3, 'before' => 0), $out[2], 'the last one');
	pg_assert_same(null, $out[3], 'where it stands already nothing is sent');
	pg_assert_same(array('after' => 9, 'before' => 1), $out[4], 'a row of another group');
	pg_assert_same(array('after' => 3, 'before' => 0), $out[5]);
}

// A small board drawn by hand: task 1 and 2 in "To do", 3 in "Doing". The
// row of the task named is moved with keys or the pointer; what the board is
// asked to save comes back, and whether it was drawn as before.
function workspace_board_timeline_carry($item, $does, $place = true)
{
	return workspace_board_timeline_node(workspace_board_timeline_fake_dom() . "
document.addEventListener = function () {};
var rect = function () { return { top: 0 }; };
El.prototype.getBoundingClientRect = rect; El.prototype.scrollIntoView = function () {};
El.prototype.closest = function () { return this.grip ? this : null; };
var card = function (id, can) { return { id: id, kind: 'task', can_edit: can, start_date: '2026-12-14', due_date: '2026-12-15', title: 't' + id }; };
var cols = [{ title: 'To do', items: [card(1, true), card(2, true), { id: 8 }] }, { title: 'Doing', items: [card(3, false)] }];
var sent = [], dates = [], held = [];
ctx.data = { columns: cols }; ctx.body = new El('div'); ctx.frame = new El('div');
ctx.groups = [{ column: cols[0], top: 36, count: 2, folded: false, ids: [1, 2] }, { column: cols[1], top: 152, count: 1, folded: false, ids: [3] }];
ctx.hold = function (item) { held.push(item ? item.id : 0); }; ctx.near = function () {};
ctx.move = function (request) { dates.push(request.data.date); };
ctx.place = " . ($place ? "function (item, from, to, after, before) { sent.push([item.id, from, to, after, before]); }" : 'null') . ";
var at = { 1: [0, 0, 36], 2: [0, 1, 76], 3: [1, 0, 152] }[" . (int) $item . "], item = cols[at[0]].items[at[1]];
var bar = new El('span', 'ws-btl-bar'), lane = new El('div'), root = new El('div'), pane = new El('button');
lane.appendChild(bar); bar.focus();
T.steer(ctx, root, lane, { row: { item: item, span: T.span(item), column: cols[at[0]] }, bar: bar, pane: pane, lane: lane, group: at[0], top: at[2], box: { left: 0, width: 56 } }, 0, 30);
var keys = function () { Array.prototype.forEach.call(arguments, function (key) { bar.fire('keydown', { key: key, stopPropagation: function () {} }); }); };
var drag = function (dx, dy) { bar.fire('pointerdown', { button: 0, clientX: 100, clientY: 100, type: 'pointerdown' }); bar.fire('pointermove', { clientX: 100 + dx, clientY: 100 + dy }); bar.fire('pointerup', { clientX: 100 + dx, clientY: 100 + dy, type: 'pointerup' }); };
" . $does . "
out = { sent: sent, dates: dates, held: held, live: ctx.live.textContent, said: ctx.state.said || '', moved: pane.style.transform || '', lines: ctx.frame.children.length };");
}

function test_workspace_board_timeline_row_moved_by_the_pointer()
{
	$down = workspace_board_timeline_carry(1, 'drag(3, 45);');

	if ($down === null) {
		return;
	}

	pg_assert_same(array(array(1, 0, 0, 2, 8)), $down['sent'], 'under the row it was over, the card without a date below it');
	pg_assert_same(array(), $down['dates'], 'no date changes');
	pg_assert_same(array('', 0), array($down['moved'], $down['lines']), 'nothing is left of the drag');
	pg_assert_same(array(array(1, 0, 1, 3, 0)), workspace_board_timeline_carry(1, 'drag(0, 150);')['sent'], 'among another group\'s rows it takes that column');

	$side = workspace_board_timeline_carry(1, 'drag(60, 45);');
	pg_assert_same(array(array(), array('2026-12-17')), array($side['sent'], $side['dates']), 'mostly sideways moves the dates alone');

	$still = workspace_board_timeline_carry(1, 'drag(1, 8);');
	pg_assert_same(array(array(), array(1, 0)), array($still['sent'], $still['held']), 'let go where it stands: nothing is saved');
}

function test_workspace_board_timeline_row_moved_by_the_keys()
{
	$put = workspace_board_timeline_carry(1, "keys(' ', 'ArrowDown', 'ArrowLeft', 'Enter');");

	if ($put === null) {
		return;
	}

	pg_assert_same(array(array(1, 0, 0, 2, 8)), $put['sent'], 'Space, Down, Enter; Left does nothing to a row held');
	pg_assert_same(array(), $put['dates']);
	pg_assert_same('cb_dropped:To do', $put['said']);

	pg_assert_contains('cb_place_at:2', workspace_board_timeline_carry(1, "keys(' ', 'ArrowDown');")['live'], 'the place is said');

	$back = workspace_board_timeline_carry(1, "keys(' ', 'ArrowDown', 'Escape');");
	pg_assert_same(array(array(), array(1, 0), 'cb_cancel_move'), array($back['sent'], $back['held'], $back['live']), 'Esc puts it back');
	pg_assert_same(array('2026-12-16'), workspace_board_timeline_carry(1, "keys('ArrowRight', 'Enter');")['dates'], 'Right still moves the dates');
}

function test_workspace_board_timeline_row_moved_by_whom()
{
	$reader = workspace_board_timeline_carry(3, "drag(0, -90); keys(' ', 'ArrowUp', 'Enter');");

	if ($reader === null) {
		return;
	}

	pg_assert_same(array(array(), array()), array($reader['sent'], $reader['held']), 'who may not change the task');
	pg_assert_same(array(array(), array()), array_values(array_intersect_key(workspace_board_timeline_carry(1, "drag(0, 45); keys('ArrowUp');", false), array('sent' => 1, 'held' => 1))), 'a board that keeps no place');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	pg_assert_contains('place: placing(self) ? function (item, from, to, after, before) {', $js, 'the answer\'s can_place, as on the Board');
	pg_assert_contains('place(self, item, from, to, after, before);', $js, 'the save a Board drop makes');
}
