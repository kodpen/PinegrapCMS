<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The writes of rooms and needs over the external API, each called as a key
 * calls it, over one SQLite database: the route found by its method and
 * path, the key's scopes narrowed to its owner's (api_effective_scopes()),
 * the route's permission asked, then its handler, on the REST road and on
 * the MCP one (pg_mcp_route_run()). Prints for each call the answer and the
 * rows that changed, as JSON. For tests/api_booking_rooms_test.php, in a
 * process of its own, as the test runner has the real db_items(). The rows of
 * the route table are given, base64 of JSON.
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
ini_set('display_errors', 'stderr');

foreach (array('PG_INIT_LOADED', 'PG_API_ENTRY', 'PG_MCP_ENTRY', 'ECOMMERCE', 'CALENDARS') as $name) {
	define($name, true);
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
date_default_timezone_set('UTC');

class db
{
	public static $con = null;
	public static $pdo;
}

require_once(__DIR__ . '/sqlite.php');
db::$pdo = pg_test_sqlite();

function db_q($sql, $params = array())
{
	// SQLite begins a transaction in another word; no need stands here yet that
	// one could meet.
	$sql = str_replace(array('START TRANSACTION', 'ON DUPLICATE KEY UPDATE need_group = VALUES(need_group)'), array('BEGIN', ''), $sql);
	$statement = db::$pdo->prepare($sql);
	$statement->execute($params);

	return $statement;
}

function db_items($sql)
{
	return db_q($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql)
{
	return db_items($sql)[0] ?? null;
}

function db_values($sql)
{
	return db_q($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function db_value($sql)
{
	// SQLite has no named locks; alone here, every one is free.
	if (preg_match('/^SELECT (GET|RELEASE)_LOCK\(/', $sql)) {
		return 1;
	}

	return db_values($sql)[0] ?? null;
}

function e($text)
{
	return str_replace("'", "''", (string) $text);
}

function escape($text)
{
	return e($text);
}

function lang($text)
{
	return is_array($text) ? (string) $text['string'] . ' [' . implode(', ', (array) $text['vars']) . ']' : (string) $text;
}

function pg_format_number($number, $decimals = 0)
{
	return (string) $number;
}

function pg_schema_has($table, $column = null)
{
	return true;
}

function pg_user_has_disabled_at()
{
	return false;
}

function pg_user_display_name($first, $last, $username)
{
	return (string) $username;
}

// The bookings' rows of the real table, as the test read them.
function api_schema()
{
	global $argv;

	return json_decode(base64_decode($argv[1]), true);
}

// The token of an assistant's job, which narrows a call further: none here.
function api_job_scope($route, $values)
{
}

function api_open_routes()
{
	return array();
}

function api_discovery_routes()
{
	return array();
}

function log_activity($line, $user = '')
{
	db_q('INSERT INTO log (line) VALUES (?)', array($line));
}

foreach (array('seo', 'bookings', 'booking_settings') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
}

foreach (array('response', 'log', 'router', 'auth', 'scopes', 'dry_run', 'route_files') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/api/' . $file . '.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

function api_booking_rooms_doors_tables()
{
	// NUMERIC: MySQL reads '7' and 7 as one.
	foreach (array(
		'booking_services' => 'id INTEGER PRIMARY KEY, name NUMERIC, length_minutes NUMERIC, buffer_before NUMERIC, buffer_after NUMERIC, price NUMERIC, enabled NUMERIC, sort_order NUMERIC',
		'booking_staff' => 'id INTEGER PRIMARY KEY, user_id NUMERIC, service_ids NUMERIC, hours NUMERIC, exceptions NUMERIC, enabled NUMERIC',
		'user' => 'user_id INTEGER PRIMARY KEY, user_username NUMERIC, user_contact NUMERIC',
		'contacts' => 'id INTEGER PRIMARY KEY, first_name NUMERIC, last_name NUMERIC',
		'log' => 'id INTEGER PRIMARY KEY, line NUMERIC',
		'booking_resources' => 'id INTEGER PRIMARY KEY, name NUMERIC, enabled NUMERIC, customer_sees NUMERIC, sort_order NUMERIC, exceptions NUMERIC, created_at NUMERIC, updated_at NUMERIC',
		'booking_service_resources' => 'service_id NUMERIC, resource_id NUMERIC, need_group NUMERIC, PRIMARY KEY (service_id, resource_id)',
		'bookings' => 'id INTEGER PRIMARY KEY, status NUMERIC, start_at NUMERIC, end_at NUMERIC',
		'booking_resource_uses' => 'booking_id NUMERIC, resource_id NUMERIC',
	) as $table => $columns) {
		db::$pdo->exec('DROP TABLE IF EXISTS ' . $table);
		db::$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
	}

	db::$pdo->exec("INSERT INTO booking_services VALUES (3, 'Haircut', 30, 0, 0, 0, 1, 0)");
	db::$pdo->exec("INSERT INTO user VALUES (7, 'staff', 0)");
	db::$pdo->exec("INSERT INTO booking_staff VALUES (5, 7, '[3]', '{}', '{}', 1)");
	db::$pdo->exec("INSERT INTO booking_resources VALUES (4, 'Room 1', 1, 1, 0, '{}', 1, 1)");

	// Two ahead in it, a cancelled one, and one that is over.
	foreach (array(1 => array('confirmed', 86400), 2 => array('requested', 172800), 3 => array('cancelled', 86400), 4 => array('confirmed', -86400)) as $id => $booking) {
		db_q('INSERT INTO bookings VALUES (?, ?, ?, ?)', array($id, $booking[0], time() + $booking[1], time() + $booking[1] + 3600));
		db_q('INSERT INTO booking_resource_uses VALUES (?, 4)', array($id));
	}
}

// Every row a write of this resource could touch, the Site Log's too.
function api_booking_rooms_doors_rows()
{
	return json_encode(array(db_items('SELECT * FROM booking_resources ORDER BY id'), db_items('SELECT * FROM booking_service_resources'), db_items('SELECT * FROM log')));
}

$owners = array(
	'manager' => array('id' => 1, 'username' => 'manager', 'role' => 2, 'manage_ecommerce' => false, 'manage_contacts' => false, 'manage_forms' => false),
	'staff'   => array('id' => 7, 'username' => 'staff', 'role' => 3, 'manage_ecommerce' => false, 'manage_contacts' => false, 'manage_forms' => false),
);
$keys = array(
	'read'  => array('manager', array('bookings:read')),
	'staff' => array('staff', array('bookings:read', 'bookings:write')),
	'full'  => array('manager', array('bookings:read', 'bookings:write')),
);
$calls = array(
	'create' => array('POST', '/bookings/resources', 'bookings.resources.create', array('name' => 'Room 2')),
	'update' => array('POST', '/bookings/resources/4', 'bookings.resources.update', array('enabled' => false)),
	'patch'  => array('PATCH', '/bookings/resources/4', 'bookings.resources.update', array('enabled' => false)),
	'rename' => array('POST', '/bookings/resources/4', 'bookings.resources.update', array('name' => 'Cabin')),
	'needs'  => array('POST', '/bookings/services/3/needs', 'bookings.services.needs', array('needs' => array(array('resource_ids' => array(4))))),
);
$ids = array('update' => 4, 'rename' => 4, 'needs' => 3);
$out = array();

foreach ($keys as $key => $has) {
	$owner = $owners[$has[0]];

	foreach (array('rest', 'mcp') as $road) {
		foreach ($calls as $call => $asked) {
			if (($road === 'mcp') && ($call === 'patch')) {
				continue;
			}

			api_booking_rooms_doors_tables();
			$scopes = api_effective_scopes($has[1], $owner);
			api_current_app(array('id' => 9, 'owner' => $owner));
			api_current_scopes($scopes);
			$before = api_booking_rooms_doors_rows();
			$answer = null;
			api_send_capture(true);

			try {
				if ($road === 'mcp') {
					$route = array_column(api_schema(), null, 'id')[$asked[2]];
					pg_mcp_route_run($route, $asked[3] + (isset($ids[$call]) ? array('id' => $ids[$call]) : array()), function () {
					});
				} else {
					$route = api_route_match($asked[0], $asked[1]);
					api_request_input($asked[3]);
					api_request_body_keys(array_keys($asked[3]));
					api_current_route($route);
					api_require_route($route);
					$values = api_validate_input($route, $asked[3]);
					api_route_load($route);
					call_user_func($route['handler'], $values);
				}
			} catch (ApiAnswerCaptured $sent) {
				$answer = $sent;
			}

			api_send_capture(false);
			$out[$key][$road][$call] = array(
				'route'   => $route['id'] ?? '',
				'scopes'  => $scopes,
				'status'  => $answer ? $answer->status : 0,
				'code'    => $answer ? ($answer->body['error']['code'] ?? '') : 'none',
				'warnings' => $answer ? ($answer->body['warnings'] ?? null) : null,
				'written' => api_booking_rooms_doors_rows() !== $before,
				'offered' => isset(pg_mcp_routes_for(array($route), $scopes)[pg_mcp_tool_name($route['id'])]),
			);
		}
	}
}

echo '@@RESULT@@' . json_encode($out);
