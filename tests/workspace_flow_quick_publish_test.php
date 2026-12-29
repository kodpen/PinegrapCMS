<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The quick setup's Summary and publishing are one question with one answer:
 * what the dry check marks (ws_flow_quick_problems()) is what the publish
 * check (ws_flow_publish_check()) refuses, for every ready setup as it is
 * shipped and with each of its fields left empty. The real checks run on
 * stand-ins for what they read from the database (rights, channels, people).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/workspace_flow_quick_test.php');

// Copies of the checks in a namespace of their own, where the stand-ins take
// the place of the functions that read the database.
function workspace_flow_quick_publish_test_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$steps = pg_test_function_source('ws_step_check');
	$own = '';

	// The boxes that check themselves with a query of their own pass here
	// once their settings are there: the draft's problems speak for those.
	preg_match_all('/return (ws_step_\w+_check)\(/', $steps, $checks);

	foreach (array_unique($checks[1]) as $function) {
		$own .= 'function ' . $function . '() { return array("ok" => true, "error" => "", "action" => null); }' . "\n";
	}

	$own .= '
		function ws_flows_ready() { return true; }
		function ws_enabled() { return true; }
		function ws_flow_converted($id) { return false; }
		function ws_flow_share_manager($viewer, $flow) { return (int) $flow["owner_id"] === (int) $viewer["id"]; }
		function ws_flow_list_problems($problems) { return $problems; }
		function ws_flow_no_order_refusal($viewer) { return ""; }
		function ws_events_catalog() { return array_fill_keys(\ws_flow_quick_test_events(), array("right" => "member", "filter" => "")); }
		function ws_scheduled_chains_ready() { return true; }
		function ws_scheduled_people($ids) { return array_values(array_filter(array_map("intval", (array) $ids))); }
		function ws_can_assign_to($viewer, $people) { return true; }
		function ws_channel($id) { return in_array((int) $id, array(7, 8), true) ? array("id" => (int) $id, "kind" => "public", "archived_at" => 0) : null; }
		function ws_can_read_channel($viewer, $channel) { return $channel["id"] === 7; }
		function ws_can_post_channel($viewer, $channel) { return $channel["id"] === 7; }
		function ws_approval_input($viewer, $channel, $data) { return array("ok" => true, "error" => "") + $data; }
		function ws_change_allowed($viewer, $type, $id = 0) { return true; }
		function ws_scheduled_change_gone($viewer, $type, $id, $allowed) { return false; }
		function ws_task_create_check($viewer, $data) { return array("ok" => true, "error" => ""); }
	';

	eval('namespace PgQuickPublish;' . $own . implode("\n", pg_test_functions_followed(array('ws_step_check', 'ws_flow_publish_check', 'ws_flow_quick_problems', 'ws_flow_anchor_check', 'ws_scheduled_rule_input', 'ws_scheduled_action_input'), $own)));
}

function workspace_flow_quick_publish_test_viewer()
{
	return array('id' => 5, 'role' => 0, 'member' => true);
}

// Both answers for the same choices: the Summary's problems, and what
// publishing the flow they make says. Whoever asks many times hands over the
// catalogue, which takes far longer to put together than the answers do.
function workspace_flow_quick_publish_test_ask($choices, $catalogue = null)
{
	workspace_flow_quick_publish_test_load();

	$catalogue = $catalogue ?? ws_flow_quick_test_catalogue();
	$viewer = workspace_flow_quick_publish_test_viewer();
	$built = ws_flow_quick_graph($catalogue, $choices);

	return array(
		'built'   => $built,
		'summary' => PgQuickPublish\ws_flow_quick_problems($viewer, $catalogue, $choices),
		'publish' => $built['ok'] ? PgQuickPublish\ws_flow_publish_check($viewer, array('id' => 12, 'owner_id' => 5, 'channel_id' => (int) ($choices['channel_id'] ?? 0),
			'status' => 'draft', 'draft' => json_encode($built['graph']), 'draft_rev' => 1)) : null,
	);
}

// The same settings with one of them empty, for each that holds something,
// a list's or a map's own ones too.
function workspace_flow_quick_publish_test_emptied($config)
{
	$out = array();

	foreach ($config as $key => $value) {
		$out[(string) $key] = array($key => is_array($value) ? array() : '') + $config;

		if (is_array($value)) {
			foreach (workspace_flow_quick_publish_test_emptied($value) as $inner => $emptied) {
				$out[$key . '.' . $inner] = array($key => $emptied) + $config;
			}
		}
	}

	return $out;
}

function workspace_flow_quick_publish_test_choices($recipe, $fit)
{
	return array('start' => ($fit === 'record') ? 'event:order.created' : $fit, 'config' => $recipe['config'],
		'only_when' => array_map(function ($row) {
			return array('value' => ($row['value'] !== '') ? $row['value'] : '1000') + $row;
		}, $recipe['only_when']), 'steps' => $recipe['steps']);
}

// What a person would choose for the fields a recipe leaves to them: a
// channel, and the first choice of a change's field.
function workspace_flow_quick_publish_test_filled($step)
{
	if (array_key_exists('channel_id', $step['config'] ?? array()) && empty($step['config']['channel_id'])) {
		$step['config']['channel_id'] = 7;
	}

	if ($step['kind'] === 'change') {
		$fields = ws_change_types()[$step['config']['record']]['fields'];

		foreach ($step['config']['fields'] as $name => $value) {
			if (($value === '') && ($fields[$name][0] === 'enum')) {
				$step['config']['fields'][$name] = $fields[$name][1][0];
			}
		}
	}

	return $step;
}

function workspace_flow_quick_publish_test_recipe($key)
{
	return array_column(ws_flow_quick_test_catalogue()['recipes'], null, 'key')[$key];
}

function test_workspace_flow_quick_publish_every_recipe_and_empty_field()
{
	$asked = 0;
	$refused = 0;
	$catalogue = ws_flow_quick_test_catalogue();

	foreach ($catalogue['recipes'] as $recipe) {
		$choices = workspace_flow_quick_publish_test_choices($recipe, $recipe['fits'][0]);
		$tries = array('as shipped' => $choices);
		// Each field is left empty with all the others filled, so no other
		// lack hides it.
		$choices['steps'] = array_map('workspace_flow_quick_publish_test_filled', $choices['steps']);
		$tries['filled'] = $choices;

		foreach (workspace_flow_quick_publish_test_emptied($recipe['config']) as $name => $config) {
			$tries['start ' . $name] = array('config' => $config) + $choices;
		}

		foreach ($choices['steps'] as $at => $step) {
			foreach (workspace_flow_quick_publish_test_emptied($step['config'] ?? array()) as $name => $config) {
				$changed = $choices;
				$changed['steps'][$at]['config'] = $config;
				$tries['step ' . ($at + 1) . ' ' . $name] = $changed;
			}
		}

		foreach ($tries as $name => $try) {
			$both = workspace_flow_quick_publish_test_ask($try, $catalogue);
			$label = $recipe['key'] . ', ' . $name;
			$asked++;

			pg_assert_true($both['summary']['ok'], $label . ': the choices are taken');
			pg_assert_same($both['publish']['ok'], empty($both['summary']['problems']), $label . ': ready exactly when it can start');

			if (!$both['publish']['ok']) {
				$refused++;
				$said = array_filter(array_column($both['summary']['problems'], 'text'), function ($text) use ($both) {
					return strpos($both['publish']['error'], $text) !== false;
				});
				pg_assert_true(!empty($said), $label . ': what publishing says is among the marks');
			}
		}
	}

	pg_assert_true(($asked > 60) && ($refused > 10) && ($refused < $asked), 'both answers were met: ' . $refused . ' of ' . $asked);
}

// A notify step with nobody chosen is marked with its box id, a filled one
// not; a refused set of choices is refused as the setup refuses it.
function test_workspace_flow_quick_publish_step_with_nobody_chosen()
{
	$checked = workspace_flow_quick_publish_test_ask(array('start' => 'manual', 'steps' => array(
		array('kind' => 'notify', 'id' => 'tell', 'config' => array('text' => 'Hello')),
		array('kind' => 'notify', 'config' => array('user_ids' => array(5), 'text' => 'Done')),
	)));

	pg_assert_true($checked['summary']['ok']);
	pg_assert_same(array('tell'), array_values(array_unique(array_column($checked['summary']['problems'], 'node'))), 'only the step with nobody chosen');
	pg_assert_same('bad_config', $checked['summary']['problems'][0]['code']);
	pg_assert_contains('needs the people to tell', $checked['summary']['problems'][0]['text']);
	pg_assert_same(count(ws_flow_problems($checked['built']['graph'])), count($checked['summary']['problems']), 'the problems the save reports');

	$filled = workspace_flow_quick_publish_test_ask(array('start' => 'manual', 'steps' => array(array('kind' => 'notify', 'config' => array('user_ids' => array(5), 'text' => 'Done')))));

	pg_assert_same(array(), $filled['summary']['problems']);

	$refused = workspace_flow_quick_publish_test_ask(array('start' => 'manual', 'steps' => array()))['summary'];

	pg_assert_false($refused['ok']);
	pg_assert_same('steps', $refused['field']);
	pg_assert_same(array(), $refused['problems']);
}

// Every step that lacks something is marked at once, each under its own box.
function test_workspace_flow_quick_publish_missing_status_is_marked()
{
	$recipe = workspace_flow_quick_publish_test_recipe('approve_order');
	$choices = workspace_flow_quick_publish_test_choices($recipe, 'event:order.created');
	$nodes = function ($choices) {
		return array_column(workspace_flow_quick_publish_test_ask($choices)['summary']['problems'], 'node');
	};

	pg_assert_same(array('step1', 'step2'), $nodes($choices), 'the channel and the status');

	$choices['steps'][0]['config']['channel_id'] = 7;
	$marked = workspace_flow_quick_publish_test_ask($choices)['summary']['problems'];

	pg_assert_same(array('step2'), array_column($marked, 'node'), 'the status alone');
	pg_assert_contains('choose a value', $marked[0]['text']);

	$choices['steps'][1]['config']['fields']['status'] = 'complete';
	pg_assert_same(array(), $nodes($choices), 'nothing left');

	// What only the person's rights refuse is marked too: a channel they may
	// not write in, and a home channel they do not read, a mark of no step.
	$choices['steps'][0]['config']['channel_id'] = 9;
	pg_assert_same(array('step1'), $nodes($choices));

	$choices['steps'][0]['config']['channel_id'] = 7;
	pg_assert_same(array(''), $nodes(array('channel_id' => 8) + $choices));
	pg_assert_same(array(), $nodes(array('channel_id' => 7) + $choices));
}

// "Big" is asked: the order's total, with no amount of its own.
function test_workspace_flow_quick_publish_big_order_asks_how_big()
{
	$recipe = workspace_flow_quick_publish_test_recipe('approve_order');

	pg_assert_same(array(array('field' => 'record.total', 'op' => 'gte', 'value' => '')), $recipe['only_when']);

	$built = ws_flow_quick_graph(ws_flow_quick_test_catalogue(), workspace_flow_quick_publish_test_choices($recipe, 'event:order.created'));
	$rule = ws_flow_quick_test_node($built['graph'], 'only_when1')['config']['rule'];

	pg_assert_same(array('{{node.read.total}}', 'gte', '1000'), array($rule['ref'], $rule['op'], (string) $rule['value']));
	pg_assert_true(in_array('only_when1>step1:yes', ws_flow_quick_test_edges($built['graph']), true), 'only a big order is asked about');
	pg_assert_true(ws_flow_condition_value_holds($rule, array('read' => array('total' => '1000.00')))['holds']);
	pg_assert_false(ws_flow_condition_value_holds($rule, array('read' => array('total' => '999.99')))['holds']);
}

// A change's choice with nothing chosen shows so, first in its list; one
// chosen shows no such line.
function test_workspace_flow_quick_publish_status_list_says_nothing_is_chosen()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$from = strpos($source, '    function changeInput(meta, value, onChange) {');
	$code = substr($source, $from, strpos($source, "\n    }\n", $from) + 7 - $from);
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgchange') . '.js';
	file_put_contents($file, "var state = { edit: true };\nvar t = function (key) { return key; };\n"
		. "var K = { select: function (options, value) { return { options: options, value: value, addEventListener: function () {} }; } };\n"
		. $code . "\nvar meta = { kind: 'enum', values: ['incomplete', 'complete'], labels: { incomplete: 'Incomplete' } };\n"
		. "process.stdout.write(JSON.stringify(['', 'complete', 'gone'].map(function (value) { return changeInput(meta, value, function () {}).options.map(function (item) { return item.join(':'); }); })));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	pg_assert_same(array(
		array(':fl_cond_value_pick', 'incomplete:Incomplete', 'complete:complete'),
		array('incomplete:Incomplete', 'complete:complete'),
		array('gone:gone', 'incomplete:Incomplete', 'complete:complete'),
	), json_decode(implode("\n", $out), true));
}
