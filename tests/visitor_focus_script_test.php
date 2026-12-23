<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the focus of a visitor who uses the keyboard, in the site's
 * scripts: a comment control that goes with its press (frontend.src.js and
 * its hand-made twin) and the browser AI's summary button
 * (assets/js/pg_ai_summary.js). The code runs under Node with a small
 * stand-in for the page; skips when Node is not available.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in Node and gives what it left in `out`; null when Node cannot
// run.
function visitor_focus_script_test_run($code)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgvf');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $code);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The part of $source between $from (kept) and $to (left out).
function visitor_focus_script_test_part($source, $from, $to)
{
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	return ($end === false) ? '' : substr($source, $start, $end - $start);
}

// "View N more replies", the last "Show more comments" and Delete go away
// with their press; the comment that stands in for them takes the focus.
function test_visitor_focus_moves_to_a_comment_when_its_control_goes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js');
	$min = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.min.js');

	$scripts = array(
		'frontend.src.js' => visitor_focus_script_test_part($source, 'var focus_comment = ', '// "View N more replies"') . ' var F = focus_comment, B = comment_beside;',
		'frontend.min.js' => 'var ' . rtrim(visitor_focus_script_test_part($min, 'pgCF=', 'pgCR='), ',') . '; var F = pgCF, B = pgCB;',
	);

	foreach ($scripts as $name => $code) {
		$out = visitor_focus_script_test_run($code . <<<'JS'

var all = [];
function row(id, at, drawn) {
    var a = {}; var r = { id: id, at: at, a: a, inside: [], contains: function (n) { return n === r || r.inside.indexOf(n) !== -1; },
        getClientRects: function () { return drawn === false ? [] : [1]; }, compareDocumentPosition: function (n) { return n.at > at ? 4 : 2; },
        hasAttribute: function (n) { return n in a; }, setAttribute: function (n, v) { a[n] = v; }, focus: function (o) { r.focused = o; } };
    all.push(r); return r;
}
var document = { querySelectorAll: function () { return all; } };
var first = row('c-1', 1), mine = row('c-2', 2), reply = row('c-3', 3), closed = row('c-4', 4, false), other = row('c-box', 5), next = row('c-5', 6);
mine.inside = [reply]; mine.parentNode = { id: 'list' };
var out = [B(mine).id, B(next).id];
all = [mine, reply]; out.push(B(mine).id);
F(null); F(first); out.push(first.a.tabindex, first.focused);
console.log(JSON.stringify(out));
JS
		);

		if ($out === null) {
			return;
		}

		pg_assert_same(array('c-5', 'c-3', 'list', '-1', array('preventScroll' => true)), $out, $name);
	}

	pg_assert_same(3, substr_count($source, ' focus_comment('), 'frontend.src.js: the three controls hand the focus on');
	pg_assert_same(3, substr_count($min, 'pgCF('), 'frontend.min.js: the three controls hand the focus on');
}

// The summary button stays able to hold the focus while the browser works,
// and hands it to the summary when it goes; a download is told in steps.
function test_visitor_focus_goes_from_the_summary_button_to_the_summary()
{
	$page = <<<'JS'
var told = [], out = null;
function el(tag) {
    var a = {}, c = {}, text = '';
    var e = { tagName: tag, nodeType: 1, a: a, c: c, hidden: false, kids: [], heard: {},
        getAttribute: function (n) { return n in a ? a[n] : null; }, setAttribute: function (n, v) { a[n] = v; }, removeAttribute: function (n) { delete a[n]; }, hasAttribute: function (n) { return n in a; },
        classList: { add: function (n) { c[n] = 1; }, remove: function (n) { delete c[n]; } },
        appendChild: function (k) { e.kids.push(k); if (e === box) { told.push(k.textContent); } }, addEventListener: function (t, f) { e.heard[t] = f; },
        matches: function () { return false; }, closest: function () { return article; }, querySelector: function () { return box; }, focus: function () { document.activeElement = e; } };
    Object.defineProperty(e, 'textContent', { get: function () { return text; }, set: function (v) { text = v; e.kids = []; } });
    return e;
}
var article = el('ARTICLE'), box = el('ASIDE'), button = el('BUTTON');
article.firstChild = { nodeType: 3, nodeValue: 'A long post.', nextSibling: null };
button.parentNode = article; button.disabled = false;
function Element() {} Element.prototype.closest = function () {};
var document = { readyState: 'complete', title: 'Post', activeElement: null, body: el('BODY'), documentElement: el('HTML'),
    querySelectorAll: function () { return [button]; }, querySelector: function () { return null; }, createElement: function (t) { return el(t.toUpperCase()); }, createTextNode: function (t) { return { textContent: t }; }, getElementById: function () { return null; } };
var window = { Promise: Promise, Summarizer: { availability: function () { return Promise.resolve('available'); }, create: function (o) {
    o.monitor({ addEventListener: function (t, f) { for (var i = 0; i <= 100; i++) { f({ loaded: i / 100 }); } } });
    during = [button.disabled, button.a['aria-disabled'], button.a['aria-busy']];
    return Promise.resolve({ summarize: function () { return FAIL ? Promise.reject(new Error('no')) : Promise.resolve('* one\n* two'); } });
} } };
var during = null;
JS;
	$code = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ai_summary.js');
	$end = "\nsetTimeout(function () { button.focus(); button.heard.click({ preventDefault: function () {} }); setTimeout(function () {"
		. " console.log(JSON.stringify([during, document.activeElement === box, box.a.tabindex || '', document.activeElement === button, button.a['aria-disabled'] || '', button.hidden, told.length])); }, 20); }, 20);";

	$out = visitor_focus_script_test_run("var FAIL = false;\n" . $page . "\n" . $code . $end);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, 'true', 'true'), $out[0], 'while the browser works the button is marked, not disabled');
	pg_assert_same(array(true, '-1'), array($out[1], $out[2]), 'the summary takes the focus');
	pg_assert_true($out[6] <= 16, 'the download is told in steps of ten percent, not a hundred times: ' . $out[6]);

	$out = visitor_focus_script_test_run("var FAIL = true;\n" . $page . "\n" . $code . $end);
	pg_assert_same(array(true, '', false), array($out[3], $out[4], $out[5]), 'after a failure the button is ready again and holds the focus');
}
