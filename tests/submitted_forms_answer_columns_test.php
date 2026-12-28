<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answers of one form as columns of the Submitted Forms list
 * (includes/fn/submitted_form_list.php) and the lazy columns of the list
 * table driver they stand on (includes/fn/list_table.php,
 * assets/js/pg_list_table.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

function submitted_forms_answer_columns_test_field($id, $name, $label, $type = 'text box')
{
	return array('id' => (string) $id, 'name' => $name, 'ids' => array((string) $id), 'label' => $label, 'type' => $type);
}

function submitted_forms_answer_columns_test_source(&$calls)
{
	$calls = array();

	return pg_list_table_source(array(
		'list' => 'view_submitted_forms',
		'columns' => array(
			'name' => array('heading' => 'Name'),
			'answer_1' => array('heading' => 'One', 'lazy' => true, 'sort' => 'x', 'editable' => 'text', 'hideable' => false),
			'answer_2' => array('heading' => 'Two', 'lazy' => true),
		),
		'lazy' => function ($ids, $keys) use (&$calls) {
			$calls[] = array($ids, $keys);

			return array(7 => array('answer_1' => pg_list_cell('seven')));
		},
	));
}

function test_lazy_column_starts_hidden_and_is_never_sorted_or_edited()
{
	$source = submitted_forms_answer_columns_test_source($calls);
	$column = $source['columns']['answer_1'];

	pg_assert_true($column['lazy']);
	pg_assert_true($column['hidden']);
	pg_assert_true($column['hideable']);
	pg_assert_false($column['sortable']);
	pg_assert_same('', $column['editable']);
	pg_assert_false(isset($source['columns']['name']['lazy']), 'a plain column carries nothing new');
}

function test_lazy_cells_are_read_only_for_shown_columns_with_one_call()
{
	$source = submitted_forms_answer_columns_test_source($calls);

	pg_assert_same(array(), pg_list_table_lazy_cells($source, array(7, 8)), 'none shown');
	pg_assert_same(array(), pg_list_table_lazy_cells(pg_list_table_show($source, array('name', 'gone', array('x'))), array(7, 8)), 'keys that are no lazy column');
	pg_assert_same(array(), $calls, 'nothing was read');

	$shown = pg_list_table_show($source, array('name', 'answer_1'));
	$cells = pg_list_table_lazy_cells($shown, array(7, 8));

	pg_assert_same(array(array(array(7, 8), array('answer_1'))), $calls, 'one call for the batch, the shown column alone');
	pg_assert_same('seven', $cells[7]['answer_1']['html']);
	pg_assert_same('', $cells[8]['answer_1']['html'], 'a record without an answer has an empty cell');

	pg_assert_true(pg_list_table_show($source, 'name,answer_2')['columns']['answer_2']['read'], 'a comma list, as the export posts it');

	$client = pg_list_table_client_columns($shown['columns']);
	pg_assert_true($client[1]['lazy'], 'the browser knows the column is lazy');
	pg_assert_false(isset($client[1]['read']));
}

function test_lazy_cells_failed_read_is_not_an_empty_column()
{
	$source = pg_list_table_show(pg_list_table_source(array(
		'columns' => array('name' => array(), 'answer_1' => array('lazy' => true)),
		'lazy' => function () { return false; },
	)), array('answer_1'));

	pg_assert_same(false, pg_list_table_lazy_cells($source, array(7)));
}

function test_unread_lazy_column_has_no_cell_in_a_row()
{
	$source = submitted_forms_answer_columns_test_source($calls);
	$row = array('id' => 7, 'cells' => array('name' => pg_list_cell('A'), 'answer_1' => pg_list_cell('seven')));

	pg_assert_same(array('name'), array_keys(pg_list_table_row_data($row, $source['columns'])['cells']));
	pg_assert_same(false, strpos(pg_list_table_row_html($row, $source['columns']), 'answer_'));
	pg_assert_same(array('name', 'answer_1'), array_keys(pg_list_table_row_data($row, pg_list_table_show($source, array('answer_1'))['columns'])['cells']));
}

function test_answer_columns_only_for_one_form()
{
	$groups = array(array('page_ids' => array('5')), array('page_ids' => array('30', '31')));

	pg_assert_same(array(), pg_submitted_form_list_one_form(array('custom_form' => '[All]'), $groups));
	pg_assert_same(array('5'), pg_submitted_form_list_one_form(array('custom_form' => '5'), $groups));
	pg_assert_same(array('30', '31'), pg_submitted_form_list_one_form(array('custom_form' => '30,31'), $groups), 'the pages of one form name');
	pg_assert_same(array('31'), pg_submitted_form_list_one_form(array('custom_form' => '30,31', 'form_page' => '31'), $groups), 'the Page filter');
	pg_assert_same(array('5'), pg_submitted_form_list_one_form(array('advanced_filters' => true, 'custom_forms' => array('5')), $groups));
	pg_assert_same(array(), pg_submitted_form_list_one_form(array('advanced_filters' => true, 'custom_forms' => array('5', '30')), $groups), 'two forms');
	pg_assert_same(array(), pg_submitted_form_list_one_form(array('advanced_filters' => true, 'custom_forms' => array()), $groups), 'no form');
	pg_assert_same(array(), pg_submitted_form_answer_fields(array()), 'no form, no query');
}

function test_answer_columns_stand_before_action_headed_by_the_label()
{
	$columns = pg_submitted_form_list_columns(false, true, false);

	pg_assert_same($columns, pg_submitted_form_answer_columns($columns, array()), 'a list not narrowed to one form stays as it is');

	$with = pg_submitted_form_answer_columns($columns, array(
		'answer_1' => submitted_forms_answer_columns_test_field(1, 'email', '<b>E-mail</b> address'),
		'answer_2' => submitted_forms_answer_columns_test_field(2, 'state', lang('Status')),
		'answer_3' => submitted_forms_answer_columns_test_field(3, 'note', '', 'text area'),
		'answer_4' => submitted_forms_answer_columns_test_field(4, 'other_a', 'Other'),
		'answer_5' => submitted_forms_answer_columns_test_field(5, 'other_b', 'other'),
	));

	pg_assert_same(array_merge(array_slice(array_keys($columns), 0, -1), array('answer_1', 'answer_2', 'answer_3', 'answer_4', 'answer_5', 'actions')), array_keys($with));
	pg_assert_same('E-mail address', $with['answer_1']['heading']);
	pg_assert_same(lang('Status') . ' (state)', $with['answer_2']['heading'], 'the list has a column of that name');
	pg_assert_same('note', $with['answer_3']['heading'], 'no label');
	pg_assert_same('Other (other_a)', $with['answer_4']['heading']);
	pg_assert_same('other (other_b)', $with['answer_5']['heading']);
	pg_assert_true($with['answer_1']['lazy']);
}

function test_answer_cell_shows_what_the_export_holds()
{
	$cell = function ($type, $rows) {
		return pg_submitted_form_answer_cell(submitted_forms_answer_columns_test_field(1, 'f', 'F', $type), array(1 => $rows, 2 => array(array('data' => 'another field', 'type' => 'standard'))));
	};
	$row = function ($data, $type = 'standard') {
		return array('data' => $data, 'type' => $type);
	};

	pg_assert_same('a &lt;b&gt;, c', $cell('check box', array($row('a <b>'), $row('c')))['html'], 'the ticked boxes joined, escaped');
	pg_assert_same('Bold & plain', html_entity_decode($cell('text area', array($row('<p>Bold</p><script>x()</script>&amp; plain', 'html')))['html']), 'a rich text answer as its words');
	pg_assert_same('sig.png', $cell('signature', array($row('sig.png')))['html'], 'a signature as the export writes it');
	pg_assert_same('', $cell('text box', array())['html']);
	pg_assert_same('0', $cell('text box', array($row('0')))['html']);

	$long = $cell('text area', array($row(str_repeat('ğ', 600))));
	pg_assert_same(500, mb_strlen($long['html'], 'UTF-8'));
	pg_assert_same(600, mb_strlen($long['export']['value'], 'UTF-8'), 'the file holds the whole answer');

	$date = $cell('date', array($row('2026-10-29', 'date')));
	pg_assert_same(prepare_form_data_for_output('2026-10-29', 'date', false), $date['html']);
	pg_assert_same(array('type' => 'date', 'value' => '2026-10-29'), $date['export']);
	pg_assert_same('soon', $cell('date', array($row('soon')))['html'], 'a stored text that is no date');
	pg_assert_same('text', $cell('date', array($row('soon')))['export']['type']);
	pg_assert_same('datetime', $cell('date and time', array($row('2026-10-29 14:30', 'date and time')))['export']['type']);
	pg_assert_same(prepare_form_data_for_output('14:30', 'time', false), $cell('time', array($row('14:30', 'time')))['html']);
}

function test_answer_cells_ask_nothing_without_a_column_or_a_row()
{
	pg_assert_same(array(), pg_submitted_form_answer_cells(array(), array(7)));
	pg_assert_same(array(), pg_submitted_form_answer_cells(array('answer_1' => submitted_forms_answer_columns_test_field(1, 'f', 'F')), array()));
}

function test_answer_that_names_a_record_reads_its_title()
{
	$label = function ($kind, $code) {
		return ($code === 'AAA') ? 'Flat by the sea' : (($code === 'BBB') ? 'Stone house' : null);
	};
	$kind = array('kind' => 'reference', 'reference_page_id' => 95);

	pg_assert_same('Flat by the sea', pg_submitted_form_reference_text($kind, 'AAA', $label));
	pg_assert_same('Flat by the sea, Stone house', pg_submitted_form_reference_text($kind, 'AAA, BBB', $label));
	pg_assert_same('GONE', pg_submitted_form_reference_text($kind, 'GONE', $label), 'a record deleted since keeps its code');
	pg_assert_same('two words', pg_submitted_form_reference_text($kind, 'two words', $label), 'what is no code stays');
	pg_assert_same('', pg_submitted_form_reference_text($kind, '', $label));
}

function test_filter_and_search_find_a_reference_by_title()
{
	$plain = pg_submitted_form_list_field_condition(12, 'sea');
	$titled = pg_submitted_form_list_field_condition(12, 'sea', true);

	pg_assert_same(false, strpos($plain['sql'], 'referenced'));
	pg_assert_contains('referenced.reference_code = reference_data.data', $titled['sql']);
	pg_assert_same(substr_count($titled['sql'], '?'), count($titled['params']));
	pg_assert_same(1, count(pg_submitted_form_list_search(true)['columns']) - count(pg_submitted_form_list_search()['columns']));

	$boxes = pg_submitted_form_list_field_boxes(array('5'), array(
		array('id' => '1', 'page_id' => '5', 'name' => 'home', 'label' => 'Home', 'form_name' => 'V', 'collection_kind' => 'reference'),
		array('id' => '2', 'page_id' => '5', 'name' => 'note', 'label' => 'Note', 'form_name' => 'V', 'collection_kind' => ''),
	));
	pg_assert_true($boxes[0]['reference']);
	pg_assert_false(isset($boxes[1]['reference']));
}

// Two pages of one form name whose field differs: each record is read as the
// field of its own page, not as the first page's.
function test_answer_column_reads_each_record_by_its_own_field()
{
	$row = function ($id, $page, $type) {
		return array('id' => $id, 'page_id' => $page, 'name' => 'when', 'label' => 'When', 'type' => $type, 'rules' => '', 'collection_kind' => '');
	};
	$field = pg_submitted_form_export_merge(array('1', '2'), array($row(10, 1, 'text box'), $row(20, 2, 'date')))[0];
	$answer = function ($id, $data) {
		return array((string) $id => array(array('data' => $data, 'type' => 'standard')));
	};
	$kinds = array(20 => array('kind' => 'reference', 'reference_page_id' => 9));

	$first = pg_submitted_form_answer_field_of($field, $answer(10, '2026-10-29'), $kinds);
	$second = pg_submitted_form_answer_field_of($field, $answer(20, '2026-10-29'), $kinds);

	pg_assert_same('text box', $first['type']);
	pg_assert_false(isset($first['reference']), 'words of the first page name no record');
	pg_assert_same('date', $second['type']);
	pg_assert_same($kinds[20], $second['reference'], 'a code of the second page shows its title');
	pg_assert_same('text box', pg_submitted_form_answer_field_of($field, array(), $kinds)['type'], 'no answer');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	pg_assert_true(strpos($source, 'pg_submitted_form_answer_cell(pg_submitted_form_answer_field_of(') !== false, 'the cells are read so');
}
