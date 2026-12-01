<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rich text editor's dialog field defaults (assets/js/pg_ckeditor_source.js):
 * config.dialogFieldsDefaultValues, which get_wysiwyg_editor_code() sets for
 * the Table dialog (width 100%, no border, no spacing or padding), becomes
 * the default of each named field. CKEditor 4 has no such setting of its
 * own, so a new table was 500 px wide with a border and ran off a phone
 * screen. The JavaScript runs in Node against a stand-in CKEDITOR; skipped
 * where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Loads pg_ckeditor_source.js with a stand-in CKEDITOR that keeps the
// dialogDefinition listeners, runs $body with fire(name, definition, config)
// and returns what it prints as JSON; null when Node cannot run.
function ckeditor_dialog_defaults_test_run($body)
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

	$script = "var window = {}, document = {};\n"
		. "var listeners = [];\n"
		. "var CKEDITOR = { plugins: { get: function () { return null; }, add: function () {} }, on: function (name, fn) { if (name === 'dialogDefinition') listeners.push(fn); } };\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ckeditor_source.js') . "\n"
		. "function definitionOf(tabs) { return { getContents: function (id) { var tab = tabs[id]; return tab ? { get: function (field) { return tab[field] || null; } } : null; } }; }\n"
		. "function fire(name, tabs, config) { var definition = definitionOf(tabs); listeners.forEach(function (fn) { fn({ editor: { config: config }, data: { name: name, definition: definition } }); }); return tabs; }\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgckdef') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The Table dialog opens on the configured width, border, spacing and
// padding; a field the config does not name keeps CKEditor's default.
function test_ckeditor_dialog_defaults_table()
{
	$out = ckeditor_dialog_defaults_test_run('
		var tabs = { info: { txtWidth: {"default": 500}, txtBorder: {"default": 1}, txtCellSpace: {"default": 1}, txtCellPad: {"default": 1}, txtRows: {"default": 3} } };
		fire("table", tabs, { dialogFieldsDefaultValues: { table: { info: { txtWidth: "100%", txtBorder: "0", txtCellSpace: "", txtCellPad: "" } } } });
		var info = tabs.info;
		return [info.txtWidth["default"], info.txtBorder["default"], info.txtCellSpace["default"], info.txtCellPad["default"], info.txtRows["default"]];
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('100%', '0', '', '', 3), $out, 'the table dialog takes the configured defaults');
}

// Another dialog, a missing tab or field, and an editor without the setting
// are left alone.
function test_ckeditor_dialog_defaults_left_alone()
{
	$out = ckeditor_dialog_defaults_test_run('
		var values = { table: { info: { txtWidth: "100%" }, advanced: { advId: "x" } } };
		var link = fire("link", { info: { url: {"default": ""} } }, { dialogFieldsDefaultValues: values });
		var table = fire("table", { info: { txtWidth: {"default": 500} } }, {});
		var missing = fire("table", { info: {} }, { dialogFieldsDefaultValues: { table: { info: { txtWidth: "100%" } } } });
		return [link.info.url["default"], table.info.txtWidth["default"], Object.keys(missing.info).length];
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('', 500, 0), $out, 'nothing else changes');
}
