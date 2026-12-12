<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's Assistant tab: the list's pure rules in
 * assets/js/designer_ai.js (window.PgDesignerAIList) that keep the reader's
 * place when the list is drawn again. Runs in Node; skipped where Node
 * cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.PgDesignerAIList loaded as L; its `out`
// comes back decoded. Null when Node cannot run.
function designer_ai_tab_list_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js';
	pg_assert_true(is_file($file), 'designer_ai.js exists');

	if (!is_file($file)) {
		return null;
	}

	// No editor: the file stops at its guard, after the list's rules.
	$script = "var window = {}, document = {};\n"
		. file_get_contents($file) . "\n"
		. "var L = window.PgDesignerAIList, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgai');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Drawn again (a status call, an Apply): a reader at the end stays at the
// new end; one reading an older card stays where they were; a new request
// or a fresh list goes to the end.
function test_designer_ai_tab_list_keeps_the_reader()
{
	$res = designer_ai_tab_list_test_node('out = ['
		. ' L.scrollAfter({ top: 1073, height: 1662, client: 589 }, 1700, false),'
		. ' L.scrollAfter({ top: 1060, height: 1662, client: 589 }, 1700, false),'
		. ' L.scrollAfter({ top: 100, height: 1662, client: 589 }, 1700, false),'
		. ' L.scrollAfter({ top: 100, height: 1662, client: 589 }, 1700, true),'
		. ' L.scrollAfter(null, 1700, false)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(1700, 1700, 100, 1700, 1700), $res);
}
