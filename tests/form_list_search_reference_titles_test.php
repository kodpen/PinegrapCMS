<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a form data list's search by the title of the record a Reference
 * field names (includes/fn/widgets_list_search.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');

// The fields of the list's form, a title field of each form pointed at.
function _test_flsrt_references($shown = null)
{
	return pg_sw_list_search_reference_fields(
		array(12, 14, 15, 16, 17),
		array(
			12 => array('kind' => 'reference', 'reference_page_id' => 8),
			13 => array('kind' => 'reference', 'reference_page_id' => 8),
			14 => array('kind' => 'number', 'reference_page_id' => 0),
			16 => array('kind' => 'reference', 'reference_page_id' => 0),
			17 => array('kind' => 'reference', 'reference_page_id' => 9),
		),
		function ($form) { return ($form === 8) ? 41 : 0; },
		function ($form) use ($shown) { return $shown; }
	);
}

// Only searched Reference fields whose form has a title to read.
function test_form_list_search_reference_fields()
{
	pg_assert_same(array(array('field' => 12, 'form' => 8, 'title' => 41, 'shown' => null)), _test_flsrt_references());
	pg_assert_same(array(), pg_sw_list_search_reference_fields(array(14, 15), array(), function () { return 41; }, function () { return null; }));
}

// The records whose Reference field names a complete record with that title,
// by its code or by its address name.
function test_form_list_search_reference_sql()
{
	$sql = pg_sw_list_search_reference_sql(_test_flsrt_references(), "title_q.data LIKE '%Lena%'");
	pg_assert_same(1, count($sql));
	foreach (array("title_q.form_field_id = '41'", "forms.page_id = '8'", 'forms.complete = 1', "title_q.data LIKE '%Lena%'", 'forms.reference_code', 'forms.address_name', "fd_r.form_field_id = '12'") as $part) {
		pg_assert_true(strpos($sql[0], $part) !== false, 'has ' . $part);
	}
	pg_assert_same(array(), pg_sw_list_search_reference_sql(array(), 'x'));
}

// A title the site does not show the visitor finds nothing: the condition
// holds in every part that reads the titles.
function test_form_list_search_reference_sql_holds_back()
{
	$sql = pg_sw_list_search_reference_sql(_test_flsrt_references('(0 = 1)'), 'x');
	pg_assert_same(substr_count($sql[0], 'title_q.form_field_id'), substr_count($sql[0], 'AND (0 = 1)'));
	pg_assert_true(substr_count($sql[0], 'AND (0 = 1)') > 0);
}

// The fields, the record's columns and the titles are one set of ids.
function test_form_list_search_union()
{
	$sql = pg_sw_list_search_union_sql(7, '12,14', 'FOUND', array("forms.id = '5'"), array('SELECT TITLES'));
	pg_assert_true(strpos($sql, 'forms.id IN (SELECT found_q.id') === 0);
	pg_assert_same(2, substr_count($sql, 'UNION'));
	pg_assert_true(strpos($sql, "forms.page_id = '7'") !== false);

	$sql = pg_sw_list_search_union_sql(7, '12,14', 'FOUND', array(), array('SELECT TITLES'));
	pg_assert_same(1, substr_count($sql, 'UNION'));
	pg_assert_true(strpos($sql, 'forms.page_id') === false);
}

// The list's renderer asks for them.
function test_form_list_search_reference_wired()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(strpos($source, 'pg_sw_list_search_reference_sql(') !== false);
}
