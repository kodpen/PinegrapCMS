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
	pg_assert_contains('none: noRunText()', $js);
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
