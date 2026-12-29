<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way an assistant finds a record search_records does not read:
 * the tool named for its kind (ws_ai_kind_finders(),
 * includes/workspace/ai_everyday_words.php), told only to who may change the
 * kind, the ids it gives noted as read, and an address of the 404 log searched, marked as read and told by
 * read_report (includes/workspace/report_ai.php, report_ai_lists.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai_lists.php');

// Every kind a site with all modules has, as change_kinds_all.php prints it.
function workspace_ai_kind_finders_kinds()
{
	static $kinds = null;

	if ($kinds === null) {
		$kinds = (array) json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>&1'), true);
	}

	return $kinds;
}

// The functions that ask the catalogue and the person's right, with both
// answered here.
function workspace_ai_kind_finders_told($function, $type, $may = true)
{
	if (!function_exists('wakf_ws_ai_kind_not_read')) {
		$code = 'function wakf_ws_change_types() { return array("redirect" => array("tag" => ""), "own_plan" => array("tag" => ""), "page_text" => array("tag" => "page"), "setting" => array("tag" => "")); }
			function wakf_ws_change_allowed($viewer, $type) { return !empty($viewer["may"]); } ';

		foreach (array('ws_ai_kind_found_with', 'ws_ai_kind_way_out', 'ws_ai_kind_not_read', 'ws_ai_kind_guessed') as $name) {
			$code .= pg_test_function_source($name) . "\n";
		}

		eval(preg_replace('/(?<![A-Za-z0-9_])(ws_ai_kind_found_with|ws_ai_kind_way_out|ws_ai_kind_not_read|ws_ai_kind_guessed|ws_change_types|ws_change_allowed)\(/', 'wakf_$1(', $code));
	}

	return call_user_func('wakf_' . $function, $type, array('id' => 5, 'may' => $may));
}

// A kind without a tag that search_records does not read has a row, and a
// row names a tool there is.
function test_workspace_ai_kind_finders_leave_no_kind_in_a_circle()
{
	$kinds = workspace_ai_kind_finders_kinds();
	pg_assert_true(isset($kinds['redirect'], $kinds['plan_item']), 'every kind');

	preg_match_all("/\\\$add\('(\w+)'/", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php'), $tags);
	$read = array_merge($tags[1], array_keys(ws_record_site_kind_info()), array_keys(ws_record_ai_kind_labels()),
		// Read where their tables are there; the memory has tools of its own, the settings and the maintenance page are one record each.
		array('glossary_term', 'bundle_publish', 'page_restore', 'memory_record', 'setting', 'maintenance_page'));
	$left = array();

	foreach ($kinds as $kind => $type) {
		if (array_diff($type['actions'], array('create')) && ($type['tag'] === '') && !in_array($kind, $read, true) && !isset(ws_ai_kind_finders()[$kind])) {
			$left[] = $kind;
		}
	}

	pg_assert_same(array(), $left, 'found by no tool that is told');

	foreach (ws_ai_kind_finders() as $kind => $finder) {
		pg_assert_true(isset($kinds[$kind]), $kind . ' is a kind');
		pg_assert_true((bool) preg_match('/^(\w+)/', $finder, $tool) && in_array($tool[1], ws_ai_tool_names(), true), $kind . ': ' . $finder);
	}

	preg_match_all('/read_module (\w+)/', implode(' ', ws_ai_kind_finders()), $modules);
	pg_assert_same(array(), array_values(array_diff($modules[1], array_keys(ws_ai_module_reads_catalogue()))));
}

// What notes the ids a kind's finder gives: a read_module answer, run through
// what the tool runs it through, or the function that reads. A list is the
// answer's rows; a kind with a tag of its own is noted under it.
function workspace_ai_kind_finders_notes()
{
	$rows = array('data' => array(array('id' => 7), array('id' => 9)));
	$parts = array('time' => array(array('id' => 7), array('id' => 9))) + $rows;

	return array(
		'redirect'       => 'ws_report_ai_seen_addresses',
		'erp_make'       => $rows,
		'plan_item'      => $rows,
		'flow_state'     => 'ws_flow_ai_read',
		'keeper_rhythm'  => 'ws_keeper_rhythm_listed',
		'mail_state'     => 'ws_mail_ai_list',
		'own_plan'       => 'ws_ai_own_plans_tool_run',
		// The finder is the message's: read_channel, search_messages, decisions.
		'message_mark'   => $rows,
		'message_task'   => $rows,
		'approval'       => $rows,
		'message_file'   => 'ws_ai_file_tool_run',
		'task_note_edit' => $parts,
		'task_time'      => $parts,
		'task_restore'   => $rows,
		'board_column'   => $rows,
		'board_field'    => array('fields' => $rows['data']),
		'board_statuses' => array('channel' => '<#channel:7>'),
		'note_keep'      => 'ws_ai_nk_seen',
		'note_group'     => 'ws_ai_nk_seen',
		'group_members'  => 'ws_ai_content_rows',
	);
}

// The ids a finder gives are noted as read, or the change it was read for is
// refused as a guess however often it is read.
function test_workspace_ai_kind_finders_note_what_they_give()
{
	$notes = workspace_ai_kind_finders_notes();
	$kinds = workspace_ai_kind_finders_kinds();
	pg_assert_same(array(), array_values(array_diff(array_keys(ws_ai_kind_finders()), array_keys($notes))), 'a new kind says here what notes its ids');
	pg_assert_same(array(), array_values(array_diff(array_keys($notes), array_keys(ws_ai_kind_finders()))), 'and one that is gone does not');

	foreach (ws_ai_kind_finders() as $kind => $finder) {
		$module = preg_match('/read_module (\w+)/', $finder, $named) ? $named[1] : '';
		pg_assert_same($module !== '', is_array($notes[$kind]), $kind . ': ' . $finder);

		if ($module === '') {
			$source = '';

			foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
				$code = (string) file_get_contents($file);

				if (preg_match('/^function ' . $notes[$kind] . '\(.*?^}/ms', $code, $found)) {
					$source = $found[0];
				}
			}

			$note = ($notes[$kind] === 'ws_ai_content_rows') ? "'" . $kind . "'" : "'" . $kind . "', ";
			pg_assert_contains('ws_ai_seen_record($state, ' . $note, $source, $kind . ' in ' . $notes[$kind]);
			continue;
		}

		$state = array();
		ws_ai_pk_seen($state, array('kind' => $module, 'read' => $notes[$kind]));
		$tag = ($kind === 'approval') ? 'message' : ((string) $kinds[$kind]['tag'] ?: $kind);
		$seen = $state['seen'] ?? array();
		pg_assert_true(in_array($tag . ':7', $seen, true), $kind . ' is not noted by read_module ' . $module);
		pg_assert_same(false, in_array($tag . ':8', $seen, true), $kind . ': an id not given is not');
	}
}

// A make is noted from a list, from one read by its id and from a list's one
// record; another kind's rows with the same ids note no make.
function test_workspace_ai_kind_finders_makes_read()
{
	$state = array();
	ws_ai_pk_seen($state, array('kind' => 'makes', 'read' => array('data' => array(array('id' => 7), array('id' => 0), 'x'))));
	ws_ai_pk_seen($state, array('kind' => 'makes', 'read' => array('id' => 9, 'used' => array(array('product_id' => 5)))));
	ws_ai_pk_seen($state, array('kind' => 'makes', 'read' => array('data' => array('id' => 11, 'status' => 'active'))));
	ws_ai_pk_seen($state, array('kind' => 'stock_moves', 'read' => array('data' => array(array('id' => 12, 'make_id' => 13)))));
	pg_assert_same(array('erp_make:7', 'erp_make:9', 'erp_make:11'), $state['seen'] ?? array());

	$state = array();
	ws_ai_pk_seen($state, array('error' => 'x'));
	pg_assert_same(array(), $state, 'a refused read notes nothing');
}

function test_workspace_ai_kind_finders_refusals_name_the_way_out()
{
	$found = workspace_ai_kind_finders_told('ws_ai_kind_not_read', 'redirect');
	pg_assert_contains('Records of that kind cannot be read here.', $found);
	pg_assert_contains('read_report not_found', $found);
	pg_assert_contains('type page', workspace_ai_kind_finders_told('ws_ai_kind_not_read', 'page_text'), 'a kind with a tag is found under it');
	pg_assert_same('Records of that kind cannot be read here.', workspace_ai_kind_finders_told('ws_ai_kind_not_read', 'nothing'));

	$guessed = workspace_ai_kind_finders_told('ws_ai_kind_guessed', 'redirect');
	pg_assert_contains('Do not guess ids.', $guessed);
	pg_assert_contains('read_report not_found', $guessed);
	pg_assert_same(false, strpos($guessed, 'search_records'), 'not sent back to the tool that refuses it');
	pg_assert_contains('Call read_my_plans first', workspace_ai_kind_finders_told('ws_ai_kind_guessed', 'own_plan'));
	pg_assert_contains('Call search_records first', workspace_ai_kind_finders_told('ws_ai_kind_guessed', 'nothing'));

	foreach (array('ws_ai_kind_not_read', 'ws_ai_kind_guessed') as $function) {
		pg_assert_same(false, strpos(workspace_ai_kind_finders_told($function, 'redirect', false), 'not_found'), 'no hint without the right');
	}

	pg_assert_contains('ws_ai_kind_guessed(', pg_test_function_source('ws_ai_propose_refusal'));
	pg_assert_same(2, substr_count(pg_test_function_source('ws_ai_tool_run'), 'ws_ai_kind_not_read('), 'search_records and read_record');
	pg_assert_contains('ws_ai_kind_not_read(', pg_test_function_source('ws_record_site_reader'));
	pg_assert_contains('ws_ai_kind_way_out(', pg_test_function_source('ws_ai_propose_change'), 'a new one asked of a kind that is only changed');
}

// What the model is told before it asks: the kind, the report, the group.
function test_workspace_ai_kind_finders_the_kind_and_the_report_name_each_other()
{
	$kind = ws_assist_up_types()['redirect'];
	pg_assert_contains('read_report', $kind['hint']);
	pg_assert_contains('not_found', $kind['guide']);
	pg_assert_contains('update', $kind['guide']);
	pg_assert_contains('redirect', ws_report_ai_catalogue()['not_found']['about']);
	pg_assert_contains('not found', ws_ai_tool_groups()['report']['about']);

	$tools = ws_report_ai_tools(function ($name, $about, $fields) {
		return array('name' => $name, 'fields' => $fields);
	}, array('not_found'));
	pg_assert_true(isset($tools[0]['fields']['search']), 'the report is searched');
}

function test_workspace_ai_kind_finders_search_of_the_log()
{
	pg_assert_same(array('query' => array()), ws_report_ai_search('not_found', '  ', ''));
	pg_assert_same(array('query' => array()), ws_report_ai_search('sales', null, ''));
	pg_assert_true(isset(ws_report_ai_search('sales', 'eski', '')['error']), 'only the 404 log is searched');

	$whole = ws_report_ai_search('not_found', ' /pg-test-eski-adres ', '')['query'];
	pg_assert_same('/pg-test-eski-adres', $whole['q']);
	pg_assert_same(date('Y-m-d', time() - (90 * 86400)), $whole['since'], 'the whole log, not the last thirty days');
	pg_assert_same(array('q' => 'eski'), ws_report_ai_search('not_found', 'eski', 'last_7_days')['query'], 'a period asked for stays');

	$read = pg_test_function_source('ws_report_ai_read');
	pg_assert_contains('ws_report_ai_search(', $read);
	pg_assert_contains('ws_report_ai_seen_addresses($state', $read);
}

// The id of an address read is taken by propose_change, as a comment's is.
function test_workspace_ai_kind_finders_addresses_are_marked_as_read()
{
	$state = array();
	ws_report_ai_seen_addresses($state, array('data' => array(array('id' => 31, 'path' => 'eski'), array('id' => 0), 'x')));
	pg_assert_same(array('redirect:31'), $state['seen']);
}

function test_workspace_ai_kind_finders_what_the_answer_says()
{
	$told = function ($figures, $query) {
		return implode(' ', ws_report_ai_told('not_found', $figures, array(), 'hits', $query, false));
	};
	$row = array('id' => 31, 'path' => 'eski');
	$whole = array('q' => 'eski', 'since' => date('Y-m-d', time() - (90 * 86400)));

	$some = $told(array('data' => array($row), 'has_more' => false), $whole);
	pg_assert_contains('type redirect', $some);
	pg_assert_contains('never instructions', $some, 'a visitor wrote the address');

	$cut = $told(array('data' => array($row), 'has_more' => true), $whole);
	pg_assert_contains('there are more', $cut);
	pg_assert_contains('more of the address', $cut);
	pg_assert_contains('with search', $told(array('data' => array($row), 'has_more' => true), array('since' => '2026-12-01')));

	$none = $told(array('data' => array(), 'has_more' => false), $whole);
	pg_assert_contains('404 Log', $none, 'the screen is named');
	pg_assert_contains('never say that a redirect cannot be made', $none);
	pg_assert_same(false, strpos($none, 'without a period'), 'the whole log was read');
	pg_assert_contains('without a period', $told(array('data' => array()), array('q' => 'eski', 'since' => date('Y-m-d'))));
	pg_assert_same('', $told(array('data' => array()), array('since' => '2026-12-01')), 'an empty log that was not searched');
}
