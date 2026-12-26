<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reader of "Watch my screen"
 * (assets/js/pg_assistant_watch.js), run under Node on a small stand-in for
 * the page: a secret part inside a cell, a notice or a button is not told,
 * a cell with a hidden input keeps its words, and a shut drawer is not
 * read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script under Node with el(tag, attributes, children) making the
// page's elements and T the reader's helpers; answers its JSON, null
// without Node.
function assistant_screen_reader_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgread');

	if ($file === false) {
		return null;
	}

	$page = <<<'JS'
global.document = {addEventListener: function () {}};
global.window = {getComputedStyle: function (node) {
	return {display: node.attributes.gone ? "none" : "block", visibility: node.attributes.unseen ? "hidden" : "visible"};
}};
function el(tag, attributes, children) {
	var node = {nodeType: 1, tagName: tag.toUpperCase(), attributes: attributes || {}, childNodes: [], parentElement: null};
	["type", "name", "id", "value", "checked", "disabled"].forEach(function (key) {
		if (key in node.attributes) { node[key] = node.attributes[key]; }
	});
	node.hidden = !!node.attributes.hidden;
	node.getAttribute = function (key) { return (key in node.attributes) ? node.attributes[key] : null; };
	node.hasAttribute = function (key) { return key in node.attributes; };
	node.closest = function (selector) {
		var key = (selector === "[data-pg-secret]") ? "data-pg-secret" : "";
		for (var at = node; at; at = at.parentElement) {
			if (key && at.hasAttribute(key)) { return at; }
		}
		return null;
	};
	node.getClientRects = function () { return node.attributes.gone ? [] : [{}]; };
	(children || []).forEach(function (child) {
		var made = (typeof child === "string") ? {nodeType: 3, nodeValue: child} : child;
		if (made.nodeType === 1) { made.parentElement = node; }
		node.childNodes.push(made);
	});
	return node;
}
JS;
	file_put_contents($file, $page . "\n" . 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch.js') . ');' . "\n"
		. 'var T = window.pgAssistantWatch.told;' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A secret part inside a cell, a notice or a button says "(not read)", and
// the words around it stay.
function test_assistant_screen_reader_secret_inside()
{
	$got = assistant_screen_reader_test_node('console.log(JSON.stringify({'
		. 'cell: T.words(el("td", {}, ["Key ", el("code", {"data-pg-secret": ""}, ["MADE-UP-1"])])),'
		. 'deep: T.words(el("div", {role: "alert"}, ["Copy it now: ", el("p", {}, [el("span", {"data-pg-secret": ""}, [el("b", {}, ["MADE-UP-2"])])]), "Done"])),'
		. 'button: T.name(el("button", {}, ["Copy ", el("code", {"data-pg-secret": ""}, ["MADE-UP-3"])])),'
		. 'label: T.words(el("label", {}, ["Name ", el("input", {type: "text", value: "Ada"}), el("b", {"data-pg-secret": ""}, ["MADE-UP-5"])]), 120, true),'
		. 'field: T.words(el("td", {}, [el("input", {type: "password", value: "MADE-UP-4"})]))'
		. '}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same('Key (not read)', $got['cell']);
	pg_assert_same('Copy it now: (not read) Done', $got['deep']);
	pg_assert_same('Copy (not read)', $got['button']);
	pg_assert_same('(not read)', $got['field']);
	pg_assert_same('Name (not read)', $got['label'], 'a label around its field says no value');
}

// A cell's words and its fields' values together, in their order; a hidden
// input or part adds nothing and takes nothing away.
function test_assistant_screen_reader_cell()
{
	$got = assistant_screen_reader_test_node('console.log(JSON.stringify({'
		. 'hidden: T.words(el("td", {}, [el("input", {type: "hidden", value: "77"}), "Blue mug"])),'
		. 'both: T.words(el("td", {}, ["Stock ", el("input", {type: "text", value: "12"}), " pieces"])),'
		. 'gone: T.words(el("td", {}, ["Shown", el("input", {type: "text", value: "not shown", gone: 1}), el("span", {unseen: 1}, ["unseen"])])),'
		. 'radio: T.words(el("td", {}, [el("input", {type: "radio", checked: false}), "No"]))'
		. '}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same('Blue mug', $got['hidden']);
	pg_assert_same('Stock 12 pieces', $got['both']);
	pg_assert_same('Shown', $got['gone']);
	pg_assert_same('No', $got['radio']);
}

// A shut drawer keeps its place on the page but is not seen: not read. A
// button drawn as an input is named by its value.
function test_assistant_screen_reader_shown()
{
	$got = assistant_screen_reader_test_node('console.log(JSON.stringify({'
		. 'open: T.shown(el("div", {}, ["x"])), shut: T.shown(el("div", {unseen: 1}, ["x"])), gone: T.shown(el("div", {gone: 1}, ["x"])),'
		. 'save: T.name(el("input", {type: "submit", value: "Save"}))'
		. '}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_true($got['open']);
	pg_assert_false($got['shut'], 'a shut drawer');
	pg_assert_false($got['gone']);
	pg_assert_same('Save', $got['save']);
}

// Fields never read by their name, the mark missing.
function test_assistant_screen_reader_secret_names()
{
	$secret = array('card_verification_number', 'subscription_key', 'license_key', 'smtp_pwd', 'cc-number', 'cc-csc', 'one-time-code', 'recovery_code', 'api_key', 'signing_key');
	$plain = array('keywords', 'product_code', 'shipping_method', 'pinned', 'account_id', 'offer_code', 'zip_code');
	$got = assistant_screen_reader_test_node('var out = {}; ' . json_encode(array_merge($secret, $plain)) . '.forEach(function (name) { out[name] = T.secret(el("input", {type: "text", name: name, value: "x"})); }); console.log(JSON.stringify(out));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);

	foreach ($secret as $name) {
		pg_assert_true($got[$name], $name);
	}

	foreach ($plain as $name) {
		pg_assert_false($got[$name], $name);
	}
}

// A long screen is cut with "N more", and still says what has the focus.
function test_assistant_screen_reader_cut_keeps_focus()
{
	$got = assistant_screen_reader_test_node('var lines = []; for (var i = 0; i < 400; i++) { lines.push("Row: " + i + " " + "x".repeat(100)); }'
		. ' var text = T.joined(lines, "Focused: field Name = Ada"); console.log(JSON.stringify({text: text, short: T.joined(["Screen: A"], "Focused: button Save")}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same("Screen: A\nFocused: button Save", $got['short']);
	pg_assert_true(strlen($got['text']) <= 12000);

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen_view.php');
	$lines = explode("\n", ws_talk_screen_view_clean($got['text']));
	$rows = count($lines) - 2;

	pg_assert_same('Focused: field Name = Ada', $lines[$rows]);
	pg_assert_same((400 - $rows) . ' more', $lines[$rows + 1]);
}

// A field's help lines are the visible .form-text its aria-describedby
// names, a radio's also by its fieldset; a hidden, secret or other element is
// not told.
function test_assistant_screen_reader_help()
{
	$got = assistant_screen_reader_test_node(<<<'JS'
var made = {};
function help(id, className, attributes, children) {
	var node = el("div", attributes, children);
	node.classList = {contains: function (name) { return (" " + className + " ").indexOf(" " + name + " ") !== -1; }};
	made[id] = node;
}
document.getElementById = function (id) { return made[id] || null; };
help("a", "form-text mt-0", {}, ["Shown in the cart."]);
help("b", "form-text", {gone: 1}, ["Not drawn."]);
help("c", "invalid-feedback", {}, ["Not a help line."]);
help("d", "form-text", {}, ["Asked once."]);
help("e", "form-text", {"data-pg-secret": ""}, ["MADE-UP-6"]);
var group = el("fieldset", {"aria-describedby": "d"}, []);
var radio = el("input", {type: "radio"});
radio.closest = function (selector) { return (selector === "fieldset[aria-describedby]") ? group : null; };
console.log(JSON.stringify({
	named: T.help(el("input", {type: "text", "aria-describedby": "a b c e missing"})),
	none: T.help(el("input", {type: "text"})),
	radio: T.help(radio)
}));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('Help: Shown in the cart.'), $got['named']);
	pg_assert_same(array(), $got['none']);
	pg_assert_same(array('Help: Asked once.'), $got['radio']);
}

// On a screen too long to be told whole, only as many help lines go as it
// takes: one told before first, then from the top; nothing else goes.
function test_assistant_screen_reader_help_never_pushes_out()
{
	$got = assistant_screen_reader_test_node('function x(n) { return "Field: Text = " + new Array(n).join("x"); }'
		. 'var tail = ["Field: A = 1", "Help: Shared line of both.", "Field: B = 1", "Help: Shared line of both.", "Field: C = 1", "Help: Last line."];'
		. 'function run(n) { return T.fitHelp([x(n)].concat(tail)).slice(1); }'
		. 'console.log(JSON.stringify({short: run(100), repeat: run(11680), top: run(11710), all: run(11900)}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(6, count($got['short']));
	pg_assert_same(array('Field: A = 1', 'Help: Shared line of both.', 'Field: B = 1', 'Field: C = 1', 'Help: Last line.'), $got['repeat']);
	pg_assert_same(array('Field: A = 1', 'Field: B = 1', 'Field: C = 1', 'Help: Last line.'), $got['top']);
	pg_assert_same(array('Field: A = 1', 'Field: B = 1', 'Field: C = 1'), $got['all']);
}
