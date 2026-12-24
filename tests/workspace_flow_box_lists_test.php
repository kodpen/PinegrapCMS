<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lists the boxes of the workspace's flows choose from
 * (includes/workspace/flow_box_lists.php): each reason a list is empty says
 * who ends it and leads there, a chosen value that is gone is kept and said,
 * and the box, the problems, publishing, a run and a draft's note share one
 * sentence. Read from the source where a function runs a query.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The lists, each with a box that chooses from it: kind, setting, settings.
function workspace_flow_box_lists_test_boxes()
{
	return array(
		'tables'      => array('rows_get', 'table_id', array()),
		'tables_edit' => array('row_add', 'table_id', array()),
		'groups'      => array('contact_group', 'group_id', array()),
		'mail_groups' => array('email', 'group_id', array('recipient' => 'group')),
		'list_pages'  => array('list_records', 'page_id', array()),
		'reads'       => array('record_get', 'record', array('id' => '4')),
		'agents'      => array('agent', 'agent_id', array('prompt' => 'Look.')),
		'mcp'         => array('mcp', 'server_id', array()),
		'targets'     => array('start_action', 'target_id', array()),
	);
}

// Why a list is empty from the facts a test changes.
function workspace_flow_box_lists_test_reason($list, $facts = array())
{
	return ws_flow_list_reason($list, $facts + array('workspace' => true, 'ready' => true, 'may' => true, 'staff' => true, 'misfit' => ''));
}

// Every reason of a list is a sentence of its own, and says who can do
// something about it.
function test_workspace_flow_box_lists_reasons()
{
	$cases = array(
		'tables'      => array(array('none', 'data', array())),
		'tables_edit' => array(array('none', 'data', array()), array('fit', 'data', array('misfit' => 'access')), array('fit', 'data', array('misfit' => 'columns'))),
		'groups'      => array(array('person', '', array('may' => false)), array('person', '', array('staff' => false)), array('fit', 'groups', array('misfit' => 'rules')), array('none', 'groups', array())),
		'mail_groups' => array(array('none', 'groups', array()), array('person', '', array('staff' => false))),
		'list_pages'  => array(array('none', 'studio', array()), array('fit', 'studio', array('misfit' => 'pages'))),
		'reads'       => array(array('person', '', array())),
		'agents'      => array(array('none', 'ws-agents', array()), array('fit', 'channels', array('misfit' => 'channel'))),
		'mcp'         => array(array('none', 'ws-mcp', array()), array('fit', 'ws-mcp', array('misfit' => 'tools')), array('person', 'mcp', array('misfit' => 'account')), array('person', '', array('may' => false))),
		'targets'     => array(array('none', '', array()), array('person', '', array('may' => false))),
	);

	pg_assert_same(array_keys(workspace_flow_box_lists_test_boxes()), array_keys($cases));

	foreach ($cases as $list => $reasons) {
		$said = array();

		foreach ($reasons as $case) {
			$why = workspace_flow_box_lists_test_reason($list, $case[2]);
			pg_assert_same(array($case[0], $case[1]), array($why['kind'], $why['to']), $list . ' ' . json_encode($case[2]));
			$said[] = $why['text'];
		}

		pg_assert_same(count($said), count(array_unique($said)), $list . ': each reason its own sentence');
		pg_assert_false(in_array(ws_flow_list_gone($list), $said, true), $list);
	}

	foreach (array('tables', 'agents', 'mcp', 'targets') as $list) {
		pg_assert_same(array('kind' => 'off', 'text' => ws_flow_workspace_off_text(), 'to' => 'features'), workspace_flow_box_lists_test_reason($list, array('workspace' => false, 'ready' => false)), $list);
		pg_assert_same('update', workspace_flow_box_lists_test_reason($list, array('ready' => false))['to'], $list);
	}

	pg_assert_same('none', workspace_flow_box_lists_test_reason('groups', array('workspace' => false))['kind'], 'contacts need no Workspace');
}

// Which boxes choose from which list, and what they have chosen.
function test_workspace_flow_box_lists_choice()
{
	foreach (workspace_flow_box_lists_test_boxes() as $list => $box) {
		$found = ws_flow_box_choice(array('kind' => $box[0], 'config' => $box[2]));
		pg_assert_same($list, $found['list'] ?? null, $box[0]);
		pg_assert_same('', $found['chosen']);
		pg_assert_same('', ws_flow_box_choice(array('kind' => $box[0], 'config' => array($box[1] => 0) + $box[2]))['chosen'], $box[0] . ': 0 is none');
		pg_assert_same('12', ws_flow_box_choice(array('kind' => $box[0], 'config' => array($box[1] => 12) + $box[2]))['chosen']);
	}

	foreach (array('row' => 'tables', 'row_get' => 'tables', 'row_set' => 'tables_edit') as $kind => $list) {
		pg_assert_same($list, ws_flow_box_choice(array('kind' => $kind))['list'], $kind);
	}

	pg_assert_same(null, ws_flow_box_choice(array('kind' => 'email', 'config' => array('recipient' => 'typed'))), 'an e-mail to an address chooses no group');
	pg_assert_same(null, ws_flow_box_choice(array('kind' => 'task')));
}

// The problems of a draft: the reason, or that the value is gone, in the
// place of the sentence that only asks for the choice, never beside it.
function test_workspace_flow_box_lists_problems()
{
	$viewer = array('id' => 3, 'role' => 1, 'member' => true);

	foreach (workspace_flow_box_lists_test_boxes() as $list => $box) {
		foreach (array(0, ($list === 'reads') ? 'order' : 12) as $chosen) {
			$graph = ws_flow_graph_normalize(array('nodes' => array(
				array('id' => 'm', 'kind' => 'manual'),
				array('id' => 'b', 'kind' => $box[0], 'config' => array($box[1] => $chosen) + $box[2]),
			), 'edges' => array(array('from' => 'm', 'to' => 'b', 'on' => 'next'))));
			$plain = ws_flow_graph_check($graph);
			$asked = array();
			$given = ws_flow_list_problems($plain, $graph, $viewer, function ($viewer, $list, $chosen) use (&$asked) {
				$asked[] = array($list, $chosen);

				return 'The reason.';
			}, true);
			$texts = array_column($given, 'text');

			pg_assert_same(array(array($list, $chosen ? (string) $chosen : '')), $asked, $box[0]);
			pg_assert_same(1, count(array_filter($texts, function ($text) {
				return strpos($text, 'The reason.') !== false;
			})), $box[0]);

			foreach ($texts as $text) {
				pg_assert_false((bool) preg_match('/needs (the table|the contact group|the list page|the kind of record|the agent|the channel|the MCP server|the scheduled action)/', $text), $box[0] . ': ' . $text);
			}

			pg_assert_same($plain, ws_flow_list_problems($plain, $graph, $viewer, function () {
				return '';
			}, true), $box[0] . ': nothing wrong, nothing changed');
		}
	}

	$graph = ws_flow_graph_normalize(array('nodes' => array(array('id' => 's', 'kind' => 'row')), 'edges' => array()));
	$texts = array_column(ws_flow_list_problems(ws_flow_graph_check($graph), $graph, $viewer, function () {
		return 'The reason.';
	}, true), 'text');
	pg_assert_false((bool) preg_grep('/needs the table/', $texts), 'a start box too');

	$gone = array(ws_flow_problem('start_gone', 's', null, 'Its table was deleted.'));
	pg_assert_same(array('bad_config'), array_column(ws_flow_list_problems($gone, $graph, $viewer, function () {
		return 'The reason.';
	}, true), 'code'), 'a deleted table is said once');
}

// A box refused whole is left to that refusal, and an owner who is gone is
// asked nothing.
function test_workspace_flow_box_lists_problems_left_out()
{
	$graph = ws_flow_graph_normalize(array('nodes' => array(array('id' => 'b', 'kind' => 'mcp'), array('id' => 'g', 'kind' => 'contact_group')), 'edges' => array()));
	$asked = array();
	$refusal = function ($viewer, $list) use (&$asked) {
		$asked[] = $list;

		return '';
	};

	ws_flow_list_problems(array(), $graph, array('id' => 3, 'role' => 1, 'member' => true), $refusal, false);
	pg_assert_same(array('groups'), $asked, 'with the Workspace off the MCP box says that');

	$asked = array();
	ws_flow_list_problems(array(), $graph, array('id' => 4, 'role' => 3, 'member' => true), $refusal, true);
	ws_flow_list_problems(array(), $graph, null, $refusal, true);
	pg_assert_same(array(), $asked);
}

// A table with no column that keeps what is written is no choice of a box
// that writes, on the canvas, in the palette or here.
function test_workspace_flow_box_lists_writable_table()
{
	$table = function ($edit, $types) {
		return array('id' => 1, 'edit' => $edit, 'columns' => array_map(function ($type) {
			return array('type' => $type);
		}, $types));
	};

	pg_assert_true(ws_flow_table_writable($table(true, array('formula', 'text'))));
	pg_assert_false(ws_flow_table_writable($table(true, array('formula', 'lookup', 'rollup'))));
	pg_assert_false(ws_flow_table_writable($table(true, array())));
	pg_assert_false(ws_flow_table_writable($table(false, array('text'))));
}

// A draft says each reason once, before everything else.
function test_workspace_flow_box_lists_notes()
{
	$graph = ws_flow_graph_normalize(array('nodes' => array(array('id' => 'a', 'kind' => 'record_get'), array('id' => 'b', 'kind' => 'record_get'), array('id' => 'c', 'kind' => 'contact_group')), 'edges' => array()));
	$viewer = array('id' => 3, 'role' => 1, 'member' => true);
	$asked = array();

	pg_assert_same(array('No groups.'), ws_flow_empty_notes($viewer, $graph, function ($viewer, $list) use (&$asked) {
		$asked[] = $list;

		return ($list === 'groups') ? array('kind' => 'none', 'text' => 'No groups.', 'to' => '') : null;
	}));
	pg_assert_same(array('reads', 'groups'), $asked);

	foreach (array('ws_flow_draft_proposal_row', 'ws_flow_ai_sketch') as $function) {
		pg_assert_contains('ws_flow_empty_notes(', pg_test_function_source($function), $function);
	}
}

// One sentence everywhere: each check asks this file, and so do the three
// places that list a draft's problems.
function test_workspace_flow_box_lists_one_wording()
{
	foreach (array('ws_step_row_check' => 'tables_edit', 'ws_step_row_get_check' => 'tables', 'ws_step_rows_get_check' => 'tables', 'ws_flow_row_check' => 'tables', 'ws_step_contact_group_check' => 'groups',
		'ws_flow_mail_group_refusal_for' => 'mail_groups', 'ws_step_list_records_check' => 'list_pages', 'ws_step_record_get_check' => 'reads', 'ws_step_agent_check' => 'agents', 'ws_step_mcp_check' => 'mcp', 'ws_scheduled_action_input' => 'targets') as $function => $list) {
		pg_assert_contains("ws_flow_list_refusal(\$viewer, '" . $list . "',", pg_test_function_source($function), $function);
	}

	foreach (array('ws_flow_draft_checks', 'ws_flow_save_check', 'ws_flow_publish_check') as $function) {
		pg_assert_contains('ws_flow_list_problems(', pg_test_function_source($function), $function);
	}
}

// What the field draws: a select while the list holds something, the reason
// alone while it does not; a chosen value is kept by its name or number.
function test_workspace_flow_box_lists_field()
{
	$js = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$where = preg_match('/\n    function listWhere\([^)]*\) \{\n.*?\n    \}\n/s', $js, $match) ? $match[0] : '';

	pg_assert_true($where !== '', 'listWhere() is in workspace_flow.js');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pglist');
	file_put_contents($file, $where . '
var empty = { why: { text: "None." }, gone: "Gone.", unfit: { 7: { name: "@docs", text: "" }, 8: { name: "Stock", text: "No column." } } };
var full = { why: null, gone: "Gone.", unfit: empty.unfit };
var items = [[1, "One"]];
console.log(JSON.stringify([listWhere([], 0, empty, "Pick"), listWhere([], 12, empty, "Pick"), listWhere(items, 1, full, "Pick"), listWhere(items, 12, full, "Pick"),
    listWhere(items, 8, full, "Pick"), listWhere([], 7, empty, "Pick"), listWhere([], 12, {}, "Pick"), listWhere(items, "", full, "Pick"), listWhere(items, "order", full, "Pick")]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$read = json_decode(implode('', $out), true);
	$pick = array(0, 'Pick');
	$one = array(1, 'One');

	pg_assert_same(array('options' => null, 'note' => 'None.', 'name' => ''), $read[0] ?? null);
	pg_assert_same(array('options' => null, 'note' => 'None.', 'name' => '#12'), $read[1] ?? null, 'an empty list keeps what is chosen');
	pg_assert_same(array('options' => array($pick, $one), 'note' => '', 'name' => '#1'), $read[2] ?? null);
	pg_assert_same(array('options' => array($pick, $one, array(12, '#12')), 'note' => 'Gone.', 'name' => '#12'), $read[3] ?? null);
	pg_assert_same(array('options' => array($pick, $one, array(8, 'Stock')), 'note' => 'No column.', 'name' => 'Stock'), $read[4] ?? null, 'one the person knows of is named');
	pg_assert_same(array('options' => array($pick, array(7, '@docs')), 'note' => '', 'name' => '@docs'), $read[5] ?? null, 'one that runs all the same is no gone value');
	pg_assert_same('', $read[6]['note'] ?? null, 'somebody given no lists is told nothing of theirs');
	pg_assert_same(array($pick, $one), $read[7]['options'] ?? null);
	pg_assert_same('order', $read[8]['name'] ?? null);

	// Every list the canvas draws is one the server speaks for.
	preg_match_all("/listChoice\\('([a-z_]+)'|tableChoice\\(node, '([a-z_]+)'/", $js, $drawn);
	$drawn = array_unique(array_filter(array_merge($drawn[1], $drawn[2])));
	$lists = array_keys(workspace_flow_box_lists_test_boxes());
	sort($drawn);
	sort($lists);
	pg_assert_same($lists, $drawn);
}
