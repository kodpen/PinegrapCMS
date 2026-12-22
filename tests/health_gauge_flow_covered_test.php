<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The System Status gauge's flow stands still under a window
 * (assets/js/pg_health_flow.js): while <html> carries pg-page-covered its
 * loop ends, a change of size or theme paints one frame, and the loop goes on
 * once the class is gone. The script runs under Node with a fake page whose
 * frames are given by hand.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The scenario's JSON; null without Node, array('error' => output) when the
// script fails.
function health_gauge_flow_covered_run()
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

	$file = @tempnam(sys_get_temp_dir(), 'pgflow');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_health_flow.js') . ', "utf8");' . "\n"
		. health_gauge_flow_covered_harness());
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function health_gauge_flow_covered_harness()
{
	return <<<'JS'
var drawn = 0, queue = [], now = 0, watchers = [], resized = null, shade = '.5';
function classes() {
    var list = [];
    return {
        add: function (c) { if (list.indexOf(c) === -1) { list.push(c); } },
        remove: function (c) { list = list.filter(function (x) { return x !== c; }); },
        contains: function (c) { return list.indexOf(c) !== -1; }
    };
}
function context() {
    var box = { addColorStop: function () {} };
    return new Proxy({}, {
        get: function (o, name) {
            if (name in o) { return o[name]; }
            if (/^create/.test(name)) { return function () { return box; }; }
            return function () { if (name === 'clearRect') { drawn++; } };
        },
        set: function (o, name, value) { o[name] = value; return true; }
    });
}
function canvas() {
    var ctx = context();
    return { style: {}, setAttribute: function () {}, getContext: function () { return ctx; } };
}
var attributes = { 'data-pg-health-score': '50' };
var dial = {
    clientWidth: 248, classList: classes(),
    querySelector: function () { return {}; },
    getAttribute: function (n) { return n in attributes ? attributes[n] : null; },
    setAttribute: function (n, v) { attributes[n] = v; },
    removeAttribute: function (n) { delete attributes[n]; },
    insertBefore: function () {}
};
var html = { classList: classes(), contains: function () { return true; } };
var doc = {
    documentElement: html, readyState: 'complete', createElement: canvas,
    querySelectorAll: function () { return [dial]; }
};
function Mutation(f) { this.f = f; }
Mutation.prototype.observe = function () { watchers.push(this.f); };
function Resize(f) { resized = f; }
Resize.prototype.observe = Resize.prototype.unobserve = function () {};
var win = {
    document: doc, devicePixelRatio: 1, performance: { now: function () { return now; } },
    requestAnimationFrame: function (f) { queue.push(f); },
    addEventListener: function () {},
    getComputedStyle: function () { return { getPropertyValue: function (n) { return n === '--pg-health-flow-shade' ? shade : ''; } }; },
    MutationObserver: Mutation, ResizeObserver: Resize
};
new Function('window', 'document', 'MutationObserver', 'ResizeObserver', SOURCE)(win, doc, Mutation, Resize);

// The canvases cleared in `n` frames of the browser.
function frames(n) {
    var from = drawn;
    while (n--) {
        now += 40;
        queue.splice(0).forEach(function (f) { f(now); });
    }
    return drawn - from;
}
// What a change on <html> or of the dial's size draws at once.
function at(change) { var from = drawn; change(); return drawn - from; }
function changed() { watchers.forEach(function (f) { f([]); }); }
function cover(on) { html.classList[on ? 'add' : 'remove']('pg-page-covered'); changed(); }

var out = { error: attributes['data-pg-health-flow'] === 'on' ? undefined : 'the gauge was not taken' };
out.open = frames(20);
cover(true);
out.covered = frames(20);
out.pending = queue.length;
out.size = at(function () { resized([{ target: dial }]); });
out.afterSize = frames(20);
out.theme = at(function () { shade = '.2'; changed(); });
out.afterTheme = frames(20);
cover(false);
out.uncovered = frames(20);
cover(true); cover(false);
out.loops = queue.length;
cover(true); frames(1); cover(false); changed();
out.loopsAgain = queue.length;
console.log(JSON.stringify(out));
JS;
}

function test_health_gauge_flow_stands_still_under_a_window()
{
	$r = health_gauge_flow_covered_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');

		return;
	}

	pg_assert_true(!isset($r['error']), 'harness ran: ' . (isset($r['error']) ? $r['error'] : ''));
	pg_assert_true($r['open'] > 0, 'the flow runs on an open page');
	pg_assert_same(0, $r['covered'], 'nothing is painted under a window');
	pg_assert_same(0, $r['pending'], 'the loop has ended, it does not idle');
	pg_assert_true($r['size'] > 0, 'a new size paints its one frame');
	pg_assert_same(0, $r['afterSize'], 'and starts no loop');
	pg_assert_true($r['theme'] > 0, 'a new theme paints its one frame');
	pg_assert_same(0, $r['afterTheme'], 'and starts no loop');
	pg_assert_same($r['open'], $r['uncovered'], 'the flow goes on at its pace once the window is gone');
	pg_assert_same(1, $r['loops'], 'a window closed at once leaves one loop');
	pg_assert_same(1, $r['loopsAgain'], 'one loop after the next window too');
}
