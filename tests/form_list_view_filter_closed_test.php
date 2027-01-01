<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic Form List View failing closed: a stored filter that
 * names a field the form no longer has, or an operator outside the list,
 * closes the list (pg_form_list_view_filters_closed()) on every path that
 * reads the view's filters, and the edit screen keeps the row and says so.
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

// A form_list_view_filters row as the database gives it.
function _classic_closed_row($field_id, $operator = 'is equal to', $standard = '')
{
	return array('form_field_id' => (string) $field_id, 'standard_field' => $standard, 'operator' => $operator,
		'value' => 'Published', 'dynamic_value' => '', 'dynamic_value_attribute' => '0');
}

function _classic_closed_ask($filters)
{
	return pg_form_list_view_filters_closed(
		$filters,
		array(array('id' => '7', 'type' => 'pick list'), array('id' => '8', 'type' => 'text box')),
		array(array('value' => 'reference_code', 'sql_name' => 'forms.reference_code')));
}

// The field present: open. The field gone from the form: closed, whatever
// the other filters are.
function test_classic_list_closed_by_a_missing_field()
{
	pg_assert_false(_classic_closed_ask(array()), 'no filter lists every record');
	pg_assert_false(_classic_closed_ask(array(_classic_closed_row(7), _classic_closed_row(8, 'contains'))));
	pg_assert_true(_classic_closed_ask(array(_classic_closed_row(9))), 'the field is not in the form');
	pg_assert_true(_classic_closed_ask(array(_classic_closed_row(7), _classic_closed_row(9))), 'one is enough');
	pg_assert_false(_classic_closed_ask(array(_classic_closed_row(0, 'is equal to', 'reference_code'))));
	pg_assert_true(_classic_closed_ask(array(_classic_closed_row(0, 'is equal to', 'no_such_field'))));
}

function test_classic_list_closed_by_an_unknown_operator()
{
	foreach (pg_form_list_view_filter_operators() as $operator) {
		pg_assert_false(_classic_closed_ask(array(_classic_closed_row(7, $operator))), $operator);
	}
	pg_assert_true(_classic_closed_ask(array(_classic_closed_row(7, ''))));
	pg_assert_true(_classic_closed_ask(array(_classic_closed_row(7, 'eşittir'))));
	pg_assert_same(pg_design_ai_bind_operators(), pg_form_list_view_filter_operators(), 'the designed list has the same operators');
}

// A row with no field is blank, as on a designed list.
function test_classic_list_blank_row_counts_nowhere()
{
	pg_assert_false(_classic_closed_ask(array(_classic_closed_row(0), _classic_closed_row(0, ''))));
}

// The edit screen names the cause: the field first, then the operator.
function test_classic_list_filter_problem()
{
	$fields = array(array('id' => 7));
	pg_assert_same('', pg_form_list_view_filter_problem(_classic_closed_row(7), $fields, array()));
	pg_assert_same('field', pg_form_list_view_filter_problem(_classic_closed_row(9, ''), $fields, array()));
	pg_assert_same('operator', pg_form_list_view_filter_problem(_classic_closed_row(7, ''), $fields, array()));
}

// Every file that reads the stored filters for records asks the rule once a
// read, and builds no filter SQL once the list is closed. The others only
// copy or delete the rows, or are the edit screen.
function test_classic_list_every_reader_asks_the_rule()
{
	$readers = array(
		'get_form_list_view.php' => 2,
		'get_form_view_directory_screen_content.php' => 1,
		'get_page.php' => 2,
		'get_sitemap_info.php' => 1,
		'site_content.php' => 1,
		'update_search_index.php' => 1,
	);
	$found = array();
	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{*,*/*,*/*/*}.php', GLOB_BRACE)) as $path) {
		$source = (string) file_get_contents($path);
		$reads  = preg_match_all('/(?<!DELETE )FROM form_list_view_filters/', $source);
		// record_live_time.php only collects the date fields the filters compare
		// with the clock, to draw kept pages anew: it shows no record.
		// privacy_still_running.php shows none either: it asks whether a list
		// has a record, and one it cannot read keeps it from being deleted.
		// record_files.php holds a copy of the rule (record_files_test.php).
		// layouts.php shows none: it hands the filters to the list widget,
		// which closes by its own rule (pg_sw_filter_sql_closed()).
		if (!$reads || in_array(basename($path), array('edit_form_list_view.php', 'record_live_time.php', 'privacy_still_running.php', 'record_files.php', 'layouts.php'), true)) {
			continue;
		}
		$found[basename($path)] = $reads;
		pg_assert_same($reads, substr_count($source, 'pg_form_list_view_filters_closed($filters, $custom_fields, $standard_fields)'), basename($path) . ' asks the rule once a read');
		pg_assert_same($reads, substr_count($source, 'foreach ($filters_closed ? array() : $filters as $filter)'), basename($path) . ' builds no filter SQL on a closed list');
		pg_assert_same(0, substr_count($source, 'foreach ($filters as $filter)'), basename($path));
	}
	ksort($found);
	pg_assert_same($readers, $found);

	// The visitor's browse filter joins the stored ones after the question.
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	pg_assert_true(strrpos($list, 'pg_form_list_view_filters_closed(') < strpos($list, "'date_format' => \$selected_browse_field_date_format"));
}

// The edit screen hands each row its problem, keeps a stored field that left
// the form through a save, and stores an unknown operator as none.
function test_classic_list_edit_screen_keeps_and_names_the_filter()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_form_list_view.php');
	pg_assert_contains("pg_form_list_view_filter_problem(\$filter, \$form_fields, \$standard_fields)", $screen);
	pg_assert_contains("['filter_' . \$i . '_field'] ?? '', \$filter_field_ids)", $screen);
	pg_assert_contains("['order_by_' . \$number] ?? '', \$form_field_ids,", $screen);
	pg_assert_contains('if (!in_array($operator, pg_form_list_view_filter_operators(), true)) {', $screen);

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$output = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	foreach (array(
		'(incompatible — choose again)',
		'This field is not in the form, so no record is shown. Choose the field again.',
		'This operator is not known, so no record is shown. Choose the operator again.',
	) as $text) {
		pg_assert_contains("lang('" . $text . "')", $js);
		pg_assert_contains("'" . $text . "' => lang('" . $text . "')", $output);
	}
}
