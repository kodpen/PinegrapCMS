<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a data step of the open version over an in-memory SQLite database, in
 * a process of its own. Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');

/**
 * $body may use $pdo (and give it functions with pg_test_sqlite_function()),
 * run($step) (the notes of one run, 'paused' last when it
 * paused), $writes (every statement that writes), $stop_after (the write
 * after which the process is cut, null for none) and $spent (the pass has used
 * up its time). It fills $out.
 *
 * @param string $body
 * @return mixed $out, null when PHP or SQLite is not there
 */
function pg_test_migration_step_run($body)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('INSTALL_OR_UPDATE', true);
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
$writes = array();
$stop_after = null;
$spent = false;

function lang($text) {
	if (!is_array($text)) { return (string) $text; }
	$out = $text['string'];
	foreach (array_values((array) $text['vars']) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) {
	// The columns a table has, as install_column_exists() asks.
	if (preg_match("/^SHOW COLUMNS FROM `(\w+)` WHERE Field = '(\w+)'/", $sql, $m)) {
		foreach (db_items('PRAGMA table_info(' . $m[1] . ')') as $row) { if ($row['name'] === $m[2]) { return array('Field' => $m[2]); } }
		return null;
	}
	$rows = db_items($sql);
	return $rows ? $rows[0] : null;
}
function db_value($sql) {
	if (preg_match("/TABLE_NAME = '(\w+)'/", $sql, $m)) { return count(db_items("SELECT name FROM sqlite_master WHERE name = '" . $m[1] . "'")); }
	$row = db_item($sql);
	return $row ? reset($row) : null;
}
// MySQL's UPDATE of a joined table, read and then written row by row.
function db($sql) {
	global $pdo, $writes, $stop_after;
	if (($stop_after !== null) && (count($writes) >= $stop_after)) { throw new RuntimeException('cut'); }
	$writes[] = $sql;
	$sql = ($sql === 'START TRANSACTION') ? 'BEGIN' : $sql;
	// The place a step keeps (install_place_keep()).
	$sql = str_replace('ON DUPLICATE KEY UPDATE value = VALUES(value)', 'ON CONFLICT(name) DO UPDATE SET value = excluded.value', $sql);
	if (!preg_match('/^UPDATE (\w+) AS (\w+)\s+(INNER JOIN .*?)\s+SET (.*?)\s+WHERE (.*)$/s', $sql, $m)) { return $pdo->exec($sql) !== false; }
	preg_match_all('/' . $m[2] . '\.(\w+) = (.+?)(?=, ' . $m[2] . '\.\w+ = |$)/s', $m[4], $sets, PREG_SET_ORDER);
	$read = array();
	$write = array();
	foreach ($sets as $i => $set) { $read[] = $set[2] . ' AS v' . $i; $write[] = $set[1] . ' = ?'; }
	$rows = db_items('SELECT ' . $m[2] . '.id AS row_id, ' . implode(', ', $read) . ' FROM ' . $m[1] . ' AS ' . $m[2] . ' ' . $m[3] . ' WHERE ' . $m[5]);
	$statement = $pdo->prepare('UPDATE ' . $m[1] . ' SET ' . implode(', ', $write) . ' WHERE id = ?');
	$pdo->beginTransaction();
	foreach ($rows as $row) { $id = array_shift($row); $statement->execute(array_merge(array_values($row), array($id))); }
	$pdo->commit();
	return true;
}

require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.11.0.php';

function run($step) {
	global $install_runner, $spent;
	$install_runner['notes'] = array();
	$install_runner['pass_started'] = microtime(true) - ($spent ? 1000 : 0);
	$end = array();
	try { $step(); } catch (InstallPauseException $e) { $end = array('paused'); } catch (RuntimeException $e) { $end = array('cut'); }
	return array_merge($install_runner['notes'] ? array_merge(...array_values($install_runner['notes'])) : array(), $end);
}

$out = null;
PHP
		. "\n" . $body . "\necho json_encode(\$out);");
}
