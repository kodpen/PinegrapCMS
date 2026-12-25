<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task somebody else took over (includes/workspace/task_taken.php):
 * who is told, one line for a bulk change, no device banner, and the line
 * taken back.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_task_taken_source($name)
{
	$fn = new ReflectionFunction($name);

	return implode('', array_slice(file($fn->getFileName()), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));
}

function test_ws_task_taken_tells_whoever_somebody_else_took_off()
{
	pg_assert_same(array(4), ws_task_taken_told(array(4), 7), 'taken off by somebody else');
	pg_assert_same(array(), ws_task_taken_told(array(7), 7), 'taken off by themselves');
	pg_assert_same(array(4, 5), ws_task_taken_told(array('4', 7, 5, 4, 0), 7), 'each once');
	pg_assert_same(array(), ws_task_taken_told(array(), 7));

	$source = workspace_task_taken_source('ws_task_set_assignees');
	pg_assert_true(strpos($source, "ws_task_taken_note((int) \$viewer['id'], \$task_id, \$removed, \$added);") !== false, 'where the people of a task are written');
}

function test_ws_task_taken_bulk_is_one_line_a_person()
{
	pg_assert_same(false, ws_task_taken_hold(), 'nothing is held outside a bulk change');
	$state = array();

	foreach (array(11, 12, 13) as $task_id) {
		ws_task_taken_hold(true);
		ws_task_taken_note(7, $task_id, ($task_id === 13) ? array(4, 5) : array(4), array());
		// Kept in the change's snapshot between its slices.
		$state = json_decode(json_encode(ws_task_taken_merge($state, ws_task_taken_hold(false))), true);
	}

	pg_assert_same(array(4 => array('tasks' => array(11, 12, 13), 'by' => array()), 5 => array('tasks' => array(13), 'by' => array())), $state);
	pg_assert_same(false, ws_task_taken_hold(), 'and is let go');
	pg_assert_same(array(4 => array('tasks' => array(11, 12), 'by' => array(8, 9))), ws_task_taken_add(ws_task_taken_add(array(), array(4), 11, array(8)), array(4), 12, array(8, 9)), 'who took them, each once');

	pg_assert_true(strpos(workspace_task_taken_source('ws_bulk_finish'), "ws_task_taken_tell(\$state['taken'] ?? array()") !== false, 'told when the change is through');
	$step = workspace_task_taken_source('ws_bulk_step');
	$on = strpos($step, 'ws_task_taken_hold(true);');
	$write = strpos($step, '$done = ws_change_write(');
	pg_assert_true(($on !== false) && ($on < $write) && ($write < strpos($step, 'ws_task_taken_hold(false)')), 'held around each write');
}

function test_ws_task_taken_goes_to_the_bell_alone()
{
	$source = workspace_task_taken_source('ws_task_taken_tell');

	pg_assert_true(strpos($source, "'quiet'    => true") !== false, 'no device banner');
	pg_assert_true(strpos($source, "'separate' => true") !== false, 'never folded into an unread one');
	pg_assert_same(false, strpos($source, "'task_id'"), 'a private task would hide the line from whoever is off it');
	pg_assert_same('tasks', ws_notice_tool_kinds()['task_taken'] ?? null);
}

function test_ws_task_taken_text_fits_and_gives_back()
{
	$text = ws_task_taken_text(array('tasks' => range(1000000001, 1000000400), 'by' => range(1000000001, 1000000040)));
	$of = ws_task_taken_read($text);

	pg_assert_true(strlen($text) <= 1000, 'the column\'s length');
	pg_assert_same(400, $of['count']);
	pg_assert_same(array(50, 10), array(count($of['tasks']), count($of['by'])));

	$one = array('count' => 1, 'tasks' => array(11), 'by' => array(8));
	pg_assert_same(0, ws_task_taken_without($one, 11)['count'], 'on it again: nothing is left');
	pg_assert_same(null, ws_task_taken_without($one, 12), 'another task');
	pg_assert_same(array('count' => 399, 'tasks' => 49), array_map(function ($v) { return is_array($v) ? count($v) : $v; }, array_intersect_key(ws_task_taken_without($of, 1000000001), array('count' => 1, 'tasks' => 1))));
	pg_assert_same(array('count' => 0, 'tasks' => array(), 'by' => array()), ws_task_taken_read(null), 'nothing kept beside it');
}
