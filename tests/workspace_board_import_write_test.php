<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a staged Trello board written as a new channel
 * (includes/workspace/board_import_write.php): the person's choices, the
 * columns laid out over the five statuses, the cards to write, a card's
 * task fields and a comment as a task note, on
 * tests/fixtures/trello/board.json.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_stages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/board_import_trello.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/board_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/board_import_write.php');

/**
 * The fixture board as the reader gives it.
 *
 * @return array
 */
function ws_board_import_write_test_board()
{
	$read = ws_board_import_trello_read((string) file_get_contents(dirname(__FILE__) . '/fixtures/trello/board.json'), array('green' => 'Green'), 'Europe/Istanbul');

	return $read['board'];
}

/**
 * A row of lists named L1, L2 … each with the status given.
 *
 * @param string[] $statuses
 * @return array lists, chosen
 */
function ws_board_import_write_test_lists($statuses)
{
	$lists = array();
	$chosen = array();

	foreach ($statuses as $index => $status) {
		$lists[] = array('key' => 'k' . $index, 'name' => 'L' . ($index + 1), 'status' => $status);
		$chosen['k' . $index] = $status;
	}

	return array('lists' => $lists, 'chosen' => $chosen);
}

function test_workspace_board_import_choices_keep_what_is_allowed()
{
	$board = ws_board_import_write_test_board();
	$choices = ws_board_import_choices($board, array(
		'lists'    => array('li1' => 'waiting', 'li2' => 'cancelled', 'li3' => 'nonsense'),
		'members'  => array('m1' => '7', 'm2' => 99),
		'archived' => true,
	), array(7, 8), ws_task_statuses());

	pg_assert_same('waiting', $choices['lists']['li1'], 'a status the person chose is kept');
	pg_assert_same('doing', $choices['lists']['li2'], 'Cancelled is not a list\'s status: the guess stays');
	pg_assert_same('done', $choices['lists']['li3'], 'an unknown status falls back to the guess');
	pg_assert_same(7, $choices['members']['m1'], 'a team member the importer may give tasks to is kept');
	pg_assert_same(0, $choices['members']['m2'], 'somebody else is nobody');
	pg_assert_true($choices['archived'], 'the switch is read');

	$none = ws_board_import_choices($board, array('archived' => 'yes'), array(), ws_task_statuses());

	pg_assert_same('todo', $none['lists']['li1'], 'with no choice the first list keeps its guess');
	pg_assert_true(!$none['archived'], 'the switch starts off');
}

function test_workspace_board_import_columns_follow_the_statuses()
{
	$rows = ws_board_import_write_test_lists(array('done', 'todo', 'doing', 'todo'));
	$layout = ws_board_import_columns($rows['lists'], $rows['chosen'], ws_task_statuses());

	pg_assert_true($layout['ok'], 'four lists fit');
	pg_assert_same(6, $layout['count'], 'four lists, plus a column for Waiting and one for Cancelled');

	$names = array();

	foreach ($layout['columns'] as $column) {
		$names[] = $column['name'] . ':' . $column['status'];
	}

	pg_assert_same(array('L2:todo', 'L4:todo', 'L3:doing', 'Waiting:waiting', 'L1:done', 'Cancelled:cancelled'), $names, 'grouped by status, the board\'s order kept within one');
	pg_assert_same(1, $layout['places']['k3'], 'a list knows its column');
	pg_assert_same(5, $layout['first']['cancelled'], 'archived cards go to the Cancelled column');
	pg_assert_same(3, $layout['first']['waiting'], 'a status without a list has its own column');
}

function test_workspace_board_import_columns_count_the_cancelled_column()
{
	// Eleven lists over four statuses, plus Cancelled: twelve, the limit.
	$fits = ws_board_import_write_test_lists(array('todo', 'todo', 'todo', 'doing', 'doing', 'doing', 'waiting', 'waiting', 'done', 'done', 'done'));
	$layout = ws_board_import_columns($fits['lists'], $fits['chosen'], ws_task_statuses());

	pg_assert_true($layout['ok'], 'eleven lists over four statuses fit');
	pg_assert_same(12, $layout['count'], 'with Cancelled they make twelve');

	// Eleven lists with no Waiting one: Waiting and Cancelled make thirteen.
	$over = ws_board_import_write_test_lists(array('todo', 'todo', 'todo', 'todo', 'doing', 'doing', 'doing', 'done', 'done', 'done', 'done'));
	$refused = ws_board_import_columns($over['lists'], $over['chosen'], ws_task_statuses());

	pg_assert_true(!$refused['ok'], 'a board over the limit is refused');
	pg_assert_same(13, $refused['count'], 'with the count');
}

function test_workspace_board_import_cards_and_their_tasks()
{
	$board = ws_board_import_write_test_board();
	$off = ws_board_import_card_order($board, false);
	$on = ws_board_import_card_order($board, true);

	pg_assert_same(count($on) - 1, count($off), 'the one archived card is left out while the switch is off');

	$choices = ws_board_import_choices($board, array('members' => array('m1' => 7)), array(7), ws_task_statuses());
	$layout = ws_board_import_columns($board['lists'], $choices['lists'], ws_task_statuses());
	$picked = null;
	$old = null;

	foreach ($board['cards'] as $card) {
		if ($card['title'] === 'Pick the colours') {
			$picked = $card;
		} elseif ($card['title'] === 'Old card') {
			$old = $card;
		}
	}

	$task = ws_board_import_task_data($picked, $choices, $layout, 42);

	pg_assert_same('todo', $task['data']['status'], 'a card takes its list\'s status');
	pg_assert_same(0, $task['column'], 'and its list\'s column');
	pg_assert_same(array(7), $task['data']['assignees'], 'a matched member is on it; an unmatched one is not');
	pg_assert_same(42, $task['data']['channel_id'], 'in the new channel');
	pg_assert_same('2026-03-01', $task['data']['start_date'], 'its start day kept');

	$cancelled = ws_board_import_task_data($old, $choices, $layout, 42);

	pg_assert_same('cancelled', $cancelled['data']['status'], 'an archived card is cancelled');
	pg_assert_same($layout['first']['cancelled'], $cancelled['column'], 'in the Cancelled column');
	pg_assert_same(array(), $cancelled['data']['assignees'], 'with nobody on it');
}

function test_workspace_board_import_comment_text()
{
	pg_assert_same("**Can Demir** · 3 Mar 2026\n\nSecond note", ws_board_import_comment_text(array('author' => 'Can *Demir*', 'text' => ' Second note '), '3 Mar 2026'), 'writer and date first, the words under them');
	pg_assert_same('Only words', ws_board_import_comment_text(array('author' => '', 'text' => 'Only words'), ''), 'nothing to put first');
}

function test_workspace_board_import_comment_when_is_a_whole_date()
{
	// The note keeps the words for good: a moment of today or yesterday must
	// not be written as "14:22" or "Yesterday 14:22".
	$now = time();

	pg_assert_same(date('d.m.Y H:i', $now), ws_board_import_comment_when($now), 'today keeps its date');
	pg_assert_same(date('d.m.Y H:i', $now - 86400), ws_board_import_comment_when($now - 86400), 'yesterday keeps its date');
	pg_assert_same('', ws_board_import_comment_when(0), 'no time, no words');
}

function test_workspace_board_import_comment_text_fits_a_note()
{
	// A Trello comment may be longer than a task note takes; it is cut to
	// fit, not refused and lost.
	$max = defined('WS_TASK_NOTE_MAX') ? WS_TASK_NOTE_MAX : 4000;
	$text = ws_board_import_comment_text(array('author' => 'Can Demir', 'text' => str_repeat('ş', $max + 500)), '03.03.2026 10:00');

	pg_assert_same($max, mb_strlen($text, 'UTF-8'), 'cut at the note limit, writer and date counted');
	pg_assert_same(0, strpos($text, "**Can Demir** · 03.03.2026 10:00\n\n"), 'writer and date kept');
	pg_assert_same('…', mb_substr($text, -1, 1, 'UTF-8'), 'the cut is marked');
	pg_assert_same('Short', ws_board_import_comment_text(array('author' => '', 'text' => 'Short'), ''), 'a short one as it is');
}

function test_workspace_board_import_task_values()
{
	$fields = array(
		array('id' => 31, 'name' => 'Stage', 'type' => 'status', 'options' => array('card' => true, 'choices' => array(array('key' => 's1', 'label' => 'Draft', 'color' => '')))),
		array('id' => 32, 'name' => 'Budget', 'type' => 'number', 'options' => array('decimals' => 6)),
	);
	$kept = ws_board_import_task_values($fields, array('f1' => 31, 'f2' => 32, 'f3' => 33), array('f1' => 's9', 'f2' => 12, 'f3' => 'deleted since', 'f4' => 'never made'));

	pg_assert_same(array(32 => 12.0), $kept['values'], 'a value refused, or without a field, costs no other');
	pg_assert_same(3, $kept['left'], 'and is counted');
	pg_assert_same(array('values' => array(), 'left' => 0), ws_board_import_task_values($fields, array(), array()), 'a card without values');
}
