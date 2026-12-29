<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The booking widget on a slow line (assets/js/pg_booking.js run by Node
 * with a page of its own and answers given by hand) and the confirmation
 * asked for again after its answer was lost (fn/widgets_booking.php); with
 * a second tab that holds another time, with cookies blocked, and the link
 * that changes the booking on its confirmation.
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
// answer(n, data) and lose(n) end one of them. $before runs ahead of the
// widget, on a page nobody has pressed yet.
function booking_slow_line_run($scenario, $before = null)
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
    this.name = name; this.hidden = false; this.children = []; this.attrs = {}; this.on = {}; this.disabled = false; this.style = {};
    this.classList = { toggle: function () {} };
}
El.prototype = {
    setAttribute: function (k, v) { this.attrs[k] = String(v); },
    getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
    hasAttribute: function (k) { return k in this.attrs; },
    removeAttribute: function (k) { delete this.attrs[k]; },
    addEventListener: function (type, fn) { this.on[type] = fn; },
    appendChild: function (el) { this.children.push(el); el.parentNode = this; return el; },
    querySelector: function () { return null; },
    querySelectorAll: function () { return this.children; },
    contains: function () { return true; },
    getClientRects: function () { return this.hidden || this.away ? [] : [1]; },
    removeChild: function (el) { this.children.splice(this.children.indexOf(el), 1); },
    focus: function () {}, reset: function () {}
};
Object.defineProperty(El.prototype, 'textContent', { get: function () { return this.text || ''; }, set: function (text) { this.text = text; this.children.forEach(function (el) { el.parentNode = null; }); this.children = []; } });
Object.defineProperty(El.prototype, 'innerHTML', { get: function () { return ''; }, set: function () { this.children = []; } });
var parts = {}, calls = [], picker = null, later = [];
['step_service', 'step_staff', 'step_when', 'step_details', 'step_done', 'status', 'times', 'calendar', 'summary', 'form', 'done'].forEach(function (n) { parts[n] = new El(n); });
var submit = new El('submit');
parts.form.elements = { namedItem: function () { return null; } };
parts.form.querySelector = function () { return submit; };
var root = new El('root');
root.attrs['data-pg-booking'] = JSON.stringify({ url: '/slots', hold: 10, zone: 'UTC', staff: { 1: [{ id: 5, name: 'A' }] },
    words: { loading: 'loading', failed: 'failed', noTimes: 'none', times: 'times {day}', zoneNote: '{zone}', held: 'held {time}', sending: 'sending', taken: 'taken', noDays: 'no days' } });
function link() { return [].concat.apply([], ['done', 'step_done', 'status'].map(function (n) { return parts[n] ? parts[n].children : []; })).filter(function (el) { return 'data-pg-booking-manage' in el.attrs; })[0] || null; }
root.querySelector = function (s) { var m = /part="(\w+)"/.exec(s); return m ? (parts[m[1]] || null) : (s.indexOf('booking-manage') > 0 ? link() : null); };
var document = { readyState: 'complete', documentElement: { lang: 'en' }, createElement: function (n) { return new El(n); },
    querySelector: function () { return null; }, querySelectorAll: function () { return [root]; }, addEventListener: function () {}, activeElement: null };
var window = { location: { pathname: '/book', search: '', hash: '' },
    fetch: function (url, o) { var c = { body: JSON.parse(o.body) }; c.promise = new Promise(function (ok, no) { c.ok = ok; c.no = no; }); calls.push(c); return c.promise; },
    setTimeout: function (fn) { later.push(fn); return later.length; }, clearTimeout: function (n) { if (n) { later[n - 1] = null; } },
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
function voice() { return root.children.filter(function (el) { return 'data-pg-booking-voice' in el.attrs; })[0].textContent; }
function words(el) { return el.textContent + el.children.map(function (one) { return one.textContent; }).join(''); }
function held(label) { return { ok: true, hold: { until: 1, label: label }, visitor: {} }; }
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgbookslow');
	file_put_contents($file, $page . "\n" . $before . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js') . "\n"
		. "(async function () {\n" . (($before === null) ? "await act('service', { 'data-pg-booking-service': '1' });\n" : '') . $scenario . "\n})().then(function (r) { console.log(JSON.stringify(r)); });\n");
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

function test_booking_confirm_books_only_the_time_its_form_shows()
{
	$slot = array(3, 5, 2000);
	$form = array('service' => 3, 'staff' => 5, 'start' => 2000);

	pg_assert_true(pg_booking_confirm_matches($slot, $form), 'the held time');
	pg_assert_true(pg_booking_confirm_matches(array('3', '5', '2000'), $form), 'whatever type the session gives back');
	pg_assert_false(pg_booking_confirm_matches($slot, array('start' => 1000) + $form), 'a time held in another tab since');
	pg_assert_false(pg_booking_confirm_matches($slot, array('staff' => 6) + $form), 'the same time with another person');
	pg_assert_false(pg_booking_confirm_matches($slot, array('service' => 4) + $form), 'the same time for another service');
	pg_assert_false(pg_booking_confirm_matches($slot, array('staff' => 5, 'start' => 2000)), 'a form that leaves one out');
	pg_assert_false(pg_booking_confirm_matches($slot, array('start' => array(2000)) + $form), 'a list is no time');
	pg_assert_false(pg_booking_confirm_matches(array(), $form), 'no hold');
}

function test_booking_confirm_refuses_the_time_of_another_tab()
{
	$kept = $_SESSION ?? null;
	$_SESSION = array('software' => array('booking_hold' => 7, 'booking_hold_slot' => array(3, 5, 2000)));
	$form = array('service' => 3, 'staff' => 5, 'start' => 1000, 'name' => 'Ann', 'email' => 'ann@example.test');

	$answer = pg_booking_confirm_request($form, 500);
	$unfilled = pg_booking_confirm_request(array('name' => '') + $form, 500);
	$held = $_SESSION['software']['booking_hold'] ?? 0;
	$_SESSION = $kept;

	pg_assert_same(false, $answer['ok']);
	pg_assert_same('other_window', $answer['error']);
	pg_assert_contains('different window', $answer['message'], 'the reason is said');
	pg_assert_same('other_window', $unfilled['error'], 'before the fields are asked for');
	pg_assert_same(7, $held, 'the other tab keeps its time');
}

function test_booking_refused_confirm_goes_back_to_the_times()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); await answer(find('hold'), held('09:00'));
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick();
		await answer(find('confirm'), { ok: false, error: 'other_window', message: 'other tab' }); await answer(find('day', 1), two());
		return [find('confirm').body.service, find('confirm').body.start, shown(), parts.status.textContent.indexOf('other tab'), parts.times.children.length, count('release')];");

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1, 1000, 'step_when', 0, 2, 0), $got, 'the service goes with the time, the reason is said over the times read again, and the other tab\'s hold is left alone');
}

function test_booking_back_gives_back_only_the_time_its_tab_shows()
{
	$got = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); picker.onPick('2026-11-05'); await tick();
		await answer(find('day', 1), two());
		await press(parts.times.children[1]); await answer(find('hold', 1), held('10:00')); await act('back');
		return [find('release').body, find('release', 1).body, count('release'), shown()];");

	if ($got !== null) {
		pg_assert_same(array(
			array('action' => 'release', 'service' => 1, 'staff' => 5, 'start' => 1000),
			array('action' => 'release', 'service' => 1, 'staff' => 5, 'start' => 2000), 2, 'step_when'),
			$got, 'a hold left before its answer and Back both name their time');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_slots.php');
	$release = substr($source, strpos($source, "if (\$action === 'release')"), 500);
	$asked = strpos($release, 'pg_booking_confirm_matches(');
	pg_assert_true(($asked !== false) && ($asked < strpos($release, 'pg_booking_release_session_hold(')), 'the server compares the time before it gives the hold back');
}

function test_booking_back_from_a_payment_opened_again_names_its_time()
{
	$got = booking_slow_line_run("
		parts.form.parentNode = { insertBefore: function () {} };
		root.pgBooking.resume(); await tick();
		await answer(find('payment'), { ok: true, state: 'open', pay: { html: '' }, hold: { service: 1, staff: 5, start: 2000 } });
		var step = shown(); await act('back');
		return [step, find('release').body, shown()];");

	if ($got === null) {
		return;
	}

	pg_assert_same(array('step_details', array('action' => 'release', 'service' => 1, 'staff' => 5, 'start' => 2000), 'step_service'), $got);
}

// A browser with a storage of its own, and what stands in it.
function booking_waiting_page($mark)
{
	return "var store = {}; window.localStorage = { getItem: function (k) { return k in store ? store[k] : null; }, setItem: function (k, v) { store[k] = String(v); }, removeItem: function (k) { delete store[k]; } };
		var focused = 0; parts.form.parentNode = { insertBefore: function () {} }; El.prototype.focus = function () { focused++; };
		var mark = " . $mark . "; if (mark) { store.pg_booking_payment = JSON.stringify(mark); }";
}

function test_booking_payment_waiting_shows_on_a_plain_opening()
{
	$live = booking_waiting_page('{ service: 1, staff: 5, start: 2000, until: Date.now() + 60000 }');
	$open = "{ ok: true, state: 'open', pay: { html: '' }, hold: { service: 1, staff: 5, start: 2000 }, when: { day: '2026-11-04', label: '10:00' } }";
	$got = booking_slow_line_run("
		await answer(find('payment'), " . $open . "); var step = shown();
		var kept = 'pg_booking_payment' in store, still = focused; await act('back');
		return [find('payment').body, step, still, kept, find('release').body.start, 'pg_booking_payment' in store, shown()];", $live);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('action' => 'payment', 'waiting' => true), 'step_details', 0, true, 2000, false, 'step_service'), $got, 'the payment opens without taking the focus, and Back ends it');

	$none = 'await tick(); return [calls.length, Object.keys(store).length, shown()];';
	pg_assert_same(array(0, 0, 'step_service'), booking_slow_line_run($none, booking_waiting_page('null')), 'no mark, no request');
	pg_assert_same(array(0, 0, 'step_service'), booking_slow_line_run($none, booking_waiting_page('{ service: 1, staff: 5, start: 2000, until: Date.now() - 1 }')), 'a hold that ran out asks nothing and leaves nothing');
	pg_assert_same(array(0, 1, 'step_service'), booking_slow_line_run($none, booking_waiting_page('{ service: 9, staff: 5, start: 2000, until: Date.now() + 60000 }')), 'a widget without the service leaves it to its own page');
	pg_assert_same(0, booking_slow_line_run('await tick(); return calls.length;', "Object.defineProperty(window, 'localStorage', { get: function () { throw new Error('refused'); } });"), 'a browser that refuses its storage');

	pg_assert_same(array('step_service', 0, ''), booking_slow_line_run("await answer(find('payment'), { ok: true, state: 'none' }); return [shown(), Object.keys(store).length, parts.status.textContent];", $live), 'nothing open any more');
	pg_assert_same(array('step_service', 1, ''), booking_slow_line_run("await lose(find('payment')); return [shown(), Object.keys(store).length, parts.status.textContent];", $live), 'a lost line says nothing about a question the visitor did not ask');

	$pick = "await act('service', { 'data-pg-booking-service': '1' }); picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two()); await press(parts.times.children[0]);";
	pg_assert_same(array('step_when', 0), booking_slow_line_run($pick . ' await answer(find("payment"), ' . $open . '); return [shown(), Object.keys(store).length];', $live), 'a time picked meanwhile wins');
}

function test_booking_payment_marks_its_browser()
{
	$got = booking_slow_line_run("
		await act('service', { 'data-pg-booking-service': '1' }); picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[1]); await answer(find('hold'), held('10:00')); var before = Object.keys(store).length;
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick();
		await answer(find('confirm'), { ok: true, status: 'pay', pay: { html: '' } });
		var mark = JSON.parse(store.pg_booking_payment), left = Math.round((mark.until - Date.now()) / 60000);
		store = {}; var form = new El('pay'); form.attrs['data-pg-booking-pay'] = ''; root.on.submit({ target: form });
		var again = JSON.parse(store.pg_booking_payment).start;
		await act('back'); return [before, mark.service, mark.staff, mark.start, left, again, Object.keys(store).length, count('day')];", booking_waiting_page('null'));

	if ($got === null) {
		return;
	}

	pg_assert_same(array(0, 1, 5, 2000, 10, 2000, 0, 2), $got, 'marked when the payment opens and at each Pay; Back takes the mark away and reads the times again');
}

function test_booking_payment_of_another_tab_is_told_and_opens_nothing()
{
	$got = booking_slow_line_run("
		root.pgBooking.resume(); await tick();
		await answer(find('payment'), { ok: true, state: 'other_window', message: 'nothing charged' });
		return [shown(), parts.status.textContent, count('release')];");

	if ($got === null) {
		return;
	}

	pg_assert_same(array('step_when', 'nothing charged', 0), $got);
}

function test_booking_taken_time_keeps_the_focus_among_the_times()
{
	$run = "
		document.body = new El('body'); document.activeElement = document.body;
		parts.times.contains = function (el) { return el === this || this.children.indexOf(el) >= 0; };
		parts.times.focus = function () { document.activeElement = this; };
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		document.activeElement = parts.times.children[0]; await press(parts.times.children[0]);
		document.activeElement = %s;
		await answer(find('hold'), { ok: false, error: 'taken', message: 'taken' }); await answer(find('day', 1), two());
		return [document.activeElement.name, parts.times.attrs.tabindex || ''];";

	$got = booking_slow_line_run(sprintf($run, 'document.body'));

	if ($got === null) {
		return;
	}

	pg_assert_same(array('times', '-1'), $got, 'a disabled button has lost the focus: it goes to the list of times');
	pg_assert_same(array('times', '-1'), booking_slow_line_run(sprintf($run, 'parts.times.children[0]')), 'a browser that leaves it on the button');
	pg_assert_same(array('calendar', ''), booking_slow_line_run(sprintf($run, 'parts.calendar')), 'a visitor who moved on is left there');
}

function test_booking_with_cookies_blocked_is_told_before_a_time_is_held()
{
	$cookies = pg_session_refusal_message(array());

	$hold = pg_booking_cookies_refusal('hold', array('cookies' => false), array());
	pg_assert_same(array('ok' => false, 'error' => 'cookies', 'message' => $cookies), $hold);
	pg_assert_same(null, pg_booking_cookies_refusal('hold', array(), array()), 'a first request may come without a cookie');
	pg_assert_same(null, pg_booking_cookies_refusal('hold', array('cookies' => false), array('pg_ret' => '1')), 'one that arrived proves they are kept');

	$confirm = pg_booking_cookies_refusal('confirm', array(), array());
	pg_assert_same('cookies', $confirm['error'], 'a confirmation follows a hold, whose session came with a cookie');
	pg_assert_same(null, pg_booking_cookies_refusal('confirm', array(), array('PHPSESSID' => 'x')));
	pg_assert_same(null, pg_booking_cookies_refusal('day', array('cookies' => false), array()), 'the free times are for everyone');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_slots.php');
	$asked = strpos($source, 'pg_booking_cookies_refusal($action, $request, $_COOKIE)');
	pg_assert_true(($asked !== false) && ($asked < strpos($source, 'pg_booking_slots_request($request, $now)')), 'asked before the hold is written');
}

function test_booking_script_says_that_cookies_are_blocked()
{
	$pick = "picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two()); await press(parts.times.children[0]);";
	$blocked = booking_slow_line_run("Object.defineProperty(document, 'cookie', { get: function () { return ''; }, set: function () {} });
		var seen = 0; parts.status.scrollIntoView = function () { seen++; };
		" . $pick . " await answer(find('hold'), { ok: false, error: 'cookies', message: 'why' });
		return [find('hold').body.cookies, parts.status.textContent, shown(), parts.times.children[0].disabled, seen];");

	if ($blocked === null) {
		return;
	}

	pg_assert_same(array(false, 'why', 'step_when', false, 1), $blocked, 'the reason is said once and brought into view');
	pg_assert_same(false, booking_slow_line_run($pick . " return 'cookies' in find('hold').body;"), 'nothing is said when they are kept');
}

// The link that changes the booking stands under the closing words; an
// answer without one (a confirmation sent again) draws none.
function test_booking_confirmation_draws_the_manage_link()
{
	$book = "picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); await answer(find('hold'), held('09:00'));
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick();
		await answer(find('confirm'), { ok: true, status: 'confirmed', message: 'booked', manage: %s });";
	$link = "{ url: 'https://example.com/m?b=5&t=x', label: 'change it' }";
	$got = booking_slow_line_run(sprintf($book, $link) . "
		var a = parts.done.children[1] || {};
		return [shown(), parts.done.textContent, parts.done.children.length, a.name, a.href, a.textContent, parts.status.textContent.indexOf('https')];");

	if ($got === null) {
		return;
	}

	pg_assert_same(array('step_done', 'booked ', 2, 'a', 'https://example.com/m?b=5&t=x', 'change it', -1), $got);
	pg_assert_same(array('booked ', 1), booking_slow_line_run(sprintf($book, 'null') . ' return [parts.done.textContent, parts.done.children.length];'));
	pg_assert_same(1, booking_slow_line_run('var step = parts.step_done; delete parts.done;' . sprintf($book, $link) . ' return step.children.length;'), 'a design without the closing words has it in the step');
}

// Only a booking whose link opens has one.
function test_booking_manage_link_is_of_an_open_booking()
{
	$code = '<?php define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("ENCRYPTION_KEY", "k");'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/encryption_key.php";'
		. 'function lang($text) { return $text; }'
		. 'function pg_tr_script_url($url) { return $url; }'
		. 'function db_item($sql) { return $GLOBALS["row"]; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/bookings.php";'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/booking_messages.php";'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/widgets_booking.php";'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/booking_manage.php";'
		. 'function pg_booking_deposit_view($row) { return array("state" => ""); }'
		. 'function pg_booking_policy() { return array("cancel_hours" => 0, "reschedule" => true); }'
		. '$good = array("status" => "confirmed", "start_at" => "800", "end_at" => "900", "manage_token" => str_repeat("a", 64)); $token = pg_booking_manage_token(5, $good["manage_token"], "k"); $out = array();'
		. 'foreach (array($good, array("status" => "requested") + $good, array("status" => "held") + $good, array("status" => "cancelled") + $good, array("manage_token" => "") + $good, array("end_at" => "100") + $good, null) as $row) { $out[] = pg_booking_widget_manage(5, 500); }'
		. 'echo json_encode(array($out, $token));';
	$file = tempnam(sys_get_temp_dir(), 'pgbk');
	file_put_contents($file, $code);
	$answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	$link = array('url' => '/booking_manage.php?b=5&t=' . ($answer[1] ?? ''), 'label' => 'Change or cancel your booking');
	pg_assert_same(array($link, $link, null, null, null, null, null), $answer[0] ?? null, 'confirmed and requested; not a hold, a cancelled, an unlinked, an ended or a gone one');
}

// The token goes out once, with the answer to the request that made the
// booking: not when it is sent again, and it is kept nowhere.
function test_booking_manage_link_is_given_once()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');
	$confirm = substr($source, strpos($source, 'function pg_booking_confirm_request('));
	$repeat = substr($confirm, 0, strpos($confirm, "'other_window'"));

	pg_assert_same(1, substr_count($confirm, 'pg_booking_widget_manage('), 'one answer carries it');
	pg_assert_false(strpos($repeat, 'manage') !== false, 'the repeated confirmation does not');
	pg_assert_false(strpos($confirm, "['token']") !== false, 'the session keeps no token');

	$slots = pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_slots.php');
	pg_assert_contains("header('Cache-Control: private, no-store')", $slots, 'no cache keeps the answer');

	$pay = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	$state = substr($pay, strpos($pay, 'function pg_booking_pay_state_request('));
	pg_assert_true(strpos($state, "unset(\$_SESSION['software']['booking_paid'])") < strpos($state, 'pg_booking_widget_manage('), 'a paid booking\'s is given after its mark is gone');
}

// Every closing words of one booking ask for its own mail, so a contact a
// commercial profile may not write to is not told of one.
function test_booking_closing_words_name_their_booking()
{
	$link = pg_test_read_source(PG_FUNCTIONS_DIR . '/book_with.php');
	pg_assert_contains('pg_booking_widget_done_text((string) $bw_made[2], pg_booking_texts(), (int) $bw_made[0])', $link);

	$pay = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	pg_assert_contains('SELECT id, status, order_id, paid_at, start_at, hold_until FROM bookings', $pay);
	pg_assert_contains("\$texts, (int) (\$row['id'] ?? 0))", $pay);
}

// After a deposit the last screen says the day and the hour with the words of
// a booking without one; the server names no time the booking does not hold.
function test_booking_a_paid_deposit_names_its_day_as_a_booking_without_one()
{
	$plain = booking_slow_line_run("
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); await answer(find('hold'), held('09:00'));
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick();
		await answer(find('confirm'), { ok: true, status: 'confirmed', message: 'booked' });
		return [shown(), words(parts.done), parts.status.textContent, voice()];");

	if ($plain === null) {
		return;
	}

	$back = "root.pgBooking.resume(); await tick(); await answer(find('payment'), { ok: true, state: 'done', message: 'booked', when: %s });
		return [shown(), words(parts.done), parts.status.textContent, voice()];";
	pg_assert_same(array('step_done', 'booked Wednesday, November 4, 2026 09:00 (UTC)', '', 'booked Wednesday, November 4, 2026 09:00 (UTC)'), $plain, 'seen once, read out once');
	pg_assert_same($plain, booking_slow_line_run(sprintf($back, "{ day: '2026-11-04', label: '09:00' }")));
	pg_assert_same(array('step_done', 'booked', '', 'booked'), booking_slow_line_run(sprintf($back, 'null')), 'a time that is not held');
}

// A payment that may still be confirmed asks for the page to be loaded again,
// so the address keeps asking for it until the payment has ended.
function test_booking_an_open_payment_is_shown_again_on_reload()
{
	$run = "var urls = []; window.history = { replaceState: function (a, b, url) { urls.push(url); } };
		root.pgBooking.resume(); await tick(); await answer(find('payment'), { ok: true, state: '%s' });
		return urls;";
	$open = booking_slow_line_run('root.pgBooking.pay = function () {};' . sprintf($run, 'open'));

	if ($open === null) {
		return;
	}

	pg_assert_same(array(), $open);

	foreach (array('done', 'expired', 'none') as $state) {
		pg_assert_same(array('/book'), booking_slow_line_run(sprintf($run, $state)), $state);
	}
}

// The held time is seen in its part alone and read out from the hidden
// region, which empties itself; what the status line says next replaces it.
function test_booking_the_held_time_is_said_once()
{
	$hold = "picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		%s await press(parts.times.children[0]); await answer(find('hold'), held('09:00'));
		var got = [parts.summary.textContent, parts.status.textContent, voice()];";
	$text = 'held Wednesday, November 4, 2026 09:00 (UTC)';
	$got = booking_slow_line_run(sprintf($hold, '') . "
		later.filter(Boolean).forEach(function (fn) { fn(); }); got.push(voice());
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick(); got.push(parts.status.textContent, voice());
		await answer(find('confirm'), { ok: false, error: 'expired', message: 'ran out' });
		await answer(find('day', 1), two());
		return got.concat([shown(), parts.summary.textContent, parts.summary.hidden, parts.status.textContent.indexOf('ran out times'), voice()]);");

	if ($got === null) {
		return;
	}

	pg_assert_same(array($text, '', $text, '', 'sending', '', 'step_when', '', true, 0, ''), $got);
}

// A part the design left out, or that its step does not show, leaves the
// status line as the only place, and it stays seen.
function test_booking_the_status_line_stands_in_for_a_part_out_of_sight()
{
	$run = "%s picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); await answer(find('hold'), held('09:00')); var kept = [parts.status.textContent, voice()];
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick();
		await answer(find('confirm'), { ok: true, status: 'confirmed', message: 'booked' });
		return kept.concat([parts.status.textContent, voice()]);";
	$when = 'Wednesday, November 4, 2026 09:00 (UTC)';

	foreach (array('delete parts.summary; delete parts.done;', 'parts.summary.away = parts.done.away = true;') as $design) {
		$got = booking_slow_line_run(sprintf($run, $design));

		if ($got === null) {
			return;
		}

		pg_assert_same(array('held ' . $when, '', 'booked ' . $when, ''), $got, $design);
	}
}

// A design that keeps the services in sight lets a visitor book again in the
// same tab: nothing of the first booking stays, in its parts or read out.
function test_booking_a_second_booking_finds_no_old_words()
{
	$run = "
		picker.onPick('2026-11-04'); await tick(); await answer(find('day'), two());
		await press(parts.times.children[0]); await answer(find('hold'), held('09:00'));
		root.on.submit({ target: parts.form, preventDefault: function () {} }); await tick();
		await answer(find('confirm'), { ok: true, status: 'confirmed', message: 'booked', manage: { url: 'https://example.com/m', label: 'change it' } });
		var drawn = link() !== null; await act('service', { 'data-pg-booking-service': '1' });
		var again = [drawn, shown(), link(), words(parts.done).trim(), voice(), parts.summary.textContent];
		picker.onPick('2026-11-04'); await tick(); await answer(find('day', 1), two());
		await press(parts.times.children[1]); await answer(find('hold', 1), held('10:00'));
		var second = parts.summary.hidden; await act('back');
		return again.concat([second, parts.summary.textContent, parts.summary.hidden, voice()]);";
	$got = booking_slow_line_run($run);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(true, 'step_when', null, '', '', '', false, '', true, ''), $got);
	pg_assert_same(array(true, 'step_when', null), array_slice((array) booking_slow_line_run("delete parts.done;" . str_replace('words(parts.done).trim()', "''", $run)), 0, 3), 'the link in the step itself');
}
