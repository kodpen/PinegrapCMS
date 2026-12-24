<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the panel's search window (assets/js/pg_search_window.js), and a box
 * that stands on it, in Node over the page stand-in
 * tests/js/search_window_page.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body (JavaScript of an async function: W = pgSearchWindow, the page
// stand-in and its helpers) and returns what it answers; null when Node
// cannot run. $before: script run before the window; $sources: files under
// the software directory run after it.
function search_window_run($body, $before = '', $sources = array())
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

	$backend = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$helpers = '';

	foreach (array('pgFoldTR', 'pgPanelSearchFailText', 'pgCtrlShortcut') as $name) {
		pg_assert_same(1, preg_match('/^window\.' . $name . ' = function \([^)]*\) \{.*?^\};$/ms', $backend, $m), 'backend.src.js defines ' . $name);
		$helpers .= $m[0] . "\n";
	}

	$script = file_get_contents(dirname(__DIR__) . '/js/search_window_page.js') . "\n" . $helpers . $before . "\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_typing.js') . "\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_search_window.js') . "\n"
		. "var W = window.pgSearchWindow;\n";

	foreach ($sources as $source) {
		$script .= file_get_contents(PG_FUNCTIONS_DIR . '/' . $source) . "\n";
	}

	$script .= '(async function () {' . $body . '})().then(function (answer) { process.stdout.write(JSON.stringify(answer)); process.exit(0); },'
		. ' function (error) { process.stdout.write(String(error && error.stack)); process.exit(1); });';

	$base = tempnam(sys_get_temp_dir(), 'pgsearchwindow');
	$file = $base . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	@unlink($base);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}
