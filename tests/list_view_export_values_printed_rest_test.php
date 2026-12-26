<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the remaining lists printed whole: the
 * shared when cell (Visitor Reports, Campaign Profiles, Contact Groups and
 * every other list that prints a moment with it), Courses, a course's
 * learners, the 404 log, Contact Groups and Backups; and the driver's
 * pg_list_cells_export().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');

function test_list_view_export_values_when_cell()
{
	$at = list_view_export_rows_time();
	$cell = pg_list_table_when_cell($at, 'ali');

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cell['export'] ?? null, 'the moment, without "by ali"');
	pg_assert_contains('ali', $cell['html'], 'the screen still names who');
	pg_assert_same(array('type' => 'text', 'value' => ''), pg_list_table_when_cell(0, 'ali')['export'] ?? null, 'no moment: an empty cell, never 1970');
	pg_assert_same(array('type' => 'text', 'value' => ''), pg_list_table_when_cell(null)['export'] ?? null, 'NULL from a join: an empty cell');
}

function test_list_view_export_values_cells_export()
{
	$cells = array('a' => pg_list_cell('1'), 'b' => pg_list_cell('-'), 'c' => pg_list_cell(''));
	$cells = pg_list_cells_export($cells, array('a' => array('number', 1), 'b' => array('number', false), 'c' => array('datetime', null), 'd' => array('number', 4)));

	pg_assert_same(array('type' => 'number', 'value' => 1), $cells['a']['export'] ?? null, 'a figure');
	pg_assert_false(isset($cells['b']['export']), 'false keeps the shown text');
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['c']['export'] ?? null, 'null is an empty cell');
	pg_assert_false(isset($cells['d']), 'a key the row lacks is not added');
	pg_assert_same(null, pg_list_export_time('0'), 'an unknown time');
	pg_assert_same(5, pg_list_export_time('5'));
}

function test_list_view_export_values_printed_screens()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains("'number', (int) \$course['lessons'])", $read('view_courses.php'), 'a course\'s lessons');
	pg_assert_contains("'number', (int) \$course['learners'])", $read('view_courses.php'), 'a course\'s learners');
	pg_assert_contains("'number', (int) \$course['completions'])", $read('view_courses.php'), 'a course\'s completions');
	pg_assert_contains("'date', (string) \$learner['enrolled'])", $read('edit_course.php'), 'the day a learner enrolled');
	pg_assert_contains("'number', (int) \$learner['done'])", $read('edit_course.php'), 'the lessons done, without "of N"');
	pg_assert_contains("'date', pg_list_export_time(\$learner['completed_at']))", $read('edit_course.php'), 'the day it was completed');
	pg_assert_contains("'number', (int) \$hits)", $read('includes/fn/not_found_log_list.php'), 'the requests of a missing address');
	pg_assert_contains("'number', (int) \$crawler_hits)", $read('includes/fn/not_found_log_list.php'), 'the search engines\' requests, 0 where a dash shows');
	pg_assert_contains("'number', (int) \$members)", $read('view_contact_groups.php'), 'a group\'s members');
	pg_assert_contains("'datetime', pg_list_export_time(\$backup_time))", $read('backups.php'), 'a backup\'s moment');
	pg_assert_contains("'created' => pg_list_table_when_cell(", $read('view_visitor_reports.php'), 'Visitor Reports through the when cell');
}
