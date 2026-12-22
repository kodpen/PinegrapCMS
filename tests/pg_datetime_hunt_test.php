<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Faults of the panel's date, date-and-time and time control
 * (assets/js/pg_datetime.js) found by a bug hunt: Node scenarios against a
 * small fake document and a vanilla-calendar-pro stand-in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The scenarios' JSON; null without Node, array('error' => output) when
// the script fails.
function pg_datetime_hunt_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdthunt');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_datetime.js') . ', "utf8");' . "\n"
		. pg_datetime_hunt_test_harness();
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function pg_datetime_hunt_test_harness()
{
	return <<<'JS'
function El(doc, tag) {
    this.ownerDocument = doc; this.tagName = tag.toUpperCase(); this.children = []; this.parentNode = null;
    this.listeners = {}; this.attributes = {}; this.className = ''; this.hidden = false; this.value = ''; this.form = null; this.style = {};
    var self = this;
    this.classList = { add: function (c) { self.className = (self.className + ' ' + c).trim(); } };
}
El.prototype.addEventListener = function (t, f) { (this.listeners[t] = this.listeners[t] || []).push(f); };
El.prototype.removeEventListener = function (t, f) { this.listeners[t] = (this.listeners[t] || []).filter(function (x) { return x !== f; }); };
El.prototype.dispatch = function (t, extra) {
    var e = { type: t, target: this, defaultPrevented: false, stopped: false,
        preventDefault: function () { this.defaultPrevented = true; }, stopPropagation: function () { this.stopped = true; }, stopImmediatePropagation: function () { this.stopped = true; } };
    for (var k in (extra || {})) { e[k] = extra[k]; }
    for (var n = this; n && !e.stopped; n = n.parentNode) { (n.listeners[t] || []).slice().forEach(function (f) { f(e); }); }
    return e;
};
El.prototype.appendChild = function (c) { c.parentNode = this; this.children.push(c); return c; };
El.prototype.insertBefore = function (c, ref) { c.parentNode = this; var i = this.children.indexOf(ref); if (i < 0) { this.children.push(c); } else { this.children.splice(i, 0, c); } return c; };
El.prototype.removeChild = function (c) { this.children.splice(this.children.indexOf(c), 1); c.parentNode = null; return c; };
El.prototype.setAttribute = function (k, v) { this.attributes[k] = String(v); };
El.prototype.removeAttribute = function (k) { delete this.attributes[k]; };
El.prototype.getAttribute = function (k) { return k in this.attributes ? this.attributes[k] : null; };
El.prototype.hasAttribute = function (k) { return k in this.attributes; };
// Only the attribute selectors the control asks for: '[name]'.
El.prototype.closest = function (sel) {
    var m = /^\[([\w-]+)\]$/.exec(sel);
    for (var n = this; m && n && n.hasAttribute; n = n.parentNode) { if (n.hasAttribute(m[1])) { return n; } }
    return null;
};
El.prototype.focus = function () { var d = this.ownerDocument, was = d.activeElement; d.activeElement = this; if (was !== this) { this.dispatch('focus'); } };
Object.defineProperty(El.prototype, 'nextSibling', { get: function () { var p = this.parentNode; return p ? (p.children[p.children.indexOf(this) + 1] || null) : null; } });
Object.defineProperty(El.prototype, 'childNodes', { get: function () { return this.children; } });

var doc = { activeElement: null, createElement: function (t) { return new El(doc, t); }, querySelector: function () { return null; } };
doc.body = new El(doc, 'body');
var timers = [];
var win = { document: doc, setTimeout: function (f) { timers.push(f); }, addEventListener: function () {}, removeEventListener: function () {} };
win.VanillaCalendarPro = { Calendar: function (target, opts) {
    var self = this;
    this.opts = opts;
    this.context = { mainElement: opts.inputMode ? new El(doc, 'div') : target, selectedDates: (opts.selectedDates || []).slice() };
    this.show = function () { if (opts.onShow) { opts.onShow(self); } };
    this.init = function () { if (opts.onInit) { opts.onInit(self); } };
    this.set = function (next) { self.sets.push(next); };
    this.sets = [];
    this.destroy = function () {};
    target.instance = this;
} };
new Function('window', 'document', SOURCE)(win, doc);
var DT = win.pgDateTime, out = {};

// The time row of a calendar drawn inside a form: its Hour box.
function timeRow(cal, form) {
    var part = new El(doc, 'div'), hour = new El(doc, 'input');
    part.setAttribute('data-vc-time-input', 'hour');
    hour.setAttribute('name', 'hour');
    hour.form = form;
    part.appendChild(hour);
    cal.appendChild(part);
    return hour;
}

(function () {
    var form = new El(doc, 'form'), field = new El(doc, 'input');
    form.appendChild(field);
    field.form = form;
    DT.attach(field, { mode: 'datetime', inline: true, iso: '2026-12-21', time: '10:00' });
    var cal = field.nextSibling.children[0], hour = timeRow(cal, form);
    hour.dispatch('focusin');
    out.timeRowInForm = hour.getAttribute('form');
    // A date calendar's own boxes are left alone.
    var other = new El(doc, 'input');
    other.form = form;
    cal.appendChild(other);
    other.dispatch('focusin');
    out.otherInForm = other.getAttribute('form');
})();

(function () {
    var field = new El(doc, 'input');
    doc.body.appendChild(field);
    var control = DT.attach(field, { mode: 'date', iso: '0999-01-01' }), cal = control.calendar;
    out.attachBefore = [cal.opts.selectedDates, cal.opts.selectedYear === undefined];
    control.set('9999-12-31', '');
    control.set('2026-05-05', '');
    out.setAfter = cal.sets[0].selectedDates;
    out.setInside = [cal.sets[1].selectedDates, cal.sets[1].selectedYear, cal.sets[1].selectedMonth];
})();

// A popup on the page in a phone's window 640 high, 386 high: under a
// field whose top is at 338 it fits neither below nor above.
(function () {
    var field = new El(doc, 'input');
    doc.body.appendChild(field);
    win.innerHeight = 640;
    win.pageYOffset = 0;
    var control = DT.attach(field, { mode: 'datetime' }), main = control.calendar.context.mainElement;
    main.offsetHeight = 386;
    var at = function (top) {
        field.getBoundingClientRect = function () { return { left: 16, top: top, bottom: top + 21 }; };
        main.style.top = (top + 25) + 'px';
        control.calendar.show();
        return main.style.top;
    };
    out.pageNeither = at(338);
    out.pageAbove = at(500);
    out.pageBelow = at(100);
})();

out.dottedTime = [DT.parseTime('17.30'), DT.parseTime('9.05'), DT.parseTime('5.30 PM'), DT.parseTime('17.30.15'), DT.parseTime('17.3'), DT.parseTime('24.00')];
out.dottedDateTime = DT.parseDateTime('13.11.2026 17.30', 'day_month');

console.log(JSON.stringify(out));
JS;
}

function pg_datetime_hunt_test_result()
{
	$r = pg_datetime_hunt_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');

		return null;
	}

	pg_assert_same(null, isset($r['error']) ? $r['error'] : null, 'the harness runs');

	return $r;
}

// Enter in the time row's Hour or Minute box of a calendar drawn inside a
// form (a drawer, Bundle settings' Publish time) submitted the form.
function test_pg_datetime_hunt_time_row_is_kept_out_of_the_form()
{
	$r = pg_datetime_hunt_test_result();

	if ($r === null) {
		return;
	}

	pg_assert_same('pg-vc-no-form', isset($r['timeRowInForm']) ? $r['timeRowInForm'] : null, 'a focused time box names no form: Enter does not submit');
	pg_assert_same(null, array_key_exists('otherInForm', $r) ? $r['otherInForm'] : 'missing', 'other boxes keep their form');
}

// A date before the calendar's first day (a typed 1/1/0999) or after the
// library's last (a stored 31/12/9999) threw in the library, and its days
// could not be picked until the page was loaded again.
function test_pg_datetime_hunt_dates_the_library_cannot_draw_are_not_given()
{
	$r = pg_datetime_hunt_test_result();

	if ($r === null) {
		return;
	}

	pg_assert_same(array(array(), true), isset($r['attachBefore']) ? $r['attachBefore'] : null, 'a field holding 0999-01-01 opens on no date and no month of its own');
	pg_assert_same(array(), isset($r['setAfter']) ? $r['setAfter'] : null, 'a typed 9999-12-31 is not given to the library');
	pg_assert_same(array(array('2026-05-05'), 2026, 4), isset($r['setInside']) ? $r['setInside'] : null, 'a date inside its days still moves it');
}

// A Turkish person writes a time with a dot ('17.30', as the dotted date
// 13.11.2026 is read): it was no time, a native time store was emptied and
// a text store posted it for the server to refuse.
function test_pg_datetime_hunt_dotted_time_is_read()
{
	$r = pg_datetime_hunt_test_result();

	if ($r === null) {
		return;
	}

	pg_assert_same(array('17:30', '09:05', '17:30', '17:30', '', ''), isset($r['dottedTime']) ? $r['dottedTime'] : null, 'the dotted time is read; a wrong one still is not');
	pg_assert_same('2026-11-13 17:30', isset($r['dottedDateTime']) ? $r['dottedDateTime'] : null, 'a dotted date with a dotted time is read');
}

// A tall popup over a field near the top of a phone's page opened above it
// when there was more room above than below, and ran off the top of the
// page: its month and arrows could not be reached.
function test_pg_datetime_hunt_popup_stays_on_the_page()
{
	$r = pg_datetime_hunt_test_result();

	if ($r === null) {
		return;
	}

	pg_assert_same('363px', isset($r['pageNeither']) ? $r['pageNeither'] : null, 'fitting neither side, it stays under the field, where the page scrolls');
	pg_assert_same('114px', isset($r['pageAbove']) ? $r['pageAbove'] : null, 'fitting above only, it opens above');
	pg_assert_same('125px', isset($r['pageBelow']) ? $r['pageBelow'] : null, 'fitting below, it stays below');
}
