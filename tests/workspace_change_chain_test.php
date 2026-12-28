<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the proposed changes of one chain
 * (includes/workspace/change_chain.php): their order, the step that runs next
 * and what state the chain as a whole is in.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain.php');

// The steps of chain 7 of person 1, one a status, at positions 1, 2, 3 ...
// with the ids 11, 12, 13 ...
function workspace_change_chain_test_steps($statuses)
{
	$rows = array();

	foreach ($statuses as $index => $status) {
		$rows[] = array('id' => 11 + $index, 'chain_id' => 7, 'chain_position' => $index + 1, 'requested_by' => 1, 'status' => $status);
	}

	return $rows;
}

// The state, the id the chain stands at, the id that runs next and the
// number of applied steps.
function workspace_change_chain_test_read($statuses)
{
	$steps = workspace_change_chain_test_steps($statuses);
	$chain = ws_change_chain_state($steps);
	$next = ws_change_chain_next($steps);

	pg_assert_same(count($statuses), $chain['total']);

	return array($chain['state'], (int) ($chain['step']['id'] ?? 0), (int) ($next['id'] ?? 0), $chain['applied']);
}

function test_change_chain_steps_go_by_position()
{
	list($first, $second, $third) = workspace_change_chain_test_steps(array('pending', 'pending', 'pending'));

	pg_assert_same(array(11, 12, 13), array_column(ws_change_chain_steps(array($third, $first, $second), 7, 1), 'id'));

	// The place decides, not the id; at one place the older row is first.
	$first['id'] = 40;
	pg_assert_same(array(40, 12, 13), array_column(ws_change_chain_steps(array($second, $third, $first), 7, 1), 'id'));
	$third['chain_position'] = 2;
	pg_assert_same(array(40, 12, 13), array_column(ws_change_chain_steps(array($third, $second, $first), 7, 1), 'id'));

	// The database hands numbers out as text: 10 comes after 9.
	$tenth = array('id' => '9', 'chain_id' => '7', 'chain_position' => '10', 'requested_by' => '1') + $second;
	$ninth = array('id' => '10', 'chain_id' => '7', 'chain_position' => '9', 'requested_by' => '1') + $second;
	pg_assert_same(array('10', '9'), array_column(ws_change_chain_steps(array($tenth, $ninth), 7, 1), 'id'));
}

function test_change_chain_steps_mix_nobody_elses()
{
	$steps = workspace_change_chain_test_steps(array('pending', 'pending'));
	$other_chain = array('id' => 21, 'chain_id' => 8) + $steps[0];
	$other_person = array('id' => 22, 'requested_by' => 2) + $steps[0];
	$no_chain = array('id' => 23, 'chain_id' => 0, 'chain_position' => 0) + $steps[0];
	$old_shape = array('id' => 24, 'requested_by' => 1, 'status' => 'pending');
	$rows = array($other_chain, $steps[0], $other_person, $no_chain, $old_shape, $steps[1]);

	pg_assert_same(array(11, 12), array_column(ws_change_chain_steps($rows, 7, 1), 'id'));
	pg_assert_same(array(21), array_column(ws_change_chain_steps($rows, 8, 1), 'id'));
	pg_assert_same(array(22), array_column(ws_change_chain_steps($rows, 7, 2), 'id'));
	pg_assert_same(array(), ws_change_chain_steps($rows, 0, 1), 'rows without a chain are no chain together');
	pg_assert_same(array(), ws_change_chain_steps(array($no_chain + array(), array('requested_by' => 0) + $steps[0]), 7, 0), 'nobody has no chain');
	pg_assert_same(array(), ws_change_chain_steps(array(), 7, 1));
}

function test_change_chain_waits_runs_and_ends()
{
	pg_assert_same(array('waiting', 11, 11, 0), workspace_change_chain_test_read(array('pending', 'pending', 'pending')));
	pg_assert_same(array('running', 11, 0, 0), workspace_change_chain_test_read(array('applying', 'pending', 'pending')), 'one at a time');
	pg_assert_same(array('waiting', 12, 12, 1), workspace_change_chain_test_read(array('applied', 'pending', 'pending')), 'the next one');
	pg_assert_same(array('running', 13, 0, 2), workspace_change_chain_test_read(array('applied', 'applied', 'applying')));
	pg_assert_same(array('done', 0, 0, 3), workspace_change_chain_test_read(array('applied', 'applied', 'applied')));
	pg_assert_same(array('', 0, 0, 0), workspace_change_chain_test_read(array()), 'no steps, no chain');
}

function test_change_chain_stops_at_a_step_that_did_not_run()
{
	pg_assert_same(array('stopped', 12, 0, 1), workspace_change_chain_test_read(array('applied', 'failed', 'pending')), 'refused or failed');
	pg_assert_same(array('stopped', 12, 0, 1), workspace_change_chain_test_read(array('applied', 'stale', 'pending')), 'its record changed');
	pg_assert_same(array('stopped', 11, 0, 0), workspace_change_chain_test_read(array('failed')));
	pg_assert_same(array('stopped', 11, 0, 1), workspace_change_chain_test_read(array('failed', 'applied', 'pending')), 'the first one decides');
	pg_assert_same(array('stopped', 12, 0, 1), workspace_change_chain_test_read(array('applied', 'something new', 'pending')), 'a state not known runs nothing');
}

function test_change_chain_passes_a_step_left_aside()
{
	pg_assert_same(array('waiting', 12, 12, 0), workspace_change_chain_test_read(array('dismissed', 'pending')));
	pg_assert_same(array('waiting', 13, 13, 1), workspace_change_chain_test_read(array('applied', 'dismissed', 'pending')));
	pg_assert_same(array('waiting', 12, 12, 0), workspace_change_chain_test_read(array('undone', 'pending')), 'put back: it ran');
	pg_assert_same(array('done', 0, 0, 1), workspace_change_chain_test_read(array('applied', 'dismissed', 'dismissed')), 'the rest left');
	pg_assert_same(array('done', 0, 0, 0), workspace_change_chain_test_read(array('dismissed', 'dismissed')));
}

// Without a chain or a person nothing is asked of the database.
function test_change_chain_read_asks_for_one_persons_chain()
{
	pg_assert_same(array(), ws_change_chain_read(0, 1));
	pg_assert_same(array(), ws_change_chain_read(7, 0));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain.php');
	pg_assert_contains("WHERE chain_id = '\" . (int) \$chain_id . \"' AND requested_by = '\" . (int) \$person_id", $source);
	pg_assert_contains("pg_schema_has('ws_ai_changes', 'chain_id')", $source, 'a site not updated yet has no chain');
}
