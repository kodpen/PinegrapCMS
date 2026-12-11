<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for the Workspace's states without a side bar (Look A's
 * "State badge"): each state keeps its own tone wherever it is drawn, and a
 * state shown without its word still has one a screen reader reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_state_looks_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// A task card in a conversation (ws_task_card_html()) draws its priority as
// the Today card and the task lists do: high amber, urgent rose.
function test_workspace_task_card_priority_tones()
{
	$php = workspace_state_looks_source('includes/workspace/tasks.php');

	pg_assert_contains("(\$task['priority'] === 'urgent') ? 'pg-tone-rose' : 'pg-tone-amber'", $php, 'high and urgent have their own tones on the task card');
	pg_assert_same(0, preg_match("/=== 'high'\) \? '<span class=\"pg-pill pg-tone-rose/", $php), 'high is not drawn in urgent\'s rose');
}
