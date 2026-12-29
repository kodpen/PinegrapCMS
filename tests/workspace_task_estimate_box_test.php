<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hours a task's estimate box opens with: they are sent back as
 * the minutes the task has, so a change of the estimate is seen as one. A task
 * of 20 minutes opened at 0.25 hours and stayed at 20 when 0.25 was typed.
 * The script runs under Node.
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

// What $script prints as JSON under Node; null without Node.
function workspace_task_estimate_box_test_run($script)
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgscreen');
	file_put_contents($file, $script);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	unlink($file);
	$read = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($read), 'the script ran: ' . implode("\n", array_slice($lines, 0, 5)));

	return is_array($read) ? $read : array();
}

function test_workspace_task_estimate_box_reads_back_to_the_same_minutes()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_same(1, preg_match('/\n    function estimateHours\(minutes\) \{.*?\n    }\n/s', $source, $match), 'the task form has estimateHours()');
	pg_assert_true(strpos($source, 'estimate_minutes: isNaN(hours) ? 0 : Math.round(hours * 60),') !== false, 'the hours are sent as minutes');
	$read = workspace_task_estimate_box_test_run(($match[0] ?? 'function estimateHours() {}') . '
		var other = [];
		for (var minutes = 1; minutes <= 60000; minutes++) {
			if (Math.round(parseFloat(estimateHours(minutes)) * 60) !== minutes) { other.push(minutes); }
		}
		console.log(JSON.stringify([other.slice(0, 5), [15, 90, 20, 5, 0].map(estimateHours)]));');

	if ($read !== null) {
		pg_assert_same(array(array(), array('0.25', '1.5', '0.33', '0.08', '')), $read);
	}
}
