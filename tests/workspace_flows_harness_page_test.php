<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page of the flow canvas's browser harness
 * (tests/js/flows_canvas.js), which is run by hand: a global the screen's
 * scripts call without asking whether it is there (window.pgToast.make())
 * comes from a script the harness page loads too. Without it the page stops
 * at the first notice, and nothing in CI says so.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The sources of the bundles the harness page prints: the panel's own, and
// the screen's.
function ws_flows_harness_page_test_sources()
{
	$harness = (string) file_get_contents(__DIR__ . '/js/flows_canvas.js');
	$bundles = pg_js_bundles();
	$sources = array('panel' => array('assets/js/pg_typing.js', 'assets/js/pg_ui.js'), 'screen' => array());

	preg_match("/^const PANEL_BUNDLE = '([^']+)';/m", $harness, $panel);
	preg_match('/^const SCREEN_BUNDLES = \[([^\]]+)\];/m', $harness, $screen);
	preg_match_all("/'([^']+)'/", $screen[1] ?? '', $names);

	pg_assert_true(isset($panel[1], $bundles[$panel[1]]), 'the harness names the panel\'s bundle');
	pg_assert_true(count($names[1]) > 1, 'the harness names the screen\'s bundles');
	pg_assert_contains("+ '/pinegrap/assets/js/pg_ui.js\"", $harness, 'the harness page loads pgUI');
	pg_assert_contains("+ '/pinegrap/assets/js/pg_typing.js\"", $harness, 'the harness page loads pgTyping');

	$sources['panel'] = array_merge($sources['panel'], $bundles[$panel[1] ?? ''] ?? array());

	foreach ($names[1] as $name) {
		pg_assert_true(isset($bundles[$name]), $name . ' is a bundle');
		$sources['screen'] = array_merge($sources['screen'], $bundles[$name] ?? array());
	}

	return $sources;
}

// The globals a script calls a member of or calls (window.pgToast.make(),
// window.pgToast()) and nowhere tests for (window.pgPicker && ..., if
// (window.pgPicker), typeof window.pgPicker). Pure.
function ws_flows_harness_page_test_needed($source)
{
	$needed = array();

	// Comments name globals too.
	$source = preg_replace('~^\s*(?://|\*|/\*).*$~m', '', $source);
	preg_match_all('/\bwindow\.(p[gG][A-Za-z]\w*|PG\w+)(?:\.\w+)?\(/', $source, $calls);

	foreach (array_unique($calls[1]) as $name) {
		$global = 'window\.' . $name . '\b';

		if (!preg_match('/typeof ' . $global . '|!' . $global . '|' . $global . '\s*(?:&&|\|\||\?|\))/', $source)) {
			$needed[] = $name;
		}
	}

	return $needed;
}

function test_workspace_flows_harness_page_reads_needed_globals()
{
	pg_assert_same(array('pgToast'), ws_flows_harness_page_test_needed('var made = window.pgToast.make(opts);'));
	pg_assert_same(array('pgLang'), ws_flows_harness_page_test_needed("a = window.pgLang('Close');"));
	pg_assert_same(array(), ws_flows_harness_page_test_needed("if (window.pgPicker) { window.pgPicker.open(); }"));
	pg_assert_same(array(), ws_flows_harness_page_test_needed("typeof window.pgBellOpen === 'function'; window.pgBellOpen('a');"));
	pg_assert_same(array(), ws_flows_harness_page_test_needed("    // drawn by window.pgToast.make()\n"));
}

function test_workspace_flows_harness_page_brings_what_the_screen_calls()
{
	$sources = ws_flows_harness_page_test_sources();
	$code = array();

	foreach (array_merge($sources['panel'], $sources['screen']) as $file) {
		$code[$file] = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	}

	$all = implode("\n", $code);
	$checked = 0;

	foreach ($sources['screen'] as $file) {
		// Beside workspace.js its bundle holds the parts of other screens
		// (My Tasks, notes, calls), which the canvas does not run.
		if (in_array($file, pg_js_bundles()['assets/js/workspace.min.js'], true) && ($file !== 'assets/js/workspace.js')) {
			continue;
		}

		foreach (ws_flows_harness_page_test_needed($code[$file]) as $name) {
			$checked++;
			// pg_search_window.js takes the window in as root.
			pg_assert_true((bool) preg_match('/\b(?:window|root)\.' . $name . '\s*=[^=]/', $all), $file . ' calls window.' . $name . ' without testing for it: the page of tests/js/flows_canvas.js must load the script that defines it');
		}
	}

	pg_assert_true($checked > 0, 'a global the screen counts on was found');
}
