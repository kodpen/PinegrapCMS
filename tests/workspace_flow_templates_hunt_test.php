<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found reading the flow templates
 * (includes/workspace/flow_templates.php): a scheduled action drawn as a
 * flow whose follow-up on skipped reads what the action said.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

// A scheduled action with its conditions and one follow-up on skipped that
// says why ({{result}}).
function ws_flow_templates_hunt_test_skipped($conditions)
{
	$rules = array(array('type' => 'at', 'date' => '2026-12-20', 'time' => '09:00', 'repeat' => 'daily'));

	foreach (array_slice(array('forms_new', 'orders_new', 'tasks_open'), 0, $conditions) as $metric) {
		$rules[] = array('type' => 'metric', 'metric' => $metric, 'param' => 0, 'op' => 'gt', 'value' => '0');
	}

	return array('name' => 'Check', 'rules' => $rules,
		'action' => array('type' => 'notify', 'user_ids' => array(5), 'text' => 'Ran'),
		'follow' => array(array('on' => 'skipped', 'do' => array('type' => 'notify', 'user_ids' => array(5), 'text' => 'Not today: {{result}}'))));
}

// On skipped the step box never ran: what the action said is the sentence
// of the condition that did not hold, which comes before the follow-up, so
// the drawn flow passes the check and can be converted.
function test_workspace_flow_templates_hunt_skipped_reads_the_condition()
{
	$made = ws_flow_graph_from_scheduled(ws_flow_templates_hunt_test_skipped(1), array(), 3);
	$graph = $made['graph'];
	$by_id = array_column($graph['nodes'], null, 'id');

	pg_assert_same(array(), array_column(ws_flow_graph_check($graph), 'text'), 'one condition: the flow passes the check');
	pg_assert_same('Not today: {{node.if1.text}}', $by_id['then1']['config']['text'], 'the follow-up reads the condition');

	$made = ws_flow_graph_from_scheduled(ws_flow_templates_hunt_test_skipped(2), array(), 3);
	$graph = $made['graph'];
	$by_id = array_column($graph['nodes'], null, 'id');
	$edges = array_map(function ($edge) { return $edge['from'] . '>' . $edge['to'] . ':' . $edge['on']; }, $graph['edges']);

	pg_assert_same(array(), array_column(ws_flow_graph_check($graph), 'text'), 'two conditions: the flow passes the check');
	pg_assert_same('Not today: {{node.if1.text}}', $by_id['then1']['config']['text'], 'the first condition\'s follow-up reads it');
	pg_assert_same('Not today: {{node.if2.text}}', $by_id['then2']['config']['text'], 'the second condition\'s follow-up reads it');
	pg_assert_true(in_array('if1>then1:no', $edges, true) && in_array('if2>then2:no', $edges, true), 'each on its own no arrow');

	// Without {{result}} one box still takes every no arrow.
	$data = ws_flow_templates_hunt_test_skipped(2);
	$data['follow'][0]['do']['text'] = 'Not today.';
	$graph = ws_flow_graph_from_scheduled($data, array(), 3)['graph'];
	$edges = array_map(function ($edge) { return $edge['from'] . '>' . $edge['to'] . ':' . $edge['on']; }, $graph['edges']);

	pg_assert_same(5, count($graph['nodes']), 'start, two conditions, the step and one follow-up');
	pg_assert_true(in_array('if1>then1:no', $edges, true) && in_array('if2>then1:no', $edges, true), 'one follow-up on both no arrows');
}
