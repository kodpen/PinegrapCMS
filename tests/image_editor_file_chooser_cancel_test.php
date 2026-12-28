<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's cancel listener (assets/js/pg_image_editor.js,
 * run under Node on an editor built against stand-in elements): Cancel in the
 * computer's file chooser sends the file input a cancel event that bubbles to
 * the canvas's dialog and is no close request; a cancel of the dialog itself
 * (a back gesture) is held and taken as Escape. A hidden file input stays out
 * of sight whatever the page's theme gives its inputs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The script: an editor built by its own build(), then the events.
function image_editor_file_chooser_cancel_script()
{
	return <<<'JS'
function none() {}

function Node(tag) {
    this.tagName = String(tag).toUpperCase();
    this.children = [];
    this.on = {};
    this.style = { setProperty: none };
    this.classList = { add: none, remove: none, toggle: none, contains: function () { return false; } };
}
Node.prototype.appendChild = function (n) { n.parentNode = this; this.children.push(n); return n; };
Node.prototype.setAttribute = Node.prototype.removeAttribute = Node.prototype.focus = Node.prototype.showModal = none;
Node.prototype.querySelector = function () { return new Node('button'); };
Node.prototype.addEventListener = function (type, fn) { (this.on[type] = this.on[type] || []).push(fn); };
Node.prototype.send = function (type, bubbles) {
    var ev = { type: type, target: this, bubbles: bubbles, held: 0, preventDefault: function () { this.held++; } };
    for (var n = this; n; n = bubbles ? n.parentNode : null) {
        ev.currentTarget = n;
        (n.on[type] || []).forEach(function (fn) { fn.call(n, ev); });
    }
    return ev.held;
};

global.window = global;
global.addEventListener = none;
global.document = {
    activeElement: null, addEventListener: none, querySelectorAll: function () { return []; }, body: new Node('body'), documentElement: new Node('html'),
    createElement: function (tag) { return new Node(tag); },
    createElementNS: function (ns, tag) { return new Node(tag); },
    createTextNode: function () { return new Node('#text'); }
};
window.PgImageEditorModel = require(process.argv[2] + 'pg_image_editor_model.js');
require(process.argv[2] + 'pg_image_editor.js');

var Editor = window.PgImageEditor.parts.Editor;
var e = Object.create(Editor.prototype), out = {}, input;

e.opts = { theme: 'light' };
e.tools = { mini: false };
e.fxId = 'fx';
e.escapes = 0;
e.buildHead = function () { return { root: new Node('header') }; };
e.renderSave = e.renderTools = e.render = none;
e.onEscape = function () { this.escapes++; };
e.build();

input = e.root.appendChild(new Node('input'));
out.chooser = [input.send('cancel', true), e.escapes];
out.chooserAgain = [input.send('cancel', true), e.escapes];
out.own = [e.dialog.send('cancel', false), e.escapes];

// The input stays in the canvas after Cancel, out of sight.
var el = window.PgImageEditor.parts.el;
out.hidden = [el('input', { type: 'file', hidden: true }).style.display, el('input', { type: 'file' }).style.display || ''];
console.log(JSON.stringify(out));
JS;
}

function test_image_editor_file_chooser_cancel_is_no_escape()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgiecancel');
	file_put_contents($file, image_editor_file_chooser_cancel_script());

	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/') . ' 2>&1', $out, $code);
	@unlink($file);

	$r = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($r), 'the script ran: ' . implode("\n", $out));

	if (!is_array($r)) {
		return;
	}

	pg_assert_same(array(0, 0), $r['chooser'], 'Cancel in the file chooser leaves the canvas as it is');
	pg_assert_same(array(0, 0), $r['chooserAgain'], 'a second time too');
	pg_assert_same(array(1, 1), $r['own'], 'a close request of the dialog itself is held and taken as Escape');
	pg_assert_same(array('none', ''), $r['hidden'], 'a hidden file input is hidden by its own style, a shown one is not');
}
