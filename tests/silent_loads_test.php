<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an entry point left out without a word because the file that does it
 * was not loaded there: each test runs the function in a process that has
 * only that entry point's files (tests/helpers/silent_loads_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function silent_loads_test_run($run, $argument = '')
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/silent_loads_run.php') . ' '
		. escapeshellarg($run) . ' ' . escapeshellarg($argument));
	$at = strpos($out, '@@RESULT@@');

	return ($at === false) ? null : json_decode(substr($out, $at + 10), true);
}

// Saving and publishing a flow do not draw the box's panel, which loaded the
// ready texts: the problem shown there was not found.
function test_silent_loads_flow_check_knows_the_ready_texts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates_assist.php');

	$post = array_column(ws_assist_ready_instructions(), 'text', 'key')['post'];
	$config = function ($instruction) {
		return json_encode(ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => $instruction, 'channel_id' => 4)));
	};

	pg_assert_same(array('instruction'), silent_loads_test_run('flow', $config($post)), 'a ready text of a list on one job');
	pg_assert_same(array(), silent_loads_test_run('flow', $config('Bring the front page up to date.')), 'a text of its own');
}
