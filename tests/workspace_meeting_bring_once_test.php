<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two people bringing the same meeting note into a channel, and for
 * a list whose rows were changed meanwhile (ws_meeting_note_bring() and
 * ws_meeting_rows_mark() in includes/workspace/meetings.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php';

function workspace_meeting_bring_once_test_read($decisions, $actions)
{
	$read = array('decisions' => array(), 'actions' => array());

	foreach ($decisions as $index => $text) {
		$read['decisions'][] = array('index' => $index, 'text' => $text);
	}

	foreach ($actions as $index => $text) {
		$read['actions'][] = array('index' => $index, 'cells' => array($text));
	}

	return $read;
}

function test_a_row_written_above_the_others_is_another_list()
{
	$seen = ws_meeting_rows_mark(workspace_meeting_bring_once_test_read(array('We use blue'), array('Call the printer', 'Order paper')));

	pg_assert_same($seen, ws_meeting_rows_mark(workspace_meeting_bring_once_test_read(array('We use blue'), array('Call the printer', 'Order paper'))));
	pg_assert_true($seen !== ws_meeting_rows_mark(workspace_meeting_bring_once_test_read(array('We use blue'), array('Ask the chef', 'Call the printer', 'Order paper'))));
	pg_assert_true($seen !== ws_meeting_rows_mark(workspace_meeting_bring_once_test_read(array('We use green'), array('Call the printer', 'Order paper'))));
}

function test_the_tag_of_a_task_made_is_not_another_list()
{
	pg_assert_same(
		ws_meeting_rows_mark(workspace_meeting_bring_once_test_read(array(), array('Call the printer'))),
		ws_meeting_rows_mark(workspace_meeting_bring_once_test_read(array(), array('Call the printer <#task:59>')))
	);
}

function test_a_note_is_read_again_under_its_lock_before_it_is_brought()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');
	$start = (int) strpos($code, 'function ws_meeting_note_bring(');
	$bring = substr($code, $start, (int) strpos($code, "\n}\n", $start) - $start);

	pg_assert_true(strpos($bring, 'GET_LOCK') < strpos($bring, 'ws_note_for('));
	pg_assert_true(strpos($bring, 'ws_note_for(') < strpos($bring, 'ws_meeting_note_transfer('));
	pg_assert_contains('RELEASE_LOCK', $bring);
	pg_assert_contains('ws_meeting_note_bring($viewer', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
}
