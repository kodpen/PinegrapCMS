<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file rule (includes/authentication.php, includes/fn/file_open.php and
 * includes/record_files.php) over an in-memory SQLite copy of the tables it
 * reads. The modules are the real ones with their mysqli calls turned to the
 * copy. Loaded by a run in a process of its own, because it declares the
 * database helpers: tests/helpers/*_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if ((PHP_SAPI !== 'cli') || !defined('PG_FUNCTIONS_DIR')) {
	exit;
}

class db { public static $con = true; }
class S { public static $pdo; public static $queries = 0; public static $log = array(); public static $fail = ''; }

function run_query($con, $sql)
{
	S::$queries++;
	S::$log[] = $sql;

	// A query made to fail, as the server refuses one.
	if ((S::$fail !== '') && preg_match(S::$fail, $sql)) {
		return false;
	}

	if (stripos(ltrim($sql), 'SET ') === 0) {
		return true;
	}

	// Which columns are there.
	if (preg_match("/information_schema.*TABLE_NAME = '(\w+)'.*COLUMN_NAME = '(\w+)'/s", $sql, $m)) {
		$sql = "SELECT 1 FROM pragma_table_info('" . $m[1] . "') WHERE name = '" . $m[2] . "'";
	}

	if (preg_match("/^SHOW COLUMNS FROM (\w+) LIKE '(\w+)'/", $sql, $m)) {
		$sql = "SELECT name FROM pragma_table_info('" . $m[1] . "') WHERE name = '" . $m[2] . "'";
	}

	// Where SQLite reads the same words another way.
	$sql = strtr($sql, array('AS BINARY)' => 'AS BLOB)', '"Complete"' => "'Complete'", 'ELSE ""' => "ELSE ''", " > 0), '') = '1'" => " > 0), '') = 1"));

	try {
		return S::$pdo->query($sql);
	} catch (PDOException $e) {
		// A table of a module this copy leaves out.
		if (preg_match('/no such table: (ws_|chat_|volunteer|order)/', $e->getMessage())) {
			return false;
		}

		throw new Exception($e->getMessage() . "\n" . $sql);
	}
}

function run_fetch($result) { $row = $result->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function run_num_rows($result) { return count($result->fetchAll()); }
function run_escape($con, $value) { return escape($value); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { $result = run_query(true, $sql); return $result ? $result->fetchAll(PDO::FETCH_ASSOC) : array(); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }

foreach (array('/includes/authentication.php', '/includes/fn/file_open.php', '/includes/record_files.php') as $module) {
	eval('?>' . strtr(file_get_contents(PG_FUNCTIONS_DIR . $module), array(
		'mysqli_query(' => 'run_query(', 'mysqli_fetch_assoc(' => 'run_fetch(', 'mysqli_num_rows(' => 'run_num_rows(',
		'mysqli_real_escape_string(' => 'run_escape(',
		"class_exists('db', false)" => 'true',
		// Loaded here already.
		"require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');" => '',
		'dirname(__FILE__)' => var_export(PG_FUNCTIONS_DIR . '/includes', true))));
}

// From PHP 8.4 the driver has a class of its own; 8.5 deprecates the older
// name of createFunction().
$driver = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
S::$pdo = new $driver('sqlite::memory:');
S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$function = method_exists(S::$pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
S::$pdo->$function('FIND_IN_SET', function ($needle, $list) { $at = array_search((string) $needle, explode(',', (string) $list), true); return ($at === false) ? 0 : $at + 1; });
S::$pdo->$function('CONCAT_WS', function () { $parts = func_get_args(); $glue = array_shift($parts); return implode($glue, array_filter($parts, function ($part) { return $part !== null; })); });

// table => rows, the first of which names every column.
function run_tables($tables)
{
	foreach ($tables as $table => $rows) {
		S::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(', ', array_map(function ($column) {
			return $column . (preg_match('/(^|_)(id|user|folder|parent|rights|timestamp|role|at|complete|published|comments|security|attachment|style)$/', $column) ? ' INT' : ' TEXT COLLATE NOCASE');
		}, array_keys($rows[0]))) . ')');

		foreach ($rows as $row) {
			S::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?, ', count($row)), ', ') . ')')->execute(array_values($row));
		}
	}
}
