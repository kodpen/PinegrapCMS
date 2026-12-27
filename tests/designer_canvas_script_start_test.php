<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way the visual editor's canvas starts a design's own scripts:
 * in the page's order, with the document counting as loading until all have
 * run, and the DOMContentLoaded and load listeners called once after them.
 *
 * _sdCanvasHold() and _sdCanvasScriptsStart() are cut out of
 * assets/js/style_designer.src.js and run under Node against a small stand-in
 * for the canvas document; on a machine without Node the tests are skipped.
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

// Runs $scenario against the two functions and returns the lines it logged;
// null without Node. In the scenario `files` holds the code of the linked
// files (a missing key fails to load) and inline code is the row's content.
function _test_canvas_script_start($scenario)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, '    function _sdCanvasHold(doc) {');
	$to = strpos($js, '    // Inject / update custom CSS and JS into the canvas iframe.');
	pg_assert_true(($from !== false) && ($to !== false), 'the designer holds the document while the scripts start');
	$stand = <<<'JS'
var LOG = [], L = function (s) { LOG.push(s); };
function Target() { this._l = []; }
Target.prototype.addEventListener = function (t, f, o) { this._l.push([t, f, o]); };
Target.prototype.removeEventListener = function (t, f) { this._l = this._l.filter(function (x) { return x[0] !== t || x[1] !== f; }); };
Target.prototype.dispatchEvent = function (e) {
    var self = this;
    this._l.slice().forEach(function (x) {
        if (x[0] !== e._t || self._l.indexOf(x) === -1) return;
        if (x[2] && x[2].once) self.removeEventListener(x[0], x[1]);
        try { x[1].call(self, e); } catch (err) { L('reported: ' + err.message); }
    });
    if (e.bubbles && this.up) this.up.dispatchEvent(e);
};
function Ev(t, o) { this._t = t; this.type = t; this.bubbles = !!(o && o.bubbles); }
function Doc() { Target.call(this); }
Doc.prototype = Object.create(Target.prototype);
Object.defineProperty(Doc.prototype, 'readyState', { get: function () { return REAL; } });
var REAL = 'complete', files = {}, window = new Target(), document = new Doc(), nativeOnload = null;
document.up = window;
document.defaultView = window;
document.currentScript = null;
window.Document = Doc; window.Event = Ev; window.EventTarget = Target;
window.setTimeout = setTimeout;
Object.defineProperty(window, 'onload', { configurable: true, enumerable: true, get: function () { return nativeOnload; }, set: function (f) { nativeOnload = f; } });
document.createElement = function () { return new Target(); };
function run(scr, code) {
    document.currentScript = scr.type === 'module' ? null : scr;
    try { new Function('L', 'window', 'document', 'Event', 'jQuery', code)(L, window, document, Ev, window.jQuery); } catch (e) { L('reported: ' + e.message); }
    document.currentScript = null;
}
var queue = Promise.resolve();
document.head = { appendChild: function (scr) {
    if (scr.type === 'application/json') { L('json'); return; }
    if (!scr.src && scr.type !== 'module') { run(scr, scr.textContent); return; }
    queue = queue.then(function () { return new Promise(function (r) { setTimeout(r, 5); }); }).then(function () {
        if (scr.src && files[scr.src] === undefined) { scr.dispatchEvent(new Ev('error')); return; }
        run(scr, scr.src ? files[scr.src] : scr.textContent);
        scr.dispatchEvent(new Ev('load'));
    });
} };
function _sdAssetHref(f) { return f.content; }
function _sdSitePath(s) { return s; }
function _sdConsoleSourceName(n) { return n; }
function _sdFrameworkInfo() { return { js: 'framework.js' }; }
function _sdShareModule(url) {
    queue = queue.then(function () {
        (window.__sdFwModules = window.__sdFwModules || []).push(EXPORTS[url] || {});
        document.dispatchEvent(new Ev('sd:fw-module'));
    });
}
var EXPORTS = {};
// The ready of jQuery before version 3: at once when the page has loaded.
files['jq.js'] = 'var list = [], done = false, go = function () { if (done) return; done = true; list.forEach(function (f) { f(); }); };' +
    'if (document.readyState === "complete") done = true; else { document.addEventListener("DOMContentLoaded", go, false); window.addEventListener("load", go, false); }' +
    'window.jQuery = function (f) { if (done) f(); else list.push(f); };';
function ext(n, more) { return Object.assign({ type: 'external-js', name: n, content: n }, more || {}); }
function inl(code, more) { return Object.assign({ type: 'js', name: 'i', content: code }, more || {}); }
function show() { setTimeout(function () { process.stdout.write(JSON.stringify(LOG)); }, 150); }
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgss');
	file_put_contents($file, $stand . "\n" . substr($js, $from, $to - $from) . "\n" . $scenario . "\nshow();\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 6)));
	return json_decode(implode("\n", $out), true);
}

// A ready function of an old jQuery runs after every script of the design.
function test_designer_canvas_start_old_jquery_ready_runs_after_every_script()
{
	$log = _test_canvas_script_start(<<<'JS'
files['own.js'] = 'var me = {}; jQuery(function () { me.start(); }); me.start = function () { L("started"); };';
_sdCanvasScriptsStart(document, [inl('L("inline " + typeof jQuery); jQuery(function () { L("inline ready"); });'), ext('jq.js'), ext('own.js')]);
JS
	);
	if ($log === null) return;
	pg_assert_same(array('inline function', 'started', 'inline ready'), $log, 'linked files first, ready after the inline code');
}

// DOMContentLoaded and load listeners are called once, by their own names, and nothing stays behind.
function test_designer_canvas_start_ready_and_load_listeners_are_called_once()
{
	$log = _test_canvas_script_start(<<<'JS'
_sdCanvasScriptsStart(document, [inl(
    'L(document.readyState);' +
    'window.onload = function () { L("onload"); };' +
    'window.addEventListener("load", function (e) { L("window " + e.type); });' +
    'var gone = function () { L("removed"); }; window.addEventListener("load", gone); window.removeEventListener("load", gone);' +
    'window.addEventListener("DOMContentLoaded", function (e) { L("window " + e.type); });' +
    'document.addEventListener("DOMContentLoaded", function (e) { L("document " + e.type + " " + document.readyState);' +
    ' window.addEventListener("load", function () { L("load from ready"); }); });')]);
setTimeout(function () {
    window.dispatchEvent(new Ev('load'));
    document.dispatchEvent(new Ev('DOMContentLoaded', { bubbles: true }));
    L(Object.keys(document).concat(Object.keys(window)).filter(function (k) { return /EventListener|readyState/.test(k); }).length + ' left, ' + document.readyState);
}, 60);
JS
	);
	if ($log === null) return;
	pg_assert_same(array('loading', 'document DOMContentLoaded interactive', 'window DOMContentLoaded', 'onload',
		'window load', 'load from ready', '0 left, complete'), $log, 'each is called once');
}

// Load listeners wait for the load of a canvas that is still loading.
function test_designer_canvas_start_load_listeners_wait_for_a_loading_canvas()
{
	$log = _test_canvas_script_start(<<<'JS'
REAL = 'interactive';
_sdCanvasScriptsStart(document, [inl('window.addEventListener("load", function () { L("load"); }); document.addEventListener("DOMContentLoaded", function () { L("ready"); });')]);
setTimeout(function () { L("the canvas loads"); REAL = 'complete'; window.dispatchEvent(new Ev('load')); }, 40);
JS
	);
	if ($log === null) return;
	pg_assert_same(array('ready', 'the canvas loads', 'load'), $log, 'as on the page');
}

// A script that throws or is missing holds up no other.
function test_designer_canvas_start_a_failing_script_holds_up_no_other()
{
	$log = _test_canvas_script_start(<<<'JS'
files['bad.js'] = 'throw new Error("file");';
files['good.js'] = 'L("good");';
_sdCanvasScriptsStart(document, [ext('missing.js'), ext('bad.js'), ext('good.js'), inl('throw new Error("inline");'),
    inl('document.addEventListener("DOMContentLoaded", function () { throw new Error("listener"); });'),
    inl('document.addEventListener("DOMContentLoaded", function () { L("ready"); });'), { type: 'json', name: 'data', content: '{}' }]);
JS
	);
	if ($log === null) return;
	pg_assert_same(array('reported: file', 'good', 'json', 'reported: inline', 'reported: listener', 'ready'), $log, 'the rest runs');
}

// Modules run last; a framework module and the framework bundle start as before.
function test_designer_canvas_start_modules_run_last_and_frameworks_start_as_before()
{
	$log = _test_canvas_script_start(<<<'JS'
files['framework.js'] = 'L("bundle " + document.readyState); window.addEventListener("load", function () { L("bundle load"); });';
files['bs6.js'] = 'L("bs6 " + document.readyState); document.addEventListener("DOMContentLoaded", function () { L("bs6 started"); });';
files['mod.js'] = 'document.addEventListener("DOMContentLoaded", function () { L("module ready"); });';
EXPORTS['bs6.js'] = { Chips: { getOrCreateInstance: function () {} } };
_sdCanvasScriptsStart(document, [ext('mod.js', { module: true }), ext('bs6.js', { module: true }), ext('framework.js'),
    inl('document.addEventListener("DOMContentLoaded", function () { L("inline module ready"); });', { module: true }), inl('L("classic");')]);
JS
	);
	if ($log === null) return;
	pg_assert_same(array('bundle complete', 'classic', 'bs6 interactive', 'module ready', 'inline module ready'), $log, 'no framework listener is called');
}

// A script that is not the design's sees the document as it is.
function test_designer_canvas_start_other_scripts_see_the_document_as_it_is()
{
	$log = _test_canvas_script_start(<<<'JS'
files['slow.js'] = 'L("own " + document.readyState);';
_sdCanvasScriptsStart(document, [ext('slow.js')]);
run({}, 'L("other " + document.readyState); document.addEventListener("DOMContentLoaded", function () { L("other ready"); });');
JS
	);
	if ($log === null) return;
	pg_assert_same(array('other complete', 'own loading'), $log, 'only the design\'s own are held');
}
