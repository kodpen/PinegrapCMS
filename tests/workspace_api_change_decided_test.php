<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two doors a change of an assistant's job is approved at, the
 * panel's (ws_change_apply()) and the site API's (ws_api_changes_apply()):
 * the same people, asked with the same change, get the same decision from
 * the one function that decides it (includes/workspace/assist_deciders.php).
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

// Runs $call where a job that runs for person 1 has proposed a change of a
// booking (7), with the product's own deciding and applying functions and a
// faked record: 1 and 4 may open it, 2 and 3 may not; 2 and 4 are named.
// $panel(person), $api(person, scopes, dry) press at each door, each on a
// change as it was proposed; answers what the press said, the change's
// status after it, the approvals counted and in whose names it was checked.
function workspace_api_change_decided_test_run($call)
{
	$code = '';

	foreach (array('ws_change_apply', 'ws_change_apply_check', 'ws_change_dismiss', 'ws_change_dismiss_check', 'ws_api_changes_apply', 'ws_api_changes_dismiss', 'ws_api_change_refused', 'ws_change_scopes_lack') as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	$code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code);

	foreach (array('assist_deciders', 'assist_decide_record') as $name) {
		$source = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $name . '.php'));
		$code .= substr($source, strpos($source, "    exit;\n}\n") + 12);
	}

	$code = str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS["took"]', $code);
	preg_match_all('/\b((?:ws|pg|api)_\w+)\(/', $code, $called);

	$result = pg_test_php_run(<<<'PHP'
define('WS_MESSAGE_MAX', 5000);
class Stop extends Exception {}
$fresh = array('id' => 5, 'status' => 'pending', 'requested_by' => 1, 'decided_by' => 0, 'record_type' => 'booking', 'record_id' => 7, 'action' => 'update', 'channel_id' => 3, 'message_id' => 9,
	'chain_id' => 0, 'assist_job_id' => 4, 'snapshot' => '', 'fields' => json_encode(array(array('name' => 'status', 'from' => 'confirmed', 'to' => 'cancelled'))));
$deciders = array('kind' => 'chosen', 'ids' => array(2, 4), 'need' => 'one');
$held = '';
$stale = false;
// 0: somebody else took the change after it was checked.
$took = 1;
$people = array();
foreach (array(1 => true, 2 => false, 3 => false, 4 => true) as $id => $opens) { $people[$id] = array('id' => $id, 'role' => 3, 'opens' => $opens); }
function begin() { global $row, $fresh, $log, $names, $scopes, $dry; $row = $fresh; $log = array(); $names = array(); $scopes = null; $dry = false; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function db($sql) { if (!$GLOBALS['took']) { $GLOBALS['row']['status'] = 'applied'; return true; } if (preg_match("/SET status = '([a-z]+)'/", $sql, $m)) { $GLOBALS['row']['status'] = $m[1]; }
	if (preg_match("/SET .*?decided_by = '([0-9]+)'.* WHERE (.*)/s", $sql, $m) && (!preg_match("/AND status (?:= '([a-z]+)'|IN \\(([^)]+)\\))/", $m[2], $on) || (strpos(($on[1] ?? '') . ($on[2] ?? ''), $GLOBALS['row']['status']) !== false) || (strpos($sql, "SET status = '") !== false))) { $GLOBALS['row']['decided_by'] = (int) $m[1]; }
	return true; }
function db_q($sql, $params = array()) { return true; }
function db_item($sql) { return $GLOBALS['row']; }
function db_items($sql) { return ($GLOBALS['row']['status'] === 'pending') ? array($GLOBALS['row']) : array(); }
function db_value($sql) { return json_encode($GLOBALS['log']); }
function pg_user_id_is_keeper($id) { return false; }
function ws_changes_ready() { return true; }
function ws_assist_ready() { return true; }
function ws_assist_applying($set = null) { static $on = false; $on = $set ?? $on; return $on; }
function ws_assist_job($id) { return array('id' => 4, 'actor_id' => 1, 'message_id' => 9, 'log' => json_encode($GLOBALS['log'])); }
function ws_assist_job_settings($job) { return array('deciders' => $GLOBALS['deciders'], 'partial' => 'go'); }
function ws_step_assist_deciders_normalize($deciders) { return $deciders; }
function ws_assist_log($id, $kind, $values) { $GLOBALS['log'][] = array('kind' => $kind, 'values' => $values); }
function ws_assist_log_lines($log) { return json_decode($log, true); }
function ws_assist_trial_refusal($change) { return ''; }
function ws_assist_rn_apply_refusal($change) { return ''; }
function ws_channel($id) { return array('id' => 3); }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_ai_viewer($id) { return $GLOBALS['people'][$id]; }
function ws_change_new_resolve($change) { return array('ok' => true, 'error' => '', 'fields' => $change['fields']); }
function ws_keeper_words_within($job, $pages, $do, $person = false) { return $do(); }
function ws_change_types() { return array('booking' => array('right' => '', 'tag' => 'booking', 'fields' => array())); }
function ws_change_own_scope($kind) { return 'bookings:read'; }
function ws_change_reader_scopes() { return $GLOBALS['scopes']; }
function ws_change_values_read($viewer, $row) { return $viewer['opens']; }
function ws_change_allowed($viewer, $type, $id) { return $viewer['opens']; }
function ws_change_apply_record_check($viewer, $change) {
	$GLOBALS['names'][] = $viewer['id'];
	$error = $viewer['opens'] ? $GLOBALS['held'] : 'You may not change this booking.';
	return array('ok' => $error === '', 'error' => $error, 'stale' => $GLOBALS['stale'], 'record' => array('id' => 7), 'fields' => array(), 'values' => array('status' => 'cancelled'));
}
function ws_change_write($viewer, $type, $action, $record, $values, $as_job = false, $choices = array()) { return array('ok' => true, 'error' => '', 'id' => 7, 'notice' => ''); }
function ws_bulk_work_close($viewer, $change) { return false; }
function ws_change_said_answer($viewer, $done, $row, $scopes = null, $as = 'said') { return $done; }
function ws_change_decision_text() { return array('body' => 'Booking #7: cancelled.', 'lines' => array()); }
function ws_message_send($viewer, $channel, $body, $more) { return array('ok' => true, 'message_id' => 11); }
function ws_ai_voice($body) { return $body; }
function api_fail($status, $code, $message) { throw new Stop($status . ' ' . $code . ': ' . $message); }
function api_fail_validation($message) { throw new Stop('422: ' . $message); }
function api_dry_run_requested() { return $GLOBALS['dry']; }
function api_dry_run_stop($would, $what, $detail = array()) { if ($GLOBALS['dry']) { throw new Stop('would be ' . $would); } }
function ws_api_viewer() { return $GLOBALS['caller']; }
function ws_api_change_or_404($viewer, $id) { return $GLOBALS['row']; }
function ws_api_change_answer($viewer, $id, $beside = array()) { throw new Stop('ok'); }
function told($said) { return array($said, $GLOBALS['row']['status'], count(array_filter($GLOBALS['log'], function ($line) { return $line['kind'] === 'approved'; })), implode(' ', array_unique($GLOBALS['names']))); }
PHP
	. "\n" . $code . '$quiet = ' . var_export(implode(' ', array_unique($called[1])), true) . ";\n" . <<<'PHP'
// Every other function of the site answers with nothing.
$lists = array('ws_assist_tr_kinds', 'ws_bulk_work_types', 'ws_agent_undo_kinds', 'ws_assist_design_rows', 'ws_change_choices_load', 'ws_change_notice_lines', 'ws_change_named_fields', 'ws_change_site_before', 'ws_change_said_kinds', 'ws_change_said_list', 'ws_keeper_words_pages');
foreach (explode(' ', $quiet) as $name) { if (($name !== '') && !function_exists($name)) { eval('function ' . $name . '() { return ' . (in_array($name, $lists, true) ? 'array()' : 'null') . '; }'); } }
$panel = function ($id, $do = 'apply') { begin(); $done = ($do === 'apply') ? ws_change_apply($GLOBALS['people'][$id], 5) : ws_change_dismiss($GLOBALS['people'][$id], 5); return told($done['ok'] ? 'ok' : $done['error']); };
$api = function ($id, $given = null, $try = false, $do = 'apply') {
	begin();
	$GLOBALS['caller'] = $GLOBALS['people'][$id];
	$GLOBALS['scopes'] = $given;
	$GLOBALS['dry'] = $try;
	try { ($do === 'apply') ? ws_api_changes_apply(array('id' => 5)) : ws_api_changes_dismiss(array('id' => 5)); } catch (Stop $stop) { return told($stop->getMessage()); }
};
PHP
		. "\n" . $call . "\necho json_encode(\$out);");

	if (is_array($result)) {
		pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));
	}

	return $result;
}

// The people a job names approve at either door, whatever they may open.
function test_workspace_api_change_decided_named_approver()
{
	$ran = workspace_api_change_decided_test_run('$out = array($panel(2), $api(2), $api(2, null, true), $panel(4), $api(4), $api(4, null, true));');

	if ($ran === null) {
		return;
	}

	$written = array('ok', 'applied', 1, '1');
	pg_assert_same($written, $ran[0], 'the panel');
	pg_assert_same($written, $ran[1], 'the API: checked as the person the job runs for');
	pg_assert_same(array('would be applied', 'pending', 0, '1'), $ran[2], 'its dry run writes and counts nothing');
	pg_assert_same($written, $ran[3], 'one who opens the record, in the panel');
	pg_assert_same($written, $ran[4], 'and over the API');
	pg_assert_same(array('would be applied', 'pending', 0, '1'), $ran[5]);
}

// Whoever the job does not name decides at neither, not even the person it
// runs for.
function test_workspace_api_change_decided_not_named()
{
	$ran = workspace_api_change_decided_test_run('$out = array(); foreach (array(1, 3) as $id) { $out[] = $panel($id); $out[] = $api($id); $out[] = $api($id, null, true); $out[] = $panel($id, "dismiss"); $out[] = $api($id, null, false, "dismiss"); }');

	if ($ran === null) {
		return;
	}

	$line = 'Only the people the job names decide on this change.';

	foreach (array(0, 5) as $at) {
		pg_assert_same(array($line, 'pending', 0, ''), $ran[$at], 'the panel');
		pg_assert_same(array('403 forbidden: ' . $line, 'pending', 0, ''), $ran[$at + 1], 'the API');
		pg_assert_same(array('403 forbidden: ' . $line, 'pending', 0, ''), $ran[$at + 2], 'its dry run');
		pg_assert_same(array($line, 'pending', 0, ''), $ran[$at + 3], 'setting it aside in the panel');
		pg_assert_same(array('403 forbidden: ' . $line, 'pending', 0, ''), $ran[$at + 4], 'and over the API');
	}
}

// A refusal by the record says nothing of it to who may not read it.
function test_workspace_api_change_decided_refusal_line()
{
	$ran = workspace_api_change_decided_test_run('$held = "The room of Ayşe is taken."; $out = array($panel(2), $api(2), $api(2, null, true), $panel(4), $api(4), $api(4, array("workspace:write")), $api(4, array("workspace:write", "bookings:read")));
		$stale = true; $out[] = $api(2, null, true);');

	if ($ran === null) {
		return;
	}

	$line = 'It could not be applied.';
	pg_assert_same(array($line, 'failed', 1, '1'), $ran[0], 'the panel');
	pg_assert_same(array('422: ' . $line, 'failed', 1, '1'), $ran[1], 'the API');
	pg_assert_same(array('422: ' . $line, 'pending', 0, '1'), $ran[2], 'its dry run');
	pg_assert_same('The room of Ayşe is taken.', $ran[3][0], 'an approver who reads the record');
	pg_assert_same('422: The room of Ayşe is taken.', $ran[4][0]);
	pg_assert_same('422: ' . $line, $ran[5][0], 'a connection without the scope that reads it');
	pg_assert_same('422: The room of Ayşe is taken.', $ran[6][0], 'and with it');
	pg_assert_same('409 stale: ' . $line, $ran[7][0], 'the code still says why');
}

// With "Everyone approves" the first yes is counted at either door, and the
// record is asked when the last one writes it.
function test_workspace_api_change_decided_waits_for_all()
{
	$ran = workspace_api_change_decided_test_run('$deciders["need"] = "all"; $held = "Taken."; $out = array($panel(2), $api(2), $api(2, null, true));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('ok', 'pending', 1, ''), $ran[0], 'the panel');
	pg_assert_same(array('ok', 'pending', 1, ''), $ran[1], 'the API');
	pg_assert_same(array('would be applied', 'pending', 0, ''), $ran[2]);
}

// A change no job decides that its record refuses ends at either door as the
// press ends it: closed with its reason, not waiting on for a second press.
function test_workspace_api_change_decided_refused_change_closes()
{
	$ran = workspace_api_change_decided_test_run('$fresh["assist_job_id"] = 0; $held = "The record changed."; $stale = true; $out = array($panel(1), $api(1), $api(1, null, true)); $held = "The record is gone."; $stale = false; $out[] = $panel(1); $out[] = $api(1); $out[] = $api(1, null, true);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('The record changed.', 'stale', 0, '1'), $ran[0], 'the panel');
	pg_assert_same(array('409 stale: The record changed.', 'stale', 0, '1'), $ran[1], 'the API');
	pg_assert_same(array('409 stale: The record changed.', 'pending', 0, '1'), $ran[2], 'its dry run writes nothing');
	pg_assert_same(array('The record is gone.', 'failed', 0, '1'), $ran[3], 'the panel');
	pg_assert_same(array('422: The record is gone.', 'failed', 0, '1'), $ran[4], 'the API');
	pg_assert_same(array('422: The record is gone.', 'pending', 0, '1'), $ran[5]);
}

// Setting a change aside a moment after somebody applied it says so at either
// door: it is neither kept as refused nor, under "Apply none", does it take
// the job's other proposals with it.
function test_workspace_api_change_decided_dismiss_after_apply()
{
	$ran = workspace_api_change_decided_test_run('$took = 0; $refused = function ($way) use ($deciders) { $done = $way(); $done[] = count(array_filter($GLOBALS["log"], function ($line) { return $line["kind"] === "declined"; })); return $done; };
		$out = array($refused(function () use ($panel) { return $panel(2, "dismiss"); }), $refused(function () use ($api) { return $api(2, null, false, "dismiss"); }));
		$fresh["assist_job_id"] = 0; $out[] = $panel(1, "dismiss"); $out[] = $api(1, null, false, "dismiss");');

	if ($ran === null) {
		return;
	}

	$line = 'Somebody has already decided about this proposal.';
	pg_assert_same(array($line, 'applied', 0, '', 0), $ran[0], 'a job\'s change, in the panel');
	pg_assert_same(array('409 already_decided: ' . $line, 'applied', 0, '', 0), $ran[1], 'and over the API');
	pg_assert_same(array($line, 'applied', 0, ''), $ran[2], 'a change no job decides');
	pg_assert_same(array('409 already_decided: ' . $line, 'applied', 0, ''), $ran[3]);
}

// A card of work with rows applied is closed as it was read: a row applied
// meanwhile leaves it waiting, and nobody is told that it was closed.
function test_workspace_api_change_decided_work_card_moved_on()
{
	$ran = pg_test_php_run('$took = 0; $steps = 0;
function lang($text) { return $text; }
function db_q($sql, $params = array()) { return true; }
function ws_bulk_work_row_is($row) { return true; }
function ws_bulk_work_open($spec, $state) { return array(2); }
function ws_bulk_work_tally($state) { return array(); }
function ws_bulk_step($id) { $GLOBALS["steps"]++; }
' . str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS["took"]', pg_test_function_source('ws_bulk_work_close')) . '
$card = array("id" => 5, "fields" => "{}", "snapshot" => json_encode(array("rows" => array("1" => array("done", "")))));
$out = array(ws_bulk_work_close(array("id" => 1), $card), $steps); $took = 1; $out[] = ws_bulk_work_close(array("id" => 1), $card); $out[] = $steps;
$out[] = ws_bulk_work_close(array("id" => 1), array("snapshot" => "{}") + $card); echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(null, 0, true, 1, false), $ran);
}

// The row names who approved it, also a change to many records, which is
// still being written as the press ends.
function test_workspace_api_change_decided_names_the_approver()
{
	$ran = workspace_api_change_decided_test_run('function ws_bulk_start($viewer, $change) { return array("ok" => true, "error" => ""); }
		$by = function () { return $GLOBALS["row"]["decided_by"]; };
		$panel(2); $out = array($by()); $api(4); $out[] = $by(); $fresh["action"] = "bulk"; $out[] = $panel(2)[1]; $out[] = $by(); $api(4); $out[] = $by();');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(2, 4, 'applying', 2, 4), $ran);
}

// The API's own gates stay: the scope of the route, a person signed in on a
// device, no tool of an assistant; and its list offers what the card does.
function test_workspace_api_change_decided_gates_stay()
{
	$routes = array_column(ws_api_routes(), null, 'id');

	foreach (array('apply', 'dismiss') as $do) {
		$route = $routes['workspace.changes.' . $do];
		pg_assert_same('workspace:write', $route['scope'], $do);
		pg_assert_same(false, $route['mcp'], $do);
		$source = pg_test_function_source($route['handler']);
		$gate = strpos($source, 'ws_api_person_only()');
		pg_assert_true(($gate !== false) && ($gate < strpos($source, 'ws_api_proposal_decision_gate(')) && ($gate < strpos($source, 'ws_change_' . $do . '_check(')), $do);
	}

	pg_assert_contains('ws_assist_decide_entries($viewer, $job, $asked)', pg_test_function_source('ws_api_changes_present'), 'can_apply and can_dismiss');
}
