<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a scheduled action that completes a submitted form over a few hours
 * and answers, with the requests and runs held in memory, and prints them as
 * JSON, for tests/workspace_scheduled_ask_test.php: the real asking and the
 * real press (includes/workspace/scheduled_ask.php,
 * ws_scheduled_do_or_ask()). A process of its own, as the test runner has the
 * real readers and writers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('WS_MESSAGE_MAX', 4000);

$ask_plan = json_decode(base64_decode($argv[1]), true);
$ask_complete = array('type' => 'change', 'record' => 'form', 'action' => 'update', 'id' => 4, 'fields' => array('complete' => true));
$ask_right = true;
$ask_empty = '';
$ask_requests = array();
$ask_runs = array();
$ask_written = array();
$ask_told = 0;
$ask_row = $ask_plan['row'] + array('id' => 9, 'name' => 'Close it', 'created_by' => 1, 'channel_id' => 2, 'message_id' => 0, 'status' => 'active', 'action' => $ask_complete, 'follow' => array());

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ((array) $text['vars'] as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function ws_approvals_ready() { return true; }
function ws_scheduled($id) { global $ask_row; return $ask_row; }
function ws_channel($id) { return array('id' => (int) $id, 'name' => 'general'); }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_person_name($id) { return 'Ada'; }
function ws_change_viewer_for_id($id) { return array('id' => (int) $id); }
function ws_can_schedule($viewer) { global $ask_right; return $ask_right; }
function ws_scheduled_creator_disabled($row) { return false; }
function ws_change_types() { return array('form' => array('fields' => array('complete' => array('bool')))); }
function ws_change_value($field, $value) { return !empty($value); }
function ws_change_record($type, $id) { return array('id' => $id, 'complete' => 0); }
function ws_step_change_told($viewer, $action) { return array('name' => 'Form #4', 'text' => 'Completed: yes'); }
function ws_step_change_sends($action, $record) { return 'It writes to people.'; }
function ws_scheduled_action_text($viewer, $action) { return 'Change form 4'; }
function ws_scheduled_change_held($viewer, $channel_id, $action, $input = null) { return ''; }
function ws_message_touch($id) { }
function ws_scheduled_report($row, $status, $steps, $news = true) { }
function ws_notify($id, $kind, $data) { global $ask_told; $ask_told++; }

function ws_scheduled_action_input($viewer, $action, $channel_id = 0, $self = 0)
{
	global $ask_right;

	return array('ok' => $ask_right, 'error' => $ask_right ? '' : 'You may not change a record of this kind.', 'action' => $action);
}

function ws_changes_input($changes, $asker, $channel_id)
{
	global $ask_empty;

	return array('ok' => $ask_empty === '', 'error' => ($ask_empty === '') ? '' : 'changes[0]: ' . $ask_empty . ' is required.');
}

function ws_approval_create($viewer, $channel, $data)
{
	global $ask_requests;

	$id = count($ask_requests) + 1;
	$ask_requests[$id] = array('id' => $id, 'created_by' => (int) $viewer['id'], 'closed_at' => 0, 'record_type' => '', 'record_id' => 0, 'approvers' => $data['approvers'], 'text' => $data['text']);

	return array('ok' => true, 'error' => '', 'approval_id' => $id, 'message_id' => 70 + $id);
}

// The one write and the one read of the file.
function db($sql)
{
	global $ask_requests;

	if (preg_match("/^UPDATE ws_approvals SET record_type = '([a-z0-9:]+)', record_id = '(\d+)'\s+WHERE id = '(\d+)'$/", $sql, $found)) {
		$ask_requests[(int) $found[3]] = array('record_type' => $found[1], 'record_id' => (int) $found[2]) + $ask_requests[(int) $found[3]];
	}
}

function db_item($sql)
{
	global $ask_requests;

	foreach ($ask_requests as $request) {
		if (($request['closed_at'] === 0) && (strpos($sql, "record_id = '" . $request['record_id'] . "'") !== false) && (strpos($request['record_type'], 'scheduled') === 0)) {
			return $request;
		}
	}

	return '';
}

function ws_scheduled_record_run($row, $status, $steps, $context, $message_id, $started, $open = false)
{
	global $ask_runs;

	$ask_runs[] = $status . ': ' . implode(' | ', array_column($steps, 'text'));

	return count($ask_runs);
}

function ws_scheduled_do($viewer, $row, $action, $context)
{
	global $ask_written, $ask_right;

	if (!$ask_right) {
		return array('ok' => false, 'text' => 'You may not change a record of this kind.', 'message_id' => 0);
	}

	$ask_written[] = $action['type'] . (empty($action['approved']) ? '' : ', approved');

	return array('ok' => true, 'text' => 'changed', 'message_id' => 0);
}

// A run of the action's own step: its claim and rules are the real one's.
function ws_scheduled_execute($id, $by_hand = false, $context = array())
{
	global $ask_row;

	$done = ws_scheduled_do_or_ask(array('id' => 1), $ask_row, $ask_row['action'], array(), -1, !empty($context['approved']));
	$status = $done['ok'] ? (empty($done['waits']) ? 'done' : 'skipped') : 'failed';
	ws_scheduled_record_run($ask_row, $status, array($done), $context, 0, 0);

	return ($status === 'done') ? 'ran' : $status;
}

foreach (array('scheduled' => array('ws_scheduled_do_or_ask', 'ws_scheduled_completes_form', 'ws_scheduled_completes_any', 'ws_scheduled_waits'), 'steps' => array('ws_step_change_asked_words')) as $ask_file => $ask_functions) {
	$ask_source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $ask_file . '.php'));

	foreach ($ask_functions as $ask_function) {
		preg_match('/^function ' . $ask_function . '\(.*?^}$/ms', $ask_source, $ask_code);
		eval($ask_code[0]);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_ask.php');
$ask_waits = array();

foreach ($ask_plan['events'] as $ask_event) {
	switch ($ask_event) {
		case 'hour':
			ws_scheduled_execute(9);
			break;

		case 'follow':
			$ask_done = ws_scheduled_do_or_ask(array('id' => 1), $ask_row, $ask_row['follow'][1]['do'], array(), 1, false);
			ws_scheduled_record_run($ask_row, 'done', array($ask_done), array(), 0, 0);
			break;

		case 'right lost':
			$ask_right = false;
			break;

		case 'city emptied':
			$ask_empty = 'City';
			break;

		case 'cancelled':
			$ask_row['status'] = 'cancelled';
			break;

		// "approved by 1": how a request ended, and who ended it.
		default:
			list($ask_outcome, , $ask_by) = explode(' ', $ask_event);
			$ask_open = ws_scheduled_asked_open(9);
			$ask_requests[$ask_open['id']]['closed_at'] = 5;
			ws_scheduled_asked_settled($ask_open, $ask_outcome, (int) $ask_by);
	}

	$ask_waits[] = ws_scheduled_waits($ask_row);
}

echo json_encode(array('requests' => array_values($ask_requests), 'runs' => $ask_runs, 'written' => $ask_written, 'waits' => $ask_waits, 'told' => $ask_told));
