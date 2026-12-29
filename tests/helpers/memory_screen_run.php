<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Plays one request of the Memory screen (channel_memory_panel.php) over
 * the real gate of channel_memory.php and a table held in memory, for
 * tests/workspace_memory_screen_test.php. The case comes as JSON; the
 * answer and what was written go out as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

$case = json_decode((string) $argv[1], true) + array('action' => 'list', 'viewer' => array(), 'assistants' => true, 'shared' => false, 'rows' => array(), 'request' => array());
$writes = array();

function lang($text)
{
	return is_array($text) ? str_replace(array('{var:1}'), (array) $text['vars'], $text['string']) : $text;
}

function e($text) { return addslashes((string) $text); }
function pg_schema_has($table, $column = '') { return true; }
function pg_geo_label_compare($a, $b) { return strcmp($a, $b); }
function pg_list_search_terms($search) { return array_values(array_filter(explode(' ', (string) $search), 'strlen')); }
function ws_action_ok($data = array()) { return array('status' => 'success', 'data' => $data); }
function ws_action_error($message, $field = '') { return array('status' => 'error', 'message' => $message, 'field' => $field); }
function ws_person_key($id) { return (string) $id; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_people($ids) { return array_combine($ids, array_map(function ($id) { return array('id' => $id, 'name' => 'Person ' . $id, 'avatar' => 'data:image/svg+xml,x', 'initials' => 'P', 'tone' => 1); }, $ids)); }
function ws_app_sender($id) { return array('name' => 'App ' . $id); }
function ws_agent_face() { return array('avatar' => '/mark.svg', 'avatar_kind' => 'mark'); }
function ws_user_may_use_assistants($id) { return $GLOBALS['case']['assistants']; }
function ws_agent_channel_ready() { return true; }
function ws_agent_channel_is($channel) { return false; }
function ws_channel($id) { return ((int) $id === 5) ? array('id' => 5, 'kind' => 'public') : null; }
function ws_action_channel($viewer, $request) { return ws_channel($request['channel_id'] ?? 0) ?: 'no channel'; }
function ws_can_read_channel($viewer, $channel) { return !empty($viewer['member']) && is_array($channel); }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_channel_is_guest($channel) { return false; }
function ws_channel_share_open($channel) { return $GLOBALS['case']['shared']; }
function ws_thread_parent_channel($channel) { return null; }
function db_value($sql) { return '1'; }

function db_item($sql)
{
	return preg_match("/WHERE id = '(\d+)'/", $sql, $found) ? ($GLOBALS['case']['rows'][$found[1]] ?? null) : null;
}

function db_items($sql)
{
	return array_values(array_filter($GLOBALS['case']['rows'], function ($row) use ($sql) {
		if (strpos($sql, 'ws_channel_memory') === false) {
			return false;
		}

		return preg_match("/WHERE user_id = '(\d+)'/", $sql, $whose)
			? ((int) $row['user_id'] === (int) $whose[1])
			: ((strpos($sql, "channel_id = '" . $row['channel_id'] . "'") !== false) && ((int) $row['user_id'] === 0));
	}));
}

function db($sql)
{
	$GLOBALS['writes'][] = trim(preg_replace('/\s+/', ' ', $sql));

	// The new record's id would come from the connection, and there is none.
	if (strpos($sql, 'INSERT') === 0) {
		print json_encode(array('answer' => array('status' => 'inserted'), 'writes' => $GLOBALS['writes']));
		exit;
	}
}

require(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory.php');
require(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_search.php');
require(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_panel.php');

// The version a drawer opened with is asked for by the row it opened.
if (isset($case['opened'])) {
	$case['request']['version'] = ws_memory_panel_version($case['opened']);
}

$answer = ($case['action'] === 'save') ? ws_memory_panel_save($case['viewer'], $case['request']) : ws_memory_panel_list($case['viewer'], $case['request']);

print json_encode(array('answer' => $answer, 'writes' => $writes));
