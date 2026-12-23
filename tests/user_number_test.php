<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number a new account gets (includes/fn/user_number.php): a
 * new account never takes a number used before, two sign-ups at once get two
 * numbers, and every account row is inserted by pg_user_insert().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php');
}

function test_user_number_next_is_above_both()
{
	pg_assert_same(1, pg_user_number_next(0, null), 'the first account of an empty table');
	pg_assert_same(13, pg_user_number_next('12', '9'), 'the kept value is higher');
	pg_assert_same(21, pg_user_number_next('12', '20'), 'the table is higher');
	pg_assert_same(13, pg_user_number_next(12, 12), 'both are the same');
	pg_assert_same(13, pg_user_number_next(12, null), 'the table is empty');
}

function test_user_number_from_counter()
{
	pg_assert_same(74, pg_user_number_from_counter("CREATE TABLE `user` (\n  `user_id` int NOT NULL AUTO_INCREMENT\n) ENGINE=InnoDB AUTO_INCREMENT=75 DEFAULT CHARSET=utf8mb4"));
	pg_assert_same(0, pg_user_number_from_counter("CREATE TABLE `user` (\n  `user_id` int NOT NULL AUTO_INCREMENT\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"));
}

function test_user_number_column_names()
{
	foreach (array('user', 'user_id', 'created_user_id', 'folder_user', 'created_by', 'sender_id', 'source_sender_id', 'owner_id') as $column) {
		pg_assert_true(pg_user_number_column('t', $column, 'int'), $column);
	}

	pg_assert_false(pg_user_number_column('t', 'user_id', 'varchar'), 'a text column');
	pg_assert_false(pg_user_number_column('t', 'einvoice_user', 'tinyint'), 'a switch');
	pg_assert_false(pg_user_number_column('t', 'user_timestamp', 'int'), 'a time');
	pg_assert_false(pg_user_number_column('t', 'user_agent_id', 'int'), 'another table\'s id');
	pg_assert_false(pg_user_number_column('pick_wave_orders', 'ship_by', 'int'), 'a date');
	pg_assert_false(pg_user_number_column('translation_uses', 'owner_id', 'int'), 'a record\'s id');
}

// Two sign-ups at once, over a faked database. The second starts at the
// moment the first asks for the lock: it waits there, so it is served whole
// before the first goes on, and the first must read what it left.
function test_user_number_two_at_once()
{
	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
class fake { public static $kept = '12'; public static $rows = array(3, 9); public static $log = array(); public static $second = true; public static $answers = array(); }
function lang($text) { return $text; }
function output_error($text) { throw new Exception($text); }
function pg_schema_has($table) { return true; }
function pg_config_text_save($name, $value) { fake::$log[] = 'keep ' . $value; fake::$kept = $value; return true; }
function db_value($sql) {
	if (strpos($sql, 'GET_LOCK') !== false) {
		if (fake::$second) { fake::$second = false; fake::$answers[] = pg_user_insert('user_username', "'b'"); }
		fake::$log[] = 'lock';
		return '1';
	}
	if (strpos($sql, 'RELEASE_LOCK') !== false) { fake::$log[] = 'release'; return '1'; }
	if (strpos($sql, 'FROM config_text') !== false) { fake::$log[] = 'read'; return fake::$kept; }
	if (strpos($sql, 'MAX(user_id) FROM user') !== false) { return (string) max(fake::$rows); }
	throw new Exception('unexpected: ' . $sql);
}
function db($sql) { preg_match('/VALUES \((\d+), /', $sql, $m); fake::$log[] = 'insert ' . $m[1]; fake::$rows[] = (int) $m[1]; return true; }
require $pg_dir . '/includes/fn/user_number.php';
fake::$answers[] = pg_user_insert('user_username', "'a'");
// The newest accounts are deleted; the next one still goes on from there.
fake::$rows = array(3);
fake::$answers[] = pg_user_insert('user_username', "'c'");
echo json_encode(array('answers' => fake::$answers, 'log' => fake::$log));
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(13, 14, 15), $result['answers'] ?? $result, 'three accounts, three numbers');
	pg_assert_same(array('lock', 'read', 'keep 13', 'insert 13', 'release', 'lock', 'read', 'keep 14', 'insert 14', 'release'), array_slice($result['log'], 0, 10), 'read, kept and written under the lock');
}

// Every INSERT INTO user stands in pg_user_insert(): a new way to create an
// account calls it instead of writing the row itself.
function test_user_number_one_insert()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return !$file->isDir() || !in_array($file->getFilename(), array('data', 'vendor', 'node_modules'), true);
		}));

	foreach ($files as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (stripos($source, 'into') === false) {
			continue;
		}

		$count = preg_match_all('/["\'\s](?:INSERT(?:\s+IGNORE)?|REPLACE)\s+INTO\s+`?user`?\s*(?:\(|SET\b|SELECT\b|VALUES\b)/i', pg_test_user_number_without_comments($source));

		if ($count) {
			$found[str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1))] = $count;
		}
	}

	pg_assert_same(array('includes/fn/user_number.php' => 1), $found);
}

function pg_test_user_number_without_comments($source)
{
	if (preg_match('/INTO\s+`?user`?\s/i', $source) !== 1) {
		return '';
	}

	$text = '';

	foreach (token_get_all($source) as $token) {
		$text .= is_array($token) ? (in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true) ? ' ' : $token[1]) : $token;
	}

	return $text;
}

function test_user_number_callers()
{
	foreach (array('includes/fn/auth.php', 'includes/fn/user_write.php', 'import_users.php', 'install/index.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("/includes/fn/user_number.php'", $source, $file . ' loads the module');
		pg_assert_contains('pg_user_insert(', $source, $file . ' creates the row through it');
	}
}

// The upgrade keeps the first value, once, and changes no table.
function test_user_number_upgrade_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$start = strpos($source, 'function upgrade_2026_11_0_user_number()');

	pg_assert_true($start !== false, 'the step exists');
	pg_assert_same(2, substr_count($source, 'upgrade_2026_11_0_user_number()'), 'the step is called once');

	$end = strpos($source, "\n}", $start);
	$step = substr($source, $start, $end - $start);

	pg_assert_contains('pg_user_number_kept()', $step, 'a kept value stays');
	pg_assert_contains('pg_config_text_save(PG_USER_NUMBER_ROW, (string) $found)', $step);
	pg_assert_false(stripos($step, 'ALTER TABLE') !== false, 'no table is changed');
}
