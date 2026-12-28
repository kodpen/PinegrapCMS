<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Moving a task on the Board tab's "Timeline" while something else happens:
 * the board read again, a second finger, Esc with the button still down,
 * the reader gone on to another field, a key held down.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_board_timeline_test.php');

function test_workspace_board_timeline_dates_in_hand_hold_the_board()
{
	$log = 'var log = []; ctx.still = function (item) { log.push(item ? "held" : "free"); }; ctx.move = function () { log.push("saved"); }; ctx.state.said = "";';
	$run = function ($does) use ($log) {
		$out = workspace_board_timeline_carry(1, $log . $does . ' ctx.state.said = log.join(" ");');

		return ($out === null) ? null : $out['said'];
	};
	$drag = $run('drag(60, 0);');

	if ($drag === null) {
		return;
	}

	pg_assert_same('held saved free', $drag, 'a bar dragged keeps the board from being drawn anew until it is let go');
	pg_assert_same('held free', $run('drag(9, 0);'), 'let go on its own day');
	pg_assert_same('held saved free', $run("keys('ArrowRight', 'ArrowRight', 'Enter');"), 'the keys hold it from the first one to the save');
	pg_assert_same('held free', $run("keys('ArrowRight', 'Escape');"), 'Esc lets it go');
	pg_assert_same('', $run('drag(1, 1);'), 'a click holds nothing');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	pg_assert_same(1, preg_match('/still: function \(item\) \{\s*self\.drag = item \? \{ item: item \} : null;\s*if \(!item\) \{\s*released\(self\);/', $js), 'what is read meanwhile waits, as for a card in hand');
}

function test_workspace_board_timeline_a_save_outlives_a_new_drawing()
{
	// The bar is moved a day; while the save is on its way the same task is
	// drawn again from the dates read before it, and moved once more.
	$out = workspace_board_timeline_node(workspace_board_timeline_fake_dom() . "
var sent = [], undo = null, saved = null, drawn = 0;
ctx.move = function (request, putBack, done) { sent.push(request.data.date); undo = putBack; saved = done; };
ctx.again = function () { drawn++; };
function put() {
	var item = { id: 5, kind: 'task', can_edit: true, start_date: '2026-12-14', due_date: '2026-12-15', title: 'x' };
	var row = T.savingRow(ctx.state, { item: item, span: T.span(item), column: { title: 'To do' } });
	var bar = new El('span', 'ws-btl-bar'), lane = new El('div'), root = new El('div');
	lane.appendChild(bar); bar.isConnected = true;
	T.steer(ctx, root, lane, { row: row, bar: bar, box: { left: 0, width: 56 } }, row.span.start - 10, 30);
	return { bar: bar, end: T.dayDate(row.span.end) };
}
function press(mark) { mark.bar.fire('keydown', { key: 'ArrowRight' }); mark.bar.fire('blur'); }
var first = put(); press(first); first.bar.isConnected = false;
var second = put(); press(second);
out = { shown: second.end, sent: sent.slice() };
undo(); out.refused = put().end; out.drawn = drawn;
var third = put(); press(third); saved(); out.told = put().end; T.settle(ctx.state); out.read = put().end;");

	if ($out === null) {
		return;
	}

	pg_assert_same('2026-12-16', $out['shown'], 'drawn again while it is saved, the bar stands on its new days');
	pg_assert_same(array('2026-12-16'), $out['sent'], 'and takes no second move, counted from the old ones');
	pg_assert_same(array('2026-12-15', 1), array($out['refused'], $out['drawn']), 'refused, the task is drawn on its old days again');
	pg_assert_same(array('2026-12-16', '2026-12-15'), array($out['told'], $out['read']), 'saved, the new days stand until the board is read again');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	pg_assert_contains('window.PGWsTimeline.settle(self.timeline);', $js, 'a new reading holds what was saved before it was asked');
}

function test_workspace_board_timeline_a_second_finger_moves_nothing()
{
	$out = workspace_board_timeline_carry(1, "
bar.fire('pointerdown', { button: 0, clientX: 100, clientY: 100, pointerId: 1, isPrimary: true });
bar.fire('pointermove', { clientX: 160, clientY: 100, pointerId: 1 });
bar.fire('pointerdown', { button: 0, clientX: 300, clientY: 100, pointerId: 2, isPrimary: false });
bar.fire('pointermove', { clientX: 160, clientY: 100, pointerId: 1 });
bar.fire('pointermove', { clientX: 330, clientY: 100, pointerId: 2 });
bar.fire('pointerup', { clientX: 330, clientY: 100, pointerId: 2, type: 'pointerup' });
bar.fire('pointerup', { clientX: 160, clientY: 100, pointerId: 1, type: 'pointerup' });");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('2026-12-17'), $out['dates'], 'the day under the finger that took the bar is saved, not one counted from the second finger');
}

function test_workspace_board_timeline_esc_then_letting_go_opens_nothing()
{
	// The browser sends a click once the button comes up, however long after Esc.
	$code = "var esc = null, opened = 0, later = [];
document.addEventListener = function (name, listener) { esc = (name === 'keydown') ? listener : esc; };
window.setTimeout = function (run) { later.push(run); return later.length; };
var tick = function () { later.splice(0).forEach(function (run) { run(); }); };
ctx.open = function () { opened++; };
var node = NODE;
node.fire('pointerdown', { button: 0, clientX: 100, clientY: 100, pointerId: 1, pointerType: 'mouse' });
node.fire('pointermove', { clientX: 100 + DX, clientY: 100 + DY, pointerId: 1 });
esc({ key: 'Escape', preventDefault: function () {}, stopPropagation: function () {} }); tick();
var marked = node.hasAttribute('data-moved');
node.fire('pointerup', { clientX: 160, clientY: 100, pointerId: 1, type: 'pointerup' });
var atUp = node.hasAttribute('data-moved'); tick();
ctx.state.said = [marked, atUp, node.hasAttribute('data-moved')].join();";
	$ways = array(
		'the dates' => array('bar', 60, 0),
		'the row'   => array('bar', 0, 45),
		'the title' => array('(T.carryByTitle(ctx, root, { row: { item: item, span: T.span(item), column: cols[0] }, bar: bar, pane: pane, lane: lane, group: 0, top: 36 }), pane)', 0, 45),
	);

	foreach ($ways as $name => $way) {
		$out = workspace_board_timeline_carry(1, str_replace(array('NODE', 'DX', 'DY'), $way, $code));

		if ($out === null) {
			return;
		}

		pg_assert_same('true,true,false', $out['said'], $name . ' put back with Esc: the click of the button coming up is kept from opening the task, the next one is not');
		pg_assert_same(array(array(), array()), array($out['sent'], $out['dates']), $name . ': nothing is saved');
	}
}

function test_workspace_board_timeline_focus_stays_where_the_reader_is()
{
	// Who holds the focus as the board is drawn: [the bar the keys moved,
	// a bar, somewhere else on the page], and which bar has it after.
	$out = workspace_board_timeline_node("out = [T.focusAfter(5, 0, false), T.focusAfter(5, 7, false), T.focusAfter(5, 0, true), T.focusAfter(0, 7, false), T.focusAfter(0, 0, false)];");

	if ($out === null) {
		return;
	}

	pg_assert_same(5, $out[0], 'the bar the keys moved keeps the focus');
	pg_assert_same(7, $out[1], 'the reader went on to another bar');
	pg_assert_same(0, $out[2], 'or to the search, a field, the task drawer');
	pg_assert_same(array(7, 0), array_slice($out, 3));

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	pg_assert_contains('window.PGWsTimeline.focusAfter(self.timeline.focusId, hadBar, elsewhere)', $js, 'asked before each drawing');
}

function test_workspace_board_timeline_a_part_keeps_the_focus_when_drawn_again()
{
	$out = workspace_board_timeline_node(workspace_board_timeline_fake_dom() . "
El.prototype.contains = function (n) { for (; n; n = n.parent) { if (n === this) { return true; } } return false; };
El.prototype.removeChild = function (c) { if (c.contains(document.activeElement)) { document.activeElement = document.body; } c.remove(); };
Object.defineProperty(El.prototype, 'firstChild', { get: function () { return this.children[0]; } });
Object.defineProperty(El.prototype, 'parentNode', { get: function () { return this.parent; } });
El.prototype.querySelectorAll = function () { var out = []; (function walk(n) { (n.children || []).forEach(function (c) { if (c.hasAttribute && c.hasAttribute('data-ws-btl-part')) { out.push(c); } walk(c); }); }(this)); return out; };
document.body = new El('body'); document.documentElement = new El('html');
window.matchMedia = function () { return { matches: true }; };
k.button = function (cls, text) { return new El('button', cls, text); }; k.avatar = function () { return new El('i'); };
var items = []; for (var i = 1; i <= 60; i++) { items.push({ id: i, number: 'T-' + i, title: 't' + i }); }
items.push({ id: 90, number: 'T-90', title: 'dated', due_date: '2026-12-29' });
ctx.data = { today: '2026-12-28', columns: [{ key: 'todo', title: 'To do', items: items }] };
var host = new El('div'), at = function () { var n = document.activeElement; return (n && n.getAttribute('data-ws-btl-part')) || ''; };
document.body.appendChild(host);
var press = function (cls) { var n = host.find(cls)[0]; n.focus(); n.fire('click'); return at(); };
T.draw(host, ctx);
out = [press('ws-btl-nodate'), press('ws-btl-more')];
host.find('ws-btl-week-row')[0].focus(); T.draw(host, ctx); out.push(at());
document.activeElement = document.body; T.draw(host, ctx); out.push(at());");

	if ($out === null) {
		return;
	}

	pg_assert_same('nodate', $out[0], 'the fold "No date" keeps the focus once pressed');
	pg_assert_same('row:51', $out[1], '"Show more" hands it to the first row it brought');
	pg_assert_same('row:90', $out[2], 'a task\'s line keeps it over a new reading');
	pg_assert_same('', $out[3], 'and nothing takes it that did not have it');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	pg_assert_contains('self.timeline.focusPart = hadPart;', $js, 'also when the whole board is drawn again');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_timeline.js');
	pg_assert_contains("part(head, 'group:' + key);", $js, 'a group\'s fold too');
}

function test_workspace_board_timeline_a_key_held_down_counts_once()
{
	$code = "var opened = 0; ctx.open = function () { opened++; };
var hold = function (key) { bar.fire('keydown', { key: key, repeat: true, stopPropagation: function () {} }); };
DOES; ctx.state.said = [ctx.frame.children.length, opened].join();";
	$run = function ($does) use ($code) {
		return workspace_board_timeline_carry(1, str_replace('DOES', $does, $code));
	};
	$space = $run("keys(' '); hold(' '); hold(' ')");

	if ($space === null) {
		return;
	}

	pg_assert_same('1,0', $space['said'], 'Space held a moment longer picks the row up and does not put it down again');
	pg_assert_same(array(array(1, 0, 0, 2, 8)), $run("keys(' ', 'ArrowDown', 'Enter'); hold('Enter')")['sent'], 'Enter puts it down');
	pg_assert_same('0,0', $run("keys(' ', 'ArrowDown', 'Enter'); hold('Enter')")['said'], 'Enter held after the drop does not open the task');
	pg_assert_same('0,0', $run("keys('ArrowRight'); bar.fire('blur'); keys(' ')")['said'], 'Space while the dates are being saved waits, it does not open the task');
	pg_assert_same('0,1', $run("keys('Enter')")['said'], 'Enter alone still opens it');
}

function test_workspace_board_timeline_a_finished_task_is_not_waited_for()
{
	$out = workspace_board_timeline_node("var by = { 1: { id: 1, due_date: '2027-01-05', open: false }, 2: { id: 2, due_date: '2027-01-05', open: true } };
var at = function (ids) { var other = T.tooEarly({ start_date: '2027-01-03', due_date: '2027-01-09', blocked_by: ids }, by); return other ? other.id : 0; };
out = [at([1]), at([2]), at([1, 2])];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, 2, 2), $out, 'a task already done has ended, whatever day it was due: nothing starts before its end');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_timeline.js');
	pg_assert_contains('var clash = startsBefore(to.row.span, from.row.item, from.row.span);', $js, 'the arrow says the same as the bar');
}
