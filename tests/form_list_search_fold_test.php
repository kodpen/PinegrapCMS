<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests how the search box of a form data list reads a typed text
 * (pg_list_search_text_sql() in includes/fn/list_paging.php) and that the
 * list asks it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// e() reads db::$con; without a connection it adds slashes.
function form_list_search_fold_test_db()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

// A visitor who typed "ışık" did not find the runner "İbrahim Işık":
// utf8mb4_unicode_ci folds I with i and keeps ı apart.
function test_form_list_search_takes_the_four_i_letters_for_one()
{
	form_list_search_fold_test_db();

	foreach (array('ışık', 'ISIK', 'isik', 'İşik') as $typed) {
		$sql = pg_list_search_text_sql('fd_q.data', $typed, 'utf8mb4');

		pg_assert_contains("REPLACE(REPLACE(CONVERT(fd_q.data USING utf8mb4), 'İ', 'i'), 'ı', 'i') LIKE '%" . pg_list_search_fold($typed) . "%'", $sql, $typed);
		pg_assert_contains("fd_q.data LIKE '%" . $typed . "%'", $sql, 'and the text as typed');
		pg_assert_same(array('(', ')'), array($sql[0], substr($sql, -1)), 'one condition in brackets');
	}

	pg_assert_same("(fd_q.data LIKE '%Kaya%')", pg_list_search_text_sql('fd_q.data', 'Kaya', 'utf8mb4'), 'a text without such a letter asks nothing more');
	pg_assert_same("(fd_q.data LIKE '%a?b%')", pg_list_search_text_sql('fd_q.data', 'a?b', 'utf8mb4'), 'a question mark is no placeholder');
}

function test_form_list_search_is_asked_by_the_list()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$start = strpos($widget, 'function _render_system_widget_form_list(');
	$widget = substr($widget, $start, strpos($widget, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("pg_list_search_text_sql('fd_q.data', \$text)", $widget);
	pg_assert_same(1, substr_count($widget, 'AND $q_found'), 'alone');
	pg_assert_contains('pg_sw_list_search_union_sql($custom_form_page_id, $sf_in, $q_found,', $widget, 'beside the record\'s own columns');
	pg_assert_true(strpos($widget, 'fd_q.data LIKE') === false, 'no plain LIKE is left');
}
