<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which records of an assistant's job its reader is told the words of
 * (ws_assist_record_kinds(), ws_assist_card_closed()): every kind a job can
 * leave behind has a place, and a drafted flow is told to whoever may see
 * that draft or the flow it became, and to nobody else.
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
require_once(__DIR__ . '/helpers/php_run.php');

function _assist_reader_kinds_viewer($held)
{
	$rights = array('ecommerce', 'contacts', 'users', 'erp', 'erp_cash', 'forms', 'calendars');

	return array('id' => 1, 'role' => 0) + array_fill_keys($rights, $held);
}

// A kind without a place is closed to everybody, and the job's summary and
// answer with it.
function test_workspace_assist_reader_kinds_every_kind()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

	$whole = _assist_reader_kinds_viewer(true);
	$kinds = array();

	// What a job reads by the assistant's tools and over the API.
	foreach (array_keys(ws_ref_types($whole)) as $type) {
		$kinds[$type] = 'read_record';
	}

	foreach (ws_assist_api_record_routes() as $route => $record) {
		$kinds[$record[0]] = $route;
	}

	// What it proposes: a change of an area, kept under its own kind or its
	// record's, a page's design and a drafted scheduled action.
	foreach (ws_assist_area_rows() as $area => $row) {
		foreach (array_keys($row['kinds']) as $type) {
			// A kind of a part this site has not set up is not offered.
			if (isset(ws_change_types()[$type])) {
				$kinds[$type] = $area;
			}

			$kinds[ws_assist_item_type($type)] = $kinds[ws_assist_item_type($type)] ?? '';
		}
	}

	$kinds = array_filter($kinds);
	$design = ws_assist_design_row(array('id' => 1, 'page_id' => 4, 'status' => 'pending', 'error' => '', 'assist_job_id' => 1));
	$kinds[$design['record_type']] = 'page_design';
	$kinds['flow'] = 'propose_scheduled_action';
	$sees = ws_assist_record_kinds($whole);

	pg_assert_true(count($kinds) > 25, 'the kinds are walked');

	foreach ($kinds as $type => $from) {
		pg_assert_true(!empty($sees[$type]), $type . ' (' . $from . ') has a place');
	}

	// Each still asks its right.
	$none = ws_assist_record_kinds(_assist_reader_kinds_viewer(false));

	foreach (array('order', 'invoice', 'waybill', 'receipt', 'edoc', 'erp_quote', 'erp_account', 'cart_quote', 'label', 'contact', 'user_account', 'form') as $type) {
		pg_assert_true(empty($none[$type]), $type . ' asks its right');
	}

	pg_assert_true(empty($sees['no_such_kind']), 'an unknown kind is closed');
}

/**
 * What readers are told of a job with these drafts: the real rule with the
 * rows and the reach of each flow given.
 *
 * @param array[] $drafts  ws_ai_changes rows; none stands for a removed change
 * @param array   $flows   flow id => (user id => access)
 * @param array   $viewers name => viewer
 * @return array name => bool, whether the job's words are told
 */
function _assist_reader_kinds_told($drafts, $flows, $viewers)
{
	$dir = PG_FUNCTIONS_DIR . '/includes/workspace/';
	$sources = '';

	foreach (array('ws_assist_record_open', 'ws_assist_records_open', 'ws_assist_card_closed', 'ws_assist_record_kinds', 'ws_flow_draft_about', 'ws_flow_draft_sees') as $function) {
		$sources .= pg_test_function_source($function) . "\n";
	}

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$drafts = ' . var_export($drafts, true) . ';
$flows = ' . var_export($flows, true) . ';
function db_items($sql) { return (strpos($sql, "ws_ai_changes") !== false) ? $GLOBALS["drafts"] : array(); }
function ws_change_types() { return array("page" => array("right" => "", "tag" => "page", "label" => "Page")); }
function ws_record_kinds() { return array(); }
function ws_change_right_held($viewer, $right) { return ($right === "") || !empty($viewer[$right]); }
function ws_change_kind_read($kind, $scopes) { return ($scopes === null) || in_array($kind, $scopes, true); }
function ws_ai_type_scope($type) { return "workspace:read"; }
function ws_refs_resolve($viewer, $tokens) { return array(); }
function ws_change_open_load() {}
function ws_change_closed($viewer, $type, $ids) { return array(); }
function ws_assist_item_type($type) { return $type; }
function ws_flow_for($viewer, $id, $need = "view") {
	$rank = array("view" => 1, "run" => 2, "edit" => 3);
	$access = $GLOBALS["flows"][$id][$viewer["id"]] ?? "";
	return (($access === "") || ($rank[$access] < $rank[$need])) ? null : array("id" => $id, "access" => $access);
}
' . $sources . '
require_once(PG_FUNCTIONS_DIR . "/includes/workspace/assist_names.php");
$out = array();
$items = array(array("record_type" => "flow", "record_id" => 0));
foreach (' . var_export($viewers, true) . ' as $name => $viewer) {
	$reader = array("sees" => ws_assist_record_kinds($viewer), "closed" => ws_assist_card_closed($viewer, array("id" => 5, "actor_id" => 1), $items));
	$out[$name] = ws_assist_records_open($reader, $items);
}
echo json_encode($out);
');
}

function _assist_reader_kinds_draft($status, $snapshot)
{
	return array('id' => 9, 'requested_by' => 1, 'record_type' => 'flow', 'status' => $status, 'snapshot' => json_encode($snapshot));
}

function test_workspace_assist_reader_kinds_drafted_flow()
{
	$viewers = array('asker' => array('id' => 1, 'role' => 0), 'viewer' => array('id' => 2, 'role' => 3), 'admin' => array('id' => 3, 'role' => 0));
	$told = function ($asker, $viewer, $admin) {
		return array('asker' => $asker, 'viewer' => $viewer, 'admin' => $admin);
	};
	$opened = array(_assist_reader_kinds_draft('applied', array('data' => array(), 'flow_id' => 7)));

	foreach (array('pending', 'dismissed') as $status) {
		pg_assert_same($told(true, false, false), _assist_reader_kinds_told(array(_assist_reader_kinds_draft($status, array('data' => array()))), array(), $viewers), $status . ': the person it waits for alone');
	}

	pg_assert_same($told(true, false, false), _assist_reader_kinds_told($opened, array(7 => array(1 => 'edit')), $viewers), 'opened, a flow of its own');
	pg_assert_same($told(true, true, false), _assist_reader_kinds_told($opened, array(7 => array(1 => 'edit', 2 => 'view')), $viewers), 'opened, seen by another');
	pg_assert_same($told(false, false, false), _assist_reader_kinds_told($opened, array(), $viewers), 'the flow is deleted');
	pg_assert_same($told(false, true, false), _assist_reader_kinds_told($opened, array(7 => array(2 => 'edit')), $viewers), 'the flow went to somebody else');
	pg_assert_same($told(false, false, false), _assist_reader_kinds_told(array(), array(7 => array(1 => 'edit')), $viewers), 'the change is not kept');

	// Two drafts under one row: each is asked.
	$two = array_merge($opened, array(_assist_reader_kinds_draft('applied', array('flow_id' => 8))));
	pg_assert_same($told(true, false, false), _assist_reader_kinds_told($two, array(7 => array(1 => 'edit', 2 => 'view'), 8 => array(1 => 'edit')), $viewers), 'one of two is closed');

	// A draft that changes a flow is seen while its reader may edit the flow.
	$change = array(_assist_reader_kinds_draft('pending', array('base' => array('flow_id' => 7))));
	pg_assert_same($told(false, false, false), _assist_reader_kinds_told($change, array(7 => array(1 => 'view', 2 => 'edit')), $viewers), 'a waiting change of a flow');

	// An application reads a flow with the Workspace's scope.
	$apps = array('with' => array('id' => 1, 'role' => 0, 'record_scopes' => array('workspace:read')), 'without' => array('id' => 1, 'role' => 0, 'record_scopes' => array('pages:read')));
	pg_assert_same(array('with' => true, 'without' => false), _assist_reader_kinds_told($opened, array(7 => array(1 => 'edit')), $apps), 'the application\'s scope');
}

// Every pass of a run is read together, and a drafted flow closes its own
// job alone.
function test_workspace_assist_reader_kinds_run()
{
	pg_assert_contains("in_array('flow', array_column(", pg_test_function_source('ws_assist_records_of_run'));
}
