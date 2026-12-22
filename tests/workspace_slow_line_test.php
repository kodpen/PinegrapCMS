<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace screens on a slow or broken line
 * (assets/js/workspace.js, workspace_wtable_grid.js, the header's quick
 * note in backend.src.js): a late answer never empties another channel's box
 * nor the words typed since, never puts one channel's older lines into
 * another, never opens the note pressed before the last one, and a lost
 * answer is said in words. The Node parts are skipped without Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_agent_card_js_test.php');

// A method of the channel screen as "var name = function …".
function workspace_slow_line_test_method($name)
{
	$found = preg_match('/\n        ' . $name . ': (function \([^)]*\) \{\n.*?\n        \}),\n/s', workspace_agent_card_js_test_source(), $match) ? 'var ' . $name . ' = ' . $match[1] . ";\n" : '';
	pg_assert_true($found !== '', $name . '() is a method of the channel screen');

	return $found;
}

// Runs a script; one that throws answers its error, so it fails the test
// instead of reading as "no Node here".
function workspace_slow_line_test_node($script)
{
	return workspace_agent_card_js_test_node('process.on("uncaughtException", function (e) { console.log(JSON.stringify({ error: String(e) })); process.exit(0); });' . "\n" . $script);
}

function test_workspace_slow_line_lost_answer_is_said_in_words()
{
	$once = workspace_agent_card_js_test_function('apiOnce');

	pg_assert_contains("}, function () {\n            throw noAnswer();", $once);
	pg_assert_contains("t('error_no_answer')", workspace_agent_card_js_test_function('noAnswer'));
	pg_assert_contains("'error_no_answer'        => lang('The site did not answer. Check the connection and try again.')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php'));
}
