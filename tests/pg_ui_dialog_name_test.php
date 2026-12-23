<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A panel dialog or drawer without a name of its own is named by its title
 * when it opens (nameByTitle() in assets/js/pg_ui.js); one that has a name
 * keeps it. Run under Node against a small fake document.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_pg_ui_dialog_is_named_by_its_title()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pguiname');
	file_put_contents($file, 'var SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_ui.js') . ', "utf8");
var listeners = {}, ids = { there: {} };
var doc = {
	body: {}, activeElement: null,
	addEventListener: function (type, fn) { (listeners[type] = listeners[type] || []).push(fn); },
	getElementById: function (id) { return ids[id] || null; },
	querySelector: function () { return null; }, querySelectorAll: function () { return []; }
};
new Function("window", "document", SOURCE)({ document: doc, bootstrap: { Dialog: function () {} } }, doc);
function open(kind, attributes, title) {
	var el = { tagName: "DIALOG", open: true, attributes: attributes, matches: function () { return true; },
		getAttribute: function (name) { return name in attributes ? attributes[name] : null; },
		setAttribute: function (name, value) { attributes[name] = value; },
		querySelector: function (selector) { return selector.indexOf("." + kind + "-title") !== -1 ? title : null; } };
	(listeners["show.bs." + kind] || []).forEach(function (fn) { fn({ type: "show.bs." + kind, target: el }); });
	return attributes["aria-labelledby"] || attributes["aria-label"] || null;
}
var fresh = { id: "" };
console.log(JSON.stringify([
	open("drawer", {}, { id: "own" }),
	open("dialog", {}, fresh) === fresh.id && fresh.id !== "",
	open("dialog", { "aria-label": "Preview" }, { id: "own" }),
	open("dialog", { "aria-labelledby": "there" }, { id: "own" }),
	open("dialog", { "aria-labelledby": "gone" }, { id: "own" }),
	open("dialog", {}, null)
]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array('own', true, 'Preview', 'there', 'own', null), json_decode(implode("\n", $out), true), implode("\n", $out));
}
