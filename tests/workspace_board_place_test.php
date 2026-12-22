<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a card's place in its column on a channel's Board
 * (includes/workspace/board_place.php, assets/js/workspace_board_channel.js):
 * the order of a column, the first drop, a drop between two, the column
 * numbered again, a refusal putting the card back, the API's position and
 * the schema step.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function board_place_cards($pairs)
{
	$cards = array();

	foreach ($pairs as $id => $place) {
		$cards[] = array('id' => $id, 'board_position' => $place);
	}

	return $cards;
}

function board_place_ids($cards)
{
	return array_map(function ($card) { return $card['id']; }, $cards);
}

function test_workspace_board_place_order()
{
	// The board's own order in: 1, 2, 3, 4, 5. 2 and 4 never placed.
	$order = ws_board_place_order(board_place_cards(array(1 => 2048, 2 => 0, 3 => 1024, 4 => 0, 5 => 2048)));

	pg_assert_same(array(2, 4, 3, 1, 5), board_place_ids($order), 'never placed first in the board\'s order, then by place, equal places as given');
	pg_assert_same(array(), ws_board_place_order(array()));
	pg_assert_same(array(7, 8), board_place_ids(ws_board_place_order(board_place_cards(array(7 => 0, 8 => 0)))), 'a column never placed keeps the board\'s order');
}

function test_workspace_board_place_first_drop()
{
	// Nothing placed yet: 9 dropped between 2 and 3 places the whole column as shown.
	$writes = ws_board_place_writes(board_place_cards(array(1 => 0, 2 => 0, 3 => 0, 9 => 0)), 9, 2, 3);

	pg_assert_same(array(1 => 1024, 2 => 2048, 9 => 3072, 3 => 4096), $writes);

	// A column holding one card never placed is numbered whole too.
	$writes = ws_board_place_writes(board_place_cards(array(5 => 0, 1 => 1024, 2 => 2048)), 2, 0, 5);

	pg_assert_same(array(2 => 1024, 5 => 2048, 1 => 3072), $writes, 'placed on top, the new card under it');

	// An empty column.
	pg_assert_same(array(4 => 1024), ws_board_place_writes(array(), 4, 0, 0));
}

function test_workspace_board_place_between()
{
	$column = board_place_cards(array(1 => 1024, 2 => 2048, 3 => 3072, 9 => 4096));

	pg_assert_same(array(9 => 1536), ws_board_place_writes($column, 9, 1, 2), 'between two: the middle');
	pg_assert_same(array(9 => 512), ws_board_place_writes($column, 9, 0, 1), 'above the first');
	pg_assert_same(array(1 => 5120), ws_board_place_writes($column, 1, 9, 0), 'under the last');
	pg_assert_same(array(1 => 3584), ws_board_place_writes($column, 1, 3, 9), 'the card itself leaves its old place');
	pg_assert_same(array(9 => 2560), ws_board_place_writes($column, 9, 99, 3), 'an after no longer there: above before');
	pg_assert_same(array(9 => 2048), ws_board_place_writes(board_place_cards(array(1 => 1024)), 9, 77, 88), 'neither there: the end');
}

function test_workspace_board_place_renumbered()
{
	// No free number between 5 and 6.
	$writes = ws_board_place_writes(board_place_cards(array(1 => 5, 2 => 6, 3 => 7000)), 9, 1, 2);

	pg_assert_same(array(1 => 1024, 9 => 2048, 2 => 3072, 3 => 4096), $writes);

	// Nor above a card at 1.
	pg_assert_same(array(9 => 1024, 1 => 2048), ws_board_place_writes(board_place_cards(array(1 => 1)), 9, 0, 1));

	// The end past the column's highest number.
	$writes = ws_board_place_writes(board_place_cards(array(1 => WS_BOARD_PLACE_MAX - 10)), 9, 1, 0);

	pg_assert_same(array(1 => 1024, 9 => 2048), $writes);

	// Cards already where the numbering puts them are not written.
	pg_assert_same(array(9 => 2048, 2 => 3072), ws_board_place_writes(board_place_cards(array(1 => 1024, 2 => 1025)), 9, 1, 2));
}

function test_workspace_board_place_api_position()
{
	$card = ws_channel_board_task_card(array('id' => 3, 'number' => 'T-3', 'title' => 'A', 'status' => 'todo', 'status_label' => 'To do', 'priority' => 'normal', 'open' => true), '2026-12-21', array(), array('board_position' => 2048));

	pg_assert_same(2048, $card['board_position'], 'a card carries its place');
	pg_assert_same(2048, ws_api_channel_board_card($card)['position'], 'the API\'s board read gives position');
	pg_assert_same(0, ws_api_channel_board_card(array('kind' => 'message', 'title' => 'M'))['position']);
	pg_assert_same('integer', ws_api_channel_board_card_schema()['position']);
}

function test_workspace_board_place_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$place = substr($js, strpos($js, 'function place(self, item, fromIndex, toIndex, after, before)'), 2000);

	pg_assert_contains("k.api('ws_task_place', { task_id: item.id, stage: to.drop, after: after, before: before })", $place, 'one save writes the column and the place');
	pg_assert_contains("asRead(self);\n            }\n\n            written();", $place, 'a refusal puts the card back where it was and reads the board again');
	pg_assert_contains("return !!(self.data && self.data.can_place) && (!self.source || !!self.source.place);", $js, 'a source places cards only where it can write the place');
	pg_assert_contains("t('cb_move_up')", $js, 'a phone moves a card with its menu');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_contains("'ws_task_stage', 'ws_task_place',", $actions, 'the panel routes it');

	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');
	pg_assert_contains("'can_place' => (\$group_by === 'status') && ws_board_place_ready(),", $board, 'only "By status" takes a drop between cards');

	// A move by a flow or the API stands first in its new column.
	pg_assert_contains('board_position = 0,', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php'));
	pg_assert_contains("', board_position = 0'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_stages.php'));

	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains("install_add_column('ws_tasks', 'board_position', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step);
	pg_assert_contains("install_add_column('ws_task_assignees', 'position', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step);
}
