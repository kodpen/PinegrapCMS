<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one job, one card (includes/workspace/change_twins.php): two
 * proposals that make the same record or write the same fields, the newer in
 * the place of the older, the others closed once one is applied, and a bulk
 * change that is for one record alone.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');

// What a case leaves, run over rows in memory.
function pg_test_twins_run($case)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_twins_run.php') . ' ' . escapeshellarg($case) . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
	pg_assert_true(is_array($result), $case . ' answers: ' . substr($output, 0, 800));

	return (array) $result;
}

function pg_test_twins_new($type, $values, $row = array())
{
	$fields = array();

	foreach ($values as $name => $value) {
		$fields[] = array('name' => $name, 'from' => null, 'to' => $value);
	}

	return ws_change_twin_parts($row + array('record_type' => $type, 'action' => 'create', 'record_id' => 0, 'fields' => json_encode($fields), 'requested_by' => 7, 'channel_id' => 5))[''];
}

function pg_test_twins_same($type, $one, $two)
{
	return ws_change_twin_same(pg_test_twins_new($type, $one), pg_test_twins_new($type, $two), false);
}

function test_change_twins_of_new_records()
{
	pg_assert_true(pg_test_twins_same('product', array('name' => 'MUG-1', 'price' => 100), array('name' => ' mug-1', 'price' => 200)), 'one code is one product');
	pg_assert_false(pg_test_twins_same('product', array('name' => 'MUG-1', 'short_description' => 'Mug'), array('name' => 'MUG-2', 'short_description' => 'Mug')), 'one name, another code');

	$task = array('title' => 'Count the stock', 'assignees' => array(9, 10), 'due_date' => '2027-01-04');
	pg_assert_true(pg_test_twins_same('task', $task, array('title' => 'Count the  stock', 'assignees' => array(10, 9), 'priority' => 'high', 'description' => 'By hand') + $task), 'worded further');
	pg_assert_false(pg_test_twins_same('task', $task, array('assignees' => array(9)) + $task), 'another person\'s');
	pg_assert_false(pg_test_twins_same('task', $task, array('due_date' => '2027-01-11') + $task), 'another day\'s');
	pg_assert_false(pg_test_twins_same('task', array('title' => 'Count'), array('title' => 'Count', 'due_date' => '2027-01-11')), 'a day against none');
	pg_assert_false(pg_test_twins_same('task', array('title' => 'Count'), array('title' => 'Count', 'assignees' => array())), 'mine against nobody\'s');
	pg_assert_true(pg_test_twins_same('task', array('title' => 'Count'), array('title' => 'Count', 'assignees' => array(7), 'channel_id' => array(5), 'priority' => 'normal')), 'what stands when nothing is said');
	pg_assert_false(pg_test_twins_same('contact', array('first_name' => 'Ada', 'last_name' => 'Kaya'), array('first_name' => 'Ada', 'last_name' => 'Demir')));

	// A kind without a name: all of it.
	$nameless = array('fields' => array('amount' => array('money', 0, '', 'amount')));
	$card = function ($amount) { return ws_change_twin_part('gift', 'create', 0, array('amount' => $amount), array()); };
	pg_assert_true(ws_change_twin_same_new($card(100), $card(100), $nameless));
	pg_assert_false(ws_change_twin_same_new($card(100), $card(200), $nameless));

	pg_assert_false(ws_change_twin_same(pg_test_twins_new('task', $task), pg_test_twins_new('plan_item', array('title' => 'Count the stock')), false), 'two kinds');
}

function test_change_twins_leave_what_waits_elsewhere()
{
	$run = pg_test_twins_run('left');
	pg_assert_same(array('pending', 'pending', 'pending', 'pending', 'pending', 'pending', 'pending'), $run['stands'],
		'another person\'s, another channel\'s, one of before New conversation, a job\'s, a chain\'s step, an application\'s');
}

function test_change_twins_newer_takes_the_place()
{
	$run = pg_test_twins_run('later');
	pg_assert_same(array('dismissed Replaced', 'pending', 'pending'), $run['stands']);
	pg_assert_same(array(101), $run['redrawn'], 'every open window draws the older answer again');
	pg_assert_same(array(101), $run['touched']);
	pg_assert_same(array(), $run['again'], 'told once');
}

function test_change_twins_of_one_answer()
{
	$run = pg_test_twins_run('answer');
	pg_assert_same(array('pending', 'pending 1', 'dismissed Replaced 1'), $run['stands'], 'the card of its own stays');
	pg_assert_same('MUG-2', $run['rows'][0]['name'], 'only that row leaves the bulk card');
	pg_assert_same(1, $run['state']['matched']);
	pg_assert_same(array(array('label' => 'MUG-2')), $run['state']['sample']);
	pg_assert_same('One row stands on another card, so it is no longer here.', $run['line']);
}

function test_change_twins_close_once_one_is_applied()
{
	$run = pg_test_twins_run('applied');
	pg_assert_same(array('applied', 'dismissed Done by another card 1', 'dismissed Done by another card', 'pending 2'), $run['stands']);
	pg_assert_same('One row was done by another card, so it is no longer here.', $run['line']);

	pg_assert_same(array('applied 2', 'dismissed Done by another card', 'pending'), pg_test_twins_run('bulk_applied')['stands'], 'a row that was not written closes nothing');

	$work = pg_test_twins_run('work');
	pg_assert_same(array('pending 2', 'dismissed Done by another card', 'pending'), $work['stands'], 'a row applied alone');
	pg_assert_same(array(2), $work['open'], 'a decided row waits no more');
}

function test_change_twins_of_fields()
{
	$run = pg_test_twins_run('update');
	pg_assert_same(array(
		'dismissed Replaced',
		'pending', // it also writes the name, which the newer one does not
		'pending', // another record
		'pending', // a deletion
		'pending 13,14',
		'pending', // each comment is one of its own
		'pending',
		'pending',
	), $run['stands']);
	pg_assert_same(array(13, 14), array_column($run['state']['sample'], 'id'));
	pg_assert_same(2, $run['state']['matched']);

	pg_assert_same(array('applied', 'dismissed Done by another card', 'pending', 'pending'), pg_test_twins_run('update_applied')['stands'], 'another value was not done');
}

function test_change_twins_asked_for_once_more_stay()
{
	$run = pg_test_twins_run('again');
	pg_assert_same(array('pending', 'pending'), $run['stored']);
	pg_assert_same(array('applied', 'pending'), $run['applied']);
	pg_assert_same(array('pending', 'pending'), $run['drafts'], 'and of proposed tasks');
}

function test_change_twins_of_an_application()
{
	$run = pg_test_twins_run('app');
	pg_assert_same(array('pending', 'pending', 'pending', 'pending'), $run['stored'], 'it sets no card aside');
	pg_assert_same(array('pending', 'pending', 'applied', 'pending'), $run['applied'], 'each item of its is a record of its own');
}

function test_change_twins_of_proposed_tasks()
{
	$run = pg_test_twins_run('drafts');
	pg_assert_same(array('dismissed', 'pending', 'pending'), $run['stored']);
	pg_assert_same(array('dismissed', 0), array($run['applied'][0]['status'], (int) $run['applied'][0]['task_id']), 'replaced: no task');
	pg_assert_same(array('dismissed', 55), array($run['applied'][1]['status'], (int) $run['applied'][1]['task_id']), 'done: the task the other card made');
	pg_assert_same('pending', $run['applied'][2]['status']);

	pg_assert_same('Done by another card', ws_talk_task_card(array('status' => 'dismissed', 'closed' => 'Done by another card'))['line']);
}

function test_change_twins_that_others_name()
{
	$run = pg_test_twins_run('named');
	pg_assert_same(array('pending', 'pending', 'pending'), $run['stored'], 'the note would close with the older card');
	pg_assert_same(array('dismissed Done by another card', 'pending', 'applied'), $run['applied']);
	pg_assert_same(array(88), $run['note']['to'], 'the note goes on with the task that was made');
	pg_assert_false(isset($run['note']['new']));
}

function test_change_twins_the_model_is_told()
{
	$run = pg_test_twins_run('told');
	pg_assert_true(strpos($run['same'], 'One card stands for it now') !== false);
	pg_assert_contains('c1 closes as a whole, marked "Replaced"', $run['same']);
	pg_assert_contains('again true', $run['same']);
	pg_assert_true(strpos($run['other'], 'One card stands for it now') !== false);
	pg_assert_true(strpos($run['other'], 'earlier answer') === false, 'nothing is repeated');
	pg_assert_true(strpos($run['again'], 'earlier answer') === false);
}

/** The earlier card of the same answer is one the person never sees. */
function test_change_twins_told_of_a_second_proposal_in_one_answer()
{
	$run = pg_test_twins_run('told_twice');
	pg_assert_contains('is gone', $run['second']);
	pg_assert_contains('the person never sees it', $run['second']);
	pg_assert_contains('do not speak of it', $run['second']);

	foreach (array('half', 'whole', 'first', 'other', 'task', 'task_two') as $name) {
		pg_assert_true(strpos($run[$name], 'never sees it') === false, $name . ': no card of this answer went');
	}
}

function test_change_twins_told_of_cards_a_bulk_change_replaces()
{
	$run = pg_test_twins_run('told_bulk');
	pg_assert_contains('c1, c2, c3 close as a whole, marked "Replaced"', $run['told']);
	pg_assert_contains('The person has nothing to do for it', $run['told']);
	pg_assert_contains('never write that c1, c2, c3 still wait, must not be applied or must be removed', $run['told']);
	pg_assert_contains('The moment your answer is sent with this card under it', $run['told'], 'nothing is gone before that');
	pg_assert_same(array('pending', 'pending', 'pending'), $run['before']);
	pg_assert_same(array('dismissed Replaced', 'dismissed Replaced', 'dismissed Replaced'), $run['after'], 'as it was told');
	pg_assert_true(strpos($run['told'], 'again true') === false, 'only a new record can be asked for once more');
}

function test_change_twins_told_of_a_bulk_card_over_the_answer()
{
	$run = pg_test_twins_run('told_rows');
	pg_assert_contains('c1 loses 1 of its rows to this answer and still waits with the other 2', $run['one']);
	pg_assert_same(array('pending 13,14'), $run['one_left']);
	pg_assert_contains('c1 loses 1 of its rows to this answer and still waits with the other 1', $run['two']);
	pg_assert_contains('c1 closes as a whole, marked "Replaced"', $run['three'], 'the two cards together take every row');
	pg_assert_same(array('pending 13,14'), $run['before']);
	pg_assert_same(array('dismissed Replaced 13,14'), $run['after']);

	pg_assert_same('', $run['dropped'], 'the other card of the answer still takes a row of it');
	pg_assert_contains('c1 loses 1 of its rows', $run['alone'], 'one that is not kept is not counted');
	pg_assert_contains('c1 of an earlier answer still waits as it is', $run['none']);
}

function test_change_twins_told_when_the_older_card_stays()
{
	$run = pg_test_twins_run('told_stays');

	foreach (array('refused' => 'c1', 'refused_bulk' => 'c1', 'refused_new' => 'c2') as $case => $card) {
		pg_assert_contains('Nothing of this call is kept, so it takes no card\'s place: ' . $card . ' of an earlier answer still waits as it is.', $run[$case], $case);
	}

	pg_assert_same('', $run['refused_other'], 'another record');
	pg_assert_same(array('pending', 'pending'), $run['stands']);
	pg_assert_same('', $run['refused_after'], 'a card of this answer took its place before');
	pg_assert_contains('so that still waits beside them', $run['chain']);
	pg_assert_true(strpos($run['job'], 'Replaced') === false, 'a job sets no card aside');
	pg_assert_contains('c1 closes as a whole', $run['note'], 'a note\'s cards stand in the talk');
	pg_assert_true(strpos($run['named'], 'Replaced') === false, 'a card other changes name stays');
	pg_assert_contains('c5 closes as a whole', $run['corrected'], 'corrected by its handle, whatever its rows');

	pg_assert_contains('Mug is not kept: no price. It takes no card\'s place then: c1', ws_ai_new_told(1, array('cards' => 0, 'twins' => 0,
		'left' => array(array('name' => 'Mug', 'why' => 'no price.', 'stays' => ' It takes no card\'s place then: c1 of an earlier answer still waits as it is.'))), false));
}

// Each way a proposal is answered brings the words.
function test_change_twins_told_wherever_a_proposal_is_answered()
{
	$code = function ($file, $function) {
		preg_match('/^function ' . $function . '\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file)), $found);

		return (string) ($found[0] ?? '');
	};

	pg_assert_contains('$state, $key)', $code('ai.php', 'ws_ai_propose_change'));
	pg_assert_contains('$state, $key)', $code('ai.php', 'ws_ai_propose_bulk'));
	pg_assert_contains("\$state, 'draft:'", $code('ai.php', 'ws_ai_task_twins_told'));
	pg_assert_contains('ws_change_twins_refused_told(', $code('ai.php', 'ws_ai_step'));
	pg_assert_contains('ws_change_twins_chain_told(', $code('ai.php', 'ws_ai_propose_change'));
	pg_assert_contains('ws_change_twins_left_told(', $code('ai_new_records.php', 'ws_ai_new_settle'));
	pg_assert_contains('ws_change_twins_left_told(', $code('ai_new_records.php', 'ws_ai_new_take_out'));
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_proposals.php'), 'never write that it still waits') !== false, 'Claude\'s answer writes words and changes in one call');
}

function pg_test_twins_checked($spec, $matched = 1, $sample = array())
{
	return array('matched' => $matched, 'sample' => $sample, 'spec' => $spec + array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'operation' => 'set', 'ids' => array(), 'values' => array()));
}

function test_change_twins_a_bulk_change_of_one_record()
{
	pg_assert_same(array('type' => 'product', 'action' => 'create', 'id' => 0), ws_change_twins_one(pg_test_twins_checked(array('action' => 'create', 'operation' => '', 'rows' => array(array('name' => 'A'))))));
	pg_assert_same(null, ws_change_twins_one(pg_test_twins_checked(array('action' => 'create', 'rows' => array(array('name' => 'A'), array('name' => 'B'))), 2)));
	pg_assert_same(null, ws_change_twins_one(pg_test_twins_checked(array('action' => 'create', 'operation' => '', 'rows' => array(array('name' => 'A', 'placeholder' => true))))), 'only a row draws a placeholder');
	pg_assert_same(12, ws_change_twins_one(pg_test_twins_checked(array('ids' => array(12))))['id']);
	pg_assert_same(12, ws_change_twins_one(pg_test_twins_checked(array('scope' => 'search'), 1, array(array('id' => 12))))['id'], 'a rule that finds one');
	pg_assert_same(12, ws_change_twins_one(pg_test_twins_checked(array('operation' => 'values', 'values' => array(12 => 5))))['id']);
	pg_assert_same(array('type' => 'product', 'action' => 'delete', 'id' => 12), ws_change_twins_one(pg_test_twins_checked(array('action' => 'delete', 'operation' => '', 'ids' => array(12)))));

	foreach (array('percent', 'add', 'generate') as $operation) {
		pg_assert_same(null, ws_change_twins_one(pg_test_twins_checked(array('operation' => $operation, 'ids' => array(12)))), $operation . ' has no single way');
	}

	$task = array('type' => 'task', 'action' => 'update', 'operation' => 'work', 'rows' => array(1 => array('id' => 31, 'fields' => array())));
	pg_assert_same(31, ws_change_twins_one(pg_test_twins_checked($task))['id']);
	pg_assert_same(null, ws_change_twins_one(pg_test_twins_checked($task, 1, array(array('row' => 1), array('state' => 'refused')))), 'the others are named on the card with their reason');
}

function test_change_twins_a_bulk_card_that_repeats_the_answer()
{
	$row = function ($action, $fields, $more = array()) {
		return ws_change_twin_row($more + array('type' => 'product', 'action' => $action, 'record_id' => 0, 'fields' => $fields), array('requested_by' => 7, 'channel_id' => 5));
	};
	$single = $row('create', array(array('name' => 'name', 'to' => 'A')));
	$bulk = $row('bulk', array('type' => 'product', 'action' => 'create', 'rows' => array(array('name' => 'A'))));
	$more = $row('bulk', array('type' => 'product', 'action' => 'create', 'rows' => array(array('name' => 'A'), array('name' => 'B'))));

	pg_assert_same(array('two'), ws_change_twins_whole(array('one' => $single, 'two' => $bulk, 'three' => $more)));
	pg_assert_same(array(), ws_change_twins_whole(array('two' => $bulk, 'three' => $more)), 'nothing stands on a card of its own');
}

function test_change_twins_line_in_words()
{
	pg_assert_same('', ws_change_twins_line(array()));
	pg_assert_same('2 rows were done by another card, so they are no longer here. 3 rows stand on another card, so they are no longer here.', ws_change_twins_line(array('twins' => array('done' => 2, 'held' => 3))));
}
