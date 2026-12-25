<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new records of one answer (includes/workspace/change_new.php):
 * the name each has, a later change that names one before it exists, and the
 * record's id laid in once it is made, still waiting or gone.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_new.php');

function test_change_new_name_in_any_script()
{
	pg_assert_same('a', ws_change_new_name('a'));
	pg_assert_same('a', ws_change_new_name(' New:A '), 'a reference names the same record');
	pg_assert_same('1', ws_change_new_name(1));
	pg_assert_same('görev-1', ws_change_new_name('görev-1'));
	pg_assert_same('任務_2', ws_change_new_name('任務_2'));
	pg_assert_same('', ws_change_new_name(''));
	pg_assert_same('', ws_change_new_name('a b'), 'one word');
	pg_assert_same('', ws_change_new_name('<b>'));
	pg_assert_same('', ws_change_new_name(array('a')));
	pg_assert_same('', ws_change_new_name(str_repeat('a', WS_CHANGE_NEW_NAME_MAX + 1)));

	pg_assert_same('a', ws_change_new_ref('new:a'));
	pg_assert_same('', ws_change_new_ref('a'), 'a word alone is no reference');
	pg_assert_same('', ws_change_new_ref(5));
}

function test_change_new_split()
{
	$ids = array('ids', 'task', 'Task', '');

	pg_assert_same(null, ws_change_new_split($ids, array(5, 6)), 'records that are there');
	pg_assert_same(null, ws_change_new_split(array('text', 200, 'Title', 'title'), 'new:a'), 'a text keeps its words');
	pg_assert_same(array('names' => array('a'), 'rest' => array()), ws_change_new_split($ids, 'new:a'));
	pg_assert_same(array('names' => array('a', 'b'), 'rest' => array('5')), ws_change_new_split($ids, '5, new:a; new:b, new:a'));
	pg_assert_same(array('names' => array('a'), 'rest' => array(5)), ws_change_new_split($ids, array(5, 'new:a')));
}

function test_change_new_refusal()
{
	$ids = array('ids', 'task', 'Task', '');

	pg_assert_same('', ws_change_new_refusal($ids, array('a'), array('a' => 'task')));
	pg_assert_true(ws_change_new_refusal($ids, array('b'), array('a' => 'task')) !== '', 'a name nobody gave');
	pg_assert_true(ws_change_new_refusal($ids, array('a'), array('a' => 'product')) !== '', 'a record of another kind');
	pg_assert_true(ws_change_new_refusal($ids, array('a'), array()) !== '', 'another conversation\'s name');
}

function test_change_new_state()
{
	pg_assert_same(array('state' => 'made', 'id' => 9), ws_change_new_state(array('status' => 'applied', 'record_id' => '9', 'request_id' => 3), 3));
	pg_assert_same(array('state' => 'made', 'id' => 9), ws_change_new_state(array('status' => 'accepted', 'record_id' => 9, 'request_id' => 3), 3), 'a proposed task opened');

	foreach (array('pending', 'applying', 'accepted') as $status) {
		pg_assert_same('waits', ws_change_new_state(array('status' => $status, 'record_id' => 0, 'request_id' => 3), 3)['state'], $status);
	}

	foreach (array('dismissed', 'failed', 'stale', 'undone') as $status) {
		pg_assert_same('gone', ws_change_new_state(array('status' => $status, 'record_id' => 9, 'request_id' => 3), 3)['state'], $status);
	}

	pg_assert_same('gone', ws_change_new_state(null, 3)['state']);
	pg_assert_same('gone', ws_change_new_state(array('status' => 'applied', 'record_id' => 9, 'request_id' => 4), 3)['state'], 'another request\'s record is never laid in');
	pg_assert_same('gone', ws_change_new_state(array('status' => 'applied', 'record_id' => 9, 'request_id' => 0), 0)['state']);
}

function test_change_new_bound_and_laid()
{
	$fields = array(
		array('name' => 'text', 'from' => null, 'to' => 'Call first'),
		array('name' => 'task_id', 'from' => null, 'to' => array(5), 'new' => array('a', 'b', 'c')),
	);

	pg_assert_same(array(), ws_change_new_refs(array($fields[0])));

	$bound = ws_change_new_bound($fields, array('a' => 'change:11', 'b' => 'draft:4'));
	pg_assert_same($fields[0], $bound[0], 'a field that names none is left as it is');
	pg_assert_same(array('change:11', 'draft:4', 'change:0'), $bound[1]['new']);
	pg_assert_same(array('change:11', 'draft:4', 'change:0'), ws_change_new_refs($bound));

	$laid = ws_change_new_laid($bound, array(
		'change:11' => array('state' => 'made', 'id' => 70, 'name' => 'Paint'),
		'draft:4'   => array('state' => 'waits', 'id' => 0, 'name' => 'Sweep'),
	));
	pg_assert_same(array(5, 70), $laid['fields'][1]['to']);
	pg_assert_same(array('draft:4', 'change:0'), $laid['fields'][1]['new']);
	pg_assert_same(array('draft:4' => 'Sweep'), $laid['waits']);
	pg_assert_same(array('change:0' => ''), $laid['gone']);

	$laid = ws_change_new_laid(array(array('name' => 'task_id', 'from' => null, 'to' => array(), 'new' => array('change:11'))),
		array('change:11' => array('state' => 'made', 'id' => 70, 'name' => 'Paint')));
	pg_assert_same(array(array('name' => 'task_id', 'from' => null, 'to' => array(70))), $laid['fields'], 'made: as if the id had been written');
}
