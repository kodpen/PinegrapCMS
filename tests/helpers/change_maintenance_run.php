<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/workspace_change_maintenance_test.php: the maintenance
 * page turned on by a change and taken back, by the product's own functions
 * over a settings row in memory. Each scene prints the row it leaves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgTestMaintenance;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db
{
	public static $con = null;
	public static $pdo;
	public static $changed = 0;
	public static $broken = '';
	public static $audit = array();
	public static $log = array();
	public static $told = 0;
}

db::$pdo = new \PDO('sqlite::memory:');
db::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
db::$pdo->exec("CREATE TABLE config (maintenance_mode INT, maintenance_until INT, maintenance_allow_ips TEXT, smtp_password TEXT, last_modified_user_id INT, last_modified_timestamp INT);
	CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)");

function db_q($sql, $values = array())
{
	if ((db::$broken !== '') && (strpos($sql, db::$broken) === 0)) {
		return false;
	}

	$done = db::$pdo->prepare(str_replace('UNIX_TIMESTAMP()', (string) time(), $sql));
	$done->execute($values);
	db::$changed = $done->rowCount();

	return $done;
}

function db_item($sql) { $row = db::$pdo->query($sql)->fetch(\PDO::FETCH_ASSOC); return $row ? $row : ''; }
function db_value($sql) { $value = db::$pdo->query($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function mysqli_affected_rows() { return db::$changed; }
function pg_schema_has() { return true; }
function pg_config_text_save($name, $value)
{
	return (($value === '') ? db_q('DELETE FROM config_text WHERE name = ?', array($name)) : db_q('REPLACE INTO config_text (name, value) VALUES (?, ?)', array($name, $value))) !== false;
}
function pg_install_design_later_name() { return 'design_later'; }
function pg_system_status_forget() { db::$told++; }
function pg_audit_fetch() { return db_item('SELECT * FROM config'); }
function pg_audit_record($action, $table, $id) { db::$audit[] = $action . ' ' . $table . ' ' . $id; }
function ws_change_log($line) { db::$log[] = $line; }
function pg_user_id_is_keeper($id) { return (int) $id === 99; }
function ws_change_setting_allowed($role) { return (int) $role <= 2; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }

require __DIR__ . '/function_text.php';
\pg_test_functions_define(array(
	'includes/fn/maintenance_mode.php'          => array('pg_maintenance_state', 'pg_maintenance_write'),
	'includes/workspace/change_maintenance.php' => array('ws_mp_record', 'ws_mp_undo', 'ws_change_write_maintenance_page'),
), __NAMESPACE__);

function begin($on = 0, $until = 0)
{
	db::$pdo->exec('DELETE FROM config; DELETE FROM config_text');
	db::$pdo->exec("INSERT INTO config VALUES (" . $on . ", " . $until . ", '203.0.113.7', 'secret', 0, 0)");
	db::$pdo->exec("INSERT INTO config_text VALUES ('design_later', '1')");
	db::$broken = '';
	db::$audit = db::$log = array();
	db::$told = 0;
}

// The Maintenance Mode card's save.
function by_hand($on, $until)
{
	return pg_maintenance_write(array('on' => $on, 'until' => $until, 'allow' => '203.0.113.7'), pg_maintenance_state(), 8);
}

function press()
{
	return ws_change_write_maintenance_page(array('id' => 5, 'role' => 2), 'update', ws_mp_record(1), array('on' => 1));
}

function undo($pressed, $role = 2)
{
	return ws_mp_undo(array('id' => 6, 'role' => $role), array('record_type' => 'maintenance_page', 'record_id' => 1, 'snapshot' => json_encode(array('task_undo' => $pressed['undo']))));
}

function state()
{
	$row = db_item('SELECT * FROM config');

	return $row['maintenance_mode'] . '/' . $row['maintenance_until'] . '/' . $row['maintenance_allow_ips'];
}

$out = array();
$past = time() - 3600;
$ahead = time() + 3600;

begin();
$out['record'] = ws_mp_record(1);
$out['other id'] = ws_mp_record(2);
$pressed = press();
$out['on'] = array($pressed['ok'], state(), db::$told, db::$audit, count(db::$log), (int) db_value("SELECT COUNT(*) FROM config_text WHERE name = 'design_later'"), (int) db_item('SELECT * FROM config')['last_modified_user_id']);
$out['on twice'] = array(press()['ok'], state());
$out['undo'] = array(undo($pressed)['ok'], state(), db::$audit, count(db::$log), (int) db_value('SELECT COUNT(*) FROM config_text'));
$out['undo twice'] = array(undo($pressed)['ok'], state());

begin();
$pressed = ws_change_write_maintenance_page(array('id' => 99, 'role' => 2), 'update', ws_mp_record(1), array('on' => 1));
$out['by the keeper'] = array($pressed['ok'], state(), implode(' ', db::$log), undo($pressed)['ok'], state());

begin();
$pressed = press();
$out['undo, a site member'] = array(undo($pressed, 3)['ok'], state());

begin(0, $ahead);
$pressed = press();
$out['an end ahead'] = array(state(), undo($pressed)['ok'], state() === '0/' . $ahead . '/203.0.113.7');

begin(1, $past);
$out['ended'] = ws_mp_record(1)['__on'];
$pressed = press();
$out['ended, on'] = array($pressed['ok'], state(), undo($pressed)['ok'], state() === '1/' . $past . '/203.0.113.7');

begin();
$pressed = press();
by_hand(0, 0);
$out['off by hand'] = array(undo($pressed)['ok'], state());
by_hand(1, 0);
$out['off and on by hand'] = array(undo($pressed)['ok'], state());

begin();
$pressed = press();
by_hand(1, $ahead);
$out['an end by hand'] = array(undo($pressed)['ok'], state() === '1/' . $ahead . '/203.0.113.7');

begin();
$pressed = press();
by_hand(1, 0);
$out['card saved as it was'] = array(undo($pressed)['ok'], state());

// "Go live" opens the site with a statement of its own; then a second change closes it.
begin();
$first = press();
db::$pdo->exec('UPDATE config SET maintenance_mode = 0');
$out['opened elsewhere'] = array(undo($first)['ok'], state());
$second = press();
$out['the first of two'] = array(undo($first)['ok'], state(), undo($second)['ok'], state());

begin(1, 0);
$out['already on'] = array(press()['ok'], state(), db::$audit);

begin();
db::$broken = 'UPDATE config';
$failed = press();
$out['row not written'] = array($failed['ok'], $failed['error'] !== '', isset($failed['undo']), state(), db::$audit, db::$log, (int) db_value("SELECT COUNT(*) FROM config_text WHERE name = 'maintenance_mark'"));

begin();
db::$broken = 'REPLACE INTO config_text';
$out['mark not written'] = array(press()['ok'], state(), db::$log);

begin();
$pressed = press();
db::$broken = 'UPDATE config';
$out['undo not written'] = array(undo($pressed)['ok'], state());
db::$broken = '';
$out['undo again'] = array(undo($pressed)['ok'], state());

begin();
$row = ws_mp_record(1);
by_hand(1, 0);
$out['closed by hand at the press'] = array(ws_change_write_maintenance_page(array('id' => 5, 'role' => 2), 'update', $row, array('on' => 1))['ok'], state(), (int) db_value("SELECT COUNT(*) FROM config_text WHERE name = 'maintenance_mark'"));

$out['open'] = ws_mp_check(array('role' => 0), array('__on' => 1), array('on' => 0)) !== '';
$out['member'] = ws_mp_check(array('role' => 3), array('__on' => 0), array('on' => 1)) !== '';
$out['may'] = ws_mp_check(array('role' => 2), array('__on' => 0), array('on' => 1));

echo json_encode($out);
