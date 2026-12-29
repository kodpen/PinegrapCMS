<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small SQLite database for the saves that put a new list in place of the
 * one a record has (tests/list_kept_on_refused_write_test.php). test_refuse()
 * makes a table refuse a row, as a trigger on a site would. The including
 * script has PG_FUNCTIONS_DIR; it prints null without SQLite.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo 'null';
	exit;
}

ini_set('error_log', (DIRECTORY_SEPARATOR === '\\') ? 'NUL' : '/dev/null');

require_once __DIR__ . '/sqlite.php';

// The named locks of the database server, always free.
$free = function () { return 1; };
$pdo = pg_test_sqlite(array('GET_LOCK' => $free, 'RELEASE_LOCK' => $free));
$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$pdo->exec('CREATE TABLE sbx (n INT)');
$pdo->exec('INSERT INTO sbx VALUES (0)');

class db { public static $con = null; }

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($text) { throw new RuntimeException($text); }
function pg_schema_has($table, $column = '') { return true; }

function db_q($sql, $values = array())
{
	global $pdo, $test_before_delete;

	// Another save that runs before this one takes its first row away.
	if ($test_before_delete && preg_match('/^\s*DELETE /', $sql)) {
		$other = $test_before_delete;
		$test_before_delete = null;
		$other();
	}

	$sql = str_replace('UNIX_TIMESTAMP()', '1', $sql);

	// SQLite has no DELETE ... LIMIT.
	$sql = preg_replace('/^\s*DELETE FROM (\w+) (WHERE .* LIMIT \d+)$/s', 'DELETE FROM $1 WHERE rowid IN (SELECT rowid FROM $1 $2)', $sql);

	// SQLite has no INSERT ... SET.
	if (preg_match('/^\s*INSERT INTO (\w+) SET (.*)$/s', $sql, $insert)) {
		$columns = $row = array();

		foreach (preg_split('/,\s*(?=\w+ = )/', $insert[2]) as $assignment) {
			list($columns[], $row[]) = explode(' = ', $assignment, 2);
		}

		$sql = "INSERT INTO $insert[1] (" . implode(', ', $columns) . ') VALUES (' . implode(', ', $row) . ')';
	}

	try {
		$query = $pdo->prepare($sql);
		$query->execute(array_values($values));
	} catch (PDOException $refused) {
		if (strpos($refused->getMessage(), 'refused') === false) {
			throw $refused;
		}

		return false;
	}

	return $query;
}

function db($sql) { return db_q($sql) ?: output_error('Query failed.'); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db($sql)->fetch(PDO::FETCH_ASSOC) ?: null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db($sql)->fetchColumn(); }
function test_fetch($result) { return $result->fetch(PDO::FETCH_ASSOC); }
function test_insert_id() { global $pdo; return $pdo->lastInsertId(); }

/**
 * Lets $table take $more new rows and refuse the next one; null: every row.
 */
function test_refuse($table, $more)
{
	global $pdo;
	$pdo->exec('DROP TRIGGER IF EXISTS sbx_before');
	$pdo->exec('DROP TRIGGER IF EXISTS sbx_after');

	if ($more !== null) {
		$pdo->exec('UPDATE sbx SET n = ' . (int) $more);
		$pdo->exec("CREATE TRIGGER sbx_before BEFORE INSERT ON $table WHEN (SELECT n FROM sbx) <= 0 BEGIN SELECT RAISE(ABORT, 'refused'); END");
		$pdo->exec("CREATE TRIGGER sbx_after AFTER INSERT ON $table BEGIN UPDATE sbx SET n = n - 1; END");
	}
}

/**
 * Runs $save as it is and with $table refusing its row number $more + 1, each
 * from the same start, and answers what $read finds.
 *
 * @return array start, saved, refused, said (the error of the refused one)
 */
function test_kept($table, $more, $start, $save, $read)
{
	$out = array('said' => '');
	$start();
	$out['start'] = $read();
	$save();
	$out['saved'] = $read();
	$start();
	test_refuse($table, $more);

	try {
		$said = $save();
		$out['said'] = is_scalar($said) ? var_export($said, true) : '';
	} catch (RuntimeException $error) {
		$out['said'] = $error->getMessage();
	}

	test_refuse($table, null);
	$out['refused'] = $read();

	return $out;
}

/**
 * The part of a product file from $from up to $to, for eval().
 */
function test_block($file, $from, $to)
{
	$source = test_list_rows_source($file);
	$start = strpos($source, $from);

	return substr($source, $start, strpos($source, $to, $start) - $start);
}

require __DIR__ . '/list_rows_load.php';

/**
 * One function of a product file, for eval().
 */
function test_function($file, $name)
{
	return test_block($file, 'function ' . $name . '(', "\n}\n") . "\n}\n";
}
