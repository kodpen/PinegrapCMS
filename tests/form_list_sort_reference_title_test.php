<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a form data list sorted by a Reference field: by the title of the
 * record named, which the page prints, and not by its stored code.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');

function _test_flsr_order($type, $multiple, $shown = null)
{
	return pg_sw_form_list_field_order('sort_data', 12, $type, $multiple, 'reference', 'ASC', array('field' => 12, 'form' => 8, 'title' => 41, 'shown' => $shown));
}

function test_form_list_sorts_a_reference_by_the_title_it_names()
{
	foreach (array('pick list', 'radio button', 'text box') as $type) {
		$order = _test_flsr_order($type, 0);
		pg_assert_same('sort_data_named.title ASC', $order['sql'], $type);
		pg_assert_contains("sort_data.form_field_id = '12'", $order['join']);
		pg_assert_contains("title_q.form_field_id = '41'", $order['join']);
		pg_assert_contains('GROUP BY title_u.code', $order['join'], 'a record is listed once');
	}
	pg_assert_contains("SUBSTRING_INDEX(sort_data.data, ',', 1)", _test_flsr_order('text box', 0)['join'], 'the first of several codes');
}

function test_form_list_sorts_several_references_by_their_titles_together()
{
	foreach (array(array('check box', 0), array('pick list', 1)) as $field) {
		$order = _test_flsr_order($field[0], $field[1]);
		pg_assert_same('', $order['join'], 'no join that repeats the record');
		pg_assert_contains('GROUP_CONCAT(sort_data_named.title ORDER BY sort_data.id ASC', $order['sql']);
	}
}

// The order tells nothing of a record whose name the page keeps back.
function test_form_list_sort_reads_only_titles_the_visitor_is_told()
{
	pg_assert_contains('AND (forms.id = 5)', _test_flsr_order('pick list', 0, '(forms.id = 5)')['join']);
	pg_assert_contains('AND (forms.id = 5)', _test_flsr_order('check box', 0, '(forms.id = 5)')['sql']);
}

function test_form_list_sorts_a_reference_without_a_title_as_before()
{
	pg_assert_same('sort_data.data ASC', pg_sw_form_list_field_order('sort_data', 12, 'pick list', 0, 'reference', 'ASC')['sql']);
}

function test_form_list_and_its_place_twin_ask_for_the_reference()
{
	foreach (array('_render_system_widget_form_list', 'pg_place_list_order') as $function) {
		pg_assert_contains('pg_sw_list_sort_reference(', pg_test_function_source($function), $function);
	}
}
