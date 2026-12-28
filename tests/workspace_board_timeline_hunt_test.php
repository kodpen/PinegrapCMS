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
