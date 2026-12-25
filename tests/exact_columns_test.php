<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The columns with a collation of their own (includes/fn/exact_columns.php):
 * the list is the one of includes/install/baseline.sql and of the migration
 * steps, and the conversion of a loaded dump keeps them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/exact_columns.php');

// The collation a column definition names, null when it has none of its own.
// CHARACTER SET ascii alone is the character set's default collation.
function exact_columns_test_collation($definition)
{
	if (preg_match('/\bCOLLATE\s+(\w+)/i', $definition, $match) === 1) {
		$collation = strtolower($match[1]);
	} elseif (preg_match('/\bCHARACTER\s+SET\s+(\w+)/i', $definition, $match) === 1) {
		$collation = strtolower($match[1]) . '_general_ci';
	} else {
		return null;
	}

	return ($collation === 'utf8mb4_unicode_ci') ? null : $collation;
}

// The columns of the CREATE TABLE statements in a text: table.column => collation.
function exact_columns_test_created($sql)
{
	$found = array();
	$table = '';

	foreach (explode("\n", $sql) as $line) {
		if (preg_match('/CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?\s*\(/', $line, $match) === 1) {
			$table = $match[1];
		} elseif (preg_match('/^\s*\)/', $line) === 1) {
			$table = '';
		} elseif (($table !== '') && (preg_match('/^\s*`?(\w+)`?\s+(\w.*)$/', $line, $match) === 1)) {
			$collation = exact_columns_test_collation($match[2]);

			if ($collation !== null) {
				$found[$table . '.' . $match[1]] = $collation;
			}
		}
	}

	return $found;
}

function exact_columns_test_list()
{
	$list = array();

	foreach (pg_exact_columns() as $table => $columns) {
		foreach ($columns as $column => $collation) {
			$list[$table . '.' . $column] = $collation;
		}
	}

	ksort($list);

	return $list;
}

// What the migration steps leave: CREATE TABLE, then ADD and MODIFY by name.
function exact_columns_test_steps()
{
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php') as $file) {

		$source = (string) pg_test_read_source($file);
		$found = array_merge($found, exact_columns_test_created($source));

		preg_match_all('/install_(?:add|modify)_column\(\s*\'(\w+)\',\s*\'(\w+)\',\s*"([^"]*)"/', $source, $calls, PREG_SET_ORDER);

		foreach ($calls as $call) {
			$collation = exact_columns_test_collation($call[3]);

			if ($collation !== null) {
				$found[$call[1] . '.' . $call[2]] = $collation;
			}
		}
	}

	return $found;
}

function test_exact_columns_are_those_of_the_baseline()
{
	$baseline = exact_columns_test_created((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'));
	ksort($baseline);

	pg_assert_true(count($baseline) > 80, 'the baseline is read');
	pg_assert_same($baseline, exact_columns_test_list(), 'pg_exact_columns() and baseline.sql name the same columns');
}

function test_exact_columns_hold_every_column_of_the_steps()
{
	$list = exact_columns_test_list();
	$steps = exact_columns_test_steps();
	$missing = array();

	foreach ($steps as $column => $collation) {
		if (!isset($list[$column]) || ($list[$column] !== $collation)) {
			$missing[$column] = $collation;
		}
	}

	pg_assert_true(count($steps) > 70, 'the steps are read');
	pg_assert_same(array(), $missing, 'a step makes these columns exact: add them to pg_exact_columns()');
}

function test_exact_columns_wanted_collation()
{
	pg_assert_same('ascii_bin', pg_exact_columns_target('user_passkeys', 'credential_id', 'utf8mb4_unicode_ci'));
	pg_assert_same('utf8mb4_unicode_ci', pg_exact_columns_target('user_passkeys', 'name', 'latin1_swedish_ci'));
	pg_assert_same('utf8mb4_unicode_ci', pg_exact_columns_target('page', 'page_name', 'ascii_bin'));
	pg_assert_same('ascii_bin', pg_exact_columns_target('my_table', 'code', 'ascii_bin', true));
	pg_assert_same('utf8mb4_bin', pg_exact_columns_target('my_table', 'code', 'utf8mb4_bin', true));
	pg_assert_same('utf8mb4_unicode_ci', pg_exact_columns_target('my_table', 'code', 'utf8mb3_bin', true));
}

function test_exact_columns_definition_keeps_the_rest()
{
	$create = "CREATE TABLE `t` (\n"
		. "  `id` int(11) NOT NULL AUTO_INCREMENT,\n"
		. "  `code` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT 'a,b' COMMENT 'CHARACTER SET x, (y)',\n"
		. "  `kind` enum('a','it''s','(x)') COLLATE utf8mb4_general_ci DEFAULT NULL,\n"
		. "  `body` text,\n"
		. "  PRIMARY KEY (`id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3";

	pg_assert_same("`code` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'a,b' COMMENT 'CHARACTER SET x, (y)'",
		pg_exact_columns_definition($create, 'code', 'ascii_bin'));
	pg_assert_same("`kind` enum('a','it''s','(x)') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL",
		pg_exact_columns_definition($create, 'kind', 'utf8mb4_unicode_ci', true));
	pg_assert_same('`body` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_definition($create, 'body', 'utf8mb4_unicode_ci', true));
	pg_assert_same('', pg_exact_columns_definition($create, 'missing', 'ascii_bin'));
}

function test_exact_columns_statement()
{
	$uni = 'utf8mb4_unicode_ci';
	$create = "CREATE TABLE `t` (\n  `a` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,\n  `b` varchar(10) DEFAULT NULL\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3";
	$right = array('ascii_bin', 'ascii_bin');

	pg_assert_same('', pg_exact_columns_statement('t', $uni, array('a' => $right, 'b' => array($uni, $uni)), $create), 'a right table is not copied');
	pg_assert_same('ALTER TABLE `t` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_statement('t', 'utf8mb3_general_ci', array('a' => $right), $create), 'only the default');
	pg_assert_same('ALTER TABLE `t` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_statement('t', 'latin1_swedish_ci', array('b' => array('latin1_swedish_ci', $uni)), ''), 'an old table is converted whole');
	pg_assert_same('ALTER TABLE `t` MODIFY `b` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL, DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_statement('t', 'utf8mb3_general_ci', array('a' => $right, 'b' => array('utf8mb3_general_ci', $uni)), $create), 'the exact column is not named');
	pg_assert_same(null, pg_exact_columns_statement('t', $uni, array('a' => array($uni, 'ascii_bin')), ''));
}

function test_exact_columns_installer_converts_no_table_as_a_whole()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_same(false, stripos($source, 'CONVERT TO CHARACTER SET'));
	pg_assert_true(strpos($source, 'pg_exact_columns_convert(get_tables())') !== false);
}
