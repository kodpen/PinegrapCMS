<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site page toolbar's Ctrl (Cmd) shortcuts and AltGr (frontend.src.js
 * and the hand-patched frontend.min.js). Windows reports AltGr as Ctrl+Alt:
 * on a Turkish Q keyboard AltGr+E types "€", and the toolbar read it as
 * Ctrl+E and toggled edit mode. software_ctrl_shortcut(), the site's twin of
 * the panel's pgCtrlShortcut(), gives no letter for Ctrl+Alt or an
 * AltGraph key. Both files' functions are run under Node (skipped without
 * Node); the handler's wiring is read from the sources.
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

// software_ctrl_shortcut() as written in the file, or null when missing.
function site_toolbar_ctrl_shortcut_test_function($file)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$from = strpos($source, 'function software_ctrl_shortcut(');

	if ($from === false) {
		return null;
	}

	$to = ($file === 'frontend.min.js')
		? strpos($source, 'function software_init_photo_gallery(', $from)
		: strpos($source, "\n}\n", $from) + 3;

	return substr($source, $from, $to - $from);
}

// The letters the function gives for each event under Node; false without Node.
function site_toolbar_ctrl_shortcut_test_run($function, $events)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsitectrl');

	if ($file === false) {
		return false;
	}

	file_put_contents($file, $function . "\n"
		. 'console.log(JSON.stringify(' . json_encode($events) . '.map(function (e) {'
		. ' if (e.altgr) { e.getModifierState = function (k) { return k === "AltGraph"; }; }'
		. ' if (e.wrapped) { return software_ctrl_shortcut({ which: e.which, ctrlKey: e.ctrlKey, metaKey: e.metaKey, altKey: e.altKey, originalEvent: e }); }'
		. ' return software_ctrl_shortcut(e); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_site_toolbar_ctrl_shortcut_leaves_altgr_alone()
{
	$events = array(
		array('which' => 69, 'ctrlKey' => true),
		array('which' => 68, 'metaKey' => true),
		array('which' => 69, 'ctrlKey' => true, 'altKey' => true),
		array('which' => 69, 'ctrlKey' => true, 'altgr' => true, 'wrapped' => true),
		array('which' => 69),
		array('which' => 69, 'altKey' => true),
	);

	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		$function = site_toolbar_ctrl_shortcut_test_function($file);
		pg_assert_true($function !== null, $file . ' defines software_ctrl_shortcut()');

		if ($function === null) {
			continue;
		}

		$letters = site_toolbar_ctrl_shortcut_test_run($function, $events);

		if ($letters === false) {
			return;
		}

		pg_assert_same(array('e', 'd', '', '', '', ''), $letters, $file . ': Ctrl or Cmd with a letter is a shortcut; Ctrl+Alt (AltGr: "€") and an AltGraph key are typing');
	}
}

function test_site_toolbar_ctrl_shortcut_used_by_the_handler()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/frontend.src.js');
	pg_assert_contains("var shortcut = software_ctrl_shortcut(event);\n\n            if (shortcut !== '') {\n                switch (shortcut) {", $src, 'the toolbar handler reads its letter through software_ctrl_shortcut()');
	pg_assert_same(0, substr_count($src, 'switch (String.fromCharCode(event.which).toLowerCase())'), 'no letter read straight from the key code');

	$min = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/frontend.min.js');
	pg_assert_contains('software_$(window).bind("keydown",function(e){var k=software_ctrl_shortcut(e);if(""!==k)switch(k){', $min, 'frontend.min.js: the same');
	pg_assert_same(0, substr_count($min, 'if(e.ctrlKey||e.metaKey)switch(String.fromCharCode(e.which)'), 'frontend.min.js: no letter read straight from the key code');
}
