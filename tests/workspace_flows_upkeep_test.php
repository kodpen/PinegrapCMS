<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Flows that have run for a while (#19186, #19187, #19188, #19189): a flow
 * whose runs were swept says so, a start whose record is gone is named and
 * told of once, failed runs are found and tried again together, and what is
 * kept of a person goes with them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_flows.php');

function workspace_flows_upkeep_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// #19186: "Not run yet" only where it is known; else the days runs are kept,
// and the day of the last start on its own where the anchor knows it.
function test_workspace_flows_upkeep_no_run_text()
{
	$now = mktime(12, 0, 0, 12, 24, 2026);
	$day = 86400;

	pg_assert_same('Not run yet', ws_flow_no_run_text(false, 0, 0, $now), 'never published');
	pg_assert_same('Not run yet', ws_flow_no_run_text(false, $now - 29 * $day, 0, $now), 'published within the days runs are kept');
	pg_assert_same('No run in the last 30 days', ws_flow_no_run_text(false, $now - 90 * $day, 0, $now));

	$started = mktime(9, 0, 0, 11, 19, 2026);
	pg_assert_same('No run in the last 30 days; last started on ' . pg_short_time_text($started, 'date'), ws_flow_no_run_text(false, $now - 90 * $day, $started, $now), 'the site\'s own date form');
	pg_assert_same('No run to show', ws_flow_no_run_text(true, $now - 90 * $day, 0, $now), 'a run the person may not read is not "none"');

	pg_assert_contains("ws_flows_no_run_texts(", workspace_flows_upkeep_test_source('ws_flow_list_words'), 'the flow opened');
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("'no_run'       => \$no_run[(int) \$row['id']] ?? ''", $actions, 'the Flows list');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains("flow.no_run || t('fl_list_never')", $js);
	pg_assert_contains('|| noRunText())', $js);
}

// #19187: the records a start's rule names, the holder before what it holds.
function test_workspace_flows_upkeep_start_records()
{
	$named = function ($rule) {
		return array_map(function ($record) {
			return $record['what'] . ':' . $record['id'] . ':' . $record['in'];
		}, ws_flow_start_records($rule));
	};

	pg_assert_same(array('form:12:0'), $named(array('type' => 'event', 'event' => 'form.submitted', 'page_id' => 12, 'status' => '')));
	pg_assert_same(array(), $named(array('type' => 'event', 'event' => 'form.submitted', 'page_id' => 0)), 'any form');
	pg_assert_same(array('group:7:0'), $named(array('type' => 'event', 'event' => 'contact_group.joined', 'status' => '7')));
	pg_assert_same(array('channel:3:0', 'stage:9:3'), $named(array('type' => 'event', 'event' => 'workspace.task.column_changed', 'status' => '9', 'channel_id' => 3)));
	pg_assert_same(array(), $named(array('type' => 'event', 'event' => 'order.status_changed', 'status' => '5')), 'a status that is no record');
	pg_assert_same(array('table:4:0', 'table_column:8:4'), $named(array('type' => 'row', 'event' => 'workspace.table.row_updated', 'table_id' => 4, 'column_id' => 8)));
	pg_assert_same(array('channel:3:0'), $named(array('type' => 'join', 'channel_id' => 3)));
	pg_assert_same(array(), $named(array('type' => 'at', 'date' => '2026-12-24')));
	pg_assert_same(array(), $named(array()));
}

function test_workspace_flows_upkeep_start_gone()
{
	$rule = array('type' => 'event', 'event' => 'workspace.task.column_changed', 'status' => '9', 'channel_id' => 3);
	$answers = function ($states) {
		return function ($record) use ($states) {
			return $states[$record['what']];
		};
	};

	pg_assert_same(null, ws_flow_start_gone($rule, $answers(array('channel' => 'there', 'stage' => 'there'))));
	pg_assert_same('stage', ws_flow_start_gone($rule, $answers(array('channel' => 'there', 'stage' => 'gone')))['what']);
	pg_assert_same('channel', ws_flow_start_gone($rule, $answers(array('channel' => 'gone', 'stage' => 'gone')))['what'], 'the channel that held the column');
	pg_assert_same(null, ws_flow_start_gone($rule, $answers(array('channel' => '', 'stage' => ''))), 'a read that failed is no record gone');
	pg_assert_same(null, ws_flow_start_gone(null));

	// In the Recycle Bin is said differently: it can come back.
	foreach (array('form', 'table') as $what) {
		$gone = ws_flow_start_gone_text(array('what' => $what, 'state' => 'gone'));
		$binned = ws_flow_start_gone_text(array('what' => $what, 'state' => 'binned'));

		pg_assert_contains('was deleted', $gone);
		pg_assert_contains('starts again once', $binned);
	}

	// Named on the canvas and refused by Publish; a warning while it can come back.
	pg_assert_contains('ws_flow_start_gone_problems($graph)', workspace_flows_upkeep_test_source('ws_flow_problems'));
	pg_assert_contains('ws_flow_start_gone_problems(ws_flow_graph_normalize($graph), true)', workspace_flows_upkeep_test_source('ws_flow_warnings'));
	pg_assert_contains("'start_gone'", workspace_flows_upkeep_test_source('ws_flow_list_words'));
	pg_assert_contains('flow.start_gone', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
}

// Told once for a record and its state, not every hour or every day.
function test_workspace_flows_upkeep_start_gone_is_told_once()
{
	$gone = array(5 => array('mark' => 'form:12:gone', 'live' => true));
	$first = ws_flow_starts_gone_news($gone, array());

	pg_assert_same(array('tell' => array(5), 'keep' => array(5 => 'form:12:gone')), $first);
	pg_assert_same(array(), ws_flow_starts_gone_news($gone, $first['keep'])['tell'], 'the next look');
	pg_assert_same(array(), ws_flow_starts_gone_news($gone, json_decode((string) json_encode((object) $first['keep']), true))['tell'], 'as it is kept');

	pg_assert_same(array('tell' => array(), 'keep' => array()), ws_flow_starts_gone_news(array(), $first['keep']), 'the record is back: forgotten');
	pg_assert_same(array(5), ws_flow_starts_gone_news($gone, array(5 => 'form:12:binned'))['tell'], 'deleted from the Recycle Bin is news');

	$paused = array(5 => array('mark' => 'form:12:gone', 'live' => false));
	pg_assert_same(array('tell' => array(), 'keep' => array()), ws_flow_starts_gone_news($paused, array()), 'a paused flow starts on nothing anyway; told once it is resumed');
	pg_assert_same(array(5 => 'form:12:gone'), ws_flow_starts_gone_news($paused, $first['keep'])['keep']);

	$look = workspace_flows_upkeep_test_source('ws_flow_starts_gone_look');
	pg_assert_true(strpos($look, 'pg_config_text_claim(') < strpos($look, 'ws_flow_start_missed('), 'one job tells, after its write was the one that counted');
	pg_assert_contains('ws_flow_starts_gone_look(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php'));
}

// #19188: the failed runs of a box and a range of days, tried again a few a
// minute, never more than leaves the flow room for new starts.
function test_workspace_flows_upkeep_again_days_and_turns()
{
	$days = ws_flow_again_days('2026-12-22', '2026-12-23');
	pg_assert_same(mktime(0, 0, 0, 12, 22, 2026), $days['since']);
	pg_assert_same(mktime(0, 0, 0, 12, 24, 2026), $days['until'], 'the last day whole');
	pg_assert_same(mktime(0, 0, 0, 12, 23, 2026), ws_flow_again_days('2026-12-22', '')['until'], 'one day');

	foreach (array(array('2026-12-23', '2026-12-22'), array('', ''), array('2026-02-30', ''), array('22.12.2026', ''), array('2026-12-22', 'x'), array(null, null)) as $bad) {
		pg_assert_same(null, ws_flow_again_days($bad[0], $bad[1]));
	}

	pg_assert_same(1000, ws_flow_again_turn(1000, WS_FLOW_AGAIN_PORTION - 1));
	pg_assert_same(1060, ws_flow_again_turn(1000, WS_FLOW_AGAIN_PORTION), 'the next portion a minute later');
	pg_assert_same(1060, ws_flow_again_key_until(ws_flow_again_key(1060)));
	pg_assert_same(0, ws_flow_again_key_until('retry:1060'));
	pg_assert_false(ws_flow_look_hourly(ws_flow_again_key(1), 0, 2), 'its own moment');

	$rows = array(
		array('run_id' => 1, 'run_status' => 'failed'), array('run_id' => 1, 'run_status' => 'failed'),
		array('run_id' => 2, 'run_status' => 'failed'), array('run_id' => 3, 'run_status' => 'waiting'),
	);
	$picked = ws_flow_again_taken($rows, 1);
	pg_assert_same(array(1, 1, 3), array_column($picked['taken'], 'run_id'), 'both boxes of one run, and the run that is open anyway');
	pg_assert_same(array(2, 1), array($picked['runs'], $picked['left']));
	pg_assert_true(WS_FLOW_AGAIN_OPEN < WS_FLOW_MAX_OPEN_RUNS, 'room for new starts');
}

function test_workspace_flows_upkeep_again_asks_first()
{
	$said = ws_flow_runs_again_said(array('runs' => 300, 'box' => 'Call the courier', 'minutes' => 14, 'left' => 12));
	pg_assert_contains('300 runs failed at “Call the courier”', $said);
	pg_assert_contains('14 minutes', $said);
	pg_assert_contains('12 more stay failed', $said);
	pg_assert_contains('1 run failed', ws_flow_runs_again_said(array('runs' => 1, 'box' => 'x', 'minutes' => 0, 'left' => 0)));

	foreach (array('email', 'sms', 'whatsapp', 'notify', 'post') as $kind) {
		pg_assert_contains('This box sends', ws_flow_again_warning($kind));
	}

	pg_assert_contains('a charge', ws_flow_again_warning('webhook'));

	// The click writes turns; the job carries them out.
	$again = workspace_flows_upkeep_test_source('ws_flow_runs_again');
	pg_assert_false(strpos($again, 'ws_flow_advance(') !== false);
	pg_assert_contains("AND status = 'failed'", $again);
	pg_assert_contains('ws_flow_share_manager(', workspace_flows_upkeep_test_source('ws_flow_runs_again_check'));

	// Boxes skipped behind it are taken back before it is ready.
	$recheck = workspace_flows_upkeep_test_source('ws_flow_again_recheck');
	pg_assert_true(strpos($recheck, 'DELETE FROM') < strpos($recheck, 'ws_flow_retry_recheck('));
	pg_assert_contains('ws_flow_again_recheck($step)', workspace_flows_upkeep_test_source('ws_flow_step_recheck'));
}

// The API's route rehearses and is offered to MCP clients.
function test_workspace_flows_upkeep_again_route()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$from = strpos($api, "'workspace.flow_runs.retry_failed'");
	pg_assert_true($from !== false);
	$route = substr($api, $from, 700);
	pg_assert_contains("'dry_run'     => true", $route);
	pg_assert_false(strpos($route, "'mcp'         => false") !== false);

	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
	$handler = substr($handler, strpos($handler, 'function ws_api_flow_runs_again($params)'), 1600);
	pg_assert_true(strpos($handler, 'ws_flow_runs_again_check(') < strpos($handler, 'api_dry_run_stop('));
	pg_assert_true(strpos($handler, 'api_dry_run_stop(') < strpos($handler, 'return ws_flow_runs_again('));
	pg_assert_contains('ws_api_is_assistant()', $handler);
}

// #19189: which runs, starts and events are about a person who is erased.
function test_workspace_flows_upkeep_erased_person_is_named()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');

	$scope = array('contact_ids' => array(12), 'order_ids' => array(30), 'form_ids' => array(40), 'account_ids' => array(50), 'booking_ids' => array(60), 'user_ids' => array(70), 'plain_emails' => array('Ali@example.com'));
	$names = function ($event, $payload, $theirs = false) use ($scope) {
		return pg_privacy_webhook_names_person($event, $payload, $scope, $theirs);
	};

	pg_assert_true($names('order.created', array('id' => 30)), 'their order');
	pg_assert_false($names('order.created', array('id' => 12)), 'an order whose number is their contact\'s');
	pg_assert_true($names('form.submitted', array('id' => 40)), 'their submission');
	pg_assert_true($names('contact_group.joined', array('id' => 12, 'group_id' => 3)));
	pg_assert_false($names('contact_group.joined', array('id' => 13, 'group_id' => 12)));
	pg_assert_true($names('booking.created', array('id' => 5, 'contact_id' => '12')));
	pg_assert_true($names('booking.created', array('id' => 60)), 'their booking, with no contact');
	pg_assert_true($names('erp.receipt.created', array('id' => 1, 'account_id' => 50), true), 'a record of their current account');
	pg_assert_false($names('erp.receipt.created', array('id' => 50, 'account_id' => 51, 'description' => 'TRANSFER ALI')), 'the name alone ties nothing');
	pg_assert_true($names('booking.created', array('id' => 5, 'email' => ' ali@example.com'), true), 'their address, however it is written');
	pg_assert_false($names('booking.created', array('id' => 5, 'email' => 'veli@example.com', 'contact_id' => 13)));
	pg_assert_true($names('workspace.table.row_created', array('table_id' => 1, 'cells' => array('4' => array('kind' => 'contact', 'id' => 12)))), 'linked in a cell');
	pg_assert_false($names('workspace.table.row_created', array('table_id' => 1, 'cells' => array('4' => array('kind' => 'product', 'id' => 12)))));
	pg_assert_false(pg_privacy_webhook_names_person('', array('id' => 12), array('contact_ids' => array(), 'plain_emails' => array())), 'nobody meant');

	// Another person's event that mentions them is not theirs.
	$said = array('id' => 1, 'account_id' => 51, 'description' => 'for Veli, from ali@example.com');
	pg_assert_true($names('erp.receipt.created', $said));
	pg_assert_false($names('erp.receipt.created', $said, true));
}

// One rule for every place: whatever record of a person the Workspace reads
// an event to be about, the erasure finds it by.
function test_workspace_flows_upkeep_every_event_is_found_by_its_record()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');

	$lists = array('contact' => 'contact_ids', 'order' => 'order_ids', 'form' => 'form_ids', 'booking' => 'booking_ids', 'user_account' => 'user_ids');
	$payloads = array(array('id' => 12), array('id' => 12, 'kind' => 'record'), array('contact_id' => 12), array('customer_id' => 12), array('order_id' => 12), array('id' => 5, 'contact_id' => 12), array('id' => 5, 'customer_id' => 12));
	$seen = 0;

	foreach (pg_event_workspace_events() as $event) {
		foreach ($payloads as $payload) {
			$record = ws_events_record_of($event, $payload);

			if (isset($lists[$record[0]]) && ((int) $record[1] === 12)) {
				$seen++;
				pg_assert_true(pg_privacy_webhook_names_person($event, $payload, array($lists[$record[0]] => array(12)), true), $event . ' ' . json_encode($payload));
			}
		}
	}

	pg_assert_true($seen > 20, 'events were read');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_flows.php');
	pg_assert_false(strpos($source, "'customer_id'"), 'flows keep no list of their own');
}

// Another person's event goes on; only the words about the erased one change.
function test_workspace_flows_upkeep_mention_is_taken_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_flows.php');

	$patterns = array(pg_privacy_addresses_pattern(array('ali@example.com')), pg_privacy_names_pattern(array('Ali Örnek')));
	$json = '{"event":"order.created","payload":{"id":7,"cells":{},"notes":"Veli Kaya, from ali@example.com"}}';

	pg_assert_same('{"event":"order.created","payload":{"id":7,"cells":{},"notes":"Veli Kaya, from Deleted customer"}}', pg_privacy_flow_text_without($json, $patterns, 'Deleted customer'));
	pg_assert_same(null, pg_privacy_flow_text_without('{"notes":"Veli"}', $patterns, 'Deleted customer'), 'nothing to write');
	pg_assert_same(null, pg_privacy_flow_text_without('not json', $patterns, 'Deleted customer'));
}

function test_workspace_flows_upkeep_erased_run_is_emptied()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_flows.php');

	$kept = pg_privacy_flow_context_emptied(array('trigger' => 'event', 'node' => 'start', 'channel_id' => 3, 'flow_name' => 'Call', 'sched_run' => 9,
		'subject_name' => 'Ali', 'customer' => array('name' => 'Ali'), 'event' => 'order.created', 'event_payload' => array('id' => 1), 'source_result' => 'Ali was told'));

	pg_assert_same(array('trigger' => 'event', 'node' => 'start', 'channel_id' => 3, 'flow_name' => 'Call', 'sched_run' => 9, 'erased' => true), $kept);

	// Nothing of it is done again.
	pg_assert_contains("['erased']", workspace_flows_upkeep_test_source('ws_flow_run_mend_refusal'));
	pg_assert_contains('ws_flow_run_mend_refusal(', workspace_flows_upkeep_test_source('ws_flow_step_mend_check'));
	pg_assert_contains('erased', workspace_flows_upkeep_test_source('ws_flow_runs_again_check'));

	// The dry run counts them, the open ones on a line of their own, before
	// the records that find them go.
	$keys = array_keys(pg_privacy_erase_tables());
	pg_assert_true(array_search('ws_flow_runs_open', $keys, true) < array_search('ws_flow_runs', $keys, true));

	// Closing an assistant's open question ends its job, and the job's end
	// moves an open run on: what flows hold of the person goes first.
	foreach (array('ws_events_in', 'ws_scheduled_queue', 'ws_flow_runs_open') as $key) {
		pg_assert_true(array_search($key, $keys, true) < array_search('ws_assist_items', $keys, true), $key . ' before the assistants\' jobs');
	}

	pg_assert_true(array_search('ws_flow_runs', $keys, true) < array_search('forms', $keys, true));

	$erase = workspace_flows_upkeep_test_source('pg_privacy_erase');
	pg_assert_true(strpos($erase, 'pg_privacy_flow_scope(') < strpos($erase, 'pg_privacy_erase_run('));
}

// A run the erased account started, about nobody or about somebody else,
// keeps "Started by ..." in its start box: its texts are read again.
function test_workspace_flows_upkeep_erasure_reads_the_runs_they_started()
{
	pg_assert_true(pg_privacy_flow_run_started_by(array('started_by' => '76'), array('user_ids' => array(76))));
	pg_assert_same(false, pg_privacy_flow_run_started_by(array('started_by' => '75'), array('user_ids' => array(76))));
	pg_assert_same(false, pg_privacy_flow_run_started_by(array('started_by' => '0'), array('user_ids' => array(0))), 'a run nobody started');

	$name = pg_privacy_names_pattern(array('Ali Veli'));
	$said = pg_privacy_flow_text_without('{"text":"Started by Ali Veli."}', array($name), 'Deleted customer');
	pg_assert_same('{"text":"Started by Deleted customer."}', $said);

	$scope = workspace_flows_upkeep_test_source('pg_privacy_flow_scope');
	pg_assert_contains('start_key, started_by FROM ws_flow_runs', $scope);
	pg_assert_contains('pg_privacy_flow_run_started_by($row, $scope)', $scope);
}
