<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a form data list's search in the rows of its records
 * (includes/fn/widgets_list_search.php): which fields are rows, which
 * records hold a row found, and which list the search index takes for them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');

function _test_flsrw_kinds()
{
	return array(
		12 => array('kind' => 'rows', 'reference_page_id' => 8),
		13 => array('kind' => 'reference', 'reference_page_id' => 8),
		14 => array('kind' => 'rows', 'reference_page_id' => 9),
		15 => array('kind' => 'rows', 'reference_page_id' => 0),
	);
}

// Only a rows field whose rows have a title is read by it.
function test_form_list_search_rows_fields()
{
	pg_assert_same(
		array(array('field' => 12, 'form' => 8, 'title' => 41)),
		pg_sw_list_search_rows_fields(array(11, 12, 13, 14, 15), _test_flsrw_kinds(), function ($form) { return ($form === 8) ? 41 : 0; })
	);
}

// The codes a rows field stores are no text: "nar" stands in one of a
// thousand of them by chance.
function test_form_list_search_reads_no_codes_of_rows()
{
	pg_assert_same(array(11, 13), pg_sw_list_search_text_ids(array(11, 12, 13), _test_flsrw_kinds()));
	pg_assert_same(array(0), pg_sw_list_search_text_ids(array(12), _test_flsrw_kinds()), 'a list that searches the rows alone');
}

function test_form_list_search_rows_holders()
{
	$holders = pg_sw_list_search_rows_holders(array(
		array('form_id' => '5', 'data' => 'AAAAAAAAA1, AAAAAAAAA2'),
		array('form_id' => '6', 'data' => 'AAAAAAAAA3'),
		array('form_id' => '7', 'data' => ''),
	));

	pg_assert_same(array('AAAAAAAAA1' => array(5), 'AAAAAAAAA2' => array(5), 'AAAAAAAAA3' => array(6)), $holders);
}

// The list asks for the rows' titles and reads its other fields as text.
function test_form_list_search_rows_wired()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	pg_assert_contains('pg_sw_list_search_rows_sql(', $source);
	pg_assert_contains("pg_tr_search_list_records(\$field['form'], array(\$field['title']), \$text)", $source, 'and for their titles in the language of the page');
	pg_assert_contains("implode(',', \$search_text_ids)", $source);
}

// Which list the search index draws as the rows of the record; what it takes
// of them: tests/site_search_rows_test.php.
function test_search_index_knows_the_rows_of_the_record()
{
	$rows = array('field' => 'reference_code', 'operator' => 'is equal to', 'value' => '', 'dynamic_value' => 'shown record rows', 'dynamic_value_attribute' => 'ingredients');

	pg_assert_true(pg_coll_rows_lists_shown(array(array('field' => 'status'), $rows)));
	pg_assert_false(pg_coll_rows_lists_shown(array(array('value' => 'ABCDEFGHI1') + $rows)), 'a fixed value wins');
	pg_assert_false(pg_coll_rows_lists_shown(array(array('dynamic_value' => 'shown record') + $rows)));
	pg_assert_false(pg_coll_rows_lists_shown(null));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("UPDATE_SEARCH_INDEX === true && pg_coll_rows_lists_shown(", $source);
}

// A text in quotes is looked for whole, without them: no title holds the
// marks. A phone writes the curly ones.
function test_list_search_takes_the_quotes_off_a_phrase()
{
	foreach (array('"lentil soup"', ' "lentil soup" ', "\u{201C}lentil soup\u{201D}", "\u{201E}lentil soup\u{201C}", "\u{00AB}lentil soup\u{00BB}") as $typed) {
		pg_assert_same('lentil soup', pg_list_search_phrase($typed), $typed);
		pg_assert_same(array(), pg_product_search_words($typed), 'its words are not looked for one by one');
		pg_assert_same('(lentil soup)', pg_sw_list_search_conditions($typed, function ($text) { return array($text); })['where']);
		pg_assert_same(array('%lentil soup%'), pg_product_search_where($typed, array('name'), '')['params']);
	}

	foreach (array('12"', '"', '""', '" "', 'soup "lentil"', 'lentil soup', '') as $typed) {
		pg_assert_same($typed, pg_list_search_phrase($typed), $typed);
	}
}
