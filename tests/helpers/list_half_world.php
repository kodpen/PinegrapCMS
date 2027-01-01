<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The small database of list_rows_world.php for the saves whose statements
 * SQLite spells another way: INSERT IGNORE, ON DUPLICATE KEY UPDATE, a DELETE
 * with a LIMIT and NOT IN over pairs (tests/list_kept_people_rights_test.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/list_rows_world.php';

class test_mysql_words
{
	private $pdo;

	function __construct($pdo) { $this->pdo = $pdo; }

	function __call($name, $values)
	{
		// The SQLite driver's own class came with PHP 8.4; before it PDO has the function under another name.
		if (($name === 'createFunction') && !method_exists($this->pdo, $name)) {
			$name = 'sqliteCreateFunction';
		}

		return $this->pdo->$name(...$values);
	}

	function prepare($sql)
	{
		return $this->pdo->prepare(preg_replace(
			array('/^START TRANSACTION/', '/INSERT IGNORE/', '/INSERT (INTO.*?)\s+ON DUPLICATE KEY UPDATE.*$/s', '/DELETE FROM (\w+) WHERE (.*) LIMIT (\d+)\s*$/s',
				'/(\(\w+, \w+\)) NOT IN \(/'),
			array('BEGIN', 'INSERT OR IGNORE', 'INSERT OR REPLACE $1', 'DELETE FROM $1 WHERE rowid IN (SELECT rowid FROM $1 WHERE $2 LIMIT $3)',
				'$1 NOT IN (VALUES '),
			$sql));
	}
}

$pdo = new test_mysql_words($pdo);

/**
 * Makes the tables of $columns (name => columns) and answers what puts $rows
 * (table => rows) into them, for the start of a test_kept().
 */
function test_tables($columns, $rows)
{
	global $pdo;

	foreach ($columns as $table => $list) {
		$pdo->exec("CREATE TABLE $table ($list)");
	}

	return function () use ($pdo, $columns, $rows) {
		foreach (array_keys($columns) as $table) {
			$pdo->exec("DELETE FROM $table");

			foreach ($rows[$table] ?? array() as $row) {
				$pdo->prepare("INSERT INTO $table VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ')')->execute($row);
			}
		}
	};
}

/**
 * Answers what reads $columns of a table as "a b c" lines, for a test_kept().
 */
function test_lines($table, $columns)
{
	return function () use ($table, $columns) {
		return db_values('SELECT ' . implode(" || ' ' || ", array_map(function ($column) { return "COALESCE($column, 'NULL')"; }, explode(', ', $columns))) . " FROM $table ORDER BY $columns");
	};
}
