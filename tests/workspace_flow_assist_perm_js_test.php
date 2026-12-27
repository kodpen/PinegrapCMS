<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Permissions tab of the assistant box
 * (assets/js/workspace_flow_assist_perm.js): its pure functions run in node
 * against the offer the server builds (ws_assist_areas_offer() without the
 * database parts), and its place in the flow canvas and its bundle.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

// The offer as ws_assist_areas_offer() gives it, without the site's list
// and the folders, which need the database.
function workspace_flow_assist_perm_js_test_offer()
{
	$areas = array();

	foreach (ws_assist_area_rows() as $key => $row) {
		if ($row['ready']) {
			$areas[] = array('key' => $key, 'label' => $key, 'help' => '', 'narrow' => $row['narrow']);
		}
	}

	$presets = array();

	foreach (ws_assist_preset_keys() as $preset) {
		$presets[$preset] = ws_assist_preset_levels($preset, 'apply');
	}

	return array('areas' => $areas, 'levels' => ws_assist_levels_offered(), 'presets' => $presets, 'defaults' => ws_assist_area_defaults(), 'late' => ws_assist_areas_late(), 'late_maps' => ws_assist_area_maps(), 'ceiling' => 'apply', 'never' => array(), 'folders' => array());
}

function workspace_flow_assist_perm_js_test_run($body)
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

	$script = "var window = {};\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_perm.js') . "\n"
		. "var P = window.PGWsFlowAssistPerm.pure;\n"
		. 'var O = ' . json_encode(workspace_flow_assist_perm_js_test_offer()) . ";\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgperm') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The tab reads a box's levels and its preset as the server does.
function test_workspace_flow_assist_perm_js_presets()
{
	$out = workspace_flow_assist_perm_js_test_run('var custom = P.presetLevels("editor", O); custom.files = "off"; return [
		P.presetOf(P.levelsOf({}, O), O),
		P.presetOf(P.levelsOf({ areas: P.presetLevels("reads", O) }, O), O),
		P.presetOf(P.levelsOf({ areas: P.presetLevels("full", O) }, O), O),
		P.presetOf(P.levelsOf({ areas: custom }, O), O),
		P.levelsOf({ areas: { files: "off" } }, O).files,
		P.levelsOf({ areas: { files: 3 } }, O).files
	];');

	if ($out === null) {
		return;
	}

	$custom = ws_assist_preset_levels('editor', 'apply');
	$custom['files'] = 'off';

	pg_assert_same(array(
		ws_assist_preset_of(ws_assist_areas_normalize(null), 'apply'),
		'reads',
		'full',
		ws_assist_preset_of($custom, 'apply'),
		'off',
		'read',
	), $out, 'the same preset as ws_assist_preset_of()');
	pg_assert_same('editor', $out[0], 'a box without areas reads as Content editor');
	pg_assert_same('custom', $out[3]);
}

// A box saved before an area reads on the tab as the job takes it.
function test_workspace_flow_assist_perm_js_late()
{
	$boxes = array();

	foreach (ws_assist_area_maps() as $levels) {
		foreach (array(array('makes', 'page_design'), array('page_design'), array('makes')) as $lacks) {
			$boxes[] = array_diff_key($levels, array_flip($lacks));
		}
	}

	$boxes[] = array('files' => 'off') + $boxes[0];
	$boxes[] = array('files' => 'off');
	$out = workspace_flow_assist_perm_js_test_run('return ' . json_encode($boxes) . '.map(function (areas) { return P.levelsOf({ areas: areas }, O); });');

	foreach (($out === null) ? array() : $boxes as $index => $areas) {
		pg_assert_same(ws_assist_areas_normalize($areas), $out[$index], 'box ' . $index);
	}
}

// The tab says where "Proposes" of page designs is only read, as the job takes it.
function test_workspace_flow_assist_perm_js_design_held()
{
	$boxes = array();

	foreach (array('one', 'all') as $need) {
		foreach (array('go', 'none') as $partial) {
			foreach (array('owner', 'chosen') as $kind) {
				$boxes[] = array('areas' => array('page_design' => 'propose'), 'partial' => $partial, 'deciders' => array('kind' => $kind, 'ids' => ($kind === 'chosen') ? array(4, 5) : array(), 'need' => $need));
			}
		}
	}

	$boxes[] = array('deciders' => array('kind' => 'chosen', 'ids' => array(4), 'need' => 'all')) + $boxes[0];
	$out = workspace_flow_assist_perm_js_test_run('return ' . json_encode($boxes) . '.map(P.designHeld);');

	foreach (($out === null) ? array() : $boxes as $index => $box) {
		pg_assert_same(ws_assist_design_level(ws_step_assist_normalize($box)) === 'read', $out[$index], 'box ' . $index);
	}
}

// "Do not touch": an entry is added once and taken out by its kind and id.
function test_workspace_flow_assist_perm_js_never()
{
	$out = workspace_flow_assist_perm_js_test_run('var list = P.neverWith([], { type: "page", id: 4, label: "Home" });
		list = P.neverWith(list, { type: "page", id: 4, label: "Home" });
		list = P.neverWith(list, { type: "form", id: 4, label: "Form" });
		return [list.length, P.neverWithout(list, { type: "page", id: 4 })];');

	if ($out === null) {
		return;
	}

	pg_assert_same(2, $out[0], 'once each');
	pg_assert_same(array(array('type' => 'form', 'id' => 4, 'label' => 'Form')), $out[1]);
}

// The tab sits between Job and Outputs, is drawn from its own file, and the
// file is in the canvas's bundle after the canvas.
function test_workspace_flow_assist_perm_js_wiring()
{
	$flow = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$bundle = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace_flow.txt');

	pg_assert_contains("['settings', 'perm', 'limits', 'outputs', 'links']", $flow, 'Job, Permissions, Limits, Outputs');
	pg_assert_contains('window.PGWsFlowAssistPerm.draw(panel, node', $flow);
	pg_assert_contains('permissions: assist.permissions', $flow);
	pg_assert_true(strpos($bundle, "assets/js/workspace_flow.js\nassets/js/workspace_flow_assist_perm.js") !== false, 'bundled after the canvas');
	pg_assert_contains('$permissions = ws_assist_areas_offer($viewer)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flow_assist_box.php'));
}

// A fake kit for drawing the tab in node: each element keeps its class,
// text, children, attributes and click handlers; find() walks the tree.
function workspace_flow_assist_perm_js_test_kit()
{
	return 'function El(tag, cls, text) { this.tag = tag; this.className = cls || ""; this.text = text || ""; this.children = []; this.attrs = {}; this.on = {}; this.disabled = false; }
		El.prototype.appendChild = function (c) { this.children.push(c); return c; };
		El.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };
		El.prototype.addEventListener = function (k, f) { this.on[k] = f; };
		Object.defineProperty(El.prototype, "classList", { get: function () { var s = this; return { add: function (c) { s.className += " " + c; } }; } });
		Object.defineProperty(El.prototype, "textContent", { get: function () { return this.text + this.children.map(function (c) { return c.textContent; }).join(""); }, set: function (v) { this.text = v; this.children = []; } });
		function find(el, test, out) { out = out || []; if (test(el)) { out.push(el); } el.children.forEach(function (c) { find(c, test, out); }); return out; }
		var K = {
			el: function (tag, cls, text) { return new El(tag, cls, text); },
			lookButton: function (cls, text) { return new El("button", cls, text); },
			icon: function () { return new El("i", ""); },
			select: function () { return new El("select", ""); },
			form: { switchRow: function () { var row = new El("div", ""); var input = new El("input", ""); row.appendChild(input); return { row: row, input: input }; } },
			t: function (key) { return key; },
			api: function () { return { then: function () { return { catch: function () {} }; } }; }
		};
		function drawn(node, offer, edit) {
			var box = new El("div", "");
			var h = { K: K, offer: offer, forms: [{ id: 7, label: "Blog" }], edit: edit, changed: function () {}, redraw: function () { box = drawn(node, offer, edit); } };
			window.PGWsFlowAssistPerm.draw(box, node, h);
			h.box = function () { return box; };
			return box;
		}';
}

// Narrow names the page area each folder choice narrows: Page information,
// Page text and New page are narrowed apart, and each select said only
// "Pages · only this folder".
function test_workspace_flow_assist_perm_js_narrow_names_page_areas()
{
	$out = workspace_flow_assist_perm_js_test_run(workspace_flow_assist_perm_js_test_kit() . '
		var offer = Object.assign({}, O, { folders: [{ id: 3, label: "Blog" }] });
		var node = { id: 1, config: { areas: P.presetLevels("editor", O), scope: { page_text: { folder: 3 } } } };
		var box = drawn(node, offer, true);
		find(box, function (el) { return el.attrs["data-refocus"] === "assist-narrow-1"; })[0].on.click();
		box = drawn(node, offer, true);
		var card = find(box, function (el) { return / wsf-assist-narrow|^pg-card-inner wsf-assist-narrow/.test(el.className); })[0];
		var labels = find(card, function (el) { return el.tag === "label"; }).map(function (el) { return el.text; });
		var chip = find(box, function (el) { return el.tag === "button" && / bi-folder|Blog/.test(el.textContent) && el.attrs["aria-disabled"] === "true"; })[0];
		return [labels, chip ? chip.textContent : ""];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('page_info', 'page_text', 'page_design', 'page_new'), $out[0], 'each folder choice is labelled with its area');
	pg_assert_contains('page_text', $out[1], 'the Scope chip names the area it narrows');
}

// Outside editing the Narrow card is not drawn, even when it was left
// open: its chips and folder choices would change a flow nobody edits.
function test_workspace_flow_assist_perm_js_narrow_closed_outside_edit()
{
	$out = workspace_flow_assist_perm_js_test_run(workspace_flow_assist_perm_js_test_kit() . '
		var node = { id: 2, config: { areas: P.presetLevels("editor", O), scope: {} } };
		var box = drawn(node, O, true);
		find(box, function (el) { return el.attrs["data-refocus"] === "assist-narrow-2"; })[0].on.click();
		var opened = find(drawn(node, O, true), function (el) { return /wsf-assist-narrow/.test(el.className); }).length;
		var viewed = find(drawn(node, O, false), function (el) { return /wsf-assist-narrow/.test(el.className); }).length;
		return [opened, viewed];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 0), $out);
}

// A server that draws no picture is said beside "Pictures and designs" alone.
function test_workspace_flow_assist_perm_js_makes_closed()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_perm.js');

	pg_assert_contains("(area.key === 'makes') && h.offer.makes_closed", $source);
	pg_assert_contains("'makes_closed' => ws_assist_making_offer_text()", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php'));
}
