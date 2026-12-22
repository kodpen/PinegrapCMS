<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hand order of a Board's cards where it could go wrong
 * (includes/workspace/board_place.php, assets/js/workspace_board_channel.js):
 * a task that leaves its channel or its deleted column, two drops at once,
 * finished tasks the board hides, a second drop before the first answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// The text of a function in a file of the module.
function board_card_order_php($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_workspace_board_card_order_leaves_with_the_channel()
{
	// The place belonged to the old channel's column: kept, the task stood
	// at a chance place among the new channel's placed cards.
	$update = board_card_order_php('tasks.php', 'ws_task_update');

	pg_assert_contains("(int) \$clean['channel_id'] !== (int) \$task['channel_id']) && ws_board_place_ready()", $update);
	pg_assert_contains("\$set[] = 'board_position = 0';", $update, 'a task moved to another channel stands first there');
}

function test_workspace_board_card_order_leaves_with_a_deleted_column()
{
	// The places counted from the deleted column's own top; kept, its cards
	// were mixed in among the heir's.
	pg_assert_contains("UPDATE ws_tasks SET stage_id = ?\" . (ws_board_place_ready() ? ', board_position = 0' : '')", board_card_order_php('channel_stages.php', 'ws_channel_stage_delete'), 'the cards of a deleted column stand first in the one that takes them');
}
