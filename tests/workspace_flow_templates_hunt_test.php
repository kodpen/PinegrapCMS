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

// Every built-in template, with the assistant ones: each box but a pure one
// has an arrow in, each arrow joins two boxes there, each value a box reads
// of another comes from a box before it, and its motion grows an arrow
// only once both its boxes are in.
function test_workspace_flow_templates_hunt_every_graph_is_whole()
{
	require_once(__DIR__ . '/workspace_flow_templates_test.php');
	require_once(__DIR__ . '/workspace_flow_assist_ready_test.php');

	$kinds = ws_flow_kinds();
	$seen = 0;

	foreach (array(0, 3) as $channel) {
		$fill = ws_flow_templates_test_fill(array('channel' => $channel, 'recap_ai' => true, 'assist' => ws_flow_assist_ready_test_assist()));

		foreach (ws_flow_templates($fill) as $template) {
			$graph = $template['graph'];
			$kind_of = array_column($graph['nodes'], 'kind', 'id');
			$parents = array();
			$seen++;

			foreach ($graph['edges'] as $edge) {
				pg_assert_true(isset($kind_of[$edge['from']], $kind_of[$edge['to']]), $template['key'] . ': arrow ' . $edge['from'] . '>' . $edge['to']);
				$parents[$edge['to']][] = $edge['from'];
			}

			foreach (array_slice($graph['nodes'], 1) as $node) {
				pg_assert_true(!empty($kinds[$node['kind']]['pure']) || !empty($parents[$node['id']]), $template['key'] . ': an arrow into ' . $node['id']);
			}

			foreach (ws_flow_template_threads($graph) as $thread) {
				if (!empty($kinds[$kind_of[$thread['from']]]['pure']) || !empty($kinds[$kind_of[$thread['to']]]['pure'])) {
					continue;
				}

				$before = array();
				$queue = $parents[$thread['to']] ?? array();

				while ($queue) {
					$id = array_shift($queue);

					if (!isset($before[$id])) {
						$before[$id] = true;
						$queue = array_merge($queue, $parents[$id] ?? array());
					}
				}

				pg_assert_true(isset($before[$thread['from']]), $template['key'] . ': ' . $thread['to'] . ' reads ' . $thread['from'] . ' after it');
			}

			pg_assert_same(count(ws_flow_template_threads($graph)), $template['threads'], $template['key'] . ' threads');
			$in = array();

			foreach ($template['motion']['boxes'] as $box) {
				$in[$box['id']] = $box['at'] + $box['ms'];
			}

			foreach ($template['motion']['arrows'] as $arrow) {
				$edge = $graph['edges'][$arrow['edge']];
				pg_assert_true($arrow['at'] >= max($in[$edge['from']], $in[$edge['to']]), $template['key'] . ': arrow after its boxes');
			}
		}
	}

	pg_assert_true($seen > 60, 'the templates of both fills, the assistant ones too');
}
