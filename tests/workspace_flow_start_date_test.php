<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line under a flow's "At a time" box (metaOf() of
 * assets/js/workspace_flow.js) writes its day as the rest of the Workspace
 * does, not as the stored 2026-12-23.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_flow_start_box_writes_its_day_first()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$found = preg_match("/if \(node\.kind === 'schedule'\) \{\n(.*?)\n        \}/s", $source, $branch);

	pg_assert_same(1, $found, 'metaOf() has the branch of the start box');

	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgflowday');
	file_put_contents($file, "var window = { PGWsDates: { clock: function (value) { return value; } } };\nfunction t(key) { return key; }\nfunction stepLists() { return { repeats: { workdays: 'Every working day' } }; }\n"
		. "function meta(config) {\n" . $branch[1] . "\n}\n"
		. "console.log(JSON.stringify([meta({ date: '2026-12-23', time: '09:00', repeat: 'workdays' }), meta({})]));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(array('23.12.2026 09:00 · Every working day', 'fl_when_none'), json_decode(implode("\n", $out), true));
}
