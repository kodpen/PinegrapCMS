<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_memory_api_test.php: runs the memory
 * handlers of includes/workspace/api_memory.php with the real gate of
 * channel_memory.php over four records kept in an array, and prints each
 * call's answer. Only what reads or writes the database and what ends a
 * request is a stand-in. $calls (name => call) is set by the test:
 *   user, scopes, do (the handler after ws_api_memory_), id, params,
 *   device, agent, claude, ai, keeper, paused, dry_run
 * An answer: status, code, data, log, notes, writes, asked_user.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if ((PHP_SAPI !== 'cli') || !isset($calls)) {
	exit;
}

define('PG_API_ENTRY', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_MEMORY_SEARCH_PAGE', 50);

class memory_api_run_answer extends Exception
{
	public $body;

	public function __construct($body)
	{
		parent::__construct('answered');
		$this->body = $body;
	}
}

$GLOBALS['run'] = array();

function memory_api_run_end($status, $code = null, $data = null)
{
	throw new memory_api_run_answer(array('status' => $status, 'code' => $code, 'data' => $data));
}

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

// The API's own.
function api_has_scope($granted, $needed) { return in_array($needed, $granted, true); }
function api_current_scopes() { return $GLOBALS['run']['scopes']; }
function api_fail_scope($needed) { memory_api_run_end(403, 'insufficient_scope'); }
function api_require_scope($needed) { if (!api_has_scope(api_current_scopes(), $needed)) { api_fail_scope($needed); } }
function api_fail($status, $code, $message = '', $field = null) { memory_api_run_end($status, $code); }
function api_fail_validation($message, $field = null) { memory_api_run_end(422, 'validation_failed'); }
function api_fail_not_found($what = '') { memory_api_run_end(404, 'not_found'); }
function api_ok($data, $status = 200) { memory_api_run_end($status, null, $data); }
function api_ok_list($rows, $limit, $next = null) { memory_api_run_end(200, null, $rows); }
function api_time($time) { return $time; }
function api_cursor_encode($value, $id) { return $value . ':' . $id; }
function api_dry_run_stop($would, $resource, $detail = array()) { if (!empty($GLOBALS['run']['dry_run'])) { memory_api_run_end(200, null, array('dry_run' => true)); } }

// The Workspace around the memory.
function ws_api_viewer()
{
	$roles = array(1 => 0, 2 => 2, 7 => 3, 8 => 3);

	return array('id' => $GLOBALS['run']['user'], 'role' => $roles[$GLOBALS['run']['user']], 'member' => true);
}

function ws_api_writer_app_id() { return empty($GLOBALS['run']['device']) ? 12 : 0; }
function ws_api_is_claude() { return !empty($GLOBALS['run']['claude']); }
function api_current_device() { return empty($GLOBALS['run']['device']) ? null : array('id' => 1); }
function ws_api_app_id() { return empty($GLOBALS['run']['claude']) ? (empty($GLOBALS['run']['ai']) ? 12 : 21) : 20; }
function ws_app_assistant_ids() { return array('claude' => 20, 'ai' => 21); }
function ws_app_is_agent($app_id) { return ($app_id === 12) && !empty($GLOBALS['run']['agent']); }
function ws_api_log($what) { $GLOBALS['answer']['log'][] = $what; }
function ws_user_may_use_assistants($id) { return $id !== 8; }
function ws_channel($id) { return in_array((int) $id, array(9, 10), true) ? array('id' => (int) $id, 'kind' => ((int) $id === 9) ? 'public' : 'private') : null; }
function ws_can_read_channel($viewer, $channel) { return (bool) $channel; }
function ws_can_post_channel($viewer, $channel) { return (bool) $channel; }
function ws_api_channel_or_404($viewer, $id) { $channel = ws_channel($id); return $channel ? $channel : api_fail_not_found(); }

function db_value($sql)
{
	// The one value the handlers read by themselves: a person's switch.
	if (strpos($sql, 'SELECT assistant_memory FROM ws_profiles') !== 0) {
		throw new RuntimeException('Unexpected query: ' . $sql);
	}

	return empty($GLOBALS['run']['paused']) ? '1' : '0';
}

// The store, in place of channel_memory.php's own.
function ws_memory_ready() { return true; }
function ws_memory_project_ready() { return true; }
function ws_memory_person_ready() { return true; }
function ws_memory_general_can($viewer, $claude = false) { return !empty($GLOBALS['run']['keeper']); }
function ws_memory_writer_name($kind, $id) { return 'writer'; }
function ws_memory_row($id) { return isset($GLOBALS['rows'][$id]) ? $GLOBALS['rows'][$id] : null; }
// Taken in hand: a person's save on the Memory screen that was first is read.
function ws_memory_in_hand($id, $held = true)
{
	if ($held && !empty($GLOBALS['run']['saved_by_person'])) {
		$GLOBALS['rows'][$id] = $GLOBALS['run']['saved_by_person'] + $GLOBALS['rows'][$id];
	}
}
function ws_memory_note($channel_id, $id, $title, $action, $kind, $by) { $GLOBALS['answer']['notes'][] = $title; return 1; }

function ws_memory_save($channel_id, $values, $kind, $id, $current = null, $via = '')
{
	if ($current && ws_memory_unchanged($current, $values, true)) {
		return (int) $current['id'];
	}

	$GLOBALS['answer']['writes']++;
	$row = array('title' => $values['title'], 'text' => $values['text'], 'tags' => $values['tags'], 'project' => $values['project'], 'updated_by_kind' => $kind, 'updated_by_id' => $id);
	$row += $current ? $current : array('user_id' => isset($values['user_id']) ? $values['user_id'] : 0) + memory_api_run_row(90, $channel_id, 0, '');
	$GLOBALS['rows'][$row['id']] = $row;
	ws_memory_note_of($row, $row['title'], $current ? 'changed' : 'added', $kind, $id);

	return $row['id'];
}

function ws_memory_delete($viewer, $row, $writer = null)
{
	if (!ws_memory_can_write($viewer, ws_memory_place($row))) {
		return array('ok' => false, 'error' => 'refused', 'forbidden' => true);
	}

	$GLOBALS['answer']['writes']++;
	unset($GLOBALS['rows'][$row['id']]);
	ws_memory_note_of($row, $row['title'], 'deleted', $writer['kind'], $writer['id']);

	return array('ok' => true, 'error' => '');
}

function ws_memory_index_rows($channel_id, $options = array()) { $GLOBALS['answer']['asked_user'] = (int) $options['user_id']; return array(); }
function ws_memory_search_page($channel_id, $terms, $options = array()) { $GLOBALS['answer']['asked_user'] = (int) $options['user_id']; return array('rows' => array(), 'more' => false); }
function ws_memory_search_terms($search) { return preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY); }
function ws_memory_projects($channel_id, $expired = false, $user_id = 0) { $GLOBALS['answer']['asked_user'] = (int) $user_id; return array(); }

function memory_api_run_row($id, $channel_id, $user_id, $title)
{
	return array('id' => $id, 'channel_id' => $channel_id, 'user_id' => $user_id, 'title' => $title, 'text' => '', 'tags' => '', 'pinned' => 0, 'expires_at' => 0, 'project' => '',
		'author_kind' => 'app', 'author_id' => 12, 'updated_by_kind' => 'app', 'updated_by_id' => 12, 'created_at' => 1, 'updated_at' => 1);
}

// The gate and the checks as they are: channel_memory.php without the
// functions that have a stand-in above.
$source = (string) file_get_contents($pg_dir . '/includes/workspace/channel_memory.php');

$source = preg_replace_callback('/^function (\w+)\(/m', function ($match) {
	return 'function ' . (function_exists($match[1]) ? 'stored_' : '') . $match[1] . '(';
}, $source);

eval('?>' . $source);

require $pg_dir . '/includes/workspace/api_memory.php';

$out = array();

foreach ($calls as $name => $call) {
	$GLOBALS['run'] = $call;
	$GLOBALS['rows'] = array(3 => memory_api_run_row(3, 0, 7, 'My plan'), 4 => memory_api_run_row(4, 0, 0, 'Limits'), 5 => memory_api_run_row(5, 9, 0, 'Channel rule'),
		6 => memory_api_run_row(6, 10, 0, 'Private rule'));
	$GLOBALS['answer'] = array('log' => array(), 'notes' => array(), 'writes' => 0, 'asked_user' => null);

	try {
		call_user_func('ws_api_memory_' . $call['do'], (isset($call['params']) ? $call['params'] : array()) + array('id' => isset($call['id']) ? $call['id'] : 0));
		$body = array('status' => 0, 'code' => 'no answer', 'data' => null);
	} catch (memory_api_run_answer $answered) {
		$body = $answered->body;
	}

	$out[$name] = $body + $GLOBALS['answer'];
}

echo json_encode($out);
