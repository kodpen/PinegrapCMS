<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cells of a workflow table as a flow's texts write them
 * (cell_<id>_text beside cell_<id>, includes/workspace/flow_anchors.php):
 * a choice's name, money with its currency and a date the site's way, from
 * the row start box, "Read a row" and "Read rows of a table"; the kept
 * value stays as it was, and a list of rows carries the written one only
 * where the flow reads it. Read from the source: the picker offers it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A table's columns as the store gives them, by id.
function workspace_flow_row_written_test_columns()
{
	return array(
		'1' => array('id' => 1, 'name' => 'Lease', 'type' => 'text', 'options' => array()),
		'2' => array('id' => 2, 'name' => 'District', 'type' => 'status', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'South'), array('key' => 's2', 'label' => 'North')))),
		'3' => array('id' => 3, 'name' => 'Fee', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'EUR')),
		'4' => array('id' => 4, 'name' => 'Ends', 'type' => 'date', 'options' => array('time' => false)),
		'5' => array('id' => 5, 'name' => 'Visits', 'type' => 'number', 'options' => array()),
		'6' => array('id' => 6, 'name' => 'Tags', 'type' => 'list', 'options' => array('of' => 'text')),
	);
}

function workspace_flow_row_written_test_cells()
{
	return array('1' => 'L-059', '2' => 's1', '3' => 9990, '4' => '2027-01-31', '5' => 3, '6' => array('a', 'b'));
}

// What the screen writes for those cells, in the site's own format.
function workspace_flow_row_written_test_said()
{
	return array(
		'cell_2_text' => 'South',
		'cell_3_text' => ws_wtable_screen_figure_text('99.90') . ' EUR',
		'cell_4_text' => ws_wtable_screen_date_text('2027-01-31', defined('DATE_FORMAT') ? DATE_FORMAT : '', ''),
	);
}

function test_workspace_flow_row_written_outputs()
{
	$outputs = array_column(ws_flow_row_outputs(workspace_flow_row_written_test_columns()), null, 'key');

	pg_assert_same(array('cell_1', 'cell_2', 'cell_2_text', 'cell_3', 'cell_3_text', 'cell_4', 'cell_4_text', 'cell_5', 'cell_6'), array_slice(array_keys($outputs), 4), 'a choice, money and a date only');
	pg_assert_same(array('key' => 'cell_3_text', 'type' => 'text', 'label' => 'Fee, as the table writes it'), $outputs['cell_3_text']);
	pg_assert_same('number', $outputs['cell_3']['type'], 'the kept value as it was');

	// A joined column's kind is known only to its reader.
	$joined = array('7' => array('id' => 7, 'name' => 'Owed', 'type' => 'rollup', 'options' => array()));
	pg_assert_same(array('cell_7', 'cell_7_text'), array_slice(array_column(ws_flow_row_outputs($joined, true), 'key'), 4));
	pg_assert_same(4, count(ws_flow_row_outputs($joined)), 'the row start box gives neither');
}

function test_workspace_flow_row_written_cell()
{
	$columns = workspace_flow_row_written_test_columns();
	$said = workspace_flow_row_written_test_said();

	pg_assert_same($said['cell_2_text'], ws_flow_row_cell_written($columns['2'], 's1'));
	pg_assert_same($said['cell_3_text'], ws_flow_row_cell_written($columns['3'], 9990));
	pg_assert_same($said['cell_4_text'], ws_flow_row_cell_written($columns['4'], '2027-01-31'));
	pg_assert_same('0', substr(ws_flow_row_cell_written($columns['3'], 0), 0, 1), 'nothing owed is written, not left empty');

	foreach (array('2', '3', '4') as $id) {
		pg_assert_same('', ws_flow_row_cell_written($columns[$id], null), 'an empty cell');
		pg_assert_same('', ws_flow_row_cell_written($columns[$id], ''), 'an empty cell');
	}

	pg_assert_same('', ws_flow_row_cell_written($columns['2'], 's9'), 'a choice deleted since is not written by its key');

	pg_assert_same('', ws_flow_row_cell_written($columns['3'], 'none'), 'a value of a run older than the column\'s type');

	$yen = array('id' => 9, 'name' => 'Yen', 'type' => 'money', 'options' => array('decimals' => 0, 'currency' => 'JPY'));
	pg_assert_same('500 JPY', ws_flow_row_cell_written($yen, 500), 'the column\'s own decimals and currency');

	// A lookup or rollup is written by the column it shows.
	$lookup = array('id' => 8, 'type' => 'lookup', 'options' => array('link' => 7, 'column' => 3));
	pg_assert_same($said['cell_3_text'], ws_flow_row_cell_written($lookup, 9990, $columns['3']));
	pg_assert_same('L-059', ws_flow_row_cell_written($lookup, 'L-059', $columns['1']), 'any other kind as it is kept');
	pg_assert_same('', ws_flow_row_cell_written($lookup, 9990), 'a table the owner does not read');
}

function test_workspace_flow_row_written_read_a_row()
{
	$columns = workspace_flow_row_written_test_columns();
	$cells = workspace_flow_row_written_test_cells();
	$raw = ws_step_row_get_data($columns, $cells, 15);
	$all = ws_step_row_get_data($columns, $cells, 15, array_keys($columns));

	pg_assert_same(array('cell_2' => 's1', 'cell_3' => '9990', 'cell_4' => '2027-01-31'), array_intersect_key($raw, array('cell_2' => 1, 'cell_3' => 1, 'cell_4' => 1)));
	pg_assert_same(workspace_flow_row_written_test_said(), array_diff_key($all, $raw));
	pg_assert_same($raw, array_intersect_key($all, $raw), 'the kept values stay');

	$config = array('table_id' => 4, 'columns' => $columns);
	$kept = ws_step_result_data('row_get', $config, array('ok' => true, 'row_id' => 15, 'data' => $all));
	pg_assert_same('South', $kept['cell_2_text']);
	pg_assert_same('["a","b"]', $kept['cell_6']);

	$none = ws_step_row_get_data($columns, null, 15, array_keys($columns));
	pg_assert_same('', $none['cell_3_text'], 'no row, no text');

	// A written value left out for room is not kept as an empty one.
	pg_assert_false(array_key_exists('cell_2_text', ws_step_result_data('row_get', $config, array('ok' => true, 'row_id' => 15, 'data' => $raw))));
}

// The written values never push a kept one out of what a box may keep.
function test_workspace_flow_row_written_room()
{
	$columns = workspace_flow_row_written_test_columns();
	$cells = workspace_flow_row_written_test_cells();

	pg_assert_same('South', ws_step_row_get_fit($columns, $cells, 15, array())['cell_2_text'], 'given though no box reads it, for a try');

	$cells['1'] = str_repeat('x', WS_FLOW_RESULT_BYTES - 700);
	$fit = ws_step_row_get_fit($columns, $cells, 15, array(3));
	pg_assert_false(isset($fit['cell_2_text']));
	pg_assert_same(workspace_flow_row_written_test_said()['cell_3_text'], $fit['cell_3_text'], 'the one the flow reads stays');
}

function test_workspace_flow_row_written_reads()
{
	$graph = array('nodes' => array(
		array('id' => 'each', 'kind' => 'for_each', 'config' => array('list' => '{{node.read.rows}}', 'fields' => array('row_id', 'cell_2_text', 'cell_3'))),
		array('id' => 'mail', 'kind' => 'email', 'config' => array('subject' => '{{node.each.cell_2_text}} {{trigger.cell_12_text|none}}', 'body' => 'xcell_4_texts')),
	));

	pg_assert_same(array(2, 12), ws_flow_row_written_reads($graph));
	pg_assert_same(array(), ws_flow_row_written_reads(array()));
}

// A flow that reads no written value has the list it had, to the byte.
function test_workspace_flow_row_written_rows()
{
	$columns = workspace_flow_row_written_test_columns();
	$rows = array(array('id' => 30, 'position' => 1, 'cells' => workspace_flow_row_written_test_cells()), array('id' => 31, 'position' => 2, 'cells' => array('2' => 's2')));
	$raw = ws_step_rows_get_items($columns, $rows);

	pg_assert_same(array('row_id', 'position', 'cell_1', 'cell_2', 'cell_3', 'cell_4', 'cell_5', 'cell_6'), array_keys($raw[0]));

	$read = ws_step_rows_get_items($columns, $rows, array(2, 3, 5));
	pg_assert_same(array('cell_2_text', 'cell_3_text'), array_keys(array_diff_key($read[0], $raw[0])), 'those read, of the kinds that have one');
	pg_assert_same(array('North', ''), array($read[1]['cell_2_text'], $read[1]['cell_3_text']));

	$item = ws_flow_loop_item_values(array('fields' => array('cell_2_text', 'cell_3_text')), ws_step_rows_get_list($read, WS_FLOW_LOOP_ITEMS_BYTES)['json'], 1);
	pg_assert_same(array('South', workspace_flow_row_written_test_said()['cell_3_text']), array($item['cell_2_text'], $item['cell_3_text']));
}

function test_workspace_flow_row_written_trigger()
{
	$context = array('trigger' => 'row', 'event' => 'workspace.wtable.row.created', 'event_payload' => array('table_id' => 4, 'table_name' => 'Leases', 'row_id' => 12, 'actor_id' => 3, 'cells' => workspace_flow_row_written_test_cells()));
	$columns = array_values(workspace_flow_row_written_test_columns());
	$values = ws_step_trigger_values($context, true, array('columns' => $columns));

	pg_assert_same('s1', $values['cell_2']);
	pg_assert_same('9990', $values['cell_3']);
	pg_assert_same(workspace_flow_row_written_test_said(), array_intersect_key($values, workspace_flow_row_written_test_said()));

	$hidden = ws_step_trigger_values($context, false, array('columns' => $columns));
	pg_assert_same('', $hidden['cell_2_text'], 'a table the owner no longer reads');

	// A column deleted since the run started.
	pg_assert_false(isset(ws_step_trigger_values($context, true, array('columns' => array($columns[0])))['cell_2_text']));
}

// A type that has no written value takes it from the boxes that read it.
function test_workspace_flow_row_written_retype()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');
	$columns = workspace_flow_row_written_test_columns();
	$node = array('id' => 'mail', 'kind' => 'email', 'config' => array('body' => '{{node.read.cell_3_text}}'));
	$text = array('type' => 'text', 'options' => array());
	$cents = array('type' => 'money', 'options' => array('decimals' => 3, 'currency' => 'EUR'));

	pg_assert_same(array(''), ws_wtable_retype_node($columns['3'], $text, 4, $node)['run']);
	pg_assert_same(array(), ws_wtable_retype_node($columns['3'], $cents, 4, $node)['run'], 'still money, still written right');

	$node['config']['body'] = '{{node.read.cell_3}}';
	pg_assert_same(array(''), ws_wtable_retype_node($columns['3'], $cents, 4, $node)['run']);

	// A total has one while the column is money alone.
	$node['config']['body'] = '{{node.rows.sum_3_text}}';
	pg_assert_same(array(), ws_wtable_retype_node($columns['3'], $cents, 4, $node)['run']);
	pg_assert_same(array(''), ws_wtable_retype_node($columns['3'], $text, 4, $node)['run']);
	pg_assert_true(ws_wtable_retype_written_lost('{{node.rows.max_3_text|none}}', 3, array('type' => 'date')), 'a date has a written cell, no written total');
	pg_assert_false(ws_wtable_retype_written_lost('{{node.rows.max_3_text}}', 13, array('type' => 'date')));
}

function test_workspace_flow_row_written_source()
{
	foreach (array('ws_step_run', 'ws_flow_trial_data') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_step_row_get_do($owner, $action, ws_flow_row_written_reads($graph))', $source);
		pg_assert_contains('ws_step_rows_get_do($owner, $action, ws_flow_row_written_reads($graph), ws_step_rows_get_written_reads($graph))', $source);
	}

	$canvas = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_true(substr_count($canvas, "'_text', label: t('fl_row_written', column.name)") === 1, 'the picker offers it');
	pg_assert_contains("labels['cell_' + column.id + '_text'] = t('fl_row_written', column.name);", $canvas, 'so does the list of a row\'s fields');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft.php');
	$hints = array_column(ws_flow_ai_catalogue_hints(array(array('kind' => 'row_get', 'settings' => array()), array('kind' => 'rows_get', 'settings' => array())), array()), 'hint', 'kind');

	foreach (array('row_get', 'rows_get') as $kind) {
		pg_assert_contains('cell_COLUMN_ID_text', $hints[$kind] ?? '', $kind);
	}

	pg_assert_contains('sum_COLUMN_ID_text', $hints['rows_get'] ?? '');
}
