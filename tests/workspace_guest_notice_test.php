<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guest page's own notice (toast() in assets/js/workspace_guest.js): its
 * words come into the live region a moment after it is there, each time, so a
 * screen reader says the first notice and one that repeats, and leave it with
 * the notice. Runs the function in Node on a small stand-in document.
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

function test_workspace_guest_notice_is_said_each_time()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');
	pg_assert_same(1, preg_match('/\n    var toastTimer = null;.*?\n    function toast\(message\) \{.*?\n    \}\n/s', $js, $m), 'the function is found');

	@exec('node --version 2>&1', $version, $code);
	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pg_guest_notice_') . '.js';
	file_put_contents($file, <<<'JS'
var now = 0, timers = [], seq = 0, box = null;
function setTimeout(fn, ms) { timers.push({ id: ++seq, at: now + ms, fn: fn }); return seq; }
function clearTimeout(id) { timers = timers.filter(function (t) { return t.id !== id; }); }
function pass(ms) {
    var end = now + ms, due;
    while ((due = timers.filter(function (t) { return t.at <= end; }).sort(function (a, b) { return a.at - b.at; })[0])) {
        clearTimeout(due.id); now = due.at; due.fn();
    }
    now = end;
}
function el(tag, cls, text) {
    var node = { attrs: {}, children: [], cls: cls ? [cls] : [], textContent: text || '',
        setAttribute: function (k, v) { this.attrs[k] = v; }, removeAttribute: function (k) { delete this.attrs[k]; },
        appendChild: function (c) { this.children.push(c); this.firstChild = this.children[0]; return c; } };
    node.classList = { add: function (c) { if (node.cls.indexOf(c) < 0) { node.cls.push(c); } }, remove: function (c) { node.cls = node.cls.filter(function (x) { return x !== c; }); } };
    return node;
}
var document = { getElementById: function () { return box; }, body: { appendChild: function (n) { box = n; } } };
// What a screen reader finds in the live region.
function read() { return (box.attrs['aria-hidden'] ? '' : box.textContent) + box.children.map(function (c) { return c.attrs['aria-hidden'] ? '' : c.textContent; }).join(''); }
function shown() { return box.cls.indexOf('show') > -1; }
JS
		. $m[0] . <<<'JS'

var out = [];
toast('Refused'); out.push(['asked', read(), shown(), box.attrs.role]); pass(150); out.push(['said', read()]);
pass(2000); toast('Refused'); out.push(['again', read(), shown()]); pass(150); out.push(['said again', read()]);
pass(3000); out.push(['its whole time', read(), shown()]); pass(1000); out.push(['gone', read(), shown()]);
toast('One'); toast('Two'); pass(150); out.push(['the last of two', read(), shown()]);
console.log(JSON.stringify(out));
JS
	);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	pg_assert_same(array(
		array('asked', '', true, 'status'), array('said', 'Refused'),
		array('again', '', true), array('said again', 'Refused'),
		array('its whole time', 'Refused', true), array('gone', '', false),
		array('the last of two', 'Two', true),
	), json_decode(implode("\n", $out), true), implode("\n", $out));
}
