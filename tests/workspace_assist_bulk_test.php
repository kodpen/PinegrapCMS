<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one change over many records by a "Complete with an assistant"
 * flow box (includes/workspace/assist_bulk.php): what the gate is asked of
 * each record, how many it counts, and how the card tells it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Each record is asked with its own fields, a new product as a new product.
function test_workspace_assist_bulk_rows()
{
	pg_assert_same(array('product_new', 'create'), ws_assist_bulk_as('product', 'create'));
	pg_assert_same(array('task', 'create'), ws_assist_bulk_as('task', 'create'));
	pg_assert_same(array('product', 'update'), ws_assist_bulk_as('product', 'update'));

	$work = array('type' => 'task', 'action' => 'update', 'operation' => 'work', 'scope' => 'work', 'rows' => array(1 => array('id' => 7, 'fields' => array(array('name' => 'due_date', 'to' => '2026-12-30'))), 2 => array('id' => 9, 'fields' => array(array('name' => 'priority', 'to' => 'high')))));
	pg_assert_same(array(array('id' => 7, 'fields' => array('due_date')), array('id' => 9, 'fields' => array('priority'))), ws_assist_bulk_rows($work, array('id' => 1)));

	$new = array('type' => 'product', 'action' => 'create', 'operation' => '', 'rows' => array(array('name' => 'A-1', 'price' => 100), array('name' => 'A-2', 'enabled' => 1)));
	pg_assert_same(array(array('id' => 0, 'fields' => array('name', 'price')), array('id' => 0, 'fields' => array('name', 'enabled'))), ws_assist_bulk_rows($new, array('id' => 1)));
}

// Ten records are ten changes, for the answer, the job and the day.
function test_workspace_assist_bulk_counts()
{
	$bulk = array('type' => 'product', 'action' => 'bulk', 'bulk' => array('type' => 'product'), 'count' => 10);
	$state = array('proposals' => array('changes' => array('bulk:0' => $bulk, 'page:update:3' => array())));

	pg_assert_same(11, ws_ai_changes_count(ws_assist_design_counted($state)));
	pg_assert_same(1, ws_ai_changes_count(array(array_diff_key($bulk, array('count' => 1)))), 'in a window one card is one change');
	pg_assert_false(isset(ws_ai_change_out($bulk)['count']), 'and the count is not part of it');

	pg_assert_same(3, ws_assist_bulk_reach(json_encode(array('ids' => array(1, 2, 3)))));
	pg_assert_same(2, ws_assist_bulk_reach(array('values' => array(4 => 'a', 5 => 'b'), 'ids' => array())));
	pg_assert_same(4, ws_assist_bulk_reach(array('rows' => array(1, 2, 3, 4))));
	pg_assert_same(1, ws_assist_bulk_reach('not json'));

	foreach (array('ws_assist_changes_day_left', 'ws_assist_proposed_count') as $function) {
		pg_assert_contains('ws_assist_bulk_more(', pg_test_function_source($function), $function);
	}
}

// Whatever the area's level, a person says yes: the gate knows no such action.
function test_workspace_assist_bulk_waits()
{
	foreach (ws_bulk_types() as $type) {
		pg_assert_same('', ws_assist_area_of($type, 'bulk'), $type);
	}

	pg_assert_same('read', ws_assist_area_level(array('products' => 'apply'), 'product', 'bulk'));
	// An order's rows invoice, label and ship: none of them is an update.
	pg_assert_contains("array_diff(ws_bulk_types(), array('order'))", pg_test_function_source('ws_assist_bulk_kinds'));
	pg_assert_same(array(), array_intersect(array('generate', 'run'), ws_assist_bulk_operations()), 'nor documents, reminders or words written later');
	pg_assert_same(array(), array_values(array_diff(ws_assist_bulk_operations(), array_keys(ws_bulk_operations()), array('hand_over'))), 'each is one there is');
	pg_assert_contains('ws_assist_bulk_operations()', pg_test_function_source('ws_assist_bulk_tools'));
	$source = pg_test_function_source('ws_assist_bulk_run');
	pg_assert_true(strpos($source, '!in_array($operation, ws_assist_bulk_operations(), true)') < strpos($source, 'ws_bulk_input('), 'an operation not listed is refused whatever the model sends');
	pg_assert_true(strpos($source, 'ws_assist_gate(') < strpos($source, 'ws_ai_propose_bulk('), 'each record passes the gate first');
	pg_assert_contains('ws_change_told_job($change)', pg_test_function_source('ws_bulk_finish'), 'the job goes on once all of it is written');
}

// The card tells how many, how far, and the drawer each record.
function test_workspace_assist_bulk_told()
{
	$entry = array('fields' => array(array('label' => 'Mug', 'from' => '10,00', 'to' => '11,00')), 'bulk' => array('total' => 20, 'progress' => null, 'rows' => array()));
	pg_assert_contains('20', ws_assist_bulk_line($entry));
	$entry['bulk']['progress'] = array('done' => 8);
	pg_assert_contains('8 / 20', ws_assist_bulk_line($entry));

	$html = ws_assist_bulk_diff_html($entry);
	pg_assert_contains('<td>Mug</td><td class="ws-diff-text"><del>10,00</del></td><td class="ws-diff-text"><ins>11,00</ins></td>', $html);
	pg_assert_contains(lang(array('string' => 'The first {var:1} of {var:2} records.', 'vars' => array(1, 20))), $html);
	$entry['bulk'] = array('total' => 1, 'rows' => array(array('label' => '<b>', 'from' => '', 'to' => '"')));
	$html = ws_assist_bulk_diff_html($entry);
	pg_assert_contains('&lt;b&gt;', $html);
	pg_assert_same(false, strpos($html, 'pg-text-meta'), 'all of it is shown');
}

// A review whose answer others read gets the rows without contact values.
function test_workspace_assist_bulk_reviewed()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_second.php');

	$rows = array(array('id' => 4, 'label' => 'Ada', 'from' => 'ada@example.com', 'to' => 'ada@example.org'));
	$told = json_encode(ws_assist_second_bulk_rows(array('record_type' => 'contact', 'fields' => json_encode(array('field' => 'email_address', 'operation' => 'values'))), $rows));
	pg_assert_true(strpos($told, 'example.') === false, $told);
	pg_assert_contains('Ada', $told, 'whose it is stays');

	$rows = array(array('id' => 4, 'label' => 'Mug', 'from' => '10,00', 'to' => '11,00'));
	pg_assert_same($rows, ws_assist_second_bulk_rows(array('record_type' => 'product', 'fields' => json_encode(array('field' => 'price', 'operation' => 'percent'))), $rows), 'a price stays as it is');
}

// Two changes of one answer that write the same field of the same records
// would both be applied, and a price raised twice.
function test_workspace_assist_bulk_corrected()
{
	$raise = function ($ids, $value, $field = 'price') {
		return array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'ids' => $ids, 'field' => $field, 'fields' => array($field), 'operation' => 'percent', 'value' => $value, 'values' => array(), 'rows' => array());
	};
	$ten = ws_assist_bulk_touches($raise(array(4, 5), 10));
	pg_assert_same(array('product:4:price', 'product:5:price'), $ten);
	pg_assert_same($ten, ws_assist_bulk_touches(json_encode(array('ids' => array()) + $raise(array(), 10)), array(4, 5)), 'those a rule found');
	pg_assert_same(array('product:4:name'), ws_assist_bulk_touches(array('type' => 'product', 'action' => 'update', 'field' => 'name', 'operation' => 'values', 'values' => array(4 => 'A'))));
	pg_assert_same(array('product:new:mug'), ws_assist_bulk_touches(array('type' => 'product', 'action' => 'create', 'operation' => '', 'rows' => array(array('name' => 'Mug '), array('name' => '')))));
	$work = array('type' => 'task', 'action' => 'update', 'operation' => 'work', 'scope' => 'work', 'rows' => array(array('id' => 7, 'fields' => array(array('name' => 'due_date', 'to' => '2026-12-30')))));
	pg_assert_same(array('task:7:due_date'), ws_assist_bulk_touches($work));

	$changes = array('page:update:3' => array(), 'bulk:1' => array('touches' => $ten), 'bulk:2' => array('touches' => ws_assist_bulk_touches($raise(array(4, 5), 10, 'weight'))));
	pg_assert_same(array('replaced' => array('bulk:1'), 'part' => 0), ws_assist_bulk_before($changes, ws_assist_bulk_touches($raise(array(4, 5, 6), 5))));
	pg_assert_same(array('replaced' => array(), 'part' => 1), ws_assist_bulk_before($changes, ws_assist_bulk_touches($raise(array(5, 6), 5))), 'the other record would be lost');
	pg_assert_same(array('replaced' => array(), 'part' => 0), ws_assist_bulk_before($changes, ws_assist_bulk_touches($raise(array(8), 5))));

	// The key of the next one is its place: those left move up.
	$left = ws_assist_bulk_without(array('proposals' => array('changes' => $changes), 'twins' => array('done' => 1, 'bulk:1' => array(9), 'bulk:2' => array(8))), array('bulk:1'));
	pg_assert_same(array('page:update:3', 'bulk:1'), array_keys($left['proposals']['changes']));
	pg_assert_same($changes['bulk:2'], $left['proposals']['changes']['bulk:1']);
	pg_assert_same(array('done' => 1, 'bulk:1' => array(8)), $left['twins']);

	$source = pg_test_function_source('ws_assist_bulk_run');
	pg_assert_true(strpos($source, 'ws_assist_bulk_without(') < strpos($source, 'count($rows) > $left'), 'the replaced one is not counted');
}

// A decider's reply replaces what it corrects, not every bulk change waiting.
function test_workspace_assist_bulk_replaced_by_reply()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_answers.php');
	$bulk = function ($id, $ids, $field = 'price') {
		return array('id' => $id, 'record_type' => 'product', 'record_id' => 0, 'action' => 'bulk', 'status' => 'pending',
			'fields' => json_encode(array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'ids' => $ids, 'field' => $field, 'fields' => array($field), 'operation' => 'percent', 'value' => 5)));
	};
	$pending = array($bulk(1, array(4, 5)), $bulk(2, array(8, 9)), $bulk(3, array(4, 5), 'weight'));

	pg_assert_same(array(1), ws_assist_replaced_ids($pending, array($bulk(12, array(5, 6)))));
	pg_assert_same(array(), ws_assist_replaced_ids($pending, array(array('id' => 12, 'record_type' => 'product', 'record_id' => 0, 'action' => 'create', 'fields' => '[]'))), 'nor does a new record');
	pg_assert_same(2, substr_count(pg_test_function_source('ws_assist_replace_older'), 'record_id, action,'), 'both reads tell a bulk change apart');
}

// Approved after its records went, it wrote nothing: the job's box does not
// leave by "Made changes" for it.
function test_workspace_assist_bulk_wrote_nothing()
{
	$none = array('done' => 0, 'skipped' => 2, 'failed' => 0);

	pg_assert_same('stale', ws_bulk_ended_as($none, true));
	pg_assert_same('applied', ws_bulk_ended_as($none, false), 'a window says that nothing was changed');
	pg_assert_same('failed', ws_bulk_ended_as(array('failed' => 1) + $none, true));
	pg_assert_same('applied', ws_bulk_ended_as(array('done' => 1) + $none, true));
	pg_assert_same('rejected', ws_assist_outcome(array('proposed' => 1, 'applied' => 0, 'questions' => 0)));
	pg_assert_contains("ws_bulk_ended_as(\$state, (int) (\$change['assist_job_id'] ?? 0) > 0)", pg_test_function_source('ws_bulk_finish'));
}

// A trial's bulk changes take from its limit of changes, row by row.
function test_workspace_assist_bulk_trial_counts()
{
	$source = pg_test_function_source('ws_assist_bulk_run');
	$list = strpos($source, "\$state['proposals']['changes'] = (array) (\$state['trial_changes'] ?? array());");
	$count = strpos($source, 'ws_ai_changes_count(ws_assist_design_counted($state))');
	$kept = strpos($source, "\$state = array('trial_changes' => \$trial) + \$held;");

	pg_assert_true(($list !== false) && ($list < $count) && ($count < $kept), 'counted among the trial\'s own, then kept there');
	pg_assert_true($kept < strpos($source, 'ws_assist_trial_held('));
	pg_assert_contains('its limit of 12', ws_assist_change_refusal(array('bulk:0' => array('action' => 'bulk', 'count' => 12)), 'page:update:4', 12));
}
