<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the boxes of a flow's run as a person reads them
 * (includes/workspace/flow_readers.php): what a box says of a record is read
 * by who may see that record, now, and by an application with its scopes as
 * well.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgFlowReader {

	if (!defined('PG_TEST_RUNNER')) {
		exit;
	}

	class Site
	{
		/** What the person opens: scopes whole, records by id, and tags. */
		public static $whole = array();
		public static $open = array();
		public static $tags = array();
		/** How often each rule was asked. */
		public static $asked = array();
	}

	function ws_change_open_load() {}
	function ws_title_viewer($viewer) { return $viewer; }
	function ws_title_kind_open($viewer, $type) { return in_array(ws_change_own_scope(ws_change_types()[$type]), Site::$whole, true) ? true : null; }

	function ws_title_records_open($viewer, $type, $ids)
	{
		Site::$asked[] = $type;

		return array_values(array_intersect($ids, Site::$open[$type] ?? array()));
	}

	function ws_flow_tasks_seen($viewer, $ids)
	{
		Site::$asked[] = 'task';

		return array_values(array_intersect($ids, Site::$open['task'] ?? array()));
	}

	function ws_refs_resolve($viewer, $tokens)
	{
		Site::$asked[] = 'tags';
		$out = array();

		foreach ($tokens as $token) {
			$out[$token['type'] . ':' . $token['id']] = array('known' => in_array($token['type'] . ':' . $token['id'], Site::$tags, true));
		}

		return $out;
	}
}

namespace {

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
	require_once(__DIR__ . '/helpers/source_reader.php');

	function ws_flow_person_test_opens($open = array(), $tags = array(), $whole = array())
	{
		\PgFlowReader\Site::$open = $open;
		\PgFlowReader\Site::$tags = $tags;
		\PgFlowReader\Site::$whole = $whole;
		\PgFlowReader\Site::$asked = array();

		if (!function_exists('PgFlowReader\ws_flow_reader')) {
			eval('namespace PgFlowReader; ' . pg_test_function_source('ws_flow_reader') . "\n" . pg_test_function_source('ws_flow_person_reads'));
		}
	}

	function ws_flow_person_test_graph($boxes)
	{
		$nodes = array();

		foreach ($boxes as $id => $box) {
			$nodes[] = array('id' => $id, 'kind' => $box[0], 'config' => $box[1] ?? array());
		}

		return array('nodes' => $nodes, 'edges' => array());
	}

	function ws_flow_person_test_step($node, $data = array(), $status = 'done', $id = 1)
	{
		return array('id' => $id, 'node_id' => $node, 'pass' => 0, 'status' => $status, 'outcome' => $status, 'effect' => '', 'attempt' => 1,
			'ready_at' => 0, 'claimed_at' => 0, 'finished_at' => 9, 'result' => ws_flow_result_pack('Said of Quux by ' . $node, $data));
	}

	function ws_flow_person_test_run($context, $contact = 0)
	{
		return array('id' => 7, 'subject_type' => $contact ? 'contact' : '', 'subject_id' => $contact, 'context' => json_encode($context));
	}

	// The boxes whose words the person does not read.
	function ws_flow_person_test_held($boxes, $run, $steps, $scopes = null, $viewer = array('id' => 9, 'member' => true))
	{
		$graph = ws_flow_person_test_graph($boxes);
		$reader = \PgFlowReader\ws_flow_reader($viewer, $scopes, array(array('graph' => $graph, 'run' => $run, 'steps' => $steps)));
		$held = array();

		foreach (ws_flow_steps_as_read($viewer, $steps, $graph, $scopes, $run, $reader) as $step) {
			if (strpos((string) $step['result'], 'Quux') === false) {
				$held[] = $step['node_id'];
			}
		}

		return array_values(array_unique($held));
	}

	// A box that names one record is read by who may see that one; the next
	// that passes on what it gave with it, and one of no record always.
	function test_workspace_flow_run_person_reads_the_record_they_see()
	{
		$boxes = array('rec' => array('record_get', array('record' => 'contact', 'id' => 5)), 'say' => array('notify', array('message' => 'About {{node.rec.last_name}}')), 'free' => array('notify', array('message' => 'Hello')));
		$run = ws_flow_person_test_run(array('trigger' => 'manual'));
		$steps = array(ws_flow_person_test_step('rec', array('record_id' => 5, 'last_name' => 'Quux')), ws_flow_person_test_step('say'), ws_flow_person_test_step('free'));

		ws_flow_person_test_opens(array('contact' => array(5)));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, $steps));

		// Taken away since, and another record's right.
		ws_flow_person_test_opens(array('contact' => array(6)));
		pg_assert_same(array('rec', 'say'), ws_flow_person_test_held($boxes, $run, $steps));

		// Every record of the kind.
		ws_flow_person_test_opens(array(), array(), array('customers:read'));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, $steps));

		// An application of a person who sees it, with the scope and without.
		ws_flow_person_test_opens(array('contact' => array(5)));
		pg_assert_same(array('rec', 'say'), ws_flow_person_test_held($boxes, $run, $steps, array('workspace:read')));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, $steps, array('customers:read')));

		// The scope gives an application nothing its person may not see.
		ws_flow_person_test_opens();
		pg_assert_same(array('rec', 'say'), ws_flow_person_test_held($boxes, $run, $steps, array('customers:read')));

		// Nobody in particular, and a guest, whatever is open.
		ws_flow_person_test_opens(array('contact' => array(5)), array(), array('customers:read'));

		foreach (array(array(), array('id' => 0), array('id' => 9, 'guest_id' => 4)) as $viewer) {
			pg_assert_same(array('rec', 'say'), ws_flow_person_test_held($boxes, $run, $steps, null, $viewer));
		}
	}

	// A record a value named is the one it was in this run, in every pass.
	function test_workspace_flow_run_person_reads_the_record_a_value_named()
	{
		$run = ws_flow_person_test_run(array('trigger' => 'event', 'event' => 'customer.created', 'event_payload' => array('id' => 5)));
		$boxes = array('start' => array('event', array('event' => 'customer.created')), 'edit' => array('change', array('record' => 'contact', 'action' => 'update', 'id' => '{{trigger.record_id}}', 'fields' => array('last_name' => 'x'))));
		$steps = array(ws_flow_person_test_step('start'), ws_flow_person_test_step('edit', array('record_id' => 5)));

		ws_flow_person_test_opens(array('contact' => array(5)), array('contact:5'));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, $steps));
		ws_flow_person_test_opens(array('contact' => array(6)), array('contact:6'));
		pg_assert_same(array('edit'), ws_flow_person_test_held($boxes, $run, $steps));

		// A box in a loop: one of its records is closed.
		$boxes = array('edit' => array('change', array('record' => 'contact', 'action' => 'update', 'id' => '{{node.each.item}}', 'fields' => array('last_name' => 'x'))), 'each' => array('for_each', array('list' => '5,6')));
		$steps = array(ws_flow_person_test_step('edit', array('record_id' => 5), 'done', 1), ws_flow_person_test_step('edit', array('record_id' => 6), 'done', 2));
		$run = ws_flow_person_test_run(array('trigger' => 'manual'));
		ws_flow_person_test_opens(array('contact' => array(5, 6)));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, $steps));
		ws_flow_person_test_opens(array('contact' => array(5)));
		pg_assert_same(array('edit'), ws_flow_person_test_held($boxes, $run, $steps));

		// A pass that did not keep its record cannot be told.
		ws_flow_person_test_opens(array('contact' => array(5, 6)));
		pg_assert_same(array('edit'), ws_flow_person_test_held($boxes, $run, array($steps[0], ws_flow_person_test_step('edit', array(), 'failed', 2))));
	}

	// What started the run is read by who may see it; the box it starts at
	// says only what kind of start it was.
	function test_workspace_flow_run_person_reads_what_started_it()
	{
		$boxes = array('start' => array('event', array('event' => 'customer.created')), 'say' => array('notify', array('message' => 'New: {{trigger.name}}')));
		$steps = array(ws_flow_person_test_step('start'), ws_flow_person_test_step('say'));
		$run = ws_flow_person_test_run(array('trigger' => 'event', 'event' => 'customer.created', 'event_payload' => array('id' => 5)));

		ws_flow_person_test_opens(array('contact' => array(5)), array('contact:5'));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, $steps));
		ws_flow_person_test_opens();
		pg_assert_same(array('say'), ws_flow_person_test_held($boxes, $run, $steps));

		foreach (array(array('event' => 'nosuch', 'event_payload' => array('id' => 5)), array('event' => 'workspace.flow.run.failed', 'event_payload' => array('id' => 5))) as $context) {
			ws_flow_person_test_opens(array('contact' => array(5)), array('contact:5'), array('customers:read'));
			pg_assert_true(in_array('say', ws_flow_person_test_held($boxes, ws_flow_person_test_run($context + array('trigger' => 'event')), $steps), true), json_encode($context));
		}
	}

	// A tag in a box's words goes by the rule the tag is drawn by.
	function test_workspace_flow_run_person_reads_a_tag_they_see()
	{
		$boxes = array('say' => array('notify', array('message' => 'See <#contact:5>')));
		$run = ws_flow_person_test_run(array('trigger' => 'manual'));

		ws_flow_person_test_opens(array('contact' => array(5)), array('contact:5'));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, array(ws_flow_person_test_step('say'))));
		ws_flow_person_test_opens(array('contact' => array(5)));
		pg_assert_same(array('say'), ws_flow_person_test_held($boxes, $run, array(ws_flow_person_test_step('say'))));
	}

	// The records found are read when every one of them is.
	function test_workspace_flow_run_person_reads_a_list_they_see_whole()
	{
		$boxes = array('find' => array('records_find', array('record' => 'contact')), 'say' => array('notify', array('message' => '{{node.find.list}}')));
		$run = ws_flow_person_test_run(array('trigger' => 'manual'));
		$list = function ($count) {
			return array(ws_flow_person_test_step('find', array('count' => $count, 'list' => json_encode(array(array('record_id' => 5, 'name' => 'Quux'), array('record_id' => 6, 'name' => 'Quux'))))), ws_flow_person_test_step('say'));
		};

		ws_flow_person_test_opens(array('contact' => array(5, 6)));
		pg_assert_same(array(), ws_flow_person_test_held($boxes, $run, $list(2)));
		pg_assert_true(in_array('say', ws_flow_person_test_held($boxes, $run, $list(3)), true), 'one is not listed');
		ws_flow_person_test_opens(array('contact' => array(5)));
		pg_assert_true(in_array('say', ws_flow_person_test_held($boxes, $run, $list(2)), true), 'one is closed');
	}

	// A list of runs asks each rule once, and what it learnt is not kept for
	// the next reader.
	function test_workspace_flow_run_person_reads_a_list_of_runs_at_once()
	{
		$items = array();

		for ($id = 1; $id <= 40; $id++) {
			$items[] = array('graph' => ws_flow_person_test_graph(array('rec' => array('record_get', array('record' => ($id % 2) ? 'contact' : 'order', 'id' => $id)))),
				'run' => array('id' => $id) + ws_flow_person_test_run(array('trigger' => 'event', 'event' => 'customer.created', 'event_payload' => array('id' => $id))), 'steps' => array());
		}

		ws_flow_person_test_opens(array('contact' => array(1)), array('contact:1'));
		$reader = \PgFlowReader\ws_flow_reader(array('id' => 9), null, $items);
		$asked = array_count_values(\PgFlowReader\Site::$asked);
		pg_assert_same(1, max($asked));
		pg_assert_same(true, isset($reader[0]['open']['run 1']) && !isset($reader[0]['open']['run 2']));
		ws_flow_person_test_opens();
		pg_assert_same(false, isset(\PgFlowReader\ws_flow_reader(array('id' => 9), null, $items)[0]['open']['run 1']));
	}

	// A box tried in the draft is read as the run would be.
	function test_workspace_flow_run_person_reads_a_tried_box()
	{
		$graph = ws_flow_person_test_graph(array('rec' => array('record_get', array('record' => 'contact', 'id' => 5)), 'say' => array('notify', array('message' => '{{node.rec.last_name}}'))));
		$tried = array(array('node_id' => 'rec', 'said' => 'Reads Quux', 'refusal' => '', 'texts' => array(), 'values' => array('record_id' => 5)), array('node_id' => 'say', 'said' => 'Writes to Quux', 'refusal' => '', 'texts' => array(array('key' => 'message', 'text' => 'Quux'))));

		foreach (array(array(5), array()) as $open) {
			ws_flow_person_test_opens(array('contact' => $open));
			$reader = \PgFlowReader\ws_flow_reader(array('id' => 9), null, array(array('graph' => $graph, 'run' => null, 'steps' => ws_flow_tried_steps($tried))));
			pg_assert_same($open ? 3 : 0, substr_count(json_encode(ws_flow_tried_as_read(array('id' => 9), $tried, $graph, null, null, $reader)), 'Quux'));
		}
	}

	// The owner's line about a run is read by the box it quotes, and one that
	// says the run is done names no record.
	function test_workspace_flow_run_person_reads_the_line_of_its_end()
	{
		$graph = ws_flow_person_test_graph(array('rec' => array('record_get', array('record' => 'contact', 'id' => 5)), 'say' => array('notify', array('message' => 'Hello'))));
		$run = array('status' => 'failed', 'flow_name' => 'Welcome 3') + ws_flow_person_test_run(array('trigger' => 'manual'));
		$line = function ($box, $count, $name = 'Welcome 3') use ($graph) {
			return ws_flow_chain_notice_text($name, 7, $count, array('run' => 7, 'flow' => 'Welcome 3', 'box' => ws_flow_graph_box_name($graph, ws_flow_graph_node($graph, $box)), 'text' => 'Said of Quux by ' . $box));
		};

		foreach (array(0, 1, 4) as $count) {
			foreach (array('rec' => array(array(5), true), 'say' => array(array(), true), 'rec ' => array(array(), false)) as $box => $case) {
				$box = trim($box);
				$failed = ws_flow_person_test_step($box, array(), 'failed');
				ws_flow_person_test_opens(array('contact' => $case[0]));
				$reader = \PgFlowReader\ws_flow_reader(array('id' => 9), null, array(array('graph' => $graph, 'run' => $run, 'steps' => array($failed))));
				$told = $line($box, $count, $count ? 'The first' : 'Welcome 3');
				$read = ws_flow_notice_scoped($told, $run, $graph, $failed, $reader);
				pg_assert_same($case[1], $read === $told, $box . ' ' . $count);
				pg_assert_same($case[1], strpos($read, 'Quux') !== false);
				pg_assert_same(strpos($told, 'The first'), strpos($read, 'The first'), 'the flow it counts from stays');
			}

			$done = ws_flow_chain_notice_text('Welcome 3', 7, $count, null);
			pg_assert_same($done, ws_flow_notice_scoped($done, array('status' => 'done') + $run, null, null, array()));
		}
	}
}
