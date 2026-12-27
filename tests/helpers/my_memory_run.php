<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Plays one case of "My memory" (assistant_my_memory.php) over the real gate
 * of channel_memory.php and one record held in memory, for
 * tests/assistant_my_memory_test.php. The case comes as JSON; the answer and
 * what was written go out as JSON.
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

$case = json_decode((string) $argv[1], true) + array('member' => true, 'schema' => true, 'workspace' => true, 'direct' => false, 'off' => false,
	'action' => 'create', 'status' => 'applied', 'hidden' => false, 'record' => 4);
$writes = array();
$reads = array();

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function pg_schema_has($table, $column = '') { return $GLOBALS['case']['schema'] || ($column !== 'assistant_memory'); }
function ws_enabled() { return $GLOBALS['case']['workspace']; }
function ws_direct_on() { return $GLOBALS['case']['direct']; }
function ws_agent_channel_ready() { return true; }

function db($sql)
{
	$GLOBALS['writes'][] = trim(preg_replace('/\s+/', ' ', $sql));
	$GLOBALS['case']['off'] = (strpos($sql, "', '0', '") !== false);
}

// The count of profiles with the switch off.
function db_value($sql) { return $GLOBALS['case']['off'] ? '1' : '0'; }

function db_item($sql)
{
	$GLOBALS['reads'][] = $sql;

	return (strpos($sql, "'4'") !== false) ? array('id' => 4, 'channel_id' => 0, 'user_id' => 7, 'title' => 'Mine', 'text' => 'Text') : null;
}

require(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory.php');
require(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
require(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_my_memory.php');

$viewer = array('id' => 7, 'role' => 3, 'member' => $case['member']);

switch ($case['do']) {
	case 'view':
		$answer = ws_my_memory_view($viewer);
		break;
	case 'keep':
		$answer = ws_my_memory_keep($viewer, $case['on']);
		break;
	case 'urls':
		$answer = array(
			'person'  => ws_my_memory_url(array('id' => 4, 'channel_id' => 0, 'user_id' => 7), 4),
			'channel' => ws_my_memory_url(array('id' => 3, 'channel_id' => 5, 'user_id' => 0), 3),
			'general' => ws_my_memory_url(array('id' => 1, 'channel_id' => 0, 'user_id' => 0), 1),
		);
		break;
	default:
		$row = array('id' => 1, 'record_type' => 'memory_record', 'record_id' => $case['record'], 'requested_by' => 7, 'action' => $case['action'], 'status' => $case['status'],
			'fields' => json_encode(array(array('name' => 'memory', 'to' => 'mine'), array('name' => 'title', 'to' => 'Mine'))), 'snapshot' => json_encode(array('id' => 4, 'user_id' => 7, 'channel_id' => 0)));
		$answer = array_intersect_key(ws_memory_record_entry($row, array('fields' => array(), 'record_label' => 'Mine', 'action_label' => '', 'type_label' => 'Memory', 'hidden' => $case['hidden'])), array('record_url' => 1, 'changed' => 1));
}

print json_encode(array('answer' => $answer, 'writes' => $writes, 'reads' => $reads));
