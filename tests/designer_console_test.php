<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Page Design Studio's Console tab
 * (assets/js/style_designer.src.js): the text of a console call's
 * arguments, the caller's place from a stack, a row's place, the repeat
 * count and the 500 rows' cut, the counts after "Page loaded again", the
 * filter, an inline script's name, and the hook caught in a stand-in
 * window. The functions are cut out of the source and run under Node; on a
 * machine without Node those cases are skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of one function of the editor, from its header to the first
// line that closes a block at the function's indent; '' when it is not there.
function designer_console_test_function($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n    }\n", $from);

	return ($to === false) ? '' : substr($source, $from, $to + 6 - $from);
}

// Runs $code after the Console's pure functions; its `out` comes back
// decoded. Null without Node.
function designer_console_test_run($code)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$fns = '';
	$names = array(
		'_sdConsoleArgText', '_sdConsoleStackFrame', '_sdConsolePlace', '_sdConsoleAdd',
		'_sdConsoleCounts', '_sdConsoleShown', '_sdConsoleSourceName', '_sdConsoleHook',
	);

	foreach ($names as $name) {
		$fn = designer_console_test_function($source, $name);
		pg_assert_true($fn !== '', 'the editor has ' . $name . '()');

		if ($fn === '') {
			return null;
		}

		$fns .= $fn . "\n";
	}

	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgcons');
	file_put_contents($file, $fns . "var out = null;\n" . $code . "\nprocess.stdout.write(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same(0, $status, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A call's arguments as the browser's console writes them.
function test_designer_console_arg_text()
{
	$answer = designer_console_test_run(<<<'JS'
var err = new TypeError('x is null');
var circ = { a: 1 }; circ.self = circ;
var el = { nodeType: 1, tagName: 'IMG', id: 'hero', className: 'w-100 rounded' };
out = [
	_sdConsoleArgText(['cart ready', { items: 2, total: 1490 }]),
	_sdConsoleArgText([err]),
	_sdConsoleArgText([null, undefined, 3, true]),
	_sdConsoleArgText(['%s has %d items %c!', 'cart', '2.7', 'color:red']),
	_sdConsoleArgText(['100%']),
	_sdConsoleArgText([circ]),
	_sdConsoleArgText([el]),
	_sdConsoleArgText([function load() {}]),
	_sdConsoleArgText([{ s: new Array(300).join('a') }]).length,
	_sdConsoleArgText([])
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		'cart ready {"items":2,"total":1490}',
		'TypeError: x is null',
		'null undefined 3 true',
		'cart has 2 items !',
		'100%',
		'{"a":1,"self":"[Circular]"}',
		'<img#hero.w-100.rounded>',
		'function load()',
		201,
		'',
	), $answer);
}

// The caller's place: the first frame that is not the hook's own, in
// Chrome's and Firefox's forms; null when no frame has one.
function test_designer_console_stack_frame()
{
	$answer = designer_console_test_run(<<<'JS'
out = [
	_sdConsoleStackFrame("Error\n    at console.log (pg-console-hook.js:12:30)\n    at init (https://site.test/js/slider.js?v=2:42:13)\n    at https://site.test/js/main.js:1:1"),
	_sdConsoleStackFrame("con.log@pg-console-hook.js:12:30\ninit@https://site.test/js/slider.js:7:3\n"),
	_sdConsoleStackFrame("Error\n    at console.log (pg-console-hook.js:12:30)\n    at about:srcdoc:3:9"),
	_sdConsoleStackFrame("Error\n    at <anonymous>"),
	_sdConsoleStackFrame('')
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('url' => 'https://site.test/js/slider.js?v=2', 'line' => 42),
		array('url' => 'https://site.test/js/slider.js', 'line' => 7),
		array('url' => 'about:srcdoc', 'line' => 3),
		null,
		null,
	), $answer);
}

// A row's place: the file's name and line; the canvas document's own
// lines read ":3".
function test_designer_console_place()
{
	$answer = designer_console_test_run(<<<'JS'
out = [
	_sdConsolePlace('https://site.test/js/slider.js?v=2#x', 42),
	_sdConsolePlace('https://site.test/img/team-photo.webp', 0),
	_sdConsolePlace('about:srcdoc', 3),
	_sdConsolePlace('', 0),
	_sdConsolePlace('slider.js', '3'),
	_sdConsolePlace('<anonymous>', 6)
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('slider.js:42', 'team-photo.webp', ':3', '', 'slider.js:3', ''), $answer);
}

// The same message again counts on the last row; "Page loaded again" is
// never the first row nor twice in a row; the list keeps its last rows.
function test_designer_console_add_and_cut()
{
	$answer = designer_console_test_run(<<<'JS'
var rows = [];
_sdConsoleAdd(rows, { level: 'reload', text: '', url: '', line: 0 }, 500);
var a = rows.length;
_sdConsoleAdd(rows, { level: 'warn', text: 'loop', url: 'x.js', line: 3 }, 500);
_sdConsoleAdd(rows, { level: 'warn', text: 'loop', url: 'x.js', line: 3 }, 500);
_sdConsoleAdd(rows, { level: 'warn', text: 'loop', url: 'x.js', line: 3 }, 500);
_sdConsoleAdd(rows, { level: 'warn', text: 'loop', url: 'x.js', line: 4 }, 500);
_sdConsoleAdd(rows, { level: 'reload', text: '', url: '', line: 0 }, 500);
_sdConsoleAdd(rows, { level: 'reload', text: '', url: '', line: 0 }, 500);
var b = rows.map(function (r) { return r.level + r.n; });
var many = [];
for (var i = 0; i < 520; i++) _sdConsoleAdd(many, { level: 'log', text: 'm' + i, url: '', line: 0 }, 500);
out = [a, b, many.length, many[0].text, many[499].text];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(0, array('warn3', 'warn1', 'reload1'), 500, 'm20', 'm519'), $answer);
}

// The counts take the rows after the last "Page loaded again", a repeat
// counting each time; the filter keeps the reload rows.
function test_designer_console_counts_and_filter()
{
	$answer = designer_console_test_run(<<<'JS'
var rows = [
	{ level: 'error', text: 'a', n: 2 },
	{ level: 'reload', n: 1 },
	{ level: 'error', text: 'b', n: 1 },
	{ level: 'warn', text: 'c', n: 3 },
	{ level: 'log', text: 'd', n: 1 },
	{ level: 'info', text: 'e', n: 1 }
];
function lv(list) { return list.map(function (r) { return r.level; }); }
out = [
	_sdConsoleCounts(rows),
	_sdConsoleCounts([]),
	lv(_sdConsoleShown(rows, 'all')),
	lv(_sdConsoleShown(rows, 'error')),
	lv(_sdConsoleShown(rows, 'warn'))
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('all' => 6, 'error' => 1, 'warn' => 3),
		array('all' => 0, 'error' => 0, 'warn' => 0),
		array('error', 'reload', 'error', 'warn', 'log', 'info'),
		array('error', 'reload', 'error'),
		array('reload', 'warn'),
	), $answer);
}

// An inline script's name on the canvas: its file name, safe characters
// only, ending in .js; "inline-<n>.js" without one.
function test_designer_console_source_name()
{
	$answer = designer_console_test_run(<<<'JS'
out = [
	_sdConsoleSourceName('slider.js', 0),
	_sdConsoleSourceName('My Scripts/hero slider', 2),
	_sdConsoleSourceName('', 2),
	_sdConsoleSourceName('x\n//# y', 0),
	_sdConsoleSourceName('app.mjs', 0)
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('slider.js', 'hero-slider.js', 'inline-3.js', 'x-y.js', 'app.mjs'), $answer);
}

// The hook in a stand-in window: console calls reach the sink with their
// place and still reach the original console; an error event, a failed
// image and a refused promise are posted; a report-only policy notice is
// not; run twice it wraps the console once and listens once.
function test_designer_console_hook()
{
	$answer = designer_console_test_run(<<<'JS'
var seen = [], orig = [];
var listeners = {};
var w = {
	console: {
		log: function () { orig.push('log'); }, info: function () {}, warn: function () { orig.push('warn'); }, error: function () {}
	},
	addEventListener: function (t, fn) { (listeners[t] = listeners[t] || []).push(fn); },
	removeEventListener: function (t, fn) { listeners[t] = (listeners[t] || []).filter(function (f) { return f !== fn; }); },
	performance: { getEntriesByName: function (u) { return u === 'https://site.test/a.png' ? [{ responseStatus: 404 }] : []; } }
};
function fire(t, ev) { (listeners[t] || []).forEach(function (fn) { fn(ev); }); }
_sdConsoleHook(w, _sdConsoleArgText, _sdConsoleStackFrame);
w.console.log('queued', 1);
w.__pgConsoleSink = function (e) { seen.push(e); };
_sdConsoleHook(w, _sdConsoleArgText, _sdConsoleStackFrame);
w.console.warn('careful');
fire('error', { target: w, message: 'Uncaught TypeError: boom', filename: 'https://site.test/js/slider.js', lineno: 42 });
fire('error', { target: { nodeType: 1, src: 'https://site.test/a.png' } });
fire('unhandledrejection', { reason: 'nope' });
fire('securitypolicyviolation', { disposition: 'report', effectiveDirective: 'script-src', blockedURI: 'x' });
fire('securitypolicyviolation', { disposition: 'enforce', effectiveDirective: 'img-src', blockedURI: 'https://evil.test/p.gif' });
out = [
	w.__pgConsoleQ.length,
	w.__pgConsoleQ[0].text,
	orig,
	seen.slice(1).map(function (e) { return [e.level, e.kind || '', e.text, e.url, e.line, e.status || 0]; }),
	[seen[0].level, seen[0].text, seen[0].url.indexOf('pgcons') !== -1 && seen[0].line > 0],
	listeners.error.length
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(1, $answer[0]);
	pg_assert_same('queued 1', $answer[1]);
	pg_assert_same(array('log', 'warn'), $answer[2]);
	pg_assert_same(array(
		array('error', '', 'Uncaught TypeError: boom', 'https://site.test/js/slider.js', 42, 0),
		array('error', 'load', '', 'https://site.test/a.png', 0, 404),
		array('error', 'rejection', 'nope', '', 0, 0),
		array('error', 'policy', 'img-src', 'https://evil.test/p.gif', 0, 0),
	), $answer[3]);
	// The warning's place is its caller in the test script, not the hook.
	pg_assert_same(array('warn', 'careful', true), $answer[4]);
	pg_assert_same(1, $answer[5]);
}
