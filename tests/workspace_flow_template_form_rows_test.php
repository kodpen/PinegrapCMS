<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready flow "Form answers into a Data table"
 * (includes/workspace/flow_templates.php) and its setup on the canvas
 * (assets/js/workspace_flow.js).
 * The JavaScript runs in Node; skipped where Node cannot run.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// Runs functions of workspace_flow.js in Node and returns what $body gives;
// null when Node cannot run.
function workspace_flow_template_form_rows_test_js($names, $body)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$script = '';

	foreach ($names as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    \}\n/s', $source, $match), $name . '() is there');
		$script .= $match[0];
	}

	$file = tempnam(sys_get_temp_dir(), 'pgformrows');
	file_put_contents($file, $script . 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A box is named to a screen reader by what it has: no sign stands for the
// title of a box without one.
function test_workspace_flow_template_form_rows_box_label()
{
	$out = workspace_flow_template_form_rows_test_js(array('boxLabel'), 'return [
		boxLabel("At a time", "", "12/23/2026 08:30 · Every day"),
		boxLabel("At a time", "Morning", "Every day"),
		boxLabel("Open a task", "Untitled", ""),
		boxLabel("End", "", "")
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('At a time: 12/23/2026 08:30 · Every day', 'At a time: Morning. Every day', 'Open a task: Untitled', 'End'), $out);
}
