<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the arrows of a flow that lead back
 * (includes/workspace/flow_returns.php): the count an arrow keeps, what the
 * graph check lets through (a loop with one counted arrow back) and what it
 * refuses (a loop with none, a count out of range, an arrow back to a box
 * not before it, two arrows over the same boxes, an arrow over a For each
 * loop, an arrow from outside into a returned box), and the walk: the
 * returned boxes at the next pass while the arrow is taken, the boxes after
 * it once it is not or its count is spent, a failure at a later pass,
 * the values a box reads at a pass, and what a box tried again or skipped by
 * hand at a later pass takes back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_loops.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');

// A box of the graph.
function ws_flow_returns_test_node($id, $kind, $config = array())
{
	return array('id' => $id, 'kind' => $kind, 'label' => '', 'x' => 0, 'y' => 0, 'config' => $config);
}

// A flow: start, a task, a condition whose no leads back to the task at
// most $back times and whose yes leads on to a closing task. Extra boxes
// and arrows ([from, to, on, back]) are added.
function ws_flow_returns_test_graph($back = 3, $extra_nodes = array(), $extra_edges = array())
{
	$nodes = array_merge(array(
		ws_flow_returns_test_node('start', 'manual'),
		ws_flow_returns_test_node('work', 'task', array('title' => 'Call the customer')),
		ws_flow_returns_test_node('check', 'condition', array('rule' => array('type' => 'workday'))),
		ws_flow_returns_test_node('after', 'task', array('title' => 'Close the case')),
	), $extra_nodes);
	$edges = array_merge(array(
		array('start', 'work', 'next'),
		array('work', 'check', 'done'),
		array('check', 'after', 'yes'),
		array('check', 'work', 'no', $back),
	), $extra_edges);
	$graph = array('nodes' => $nodes, 'edges' => array());

	foreach ($edges as $edge) {
		$graph['edges'][] = array('from' => $edge[0], 'to' => $edge[1], 'on' => $edge[2]) + (array_key_exists(3, $edge) ? array('back' => $edge[3]) : array());
	}

	return ws_flow_graph_normalize($graph);
}

// The codes a graph check gives, without its warnings.
function ws_flow_returns_test_codes($graph)
{
	$codes = array();

	foreach (ws_flow_graph_check($graph) as $problem) {
		if (empty($problem['warning'])) {
			$codes[] = $problem['code'];
		}
	}

	return $codes;
}

// A step of a run.
function ws_flow_returns_test_row($node, $pass, $status, $outcome = '', $data = array())
{
	return array('node_id' => $node, 'pass' => $pass, 'status' => $status, 'outcome' => $outcome, 'result' => ws_flow_result_pack('', $data));
}

function test_workspace_flow_returns_normalize_keeps_count()
{
	$graph = ws_flow_returns_test_graph('4');

	pg_assert_same(array('from' => 'check', 'to' => 'work', 'on' => 'no', 'back' => 4), $graph['edges'][3], 'a count as digits is a number');
	pg_assert_false(isset($graph['edges'][0]['back']), 'an arrow that leads on keeps no count');
	pg_assert_same(0, ws_flow_returns_test_graph('x')['edges'][3]['back'], 'a count that is no number is kept as 0 for the check to name');
	pg_assert_same(4, ws_flow_edge_back($graph['edges'][3]));
	pg_assert_same(0, ws_flow_edge_back($graph['edges'][0]));
}

function test_workspace_flow_returns_check_lets_one_counted_arrow_through()
{
	pg_assert_same(array(), ws_flow_returns_test_codes(ws_flow_returns_test_graph(3)), 'a loop with one counted arrow back');
	pg_assert_same(array(), ws_flow_returns_test_codes(ws_flow_returns_test_graph(WS_FLOW_BACK_MAX)));

	$returns = ws_flow_returns(ws_flow_returns_test_graph(3));
	pg_assert_same(1, count($returns));
	pg_assert_same(array('work', 'check'), $returns[0]['boxes'], 'the boxes run again: from the end to the start');
	pg_assert_same(3, $returns[0]['times']);
}

function test_workspace_flow_returns_check_refuses()
{
	$plain = ws_flow_returns_test_graph(3);
	unset($plain['edges'][3]['back']);
	pg_assert_same(array('cycle', 'cycle'), ws_flow_returns_test_codes($plain), 'a loop with no counted arrow');

	pg_assert_same(array('bad_return'), ws_flow_returns_test_codes(ws_flow_returns_test_graph(0)), 'a count of 0');
	pg_assert_same(array('bad_return'), ws_flow_returns_test_codes(ws_flow_returns_test_graph(WS_FLOW_BACK_MAX + 1)), 'a count over the most');

	// An arrow set to lead back to a box after it.
	$graph = ws_flow_returns_test_graph(3, array(), array(array('work', 'after', 'cancelled', 2)));
	pg_assert_same(array('bad_return'), ws_flow_returns_test_codes($graph), 'an arrow back to a box not before it');

	// Two arrows over the same boxes.
	$graph = ws_flow_returns_test_graph(3, array(ws_flow_returns_test_node('again', 'task', array('title' => 'Again'))),
		array(array('check', 'again', 'yes'), array('again', 'work', 'done', 2)));
	pg_assert_same(array('bad_return'), ws_flow_returns_test_codes($graph), 'two arrows over the same boxes');

	// An arrow from outside into a returned box but its end.
	$graph = ws_flow_returns_test_graph(3, array(ws_flow_returns_test_node('side', 'task', array('title' => 'Side'))),
		array(array('start', 'side', 'next'), array('side', 'check', 'done')));
	$problems = ws_flow_graph_check($graph);
	pg_assert_same(array('bad_return'), ws_flow_returns_test_codes($graph), 'an arrow from outside into a returned box');
	pg_assert_same('check', $problems[0]['node']);
}

function test_workspace_flow_returns_check_refuses_over_for_each()
{
	$nodes = array(
		ws_flow_returns_test_node('webhook_1', 'webhook', array('url' => 'https://example.com/list', 'method' => 'GET')),
		ws_flow_returns_test_node('for_each_1', 'for_each', array('list' => '{{node.webhook_1.body}}', 'path' => '')),
		ws_flow_returns_test_node('notify_1', 'notify', array('user_ids' => array(1), 'text' => 'Item')),
		ws_flow_returns_test_node('for_each_end_1', 'for_each_end', array('for_each' => 'for_each_1')),
	);

	// The loop sits between the task and the condition, so the arrow back
	// goes over all of it.
	$graph = ws_flow_graph_normalize(array(
		'nodes' => array_merge(array(
			ws_flow_returns_test_node('start', 'manual'),
			ws_flow_returns_test_node('work', 'task', array('title' => 'Call the customer')),
			ws_flow_returns_test_node('check', 'condition', array('rule' => array('type' => 'workday'))),
		), $nodes),
		'edges' => array(
			array('from' => 'start', 'to' => 'work', 'on' => 'next'),
			array('from' => 'work', 'to' => 'webhook_1', 'on' => 'done'),
			array('from' => 'webhook_1', 'to' => 'for_each_1', 'on' => 'done'),
			array('from' => 'for_each_1', 'to' => 'notify_1', 'on' => 'each'),
			array('from' => 'notify_1', 'to' => 'for_each_end_1', 'on' => 'always'),
			array('from' => 'for_each_end_1', 'to' => 'check', 'on' => 'done'),
			array('from' => 'check', 'to' => 'work', 'on' => 'no', 'back' => 2),
		),
	));

	pg_assert_same(array('bad_return'), ws_flow_returns_test_codes($graph), 'an arrow back over a For each loop');
	pg_assert_same(array('notify_1'), ws_flow_loops($graph)['for_each_1']['body'], 'the arrow back adds nothing to the body');
}

// The arrow's end does not wait for it in a single walk (the trial).
function test_workspace_flow_returns_plain_walk_ignores_arrow_back()
{
	$graph = ws_flow_returns_test_graph(3);

	pg_assert_same(array('ready' => array('work'), 'skipped' => array()), ws_flow_walk($graph, array('start' => array('status' => 'done', 'outcome' => 'next'))));
}

// While the arrow is taken the returned boxes run at the next pass and the
// box after them waits; once its count is spent the box's other arrows go on.
function test_workspace_flow_returns_walk_passes()
{
	$graph = ws_flow_returns_test_graph(2);
	$rows = array(ws_flow_returns_test_row('start', 0, 'done', 'next'));

	pg_assert_same(array('ready' => array(array('work', 0)), 'skipped' => array()), ws_flow_loop_walk($graph, $rows), 'pass 0 as before');

	$rows[] = ws_flow_returns_test_row('work', 0, 'done', 'done');
	$rows[] = ws_flow_returns_test_row('check', 0, 'done', 'no');
	pg_assert_same(array('ready' => array(array('work', 1)), 'skipped' => array()), ws_flow_loop_walk($graph, $rows), 'led back: the task again at pass 1, nothing after the condition');
	pg_assert_same('running', ws_flow_loop_run_state($graph, $rows));

	$rows[] = ws_flow_returns_test_row('work', 1, 'running');
	pg_assert_same(array('ready' => array(), 'skipped' => array()), ws_flow_loop_walk($graph, $rows), 'pass 1 on its way');

	$rows[3] = ws_flow_returns_test_row('work', 1, 'done', 'done');
	pg_assert_same(array('ready' => array(array('check', 1)), 'skipped' => array()), ws_flow_loop_walk($graph, $rows));

	$rows[] = ws_flow_returns_test_row('check', 1, 'done', 'no');
	pg_assert_same(array('ready' => array(array('work', 2)), 'skipped' => array()), ws_flow_loop_walk($graph, $rows), 'led back a second time');

	$rows[] = ws_flow_returns_test_row('work', 2, 'done', 'done');
	$rows[] = ws_flow_returns_test_row('check', 2, 'done', 'no');
	pg_assert_same(array('ready' => array(), 'skipped' => array(array('after', 0))), ws_flow_loop_walk($graph, $rows), 'count spent: the arrow is not taken, and the yes arrow is not either');

	$rows[] = ws_flow_returns_test_row('after', 0, 'skipped');
	pg_assert_same('done', ws_flow_loop_run_state($graph, $rows));
}

function test_workspace_flow_returns_walk_leaves_on_other_outcome()
{
	$graph = ws_flow_returns_test_graph(5);
	$rows = array(
		ws_flow_returns_test_row('start', 0, 'done', 'next'),
		ws_flow_returns_test_row('work', 0, 'done', 'done'),
		ws_flow_returns_test_row('check', 0, 'done', 'no'),
		ws_flow_returns_test_row('work', 1, 'done', 'done'),
		ws_flow_returns_test_row('check', 1, 'done', 'yes'),
	);

	pg_assert_same(array('ready' => array(array('after', 0)), 'skipped' => array()), ws_flow_loop_walk($graph, $rows), 'the box after the loop once, from the last pass');
}

// A returned box that fails at a later pass fails the run, and skips the
// rest of its pass and what comes after.
function test_workspace_flow_returns_walk_failure()
{
	$graph = ws_flow_returns_test_graph(3);
	$rows = array(
		ws_flow_returns_test_row('start', 0, 'done', 'next'),
		ws_flow_returns_test_row('work', 0, 'done', 'done'),
		ws_flow_returns_test_row('check', 0, 'done', 'no'),
		ws_flow_returns_test_row('work', 1, 'failed'),
	);

	pg_assert_same(array('ready' => array(), 'skipped' => array(array('check', 1), array('after', 0))), ws_flow_loop_walk($graph, $rows));

	$rows[] = ws_flow_returns_test_row('check', 1, 'skipped');
	$rows[] = ws_flow_returns_test_row('after', 0, 'skipped');
	pg_assert_same('failed', ws_flow_loop_run_state($graph, $rows));
}

// A box after the loop reads a returned box at its last pass; a returned
// box reads its own pass, or the pass before for a box not yet run in it.
function test_workspace_flow_returns_value_rows()
{
	$graph = ws_flow_returns_test_graph(3);
	$rows = array(
		ws_flow_returns_test_row('start', 0, 'done', 'next'),
		ws_flow_returns_test_row('work', 0, 'done', 'done', array('task_id' => 10)),
		ws_flow_returns_test_row('check', 0, 'done', 'no'),
		ws_flow_returns_test_row('work', 1, 'done', 'done', array('task_id' => 11)),
		ws_flow_returns_test_row('check', 1, 'done', 'no'),
		ws_flow_returns_test_row('work', 2, 'done', 'done', array('task_id' => 12)),
		ws_flow_returns_test_row('check', 2, 'done', 'yes'),
	);

	pg_assert_same('12', ws_step_node_values(ws_flow_return_value_rows($graph, 'after', $rows, 0))['work']['task_id'], 'after the loop: the last pass');
	pg_assert_same('11', ws_step_node_values(ws_flow_return_value_rows($graph, 'check', $rows, 1))['work']['task_id'], 'inside: its own pass');
	pg_assert_same('no', ws_step_node_values(ws_flow_return_value_rows($graph, 'work', array_slice($rows, 0, 6), 2))['check']['outcome'], 'inside, not yet run in this pass: the pass before');
}

// The run as a box tried again or skipped by hand leaves it: the box's row
// set to $state, the rows skipped behind it taken back at their own passes.
function ws_flow_returns_test_mended($graph, $rows, $node, $pass, $state)
{
	$gone = array();

	foreach (ws_flow_loop_skipped_behind($graph, $rows, $node, $pass) as $box) {
		$gone[$box[0] . '@' . $box[1]] = true;
	}

	$out = array();

	foreach ($rows as $row) {
		if (($row['node_id'] === $node) && ($row['pass'] === $pass)) {
			$out[] = ws_flow_returns_test_row($node, $pass, $state[0], $state[1]);
		} elseif (!isset($gone[$row['node_id'] . '@' . $row['pass']]) || ($row['status'] !== 'skipped')) {
			$out[] = $row;
		}
	}

	return $out;
}

// A box that failed on its second time round, tried again: the box after
// the arrow back waits for it and runs once the condition says yes.
function test_workspace_flow_returns_tried_again_at_a_later_pass()
{
	$graph = ws_flow_returns_test_graph(2);
	$rows = array(
		ws_flow_returns_test_row('start', 0, 'done', 'next'),
		ws_flow_returns_test_row('work', 0, 'done', 'done'),
		ws_flow_returns_test_row('check', 0, 'done', 'no'),
		ws_flow_returns_test_row('after', 0, 'skipped'),
		ws_flow_returns_test_row('work', 1, 'failed'),
		ws_flow_returns_test_row('check', 1, 'skipped'),
	);

	pg_assert_same(array(array('check', 1), array('after', 0)), ws_flow_loop_skipped_behind($graph, $rows, 'work', 1), 'each with its own pass');

	$again = ws_flow_returns_test_mended($graph, $rows, 'work', 1, array('ready', ''));
	pg_assert_same(array('ready' => array(), 'skipped' => array()), ws_flow_loop_walk($graph, $again), 'the box after the arrow back waits');
	pg_assert_same('running', ws_flow_loop_run_state($graph, $again));

	$again = ws_flow_returns_test_mended($graph, $rows, 'work', 1, array('done', 'done'));
	pg_assert_same(array('ready' => array(array('check', 1)), 'skipped' => array()), ws_flow_loop_walk($graph, $again));

	$yes = array_merge($again, array(ws_flow_returns_test_row('check', 1, 'done', 'yes')));
	pg_assert_same(array('ready' => array(array('after', 0)), 'skipped' => array()), ws_flow_loop_walk($graph, $yes), 'the box after the arrow back runs');
	pg_assert_same('running', ws_flow_loop_run_state($graph, $yes));

	$no = array_merge($again, array(ws_flow_returns_test_row('check', 1, 'done', 'no')));
	pg_assert_same(array('ready' => array(array('work', 2)), 'skipped' => array()), ws_flow_loop_walk($graph, $no), 'or the arrow leads back once more');

	// The box the arrow leaves failed itself.
	$rows[4] = ws_flow_returns_test_row('work', 1, 'done', 'done');
	$rows[5] = ws_flow_returns_test_row('check', 1, 'failed');
	pg_assert_same(array(array('after', 0)), ws_flow_loop_skipped_behind($graph, $rows, 'check', 1));
}

// Skipped by hand on its second time round: the condition still has the
// other branch's arrow, so it runs, and the box after the arrow back too.
function test_workspace_flow_returns_skipped_at_a_later_pass()
{
	$graph = ws_flow_returns_test_graph(2, array(
		ws_flow_returns_test_node('begin', 'task', array('title' => 'Open the case')),
		ws_flow_returns_test_node('side', 'task', array('title' => 'Write it down')),
	));
	$graph['edges'] = array(
		array('from' => 'start', 'to' => 'begin', 'on' => 'next'),
		array('from' => 'begin', 'to' => 'work', 'on' => 'done'),
		array('from' => 'begin', 'to' => 'side', 'on' => 'done'),
		array('from' => 'work', 'to' => 'check', 'on' => 'done'),
		array('from' => 'side', 'to' => 'check', 'on' => 'done'),
		array('from' => 'check', 'to' => 'after', 'on' => 'yes'),
		array('from' => 'check', 'to' => 'begin', 'on' => 'no', 'back' => 2),
	);
	$graph = ws_flow_graph_normalize($graph);
	pg_assert_same(array(), ws_flow_returns_test_codes($graph));

	$rows = array(ws_flow_returns_test_row('start', 0, 'done', 'next'));

	foreach (array('begin', 'work', 'side') as $box) {
		$rows[] = ws_flow_returns_test_row($box, 0, 'done', 'done');
	}

	$rows[] = ws_flow_returns_test_row('check', 0, 'done', 'no');
	$rows[] = ws_flow_returns_test_row('begin', 1, 'done', 'done');
	$rows[] = ws_flow_returns_test_row('work', 1, 'failed');
	$rows[] = ws_flow_returns_test_row('side', 1, 'done', 'done');
	$rows[] = ws_flow_returns_test_row('check', 1, 'skipped');
	$rows[] = ws_flow_returns_test_row('after', 0, 'skipped');
	pg_assert_same('failed', ws_flow_loop_run_state($graph, $rows));

	$skipped = ws_flow_returns_test_mended($graph, $rows, 'work', 1, array('skipped', ''));
	pg_assert_same(array('ready' => array(array('check', 1)), 'skipped' => array()), ws_flow_loop_walk($graph, $skipped));

	$skipped[] = ws_flow_returns_test_row('check', 1, 'done', 'yes');
	pg_assert_same(array('ready' => array(array('after', 0)), 'skipped' => array()), ws_flow_loop_walk($graph, $skipped));
}

// What stays: a failure at the first pass is read at pass 0 alone; a failed
// box the arrow's own box does not come after leaves the boxes after the
// arrow as they are; and a returned box behind the arrow's own box keeps
// its row of the first pass, which that pass is settled by.
function test_workspace_flow_returns_skipped_behind_leaves_the_rest()
{
	$graph = ws_flow_returns_test_graph(2);
	$rows = array(
		ws_flow_returns_test_row('start', 0, 'done', 'next'),
		ws_flow_returns_test_row('work', 0, 'failed'),
		ws_flow_returns_test_row('check', 0, 'skipped'),
		ws_flow_returns_test_row('after', 0, 'skipped'),
	);
	pg_assert_same(array(array('check', 0), array('after', 0)), ws_flow_loop_skipped_behind($graph, $rows, 'work', 0), 'the first pass');

	// note comes after the task and after the condition's yes, so it and last
	// are returned boxes though they follow the box the arrow leaves.
	$graph = ws_flow_returns_test_graph(2, array(
		ws_flow_returns_test_node('note', 'task', array('title' => 'Note it')),
		ws_flow_returns_test_node('last', 'task', array('title' => 'File it')),
	), array(array('work', 'note', 'done'), array('check', 'note', 'yes'), array('note', 'last', 'done')));
	pg_assert_same(array(), ws_flow_returns_test_codes($graph));

	$rows = array(
		ws_flow_returns_test_row('start', 0, 'done', 'next'),
		ws_flow_returns_test_row('work', 0, 'done', 'done'),
		ws_flow_returns_test_row('check', 0, 'done', 'no'),
		ws_flow_returns_test_row('note', 0, 'skipped'),
		ws_flow_returns_test_row('last', 0, 'skipped'),
		ws_flow_returns_test_row('after', 0, 'skipped'),
		ws_flow_returns_test_row('work', 1, 'failed'),
		ws_flow_returns_test_row('check', 1, 'skipped'),
		ws_flow_returns_test_row('note', 1, 'skipped'),
		ws_flow_returns_test_row('last', 1, 'skipped'),
	);
	$behind = ws_flow_loop_skipped_behind($graph, $rows, 'work', 1);
	sort($behind);
	pg_assert_same(array(array('after', 0), array('check', 1), array('last', 1), array('note', 1)), $behind, 'the first pass keeps its rows');

	// The condition chose the last way out; the note after it failed.
	$rows[6] = ws_flow_returns_test_row('work', 1, 'done', 'done');
	$rows[7] = ws_flow_returns_test_row('check', 1, 'done', 'no');
	$rows[8] = ws_flow_returns_test_row('note', 1, 'failed');
	pg_assert_same(array(array('last', 1)), ws_flow_loop_skipped_behind($graph, $rows, 'note', 1), 'a box skipped by the condition stays');
}

// Two arrows back in one flow: a box tried again under the first takes back
// the boxes of the second, skipped at their first pass, and what follows.
function test_workspace_flow_returns_tried_again_before_a_second_arrow()
{
	$graph = ws_flow_returns_test_graph(2, array(
		ws_flow_returns_test_node('check_2', 'condition', array('rule' => array('type' => 'workday'))),
		ws_flow_returns_test_node('finish', 'task', array('title' => 'Finish')),
	), array(array('after', 'check_2', 'done'), array('check_2', 'finish', 'yes'), array('check_2', 'after', 'no', 3)));
	pg_assert_same(array(), ws_flow_returns_test_codes($graph));

	$rows = array(
		ws_flow_returns_test_row('start', 0, 'done', 'next'),
		ws_flow_returns_test_row('work', 0, 'done', 'done'),
		ws_flow_returns_test_row('check', 0, 'done', 'no'),
		ws_flow_returns_test_row('work', 1, 'failed'),
		ws_flow_returns_test_row('check', 1, 'skipped'),
		ws_flow_returns_test_row('after', 0, 'skipped'),
		ws_flow_returns_test_row('check_2', 0, 'skipped'),
		ws_flow_returns_test_row('finish', 0, 'skipped'),
	);
	pg_assert_same(array(array('check', 1), array('after', 0), array('check_2', 0), array('finish', 0)), ws_flow_loop_skipped_behind($graph, $rows, 'work', 1));

	// A failure under the second arrow leaves the first one's boxes alone.
	$rows[3] = ws_flow_returns_test_row('work', 1, 'done', 'done');
	$rows[4] = ws_flow_returns_test_row('check', 1, 'done', 'yes');
	$rows[5] = ws_flow_returns_test_row('after', 0, 'done', 'done');
	$rows[6] = ws_flow_returns_test_row('check_2', 0, 'done', 'no');
	$rows[] = ws_flow_returns_test_row('after', 1, 'failed');
	$rows[] = ws_flow_returns_test_row('check_2', 1, 'skipped');
	pg_assert_same(array(array('check_2', 1), array('finish', 0)), ws_flow_loop_skipped_behind($graph, $rows, 'after', 1));
}
