<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A drafted flow's start is checked as Publish checks it: an event the site
 * does not have, one of a part that is switched off and one whose records
 * the person may not see are refused before the draft is made, with the
 * nearest events by name (ws_flow_draft_start_problems()). The real checks
 * run on stand-ins for what they read from the database.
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

$workspace_flow_draft_start_file = PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_start.php';

if (is_file($workspace_flow_draft_start_file)) {
	require_once($workspace_flow_draft_start_file);
}

// The events of the site under test; PgDraftStart\events() swaps them.
function workspace_flow_draft_start_test_events($shop = true)
{
	$line = function ($right, $filter = '') {
		return array('label' => 'x', 'when' => 'x', 'record' => 'x', 'right' => $right, 'filter' => $filter);
	};

	return ($shop ? array(
		'order.created'              => $line('ecommerce'),
		'order.status_changed'       => $line('ecommerce', 'status'),
		'order.shipped'              => $line('ecommerce'),
		'marketplace.order.imported' => $line('ecommerce'),
	) : array()) + array(
		'customer.created'       => $line('contacts'),
		'contact_group.joined'   => $line('contacts', 'group'),
		'booking.created'        => $line('calendars'),
		'workspace.task.created' => $line('member'),
	);
}

function workspace_flow_draft_start_test_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$own = '
		function ws_events_catalog() { return $GLOBALS["workspace_flow_draft_start_events"]; }
		function ws_flow_share_manager($viewer, $flow) { return (int) $flow["owner_id"] === (int) $viewer["id"]; }
		function ws_flow_no_order_refusal($viewer) { return ""; }
		function ws_flow_row_check($viewer, $config) { return array("ok" => false, "error" => "No such table.", "rule" => null, "next_run_at" => 0); }
		function ws_flow_start_gone_problems($graph, $warnings = false) { return array(); }
		function ws_ai_permission_claude_flow_stop($graph) { return ""; }
		function ws_flow_ai_catalogue() { return array(); }
		function ws_flow_ai_problem_hints($graph, $catalogue) { return array(); }
		function ws_flow_start_text($viewer, $graph) { return "Starts"; }
		function ws_scheduled_record_types() { return array("order" => array()); }
	';

	eval('namespace PgDraftStart;' . $own . implode("\n", pg_test_functions_followed(array('ws_flow_draft_start_problems', 'ws_flow_draft_event_hint', 'ws_flow_draft_start_refusal',
		'ws_flow_ai_problem_texts', 'ws_flow_draft_answer_refusal', 'ws_flow_draft_outline', 'ws_flow_problems', 'ws_flow_anchor_check', 'ws_scheduled_rule_input'), $own)));
}

function workspace_flow_draft_start_test_graph($event, $config = array(), $kind = 'event')
{
	return ws_flow_graph_normalize(array(
		'nodes' => array(
			array('id' => 'start', 'kind' => $kind, 'config' => (($kind === 'event') ? array('event' => $event) : array()) + $config),
			array('id' => 'say', 'kind' => 'notify', 'config' => array('user_ids' => array(5), 'text' => 'New')),
		),
		'edges' => array(array('from' => 'start', 'to' => 'say', 'on' => 'next')),
	));
}

function workspace_flow_draft_start_test_viewer($rights = array('ecommerce' => true, 'contacts' => true, 'calendars' => true))
{
	return array('id' => 5, 'role' => 3, 'member' => true) + $rights;
}

function workspace_flow_draft_start_test_ready($shop = true)
{
	$GLOBALS['workspace_flow_draft_start_events'] = workspace_flow_draft_start_test_events($shop);
	workspace_flow_draft_start_test_load();
}

// Pinegrap AI's draft: what goes back to the model, and nothing for a start
// the site has.
function test_workspace_flow_draft_start_unknown_event()
{
	workspace_flow_draft_start_test_ready();
	$viewer = workspace_flow_draft_start_test_viewer();
	$graph = workspace_flow_draft_start_test_graph('order.placed');

	pg_assert_same(array(), PgDraftStart\ws_flow_problems($graph), 'the canvas is told nothing more');

	$texts = implode(' ', PgDraftStart\ws_flow_ai_problem_texts($graph, $viewer));
	pg_assert_contains('This site has no event order.placed.', $texts, 'the unknown event named');

	$hint = PgDraftStart\ws_flow_draft_event_hint($graph, $viewer);
	pg_assert_contains('order.created, order.status_changed, order.shipped, marketplace.order.imported', $hint, 'its family first, then an event of the same word');
	pg_assert_false(strpos($hint, 'booking.created') !== false, 'nothing far from it');

	pg_assert_same(array(), PgDraftStart\ws_flow_ai_problem_texts(workspace_flow_draft_start_test_graph('order.created'), $viewer), 'a start the site has is taken');
	pg_assert_same('', PgDraftStart\ws_flow_draft_event_hint(workspace_flow_draft_start_test_graph('order.created'), $viewer), 'and gets no hint');
	pg_assert_contains('This site has no event order.placed.', implode(' ', PgDraftStart\ws_flow_ai_problem_texts($graph)), 'a saved flow that is read says it too');
}

// Claude's answer, and an application's or an agent's proposal.
function test_workspace_flow_draft_start_claude_and_agents()
{
	workspace_flow_draft_start_test_ready();
	$viewer = workspace_flow_draft_start_test_viewer();
	$graph = workspace_flow_draft_start_test_graph('order.placed');

	$claude = PgDraftStart\ws_flow_draft_answer_refusal($graph, null, null, $viewer);
	pg_assert_contains('This site has no event order.placed.', $claude);
	pg_assert_contains('order.created', $claude, 'with the nearest');
	pg_assert_same('', PgDraftStart\ws_flow_draft_answer_refusal(workspace_flow_draft_start_test_graph('order.created'), null, null, $viewer));

	$agent = PgDraftStart\ws_flow_draft_start_refusal($graph, $viewer);
	pg_assert_contains('This site has no event order.placed.', $agent);
	pg_assert_contains('order.created', $agent, 'with the nearest');
	pg_assert_same('', PgDraftStart\ws_flow_draft_start_refusal(workspace_flow_draft_start_test_graph('order.created'), $viewer));
	pg_assert_same('', PgDraftStart\ws_flow_draft_start_refusal(workspace_flow_draft_start_test_graph('order.status_changed', array('status' => 'no such')), $viewer), 'its other settings stay on the card');
	pg_assert_same('', PgDraftStart\ws_flow_draft_start_refusal(workspace_flow_draft_start_test_graph(''), $viewer), 'a start not chosen yet is the person\'s to choose');

	$input = pg_test_function_source('ws_changes_input');
	pg_assert_contains('ws_flow_draft_answer_refusal($drawn, null, null, $asker)', $input);
	pg_assert_contains('ws_flow_draft_start_refusal($drawn, $asker)', $input);
}

// The shop is off: its events are named as such, and no event of another
// family stands in for them.
function test_workspace_flow_draft_start_part_switched_off()
{
	workspace_flow_draft_start_test_ready(false);
	$viewer = workspace_flow_draft_start_test_viewer();
	$graph = workspace_flow_draft_start_test_graph('order.created');

	$texts = implode(' ', PgDraftStart\ws_flow_ai_problem_texts($graph, $viewer));
	pg_assert_contains('A flow cannot start on order.created on this site as it is set up.', $texts);
	pg_assert_same('', PgDraftStart\ws_flow_draft_event_hint($graph, $viewer), 'customer.created is no stand-in');
}

// The person's rights: the event is there, its records are not theirs, and
// the nearest are only those they may start on.
function test_workspace_flow_draft_start_rights()
{
	workspace_flow_draft_start_test_ready();
	$viewer = workspace_flow_draft_start_test_viewer(array('contacts' => true));

	pg_assert_contains('order.created', implode(' ', PgDraftStart\ws_flow_ai_problem_texts(workspace_flow_draft_start_test_graph('order.created'), $viewer)));
	pg_assert_false(strpos(implode(' ', PgDraftStart\ws_flow_ai_problem_texts(workspace_flow_draft_start_test_graph('order.created'), $viewer)), 'no event') !== false, 'not said to be missing');
	pg_assert_false(strpos(PgDraftStart\ws_flow_draft_event_hint(workspace_flow_draft_start_test_graph('order.placed'), $viewer), 'order.created') !== false, 'an event they may not start on is not offered');

	// Asked with nobody's rights, only whether the site has the event.
	pg_assert_same(array(), PgDraftStart\ws_flow_ai_problem_texts(workspace_flow_draft_start_test_graph('order.created')));
}

// The other starts, and a box told once.
function test_workspace_flow_draft_start_other_boxes()
{
	workspace_flow_draft_start_test_ready();
	$viewer = workspace_flow_draft_start_test_viewer();

	$past = PgDraftStart\ws_flow_ai_problem_texts(workspace_flow_draft_start_test_graph('', array('date' => '2020-01-02', 'time' => '09:00'), 'schedule'), $viewer);
	pg_assert_same(1, count($past));
	pg_assert_contains('That time has passed', $past[0]);

	$row = PgDraftStart\ws_flow_ai_problem_texts(workspace_flow_draft_start_test_graph('', array('table_id' => 9, 'what' => 'created'), 'row'), $viewer);
	pg_assert_contains('No such table.', implode(' ', $row));

	$empty = PgDraftStart\ws_flow_ai_problem_texts(workspace_flow_draft_start_test_graph(''), $viewer);
	pg_assert_same(1, count($empty), 'no event at all is told once');
	pg_assert_contains('needs what happens', $empty[0]);
}

// A change of a flow is asked about the starts it touches, with nobody's
// rights where somebody else publishes the flow.
function test_workspace_flow_draft_start_patch()
{
	workspace_flow_draft_start_test_ready();
	$viewer = workspace_flow_draft_start_test_viewer(array());
	$unknown = workspace_flow_draft_start_test_graph('order.placed');
	$known = workspace_flow_draft_start_test_graph('order.created');

	pg_assert_same(array(), PgDraftStart\ws_flow_ai_problem_texts($unknown, $viewer, array('owner_id' => 5), array('say')), 'the start was there before');
	pg_assert_same(1, count(PgDraftStart\ws_flow_ai_problem_texts($unknown, $viewer, array('owner_id' => 5), array('start'))));
	pg_assert_same(array(), PgDraftStart\ws_flow_ai_problem_texts($known, $viewer, array('owner_id' => 6), array('start')), 'its owner may see orders');
	pg_assert_same(1, count(PgDraftStart\ws_flow_ai_problem_texts($known, $viewer, array('owner_id' => 5), array('start'))));

	$propose = pg_test_function_source('ws_flow_ai_propose');
	pg_assert_contains("ws_flow_ai_problem_texts(\$graph, \$asker, \$flow, (\$patch !== null) ? \$patch['touched'] : null)", $propose);
	pg_assert_contains('ws_flow_draft_event_hint($graph, $asker', $propose);
}

// A draft kept all the same: its card says the short sentence.
function test_workspace_flow_draft_start_card()
{
	workspace_flow_draft_start_test_ready();
	$viewer = workspace_flow_draft_start_test_viewer();
	$graph = workspace_flow_draft_start_test_graph('order.placed');

	$card = PgDraftStart\ws_flow_draft_outline($viewer, $graph);
	pg_assert_contains('This site has no event order.placed.', implode(' ', $card['problems']));
	pg_assert_false(strpos(implode(' ', $card['problems']), 'order.created') !== false, 'the list is for the model alone');

	$ops = array(array('op' => 'set', 'id' => 'start', 'settings' => array('event' => 'order.placed')));
	pg_assert_same(1, count(PgDraftStart\ws_flow_draft_outline($viewer, $graph, $ops)['problems']));
	$ops[0]['id'] = 'say';
	pg_assert_same(0, count(PgDraftStart\ws_flow_draft_outline($viewer, $graph, $ops)['problems']));
}
