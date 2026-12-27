<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant is told of a card of many rows
 * (includes/workspace/bulk_work_told.php): the records the card holds and no
 * other, records and rows counted apart, the rows left out with their
 * reasons, the same in a later turn and in a card read back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_work_told.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_work_told.php');
}

// A card of orders: rows of order id, number, step, and the refused rows.
function pg_test_bulk_told_orders($rows, $refused = array())
{
	$spec = array('type' => 'order', 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'field' => '', 'fields' => array(), 'rows' => array());
	$sample = array();

	foreach ($rows as $at => $row) {
		$spec['rows'][$at + 1] = array('id' => $row[0], 'number' => $row[1], 'action' => $row[2], 'fields' => array(), 'total' => 1000);
		$sample[] = array('label' => '#' . $row[1] . ' Ada Stone', 'row' => $at + 1, 'from' => '', 'to' => $row[2]);
	}

	foreach ($refused as $row) {
		$sample[] = array('label' => '#' . $row[0] . ' Ben Field', 'from' => '', 'to' => $row[1], 'row' => 0, 'state' => 'refused');
	}

	return array('spec' => $spec, 'sample' => $sample, 'matched' => count($rows));
}

// Three paid orders in five rows, and one that takes no invoice.
function pg_test_bulk_told_paid()
{
	return pg_test_bulk_told_orders(array(array(91, '1731', 'invoice'), array(91, '1731', 'waybill'), array(92, '1736', 'invoice'), array(92, '1736', 'waybill'), array(93, '1744', 'waybill')),
		array(array('1744', 'Invoice: It has one already.')));
}

function pg_test_bulk_told_tasks($count, $title = 'Call the supplier')
{
	$spec = array('type' => 'task', 'action' => 'create', 'scope' => 'work', 'operation' => 'work', 'field' => '', 'fields' => array(), 'rows' => array(), 'from' => 0, 'to' => array());
	$sample = array();

	for ($at = 1; $at <= $count; $at++) {
		$spec['rows'][$at] = array('id' => 0, 'fields' => array(array('name' => 'title', 'from' => null, 'to' => $title . ' ' . $at)));
		$sample[] = array('label' => $title . ' ' . $at, 'row' => $at, 'from' => '', 'to' => '');
	}

	return array('spec' => $spec, 'sample' => $sample, 'matched' => $count);
}

function pg_test_bulk_told_stored($checked, $state = array(), $status = 'pending')
{
	return array('id' => 12, 'record_type' => $checked['spec']['type'], 'action' => 'bulk', 'record_id' => 0, 'status' => $status, 'reason' => '',
		'fields' => json_encode($checked['spec']), 'snapshot' => json_encode(array('matched' => $checked['matched'], 'sample' => $checked['sample']) + $state));
}

function test_ws_bulk_work_told_names_the_orders_of_the_card_and_counts_them()
{
	$told = ws_bulk_work_told(pg_test_bulk_told_paid());
	$text = json_encode($told, JSON_UNESCAPED_UNICODE);
	preg_match_all('/#(\d+)/', $text, $numbers);

	pg_assert_same(array('1731', '1736', '1744'), array_values(array_unique($numbers[1])), 'the card\'s orders and no other');
	pg_assert_same(array('3 orders', 5), array($told['records'], $told['rows']));
	pg_assert_contains('3 orders in 5 rows', $told['note']);
	pg_assert_same(array(2, 3), array_column($told['steps'], 'rows'));
	pg_assert_same(array('#1731, #1736', '#1731, #1736, #1744'), array_column($told['steps'], 'records'));
	pg_assert_same(2, count(array_filter(array_column($told['steps'], 'step'))), 'each step by its name');
	pg_assert_same(array(array('records' => '#1744', 'why' => 'Invoice: It has one already.')), $told['left_out']);
	pg_assert_false(isset($told['matched']), 'a bare number of rows reads as a number of orders');
	pg_assert_false(strpos($text, 'Ada Stone'), 'the customer stays on the card');
	pg_assert_same(0, preg_match('/\b9[123]\b/', $text), 'no internal id');
}

// The number is not the id a tag holds (<#order:ID>): said once, wherever
// orders are told by their numbers, and of no other kind.
function test_ws_bulk_work_told_says_that_an_orders_number_is_not_its_id()
{
	$told = ws_bulk_work_told(pg_test_bulk_told_paid());
	pg_assert_contains('never inside a tag', $told['numbers']);
	pg_assert_contains('not ids', $told['numbers']);
	pg_assert_true(strlen($told['numbers']) < 120, 'one clause');
	pg_assert_false(isset(ws_bulk_work_told(pg_test_bulk_told_tasks(2))['numbers']), 'a task\'s number is its id');

	$stored = pg_test_bulk_told_stored(pg_test_bulk_told_paid());
	pg_assert_contains('never inside a tag', ws_talk_card($stored)['rows'][0], 'a later turn');
	pg_assert_contains('never inside a tag', ws_bulk_card_told_lines($stored, true)['lines'][0], 'read_card');
	pg_assert_false(strpos(ws_bulk_card_told_lines(pg_test_bulk_told_stored(pg_test_bulk_told_tasks(2)))['lines'][0], 'tag'));

	// Claude and the applications are told without the note.
	$checked = pg_test_bulk_told_paid();
	$many = ws_change_card_many_told(array('type' => 'order', 'fields' => $checked['spec'], 'snapshot' => array('sample' => $checked['sample'], 'matched' => 5)))['many'];
	pg_assert_same($told['numbers'], $many['numbers']);
}

function test_ws_bulk_work_told_of_a_long_card_counts_the_rest()
{
	$rows = array();
	$refused = array();

	for ($at = 0; $at < 60; $at++) {
		$rows[] = array(500 + $at, (string) (2000 + $at), 'invoice');
		$refused[] = array((string) (3000 + $at), 'Invoice: Reason ' . $at . '.');
	}

	$told = ws_bulk_work_told(pg_test_bulk_told_orders($rows, $refused));

	pg_assert_same('60 orders', $told['records']);
	pg_assert_same(20, substr_count($told['steps'][0]['records'], '#'));
	pg_assert_contains(' and 40 more', $told['steps'][0]['records']);
	pg_assert_same(21, count($told['left_out']));
	pg_assert_contains('#3020', $told['left_out'][20]['records']);
	pg_assert_contains(' and 20 more', $told['left_out'][20]['records']);
	pg_assert_true(strlen(json_encode($told)) < 4000, 'its size');
}

function test_ws_bulk_work_told_of_tasks_and_plan_items()
{
	$tasks = pg_test_bulk_told_tasks(3);
	$tasks['sample'][] = array('label' => 'For Lucas', 'from' => '', 'to' => 'You may not.', 'row' => 0, 'state' => 'refused');
	$told = ws_bulk_work_told($tasks);

	pg_assert_same(array('3 tasks', 3), array($told['records'], $told['rows']));
	pg_assert_same(array(array('rows' => 3, 'records' => 'Call the supplier 1, Call the supplier 2, Call the supplier 3')), $told['steps']);
	pg_assert_same(array(array('records' => 'For Lucas', 'why' => 'You may not.')), $told['left_out']);

	$plan = pg_test_bulk_told_tasks(1, 'Visit');
	$plan['spec']['type'] = 'plan_item';
	$told = ws_bulk_work_told($plan);
	pg_assert_same(array('1 plan item', 1), array($told['records'], $told['rows']));
	pg_assert_false(isset($told['left_out']));

	// Long titles: cut by length, the count whole.
	$told = ws_bulk_work_told(pg_test_bulk_told_tasks(30, str_repeat('Long title ', 9)));
	pg_assert_true(mb_strlen($told['steps'][0]['records']) < 420);
	pg_assert_contains(' more', $told['steps'][0]['records']);
	pg_assert_same('30 tasks', $told['records']);
}

function test_ws_bulk_work_told_keeps_what_the_asker_or_others_may_not_read()
{
	$tasks = pg_test_bulk_told_tasks(1);
	$tasks['sample'][] = array('label' => ws_task_number(77) . ' Salary talks', 'from' => '', 'to' => lang('That task could not be found.'), 'row' => 0, 'state' => 'refused');
	$told = ws_bulk_work_told($tasks);

	pg_assert_same(array(array('records' => ws_task_number(77), 'why' => lang('That task could not be found.'))), $told['left_out']);

	$mail = pg_test_bulk_told_tasks(1, 'Write to ada@example.com');
	pg_assert_contains('ada@example.com', json_encode(ws_bulk_work_told($mail)));
	pg_assert_false(strpos(json_encode(ws_bulk_work_told($mail, true)), 'ada@example.com'), 'others read the answer');
	pg_assert_false(strpos(ws_bulk_work_told(pg_test_bulk_told_paid(), true)['card'], lang('Total')), 'nor the total');
}

function test_a_later_turn_answers_from_the_waiting_card()
{
	$rows = ws_talk_card(pg_test_bulk_told_stored(pg_test_bulk_told_paid()))['rows'];
	$text = implode("\n", $rows);

	pg_assert_true(count($rows) <= 6);
	pg_assert_contains('3 orders in 5 rows', $rows[0]);
	pg_assert_contains('(3 rows): #1731, #1736, #1744', $text);
	pg_assert_contains(lang('Not proposed') . ' - Invoice: It has one already. (1 row): #1744', $text);
	pg_assert_false(strpos($text, '"id"'), 'not the stored JSON');

	// Rows already worked stand apart from the waiting ones.
	$rows = ws_talk_card(pg_test_bulk_told_stored(pg_test_bulk_told_paid(), array('rows' => array(1 => array('done', 'Made'), 2 => array('left', '')))))['rows'];
	pg_assert_contains(lang('Applied'), implode("\n", $rows));
	pg_assert_contains(lang('Left out'), implode("\n", $rows));

	// Many reasons: every state is still told within the rows a turn shows.
	$refused = array();

	for ($at = 0; $at < 9; $at++) {
		$refused[] = array((string) (3000 + $at), 'Invoice: Reason ' . $at . '.');
	}

	$rows = ws_talk_card(pg_test_bulk_told_stored(pg_test_bulk_told_orders(array(array(1, '1748', 'invoice'), array(2, '1750', 'invoice')), $refused)))['rows'];
	pg_assert_true(count($rows) <= 6);
	pg_assert_contains('#1748', implode("\n", $rows));
	pg_assert_contains('#3008', implode("\n", $rows));

	// A reader who may not see its rows is told none.
	pg_assert_same(array(), ws_talk_card(array('fields' => '') + pg_test_bulk_told_stored(pg_test_bulk_told_paid()))['rows']);
}

function test_a_card_read_back_names_every_record()
{
	$orders = array();

	for ($at = 0; $at < 50; $at++) {
		$orders[] = array(500 + $at, (string) (2000 + $at), 'invoice');
	}

	$card = ws_ai_card_change_whole(pg_test_bulk_told_stored(pg_test_bulk_told_orders($orders)));
	pg_assert_contains('50 orders in 50 rows', $card['rows'][0]);
	pg_assert_contains('#2049', $card['rows'][1]);

	$mail = pg_test_bulk_told_stored(pg_test_bulk_told_tasks(2, 'Write to ada@example.com'));
	pg_assert_false(strpos(json_encode(ws_ai_card_change_whole(ws_ai_card_told($mail, true))['rows'][1]), 'ada@example.com'));
}

// A rule for many products names its first ones; the rest are counted.
function test_other_bulk_cards_say_how_many_are_not_named()
{
	$sample = array();

	foreach (array('A', 'B', 'C', 'D', 'E') as $at => $name) {
		$sample[] = array('id' => $at + 1, 'label' => $name, 'from' => '', 'to' => 'x');
	}

	$spec = array('type' => 'product', 'action' => 'update', 'scope' => 'all', 'field' => 'short_description', 'operation' => 'set', 'value' => 'x', 'fields' => array());
	pg_assert_same(9, ws_change_bulk_told(array('type' => 'product'), $spec, $sample, false, 12)['card']['more']);
	pg_assert_false(isset(ws_change_bulk_told(array('type' => 'product'), $spec, array_slice($sample, 0, 2), false, 2)['card']['more']));

	$rows = ws_talk_card(pg_test_bulk_told_stored(array('spec' => $spec, 'sample' => $sample, 'matched' => 12)))['rows'];
	pg_assert_same('reaches 12 records: A, B, C, D, E and 7 more', $rows[0]);
	pg_assert_true(count($rows) > 1, 'the rule is told beside it');
}

// The rehearsal of Claude's answer and of an application's proposal.
function test_the_cards_of_an_answer_tell_what_a_bulk_card_holds()
{
	$row = function ($checked) {
		return array('type' => $checked['spec']['type'], 'action' => 'bulk', 'record_id' => 0, 'fields' => $checked['spec'], 'snapshot' => array('matched' => $checked['matched'], 'sample' => $checked['sample']));
	};
	$told = ws_change_cards_fields_told(array($row(pg_test_bulk_told_paid())))[0]['many'];

	pg_assert_same(array('3 orders', 5, '#1731, #1736, #1744'), array($told['records'], $told['rows'], $told['steps'][1]['records']));
	pg_assert_same('#1744', $told['left_out'][0]['records']);

	$spec = array('type' => 'product', 'action' => 'update', 'scope' => 'all', 'field' => 'short_description', 'operation' => 'set', 'value' => 'x', 'fields' => array());
	$told = ws_change_cards_fields_told(array($row(array('spec' => $spec, 'matched' => 4, 'sample' => array(array('id' => 1, 'label' => 'A', 'from' => '', 'to' => 'x'))))))[0]['many'];
	pg_assert_same(array('4 records', 'A', 3), array($told['records'], $told['first'][0]['name'], $told['more']));
	pg_assert_contains("unset(\$cards[\$index]['many'])", pg_test_function_source('ws_api_claude_cards_told'));
}

function test_ws_ai_propose_bulk_tells_from_the_kept_rows()
{
	$source = pg_test_function_source('ws_ai_propose_bulk');

	pg_assert_contains('ws_bulk_work_told($checked, ws_change_told_to_others($row))', $source);
	pg_assert_contains("bulk_work_told.php'", $source);
}
