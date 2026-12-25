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

require_once(__DIR__ . '/helpers/source_reader.php');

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
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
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

function board_card_order_cards($pairs)
{
	$cards = array();

	foreach ($pairs as $id => $place) {
		$cards[] = array('id' => $id, 'board_position' => $place);
	}

	return $cards;
}

function test_workspace_board_card_order_two_drops_at_once()
{
	// Two first drops in one column read it before the other had written:
	// each numbered it whole, half of one order over half of the other.
	foreach (array('ws_board_place' => 'ws_board_place_column(', 'ws_board_mine' => 'ws_board_place_rows(') as $name => $read) {
		$text = board_card_order_php('board_place.php', $name);
		$lock = strpos($text, 'ws_board_place_lock(');

		pg_assert_same(true, ($lock !== false) && ($lock < strpos($text, $read)), $name . '() reads the column under the lock');
		pg_assert_same(true, strpos($text, 'ws_board_place_unlock(') > strpos($text, 'ws_board_place_save('), $name . '() lets it go once the places are written');
	}

	pg_assert_same(ws_board_place_lock_name('c5', 'a@b'), ws_board_place_lock_name('c5', 'a@b'));
	pg_assert_same(false, ws_board_place_lock_name('c5', 'a@b') === ws_board_place_lock_name('u5', 'a@b'), 'a channel and a person are two locks');
	pg_assert_same(true, strlen(ws_board_place_lock_name('c5', 'a@b')) <= 64);
}

function test_workspace_board_card_order_the_later_column_wins()
{
	// Somebody else moved the card on while this drop waited: the place of
	// a column it no longer stands in is not written on it.
	pg_assert_same(array(), ws_board_place_drop_writes(board_card_order_cards(array(1 => 1024, 2 => 2048)), 9, 1, 2));
	pg_assert_same(array(9 => 1536), ws_board_place_drop_writes(board_card_order_cards(array(9 => 0, 1 => 1024, 2 => 2048)), 9, 1, 2), 'still there: between the two');
}

function test_workspace_board_card_order_hidden_cards_are_not_numbered()
{
	// "Done" shows a week's tasks: one dropped into it while it showed none
	// went under every task finished earlier and numbered them all.
	$column = board_card_order_cards(array(9 => 0, 1 => 0, 2 => 0));

	pg_assert_same(array(), ws_board_place_drop_writes($column, 9, 0, 0), 'no neighbour named beside cards the board hides: first, as one never placed');
	pg_assert_same(array(9 => 1024), ws_board_place_drop_writes(board_card_order_cards(array(9 => 0)), 9, 0, 0), 'an empty column');
	pg_assert_same(true, strpos(board_card_order_php('board_place.php', 'ws_board_place'), 'ws_board_place_drop_writes(') !== false, 'on a channel\'s Board');
	pg_assert_same(true, strpos(board_card_order_php('board_place.php', 'ws_board_mine'), 'ws_board_place_drop_writes(') !== false, 'and under "Mine"');
}

// The text of a function of the board's script, up to the next one.
function board_card_order_js($name)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$start = strpos($js, '    function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($js, "\n    function ", $start + 10);

	return substr($js, $start, (($end === false) ? strlen($js) : $end) - $start);
}

function test_workspace_board_card_order_a_reading_waits_for_the_card_in_hand()
{
	// The reading after a drop drew the board anew under a card just picked
	// up: Enter then opened the task instead of putting the card down.
	pg_assert_contains('if (self.drag || self.lifted) {', board_card_order_js('load'), 'the answer waits while a card is in hand');
	pg_assert_contains('released(self);', board_card_order_js('cardNode'), 'and is drawn when the mouse lets the card go');
	pg_assert_contains('released(self);', board_card_order_js('putBack'), 'or the keyboard gives it up');
	pg_assert_contains('released(self);', board_card_order_js('cardKey'), 'or puts it down where it stood');
}

function test_workspace_board_card_order_a_second_drop_before_the_first_answer()
{
	// The cards the script held kept the old order until the answer came, so
	// a card dragged back at once counted as never moved and was not saved.
	$place = board_card_order_js('place');

	pg_assert_contains('putIn(self, item, to, after, before);', $place, 'the script holds the new order at once');
	pg_assert_contains('self.writes = self.writes.then(write)', $place, 'the drops are saved one after the other, in the order they were made');
	pg_assert_contains('if (--self.writing === 0) {', $place, 'the board is read again after the last of them');
	pg_assert_contains('++self.serial;', $place, 'a reading asked before the drop is not drawn over it');
	pg_assert_contains('inHand(board)', board_card_order_js('stamp'), 'a live change waits');
	pg_assert_contains('self.writing', board_card_order_js('inHand'), 'for the save');
}

function test_workspace_board_card_order_a_failed_save_puts_the_card_back()
{
	// With the connection gone the board could not be read again either: the
	// card stayed where it was dropped, as if it had been saved.
	pg_assert_contains('asRead(self);', board_card_order_js('place'), 'the order last read stands again');
	pg_assert_contains('self.readItems', board_card_order_js('take'));
}

function test_workspace_board_card_order_the_board_stays_where_it_was_scrolled()
{
	// Moved up in the third column on a phone, the board jumped back to the
	// first one with the reading after it.
	$draw = board_card_order_js('draw');

	pg_assert_contains('self.colsNode.scrollLeft', $draw);
	pg_assert_contains('cols.scrollLeft = scrolled;', $draw);
}

function test_workspace_board_card_order_finished_earlier_fits_its_column()
{
	// "2 finished earlier" wore the class of the board's round "⋯" button
	// and was drawn 30 px wide, its words over the column beside it.
	$column = board_card_order_js('columnNode');

	pg_assert_contains("k.button('pg-button pg-button-ghost pg-button-sm align-self-start mt-2', t('cb_more_done', column.more))", $column);
}
