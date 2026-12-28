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
	return {display: node.attributes.gone ? "none" : (/^(span|a|b|small|time)$/i.test(node.tagName) ? "inline" : "block"), visibility: node.attributes.unseen ? "hidden" : "visible"};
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

// Runs the whole reader on a made-up screen: main's children as the screen,
// the content of a shut <details> not drawn, as in the browser. Answers the
// text's lines.
function assistant_screen_reader_test_read($children)
{
	return assistant_screen_reader_test_node(<<<'JS'
var plain = el;
el = function (tag, attributes, children) {
	var node = plain(tag, attributes, children);
	var names = " " + (node.attributes["class"] || "") + " ";
	node.classList = {contains: function (name) { return names.indexOf(" " + name + " ") !== -1; }};
	node.contains = function (other) {
		for (var at = other; at; at = at.parentElement) { if (at === node) { return true; } }
		return false;
	};
	node.checkVisibility = function () {
		for (var at = node; at.parentElement; at = at.parentElement) {
			var up = at.parentElement;
			if ((up.tagName === "DETAILS") && !up.hasAttribute("open") && (at.tagName !== "SUMMARY")) { return false; }
		}
		return true;
	};
	return node;
};
global.NodeFilter = {SHOW_ELEMENT: 1, FILTER_ACCEPT: 1, FILTER_REJECT: 2};
document.createTreeWalker = function (root, what, filter) {
	var list = [];
	(function walk(parent) {
		parent.childNodes.forEach(function (child) {
			if ((child.nodeType === 1) && (filter.acceptNode(child) === NodeFilter.FILTER_ACCEPT)) { list.push(child); walk(child); }
		});
	})(root);
	return {nextNode: function () { return list.shift() || null; }};
};
JS
	. "\n" . 'var main = el("main", {}, [' . $children . ']);' . <<<'JS'

document.title = "Create Product";
document.querySelector = function (selector) { return (selector === ".software-content") ? main : null; };
document.querySelectorAll = function () { return []; };
document.activeElement = null;
console.log(JSON.stringify(window.pgAssistantWatch.read(el("aside"))
	.split("\n")));
JS
	);
}

// A shut section gives its title, marked as folded, and nothing it holds; an
// open one gives its title as a heading and its fields. A section folded
// inside a shut one is not on the screen.
function test_assistant_screen_reader_folded_sections()
{
	$got = assistant_screen_reader_test_read('el("details", {}, [el("summary", {}, [el("i", {}, []), "Product Form"]), el("input", {type: "checkbox", "aria-label": "Enable Product Form"}), el("details", {}, [el("summary", {}, ["Inner"])])]),'
		. 'el("details", {open: ""}, [el("summary", {}, ["Proof"]), el("input", {type: "text", "aria-label": "Proof text", value: "Yes"})]),'
		. 'el("details", {}, [el("summary", {}, [el("h4", {}, ["Tickets"]), " 2 ", el("code", {"data-pg-secret": ""}, ["MADE-UP-7"])])]),'
		. 'el("details", {"data-pg-secret": ""}, [el("summary", {}, ["MADE-UP-8"])]),'
		. 'el("details", {}, [el("summary", {}, [])])');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array(
		'Screen: Create Product',
		'Folded section: Product Form',
		'Heading: Proof',
		'Field: Proof text = Yes',
		'Folded section: Tickets 2 (not read)',
	), $got);
}

// A button that folds a part of the page names it as folded while it is
// shut; a menu's button stays a button.
function test_assistant_screen_reader_folded_by_button()
{
	$got = assistant_screen_reader_test_read('el("div", {"class": "card-header"}, [el("button", {"data-bs-toggle": "collapse", "aria-expanded": "false"}, ["Options"])]),'
		. 'el("button", {"data-bs-toggle": "collapse", "aria-expanded": "true"}, ["Limits"]),'
		. 'el("a", {href: "#more", "data-bs-toggle": "collapse", "aria-expanded": "false"}, ["More", el("span", {"class": "material-icons"}, ["expand_more"])]),'
		. 'el("button", {"data-bs-toggle": "menu", "aria-expanded": "false"}, ["Add"])');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('Screen: Create Product', 'Folded section: Options', 'Button: Limits', 'Folded section: More', 'Button: Add'), $got);
}

// A card's header is its title: told once, without the buttons and fields
// drawn in it, which have lines of their own.
function test_assistant_screen_reader_card_titles()
{
	$got = assistant_screen_reader_test_read('el("div", {"class": "card-header"}, [el("i", {}, []), el("span", {}, ["Stock and order quantity"])]),'
		. 'el("div", {"class": "card-header"}, [el("h5", {}, ["Images"]), el("button", {}, ["Add"])]),'
		. 'el("div", {"class": "card-header"}, [el("span", {}, ["Offer"]), el("button", {}, ["Save"]), el("label", {}, ["Enabled"]), el("input", {type: "checkbox", "aria-label": "Enabled", checked: true})]),'
		. 'el("div", {"class": "card-header"}, ["Key ", el("code", {"data-pg-secret": ""}, ["MADE-UP-9"])]),'
		. 'el("div", {"class": "card-header", gone: 1}, ["Not drawn"])');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array(
		'Screen: Create Product',
		'Heading: Stock and order quantity',
		'Heading: Images',
		'Button: Add',
		'Heading: Offer',
		'Button: Save',
		'Field: Enabled = on',
		'Heading: Key (not read)',
	), $got);
}

// What is drawn as plain text is told where it stands: a figure and its
// name, an empty state, a field's error, a paragraph with its link, a
// dialog's question; a chart by its label. What another line says already
// is not said twice.
function test_assistant_screen_reader_plain_text()
{
	$got = assistant_screen_reader_test_read('el("dl", {}, [el("dt", {}, ["Total sales"]), el("dd", {}, [el("b", {}, ["$1,250"]), " today"])]),'
		. 'el("p", {"class": "pg-empty"}, ["No orders between these dates"]),'
		. 'el("label", {}, ["Name of nothing"]),'
		. 'el("div", {}, [el("input", {type: "text", "aria-label": "Price", value: "abc"}), el("div", {"class": "invalid-feedback"}, ["Enter a number."])]),'
		. 'el("p", {}, ["See ", el("a", {href: "/x"}, ["the help"]), " first."]),'
		. 'el("p", {}, [el("a", {href: "/y"}, ["Only a link"]), " · ", el("span", {}, [el("a", {href: "/z"}, ["Another"])])]),'
		. 'el("button", {}, [el("span", {}, ["Save"])]),'
		. 'el("div", {role: "alert"}, [el("p", {}, ["Saved."])]),'
		. 'el("h2", {}, [el("span", {}, ["Orders"])]),'
		. 'el("div", {role: "img", "aria-label": "Sales, 7 days: 3, 5, 0"}, [el("div", {}, ["3"])]),'
		. 'el("span", {"class": "material-icons"}, ["expand_more"]),'
		. 'el("p", {}, ["Key: ", el("span", {"data-pg-secret": ""}, ["MADE-UP-9"])]),'
		. 'el("p", {gone: 1}, ["Not drawn"])');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array(
		'Screen: Create Product',
		'Text: Total sales',
		'Text: $1,250 today',
		'Text: No orders between these dates',
		'Text: Name of nothing',
		'Field: Price = abc',
		'Text: Enter a number.',
		'Text: See the help first.',
		'Link: the help',
		'Link: Only a link',
		'Link: Another',
		'Button: Save',
		'Notice: Saved.',
		'Heading: Orders',
		'Picture: Sales, 7 days: 3, 5, 0',
		'Text: Key: (not read)',
	), $got);
}

// On a screen too long to be told whole, the longest texts go, after the
// help lines and before anything else; a figure stays.
function test_assistant_screen_reader_text_never_pushes_out()
{
	$got = assistant_screen_reader_test_node('function x(n) { return new Array(n + 1).join("x"); }'
		. 'console.log(JSON.stringify(T.fitHelp(["Field: A = " + x(11300), "Text: " + x(700), "Help: " + x(60), "Text: Total $5", "Button: Save"]).map(function (line) { return line.slice(0, 14); })));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('Field: A = xxx', 'Text: Total $5', 'Button: Save'), $got);
}

// A text a field is named or explained by is told with the field; one
// without an id is told though the screen has such fields.
function test_assistant_screen_reader_text_said_with_its_field()
{
	$got = assistant_screen_reader_test_read('el("div", {id: "n"}, ["Price without tax"]), el("div", {id: "h", "class": "form-text"}, ["In dollars."]), el("p", {}, ["Not saved yet"])]);'
		. 'var field = el("input", {type: "text", "aria-labelledby": "n", "aria-describedby": "h", value: "5"});'
		. 'main.childNodes.push(field); field.parentElement = main; main.querySelectorAll = function () { return [field]; };'
		. 'document.getElementById = function (id) { return main.childNodes.filter(function (node) { return node.id === id; })[0] || null; }; void([');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('Screen: Create Product', 'Text: Not saved yet', 'Field: Price without tax = 5', 'Help: In dollars.'), $got);
}

// A yes or no drawn as an icon is said by the icon's label; an icon without
// one is no word.
function test_assistant_screen_reader_icon_with_a_label()
{
	$got = assistant_screen_reader_test_node('console.log(JSON.stringify({'
		. 'yes: T.words(el("td", {}, [el("i", {role: "img", "aria-label": "Yes", "class": "material-icons"}, ["task_alt"])])),'
		. 'none: T.words(el("td", {}, [el("i", {role: "img"}, []), "A"]))'
		. '}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('yes' => 'Yes', 'none' => 'A'), $got);
}

// A table of $count rows for assistant_screen_reader_test_read(); $row is
// JavaScript that answers row i: array(attributes, cells).
function assistant_screen_reader_test_table($count, $row)
{
	return '(function () { var rows = []; for (var i = 1; i <= ' . (int) $count . '; i++) { var of = ' . $row . '; var made = el("tr", of[0], of[1].map(function (cell) { return el("td", cell[0], [cell[1]]); })); made.cells = made.childNodes; rows.push(made); }'
		. ' var table = el("table", {}, rows); table.rows = table.childNodes; return table; })()';
}

// A long table gives its first 50 rows in full and the others by the
// record's id and name, wherever the list's name column stands.
function test_assistant_screen_reader_long_table()
{
	$got = assistant_screen_reader_test_read(assistant_screen_reader_test_table(100, '[{"data-pg-id": 200 + i, "data-pg-ref-label": "SKU" + i}, [[{"data-pg-col": "id"}, "SKU" + i], [{"data-pg-col": "image"}, "No image"], [{"data-pg-col": "seo"}, "19"], [{"data-pg-col": "short_description"}, "Mug " + i], [{"data-pg-col": "price"}, "$5"]]]'));

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same('Table (100 rows shown, the first 50 in full here, the others by id and name alone)', $got[1]);
	pg_assert_same('Row: SKU50 | No image | 19 | Mug 50 | $5', $got[51]);
	pg_assert_same('Row by name: 251 | SKU51 | Mug 51', $got[52]);
	pg_assert_same('Row by name: 300 | SKU100 | Mug 100', $got[101]);
	pg_assert_same(102, count($got), 'no row is left out');
}

// A secret cell says nothing in a short line either, though the row's label
// holds it; a label drawn in no name column is added; a table without the
// list's marks tells its first two cells.
function test_assistant_screen_reader_long_table_names()
{
	$read = function ($row) {
		$got = assistant_screen_reader_test_read(assistant_screen_reader_test_table(51, $row));

		return ($got === null) ? null : ($got[52] ?? $got);
	};
	$secret = $read('[{"data-pg-id": i, "data-pg-ref-label": "KEY-77"}, [[{"data-pg-col": "code", "data-pg-secret": ""}, "KEY-77"], [{"data-pg-col": "name"}, "Ada"]]]');

	if ($secret === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same('Row by name: 51 | (not read) | Ada', $secret);
	pg_assert_same('Row by name: 51 | Contact form | REF51', $read('[{"data-pg-id": i, "data-pg-ref-label": "REF" + i}, [[{"data-pg-col": "custom_form"}, "Contact form"], [{"data-pg-col": "reference_code"}, "REF" + i], [{"data-pg-col": "status"}, "Complete"]]]'));
	pg_assert_same('Row by name: 51 | Ada', $read('[{"data-pg-id": i, "data-pg-ref-label": "Not drawn"}, [[{"data-pg-col": "name"}, "Ada"], [{"data-pg-col": "role"}, "User"]]]'));
	pg_assert_same('Row by name: Mug 51 | 7', $read('[{}, [[{}, "Mug " + i], [{}, "7"], [{}, "$5"]]]'));
}

// The short lines take the room the rest of the screen leaves; the rows
// without room are counted, and nothing else goes for them.
function test_assistant_screen_reader_long_table_room()
{
	$row = '[{"data-pg-id": i}, [[{"data-pg-col": "name"}, "Mug " + i + " " + "x".repeat(40)], [{}, "y".repeat(110)]]]';
	$got = assistant_screen_reader_test_read(assistant_screen_reader_test_table(3000, $row) . ', el("p", {}, ["Total $900"]), el("button", {}, ["Save"])');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	$named = count(preg_grep('/^Row by name: /', $got));

	pg_assert_true($named > 20, 'some rows by name: ' . $named);
	pg_assert_same(50, count(preg_grep('/^Row: /', $got)));
	pg_assert_same(array('Rows not read: ' . (2950 - $named) . ' more rows stand on the screen below these, so a record missing above may still be on it'), array_values(preg_grep('/^Rows not read: /', $got)));
	pg_assert_same(array('Text: Total $900', 'Button: Save'), array_slice($got, -2), 'the screen below the table is told');
	pg_assert_true(mb_strlen(implode("\n", $got)) <= 12000 - 16);

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen_view.php');
	pg_assert_same(implode("\n", $got), ws_talk_screen_view_clean(implode("\n", $got)), 'the server leaves nothing out');
}

// A button drawn twice for two widths is told once; two equal rows of a
// table are two rows.
function test_assistant_screen_reader_equal_rows()
{
	$got = assistant_screen_reader_test_read('el("button", {}, ["Save"]), el("button", {}, ["Save"]),'
		. '(function () { var row = function () { var made = el("tr", {}, [el("td", {}, ["Mug"]), el("td", {}, ["2"])]); made.cells = made.childNodes; return made; };'
		. ' var table = el("table", {}, [row(), row()]); table.rows = table.childNodes; return table; })()');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('Screen: Create Product', 'Button: Save', 'Table (2 rows shown)', 'Row: Mug | 2', 'Row: Mug | 2'), $got);
}
