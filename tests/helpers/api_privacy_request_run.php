<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs POST /privacy/requests (includes/api/resources/privacy.php) with the
 * real request box (includes/fn/privacy_requests.php) over SQLite. Prints
 * what each call answered, wrote and told as JSON after @@RESULT@@.
 *
 * Not a test file: tests/api_privacy_request_open_test.php runs it as a
 * process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyRequestOpen;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_API_PANEL', true);
require_once(__DIR__ . '/sqlite.php');
require_once(dirname(__DIR__, 2) . '/pinegrap/functions.php');
date_default_timezone_set('Europe/Berlin');

class db
{
	public static $con = null;
	public static $now = 0;
	public static $told = array();
	public static $schema = true;
	public static $dry = false;
	public static $held = array();
	public static $lock = 1;
	public static $meanwhile = null;
}

class Answer extends \Exception
{
	public $said;

	public function __construct(array $said)
	{
		parent::__construct('answered');
		$this->said = $said;
	}
}

function time() { return db::$now; }
function date($format, $time = null) { return \date($format, ($time === null) ? db::$now : $time); }

function pg_schema_has($table, $column = '') { return db::$schema; }
function db_q($sql, $values = array()) { $done = db::$con->prepare($sql); $done->execute($values); return $done; }
function db_item($sql) { return db::$con->query($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { $value = db::$con->query($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function e($value) { return str_replace("'", "''", (string) $value); }
function api_query($sql) { return db::$con->query($sql); }
function mysqli_fetch_assoc($done) { return $done->fetch(\PDO::FETCH_ASSOC) ?: null; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function pg_audit($action, $type, $id, $before, $after, $label) { db::$told[] = array('audit', $action, $type, $id, $after); return true; }
function create_notification($row) { db::$told[] = array('bell', $row['action'], $row['title'], $row['order_total'], $row['user']); return 1; }
function email($mail) { db::$told[] = array('mail', $mail['to']); return true; }
function pg_email_address_sql($column, $address) { return $column . " = '" . e($address) . "'"; }
function pg_privacy_request_person($email, $name, $user_id = 0) { return array('contact_id' => ($email === 'dora@example.com') ? 41 : 0, 'user_id' => 0); }
function pg_privacy_erase_held_requests($works) { return db::$held; }

function api_ok($data, $status = 200) { throw new Answer(array($status, $data)); }
function api_fail($status, $code, $message, $field = null) { throw new Answer(array($status, $code, $field)); }
function api_fail_validation($message, $field = null) { throw new Answer(array(422, 'validation_failed', $field)); }
function api_fail_server($message = '') { throw new Answer(array(500, 'server_error', null)); }
function api_dry_run_stop($would, $resource, $detail = array()) { if (db::$dry) { throw new Answer(array('dry run', $would, $resource, $detail)); } }
function api_time($unix) { return ((int) $unix > 0) ? \gmdate('Y-m-d\TH:i:s\Z', (int) $unix) : null; }

foreach (array('fn/privacy_requests', 'api/resources/privacy') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $module . '.php'));
	$source = preg_replace(array('/^<\?php/', '/^\s*require_once\(.*$/m', '/^if \(!defined\(.*?^}$/ms'), '', $source);
	eval('namespace PgPrivacyRequestOpen; ' . $source);
}

function site()
{
	db::$told = array();
	db::$held = array();
	db::$dry = false;
	db::$schema = true;
	db::$lock = 1;
	db::$meanwhile = null;
	db::$con = pg_test_sqlite(array(
		'CONCAT' => function () { return implode('', func_get_args()); },
		'MD5' => 'md5',
		'DATABASE' => function () { return 'shop'; },
		'GET_LOCK' => function () { $then = db::$meanwhile; db::$meanwhile = null; if ($then) { $then(); } return db::$lock; },
		'RELEASE_LOCK' => function () { return 1; },
	));
	db::$con->exec("CREATE TABLE privacy_requests (id INTEGER PRIMARY KEY, kind TEXT DEFAULT '', status TEXT DEFAULT '', source TEXT DEFAULT '', result TEXT DEFAULT '',
		contact_id INT DEFAULT 0, user_id INT DEFAULT 0, assigned_user_id INT DEFAULT 0, created_by INT DEFAULT 0, email TEXT DEFAULT '', name TEXT DEFAULT '', message TEXT, answer TEXT,
		verified_at INT DEFAULT 0, received_at INT DEFAULT 0, due_at INT DEFAULT 0, closed_at INT DEFAULT 0, reminded INT DEFAULT 0)");
}

function on_file(array $row)
{
	$row += array('kind' => 'erasure', 'status' => 'open', 'source' => 'form', 'email' => 'dora@example.com', 'name' => 'Dora Muster', 'received_at' => db::$now - 86400, 'due_at' => db::$now + 86400);
	db_q('INSERT INTO privacy_requests (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

function call(array $params)
{
	db::$told = array();

	try {
		api_privacy_request_open($params);
	} catch (Answer $answer) {
		return $answer->said;
	}

	return array('no answer');
}

function kept() { return (int) db_value('SELECT COUNT(*) FROM privacy_requests'); }

db::$now = mktime(15, 0, 0, 12, 10, 2026);
$out = array('now' => db::$now, 'day' => mktime(0, 0, 0, 12, 7, 2026));
$whole = array('email' => ' Dora@Example.com ', 'name' => 'Dora Muster', 'message' => 'Please erase me.', 'received_on' => '2026-12-07');

// A rehearsal, the call, and the call again.
site();
db::$dry = true;
$out['rehearsed'] = array(call($whole), kept(), db::$told);
db::$dry = false;
$out['opened'] = call($whole);
$out['told'] = db::$told;
$out['row'] = db_item('SELECT * FROM privacy_requests');
$out['again'] = array(call($whole), kept(), db::$told);
db::$dry = true;
$out['again rehearsed'] = array(call($whole)[0], kept(), db::$told);

// The address alone: the 30 days start now.
site();
$out['short'] = call(array('email' => 'emil@example.com', 'kind' => 'erasure'));
$out['short row'] = db_item('SELECT * FROM privacy_requests');

// What stands on file for the address already.
foreach (array(
	'form'        => array(),
	'account'     => array('source' => 'account'),
	'staff'       => array('source' => 'staff'),
	'marketplace' => array('source' => 'marketplace'),
	'other kind'  => array('kind' => 'information'),
	'answered'    => array('status' => 'answered'),
	'unproven'    => array('status' => 'unproven', 'received_at' => 0),
	'other'       => array('email' => 'emil@example.com'),
) as $name => $row) {
	site();
	on_file($row);
	$said = call($whole);
	$out['on file'][$name] = array($said[0], $said[1]['id'], kept(), count(db::$told));
}

// One whose erasure is under way shows no person.
site();
on_file(array());
db::$held = array(1);
$out['held'] = call($whole);

// Another call wrote it while this one waited; and one that waited in vain.
site();
db::$meanwhile = function () { on_file(array('source' => 'api')); };
$out['meanwhile'] = array(call($whole)[0], kept(), db::$told);
site();
db::$lock = 0;
$out['busy'] = array(call($whole), kept(), db::$told);

// What is refused writes and tells nothing, a rehearsal's refusal included.
foreach (array(
	'other kind'  => array('kind' => 'information') + $whole,
	'no address'  => array('name' => 'Dora'),
	'blank'       => array('email' => ' ') + $whole,
	'no mail'     => array('email' => 'dora') + $whole,
	'future'      => array('received_on' => '2026-12-11') + $whole,
	'no day'      => array('received_on' => '2026-02-30') + $whole,
	'before 1970' => array('received_on' => '1969-05-01') + $whole,
) as $name => $params) {
	foreach (array(false, true) as $dry) {
		site();
		db::$dry = $dry;
		$out['refused'][$name][] = array(call($params), kept(), db::$told);
	}
}

site();
db::$schema = false;
$out['no table'] = array(call($whole), db::$told);

echo '@@RESULT@@' . json_encode($out);
