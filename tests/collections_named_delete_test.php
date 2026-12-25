<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a delete confirmation says of the other records that name
 * the deleted one in a Reference field (includes/fn/collection_rows.php).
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

function test_collections_named_delete_question()
{
	$one = 'WARNING: This submitted form will be permanently deleted.';
	pg_assert_same($one, pg_coll_rows_delete_question($one, 0, false), 'the old call');
	pg_assert_same($one, pg_coll_rows_delete_question($one, 0, false, 0), 'nobody names it');
	pg_assert_same($one . ' 1 other submitted form names it in a Reference field: it is not deleted, but it no longer shows this name.', pg_coll_rows_delete_question($one, 0, false, 1));
	pg_assert_same($one . ' 12 other submitted forms name it in a Reference field: they are not deleted, but they no longer show this name.', pg_coll_rows_delete_question($one, 0, false, 12));
	pg_assert_same($one . ' Its 3 rows of Record rows fields are deleted with it. 2 other submitted forms name it in a Reference field: they are not deleted, but they no longer show this name.', pg_coll_rows_delete_question($one, 3, false, 2), 'both');

	$many = 'WARNING: Selected submitted form(s) will be permanently deleted.';
	pg_assert_same($many . ' 1 other submitted form names one of them in a Reference field: it is not deleted, but it no longer shows that name.', pg_coll_rows_delete_question($many, 0, true, 1));
	pg_assert_same($many . ' 12 other submitted forms name one of them in a Reference field: they are not deleted, but they no longer show that name.', pg_coll_rows_delete_question($many, 0, true, 12));
}

// Counting stops one past the limit; the limit itself is still a number.
function test_collections_named_delete_more_than_the_limit()
{
	$limit = pg_format_number(pg_coll_reference_named_limit(), 0);
	pg_assert_same($limit . ' other submitted forms name it in a Reference field: they are not deleted, but they no longer show this name.', pg_coll_reference_named_note(pg_coll_reference_named_limit(), false));
	pg_assert_same('More than ' . $limit . ' other submitted forms name it in a Reference field: they are not deleted, but they no longer show this name.', pg_coll_reference_named_note(pg_coll_reference_named_limit() + 1, false));
	pg_assert_same('More than ' . $limit . ' other submitted forms name one of them in a Reference field: they are not deleted, but they no longer show that name.', pg_coll_reference_named_note(pg_coll_reference_named_limit() + 1, true));
}

function test_collections_named_delete_value_names()
{
	$names = array('AB12CD34EF' => true, 'news' => true);
	pg_assert_true(pg_coll_reference_value_names('AB12CD34EF', $names));
	pg_assert_true(pg_coll_reference_value_names('x1, news', $names), 'one of several, by its address name');
	pg_assert_false(pg_coll_reference_value_names('newsroom', $names), 'a longer name is another record');
	pg_assert_false(pg_coll_reference_value_names('News', $names), 'byte for byte, as the lookup');
	pg_assert_false(pg_coll_reference_value_names('', $names));
}

// One code a row is found by the index; only a text box is searched through.
function test_collections_named_delete_queries()
{
	pg_assert_same(array(), pg_coll_reference_named_queries(array(7 => false), array()));

	$single = pg_coll_reference_named_queries(array(7 => false), array('AB12', 'news'));
	pg_assert_same(1, count($single));
	pg_assert_contains("form_field_id IN (7) AND form_id > 0 AND data IN ('AB12','news')", $single[0]);

	$text_box = pg_coll_reference_named_queries(array(7 => false, 9 => true), array('a_b'));
	pg_assert_same(2, count($text_box));
	pg_assert_contains("form_field_id IN (7,9)", $text_box[0]);
	pg_assert_contains("form_field_id IN (9)", $text_box[1]);
	pg_assert_contains("data LIKE '%,%'", $text_box[1]);

	$whole = pg_coll_reference_named_queries(array(7 => false), array_map('strval', range(1, 201)));
	pg_assert_same(1, count($whole), 'many names: the fields are read once');
	pg_assert_false(strpos($whole[0], 'data IN'));
}

function test_collections_named_delete_confirmations_count_them()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('pg_coll_reference_named_count(array_merge(array($id), $rows_held))', $screen, 'the record screen');

	$list = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	pg_assert_contains('$mass_rows_count, true, $mass_named_count)', $list, 'Delete All Forms');

	$chosen = file_get_contents(PG_FUNCTIONS_DIR . '/delete_submitted_forms.php');
	pg_assert_contains('pg_coll_reference_named_count(array_merge($rows_form_ids, is_array($rows_held) ? $rows_held : array()))', $chosen, 'Delete Selected');
}
