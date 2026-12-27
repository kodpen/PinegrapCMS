<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a private channel's name in a kept sentence
 * (includes/workspace/channel_names.php): it is told to those who may open
 * the channel, at each reading.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgChannelNames {

	if (!defined('PG_TEST_RUNNER')) {
		exit;
	}

	class Site
	{
		/** id => array(name, kind), who opens which, and what an assistant or Claude reaches. */
		public static $channels = array();
		public static $members = array();
		public static $reached = array();
		public static $queries = 0;
	}

	function e($text) { return $text; }

	function db_items($sql)
	{
		Site::$queries++;
		$names = explode("','", explode("')", explode("IN ('", $sql)[1])[0]);

		return array_values(array_filter(rows(), function ($row) use ($names) {
			return in_array($row['name'], $names, true);
		}));
	}

	function ws_channels_by_ids($ids) { return array_intersect_key(rows(), array_flip($ids)); }
	function ws_channel($id) { return rows()[$id] ?? null; }
	function ws_channels_can_read_ahead($viewer, $rows) {}
	function ws_can_read_channel($viewer, $channel) { return in_array((int) $viewer['id'], Site::$members[$channel['id']] ?? array(), true); }
	function ws_ai_loop_channel_told($channel, $asker) { return in_array($channel['id'], Site::$reached, true); }
	function ws_claude_channel_allowed($channel) { return in_array($channel['id'], Site::$reached, true); }
	function ws_claude_config() { return array('app_id' => 5); }

	function rows()
	{
		$rows = array();

		foreach (Site::$channels as $id => $channel) {
			$rows[$id] = array('id' => $id, 'name' => $channel[0], 'kind' => $channel[1]);
		}

		return $rows;
	}
}

namespace {

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
	require_once(__DIR__ . '/helpers/source_reader.php');

	function ws_channel_names_test_site($channels, $members = array(), $reached = array())
	{
		\PgChannelNames\Site::$channels = $channels;
		\PgChannelNames\Site::$members = $members;
		\PgChannelNames\Site::$reached = $reached;
		\PgChannelNames\Site::$queries = 0;

		if (!function_exists('PgChannelNames\ws_channel_told')) {
			eval('namespace PgChannelNames; ' . pg_test_function_source('ws_channel_told') . "\n" . pg_test_function_source('ws_channel_said') . "\n" . pg_test_function_source('ws_channel_filled') . "\n" . pg_test_function_source('ws_scheduled_fill') . "\n"
				. pg_test_function_source('ws_step_trigger_values_for') . "\n" . pg_test_function_source('ws_channel_names_held'));
		}
	}

	function ws_channel_names_test_read($viewer, $text, $ids = array())
	{
		return ws_channel_names_read($text, \PgChannelNames\ws_channel_names_held($viewer, array($text), $ids), $ids);
	}

	// Joined later the name shows; left later it does not.
	function test_workspace_channel_names_by_who_opens_it_now()
	{
		$site = array(1 => array('Board room', 'private'), 2 => array('general', 'public'));
		$viewer = array('id' => 9, 'member' => true);
		$private = lang('a private channel');

		ws_channel_names_test_site($site);
		pg_assert_same('wrote in ' . $private . ' and #general', ws_channel_names_test_read($viewer, 'wrote in #Board room and #general'));
		ws_channel_names_test_site($site, array(1 => array(9)));
		pg_assert_same('wrote in #Board room and #general', ws_channel_names_test_read($viewer, 'wrote in #Board room and #general'));

		$row = array('id' => 1, 'name' => 'Board room', 'kind' => 'private');
		pg_assert_same('#Board room', \PgChannelNames\ws_channel_said($viewer, $row));
		pg_assert_same($private, \PgChannelNames\ws_channel_said(array('member' => false) + $viewer, $row), 'no longer of the Workspace');
		pg_assert_same($private, \PgChannelNames\ws_channel_said(null, $row), 'nobody known');
		pg_assert_same('#general', \PgChannelNames\ws_channel_said(null, array('kind' => 'public', 'name' => 'general', 'id' => 2)));
		pg_assert_same(lang('a channel that is gone'), \PgChannelNames\ws_channel_said($viewer, null));
	}

	// An application reads what its owner opens, and Claude's and an
	// assistant only the channels open to them.
	function test_workspace_channel_names_for_an_application()
	{
		$row = array('id' => 1, 'name' => 'Board', 'kind' => 'private');
		$owner = array('id' => 9, 'member' => true);

		ws_channel_names_test_site(array(1 => array('Board', 'private')), array(1 => array(9)));
		pg_assert_same(true, \PgChannelNames\ws_channel_told(array('channel_app' => 3) + $owner, $row));
		pg_assert_same(false, \PgChannelNames\ws_channel_told(array('channel_app' => 5) + $owner, $row));
		pg_assert_same(false, \PgChannelNames\ws_channel_told(array('assistant_reads' => true) + $owner, $row));
		pg_assert_same(false, \PgChannelNames\ws_channel_told(array('channel_app' => 3, 'id' => 8) + $owner, $row));

		ws_channel_names_test_site(array(1 => array('Board', 'private')), array(1 => array(9)), array(1));
		pg_assert_same(true, \PgChannelNames\ws_channel_told(array('channel_app' => 5) + $owner, $row));
		pg_assert_same(true, \PgChannelNames\ws_channel_told(array('assistant_reads' => true) + $owner, $row));
	}

	// One name may begin another, and two channels may have one name.
	function test_workspace_channel_names_that_begin_alike()
	{
		$viewer = array('id' => 9, 'member' => true);
		$private = lang('a private channel');

		ws_channel_names_test_site(array(1 => array('Sales', 'public'), 2 => array('Sales Berlin', 'private')));
		pg_assert_same('#Sales, ' . $private . '.', ws_channel_names_test_read($viewer, '#Sales, #Sales Berlin.'));
		ws_channel_names_test_site(array(1 => array('Sales', 'private'), 2 => array('Sales Berlin', 'public')));
		pg_assert_same($private . ', #Sales Berlin.', ws_channel_names_test_read($viewer, '#Sales, #Sales Berlin.'));
		ws_channel_names_test_site(array(1 => array('Sales', 'private'), 2 => array('Sales', 'public')));
		pg_assert_same($private, ws_channel_names_test_read($viewer, '#Sales'));
	}

	// A box's own channel is held under a name it had before as well.
	function test_workspace_channel_names_of_a_renamed_channel()
	{
		$viewer = array('id' => 9, 'member' => true);

		ws_channel_names_test_site(array(1 => array('Merger', 'private')));
		pg_assert_same(null, ws_channel_names_test_read($viewer, 'wrote in #Old plan', array(1)));
		pg_assert_same('wrote', ws_channel_names_test_read($viewer, 'wrote', array(1)));
		ws_channel_names_test_site(array(1 => array('Merger', 'private')), array(1 => array(9)));
		pg_assert_same('wrote in #Old plan', ws_channel_names_test_read($viewer, 'wrote in #Old plan', array(1)));
	}

	// "#12" is a task or a booking as well.
	function test_workspace_channel_names_and_numbers()
	{
		$viewer = array('id' => 9, 'member' => true);

		ws_channel_names_test_site(array(1 => array('12', 'private'), 2 => array('Board', 'private')));
		pg_assert_same('opened #12', ws_channel_names_test_read($viewer, 'opened #12'));
		pg_assert_same(null, ws_channel_names_test_read($viewer, 'wrote in #12', array(1)));
		pg_assert_same('opened #12 in ' . lang('a private channel'), ws_channel_names_test_read($viewer, 'opened #12 in #Board', array(2)));
	}

	// A list asks once, and a text without a channel asks nothing.
	function test_workspace_channel_names_ask_once_for_a_list()
	{
		ws_channel_names_test_site(array(1 => array('Board', 'private')));
		\PgChannelNames\ws_channel_names_held(array('id' => 9, 'member' => true), array_fill(0, 50, 'wrote in #Board'), array(1, 1, 1));
		pg_assert_same(1, \PgChannelNames\Site::$queries);
		\PgChannelNames\ws_channel_names_held(array('id' => 9, 'member' => true), array('done', 'sent'), array(1));
		pg_assert_same(1, \PgChannelNames\Site::$queries);
	}

	function test_workspace_channel_names_of_a_boxs_settings()
	{
		$metric = array_search('channel', array_map(function ($metric) {
			return $metric['scope'] ?? '';
		}, ws_scheduled_metrics()), true);

		pg_assert_same(array(4, 6), ws_channel_ids_in(array('channel_id' => 4, 'x' => array(array('metric' => $metric, 'param' => 6)), 'param' => 7)));
	}

	// A box of a run: its sentence, its values, and what trying it says.
	function test_workspace_channel_names_in_a_runs_boxes()
	{
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_readers.php');
		$graph = array('nodes' => array(array('id' => 'p', 'kind' => 'post', 'config' => array('channel_id' => 1))));
		$held = array('names' => array('Board' => false), 'ids' => array(1 => 'Board'));
		$step = function ($text) {
			return array(array('node_id' => 'p', 'result' => ws_flow_result_pack($text, array('text' => $text, 'n' => 3, 'tries' => array(array('why' => $text))))));
		};
		$private = lang('a private channel');

		$read = json_decode(ws_flow_steps_channels($step('wrote in #Board'), $graph, $held)[0]['result'], true);
		pg_assert_same('wrote in ' . $private, $read['text']);
		pg_assert_same(false, strpos(json_encode($read), 'Board'));
		pg_assert_same(3, $read['data']['n']);
		pg_assert_same(ws_flow_box_kind_said('post'), json_decode(ws_flow_steps_channels($step('wrote in #Old'), $graph, $held)[0]['result'], true)['text']);

		$tried = ws_flow_tried_channels(array('node_id' => 'p', 'said' => 'Writes in #Board', 'refusal' => 'No #Board', 'texts' => array(array('key' => 'body', 'text' => '#Board')), 'values' => array('a' => '#Board')), $graph, $held);
		pg_assert_same(false, strpos(json_encode($tried), 'Board'));
		pg_assert_same('Writes in ' . $private, $tried['said']);
	}

	// The channel somebody joined, as a value is filled with it: judged then,
	// with the rights of the flow's or the action's own person.
	function test_ws_channel_filled_is_judged_as_it_is_filled()
	{
		$site = array(5 => array('Payroll', 'private'), 6 => array('general', 'public'));
		$owner = array('id' => 2, 'member' => true);
		$fill = function ($viewer, $id) {
			return \PgChannelNames\ws_scheduled_fill('In {{channel}}', array('viewer' => $viewer, 'join_channel_id' => $id));
		};
		$trigger = function ($id) use ($owner) {
			return \PgChannelNames\ws_step_trigger_values_for($owner, array('trigger' => 'join', 'join_channel_id' => $id))['channel_name'];
		};
		$private = lang('a private channel');

		ws_channel_names_test_site($site, array(5 => array(2)));
		pg_assert_same('In #Payroll', $fill($owner, 5), 'to one who may open it');
		pg_assert_same('Payroll', $trigger(5), 'the value of the start box has no "#"');

		ws_channel_names_test_site($site, array(5 => array(3)));
		pg_assert_same('In ' . $private, $fill($owner, 5), 'to one who may not');
		pg_assert_same($private, $trigger(5));
		pg_assert_same('In #general', $fill($owner, 6), 'a public one is named');
		pg_assert_same('general', $trigger(6));

		pg_assert_same('In ' . $private, $fill(null, 5), 'nobody is there to judge for');
		pg_assert_same('In ', $fill($owner, 0), 'no channel was joined');
		pg_assert_same('', $trigger(0));
		pg_assert_same('In ' . lang('a channel that is gone'), $fill($owner, 9));
	}
}
