<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the switch "Publish without asking" of the "Write a post" box in
 * a draft an assistant or a connection writes (ws_step_post_box_switch_kept()):
 * a new flow, a changed one, one sent whole, a version brought back, a
 * template and a draft card opened. The switch stays as a person left it.
 * Nothing here reads the database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A flow with the box, its switch as given (null: no such box).
function workspace_flow_post_switch_graph($publish, $id = 'p')
{
	$nodes = array(array('id' => 's', 'kind' => 'manual', 'x' => 0, 'y' => 0));

	if ($publish !== null) {
		$nodes[] = array('id' => $id, 'kind' => 'write_post', 'label' => 'News', 'x' => 300, 'y' => 0, 'config' => array('home' => 12, 'prompt' => 'News', 'publish' => $publish));
	}

	return ws_flow_graph_normalize(array('nodes' => $nodes, 'edges' => array()));
}

function workspace_flow_post_switch_of($graph, $id = 'p')
{
	return array_column($graph['nodes'], 'config', 'id')[$id]['publish'];
}

function workspace_flow_post_switch_patch($before, $changes, $person = false)
{
	return ws_flow_patch_apply($before, $changes, ws_flow_ai_setting_keys(ws_flow_kind_catalogue()), $person);
}

function test_workspace_flow_post_switch_kept_as_it_was()
{
	$cases = array(
		// before, sent, kept, told
		array(null, true, false, array('p')),
		array(null, false, false, array()),
		array(false, true, false, array('p')),
		array(true, false, true, array('p')),
		array(true, true, true, array()),
	);

	foreach ($cases as $n => $case) {
		$kept = ws_step_post_box_switch_kept(workspace_flow_post_switch_graph($case[1]), workspace_flow_post_switch_graph($case[0]));
		pg_assert_same($case[2], workspace_flow_post_switch_of($kept['graph']), 'case ' . $n);
		pg_assert_same($case[3], $kept['kept'], 'case ' . $n . ' told');
	}

	// A new flow has no draft before it.
	$new = ws_step_post_box_switch_kept(workspace_flow_post_switch_graph(true), null);
	pg_assert_false(workspace_flow_post_switch_of($new['graph']));

	// The switch of one box is not another's, nor of a box of another kind.
	$other = ws_step_post_box_switch_kept(workspace_flow_post_switch_graph(true, 'q'), workspace_flow_post_switch_graph(true));
	pg_assert_false(workspace_flow_post_switch_of($other['graph'], 'q'));

	// Read as the save reads it, whatever the shape it was sent in.
	$raw = ws_step_post_box_switch_kept(array('nodes' => array(array('id' => 'p', 'kind' => ' write_post ', 'config' => array('publish' => '1')))), null);

	foreach (ws_flow_graph_normalize($raw['graph'])['nodes'] as $node) {
		pg_assert_true(empty($node['config']['publish']));
	}
}

function test_workspace_flow_post_switch_in_a_patch()
{
	$add = workspace_flow_post_switch_patch(workspace_flow_post_switch_graph(null), array(
		array('op' => 'add', 'id' => 'p', 'kind' => 'write_post', 'settings' => array('prompt' => 'News', 'publish' => true)),
	));
	pg_assert_true($add['ok'], $add['error']);
	pg_assert_false(workspace_flow_post_switch_of($add['graph']));
	pg_assert_false(array_key_exists('publish', $add['ops'][0]['settings']), 'the card opened later has no switch to turn on');
	pg_assert_same(array('p'), $add['kept']);

	$set = workspace_flow_post_switch_patch(workspace_flow_post_switch_graph(false), array(
		array('op' => 'set', 'id' => 'p', 'settings' => array('prompt' => 'Other', 'publish' => 1)),
	));
	pg_assert_false(workspace_flow_post_switch_of($set['graph']));
	pg_assert_same(array('prompt' => 'Other'), $set['ops'][0]['settings']);

	// A person's switch stays on through a change of something else.
	$on = workspace_flow_post_switch_patch(workspace_flow_post_switch_graph(true), array(
		array('op' => 'set', 'id' => 'p', 'settings' => array('prompt' => 'Other', 'publish' => false)),
	));
	pg_assert_true(workspace_flow_post_switch_of($on['graph']));
	pg_assert_same(array('p'), $on['kept']);

	$same = workspace_flow_post_switch_patch(workspace_flow_post_switch_graph(true), array(
		array('op' => 'set', 'id' => 'p', 'settings' => array('prompt' => 'Other', 'publish' => true)),
	));
	pg_assert_same(array(), $same['kept'], 'nothing was asked of the switch');

	// Taken out and added again under its id it is a new box.
	$again = workspace_flow_post_switch_patch(workspace_flow_post_switch_graph(true), array(
		array('op' => 'remove', 'id' => 'p'),
		array('op' => 'add', 'id' => 'p', 'kind' => 'write_post', 'settings' => array('home' => 40, 'prompt' => 'X', 'publish' => true)),
	));
	pg_assert_false(workspace_flow_post_switch_of($again['graph']));

	// Nothing but the switch is no change, and is said.
	$only = workspace_flow_post_switch_patch(workspace_flow_post_switch_graph(false), array(array('op' => 'set', 'id' => 'p', 'settings' => array('publish' => true))));
	pg_assert_false($only['ok']);
	pg_assert_contains('only a person', $only['error']);

	// The person's own device session is a person.
	$person = workspace_flow_post_switch_patch(workspace_flow_post_switch_graph(false), array(array('op' => 'set', 'id' => 'p', 'settings' => array('publish' => true))), true);
	pg_assert_true($person['ok'] && workspace_flow_post_switch_of($person['graph']));
}

// The switch of an assistant's box that lets words from outside reach visitors
// is a person's in the same way.
function test_workspace_flow_post_switch_of_an_assistants_box()
{
	$graph = function ($on, $kind = 'assist') {
		return ws_flow_graph_normalize(array('nodes' => array(array('id' => 's', 'kind' => 'manual', 'x' => 0, 'y' => 0),
			array('id' => 'a', 'kind' => $kind, 'label' => 'Renew', 'x' => 300, 'y' => 0, 'config' => array('assistant' => 'ai', 'instruction' => 'Renew it', 'outside_texts' => $on))), 'edges' => array()));
	};
	$of = function ($graph) {
		return array_column($graph['nodes'], 'config', 'id')['a']['outside_texts'];
	};

	foreach (array(array(null, true, false, array('a')), array(false, true, false, array('a')), array(true, false, true, array('a')), array(true, true, true, array()), array(null, false, false, array())) as $n => $case) {
		$kept = ws_step_post_box_switch_kept($graph($case[1]), ($case[0] === null) ? null : $graph($case[0]));
		pg_assert_same($case[2], $of($kept['graph']), 'case ' . $n);
		pg_assert_same($case[3], $kept['kept'], 'case ' . $n . ' told');
	}

	$warnings = ws_step_post_box_switch_warnings($graph(false), array('a'));
	pg_assert_same(1, count($warnings));
	pg_assert_contains('Permissions tab', $warnings[0]['text']);

	$set = workspace_flow_post_switch_patch($graph(false), array(array('op' => 'set', 'id' => 'a', 'settings' => array('instruction' => 'Other', 'outside_texts' => true))));
	pg_assert_false($of($set['graph']));
	pg_assert_same(array('instruction' => 'Other'), $set['ops'][0]['settings'], 'the card opened later has no switch to turn on');
	pg_assert_same(array('a'), $set['kept']);
	pg_assert_true($of(workspace_flow_post_switch_patch($graph(true), array(array('op' => 'set', 'id' => 'a', 'settings' => array('outside_texts' => false, 'instruction' => 'Other'))))['graph']), 'a person\'s switch stays on');
	pg_assert_true($of(workspace_flow_post_switch_patch($graph(false), array(array('op' => 'set', 'id' => 'a', 'settings' => array('outside_texts' => true))), true)['graph']), 'a person\'s own session turns it');
	pg_assert_false($of(workspace_flow_post_switch_patch($graph(null, 'manual'), array(array('op' => 'remove', 'id' => 'a'),
		array('op' => 'add', 'id' => 'a', 'kind' => 'assist', 'settings' => array('instruction' => 'X', 'outside_texts' => '1'))))['graph']), 'a new box');
}

function test_workspace_flow_post_switch_in_a_new_flow()
{
	$made = ws_flow_ai_graph(array(
		'boxes'  => array(array('id' => 's', 'kind' => 'manual'), array('id' => 'p', 'kind' => 'write_post', 'settings' => array('prompt' => 'News', 'publish' => true))),
		'arrows' => array(array('from' => 's', 'to' => 'p')),
	), ws_flow_ai_setting_keys(ws_flow_kind_catalogue()));

	pg_assert_true($made['ok'], (string) $made['error']);
	pg_assert_false(workspace_flow_post_switch_of($made['graph']), 'propose_flow');
}

// The person reads that the post is a draft and where the switch is, or that
// a box they switched on still publishes.
function test_workspace_flow_post_switch_notes()
{
	$off = ws_step_post_box_draft_notes(workspace_flow_post_switch_graph(false));
	pg_assert_same(1, count($off));
	pg_assert_contains('draft', $off[0]);
	pg_assert_contains('Publish without asking', $off[0]);
	pg_assert_contains('News', $off[0]);

	$on = ws_step_post_box_draft_notes(workspace_flow_post_switch_graph(true));
	pg_assert_contains('at once', $on[0]);

	pg_assert_same(array(), ws_step_post_box_draft_notes(workspace_flow_post_switch_graph(null)));
	pg_assert_same(array(), ws_step_post_box_draft_notes(workspace_flow_post_switch_graph(false), array('s')), 'a change that leaves the box alone says nothing of it');
}

// Every road an assistant or a connection writes a draft by.
function test_workspace_flow_post_switch_on_every_road()
{
	foreach (array('ws_flow_draft_proposal_row', 'ws_flow_draft_opened', 'ws_flow_ai_graph', 'ws_api_flows_create', 'ws_api_flows_update', 'ws_flow_version_restore_check') as $function) {
		pg_assert_contains('ws_step_post_box_switch_kept(', pg_test_function_source($function), $function);
	}

	// The callers of a patch: only a person's own session may pass more.
	pg_assert_contains('ws_api_flow_by_person()', pg_test_function_source('ws_api_flow_patch_made'));

	foreach (array('ws_flow_ai_propose', 'ws_flow_draft_card_source', 'ws_flow_draft_patch_open') as $function) {
		pg_assert_false((bool) preg_match('/ws_flow_patch_apply\(.*, true\)/', pg_test_function_source($function)), $function);
	}

	pg_assert_contains("'assistant' => !ws_api_flow_by_person()", pg_test_function_source('ws_api_flow_versions_restore'));
	pg_assert_contains('ws_api_device_writes_as_person(', pg_test_function_source('ws_api_flow_by_person'), 'an application key and an OAuth connection are no person');
}
