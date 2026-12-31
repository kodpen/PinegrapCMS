<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the "Change a record" step on a handful of records held in memory and
 * prints what it answered and what it wrote as JSON, for
 * tests/workspace_flow_change_record_test.php: the real check
 * (ws_scheduled_action_input()), the real comparison (ws_changes_input()) and
 * the real step (ws_scheduled_change(), ws_step_change_ask()) over a
 * catalogue of three kinds. A process of its own, as the test runner has the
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

$box_ask = json_decode(base64_decode($argv[1]), true);
$box_records = array(
	'contact' => array(5 => array('id' => 5, 'first_name' => 'Ann', 'nickname' => 'VIP', 'company' => 'Kodpen')),
	'page'    => array(8 => array('id' => 8, 'title' => 'Home')),
	'setting' => array(),
);
$box_written = array();
$box_asked = array();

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

function ws_change_types()
{
	return array(
		'contact' => array('label' => 'Contact', 'right' => 'contacts', 'tag' => 'contact', 'actions' => array('update', 'create', 'delete'), 'names' => array('first_name'), 'fields' => array(
			'first_name' => array('text', 50, 'First name', 'first_name'),
			'nickname'   => array('text', 50, 'Nickname', 'nickname'),
			'company'    => array('text', 50, 'Company', 'company'),
			'remark'     => array('text', 50, 'Remark', ''),
		)),
		'page'    => array('label' => 'Page', 'right' => '', 'tag' => 'page', 'actions' => array('update', 'delete'), 'names' => array('title'), 'fields' => array(
			'title' => array('text', 50, 'Title', 'title'),
		)),
	);
}

function ws_change_record($type, $id)
{
	global $box_records;

	return $box_records[$type][(int) $id] ?? null;
}

// A page is reached by its folder: a page that is gone has none.
function ws_change_allowed($viewer, $type, $id = 0)
{
	if ($type === 'page') {
		return ((int) $viewer['role'] <= 2) && (($id <= 0) || (ws_change_record('page', $id) !== null));
	}

	return !empty($viewer['contacts']) && (((int) $viewer['role'] <= 2) || ($id <= 0) || in_array((int) $id, $viewer['reach'], true));
}

function ws_change_viewer_for_id($id) { return array('id' => (int) $id, 'role' => 0, 'member' => true, 'contacts' => true, 'reach' => array()); }
function ws_scheduled_text_limits() { return array(); }
function ws_ai_pk_own_kinds() { return array(); }
function pg_is_whole_number($value) { return is_int($value) || ctype_digit((string) $value); }
function ws_change_new_split($field, $value) { return null; }
function ws_change_new_replaces($value) { return false; }
function ws_ways_in_after($viewer, $type, $action, $record, $values) { return ""; }
function ws_change_item_kept($type, $item, $record) { return $item; }
function ws_changes_ready() { return true; }
function ws_scheduled_change_skipped() { return array(); }
function ws_change_fields_for($kind, $action) { return $kind['fields']; }
function ws_change_fields_off_card($kind, $action) { return $kind['fields']; }
function ws_change_field($kind, $name) { return $kind['fields'][$name] ?? null; }
function ws_change_value($field, $value) { return is_scalar($value) ? trim((string) $value) : null; }
function ws_change_value_refusal($field, $value, $label) { return $label . ' refused'; }
function ws_change_current_value($field, $record) { return ($field[3] === '') ? null : (string) $record[$field[3]]; }
function ws_change_check($asker, $type, $action, $record, $values) { return ''; }
function ws_pf_pair($field, $from, $to) { return array('from' => $from, 'to' => $to); }
function ws_change_record_name($type, $record) { return (string) ($record['first_name'] ?? $record['title'] ?? ''); }
function ws_change_show($type, $name, $value, $most) { return (string) $value; }
function ws_change_item_show($type, $item, $most) { return (string) $item['to']; }
function ws_change_name_value($kind, $field, $value) { return null; }
function ws_change_is_item($type, $name) { return false; }
function ws_change_source($source) { }
function ws_change_notice_lines($done) { return array(); }
function ws_order_booking_unasked($fields, $asked) { return $fields; }
function ws_flow_unread_turned_on($row) { return ''; }
function ws_order_restock_unasked($fields, $asked) { return $fields; }
function ws_off_sale_facts_after($type, $action, $record, $values, $done) { return array(); }
function ws_off_sale_said($facts) { return ''; }
function ws_off_sale_text($facts) { return ''; }
function ws_channel($id) { return ((int) $id > 0) ? array('id' => (int) $id, 'name' => 'general') : null; }
function ws_can_post_channel($viewer, $channel) { return false; }
function ws_person_name($id) { return 'Erdal'; }
function ws_answer_tags_said($text) { return $text; }
function log_activity($text, $who = '') { global $box_written; $box_written[] = 'log'; }
function ws_change_decision_named($viewer, $type, $record, $channel, $change = array()) { global $box_ask; return !empty($box_ask['open']); }
function ws_ai_pk_own_talk($channel, $id) { return false; }
function ws_change_said_name($kind, $type, $action, $values, $record, $id, $label, $named, $own = false) { return $named ? '<#contact:' . (int) $id . '>' : $kind['label'] . ' #' . (int) $id; }
function ws_change_decision_unnamed($kind, $type, $id) { return $kind['label'] . ' #' . (int) $id; }
function ws_scheduled_change_said($types, $type, $action) { return array('body' => 'said', 'text' => 'said'); }

function ws_change_write($viewer, $type, $action, $record, $values, $as_job = false)
{
	global $box_written, $box_records;

	$box_written[] = array('action' => $action, 'id' => $record['id'], 'values' => $values);
	$box_records[$type][$record['id']] = array_merge($record, $values);

	return array('ok' => true, 'error' => '');
}

function ws_step_change_kept($action) { return array(); }
function ws_step_change_told($owner, $action) { return array('name' => 'Contact #5', 'text' => 'Change it'); }
function ws_step_change_ask_text($change, $flow, $owner, $starter, $room) { return $change; }
function ws_notify($id, $kind, $data) { }
function ws_approval_create($viewer, $channel, $data) { global $box_asked; $box_asked[] = $data['title']; return array('ok' => true, 'approval_id' => 3, 'message_id' => 4); }

require_once PG_FUNCTIONS_DIR . '/includes/workspace/assist_diff.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php';

define('WS_CHANGES_PER_ANSWER', 5);
define('WS_MESSAGE_MAX', 4000);

foreach (array('change_moves' => array('ws_change_moves', 'ws_change_does_something'), 'changes' => array('ws_changes_input', 'ws_change_plain_text', 'ws_change_blocks_apart', 'ws_change_name_text'), 'scheduled' => array('ws_scheduled_change_fields', 'ws_scheduled_action_input', 'ws_scheduled_change_gone', 'ws_scheduled_change_held', 'ws_scheduled_change'), 'steps' => array('ws_step_change_ask')) as $box_file => $box_functions) {
	$box_source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $box_file . '.php'));

	// The files of the other kinds stay out: this catalogue has none of them.
	$box_source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');", '', $box_source);

	foreach ($box_functions as $box_function) {
		if (preg_match('/^function ' . $box_function . '\(.*?^}$/ms', $box_source, $box_code)) {
			eval($box_code[0]);
		}
	}
}

$box_viewer = array('id' => 1, 'role' => (int) ($box_ask['role'] ?? 0), 'member' => true, 'contacts' => true, 'reach' => array(5));
$box_action = $box_ask['action'] + array('type' => 'change', 'action' => 'update', 'fields' => array());
$box_row = array('id' => 0, 'name' => 'Greeting', 'channel_id' => (int) ($box_ask['channel'] ?? 0), 'message_id' => 0);
$box_out = array();

switch ($box_ask['door']) {
	case 'check':
		$box_out = ws_scheduled_action_input($box_viewer, $box_action);
		break;

	case 'run':
		$box_out = ws_scheduled_change($box_viewer, $box_row, $box_action);
		break;

	case 'ask':
		$box_out = ws_step_change_ask($box_viewer, $box_action + array('channel_id' => 2), 'Greeting', 1);
		break;
}

echo json_encode(array('answer' => $box_out, 'written' => $box_written, 'asked' => $box_asked));
