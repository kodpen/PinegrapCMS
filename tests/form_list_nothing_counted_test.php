<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Form List View that counts no record (get_form_list_view.php):
 * its rows are not asked for, since the same search would read every record
 * a second time.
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

// The page's own statement, its query handed to $read in place of db_items().
function _form_list_nothing_counted_rows($number_of_results, $read)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	$start = strpos($source, '$forms = ($number_of_results');
	$end = ($start === false) ? false : strpos($source, '$sql_limit);', $start);
	pg_assert_true($end !== false, 'the rows are read behind the count');

	$sql_select = $sql_join_for_select = $sql_where = $sql_search = $sql_viewer_filter = $sql_order_by = $sql_limit = '';
	$custom_form_page_id = 1;
	$forms = null;
	eval(str_replace(array('db_items(', 'escape('), array('$read(', 'strval('), substr($source, $start, $end - $start) . '$sql_limit);'));

	return $forms;
}

function test_form_list_reads_no_rows_when_none_are_counted()
{
	$asked = 0;
	$read = function ($sql) use (&$asked) {
		$asked++;

		return array(array('id' => 5));
	};

	// The count comes from the server as a text.
	pg_assert_same(array(), _form_list_nothing_counted_rows('0', $read), 'an empty list');
	pg_assert_same(0, $asked, 'and no second reading of the records');

	pg_assert_same(array(array('id' => 5)), _form_list_nothing_counted_rows('1', $read), 'one record');
	pg_assert_same(array(array('id' => 5)), _form_list_nothing_counted_rows(10, $read), 'a count cut to the maximum');
	pg_assert_same(2, $asked);
}
