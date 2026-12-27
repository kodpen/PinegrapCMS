<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a flow starts and reaches people
 * (includes/workspace/flow_anchors.php, flow_mention.php, flow_no_order.php,
 * flow_send_hours.php): one run for one event and one time, however often its
 * start is carried out.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// A start whose request died is carried out again under a new run of the
// anchor: the key names the event or the time, so it finds the first run.
function test_workspace_flow_send_start_hunt_one_run_for_one_start()
{
	$row = array('id' => 8, 'next_run_at' => 1000);

	pg_assert_same('event:44-1005', ws_flow_anchor_start_key($row, 'event', array('run_id' => 1, 'event' => 'order.created', 'event_payload' => array('id' => 5, '_event' => '44-1005')), 1010));
	pg_assert_same('event:44-1005', ws_flow_anchor_start_key($row, 'event', array('run_id' => 2, 'event' => 'order.created', 'event_payload' => array('id' => 5, '_event' => '44-1005')), 1700), 'the event taken again');
	pg_assert_same('at:8:1000', ws_flow_anchor_start_key($row, 'schedule', array('run_id' => 1), 1010));
	pg_assert_same('at:8:1000', ws_flow_anchor_start_key($row, 'schedule', array('run_id' => 2), 1700), 'the time run again');

	pg_assert_same('own', ws_flow_anchor_start_key($row, 'schedule', array('run_id' => 1, 'by_hand' => true, 'start_key' => 'own'), 1010), 'a Run now names its own key');
	pg_assert_same('sched:1', ws_flow_anchor_start_key($row, 'schedule', array('run_id' => 1, 'by_hand' => true), 1010), 'by hand is no run on its time');
	pg_assert_same('sched:1', ws_flow_anchor_start_key($row, 'schedule', array('run_id' => 1), 900), 'nor is a start before it');
	pg_assert_same('sched:1', ws_flow_anchor_start_key($row, 'schedule', array('run_id' => 1, 'source' => 'Other'), 1010), 'nor one another action started');
	pg_assert_same('sched:1', ws_flow_anchor_start_key($row, 'join', array('run_id' => 1, 'newcomer' => 3), 1010));
	pg_assert_same('sched:1', ws_flow_anchor_start_key($row, 'event', array('run_id' => 1, 'event' => 'order.created', 'event_payload' => array('id' => 5)), 1010), 'an event queued before it carried its number');
}

// The event's number is for the start alone: the run never keeps it.
function test_workspace_flow_send_start_hunt_event_number_is_not_kept()
{
	$context = ws_flow_anchor_context(array('channel_id' => 0, 'name' => 'A'), array('id' => 's', 'kind' => 'event'),
		array('run_id' => 3, 'event' => 'order.created', 'event_payload' => array('id' => 5, '_event' => '44-1005')));

	pg_assert_same(array('id' => 5), $context['event_payload']);
	pg_assert_contains("\$payload + array('_event' => (int) \$event_id . '-' . \$now)", pg_test_function_source('ws_events_start'));
	pg_assert_contains('ws_flow_anchor_start_key($row, ', pg_test_function_source('ws_flow_anchor_start'));
}

// A merged customer's last order moved to the contact that stays: the run
// that order started counts, whichever contact its key names.
function test_workspace_flow_send_start_hunt_no_order_after_a_merge()
{
	$now = 100 * 86400;
	$last = array(4 => array('id' => 50, 'order_number' => 'A1', 'order_date' => $now - 31 * 86400));

	pg_assert_same(1, count(ws_flow_no_order_pick($last, array(), array(), 30, $now, 10)));
	pg_assert_same(array(), ws_flow_no_order_pick($last, array(), array('noorder:9:50'), 30, $now, 10), 'started for the contact merged away');
	pg_assert_same(1, count(ws_flow_no_order_pick($last, array(), array('noorder:4:49', 'noorder:50:7'), 30, $now, 10)), 'another order starts again');
	pg_assert_contains('ws_flow_no_order_started_where(', pg_test_function_source('ws_flow_no_order_scan'));
	pg_assert_same("start_key LIKE 'noorder:%' AND SUBSTRING_INDEX(start_key, ':', -1) IN ('50','7')", ws_flow_no_order_started_where(array(50, 7)));
}

// Only @ and the flow's name typed as words is a mention: not in code, in an
// address, nor the name of a person, department or application tagged.
function test_workspace_flow_send_start_hunt_mention_typed_as_words()
{
	$flows = array(7 => 'Stok');
	$named = function ($body) use ($flows) {
		return ws_flow_mention_pick(ws_flow_mention_words($body), $flows);
	};

	pg_assert_same(7, $named('Merhaba @stok lütfen'));
	pg_assert_same(7, $named('**@Stok** say'), 'in bold');
	pg_assert_same(7, $named("> a line\n@Stok"), 'after a quoted line');
	pg_assert_same(0, $named('Akış `@Stok` yazınca başlar'), 'in a code span');
	pg_assert_same(0, $named("```\n@Stok\n```"), 'in a block of code');
	pg_assert_same(0, $named('https://example.com/@Stok'), 'in a web address');
	pg_assert_same(0, $named('[here](https://example.com/?a=@Stok)'), 'in a link\'s address');
	pg_assert_same(0, $named('<@dept:3> bakar mı'), 'a department of the same name tagged');
	pg_assert_same(7, $named('<@dept:3> @Stok'), 'the flow named beside a tag');
	pg_assert_same(5, ws_flow_mention_pick(ws_flow_mention_words('@Order_check now'), array(5 => 'Order_check')), 'a name with a sign a style reads');

	$after = pg_test_function_source('ws_flow_mention_after_send');
	pg_assert_contains('ws_flow_mention_pick(ws_flow_mention_words((string) $body), ', $after);
}

// A join box's channel is asked again as each newcomer starts the flow, as a
// mention box's is: an owner who left a private channel hears of nobody
// joining it.
function test_workspace_flow_send_start_hunt_join_channel_still_read()
{
	$private = array('id' => 4, 'kind' => 'private', 'archived_at' => 0);

	pg_assert_same('', ws_flow_join_refusal(0, null, false), 'any public channel');
	pg_assert_same('', ws_flow_join_refusal(4, $private, true));
	pg_assert_same(lang('Choose a channel people join.'), ws_flow_join_refusal(4, $private, false), 'the owner left it');
	pg_assert_same(lang('Choose a channel people join.'), ws_flow_join_refusal(4, null, false), 'a channel that is gone');
	pg_assert_same(lang('Choose a channel people join.'), ws_flow_join_refusal(4, array('archived_at' => 9) + $private, true), 'archived since');
	pg_assert_contains('ws_flow_join_refusal(', pg_test_function_source('ws_flow_anchor_start'));
}

// A long payload is kept whole: without it a run knows no record, and every
// value of its start is empty.
function test_workspace_flow_send_start_hunt_long_payload_is_kept()
{
	$payload = array('table_id' => 3, 'row_id' => 9, 'cells' => array('7' => str_repeat('ş', 12000)));
	$context = ws_flow_anchor_context(array('name' => 'A'), array('id' => 's', 'kind' => 'row'), array('run_id' => 1, 'event' => 'workspace.wtable.row.created', 'event_payload' => $payload));

	pg_assert_same($payload, $context['event_payload']);
	pg_assert_same('9', ws_step_trigger_values($context, true, array('columns' => array()))['row_id']);
}

// The sentence a waiting box keeps is read on another day: it names the day,
// never Tomorrow.
function test_workspace_flow_send_start_hunt_hours_name_the_day()
{
	$until = mktime(9, 0, 0, 12, 24, 2026);

	pg_assert_same('24.12.2026 09:00', ws_flow_hours_moment($until));
	pg_assert_contains('ws_flow_hours_moment($until)', pg_test_function_source('ws_flow_hours_hold'));
	pg_assert_false(strpos(pg_test_function_source('ws_flow_hours_hold'), 'ws_scheduled_moment(') !== false);
}

// A box says of its channel what its drawer's list says: "none" only while
// none is chosen, its name, or that it is one the person does not read. Run
// under Node with the script's own functions (skipped without Node).
function test_workspace_flow_send_start_hunt_box_says_its_unread_channel()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$script = "function t(key) { return [key].concat([].slice.call(arguments, 1)).join('|'); }\n"
		. "var BOOT = { channels: [{ id: 4, name: 'stock' }, { id: 6, name: 'old', archived: true }] }, FL = {}, state = { run: null };\n"
		. "function peopleText(ids) { return ids.join(','); } function mcpServer() { return { alias: 'crm' }; } function mcpToolAsks() { return true; }\n"
		. "function agentOf() { return { handle: 'helper' }; }\n";

	foreach (array('channelMeta', 'agentMeta', 'metaOf') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\(.*?^    }$/ms', $source, $match), $name);
		$script .= $match[0] . "\n";
	}

	// Kind, its settings, and what it says with no channel; then what stands
	// before and after the channel in its words.
	$boxes = array(
		array('join', array(), 'fl_join_any', '', ''),
		array('mention', array(), 'fl_mention_pick', '', ''),
		array('post', array(), 'fl_post_no_channel', '', ''),
		array('checkin', array(), 'fl_post_no_channel', '', ''),
		array('task_digest', array('mode' => 'channel'), 'fl_post_no_channel', '', ''),
		array('report', array(), 'fl_report_nowhere', '', ''),
		array('report', array('to' => 'a@b.test'), 'a@b.test', '', ''),
		array('approval', array('approvers' => array(7)), 'fl_approval_no_channel', '', ' · 7'),
		array('mcp', array('server_id' => 1, 'tool' => 'find'), '@crm · find · fl_approval_no_channel', '@crm · find · ', ''),
		array('agent', array('agent_id' => 2), '@helper', '@helper · ', ''),
	);
	$nodes = array();
	$expected = array();

	foreach ($boxes as $box) {
		foreach (array(0 => null, 4 => 'fl_post_meta|stock', 9 => 'fl_share_hidden', 6 => 'fl_share_hidden') as $channel => $said) {
			$nodes[] = array('id' => 'a', 'kind' => $box[0], 'config' => $box[1] + array('channel_id' => $channel));
			$expected[] = $box[0] . ' ' . $channel . ': ' . (($said === null) ? $box[2] : $box[3] . $said . $box[4]);
		}
	}

	$nodes[] = array('id' => 'a', 'kind' => 'task_digest', 'config' => array('mode' => 'mine', 'channel_id' => 9));
	$expected[] = 'task_digest 9: fl_digest_mine';
	$nodes[] = array('id' => 'a', 'kind' => 'post', 'config' => array('channel_id' => -1));
	$expected[] = 'post -1: fl_post_meta_joined';

	$file = tempnam(sys_get_temp_dir(), 'pgflowbox');
	file_put_contents($file, $script . 'console.log(JSON.stringify(' . json_encode($nodes) . ".map(function (node) { return node.kind + ' ' + node.config.channel_id + ': ' + metaOf(node); })));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same($expected, json_decode(implode("\n", $out), true), implode("\n", $out));
}
