<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Classroom page" list of Edit Course: the pages an e-mail is drawn from
 * are left out, the page already chosen stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/courses_admin.php');

function course_classroom_page_test_pages()
{
	return array(
		array('page_id' => 5, 'folder_id' => 1, 'name' => 'Classroom'),
		array('page_id' => 6, 'folder_id' => 1, 'name' => 'Welcome e-mail'),
		array('page_id' => 7, 'folder_id' => 1, 'name' => 'Reply e-mail'),
	);
}

function test_course_classroom_pages_leave_mail_pages_out()
{
	$names = array_column(pg_course_classroom_pages(course_classroom_page_test_pages(), array(6, 7), 0), 'name');
	pg_assert_same(array('Classroom'), $names, 'no page chosen');

	$names = array_column(pg_course_classroom_pages(course_classroom_page_test_pages(), array(6, 7), 7), 'name');
	pg_assert_same(array('Classroom', 'Reply e-mail'), $names, 'the chosen one stays');
}

function test_course_mail_page_ids_of_a_widget_setting()
{
	$config = json_encode(array('regionType' => 'registration', 'welcome_email_page_id' => 12, 'next_page_id' => 13, 'reset_email_page_id' => '14', 'order_receipt_email_page_id' => 0));
	pg_assert_same(array(12, 14), pg_course_mail_page_ids_of_config($config), 'only the e-mail page settings that name a page');
	pg_assert_same(array(), pg_course_mail_page_ids_of_config('not json'), 'an unreadable setting');
}

function test_course_mail_page_columns_exist()
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach (pg_course_mail_page_columns() as $table => $columns) {
		pg_assert_same(1, preg_match('/CREATE TABLE `' . $table . '` \((.*?)\n\)/s', $sql, $match), $table . ' is a table');

		foreach ($columns as $column) {
			pg_assert_contains('`' . $column . '`', $match[1], $table . ' has ' . $column);
		}
	}
}
