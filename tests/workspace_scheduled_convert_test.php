<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for every scheduled action becoming a flow
 * (includes/workspace/scheduled_convert.php): the rule that keeps starting
 * the converted action, the drawing the flow takes without refusing it,
 * and, read from the source, how a row is taken, written and given back.
 * The conversion itself needs a database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_convert.php');

// A function's source without its comments.
function ws_scheduled_convert_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());
	$source = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	return (string) preg_replace('~^\s*(//|\*|/\*).*$~m', '', $source);
}

// The "when" stays on the action; its conditions are the flow's boxes.
function test_workspace_scheduled_convert_rules()
{
	$at = array('type' => 'at', 'date' => '2026-11-02', 'time' => '09:00', 'repeat' => 'weekly');

	pg_assert_same(array($at), ws_scheduled_convert_rules(array(array('type' => 'workday'), $at, array('type' => 'hours', 'from' => '09:00'))));
	pg_assert_same(array(array('type' => 'event', 'event' => 'order.created')), ws_scheduled_convert_rules(array(array('type' => 'event', 'event' => 'order.created'))));
	pg_assert_same(array(array('type' => 'join', 'channel_id' => 0)), ws_scheduled_convert_rules(array(array('type' => 'join', 'channel_id' => 0))));
	pg_assert_same(array(array('type' => 'trigger')), ws_scheduled_convert_rules(array(array('type' => 'trigger'))));
	pg_assert_same(array(array('type' => 'trigger')), ws_scheduled_convert_rules(array(array('type' => 'workday'))), 'none: by hand and by a chain');
	pg_assert_same(array(array('type' => 'trigger')), ws_scheduled_convert_rules(null));
}

// What the conversion draws is a flow the store takes: a time with
// conditions and follow-ups, by hand, an event, a join, the action
// starting itself again.
function test_workspace_scheduled_convert_drawings_have_no_problems()
{
	$rows = array(
		array('name' => 'Monday', 'rules' => array(
				array('type' => 'at', 'date' => '2026-11-02', 'time' => '09:00', 'repeat' => 'weekly', 'every' => 1, 'days' => array(1)),
				array('type' => 'workday'),
			), 'action' => array('type' => 'post', 'channel_id' => 4, 'body' => 'Hello'),
			'follow' => array(
				array('on' => 'failed', 'do' => array('type' => 'notify', 'user_ids' => array(7), 'text' => 'Why: {{result}}')),
				array('on' => 'skipped', 'do' => array('type' => 'notify', 'user_ids' => array(7), 'text' => 'Skipped')),
			)),
		array('name' => 'By hand', 'rules' => array(array('type' => 'trigger')),
			'action' => array('type' => 'task', 'title' => 'Call', 'description' => '', 'priority' => 'high', 'assignees' => array(3), 'channel_id' => 0, 'due_in' => 2), 'follow' => array()),
		array('name' => 'Orders', 'rules' => array(array('type' => 'event', 'event' => 'order.created', 'status' => '', 'page_id' => 0, 'channel_id' => 0)),
			'action' => array('type' => 'trigger', 'target_id' => 12, 'delay' => 5), 'follow' => array()),
		array('name' => 'Welcome', 'rules' => array(array('type' => 'join', 'channel_id' => 9)),
			'action' => array('type' => 'post', 'channel_id' => -1, 'body' => 'Welcome'),
			'follow' => array(array('on' => 'failed', 'do' => array('type' => 'trigger', 'target_id' => 30, 'delay' => 10)))),
	);

	foreach ($rows as $data) {
		$made = ws_flow_graph_from_scheduled($data, array(), 30);

		// ws_flow_problems() without the record kinds of a manual start box,
		// which need the database and are '' here.
		$problems = array_values(array_filter(ws_flow_graph_check($made['graph']), function ($problem) {
			return empty($problem['warning']);
		}));

		pg_assert_same(array(), $problems, $data['name']);
	}
}

// The action told its owner nothing of a run that went well, and told of a
// failure itself (ws_scheduled_report()): its flow adds no line per run.
function test_workspace_scheduled_convert_keeps_the_owner_as_quiet()
{
	$starts = array(
		'schedule' => array(array('type' => 'at', 'date' => '2026-11-02', 'time' => '09:00', 'repeat' => 'daily', 'every' => 1)),
		'manual'   => array(array('type' => 'trigger')),
		'event'    => array(array('type' => 'event', 'event' => 'order.created', 'status' => '', 'page_id' => 0, 'channel_id' => 0)),
		'join'     => array(array('type' => 'join', 'channel_id' => 9)),
	);

	foreach ($starts as $name => $rules) {
		$drawn = ws_flow_graph_normalize(ws_flow_graph_from_scheduled(array('name' => $name, 'rules' => $rules,
			'action' => array('type' => 'post', 'channel_id' => 4, 'body' => 'Hello'), 'follow' => array()), array(), 5)['graph']);

		pg_assert_same('every', ws_flow_tell_of($drawn), $name . ': a flow a person draws of it tells every run');

		$quiet = ws_scheduled_convert_quiet($drawn);

		pg_assert_same('never', ws_flow_tell_of($quiet), $name);
		pg_assert_same($quiet, ws_flow_graph_normalize($quiet), $name . ': the store keeps the choice');
		pg_assert_same(array(), ws_flow_problems($quiet), $name);
	}

	pg_assert_same(null, ws_scheduled_convert_quiet(null));
	pg_assert_contains('ws_scheduled_convert_quiet(', ws_scheduled_convert_test_source('ws_scheduled_convert_drawing'));
}

// Taken with the run lock, owned by the creator with no home channel, the
// anchor written last on a row still without a flow, undone otherwise; the
// driver converts before it runs anything.
function test_workspace_scheduled_convert_wiring()
{
	$convert = ws_scheduled_convert_test_source('ws_scheduled_convert');

	pg_assert_contains("AND running_at < '\" . (\$now - WS_SCHEDULED_LOCK)", $convert);
	pg_assert_contains("VALUES ('\" . \$owner . \"', 0, '\" . e(\$name) . \"', 'live'", $convert);
	pg_assert_contains("anchor = 'converted'", $convert);
	pg_assert_contains("WHERE id = '\" . (int) \$row['id'] . \"' AND flow_id = 0\");", $convert);
	pg_assert_contains("DELETE FROM ws_flows WHERE id = '\" . \$flow_id . \"'", $convert);
	pg_assert_contains('$made = ws_scheduled_convert_drawing($row);', $convert);
	pg_assert_contains("!empty(\$made['problems'])", $convert);

	$drawing = ws_scheduled_convert_test_source('ws_scheduled_convert_drawing');

	pg_assert_contains('ws_change_viewer_for_id($owner)', $drawing, 'drawn as its creator sees it');
	pg_assert_contains('ws_flow_graph_from_scheduled(ws_scheduled_form_data($viewer, $row), ws_scheduled_money_metrics(), (int) $row[\'id\'])', $drawing);
	pg_assert_contains('ws_flow_problems($graph)', $drawing);
	pg_assert_contains('ws_scheduled_completes_any($row)', $drawing, 'a step that completes a submission keeps the action as it is');
	pg_assert_contains('ws_change_form_scheduled_refusal()', $drawing, 'and Edit says why');

	$due = ws_scheduled_convert_test_source('ws_scheduled_convert_due_query');

	pg_assert_contains("kind = 'action' AND flow_id = 0 AND anchor = ''", $due);
	pg_assert_false(strpos($due, "'cancelled'") !== false, 'a cancelled action is not converted');
	pg_assert_contains('ws_scheduled_convert_due();', ws_scheduled_convert_test_source('ws_scheduled_run'));
}

// The ways in open the canvas: Duplicate copies a converted action's flow
// and draws any other as conversion does, its own retry kept; neither
// opens the form, a note gets no new one, and the composer has no window
// of its own for scheduled work: it is set up on the canvas.
function test_workspace_scheduled_flow_copy_wiring()
{
	$copy = ws_scheduled_convert_test_source('ws_scheduled_flow_copy');

	pg_assert_contains('ws_flow_graph_of($flow)', $copy);
	pg_assert_contains("ws_flow_graph_from_scheduled(ws_scheduled_form_data(\$viewer, \$row), ws_scheduled_money_metrics(), (int) \$row['id'])", $copy);
	pg_assert_contains('ws_scheduled_flow_home(', $copy);
	pg_assert_false(strpos($copy, 'note_id') !== false, 'a note keeps no new ones');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_false(strpos($js, 'ws_flow_scheduled_new') !== false, 'no Scheduled flow window');
	pg_assert_false(function_exists('ws_scheduled_flow_new') || function_exists('ws_scheduled_flow_sketch'), 'nor the functions of its route');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'), "'ws_flow_scheduled_new'") !== false, 'nor its panel action');
	pg_assert_contains("api('ws_flow_scheduled_copy', { id: item.id })", $js);
	pg_assert_false(strpos($js, 'scheduledForm({ note_id') !== false, 'the note toolbar has no entry');
}

// Edit on a card of a row not converted yet tries the conversion again and
// opens its flow; a row the flow still refuses answers its problems, once
// each, and Duplicate is offered. The old form is opened from nowhere.
function test_workspace_scheduled_flow_edit()
{
	pg_assert_same(array('The post box has no text.', 'No channel.'), ws_scheduled_flow_edit_problems(array(
		array('code' => 'bad_config', 'text' => 'The post box has no text.'),
		array('code' => 'bad_config', 'text' => ' The post box has no text. '),
		array('code' => 'no_start', 'text' => ''),
		array('code' => 'bad_config', 'text' => 'No channel.'),
	)));
	pg_assert_same(array(), ws_scheduled_flow_edit_problems(null));

	$edit = ws_scheduled_convert_test_source('ws_scheduled_flow_edit');

	pg_assert_contains('ws_scheduled_convert($id);', $edit, 'the conversion tried again');
	pg_assert_contains("((string) (\$row['anchor'] ?? '') === '')", $edit, 'never a hidden anchor');
	pg_assert_contains("ws_scheduled_convert_drawing(\$row)['problems']", $edit, 'the problems as the conversion found them');

	$route = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($route, "case 'ws_flow_scheduled_edit':");

	pg_assert_true($start !== false, 'the route');
	$route = substr($route, $start, strpos($route, 'return ws_action_ok(ws_scheduled_flow_edit($scheduled));', $start) - $start);
	pg_assert_contains('ws_can_schedule($viewer)', $route);
	pg_assert_contains("array('active', 'paused', 'failed')", $route, 'only a row its card lets edit');
	pg_assert_contains("'ws_flow_scheduled_edit'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'));

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("api('ws_flow_scheduled_edit', { id: id })", $js);
	pg_assert_contains("ask(result.message, t('sa_duplicate'), false, list)", $js);
	pg_assert_contains('scheduledEdit(item.id, edit);', $js, 'Edit on the card');
	pg_assert_contains('scheduledEdit(data.item.id, event && event.currentTarget);', $js, 'Edit on the read-only drawing');
	pg_assert_same(0, preg_match('/scheduledForm\((null|\{\}), /', $js), 'no card, drawing or list opens the form');
}

// More refused rows than one read takes no longer hide the row after them:
// the read leaves out the refused rows not due again, and a pass tries the
// rows never refused first.
function test_workspace_scheduled_convert_refused_rows_do_not_starve()
{
	$now = 1800000000;
	$rows = array();

	for ($id = 1; $id <= 250; $id++) {
		$rows[] = array('id' => $id, 'updated_at' => $now - 3600, 'convert_refused_at' => $now - 60);
	}

	$rows[] = array('id' => 251, 'updated_at' => $now - 10, 'convert_refused_at' => 0);

	pg_assert_same(array(251), ws_scheduled_convert_pick($rows, $now), 'the new row is tried, the refused ones are not');

	$again = array(
		array('id' => 3, 'updated_at' => $now - 10, 'convert_refused_at' => $now - 100),
		array('id' => 9, 'updated_at' => 0, 'convert_refused_at' => 0),
		array('id' => 5, 'updated_at' => 0, 'convert_refused_at' => 0),
	);

	pg_assert_same(array(5, 9, 3), ws_scheduled_convert_pick($again, $now), 'never refused first, each by id');
	pg_assert_same(200, count(ws_scheduled_convert_pick(array_map(function ($id) {
		return array('id' => $id, 'updated_at' => 0, 'convert_refused_at' => 0);
	}, range(1, 300)), $now)), 'the read limit stays 200');

	$sql = ws_scheduled_convert_due_query($now, true);

	pg_assert_contains("kind = 'action' AND flow_id = 0 AND anchor = ''", $sql);
	pg_assert_contains("convert_refused_at = 0 OR updated_at > convert_refused_at", $sql);
	pg_assert_contains("OR convert_refused_at < '" . ($now - 86400) . "'", $sql);
	pg_assert_contains('ORDER BY (convert_refused_at > 0), id LIMIT 200', $sql);
	pg_assert_false(strpos(ws_scheduled_convert_due_query($now, false), 'convert_refused_at') !== false, 'a site before the step reads no new column');
	pg_assert_contains('ws_scheduled_convert_pick($rows, $now)', ws_scheduled_convert_test_source('ws_scheduled_convert_due'));
}

// A refused row is marked and not tried again on the next pass; a row
// changed after the refusal is, and so is one refused more than a day ago.
function test_workspace_scheduled_convert_refused_retry()
{
	$now = 1800000000;

	pg_assert_true(ws_scheduled_convert_tried(array('id' => 1, 'updated_at' => $now - 500, 'convert_refused_at' => 0), $now), 'never refused');
	pg_assert_false(ws_scheduled_convert_tried(array('id' => 1, 'updated_at' => $now - 500, 'convert_refused_at' => $now - 5), $now), 'refused on the pass before');
	pg_assert_false(ws_scheduled_convert_tried(array('id' => 1, 'updated_at' => $now - 5, 'convert_refused_at' => $now - 5), $now), 'changed in the second of the refusal');
	pg_assert_true(ws_scheduled_convert_tried(array('id' => 1, 'updated_at' => $now - 4, 'convert_refused_at' => $now - 5), $now), 'changed after the refusal');
	pg_assert_false(ws_scheduled_convert_tried(array('id' => 1, 'updated_at' => 0, 'convert_refused_at' => $now - 86400), $now), 'a day exactly');
	pg_assert_true(ws_scheduled_convert_tried(array('id' => 1, 'updated_at' => 0, 'convert_refused_at' => $now - 86401), $now), 'more than a day ago');

	$convert = ws_scheduled_convert_test_source('ws_scheduled_convert');
	$mark = strpos($convert, "SET convert_refused_at = '\" . \$now . \"'");

	pg_assert_true($mark !== false, 'the refusal is stamped');
	pg_assert_true($mark > strpos($convert, "!empty(\$made['problems'])"), 'only where the flow refuses the drawing');
	pg_assert_contains('if (ws_scheduled_convert_refusal_ready()) {', $convert, 'safe before the step');
	pg_assert_contains("pg_schema_has('ws_scheduled_actions', 'convert_refused_at')", ws_scheduled_convert_test_source('ws_scheduled_convert_refusal_ready'));

	$step = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains("install_add_column('ws_scheduled_actions', 'convert_refused_at', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step);
	pg_assert_contains('upgrade_2026_11_0_ws_convert_refused();      // 11.0.319', $step);
}
