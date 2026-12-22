<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A settings pane with tabs (E-mail: E-mail sending and Mailboxes) holds one
 * list of folded rows a tab, each with its own open row. A save keeps the
 * open row of every list, not only the first one in the form: before, a save
 * on the Mailboxes tab folded the row the operator had open there.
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

function settings_fold_tabs_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

// Runs pgSettingsFoldOpenKeys() on a scope of fake lists; null when the
// function is not found, false when Node cannot run.
function settings_fold_tabs_test_js($lists)
{
	if (!preg_match('/^window\.pgSettingsFoldOpenKeys = function \(scope\) \{.*?^\};$/ms', settings_fold_tabs_test_source(), $m)) {
		return null;
	}

	if (!function_exists('exec')) {
		return false;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfoldtabs');

	if ($file === false) {
		return false;
	}

	// A list is an array of [key, open]; the fake DOM answers the two
	// selectors the function may ask.
	$fake = 'function item(k, o) { return { open: o, getAttribute: function () { return k; } }; }' . "\n"
		. 'function list(rows) { var items = rows.map(function (r) { return item(r[0], r[1]); });'
		. ' return { querySelector: function () { return items.filter(function (i) { return i.open; })[0] || null; },'
		. ' children: items }; }' . "\n"
		. 'var lists = ' . json_encode($lists) . '.map(list);' . "\n"
		. 'var scope = { querySelectorAll: function () { return lists; } };' . "\n";

	file_put_contents($file, 'var window = {};' . "\n" . $m[0] . "\n" . $fake
		. 'console.log(JSON.stringify(window.pgSettingsFoldOpenKeys(scope)));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_settings_fold_tabs_every_list_keeps_its_open_row()
{
	$keys = settings_fold_tabs_test_js(array(
		array(array('mail-leaves', true), array('mail-domain', false)),
		array(array('ws-mail', false), array('ws-mail-blocks', true)),
		array(array('x', false)),
	));

	pg_assert_true($keys !== null, 'pgSettingsFoldOpenKeys() is in backend.src.js');

	if ($keys === false) {
		return;
	}

	pg_assert_same(array('mail-leaves', 'ws-mail-blocks'), $keys, 'the open row of each list, a list with none left out');

	$js = settings_fold_tabs_test_source();
	$spot = substr($js, (int) strpos($js, 'function spot(button)'), 900);
	pg_assert_contains('folds: window.pgSettingsFoldOpenKeys(form)', $spot, 'a save notes the open row of every list');

	$paint = substr($js, (int) strpos($js, 'function paint(key, response, place)'), 9000);
	pg_assert_contains("\$pane.find('.pg-set-fold').each(", $paint, 'the pane read back opens them again, list by list');
	pg_assert_contains('window.pgSettingsFoldPick(keys, place.folds)', $paint, 'each list from its own rows');
}
