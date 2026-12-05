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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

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

	return array('areas' => $areas, 'levels' => ws_assist_levels_offered(), 'presets' => $presets, 'defaults' => ws_assist_area_defaults(), 'ceiling' => 'apply', 'never' => array(), 'folders' => array());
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
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_perm.js') . "\n"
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
	$flow = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$bundle = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace_flow.txt');

	pg_assert_contains("['settings', 'perm', 'limits', 'outputs', 'links']", $flow, 'Job, Permissions, Limits, Outputs');
	pg_assert_contains('window.PGWsFlowAssistPerm.draw(panel, node', $flow);
	pg_assert_contains('permissions: assist.permissions', $flow);
	pg_assert_true(strpos($bundle, "assets/js/workspace_flow.js\nassets/js/workspace_flow_assist_perm.js") !== false, 'bundled after the canvas');
	pg_assert_contains("'permissions' => ws_assist_areas_offer(\$viewer)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_assist_box.php'));
}
