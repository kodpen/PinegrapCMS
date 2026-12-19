<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page speed beacon script (assets/js/pg_vitals.src.js), run
 * under Node with a stub of the browser: which figures the request carries
 * for a page shown at once, opened in a background tab or prerendered.
 * Skipped where Node does not run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Whether Node runs here.
function vitals_script_test_node()
{
	if (!function_exists('exec')) {
		return false;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	return $code === 0;
}

// Loads the beacon in a stub browser with $setup applied first, runs $steps
// and returns the v= field the beacon sent ('' when none was sent), or null
// without Node.
function vitals_script_test_run($setup, $steps)
{
	if (!vitals_script_test_node()) {
		return null;
	}

	$stub = <<<'JS'
var listeners = {};
var observers = [];
var sent = [];
function on(type, fn) { (listeners[type] = listeners[type] || []).push(fn); }
function fire(type, event) { (listeners[type] || []).forEach(function (fn) { fn(event || {}); }); }
globalThis.document = {
	visibilityState: 'visible',
	prerendering: false,
	currentScript: { getAttribute: function (n) { return { 'data-u': '/pv', 'data-p': '7', 'data-s': 'sig' }[n] || null; } },
	documentElement: { clientWidth: 1280 },
	addEventListener: on
};
globalThis.window = globalThis;
window.innerWidth = 1280;
window.addEventListener = on;
window.FormData = function () { this.fields = {}; };
window.FormData.prototype.append = function (k, v) { this.fields[k] = v; };
Object.defineProperty(globalThis, 'navigator', { value: { sendBeacon: function (u, d) { sent.push(d.fields); return true; } }, configurable: true, writable: true });
var navigation = { activationStart: 0 };
Object.defineProperty(globalThis, 'performance', { value: { getEntriesByType: function (t) { return (t === 'navigation') ? [navigation] : []; } }, configurable: true, writable: true });
window.PerformanceObserver = function (cb) { this.cb = cb; };
window.PerformanceObserver.supportedEntryTypes = ['largest-contentful-paint', 'event', 'first-input', 'layout-shift'];
window.PerformanceObserver.prototype.observe = function (init) { this.type = init.type; observers.push(this); };
window.PerformanceObserver.prototype.takeRecords = function () { return []; };
function emit(type, entries) { observers.forEach(function (o) { if (o.type === type) { o.cb({ getEntries: function () { return entries; } }); } }); }
function hide() { document.visibilityState = 'hidden'; fire('visibilitychange'); }
function show() { document.visibilityState = 'visible'; fire('visibilitychange'); }
JS;

	$file = @tempnam(sys_get_temp_dir(), 'pgvitals');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $stub . "\n" . $setup . "\n"
		. 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_vitals.src.js') . ");\n"
		. $steps . "\n"
		. "console.log(JSON.stringify(sent.length ? sent[0].v : ''));\n");
	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_vitals_script_sends_the_lcp_of_a_page_shown_at_once()
{
	$v = vitals_script_test_run('', "emit('largest-contentful-paint', [{ startTime: 1234 }]);\nhide();");

	if ($v === null) {
		return;
	}

	pg_assert_same('1234,,0,desktop', $v);
}

function test_vitals_script_leaves_out_the_lcp_of_a_page_opened_in_a_background_tab()
{
	// Opened with a middle click: the page paints only when the visitor
	// turns to its tab, minutes later; that wait is no load time.
	$v = vitals_script_test_run("document.visibilityState = 'hidden';", "show();\nemit('largest-contentful-paint', [{ startTime: 95000 }]);\nemit('layout-shift', [{ startTime: 95100, value: 0.02, hadRecentInput: false }]);\nhide();");

	if ($v === null) {
		return;
	}

	pg_assert_same(',,20,desktop', $v, 'no LCP; the layout shift is still sent');
}

function test_vitals_script_counts_a_prerendered_page_from_its_activation()
{
	// A page the browser prerendered is hidden until the visitor opens it;
	// its LCP counts from that moment.
	$v = vitals_script_test_run("document.visibilityState = 'hidden';\ndocument.prerendering = true;\nnavigation.activationStart = 3000;", "document.prerendering = false;\nshow();\nemit('largest-contentful-paint', [{ startTime: 2500 }, { startTime: 3400 }]);\nhide();");

	if ($v === null) {
		return;
	}

	pg_assert_same('400,,0,desktop', $v);
}

// A page opened in a background tab and closed before the visitor turned to
// it was never seen: it sends nothing, not a "no layout shift" view.
function test_vitals_script_sends_nothing_for_a_page_never_shown()
{
	$v = vitals_script_test_run("document.visibilityState = 'hidden';", "fire('pagehide');");

	if ($v === null) {
		return;
	}

	pg_assert_same('', $v);
}

// A page the browser prerendered and the visitor never opened sends nothing:
// its paint is no load anybody waited for.
function test_vitals_script_sends_nothing_for_a_prerendered_page_never_opened()
{
	$v = vitals_script_test_run("document.visibilityState = 'hidden';\ndocument.prerendering = true;", "emit('largest-contentful-paint', [{ startTime: 800 }]);\nfire('pagehide');");

	if ($v === null) {
		return;
	}

	pg_assert_same('', $v);
}
