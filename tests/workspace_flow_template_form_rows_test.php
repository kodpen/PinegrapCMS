<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready flow "Form answers into a Data table"
 * (includes/workspace/flow_templates.php) and its setup on the canvas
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

// Runs functions of workspace_flow.js in Node and returns what $body gives;
// null when Node cannot run.
function workspace_flow_template_form_rows_test_js($names, $body)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$script = '';

	foreach ($names as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    \}\n/s', $source, $match), $name . '() is there');
		$script .= $match[0];
	}

	$file = tempnam(sys_get_temp_dir(), 'pgformrows');
	file_put_contents($file, $script . 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A box is named to a screen reader by what it has: no sign stands for the
// title of a box without one.
function test_workspace_flow_template_form_rows_box_label()
{
	$out = workspace_flow_template_form_rows_test_js(array('boxLabel'), 'return [
		boxLabel("At a time", "", "12/23/2026 08:30 · Every day"),
		boxLabel("At a time", "Morning", "Every day"),
		boxLabel("Open a task", "Untitled", ""),
		boxLabel("End", "", "")
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('At a time: 12/23/2026 08:30 · Every day', 'At a time: Morning. Every day', 'Open a task: Untitled', 'End'), $out);
}

// The ready flow as offered to a person who has a form and a table for it.
function workspace_flow_template_form_rows_test_template($fill = array())
{
	$list = ws_flow_templates($fill + array('me' => 5, 'today' => '2026-12-23', 'metrics' => array(), 'events' => array('form.submitted'), 'form_rows' => true));

	return array_column($list, null, 'key')['form_rows'] ?? null;
}

// The columns of a table, as ws_wtable_columns() gives them.
function workspace_flow_template_form_rows_test_columns()
{
	return array(
		'31' => array('name' => 'Name', 'type' => 'text', 'options' => array()),
		'32' => array('name' => 'Price', 'type' => 'money', 'options' => array('decimals' => 2)),
		'33' => array('name' => 'Owner', 'type' => 'person', 'options' => array()),
		'34' => array('name' => 'Submission', 'type' => 'link', 'options' => array('kinds' => array('form'))),
	);
}

// It asks the form, the table and the columns' answers, in this order, and
// the answers make a flow nothing is left to set in.
function test_workspace_flow_template_form_rows_setup()
{
	$template = workspace_flow_template_form_rows_test_template();

	pg_assert_true($template['usable']);
	pg_assert_same(array(
		array('type' => 'form', 'targets' => array(array('start', 'page_id'), array('read', 'page_id'))),
		array('type' => 'table', 'targets' => array(array('row', 'table_id'))),
		array('type' => 'cells', 'targets' => array(array('row', 'cells'))),
	), $template['settings']);

	$check = ws_flow_template_answers_check($template, array('form' => '7', 'table' => 3, 'cells' => array('31' => 11, '32' => '21', '35' => 0)));

	pg_assert_true($check['ok'], $check['error']);
	pg_assert_same(7, $check['values']['form']);

	$graph = ws_flow_template_apply($template, $template['graph'], $check['values']);
	$nodes = array_column($graph['nodes'], 'config', 'id');

	pg_assert_same(7, $nodes['start']['page_id']);
	pg_assert_same(7, $nodes['read']['page_id']);
	pg_assert_same('{{trigger.record_id}}', $nodes['read']['id']);
	pg_assert_same(3, $nodes['row']['table_id']);
	pg_assert_same(array('31' => '{{node.read.form_answer_11}}', '32' => '{{node.read.form_answer_21}}'), array_map('strval', (array) json_decode($nodes['row']['cells'], true)));
	pg_assert_same(array('read'), ws_flow_form_answer_boxes($nodes['row']['cells'], array_column($graph['nodes'], null, 'id')), 'the row is tied to the submission');
	pg_assert_same('edit', ws_flow_template_table_need($template));
}

// Each answer left out or wrong is refused on its own setting.
function test_workspace_flow_template_form_rows_answers_refused()
{
	$template = workspace_flow_template_form_rows_test_template();
	$good = array('form' => 7, 'table' => 3, 'cells' => array('31' => 11));

	foreach (array('form' => array(0, null, 'x', array(7)), 'table' => array(0), 'cells' => array(null, 'x', array(), array('31' => 0), array('31' => 'a}}'), array('31' => array(11)), array('x' => 11), array('31' => -4))) as $type => $wrong) {
		foreach ($wrong as $value) {
			$check = ws_flow_template_answers_check($template, array($type => $value) + $good);

			pg_assert_same(array(false, $type), array($check['ok'], $check['field']), $type . ' ' . json_encode($value));
			pg_assert_true($check['error'] !== '');
		}
	}
}

// What the form and the table themselves say of the answers chosen.
function test_workspace_flow_template_form_rows_refusal()
{
	$template = workspace_flow_template_form_rows_test_template();
	$columns = workspace_flow_template_form_rows_test_columns();
	$fields = array(11 => array('id' => 11), 21 => array('id' => 21));
	$refused = function ($cells, $columns) use ($template, $fields) {
		return ws_flow_template_cells_refusal($columns, $fields, ws_flow_template_cells_text($template, $cells))['field'];
	};

	pg_assert_same('', $refused(array('31' => 11, '32' => 21), $columns));
	pg_assert_same('cells', $refused(array('99' => 11), $columns), 'no such column');
	pg_assert_same('cells', $refused(array('33' => 11), $columns), 'a person is no answer');
	pg_assert_same('cells', $refused(array('31' => 12), $columns), 'a field of another form');
	pg_assert_same('table', $refused(array('31' => 11), array_slice($columns, 0, 3, true)), 'nowhere to keep the link');

	foreach (ws_flow_template_cell_types() as $type) {
		pg_assert_true(ws_wtable_type_stores($type), $type);
	}
}

// Offered while the person has a form with answers and a table that can
// take them; else listed with what to make.
function test_workspace_flow_template_form_rows_usable()
{
	$template = workspace_flow_template_form_rows_test_template(array('form_rows' => false));

	pg_assert_same(array(false, 'form_rows'), array($template['usable'], $template['unusable_code']));
	pg_assert_contains('record link column', $template['unusable_reason']);

	$reads = array(array('kind' => 'order'), array('kind' => 'form', 'forms' => array(array('id' => 7, 'name' => 'Contact', 'outputs' => array(array('key' => 'form_answer_11'))))));
	$table = array('id' => 3, 'name' => 'Leads', 'edit' => true, 'columns' => array(array('id' => 31, 'type' => 'text', 'options' => (object) array()), array('id' => 34, 'type' => 'link', 'options' => (object) array('kinds' => array('form')))));

	pg_assert_true(ws_flow_template_form_rows_ready($reads, array($table)));
	pg_assert_false(ws_flow_template_form_rows_ready(array(), array($table)), 'no form');
	pg_assert_false(ws_flow_template_form_rows_ready($reads, array()), 'no table');
	pg_assert_false(ws_flow_template_form_rows_ready($reads, array(array('edit' => false) + $table)), 'read alone');
	pg_assert_false(ws_flow_template_form_rows_ready($reads, array(array('columns' => array($table['columns'][0])) + $table)), 'no link column');
	pg_assert_false(ws_flow_template_form_rows_ready($reads, array(array('columns' => array($table['columns'][1])) + $table)), 'nothing to write in');
}

// Over the API the same answers are taken and the same refusals met.
function test_workspace_flow_template_form_rows_api()
{
	$list = array(workspace_flow_template_form_rows_test_template());
	$params = array('template' => 'form_rows', 'answers' => array('form' => 7, 'table' => 3, 'cells' => array('31' => 11)));
	$reach = function () {
		return 'edit';
	};
	$asked = array();
	$made = ws_api_flow_from_template($list, $params, array(), $reach, function ($values) use (&$asked) {
		$asked = $values;

		return array('error' => '', 'status' => 200, 'field' => '');
	});

	pg_assert_true($made['ok']);
	pg_assert_same(array('form', 'table', 'cells'), array_keys($asked));
	pg_assert_same(7, array_column($made['data']['graph']['nodes'], 'config', 'id')['start']['page_id']);

	$made = ws_api_flow_from_template($list, $params, array(), $reach, function () {
		return array('error' => 'no', 'status' => 403, 'field' => 'form');
	});

	pg_assert_same(array(false, 403, 'answers.form'), array($made['ok'], $made['status'], $made['field']));
	pg_assert_contains('ws_flow_template_form_refusal($viewer, $values)', pg_test_function_source('ws_api_flows_create'));
	pg_assert_contains('ws_flow_template_form_refusal(', pg_test_function_source('ws_flow_template_setup'));
	pg_assert_contains('ws_flow_form_answer_forms($viewer,', pg_test_function_source('ws_flow_template_form_refusal'), 'the form is asked with the person\'s reach');
}

// The setup offers the answer named as the column is, each once.
function test_workspace_flow_template_form_rows_by_name()
{
	$out = workspace_flow_template_form_rows_test_js(array('answersByName', 'answerField'), 'K = { foldText: function (text) { return String(text).toLowerCase(); } };
		var outputs = [{ key: "form_answer_11", label: "Name" }, { key: "form_answer_12", label: "E-mail" }];
		return answersByName([{ id: 31, name: "NAME" }, { id: 32, name: "Price" }, { id: 35, name: "name" }], outputs);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(31 => 11), $out);
}

// A money cell's help says how an answer goes in; a condition compares in
// minor units and keeps its own.
function test_workspace_flow_template_form_rows_money_help()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_same(1, preg_match('/\n    function cellField\(.*?\n    \}\n/s', $script, $cell));
	pg_assert_contains("t('fl_rows_cell_money_help')", $cell[0]);
	pg_assert_same(1, preg_match('/\n    function whereValueField\(.*?\n    \}\n/s', $script, $where));
	pg_assert_contains("t('fl_rows_money_help')", $where[0]);
}

// The setup opens where a chosen box's settings stand, and placing the flow
// chooses its first box: the box is let go before the setup is shown.
function test_workspace_flow_template_form_rows_setup_uncovered()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_same(1, preg_match('/\n    function setupPanel\(.*?\n    \}\n/s', $script, $panel));

	$let_go = strpos($panel[0], 'select(null);');

	pg_assert_true(($let_go !== false) && ($let_go < strpos($panel[0], "ui.setup.classList.remove('d-none')")));
}
