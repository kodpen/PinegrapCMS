<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The booking widget on a slow line (assets/js/pg_booking.js run by Node
 * with a page of its own and answers given by hand) and the confirmation
 * asked for again after its answer was lost (fn/widgets_booking.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');

// Runs one scenario against the widget and gives what it returned; null
// when Node is not there. calls holds the requests in the order sent;
// answer(n, data) and lose(n) end one of them.
function booking_slow_line_run($scenario)
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$page = <<<'JS'
function El(name) {
    this.name = name; this.hidden = false; this.children = []; this.attrs = {}; this.on = {}; this.textContent = ''; this.disabled = false;
    this.classList = { toggle: function () {} };
}
El.prototype = {
    setAttribute: function (k, v) { this.attrs[k] = String(v); },
    getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
    hasAttribute: function (k) { return k in this.attrs; },
    removeAttribute: function (k) { delete this.attrs[k]; },
    addEventListener: function (type, fn) { this.on[type] = fn; },
    appendChild: function (el) { this.children.push(el); return el; },
    querySelector: function () { return null; },
    querySelectorAll: function () { return this.children; },
    contains: function () { return true; },
    focus: function () {}, reset: function () {}
};
Object.defineProperty(El.prototype, 'innerHTML', { get: function () { return ''; }, set: function () { this.children = []; } });
var parts = {}, calls = [], picker = null;
['step_service', 'step_staff', 'step_when', 'step_details', 'step_done', 'status', 'times', 'calendar', 'summary', 'form', 'done'].forEach(function (n) { parts[n] = new El(n); });
var submit = new El('submit');
parts.form.elements = { namedItem: function () { return null; } };
parts.form.querySelector = function () { return submit; };
var root = new El('root');
root.attrs['data-pg-booking'] = JSON.stringify({ url: '/slots', hold: 10, zone: 'UTC', staff: { 1: [{ id: 5, name: 'A' }] },
    words: { loading: 'loading', failed: 'failed', noTimes: 'none', times: 'times {day}', zoneNote: '{zone}', held: 'held {time}', sending: 'sending', taken: 'taken', noDays: 'no days' } });
root.querySelector = function (s) { var m = /part="(\w+)"/.exec(s); return m ? (parts[m[1]] || null) : null; };
var document = { readyState: 'complete', documentElement: { lang: 'en' }, createElement: function (n) { return new El(n); },
    querySelector: function () { return null; }, querySelectorAll: function () { return [root]; }, addEventListener: function () {}, activeElement: null };
var window = { location: { pathname: '/book', search: '', hash: '' },
    fetch: function (url, o) { var c = { body: JSON.parse(o.body) }; c.promise = new Promise(function (ok, no) { c.ok = ok; c.no = no; }); calls.push(c); return c.promise; },
    pgDateTime: { whenReady: function (fn) { fn(); }, month: function (m, o) { picker = o; return { days: function () {}, destroy: function () {} }; } } };
function tick() { return new Promise(function (r) { setTimeout(r, 0); }); }
function find(action, n) { return calls.filter(function (c) { return c.body.action === action; })[n || 0]; }
function count(action) { return calls.filter(function (c) { return c.body.action === action; }).length; }
function answer(c, data) { c.ok({ json: function () { return Promise.resolve(data); } }); return tick(); }
function lose(c) { c.no(new Error('offline')); return tick(); }
function press(el) { if (!el.disabled && el.on.click) { el.on.click({}); } return tick(); }
function act(name, extra) { var t = new El('b'); t.attrs = Object.assign({ 'data-pg-booking-action': name }, extra || {}); t.closest = function () { return t; }; root.on.click({ target: t, preventDefault: function () {} }); return tick(); }
function shown() { return ['step_service', 'step_staff', 'step_when', 'step_details', 'step_done'].filter(function (n) { return !parts[n].hidden; }).join(); }
function two() { return { ok: true, times: [{ start: 1000, staff: 5, label: '09:00' }, { start: 2000, staff: 5, label: '10:00' }] }; }
function held(label) { return { ok: true, hold: { until: 1, label: label }, visitor: {} }; }
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgbookslow');
	file_put_contents($file, $page . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js') . "\n"
		. "(async function () {\n await act('service', { 'data-pg-booking-service': '1' });\n" . $scenario . "\n})().then(function (r) { console.log(JSON.stringify(r)); });\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_booking_a_time_pressed_twice_is_held_once()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		var nine = parts.times.children[0], ten = parts.times.children[1];
		await press(nine); var said = parts.status.textContent; await press(nine); await press(ten);
		var holds = count('hold'); await answer(find('hold'), held('09:00'));
		var step = shown(); await act('back');
		return [holds, said, step, shown(), nine.disabled];");

	if ($got === null) {
		return;
	}

	pg_assert_same(1, $got[0], 'one hold for a time pressed twice, and no second one beside it');
	pg_assert_same('loading', $got[1], 'the wait has a word');
	pg_assert_same('step_details', $got[2], 'the answer opens the details');
	pg_assert_same('step_when', $got[3], 'one Back returns to the times');
	pg_assert_same(false, $got[4], 'and the times can be pressed again');
}

function test_booking_a_failed_hold_can_be_pressed_again()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); await lose(find('hold'));
		var said = parts.status.textContent; await press(parts.times.children[0]);
		return [said, count('hold')];");

	if ($got === null) {
		return;
	}

	pg_assert_same(array('failed', 2), $got, 'the failure is said and the time is free to press');
}

function test_booking_a_hold_left_behind_is_given_back()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); picker.onPick('2026-11-05'); await tick();
		var released = count('release'); await answer(find('hold'), held('09:00'));
		return [released, shown(), parts.summary.textContent];");

	if ($got === null) {
		return;
	}

	pg_assert_same(1, $got[0], 'another day picked meanwhile gives the hold back');
	pg_assert_same('step_when', $got[1], 'its late answer opens nothing');
	pg_assert_same('', $got[2], 'and writes no time of the other day');
}

function test_booking_times_belong_to_the_picked_day()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		picker.onPick('2026-11-05'); await tick(); var waiting = parts.times.children.length;
		picker.onPick('2026-11-06'); await tick(); await answer(find('day', 2), two()); await lose(find('day', 1));
		var said = parts.status.textContent, listed = parts.times.children.length;
		picker.onPick('2026-11-07'); await tick(); await lose(find('day', 3));
		return [waiting, said.indexOf('times') === 0, listed, parts.times.children.length, parts.status.textContent];");

	if ($got === null) {
		return;
	}

	pg_assert_same(0, $got[0], 'the day before leaves the list while the new one loads');
	pg_assert_same(true, $got[1], 'the failure of an earlier day says nothing over a newer answer');
	pg_assert_same(2, $got[2]);
	pg_assert_same(0, $got[3], 'no time of another day stays after a failed request');
	pg_assert_same('failed', $got[4]);
}

function test_booking_a_late_day_of_another_service_is_dropped()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await act('back');
		await act('service', { 'data-pg-booking-service': '1' }); await answer(find('day'), two());
		return parts.times.children.length;");

	if ($got === null) {
		return;
	}

	pg_assert_same(0, $got, 'the times asked for before the service was picked again are not listed');
}

function test_booking_confirm_names_its_time_and_back_waits()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[1]); await answer(find('hold'), held('10:00'));
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick(); await act('back');
		var step = shown(), released = count('release'); await lose(find('confirm'));
		return [find('confirm').body.start, find('confirm').body.staff, step, released, parts.status.textContent, submit.disabled];");

	if ($got === null) {
		return;
	}

	pg_assert_same(array(2000, 5, 'step_details', 0, 'failed', false), $got, 'the confirmation carries its time and Back does not leave it half way');
}

function test_booking_confirmation_asked_again_gives_its_booking()
{
	$made = array('id' => 9, 'status' => 'confirmed', 'staff' => 5, 'start' => 2000, 'key' => pg_booking_confirm_key(array('name' => 'Ann', 'email' => 'ann@example.test')));
	$same = array('staff' => 5, 'start' => 2000);

	pg_assert_true(pg_booking_confirm_repeats($made, $same, array('name' => 'Ann', 'email' => 'ann@example.test')), 'the same time and details');
	pg_assert_false(pg_booking_confirm_repeats($made, array('staff' => 5, 'start' => 1000), array('name' => 'Ann', 'email' => 'ann@example.test')), 'another time');
	pg_assert_false(pg_booking_confirm_repeats($made, $same, array('name' => 'Bob', 'email' => 'ann@example.test')), 'another person');
	pg_assert_false(pg_booking_confirm_repeats($made, array(), array('name' => 'Ann', 'email' => 'ann@example.test')), 'no time named');
	pg_assert_false(pg_booking_confirm_repeats(null, $same, array('name' => 'Ann')), 'nothing booked in this visit');
}
