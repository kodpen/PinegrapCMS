<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/load_by_entry_point_asker_rights_test.php: the calendars
 * read for the person of role argv[1], over stand-ins for the database and
 * the API's answer. Calendar 1 is assigned to the person, calendar 2 is
 * not. Prints the ids that were answered.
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
ini_set('display_errors', '0');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_ENTRY', true);

function api_current_app() { return null; }
function api_time($unix) { return null; }

function api_rows($sql)
{
	if (strpos($sql, 'users_calendars_xref') !== false) {
		return (strpos($sql, "user_id = '5'") !== false) ? array(array('calendar_id' => '1')) : array();
	}

	$rows = array();

	foreach (array(1, 2) as $id) {
		if (!preg_match('/calendars\.id IN \(([\d,]*)\)/', $sql, $in) || in_array((string) $id, explode(',', $in[1]), true)) {
			$rows[] = array('id' => (string) $id, 'name' => 'Calendar ' . $id, 'last_modified_timestamp' => '0', 'event_count' => '0');
		}
	}

	return $rows;
}

function api_ok_list($rows, $limit, $cursor)
{
	echo '@@RESULT@@' . json_encode(array_column($rows, 'id'));
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/route_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/owner.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

$route = ws_report_ai_route_for(array('id' => 'calendars.list', 'handler' => 'api_calendars_list'), array('id' => 5, 'role' => (int) $argv[1]), array('id' => 5));

api_route_load($route);
call_user_func($route['handler'], array());
