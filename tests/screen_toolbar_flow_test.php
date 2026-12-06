<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The script in backend.src.js that keeps the shared screen toolbar's markup
 * in its drawn order where reading-flow is unknown (Firefox, Safari): run in
 * Node on a stand-in DOM built from pg_screen_toolbar()'s markup, from 768 px
 * up the parts follow the wide bar (primary, secondary, grow, search, the
 * rest of the search slot, view, overflow), below it the rows' markup comes
 * back as written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The bar's markup as a tree: class list, the text of a leaf, the children.
function screen_toolbar_flow_tree($node)
{
	$kids = array();

	foreach ($node->childNodes as $child) {
		if ($child->nodeType === XML_ELEMENT_NODE) {
			$kids[] = screen_toolbar_flow_tree($child);
		}
	}

	return array(
		'cls'  => $node->getAttribute('class'),
		'text' => $kids ? '' : trim($node->textContent),
		'kids' => $kids,
	);
}

// Arranges the bar wide, then narrow, in Node with the order the panel's CSS
// gives each item from 768 px up (a part's controls its slot's place, the
// grow 3, the rest 0). Returns the leaves' text in markup order (a row left
// empty draws nothing) and the markup's shape, before, wide and narrow; null when Node cannot run.
function screen_toolbar_flow_run($html)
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

	$doc = new DOMDocument();
	@$doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
	$bar = $doc->getElementsByTagName('nav')->item(0);
	pg_assert_true($bar !== null, 'the bar is drawn');

	if ($bar === null) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($source, '// pg-toolbar-flow:start');
	$end = strpos($source, '// pg-toolbar-flow:end');
	pg_assert_true($start !== false && $end !== false, 'the flow block is marked in backend.src.js');

	if ($start === false || $end === false) {
		return null;
	}

	$script = 'function El(t) {' . "\n"
		. '    var self = this; this.cls = String(t.cls || "").split(/\s+/).filter(Boolean); this.text = t.text; this.parent = null; this.children = [];' . "\n"
		. '    this.classList = { contains: function (c) { return self.cls.indexOf(c) !== -1; } };' . "\n"
		. '    t.kids.forEach(function (k) { self.appendChild(new El(k)); });' . "\n"
		. '}' . "\n"
		. 'Object.defineProperty(El.prototype, "firstElementChild", { get: function () { return this.children[0] || null; } });' . "\n"
		. 'El.prototype.appendChild = function (n) { if (n.parent) { var a = n.parent.children; a.splice(a.indexOf(n), 1); } n.parent = this; this.children.push(n); return n; };' . "\n"
		. 'function leaves(el) { return el.children.length ? [].concat.apply([], el.children.map(leaves)) : (isRow(el) ? [] : [el.text]); }' . "\n"
		. 'function shape(el) { return el.cls.join(".") + (el.children.length ? "(" + el.children.map(shape).join(",") + ")" : ":" + el.text); }' . "\n"
		. 'function wideOrder(el) { var at = el.parent && el.parent.cls.join(" ").match(/pg-toolbar-at-(\d)/); return at ? +at[1] : (el.classList.contains("pg-toolbar-grow") ? 3 : 0); }' . "\n"
		. "\n" . substr($source, $start, $end - $start) . "\n"
		. 'var bar = new El(' . json_encode(screen_toolbar_flow_tree($bar), JSON_UNESCAPED_UNICODE) . ');' . "\n"
		. 'var result = { before: { leaves: leaves(bar), shape: shape(bar) } };' . "\n"
		. 'arrange(bar, true, wideOrder); result.wide = { leaves: leaves(bar), shape: shape(bar) };' . "\n"
		. 'arrange(bar, true, wideOrder); result.again = { leaves: leaves(bar), shape: shape(bar) };' . "\n"
		. 'arrange(bar, false, function () { return 0; }); result.narrow = { leaves: leaves(bar), shape: shape(bar) };' . "\n"
		. 'console.log(JSON.stringify(result));';

	$file = @tempnam(sys_get_temp_dir(), 'pgflow');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_screen_toolbar_flow_every_slot()
{
	$result = screen_toolbar_flow_run(pg_screen_toolbar(array(
		'primary'   => '<i>primary</i>',
		'secondary' => '<i>secondary</i>',
		'grow'      => '<select><option>grow</option></select>',
		'search'    => array('<label class="pg-toolbar-search">search</label>', '<i>sort</i>'),
		'view'      => '<i>view</i>',
		'overflow'  => array('<i data-bs-toggle="menu">menu</i>', '<i>export</i>'),
	)));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('primary', 'search', 'menu', 'secondary', 'grow', 'sort', 'view', 'export'), $result['before']['leaves'], 'the markup is in the phone\'s rows');
	pg_assert_same(array('primary', 'secondary', 'grow', 'search', 'sort', 'view', 'menu', 'export'), $result['wide']['leaves'], 'from 768 px up the markup is the drawn order');
	pg_assert_same($result['wide']['shape'], $result['again']['shape'], 'arranging twice changes nothing');
	pg_assert_same($result['before']['shape'], $result['narrow']['shape'], 'below 768 px the rows come back as written');
}

function test_screen_toolbar_flow_fact_grow_and_tools_inside_the_head()
{
	// A fact grow ends the markup; on a wide bar it sits between the tools.
	$result = screen_toolbar_flow_run(pg_screen_toolbar(array(
		'primary'   => '<i>primary</i>',
		'secondary' => '<i>secondary</i>',
		'grow'      => '<span>fact</span>',
		'search'    => '<label class="pg-toolbar-search">search</label>',
	)));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('primary', 'search', 'secondary', 'fact'), $result['before']['leaves']);
	pg_assert_same(array('primary', 'secondary', 'fact', 'search'), $result['wide']['leaves']);
	pg_assert_same($result['before']['shape'], $result['narrow']['shape']);

	// No primary and no search: the tools row sits inside the head before ⋯.
	$result = screen_toolbar_flow_run(pg_screen_toolbar(array(
		'secondary' => '<i>secondary</i>',
		'view'      => '<i>view</i>',
		'overflow'  => '<i data-bs-toggle="menu">menu</i>',
	)));

	pg_assert_same(array('secondary', '', 'view', 'menu'), $result['wide']['leaves'], 'the empty spacer grow at its place');
	pg_assert_same($result['before']['shape'], $result['narrow']['shape']);
}

function test_screen_toolbar_flow_hand_written_bar()
{
	// A hand-written bar with the same classes; a control outside a part has
	// no order and is drawn first, so its markup goes first too.
	$result = screen_toolbar_flow_run(
		'<nav class="pg-toolbar pg-toolbar-rows">'
		. '<div class="pg-toolbar-head"><div class="pg-toolbar-part pg-toolbar-at-1"><i>primary</i><i>second primary</i></div>'
		. '<div class="pg-toolbar-part pg-toolbar-at-4"><label class="pg-toolbar-search">search</label></div></div>'
		. '<div class="pg-toolbar-tools"><i>loose</i><div class="pg-toolbar-part pg-toolbar-at-2"><i>secondary</i></div></div>'
		. '<div class="pg-toolbar-grow"></div>'
		. '</nav>'
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('loose', 'primary', 'second primary', 'secondary', '', 'search'), $result['wide']['leaves']);
	pg_assert_same($result['before']['shape'], $result['narrow']['shape']);
}
