<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a read of the quick setup's server side found
 * (includes/workspace/flow_quick.php): what the dialog lets a person choose
 * is what the save takes, and what it never sends is refused, not changed.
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

function ws_flow_quick_hunt_test_catalogue()
{
	return ws_flow_quick_catalogue(array(
		'me'     => 5,
		'events' => array('order.created' => array('label' => 'New order', 'when' => 'When a new order is placed', 'record' => 'order')),
		'starts' => array('manual'),
		'kinds'  => null,
	));
}

function ws_flow_quick_hunt_test_refusal($choices)
{
	$built = ws_flow_quick_graph(ws_flow_quick_hunt_test_catalogue(), $choices);

	return $built['ok'] ? 'ok' : $built['field'] . ': ' . $built['error'];
}

// A condition with no steps of its own at the third level holds nothing
// deeper: the Summary offers that move (pure.moves()), so the save takes it.
function test_workspace_flow_quick_hunt_empty_condition_at_the_deepest_level()
{
	$post = array('kind' => 'post', 'config' => array('channel_id' => 3, 'body' => 'x'));
	$third = array('kind' => 'condition', 'config' => array());
	$steps = array(array('kind' => 'condition', 'steps' => array(array('kind' => 'condition', 'steps' => array($third)))), $post);

	pg_assert_same('ok', ws_flow_quick_hunt_test_refusal(array('start' => 'manual', 'steps' => $steps)));

	// A step held at the fourth level is still refused.
	$third['steps'] = array($post);
	pg_assert_same('steps: Steps may be held at most 3 deep.', ws_flow_quick_hunt_test_refusal(array('start' => 'manual',
		'steps' => array(array('kind' => 'condition', 'steps' => array(array('kind' => 'condition', 'steps' => array($third))))))));
}

// "Only when" takes the comparisons of the value's type, as the dialog
// offers them, and a value to compare with but for empty and not empty; a
// comparison it does not know is refused, never saved as "equals".
function test_workspace_flow_quick_hunt_only_when_comparison()
{
	$post = array('kind' => 'post', 'config' => array('channel_id' => 3, 'body' => 'x'));
	$when = function ($field, $op, $value) use ($post) {
		return array('start' => 'event:order.created', 'only_when' => array(array('field' => $field, 'op' => $op, 'value' => $value)), 'steps' => array($post));
	};
	$wrong = 'only_when: Choose a comparison of the value\'s type for each condition.';

	pg_assert_same($wrong, ws_flow_quick_hunt_test_refusal($when('record.total', 'bogus', '5')));
	pg_assert_same($wrong, ws_flow_quick_hunt_test_refusal($when('record.total', 'contains', '5')));
	pg_assert_same($wrong, ws_flow_quick_hunt_test_refusal($when('record.status', 'gt', '5')));
	pg_assert_same($wrong, ws_flow_quick_hunt_test_refusal($when('record.status', array('eq'), '5')));
	pg_assert_same('only_when: Give each condition a value to compare with.', ws_flow_quick_hunt_test_refusal($when('record.status', 'eq', '  ')));
	pg_assert_same('only_when: Give each condition a value to compare with.', ws_flow_quick_hunt_test_refusal($when('record.status', 'eq', array('x'))));

	pg_assert_same('ok', ws_flow_quick_hunt_test_refusal($when('record.total', 'gte', '1.000,00')));
	pg_assert_same('ok', ws_flow_quick_hunt_test_refusal($when('record.status', 'contains', 'paid')));

	// Empty and not empty compare with nothing: a value sent with them is dropped.
	$built = ws_flow_quick_graph(ws_flow_quick_hunt_test_catalogue(), $when('record.total', 'empty', 'left over'));
	pg_assert_same(array('type' => 'value', 'ref' => '{{node.read.total}}', 'op' => 'empty', 'value' => ''), $built['graph']['nodes'][2]['config']['rule']);
}

// The ids the setup gives its own boxes (only_when<n>, loop_end<n>) are not
// kept from a sent step: the Summary lays a problem of loop_end<n> under the
// n-th loop and one of only_when<n> under the start.
function test_workspace_flow_quick_hunt_own_ids_not_taken()
{
	$post = array('kind' => 'post', 'config' => array('channel_id' => 3, 'body' => 'x'));
	$built = ws_flow_quick_graph(ws_flow_quick_hunt_test_catalogue(), array('start' => 'manual', 'steps' => array(
		array('kind' => 'for_each', 'id' => 'loop_end1', 'steps' => array($post + array('id' => 'only_when1'))),
		array('kind' => 'post', 'id' => 'my_post', 'config' => $post['config']),
	)));

	pg_assert_same(array('start', 'step1', 'step2', 'loop_end1', 'my_post'), array_column($built['graph']['nodes'], 'id'));
}
