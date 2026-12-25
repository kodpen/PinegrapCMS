<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a record's own columns in the search of a form list: a classic
 * Form List View reads one where its rows show it, or for somebody who may
 * edit the form's records (pg_form_list_view_search_standard()).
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

function _classic_record_columns()
{
	$columns = array();
	foreach (array('reference_code', 'submitter', 'number_of_views', 'comment_attachments', 'order_number') as $name) {
		$columns[] = array('value' => $name, 'type' => '', 'sql_name' => 'col.' . $name);
	}
	return $columns;
}

function _classic_record_reads($layout, $pretty = true, $edits = false, $custom_fields = array())
{
	$standard = _classic_record_columns();
	$named    = pg_form_view_standard_fields($standard, $custom_fields, true);
	return array_column(pg_form_list_view_search_standard($standard, $named, $layout, $pretty, $edits), 'value');
}

function test_classic_list_searches_a_record_column_it_shows()
{
	pg_assert_same(array(), _classic_record_reads('<p>^^title^^</p>'), 'none in the layout');
	pg_assert_same(array(), _classic_record_reads(''));
	pg_assert_same(array('submitter'), _classic_record_reads('<p>^^title^^ ^^Submitter^^</p>'));
	pg_assert_same(array('submitter', 'number_of_views'), _classic_record_reads('^^number_of_views^^ <!-- ^^submitter^^ -->'), 'what stands in the output is shown');
}

function test_classic_list_searches_the_code_a_link_carries()
{
	$link = '<a href="^^form_item_view^^">^^title^^</a>';
	pg_assert_same(array('reference_code'), _classic_record_reads($link, false));
	pg_assert_same(array(), _classic_record_reads($link, true), 'a readable address holds no code');
	pg_assert_same(array('reference_code'), _classic_record_reads('<a href="/view?r=^^reference_code^^&amp;send_to=x">^^title^^</a>', true));
	pg_assert_same(array(), _classic_record_reads('^^title^^', false), 'no link in the row');
}

function test_classic_list_searches_every_record_column_for_an_editor()
{
	$all = array_column(_classic_record_columns(), 'value');
	pg_assert_same($all, _classic_record_reads('^^title^^', true, true));
	pg_assert_same($all, _classic_record_reads('', true, true, array(array('name' => 'order_number', 'type' => 'text box'))));
}

// A name the form's own field takes shows that field, not the column.
function test_classic_list_name_of_the_forms_own_field()
{
	$own = array(array('name' => 'Order_Number', 'type' => 'text box'), array('name' => 'submitter', 'type' => 'text box'));
	pg_assert_same(array('order_number'), _classic_record_reads('^^order_number^^'));
	pg_assert_same(array(), _classic_record_reads('^^order_number^^', true, false, $own));
	pg_assert_same(array('submitter'), _classic_record_reads('^^submitter^^', true, false, $own), 'the column keeps this name');
}

// A part that a condition on something else may leave out shows nothing for sure.
function test_classic_list_parts_drawn_on_a_condition()
{
	pg_assert_same(array(), _classic_record_reads("{if ^^submitter^^ == 'x'} yes {else} no {endif}"), 'a name in the condition is not printed');
	pg_assert_same(array(), _classic_record_reads("{if ^^status^^ == 'x'} ^^submitter^^ {else} ^^number_of_views^^ {endif}"));
	pg_assert_same(array('number_of_views'), _classic_record_reads("{if ^^status^^ == 'x'} ^^submitter^^ {endif} ^^number_of_views^^"));
	pg_assert_same(array('submitter'), _classic_record_reads('[[By ^^submitter^^||Nobody]]'), 'printed whenever it has a value');
	pg_assert_same(array(), _classic_record_reads('[[^^title^^ by ^^submitter^^||^^number_of_views^^]]'));
	pg_assert_same(array('submitter'), _classic_record_reads('[[^^reference_code^^ ^^submitter^^]]'), 'the code is not what the part asks for');
	pg_assert_same(array('reference_code'), _classic_record_reads('[[<a href="^^form_item_view^^">Open</a>]]', false));
	pg_assert_same(array(), _classic_record_reads("[[{if ^^status^^ == 'x'}^^title^^{endif} ^^submitter^^]]"));
}

function _classic_page_part($from, $to)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	$start  = strpos($source, $from);
	$end    = ($start === false) ? false : strpos($source, $to, $start);
	pg_assert_true($end !== false, 'found in the page: ' . $from);
	return substr($source, (int) $start, (int) $end - (int) $start);
}

// The page's own search, run with the columns and fields a reader has.
function _classic_record_search_sql($reader_standard_fields, $reader_fields)
{
	$code = _classic_page_part('// loop through the standard fields this reader searches', '// If advanced search is enabled and there is at least one advanced filter');
	$code = substr($code, 0, strrpos($code, '}'));
	$code = str_replace(array('escape(escape_like(prepare_form_data_for_input($search_query, $standard_field[\'type\'])))', 'escape(escape_like(prepare_form_data_for_input($search_query, $custom_field[\'type\'])))'), '$search_query', $code);
	$search_query = 'word';
	$sql_search   = '';
	eval($code);
	return $sql_search;
}

function test_classic_list_search_sql_of_the_record_columns()
{
	$columns = _classic_record_columns();
	$field   = array(array('id' => '7', 'type' => 'text box', 'multiple' => '0'));

	$sql = _classic_record_search_sql(array($columns[1]), $field);
	pg_assert_contains("AND ((col.submitter LIKE '%word%') OR ((SELECT", $sql);
	pg_assert_contains("form_field_id = '7'", $sql);
	pg_assert_contains('AND (((SELECT', _classic_record_search_sql(array(), $field), 'an ordinary field is searched, shown or not');
	pg_assert_same('', _classic_record_search_sql(array(), array()), 'nothing to search by leaves no condition');
	pg_assert_same('', _classic_record_search_sql(array($columns[3]), array()), 'the comment attachments are not searched');
}

// The page's own reading of the advanced search tags. A tag left out is in no
// list of boxes, and only the boxes in those lists have their value read.
function _classic_advanced_tags($search_advanced_layout, $layout, $edits, $custom_fields)
{
	$standard_fields        = _classic_record_columns();
	$layout_standard_fields = pg_form_view_standard_fields($standard_fields, $custom_fields, true);
	$reader_standard_fields = pg_form_list_view_search_standard($standard_fields, $layout_standard_fields, $layout, true, $edits);
	$reader_fields          = $custom_fields;
	$advanced_search_fields = $advanced_search_buttons = $dynamic_fields = array();
	$code = _classic_page_part('$field_count = array();', '// If there is a browse field or dynamic advanced search field,');
	eval(substr($code, 0, strrpos($code, '}')));
	return array(array_column($advanced_search_fields, 'group', 'name'), array_keys($dynamic_fields), $search_advanced_content);
}

function test_classic_list_advanced_tags_of_the_record_columns()
{
	$tags  = "A {{name: 'submitter', dynamic: 'true'}} B {{name: 'title'}} C {{name: 'no_such'}}";
	$field = array('id' => '7', 'name' => 'title', 'type' => 'text box', 'multiple' => '0', 'size' => '0', 'maxlength' => '0', 'office_use_only' => '0');
	$left  = array(array('title' => 'custom'), array(), "A  B {{name: 'title'}} C {{name: 'no_such'}}");
	$drawn = array(array('submitter' => 'standard', 'title' => 'custom'), array('submitter'), $tags);

	pg_assert_same($left, _classic_advanced_tags($tags, '^^title^^', false, array($field)), 'a column the rows do not show');
	pg_assert_same($drawn, _classic_advanced_tags($tags, '^^title^^ ^^submitter^^', false, array($field)), 'a column they show');
	pg_assert_same($drawn, _classic_advanced_tags($tags, '^^title^^', true, array($field)), 'somebody who may edit the records');

	$twin = array('id' => '8', 'name' => 'submitter') + $field;
	pg_assert_same($left, _classic_advanced_tags($tags, '^^title^^', false, array($field, $twin)), 'the tag does not turn to a field of the same name');
}

function test_classic_list_page_asks_once_who_edits()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	pg_assert_same(1, substr_count($source, '$reader_standard_fields = pg_form_list_view_search_standard($standard_fields, $layout_standard_fields, $layout, $pretty_urls, $reader_edits);'));
	pg_assert_same(1, substr_count($source, '$reader_edits = pg_sw_can_edit_submitted_forms($custom_form_page_id);'));
	pg_assert_true(strpos($source, '$reader_standard_fields = ') > strpos($source, "\$layout = \$widget_templates['item']"), 'the layout this visitor is served');
}
