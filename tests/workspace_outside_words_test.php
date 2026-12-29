<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mark of an assistant's job that knows words from outside the team
 * (includes/workspace/outside_words.php): what counts as inside, by name, and
 * that such a job publishes nothing by itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

function test_workspace_outside_words_the_list_by_name()
{
	$inside = ws_outside_words_inside();

	pg_assert_same(array('page', 'page_text', 'product', 'product_group', 'variant_set', 'offer', 'file', 'folder', 'setting', 'translation'), $inside['records']);
	pg_assert_same(array('manual', 'schedule'), $inside['starts']);
	pg_assert_same(array('constants'), $inside['boxes']);
	pg_assert_same(array('read_module', 'read_site', 'read_report', 'read_watch'), array_keys($inside['kinds']));

	foreach (array('form', 'comment', 'order', 'contact', 'task', 'label', 'all', '', 'nobody_placed_it') as $type) {
		pg_assert_true(ws_outside_words_tool('read_record', array('type' => $type)), 'a record of ' . $type);
	}

	foreach (array('read_outside_source', 'list_mail', 'read_mail_conversation', 'search_messages', 'read_posts', 'read_file', 'view_image', 'read_flow_runs', 'find_photos', 'nobody_placed_it') as $tool) {
		pg_assert_true(ws_outside_words_tool($tool, array()), $tool);
	}

	pg_assert_true(ws_outside_words_tool('read_module', array('kind' => 'form_submissions')));
	pg_assert_true(ws_outside_words_tool('read_site', array('kind' => 'comments')));
	pg_assert_true(ws_outside_words_tool('read_report', array('report' => 'search')), 'what visitors typed');
	pg_assert_true(ws_outside_words_tool('read_site', array()), 'no kind given');

	foreach (array('site_alerts', 'firewall_counts', 'backup_state', 'missing_pages', 'scheduled_jobs') as $kind) {
		pg_assert_false(ws_outside_words_tool('read_watch', array('kind' => $kind, 'days' => 7)), $kind . ' as counts');
		pg_assert_false(ws_outside_words_tool('read_watch', array('kind' => $kind, 'id' => '')), $kind . ', no id');

		foreach (array(5, '5', 0, '0', array(5), false) as $id) {
			pg_assert_true(ws_outside_words_tool('read_watch', array('kind' => $kind, 'id' => $id)), $kind . ' opened by ' . json_encode($id));
		}
	}

	pg_assert_true(ws_outside_words_tool('read_watch', array('kind' => 'a_new_kind')));
	pg_assert_false(ws_outside_words_tool('read_record', array('type' => 'Page')));
	pg_assert_false(ws_outside_words_tool('search_records', array('type' => 'product')));
	pg_assert_false(ws_outside_words_tool('read_site', array('kind' => 'menus')));
	pg_assert_false(ws_outside_words_tool('propose_page', array('title' => 'x')));

	pg_assert_false(ws_outside_words_tool('propose_bulk_change', array('type' => 'product')));
	pg_assert_true(ws_outside_words_tool('propose_bulk_change', array('type' => 'contact')), 'it answers with records people outside filled in');

	// The page and 3D tools of a job write and read what the team made.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

	foreach (array_merge(array_keys(ws_assist_design_tool_kinds()), array('read_3d_guide', 'draw_3d', 'write_document', 'propose_task', 'add_task_note', 'propose_scheduled_action', 'draft_post')) as $tool) {
		pg_assert_false(ws_outside_words_tool($tool, array('page_id' => 7)), $tool);
	}
}

function test_workspace_outside_words_what_started_and_filled_it()
{
	$graph = array('nodes' => array(array('id' => 'n1', 'kind' => 'schedule'), array('id' => 'n2', 'kind' => 'ai'), array('id' => 'n3', 'kind' => 'constants')));
	$start = function ($context, $subject = '', $instruction = 'Write a page.', $list = '') use ($graph) {
		return ws_outside_words_start(array('subject_type' => $subject), $context, $graph, $instruction, $list);
	};

	pg_assert_false($start(array('trigger' => 'schedule')), 'a schedule');
	pg_assert_false($start(array('trigger' => 'manual'), 'page', 'Go.', 'page'), 'by hand, over pages');
	pg_assert_false($start(array('trigger' => 'event', 'event' => 'product.updated'), 'product'), 'a product changed');
	pg_assert_false($start(array('trigger' => 'schedule'), '', 'About {{node.n3.city}} since {{trigger.date}}'), 'a constant');
	pg_assert_true($start(array('trigger' => 'event', 'event' => 'form.submitted')), 'a form sent');
	pg_assert_true($start(array('trigger' => 'event', 'event' => 'product.updated'), 'contact'), 'a run about a person');
	pg_assert_true($start(array('trigger' => 'schedule'), '', 'Go.', 'form'), 'a list of form records');
	pg_assert_true($start(array('trigger' => 'schedule'), '', 'About {{node.n2.answer}}'), 'a box nobody placed');

	foreach (array('web', 'mention', 'join', 'row', 'chain', 'no_order', '') as $trigger) {
		pg_assert_true($start(array('trigger' => $trigger)), 'started by ' . $trigger);
	}
}

// A flow's text variable is not placed inside, whoever wrote it last; a number
// carries no words.
function test_workspace_outside_words_a_variable_of_the_instruction()
{
	$graph = array('nodes' => array(array('id' => 'n1', 'kind' => 'manual')), 'variables' => array(
		array('name' => 'said', 'kind' => 'text', 'start' => ''), array('name' => 'sold', 'kind' => 'number', 'start' => '0')));
	$start = function ($instruction) use ($graph) {
		return ws_outside_words_start(array('subject_type' => ''), array('trigger' => 'manual'), $graph, $instruction, '');
	};
	$rows = array(
		'an application wrote'     => array('changed_by' => 7, 'changed_run' => 0),
		'a run filled from a form' => array('changed_by' => 0, 'changed_run' => 12),
	);

	foreach ($rows as $who => $by) {
		$row = $by + array('name' => 'said', 'kind' => 'text', 'num_value' => '0', 'text_value' => 'Words of ' . $who, 'changed_at' => 1);
		$values = array(WS_FLOW_VARIABLES_KEY => ws_flow_variables_now($graph['variables'], array('said' => $row)));

		pg_assert_same('Write Words of ' . $who, ws_flow_variables_fill('Write {{var.said}}', $values), 'the job is given them');
		pg_assert_true($start('Write {{var.said}}'), 'a variable ' . $who);
	}

	pg_assert_true($start('Write {{var.said|nothing yet}}'), 'with a fallback');
	pg_assert_true($start('{{var.sold}} sold: {{var.said}}'), 'after a number');
	pg_assert_true($start('Write {{var.gone}}'), 'one the graph does not declare');
	pg_assert_false($start('{{var.sold}} sold, {{var.sold|0}} of them today'), 'a number');
	pg_assert_false($start('Write a page.'), 'declared, not read by the instruction');
}

// Read from the job as it is kept, through the gate and the journal.
function test_workspace_outside_words_hold_the_publication()
{
	pg_assert_contains("\$facts['person'] = ws_outside_words_read(\$job);", pg_test_function_source('ws_assist_gate'));
	pg_assert_contains('ws_outside_words_mark($job, !$listed,', pg_test_function_source('ws_assist_tool_run'));
	pg_assert_contains('ws_outside_words_start($run,', pg_test_function_source('ws_assist_job_start'));

	$context = array('title' => function () {
		return 'Page';
	}, 'place' => function () {
		return '';
	});

	foreach (array('not_own' => 'this job did not make the draft', 'outside_words' => 'it read words from outside, so a person publishes it') as $why => $said) {
		$line = ws_assist_record_sentence(array('kind' => 'not_applied', 'values' => array('change' => 4, 'record_type' => 'page_publish', 'record_id' => 9, 'why' => $why)), $context);
		pg_assert_same($said, end($line['detail']));
	}
}
