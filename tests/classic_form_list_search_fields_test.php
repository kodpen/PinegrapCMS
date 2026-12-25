<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields the search of a classic Form List View reads: a field
 * for office use only is searched for somebody who may edit the form's
 * records (pg_form_list_view_search_fields()).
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

// The form's fields as the page reads them, one of each kind the search reads
// in its own way, each beside an office use only twin.
function _classic_search_fields()
{
	$fields = array();
	$id     = 0;
	foreach (array('text box' => 0, 'pick list' => 1, 'check box' => 0, 'file upload' => 0, 'signature' => 0) as $type => $multiple) {
		foreach (array('0', '1') as $office) {
			$id++;
			$fields[] = array('id' => (string) $id, 'name' => 'field_' . $id, 'type' => $type, 'multiple' => (string) $multiple, 'office_use_only' => $office);
		}
	}
	return $fields;
}

function _classic_search_ids($fields, $edits)
{
	return array_column(pg_form_list_view_search_fields($fields, $edits), 'id');
}

function test_classic_list_search_fields_for_each_reader()
{
	pg_assert_same(array('1', '3', '5', '7', '9'), _classic_search_ids(_classic_search_fields(), false), 'a visitor, or a member who may not edit');
	pg_assert_same(array('1', '2', '3', '4', '5', '6', '7', '8', '9', '10'), _classic_search_ids(_classic_search_fields(), true), 'somebody who may edit the records');
}

function test_classic_list_search_with_no_field_left()
{
	pg_assert_same(array(), _classic_search_ids(array(array('id' => '2', 'type' => 'text box', 'multiple' => '0', 'office_use_only' => '1')), false));
	pg_assert_same(array(), _classic_search_ids(array(), false));
	pg_assert_same(array(), _classic_search_ids(array(), true));
}

// The loop of the page's own source, run on the fields each reader has.
function _classic_search_sql($custom_fields, $sql_search, $edits)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	$start  = strpos($source, '// loop through all custom fields in order to prepare sql for search');
	$end    = strpos($source, '// wrap sql search in an and clause');
	pg_assert_true(($start !== false) && ($end > $start), 'the search loop is found');
	$code = substr($source, $start, $end - $start);
	pg_assert_same(1, substr_count($source, '$reader_fields = pg_form_list_view_search_fields($custom_fields, pg_sw_can_edit_submitted_forms($custom_form_page_id));'), 'the page asks who may edit the records');
	$reader_fields = pg_form_list_view_search_fields($custom_fields, $edits);
	$code = str_replace(array('escape(escape_like(', 'prepare_form_data_for_input($search_query, $custom_field[\'type\'])))'), array('((', '$search_query))'), $code);
	$search_query = 'word';
	eval($code);
	return $sql_search;
}

function test_classic_list_search_sql_for_each_reader()
{
	$ids = function ($sql) {
		preg_match_all("/form_field_id = '(\d+)'/", $sql, $found);
		return $found[1];
	};
	$standard = "(forms.reference_code LIKE '%word%') ";
	pg_assert_same(array('1', '3', '5', '7', '9'), $ids(_classic_search_sql(_classic_search_fields(), $standard, false)));
	pg_assert_same(array('1', '2', '3', '4', '5', '6', '7', '8', '9', '10'), $ids(_classic_search_sql(_classic_search_fields(), $standard, true)));

	$office = array(array('id' => '2', 'type' => 'text box', 'multiple' => '0', 'office_use_only' => '1'));
	pg_assert_same($standard, _classic_search_sql($office, $standard, false), 'the standard fields alone');
	pg_assert_same(0, strpos(_classic_search_sql(_classic_search_fields(), '', false), '('), 'no OR before the first field');
}

function test_classic_list_reads_the_office_mark()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	$start  = strpos($source, '// get all custom fields for custom form');
	pg_assert_true(strpos(substr($source, $start, 500), 'office_use_only') !== false);
}

function test_classic_list_browse_fields_for_each_reader()
{
	$fields = _classic_search_fields();
	$browse = array(array('id' => '1'), array('id' => '2'), array('id' => '4'), array('id' => '99'));
	$ids    = function ($edits) use ($fields, $browse) {
		return array_column(pg_form_list_view_reader_browse($browse, $fields, pg_form_list_view_search_fields($fields, $edits)), 'id');
	};
	pg_assert_same(array('1', '99'), $ids(false));
	pg_assert_same(array('1', '2', '4', '99'), $ids(true));
}

function test_classic_list_advanced_tags_for_each_reader()
{
	$fields = _classic_search_fields();
	$lacks  = function ($name, $edits, $fields) {
		return pg_form_list_view_reader_lacks($name, $fields, pg_form_list_view_search_fields($fields, $edits));
	};
	pg_assert_true($lacks('field_2', false, $fields), 'the tag is taken out');
	pg_assert_false($lacks('field_2', true, $fields));
	pg_assert_false($lacks('field_1', false, $fields));
	pg_assert_false($lacks('no_such_field', false, $fields), 'a name that is no field stays as typed');
	$fields[] = array('id' => '11', 'name' => 'Field_2', 'type' => 'text box', 'multiple' => '0', 'office_use_only' => '0');
	pg_assert_false($lacks('field_2', false, $fields), 'a field of the same name answers');
}

function test_classic_list_page_asks_for_browse_and_advanced()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	pg_assert_same(1, substr_count($source, 'pg_form_list_view_reader_browse($browse_fields, $custom_fields, $reader_fields)'));
	pg_assert_same(1, substr_count($source, 'pg_form_list_view_reader_lacks($field[\'name\'], $custom_fields, $reader_fields)'));
	pg_assert_same(2, substr_count($source, 'foreach ($reader_fields as $custom_field)'), 'the search and the advanced search tags');
}
