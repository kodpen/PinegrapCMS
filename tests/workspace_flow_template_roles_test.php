<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flow template setting "Which column is which" and the ready
 * flow "Content calendar from a table" built on it
 * (includes/workspace/flow_templates.php), and for its setup on the canvas
 * (assets/js/workspace_flow.js).
 * The JavaScript runs in Node; skipped where Node cannot run.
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

// A table with the columns the calendar asks, as ws_flow_row_tables() gives it.
function workspace_flow_template_roles_test_table($overrides = array())
{
	return $overrides + array('id' => 3, 'name' => 'Calendar', 'edit' => true, 'columns' => array(
		array('id' => 31, 'name' => 'Subject', 'type' => 'text', 'options' => (object) array()),
		array('id' => 32, 'name' => 'Draft', 'type' => 'text', 'options' => (object) array()),
		array('id' => 33, 'name' => 'Stage', 'type' => 'status', 'options' => (object) array('choices' => array(
			array('key' => 'a1', 'label' => 'Planned'), array('key' => 'b2', 'label' => 'Drafted'), array('key' => 'c3', 'label' => 'Approved')))),
		array('id' => 34, 'name' => 'Day', 'type' => 'date', 'options' => (object) array()),
	));
}

// The same columns by their id, as ws_wtable_columns() gives them.
function workspace_flow_template_roles_test_columns()
{
	$out = array();

	foreach (workspace_flow_template_roles_test_table()['columns'] as $column) {
		$out[(string) $column['id']] = array('name' => $column['name'], 'type' => $column['type'], 'options' => json_decode(json_encode($column['options']), true));
	}

	return $out;
}

function workspace_flow_template_roles_test_template($fill = array())
{
	$list = ws_flow_templates($fill + array('me' => 5, 'today' => '2026-12-23', 'metrics' => array(), 'events' => array(), 'recap_ai' => true,
		'posts_why' => '', 'tables' => array(workspace_flow_template_roles_test_table())));

	return array_column($list, null, 'key')['content_calendar'] ?? null;
}

function workspace_flow_template_roles_test_answers($roles = array())
{
	return array('table' => 3, 'channel' => 7, 'person' => array(9),
		'roles' => $roles + array('topic' => 31, 'link' => 32, 'status' => 33, 'planned' => 'a1', 'drafted' => 'b2', 'approved' => 'c3'));
}

// The answers name the columns and choices in every box, and make a flow
// nothing is left to set in; before them no box shows a mark.
function test_workspace_flow_template_roles_fill_the_boxes()
{
	$template = workspace_flow_template_roles_test_template();

	pg_assert_true($template['usable'], (string) $template['unusable_reason']);
	pg_assert_same(array('table', 'roles', 'channel', 'person'), array_column($template['settings'], 'type'), 'the table is asked before its columns');
	pg_assert_same(array(3), $template['tables']);
	pg_assert_same(false, strpos(json_encode($template['graph']), '{{role.'), 'closed without answers no box shows a mark');

	$check = ws_flow_template_answers_check($template, workspace_flow_template_roles_test_answers(array('topic' => '31')));

	pg_assert_true($check['ok'], $check['error']);
	pg_assert_same(31, $check['values']['roles']['topic']);

	$graph = ws_flow_template_apply($template, $template['graph'], $check['values']);
	$nodes = array_column($graph['nodes'], 'config', 'id');

	pg_assert_same(array(), array_column(ws_flow_graph_check($graph), 'text'), 'it publishes');
	pg_assert_same(false, strpos(json_encode($graph), '{{role.'));
	pg_assert_same(array(array('column' => 33, 'op' => 'eq', 'value' => 'a1'), array('column' => 31, 'op' => 'not_empty', 'value' => '')), json_decode($nodes['read']['where'], true));
	pg_assert_same(array('row_id', 'cell_31'), $nodes['each']['fields']);
	pg_assert_contains('{{node.each.cell_31}}', $nodes['write']['prompt']);
	pg_assert_false($nodes['write']['publish'], 'a draft, never live by itself');
	pg_assert_same(array('33' => 'b2', '32' => '{{node.write.link}}'), array_map('strval', json_decode($nodes['drafted']['cells'], true)));
	pg_assert_same(array('33' => 'c3'), json_decode($nodes['approved']['cells'], true));
	pg_assert_same(array(3, 3, 3), array($nodes['read']['table_id'], $nodes['drafted']['table_id'], $nodes['approved']['table_id']));
}

// A role left without its column stops "Use" with a sentence that names it.
function test_workspace_flow_template_roles_each_is_answered()
{
	$template = workspace_flow_template_roles_test_template();

	foreach (ws_flow_template_roles_of($template) as $role) {
		foreach (array('', null, 'x y', '"}', '31"', array(31)) as $wrong) {
			$check = ws_flow_template_answers_check($template, workspace_flow_template_roles_test_answers(array($role['key'] => $wrong)));

			pg_assert_same(array(false, 'roles'), array($check['ok'], $check['field']), $role['key'] . ' ' . json_encode($wrong));
			pg_assert_contains('“' . $role['label'] . '”', $check['error']);
		}
	}

	foreach (array(null, 'x', array()) as $none) {
		pg_assert_same('roles', ws_flow_template_answers_check($template, array('roles' => $none) + workspace_flow_template_roles_test_answers())['field']);
	}

	pg_assert_same('roles', ws_flow_template_answers_check($template, workspace_flow_template_roles_test_answers(array('link' => 31)))['field'], 'one column for two');
	pg_assert_same('roles', ws_flow_template_answers_check($template, workspace_flow_template_roles_test_answers(array('drafted' => 'a1')))['field'], 'one status for two');
}

// What the table itself says of the columns and choices given.
function test_workspace_flow_template_roles_refusal()
{
	$template = workspace_flow_template_roles_test_template();
	$columns = workspace_flow_template_roles_test_columns();
	$refused = function ($roles, $columns) use ($template) {
		return ws_flow_template_roles_refusal($template, workspace_flow_template_roles_test_answers($roles), $columns);
	};

	pg_assert_same('', $refused(array(), $columns)['error']);
	pg_assert_same(array('roles', 422), array($refused(array('topic' => 99), $columns)['field'], $refused(array('topic' => 99), $columns)['status']), 'a column of another table');
	pg_assert_same('roles', $refused(array('topic' => 34), $columns)['field'], 'a date is no topic');
	pg_assert_contains('Stage', $refused(array('planned' => 'gone'), $columns)['error'], 'a choice the column does not have');

	unset($columns['33']);
	$none = $refused(array(), $columns);
	pg_assert_same('table', $none['field'], 'a table without a status column');
	pg_assert_contains(ws_wtable_column_types()['status'], $none['error']);

	pg_assert_same('', ws_flow_template_roles_refusal(array('settings' => array()), array('table' => 3), array())['error'], 'a template that asks none');
	pg_assert_contains('ws_flow_template_roles_refusal($template, $check[\'values\'])', pg_test_function_source('ws_flow_template_setup'));
	pg_assert_contains('ws_flow_template_roles_refusal($template, $values)', pg_test_function_source('ws_api_flows_create'));
}

// Offered while the person has a table with a column for each role; else
// listed with the columns to make.
function test_workspace_flow_template_roles_usable()
{
	$table = workspace_flow_template_roles_test_table();
	$without = function ($n) use ($table) {
		$columns = $table['columns'];
		unset($columns[$n]);

		return array('columns' => array_values($columns)) + $table;
	};
	$two = $table;
	$two['columns'][2]['options'] = (object) array('choices' => array(array('key' => 'a1', 'label' => 'Planned'), array('key' => 'b2', 'label' => 'Drafted')));

	foreach (array('no table' => array(), 'read alone' => array(array('edit' => false) + $table), 'no status column' => array($without(2)),
		'one text column' => array($without(1)), 'two statuses' => array($two)) as $why => $tables) {
		$template = workspace_flow_template_roles_test_template(array('tables' => $tables));

		pg_assert_same(array(false, 'roles', array()), array($template['usable'], $template['unusable_code'], $template['tables']), $why);
		pg_assert_contains(lang('Status') . ' (' . lang('Planned') . ', ' . lang('Drafted') . ', ' . lang('Approved') . ')', $template['unusable_reason']);
	}

	$template = workspace_flow_template_roles_test_template(array('tables' => array($without(2), array('id' => 8) + $table)));
	pg_assert_same(array(8), $template['tables'], 'only the tables that fit are offered');

	$template = workspace_flow_template_roles_test_template(array('posts_why' => 'No place.'));
	pg_assert_same(array(false, 'posts', 'No place.'), array($template['usable'], $template['unusable_code'], $template['unusable_reason']));
	pg_assert_same('ai', workspace_flow_template_roles_test_template(array('recap_ai' => false, 'posts_why' => 'No place.'))['unusable_code']);
}

// Over the API the roles are listed, and answered as in the panel.
function test_workspace_flow_template_roles_api()
{
	$template = workspace_flow_template_roles_test_template();
	$listed = ws_api_flow_template_present($template);

	pg_assert_same(array('topic', 'link', 'status', 'planned', 'drafted', 'approved'), array_column($listed['roles'], 'key'));
	pg_assert_same(array(array('text'), null), array($listed['roles'][0]['types'], $listed['roles'][0]['of']));
	pg_assert_same(array(array(), 'status'), array($listed['roles'][3]['types'], $listed['roles'][3]['of']));

	$make = function ($answers, $columns) use ($template) {
		return ws_api_flow_from_template(array($template), array('template' => 'content_calendar', 'answers' => $answers), array(), function () {
			return 'edit';
		}, function ($values, $asked) use ($columns) {
			return ws_flow_template_roles_refusal($asked, $values, $columns);
		});
	};

	pg_assert_true($make(workspace_flow_template_roles_test_answers(), workspace_flow_template_roles_test_columns())['ok']);

	$made = $make(workspace_flow_template_roles_test_answers(array('topic' => 99)), workspace_flow_template_roles_test_columns());
	pg_assert_same(array(false, 422, 'answers.roles'), array($made['ok'], $made['status'], $made['field']));
}

// The boxes a row of the calendar runs, by how its approval ended.
function test_workspace_flow_template_roles_calendar_paths()
{
	$graph = workspace_flow_template_roles_test_template()['graph'];
	$after = function ($id, $on) use ($graph) {
		$out = array();

		foreach ($graph['edges'] as $edge) {
			if (($edge['from'] === $id) && ($edge['on'] === $on)) {
				$out[] = $edge['to'];
			}
		}

		return $out;
	};

	pg_assert_same(array('approved'), $after('ask', 'approved'));

	foreach (array('rejected', 'expired', 'withdrawn', 'failed') as $on) {
		pg_assert_same(array('rework'), $after('ask', $on), $on . ' opens the task');
	}

	pg_assert_same(array('done'), $after('tell', 'failed'), 'an approved row whose message was refused is no failed row');
	pg_assert_same(array('missed'), $after('check', 'yes'), 'rows that failed are told');

	// Five rows, each at most the hours to write and to answer, end within
	// the week; and what they open stays under a run's limit in loops.
	$nodes = array_column($graph['nodes'], 'config', 'id');
	pg_assert_true($nodes['read']['limit'] * ((int) $nodes['write']['closes_in'] + (int) $nodes['ask']['closes_in']) < 7 * 24);
	pg_assert_true($nodes['read']['limit'] * 3 <= WS_FLOW_LOOP_EFFECTS_MAX);
}

// Visitors read the post, so what the model is told is in the site's
// language; what the shop's own people read is in that of who uses it.
function test_workspace_flow_template_roles_calendar_languages()
{
	$site = pg_tr_source_language();
	$other = ($site === 'tr') ? 'en' : 'tr';
	$texts = function () {
		$nodes = array_column(workspace_flow_template_roles_test_template()['graph']['nodes'], 'config', 'id');

		return array($nodes['write']['prompt'], $nodes['ask']['title'], $nodes['rework']['title'], $nodes['tell']['body'], $nodes['missed']['text']);
	};
	$in_site = pg_tr_hold_language($site, $texts);
	$in_panel = pg_tr_hold_language($other, $texts);

	pg_assert_same($in_site[0], $in_panel[0]);

	foreach (array(1, 2, 3, 4) as $n) {
		pg_assert_true($in_site[$n] !== $in_panel[$n], $in_site[$n]);
	}
}

// Another table or status column keeps each role that is still there and
// leaves the rest to be asked.
function test_workspace_flow_template_roles_follow_the_table()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$script = 'var K = { foldText: function (text) { return String(text).toLowerCase(); } };';

	foreach (array('rolesAt', 'roleOffers') as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    \}\n/s', $source, $match), $name . '() is there');
		$script .= $match[0];
	}

	$script .= 'var roles = ' . json_encode(array_map(function ($role) {
		return array('label' => ucfirst($role['key'])) + $role;
	}, ws_flow_template_roles_of(workspace_flow_template_roles_test_template()))) . ';
		var first = ' . json_encode(workspace_flow_template_roles_test_table()['columns']) . ';
		var state = { id: 53, name: "stage", type: "status", options: { choices: [{ key: "z", label: "planned" }, { key: "b2", label: "Written" }] } };
		var was = { topic: { value: 31, name: "Subject" }, link: { value: 32, name: "Draft" }, status: { value: 33, name: "Stage" },
			planned: { value: "a1", name: "Planned" }, drafted: { value: "b2", name: "Drafted" }, approved: { value: "", name: "" } };
		process.stdout.write(JSON.stringify([
			rolesAt(roles, {}, first),
			rolesAt(roles, was, first),
			rolesAt(roles, was, [{ id: 51, name: "subject", type: "text" }, { id: 52, name: "Notes", type: "text" }, state]),
			rolesAt(roles, was, [{ id: 61, name: "Subject", type: "number" }, { id: 32, name: "Draft", type: "text" }]),
			rolesAt(roles, {}, [{ id: 71, name: "TOPIC", type: "text" }, { id: 72, name: "Notes", type: "text" }])
		]));';

	$file = tempnam(sys_get_temp_dir(), 'pgroles');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	list($start, $same, $other, $plain, $named) = json_decode(implode("\n", $out), true);

	pg_assert_same(array('status' => 33, 'planned' => 'a1', 'drafted' => 'b2', 'approved' => 'c3'), $start, 'the only status column and its choices by name; which text column is asked');
	pg_assert_same(array('topic' => 31, 'link' => 32, 'status' => 33, 'planned' => 'a1', 'drafted' => 'b2'), $same, 'an emptied role stays empty');
	pg_assert_same(array('topic' => 51, 'status' => 53, 'planned' => 'z'), $other, 'kept by name, the rest asked');
	pg_assert_same(array('link' => 32), $plain, 'no status column, and a column of another type');
	pg_assert_same(array('topic' => 71), $named);
}
