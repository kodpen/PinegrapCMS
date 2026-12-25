<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the group walks of the shop's pages over a tree of groups in an
 * in-memory SQLite database and prints the answers with the statements they
 * took as JSON: argv[1] groups, some switched off, in the Recycle Bin, shown
 * on the product page, or without an address name, and a parent_id ring. The
 * functions are the product's own, read from its files; only mysqli_*() is
 * replaced. A process of its own, because the test runner has the real db_*().
 *
 * Not a test file.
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
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class db { public static $con = true; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = array();

function groups_query($connection, $sql)
{
	global $pdo, $ran;

	$ran[] = (string) preg_replace('/\s+/', ' ', trim($sql));

	return new ArrayIterator(array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)));
}

function groups_assoc($rows)
{
	$row = $rows->current();
	$rows->next();

	return $row;
}

function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function pg_catalog_bin_live_sql($table) { return " AND ($table.recycled = '0')"; }

// The functions $names of a file, from its own text.
function groups_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$code = '';

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		$code .= $found[0] . "\n";
	}

	eval(str_replace(array('mysqli_query(', 'mysqli_fetch_assoc('), array('groups_query(', 'groups_assoc('), $code));
}

groups_load('includes/fn/core.php', array('pg_db_counters', 'pg_db_run', 'pg_db_bind', 'db_q', 'pg_db_kept', 'pg_db_is_keeping',
	'pg_db_keepable', 'pg_db_written_words', 'pg_db_kept_drop', 'pg_db_keep', 'pg_db_kept_answer', 'db_item', 'db_items'));
groups_load('includes/fn/ecommerce.php', array('get_product_groups'));

// Group 1 is the top. Each group hangs under one of the ten before the
// middle, so that a tree of any size is as deep; the sort orders repeat, and
// so do some names.
$pdo->exec('CREATE TABLE product_groups (id INTEGER, parent_id INTEGER, name, address_name, sort_order INTEGER, display_type, enabled INTEGER, recycled INTEGER)');
$pdo->exec("INSERT INTO product_groups VALUES (1, 0, 'All', 'all', 0, 'browse', 1, 0)");

for ($i = 2; $i <= (int) $argv[1]; $i++) {
	$pdo->exec("INSERT INTO product_groups VALUES ($i, " . (($i < 12) ? max(1, $i - 3) : (2 + $i % 10)) . ", 'Group " . ($i % 7) . "', "
		. (($i % 5) ? "'group-$i'" : "''") . ', ' . ($i % 3) . ", '" . (($i % 13) ? 'browse' : 'select') . "', " . (($i % 17) ? 1 : 0) . ', ' . (($i % 11) ? 0 : 1) . ')');
}

// A ring of two groups, below no other.
$pdo->exec("INSERT INTO product_groups VALUES (9001, 9002, 'One', 'one', 0, 'browse', 1, 0), (9002, 9001, 'Two', 'two', 0, 'browse', 1, 0)");

// The same walk asked group by group, straight from the table.
function groups_by_one($id, $and, $columns, $level = 0, array $above = array())
{
	global $pdo;

	$above[$id] = true;
	$own = $pdo->query("SELECT $columns FROM product_groups WHERE id = $id")->fetch(PDO::FETCH_ASSOC) ?: array();
	$list = array(array_map('strval', $own) + array('level' => $level));

	foreach ($pdo->query("SELECT id FROM product_groups WHERE parent_id = $id $and ORDER BY sort_order, name, id")->fetchAll(PDO::FETCH_COLUMN) as $child) {
		if (!isset($above[$child])) {
			$list = array_merge($list, groups_by_one((int) $child, $and, $columns, $level + 1, $above));
		}
	}

	return $list;
}

$answer = array();

foreach (array(
	'menu' => array(1, array('display_type' => 'browse', 'status' => 'enabled', 'address' => true), "AND enabled = 1 AND display_type = 'browse'"),
	'live' => array(1, array('live' => true), 'AND recycled = 0'),
	'off' => array(1, array('status' => 'disabled'), 'AND enabled = 0'),
	'whole' => array(1, array(), ''),
	'middle' => array(5, array('live' => true), 'AND recycled = 0'),
	'ring' => array(9001, array(), ''),
	'gone' => array(777777, array('address' => true), ''),
	'none' => array(0, array(), ''),
) as $name => $case) {
	$ran = array();
	$list = get_product_groups(array('id' => $case[0]) + $case[1]);
	$answer[$name] = array('list' => $list, 'ran' => count($ran),
		'expected' => groups_by_one($case[0], $case[2], isset($case[1]['address']) ? 'id, name, address_name' : 'id, name'));
}

echo json_encode($answer);
