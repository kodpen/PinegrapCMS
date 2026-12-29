<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The starter design's drawn check boxes and the keyboard
 * (data/backups/english_default/files/scripts.js): the space bar ticks a box
 * as a press of the mouse does, and the label shows what the box holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/starter_dump.php');

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function test_starter_checkbox_answers_mouse_and_space_bar()
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(pg_test_starter_path('english_default', 'files/scripts.js')));
	$from = strpos($source, '    // Checkboxes');
	$to = strpos($source, '    // Radio Buttons', (int) $from);
	pg_assert_true($from !== false && $to !== false, 'the check boxes are found');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	// A label with its box: a click on the box changes it, tells its change
	// and climbs to the label; a click on the label ends as one on the box.
	$script = strtr(<<<'JS'
"use strict";
function node(parent) { return { parent: parent, on: {}, checked: false, active: false }; }
var label = node(null), box = node(label);
function $(n) {
    var it = {
        on: function (name, f) { (n.on[name] = n.on[name] || []).push(f); return it; },
        each: function (f) { f.call(n); return it; },
        find: function () { return $(box); },
        closest: function () { return $(label); },
        prop: function (name, value) { if (value === undefined) { return n.checked; } n.checked = value; return it; },
        addClass: function () { n.active = true; return it; },
        removeClass: function () { n.active = false; return it; },
        toggleClass: function (name, on) { n.active = on; return it; }
    };
    return it;
}
function fire(n, name) { for (; n; n = n.parent) { (n.on[name] || []).forEach(function (f) { f.call(n); }); } }
function press() { box.checked = !box.checked; fire(box, 'click'); fire(box, 'change'); }
function mouse() { (label.on.click || []).forEach(function (f) { f.call(label); }); press(); }
var out = [];
function state() { out.push((box.checked ? 1 : 0) + '' + (label.active ? 1 : 0)); }
(function (find) { var $ = find; %boxes% }(function (s) { return $(typeof s !== 'string' ? s : (/input/.test(s) ? box : label)); }));
press(); state(); press(); state(); mouse(); state(); mouse(); state();
process.stdout.write(out.join(' '));
JS
	, array('%boxes%' => "\n" . substr($source, (int) $from, (int) $to - (int) $from)));

	$file = tempnam(sys_get_temp_dir(), 'pgcheckbox');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	pg_assert_same('11 00 11 00', implode("\n", $out), 'space, space, mouse, mouse: the box and its label');
}
